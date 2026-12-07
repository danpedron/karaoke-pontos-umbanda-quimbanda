<?php
/**
 * index.php — Início, Buscar e Biblioteca, no estilo Spotify.
 * Home: "Mais Tocadas" (ranking por execuções), fileiras por entidade e
 * "Todos os pontos". Buscar: busca por título + filtro por entidade.
 * Biblioteca: favoritos e histórico de notas (só logado).
 * Visitantes exploram o acervo; favoritos, histórico e downloads exigem login.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$user = current_user();
$q = trim((string) ($_GET['q'] ?? ''));
$entidade = trim((string) ($_GET['entidade'] ?? ''));
$view = (string) ($_GET['view'] ?? '');

$eh_busca = $view === 'buscar' || $q !== '' || $entidade !== '';
$eh_biblioteca = $view === 'biblioteca' && !$eh_busca;

// --- Pontos visíveis ao público ---
// Só entram os completos (áudio + letra + sincronismo) e aprovados; os
// incompletos ficam ocultos para visitantes e usuários comuns. O admin vê
// todos, com o selo de incompleto/rascunho (ver ponto_visivel_para).
$stmt = db()->prepare('SELECT * FROM pontos WHERE status <> :oculto ORDER BY id');
$stmt->execute([':oculto' => 'oculto']);
$todos = pontos_visiveis($stmt->fetchAll(), $user);

// --- Ranking: Top 10 por execuções (derivado dos pontos visíveis) ---
$por_plays = $todos;
usort($por_plays, static fn ($a, $b) => ((int) $b['plays'] <=> (int) $a['plays'])
    ?: ((int) $a['id'] <=> (int) $b['id']));
$ranking = array_slice($por_plays, 0, 10);
$total_plays = array_sum(array_map(static fn ($p) => (int) $p['plays'], $todos));

// --- Ranking de cantores: melhor nota de cada usuário em cada ponto ---
// Só performances reais registradas em historico_notas; vazio se ninguém cantou ainda.
$cantores = db()->query(
    'SELECT u.nome AS cantor, p.titulo AS ponto, p.id AS ponto_id,
            h.nota, h.afinacao, h.ritmo, h.criado_em
     FROM historico_notas h
     JOIN users u ON u.id = h.user_id
     JOIN pontos p ON p.id = h.ponto_id
     WHERE h.id IN (
         SELECT MIN(h2.id) FROM historico_notas h2
         WHERE h2.nota = (
             SELECT MAX(h3.nota) FROM historico_notas h3
             WHERE h3.user_id = h2.user_id AND h3.ponto_id = h2.ponto_id
         )
         GROUP BY h2.user_id, h2.ponto_id
     )
     ORDER BY h.nota DESC, h.criado_em ASC
     LIMIT 10'
)->fetchAll();
// O ranking de cantores não pode apontar para ponto que o público não vê:
// filtra fora as performances de pontos incompletos ou pendentes (o admin
// continua vendo todas).
if (!is_admin_user($user)) {
    $cantores = array_values(array_filter($cantores, static function ($c) {
        $p = buscar_ponto((int) $c['ponto_id']);
        return $p !== null && ponto_visivel_para($p);
    }));
}

// --- Capas: primeira imagem vinculada de cada ponto (biblioteca) ---
$capas = primeiras_imagens_pontos(array_column($todos, 'id'));

// --- Favoritos do usuário logado ---
$favoritos = [];
if ($user !== null && $todos !== []) {
    $ids = array_column($todos, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT ponto_id FROM favoritos WHERE user_id = ? AND ponto_id IN ($placeholders)");
    $stmt->execute(array_merge([(int) $user['id']], $ids));
    $favoritos = array_column($stmt->fetchAll(), 'ponto_id');
}

// --- Pontos filtrados (busca) ---
$filtrados = $todos;
if ($entidade !== '' && in_array($entidade, entidades(), true)) {
    $filtrados = array_values(array_filter(
        $filtrados,
        static fn ($p) => $p['entidade'] === $entidade
    ));
}
if ($q !== '') {
    $filtrados = array_values(array_filter(
        $filtrados,
        static fn ($p) => mb_stripos((string) $p['titulo'], $q, 0, 'UTF-8') !== false
    ));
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

/** Texto de execuções: "1 execução", "12 execuções". */
function texto_plays(int $n): string
{
    return $n === 1 ? '1 execução' : $n . ' execuções';
}

/** Card de ponto no estilo Spotify (capa, botão de play, título, entidade).
 * $capas: mapa ponto_id => URL da primeira imagem vinculada na biblioteca;
 * sem imagem vinculada, a capa é a arte da entidade. */
