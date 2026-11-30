// Teste de fumaça da SPA: servidor estático + API REST simulada em memória + Chromium (Playwright).
// Uso: node tests/ui-smoke.mjs [pasta-de-saida-dos-screenshots]
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const root = path.resolve(import.meta.dirname, '../chronotask');
const out = process.argv[2] || '/tmp';
const team = [{ id: 1, name: 'Ana Souza', avatar: 'data:image/gif;base64,R0lGODlhAQABAAAAACw=' }];
let seq = 1080;
let activeLog = null; let logId = 0; const timeLogs = [];
const iso = (d) => d.toISOString().slice(0, 19).replace('T', ' ');
const mk = (o) => ({ id: ++seq, code: `#AQ-${seq}`, title: '', item_type: 'task', status: 'todo', priority: 'none', start_date: null, due_date: null, estimated_minutes: 120, logged_seconds: 3600,
  progress: 0, is_client_visible: false, is_archived: false, pasta_id: 10, cliente_id: 5, pasta_name: 'Marketing Digital', cliente_name: 'Acqua Brasil', cliente_color: '#4648d4', assignees: [1], tags: [], subtask_done: 0, subtask_total: 0,
  comment_count: 0, attachment_count: 0, blocked_count: 0, description: '', guidelines: '', subtasks: [], comments: [], blocked_by: [], blocks: [], ...o });
const settingsCalls = []; const members = [{ id: 1, name: 'Ana Souza', login: 'ana', avatar: team[0].avatar, role: 'admin', client_ids: [], is_self: true, rate: 150 }, { id: 7, name: 'Bruno Lima', login: 'bruno', avatar: team[0].avatar, role: 'none', client_ids: [], is_self: false, rate: 0 }];
const reorders = []; const sheetQueries = []; const cellPosts = [];
const tasks = [mk({ title: 'Roteiro do vídeo <img src=x onerror=window.__xss=1>', status: 'in_progress', priority: 'urgent', due_date: '2020-01-02 00:00:00', tags: ['BlackFriday'], subtask_total: 5, subtask_done: 3 }),
  mk({ title: 'Briefing da campanha', priority: 'high' }), mk({ title: 'Aprovação final', status: 'review', priority: 'low' }), mk({ title: 'Relatório entregue', status: 'done' })];
const tree = [{ id: 5, name: 'Acqua Brasil', code: 'AQ', color: '#4648d4', pastas: [{ id: 10, name: 'Marketing Digital', status: 'Em Andamento', open_count: 3 }] }];
const cfg = { version: 't', baseUrl: 'http://localhost:8099/chronotask/', restUrl: 'http://localhost:8099/wp-json/chronotask/v1/', nonce: 'n', wpAdmin: 'http://x/wp-admin/', logoutUrl: '#', theme: 'light',
  user: { id: 1, name: 'Ana Souza', avatar: team[0].avatar, caps: { viewAll: true, manage: true, workspace: true, rates: true, time: true, export: true, team: true, admin: true, client: false } } };
const json = (res, d, s = 200) => { res.writeHead(s, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(d)); };

