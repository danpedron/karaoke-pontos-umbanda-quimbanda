<?php
/**
 * admin/ponto-editar.php — Tela exclusiva de cadastro/edição de um ponto (só admin).
 *
 * Um ponto por vez, numa página só dele — nada de formulário embutido no meio
 * da listagem do admin (o problema antigo: ao enviar, a página voltava o
 * scroll para o topo e o Dan já sobrescreveu letra e áudio sem perceber).
 *
 * Aqui cada salvamento volta para ESTA MESMA tela, na seção que foi salva
 * (redirecionamento com #ancora), com mensagem de confirmação — nunca para
 * a lista. E áudio/letra só são substituídos com confirmação explícita:
 * o arquivo atual é mostrado, e o envio de um novo exige marcar a caixa
 * "Substituir o arquivo atual"; antes de substituir, o arquivo antigo vai
 * para um backup .bak-<data/hora> no mesmo diretório.
 *
 * Seções: Dados (título, entidade, linha, status, créditos), Áudio (MP3),
 * Letra (.ponto/.txt + link para o editor de sincronismo), Imagens do
 * slideshow (biblioteca) e Excluir. Sem ?id, a tela cria um ponto novo.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/uploads.php';

$user = require_admin();

/** Redireciona de volta para esta tela de edição (ou para a lista, ao excluir). */
function voltar_editar(int $id, string $ancora = '', string $ok = '', string $erro = ''): void
{
    $url = u('admin/ponto-editar.php') . ($id > 0 ? '?id=' . $id : '');
    $params = [];
    if ($ok !== '') {
        $params['ok'] = $ok;
    }
    if ($erro !== '') {
        $params['erro'] = $erro;
    }
    if ($params !== []) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
    }
    if ($ancora !== '') {
        $url .= '#' . $ancora;
    }
    header('Location: ' . $url);
    exit;
}

