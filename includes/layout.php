<?php
/**
 * includes/layout.php — Topo e rodapé comuns das páginas.
 * Mantém o HTML repetido (head, navegação, rodapé) em um só lugar.
 */

declare(strict_types=1);

/** Abre o documento HTML e o cabeçalho de navegação. */
function pagina_topo(string $titulo, ?array $user = null, array $head_extra = []): void
{
    $titulo_completo = $titulo === '' ? APP_NAME : $titulo . ' — ' . APP_NAME;
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo_completo) ?></title>
<meta name="description" content="Karaokê de pontos de Umbanda e Quimbanda: letra sincronizada, microfone com nota e uso offline.">
<meta name="theme-color" content="#17100b">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="manifest" href="<?= e(u('manifest.json')) ?>">
<link rel="icon" type="image/svg+xml" href="<?= e(u('assets/icons/icon-192.svg')) ?>">
<link rel="stylesheet" href="<?= e(u('assets/css/style.css')) ?>">
<?php foreach ($head_extra as $extra) { echo $extra . "\n"; } ?>
</head>
<body data-base-path="<?= e(BASE_PATH) ?>">
<header class="topo">
  <div class="topo-interno">
    <a class="marca" href="<?= e(u('index.php')) ?>">
      <img src="<?= e(u('assets/icons/icon-192.svg')) ?>" alt="" width="36" height="36">
      <span><?= e(APP_NAME) ?></span>
    </a>
    <nav class="menu" aria-label="Navegação principal">
      <a href="<?= e(u('index.php')) ?>">Catálogo</a>
      <?php if ($user !== null): ?>
        <?php if (is_admin_user($user)): ?>
          <a href="<?= e(u('admin/index.php')) ?>">Admin</a>
          <a href="<?= e(u('editor/index.php')) ?>">Editor</a>
        <?php endif; ?>
        <span class="menu-usuario">Olá, <?= e($user['nome']) ?></span>
        <a href="<?= e(u('auth.php?a=logout')) ?>">Sair</a>
      <?php else: ?>
        <a href="<?= e(u('auth.php?a=login')) ?>">Entrar</a>
        <a class="botao-pequeno" href="<?= e(u('auth.php?a=register')) ?>">Criar conta</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="conteudo">
<?php
}

/** Fecha o documento HTML e carrega os scripts informados. */
function pagina_rodape(array $scripts = []): void
{
    ?>
</main>
<footer class="rodape">
  <p><?= e(APP_NAME) ?> — pontos de Umbanda e Quimbanda para cantar e aprender.</p>
  <p class="rodape-nota">Acervo em construção: pontos sem áudio ou letra aguardam o envio dos arquivos.</p>
</footer>
<?php foreach ($scripts as $script): ?>
<script src="<?= e(u($script)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