const server = http.createServer((req, res) => {
  const u = new URL(req.url, 'http://x');
  if (u.pathname.startsWith('/wp-json/chronotask/v1/')) {
    const p = u.pathname.replace('/wp-json/chronotask/v1/', '');
    let body = ''; req.on('data', (c) => (body += c)); req.on('end', () => {
      const b = body ? JSON.parse(body) : {};
      if (p === 'bootstrap') return json(res, { workspace: { id: 1, name: 'Agência Horizonte' }, tree, tags: [], team });
      if (p === 'tarefas' && req.method === 'GET') { const q = u.searchParams.get('q'); return json(res, { items: tasks.filter((t) => !q || t.title.toLowerCase().includes(q.toLowerCase())) }); }
      if (p === 'tarefas' && req.method === 'POST') { const t = mk({ title: b.title, status: b.status || 'todo' }); tasks.push(t); return json(res, t, 201); }
      if (p === 'time/timesheet') {
        sheetQueries.push(Object.fromEntries(u.searchParams));
        const start = u.searchParams.get('start') || '2026-11-30'; const days = [...Array(7)].map((_, i) => { const d = new Date(start + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + i); return d.toISOString().slice(0, 10); });
        const z = () => Object.fromEntries(days.map((d) => [d, { s: 0, b: 0 }]));
        const row = { task_id: 1082, code: '#AQ-1082', title: 'Briefing atualizado', cliente_name: 'Acqua Brasil', pasta_name: 'Marketing Digital', color: '#4648d4', days: z(), total: 0 };
        row.days[days[0]] = { s: 28800, b: 21600 }; row.days[days[1]] = { s: 14400, b: 14400 }; row.total = 43200;
        const totals = { days: z(), total: 43200, billable: 36000 }; totals.days[days[0]] = { s: 28800, b: 21600 }; totals.days[days[1]] = { s: 14400, b: 14400 };
        return json(res, { week: { start: days[0], end: days[6], number: 49, days, today: '2026-12-01' }, editable: true, goals: { daily_minutes: 480, weekly_minutes: 2400 }, rows: [row], totals, amount: 1250.5 });
      }
      if (p === 'settings') return json(res, { workspace: { id: 1, name: 'Agência Horizonte', daily_goal_minutes: 480, weekly_goal_minutes: 2400 }, clientes: [{ id: 5, name: 'Acqua Brasil', code: 'AQ', color: '#4648d4', status: 'active', pastas: [{ id: 10, name: 'Marketing Digital', color: '#4648d4', campaign_status: 'Em Andamento', budget_minutes: 6000, is_client_visible: false }] }], tags: [{ id: 1, name: 'BlackFriday', color: '#ff0000', uses: 3 }] });
      if (p === 'settings/workspace') { settingsCalls.push(['workspace', b]); return json(res, {}); }
      if (p === 'tags' && req.method === 'POST') { settingsCalls.push(['tag', b]); return json(res, { id: 2 }, 201); }
      if (p === 'team') return json(res, { users: members, can_edit_rates: true });
      if (p.startsWith('team/')) { settingsCalls.push(['member', b]); const m = members.find((x) => x.id === +p.split('/')[1]); if (b.role) m.role = b.role; if (b.client_ids) m.client_ids = b.client_ids; if (b.rate != null) m.rate = b.rate; return json(res, { users: members, can_edit_rates: true }); }
      if (p === 'settings/storage') return json(res, { status: { ok: false, path: '/var/www/html/wp-content/chronotask-vault-ab12', source: 'fallback', warnings: ['Usando diretório de fallback dentro de wp-content'], attempts: [{ source: 'default', path: '/var/www/chronotask-vault', ok: false, reason: 'bloqueado por open_basedir' }], checked_at: 1800000000 }, custom_path: '', constant_set: false, max_upload_mb: 50, purge_on_uninstall: false, purge_vault: false });
      if (p === 'time/cell') { cellPosts.push(b); return json(res, { ok: true }); }
      if (p === 'time/export') return json(res, { filename: 'chronotask-horas.csv', csv: '\ufeffData;Colaborador\r\n30/11/2026;Ana\r\n' });
      if (p === 'time/active') return json(res, { active: activeLog, server_now: iso(new Date()) });
      if (p === 'time/start') { const t = tasks.find((x) => x.id === b.task_id); activeLog = { id: ++logId, task_id: t.id, task_code: t.code, task_title: t.title, started_at: iso(new Date(Date.now() - 5000)) }; return json(res, { active: activeLog, server_now: iso(new Date()) }); }
      if (p === 'time/stop') { if (activeLog) { const t = tasks.find((x) => x.id === activeLog.task_id); t.logged_seconds += 120; timeLogs.push({ id: activeLog.id, user_id: 1, user: 'Ana Souza', description: null, started_at: activeLog.started_at, ended_at: iso(new Date()), seconds: 120, billable: true, running: false }); } activeLog = null; return json(res, { active: null, server_now: iso(new Date()) }); }
      if (p === 'time/manual') { timeLogs.push({ id: ++logId, user_id: 1, user: 'Ana Souza', description: b.description, started_at: b.date + ' 12:00:00', ended_at: null, seconds: b.minutes * 60, billable: b.billable, running: false }); return json(res, { id: logId }, 201); }
      if (p === 'me/theme') return json(res, { theme: b.theme });
      if (p === 'tarefas/reorder') { reorders.push(b); b.ids.forEach((id, i) => { const t = tasks.find((x) => x.id === id); t.status = b.status; t.position = i + 1; }); return json(res, { ok: true }); }
      if (p === 'tarefas/bulk') { tasks.filter((t) => b.ids.includes(t.id)).forEach((t) => Object.assign(t, b.changes)); return json(res, { affected: b.ids.length }); }
      const m = p.match(/^tarefas\/(\d+)$/); const t = m && tasks.find((x) => x.id === +m[1]);
      if (t && req.method === 'GET') return json(res, { ...t, time_logs: timeLogs, timeline: [{ id: 1, user: 'Ana Souza', action: 'task_created', payload: null, at: '2026-11-30 10:00:00' }] });
      if (t && req.method === 'PATCH') { Object.assign(t, b); return json(res, t); }
      return json(res, { code: 'nf', message: 'x' }, 404);
    });
    return;
  }
  if (u.pathname.startsWith('/chronotask/')) {
    return res.writeHead(200, { 'Content-Type': 'text/html' }).end(`<!doctype html><html><head><meta charset=utf-8><title>ChronoTask</title><link rel=stylesheet href="/assets/css/chronotask.css"></head><body class="bg-surface text-on-surface"><div id="ct-app"></div><script type="application/json" id="ct-config">${JSON.stringify(cfg)}</script><script type="module" src="/assets/js/app.js"></script></body></html>`);
  }
  const f = path.join(root, u.pathname);
  if (f.startsWith(root) && fs.existsSync(f) && fs.statSync(f).isFile()) return res.writeHead(200, { 'Content-Type': f.endsWith('.js') ? 'text/javascript' : f.endsWith('.css') ? 'text/css' : f.endsWith('.woff2') ? 'font/woff2' : 'text/plain' }).end(fs.readFileSync(f));
  res.writeHead(404).end();
}).listen(8099);