function spot_card(array $ponto, ?array $user, array $favoritos, array $capas = []): void
{
    $tem_audio = !empty($ponto['audio_arquivo']);
    $tem_letra = !empty($ponto['ponto_arquivo']);
    $comp = ponto_completude($ponto);
    $slug = entidade_slug((string) $ponto['entidade']);
    $capa = $capas[(int) $ponto['id']]
        ?? u('assets/img/entidades/' . $slug . '.svg');
    $eh_favorito = in_array((int) $ponto['id'], $favoritos, true);
    $plays = (int) ($ponto['plays'] ?? 0);
    ?>
    <article class="spot-card">
      <div class="spot-capa">
        <a href="<?= e(u('ponto.php?id=' . (int) $ponto['id'])) ?>" tabindex="-1">
          <img src="<?= e($capa) ?>" alt="Arte da linha de <?= e((string) $ponto['entidade']) ?>" loading="lazy">
        </a>
        <button type="button" class="spot-play" data-play-id="<?= (int) $ponto['id'] ?>"
                aria-label="Tocar <?= e((string) $ponto['titulo']) ?>" <?= $tem_audio ? '' : 'disabled' ?>>▶</button>
      </div>
      <h3><a href="<?= e(u('ponto.php?id=' . (int) $ponto['id'])) ?>"><?= e((string) $ponto['titulo']) ?></a></h3>
      <p class="spot-meta"><?= e((string) $ponto['entidade']) ?> · <span data-plays-for="<?= (int) $ponto['id'] ?>"><?= e(texto_plays($plays)) ?></span></p>
      <p class="spot-status">
        <?php if ($tem_audio): ?><span class="ok">Áudio disponível</span>
        <?php else: ?><span class="pendente">Áudio a enviar</span><?php endif; ?>
        <?php if ($tem_letra): ?><span class="ok">Letra disponível</span>
        <?php else: ?><span class="pendente">Letra a enviar</span><?php endif; ?>
        <?php if ($user !== null && is_admin_user($user) && !$comp['completo']): ?>
          <span class="pendente">Rascunho — <?= e(implode(', ', ponto_completude_rotulos($comp))) ?> (oculto do público)</span>
        <?php endif; ?>
      </p>
      <div class="spot-acoes">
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
    </article>
    <?php
}

$titulo_pagina = $eh_biblioteca ? 'Biblioteca' : ($eh_busca ? 'Buscar' : 'Início');
pagina_topo($titulo_pagina, $user);
?>

<?php if ($eh_biblioteca): ?>
  <h1>Biblioteca</h1>
  <?php if ($user === null): ?>
    <p class="subtitulo"><a href="<?= e(u('auth.php?a=login')) ?>">Entre na sua conta</a> para ver seus favoritos, seu histórico de notas e seus downloads offline.</p>
  <?php else: ?>
    <section id="favoritos" aria-label="Meus favoritos">
      <h2>Meus favoritos</h2>
      <?php
        $pontos_fav = array_values(array_filter(
            $todos,
            static fn ($p) => in_array((int) $p['id'], $favoritos, true)
        ));
      ?>
      <?php if ($pontos_fav === []): ?>
        <p class="vazio">Você ainda não favoritou nenhum ponto. Toque no ♡ de um ponto para guardá-lo aqui.</p>
      <?php else: ?>
        <div class="grade">
          <?php foreach ($pontos_fav as $ponto) { spot_card($ponto, $user, $favoritos, $capas); } ?>
        </div>
      <?php endif; ?>
    </section>
    <?php if ($historico !== []): ?>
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
    <?php else: ?>
      <p class="vazio">Nenhuma nota registrada ainda — cante um ponto com o microfone e sua nota aparece aqui.</p>
    <?php endif; ?>
  <?php endif; ?>

<?php elseif ($eh_busca): ?>
  <h1>Buscar</h1>
  <form class="busca busca-grande" method="get" action="<?= e(u('index.php')) ?>" role="search">
    <label class="sr-only" for="q">Buscar por título</label>
    <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Buscar por título do ponto...">
    <?php if ($entidade !== ''): ?>
      <input type="hidden" name="entidade" value="<?= e($entidade) ?>">
    <?php endif; ?>
    <button type="submit" class="botao">Buscar</button>
  </form>

  <nav class="filtros" aria-label="Filtrar por entidade">
    <a class="chip<?= $entidade === '' ? ' chip-ativo' : '' ?>" href="<?= e(u('index.php?view=buscar' . ($q !== '' ? '&q=' . rawurlencode($q) : ''))) ?>">Todas</a>
    <?php foreach (entidades() as $ent): ?>
      <a class="chip<?= $entidade === $ent ? ' chip-ativo' : '' ?>"
         href="<?= e(u('index.php?entidade=' . rawurlencode($ent) . ($q !== '' ? '&q=' . rawurlencode($q) : ''))) ?>"><?= e($ent) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($filtrados === []): ?>
    <p class="vazio">Nenhum ponto encontrado com esses filtros. <a href="<?= e(u('index.php')) ?>">Ver todo o acervo</a>.</p>
  <?php else: ?>
    <div class="grade" aria-label="Resultados da busca">
      <?php foreach ($filtrados as $ponto) { spot_card($ponto, $user, $favoritos, $capas); } ?>
    </div>
  <?php endif; ?>

