<?php
// Redirecionador: é este endereço que fica dentro do QR Code.
require __DIR__ . '/lib.php';

$code = (string) ($_GET['c'] ?? '');

$link = valid_code($code) ? (db_read()[$code] ?? null) : null;

if (!$link) {
    http_response_code(404);
    exit('Link não encontrado.');
}

if (link_expirado($link)) {
    http_response_code(410);
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>QR expirado</title><style>body{font:16px system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f5f6f8;color:#14171f;text-align:center;padding:16px}h1{font-size:22px}p{color:#667085}</style></head><body><div><h1>Este QR Code expirou</h1><p>O link não está mais disponível.</p></div></body></html>';
    exit;
}

$url = db_update(function (array &$d) use ($code) {
    if (!isset($d[$code])) {
        return null;
    }
    $d[$code]['hits']   = (int) ($d[$code]['hits'] ?? 0) + 1;
    $d[$code]['ultimo'] = date('c');
    return $d[$code]['url'];
});

if (!$url) {
    http_response_code(404);
    exit('Link não encontrado.');
}

scan_log($code);

header('Cache-Control: no-store');
header('Location: ' . $url, true, 302);
exit;
