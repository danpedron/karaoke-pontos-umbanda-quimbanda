<?php
/**
 * api/favorito.php — POST: alterna o favorito de um ponto (JSON).
 * Requer login. Corpo JSON: {"ponto_id": 3, "csrf_token": "..."}.
 * Devolve {"favorito": true|false}.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = api_require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['erro' => 'Método não permitido.'], 405);
}

$dados = json_body();
$token = $dados['csrf_token'] ?? csrf_from_request();
if (!csrf_check(is_string($token) ? $token : null)) {
    json_response(['erro' => 'Token CSRF inválido. Recarregue a página.'], 403);
}

$ponto_id = (int) ($dados['ponto_id'] ?? 0);
$ponto = $ponto_id > 0 ? buscar_ponto($ponto_id) : null;
if ($ponto === null || (!is_admin_user($user) && !ponto_visivel_para($ponto, $user))) {
    json_response(['erro' => 'Ponto não encontrado.'], 404);
}

$stmt = db()->prepare('SELECT 1 FROM favoritos WHERE user_id = ? AND ponto_id = ?');
$stmt->execute([(int) $user['id'], $ponto_id]);
if ($stmt->fetch()) {
    $stmt = db()->prepare('DELETE FROM favoritos WHERE user_id = ? AND ponto_id = ?');
    $stmt->execute([(int) $user['id'], $ponto_id]);
    json_response(['favorito' => false]);
}

$stmt = db()->prepare('INSERT INTO favoritos (user_id, ponto_id) VALUES (?, ?)');
$stmt->execute([(int) $user['id'], $ponto_id]);
json_response(['favorito' => true]);
