<?php
/**
 * includes/layout.php — Shell do app, estilo Spotify (sem marca/logotipo do
 * Spotify): menu lateral à esquerda, conteúdo principal, player fixo embaixo
 * e navegação inferior no celular. Mantém o HTML repetido em um só lugar.
 *
 * O player global (#player-bar) é controlado por assets/js/app.js e toca o
 * áudio de qualquer ponto sem sair da página; o karaokê continua em ponto.php.
 */

declare(strict_types=1);

/** Abre o documento HTML, o menu lateral e o conteúdo principal.
 * $body_class: classe extra no <body> (ex.: 'sem-player' na tela de
 * karaokê, que esconde o player global — ver pagina_rodape). */
function pagina_topo(string $titulo, ?array $user = null, array $head_extra = [], string $body_class = ''): void
{
    $titulo_completo = $titulo === '' ? APP_NAME : $titulo . ' — ' . APP_NAME;
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $view = (string) ($_GET['view'] ?? '');
    $entidade_atual = (string) ($_GET['entidade'] ?? '');
    $tem_busca = trim((string) ($_GET['q'] ?? '')) !== '' || $entidade_atual !== '';
    $ativo = 'inicio';
    if ($script !== 'index.php') {
        $ativo = $script === 'ponto.php' ? 'inicio' : 'outro';
    } elseif ($view === 'buscar' || $tem_busca) {
        $ativo = 'buscar';
    } elseif ($view === 'biblioteca') {
        $ativo = 'biblioteca';
    }
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo_completo) ?></title>
<meta name="description" content="Karaokê de pontos de Umbanda e Quimbanda: letra sincronizada, microfone com nota e uso offline.">
<meta name="theme-color" content="#121212">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="manifest" href="<?= e(u('manifest.json')) ?>">
<link rel="icon" type="image/svg+xml" href="<?= e(u('assets/icons/icon-192.svg')) ?>">
<link rel="stylesheet" href="<?= e(u('assets/css/style.css')) ?>?v=<?= e(APP_VERSAO) ?>">
<?php foreach ($head_extra as $extra) { echo $extra . "\n"; } ?>
</head>
<body data-base-path="<?= e(BASE_PATH) ?>"<?= $body_class !== '' ? ' class="' . e($body_class) . '"' : '' ?>>
<div class="app-shell">
<aside class="sidebar" aria-label="Menu principal">
  <a class="marca" href="<?= e(u('index.php')) ?>">
    <img src="<?= e(u('assets/icons/icon-192.svg')) ?>" alt="" width="36" height="36">
    <span><?= e(APP_NAME) ?></span>
  </a>
  <nav class="menu" aria-label="Navegação principal">
    <a class="menu-item<?= $ativo === 'inicio' ? ' menu-ativo' : '' ?>" href="<?= e(u('index.php')) ?>">
      <span class="menu-icone" aria-hidden="true">⌂</span> Início
    </a>
    <a class="menu-item<?= $ativo === 'buscar' ? ' menu-ativo' : '' ?>" href="<?= e(u('index.php?view=buscar')) ?>">
      <span class="menu-icone" aria-hidden="true">🔍</span> Buscar
    </a>
    <a class="menu-item<?= $ativo === 'biblioteca' ? ' menu-ativo' : '' ?>" href="<?= e(u('index.php?view=biblioteca')) ?>">
      <span class="menu-icone" aria-hidden="true">▤</span> Biblioteca
    </a>
    <a class="menu-item" href="<?= e(u('index.php?view=biblioteca#favoritos')) ?>">
      <span class="menu-icone" aria-hidden="true">♥</span> Favoritos
    </a>
  </nav>
  <nav class="menu-linhas" aria-label="Filtrar por linha">
    <p class="menu-secao">Linhas</p>
    <?php foreach (entidades() as $ent): ?>
      <a class="menu-linha<?= $entidade_atual === $ent ? ' menu-ativo' : '' ?>"
         href="<?= e(u('index.php?entidade=' . rawurlencode($ent))) ?>"><?= e($ent) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="menu-usuario">
    <?php if ($user !== null): ?>
      <?php if (is_admin_user($user)): ?>
        <a href="<?= e(u('admin/index.php')) ?>">Admin</a>
        <a href="<?= e(u('admin/usuarios.php')) ?>">Usuários</a>
        <a href="<?= e(u('admin/estatisticas.php')) ?>">Estatísticas</a>
        <a href="<?= e(u('admin/imagens.php')) ?>">Imagens</a>
        <a href="<?= e(u('admin/remocoes.php')) ?>">Remoções</a>
        <a href="<?= e(u('editor/index.php')) ?>">Editor</a>
      <?php endif; ?>
      <a href="<?= e(u('contribuir.php')) ?>">＋ Contribuir</a>
      <span class="menu-usuario-nome">Olá, <?= e($user['nome']) ?></span>
      <a href="<?= e(u('auth.php?a=logout')) ?>">Sair</a>
    <?php else: ?>
      <a class="botao-pequeno" href="<?= e(u('auth.php?a=login')) ?>">Entrar</a>
      <a href="<?= e(u('auth.php?a=register')) ?>">Criar conta</a>
    <?php endif; ?>
  </div>
