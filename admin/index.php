<?php
/**
 * admin/index.php — Administração do acervo (só is_admin): LISTAGEM.
 *
 * Aqui só se vê a lista de pontos e as contribuições pendentes de membros.
 * Criar e editar ponto acontece na tela exclusiva admin/ponto-editar.php —
 * nada de formulário embutido no meio da lista (o problema antigo: ao
 * enviar, a página voltava o scroll para o topo e o Dan já sobrescreveu
 * letra e áudio sem perceber). A única ação desta página é excluir um
 * ponto (com confirmação) e aprovar/rejeitar contribuições pendentes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/uploads.php';

$user = require_admin();
$mensagens = [];
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Recarregue a página.';
    } else {
        $acao = (string) ($_POST['acao'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        $ponto = $id > 0 ? buscar_ponto($id) : null;

        if ($acao === 'excluir') {
            if ($ponto === null) {
                $erros[] = 'Ponto não encontrado.';
            } else {
                foreach (['audio_arquivo' => AUDIO_DIR, 'ponto_arquivo' => PONTO_DIR] as $campo => $dir) {
                    if (!empty($ponto[$campo])) {
                        $arq = $dir . '/' . basename((string) $ponto[$campo]);
                        if (is_file($arq)) {
                            backup_arquivo($arq);
                            unlink($arq);
                        }
                    }
                }
                $stmt = db()->prepare('DELETE FROM pontos WHERE id = ?');
                $stmt->execute([$id]);
                header('Location: ' . u('admin/index.php?ok=' . rawurlencode('Ponto #' . $id . ' excluído (arquivos guardados como backup).')));
                exit;
            }
        }

        if ($acao === 'aprovar_contribuicao' || $acao === 'rejeitar_contribuicao') {
            if ($ponto === null) {
                $erros[] = 'Ponto não encontrado.';
            } elseif (($ponto['contribuicao_status'] ?? 'aprovado') === 'aprovado' && $acao === 'aprovar_contribuicao') {
                $erros[] = 'Esta contribuição já está aprovada.';
            } else {
                $motivo = trim((string) ($_POST['motivo'] ?? ''));
                if (mb_strlen($motivo, 'UTF-8') > 500) {
                    $motivo = mb_substr($motivo, 0, 500, 'UTF-8');
                }
                if ($acao === 'aprovar_contribuicao') {
                    $stmt = db()->prepare(
                        "UPDATE pontos SET contribuicao_status = 'aprovado', contribuicao_motivo = NULL WHERE id = ?"
                    );
                    $stmt->execute([$id]);
                    $mensagens[] = 'Contribuição do ponto #' . $id . ' aprovada. Ele aparece no catálogo público quando estiver completo (áudio + letra + sincronismo).';
                } else {
                    $stmt = db()->prepare(
                        "UPDATE pontos SET contribuicao_status = 'rejeitado', contribuicao_motivo = ? WHERE id = ?"
                    );
                    $stmt->execute([$motivo !== '' ? $motivo : null, $id]);
                    $mensagens[] = 'Contribuição do ponto #' . $id . ' rejeitada. O ponto continua oculto do público.';
                }
            }
        }
    }
}

if (($_GET['ok'] ?? '') !== '') {
    $mensagens[] = (string) $_GET['ok'];
}
if (($_GET['erro'] ?? '') !== '') {
    $erros[] = (string) $_GET['erro'];
}

$pontos = db()->query('SELECT * FROM pontos ORDER BY id')->fetchAll();

// Contribuições pendentes de membros (separadas da lista, com quem enviou).
// A coluna pode não existir antes da migration 003 — nesse caso, lista vazia.
$pendentes = [];
$rejeitadas = [];
try {
    $pendentes = db()->query(
        "SELECT p.*, u.nome AS contribuidor_nome, u.email AS contribuidor_email
         FROM pontos p LEFT JOIN users u ON u.id = p.contribuido_por
         WHERE p.contribuicao_status = 'pendente' ORDER BY p.id"
    )->fetchAll();
    $rejeitadas = db()->query(
        "SELECT p.*, u.nome AS contribuidor_nome, u.email AS contribuidor_email
         FROM pontos p LEFT JOIN users u ON u.id = p.contribuido_por
         WHERE p.contribuicao_status = 'rejeitado' ORDER BY p.id"
    )->fetchAll();
} catch (PDOException $e) {
    $pendentes = [];
    $rejeitadas = [];
}

// Pedidos de remoção pendentes (só o total, para o atalho).
$remocoes_pendentes = 0;
try {
    $remocoes_pendentes = (int) (db()->query(
        "SELECT COUNT(*) FROM remocao_pedidos WHERE status = 'pendente'"
    )->fetchColumn() ?? 0);
} catch (PDOException $e) {
    $remocoes_pendentes = 0;
}

// Resumo para o topo: usuários, cadastros recentes, plays e pendências.
// Tudo com dados reais; se uma tabela nova ainda não existir, mostra 0.
$resumo = ['usuarios' => 0, 'novos_7d' => 0, 'plays' => 0, 'contribuicoes_pendentes' => count($pendentes)];
try {
    $resumo['usuarios'] = (int) (db()->query('SELECT COUNT(*) FROM users')->fetchColumn() ?? 0);
    $resumo['novos_7d'] = (int) (db()->query(
        "SELECT COUNT(*) FROM users WHERE criado_em >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)"
    )->fetchColumn() ?? 0);
    $resumo['plays'] = (int) (db()->query('SELECT COALESCE(SUM(plays), 0) FROM pontos')->fetchColumn() ?? 0);
} catch (PDOException $e) {
    // Mantém os zeros — o resumo é secundário e não pode derrubar a lista.
}

pagina_topo('Admin — Acervo', $user);
?>

<h1>Administração do acervo</h1>
<p class="subtitulo">Listagem dos pontos. Para criar ou editar, use a tela exclusiva de cada ponto — lá ficam dados, áudio, letra, imagens e créditos. Pontos incompletos (sem áudio, sem letra ou sem sincronismo) ficam ocultos do catálogo público e aparecem aqui com o selo "Rascunho". As imagens do karaokê ficam na <a href="<?= e(u('admin/imagens.php')) ?>">Biblioteca de imagens</a>.</p>
<section aria-label="Resumo">
  <div class="estat-cards">
    <div class="estat-card"><strong><?= $resumo['usuarios'] ?></strong><span>usuários cadastrados</span><a href="<?= e(u('admin/usuarios.php')) ?>">Gerenciar usuários →</a></div>
    <div class="estat-card"><strong><?= $resumo['novos_7d'] ?></strong><span>novos nos últimos 7 dias</span><a href="<?= e(u('admin/estatisticas.php')) ?>">Ver estatísticas →</a></div>
    <div class="estat-card"><strong><?= $resumo['plays'] ?></strong><span>execuções no total</span><a href="<?= e(u('admin/estatisticas.php')) ?>">Mais tocadas →</a></div>
    <div class="estat-card"><strong><?= $resumo['contribuicoes_pendentes'] ?></strong><span>contribuições pendentes</span><a href="#contribuicoes-pendentes">Revisar abaixo ↓</a></div>
    <div class="estat-card"><strong><?= $remocoes_pendentes ?></strong><span>pedidos de remoção pendentes</span><a href="<?= e(u('admin/remocoes.php')) ?>">Ver remoções →</a></div>
  </div>
</section>
<p>
  <a class="botao" href="<?= e(u('admin/ponto-editar.php')) ?>">＋ Novo ponto</a>
  <a class="botao botao-secundario" href="<?= e(u('admin/usuarios.php')) ?>">Usuários</a>
  <a class="botao botao-secundario" href="<?= e(u('admin/estatisticas.php')) ?>">Estatísticas</a>
  <a class="botao botao-secundario" href="<?= e(u('admin/remocoes.php')) ?>">Pedidos de remoção<?= $remocoes_pendentes > 0 ? ' (' . $remocoes_pendentes . ' pendente(s))' : '' ?></a>
</p>

<?php foreach ($mensagens as $m): ?><p class="alerta-ok" role="status"><?= e($m) ?></p><?php endforeach; ?>
<?php foreach ($erros as $erro): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endforeach; ?>

<section id="contribuicoes-pendentes" aria-label="Contribuições pendentes">
  <h2>Contribuições de membros — pendentes (<?= count($pendentes) ?>)</h2>
  <?php if ($pendentes === []): ?>
    <p class="vazio">Nenhuma contribuição aguardando aprovação. Membros logados podem enviar pontos em <a href="<?= e(u('contribuir.php')) ?>">Contribuir</a>.</p>
  <?php else: ?>
    <?php foreach ($pendentes as $p): ?>
      <?php $comp_p = ponto_completude($p); ?>
      <article class="admin-ponto">
        <header>
          <strong>#<?= (int) $p['id'] ?> — <?= e((string) $p['titulo']) ?></strong>
          <span class="etiqueta"><?= e((string) $p['entidade']) ?></span>
          <span class="pendente">contribuição pendente</span>
          <span>enviada por <?= e((string) ($p['contribuidor_nome'] ?? 'usuário removido')) ?><?= !empty($p['contribuidor_email']) ? ' (' . e((string) $p['contribuidor_email']) . ')' : '' ?></span>
          <span class="<?= $comp_p['tem_audio'] ? 'ok' : 'pendente' ?>">áudio: <?= $comp_p['tem_audio'] ? 'sim' : 'a enviar' ?></span>
          <span class="<?= $comp_p['tem_letra'] ? 'ok' : 'pendente' ?>">letra: <?= $comp_p['tem_letra'] ? 'sim' : 'a enviar' ?></span>
          <span class="<?= $comp_p['tem_sincronismo'] ? 'ok' : 'pendente' ?>">sincronismo: <?= $comp_p['tem_sincronismo'] ? 'sim' : 'a enviar' ?></span>
          <?php if (!empty($p['credito_autor'])): ?><span>créditos: <?= e((string) $p['credito_autor']) ?></span><?php endif; ?>
          <a href="<?= e(u('admin/ponto-editar.php?id=' . (int) $p['id'])) ?>">abrir para revisar</a>
        </header>
        <div class="admin-uploads">
          <form method="post" action="<?= e(u('admin/index.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="aprovar_contribuicao">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <button type="submit" class="botao">Aprovar</button>
          </form>
          <form class="formulario form-linha" method="post" action="<?= e(u('admin/index.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="rejeitar_contribuicao">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <label>Motivo (opcional) <input type="text" name="motivo" maxlength="500"></label>
            <button type="submit" class="botao botao-perigo">Rejeitar</button>
          </form>
        </div>
        <?php if (!$comp_p['completo']): ?>
          <p class="aviso">Aprovada, esta contribuição ainda fica oculta do público até ter áudio + letra + sincronismo — complete na tela de edição.</p>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
  <?php if ($rejeitadas !== []): ?>
    <details>
      <summary>Contribuições rejeitadas (<?= count($rejeitadas) ?>)</summary>
      <?php foreach ($rejeitadas as $p): ?>
        <p>#<?= (int) $p['id'] ?> — <?= e((string) $p['titulo']) ?> (<?= e((string) ($p['contribuidor_nome'] ?? 'usuário removido')) ?>)
          <?= !empty($p['contribuicao_motivo']) ? ' — motivo: ' . e((string) $p['contribuicao_motivo']) : '' ?>
          <a href="<?= e(u('admin/ponto-editar.php?id=' . (int) $p['id'])) ?>">revisar</a>
        </p>
      <?php endforeach; ?>
    </details>
  <?php endif; ?>
</section>

<section aria-label="Lista de pontos">
  <h2>Pontos (<?= count($pontos) ?>)</h2>
  <?php if ($pontos === []): ?>
    <p class="vazio">Nenhum ponto cadastrado.</p>
  <?php else: ?>
    <?php foreach ($pontos as $p): ?>
      <?php $comp = ponto_completude($p); ?>
      <article class="admin-ponto">
        <header>
          <strong>#<?= (int) $p['id'] ?> — <?= e((string) $p['titulo']) ?></strong>
          <span class="etiqueta"><?= e((string) $p['entidade']) ?></span>
          <span class="linha"><?= e((string) $p['linha']) ?></span>
          <span class="<?= $p['status'] === 'publicado' ? 'ok' : 'pendente' ?>">status: <?= e((string) $p['status']) ?></span>
          <span class="<?= $comp['tem_audio'] ? 'ok' : 'pendente' ?>">áudio: <?= $comp['tem_audio'] ? 'sim' : 'a enviar' ?></span>
          <span class="<?= $comp['tem_letra'] ? 'ok' : 'pendente' ?>">letra: <?= $comp['tem_letra'] ? 'sim' : 'a enviar' ?></span>
          <span class="<?= $comp['tem_sincronismo'] ? 'ok' : 'pendente' ?>">sincronismo: <?= $comp['tem_sincronismo'] ? 'sim' : 'a enviar' ?></span>
          <?php if ($comp['completo']): ?>
            <span class="ok">completo — visível no catálogo</span>
          <?php else: ?>
            <span class="pendente">Rascunho — <?= e(implode(', ', ponto_completude_rotulos($comp))) ?> (oculto do público)</span>
          <?php endif; ?>
          <?php if (!empty($p['contribuido_por'])): ?>
            <span>contribuição: <?= e((string) ($p['contribuicao_status'] ?? 'aprovado')) ?></span>
          <?php endif; ?>
          <span><?= (int) ($p['plays'] ?? 0) ?> execuções</span>
        </header>
        <div class="admin-uploads">
          <a class="botao" href="<?= e(u('admin/ponto-editar.php?id=' . (int) $p['id'])) ?>">Editar</a>
          <a class="botao botao-secundario" href="<?= e(u('ponto.php?id=' . (int) $p['id'])) ?>">Ver</a>
          <a class="botao botao-secundario" href="<?= e(u('editor/index.php?id=' . (int) $p['id'])) ?>">Editor</a>
          <form method="post" action="<?= e(u('admin/index.php')) ?>" onsubmit="return confirm('Excluir o ponto #<?= (int) $p['id'] ?> e seus arquivos? Uma cópia fica guardada como backup.');">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="excluir">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <button type="submit" class="botao botao-perigo">Excluir</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<?php pagina_rodape(['assets/js/app.js']); ?>
