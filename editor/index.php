<?php
/**
 * editor/index.php — Editor de sincronismo (só admin).
 * Fluxo: escolhe o ponto, envia o MP3 (se ainda não houver) e o TXT com a
 * letra, dá play, clica na linha para marcar o tempo atual, corrige os
 * tempos, ouve a partir de qualquer linha e exporta ou salva o .ponto.
 * O trabalho pesado vive em assets/js/editor.js; aqui só sai a página.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();

$pontos = db()->query('SELECT * FROM pontos ORDER BY id')->fetchAll();
$selecionado_id = (int) ($_GET['id'] ?? 0);
$selecionado = null;
foreach ($pontos as $p) {
    if ((int) $p['id'] === $selecionado_id) {
        $selecionado = $p;
        break;
    }
}
if ($selecionado === null && $pontos !== []) {
    $selecionado = $pontos[0];
    $selecionado_id = (int) $selecionado['id'];
}

$dados_js = [
    'basePath'  => BASE_PATH,
    'csrfToken' => csrf_token(),
    'pontoId'   => $selecionado !== null ? (int) $selecionado['id'] : null,
    'titulo'    => $selecionado !== null ? (string) $selecionado['titulo'] : '',
    'entidade'  => $selecionado !== null ? (string) $selecionado['entidade'] : '',
    'linha'     => $selecionado !== null ? (string) $selecionado['linha'] : 'Umbanda',
    'audioUrl'  => ($selecionado !== null && !empty($selecionado['audio_arquivo']))
        ? u('data/audio/' . rawurlencode(basename((string) $selecionado['audio_arquivo']))) : null,
];

pagina_topo('Editor de sincronismo', $user);
?>

<h1>Editor de sincronismo</h1>
<p class="subtitulo">Marque o tempo de cada linha da letra sobre o áudio e gere o arquivo .ponto. Fluxo completo em <a href="<?= e(u('docs/EDITOR.md')) ?>">docs/EDITOR.md</a>.</p>

<form class="formulario form-linha" method="get" action="<?= e(u('editor/index.php')) ?>">
  <label>Ponto
    <select name="id" onchange="this.form.submit()">
      <?php foreach ($pontos as $p): ?>
        <option value="<?= (int) $p['id'] ?>"<?= $selecionado !== null && (int) $p['id'] === $selecionado_id ? ' selected' : '' ?>>
          #<?= (int) $p['id'] ?> — <?= e((string) $p['titulo']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </label>
  <noscript><button type="submit" class="botao">Abrir</button></noscript>
</form>

<?php if ($selecionado === null): ?>
  <p class="vazio">Nenhum ponto cadastrado. <a href="<?= e(u('admin/ponto-editar.php')) ?>">Crie um ponto no admin</a> primeiro.</p>
<?php else: ?>
  <section class="editor-painel">
    <h2><?= e((string) $selecionado['titulo']) ?> — <?= e((string) $selecionado['entidade']) ?></h2>

    <div class="editor-passos">
      <div class="editor-passo">
        <h3>1. Áudio (MP3)</h3>
        <?php if ($dados_js['audioUrl'] !== null): ?>
          <p class="ok">Áudio já enviado: <?= e(basename((string) $selecionado['audio_arquivo'])) ?></p>
        <?php else: ?>
          <p class="pendente">Sem áudio. Envie o MP3 (máx. <?= UPLOAD_MAX_MB ?> MB):</p>
        <?php endif; ?>
        <form id="form-audio" enctype="multipart/form-data">
          <label>Arquivo MP3
            <input type="file" id="input-audio" name="audio" accept=".mp3,audio/mpeg" required>
          </label>
          <button type="submit" class="botao botao-secundario">Enviar MP3</button>
        </form>
        <p id="status-audio" role="status"></p>
      </div>

      <div class="editor-passo">
        <h3>2. Letra (TXT)</h3>
        <p>Arquivo de texto puro, uma linha por linha do ponto. O arquivo fica só no navegador até você salvar/exportar.</p>
        <label>Arquivo TXT com a letra
          <input type="file" id="input-txt" accept=".txt,.ponto,text/plain">
        </label>
        <p>Ou <button type="button" id="btn-carregar-existente" class="botao botao-secundario">carregar letra já salva</button> para revisar os tempos.</p>
      </div>
    </div>

    <div class="editor-player">
      <h3>3. Marcar os tempos</h3>
      <?php if ($dados_js['audioUrl'] !== null): ?>
        <audio id="editor-audio" src="<?= e($dados_js['audioUrl']) ?>" controls preload="metadata"></audio>
        <p class="editor-tempo">Tempo atual: <strong id="tempo-atual">0:00.00</strong></p>
      <?php else: ?>
        <p class="aviso">Envie o MP3 para ouvir e marcar os tempos.</p>
        <audio id="editor-audio" controls preload="metadata" hidden></audio>
      <?php endif; ?>
      <p>Clique em <strong>Marcar</strong> na linha enquanto o áudio toca: o tempo atual vira o tempo da linha. Corrija na caixinha quando precisar. <strong>Ouvir</strong> toca a partir daquela linha. <strong>Excluir</strong> remove a linha da letra (com confirmação) — use quando sobrar texto que o áudio não canta. Linhas com tempo além da duração do áudio aparecem destacadas em vermelho.</p>
    </div>

    <div id="editor-linhas" class="editor-linhas" aria-live="polite">
      <p class="vazio">Envie o TXT da letra (passo 2) ou carregue a letra já salva.</p>
    </div>

    <div class="editor-acoes">
      <button type="button" id="btn-exportar" class="botao">⬇ Exportar .ponto</button>
      <button type="button" id="btn-salvar" class="botao botao-grande">💾 Salvar no ponto</button>
      <span id="status-editor" role="status"></span>
    </div>

    <details class="editor-previa">
      <summary>Prévia do arquivo .ponto</summary>
      <pre id="previa-ponto">(vazia — carregue a letra e marque os tempos)</pre>
    </details>
  </section>
<?php endif; ?>

<script>
  window.EDITOR = <?= json_encode($dados_js, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<?php pagina_rodape(['assets/js/app.js', 'assets/js/editor.js']); ?>
