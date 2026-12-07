<?php
/**
 * admin/setup.php — Criação da PRIMEIRA conta de administrador.
 *
 * Se já existir qualquer admin no banco, este arquivo se bloqueia e não
 * faz nada. Depois de criar o admin, apague ou restrinja este arquivo.
 * NÃO existe senha padrão: a senha é definida aqui, na hora, pelo Dan.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

$stmt = db()->query('SELECT COUNT(*) AS total FROM users WHERE is_admin = 1');
$admins = (int) $stmt->fetch()['total'];

if ($admins > 0) {
    http_response_code(403);
    pagina_topo('Setup do admin', current_user());
    echo '<h1>Setup bloqueado</h1>';
    echo '<p class="vazio">Já existe uma conta de administrador. O setup inicial só funciona quando não há nenhum admin cadastrado.</p>';
    echo '<p><a href="' . e(u('auth.php?a=login')) . '">Entrar</a></p>';
    pagina_rodape(['assets/js/app.js']);
    exit;
}

$erros = [];
$nome = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Recarregue a página.';
    } else {
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $senha = (string) ($_POST['senha'] ?? '');
        $senha2 = (string) ($_POST['senha2'] ?? '');
        if ($nome === '') {
            $erros[] = 'Informe o nome do administrador.';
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
            $stmt = db()->prepare(
                'INSERT INTO users (nome, email, senha_hash, is_admin) VALUES (?, ?, ?, 1)'
            );
            $stmt->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) db()->lastInsertId();
            header('Location: ' . u('admin/index.php'));
            exit;
        }
    }
}

pagina_topo('Criar administrador', null);
?>

<h1>Criar a conta de administrador</h1>
<p class="subtitulo">Este setup só aparece uma vez: quando não existe nenhum admin. Defina a senha agora — não há senha padrão.</p>

<?php foreach ($erros as $erro): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endforeach; ?>

<form class="formulario" method="post" action="<?= e(u('admin/setup.php')) ?>">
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
  <button type="submit" class="botao botao-grande">Criar administrador</button>
</form>

<?php pagina_rodape(['assets/js/app.js']); ?>