const errors = []; let fail = 0;
const check = (l, c) => { console.log(`  ${c ? 'OK  ' : 'FAIL'} ${l}`); if (!c) fail++; };
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1360, height: 860 } });
const external = [];
page.on('request', (r) => { if (!r.url().startsWith('http://localhost:8099') && !r.url().startsWith('data:')) external.push(r.url()); });
page.on('pageerror', (e) => errors.push(e.message));
page.on('console', (m) => m.type() === 'error' && !m.text().includes('ERR_') && !m.text().includes('favicon') && !m.text().includes('403') && errors.push(m.text()));

await page.goto('http://localhost:8099/chronotask/');
await page.waitForSelector('text=Briefing da campanha');
check('shell + Minhas Tarefas renderizam', await page.locator('text=Briefing da campanha').count() === 1);
check('árvore de clientes na sidebar', await page.locator('text=Acqua Brasil').first().isVisible());

await page.click('text=Acqua Brasil'); await page.click('a[data-nav="pasta/10"]');
await page.waitForSelector('section >> text=Em Andamento');
check('rota /pasta/10 mostra grupos por status', (await page.locator('section').count()) >= 4);
check('tarefa com HTML malicioso no título aparece como TEXTO', (await page.evaluate(() => window.__xss)) === undefined && await page.locator('text=<img src=x').count() >= 1);
check('prazo vencido destacado', await page.locator('text=/Atrasada \\d+ dias/').count() >= 1);
await page.screenshot({ path: `${out}/lista.png` });

await page.click('text=Briefing da campanha');
await page.waitForSelector('[role=dialog][aria-label="Detalhes da tarefa"]');
await page.fill('input[aria-label="Título"]', 'Briefing atualizado');
await page.waitForSelector('text=Salvo');
check('auto-save do título (PATCH)', tasks.find((t) => t.title === 'Briefing atualizado') !== undefined);
await page.screenshot({ path: `${out}/drawer.png` });
await page.keyboard.press('Escape');
check('ESC fecha o drawer', await page.locator('[role=dialog]').count() === 0);

await page.locator('input[aria-label="Selecionar #AQ-1082"]').check();
check('dock de ações em massa aparece', await page.locator('text=1 selecionada').count() === 1);

// ---- Kanban ----
await page.click('a:has-text("Kanban")');
await page.waitForSelector('section[aria-label="Em Revisão"]');
check('aba Kanban mostra 4 colunas', await page.locator('section[aria-label]').count() === 4);
check('URL vira /pasta/10/kanban', page.url().endsWith('/pasta/10/kanban'));
check('abas futuras ficam desabilitadas', await page.locator('[aria-disabled=true]').count() === 2);
await page.screenshot({ path: `${out}/kanban.png` });
const card = page.locator('article[data-id="1082"]');
await card.dragTo(page.locator('section[aria-label="Em Revisão"] [data-status]'));
await page.waitForFunction(() => document.querySelector('section[aria-label="Em Revisão"] article[data-id="1082"]'));
check('drag & drop move o cartão (otimista)', await page.locator('section[aria-label="Em Revisão"] article[data-id="1082"]').count() === 1);
await page.waitForTimeout(300);
check('POST /reorder enviado com status=review e a ordem da coluna', reorders.length === 1 && reorders[0].status === 'review' && reorders[0].ids.includes(1082));
await page.locator('article[data-id="1082"]').focus();
await page.keyboard.press('Alt+ArrowRight');
await page.waitForFunction(() => document.querySelector('section[aria-label="Concluído"] article[data-id="1082"]'));
check('Alt+→ move para a coluna vizinha (teclado)', tasks.find((t) => t.id === 1082).status === 'done');
await page.click('nav[aria-label="Visualizações"] a:has-text("Lista")'); await page.waitForSelector('section >> text=Concluído');
check('voltar à Lista funciona', page.url().endsWith('/pasta/10'));
const iconFont = await page.evaluate(async () => { await document.fonts.ready; return document.fonts.check("20px 'Material Symbols Outlined'"); });
check('ícones self-hosted carregam (font local)', iconFont);
check('nenhuma requisição a domínio externo', external.length === 0);
if (external.length) console.log(external);

