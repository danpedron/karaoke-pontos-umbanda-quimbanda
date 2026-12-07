<?php
/**
 * admin/index.php — Administração do acervo (só is_admin).
 * Listar pontos, criar, editar título/entidade/linha, publicar/despublicar,
 * excluir e enviar MP3 e arquivo .ponto/.txt. Uploads validados em
 * includes/uploads.php. Tudo com CSRF e prepared statements.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/uploads.php';

$user = require_admin();
$mensagens = [];
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erros[] = 'Sessão expirada ou formulário inválido. Recarregue a página.';
    } else {
        $acao = (string) ($_POST['acao'] ?? '');

        if ($acao === 'criar') {
            $titulo = trim((string) ($_POST['titulo'] ?? ''));
            $entidade = trim((string) ($_POST['entidade'] ?? ''));
            $linha = trim((string) ($_POST['linha'] ?? 'Umbanda'));
            if ($titulo === '' || !in_array($entidade, entidades(), true)) {
                $erros[] = 'Informe título e entidade válida para criar o ponto.';
            } else {
                $stmt = db()->prepare(
                    'INSERT INTO pontos (titulo, entidade, linha, status) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$titulo, $entidade, $linha, 'aguardando']);
                $mensagens[] = 'Ponto "' . $titulo . '" criado (id ' . (int) db()->lastInsertId() . ').';
            }
        }

        if ($acao === 'editar') {
            $id = (int) ($_POST['id'] ?? 0);
            $titulo = trim((string) ($_POST['titulo'] ?? ''));
            $entidade = trim((string) ($_POST['entidade'] ?? ''));
            $linha = trim((string) ($_POST['linha'] ?? 'Umbanda'));
            $status = (string) ($_POST['status'] ?? 'aguardando');
            if ($id <= 0 || buscar_ponto($id) === null) {
                $erros[] = 'Ponto não encontrado.';
            } elseif ($titulo === '' || !in_array($entidade, entidades(), true)
                || !in_array($status, ['aguardando', 'publicado', 'oculto'], true)) {
                $erros[] = 'Dados inválidos para editar o ponto.';
            } else {
                $stmt = db()->prepare(
                    'UPDATE pontos SET titulo = ?, entidade = ?, linha = ?, status = ? WHERE id = ?'
                );
                $stmt->execute([$titulo, $entidade, $linha, $status, $id]);
                $mensagens[] = 'Ponto #' . $id . ' atualizado.';
            }
        }

        if ($acao === 'excluir') {
            $id = (int) ($_POST['id'] ?? 0);
            $ponto = $id > 0 ? buscar_ponto($id) : null;
            if ($ponto === null) {
                $erros[] = 'Ponto não encontrado.';
            } else {
                foreach (['audio_arquivo' => AUDIO_DIR, 'ponto_arquivo' => PONTO_DIR] as $campo => $dir) {
                    if (!empty($ponto[$campo])) {
                        $arq = $dir . '/' . basename((string) $ponto[$campo]);
                        if (is_file($arq)) {
                            unlink($arq);
                        }
                    }
                }
                $stmt = db()->prepare('DELETE FROM pontos WHERE id = ?');
                $stmt->execute([$id]);
                $mensagens[] = 'Ponto #' . $id . ' excluído (arquivos removidos junto).';
            }
        }

        if ($acao === 'upload_audio') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0 || buscar_ponto($id) === null) {
                $erros[] = 'Ponto não encontrado.';
            } else {
                $destino = AUDIO_DIR . '/' . audio_nome_ponto($id);
                $erro = upload_validar_e_mover(
                    $_FILES['audio'] ?? [], ['mp3'], UPLOAD_MAX_MB * 1024 * 1024, $destino
                );
                if ($erro !== null) {
                    $erros[] = 'Áudio: ' . $erro;
                } else {
                    $stmt = db()->prepare('UPDATE pontos SET audio_arquivo = ? WHERE id = ?');
                    $stmt->execute([audio_nome_ponto($id), $id]);
                    $mensagens[] = 'Áudio do ponto #' . $id . ' enviado.';
                }
            }
        }

        if ($acao === 'upload_ponto') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0 || buscar_ponto($id) === null) {
                $erros[] = 'Ponto não encontrado.';
            } else {
                $destino = PONTO_DIR . '/' . ponto_nome_ponto($id);
                $erro = upload_validar_e_mover(
                    $_FILES['ponto'] ?? [], ['ponto', 'txt'], 1024 * 1024, $destino
                );
                if ($erro !== null) {
                    $erros[] = 'Letra: ' . $erro;
                } else {
                    require_once __DIR__ . '/../includes/ponto_parser.php';
                    $parse = ponto_parse_arquivo($destino);
                    if ($parse === null || $parse['linhas'] === []) {
                        unlink($destino);
                        $erros[] = 'Letra: o arquivo não tem nenhuma linha válida.';
                    } else {
                        $stmt = db()->prepare('UPDATE pontos SET ponto_arquivo = ? WHERE id = ?');
                        $stmt->execute([ponto_nome_ponto($id), $id]);
                        $mensagens[] = 'Letra do ponto #' . $id . ' enviada (' . count($parse['linhas']) . ' linhas).';
                    }
                }
            }
        }

        if ($acao === 'vincular_imagens') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0 || buscar_ponto($id) === null) {
                $erros[] = 'Ponto não encontrado.';
            } else {
                // IDs marcados, na ordem do formulário; a ordem do slideshow
                // vem do campo numérico (vazio = posição na lista marcada).
                $selecionadas = [];
                foreach ((array) ($_POST['imagens'] ?? []) as $img_id) {
                    $img_id = (int) $img_id;
                    if ($img_id > 0 && !in_array($img_id, $selecionadas, true)) {
                        $selecionadas[] = $img_id;
                    }
                }
                $ordens = (array) ($_POST['ordem'] ?? []);
                $stmt = db()->prepare('SELECT id FROM imagens WHERE id = ?');
                $validas = [];
                foreach ($selecionadas as $img_id) {
                    $stmt->execute([$img_id]);
                    if ($stmt->fetch()) {
                        $validas[] = $img_id;
                    }
                }
                db()->beginTransaction();
                $stmt = db()->prepare('DELETE FROM ponto_imagem WHERE ponto_id = ?');
                $stmt->execute([$id]);
                $stmt = db()->prepare(
                    'INSERT INTO ponto_imagem (ponto_id, imagem_id, ordem) VALUES (?, ?, ?)'
                );
                foreach ($validas as $pos => $img_id) {
                    $ordem = $ordens[(string) $img_id] ?? $ordens[$img_id] ?? '';
                    $ordem = $ordem === '' ? $pos : max(0, (int) $ordem);
                    $stmt->execute([$id, $img_id, $ordem]);
                }
                db()->commit();
                $mensagens[] = 'Imagens do ponto #' . $id . ' atualizadas ('
                    . count($validas) . ' vinculada(s)). '
                    . (count($validas) === 0
                        ? 'Sem imagens vinculadas, o karaokê usa a arte da entidade.'
                        : 'O slideshow passa a usar essas imagens, na ordem definida.');
            }
        }
    }
}

$pontos = db()->query('SELECT * FROM pontos ORDER BY id')->fetchAll();

// Biblioteca de imagens (para o seletor de cada ponto) e vínculos atuais.
$imagens_bib = db()->query('SELECT * FROM imagens ORDER BY entidade, titulo, id')->fetchAll();
$vinculadas_por_ponto = [];
foreach ($pontos as $p) {
    $vinculadas_por_ponto[(int) $p['id']] = imagens_do_ponto((int) $p['id']);
}

pagina_topo('Admin — Acervo', $user, [
    '<link rel="stylesheet" href="' . e(u('assets/css/biblioteca.css')) . '?v=' . e(APP_VERSAO) . '">',
]);
?>

<h1>Administração do acervo</h1>
<p class="subtitulo">Aqui você cria e edita pontos, envia o MP3 e a letra sincronizada (.ponto) e publica ou despublica. Pontos "ocultos" somem do catálogo público. As imagens do karaokê ficam na <a href="<?= e(u('admin/imagens.php')) ?>">Biblioteca de imagens</a> — a mesma imagem pode ser usada em vários pontos.</p>

<?php foreach ($mensagens as $m): ?><p class="alerta-ok" role="status"><?= e($m) ?></p><?php endforeach; ?>
<?php foreach ($erros as $erro): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endforeach; ?>

<section aria-label="Criar ponto">
  <h2>Criar ponto</h2>
  <form class="formulario form-linha" method="post" action="<?= e(u('admin/index.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="acao" value="criar">
    <label>Título <input type="text" name="titulo" required maxlength="200"></label>
    <label>Entidade
      <select name="entidade" required>
        <?php foreach (entidades() as $ent): ?><option value="<?= e($ent) ?>"><?= e($ent) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Linha <input type="text" name="linha" value="Umbanda" required maxlength="60"></label>
    <button type="submit" class="botao">Criar ponto</button>
  </form>
</section>

<section aria-label="Lista de pontos">
  <h2>Pontos (<?= count($pontos) ?>)</h2>
  <?php if ($pontos === []): ?>
    <p class="vazio">Nenhum ponto cadastrado.</p>
  <?php else: ?>
    <?php foreach ($pontos as $p): ?>
      <article class="admin-ponto">
        <header>
          <strong>#<?= (int) $p['id'] ?> — <?= e((string) $p['titulo']) ?></strong>
          <span class="etiqueta"><?= e((string) $p['entidade']) ?></span>
          <span class="linha"><?= e((string) $p['linha']) ?></span>
          <span class="<?= $p['status'] === 'publicado' ? 'ok' : 'pendente' ?>">status: <?= e((string) $p['status']) ?></span>
          <span class="<?= !empty($p['audio_arquivo']) ? 'ok' : 'pendente' ?>">áudio: <?= !empty($p['audio_arquivo']) ? 'sim' : 'a enviar' ?></span>
          <span class="<?= !empty($p['ponto_arquivo']) ? 'ok' : 'pendente' ?>">letra: <?= !empty($p['ponto_arquivo']) ? 'sim' : 'a enviar' ?></span>
          <a href="<?= e(u('ponto.php?id=' . (int) $p['id'])) ?>">ver</a>
          <a href="<?= e(u('editor/index.php?id=' . (int) $p['id'])) ?>">editor</a>
        </header>

        <form class="formulario form-linha" method="post" action="<?= e(u('admin/index.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="acao" value="editar">
          <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
          <label>Título <input type="text" name="titulo" value="<?= e((string) $p['titulo']) ?>" required maxlength="200"></label>
          <label>Entidade
            <select name="entidade" required>
              <?php foreach (entidades() as $ent): ?>
                <option value="<?= e($ent) ?>"<?= $ent === $p['entidade'] ? ' selected' : '' ?>><?= e($ent) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Linha <input type="text" name="linha" value="<?= e((string) $p['linha']) ?>" required maxlength="60"></label>
          <label>Status
            <select name="status">
              <?php foreach (['aguardando' => 'Aguardando', 'publicado' => 'Publicado', 'oculto' => 'Oculto'] as $valor => $rotulo): ?>
                <option value="<?= e($valor) ?>"<?= $valor === $p['status'] ? ' selected' : '' ?>><?= e($rotulo) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button type="submit" class="botao botao-secundario">Salvar</button>
        </form>

        <div class="admin-uploads">
          <form method="post" action="<?= e(u('admin/index.php')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="upload_audio">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <label>MP3 (máx. <?= UPLOAD_MAX_MB ?> MB)
              <input type="file" name="audio" accept=".mp3,audio/mpeg" required>
            </label>
            <button type="submit" class="botao botao-secundario">Enviar áudio</button>
          </form>
          <form method="post" action="<?= e(u('admin/index.php')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="upload_ponto">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <label>Letra .ponto/.txt (máx. 1 MB)
              <input type="file" name="ponto" accept=".ponto,.txt,text/plain" required>
            </label>
            <button type="submit" class="botao botao-secundario">Enviar letra</button>
          </form>
          <form method="post" action="<?= e(u('admin/index.php')) ?>" onsubmit="return confirm('Excluir o ponto #<?= (int) $p['id'] ?> e seus arquivos?');">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="excluir">
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <button type="submit" class="botao botao-perigo">Excluir</button>
          </form>
        </div>

        <?php
          // Imagens do slideshow: vinculadas (marcadas, com a ordem atual),
          // sugestões da mesma entidade e as demais da biblioteca. A mesma
          // imagem pode ser vinculada a vários pontos — só o vínculo muda.
          $vinculadas = $vinculadas_por_ponto[(int) $p['id']] ?? [];
          $ordem_atual = [];
          foreach ($vinculadas as $v) { $ordem_atual[(int) $v['id']] = (int) ($v['ordem'] ?? 0); }
          $ids_vinculados = array_keys($ordem_atual);
          $sugestoes = array_values(array_filter(
              $imagens_bib,
              static fn ($img) => !in_array((int) $img['id'], $ids_vinculados, true)
                  && (string) $img['entidade'] === (string) $p['entidade']
          ));
          $outras = array_values(array_filter(
              $imagens_bib,
              static fn ($img) => !in_array((int) $img['id'], $ids_vinculados, true)
                  && (string) $img['entidade'] !== (string) $p['entidade']
          ));
          $grupos_picker = [
              ['rotulo' => 'Neste ponto (slideshow, na ordem)', 'itens' => $vinculadas, 'vinculado' => true],
              ['rotulo' => 'Sugestões — mesma entidade (' . (string) $p['entidade'] . ')', 'itens' => $sugestoes, 'vinculado' => false],
              ['rotulo' => 'Outras imagens da biblioteca', 'itens' => $outras, 'vinculado' => false],
          ];
        ?>
        <section class="img-picker" aria-label="Imagens do slideshow do ponto #<?= (int) $p['id'] ?>">
          <h3>Imagens do slideshow</h3>
          <?php if ($imagens_bib === []): ?>
            <p class="vazio">Nenhuma imagem na biblioteca ainda. Envie uma em
              <a href="<?= e(u('admin/imagens.php')) ?>">Biblioteca de imagens</a> e volte aqui para vincular.
              Sem imagem vinculada, o karaokê usa a arte da entidade.</p>
          <?php else: ?>
            <p class="subtitulo">Marque as imagens deste ponto e defina a ordem do slideshow (0 = primeira). Uma imagem pode estar em vários pontos — desmarcar aqui só tira o vínculo deste ponto, sem apagar o arquivo.</p>
            <form method="post" action="<?= e(u('admin/index.php')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="acao" value="vincular_imagens">
              <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <?php foreach ($grupos_picker as $grupo): ?>
                <?php if ($grupo['itens'] === []) { continue; } ?>
                <div class="img-picker-grupo">
                  <p><?= e($grupo['rotulo']) ?> (<?= count($grupo['itens']) ?>)</p>
                  <div class="img-picker-grade">
                    <?php foreach ($grupo['itens'] as $img): ?>
                      <?php
                        $img_id = (int) $img['id'];
                        $marcado = in_array($img_id, $ids_vinculados, true);
                        $previa = !empty($img['miniatura']) ? imagem_url((string) $img['miniatura']) : imagem_url((string) $img['arquivo']);
                      ?>
                      <label class="img-picker-item">
                        <input type="checkbox" name="imagens[]" value="<?= $img_id ?>"<?= $marcado ? ' checked' : '' ?>>
                        <img src="<?= e($previa) ?>" alt="<?= e((string) $img['titulo']) ?>" loading="lazy">
                        <strong><?= e((string) $img['titulo']) ?></strong>
                        <span class="img-picker-ordem">Ordem
                          <input type="number" name="ordem[<?= $img_id ?>]" min="0" step="1"
                                 value="<?= $marcado ? (int) $ordem_atual[$img_id] : '' ?>" placeholder="0">
                        </span>
                        <?php if ($marcado): ?><span class="img-picker-vinculadas">✓ vinculada</span><?php endif; ?>
                      </label>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endforeach; ?>
              <button type="submit" class="botao botao-secundario">Salvar imagens do ponto</button>
            </form>
          <?php endif; ?>
        </section>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<?php pagina_rodape(['assets/js/app.js']); ?>
