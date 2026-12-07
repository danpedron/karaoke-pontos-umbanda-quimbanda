<?php
/**
 * includes/bootstrap.php — inicialização comum a todas as páginas e APIs.
 *
 * Carrega config.php, define BASE_PATH, abre a sessão com cookie seguro,
 * cria a conexão PDO e oferece helpers (URL, escape, CSRF, login).
 *
 * Uso: `require_once __DIR__ . '/includes/bootstrap.php';` como primeira
 * linha de qualquer página (antes de qualquer saída).
 */

declare(strict_types=1);

// --- Configuração ---------------------------------------------------------
// config.php é criado no deploy a partir de config.example.php (ver
// docs/INSTALACAO.md). Sem ele, nada funciona — e a mensagem diz o porquê.
$config_file = __DIR__ . '/../config.php';
if (!file_exists($config_file)) {
    http_response_code(500);
    die('Karaokê de Pontos não configurado: copie config.example.php para '
        . 'config.php e ajuste o acesso ao banco de dados.');
}
require $config_file;

// Variáveis vindas do config.php (com padrões seguros se alguma faltar).
$db_host       = $db_host       ?? 'localhost';
$db_name       = $db_name       ?? 'karaoke';
$db_user       = $db_user       ?? 'karaoke';
$db_pass       = $db_pass       ?? '';
$app_base      = $app_base      ?? null;   // null = detecção automática
$app_name      = $app_name      ?? 'Karaokê de Pontos';
$upload_max_mb = $upload_max_mb ?? 20;

// --- Caminho base (BASE_PATH) ---------------------------------------------
// O app vive sob um subcaminho (/karaoke/ no servidor) ou na raiz (dev
// local). A detecção procura o segmento "karaoke" no SCRIPT_NAME; se não
// houver, assume raiz. A variável $app_base do config tem prioridade.
function karaoke_detect_base_path(?string $app_base): string
{
    if (is_string($app_base) && $app_base !== '') {
        return '/' . trim($app_base, '/');
    }
    if ($app_base === '') {
        return '';
    }
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $parts = array_values(array_filter(explode('/', $script)));
    $idx = array_search('karaoke', $parts, true);
    if ($idx !== false) {
        return '/' . implode('/', array_slice($parts, 0, $idx + 1));
    }
    return '';
}

define('BASE_PATH', karaoke_detect_base_path($app_base));
define('APP_NAME', $app_name);
/* Versão dos arquivos estáticos (CSS/JS): usada como ?v= nas URLs e no
 * Service Worker. SUBA JUNTO COM VERSAO_CACHE (sw.js) a cada deploy que
 * mudar CSS ou JS — sem isso o navegador continua servindo os arquivos
 * velhos do cache (foi o que quebrou a legenda do karaokê em 07/12/2026). */
define('APP_VERSAO', '12');
define('UPLOAD_MAX_MB', (int) $upload_max_mb);
define('AUDIO_DIR', __DIR__ . '/../data/audio');
define('PONTO_DIR', __DIR__ . '/../data/pontos');
define('IMAGENS_DIR', __DIR__ . '/../data/imagens');
/** Tamanho máximo de uma imagem da biblioteca (5 MB). */
define('IMAGEM_MAX_BYTES', 5 * 1024 * 1024);

/** Monta uma URL interna respeitando o BASE_PATH. Ex.: u('ponto.php?id=3'). */
function u(string $path): string
{
    return BASE_PATH . '/' . ltrim($path, '/');
}

/** Escape HTML na saída — usar sempre que imprimir dado do banco/usuário. */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// --- Sessão ----------------------------------------------------------------
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => BASE_PATH === '' ? '/' : BASE_PATH . '/',
    'domain'   => '',
    'secure'   => $is_https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Registro de acessos (estatísticas do admin) --------------------------
// Uma linha por carregamento de página (GET, fora de /api/). A tabela
// `acessos` só existe a partir da migration 004 — sem ela, nada é
// registrado e a página segue normal. Não há dados retroativos: as
// estatísticas de visitas passam a valer a partir da instalação.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_SERVER['SCRIPT_NAME'])) {
    $script_caminho = (string) $_SERVER['SCRIPT_NAME'];
    if (strpos($script_caminho, '/api/') === false) {
        try {
            $stmt_log = db()->prepare('INSERT INTO acessos (user_id, pagina) VALUES (?, ?)');
            $stmt_log->execute([
                !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
                mb_substr($script_caminho, 0, 190, 'UTF-8'),
            ]);
        } catch (Throwable $e) {
            // Estatísticas são secundárias e nunca podem derrubar a página.
        }
    }
}

