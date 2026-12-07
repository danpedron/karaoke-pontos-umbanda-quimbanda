<?php
/**
 * index.php — Catálogo de pontos.
 * Visitantes exploram o acervo; busca por título e filtro por entidade.
 * Favoritos e histórico só aparecem para quem está logado.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$user = current_user();
$q = trim((string) ($_GET['q'] ?? ''));
$entidade = trim((string) ($_GET['entidade'] ?? ''));

// --- Busca no banco (só pontos visíveis ao público) ---
$sql = 'SELECT * FROM pontos WHERE status <> :oculto';
$params = [':oculto' => 'oculto'];
if ($entidade !== '' && in_array($entidade, entidades(), true)) {
    $sql .= ' AND entidade = :entidade';
    $params[':entidade'] = $entidade;
}
if ($q !== '') {
    $sql .= ' AND titulo LIKE :q';
    $params[':q'] = '%' . $q . '%';
}
$sql .= ' ORDER BY id';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$pontos = $stmt->fetchAll();

// --- Favoritos do usuário logado ---
$favoritos = [];
if ($user !== null && $pontos !== []) {
    $ids = array_column($pontos, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT ponto_id FROM favoritos WHERE user_id = ? AND ponto_id IN ($placeholders)");
    $stmt->execute(array_merge([(int) $user['id']], $ids));
    $favoritos = array_column($stmt->fetchAll(), 'ponto_id');
}

// --- Histórico de notas (últimas 10, só logado) ---
$historico = [];
if ($user !== null) {
    $stmt = db()->prepare(
        'SELECT h.nota, h.afinacao, h.ritmo, h.criado_em, p.titulo, p.id AS ponto_id
         FROM historico_notas h JOIN pontos p ON p.id = h.ponto_id
         WHERE h.user_id = ? ORDER BY h.criado_em DESC LIMIT 10'
    );
    $stmt->execute([(int) $user['id']]);
    $historico = $stmt->fetchAll();
}

pagina_topo('Catálogo', $user);
?>

<h1>Pontos de Umbanda e Quimbanda</h1>
<p class="subtitulo">Escolha um ponto, acompanhe a letra sincronizada e cante junto. Visitantes exploram o acervo; <a href="<?= e(u('auth.php?a=register')) ?>">crie uma conta</a> para usar microfone, notas, favoritos e downloads offline.</p>

<form class="busca" method="get" action="<?= e(u('index.php')) ?>" role="search">
  <label class="sr-only" for="q">Buscar por título</label>
  <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Buscar por título do ponto...">
  <?php if ($entidade !== ''): ?>
    <input type="hidden" name="entidade" value="<?= e($entidade) ?>">
  <?php endif; ?>
  <button type="submit" class="botao">Buscar</button>
</form>

<nav class="filtros" aria-label="Filtrar por entidade">
  <a class="chip<?= $entidade === '' ? ' chip-ativo' : '' ?>" href="<?= e(u('index.php' . ($q !== '' ? '?q=' . rawurlencode($q) : ''))) ?>">Todas</a>
  <?php foreach (entidades() as $ent): ?>
    <a class="chip<?= $entidade === $ent ? ' chip-ativo' : '' ?>"
       href="<?= e(u('index.php?entidade=' . rawurlencode($ent) . ($q !== '' ? '&q=' . rawurlencode($q) : ''))) ?>"><?= e($ent) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($pontos === []): ?>
  <p class="vazio">Nenhum ponto encontrado com esses filtros. <a href="<?= e(u('index.php')) ?>">Ver todo o acervo</a>.</p>
<?php else: ?>
  <section class="grade" aria-label="Lista de pontos">
    <?php foreach ($pontos as $ponto): ?>
      <?php
        $tem_audio = !empty($ponto['audio_arquivo']);
        $tem_letra = !empty($ponto['ponto_arquivo']);
        $slug = entidade_slug((string) $ponto['entidade']);
        $eh_favorito = in_array((int) $ponto['id'], $favoritos, true);
      ?>
      <article class="cartao">
        <a class="cartao-imagem" href="<?= e(u('ponto.php?id=' . (int) $ponto['id'])) ?>">
          <img src="<?= e(u('assets/img/entidades/' . $slug . '.svg')) ?>" alt="Arte da linha de <?= e((string) $ponto['entidade']) ?>" loading="lazy">
        </a>
        <div class="cartao-corpo">
          <h2><a href="<?= e(u('ponto.php?id=' . (int) $ponto['id'])) ?>"><?= e((string) $ponto['titulo']) ?></a></h2>
          <p class="cartao-meta">
            <span class="etiqueta"><?= e((string) $ponto['entidade']) ?></span>
            <span class="linha"><?= e((string) $ponto['linha']) ?></span>
          </p>
          <p class="cartao-status">
            <?php if ($tem_audio): ?>
              <span class="ok">Áudio disponível</span>
            <?php else: ?>
              <span class="pendente">Áudio a enviar</span>
            <?php endif; ?>
            <?php if ($tem_letra): ?>
              <span class="ok">Letra disponível</span>
            <?php else: ?>
              <span class="pendente">Letra a enviar</span>
            <?php endif; ?>
            <?php if ($ponto['status'] === 'aguardando'): ?>
              <span class="pendente">Aguardando envio</span>
            <?php endif; ?>
          </p>
          <div class="cartao-acoes">
            <a class="botao" href="<?= e(u('ponto.php?id=' . (int) $ponto['id'])) ?>">Cantar</a>
            <?php if ($user !== null): ?>
              <button type="button" class="botao-favorito<?= $eh_favorito ? ' favorito-ativo' : '' ?>"
                      data-ponto-id="<?= (int) $ponto['id'] ?>"
                      aria-pressed="<?= $eh_favorito ? 'true' : 'false' ?>"
                      aria-label="Favoritar <?= e((string) $ponto['titulo']) ?>">
                <?= $eh_favorito ? '♥ Favorito' : '♡ Favoritar' ?>
              </button>
            <?php else: ?>
              <a class="botao-favorito" href="<?= e(u('auth.php?a=login')) ?>" aria-label="Entre para favoritar">♡ Favoritar</a>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<?php if ($user !== null && $historico !== []): ?>
  <section class="historico" aria-label="Meu histórico de notas">
    <h2>Minhas últimas notas</h2>
    <table class="tabela">
      <thead><tr><th>Ponto</th><th>Nota</th><th>Afinação</th><th>Ritmo</th><th>Data</th></tr></thead>
      <tbody>
        <?php foreach ($historico as $h): ?>
          <tr>
            <td><a href="<?= e(u('ponto.php?id=' . (int) $h['ponto_id'])) ?>"><?= e((string) $h['titulo']) ?></a></td>
            <td><?= e(number_format((float) $h['nota'], 1, ',', '.')) ?></td>
            <td><?= e(number_format((float) $h['afinacao'], 1, ',', '.')) ?></td>
            <td><?= e(number_format((float) $h['ritmo'], 1, ',', '.')) ?></td>
            <td><?= e(date('d/m/Y H:i', strtotime((string) $h['criado_em']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>
<?php endif; ?>

<?php pagina_rodape(['assets/js/app.js']); ?>
