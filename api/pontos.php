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

$sql = 'SELECT id, titulo, entidade, linha, audio_arquivo, ponto_arquivo, status,
               contribuicao_status, plays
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
// Pontos incompletos (sem áudio, sem letra ou sem sincronismo) ficam
// ocultos do público; o admin vê todos, com o motivo da incompletude.
$pontos = pontos_visiveis($stmt->fetchAll(), $user);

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
    $comp = ponto_completude($p);
    $saida[] = [
        'id'              => (int) $p['id'],
        'titulo'          => $p['titulo'],
        'entidade'        => $p['entidade'],
        'linha'           => $p['linha'],
        'status'          => $p['status'],
        'plays'           => (int) ($p['plays'] ?? 0),
        'tem_audio'       => $comp['tem_audio'],
        'tem_letra'       => $comp['tem_letra'],
        'tem_sincronismo' => $comp['tem_sincronismo'],
        'completo'        => $comp['completo'],
        'faltando'        => $comp['faltando'],
        'favorito'        => in_array((int) $p['id'], $favoritos, true),
        'url'             => u('ponto.php?id=' . (int) $p['id']),
        'imagem'          => u('assets/img/entidades/' . entidade_slug((string) $p['entidade']) . '.svg'),
    ];
}

json_response(['pontos' => $saida, 'total' => count($saida)]);
