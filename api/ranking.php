<?php
/**
 * api/ranking.php — GET: ranking de mais tocadas (JSON).
 * Top 10 por execuções (plays DESC, id ASC como desempate). Sem plays ainda,
 * devolve os pontos com 0 — nunca inventa números.
 * Parâmetro opcional: ?limite=N (padrão 10, máximo 50).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$limite = (int) ($_GET['limite'] ?? 10);
if ($limite < 1) {
    $limite = 10;
}
if ($limite > 50) {
    $limite = 50;
}

$stmt = db()->prepare(
    'SELECT id, titulo, entidade, linha, audio_arquivo, ponto_arquivo, status,
            contribuicao_status, plays
     FROM pontos WHERE status <> :oculto ORDER BY plays DESC, id ASC LIMIT :limite'
);
$stmt->bindValue(':oculto', 'oculto', PDO::PARAM_STR);
$stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
$stmt->execute();
// Ranking público só com pontos completos e aprovados; o admin vê todos.
$pontos = pontos_visiveis($stmt->fetchAll(), current_user());

$saida = [];
foreach ($pontos as $p) {
    $comp = ponto_completude($p);
    $saida[] = [
        'posicao'         => count($saida) + 1,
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
        'url'             => u('ponto.php?id=' . (int) $p['id']),
        'imagem'          => u('assets/img/entidades/' . entidade_slug((string) $p['entidade']) . '.svg'),
    ];
}

json_response(['ranking' => $saida, 'total' => count($saida)]);
