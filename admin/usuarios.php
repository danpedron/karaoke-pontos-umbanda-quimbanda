<?php
/**
 * admin/usuarios.php — Gerência de usuários (só admin).
 *
 * Lista com busca por nome/e-mail, filtro por papel, ordenação e paginação:
 * nome, e-mail, papel (usuário/admin), cadastro, último login, nº de notas
 * (vezes que cantou com microfone), favoritos e contribuições enviadas.
 *
 * Ações: promover a admin / rebaixar para usuário, bloquear / desbloquear
 * (bloqueado não consegue entrar — nem com a senha certa — e uma sessão
 * ativa dele deixa de valer na hora) e excluir (com confirmação).
 *
 * Proteções: o admin nunca age sobre si mesmo, e o sistema nunca fica sem
 * admin — rebaixar ou excluir o último admin é recusado.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$mensagens = [];
$erros = [];

/** Quantos admins existem agora (para a trava de "último admin"). */
function contar_admins(): int
{
    return (int) (db()->query("SELECT COUNT(*) FROM users WHERE is_admin = 1")->fetchColumn() ?? 0);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Recarregue a página.';
    } else {
        $acao = (string) ($_POST['acao'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $alvo = $stmt->fetch();
        if ($alvo === false) {
            $erros[] = 'Usuário não encontrado.';
        } elseif ($id === (int) $user['id']) {
            $erros[] = 'Você não pode mudar o próprio papel, bloqueio ou conta por aqui.';
        } elseif (!in_array($acao, ['promover', 'rebaixar', 'bloquear', 'desbloquear', 'excluir'], true)) {
            $erros[] = 'Ação inválida.';
        } elseif (($acao === 'rebaixar' || $acao === 'excluir')
            && (int) ($alvo['is_admin'] ?? 0) === 1 && contar_admins() <= 1
        ) {
            $erros[] = 'Este é o último admin do sistema. Promova outra pessoa a admin antes de rebaixar ou excluir.';
        } else {
            $nome_alvo = (string) ($alvo['nome'] ?? ('#' . $id));
            if ($acao === 'promover') {
                db()->prepare('UPDATE users SET is_admin = 1 WHERE id = ?')->execute([$id]);
                $mensagens[] = $nome_alvo . ' agora é admin do acervo.';
            } elseif ($acao === 'rebaixar') {
                db()->prepare('UPDATE users SET is_admin = 0 WHERE id = ?')->execute([$id]);
                $mensagens[] = $nome_alvo . ' voltou a ser usuário comum.';
            } elseif ($acao === 'bloquear') {
                db()->prepare('UPDATE users SET bloqueado = 1 WHERE id = ?')->execute([$id]);
                $mensagens[] = $nome_alvo . ' bloqueado: não consegue mais entrar.';
            } elseif ($acao === 'desbloquear') {
                db()->prepare('UPDATE users SET bloqueado = 0 WHERE id = ?')->execute([$id]);
                $mensagens[] = $nome_alvo . ' desbloqueado e pode entrar de novo.';
            } elseif ($acao === 'excluir') {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM favoritos WHERE user_id = ?')->execute([$id]);
                    $pdo->prepare('DELETE FROM historico_notas WHERE user_id = ?')->execute([$id]);
                    $pdo->prepare('UPDATE remocao_pedidos SET user_id = NULL WHERE user_id = ?')->execute([$id]);
                    $pdo->prepare('UPDATE pontos SET contribuido_por = NULL WHERE contribuido_por = ?')->execute([$id]);
                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                    $pdo->commit();
                    $mensagens[] = $nome_alvo . ' excluído (favoritos e notas dele foram apagados; os pontos que ele enviou continuam, sem autor).';
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $erros[] = 'Não foi possível excluir este usuário. Tente de novo.';
                }
            }
        }
        if ($mensagens !== [] || $erros !== []) {
            $qs = [];
            if ($mensagens !== []) {
                $qs[] = 'ok=' . rawurlencode(end($mensagens));
            }
            if ($erros !== []) {
                $qs[] = 'erro=' . rawurlencode(end($erros));
            }
            header('Location: ' . u('admin/usuarios.php?' . implode('&', $qs)));
            exit;
        }
    }
}

if (($_GET['ok'] ?? '') !== '') {
    $mensagens[] = (string) $_GET['ok'];
}
if (($_GET['erro'] ?? '') !== '') {
    $erros[] = (string) $_GET['erro'];
}

