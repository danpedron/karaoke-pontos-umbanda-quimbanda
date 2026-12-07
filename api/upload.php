<?php
/**
 * api/upload.php — POST: uploads do administrador (JSON).
 * Requer login + is_admin. Três ações:
 *
 *   Multipart (form-data):
 *     acao=upload_audio & ponto_id & audio (.mp3, máx. UPLOAD_MAX_MB)
 *     acao=upload_ponto & ponto_id & ponto (.ponto ou .txt, máx. 1 MB)
 *   JSON:
 *     {"acao":"save_ponto", "ponto_id": 3, "conteudo": "#titulo: ...\n[00:02.50] ...",
 *      "csrf_token": "..."}
 *     → grava data/pontos/ponto-{id}.ponto (usado pelo editor de sincronismo).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ponto_parser.php';
require_once __DIR__ . '/../includes/uploads.php';

api_require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['erro' => 'Método não permitido.'], 405);
}

// A ação pode vir de form-data ou de corpo JSON.
$acao = (string) ($_POST['acao'] ?? '');
$dados_json = [];
if ($acao === '' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $dados_json = json_body();
    $acao = (string) ($dados_json['acao'] ?? '');
}

$token = $_POST['csrf_token'] ?? $dados_json['csrf_token'] ?? csrf_from_request();
if (!csrf_check(is_string($token) ? $token : null)) {
    json_response(['erro' => 'Token CSRF inválido. Recarregue a página.'], 403);
}

$ponto_id = (int) ($_POST['ponto_id'] ?? $dados_json['ponto_id'] ?? 0);
$ponto = $ponto_id > 0 ? buscar_ponto($ponto_id) : null;
if ($ponto === null) {
    json_response(['erro' => 'Ponto não encontrado.'], 404);
}

if ($acao === 'upload_audio') {
    $destino = AUDIO_DIR . '/' . audio_nome_ponto($ponto_id);
    backup_arquivo($destino); // o antigo vai para .bak antes de ser trocado
    $erro = upload_validar_e_mover(
        $_FILES['audio'] ?? [], ['mp3'], UPLOAD_MAX_MB * 1024 * 1024, $destino
    );
    if ($erro !== null) {
        json_response(['erro' => $erro], 422);
    }
    $stmt = db()->prepare('UPDATE pontos SET audio_arquivo = ? WHERE id = ?');
    $stmt->execute([audio_nome_ponto($ponto_id), $ponto_id]);
    json_response(['ok' => true, 'arquivo' => audio_nome_ponto($ponto_id)]);
}

if ($acao === 'upload_ponto') {
    $destino = PONTO_DIR . '/' . ponto_nome_ponto($ponto_id);
    backup_arquivo($destino); // o antigo vai para .bak antes de ser trocado
    $erro = upload_validar_e_mover(
        $_FILES['ponto'] ?? [], ['ponto', 'txt'], 1024 * 1024, $destino
    );
    if ($erro !== null) {
        json_response(['erro' => $erro], 422);
    }
    $parse = ponto_parse_arquivo($destino);
    if ($parse === null || $parse['linhas'] === []) {
        unlink($destino);
        json_response(['erro' => 'O arquivo não tem nenhuma linha de letra válida.'], 422);
    }
    $stmt = db()->prepare('UPDATE pontos SET ponto_arquivo = ? WHERE id = ?');
    $stmt->execute([ponto_nome_ponto($ponto_id), $ponto_id]);
    json_response(['ok' => true, 'arquivo' => ponto_nome_ponto($ponto_id), 'linhas' => count($parse['linhas'])]);
}

if ($acao === 'save_ponto') {
    $conteudo = (string) ($dados_json['conteudo'] ?? '');
    $parse = ponto_parse_conteudo($conteudo);
    if ($parse['linhas'] === []) {
        json_response(['erro' => 'O conteúdo não tem nenhuma linha de letra.'], 422);
    }
    $sem_tempo = 0;
    foreach ($parse['linhas'] as $linha) {
        if ($linha['tempo'] === null) {
            $sem_tempo++;
        }
    }
    $destino = PONTO_DIR . '/' . ponto_nome_ponto($ponto_id);
    backup_arquivo($destino); // a letra antiga vai para .bak antes de salvar
    if (file_put_contents($destino, $conteudo) === false) {
        json_response(['erro' => 'Não foi possível gravar o arquivo .ponto.'], 500);
    }
    chmod($destino, 0664);
    $stmt = db()->prepare('UPDATE pontos SET ponto_arquivo = ? WHERE id = ?');
    $stmt->execute([ponto_nome_ponto($ponto_id), $ponto_id]);
    json_response([
        'ok' => true,
        'arquivo' => ponto_nome_ponto($ponto_id),
        'linhas' => count($parse['linhas']),
        'sem_tempo' => $sem_tempo,
    ]);
}

json_response(['erro' => 'Ação desconhecida.'], 400);
