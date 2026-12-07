<?php
/**
 * api/ranking-cantores.php — GET: ranking de cantores (público, JSON).
 * Melhor nota de cada usuário em cada ponto (uma linha por usuário/ponto),
 * ordenada pela nota. Só performances reais registradas em
 * historico_notas aparecem — sem dados inventados; sem performances,
 * a lista vem vazia.
 * Parâmetro opcional ?limite= (padrão 10, máximo 50).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$limite = (int) ($_GET['limite'] ?? 10);
$limite = max(1, min(50, $limite));

$stmt = db()->prepare(
    'SELECT u.nome AS cantor, p.titulo AS ponto, p.id AS ponto_id,
            h.nota, h.afinacao, h.ritmo, h.criado_em
     FROM historico_notas h
     JOIN users u ON u.id = h.user_id
     JOIN pontos p ON p.id = h.ponto_id
     WHERE h.id IN (
         SELECT MIN(h2.id) FROM historico_notas h2
         WHERE h2.nota = (
             SELECT MAX(h3.nota) FROM historico_notas h3
             WHERE h3.user_id = h2.user_id AND h3.ponto_id = h2.ponto_id
         )
         GROUP BY h2.user_id, h2.ponto_id
     )
     ORDER BY h.nota DESC, h.criado_em ASC
     LIMIT ?'
);
$stmt->bindValue(1, $limite, PDO::PARAM_INT);
$stmt->execute();
$itens = $stmt->fetchAll();

// O ranking de cantores não pode apontar para ponto que o público não vê.
if (!is_admin_user()) {
    $itens = array_values(array_filter($itens, static function ($item) {
        $p = buscar_ponto((int) $item['ponto_id']);
        return $p !== null && ponto_visivel_para($p);
    }));
}

foreach ($itens as &$item) {
    $item['ponto_id'] = (int) $item['ponto_id'];
    $item['nota'] = (float) $item['nota'];
    $item['afinacao'] = (float) $item['afinacao'];
    $item['ritmo'] = (float) $item['ritmo'];
    $item['url'] = u('ponto.php?id=' . (int) $item['ponto_id']);
}
unset($item);

json_response(['cantores' => $itens, 'total' => count($itens)]);
