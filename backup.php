<?php
// Baixa um .zip com os dados do sistema (QRs, logos e histórico de scans).
// Sem autenticação: o acesso deve ser controlado pelo projeto que embute este sistema.
require __DIR__ . '/lib.php';

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    exit('A extensão zip do PHP não está habilitada neste servidor. Copie a pasta data/ por FTP.');
}

$tmp = tempnam(sys_get_temp_dir(), 'qrbk');
$zip = new ZipArchive();
if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    exit('Não foi possível criar o arquivo de backup.');
}

foreach (['links.php' => DB_FILE, 'scans.php' => SCAN_FILE] as $nome => $src) {
    $s = read_locked($src);
    if ($s !== null) {
        $zip->addFromString('data/' . $nome, $s);
    }
}
$zip->addFromString('LEIA-ME.txt', "Backup do Gerador de QR Code - " . date('d/m/Y H:i') . "\n\n"
    . "Para restaurar: envie os arquivos da pasta data/ deste zip para a pasta data/ do sistema, substituindo os atuais.\n"
    . "links.php = QRs (destinos, cores, logos, validade). scans.php = historico de scans.\n");
$zip->close();

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="backup-qr-' . date('Ymd-His') . '.zip"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
