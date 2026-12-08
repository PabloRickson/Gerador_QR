<?php
// Painel sem autenticação: o controle de acesso deve ser feito pelo projeto que embute este sistema.
require __DIR__ . '/lib.php';
backup_auto();

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao     = (string) ($_POST['acao'] ?? '');
    $code     = (string) ($_POST['code'] ?? '');
    $nome     = mb_substr(trim((string) ($_POST['nome'] ?? '')), 0, 80);
    $url      = normalize_url((string) ($_POST['url'] ?? ''));
    $slug     = strtolower(trim((string) ($_POST['slug'] ?? '')));
    $expira   = parse_expira((string) ($_POST['expira'] ?? ''));
    $cor      = strtolower(trim((string) ($_POST['cor'] ?? '#000000')));
    $fundo    = strtolower(trim((string) ($_POST['fundo'] ?? '#ffffff')));
    $logo     = parse_logo((string) ($_POST['logo'] ?? ''));
    $logoAcao = (string) ($_POST['logo_acao'] ?? 'trocar');

    if ($acao === 'criar') {
        if (!valid_url($url)) {
            $erro = 'URL inválida. Use um endereço http:// ou https://';
        } elseif ($slug !== '' && !valid_code($slug)) {
            $erro = 'Código personalizado inválido. Use 3 a 32 caracteres: letras minúsculas, números e hífen.';
        } elseif ($expira === null) {
            $erro = 'Data de validade inválida.';
        } elseif ($expira !== '' && strtotime($expira) <= time()) {
            $erro = 'A validade precisa ser uma data futura.';
        } elseif (!valid_color($cor) || !valid_color($fundo)) {
            $erro = 'Cor inválida.';
        } elseif ($logo === null) {
            $erro = 'Logo inválido ou grande demais.';
        } else {
            $novo = db_update(function (array &$d) use ($nome, $url, $slug, $expira, $cor, $fundo, $logo) {
                if ($slug !== '') {
                    if (isset($d[$slug])) {
                        return null;
                    }
                    $c = $slug;
                } else {
                    do {
                        $c = bin2hex(random_bytes(3));
                    } while (isset($d[$c]));
                }
                $d[$c] = [
                    'nome' => $nome, 'url' => $url, 'criado' => date('c'), 'hits' => 0,
                    'expira' => $expira, 'cor' => $cor, 'fundo' => $fundo, 'logo' => $logo,
                ];
                return $c;
            });
            if ($novo === null) {
                $erro = 'Esse código personalizado já está em uso.';
            } else {
                header('Location: index.php?novo=' . $novo);
                exit;
            }
        }
    } elseif ($acao === 'editar' && valid_code($code)) {
        if (!valid_url($url)) {
            $erro = 'URL inválida. Use um endereço http:// ou https://';
        } elseif ($expira === null) {
            $erro = 'Data de validade inválida.';
        } elseif (!valid_color($cor) || !valid_color($fundo)) {
            $erro = 'Cor inválida.';
        } elseif ($logo === null) {
            $erro = 'Logo inválido ou grande demais.';
        } else {
            db_update(function (array &$d) use ($code, $nome, $url, $expira, $cor, $fundo, $logo, $logoAcao) {
                if (isset($d[$code])) {
                    $d[$code]['nome']   = $nome;
                    $d[$code]['url']    = $url;
                    $d[$code]['expira'] = $expira;
                    $d[$code]['cor']    = $cor;
                    $d[$code]['fundo']  = $fundo;
                    if ($logoAcao === 'remover') {
                        $d[$code]['logo'] = '';
                    } elseif ($logoAcao === 'trocar' && $logo !== '') {
                        $d[$code]['logo'] = $logo;
                    }
                }
            });
            header('Location: index.php');
            exit;
        }
    } elseif ($acao === 'excluir' && valid_code($code)) {
        db_update(function (array &$d) use ($code) {
            unset($d[$code]);
        });
        scan_purge($code);
        header('Location: index.php');
        exit;
    }
}

