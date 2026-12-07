<?php
/**
 * api/pontos.php — GET: lista pública de pontos (JSON).
 * Filtros: ?entidade=Oxum&q=texto. Não inclui pontos ocultos.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = current_user();
$entidade = trim((string) ($_GET['entidade'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));

$sql = 'SELECT id, titulo, entidade, linha, audio_arquivo, ponto_arquivo, status, plays
        FROM pontos WHERE status <> :oculto';
$params = [':oculto' => 'oculto'];
if ($entidade !== '' && in_array($entidade, entidades(), true)) {
    $sql .= ' AND entidade = :entidade';
    $params[':entidade'] = $entidade;
}
if ($q !== '') {
    $sql .= ' AND titulo LIKE :q';
    $params[':q'] = '%' . $q . '%';
}
$sql .= (string) ($_GET['ordem'] ?? '') === 'mais_tocadas'
    ? ' ORDER BY plays DESC, id ASC'
    : ' ORDER BY id';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$pontos = $stmt->fetchAll();

$favoritos = [];
if ($user !== null && $pontos !== []) {
    $ids = array_column($pontos, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT ponto_id FROM favoritos WHERE user_id = ? AND ponto_id IN ($placeholders)");
    $stmt->execute(array_merge([(int) $user['id']], $ids));
    $favoritos = array_column($stmt->fetchAll(), 'ponto_id');
}

$saida = [];
foreach ($pontos as $p) {
    $saida[] = [
        'id'         => (int) $p['id'],
        'titulo'     => $p['titulo'],
        'entidade'   => $p['entidade'],
        'linha'      => $p['linha'],
        'status'     => $p['status'],
        'plays'      => (int) ($p['plays'] ?? 0),
        'tem_audio'  => !empty($p['audio_arquivo']),
        'tem_letra'  => !empty($p['ponto_arquivo']),
        'favorito'   => in_array((int) $p['id'], $favoritos, true),
        'url'        => u('ponto.php?id=' . (int) $p['id']),
        'imagem'     => u('assets/img/entidades/' . entidade_slug((string) $p['entidade']) . '.svg'),
    ];
}

json_response(['pontos' => $saida, 'total' => count($saida)]);
