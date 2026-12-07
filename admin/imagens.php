<?php
/**
 * admin/imagens.php — Biblioteca de imagens do karaokê (só is_admin).
 * Upload de imagens (JPG/PNG/WebP, até 5 MB), lista com prévia, entidade
 * sugerida e contagem de pontos que usam cada imagem, e exclusão.
 *
 * Reutilização: a MESMA imagem pode ser vinculada a vários pontos — o
 * arquivo é guardado uma só vez em data/imagens/ e o vínculo vive em
 * ponto_imagem. Vincular/desvincular e ordenar é feito na edição de cada
 * ponto, em admin/ponto-editar.php ("Imagens do slideshow").
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/uploads.php';

$user = require_admin();
$mensagens = [];
$erros = [];

$filtro_entidade = trim((string) ($_GET['entidade'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Recarregue a página.';
    } else {
        $acao = (string) ($_POST['acao'] ?? '');

        if ($acao === 'upload_imagem') {
            $titulo = trim((string) ($_POST['titulo'] ?? ''));
            $entidade = trim((string) ($_POST['entidade'] ?? ''));
            if ($titulo === '') {
                $erros[] = 'Informe um título para a imagem.';
            } elseif ($entidade !== '' && !in_array($entidade, entidades(), true)) {
                $erros[] = 'Entidade inválida.';
            } else {
                $ext = mb_strtolower(
                    pathinfo((string) ($_FILES['imagem']['name'] ?? ''), PATHINFO_EXTENSION),
                    'UTF-8'
                );
                if (!in_array($ext, imagem_extensoes_permitidas(), true)) {
                    $erros[] = 'Extensão não permitida. Permitidas: '
                        . implode(', ', imagem_extensoes_permitidas()) . '.';
                } else {
                    $arquivo = imagem_nome_arquivo($ext);
                    $destino = IMAGENS_DIR . '/' . $arquivo;
                    $erro = imagem_validar_e_mover(
                        $_FILES['imagem'] ?? [], IMAGEM_MAX_BYTES, $destino
                    );
                    if ($erro !== null) {
                        $erros[] = 'Imagem: ' . $erro;
                    } else {
                        // Miniatura para a lista (se o GD não estiver
                        // disponível, a prévia usa o arquivo original).
                        $miniatura = null;
                        $thumb_arquivo = 'thumb-' . $arquivo;
                        if (imagem_criar_miniatura($destino, IMAGENS_DIR . '/' . $thumb_arquivo)) {
                            $miniatura = $thumb_arquivo;
                        }
                        $stmt = db()->prepare(
                            'INSERT INTO imagens (arquivo, miniatura, titulo, entidade) VALUES (?, ?, ?, ?)'
                        );
                        $stmt->execute([
                            $arquivo, $miniatura, $titulo,
                            $entidade === '' ? null : $entidade,
                        ]);
                        $mensagens[] = 'Imagem "' . $titulo . '" enviada (id '
                            . (int) db()->lastInsertId() . '). Agora vincule-a a um ponto em '
                            . 'Admin → "Imagens do slideshow".';
                    }
                }
            }
        }

        if ($acao === 'excluir_imagem') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = db()->prepare('SELECT * FROM imagens WHERE id = ?');
            $stmt->execute([$id]);
            $img = $stmt->fetch();
            if ($img === false) {
                $erros[] = 'Imagem não encontrada.';
            } else {
                // Os vínculos em ponto_imagem somem sozinhos (ON DELETE
                // CASCADE); os arquivos são apagados do disco aqui.
                foreach (['arquivo', 'miniatura'] as $campo) {
                    if (!empty($img[$campo])) {
                        $arq = IMAGENS_DIR . '/' . basename((string) $img[$campo]);
                        if (is_file($arq)) {
                            unlink($arq);
                        }
                    }
                }
                $stmt = db()->prepare('DELETE FROM imagens WHERE id = ?');
                $stmt->execute([$id]);
                $mensagens[] = 'Imagem "' . (string) $img['titulo'] . '" excluída '
                    . '(arquivo removido e desvinculada de todos os pontos).';
            }
        }
    }
}

// Lista: com a contagem de pontos que usam cada imagem.
$sql = 'SELECT i.*, COUNT(pi.ponto_id) AS usos
        FROM imagens i LEFT JOIN ponto_imagem pi ON pi.imagem_id = i.id';
$params = [];
if ($filtro_entidade !== '' && in_array($filtro_entidade, entidades(), true)) {
    $sql .= ' WHERE i.entidade = ?';
    $params[] = $filtro_entidade;
}
$sql .= ' GROUP BY i.id ORDER BY i.criado_em DESC, i.id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$imagens = $stmt->fetchAll();

pagina_topo('Admin — Biblioteca de imagens', $user, [
    '<link rel="stylesheet" href="' . e(u('assets/css/biblioteca.css')) . '?v=' . e(APP_VERSAO) . '">',
]);
?>

<h1>Biblioteca de imagens</h1>
<p class="subtitulo">Aqui você envia as imagens da reprodução do karaokê. A mesma imagem pode ser usada em vários pontos: o arquivo é guardado uma só vez e cada ponto só <strong>vincula</strong> a imagem, na ordem do slideshow. Para vincular, abra o ponto em <a href="<?= e(u('admin/index.php')) ?>">Admin → Acervo</a> e clique em <strong>Editar</strong>, na seção "Imagens do slideshow".</p>
<p><a href="<?= e(u('admin/index.php')) ?>">← Voltar ao acervo</a></p>

<?php foreach ($mensagens as $m): ?><p class="alerta-ok" role="status"><?= e($m) ?></p><?php endforeach; ?>
<?php foreach ($erros as $erro): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endforeach; ?>

<section aria-label="Enviar imagem">
  <h2>Enviar imagem</h2>
  <form class="formulario form-linha" method="post" action="<?= e(u('admin/imagens.php')) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="acao" value="upload_imagem">
    <label>Título <input type="text" name="titulo" required maxlength="200" placeholder="Ex.: Xangô com machado"></label>
    <label>Entidade / linha (opcional — ajuda a sugerir a imagem ao editar um ponto)
      <select name="entidade">
        <option value="">Sem entidade</option>
        <?php foreach (entidades() as $ent): ?><option value="<?= e($ent) ?>"><?= e($ent) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Arquivo JPG, PNG ou WebP (máx. 5 MB)
      <input type="file" name="imagem" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
    </label>
    <button type="submit" class="botao">Enviar imagem</button>
  </form>
</section>

<section aria-label="Imagens enviadas">
  <h2>Imagens (<?= count($imagens) ?>)</h2>
  <nav class="filtros" aria-label="Filtrar por entidade">
    <a class="chip<?= $filtro_entidade === '' ? ' chip-ativo' : '' ?>" href="<?= e(u('admin/imagens.php')) ?>">Todas</a>
    <?php foreach (entidades() as $ent): ?>
      <a class="chip<?= $filtro_entidade === $ent ? ' chip-ativo' : '' ?>"
         href="<?= e(u('admin/imagens.php?entidade=' . rawurlencode($ent))) ?>"><?= e($ent) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($imagens === []): ?>
    <p class="vazio">Nenhuma imagem enviada ainda. Envie a primeira acima — enquanto não houver imagem vinculada, o karaokê continua usando a arte da entidade.</p>
  <?php else: ?>
    <div class="bib-grade">
      <?php foreach ($imagens as $img): ?>
        <?php $previa = !empty($img['miniatura']) ? imagem_url((string) $img['miniatura']) : imagem_url((string) $img['arquivo']); ?>
        <article class="bib-item">
          <a href="<?= e(imagem_url((string) $img['arquivo'])) ?>" target="_blank" rel="noopener">
            <img class="bib-thumb" src="<?= e($previa) ?>" alt="<?= e((string) $img['titulo']) ?>" loading="lazy">
          </a>
          <div class="bib-meta">
            <strong>#<?= (int) $img['id'] ?> — <?= e((string) $img['titulo']) ?></strong>
            <?php if (!empty($img['entidade'])): ?><span class="etiqueta"><?= e((string) $img['entidade']) ?></span><?php endif; ?>
            <span>Usada em <?= (int) $img['usos'] ?> ponto(s)</span>
            <span><?= e(date('d/m/Y H:i', strtotime((string) $img['criado_em']))) ?></span>
          </div>
          <form method="post" action="<?= e(u('admin/imagens.php')) ?>" onsubmit="return confirm('Excluir a imagem &quot;<?= e((string) $img['titulo']) ?>&quot;? Ela será desvinculada de todos os pontos.');">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="excluir_imagem">
            <input type="hidden" name="id" value="<?= (int) $img['id'] ?>">
            <button type="submit" class="botao botao-perigo">Excluir</button>
          </form>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php pagina_rodape(['assets/js/app.js']); ?>
