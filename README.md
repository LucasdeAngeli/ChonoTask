# ChronoTask (plugin WordPress)

SPA de tarefas, projetos, timesheet, calendário e Gantt em `/chronotask/`.

## Documentação
`chronotask/docs/INSTALL.md` (hospedagem compartilhada) · `UPGRADE.md` · `SECURITY.md` · `TESTING_CHECKLIST.md`.
Pacote: `cd chronotask && ./tools/build-release.sh` → `dist/chronotask-<versão>.zip`.

## Estado
- [x] Núcleo: `Activator`, `Schema` (15 tabelas), `Router`, `SecureStorage`, `PermissionManager`, `Plugin`, `Helper`
- [x] `AuthGuard` (anti-brute-force no `wp-login.php`), `RestController`, `WorkspaceController`, `TasksController`
- [x] Repositórios: Base, Task, Workspace, Audit
- [x] SPA: shell, roteador, árvore de clientes, **Lista** com ações em massa, **Drawer** de detalhes, busca Ctrl/⌘+K, tema claro/escuro
- [x] CSS Tailwind compilado e versionado (`assets/css/chronotask.css`)
- [x] **Kanban** (drag & drop otimista, `POST tarefas/reorder`, Alt+←/→ no teclado) e abas da pasta (Lista | Kanban)
- [x] Fontes e ícones **self-hosted** (sem Google Fonts) + CSP restritiva em `/chronotask/`
- [x] **TimeLogs**: cronômetro global (pill no header, título da aba, sync entre abas), Play na Lista, Gravar no Kanban, widget no drawer (sessões + registro manual); 1 sessão ativa por usuário, teto de 12 h por sessão, cron fecha sessões esquecidas
- [x] **Timesheet** (`/tempo` e aba *Horas* da pasta): navegador semanal (W49), filtros cliente/colaborador/tipo, KPIs vs meta, gráfico de barras vs meta diária, **grade editável** (aceita `1:30`, `1,5`, `2h30`, `45m`), adicionar horas, exportar **CSV** (anti-injeção de fórmula) e **PDF** (impressão)
- [x] **Configurações** (`/configuracoes`): metas do workspace, clientes/pastas (sigla, cor, orçamento, visibilidade, arquivar), tags, **Equipe** (papéis, vínculo de usuários Cliente a clientes, **taxa por hora**) e **Armazenamento** (diagnóstico do vault, caminho, limite, flags de desinstalação)
- [x] Taxas: guardadas como *snapshot* em cada apontamento; o valor só sai do servidor para quem tem `ct_view_rates` (KPI "Valor faturável" no Timesheet)
- [x] **Dashboard de Início** (`/`): KPIs do dia (concluídas vs meta, horas vs meta com ritmo, atrasadas, prazos em 48h), stream por prazo (Atrasadas / A Fazer Hoje / Esta Semana / Backlog) com adição rápida, filtros rápidos, Lista/Quadro, mini calendário, agenda com *timebox* e marcador "Agora", donut de carga, projetos ativos e **Foco Pomodoro**
- [x] **Convite por e-mail** com gestão por perfil: Administrador gerencia todos os papéis; **Gestor** convida/gerencia apenas Colaboradores e Clientes (cap `ct_manage_members`) e só vê quem já é do ChronoTask; link de definição de senha (nunca a senha), reenvio de convites pendentes, limite de 20 convites/hora
- [x] **Calendário** (`/calendario` e aba da pasta): grade mensal com barras multi-dia, filtros por cliente / só minhas / concluídas, prazos críticos em vermelho, criar tarefa no dia (+) e **arrastar para reagendar**
- [x] **Gantt** (aba *Linha do Tempo*): lista + linha do tempo, **fases**, marcos, progresso, zoom dia/semana/mês, conectores SVG (FS e SS), **caminho crítico**, arrastar/redimensionar barras, duplo clique agenda tarefa sem datas
- [x] **Reagendamento automático** (`Core/Scheduler`): ao mudar datas, as dependentes são empurradas mantendo a duração (nunca puxa para trás; concluídas e sem datas não se movem); a resposta traz `rescheduled` e fica no histórico (`via: cascade`)
- [x] **Avatares locais** (sem Gravatar): iniciais coloridas (SVG) ou foto enviada, reprocessada para 256×256 JPEG e guardada no vault, servida por `/chronotask/avatar/{id}` (autenticada)
- [x] **Relatórios** (`/relatorios`, Gestor/Administrador): período (7/30/90 dias, mês, datas livres) e cliente; KPIs (concluídas, horas, **entregas no prazo**, ciclo médio, atrasadas, valor faturável), gráficos diários, tabelas por cliente (pontualidade, aproveitamento, R$/hora) e por colaborador, **consumo do orçamento de horas** por pasta; CSV seguro e PDF. Valores em R$ só com `ct_view_rates`. Sem custo/hora cadastrado, "rentabilidade" = faturamento e aproveitamento (não há margem)
- [x] **Anexos** no drawer: upload múltiplo (arrastar e soltar) para o vault, miniaturas, pré-visualização (imagem/PDF/MP4/TXT), **download autenticado** em `/chronotask/download/{id}` (só equipe; **Cliente nunca vê nem baixa**), links externos http(s) validados (sem credenciais embutidas, `noopener`), exclusão que apaga o arquivo do vault (inclusive ao excluir a tarefa); o hash/caminho do arquivo nunca chega ao navegador; downloads ficam no log de auditoria
- [x] **Notificações**: sino no header com contador (polling leve + ao voltar à aba), painel com menções (com trecho), atribuições e **prazos críticos** (atrasada / vence hoje / vence amanhã, uma vez por tarefa+prazo, via cron horário); marcar como lida, marcar todas; **preferências por usuário** (sino x e-mail). E-mail é **opt-in**: aviso imediato de menção/atribuição (enviado pelo cron, fora da requisição) e **resumo diário às 07h** (só se houver algo). Ninguém é notificado das próprias ações; perfil Cliente não recebe. Tabela nova `ct_notificacoes` (16ª)
- [x] **Ajuda e Suporte** (`/ajuda`): guia de primeiros passos por papel, **atalhos de teclado reais** (`?`, `/`, `n`, `g` + `i/m/t/c/r`, Ctrl/⌘+K), tabela de papéis, privacidade, FAQ e mensagem de suporte configurável (Configurações → Workspace)
- [x] **Endurecimento para produção (1.0.0-rc.1)**: revisão de segurança com 5 correções (vault: purge seguro e recusa de diretórios de terceiros; IP atrás de proxy; convite sem enumeração; horários em UTC), **Diagnóstico de instalação** (Configurações → Diagnóstico, com e-mail de teste), pacote de instalação (`tools/build-release.sh`) e documentação em `chronotask/docs/` (INSTALL, UPGRADE, SECURITY, TESTING_CHECKLIST)
- [ ] Pendente: **validar em WordPress/MySQL reais** (roteiro em `chronotask/docs/TESTING_CHECKLIST.md`)
- [ ] (histórico) Próximas etapas: Anexos (UI + `AttachmentsController`), Dashboard, Timesheet, Calendário, Gantt, Configurações