/** URL de origem válida: vazia (sem link) ou http(s)://... */
function url_origem_valida(string $url): bool
{
    if ($url === '') {
        return true;
    }
    return (bool) preg_match('#^https?://#i', $url)
        && filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/** Tamanho de arquivo legível. Ex.: 1536 -> "1,5 KB". */
function tamanho_legivel(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $unidades = ['KB', 'MB', 'GB'];
    $valor = (float) $bytes / 1024;
    foreach ($unidades as $i => $unidade) {
        if ($valor < 1024 || $i === count($unidades) - 1) {
            return number_format($valor, $valor < 10 ? 1 : 0, ',', '.') . ' ' . $unidade;
        }
        $valor /= 1024;
    }
    return (string) $bytes . ' B';
}

$id = (int) ($_GET['id'] ?? 0);
$ponto = $id > 0 ? buscar_ponto($id) : null;
$eh_novo = $ponto === null;

// --- Ações (POST) ------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        die('Sessão expirada ou formulário inválido. Recarregue a página.');
    }
    $acao = (string) ($_POST['acao'] ?? '');
    $id_post = (int) ($_POST['id'] ?? 0);
    $alvo = $id_post > 0 ? buscar_ponto($id_post) : null;

    if ($acao === 'criar') {
        $titulo = trim((string) ($_POST['titulo'] ?? ''));
        $entidade = trim((string) ($_POST['entidade'] ?? ''));
        $linha = trim((string) ($_POST['linha'] ?? 'Umbanda'));
        $credito_autor = trim((string) ($_POST['credito_autor'] ?? ''));
        $credito_fonte = trim((string) ($_POST['credito_fonte'] ?? ''));
        $credito_url = trim((string) ($_POST['credito_url'] ?? ''));
        if ($titulo === '' || !in_array($entidade, entidades(), true)) {
            voltar_editar(0, 'dados', '', 'Informe título e entidade válida para criar o ponto.');
        }
        if (!url_origem_valida($credito_url)) {
            voltar_editar(0, 'dados', '', 'Link da origem inválido — use uma URL começando com http:// ou https://.');
        }
        $stmt = db()->prepare(
            'INSERT INTO pontos (titulo, entidade, linha, status, credito_autor, credito_fonte, credito_url)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $titulo, $entidade, $linha, 'aguardando',
            $credito_autor !== '' ? $credito_autor : null,
            $credito_fonte !== '' ? $credito_fonte : null,
            $credito_url !== '' ? $credito_url : null,
        ]);
        $novo_id = (int) db()->lastInsertId();
        voltar_editar($novo_id, 'dados', 'Ponto "' . $titulo . '" criado. Agora envie o áudio e a letra abaixo.');
    }

    if ($alvo === null) {
        voltar_editar(0, '', '', 'Ponto não encontrado.');
    }
    $id = (int) $alvo['id'];
    $ponto = $alvo;

    if ($acao === 'salvar_dados') {
        $titulo = trim((string) ($_POST['titulo'] ?? ''));
        $entidade = trim((string) ($_POST['entidade'] ?? ''));
        $linha = trim((string) ($_POST['linha'] ?? 'Umbanda'));
        $status = (string) ($_POST['status'] ?? 'aguardando');
        $credito_autor = trim((string) ($_POST['credito_autor'] ?? ''));
        $credito_fonte = trim((string) ($_POST['credito_fonte'] ?? ''));
        $credito_url = trim((string) ($_POST['credito_url'] ?? ''));
        if ($titulo === '' || !in_array($entidade, entidades(), true)
            || !in_array($status, ['aguardando', 'publicado', 'oculto'], true)) {
            voltar_editar($id, 'dados', '', 'Dados inválidos — confira título, entidade e status.');
        }
        if (!url_origem_valida($credito_url)) {
            voltar_editar($id, 'dados', '', 'Link da origem inválido — use uma URL começando com http:// ou https://.');
        }
        $stmt = db()->prepare(
            'UPDATE pontos SET titulo = ?, entidade = ?, linha = ?, status = ?,
             credito_autor = ?, credito_fonte = ?, credito_url = ? WHERE id = ?'
        );
        $stmt->execute([
            $titulo, $entidade, $linha, $status,
            $credito_autor !== '' ? $credito_autor : null,
            $credito_fonte !== '' ? $credito_fonte : null,
            $credito_url !== '' ? $credito_url : null,
            $id,
        ]);
        voltar_editar($id, 'dados', 'Dados do ponto #' . $id . ' salvos.');
    }

    if ($acao === 'upload_audio') {
        $destino = AUDIO_DIR . '/' . audio_nome_ponto($id);
        $existe = is_file($destino);
        if ($existe && empty($_POST['substituir_audio'])) {
            voltar_editar($id, 'audio', '', 'Já existe um áudio neste ponto. Para substituir, marque a caixa "Substituir o arquivo atual" — o arquivo antigo vai para um backup antes de ser trocado.');
        }
        if ($existe) {
            // Backup ANTES de mover por cima: depois do move, o antigo some.
            backup_arquivo($destino);
        }
        $erro = upload_validar_e_mover(
            $_FILES['audio'] ?? [], ['mp3'], UPLOAD_MAX_MB * 1024 * 1024, $destino
        );
        if ($erro !== null) {
            voltar_editar($id, 'audio', '', 'Áudio: ' . $erro);
        }
        $stmt = db()->prepare('UPDATE pontos SET audio_arquivo = ? WHERE id = ?');
        $stmt->execute([audio_nome_ponto($id), $id]);
        voltar_editar($id, 'audio', 'Áudio do ponto #' . $id . ' enviado.'
            . ($existe ? ' O áudio anterior ficou guardado como backup (.bak).' : ''));
    }

    if ($acao === 'upload_ponto') {
        $destino = PONTO_DIR . '/' . ponto_nome_ponto($id);
        $existe = is_file($destino);
        if ($existe && empty($_POST['substituir_letra'])) {
            voltar_editar($id, 'letra', '', 'Já existe uma letra neste ponto. Para substituir, marque a caixa "Substituir o arquivo atual" — o arquivo antigo vai para um backup antes de ser trocado.');
        }
        if ($existe) {
            // Backup ANTES de mover por cima (ver upload_audio acima).
            backup_arquivo($destino);
        }
        $erro = upload_validar_e_mover(
            $_FILES['ponto'] ?? [], ['ponto', 'txt'], 1024 * 1024, $destino
        );
        if ($erro !== null) {
            voltar_editar($id, 'letra', '', 'Letra: ' . $erro);
        }
        $parse = ponto_parse_arquivo($destino);
        if ($parse === null || $parse['linhas'] === []) {
            unlink($destino);
            voltar_editar($id, 'letra', '', 'Letra: o arquivo não tem nenhuma linha válida.');
        }
        $stmt = db()->prepare('UPDATE pontos SET ponto_arquivo = ? WHERE id = ?');
        $stmt->execute([ponto_nome_ponto($id), $id]);
        $com_tempo = count(array_filter($parse['linhas'], static fn ($l) => $l['tempo'] !== null));
        voltar_editar($id, 'letra', 'Letra do ponto #' . $id . ' enviada ('
            . count($parse['linhas']) . ' linhas, ' . $com_tempo . ' com tempo).'
            . ($existe ? ' A letra anterior ficou guardada como backup (.bak).' : ''));
    }

    if ($acao === 'remover_audio') {
        $destino = AUDIO_DIR . '/' . audio_nome_ponto($id);
        if (is_file($destino)) {
            backup_arquivo($destino);
            unlink($destino);
        }
        $stmt = db()->prepare('UPDATE pontos SET audio_arquivo = NULL WHERE id = ?');
        $stmt->execute([$id]);
        voltar_editar($id, 'audio', 'Áudio removido (uma cópia ficou guardada como backup). O ponto volta a ficar oculto do público até enviar outro áudio.');
    }

    if ($acao === 'remover_letra') {
        $destino = PONTO_DIR . '/' . ponto_nome_ponto($id);
        if (is_file($destino)) {
            backup_arquivo($destino);
            unlink($destino);
        }
        $stmt = db()->prepare('UPDATE pontos SET ponto_arquivo = NULL WHERE id = ?');
        $stmt->execute([$id]);
        voltar_editar($id, 'letra', 'Letra removida (uma cópia ficou guardada como backup). O ponto volta a ficar oculto do público até enviar outra letra.');
    }

    if ($acao === 'vincular_imagens') {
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
        $stmt = db()->prepare('INSERT INTO ponto_imagem (ponto_id, imagem_id, ordem) VALUES (?, ?, ?)');
        foreach ($validas as $pos => $img_id) {
            $ordem = $ordens[(string) $img_id] ?? $ordens[$img_id] ?? '';
            $ordem = $ordem === '' ? $pos : max(0, (int) $ordem);
            $stmt->execute([$id, $img_id, $ordem]);
        }
        db()->commit();
        voltar_editar($id, 'imagens', 'Imagens do ponto #' . $id . ' atualizadas ('
            . count($validas) . ' vinculada(s)).');
    }

    if ($acao === 'aprovar_contribuicao') {
        $stmt = db()->prepare(
            "UPDATE pontos SET contribuicao_status = 'aprovado', contribuicao_motivo = NULL WHERE id = ?"
        );
        $stmt->execute([$id]);
        voltar_editar($id, 'dados', 'Contribuição aprovada. O ponto passa a seguir a regra normal: aparece no catálogo público quando tiver áudio + letra + sincronismo.');
    }

    if ($acao === 'rejeitar_contribuicao') {
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        if (mb_strlen($motivo, 'UTF-8') > 500) {
            $motivo = mb_substr($motivo, 0, 500, 'UTF-8');
        }
        $stmt = db()->prepare(
            "UPDATE pontos SET contribuicao_status = 'rejeitado', contribuicao_motivo = ? WHERE id = ?"
        );
        $stmt->execute([$motivo !== '' ? $motivo : null, $id]);
        voltar_editar($id, 'dados', 'Contribuição rejeitada. O ponto continua oculto do público.');
    }

    if ($acao === 'excluir') {
        foreach (['audio_arquivo' => AUDIO_DIR, 'ponto_arquivo' => PONTO_DIR] as $campo => $dir) {
            if (!empty($ponto[$campo])) {
                $arq = $dir . '/' . basename((string) $ponto[$campo]);
                if (is_file($arq)) {
                    backup_arquivo($arq);
                    unlink($arq);
                }
            }
        }
        $stmt = db()->prepare('DELETE FROM pontos WHERE id = ?');
        $stmt->execute([$id]);
        header('Location: ' . u('admin/index.php?ok=' . rawurlencode('Ponto #' . $id . ' excluído (arquivos guardados como backup).')));
        exit;
    }

    voltar_editar($id, '', '', 'Ação desconhecida.');
}