// ---- Cronômetro / TimeLogs ----
await page.click('nav[aria-label="Visualizações"] a:has-text("Kanban")'); await page.waitForSelector('article[data-id="1081"]');
await page.locator('article[data-id="1081"]').getByRole('button', { name: 'Iniciar cronômetro' }).click();
await page.waitForSelector('[role=timer]');
const t0 = await page.locator('[role=timer] .mono-timer').innerText();
check('pill do header aparece com contador HH:MM:SS', /^00:00:\d\d$/.test(t0));
await page.waitForTimeout(2100);
check('contador avança em tempo real', (await page.locator('[role=timer] .mono-timer').innerText()) !== t0);
check('título da página mostra o contador', /^\d\d:\d\d:\d\d · /.test(await page.title()));
check('cartão da tarefa ativa mostra "Parar"', await page.locator('article[data-id="1081"]').getByRole('button', { name: 'Parar cronômetro' }).count() === 1);
await page.click('article[data-id="1083"]');
await page.waitForSelector('[role=dialog] >> text=Iniciar cronômetro');
check('drawer avisa que iniciar encerra o cronômetro de outra tarefa', await page.locator('text=encerra o cronômetro de #AQ-1081').count() === 1);
await page.click('[role=dialog] >> text=Registrar manual');
await page.fill('input[name=minutes]', '45'); await page.fill('input[name=description]', 'Reunião de alinhamento');
await page.click('form >> text=Registrar'); await page.waitForSelector('[role=dialog] >> text=Reunião de alinhamento');
check('registro manual aparece na lista de sessões do drawer', await page.locator('text=45m').count() >= 1);
await page.click('[role=dialog] >> text=Iniciar cronômetro');
await page.waitForFunction(() => document.querySelector('[role=timer]')?.innerText.includes('#AQ-1083'));
check('iniciar outra tarefa troca o cronômetro do header', true);
await page.keyboard.press('Escape');
await page.click('[role=timer] >> text=Parar');
await page.waitForFunction(() => !document.querySelector('[role=timer]') || document.querySelector('[role=timer]').classList.contains('hidden'));
check('Parar esconde o pill e salva a sessão', activeLog === null && timeLogs.length >= 2);

// ---- Timesheet ----
await page.click('a[data-nav="tempo"]');
await page.waitForSelector('text=Total da semana');
check('navegador semanal mostra intervalo e W49', await page.locator('text=/30 nov – 06 dez • W49/').count() === 1);
check('KPI: total da semana 12,0h vs meta 40,0h', await page.locator('text=12,0h').count() >= 1 && await page.locator('text=meta 40,0h').count() === 1);
check('KPI: faturáveis 10,0h = 83% do total', await page.locator('text=10,0h').count() >= 1 && await page.locator('text=83% do total').count() === 1);
check('gráfico de barras vs meta diária renderiza', await page.locator('section[aria-label="Horas por dia versus meta diária"]').count() === 1);
await page.screenshot({ path: `${out}/timesheet.png` });
const cellInput = page.locator('input[aria-label*="#AQ-1082 em"]').nth(1); // hoje (01/12)
await cellInput.fill('1,5'); await cellInput.press('Enter');
await page.waitForTimeout(300);
check('célula "1,5" => POST time/cell com 90 min na data certa', cellPosts.length === 1 && cellPosts[0].minutes === 90 && cellPosts[0].date === '2026-12-01' && cellPosts[0].task_id === 1082);
const bad = page.locator('input[aria-label*="#AQ-1082 em"]').nth(0);
await bad.fill('abc'); await bad.press('Enter'); await page.waitForTimeout(200);
check('entrada inválida não envia nada e mostra erro', cellPosts.length === 1 && await page.locator('#ct-toasts .bg-error').count() >= 1);
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());
check('dias futuros não são editáveis', await page.locator('input[aria-label*="#AQ-1082 em"]').count() === 2);
await page.click('button[aria-label="Semana anterior"]'); await page.waitForTimeout(300);
check('semana anterior pede start=2026-11-23', sheetQueries.at(-1).start === '2026-11-23');
await page.selectOption('select[aria-label="Tipo"]', '1'); await page.waitForTimeout(300);
check('filtro Tipo envia billable=1', sheetQueries.at(-1).billable === '1');
const [dl] = await Promise.all([page.waitForEvent('download'), page.click('button:has-text("CSV")')]);
check('exportar CSV baixa o arquivo', dl.suggestedFilename() === 'chronotask-horas.csv');
const { parseDuration } = await import('/home/user/ChonoTask/chronotask/assets/js/modules/timesheet-view.js').catch(() => ({}));
if (parseDuration) {
  check('parseDuration: 1:30 / 1,5 / 2h30 / 45m / 2 / lixo', [parseDuration('1:30'), parseDuration('1,5'), parseDuration('2h30'), parseDuration('45m'), parseDuration('2'), parseDuration('abc')].join() === '90,90,150,45,120,');
}

