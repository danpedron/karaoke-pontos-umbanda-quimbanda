<?php
/**
 * api/ponto.php — GET ?id=: detalhes de um ponto (JSON), com a letra
 * já parseada do arquivo .ponto (linhas com tempo em segundos).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ponto_parser.php';

$user = current_user();
$id = (int) ($_GET['id'] ?? 0);
$ponto = $id > 0 ? buscar_ponto($id) : null;

if ($ponto === null || !ponto_visivel_para($ponto, $user)) {
    json_response(['erro' => 'Ponto não encontrado.'], 404);
}

$linhas = [];
if (!empty($ponto['ponto_arquivo'])) {
    $parse = ponto_parse_arquivo(PONTO_DIR . '/' . basename((string) $ponto['ponto_arquivo']));
    $linhas = $parse !== null ? $parse['linhas'] : [];
}

$tem_audio = !empty($ponto['audio_arquivo'])
    && is_file(AUDIO_DIR . '/' . basename((string) $ponto['audio_arquivo']));

$favorito = false;
if ($user !== null) {
    $stmt = db()->prepare('SELECT 1 FROM favoritos WHERE user_id = ? AND ponto_id = ?');
    $stmt->execute([(int) $user['id'], $id]);
    $favorito = (bool) $stmt->fetch();
}

// Slideshow: imagens vinculadas na biblioteca, na ordem; sem vínculo,
// o fallback é a arte da entidade. O player global usa imagens[0] de capa.
$imagens = imagens_urls_do_ponto($id, (string) $ponto['entidade']);

json_response([
    'id'        => (int) $ponto['id'],
    'titulo'    => $ponto['titulo'],
    'entidade'  => $ponto['entidade'],
    'linha'     => $ponto['linha'],
    'status'    => $ponto['status'],
    'plays'     => (int) ($ponto['plays'] ?? 0),
    'tem_audio' => $tem_audio,
    'tem_letra' => $linhas !== [],
    'tem_sincronismo' => (bool) array_filter(
        $linhas, static fn ($l) => $l['tempo'] !== null && trim((string) $l['texto']) !== ''
    ),
    'credito_autor' => $ponto['credito_autor'] ?? null,
    'credito_fonte' => $ponto['credito_fonte'] ?? null,
    'credito_url'   => $ponto['credito_url'] ?? null,
    'audio_url' => $tem_audio
        ? u('data/audio/' . rawurlencode(basename((string) $ponto['audio_arquivo']))) : null,
    'ponto_url' => !empty($ponto['ponto_arquivo'])
        ? u('data/pontos/' . rawurlencode(basename((string) $ponto['ponto_arquivo']))) : null,
    'imagens'   => $imagens,
    'favorito'  => $favorito,
    'linhas'    => $linhas,
]);