<?php else: ?>
  <h1>Boa gira, <?= $user !== null ? e($user['nome']) : 'visitante' ?></h1>
  <p class="subtitulo">Escolha um ponto, acompanhe a letra sincronizada e cante junto. Visitantes exploram o acervo; <a href="<?= e(u('auth.php?a=register')) ?>">crie uma conta</a> para usar microfone, notas, favoritos e downloads offline.</p>

  <section class="ranking" aria-label="Mais tocadas">
    <h2>Mais Tocadas</h2>
    <?php if ($total_plays === 0): ?>
      <p class="ranking-vazio">Ainda sem execuções registradas — toque um ponto e seja o primeiro a entrar no ranking.</p>
    <?php endif; ?>
    <div class="ranking-lista">
      <?php foreach ($ranking as $pos => $ponto): ?>
        <?php
          $slug = entidade_slug((string) $ponto['entidade']);
          $tem_audio = !empty($ponto['audio_arquivo']);
          $plays = (int) ($ponto['plays'] ?? 0);
        ?>
        <div class="rank-row">
          <span class="rank-posicao"><?= $pos + 1 ?></span>
          <a class="rank-capa" href="<?= e(u('ponto.php?id=' . (int) $ponto['id'])) ?>">
            <img src="<?= e($capas[(int) $ponto['id']] ?? u('assets/img/entidades/' . $slug . '.svg')) ?>" alt="" loading="lazy">
          </a>
          <div class="rank-titulo">
            <a href="<?= e(u('ponto.php?id=' . (int) $ponto['id'])) ?>"><?= e((string) $ponto['titulo']) ?></a>
            <div class="rank-entidade"><?= e((string) $ponto['entidade']) ?></div>
          </div>
          <span class="rank-plays" data-plays-for="<?= (int) $ponto['id'] ?>"><?= e(texto_plays($plays)) ?></span>
          <button type="button" class="rank-play" data-play-id="<?= (int) $ponto['id'] ?>"
                  aria-label="Tocar <?= e((string) $ponto['titulo']) ?>" <?= $tem_audio ? '' : 'disabled' ?>>▶</button>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="ranking" aria-label="Melhores cantores">
    <h2>Melhores cantores</h2>
    <?php if ($cantores === []): ?>
      <p class="ranking-vazio">Ainda ninguém cantou com o microfone — seja o primeiro: cante um ponto até o fim e sua nota entra aqui.</p>
    <?php else: ?>
      <div class="ranking-lista">
        <?php foreach ($cantores as $pos => $c): ?>
          <div class="rank-row rank-cantor">
            <span class="rank-posicao"><?= $pos + 1 ?></span>
            <div class="rank-titulo">
              <span><?= e((string) $c['cantor']) ?></span>
              <div class="rank-entidade"><a href="<?= e(u('ponto.php?id=' . (int) $c['ponto_id'])) ?>"><?= e((string) $c['ponto']) ?></a></div>
            </div>
            <span class="rank-plays"><?= e(number_format((float) $c['nota'], 1, ',', '.')) ?> / 100</span>
            <span class="rank-entidade">Afinação <?= e(number_format((float) $c['afinacao'], 0, ',', '.')) ?> · Ritmo <?= e(number_format((float) $c['ritmo'], 0, ',', '.')) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php
    // Fileiras por entidade, na ordem da home (Oxalá primeiro, Geral e Iemanjá por último).
    $ordem_home = ['Oxalá', 'Oxum', 'Iansã', 'Ogum', 'Preto-Velho', 'Caboclo', 'Geral', 'Iemanjá'];
    foreach ($ordem_home as $ent):
        $da_entidade = array_values(array_filter(
            $todos,
            static fn ($p) => $p['entidade'] === $ent
        ));
        if ($da_entidade === []) { continue; }
  ?>
    <section class="fileira-secao" aria-label="Pontos de <?= e($ent) ?>">
      <div class="fileira-cabecalho">
        <h2><?= e($ent) ?></h2>
        <a href="<?= e(u('index.php?entidade=' . rawurlencode($ent))) ?>">Ver tudo</a>
      </div>
      <div class="fileira">
        <?php foreach ($da_entidade as $ponto) { spot_card($ponto, $user, $favoritos, $capas); } ?>
      </div>
    </section>
  <?php endforeach; ?>

  <section class="fileira-secao" aria-label="Todos os pontos">
    <div class="fileira-cabecalho">
      <h2>Todos os pontos</h2>
      <a href="<?= e(u('index.php?view=buscar')) ?>">Buscar</a>
    </div>
    <div class="grade">
      <?php foreach ($todos as $ponto) { spot_card($ponto, $user, $favoritos, $capas); } ?>
    </div>
  </section>
<?php endif; ?>

<?php pagina_rodape(['assets/js/app.js']); ?>