$links = db_read();
uasort($links, fn($a, $b) => strcmp($b['criado'] ?? '', $a['criado'] ?? ''));

// Dados enviados uma vez para o JS (inclui o logo de cada QR)
$qrs = [];
foreach ($links as $c => $l) {
    $qrs[$c] = [
        'short' => short_url($c),
        'nome'  => ($l['nome'] ?? '') !== '' ? $l['nome'] : $c,
        'cor'   => $l['cor'] ?? '#000000',
        'fundo' => $l['fundo'] ?? '#ffffff',
        'logo'  => $l['logo'] ?? '',
    ];
}

// Aviso de validade (só para o admin, aqui no painel)
$agora = time();
$vencendo = [];
$expirados = [];
foreach ($links as $c => $l) {
    if (empty($l['expira'])) {
        continue;
    }
    $t = strtotime($l['expira']);
    if ($t <= $agora) {
        $expirados[$c] = $t;
    } elseif ($t - $agora <= 7 * 86400) {
        $vencendo[$c] = $t;
    }
}
asort($vencendo);   // os que vencem primeiro vêm antes
arsort($expirados); // os expirados mais recentes vêm antes
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gerador de QR Code</title>
<style>
:root{--bg:#f5f6f8;--card:#fff;--tx:#14171f;--mut:#667085;--bd:#e3e6ec;--pri:#1d4ed8;--pri-tx:#fff;--dan:#b42318}
@media(prefers-color-scheme:dark){:root{--bg:#0f1115;--card:#171a21;--tx:#e8eaf0;--mut:#98a2b3;--bd:#2a2f3a;--pri:#7a98ff;--pri-tx:#0b1020;--dan:#ff7b72}}
:root{color-scheme:light dark}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--tx);font:15px/1.5 system-ui,-apple-system,Segoe UI,Roboto,sans-serif}
.wrap{max-width:960px;margin:0 auto;padding:24px 16px 64px}
header{margin-bottom:20px;display:flex;justify-content:space-between;align-items:center;gap:12px}
h1{font-size:22px;margin:0}
.card{background:var(--card);border:1px solid var(--bd);border-radius:12px;padding:20px;margin-bottom:20px}
.card h2{margin:0 0 14px;font-size:16px}
label{display:block;font-size:13px;color:var(--mut);margin-bottom:4px}
input[type=text],input[type=datetime-local]{width:100%;padding:10px 12px;border:1px solid var(--bd);border-radius:8px;background:var(--bg);color:var(--tx);font:inherit}
input[type=color]{width:100%;height:42px;padding:3px;border:1px solid var(--bd);border-radius:8px;background:var(--bg);cursor:pointer}
input[type=file]{width:100%;font:inherit;font-size:13px;color:var(--mut)}
input:focus{outline:2px solid var(--pri);outline-offset:1px}
.form{display:grid;grid-template-columns:1fr 1fr;gap:12px;align-items:end}
.form .full{grid-column:1/-1}
@media(max-width:700px){.form{grid-template-columns:1fr}}
.btn{border:0;border-radius:8px;padding:10px 16px;background:var(--pri);color:var(--pri-tx);font:inherit;font-weight:600;cursor:pointer}
.btn.ghost{background:transparent;color:var(--tx);border:1px solid var(--bd)}
.btn.danger{background:transparent;color:var(--dan);border:1px solid var(--bd)}
.btn.sm{padding:6px 10px;font-size:13px}
a.btn{text-decoration:none;display:inline-block}
.btn.icon{padding:6px 8px;line-height:0;vertical-align:middle}
.btn.icon svg{width:16px;height:16px;display:block}
.topo{display:flex;gap:8px;flex-wrap:wrap}
.alerta{background:#fff4d6;color:#7a5200;border:1px solid #f0d58a;border-radius:12px;padding:14px 16px;margin-bottom:20px;font-size:14px}
.alerta strong{display:block;margin-bottom:6px}
.alerta a{color:inherit;font-weight:600}
.alerta small{display:block;margin-top:6px;opacity:.85}
@media(prefers-color-scheme:dark){.alerta{background:#3a2f10;color:#ffd479;border-color:#5a4818}}
.erro{background:#fde8e6;color:#8a1c12;padding:10px 12px;border-radius:8px;margin-bottom:14px}
.avisocor{display:none;background:#fff4d6;color:#7a5200;padding:8px 10px;border-radius:8px;font-size:13px}
@media(prefers-color-scheme:dark){.avisocor{background:#3a2f10;color:#ffd479}}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--mut);padding:8px;border-bottom:1px solid var(--bd)}
td{padding:10px 8px;border-bottom:1px solid var(--bd);vertical-align:middle}
.dest{max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
td a{color:var(--pri)}
.mut{color:var(--mut)}
.tag{font-size:12px;padding:2px 8px;border-radius:99px;border:1px solid var(--bd);white-space:nowrap}
.tag.ok{color:#067647}.tag.off{color:var(--dan)}
@media(prefers-color-scheme:dark){.tag.ok{color:#75e0a7}}
.hint{font-size:12px;color:var(--mut);margin-top:4px}
.acoes{white-space:nowrap;text-align:right}
.acoes form{display:inline}
.vazio{color:var(--mut);padding:16px 0;text-align:center}
.logo-row{display:flex;gap:10px;align-items:center}
.logo-prev{width:44px;height:44px;object-fit:contain;border:1px solid var(--bd);border-radius:8px;background:#fff;display:none}
.linkbtn{background:none;border:0;color:var(--dan);font:inherit;font-size:13px;cursor:pointer;padding:0;display:none}
dialog{border:1px solid var(--bd);border-radius:14px;background:var(--card);color:var(--tx);padding:22px;width:min(380px,92vw);max-height:92vh;overflow:auto}
#edDlg{width:min(440px,92vw)}
dialog::backdrop{background:rgba(0,0,0,.55)}
dialog h3{margin:0 0 12px;font-size:16px}
#qrbox{background:#fff;padding:16px;border-radius:10px;margin:0 auto 14px;width:280px;height:280px}
#qrbox img,#qrbox canvas{width:100%!important;height:100%!important;display:block}
.short{display:flex;gap:8px;margin-bottom:14px}
.btns{display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap}
.field{margin-bottom:12px}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px}
</style>
</head>
<body>
<div class="wrap">

  <header>
    <h1>Gerador de QR Code</h1>
    <div class="topo">
      <a class="btn ghost sm" href="stats.php">Estatísticas gerais</a>
      <a class="btn ghost sm" href="backup.php" title="Baixa um .zip com todos os QRs, logos e o histórico de scans">Baixar backup</a>
    </div>
  </header>

  <?php if ($vencendo || $expirados): ?>
  <div class="alerta" role="alert">
    <strong>Atenção: validade dos QR Codes</strong>
    <?php foreach ([[$vencendo, 'Expiram em até 7 dias'], [$expirados, 'Já expirados (quem escaneia vê "expirou")']] as [$lista, $titulo_a]):
        if (!$lista) { continue; }
        $mostrar = array_slice($lista, 0, 5, true); ?>
      <div><?= h($titulo_a) ?>:
        <?php $n = 0; foreach ($mostrar as $c => $t): $n++; ?>
          <a href="#" data-goedit="<?= h($c) ?>"><?= h($qrs[$c]['nome']) ?></a> <small style="display:inline;margin:0">(<?= h(date('d/m H:i', $t)) ?>)</small><?= $n < count($mostrar) ? ',' : '' ?>
        <?php endforeach; ?>
        <?php if (count($lista) > 5): ?> e mais <?= count($lista) - 5 ?>.<?php endif; ?>
      </div>
    <?php endforeach; ?>
    <small>Clique no nome para editar a validade. Este aviso aparece só aqui no painel.</small>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>Novo QR Code</h2>
    <?php if ($erro): ?><div class="erro"><?= h($erro) ?></div><?php endif; ?>
    <form method="post" class="form">
      <input type="hidden" name="acao" value="criar">
      <div><label for="nome">Nome (opcional)</label>
      <input type="text" id="nome" name="nome" maxlength="80" placeholder="Ex: Cardápio"></div>
      <div><label for="slug">Código personalizado (opcional)</label>
      <input type="text" id="slug" name="slug" maxlength="32" placeholder="ex: meu-cardapio" autocomplete="off">
      <div class="hint">3 a 32 caracteres: a-z, 0-9 e hífen. Não dá para mudar depois.</div></div>
      <div class="full"><label for="url">Link de destino</label>
      <input type="text" id="url" name="url" required placeholder="https://exemplo.com/pagina"></div>
      <div><label for="cor">Cor do QR</label>
      <input type="color" id="cor" name="cor" value="#000000"></div>
      <div><label for="fundo">Cor de fundo</label>
      <input type="color" id="fundo" name="fundo" value="#ffffff"></div>
      <div class="full avisocor" id="avisoCor"></div>
      <div class="full"><label for="logoFile">Logo no centro (opcional)</label>
      <div class="logo-row">
        <input type="file" id="logoFile" accept="image/png,image/jpeg,image/webp,image/gif">
        <img class="logo-prev" id="logoPrev" alt="Prévia do logo">
        <button type="button" class="linkbtn" id="logoLimpar">Remover</button>
      </div>
      <input type="hidden" name="logo" id="logoData">
      <div class="hint">Com logo o QR usa correção de erro alta e fica mais denso. Teste o scan no celular antes de imprimir.</div></div>
      <div><label for="expira">Validade (opcional)</label>
      <input type="datetime-local" id="expira" name="expira">
      <div class="hint">Vazio = nunca expira. Depois da data, o QR mostra "expirou".</div></div>
      <div><button class="btn">Gerar QR</button></div>
    </form>
  </div>

  <div class="card">
    <h2>Meus QR Codes (<?= count($links) ?>)</h2>
    <?php if (!$links): ?>
      <div class="vazio">Nenhum QR criado ainda.</div>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table>
      <thead><tr><th>Nome</th><th>Destino</th><th>Scans</th><th>Validade</th><th>Criado</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($links as $c => $l):
          $titulo = $qrs[$c]['nome'];
          $exp = (string) ($l['expira'] ?? '');
          $expirado = link_expirado($l); ?>
        <tr>
          <td><strong><?= h($titulo) ?></strong><br><small class="mut"><?= h($c) ?></small></td>
          <td class="dest"><a href="<?= h($l['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($l['url']) ?></a></td>
          <td><a href="stats.php?c=<?= h($c) ?>" title="Ver estatísticas"><?= (int) ($l['hits'] ?? 0) ?></a></td>
          <td><?php if ($exp === ''): ?><span class="mut">Sem validade</span><?php else: ?><?= h(date('d/m/Y H:i', strtotime($exp))) ?> <span class="tag <?= $expirado ? 'off' : 'ok' ?>"><?= $expirado ? 'Expirado' : 'Ativo' ?></span><?php endif; ?></td>
          <td class="mut"><?= h(date('d/m/Y H:i', strtotime($l['criado'] ?? 'now'))) ?></td>
          <td class="acoes">
            <button type="button" class="btn sm" data-qr="<?= h($c) ?>">QR</button>
            <a class="btn sm ghost icon" href="stats.php?c=<?= h($c) ?>" title="Estatísticas" aria-label="Estatísticas de <?= h($titulo) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="6" y1="20" x2="6" y2="11"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="18" y1="20" x2="18" y2="14"/></svg></a>
            <button type="button" class="btn sm ghost" data-edit="<?= h($c) ?>" data-nome="<?= h($l['nome'] ?? '') ?>" data-url="<?= h($l['url']) ?>" data-expira="<?= h($exp !== '' ? date('Y-m-d\TH:i', strtotime($exp)) : '') ?>">Editar</button>
            <form method="post" onsubmit="return confirm('Excluir este QR? Códigos já impressos deixarão de funcionar.')">
              <input type="hidden" name="acao" value="excluir">
              <input type="hidden" name="code" value="<?= h($c) ?>">
              <button class="btn sm danger">Excluir</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
    <p class="mut" style="font-size:12px;margin:12px 0 0">Backup automático diário em <code>data/backups</code> (últimos 7 dias). Para guardar fora do servidor, use "Baixar backup".</p>
  </div>

  <dialog id="qrDlg">
    <h3 id="qrNome"></h3>
    <div id="qrbox"></div>
    <div class="short">
      <input type="text" id="qrShort" readonly>
      <button type="button" class="btn ghost sm" id="cp">Copiar</button>
    </div>
    <div class="btns">
      <button type="button" class="btn" id="dl">Baixar PNG</button>
      <button type="button" class="btn ghost" id="fecharQr">Fechar</button>
    </div>
  </dialog>

  <dialog id="edDlg">
    <h3>Editar QR</h3>
    <form method="post">
      <input type="hidden" name="acao" value="editar">
      <input type="hidden" name="code" id="edCode">
      <input type="hidden" name="logo" id="edLogoData">
      <input type="hidden" name="logo_acao" id="edLogoAcao" value="manter">
      <div class="field"><label for="edNome">Nome</label><input type="text" id="edNome" name="nome" maxlength="80"></div>
      <div class="field"><label for="edUrl">Link de destino</label><input type="text" id="edUrl" name="url" required></div>
      <div class="field"><label for="edExpira">Validade (opcional)</label><input type="datetime-local" id="edExpira" name="expira"></div>
      <div class="g2">
        <div><label for="edCor">Cor do QR</label><input type="color" id="edCor" name="cor"></div>
        <div><label for="edFundo">Cor de fundo</label><input type="color" id="edFundo" name="fundo"></div>
      </div>
      <div class="avisocor field" id="edAviso"></div>
      <div class="field"><label for="edLogoFile">Logo no centro</label>
        <div class="logo-row">
          <input type="file" id="edLogoFile" accept="image/png,image/jpeg,image/webp,image/gif">
          <img class="logo-prev" id="edLogoPrev" alt="Logo atual">
        </div>
        <label style="margin:6px 0 0;display:flex;gap:6px;align-items:center"><input type="checkbox" id="edLogoRem"> Remover logo</label>
      </div>
      <p class="mut" style="font-size:13px;margin:0 0 14px">O código do QR não muda, então o QR impresso continua válido (mudando cor ou logo, o desenho muda mas o link é o mesmo). Para reativar um QR expirado, defina nova validade ou limpe o campo.</p>
      <div class="btns">
        <button class="btn">Salvar</button>
        <button type="button" class="btn ghost" id="fecharEd">Cancelar</button>
      </div>
    </form>
  </dialog>

  <script src="qrcode.js"></script>
  <script>
  const QRS = <?= json_encode((object) $qrs, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const qrDlg = document.getElementById('qrDlg');
  const edDlg = document.getElementById('edDlg');
  const box = document.getElementById('qrbox');
  let curCode = '';

  // ---------- Cores: aviso de contraste ----------
  function lum(hex) {
    const c = [1, 3, 5].map(i => parseInt(hex.substr(i, 2), 16) / 255)
      .map(v => v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4));
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function avisoCor(corEl, fundoEl, out) {
    const a = lum(corEl.value), b = lum(fundoEl.value);
    const r = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    let msg = '';
    if (r < 3) msg = 'Contraste baixo (' + r.toFixed(1) + ':1): o QR pode não escanear. Use cores bem diferentes.';
    else if (a > b) msg = 'A cor do QR está mais clara que o fundo: alguns leitores não conseguem ler. Prefira QR escuro em fundo claro.';
    out.textContent = msg;
    out.style.display = msg ? 'block' : 'none';
  }
  function ligarAviso(corId, fundoId, outId) {
    const c = document.getElementById(corId), f = document.getElementById(fundoId), o = document.getElementById(outId);
    const run = () => avisoCor(c, f, o);
    c.addEventListener('input', run);
    f.addEventListener('input', run);
    return run;
  }
  ligarAviso('cor', 'fundo', 'avisoCor');
  const runEdAviso = ligarAviso('edCor', 'edFundo', 'edAviso');

  // ---------- Logo: lê a imagem e reduz para PNG 160px no navegador ----------
  function lerLogo(file, cb) {
    const r = new FileReader();
    r.onload = () => {
      const img = new Image();
      img.onload = () => {
        const s = 160, c = document.createElement('canvas');
        c.width = c.height = s;
        const k = Math.min(s / img.width, s / img.height);
        const w = img.width * k, h = img.height * k;
        c.getContext('2d').drawImage(img, (s - w) / 2, (s - h) / 2, w, h);
        cb(c.toDataURL('image/png'));
      };
      img.onerror = () => cb(null);
      img.src = r.result;
    };
    r.onerror = () => cb(null);
    r.readAsDataURL(file);
  }
  function pegarArquivo(input, cb) {
    const f = input.files[0];
    if (!f) return cb(undefined);
    if (f.size > 5 * 1024 * 1024) { alert('Imagem grande demais (máx. 5 MB).'); input.value = ''; return; }
    lerLogo(f, d => {
      if (!d) { alert('Não foi possível ler a imagem.'); input.value = ''; return; }
      cb(d);
    });
  }

  // Formulário de criação
  const logoFile = document.getElementById('logoFile'), logoData = document.getElementById('logoData');
  const logoPrev = document.getElementById('logoPrev'), logoLimpar = document.getElementById('logoLimpar');
  function limparLogoNovo() {
    logoFile.value = ''; logoData.value = '';
    logoPrev.style.display = 'none'; logoLimpar.style.display = 'none';
  }
  logoFile.onchange = () => pegarArquivo(logoFile, d => {
    if (d === undefined) return limparLogoNovo();
    logoData.value = d; logoPrev.src = d;
    logoPrev.style.display = 'block'; logoLimpar.style.display = 'inline-block';
  });
  logoLimpar.onclick = limparLogoNovo;

  // Diálogo de edição
  const edLogoFile = document.getElementById('edLogoFile'), edLogoData = document.getElementById('edLogoData');
  const edLogoAcao = document.getElementById('edLogoAcao'), edLogoPrev = document.getElementById('edLogoPrev');
  const edLogoRem = document.getElementById('edLogoRem');
  let edLogoAtual = '';
  function atualizarEdLogo() {
    if (edLogoRem.checked) {
      edLogoAcao.value = 'remover'; edLogoData.value = '';
      edLogoPrev.style.display = 'none';
    } else if (edLogoData.value) {
      edLogoAcao.value = 'trocar';
      edLogoPrev.src = edLogoData.value; edLogoPrev.style.display = 'block';
    } else {
      edLogoAcao.value = 'manter';
      if (edLogoAtual) { edLogoPrev.src = edLogoAtual; edLogoPrev.style.display = 'block'; }
      else edLogoPrev.style.display = 'none';
    }
  }
  edLogoFile.onchange = () => pegarArquivo(edLogoFile, d => {
    edLogoData.value = d || '';
    edLogoRem.checked = false;
    atualizarEdLogo();
  });
  edLogoRem.onchange = atualizarEdLogo;

  document.querySelectorAll('[data-edit]').forEach(b => b.onclick = () => {
    const code = b.dataset.edit, q = QRS[code];
    document.getElementById('edCode').value = code;
    document.getElementById('edNome').value = b.dataset.nome;
    document.getElementById('edUrl').value = b.dataset.url;
    document.getElementById('edExpira').value = b.dataset.expira || '';
    document.getElementById('edCor').value = q.cor;
    document.getElementById('edFundo').value = q.fundo;
    edLogoAtual = q.logo || '';
    edLogoFile.value = ''; edLogoData.value = ''; edLogoRem.checked = false;
    atualizarEdLogo();
    runEdAviso();
    edDlg.showModal();
  });

  // ---------- QR ----------
  function desenharLogo(canvas, q) {
    const img = new Image();
    img.onload = () => {
      const ctx = canvas.getContext('2d'), W = canvas.width;
      const size = W * 0.2, pad = W * 0.02, x = (W - size) / 2;
      ctx.fillStyle = q.fundo;
      ctx.fillRect(x - pad, x - pad, size + pad * 2, size + pad * 2);
      ctx.drawImage(img, x, x, size, size);
      const im = box.querySelector('img');
      if (im) im.src = canvas.toDataURL('image/png');
    };
    img.src = q.logo;
  }

  function showQR(code) {
    const q = QRS[code];
    curCode = code;
    box.innerHTML = '';
    box.style.background = q.fundo;
    new QRCode(box, {
      text: q.short, width: 512, height: 512,
      colorDark: q.cor, colorLight: q.fundo,
      correctLevel: q.logo ? QRCode.CorrectLevel.H : QRCode.CorrectLevel.M
    });
    if (q.logo) desenharLogo(box.querySelector('canvas'), q);
    document.getElementById('qrNome').textContent = q.nome;
    document.getElementById('qrShort').value = q.short;
    qrDlg.showModal();
  }

  document.querySelectorAll('[data-qr]').forEach(b => b.onclick = () => showQR(b.dataset.qr));
  document.getElementById('fecharQr').onclick = () => qrDlg.close();
  document.getElementById('fecharEd').onclick = () => edDlg.close();

  document.getElementById('cp').onclick = async (e) => {
    const v = document.getElementById('qrShort').value;
    try { await navigator.clipboard.writeText(v); e.target.textContent = 'Copiado!'; }
    catch (_) { document.getElementById('qrShort').select(); document.execCommand('copy'); e.target.textContent = 'Copiado!'; }
    setTimeout(() => e.target.textContent = 'Copiar', 1500);
  };

  // PNG com margem (quiet zone) na cor de fundo do QR
  document.getElementById('dl').onclick = () => {
    const src = box.querySelector('canvas');
    const m = 48;
    const out = document.createElement('canvas');
    out.width = src.width + m * 2;
    out.height = src.height + m * 2;
    const ctx = out.getContext('2d');
    ctx.fillStyle = QRS[curCode].fundo;
    ctx.fillRect(0, 0, out.width, out.height);
    ctx.drawImage(src, m, m);
    const a = document.createElement('a');
    a.href = out.toDataURL('image/png');
    a.download = 'qr-' + curCode + '.png';
    a.click();
  };

  // Nome no aviso de validade abre a edição daquele QR
  document.querySelectorAll('[data-goedit]').forEach(a => a.onclick = (e) => {
    e.preventDefault();
    const b = document.querySelector('[data-edit="' + CSS.escape(a.dataset.goedit) + '"]');
    if (b) b.click();
  });

  // Abre o QR automaticamente após criar
  const novo = new URLSearchParams(location.search).get('novo');
  if (novo && QRS[novo]) {
    showQR(novo);
    history.replaceState(null, '', 'index.php');
  }
  </script>

</div>
</body>
</html>
