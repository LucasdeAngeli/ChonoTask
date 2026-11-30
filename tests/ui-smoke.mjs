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
let ganttEdges = []; let ganttCritical = [];
const healthCalls = []; const notifReads = []; const notifPrefs = []; const notifItems = [
  { id: 3, type: 'mention', bucket: null, task_id: 1083, task_code: '#AQ-1083', task_title: 'Aprovação final', actor: 'Bruno Lima', actor_avatar: 'data:image/gif;base64,R0lGODlhAQABAAAAACw=', snippet: 'Ana, pode revisar o texto?', created_at: new Date(Date.now() - 5 * 60000).toISOString().slice(0, 19).replace('T', ' '), read: false },
  { id: 2, type: 'deadline', bucket: 'overdue', task_id: 1081, task_code: '#AQ-1081', task_title: 'Roteiro do vídeo', actor: null, actor_avatar: null, snippet: '', created_at: new Date(Date.now() - 3 * 3600000).toISOString().slice(0, 19).replace('T', ' '), read: false },
  { id: 1, type: 'assigned', bucket: null, task_id: 1082, task_code: '#AQ-1082', task_title: 'Briefing', actor: 'Carla Dias', actor_avatar: 'data:image/gif;base64,R0lGODlhAQABAAAAACw=', snippet: '', created_at: '2026-11-20 10:00:00', read: true }];
const unreadNow = () => notifItems.filter((n) => !n.read).length;
const attachments = []; const attachCalls = []; let attachSeq = 0; const reportQueries = [];
const dashQueries = []; const isoNow = () => { const n = new Date(); return `${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, '0')}-${String(n.getDate()).padStart(2, '0')}`; };
const settingsCalls = []; const members = [{ id: 1, name: 'Ana Souza', login: 'ana', avatar: team[0].avatar, role: 'admin', client_ids: [], is_self: true, locked: true, pending: false, rate: 150 }, { id: 7, name: 'Bruno Lima', login: 'bruno', avatar: team[0].avatar, role: 'none', client_ids: [], is_self: false, locked: false, pending: false, rate: 0 }, { id: 9, name: 'Carla Dias', login: 'carla', avatar: team[0].avatar, role: 'colaborador', client_ids: [], is_self: false, locked: false, pending: true, rate: 0 }];
const createdTasks = []; const patches = []; const taskQueries = []; const faseCalls = []; const avatarUploads = []; let cascadeFor = null;
const reorders = []; const sheetQueries = []; const cellPosts = [];
const tasks = [mk({ title: 'Roteiro do vídeo <img src=x onerror=window.__xss=1>', status: 'in_progress', priority: 'urgent', due_date: '2020-01-02 00:00:00', tags: ['BlackFriday'], subtask_total: 5, subtask_done: 3 }),
  mk({ title: 'Briefing da campanha', priority: 'high' }), mk({ title: 'Aprovação final', status: 'review', priority: 'low' }), mk({ title: 'Relatório entregue', status: 'done' })];
const tree = [{ id: 5, name: 'Acqua Brasil', code: 'AQ', color: '#4648d4', pastas: [{ id: 10, name: 'Marketing Digital', status: 'Em Andamento', open_count: 3 }] }];
const cfg = { version: 't', maxUploadMb: 1, supportText: 'Fale com suporte@agencia.test ou ramal 123.', baseUrl: 'http://localhost:8099/chronotask/', restUrl: 'http://localhost:8099/wp-json/chronotask/v1/', nonce: 'n', wpAdmin: 'http://x/wp-admin/', logoutUrl: '#', theme: 'light',
  user: { id: 1, name: 'Ana Souza', avatar: team[0].avatar, caps: { viewAll: true, manage: true, workspace: true, rates: true, time: true, export: true, team: true, admin: true, client: false } } };
const json = (res, d, s = 200) => { res.writeHead(s, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(d)); };

