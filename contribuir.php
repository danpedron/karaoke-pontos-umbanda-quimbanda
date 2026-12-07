<?php
/**
 * contribuir.php — Envio de ponto por membro logado (não admin).
 *
 * Usuário logado que não é admin pode enviar uma nova música/letra: título,
 * entidade, áudio (MP3), letra (.ponto/.txt) e créditos/link da origem. O
 * envio nasce como PENDENTE, oculto do público, e só aparece depois que o
 * admin aprovar (em Admin → Acervo, seção de contribuições). Aprovado, o
 * ponto segue a mesma regra de sempre: só vai para a home quando tiver
 * áudio + letra + sincronismo. O admin usa a tela exclusiva de edição
 * (admin/ponto-editar.php) e é redirecionado para lá.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/uploads.php';

$user = require_login();
if (is_admin_user($user)) {
    header('Location: ' . u('admin/ponto-editar.php'));
    exit;
}

$ok = (string) ($_GET['ok'] ?? '');
$erro = (string) ($_GET['erro'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf_token'] ?? null)) {
        $erro = 'Sessão expirada. Recarregue a página.';
    } else {
        $titulo = trim((string) ($_POST['titulo'] ?? ''));
        $entidade = trim((string) ($_POST['entidade'] ?? ''));
        $linha = trim((string) ($_POST['linha'] ?? 'Umbanda'));
        $credito_autor = trim((string) ($_POST['credito_autor'] ?? ''));
        $credito_fonte = trim((string) ($_POST['credito_fonte'] ?? ''));
        $credito_url = trim((string) ($_POST['credito_url'] ?? ''));
        $tem_audio = isset($_FILES['audio']) && ($_FILES['audio']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $tem_letra = isset($_FILES['ponto']) && ($_FILES['ponto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($titulo === '' || !in_array($entidade, entidades(), true)) {
            $erro = 'Informe título e entidade válida.';
        } elseif ($credito_url !== '' && (!preg_match('#^https?://#i', $credito_url) || filter_var($credito_url, FILTER_VALIDATE_URL) === false)) {
            $erro = 'Link da origem inválido — use uma URL começando com http:// ou https://.';
        } else {
            $stmt = db()->prepare(
                "INSERT INTO pontos (titulo, entidade, linha, status, credito_autor, credito_fonte, credito_url,
                 contribuicao_status, contribuido_por)
                 VALUES (?, ?, ?, 'aguardando', ?, ?, ?, 'pendente', ?)"
            );
            $stmt->execute([
                $titulo, $entidade, $linha,
                $credito_autor !== '' ? $credito_autor : null,
                $credito_fonte !== '' ? $credito_fonte : null,
                $credito_url !== '' ? $credito_url : null,
                (int) $user['id'],
            ]);
            $novo_id = (int) db()->lastInsertId();
            $avisos = [];
            if ($tem_audio) {
                $erro_audio = upload_validar_e_mover(
                    $_FILES['audio'], ['mp3'], UPLOAD_MAX_MB * 1024 * 1024,
                    AUDIO_DIR . '/' . audio_nome_ponto($novo_id)
                );
                if ($erro_audio !== null) {
                    $avisos[] = 'Áudio não enviado: ' . $erro_audio;
                } else {
                    $stmt = db()->prepare('UPDATE pontos SET audio_arquivo = ? WHERE id = ?');
                    $stmt->execute([audio_nome_ponto($novo_id), $novo_id]);
                }
            }
            if ($tem_letra) {
                $erro_letra = upload_validar_e_mover(
                    $_FILES['ponto'], ['ponto', 'txt'], 1024 * 1024,
                    PONTO_DIR . '/' . ponto_nome_ponto($novo_id)
                );
                if ($erro_letra !== null) {
                    $avisos[] = 'Letra não enviada: ' . $erro_letra;
                } else {
                    $parse = ponto_parse_arquivo(PONTO_DIR . '/' . ponto_nome_ponto($novo_id));
                    if ($parse === null || $parse['linhas'] === []) {
                        unlink(PONTO_DIR . '/' . ponto_nome_ponto($novo_id));
                        $avisos[] = 'Letra não enviada: o arquivo não tem nenhuma linha válida.';
                    } else {
                        $stmt = db()->prepare('UPDATE pontos SET ponto_arquivo = ? WHERE id = ?');
                        $stmt->execute([ponto_nome_ponto($novo_id), $novo_id]);
                    }
                }
            }
            $msg = 'Obrigado! Sua contribuição "' . $titulo . '" foi enviada e está pendente de aprovação do administrador. Ela só aparece no catálogo depois de aprovada — e, aprovada, só vai para a home quando tiver áudio + letra + sincronismo.';
            if ($avisos !== []) {
                $msg .= ' Atenção: ' . implode(' ', $avisos);
            }
            header('Location: ' . u('contribuir.php?ok=' . rawurlencode($msg)));
            exit;
        }
    }
}

pagina_topo('Contribuir — enviar ponto', $user);
?>

<h1>Contribuir com um ponto</h1>
<p class="subtitulo">Envie uma música ou letra para o acervo. Sua contribuição fica pendente e oculta do público até o administrador aprovar. Depois de aprovada, ela só aparece na home quando tiver áudio + letra + sincronismo. Informe os créditos de origem — a maioria dos áudios vem do YouTube.</p>

<?php if ($ok !== ''): ?><p class="alerta-ok" role="status"><?= e($ok) ?></p><?php endif; ?>
<?php if ($erro !== ''): ?><p class="alerta-erro" role="alert"><?= e($erro) ?></p><?php endif; ?>

<form class="formulario" method="post" action="<?= e(u('contribuir.php')) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <label>Título do ponto <input type="text" name="titulo" required maxlength="200" placeholder="Ex.: Ogum Jurou Bandeira"></label>
  <label>Entidade
    <select name="entidade" required>
      <?php foreach (entidades() as $ent): ?><option value="<?= e($ent) ?>"><?= e($ent) ?></option><?php endforeach; ?>
    </select>
  </label>
  <label>Linha <input type="text" name="linha" value="Umbanda" required maxlength="60"></label>
  <label>Áudio — MP3 (opcional, máx. <?= UPLOAD_MAX_MB ?> MB)
    <input type="file" name="audio" accept=".mp3,audio/mpeg">
  </label>
  <label>Letra — .ponto ou .txt (opcional, máx. 1 MB)
    <input type="file" name="ponto" accept=".ponto,.txt,text/plain">
  </label>
  <p class="subtitulo">A letra pode ser enviada sem os tempos — o administrador (ou você, depois de aprovado, pelo editor) marca o sincronismo. Sem sincronismo, o ponto fica oculto até ter os tempos.</p>
  <label>Autor / intérprete (créditos — opcional) <input type="text" name="credito_autor" maxlength="200" placeholder="Ex.: nome de quem canta/gravou"></label>
  <label>Fonte (opcional) <input type="text" name="credito_fonte" maxlength="60" placeholder="Ex.: YouTube"></label>
  <label>Link da origem (opcional) <input type="url" name="credito_url" maxlength="500" placeholder="https://www.youtube.com/watch?v=..."></label>
  <button type="submit" class="botao botao-grande">Enviar contribuição</button>
</form>

<?php pagina_rodape(['assets/js/app.js']); ?>
