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
