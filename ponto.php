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

// Ponto oculto, incompleto (sem áudio, sem letra ou sem sincronismo) ou
// contribuição pendente só aparece para o admin — para o público, é como
// se não existisse (nada de karaokê vazio).
if ($ponto === null || !ponto_visivel_para($ponto, $user)) {
    http_response_code(404);
    pagina_topo('Ponto não encontrado', $user);
    echo '<p class="vazio">Ponto não encontrado ou indisponível — este ponto ainda não tem áudio, letra e sincronismo completos. <a href="' . e(u('index.php')) . '">Voltar ao catálogo</a>.</p>';
    pagina_rodape(['assets/js/app.js'], false);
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
// Slideshow: imagens vinculadas na biblioteca, na ordem definida no admin.
// Sem imagem vinculada, o fallback é a arte da entidade (SVG local).
$imagens = imagens_urls_do_ponto($id, (string) $ponto['entidade']);

// Créditos de origem (autor/intérprete, fonte e link), quando cadastrados.
$credito_autor = trim((string) ($ponto['credito_autor'] ?? ''));
$credito_fonte = trim((string) ($ponto['credito_fonte'] ?? ''));
$credito_url = trim((string) ($ponto['credito_url'] ?? ''));
$tem_creditos = $credito_autor !== '' || $credito_fonte !== '' || $credito_url !== '';
// Já existe pedido de remoção pendente para este ponto? (só informa; o
// formulário continua disponível.)
$tem_remocao_pendente = false;
try {
    $stmt = db()->prepare(
        'SELECT 1 FROM remocao_pedidos WHERE ponto_id = ? AND status = ? LIMIT 1'
    );
    $stmt->execute([$id, 'pendente']);
    $tem_remocao_pendente = (bool) $stmt->fetch();
} catch (PDOException $e) {
    $tem_remocao_pendente = false; // tabela ainda sem migration 003
}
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

/* Tela de karaokê: sem o player global fixo — o único play/pause é o do
 * palco (senão ficam dois botões PLAY na tela). */
pagina_topo((string) $ponto['titulo'], $user, [], 'sem-player');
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
      <?php if ($tem_creditos): ?>
        <p class="creditos">
          <?php if ($credito_autor !== ''): ?>Créditos: <?= e($credito_autor) ?><?php endif; ?>
          <?php if ($credito_fonte !== ''): ?><?= $credito_autor !== '' ? ' · ' : '' ?>Fonte: <?= e($credito_fonte) ?><?php endif; ?>
          <?php if ($credito_url !== ''): ?> · <a href="<?= e($credito_url) ?>" target="_blank" rel="noopener">Ver original no YouTube</a><?php endif; ?>
        </p>
      <?php endif; ?>
    </div>
    <?php if ($user !== null): ?>
      <button type="button" class="botao-favorito<?= $eh_favorito ? ' favorito-ativo' : '' ?>"
              data-ponto-id="<?= $id ?>" aria-pressed="<?= $eh_favorito ? 'true' : 'false' ?>">
        <?= $eh_favorito ? '♥ Favorito' : '♡ Favoritar' ?>
      </button>
    <?php endif; ?>
  </header>

  <div class="karaoke-palco" id="karaoke-palco">
    <figure class="slideshow" aria-label="Imagens da linha de <?= e((string) $ponto['entidade']) ?>">
      <img id="slide-a" src="<?= e($imagens[0]) ?>" alt="Arte da linha de <?= e((string) $ponto['entidade']) ?>">
      <img id="slide-b" src="<?= e($imagens[1] ?? $imagens[0]) ?>" alt="" aria-hidden="true" class="slide-oculto">
    </figure>

    <div class="legenda" id="legenda" aria-label="Letra do ponto" aria-live="polite">
      <p class="legenda-linha legenda-anterior" id="legenda-anterior" aria-hidden="true"></p>
      <p class="legenda-linha legenda-atual" id="legenda-atual"><?php if ($tem_letra): ?><?= e((string) $linhas[0]['texto']) ?><?php else: ?>Letra a enviar — este ponto ainda não tem arquivo de letra sincronizada.<?php endif; ?></p>
      <p class="legenda-linha legenda-proxima" id="legenda-proxima" aria-hidden="true"><?php if ($tem_letra && isset($linhas[1])): ?><?= e((string) $linhas[1]['texto']) ?><?php endif; ?></p>
    </div>

    <div class="palco-controles">
      <?php if ($tem_audio): ?>
        <button type="button" id="btn-palco-play" class="palco-botao" aria-label="Tocar ou pausar">▶</button>
      <?php endif; ?>
      <button type="button" id="btn-fullscreen-palco" class="palco-botao" aria-label="Entrar em tela cheia" aria-pressed="false" title="Tela cheia (F)">⛶</button>
    </div>
    <div class="nota-overlay" id="nota-overlay" hidden role="status" aria-live="polite">
      <div class="nota-overlay-conteudo">
        <p class="nota-overlay-rotulo" id="nota-overlay-rotulo">Sua nota</p>
        <p class="nota-overlay-numero" id="nota-overlay-numero">—</p>
        <p class="nota-overlay-detalhe" id="nota-overlay-detalhe"></p>
        <p class="nota-overlay-status" id="nota-overlay-status"></p>
        <div class="nota-overlay-acoes">
          <button type="button" id="btn-cantar-de-novo" class="botao">↺ Cantar de novo</button>
          <button type="button" id="btn-fechar-nota" class="botao botao-secundario">Fechar</button>
        </div>
      </div>
    </div>
    <button type="button" id="btn-sair-fullscreen" class="palco-botao palco-sair" hidden>Sair da tela cheia (Esc)</button>
  </div>

  <section class="player" aria-label="Player do ponto">
    <?php if ($tem_audio): ?>
      <audio id="player-audio" src="<?= e($audio_url) ?>" preload="metadata"></audio>
      <div class="player-controles">
        <button type="button" id="btn-play" class="botao botao-grande">▶ Tocar</button>
        <button type="button" id="btn-reiniciar" class="botao botao-secundario">↺ Reiniciar</button>
        <button type="button" id="btn-fullscreen" class="botao botao-secundario" aria-pressed="false" title="Tela cheia (F)">⛶ Tela cheia</button>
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
    <?php else: ?>
      <p>Toque o áudio, cante junto e, quando a música acabar, sua nota aparece automaticamente sobre a imagem — sem precisar clicar em encerrar.</p>
      <?php if ($user === null): ?>
        <p class="aviso">Você pode cantar sem conta e ver sua nota na tela, mas ela não é registrada. <a href="<?= e(u('auth.php?a=login')) ?>">Entre na sua conta</a> para salvar a nota no histórico e entrar no ranking de cantores.</p>
      <?php endif; ?>
      <div class="mic-controles">
        <button type="button" id="btn-mic" class="botao">🎤 Começar a cantar</button>
        <button type="button" id="btn-encerrar" class="botao botao-secundario" disabled>Encerrar agora e ver minha nota</button>
      </div>
      <p class="mic-ao-vivo" id="mic-ao-vivo" aria-live="polite">Microfone desligado.</p>
      <div id="resultado-nota" class="resultado-nota" hidden></div>
    <?php endif; ?>
  </section>

  <section class="remocao" id="remocao" aria-label="Solicitar remoção do áudio">
    <h2>Solicitar remoção do áudio</h2>
    <p>Se este áudio é seu ou viola algum direito, peça a remoção. O pedido vai para o administrador, que avalia e pode despublicar o ponto — nada é apagado automaticamente.</p>
    <?php if (($_GET['remocao'] ?? '') === 'enviado'): ?>
      <p class="alerta-ok" role="status">Pedido de remoção enviado. O administrador vai avaliar e pode despublicar o ponto enquanto analisa.</p>
    <?php elseif (($_GET['remocao'] ?? '') === 'ja-existe'): ?>
      <p class="alerta-ok" role="status">Já existe um pedido de remoção pendente para este ponto.</p>
    <?php elseif (($_GET['remocao'] ?? '') === 'erro'): ?>
      <p class="alerta-erro" role="alert">Não foi possível enviar o pedido. Informe o motivo e tente de novo.</p>
    <?php endif; ?>
    <?php if ($tem_remocao_pendente): ?>
      <p class="aviso">Há um pedido de remoção pendente para este ponto, aguardando avaliação do administrador.</p>
    <?php endif; ?>
    <form class="formulario" method="post" action="<?= e(u('api/remocao.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="ponto_id" value="<?= $id ?>">
      <label>Motivo do pedido
        <textarea name="motivo" required maxlength="2000" rows="3" placeholder="Ex.: este áudio é da minha gravação e não autorizei a publicação"></textarea>
      </label>
      <label>Seu contato (opcional)
        <input type="text" name="contato" maxlength="190" placeholder="E-mail ou WhatsApp para retorno">
      </label>
      <button type="submit" class="botao botao-secundario">Enviar pedido de remoção</button>
    </form>
  </section>
</article>

<script>
  window.KARAOKE = <?= json_encode($dados_js, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<?php pagina_rodape(['assets/js/app.js', 'assets/js/karaoke.js'], false); ?>