// --- Banco de dados (PDO, prepared statements) ------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    global $db_host, $db_name, $db_user, $db_pass;
    $dsn = "mysql:host={$db_host};dbname={$db_name};charset=utf8mb4";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}

// --- CSRF -------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(?string $token): bool
{
    return is_string($token) && $token !== ''
        && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

/** Lê o token CSRF de POST de formulário, corpo JSON ou cabeçalho. */
function csrf_from_request(): ?string
{
    if (!empty($_POST['csrf_token'])) {
        return (string) $_POST['csrf_token'];
    }
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($header !== '') {
        return $header;
    }
    return null;
}

// --- Autenticação -----------------------------------------------------------
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if ($user === false) {
        return null;
    }
    // Conta bloqueada pelo admin: a sessão deixa de valer na hora, mesmo
    // que o usuário já estivesse logado. As colunas podem não existir antes
    // da migration 004 — nesse caso, ?? 0 mantém o comportamento antigo.
    if ((int) ($user['bloqueado'] ?? 0) === 1) {
        return null;
    }
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin_user(?array $user = null): bool
{
    $user ??= current_user();
    return $user !== null && (int) $user['is_admin'] === 1;
}

/** Para páginas: exige login, senão manda para auth.php. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        header('Location: ' . u('auth.php?a=login'));
        exit;
    }
    return $user;
}

/** Para páginas: exige login + flag is_admin. */
function require_admin(): array
{
    $user = require_login();
    if (!is_admin_user($user)) {
        http_response_code(403);
        die('Acesso restrito ao administrador do acervo.');
    }
    return $user;
}

/** Para APIs JSON: exige login e devolve erro JSON em vez de redirecionar. */
function api_require_login(): array
{
    $user = current_user();
    if ($user === null) {
        json_response(['erro' => 'Login necessário.'], 401);
    }
    return $user;
}

function api_require_admin(): array
{
    $user = api_require_login();
    if (!is_admin_user($user)) {
        json_response(['erro' => 'Acesso restrito ao administrador do acervo.'], 403);
    }
    return $user;
}

// --- Resposta JSON ------------------------------------------------------------
function json_response(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Lê corpo JSON da requisição (para as APIs que recebem JSON). */
function json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// --- Domínio: entidades e slugs ----------------------------------------------
/** Entidades do acervo, na ordem de exibição do catálogo. */
function entidades(): array
{
    return ['Geral', 'Oxalá', 'Oxum', 'Iansã', 'Ogum', 'Preto-Velho', 'Caboclo', 'Iemanjá'];
}

/** Slug de arquivo/imagem de uma entidade. Ex.: 'Iemanjá' -> 'iemanja'. */
function entidade_slug(string $entidade): string
{
    $map = [
        'Geral' => 'geral', 'Oxalá' => 'oxala', 'Oxum' => 'oxum',
        'Iansã' => 'iansa', 'Ogum' => 'ogum', 'Preto-Velho' => 'preto-velho',
        'Caboclo' => 'caboclo', 'Iemanjá' => 'iemanja',
    ];
    if (isset($map[$entidade])) {
        return $map[$entidade];
    }
    $slug = mb_strtolower($entidade, 'UTF-8');
    $slug = str_replace(['ã', 'á', 'à', 'â', 'é', 'ê', 'í', 'ó', 'ô', 'õ', 'ú', 'ç'],
        ['a', 'a', 'a', 'a', 'e', 'e', 'i', 'o', 'o', 'o', 'u', 'c'], $slug);
    return preg_replace('/[^a-z0-9]+/', '-', $slug) ?? 'geral';
}

/** Busca um ponto por id. Devolve null se não existir. */
function buscar_ponto(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM pontos WHERE id = ?');
    $stmt->execute([$id]);
    $ponto = $stmt->fetch();
    return $ponto ?: null;
}

// --- Completude e visibilidade pública --------------------------------------
// O parser do .ponto vive em ponto_parser.php; a completude (áudio + letra +
// sincronismo) é calculada a partir dos arquivos que realmente existem no
// disco, sem coluna extra no banco — o arquivo é a fonte da verdade.
require_once __DIR__ . '/ponto_parser.php';

/**
 * Um ponto é visível para o público quando está completo (áudio + letra +
 * sincronismo) E aprovado (contribuições de membros só aparecem depois que
 * o admin aprova). Pontos 'ocultos' continuam escondidos de todo mundo,
 * menos do admin. O admin vê todos os pontos, completos ou não, com o selo
 * de incompleto na listagem — mas nunca para o público.
 * A coluna contribuicao_status pode não existir antes da migration 003; o
 * ?? 'aprovado' mantém os pontos antigos visíveis como antes.
 */
function ponto_visivel_para(array $ponto, ?array $user = null): bool
{
    if (is_admin_user($user)) {
        return true;
    }
    if ((string) ($ponto['status'] ?? '') === 'oculto') {
        return false;
    }
    if ((string) ($ponto['contribuicao_status'] ?? 'aprovado') !== 'aprovado') {
        return false;
    }
    return ponto_completude($ponto)['completo'];
}

/** Filtra uma lista de pontos deixando só os visíveis para quem está vendo. */
function pontos_visiveis(array $pontos, ?array $user = null): array
{
    return array_values(array_filter(
        $pontos,
        static fn ($p) => ponto_visivel_para($p, $user)
    ));
}

// --- Biblioteca de imagens -------------------------------------------------
// Uma imagem pode ser usada em vários pontos e um ponto pode ter várias
// imagens (slideshow): o vínculo vive em ponto_imagem, com a ordem. O
// arquivo é guardado uma só vez em data/imagens/ e reutilizado por vínculo.

/** URL pública de um arquivo da biblioteca de imagens. */
function imagem_url(string $arquivo): string
{
    return u('data/imagens/' . rawurlencode(basename($arquivo)));
}

/** Imagens vinculadas a um ponto, na ordem do slideshow.
 * Cada item traz id, arquivo, miniatura, titulo, entidade, url e thumb_url.
 * Devolve [] se o ponto não tem imagens ou se a tabela ainda não existe
 * (migração 002 ainda não aplicada — o fallback do karaokê assume). */
function imagens_do_ponto(int $ponto_id): array
{
    try {
        $stmt = db()->prepare(
            'SELECT i.id, i.arquivo, i.miniatura, i.titulo, i.entidade, i.criado_em, pi.ordem
             FROM ponto_imagem pi JOIN imagens i ON i.id = pi.imagem_id
             WHERE pi.ponto_id = ? ORDER BY pi.ordem ASC, i.id ASC'
        );
        $stmt->execute([$ponto_id]);
        $lista = $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
    foreach ($lista as &$img) {
        $img['url'] = imagem_url((string) $img['arquivo']);
        $img['thumb_url'] = !empty($img['miniatura'])
            ? imagem_url((string) $img['miniatura']) : $img['url'];
    }
    unset($img);
    return $lista;
}

/** URLs do slideshow de um ponto: as vinculadas, na ordem definida no admin;
 * se o ponto não tem imagem vinculada, o fallback atual (SVG da entidade). */
function imagens_urls_do_ponto(int $ponto_id, string $entidade): array
{
    $vinculadas = imagens_do_ponto($ponto_id);
    if ($vinculadas !== []) {
        return array_column($vinculadas, 'url');
    }
    $slug = entidade_slug($entidade);
    return [
        u('assets/img/entidades/' . $slug . '.svg'),
        u('assets/img/entidades/' . $slug . '-fundo.svg'),
    ];
}

/** Primeira imagem vinculada de cada ponto (para as capas dos cards).
 * Devolve mapa ponto_id => URL. Pontos sem imagem não entram no mapa. */
function primeiras_imagens_pontos(array $ponto_ids): array
{
    $ponto_ids = array_values(array_unique(array_map('intval', $ponto_ids)));
    if ($ponto_ids === []) {
        return [];
    }
    try {
        $placeholders = implode(',', array_fill(0, count($ponto_ids), '?'));
        $stmt = db()->prepare(
            "SELECT pi.ponto_id, i.arquivo FROM ponto_imagem pi
             JOIN imagens i ON i.id = pi.imagem_id
             WHERE pi.ponto_id IN ($placeholders)
             ORDER BY pi.ponto_id, pi.ordem ASC, i.id ASC"
        );
        $stmt->execute($ponto_ids);
        $mapa = [];
        foreach ($stmt->fetchAll() as $row) {
            $pid = (int) $row['ponto_id'];
            if (!isset($mapa[$pid])) {
                $mapa[$pid] = imagem_url((string) $row['arquivo']);
            }
        }
        return $mapa;
    } catch (PDOException $e) {
        return [];
    }
}