</aside>
<div class="app-main">
<main class="conteudo">
<?php
}

/** Fecha o conteúdo, o player fixo e o documento HTML.
 * $com_player_global=false esconde o player global fixo (usado na tela de
 * karaokê, onde o único controle de play/pause é o do palco — senão ficam
 * dois botões PLAY na tela). Nas demais páginas o player continua normal. */
function pagina_rodape(array $scripts = [], bool $com_player_global = true): void
{
    ?>
</main>
<footer class="rodape">
  <p><?= e(APP_NAME) ?> — pontos de Umbanda e Quimbanda para cantar e aprender.</p>
  <p class="rodape-nota">Acervo em construção: pontos sem áudio ou letra aguardam o envio dos arquivos.</p>
</footer>
</div><!-- .app-main -->
</div><!-- .app-shell -->

<?php if ($com_player_global): ?>
<div class="player-bar" id="player-bar" role="region" aria-label="Player">
  <div class="pb-capa">
    <img id="pb-capa" src="<?= e(u('assets/icons/icon-192.svg')) ?>" alt="" width="56" height="56">
    <div class="pb-info">
      <div class="pb-titulo" id="pb-titulo">Escolha um ponto para tocar</div>
      <div class="pb-entidade" id="pb-entidade">Karaokê de Pontos</div>
    </div>
  </div>
  <div class="pb-centro">
    <div class="pb-botoes">
      <button type="button" id="pb-anterior" class="pb-btn" aria-label="Ponto anterior" disabled>⏮</button>
      <button type="button" id="pb-play" class="pb-btn pb-btn-play" aria-label="Tocar ou pausar" disabled>▶</button>
      <button type="button" id="pb-proximo" class="pb-btn" aria-label="Próximo ponto" disabled>⏭</button>
    </div>
    <div class="pb-progresso">
      <span id="pb-tempo-atual">0:00</span>
      <label class="sr-only" for="pb-barra">Progresso do áudio</label>
      <input type="range" id="pb-barra" min="0" max="1000" value="0" step="1">
      <span id="pb-tempo-total">0:00</span>
    </div>
  </div>
  <div class="pb-direita">
    <label class="sr-only" for="pb-volume">Volume</label>
    <input type="range" id="pb-volume" min="0" max="100" value="80" step="1" aria-label="Volume">
    <a id="pb-karaoke" class="botao-pequeno" href="<?= e(u('index.php')) ?>">Abrir karaokê</a>
  </div>
  <audio id="player-bar-audio" preload="metadata"></audio>
</div>
<?php endif; ?>

<nav class="nav-mobile" aria-label="Navegação principal no celular">
  <a href="<?= e(u('index.php')) ?>">⌂<span>Início</span></a>
  <a href="<?= e(u('index.php?view=buscar')) ?>">🔍<span>Buscar</span></a>
  <a href="<?= e(u('index.php?view=biblioteca')) ?>">▤<span>Biblioteca</span></a>
  <?php if (current_user() !== null): ?>
    <a href="<?= e(u('auth.php?a=logout')) ?>">⎋<span>Sair</span></a>
  <?php else: ?>
    <a href="<?= e(u('auth.php?a=login')) ?>">👤<span>Entrar</span></a>
  <?php endif; ?>
</nav>

<?php foreach ($scripts as $script): ?>
<script src="<?= e(u($script)) ?>?v=<?= e(APP_VERSAO) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