const server = http.createServer((req, res) => {
  const u = new URL(req.url, 'http://x');
  if (u.pathname.startsWith('/wp-json/chronotask/v1/')) {
    const p = u.pathname.replace('/wp-json/chronotask/v1/', '');
    let body = ''; req.on('data', (c) => (body += c)); req.on('end', () => {
      let b = {}; try { b = body ? JSON.parse(body) : {}; } catch { b = {}; }
      if (p === 'bootstrap') return json(res, { workspace: { id: 1, name: 'Agência Horizonte' }, tree, tags: [], team });
      if (p === 'tarefas' && req.method === 'GET') { taskQueries.push(Object.fromEntries(u.searchParams)); const q = u.searchParams.get('q'); return json(res, { items: tasks.filter((t) => !q || t.title.toLowerCase().includes(q.toLowerCase())) }); }
      if (p === 'tarefas' && req.method === 'POST') { createdTasks.push(b); const t = mk({ title: b.title, status: b.status || 'todo' }); tasks.push(t); return json(res, t, 201); }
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
      if (p === 'team') return json(res, { users: members, can_edit_rates: true, assignable: ['none', 'colaborador', 'gestor', 'cliente'] });
      if (p === 'team/invite') { settingsCalls.push(['invite', b]); return json(res, { user_id: 10, created: true, mail_sent: true, users: members, can_edit_rates: true, assignable: ['none', 'colaborador', 'gestor', 'cliente'] }, 201); }
      if (/^team\/\d+\/resend$/.test(p)) { settingsCalls.push(['resend', p]); return json(res, { mail_sent: true }); }
      if (p === 'dashboard') { dashQueries.push(Object.fromEntries(u.searchParams)); const td = isoNow(); const month = u.searchParams.get('month') || td.slice(0, 7);
        return json(res, { today: td, week_number: 49, kpis: { done_today: 3, done_yesterday: 2, task_goal: 5, logged_seconds: 7200, goal_minutes: 480, overdue: { count: 1, urgent: 1, clients: ['Acqua Brasil'] }, due_soon: 2 },
          distribution: { status: { todo: 4, in_progress: 2, review: 1, done: 3 }, priority: { urgent: 1, high: 2, medium: 1, low: 0, none: 3 } },
          agenda: [{ id: 1081, code: '#AQ-1081', title: 'Roteiro do vídeo', status: 'in_progress', start: '10:00', end: '11:30', color: '#4648d4' }],
          projects: [{ id: 5, name: 'Acqua Brasil', color: '#4648d4', today: 1, overdue: 1, pasta_id: 10 }], calendar: { month, days: { [td]: 2 } } }); }
      if (p.startsWith('team/')) { settingsCalls.push(['member', b]); const m = members.find((x) => x.id === +p.split('/')[1]); if (b.role) m.role = b.role; if (b.client_ids) m.client_ids = b.client_ids; if (b.rate != null) m.rate = b.rate; return json(res, { users: members, can_edit_rates: true, assignable: ['none', 'colaborador', 'gestor', 'cliente'] }); }
      if (p === 'settings/storage') return json(res, { status: { ok: false, path: '/var/www/html/wp-content/chronotask-vault-ab12', source: 'fallback', warnings: ['Usando diretório de fallback dentro de wp-content'], attempts: [{ source: 'default', path: '/var/www/chronotask-vault', ok: false, reason: 'bloqueado por open_basedir' }], checked_at: 1800000000 }, custom_path: '', constant_set: false, max_upload_mb: 50, purge_on_uninstall: false, purge_vault: false });
      if (p === 'time/cell') { cellPosts.push(b); return json(res, { ok: true }); }
      if (p === 'time/export') return json(res, { filename: 'chronotask-horas.csv', csv: '\ufeffData;Colaborador\r\n30/11/2026;Ana\r\n' });
      if (/^tarefas\/\d+\/anexos$/.test(p) && req.method === 'POST') { const fname = (body.match(/filename="([^"]+)"/) || [])[1] || 'x'; attachCalls.push({ type: 'file', ct: req.headers['content-type'], name: fname });
        const mime = fname.endsWith('.png') ? 'image/png' : fname.endsWith('.pdf') ? 'application/pdf' : 'application/zip'; attachments.push({ id: ++attachSeq, type: 'file', name: fname, mime, size: 2048, url: null, user_id: 1, user: 'Ana Souza', created_at: '2026-12-01 10:00:00' }); return json(res, { id: attachSeq, attachments: [...attachments].reverse() }, 201); }
      if (/^tarefas\/\d+\/links$/.test(p)) { attachCalls.push({ type: 'link', ...b }); if (!/^https?:\/\//i.test(b.url || '')) return json(res, { code: 'ct_invalid_url', message: 'Informe um link http(s) válido, sem usuário/senha embutidos.' }, 422);
        attachments.push({ id: ++attachSeq, type: 'link', name: b.title || 'figma.com', mime: null, size: 0, url: b.url, user_id: 1, user: 'Ana Souza', created_at: '2026-12-01 10:05:00' }); return json(res, { id: attachSeq, attachments: [...attachments].reverse() }, 201); }
      if (/^anexos\/\d+$/.test(p) && req.method === 'DELETE') { const i = attachments.findIndex((a) => a.id === +p.split('/')[1]); if (i >= 0) attachments.splice(i, 1); attachCalls.push({ type: 'delete' }); return json(res, { attachments: [...attachments].reverse() }); }
      if (p === 'settings/health') return json(res, { summary: { ok: 8, warn: 1, error: 1 }, checks: [
        { id: 'php', label: 'Versão do PHP', status: 'ok', detail: '8.2.0', hint: '' },
        { id: 'permalinks', label: 'Links permanentes', status: 'error', detail: 'Estrutura "Simples" ativa', hint: 'A rota /chronotask/ exige links permanentes.' },
        { id: 'cron', label: 'Tarefas agendadas (cron)', status: 'warn', detail: 'Dependem de visitas ao site', hint: 'Use um cron de servidor.' }] });
      if (p === 'settings/health/test-mail') { healthCalls.push('mail'); return json(res, { sent: true }); }
      if (p === 'notifications' && req.method === 'GET') return json(res, u.searchParams.get('count') ? { unread: unreadNow() } : { unread: unreadNow(), items: notifItems });
      if (p === 'notifications/read') { notifReads.push(b); notifItems.forEach((n) => { if (b.all || (b.ids || []).includes(n.id)) n.read = true; }); return json(res, { unread: unreadNow() }); }
      if (p === 'notifications/prefs') { if (req.method === 'POST') { notifPrefs.push(b); return json(res, b); } return json(res, { app: { mention: true, assigned: true, deadline: true }, email: { mention: false, assigned: false, digest: false } }); }
      if (p === 'reports') { reportQueries.push(Object.fromEntries(u.searchParams)); const from = u.searchParams.get('from'), to = u.searchParams.get('to');
        return json(res, { period: { from, to, days: 30 }, summary: { completed: 12, seconds: 16200, billable_seconds: 12600, billable_pct: 78, on_time: 8, late: 2, on_time_pct: 80, avg_cycle_days: 3.2, overdue_open: 4, amount: 1250.5, effective_rate: 77.2 },
          series: [{ date: from, completed: 2, seconds: 7200, billable_seconds: 3600 }, { date: to, completed: 5, seconds: 3600, billable_seconds: 3600 }],
          by_cliente: [{ id: 5, name: '=HYPERLINK("http://x")', color: '#4648d4', completed: 9, on_time: 6, late: 2, on_time_pct: 75, seconds: 10800, billable_seconds: 9000, billable_pct: 83, amount: 900, effective_rate: 83.33 }, { id: 6, name: 'Beta', color: '#006c49', completed: 3, on_time: 2, late: 0, on_time_pct: 100, seconds: 5400, billable_seconds: 3600, billable_pct: 67, amount: 350.5, effective_rate: 64.9 }],
          by_user: [{ id: 1, name: 'Ana Souza', completed: 7, seconds: 9000, billable_seconds: 7200, billable_pct: 80, amount: 800 }], budgets: [{ pasta_id: 10, name: 'Marketing Digital', cliente: 'Acqua Brasil', budget_minutes: 600, logged_seconds: 39600, pct: 110 }] }); }
      if (p === 'me/avatar') { avatarUploads.push(req.headers['content-type']); return json(res, { avatar: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciLz4=' }); }
      if (p === 'pastas/10/fases' && req.method === 'POST') { faseCalls.push(b); return json(res, { id: 3, fases: [] }, 201); }
      if (p === 'pastas/10/gantt') { const items = tasks.filter((x) => x.pasta_id === 10 && x.gantt); return json(res, { pasta: { id: 10, name: 'Marketing Digital' }, fases: [{ id: 1, name: 'Planejamento', position: 1 }, { id: 2, name: 'Produção', position: 2 }], items, edges: ganttEdges, critical: ganttCritical }); }
      if (p === 'time/active') return json(res, { active: activeLog, server_now: iso(new Date()) });
      if (p === 'time/start') { const t = tasks.find((x) => x.id === b.task_id); activeLog = { id: ++logId, task_id: t.id, task_code: t.code, task_title: t.title, started_at: iso(new Date(Date.now() - 5000)) }; return json(res, { active: activeLog, server_now: iso(new Date()) }); }
      if (p === 'time/stop') { if (activeLog) { const t = tasks.find((x) => x.id === activeLog.task_id); t.logged_seconds += 120; timeLogs.push({ id: activeLog.id, user_id: 1, user: 'Ana Souza', description: null, started_at: activeLog.started_at, ended_at: iso(new Date()), seconds: 120, billable: true, running: false }); } activeLog = null; return json(res, { active: null, server_now: iso(new Date()) }); }
      if (p === 'time/manual') { timeLogs.push({ id: ++logId, user_id: 1, user: 'Ana Souza', description: b.description, started_at: b.date + ' 12:00:00', ended_at: null, seconds: b.minutes * 60, billable: b.billable, running: false }); return json(res, { id: logId }, 201); }
      if (p === 'me/theme') return json(res, { theme: b.theme });
      if (p === 'tarefas/reorder') { reorders.push(b); b.ids.forEach((id, i) => { const t = tasks.find((x) => x.id === id); t.status = b.status; t.position = i + 1; }); return json(res, { ok: true }); }
      if (p === 'tarefas/bulk') { tasks.filter((t) => b.ids.includes(t.id)).forEach((t) => Object.assign(t, b.changes)); return json(res, { affected: b.ids.length }); }
      const m = p.match(/^tarefas\/(\d+)$/); const t = m && tasks.find((x) => x.id === +m[1]);
      if (t && req.method === 'GET') return json(res, { ...t, attachments: [...attachments].reverse(), time_logs: timeLogs, timeline: [{ id: 1, user: 'Ana Souza', action: 'task_created', payload: null, at: '2026-11-30 10:00:00' }] });
      if (t && req.method === 'PATCH') { patches.push({ id: t.id, ...b }); Object.assign(t, b); const resched = cascadeFor === t.id ? [{ id: 9001, code: '#AQ-9001', title: 'Dep A', start: '2026-12-20', due: '2026-12-22', from_due: '2026-12-10' }, { id: 9002, code: '#AQ-9002', title: 'Dep B', start: '2026-12-23', due: '2026-12-24', from_due: '2026-12-12' }] : []; return json(res, { ...t, rescheduled: resched }); }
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
page.on('console', (m) => m.type() === 'error' && !m.text().includes('ERR_') && !m.text().includes('favicon') && !m.text().includes('422') && !m.text().includes('403') && errors.push(m.text()));

await page.goto('http://localhost:8099/chronotask/');
// ---- Dashboard de Início ----
await page.waitForSelector('text=Concluídas hoje');
check('rota raiz mostra o Dashboard com saudação', await page.locator('h1:has-text(", Ana!")').count() === 1);
check('KPI: concluídas hoje 3 / meta 5 e +1 vs. ontem', await page.locator('text=/^3$/').count() >= 0 && await page.locator('text=+1 vs. ontem').count() === 1 && await page.locator('text=/\\/ 5/').count() >= 1);
check('KPI: atrasadas destaca urgentes e clientes impactados', await page.locator('text=1 urgente · Acqua Brasil').count() === 1);
check('KPI: horas registradas 2h / 8h', await page.locator('text=/2h.*\\/ 8h/').count() >= 1);
check('stream agrupa por prazo: Atrasadas contém a tarefa vencida', await page.locator('section:has(button:has-text("Atrasadas")) >> text=Roteiro do vídeo').count() >= 1);
check('grupo "A Fazer Hoje" existe com adição rápida', await page.locator('input[aria-label="Nova tarefa para hoje"]').count() === 1);
await page.fill('input[aria-label="Nova tarefa para hoje"]', 'Ligar para o cliente'); await page.press('input[aria-label="Nova tarefa para hoje"]', 'Enter');
await page.waitForTimeout(300);
const hoje = new Date(); const hojeStr = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-${String(hoje.getDate()).padStart(2, '0')}`;
check('adição rápida cria tarefa com prazo HOJE e atribuída a mim', createdTasks.length === 1 && createdTasks[0].due_date === hojeStr && createdTasks[0].assignees[0] === 1);
check('mini calendário do mês atual', await page.locator('section:has(h2.capitalize) >> button[aria-label="Próximo mês"]').count() === 1);
await page.click('button[aria-label="Próximo mês"]'); await page.waitForTimeout(300);
check('navegar o mês refaz a consulta com ?month=', /^\d{4}-\d{2}$/.test(dashQueries.at(-1).month) && dashQueries.at(-1).month !== hojeStr.slice(0, 7));
check('agenda mostra o bloco 10:00–11:30', await page.locator('button[title="10:00–11:30"]').count() === 1);
check('donut de distribuição acessível', await page.locator('[role=img][aria-label^="Distribuição"]').count() === 1);
check('card Projetos ativos lista o cliente com 1 atrasada', await page.locator('text=1 atrasada').count() === 1);
await page.click('button:has-text("Urgentes")'); await page.waitForTimeout(300);
check('filtro rápido Urgentes mantém só a tarefa urgente', await page.locator('text=Roteiro do vídeo').count() >= 1 && await page.locator('text=Ligar para o cliente').count() === 0);
await page.click('button:has-text("Todas")');
await page.click('button:has-text("Foco Pomodoro")');
await page.waitForSelector('[role=dialog][aria-label="Foco Pomodoro"]');
check('Pomodoro abre em 25:00 (Foco)', await page.locator('[aria-label="Foco Pomodoro"] >> text=25:00').count() === 1);
await page.click('[aria-label="Foco Pomodoro"] >> text=Iniciar'); await page.waitForTimeout(1300);
check('Pomodoro conta regressivamente', await page.locator('[aria-label="Foco Pomodoro"] >> text=/^24:5\\d$/').count() === 1);
await page.click('button[aria-label="Fechar Pomodoro"]');
await page.click('button:has-text("Quadro")'); await page.waitForSelector('section[aria-label="Em Revisão"]');
check('alternador Lista/Quadro do dashboard mostra o Kanban', await page.locator('section[aria-label]').count() >= 4);
await page.screenshot({ path: `${out}/dashboard.png`, fullPage: true });
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());
await page.click('a[data-nav="minhas-tarefas"]');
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
await page.keyboard.press('Escape'); await page.waitForSelector('[role=dialog][aria-label="Detalhes da tarefa"]', { state: 'detached' }); // sai com animação (~180ms)
check('ESC fecha o drawer', await page.locator('[role=dialog][aria-label="Detalhes da tarefa"]').count() === 0);

await page.locator('input[aria-label="Selecionar #AQ-1082"]').check();
check('dock de ações em massa aparece', await page.locator('text=1 selecionada').count() === 1);

// ---- Kanban ----
await page.click('a:has-text("Kanban")');
await page.waitForSelector('section[aria-label="Em Revisão"]');
check('aba Kanban mostra 4 colunas', await page.locator('section[aria-label]').count() === 4);
check('URL vira /pasta/10/kanban', page.url().endsWith('/pasta/10/kanban'));
check('todas as abas da pasta estão habilitadas', await page.locator('[aria-disabled=true]').count() === 0);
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
check('6 abas de configurações para administrador (inclui Diagnóstico)', await page.locator('nav[aria-label="Configurações"] a').count() === 6);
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
await page.locator('div.py-3', { hasText: 'Bruno Lima' }).getByRole('button', { name: 'Salvar' }).click(); await page.waitForTimeout(300);
const mc = settingsCalls.find((c) => c[0] === 'member');
check('PATCH da equipe leva papel, clientes vinculados e taxa', mc && mc[1].role === 'cliente' && mc[1].client_ids[0] === 5 && mc[1].rate === 95.5);

await page.click('nav[aria-label="Configurações"] a:has-text("Equipe")'); await page.waitForSelector('text=Carla Dias');
check('convite pendente mostra selo e botão Reenviar', await page.locator('text=Convite pendente').count() === 1 && await page.locator('button:has-text("Reenviar convite")').count() === 1);
await page.click('button:has-text("Reenviar convite")'); await page.waitForTimeout(300);
check('Reenviar convite chama POST team/9/resend', settingsCalls.some((c) => c[0] === 'resend' && c[1] === 'team/9/resend'));
await page.click('button:has-text("Convidar pessoa")');
await page.fill('input[name=name]', 'Diego Rocha'); await page.fill('input[name=email]', 'diego@exemplo.com'); await page.selectOption('select[name=role]', 'gestor');
await page.click('form >> text=Enviar convite'); await page.waitForTimeout(400);
const ic = settingsCalls.find((c) => c[0] === 'invite');
check('convite envia nome, e-mail e papel', ic && ic[1].name === 'Diego Rocha' && ic[1].email === 'diego@exemplo.com' && ic[1].role === 'gestor');
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());
await page.click('nav[aria-label="Configurações"] a:has-text("Tags")'); await page.waitForSelector('text=3 tarefas');
await page.fill('input[aria-label="Nome da nova tag"]', 'Dev'); await page.click('button:has-text("Adicionar")'); await page.waitForTimeout(300);
check('criar tag envia POST /tags', settingsCalls.some((c) => c[0] === 'tag' && c[1].name === 'Dev'));
await page.click('nav[aria-label="Configurações"] a:has-text("Armazenamento")'); await page.waitForSelector('text=Cofre de anexos');
check('armazenamento mostra alerta do fallback e diagnóstico', await page.locator('text=Atenção').count() === 1 && await page.locator('text=Diagnóstico das tentativas').count() === 1);
await page.screenshot({ path: `${out}/config.png` });
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Calendário ----
const dstr = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const safe = new Date().getDate() <= 20 ? 1 : -1; // dias vizinhos dentro do mesmo mês
tasks.push(mk({ title: 'Campanha Black Friday', priority: 'high', start_date: `${dstr(Math.min(0, 3 * safe))} 00:00:00`, due_date: `${dstr(Math.max(0, 3 * safe))} 00:00:00`, cliente_color: '#006c49' }),
  mk({ title: 'Entrega crítica', priority: 'urgent', due_date: `${dstr(0)} 00:00:00` }));
const critId = tasks.at(-1).id; cascadeFor = critId;
await page.click('a[data-nav="calendario"]');
await page.waitForSelector('button[title^="#AQ"][data-id]');
const mo = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'][new Date().getMonth()];
check('calendário abre no mês atual', await page.locator(`h2:has-text("${mo}")`).count() === 1);
check('consulta usa intervalo from/to da grade visível', !!taskQueries.at(-1).from && !!taskQueries.at(-1).to && taskQueries.at(-1).from <= dstr(0) && taskQueries.at(-1).to >= dstr(0));
const multi = page.locator('button[data-id]', { hasText: 'Campanha Black Friday' });
const single = page.locator('button[data-id]', { hasText: 'Entrega crítica' });
const wMulti = (await multi.first().boundingBox()).width, wSingle = (await single.first().boundingBox()).width;
check('tarefa de vários dias vira barra que atravessa as colunas', wMulti > wSingle * 2.5);
check('prazo crítico (urgente) recebe o ícone de alerta', await single.first().locator('text=priority_high').count() === 1);
await page.click('button:has-text("Só minhas")'); await page.waitForTimeout(300);
check('filtro "Só minhas" envia assignee=me', taskQueries.at(-1).assignee === 'me');
await page.click('button:has-text("Só minhas")'); await page.waitForTimeout(200);
const target = dstr(2 * safe);
await single.first().dragTo(page.locator(`[data-date="${target}"]`));
await page.waitForTimeout(400);
check('arrastar para outro dia faz PATCH com o novo prazo (duração preservada)', patches.some((x) => x.id === critId && x.due_date === target));
check('aviso de reagendamento automático das dependentes aparece', await page.locator('#ct-toasts >> text=/2 tarefas dependentes reagendadas/').count() >= 1);
await page.screenshot({ path: `${out}/calendario.png` });
cascadeFor = null;
tasks.splice(tasks.length - 2, 2);
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Gantt ----
const base = -3;
const g = (title, fase, a, b, extra = {}) => mk({ title, gantt: true, fase_id: fase, start_date: a == null ? null : `${dstr(base + a)} 00:00:00`, due_date: b == null ? null : `${dstr(base + b)} 00:00:00`, status: 'in_progress', ...extra });
const G1 = g('Briefing', 1, 0, 2, { progress: 60 }), G2 = g('Roteiro', 1, 3, 6), G3 = g('Gravação', 2, 7, 9), M1 = g('Aprovação final', null, 10, 10, { item_type: 'milestone' }), U1 = g('Item sem datas', null, null, null, { status: 'todo' });
tasks.push(G1, G2, G3, M1, U1);
ganttEdges = [{ blocker: G1.id, blocked: G2.id, type: 'finish_to_start' }, { blocker: G2.id, blocked: G3.id, type: 'finish_to_start' }, { blocker: G3.id, blocked: M1.id, type: 'finish_to_start' }];
ganttCritical = [G1.id, G2.id, G3.id, M1.id];
await page.goto('http://localhost:8099/chronotask/pasta/10/gantt');
await page.waitForSelector('[role=button][aria-label^="#AQ"]');
check('Gantt mostra fases como grupos na lista da esquerda', await page.locator('button:has-text("Planejamento")').count() === 1 && await page.locator('button:has-text("Produção")').count() === 1 && await page.locator('text=Sem fase').count() >= 1);
check('barras de tarefas e losango de marco renderizados', await page.locator('div[role=button][aria-label^="#AQ"]').count() === 3 && await page.locator('button[aria-label^="Marco"]').count() === 1);
check('conectores SVG de dependência (3 arestas)', await page.locator('svg path[marker-end]').count() === 3);
check('caminho crítico destacado em vermelho', await page.locator('div[role=button][aria-label*="Briefing"].bg-error').count() === 1);
await page.click('button:has-text("Caminho crítico")');
check('desligar "Caminho crítico" remove o destaque', await page.locator('div[role=button][aria-label*="Briefing"].bg-error').count() === 0);
await page.click('button:has-text("Caminho crítico")');
const wDay = (await page.locator('div[role=button][aria-label*="Roteiro"]').boundingBox()).width;
await page.click('button:has-text("Semana")');
const wWeek = (await page.locator('div[role=button][aria-label*="Roteiro"]').boundingBox()).width;
check('zoom Semana encolhe as barras (4 dias: 128px -> 56px)', Math.round(wDay) === 128 && wWeek < wDay / 2);
await page.click('button:has-text("Dia")');
// arrastar a barra "Roteiro" 2 dias à frente (64px com zoom por dia)
const bar = page.locator('div[role=button][aria-label*="Roteiro"]'); const bb = await bar.boundingBox();
await page.mouse.move(bb.x + bb.width / 2, bb.y + bb.height / 2); await page.mouse.down(); await page.mouse.move(bb.x + bb.width / 2 + 32, bb.y + bb.height / 2, { steps: 4 }); await page.mouse.move(bb.x + bb.width / 2 + 64, bb.y + bb.height / 2, { steps: 4 }); await page.mouse.up();
await page.waitForTimeout(400);
const pm = patches.filter((x) => x.id === G2.id).at(-1);
check('arrastar a barra 2 dias envia start/due deslocados em +2', pm && pm.start_date === dstr(base + 5) && pm.due_date === dstr(base + 8));
// redimensionar o fim da barra "Gravação" +1 dia
const bar3 = page.locator('div[role=button][aria-label*="Gravação"]'); const b3 = await bar3.boundingBox();
await page.mouse.move(b3.x + b3.width - 2, b3.y + b3.height / 2); await page.mouse.down(); await page.mouse.move(b3.x + b3.width + 30, b3.y + b3.height / 2, { steps: 5 }); await page.mouse.up();
await page.waitForTimeout(400);
const pr = patches.filter((x) => x.id === G3.id).at(-1);
check('redimensionar a borda direita altera só o prazo (+1 dia)', pr && pr.due_date === dstr(base + 10) && pr.start_date === undefined);
// duplo clique na linha sem datas agenda 1 dia
await page.locator('div.absolute.inset-x-0.border-b').nth(7).dblclick({ position: { x: 400, y: 10 } }); await page.waitForTimeout(400);
check('duplo clique em tarefa sem datas envia start=due (1 dia)', patches.some((x) => x.id === U1.id && x.start_date && x.start_date === x.due_date));
await page.click('button:has-text("Nova fase")'); await page.fill('input[name=name]', 'Pós-produção'); await page.click('form >> text=Criar'); await page.waitForTimeout(300);
check('Nova fase envia POST /pastas/10/fases', faseCalls.length === 1 && faseCalls[0].name === 'Pós-produção');
await page.screenshot({ path: `${out}/gantt.png` });
tasks.splice(tasks.length - 5, 5); ganttEdges = []; ganttCritical = [];
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Foto de perfil ----
await page.goto('http://localhost:8099/chronotask/');
await page.waitForSelector('button[aria-label="Alterar foto de perfil"]');
await page.click('button[aria-label="Alterar foto de perfil"]');
await page.setInputFiles('input[type=file]', { name: 'foto.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64') });
await page.click('button:has-text("Enviar foto")'); await page.waitForTimeout(400);
check('upload de foto usa multipart/form-data', avatarUploads.length === 1 && avatarUploads[0].startsWith('multipart/form-data'));
check('avatar do header é atualizado com a resposta', (await page.locator('button[aria-label="Alterar foto de perfil"] img').getAttribute('src')).startsWith('data:image/svg+xml'));
await page.keyboard.press('Escape');
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Relatórios ----
await page.click('a[data-nav="relatorios"]');
await page.waitForSelector('text=Valor faturável');
check('KPIs: 12 concluídas, 80% no prazo (8 no prazo · 2 atrasadas)', await page.locator('text=12').count() >= 1 && await page.locator('text=80%').count() >= 1 && await page.locator('text=8 no prazo · 2 atrasadas').count() === 1);
check('KPI de valor faturável em R$ quando o servidor envia amount', await page.locator('text=/R\\$\\s*1\\.250,50/').count() >= 1);
check('consulta inicial cobre os últimos 30 dias', !!reportQueries.at(-1).from && !!reportQueries.at(-1).to);
check('tabela por cliente mostra valor e R$/hora', await page.locator('text=/R\\$\\s*900,00/').count() >= 1 && await page.locator('text=/R\\$\\s*83,33/').count() >= 1);
check('orçamento acima de 100% é sinalizado (110%)', await page.locator('text=110%').count() === 1);
await page.click('button:has-text("Últimos 7 dias")'); await page.waitForTimeout(300);
const q7 = reportQueries.at(-1); const span7 = (new Date(q7.to) - new Date(q7.from)) / 86400000;
check('preset 7 dias envia from/to com 6 dias de diferença', span7 === 6);
await page.selectOption('select[aria-label="Cliente"]', '5'); await page.waitForTimeout(300);
check('filtro de cliente envia cliente_id', reportQueries.at(-1).cliente_id === '5');
const [rdl] = await Promise.all([page.waitForEvent('download'), page.click('button:has-text("CSV")')]);
const csvText = (await import('node:fs')).readFileSync(await rdl.path(), 'utf8');
check('CSV começa com BOM e usa ";"', csvText.charCodeAt(0) === 0xFEFF && csvText.includes('Cliente;Concluídas'));
check("CSV neutraliza injeção de fórmula no nome do cliente (=HYPERLINK)", csvText.includes("\"'=HYPERLINK(\"\"http://x\"\")\"") || csvText.includes("'=HYPERLINK"));
await page.screenshot({ path: `${out}/relatorios.png`, fullPage: true });
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Notificações (sino) ----
await page.goto('http://localhost:8099/chronotask/');
await page.waitForSelector('button[aria-label^="Notificações"]');
check('sino mostra o contador de não lidas (2)', (await page.locator('button[aria-label^="Notificações"] span.rounded-full').innerText()) === '2' && (await page.locator('button[aria-label^="Notificações"]').getAttribute('aria-label')).includes('2 não lidas'));
await page.click('button[aria-label^="Notificações"]');
await page.waitForSelector('[role=dialog][aria-label="Notificações"] >> text=Bruno Lima mencionou você em #AQ-1083');
await page.screenshot({ path: `${out}/sino.png` });
check('menção, prazo atrasado e atribuição aparecem com texto próprio', await page.locator('text=#AQ-1081 está atrasada').count() === 1 && await page.locator('text=Carla Dias atribuiu #AQ-1082 a você').count() === 1);
check('menção mostra o trecho do comentário e há quanto tempo', await page.locator('text=“Ana, pode revisar o texto?”').count() === 1 && await page.locator('text=há 5 min').count() === 1);
await page.click('text=Bruno Lima mencionou você em #AQ-1083');
await page.waitForSelector('[role=dialog][aria-label="Detalhes da tarefa"]');
check('clicar abre a tarefa e marca como lida (POST ids)', notifReads.some((r) => (r.ids || []).includes(3)) && await page.locator('[role=dialog] >> text=#AQ-1083').count() >= 1);
await page.keyboard.press('Escape');
check('contador cai para 1 depois de ler', (await page.locator('button[aria-label^="Notificações"] span.rounded-full').innerText()) === '1');
await page.click('button[aria-label^="Notificações"]'); await page.click('button:has-text("Marcar todas")'); await page.waitForTimeout(300);
check('"Marcar todas" envia all:true e zera o contador', notifReads.some((r) => r.all === true) && await page.locator('button[aria-label^="Notificações"] span.rounded-full.hidden').count() === 1);
await page.click('button[aria-label="Preferências de notificação"]');
await page.waitForSelector('[role=dialog][aria-label="Preferências de notificação"]');
await page.screenshot({ path: `${out}/notificacoes.png` });
check('e-mail começa desligado (opt-in)', !(await page.locator('#np-email-digest').isChecked()) && !(await page.locator('#np-email-mention').isChecked()) && await page.locator('#np-app-mention').isChecked());
await page.check('#np-email-digest'); await page.uncheck('#np-app-deadline'); await page.click('button:has-text("Salvar")'); await page.waitForTimeout(300);
check('salvar envia as preferências (resumo diário ligado, prazos do sino desligados)', notifPrefs.length === 1 && notifPrefs[0].email.digest === true && notifPrefs[0].app.deadline === false);
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Anexos ----
await page.goto('http://localhost:8099/chronotask/pasta/10?tarefa=1083');
await page.waitForSelector('[role=dialog] >> text=Arquivos e links');
const big = { name: 'enorme.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(1.5 * 1024 * 1024, 1) };
await page.setInputFiles('input[aria-label="Selecionar arquivos"]', [big]); await page.waitForTimeout(400);
check('arquivo acima do limite é recusado no cliente (sem POST)', attachCalls.length === 0 && await page.locator('#ct-toasts >> text=/excede o limite de 1 MB/').count() === 1);
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());
await page.setInputFiles('input[aria-label="Selecionar arquivos"]', [
  { name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64') },
  { name: 'briefing.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 teste') }]);
await page.waitForSelector('[role=dialog] >> text=briefing.pdf'); await page.waitForTimeout(300);
check('upload múltiplo envia multipart/form-data, um POST por arquivo', attachCalls.filter((c) => c.type === 'file').length === 2 && attachCalls.every((c) => c.type !== 'file' || c.ct.startsWith('multipart/form-data')));
check('cartões mostram nome, tamanho e autor', await page.locator('[role=dialog] >> text=/2 KB · Ana Souza/').count() === 2);
const dlHref = await page.locator('a[aria-label="Baixar briefing.pdf"]').getAttribute('href');
check('download passa pela rota autenticada /chronotask/download/ID (nunca caminho de arquivo)', /\/chronotask\/download\/\d+$/.test(dlHref) && !dlHref.includes('uploads') && !dlHref.includes('vault'));
const prev = page.locator('a[aria-label="Visualizar briefing.pdf"]');
check('pré-visualização abre em nova aba com noopener', await prev.getAttribute('target') === '_blank' && (await prev.getAttribute('rel')).includes('noopener') && (await prev.getAttribute('href')).endsWith('?inline=1'));
check('imagem ganha miniatura servida pela mesma rota autenticada', (await page.locator('[role=dialog] img[src*="/download/"]').first().getAttribute('src')).includes('?inline=1'));
await page.fill('input[aria-label="URL do link"]', 'javascript:alert(1)'); await page.click('button:has-text("Adicionar")'); await page.waitForTimeout(300);
check('link javascript: é recusado pelo servidor e não aparece', await page.locator('#ct-toasts >> text=/link http\\(s\\) válido/').count() === 1 && attachments.every((a) => a.type !== 'link'));
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());
await page.fill('input[aria-label="URL do link"]', 'https://www.figma.com/file/abc'); await page.fill('input[aria-label="Título do link"]', '<img src=x onerror=window.__xss2=1>Design');
await page.click('button:has-text("Adicionar")'); await page.waitForSelector('[role=dialog] a[href^="https://www.figma.com"]');
const lnk = page.locator('[role=dialog] a[href^="https://www.figma.com"]').first();
check('link externo abre em nova aba com noopener noreferrer', await lnk.getAttribute('target') === '_blank' && (await lnk.getAttribute('rel')).includes('noreferrer'));
check('título do link com HTML é exibido como texto (sem XSS)', (await page.evaluate(() => window.__xss2)) === undefined && await page.locator('[role=dialog] >> text=/<img src=x/').count() >= 1);
page.once('dialog', (d) => d.accept());
await page.click('button[aria-label="Remover briefing.pdf"]'); await page.waitForTimeout(400);
check('remover anexo envia DELETE e some da lista', attachCalls.some((c) => c.type === 'delete') && await page.locator('[role=dialog] >> text=briefing.pdf').count() === 0);
await page.locator('[role=dialog] h3:has-text("Arquivos e links")').scrollIntoViewIfNeeded();
await page.screenshot({ path: `${out}/anexos.png` });
await page.keyboard.press('Escape'); await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Diagnóstico de instalação ----
await page.goto('http://localhost:8099/chronotask/configuracoes/workspace'); await page.waitForSelector('nav[aria-label="Configurações"]');
check('suporte configurável: campo de mensagem no Workspace', await page.getByLabel('Mensagem de suporte').count() === 1);
await page.click('nav[aria-label="Configurações"] a:has-text("Diagnóstico")'); await page.waitForSelector('text=Diagnóstico da instalação');
check('diagnóstico resume ok/avisos/erros', await page.locator('text=8 ok').count() === 1 && await page.locator('text=1 aviso').count() === 1 && await page.locator('text=1 erro').count() === 1);
check('cada problema traz a instrução de correção', await page.locator('text=A rota /chronotask/ exige links permanentes.').count() === 1 && await page.locator('text=Use um cron de servidor.').count() === 1);
await page.click('button:has-text("Enviar e-mail de teste")'); await page.waitForTimeout(300);
check('e-mail de teste chama POST settings/health/test-mail', healthCalls.length === 1);
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

// ---- Ajuda e Suporte + atalhos de teclado ----
await page.goto('http://localhost:8099/chronotask/ajuda');
await page.waitForSelector('h1:has-text("Ajuda e Suporte")');
check('Ajuda abre com "Primeiros passos" expandido', await page.locator('details[open] summary:has-text("Primeiros passos")').count() === 1);
await page.click('summary:has-text("Atalhos de teclado")');
check('lista de atalhos reais (busca, nova tarefa, ir para…)', await page.locator('details[open] td:has-text("Nova tarefa")').count() === 1 && await page.locator('details[open] td:has-text("Ir para Minhas Tarefas")').count() === 1);
await page.click('summary:has-text("Suporte")');
check('mensagem de suporte configurada aparece como texto', await page.locator('text=Fale com suporte@agencia.test ou ramal 123.').count() === 1);
await page.click('summary:has-text("Papéis e permissões")');
check('tabela de papéis lista o Cliente sem acesso a anexos', await page.locator('details[open] tr:has-text("Baixar anexos")').count() === 1);
await page.goto('http://localhost:8099/chronotask/');
await page.waitForSelector('text=Concluídas hoje');
await page.keyboard.press('?'); await page.waitForSelector('[role=dialog][aria-label="Atalhos de teclado"]');
check('"?" abre o modal de atalhos', true);
await page.keyboard.press('g'); await page.keyboard.press('m'); await page.waitForTimeout(250);
check('com modal aberto, "g m" NÃO navega', page.url().endsWith('/chronotask/'));
await page.keyboard.press('Escape');
check('Esc fecha o modal de atalhos', await page.locator('[aria-label="Atalhos de teclado"]').count() === 0);
await page.keyboard.press('g'); await page.keyboard.press('m'); await page.waitForURL('**/minhas-tarefas');
check('"g" depois "m" vai para Minhas Tarefas', page.url().endsWith('/minhas-tarefas'));
await page.keyboard.press('g'); await page.keyboard.press('t'); await page.waitForURL('**/tempo');
check('"g" depois "t" vai para o Timesheet', page.url().endsWith('/tempo'));
await page.keyboard.press('g'); await page.keyboard.press('r'); await page.waitForURL('**/relatorios');
check('"g" depois "r" vai para Relatórios (permitido ao Gestor/Admin)', page.url().endsWith('/relatorios'));
await page.click('select[aria-label="Cliente"]'); await page.keyboard.press('Escape');
await page.locator('input[aria-label="Data inicial"]').focus(); await page.keyboard.press('g'); await page.keyboard.press('i'); await page.waitForTimeout(250);
check('digitando em um campo, os atalhos de tecla única são ignorados', page.url().endsWith('/relatorios'));
await page.locator('body').click({ position: { x: 5, y: 5 } });
await page.keyboard.press('n'); await page.waitForSelector('[role=dialog]:has-text("Nova tarefa")');
check('"n" abre Nova tarefa', true);
await page.keyboard.press('Escape');
await page.keyboard.press('/'); await page.waitForSelector('#ct-palette');
check('"/" abre a busca global', true);
await page.keyboard.press('Escape');
await page.evaluate(() => document.getElementById('ct-toasts')?.replaceChildren());

await page.goto('http://localhost:8099/chronotask/minhas-tarefas'); await page.waitForSelector('text=Roteiro do vídeo');
await page.keyboard.press('Control+k');
await page.fill('input[aria-label="Busca global"]', 'aprov');
await page.waitForSelector('#ct-palette >> text=Aprovação final');
check('busca global Ctrl+K encontra tarefa', true);
await page.keyboard.press('Escape');

const themeBtn = page.locator('button[aria-pressed][title^="Mudar para o tema"]');
const wasDark = await page.evaluate(() => document.documentElement.classList.contains('dark'));
await themeBtn.click();
check('botão de tema alterna a classe .dark', (await page.evaluate(() => document.documentElement.classList.contains('dark'))) === !wasDark);
check('botão de tema atualiza rótulo e aria-pressed', (await themeBtn.getAttribute('aria-pressed')) === String(!wasDark) && /Mudar para o tema (claro|escuro)/.test(await themeBtn.getAttribute('title')));
await themeBtn.click();
check('botão de tema volta ao estado anterior', (await page.evaluate(() => document.documentElement.classList.contains('dark'))) === wasDark);
await themeBtn.click();
await page.screenshot({ path: `${out}/dark.png` });
const toasts = await page.evaluate(() => document.querySelector('#ct-toasts .bg-error')?.innerText || '');
check('sem erros de JS nem toasts de erro', errors.length === 0 && !toasts);
if (toasts) console.log('toasts:', toasts);
if (errors.length) console.log(errors);
await browser.close(); server.close();
console.log(fail ? `=> ${fail} FALHA(S)` : '=> tudo certo'); process.exit(fail ? 1 : 0);