// --- Dados para a tela --------------------------------------------------------
$ok = (string) ($_GET['ok'] ?? '');
$erro = (string) ($_GET['erro'] ?? '');

$comp = null;
$contribuidor = null;
$imagens_bib = [];
$vinculadas = [];
if (!$eh_novo) {
    $comp = ponto_completude($ponto);
    if (!empty($ponto['contribuido_por'])) {
        $stmt = db()->prepare('SELECT nome, email FROM users WHERE id = ?');
        $stmt->execute([(int) $ponto['contribuido_por']]);
        $contribuidor = $stmt->fetch() ?: null;
    }
    $imagens_bib = db()->query('SELECT * FROM imagens ORDER BY entidade, titulo, id')->fetchAll();
    $vinculadas = imagens_do_ponto($id);
}
$ordem_atual = [];
foreach ($vinculadas as $v) {
    $ordem_atual[(int) $v['id']] = (int) ($v['ordem'] ?? 0);
}
$ids_vinculados = array_keys($ordem_atual);

$letra_info = null;
if (!$eh_novo && !empty($ponto['ponto_arquivo'])) {
    $caminho_letra = PONTO_DIR . '/' . basename((string) $ponto['ponto_arquivo']);
    if (is_file($caminho_letra)) {
        $parse = ponto_parse_arquivo($caminho_letra);
        $letra_info = [
            'linhas' => $parse !== null ? count($parse['linhas']) : 0,
            'com_tempo' => $parse !== null
                ? count(array_filter($parse['linhas'], static fn ($l) => $l['tempo'] !== null)) : 0,
            'tamanho' => filesize($caminho_letra),
            'modificado' => date('d/m/Y H:i', (int) filemtime($caminho_letra)),
        ];
    }
}
$audio_info = null;
if (!$eh_novo && !empty($ponto['audio_arquivo'])) {
    $caminho_audio = AUDIO_DIR . '/' . basename((string) $ponto['audio_arquivo']);
    if (is_file($caminho_audio)) {
        $audio_info = [
            'tamanho' => filesize($caminho_audio),
            'modificado' => date('d/m/Y H:i', (int) filemtime($caminho_audio)),
        ];
    }
}

