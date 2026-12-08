# CHANGELOG

## [1.4.1] - 2026-12-07
### Adicionado
- Ícone de estatísticas (gráfico de barras) ao lado do botão QR em cada linha do painel, abrindo a página de estatísticas daquele código (`stats.php?c=<codigo>`).

## [1.4.0] - 2026-12-07
### Adicionado
- Log de cada scan com data e hora em `data/scans.php` (uma linha `codigo|data-hora`, com guarda `<?php exit; ?>`). Escrita com lock e falha em silêncio para nunca travar o redirecionamento.
- `stats.php` (nova página): estatísticas gerais ou por QR com período de 7, 30, 90 dias ou 1 ano. Mostra total, hoje, média por dia, dia de pico, gráfico por dia, por hora do dia e por dia da semana, ranking dos QRs (visão geral) e os 50 últimos scans.
- Exportar CSV (separador `;`, UTF-8 com BOM, abre direto no Excel) do período selecionado ou completo. Nomes protegidos contra injeção de fórmula.
- No painel: botão "Estatísticas gerais" e o número de scans de cada QR agora é link para as estatísticas dele.
### Alterado
- `r.php` registra o scan no log (QR expirado continua sem contar).
- Excluir um QR também apaga o histórico de scans dele (`scan_purge()`), para que um novo QR com o mesmo código não herde os dados.
- Novas funções em `lib.php`: `scan_log()`, `scan_read()`, `scan_purge()`.
- O contador `hits` continua existindo; o histórico detalhado só vale a partir desta versão.

## [1.3.0] - 2026-12-07
### Adicionado
- Cor do QR e cor de fundo por QR (seletor de cor), com aviso de contraste baixo ou QR mais claro que o fundo.
- Logo opcional no centro do QR: o navegador reduz a imagem para PNG 160px e o servidor valida (`parse_logo()`: PNG, até 200x200, até 160 mil caracteres). Sem upload de arquivo e sem pasta extra.
- Com logo, o QR usa correção de erro nível H (sem logo continua M). Logo ocupa 20% da largura.
- Edição de cor, fundo e logo (manter, trocar ou remover).
- Download em PNG usa a cor de fundo na margem.
### Alterado
- Dados dos QRs (nome, link curto, cores, logo) vão para o JS uma única vez (`QRS`), em vez de data-attributes por linha.
- Novas funções em `lib.php`: `valid_color()`, `parse_logo()`.
- QRs antigos sem cor/fundo/logo continuam funcionando (padrão preto no branco).
### Removido
- Etapa 4 (múltiplos usuários) cancelada: o acesso é responsabilidade do projeto host.

## [1.2.0] - 2026-12-07
### Removido
- Autenticação: tela de login, senha (`ADMIN_PASSWORD`), botão Sair, sessão PHP e tokens CSRF. O sistema será embutido em outros projetos, que cuidam do acesso.
- Aviso de "senha padrão" no painel.
### Alterado
- `index.php` abre direto no painel. `config.php` agora só tem `BASE_URL`.
- Validações de entrada (URL http/https, código, validade) foram mantidas.

## [1.1.0] - 2026-12-07
### Adicionado
- Validade (expiração) opcional por QR: após a data, `r.php` responde 410 com página "Este QR Code expirou" e não conta scan.
- Coluna "Validade" no painel com selo Ativo/Expirado; validade editável (limpar o campo = sem validade, reativa o QR).
- Código personalizado opcional (3 a 32 caracteres: a-z, 0-9, hífen), com checagem de duplicidade. Não pode ser alterado depois.
### Alterado
- Validação de código passou de "6 hex" para `valid_code()` em `lib.php` (códigos antigos continuam válidos).
- Formulário de criação reorganizado em grade (nome, código, destino, validade).
- Novas funções em `lib.php`: `valid_code()`, `parse_expira()`, `link_expirado()`.

## [1.0.0] - 2026-12-07
### Adicionado
- Painel protegido por senha (`index.php`) para criar, listar, editar e excluir QR Codes.
- QR Code dinâmico: o QR aponta para `r.php?c=<codigo>`, que redireciona (302) para o destino salvo.
- Geração do QR no navegador (qrcodejs via CDN) com download em PNG com margem branca.
- Contador de scans e data do último acesso por link.
- Armazenamento em arquivo (`data/links.php`) com lock de escrita, sem banco de dados.
- Proteção CSRF nos formulários, validação de URL (apenas http/https) e normalização (adiciona `https://` se faltar).
- Aviso no painel enquanto a senha padrão estiver ativa.
- `CONTEXTO.md` e `CHANGELOG.md` iniciais.
