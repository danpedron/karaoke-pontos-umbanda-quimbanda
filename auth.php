<?php
/**
 * auth.php — Cadastro, login e logout.
 * Senhas com password_hash / password_verify; sessão PHP com cookie httponly;
 * CSRF em todos os formulários; prepared statements.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$acao = (string) ($_GET['a'] ?? 'login');
if (!in_array($acao, ['login', 'register', 'logout'], true)) {
    $acao = 'login';
}

// Logout: destrói a sessão e volta ao catálogo.
if ($acao === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: ' . u('index.php'));
    exit;
}

$erros = [];
$nome = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Recarregue a página e tente de novo.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $senha = (string) ($_POST['senha'] ?? '');

        if ($acao === 'register') {
            $nome = trim((string) ($_POST['nome'] ?? ''));
            $senha2 = (string) ($_POST['senha2'] ?? '');
            if ($nome === '') {
                $erros[] = 'Informe seu nome.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erros[] = 'Informe um e-mail válido.';
            }
            if (mb_strlen($senha, 'UTF-8') < 8) {
                $erros[] = 'A senha precisa ter pelo menos 8 caracteres.';
            }
            if ($senha !== $senha2) {
                $erros[] = 'As senhas não conferem.';
            }
            if ($erros === []) {
                $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $erros[] = 'Já existe uma conta com esse e-mail. Tente entrar.';
                } else {
                    $stmt = db()->prepare(
                        'INSERT INTO users (nome, email, senha_hash) VALUES (?, ?, ?)'
                    );
                    $stmt->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) db()->lastInsertId();
                    header('Location: ' . u('index.php'));
                    exit;
                }
            }
        } else { // login
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $senha === '') {
                $erros[] = 'Informe e-mail e senha.';
            } else {
                $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                if ($user === false || !password_verify($senha, (string) $user['senha_hash'])) {
                    $erros[] = 'E-mail ou senha incorretos.';
                } elseif ((int) ($user['bloqueado'] ?? 0) === 1) {
                    // A coluna pode não existir antes da migration 004.
                    $erros[] = 'Esta conta está bloqueada. Fale com o administrador do karaokê.';
                } else {
                    try {
                        $stmt = db()->prepare('UPDATE users SET ultimo_login = NOW() WHERE id = ?');
                        $stmt->execute([(int) $user['id']]);
                    } catch (PDOException $e) {
                        // Coluna ainda não existe (migration 004 pendente) — o login segue.
                    }
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int) $user['id'];
                    header('Location: ' . u('index.php'));
                    exit;
                }
            }
        }
    }
}

$user = current_user();
if ($user !== null) {
    header('Location: ' . u('index.php'));
    exit;
}

$eh_cadastro = $acao === 'register';
pagina_topo($eh_cadastro ? 'Criar conta' : 'Entrar', null);
?>

<h1><?= $eh_cadastro ? 'Criar conta' : 'Entrar' ?></h1>

<?php if ($erros !== []): ?>
  <div class="alerta-erro" role="alert">
    <?php foreach ($erros as $erro): ?><p><?= e($erro) ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($eh_cadastro): ?>
  <p class="subtitulo">A conta libera microfone, notas, favoritos e downloads offline. Sem pagamentos — o app é gratuito.</p>
  <form class="formulario" method="post" action="<?= e(u('auth.php?a=register')) ?>">
    <?= csrf_field() ?>
    <label>Nome
      <input type="text" name="nome" value="<?= e($nome) ?>" required autocomplete="name" maxlength="120">
    </label>
    <label>E-mail
      <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" maxlength="190">
    </label>
    <label>Senha (mínimo 8 caracteres)
      <input type="password" name="senha" required autocomplete="new-password" minlength="8">
    </label>
    <label>Confirmar senha
      <input type="password" name="senha2" required autocomplete="new-password" minlength="8">
    </label>
    <button type="submit" class="botao botao-grande">Criar minha conta</button>
  </form>
  <p>Já tem conta? <a href="<?= e(u('auth.php?a=login')) ?>">Entrar</a></p>
<?php else: ?>
  <form class="formulario" method="post" action="<?= e(u('auth.php?a=login')) ?>">
    <?= csrf_field() ?>
    <label>E-mail
      <input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" maxlength="190">
    </label>
    <label>Senha
      <input type="password" name="senha" required autocomplete="current-password">
    </label>
    <button type="submit" class="botao botao-grande">Entrar</button>
  </form>
  <p>Não tem conta? <a href="<?= e(u('auth.php?a=register')) ?>">Criar conta</a></p>
<?php endif; ?>

<?php pagina_rodape(['assets/js/app.js']); ?>