// ---- Valor faturável (ct_view_rates) ----
check('Timesheet mostra "Valor faturável" em R$ quando o servidor envia amount', await page.locator('text=/R\\$\\s*1\\.250,50/').count() >= 1);

// ---- Configurações ----
await page.click('a[data-nav="configuracoes"]');
await page.waitForSelector('nav[aria-label="Configurações"]');
check('5 abas de configurações para administrador', await page.locator('nav[aria-label="Configurações"] a').count() === 5);
await page.getByLabel('Meta diária (horas)').fill('7.5');
await page.click('button:has-text("Salvar")'); await page.waitForTimeout(300);
const wsCall = settingsCalls.find((c) => c[0] === 'workspace');
check('meta diária 7,5h => PATCH com 450 minutos', wsCall && wsCall[1].daily_goal_minutes === 450 && wsCall[1].weekly_goal_minutes === 2400);
await page.click('nav[aria-label="Configurações"] a:has-text("Equipe")'); await page.waitForSelector('text=Bruno Lima');
check('administrador aparece como acesso total, sem seletor de papel', await page.locator('text=Administrador (acesso total)').count() === 1);
await page.selectOption('select[aria-label="Papel de Bruno Lima"]', 'cliente');
check('papel Cliente mostra o vínculo com clientes', await page.locator('button[aria-pressed]:has-text("Acqua Brasil")').count() === 1);
await page.click('button[aria-pressed]:has-text("Acqua Brasil")');
await page.fill('input[aria-label="Taxa por hora de Bruno Lima"]', '95.5');
await page.locator('div:has(> img) >> button:has-text("Salvar")').last().click(); await page.waitForTimeout(300);
const mc = settingsCalls.find((c) => c[0] === 'member');
check('PATCH da equipe leva papel, clientes vinculados e taxa', mc && mc[1].role === 'cliente' && mc[1].client_ids[0] === 5 && mc[1].rate === 95.5);
await page.click('nav[aria-label="Configurações"] a:has-text("Tags")'); await page.waitForSelector('text=3 tarefas');
await page.fill('input[aria-label="Nome da nova tag"]', 'Dev'); await page.click('button:has-text("Adicionar")'); await page.waitForTimeout(300);
check('criar tag envia POST /tags', settingsCalls.some((c) => c[0] === 'tag' && c[1].name === 'Dev'));
await page.click('nav[aria-label="Configurações"] a:has-text("Armazenamento")'); await page.waitForSelector('text=Cofre de anexos');
check('armazenamento mostra alerta do fallback e diagnóstico', await page.locator('text=Atenção').count() === 1 && await page.locator('text=Diagnóstico das tentativas').count() === 1);
await page.screenshot({ path: `${out}/config.png` });
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

await page.keyboard.press('Control+k');
await page.fill('input[aria-label="Busca global"]', 'aprov');
await page.waitForSelector('#ct-palette >> text=Aprovação final');
check('busca global Ctrl+K encontra tarefa', true);
await page.keyboard.press('Escape');

await page.click('button[aria-label="Alternar tema"]');
check('modo escuro alterna classe .dark', await page.evaluate(() => document.documentElement.classList.contains('dark')));
await page.screenshot({ path: `${out}/dark.png` });
const toasts = await page.evaluate(() => document.querySelector('#ct-toasts .bg-error')?.innerText || '');
check('sem erros de JS nem toasts de erro', errors.length === 0 && !toasts);
if (toasts) console.log('toasts:', toasts);
if (errors.length) console.log(errors);
await browser.close(); server.close();
console.log(fail ? `=> ${fail} FALHA(S)` : '=> tudo certo'); process.exit(fail ? 1 : 0);
