# CONTEXTO — Gerador de QR Code

## Estado atual (v1.4.1 — 2026-12-07)
Sistema funcional em PHP + HTML + JS puro, **sem autenticação** (será embutido em outros projetos, que controlam o acesso). Usuário cola um link, o sistema gera um QR que leva a um link curto próprio, que redireciona ao destino. Tem validade (expiração), código personalizado, cor/fundo e logo por QR, e estatísticas de scans com exportação CSV. Todas as etapas planejadas foram concluídas.

## Estrutura
- `config.php` — só `BASE_URL` opcional.
- `lib.php` — funções: leitura/gravação com lock, validação/normalização de URL, `base_url()`, `short_url()`, `valid_code()`, `parse_expira()`, `link_expirado()`, `valid_color()`, `parse_logo()`, `scan_log()`, `scan_read()`, `scan_purge()`.
- `index.php` — painel direto, sem login (criar, listar, editar, excluir, ver/baixar QR).
- `r.php` — redirecionador público (o que o QR realmente abre). Registra o scan.
- `stats.php` — estatísticas gerais ou por QR (`?c=codigo&dias=7|30|90|365`) e CSV (`&csv=1`, `dias=0` = tudo).
- `data/links.php` — banco dos QRs em JSON (criado automaticamente; começa com `<?php exit; ?>`).
- `data/scans.php` — log de scans, uma linha `codigo|data-hora ISO` (também com guarda `<?php exit; ?>`).

## Roadmap (concluído)
- [x] Etapa 1 — Validade + código personalizado (v1.1.0)
- [x] Remoção da autenticação (v1.2.0)
- [x] Etapa 2 — Cor e logo no QR (v1.3.0)
- [x] Etapa 3 — Estatísticas por data e hora + CSV (v1.4.0)
- [x] ~~Múltiplos usuários~~ cancelada (acesso fica com o projeto host)
Regra do usuário: pedir autorização antes de começar cada etapa.

## Decisões técnicas
- QR **dinâmico** (aponta para `r.php?c=...`): permite trocar o destino sem reimprimir.
- Código = slug personalizado ou 6 hex aleatórios (`bin2hex(random_bytes(3))`), checado contra duplicata. Chave do registro = código (imutável).
- Redirect 302 com `Cache-Control: no-store` para o contador e a edição funcionarem sempre.
- Validade guardada em `expira` (ISO 8601, fuso America/Sao_Paulo). Vazio = nunca expira. Expirado responde 410 e não é contado.
- QR gerado no navegador com qrcodejs 1.0.0 (CDN cdnjs), 512px. Nível de correção M sem logo, H com logo.
- Cor/fundo em `cor`/`fundo` (`#rrggbb`). Logo em `logo` como data URI PNG dentro de `data/links.php` (sem upload). O navegador reduz para PNG 160px; o servidor valida PNG ≤ 200x200 e ≤ 160 mil caracteres.
- **Log de scans separado** em `data/scans.php` (append com lock) para não reescrever o `links.php` (que carrega os logos) a cada scan. O `hits` do `links.php` continua sendo atualizado (contador rápido do painel).
- Estatísticas calculadas na hora lendo o log inteiro (`fgets` linha a linha). Gráficos em HTML/CSS puro, sem biblioteca.
- CSV com `;`, UTF-8 + BOM (Excel BR). `fputcsv` com escape explícito (compatível com PHP 8.4).
- Armazenamento em arquivo com `flock` (sem banco) para rodar em qualquer hospedagem PHP.
- Sem sessão, sem login e sem CSRF por decisão do usuário (v1.2.0).

## Regras de negócio críticas
- **O painel (`index.php`) e as estatísticas (`stats.php`) não têm proteção.** Quem embutir precisa restringir o acesso (login do projeto host, `.htaccess`, etc.). Só `r.php` deve ser público.
- Só aceita destinos `http://` ou `https://`.
- Código personalizado: `^[a-z0-9][a-z0-9-]{2,31}$`, único, não editável.
- Excluir um QR faz o código impresso parar de funcionar (404) e apaga o histórico de scans dele.
- Editar muda destino/nome/validade/cores/logo; o link curto é o mesmo, então QR impresso continua válido.
- QR expirado não conta scan. Para reativar: editar e definir nova validade ou limpar o campo.
- Na criação a validade precisa ser futura; na edição pode ser qualquer data (serve para expirar na hora).
- Cores com baixo contraste (< 3:1) ou QR mais claro que o fundo geram só um aviso; não bloqueiam.
- O histórico detalhado de scans só existe a partir da v1.4.0; o número do painel (`hits`) pode ser maior que o total das estatísticas em QRs antigos.
- Se `BASE_URL` estiver vazio, o domínio do QR vem do host da requisição — **o QR muda se o site mudar de domínio**. Em produção, definir `BASE_URL`.

## Fluxos
- Criar: POST `criar` → valida → grava → redireciona para `index.php?novo=<codigo>` → modal do QR abre sozinho.
- Editar logo: `logo_acao` = `manter` (padrão), `trocar` (novo logo em `logo`) ou `remover`.
- Scan: celular abre `r.php?c=<codigo>` → 404 se não existe, 410 se expirou, senão incrementa `hits`, grava no log e responde 302 para o destino.
- Estatísticas: `stats.php` (todos) ou `stats.php?c=<codigo>`; links no painel (ícone de gráfico ao lado do botão QR em cada linha, número de scans de cada QR e botão "Estatísticas gerais").

## Pendências de teste
- O desenho do QR com cor/logo e os gráficos de `stats.php` no navegador não foram vistos (sem navegador no ambiente de desenvolvimento). Testar o scan no celular com logo e cores variadas, e abrir `stats.php` com dados reais.

## Limites conhecidos
- O log cresce ~45 bytes por scan (100 mil scans ≈ 4,5 MB). `stats.php` lê o arquivo todo a cada abertura; com volume muito alto, considerar rotação do log ou migrar para SQLite.

## Por onde começar na próxima sessão
1. Ler este arquivo e o CHANGELOG.md.
2. Conferir se a pasta `data/` tem permissão de escrita no servidor.
3. Não há etapa pendente. Ideias futuras: biblioteca de QR local (sem CDN), rotação do log, estatísticas por dispositivo, integração com o projeto host.

## Decisões em aberto
- Manter qrcodejs via CDN ou colocar a biblioteca local (funcionar offline)?
- Como o projeto host vai embutir o painel: link para `index.php`, `include` ou iframe?
