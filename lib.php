<?php
date_default_timezone_set('America/Sao_Paulo');
require __DIR__ . '/config.php';

const DB_FILE  = __DIR__ . '/data/links.php';
// Primeira linha do arquivo impede que o JSON seja exibido se alguém acessar a URL direto.
const DB_GUARD = "<?php exit; ?>\n";

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function db_prepare(): void
{
    $dir = dirname(DB_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar a pasta data/.');
    }
    // Segunda camada de proteção (Apache): bloqueia qualquer acesso web direto a data/ e subpastas.
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "# Bloqueia acesso web direto a esta pasta\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
}

function db_decode(string $raw): array
{
    if ($raw === '') {
        return [];
    }
    if (strncmp($raw, DB_GUARD, strlen(DB_GUARD)) === 0) {
        $raw = substr($raw, strlen(DB_GUARD));
    }
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

function db_read(): array
{
    db_prepare();
    if (!is_file(DB_FILE)) {
        return [];
    }
    return db_decode((string) file_get_contents(DB_FILE));
}

// Lê, deixa $fn alterar o array (por referência) e grava, tudo com lock exclusivo.
function db_update(callable $fn)
{
    db_prepare();
    $fh = fopen(DB_FILE, 'c+');
    if (!$fh) {
        throw new RuntimeException('Sem permissão de escrita na pasta data/.');
    }
    flock($fh, LOCK_EX);
    $data = db_decode((string) stream_get_contents($fh));
    $res  = $fn($data);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, DB_GUARD . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $res;
}

function normalize_url(string $u): string
{
    $u = trim($u);
    if ($u !== '' && !preg_match('#^[a-z][a-z0-9+.\-]*://#i', $u)) {
        $u = 'https://' . $u;
    }
    return $u;
}

function valid_url(string $u): bool
{
    if ($u === '' || strlen($u) > 2000 || !filter_var($u, FILTER_VALIDATE_URL)) {
        return false;
    }
    $s = strtolower((string) parse_url($u, PHP_URL_SCHEME));
    return in_array($s, ['http', 'https'], true);
}

function base_url(): string
{
    if (BASE_URL !== '') {
        return rtrim(BASE_URL, '/');
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host  = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function short_url(string $code): string
{
    return base_url() . '/r.php?c=' . $code;
}

// Código do link: 3 a 32 caracteres, minúsculas, números e hífen (os códigos hex antigos continuam válidos).
function valid_code(string $c): bool
{
    return (bool) preg_match('/^[a-z0-9][a-z0-9-]{2,31}$/', $c);
}

// Converte o valor do campo de validade. '' = sem validade, null = inválido, senão data ISO.
function parse_expira(string $v): ?string
{
    $v = trim($v);
    if ($v === '') {
        return '';
    }
    $ts = strtotime($v);
    return $ts === false ? null : date('c', $ts);
}

function link_expirado(array $l): bool
{
    return !empty($l['expira']) && strtotime($l['expira']) <= time();
}

function valid_color(string $c): bool
{
    return (bool) preg_match('/^#[0-9a-f]{6}$/i', $c);
}

// Logo vem do navegador já reduzido para PNG (data URI). '' = sem logo, null = inválido.
function parse_logo(string $v): ?string
{
    $v = trim($v);
    if ($v === '') {
        return '';
    }
    if (strlen($v) > 160000 || !preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $v, $m)) {
        return null;
    }
    $bin = base64_decode($m[1], true);
    if ($bin === false) {
        return null;
    }
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] > 200 || $info[1] > 200) {
        return null;
    }
    return $v;
}

// ---------- Log de scans (uma linha por scan: "codigo|data-hora ISO") ----------
const SCAN_FILE = __DIR__ . '/data/scans.php';

// Falha em silêncio para nunca impedir o redirecionamento.
function scan_log(string $code): void
{
    try {
        db_prepare();
    } catch (Throwable $e) {
        return;
    }
    $fh = @fopen(SCAN_FILE, 'a');
    if (!$fh) {
        return;
    }
    flock($fh, LOCK_EX);
    $st = fstat($fh);
    if (($st['size'] ?? 0) === 0) {
        fwrite($fh, DB_GUARD);
    }
    fwrite($fh, $code . '|' . date('c') . "\n");
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
}

// Retorna lista de [codigo, timestamp]. $code filtra um QR; $desde (timestamp) filtra o período.
function scan_read(?string $code = null, int $desde = 0): array
{
    if (!is_file(SCAN_FILE)) {
        return [];
    }
    $fh = fopen(SCAN_FILE, 'r');
    if (!$fh) {
        return [];
    }
    flock($fh, LOCK_SH);
    $out = [];
    while (($line = fgets($fh)) !== false) {
        $line = rtrim($line);
        if ($line === '' || $line[0] === '<') {
            continue;
        }
        $p = explode('|', $line, 2);
        if (count($p) !== 2 || ($code !== null && $p[0] !== $code)) {
            continue;
        }
        $ts = strtotime($p[1]);
        if ($ts === false || $ts < $desde) {
            continue;
        }
        $out[] = [$p[0], $ts];
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $out;
}

// Remove os scans de um QR excluído (evita que um novo QR com o mesmo código herde o histórico).
function scan_purge(string $code): void
{
    if (!is_file(SCAN_FILE)) {
        return;
    }
    $fh = fopen(SCAN_FILE, 'c+');
    if (!$fh) {
        return;
    }
    flock($fh, LOCK_EX);
    $keep = [];
    $len  = strlen($code) + 1;
    while (($line = fgets($fh)) !== false) {
        if (strncmp($line, $code . '|', $len) !== 0) {
            $keep[] = $line;
        }
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, implode('', $keep));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
}

// ---------- Backup ----------
const BACKUP_DIR  = __DIR__ . '/data/backups';
const BACKUP_KEEP = 7; // quantos dias de cópia manter

// Lê um arquivo inteiro com lock compartilhado (não pega arquivo pela metade durante uma gravação).
function read_locked(string $path): ?string
{
    if (!is_file($path)) {
        return null;
    }
    $fh = @fopen($path, 'r');
    if (!$fh) {
        return null;
    }
    flock($fh, LOCK_SH);
    $s = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $s === false ? null : $s;
}

// Cópia diária de links.php e scans.php em data/backups/ (guarda os últimos BACKUP_KEEP dias).
// Roda no primeiro acesso ao painel de cada dia. Falha em silêncio.
function backup_auto(): void
{
    try {
        db_prepare();
        if (!is_dir(BACKUP_DIR) && !@mkdir(BACKUP_DIR, 0755, true) && !is_dir(BACKUP_DIR)) {
            return;
        }
        $dia = date('Ymd');
        foreach (['links' => DB_FILE, 'scans' => SCAN_FILE] as $nome => $src) {
            $dst = BACKUP_DIR . '/' . $nome . '-' . $dia . '.php';
            if (is_file($dst)) {
                continue;
            }
            $s = read_locked($src);
            if ($s === null) {
                continue;
            }
            file_put_contents($dst, $s, LOCK_EX);
            $todos = glob(BACKUP_DIR . '/' . $nome . '-*.php') ?: [];
            rsort($todos);
            foreach (array_slice($todos, BACKUP_KEEP) as $velho) {
                @unlink($velho);
            }
        }
    } catch (Throwable $e) {
        // backup nunca pode derrubar o painel
    }
}