// --- Filtros da lista ---
$q = trim((string) ($_GET['q'] ?? ''));
$papel = (string) ($_GET['papel'] ?? 'todos');
if (!in_array($papel, ['todos', 'admin', 'usuario', 'bloqueado'], true)) {
    $papel = 'todos';
}
$ordem = (string) ($_GET['ordem'] ?? 'recentes');
if (!in_array($ordem, ['recentes', 'nome', 'notas'], true)) {
    $ordem = 'recentes';
}
$pagina_atual = max(1, (int) ($_GET['pagina'] ?? 1));
$por_pagina = 20;
$offset = ($pagina_atual - 1) * $por_pagina;

$condicoes = [];
$params = [];
if ($q !== '') {
    $condicoes[] = '(u.nome LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($papel === 'admin') {
    $condicoes[] = 'u.is_admin = 1';
} elseif ($papel === 'usuario') {
    $condicoes[] = 'u.is_admin = 0';
} elseif ($papel === 'bloqueado') {
    $condicoes[] = 'u.bloqueado = 1';
}
$where = $condicoes !== [] ? 'WHERE ' . implode(' AND ', $condicoes) : '';

$ordem_sql = [
    'recentes' => 'u.criado_em DESC, u.id DESC',
    'nome' => 'u.nome ASC, u.id ASC',
    'notas' => 'notas DESC, u.criado_em DESC',
][$ordem];

$stmt_total = db()->prepare("SELECT COUNT(*) FROM users u $where");
$stmt_total->execute($params);
$total = (int) ($stmt_total->fetchColumn() ?? 0);
$total_paginas = max(1, (int) ceil($total / $por_pagina));
if ($pagina_atual > $total_paginas) {
    $pagina_atual = $total_paginas;
    $offset = ($pagina_atual - 1) * $por_pagina;
}

$sql = "SELECT u.*,
               (SELECT COUNT(*) FROM historico_notas h WHERE h.user_id = u.id) AS notas,
               (SELECT COUNT(*) FROM favoritos f WHERE f.user_id = u.id) AS favoritos,
               (SELECT COUNT(*) FROM pontos p WHERE p.contribuido_por = u.id) AS contribuicoes
        FROM users u $where
        ORDER BY $ordem_sql
        LIMIT $por_pagina OFFSET $offset";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$usuarios = $stmt->fetchAll();

/** Monta a URL da lista preservando os filtros (para paginação). */
function url_usuarios(array $extra = []): string
{
    global $q, $papel, $ordem;
    $args = array_merge(['q' => $q, 'papel' => $papel, 'ordem' => $ordem], $extra);
    $args = array_filter($args, static fn ($v) => $v !== '' && $v !== null);
    $qs = http_build_query($args);
    return u('admin/usuarios.php' . ($qs !== '' ? '?' . $qs : ''));
}

$total_admins = contar_admins();

pagina_topo('Admin — Usuários', $user);
?>

<h1>Usuários</h1>
<p class="subtitulo"><a href="<?= e(u('admin/index.php')) ?>">← Voltar ao acervo</a> · <a href="<?= e(u('admin/estatisticas.php')) ?>">Ver estatísticas</a> · <?= $total ?> usuário(s) cadastrado(s), <?= $total_admins ?> admin(s). Bloqueado não consegue entrar; excluir apaga favoritos e notas, mas mantém os pontos enviados (sem autor).</p>

<?php foreach ($mensagens as $m): ?><p class="alerta-ok" role="status"><?= e($m) ?></p><?php endforeach; ?>
<?php foreach ($erros as $erro): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endforeach; ?>

<form class="busca" method="get" action="<?= e(u('admin/usuarios.php')) ?>" role="search">
  <label class="sr-only" for="q">Buscar por nome ou e-mail</label>
  <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Buscar por nome ou e-mail...">
  <label>Papel
    <select name="papel">
      <option value="todos"<?= $papel === 'todos' ? ' selected' : '' ?>>Todos</option>
      <option value="admin"<?= $papel === 'admin' ? ' selected' : '' ?>>Admins</option>
      <option value="usuario"<?= $papel === 'usuario' ? ' selected' : '' ?>>Usuários comuns</option>
      <option value="bloqueado"<?= $papel === 'bloqueado' ? ' selected' : '' ?>>Bloqueados</option>
    </select>
  </label>
  <label>Ordem
    <select name="ordem">
      <option value="recentes"<?= $ordem === 'recentes' ? ' selected' : '' ?>>Mais recentes</option>
      <option value="nome"<?= $ordem === 'nome' ? ' selected' : '' ?>>Nome (A–Z)</option>
      <option value="notas"<?= $ordem === 'notas' ? ' selected' : '' ?>>Mais notas</option>
    </select>
  </label>
  <button type="submit" class="botao">Buscar</button>
