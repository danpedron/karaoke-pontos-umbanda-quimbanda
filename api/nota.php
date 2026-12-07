<?php
/**
 * api/nota.php — POST: salva a nota de uma apresentação (JSON).
 * Requer login. Corpo JSON:
 *   {"ponto_id": 3, "nota": 82.5, "afinacao": 80, "ritmo": 86, "csrf_token": "..."}
 * Valores validados entre 0 e 100. A nota só é salva quando o navegador
 * mediu voz suficiente (a regra vive no karaoke.js); a API confere os
 * limites, não a origem da medição.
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
$nota = $dados['nota'] ?? null;
$afinacao = $dados['afinacao'] ?? null;
$ritmo = $dados['ritmo'] ?? null;
foreach (['nota' => $nota, 'afinacao' => $afinacao, 'ritmo' => $ritmo] as $campo => $valor) {
    if (!is_numeric($valor) || (float) $valor < 0 || (float) $valor > 100) {
        json_response(['erro' => "Campo '$campo' deve ser um número entre 0 e 100."], 422);
    }
}

$stmt = db()->prepare(
    'INSERT INTO historico_notas (user_id, ponto_id, nota, afinacao, ritmo)
     VALUES (?, ?, ?, ?, ?)'
);
$stmt->execute([(int) $user['id'], $ponto_id, (float) $nota, (float) $afinacao, (float) $ritmo]);

json_response(['ok' => true, 'id' => (int) db()->lastInsertId(), 'nota' => (float) $nota]);
