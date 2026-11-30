# ChronoTask — Segurança: modelo, controles e limites conhecidos

Este documento resume como o plugin se protege, o que foi **revisado e corrigido** e o que ainda é **limite conhecido** (para decisão do responsável pela instalação).

## 1. Modelo de ameaças (resumido)

| Ator | Pode… | Não deve poder… |
|---|---|---|
| Visitante anônimo | ver a tela de login do WordPress | ler qualquer dado, baixar anexos, enumerar usuários |
| Cliente (perfil) | ver tarefas marcadas "Visível ao cliente" dos seus clientes | ver tarefas internas, comentários, histórico, horas, taxas, equipe, **anexos** |
| Colaborador | criar/editar tarefas, registrar horas, baixar anexos | ver horas/valores de outros, gerir equipe/clientes |
| Gestor | tudo do Colaborador + clientes/pastas/tags, relatórios, convidar **Colaboradores e Clientes** | promover a Gestor/Admin, alterar Gestores, armazenamento, diagnóstico |
| Administrador do WP | tudo | — |

## 2. Controles implementados

**Autenticação e sessão**
- Login pelo `wp-login.php` com bloqueio: 3 falhas → 10 min; reincidência até 30 min depois → 60 min. Identificador e IP guardados só como **HMAC**. Bloqueio por usuário **e** por IP. IP real atrás de proxy só com `CHRONOTASK_TRUSTED_PROXY_HEADER` (nunca confia em cabeçalho sem essa declaração).
- REST: cookie + **nonce `X-WP-Nonce`** (validado pelo core do WP). Sem nonce válido a requisição é anônima e recebe 401/403.
- Limite de requisições por usuário (por minuto/hora) nas escritas, uploads e convites (impede uso como relé de e-mail).

**Autorização**
- Cada rota exige *capability* (`ct_access`, `ct_manage_tasks`, `ct_manage_workspace`, `ct_manage_team`, `ct_manage_members`, `ct_view_all_tasks`, `ct_view_rates`, `ct_export`, `ct_log_time`).
- Papéis: sem escalada — só os 3 papéis do ChronoTask são atribuíveis; Admin do WP e o próprio usuário são protegidos; o Gestor só gere Colaborador/Cliente.
- Perfil Cliente: escopo por cliente (`chronotask_client_ids`) **e** `is_client_visible`; sem comentários, histórico, horas, taxas, equipe ou anexos.
- Valores monetários e taxas nunca saem do servidor sem `ct_view_rates` (a chave nem existe na resposta).

**Dados e entrada**
- SQL: 100% com `$wpdb->prepare` / formatos; listas `IN()` com placeholders; `LIKE` com `esc_like`.
- Entrada: `sanitize_text_field`, `wp_kses_post` (descrições, na gravação **e** na leitura), validação de enum/datas/URLs.
- Saída: o front monta o DOM com `textContent` (sem `innerHTML` para dados do usuário; exceções revisadas: rich-text já sanitizado e SVG estático do gráfico). Títulos de links/tarefas com HTML aparecem como texto.
- **CSP** restritiva em `/chronotask/`: `default-src 'self'`; sem scripts, fontes, imagens ou conexões de terceiros.
- Cabeçalhos: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, `X-Robots-Tag: noindex`, sem cache.
- CSV: separador `;` e neutralização de injeção de fórmulas (`= + - @`) no servidor e no cliente.

**Anexos**
- Vault fora da raiz pública (com fallback protegido por `.htaccess`/`web.config`/`index.php` e sondagem HTTP), nomes aleatórios de 256 bits sem extensão, `0750/0640`, lista de extensões permitidas, tamanho limitado.
- Download só por `GET /chronotask/download/{id}` autenticado, **só equipe**, com `Content-Disposition`, `nosniff` e CSP `sandbox`; tipos não seguros (ex.: SVG) sempre baixam. Downloads registrados na auditoria. O hash/caminho nunca vai ao navegador.
- Links externos: apenas `http/https`, sem credenciais embutidas, sem controles/espaços; abrem com `noopener noreferrer`.
- Fotos de perfil reprocessadas (256×256 JPEG) — remove EXIF e payloads embutidos.

**Privacidade (LGPD)**
- Nenhum recurso de terceiros (fontes, ícones, avatares locais; sem Gravatar).
- E-mail de convidados não vai para logs; IP só como hash; notificações por e-mail **opt-in**.
- Auditoria imutável (somente INSERT/SELECT) para ações relevantes.

## 3. Revisão realizada e correções

Revisão do conjunto (varredura de padrões de risco + leitura dirigida). Encontrados e **corrigidos**:

| # | Achado | Risco | Correção |
|---|---|---|---|
| 1 | A limpeza do vault (`purge`) apagava **recursivamente** qualquer diretório que tivesse um `.htaccess` | apontar o vault para a pasta errada e desinstalar com a opção de limpeza poderia apagar arquivos do site | agora só remove arquivos-hash e guard files; nunca recursivo, não segue links, ignora arquivos de terceiros |
| 2 | O vault podia "adotar" um diretório existente e não vazio | misturar anexos com arquivos do site / sobrescrever proteção | recusa diretório existente, não vazio e que não seja do ChronoTask (marcador `.chronotask-vault`) |
| 3 | Atrás de proxy/CDN o IP era o do proxy | um atacante bloquearia o login de **todos** | `CHRONOTASK_TRUSTED_PROXY_HEADER` (opt-in, validado) |
| 4 | O convite informava a um Gestor se um e-mail já existia no site | enumeração de usuários | mensagem neutra; só administrador conclui o convite de e-mail existente |
| 5 | Horários de auditoria/comentários/anexos dependiam do fuso do MySQL | exibição incorreta | gravados em UTC |

Varreduras limpas: nenhum `console.log` de dados; nenhum `eval`/`Function`/`document.write`; todo SQL parametrizado; superglobais usadas só de forma validada.

## 4. Limites conhecidos e decisões de risco

1. **Sem ACL por pasta**: qualquer Colaborador/Gestor vê e edita **todas** as tarefas do workspace (decisão de produto). Clientes são isolados.
2. **Bloqueio de login por conta** (spec): um atacante que souber o login pode bloquear essa conta por 10/60 min (negação de serviço dirigida). O desbloqueio é automático; administradores podem ajustar via banco se necessário.
3. O `AuthGuard` cobre o **login** (`authenticate`); o fluxo de **redefinição de senha** do WordPress não é coberto (use um plugin de proteção/captcha se houver abuso).
4. **Sem antivírus** nos anexos; `.zip` e Office são aceitos (sempre baixados como anexo, nunca executados). Considere um scanner do servidor.
5. CSP usa `style-src 'unsafe-inline'` (estilos inline do front); scripts **não** têm `unsafe-inline`.
6. Listagens de tarefas retornam no máximo 1000 itens por consulta.
7. O WP-Cron depende de visitas (ver `docs/INSTALL.md`): avisos de prazo e resumo diário podem atrasar.
8. **Validação em ambiente real**: o desenvolvimento rodou testes automatizados (PHP e navegador com API simulada), mas o SQL e a integração completa precisam ser exercitados em um WordPress/MySQL de verdade — roteiro em `docs/TESTING_CHECKLIST.md`.

## 5. Reportar vulnerabilidades

Não abra issue pública com detalhes exploráveis. Envie ao responsável pela sua instalação (ou ao mantenedor do plugin) um relato com passos de reprodução e versão (rodapé de **Ajuda e Suporte**).