pagina_topo($eh_novo ? 'Novo ponto' : 'Editar ponto — ' . (string) $ponto['titulo'], $user, [
    '<link rel="stylesheet" href="' . e(u('assets/css/biblioteca.css')) . '?v=' . e(APP_VERSAO) . '">',
]);
?>

<h1><?= $eh_novo ? 'Novo ponto' : 'Editar ponto #' . (int) $ponto['id'] . ' — ' . e((string) $ponto['titulo']) ?></h1>
<p class="subtitulo"><a href="<?= e(u('admin/index.php')) ?>">← Voltar à listagem do acervo</a></p>

<?php if ($ok !== ''): ?><p class="alerta-ok" role="status"><?= e($ok) ?></p><?php endif; ?>
<?php if ($erro !== ''): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endif; ?>

<?php if ($eh_novo): ?>
  <p class="subtitulo">Crie o ponto aqui. Depois de criar, você continua nesta mesma tela para enviar o áudio, a letra e as imagens — sem voltar para a lista.</p>
  <section id="dados" aria-label="Criar ponto">
    <h2>Dados do ponto</h2>
    <form class="formulario" method="post" action="<?= e(u('admin/ponto-editar.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="criar">
      <label>Título <input type="text" name="titulo" required maxlength="200"></label>
      <label>Entidade
        <select name="entidade" required>
          <?php foreach (entidades() as $ent): ?><option value="<?= e($ent) ?>"><?= e($ent) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Linha <input type="text" name="linha" value="Umbanda" required maxlength="60"></label>
      <label>Autor / intérprete (créditos — opcional) <input type="text" name="credito_autor" maxlength="200" placeholder="Ex.: nome de quem canta/gravou"></label>
      <label>Fonte (opcional) <input type="text" name="credito_fonte" maxlength="60" placeholder="Ex.: YouTube"></label>
      <label>Link da origem (opcional) <input type="url" name="credito_url" maxlength="500" placeholder="https://www.youtube.com/watch?v=..."></label>
      <button type="submit" class="botao">Criar ponto e continuar editando</button>
    </form>
  </section>
