<?php
// Estatísticas de scans. Sem autenticação: o acesso deve ser controlado pelo projeto que embute este sistema.
require __DIR__ . '/lib.php';

function nome_qr(array $links, string $c): string
{
    $n = $links[$c]['nome'] ?? '';
    return $n !== '' ? $n : $c;
}

// Evita que o Excel execute fórmulas vindas de nomes digitados pelo usuário
function csv_safe(string $s): string
{
    return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s;
}

function barras(array $vals, array $labels, string $cls = ''): void
{
    $max = max(1, max($vals));
    echo '<div class="bars ' . $cls . '">';
    foreach ($vals as $i => $v) {
        $hgt = $v > 0 ? max(2, (int) round($v / $max * 100)) : 0;
        echo '<div class="col" title="' . h($labels[$i] . ': ' . $v) . '"><div class="bar" style="height:' . $hgt . '%"></div></div>';
    }
    echo '</div>';
}

$links = db_read();
$code  = (string) ($_GET['c'] ?? '');
if ($code !== '' && !isset($links[$code])) {
    http_response_code(404);
    exit('QR não encontrado.');
}

$csv   = isset($_GET['csv']);
$dias  = (int) ($_GET['dias'] ?? 30);
$todos = $csv && $dias === 0; // CSV completo
if (!$todos && !in_array($dias, [7, 30, 90, 365], true)) {
    $dias = 30;
}
$inicio = $todos ? 0 : strtotime('today -' . ($dias - 1) . ' days');

$scans = scan_read($code !== '' ? $code : null, $inicio);
$scans = array_values(array_filter($scans, fn($s) => isset($links[$s[0]])));
usort($scans, fn($a, $b) => $a[1] <=> $b[1]);

if ($csv) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="scans-' . ($code !== '' ? $code : 'todos') . '-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM para o Excel reconhecer UTF-8
    $o = fopen('php://output', 'w');
    fputcsv($o, ['data_hora', 'codigo', 'nome', 'destino'], ';', '"', '');
    foreach ($scans as [$c, $ts]) {
        fputcsv($o, [date('d/m/Y H:i:s', $ts), $c, csv_safe(nome_qr($links, $c)), $links[$c]['url'] ?? ''], ';', '"', '');
    }
    fclose($o);
    exit;
}

$base   = date('Y-m-d', $inicio);
$porDia = [];
for ($i = 0; $i < $dias; $i++) {
    $porDia[date('Y-m-d', strtotime("$base +$i days"))] = 0;
}
$porHora = array_fill(0, 24, 0);
$porSem  = array_fill(0, 7, 0);
$porQr   = [];
foreach ($scans as [$c, $ts]) {
    $d = date('Y-m-d', $ts);
    if (isset($porDia[$d])) {
        $porDia[$d]++;
    }
    $porHora[(int) date('G', $ts)]++;
    $porSem[(int) date('w', $ts)]++;
    $porQr[$c] = ($porQr[$c] ?? 0) + 1;
}
arsort($porQr);

$total = count($scans);
$hoje  = $porDia[date('Y-m-d')] ?? 0;
$picoN = max($porDia);
$picoD = $picoN > 0 ? array_search($picoN, $porDia, true) : null;
$media = round($total / $dias, 1);
$recentes = array_slice(array_reverse($scans), 0, 50);

$rotDia  = array_map(fn($d) => date('d/m/Y', strtotime($d)), array_keys($porDia));
$rotHora = array_map(fn($i) => sprintf('%02dh', $i), range(0, 23));
$rotSem  = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