## Vault de anexos
Ordem de resolução: `CHRONOTASK_VAULT_PATH` (wp-config.php) → option `chronotask_vault_path` →
`dirname(ABSPATH)/chronotask-vault/` → fallback em `wp-content/chronotask-vault-<aleatório>/`
(usado quando `open_basedir` bloqueia acima de ABSPATH). Todo vault recebe `.htaccess`, `web.config` e `index.php`.
Em **Nginx** o `.htaccess` não vale: bloqueie o fallback com `location ~ /chronotask-vault- { deny all; }`.

## API REST (`/wp-json/chronotask/v1`)
`GET bootstrap` · `POST clientes|pastas` · `GET notifications` · `POST notifications/read` · `GET|POST notifications/prefs` · `POST tarefas/{id}/anexos|links` · `DELETE anexos/{id}` · `GET reports` · `GET pastas/{id}/gantt` · `POST pastas/{id}/fases` · `PATCH|DELETE fases/{id}` · `POST|DELETE me/avatar` · `GET dashboard` · `POST team/invite` · `POST team/{id}/resend` · `GET settings` · `PATCH settings/workspace|storage` · `PATCH clientes|pastas/{id}` · `POST|PATCH|DELETE tags` · `GET team` · `PATCH team/{id}` ·
`GET|POST tarefas` · `GET|PATCH|DELETE tarefas/{id}` · `POST tarefas/bulk` ·
`POST tarefas/reorder` · `GET time/active|timesheet|export` · `POST time/start|stop|manual|cell` · `DELETE time/{id}` ·
`POST tarefas/{id}/subtarefas|comentarios|dependencias` · `PATCH|DELETE subtarefas/{id}` · `POST me/theme`.
Autenticação por cookie + `X-WP-Nonce`; permissões por capability (`ct_access`, `ct_manage_tasks`, `ct_manage_workspace`).
Papéis: **Administrador** (WP, acesso total) · **Gestor** · **Colaborador** · **Cliente**. Perfil **Cliente** só vê tarefas `is_client_visible=1` dos clientes listados no user meta `chronotask_client_ids`.

## Login
Usa o `wp-login.php`; o `AuthGuard` bloqueia 10 min após 3 falhas e 60 min na reincidência (até 30 min após o desbloqueio).

## Front-end
Fontes locais em `assets/fonts/`. Ao usar um ícone novo no JS, regenere o subset (ver cabeçalho de `tools/build-fonts.py`):
```bash
npm i --prefix /tmp/f @fontsource-variable/inter @fontsource-variable/plus-jakarta-sans material-symbols
pip install fonttools brotli && python3 chronotask/tools/build-fonts.py /tmp/f/node_modules
```
```bash
cd chronotask && npm install && npm run build:css   # só necessário se alterar classes/tokens
```

## Testes
```bash
php tests/vault-test.php default /caminho/temporario
php -d open_basedir=/caminho/temporario/site/public_html:$PWD tests/vault-test.php default /caminho/temporario
php tests/authguard-test.php
php tests/timesheet-test.php
php tests/team-test.php
php tests/scheduler-test.php
php tests/avatar-test.php
php tests/reports-test.php
php tests/attachments-test.php
php tests/notifier-test.php
php tests/health-test.php
php tests/hardening-test.php
php tests/boot-test.php   # carrega o plugin e confere TODAS as rotas REST (callback + permissão)
for f in chronotask/assets/js/app.js chronotask/assets/js/*/*.js; do node --experimental-default-type=module --check $f; done   # sintaxe dos módulos ES
NODE_PATH=$(npm root -g) node tests/ui-smoke.mjs /tmp   # requer playwright
```