</form>

<?php if ($usuarios === []): ?>
  <p class="vazio">Nenhum usuário com esses filtros.</p>
<?php else: ?>
  <table class="tabela">
    <thead><tr><th>Usuário</th><th>Papel</th><th>Cadastro</th><th>Último login</th><th>Notas</th><th>Favoritos</th><th>Contribuições</th><th>Ações</th></tr></thead>
    <tbody>
      <?php foreach ($usuarios as $u): ?>
        <?php
          $eh_admin = (int) ($u['is_admin'] ?? 0) === 1;
          $eh_bloqueado = (int) ($u['bloqueado'] ?? 0) === 1;
          $eh_voce = (int) $u['id'] === (int) $user['id'];
        ?>
        <tr>
          <td><strong><?= e((string) $u['nome']) ?></strong><br><span><?= e((string) $u['email']) ?></span><?= $eh_voce ? ' <span class="etiqueta">você</span>' : '' ?></td>
          <td><?= $eh_admin ? '<span class="ok">admin</span>' : 'usuário' ?><?= $eh_bloqueado ? ' <span class="pendente">bloqueado</span>' : '' ?></td>
          <td><?= e(date('d/m/Y H:i', strtotime((string) $u['criado_em']))) ?></td>
          <td><?= !empty($u['ultimo_login']) ? e(date('d/m/Y H:i', strtotime((string) $u['ultimo_login']))) : 'nunca' ?></td>
          <td><?= (int) $u['notas'] ?></td>
          <td><?= (int) $u['favoritos'] ?></td>
          <td><?= (int) $u['contribuicoes'] ?></td>
          <td>
            <?php if ($eh_voce): ?>
              <span class="texto-fraco">—</span>
            <?php else: ?>
              <form method="post" action="<?= e(u('admin/usuarios.php')) ?>" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <?php if ($eh_admin): ?>
                  <input type="hidden" name="acao" value="rebaixar">
                  <button type="submit" class="botao botao-secundario" onclick="return confirm('Rebaixar <?= e((string) $u['nome']) ?> para usuário comum?');">Rebaixar</button>
                <?php else: ?>
                  <input type="hidden" name="acao" value="promover">
                  <button type="submit" class="botao botao-secundario" onclick="return confirm('Promover <?= e((string) $u['nome']) ?> a admin do acervo?');">Promover a admin</button>
                <?php endif; ?>
              </form>
              <form method="post" action="<?= e(u('admin/usuarios.php')) ?>" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <?php if ($eh_bloqueado): ?>
                  <input type="hidden" name="acao" value="desbloquear">
                  <button type="submit" class="botao">Desbloquear</button>
                <?php else: ?>
                  <input type="hidden" name="acao" value="bloquear">
                  <button type="submit" class="botao botao-perigo" onclick="return confirm('Bloquear <?= e((string) $u['nome']) ?>? Ele não consegue mais entrar.');">Bloquear</button>
                <?php endif; ?>
              </form>
              <form method="post" action="<?= e(u('admin/usuarios.php')) ?>" style="display:inline" onsubmit="return confirm('Excluir <?= e((string) $u['nome']) ?>? Favoritos e notas dele serão apagados. Esta ação não tem volta.');">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="excluir">
                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <button type="submit" class="botao botao-perigo">Excluir</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($total_paginas > 1): ?>
    <nav class="paginacao" aria-label="Páginas de usuários">
      <?php if ($pagina_atual > 1): ?><a class="botao botao-secundario" href="<?= e(url_usuarios(['pagina' => $pagina_atual - 1])) ?>">← Anterior</a><?php endif; ?>
      <span>Página <?= $pagina_atual ?> de <?= $total_paginas ?></span>
      <?php if ($pagina_atual < $total_paginas): ?><a class="botao botao-secundario" href="<?= e(url_usuarios(['pagina' => $pagina_atual + 1])) ?>">Próxima →</a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>

<?php pagina_rodape(['assets/js/app.js']); ?>
