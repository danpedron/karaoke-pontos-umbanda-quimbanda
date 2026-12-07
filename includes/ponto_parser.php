<?php
/**
 * includes/ponto_parser.php — Parser do formato próprio .ponto.
 *
 * Formato (ver docs/FORMATO-PONTO.md):
 *   #titulo: Nome do Ponto
 *   #entidade: Oxum
 *   #linha: Umbanda
 *   #audio: ponto-3.mp3
 *   [00:02.50] Primeira linha do ponto
 *   [00:06.00] Linha seguinte
 */

declare(strict_types=1);

/**
 * Converte um tempo "[mm:ss.cc]" (ou "mm:ss.cc") em segundos (float).
 * Aceita também "[mm:ss]" sem centésimos. Devolve null se inválido.
 */
function ponto_parse_tempo(string $texto): ?float
{
    $texto = trim($texto, "[] \t");
    if (!preg_match('/^(\d{1,3}):(\d{2})(?:[.,](\d{1,3}))?$/', $texto, $m)) {
        return null;
    }
    $min = (int) $m[1];
    $seg = (int) $m[2];
    $frac = isset($m[3]) && $m[3] !== '' ? ((float) ('0.' . $m[3])) : 0.0;
    if ($seg >= 60) {
        return null;
    }
    return $min * 60 + $seg + $frac;
}

/** Formata segundos como "mm:ss.cc" (para exibir e exportar). */
function ponto_format_tempo(float $segundos): string
{
    $segundos = max(0.0, $segundos);
    $min = (int) floor($segundos / 60);
    $seg = $segundos - $min * 60;
    return sprintf('%02d:%05.2f', $min, $seg);
}

/**
 * Faz o parse do conteúdo de um arquivo .ponto.
 *
 * Devolve:
 *   ['meta'  => ['titulo' => ?, 'entidade' => ?, 'linha' => ?, 'audio' => ?],
 *    'linhas'=> [['tempo' => float|null, 'texto' => string], ...]]
 *
 * Linhas sem marca de tempo ficam com 'tempo' => null (letra sem sincronismo).
 */
function ponto_parse_conteudo(string $conteudo): array
{
    $meta = ['titulo' => null, 'entidade' => null, 'linha' => null, 'audio' => null];
    $linhas = [];
    foreach (preg_split('/\r\n|\r|\n/', $conteudo) as $linha_bruta) {
        $linha = trim($linha_bruta);
        if ($linha === '') {
            continue;
        }
        // Cabeçalho: #chave: valor
        if (str_starts_with($linha, '#')) {
            if (preg_match('/^#([a-z_]+):\s*(.+)$/i', $linha, $m)) {
                $chave = mb_strtolower($m[1], 'UTF-8');
                if (array_key_exists($chave, $meta)) {
                    $meta[$chave] = trim($m[2]);
                }
            }
            continue;
        }
        // Linha com tempo: [mm:ss.cc] texto
        if (preg_match('/^\[([0-9:.]+)\]\s*(.*)$/', $linha, $m)) {
            $tempo = ponto_parse_tempo($m[1]);
            $linhas[] = ['tempo' => $tempo, 'texto' => trim($m[2])];
            continue;
        }
        // Linha sem tempo (letra ainda sem sincronismo).
        $linhas[] = ['tempo' => null, 'texto' => $linha];
    }
    return ['meta' => $meta, 'linhas' => $linhas];
}

/** Faz o parse de um arquivo .ponto no disco. Devolve null se não existir. */
function ponto_parse_arquivo(string $caminho): ?array
{
    if (!is_file($caminho)) {
        return null;
    }
    $conteudo = file_get_contents($caminho);
    if ($conteudo === false) {
        return null;
    }
    return ponto_parse_conteudo($conteudo);
}

