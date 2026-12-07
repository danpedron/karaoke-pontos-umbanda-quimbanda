<?php
/**
 * api/historico.php — GET: histórico de notas do usuário logado (JSON).
 * Parâmetro opcional ?limite= (padrão 20, máximo 100).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$user = api_require_login();

$limite = (int) ($_GET['limite'] ?? 20);
$limite = max(1, min(100, $limite));

$stmt = db()->prepare(
    'SELECT h.id, h.ponto_id, h.nota, h.afinacao, h.ritmo, h.criado_em, p.titulo
     FROM historico_notas h JOIN pontos p ON p.id = h.ponto_id
     WHERE h.user_id = ? ORDER BY h.criado_em DESC LIMIT ?'
);
$stmt->bindValue(1, (int) $user['id'], PDO::PARAM_INT);
$stmt->bindValue(2, $limite, PDO::PARAM_INT);
$stmt->execute();
$itens = $stmt->fetchAll();

foreach ($itens as &$item) {
    $item['id'] = (int) $item['id'];
    $item['ponto_id'] = (int) $item['ponto_id'];
    $item['nota'] = (float) $item['nota'];
    $item['afinacao'] = (float) $item['afinacao'];
    $item['ritmo'] = (float) $item['ritmo'];
    $item['url'] = u('ponto.php?id=' . (int) $item['ponto_id']);
}
unset($item);

json_response(['historico' => $itens, 'total' => count($itens)]);
