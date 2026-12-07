<?php
/**
 * includes/uploads.php — Validação e armazenamento de uploads do admin.
 *
 * Regras: só MP3 (áudio) e TXT/.ponto (letra). Tamanho máximo de áudio
 * configurado em UPLOAD_MAX_MB; letra no máximo 1 MB. Os arquivos são
 * renomeados para o padrão ponto-{id}.mp3 / ponto-{id}.ponto, então nunca
 * usam o nome enviado pelo navegador (evita path traversal e sobrescrita
 * acidental de outro ponto).
 */

declare(strict_types=1);

/**
 * Valida um upload de $_FILES e o move para o destino.
 *
 * @param array  $file        Entrada de $_FILES.
 * @param array  $extensoes   Extensões permitidas, sem ponto (ex.: ['mp3']).
 * @param int    $max_bytes   Tamanho máximo em bytes.
 * @param string $destino     Caminho completo de destino (já com o nome final).
 * @return string|null        Mensagem de erro, ou null quando deu certo.
 */
function upload_validar_e_mover(array $file, array $extensoes, int $max_bytes, string $destino): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return 'Nenhum arquivo enviado.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return 'Falha no envio do arquivo (código ' . (int) $file['error'] . ').';
    }
    if (($file['size'] ?? 0) > $max_bytes) {
        return 'Arquivo maior que o limite permitido.';
    }
    $ext = mb_strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION), 'UTF-8');
    if (!in_array($ext, $extensoes, true)) {
        return 'Extensão não permitida. Permitidas: ' . implode(', ', $extensoes) . '.';
    }
    // Checagem leve de conteúdo: MP3 deve começar com ID3 ou frame sync.
    if ($ext === 'mp3') {
        $fh = fopen((string) $file['tmp_name'], 'rb');
        if ($fh === false) {
            return 'Não foi possível ler o arquivo enviado.';
        }
        $inicio = fread($fh, 3);
        fclose($fh);
        $eh_id3 = $inicio === 'ID3';
        $eh_frame = strlen((string) $inicio) === 3
            && ord($inicio[0]) === 0xFF && (ord($inicio[1]) & 0xE0) === 0xE0;
        if (!$eh_id3 && !$eh_frame) {
            return 'O arquivo não parece ser um MP3 válido.';
        }
    }
    $dir = dirname($destino);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        return 'Não foi possível criar o diretório de destino.';
    }
    if (!move_uploaded_file((string) $file['tmp_name'], $destino)) {
        return 'Não foi possível salvar o arquivo enviado.';
    }
    chmod($destino, 0664);
    return null;
}

/** Nome padrão do áudio de um ponto. */
function audio_nome_ponto(int $ponto_id): string
{
    return 'ponto-' . $ponto_id . '.mp3';
}

/** Nome padrão do arquivo .ponto de um ponto. */
function ponto_nome_ponto(int $ponto_id): string
{
    return 'ponto-' . $ponto_id . '.ponto';
}

/**
 * Faz backup de um arquivo antes de ele ser substituído ou removido: copia
 * para "<arquivo>.bak-AAAAMMDDHHMMSS" no mesmo diretório. Sem o backup, um
 * envio errado sobrescrevia o áudio ou a letra sem volta (foi o que
 * aconteceu com o Dan no admin antigo). Não faz nada se não existir arquivo.
 */
function backup_arquivo(string $caminho): void
{
    if (!is_file($caminho)) {
        return;
    }
    $backup = $caminho . '.bak-' . date('YmdHis');
    @copy($caminho, $backup);
    @chmod($backup, 0664);
}

// --- Imagens da biblioteca --------------------------------------------------
// JPG/PNG/WebP, até IMAGEM_MAX_BYTES. O arquivo recebe nome único
// (img-<aleatório>.<ext>) — o nome enviado pelo navegador nunca é usado no
// disco — e pode ser vinculado a vários pontos sem duplicar o arquivo.

/** Extensões de imagem aceitas na biblioteca. */
function imagem_extensoes_permitidas(): array
{
    return ['jpg', 'jpeg', 'png', 'webp'];
}

/** Nome de arquivo único para uma imagem enviada. */
function imagem_nome_arquivo(string $ext): string
{
    return 'img-' . bin2hex(random_bytes(8)) . '.' . $ext;
}

/** Valida e move uma imagem enviada para o destino. Erro ou null. */
function imagem_validar_e_mover(array $file, int $max_bytes, string $destino): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return 'Nenhum arquivo enviado.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return 'Falha no envio do arquivo (código ' . (int) $file['error'] . ').';
    }
    if (($file['size'] ?? 0) > $max_bytes) {
        return 'Arquivo maior que o limite permitido.';
    }
    $ext = mb_strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION), 'UTF-8');
    if (!in_array($ext, imagem_extensoes_permitidas(), true)) {
        return 'Extensão não permitida. Permitidas: ' . implode(', ', imagem_extensoes_permitidas()) . '.';
    }
    // Checagem de conteúdo: tem que ser imagem de verdade (evita arquivo
    // disfarçado com extensão de imagem).
    $info = @getimagesize((string) $file['tmp_name']);
    if ($info === false || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return 'O arquivo não parece ser uma imagem JPG, PNG ou WebP válida.';
    }
    $dir = dirname($destino);
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        return 'Não foi possível criar o diretório de destino.';
    }
    if (!move_uploaded_file((string) $file['tmp_name'], $destino)) {
        return 'Não foi possível salvar o arquivo enviado.';
    }
    chmod($destino, 0664);
    return null;
}

/** Cria uma miniatura (lado maior de até $max_lado px) com GD, se disponível.
 * Devolve true quando a miniatura foi criada; false usa-se o original. */
function imagem_criar_miniatura(string $origem, string $destino, int $max_lado = 320): bool
{
    if (!function_exists('imagecreatetruecolor')) {
        return false;
    }
    $info = @getimagesize($origem);
    if ($info === false) {
        return false;
    }
    [$largura, $altura, $tipo] = $info;
    if ($largura <= 0 || $altura <= 0) {
        return false;
    }
    $origem_img = match ($tipo) {
        IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($origem) : false,
        IMAGETYPE_PNG => function_exists('imagecreatefrompng') ? @imagecreatefrompng($origem) : false,
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($origem) : false,
        default => false,
    };
    if ($origem_img === false) {
        return false;
    }
    $escala = min(1.0, $max_lado / max($largura, $altura));
    $nova_largura = max(1, (int) round($largura * $escala));
    $nova_altura = max(1, (int) round($altura * $escala));
    $mini = imagecreatetruecolor($nova_largura, $nova_altura);
    if ($mini === false) {
        imagedestroy($origem_img);
        return false;
    }
    if ($tipo === IMAGETYPE_PNG || $tipo === IMAGETYPE_WEBP) {
        imagealphablending($mini, false);
        imagesavealpha($mini, true);
    }
    imagecopyresampled($mini, $origem_img, 0, 0, 0, 0, $nova_largura, $nova_altura, $largura, $altura);
    $ok = match ($tipo) {
        IMAGETYPE_JPEG => imagejpeg($mini, $destino, 82),
        IMAGETYPE_PNG => imagepng($mini, $destino),
        IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($mini, $destino, 82) : false,
        default => false,
    };
    imagedestroy($mini);
    imagedestroy($origem_img);
    if ($ok) {
        chmod($destino, 0664);
    }
    return (bool) $ok;
}
