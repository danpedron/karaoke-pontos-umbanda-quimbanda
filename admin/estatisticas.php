<?php
/**
 * admin/estatisticas.php — Estatísticas de acesso e uso (só admin).
 *
 * Tudo com dados reais do banco — nada inventado:
 * - Usuários: total, novos hoje / 7 dias / 30 dias, cadastros por dia
 *   (últimos 30 dias, tabela + gráfico de barras em CSS puro).
 * - Plays: total histórico (pontos.plays) e, a partir da instalação da
 *   migration 004, plays por dia (plays_log) — sem retroativos, e a página
 *   diz desde quando o registro existe.
 * - Visitas: carregamentos de página (tabela `acessos`, também só a partir
 *   da migration 004), hoje / 7 dias / 30 dias e por dia (últimos 14 dias).
 * - Mais tocadas (Top 10 por plays), mais favoritados, melhores cantores
 *   (melhor nota de cada usuário em cada ponto), contribuições e remoções
 *   por status.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();

/** Conta linhas com filtro de data, devolvendo 0 se a tabela não existir. */
function contar_desde(string $tabela, string $coluna_data, string $desde): int
{
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM $tabela WHERE $coluna_data >= ?");
        $stmt->execute([$desde]);
        return (int) ($stmt->fetchColumn() ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

/** Linhas por dia (últimos N dias) de uma tabela. Devolve [data => total]. */
function por_dia(string $tabela, string $coluna_data, int $dias): array
{
    try {
        $stmt = db()->prepare(
            "SELECT DATE($coluna_data) AS dia, COUNT(*) AS total FROM $tabela
             WHERE $coluna_data >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
             GROUP BY DATE($coluna_data) ORDER BY dia ASC"
        );
        $stmt->execute([$dias]);
        $mapa = [];
        foreach ($stmt->fetchAll() as $row) {
            $mapa[(string) $row['dia']] = (int) $row['total'];
        }
        return $mapa;
    } catch (Throwable $e) {
        return [];
    }
}

/** Série completa dos últimos N dias, com 0 nos dias sem registro. */
function serie_dias(array $mapa, int $dias): array
{
    $serie = [];
    for ($i = $dias - 1; $i >= 0; $i--) {
        $dia = date('Y-m-d', strtotime("-$i days"));
        $serie[$dia] = $mapa[$dia] ?? 0;
    }
    return $serie;
}

$hoje = date('Y-m-d');
$ha_7d = date('Y-m-d', strtotime('-7 days'));
$ha_30d = date('Y-m-d', strtotime('-30 days'));

// --- Usuários ---
$total_usuarios = (int) (db()->query('SELECT COUNT(*) FROM users')->fetchColumn() ?? 0);
$novos_hoje = contar_desde('users', 'criado_em', $hoje . ' 00:00:00');
$novos_7d = contar_desde('users', 'criado_em', $ha_7d . ' 00:00:00');
$novos_30d = contar_desde('users', 'criado_em', $ha_30d . ' 00:00:00');
$cadastros_dia = serie_dias(por_dia('users', 'criado_em', 30), 30);

// --- Plays ---
$total_plays = (int) (db()->query('SELECT COALESCE(SUM(plays), 0) FROM pontos')->fetchColumn() ?? 0);
$plays_hoje = contar_desde('plays_log', 'criado_em', $hoje . ' 00:00:00');
$plays_7d = contar_desde('plays_log', 'criado_em', $ha_7d . ' 00:00:00');
$plays_30d = contar_desde('plays_log', 'criado_em', $ha_30d . ' 00:00:00');
$plays_dia = serie_dias(por_dia('plays_log', 'criado_em', 14), 14);
try {
    $plays_log_desde = db()->query('SELECT MIN(criado_em) FROM plays_log')->fetchColumn();
} catch (Throwable $e) {
    $plays_log_desde = false;
}

// --- Visitas (carregamentos de página) ---
$visitas_hoje = contar_desde('acessos', 'criado_em', $hoje . ' 00:00:00');
$visitas_7d = contar_desde('acessos', 'criado_em', $ha_7d . ' 00:00:00');
$visitas_30d = contar_desde('acessos', 'criado_em', $ha_30d . ' 00:00:00');
$visitas_dia = serie_dias(por_dia('acessos', 'criado_em', 14), 14);
try {
    $acessos_desde = db()->query('SELECT MIN(criado_em) FROM acessos')->fetchColumn();
} catch (Throwable $e) {
    $acessos_desde = false;
}

// --- Rankings ---
$mais_tocadas = db()->query(
    'SELECT id, titulo, entidade, plays FROM pontos ORDER BY plays DESC, id ASC LIMIT 10'
)->fetchAll();

try {
    $mais_favoritados = db()->query(
        'SELECT p.id, p.titulo, p.entidade, COUNT(f.user_id) AS total
         FROM pontos p JOIN favoritos f ON f.ponto_id = p.id
         GROUP BY p.id ORDER BY total DESC, p.id ASC LIMIT 10'
    )->fetchAll();
} catch (Throwable $e) {
    $mais_favoritados = [];
}

$melhores_cantores = db()->query(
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
     LIMIT 10'
)->fetchAll();

// --- Contribuições e remoções por status ---
function contar_por_status(string $tabela, string $coluna): array
{
    try {
        $rows = db()->query("SELECT $coluna AS s, COUNT(*) AS total FROM $tabela GROUP BY $coluna")->fetchAll();
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[(string) $r['s']] = (int) $r['total'];
        }
        return $mapa;
    } catch (Throwable $e) {
        return [];
    }
}
$contribuicoes = contar_por_status('pontos', 'contribuicao_status');
$remocoes = contar_por_status('remocao_pedidos', 'status');

/** Maior valor de uma série (para o gráfico de barras). */
function max_serie(array $serie): int
{
    return $serie === [] ? 0 : max($serie);
}

/** Um gráfico de barras em CSS puro: uma barra por dia, altura %. */
function grafico_barras(array $serie, string $rotulo): void
{
    $max = max_serie($serie);
    ?>
    <div class="grafico" role="img" aria-label="<?= e($rotulo) ?>">
      <?php foreach ($serie as $dia => $total): ?>
        <?php $altura = $max > 0 ? (int) round($total / $max * 100) : 0; ?>
        <div class="grafico-barra" title="<?= e(date('d/m', strtotime($dia)) . ': ' . $total) ?>">
          <span class="grafico-valor"><?= $total > 0 ? $total : '' ?></span>
          <span class="grafico-coluna" style="height: <?= $altura ?>%"></span>
          <span class="grafico-dia"><?= e(date('d/m', strtotime($dia))) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
}

pagina_topo('Admin — Estatísticas', $user);
?>

<h1>Estatísticas</h1>
<p class="subtitulo"><a href="<?= e(u('admin/index.php')) ?>">← Voltar ao acervo</a> · <a href="<?= e(u('admin/usuarios.php')) ?>">Gerenciar usuários</a> · Só dados reais do banco. Visitas e plays por período valem a partir do registro criado nesta versão — não há dados retroativos.</p>

<section aria-label="Totais">
  <h2>Resumo</h2>
  <div class="estat-cards">
    <div class="estat-card"><strong><?= $total_usuarios ?></strong><span>usuários cadastrados</span></div>
    <div class="estat-card"><strong><?= $novos_hoje ?></strong><span>novos hoje</span></div>
    <div class="estat-card"><strong><?= $novos_7d ?></strong><span>novos nos últimos 7 dias</span></div>
    <div class="estat-card"><strong><?= $novos_30d ?></strong><span>novos nos últimos 30 dias</span></div>
    <div class="estat-card"><strong><?= $total_plays ?></strong><span>execuções no total</span></div>
    <div class="estat-card"><strong><?= $visitas_hoje ?></strong><span>visitas hoje</span></div>
    <div class="estat-card"><strong><?= $visitas_7d ?></strong><span>visitas nos últimos 7 dias</span></div>
    <div class="estat-card"><strong><?= $visitas_30d ?></strong><span>visitas nos últimos 30 dias</span></div>
  </div>
</section>

<section aria-label="Cadastros por dia">
  <h2>Cadastros por dia — últimos 30 dias</h2>
  <?php if (max_serie($cadastros_dia) === 0): ?>
    <p class="vazio">Nenhum cadastro novo nos últimos 30 dias.</p>
  <?php else: ?>
    <?php grafico_barras($cadastros_dia, 'Cadastros por dia nos últimos 30 dias'); ?>
  <?php endif; ?>
  <table class="tabela">
    <thead><tr><th>Data</th><th>Cadastros</th></tr></thead>
    <tbody>
      <?php foreach (array_reverse($cadastros_dia, true) as $dia => $total): ?>
        <tr><td><?= e(date('d/m/Y', strtotime($dia))) ?></td><td><?= $total ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section aria-label="Plays e visitas por dia">
  <h2>Plays e visitas por dia — últimos 14 dias</h2>
  <?php if ($plays_log_desde === false || $plays_log_desde === null): ?>
    <p class="aviso">O registro de plays por dia começou agora (migration 004) e ainda não tem dados — o total histórico de execuções está no resumo acima.</p>
  <?php else: ?>
    <p class="subtitulo">Plays por dia registrados desde <?= e(date('d/m/Y H:i', strtotime((string) $plays_log_desde))) ?>. Hoje: <?= $plays_hoje ?> · 7 dias: <?= $plays_7d ?> · 30 dias: <?= $plays_30d ?>.</p>
    <?php grafico_barras($plays_dia, 'Plays por dia nos últimos 14 dias'); ?>
  <?php endif; ?>
  <?php if ($acessos_desde === false || $acessos_desde === null): ?>
    <p class="aviso">O registro de visitas começou agora (migration 004) e ainda não tem dados.</p>
  <?php else: ?>
    <p class="subtitulo">Visitas registradas desde <?= e(date('d/m/Y H:i', strtotime((string) $acessos_desde))) ?>.</p>
    <?php grafico_barras($visitas_dia, 'Visitas por dia nos últimos 14 dias'); ?>
  <?php endif; ?>
  <table class="tabela">
    <thead><tr><th>Data</th><th>Plays</th><th>Visitas</th></tr></thead>
    <tbody>
      <?php foreach (array_reverse($plays_dia, true) as $dia => $total): ?>
        <tr><td><?= e(date('d/m/Y', strtotime($dia))) ?></td><td><?= $total ?></td><td><?= $visitas_dia[$dia] ?? 0 ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section aria-label="Mais tocadas">
  <h2>Mais tocadas — Top 10</h2>
  <?php if ($mais_tocadas === [] || $total_plays === 0): ?>
    <p class="vazio">Ainda sem execuções registradas.</p>
  <?php else: ?>
    <table class="tabela">
      <thead><tr><th>#</th><th>Ponto</th><th>Entidade</th><th>Execuções</th></tr></thead>
      <tbody>
        <?php foreach ($mais_tocadas as $pos => $p): ?>
          <tr><td><?= $pos + 1 ?></td><td><a href="<?= e(u('ponto.php?id=' . (int) $p['id'])) ?>"><?= e((string) $p['titulo']) ?></a></td><td><?= e((string) $p['entidade']) ?></td><td><?= (int) $p['plays'] ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>

<section aria-label="Mais favoritados">
  <h2>Pontos mais favoritados — Top 10</h2>
  <?php if ($mais_favoritados === []): ?>
    <p class="vazio">Nenhum favorito registrado ainda.</p>
  <?php else: ?>
    <table class="tabela">
      <thead><tr><th>#</th><th>Ponto</th><th>Entidade</th><th>Favoritos</th></tr></thead>
      <tbody>
        <?php foreach ($mais_favoritados as $pos => $p): ?>
          <tr><td><?= $pos + 1 ?></td><td><a href="<?= e(u('ponto.php?id=' . (int) $p['id'])) ?>"><?= e((string) $p['titulo']) ?></a></td><td><?= e((string) $p['entidade']) ?></td><td><?= (int) $p['total'] ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>

<section aria-label="Melhores cantores">
  <h2>Melhores cantores — Top 10</h2>
  <?php if ($melhores_cantores === []): ?>
    <p class="vazio">Ainda ninguém cantou com o microfone.</p>
  <?php else: ?>
    <table class="tabela">
      <thead><tr><th>#</th><th>Cantor</th><th>Ponto</th><th>Nota</th><th>Data</th></tr></thead>
      <tbody>
        <?php foreach ($melhores_cantores as $pos => $c): ?>
          <tr><td><?= $pos + 1 ?></td><td><?= e((string) $c['cantor']) ?></td><td><a href="<?= e(u('ponto.php?id=' . (int) $c['ponto_id'])) ?>"><?= e((string) $c['ponto']) ?></a></td><td><?= e(number_format((float) $c['nota'], 1, ',', '.')) ?></td><td><?= e(date('d/m/Y H:i', strtotime((string) $c['criado_em']))) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>

<section aria-label="Contribuições e remoções">
  <h2>Contribuições e pedidos de remoção</h2>
  <table class="tabela">
    <thead><tr><th>Tipo</th><th>Status</th><th>Total</th></tr></thead>
    <tbody>
      <tr><td>Contribuições de membros</td><td>pendentes</td><td><?= $contribuicoes['pendente'] ?? 0 ?></td></tr>
      <tr><td>Contribuições de membros</td><td>aprovadas</td><td><?= $contribuicoes['aprovado'] ?? 0 ?></td></tr>
      <tr><td>Contribuições de membros</td><td>rejeitadas</td><td><?= $contribuicoes['rejeitado'] ?? 0 ?></td></tr>
      <tr><td>Pedidos de remoção</td><td>pendentes</td><td><?= $remocoes['pendente'] ?? 0 ?></td></tr>
      <tr><td>Pedidos de remoção</td><td>resolvidos</td><td><?= $remocoes['resolvido'] ?? 0 ?></td></tr>
    </tbody>
  </table>
  <p><a href="<?= e(u('admin/index.php')) ?>">Revisar contribuições pendentes</a> · <a href="<?= e(u('admin/remocoes.php')) ?>">Revisar pedidos de remoção</a></p>
</section>

<?php pagina_rodape(['assets/js/app.js']); ?>