<?php else: ?>
  <p class="spot-status">
    <span class="<?= $ponto['status'] === 'publicado' ? 'ok' : 'pendente' ?>">status: <?= e((string) $ponto['status']) ?></span>
    <?php if ($comp['completo']): ?>
      <span class="ok">Completo — visível no catálogo público</span>
    <?php else: ?>
      <span class="pendente">Incompleto — <?= e(implode(', ', ponto_completude_rotulos($comp))) ?> — oculto do público</span>
    <?php endif; ?>
    <?php if (!empty($ponto['contribuido_por'])): ?>
      <span class="pendente">Contribuição de <?= e((string) ($contribuidor['nome'] ?? 'usuário removido')) ?> — <?= e((string) ($ponto['contribuicao_status'] ?? 'aprovado')) ?></span>
    <?php endif; ?>
  </p>
  <?php if (($ponto['contribuicao_status'] ?? 'aprovado') === 'pendente'): ?>
    <p class="aviso">Esta é uma contribuição de membro aguardando aprovação. Aprove ou rejeite abaixo — aprovado, o ponto só aparece no catálogo quando estiver completo (áudio + letra + sincronismo).</p>
    <form class="formulario form-linha" method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#dados')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="aprovar_contribuicao">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="botao">Aprovar contribuição</button>
    </form>
    <form class="formulario form-linha" method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#dados')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="rejeitar_contribuicao">
      <input type="hidden" name="id" value="<?= $id ?>">
      <label>Motivo da rejeição (opcional) <input type="text" name="motivo" maxlength="500"></label>
      <button type="submit" class="botao botao-perigo">Rejeitar contribuição</button>
    </form>
  <?php elseif (($ponto['contribuicao_status'] ?? 'aprovado') === 'rejeitado'): ?>
    <p class="aviso">Contribuição rejeitada<?= !empty($ponto['contribuicao_motivo']) ? ': ' . e((string) $ponto['contribuicao_motivo']) : '' ?>. O ponto continua oculto do público.</p>
    <form class="formulario form-linha" method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#dados')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="aprovar_contribuicao">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="botao">Aprovar mesmo assim</button>
    </form>
  <?php endif; ?>

  <section id="dados" aria-label="Dados do ponto">
    <h2>Dados</h2>
    <form class="formulario" method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#dados')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="salvar_dados">
      <input type="hidden" name="id" value="<?= $id ?>">
      <label>Título <input type="text" name="titulo" value="<?= e((string) $ponto['titulo']) ?>" required maxlength="200"></label>
      <label>Entidade
        <select name="entidade" required>
          <?php foreach (entidades() as $ent): ?>
            <option value="<?= e($ent) ?>"<?= $ent === $ponto['entidade'] ? ' selected' : '' ?>><?= e($ent) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Linha <input type="text" name="linha" value="<?= e((string) $ponto['linha']) ?>" required maxlength="60"></label>
      <label>Status
        <select name="status">
          <?php foreach (['aguardando' => 'Aguardando', 'publicado' => 'Publicado', 'oculto' => 'Oculto (despublicado)'] as $valor => $rotulo): ?>
            <option value="<?= e($valor) ?>"<?= $valor === $ponto['status'] ? ' selected' : '' ?>><?= e($rotulo) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <p class="subtitulo">Mesmo com status "Publicado", o ponto só aparece no catálogo público quando tiver áudio + letra + sincronismo.</p>
      <label>Autor / intérprete (créditos — opcional) <input type="text" name="credito_autor" value="<?= e((string) ($ponto['credito_autor'] ?? '')) ?>" maxlength="200"></label>
      <label>Fonte (opcional) <input type="text" name="credito_fonte" value="<?= e((string) ($ponto['credito_fonte'] ?? '')) ?>" maxlength="60" placeholder="Ex.: YouTube"></label>
      <label>Link da origem (opcional) <input type="url" name="credito_url" value="<?= e((string) ($ponto['credito_url'] ?? '')) ?>" maxlength="500" placeholder="https://www.youtube.com/watch?v=..."></label>
      <button type="submit" class="botao">Salvar dados</button>
    </form>
    <p><a href="<?= e(u('ponto.php?id=' . $id)) ?>">Ver no site</a> · <a href="<?= e(u('editor/index.php?id=' . $id)) ?>">Abrir no editor de sincronismo</a></p>
  </section>

  <section id="audio" aria-label="Áudio do ponto">
    <h2>Áudio (MP3)</h2>
    <?php if ($audio_info !== null): ?>
      <p class="ok">Áudio atual: <?= e(basename((string) $ponto['audio_arquivo'])) ?> — <?= e(tamanho_legivel((int) $audio_info['tamanho'])) ?> — enviado em <?= e($audio_info['modificado']) ?></p>
    <?php else: ?>
      <p class="pendente">Sem áudio. Sem ele, o ponto fica oculto do público.</p>
    <?php endif; ?>
    <form class="formulario" method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#audio')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="upload_audio">
      <input type="hidden" name="id" value="<?= $id ?>">
      <label>Enviar MP3 (máx. <?= UPLOAD_MAX_MB ?> MB)
        <input type="file" name="audio" accept=".mp3,audio/mpeg" required>
      </label>
      <?php if ($audio_info !== null): ?>
        <label><input type="checkbox" name="substituir_audio" value="1"> Substituir o arquivo atual (o áudio antigo vai para um backup antes de ser trocado)</label>
      <?php endif; ?>
      <button type="submit" class="botao botao-secundario">Enviar áudio</button>
    </form>
    <?php if ($audio_info !== null): ?>
      <form method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#audio')) ?>" onsubmit="return confirm('Remover o áudio atual? Uma cópia fica guardada como backup.');">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="remover_audio">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="botao botao-secundario">Remover áudio atual</button>
      </form>
    <?php endif; ?>
  </section>

  <section id="letra" aria-label="Letra do ponto">
    <h2>Letra (.ponto / .txt)</h2>
    <?php if ($letra_info !== null): ?>
      <p class="ok">Letra atual: <?= e(basename((string) $ponto['ponto_arquivo'])) ?> — <?= (int) $letra_info['linhas'] ?> linhas, <?= (int) $letra_info['com_tempo'] ?> com tempo — <?= e(tamanho_legivel((int) $letra_info['tamanho'])) ?> — enviada em <?= e($letra_info['modificado']) ?></p>
    <?php else: ?>
      <p class="pendente">Sem letra. Sem ela (e sem sincronismo), o ponto fica oculto do público.</p>
    <?php endif; ?>
    <form class="formulario" method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#letra')) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="upload_ponto">
      <input type="hidden" name="id" value="<?= $id ?>">
      <label>Enviar letra .ponto/.txt (máx. 1 MB)
        <input type="file" name="ponto" accept=".ponto,.txt,text/plain" required>
      </label>
      <?php if ($letra_info !== null): ?>
        <label><input type="checkbox" name="substituir_letra" value="1"> Substituir o arquivo atual (a letra antiga vai para um backup antes de ser trocada)</label>
      <?php endif; ?>
      <button type="submit" class="botao botao-secundario">Enviar letra</button>
    </form>
    <?php if ($letra_info !== null): ?>
      <form method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#letra')) ?>" onsubmit="return confirm('Remover a letra atual? Uma cópia fica guardada como backup.');">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="remover_letra">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="botao botao-secundario">Remover letra atual</button>
      </form>
    <?php endif; ?>
    <p>Para marcar os tempos linha a linha, use o <a href="<?= e(u('editor/index.php?id=' . $id)) ?>">editor de sincronismo</a>.</p>
  </section>

  <section id="imagens" aria-label="Imagens do slideshow">
    <h2>Imagens do slideshow</h2>
    <?php if ($imagens_bib === []): ?>
      <p class="vazio">Nenhuma imagem na biblioteca ainda. Envie uma em
        <a href="<?= e(u('admin/imagens.php')) ?>">Biblioteca de imagens</a> e volte aqui para vincular.
        Sem imagem vinculada, o karaokê usa a arte da entidade.</p>
    <?php else: ?>
      <p class="subtitulo">Marque as imagens deste ponto e defina a ordem do slideshow (0 = primeira). Uma imagem pode estar em vários pontos — desmarcar aqui só tira o vínculo deste ponto, sem apagar o arquivo.</p>
      <?php
        $sugestoes = array_values(array_filter(
            $imagens_bib,
            static fn ($img) => !in_array((int) $img['id'], $ids_vinculados, true)
                && (string) $img['entidade'] === (string) $ponto['entidade']
        ));
        $outras = array_values(array_filter(
            $imagens_bib,
            static fn ($img) => !in_array((int) $img['id'], $ids_vinculados, true)
                && (string) $img['entidade'] !== (string) $ponto['entidade']
        ));
        $grupos_picker = [
            ['rotulo' => 'Neste ponto (slideshow, na ordem)', 'itens' => $vinculadas, 'vinculado' => true],
            ['rotulo' => 'Sugestões — mesma entidade (' . (string) $ponto['entidade'] . ')', 'itens' => $sugestoes, 'vinculado' => false],
            ['rotulo' => 'Outras imagens da biblioteca', 'itens' => $outras, 'vinculado' => false],
        ];
      ?>
      <form method="post" action="<?= e(u('admin/ponto-editar.php?id=' . $id . '#imagens')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="acao" value="vincular_imagens">
        <input type="hidden" name="id" value="<?= $id ?>">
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

  <section id="excluir" aria-label="Excluir ponto">
    <h2>Excluir ponto</h2>
    <p class="aviso">Exclui o ponto e remove seus arquivos (uma cópia de cada fica guardada como backup). Não dá para desfazer pela tela.</p>
    <form method="post" action="<?= e(u('admin/index.php')) ?>" onsubmit="return confirm('Excluir o ponto #<?= $id ?> e seus arquivos?');">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="excluir">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="botao botao-perigo">Excluir ponto #<?= $id ?></button>
    </form>
  </section>
<?php endif; ?>

<?php pagina_rodape(['assets/js/app.js']); ?>
