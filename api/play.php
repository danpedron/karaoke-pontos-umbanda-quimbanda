<?php
/**
 * api/play.php — POST: registra uma execução real de um ponto.
 * Conta SOMENTE quando o áudio realmente começa a tocar (o JS chama este
 * endpoint no evento 'play' do <audio>, uma vez por início de execução;
 * pausar e retomar não conta de novo). Sem áudio não há o que contar.
 * Público: visitantes também contam para o ranking (sem login).
 * Corpo JSON: {"ponto_id": 3, "csrf_token": "..."}.
 * Resposta: {"ok": true, "plays": 12}.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['erro' => 'Método não permitido.'], 405);
}

$body = json_body();
$token = $body['csrf_token'] ?? csrf_from_request();
if (!csrf_check($token)) {
    json_response(['erro' => 'Sessão expirada. Recarregue a página.'], 403);
}

$id = (int) ($body['ponto_id'] ?? 0);
if ($id <= 0) {
    json_response(['erro' => 'Ponto inválido.'], 400);
}

$ponto = buscar_ponto($id);
if ($ponto === null || ((string) $ponto['status'] === 'oculto' && !is_admin_user())) {
    json_response(['erro' => 'Ponto não encontrado.'], 404);
}

// Ponto incompleto não tem execução para contar (o público nem o vê).
if (!is_admin_user() && !ponto_completude($ponto)['completo']) {
    json_response(['erro' => 'Este ponto ainda está incompleto.'], 409);
}

// Sem áudio não há execução real para contar.
$tem_audio = !empty($ponto['audio_arquivo'])
    && is_file(AUDIO_DIR . '/' . basename((string) $ponto['audio_arquivo']));
if (!$tem_audio) {
    json_response(['erro' => 'Este ponto ainda não tem áudio.'], 409);
}

$stmt = db()->prepare('UPDATE pontos SET plays = plays + 1 WHERE id = ?');
$stmt->execute([$id]);

// Histórico da execução, para "plays hoje / 7 dias / 30 dias" nas
// estatísticas. A tabela só existe a partir da migration 004 — sem ela, o
// contador total (pontos.plays) segue valendo e nada quebra.
try {
    $stmt = db()->prepare('INSERT INTO plays_log (ponto_id, user_id) VALUES (?, ?)');
    $stmt->execute([$id, !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null]);
} catch (Throwable $e) {
    // Log de estatísticas é secundário e nunca pode derrubar a contagem.
}

$stmt = db()->prepare('SELECT plays FROM pontos WHERE id = ?');
$stmt->execute([$id]);
$plays = (int) ($stmt->fetchColumn() ?? 0);

json_response(['ok' => true, 'plays' => $plays]);