$q = $code !== '' ? ['c' => $code] : [];
function url_stats(array $q, array $extra): string
{
    return 'stats.php?' . http_build_query($q + $extra);
}
$titulo = $code !== '' ? nome_qr($links, $code) : 'Todos os QR Codes';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Estatísticas — <?= h($titulo) ?></title>
<style>
:root{--bg:#f5f6f8;--card:#fff;--tx:#14171f;--mut:#667085;--bd:#e3e6ec;--pri:#1d4ed8;--pri-tx:#fff}
@media(prefers-color-scheme:dark){:root{--bg:#0f1115;--card:#171a21;--tx:#e8eaf0;--mut:#98a2b3;--bd:#2a2f3a;--pri:#7a98ff;--pri-tx:#0b1020}}
:root{color-scheme:light dark}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--tx);font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
.wrap{max-width:960px;margin:0 auto;padding:24px 16px 64px}
header{margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
h1{font-size:22px;margin:0}
h1 small{display:block;font-size:13px;font-weight:400;color:var(--mut)}
.card{background:var(--card);border:1px solid var(--bd);border-radius:12px;padding:20px;margin-bottom:20px}
.card h2{margin:0 0 14px;font-size:16px}
.btn{border:1px solid var(--bd);border-radius:8px;padding:6px 12px;background:transparent;color:var(--tx);font:inherit;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-block}
.btn.pri{background:var(--pri);color:var(--pri-tx);border-color:var(--pri)}
.filtros{display:flex;gap:8px;flex-wrap:wrap;align-items:center;justify-content:space-between}
.pills{display:flex;gap:8px;flex-wrap:wrap}
.pill{padding:6px 12px;border:1px solid var(--bd);border-radius:99px;text-decoration:none;color:var(--tx);font-size:13px}
.pill.on{background:var(--pri);color:var(--pri-tx);border-color:var(--pri)}
.tiles{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px}
@media(max-width:700px){.tiles{grid-template-columns:repeat(2,1fr)}}
.tile{background:var(--card);border:1px solid var(--bd);border-radius:12px;padding:14px 16px}
.tile .n{font-size:26px;font-weight:700;line-height:1.2}
.tile .l{font-size:12px;color:var(--mut)}
.bars{display:flex;gap:2px;height:140px;align-items:flex-end;border-bottom:1px solid var(--bd)}
.bars.fino{gap:1px}
.col{flex:1;height:100%;display:flex;align-items:flex-end;min-width:0}
.bar{width:100%;background:var(--pri);border-radius:2px 2px 0 0}
.col:hover .bar{opacity:.7}
.eixo{display:flex;justify-content:space-between;gap:2px;font-size:12px;color:var(--mut);margin-top:6px}
.eixo.cols span{flex:1;text-align:center;min-width:0}
.g2{display:grid;grid-template-columns:2fr 1fr;gap:20px}
@media(max-width:700px){.g2{grid-template-columns:1fr}}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--mut);padding:8px;border-bottom:1px solid var(--bd)}
td{padding:8px;border-bottom:1px solid var(--bd)}
td a{color:var(--pri)}
.mut{color:var(--mut)}
.vazio{color:var(--mut);padding:8px 0}
</style>
</head>
<body>
<div class="wrap">

  <header>
    <h1>Estatísticas<small><?= h($titulo) ?><?= $code !== '' ? ' · ' . h($code) : '' ?></small></h1>
    <div>
      <?php if ($code !== ''): ?><a class="btn" href="stats.php">Ver todos</a><?php endif; ?>
      <a class="btn" href="index.php">← Voltar ao painel</a>
    </div>
  </header>

  <div class="card filtros">
    <div class="pills">
      <?php foreach ([7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '1 ano'] as $d => $rot): ?>
        <a class="pill <?= $d === $dias ? 'on' : '' ?>" href="<?= h(url_stats($q, ['dias' => $d])) ?>"><?= h($rot) ?></a>
      <?php endforeach; ?>
    </div>
    <div>
      <a class="btn pri" href="<?= h(url_stats($q, ['dias' => $dias, 'csv' => 1])) ?>">Exportar CSV (<?= $dias === 365 ? '1 ano' : $dias . ' dias' ?>)</a>
      <a class="btn" href="<?= h(url_stats($q, ['dias' => 0, 'csv' => 1])) ?>">CSV completo</a>
    </div>
  </div>

  <div class="tiles">
    <div class="tile"><div class="n"><?= $total ?></div><div class="l">Scans no período</div></div>
    <div class="tile"><div class="n"><?= $hoje ?></div><div class="l">Hoje</div></div>
    <div class="tile"><div class="n"><?= str_replace('.', ',', (string) $media) ?></div><div class="l">Média por dia</div></div>
    <div class="tile"><div class="n"><?= $picoN ?></div><div class="l">Pico<?= $picoD ? ' · ' . h(date('d/m', strtotime($picoD))) : '' ?></div></div>
  </div>

  <div class="card">
    <h2>Scans por dia</h2>
    <?php barras(array_values($porDia), $rotDia, $dias > 90 ? 'fino' : ''); ?>
    <div class="eixo"><span><?= h($rotDia[0]) ?></span><span>máx. por dia: <?= $picoN ?></span><span><?= h(end($rotDia)) ?></span></div>
  </div>

  <div class="g2">
    <div class="card">
      <h2>Por hora do dia</h2>
      <?php barras($porHora, $rotHora); ?>
      <div class="eixo cols"><?php foreach ($rotHora as $i => $r): ?><span><?= $i % 3 === 0 ? h($r) : '' ?></span><?php endforeach; ?></div>
    </div>
    <div class="card">
      <h2>Por dia da semana</h2>
      <?php barras($porSem, $rotSem); ?>
      <div class="eixo cols"><?php foreach ($rotSem as $r): ?><span><?= h($r) ?></span><?php endforeach; ?></div>
    </div>
  </div>

  <?php if ($code === ''): ?>
  <div class="card">
    <h2>QR Codes mais escaneados</h2>
    <?php if (!$porQr): ?>
      <div class="vazio">Nenhum scan registrado neste período.</div>
    <?php else: ?>
    <table>
      <thead><tr><th>QR</th><th>Scans</th><th>% do total</th></tr></thead>
      <tbody>
      <?php foreach (array_slice($porQr, 0, 10, true) as $c => $n): ?>
        <tr>
          <td><a href="<?= h(url_stats([], ['c' => $c, 'dias' => $dias])) ?>"><?= h(nome_qr($links, $c)) ?></a> <small class="mut"><?= h($c) ?></small></td>
          <td><?= $n ?></td>
          <td><?= round($n / $total * 100) ?>%</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>Últimos scans</h2>
    <?php if (!$recentes): ?>
      <div class="vazio">Nenhum scan registrado neste período.</div>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table>
      <thead><tr><th>Data e hora</th><?php if ($code === ''): ?><th>QR</th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($recentes as [$c, $ts]): ?>
        <tr>
          <td><?= h(date('d/m/Y H:i:s', $ts)) ?></td>
          <?php if ($code === ''): ?><td><?= h(nome_qr($links, $c)) ?> <small class="mut"><?= h($c) ?></small></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
    <p class="mut" style="font-size:12px;margin:12px 0 0">Mostrando os 50 mais recentes. Scans em QR expirado não são contados. O histórico começa na v1.4.0.</p>
  </div>

</div>
</body>
</html>