/**
 * Completude de um ponto: áudio + letra + sincronismo.
 *
 * Um ponto só está completo (pronto para o catálogo público) quando tem os 3:
 *   - tem_audio: audio_arquivo preenchido E o arquivo existe em data/audio/
 *   - tem_letra: ponto_arquivo preenchido E o arquivo existe com >= 1 linha
 *     de texto (data/pontos/)
 *   - tem_sincronismo: >= 1 linha da letra com tempo válido (o .ponto tem
 *     sincronismo de verdade, não só texto solto)
 *
 * Devolve ['tem_audio'=>bool, 'tem_letra'=>bool, 'tem_sincronismo'=>bool,
 * 'completo'=>bool, 'faltando'=>['audio'|'letra'|'sincronismo', ...]].
 * O resultado é memorizado por ponto+mtime dos arquivos, porque a mesma
 * página pode consultar a completude do mesmo ponto várias vezes.
 */
function ponto_completude(array $ponto): array
{
    static $memo = [];
    $audio_arq = basename((string) ($ponto['audio_arquivo'] ?? ''));
    $ponto_arq = basename((string) ($ponto['ponto_arquivo'] ?? ''));
    $audio_caminho = $audio_arq !== '' ? AUDIO_DIR . '/' . $audio_arq : '';
    $ponto_caminho = $ponto_arq !== '' ? PONTO_DIR . '/' . $ponto_arq : '';
    $chave = (int) ($ponto['id'] ?? 0) . '|' . $audio_arq . '|'
        . ($audio_caminho !== '' && is_file($audio_caminho) ? (string) filemtime($audio_caminho) : '-')
        . '|' . $ponto_arq . '|'
        . ($ponto_caminho !== '' && is_file($ponto_caminho) ? (string) filemtime($ponto_caminho) : '-');
    if (isset($memo[$chave])) {
        return $memo[$chave];
    }

    $tem_audio = $audio_caminho !== '' && is_file($audio_caminho)
        && filesize($audio_caminho) > 0;
    $tem_letra = false;
    $tem_sincronismo = false;
    if ($ponto_caminho !== '' && is_file($ponto_caminho)) {
        $parse = ponto_parse_arquivo($ponto_caminho);
        if ($parse !== null) {
            foreach ($parse['linhas'] as $linha) {
                if (trim((string) $linha['texto']) === '') {
                    continue;
                }
                $tem_letra = true;
                if ($linha['tempo'] !== null) {
                    $tem_sincronismo = true;
                }
            }
        }
    }
    $faltando = [];
    if (!$tem_audio) {
        $faltando[] = 'audio';
    }
    if (!$tem_letra) {
        $faltando[] = 'letra';
    }
    if (!$tem_sincronismo) {
        $faltando[] = 'sincronismo';
    }
    $resultado = [
        'tem_audio'       => $tem_audio,
        'tem_letra'       => $tem_letra,
        'tem_sincronismo' => $tem_sincronismo,
        'completo'        => $faltando === [],
        'faltando'        => $faltando,
    ];
    $memo[$chave] = $resultado;
    return $resultado;
}

/** Rótulos legíveis do que falta num ponto incompleto. Ex.: ['sem áudio']. */
function ponto_completude_rotulos(array $completude): array
{
    $rotulos = ['audio' => 'sem áudio', 'letra' => 'sem letra', 'sincronismo' => 'sem sincronismo'];
    $saida = [];
    foreach ($completude['faltando'] as $falta) {
        $saida[] = $rotulos[$falta] ?? (string) $falta;
    }
    return $saida;
}

/**
 * Gera o texto de um arquivo .ponto a partir dos metadados e das linhas.
 * As linhas saem na ordem dada, com tempo "[mm:ss.cc]" quando houver.
 */
function ponto_gerar_conteudo(array $meta, array $linhas): string
{
    $out = [];
    foreach (['titulo', 'entidade', 'linha', 'audio'] as $chave) {
        if (!empty($meta[$chave])) {
            $out[] = '#' . $chave . ': ' . trim((string) $meta[$chave]);
        }
    }
    foreach ($linhas as $linha) {
        $texto = trim((string) ($linha['texto'] ?? ''));
        if ($texto === '') {
            continue;
        }
        $tempo = $linha['tempo'] ?? null;
        if ($tempo === null || $tempo === '') {
            $out[] = $texto;
        } else {
            $out[] = '[' . ponto_format_tempo((float) $tempo) . '] ' . $texto;
        }
    }
    return implode("\n", $out) . "\n";
}
