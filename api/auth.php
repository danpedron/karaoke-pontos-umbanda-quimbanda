<?php
/**
 * api/auth.php — Autenticação via JSON (para uso do app/JS).
 *
 *   GET  ?acao=me        → usuário logado ou null (sem CSRF).
 *   POST {"acao":"login", "email": "...", "senha": "...", "csrf_token": "..."}
 *   POST {"acao":"register", "nome": "...", "email": "...", "senha": "...",
 *         "senha2": "...", "csrf_token": "..."}
 *   POST {"acao":"logout", "csrf_token": "..."}
 *
 * As páginas usam auth.php (formulários); esta API existe para clientes
 * que preferem JSON. Mesmas regras: password_hash, sessão, CSRF.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$acao = (string) ($_GET['acao'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $acao === 'me') {
    $user = current_user();
    json_response(['logado' => $user !== null, 'usuario' => $user]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['erro' => 'Método não permitido.'], 405);
}

$dados = json_body();
$acao = (string) ($dados['acao'] ?? $acao);
$token = $dados['csrf_token'] ?? csrf_from_request();
if (!csrf_check(is_string($token) ? $token : null)) {
    json_response(['erro' => 'Token CSRF inválido. Recarregue a página.'], 403);
}

if ($acao === 'logout') {
    $_SESSION = [];
    session_destroy();
    json_response(['ok' => true]);
}

if ($acao === 'register') {
    $nome = trim((string) ($dados['nome'] ?? ''));
    $email = trim((string) ($dados['email'] ?? ''));
    $senha = (string) ($dados['senha'] ?? '');
    $senha2 = (string) ($dados['senha2'] ?? '');
    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || mb_strlen($senha, 'UTF-8') < 8 || $senha !== $senha2) {
        json_response(['erro' => 'Dados inválidos: nome, e-mail válido e senha com 8+ caracteres (confirmada).'], 422);
    }
    $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        json_response(['erro' => 'Já existe uma conta com esse e-mail.'], 409);
    }
    $stmt = db()->prepare('INSERT INTO users (nome, email, senha_hash) VALUES (?, ?, ?)');
    $stmt->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) db()->lastInsertId();
    json_response(['ok' => true, 'usuario' => current_user()]);
}

if ($acao === 'login') {
    $email = trim((string) ($dados['email'] ?? ''));
    $senha = (string) ($dados['senha'] ?? '');
    $stmt = db()->prepare('SELECT id, senha_hash FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if ($user === false || !password_verify($senha, (string) $user['senha_hash'])) {
        json_response(['erro' => 'E-mail ou senha incorretos.'], 401);
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    json_response(['ok' => true, 'usuario' => current_user()]);
}

json_response(['erro' => 'Ação desconhecida.'], 400);
