<?php
/**
 * ponto.php — Tela de karaokê de um ponto.
 * Player com letra sincronizada (parse do .ponto), imagens da entidade em
 * sequência, download offline (só logado) e canto com microfone + nota
 * (só logado e só quando houver áudio).
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/ponto_parser.php';

$user = current_user();
$id = (int) ($_GET['id'] ?? 0);
$ponto = $id > 0 ? buscar_ponto($id) : null;

// Ponto oculto (despublicado) só aparece para o admin.
if ($ponto === null || ((string) $ponto['status'] === 'oculto' && !is_admin_user($user))) {
    http_response_code(404);
    pagina_topo('Ponto não encontrado', $user);
    echo '<p class="vazio">Ponto não encontrado ou indisponível. <a href="' . e(u('index.php')) . '">Voltar ao catálogo</a>.</p>';
    pagina_rodape(['assets/js/app.js']);
    exit;
}

$parse = null;
if (!empty($ponto['ponto_arquivo'])) {
    $parse = ponto_parse_arquivo(PONTO_DIR . '/' . basename((string) $ponto['ponto_arquivo']));
}
$linhas = $parse !== null ? $parse['linhas'] : [];
$tem_audio = !empty($ponto['audio_arquivo'])
    && is_file(AUDIO_DIR . '/' . basename((string) $ponto['audio_arquivo']));
$tem_letra = $linhas !== [];
$audio_url = $tem_audio
    ? u('data/audio/' . rawurlencode(basename((string) $ponto['audio_arquivo'])))
    : null;
$slug = entidade_slug((string) $ponto['entidade']);
$imagens = [
    u('assets/img/entidades/' . $slug . '.svg'),
    u('assets/img/entidades/' . $slug . '-fundo.svg'),
];

// Favorito atual (só logado).
$eh_favorito = false;
if ($user !== null) {
    $stmt = db()->prepare('SELECT 1 FROM favoritos WHERE user_id = ? AND ponto_id = ?');
    $stmt->execute([(int) $user['id'], $id]);
    $eh_favorito = (bool) $stmt->fetch();
}

// Dados que o karaoke.js precisa (JSON seguro dentro do <script>).
$dados_js = [
    'pontoId'   => $id,
    'basePath'  => BASE_PATH,
    'csrfToken' => csrf_token(),
    'logado'    => $user !== null,
    'temAudio'  => $tem_audio,
    'audioUrl'  => $audio_url,
    'titulo'    => (string) $ponto['titulo'],
    'linhas'    => $linhas,
    'imagens'   => $imagens,
    'pontoUrl'  => $tem_letra && !empty($ponto['ponto_arquivo'])
        ? u('data/pontos/' . rawurlencode(basename((string) $ponto['ponto_arquivo']))) : null,
];

pagina_topo((string) $ponto['titulo'], $user);
?>

<p class="migalha"><a href="<?= e(u('index.php')) ?>">← Catálogo</a></p>

<article class="karaoke">
  <header class="karaoke-cabecalho">
    <div>
      <h1><?= e((string) $ponto['titulo']) ?></h1>
      <p class="cartao-meta">
        <span class="etiqueta"><?= e((string) $ponto['entidade']) ?></span>
        <span class="linha"><?= e((string) $ponto['linha']) ?></span>
        <?php if ($tem_audio): ?><span class="ok">Áudio disponível</span>
        <?php else: ?><span class="pendente">Áudio a enviar</span><?php endif; ?>
        <?php if ($tem_letra): ?><span class="ok">Letra disponível</span>
        <?php else: ?><span class="pendente">Letra a enviar</span><?php endif; ?>
      </p>
    </div>
    <?php if ($user !== null): ?>
      <button type="button" class="botao-favorito<?= $eh_favorito ? ' favorito-ativo' : '' ?>"
              data-ponto-id="<?= $id ?>" aria-pressed="<?= $eh_favorito ? 'true' : 'false' ?>">
        <?= $eh_favorito ? '♥ Favorito' : '♡ Favoritar' ?>
      </button>
    <?php endif; ?>
  </header>

  <figure class="slideshow" aria-label="Imagens da linha de <?= e((string) $ponto['entidade']) ?>">
    <img id="slide-a" src="<?= e($imagens[0]) ?>" alt="Arte da linha de <?= e((string) $ponto['entidade']) ?>">
    <img id="slide-b" src="<?= e($imagens[1]) ?>" alt="" aria-hidden="true" class="slide-oculto">
  </figure>

  <section class="player" aria-label="Player do ponto">
    <?php if ($tem_audio): ?>
      <audio id="player-audio" src="<?= e($audio_url) ?>" preload="metadata"></audio>
      <div class="player-controles">
        <button type="button" id="btn-play" class="botao botao-grande">▶ Tocar</button>
        <button type="button" id="btn-reiniciar" class="botao botao-secundario">↺ Reiniciar</button>
      </div>
      <div class="player-progresso">
        <span id="tempo-atual">0:00</span>
        <label class="sr-only" for="barra-progresso">Progresso do áudio</label>
        <input type="range" id="barra-progresso" min="0" max="1000" value="0" step="1">
        <span id="tempo-total">0:00</span>
      </div>
    <?php else: ?>
      <p class="aviso">O áudio deste ponto ainda não foi enviado. Assim que o áudio chegar, o player, o canto com microfone e a nota ficam disponíveis.</p>
    <?php endif; ?>
  </section>

  <section class="acoes-ponto">
    <?php if ($user !== null): ?>
      <button type="button" id="btn-offline" class="botao" data-ponto-id="<?= $id ?>">Baixar para offline</button>
      <span id="status-offline" class="status-offline" role="status"></span>
    <?php else: ?>
      <a class="botao" href="<?= e(u('auth.php?a=login')) ?>">Entre para baixar offline</a>
    <?php endif; ?>
  </section>

  <section class="microfone" aria-label="Cantar com microfone">
    <h2>Cantar com microfone</h2>
    <?php if (!$tem_audio): ?>
      <p class="aviso">O canto com microfone e a nota aguardam o áudio deste ponto. Sem o áudio original não há referência de afinação e ritmo para avaliar — e o app não inventa nota.</p>
    <?php elseif ($user === null): ?>
      <p class="aviso"><a href="<?= e(u('auth.php?a=login')) ?>">Entre na sua conta</a> para cantar com o microfone e guardar sua nota no histórico.</p>
    <?php else: ?>
      <p>Toque o áudio, cante junto e depois encerre para ver sua nota de afinação e ritmo.</p>
      <div class="mic-controles">
        <button type="button" id="btn-mic" class="botao">🎤 Começar a cantar</button>
        <button type="button" id="btn-encerrar" class="botao botao-secundario" disabled>Encerrar e ver minha nota</button>
      </div>
      <p class="mic-ao-vivo" id="mic-ao-vivo" aria-live="polite">Microfone desligado.</p>
      <div id="resultado-nota" class="resultado-nota" hidden></div>
    <?php endif; ?>
  </section>

  <section class="letra" aria-label="Letra do ponto">
    <h2>Letra</h2>
    <?php if (!$tem_letra): ?>
      <p class="vazio">Letra a enviar — este ponto ainda não tem arquivo de letra sincronizada.</p>
    <?php else: ?>
      <div id="letra-linhas">
        <?php foreach ($linhas as $i => $linha): ?>
          <p class="linha-letra<?= ($linha['tempo'] === null) ? ' linha-sem-tempo' : '' ?>"
             data-indice="<?= $i ?>"
             data-tempo="<?= $linha['tempo'] === null ? '' : e(number_format((float) $linha['tempo'], 2, '.', '')) ?>"><?= e((string) $linha['texto']) ?></p>
        <?php endforeach; ?>
      </div>
      <p class="letra-nota">A linha atual fica destacada enquanto o áudio toca.</p>
    <?php endif; ?>
  </section>
</article>

<script>
  window.KARAOKE = <?= json_encode($dados_js, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<?php pagina_rodape(['assets/js/app.js', 'assets/js/karaoke.js']); ?>
