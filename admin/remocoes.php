<?php
/**
 * admin/remocoes.php — Pedidos de remoção do áudio (só admin).
 *
 * Qualquer visitante/usuário pode pedir a remoção de um áudio na página do
 * ponto (motivo + contato opcional). Os pedidos ficam aqui, com ponto,
 * motivo, contato, data e status (pendente/resolvido). Nada é apagado
 * automaticamente: enquanto o pedido está pendente, o admin pode
 * despublicar o ponto com um clique (status 'oculto') e depois marcar o
 * pedido como resolvido.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$mensagens = [];
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Recarregue a página.';
    } else {
        $acao = (string) ($_POST['acao'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        try {
            $stmt = db()->prepare('SELECT * FROM remocao_pedidos WHERE id = ?');
            $stmt->execute([$id]);
            $pedido = $stmt->fetch();
        } catch (PDOException $e) {
            $pedido = false;
        }
        if ($pedido === false || $pedido === null) {
            $erros[] = 'Pedido não encontrado.';
        } elseif ($acao === 'resolver') {
            $stmt = db()->prepare(
                "UPDATE remocao_pedidos SET status = 'resolvido', resolvido_em = NOW() WHERE id = ?"
            );
            $stmt->execute([$id]);
            $mensagens[] = 'Pedido #' . $id . ' marcado como resolvido.';
        } elseif ($acao === 'despublicar') {
            $stmt = db()->prepare("UPDATE pontos SET status = 'oculto' WHERE id = ?");
            $stmt->execute([(int) $pedido['ponto_id']]);
            $mensagens[] = 'Ponto #' . (int) $pedido['ponto_id'] . ' despublicado (oculto do catálogo). O pedido continua pendente até você marcá-lo como resolvido.';
        } elseif ($acao === 'reabrir') {
            $stmt = db()->prepare(
                "UPDATE remocao_pedidos SET status = 'pendente', resolvido_em = NULL WHERE id = ?"
            );
            $stmt->execute([$id]);
            $mensagens[] = 'Pedido #' . $id . ' reaberto como pendente.';
        }
    }
}

$pendentes = [];
$resolvidos = [];
try {
    $pendentes = db()->query(
        "SELECT r.*, p.titulo AS ponto_titulo, p.entidade AS ponto_entidade,
                u.nome AS pediu_nome
         FROM remocao_pedidos r
         JOIN pontos p ON p.id = r.ponto_id
         LEFT JOIN users u ON u.id = r.user_id
         WHERE r.status = 'pendente' ORDER BY r.criado_em ASC"
    )->fetchAll();
    $resolvidos = db()->query(
        "SELECT r.*, p.titulo AS ponto_titulo, p.entidade AS ponto_entidade,
                u.nome AS pediu_nome
         FROM remocao_pedidos r
         JOIN pontos p ON p.id = r.ponto_id
         LEFT JOIN users u ON u.id = r.user_id
         WHERE r.status = 'resolvido' ORDER BY r.resolvido_em DESC LIMIT 50"
    )->fetchAll();
} catch (PDOException $e) {
    $pendentes = [];
    $resolvidos = [];
}

pagina_topo('Admin — Pedidos de remoção', $user);
?>

<h1>Pedidos de remoção do áudio</h1>
<p class="subtitulo"><a href="<?= e(u('admin/index.php')) ?>">← Voltar ao acervo</a> · Pedidos feitos por visitantes e usuários na página do ponto. Nada é apagado automaticamente: avalie o pedido e, se for o caso, despublico o ponto com um clique e depois marque o pedido como resolvido.</p>

<?php foreach ($mensagens as $m): ?><p class="alerta-ok" role="status"><?= e($m) ?></p><?php endforeach; ?>
<?php foreach ($erros as $erro): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endforeach; ?>

<section aria-label="Pedidos pendentes">
  <h2>Pendentes (<?= count($pendentes) ?>)</h2>
  <?php if ($pendentes === []): ?>
    <p class="vazio">Nenhum pedido de remoção pendente.</p>
  <?php else: ?>
    <?php foreach ($pendentes as $r): ?>
      <article class="admin-ponto">
        <header>
          <strong>#<?= (int) $r['id'] ?> — <?= e((string) $r['ponto_titulo']) ?></strong>
          <span class="etiqueta"><?= e((string) $r['ponto_entidade']) ?></span>
          <span><?= e(date('d/m/Y H:i', strtotime((string) $r['criado_em']))) ?></span>
          <span>pedido por <?= $r['user_id'] !== null ? e((string) ($r['pediu_nome'] ?? 'usuário')) : 'visitante' ?></span>
          <?php if (!empty($r['contato'])): ?><span>contato: <?= e((string) $r['contato']) ?></span><?php endif; ?>
          <a href="<?= e(u('ponto.php?id=' . (int) $r['ponto_id'])) ?>">ver ponto</a>
          <a href="<?= e(u('admin/ponto-editar.php?id=' . (int) $r['ponto_id'])) ?>">editar ponto</a>
        </header>
        <p><strong>Motivo:</strong> <?= e((string) $r['motivo']) ?></p>
        <div class="admin-uploads">
          <form method="post" action="<?= e(u('admin/remocoes.php')) ?>" onsubmit="return confirm('Despublicar o ponto #<?= (int) $r['ponto_id'] ?> (ocultar do catálogo)?');">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="despublicar">
            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <button type="submit" class="botao botao-perigo">Despublicar ponto</button>
          </form>
          <form method="post" action="<?= e(u('admin/remocoes.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="resolver">
            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <button type="submit" class="botao">Marcar como resolvido</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<section aria-label="Pedidos resolvidos">
  <h2>Resolvidos (<?= count($resolvidos) ?>)</h2>
  <?php if ($resolvidos === []): ?>
    <p class="vazio">Nenhum pedido resolvido ainda.</p>
  <?php else: ?>
    <?php foreach ($resolvidos as $r): ?>
      <article class="admin-ponto">
        <header>
          <strong>#<?= (int) $r['id'] ?> — <?= e((string) $r['ponto_titulo']) ?></strong>
          <span><?= e(date('d/m/Y H:i', strtotime((string) $r['criado_em']))) ?></span>
          <span>resolvido em <?= e(date('d/m/Y H:i', strtotime((string) ($r['resolvido_em'] ?? $r['criado_em'])))) ?></span>
        </header>
        <p><strong>Motivo:</strong> <?= e((string) $r['motivo']) ?></p>
        <form method="post" action="<?= e(u('admin/remocoes.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="acao" value="reabrir">
          <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <button type="submit" class="botao botao-secundario">Reabrir pedido</button>
        </form>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<?php pagina_rodape(['assets/js/app.js']); ?>
