import { h, icon } from '../core/dom.js';
import { state } from '../core/store.js';

const MAC = /Mac|iPhone|iPad/.test(navigator.platform);
const MOD = MAC ? '⌘' : 'Ctrl';

/** Atalhos reais (implementados em app.js). `if` filtra por permissão. */
export const SHORTCUTS = [
  { keys: [MOD, 'K'], label: 'Busca global (tarefas, códigos #AQ-1082)' },
  { keys: ['/'], label: 'Abrir a busca global' },
  { keys: ['N'], label: 'Nova tarefa', if: () => state.config.user.caps.manage },
  { keys: ['G', 'I'], label: 'Ir para Início', then: true, if: () => !state.config.user.caps.client },
  { keys: ['G', 'M'], label: 'Ir para Minhas Tarefas', then: true, if: () => !state.config.user.caps.client },
  { keys: ['G', 'T'], label: 'Ir para Rastreamento de Tempo', then: true, if: () => !state.config.user.caps.client },
  { keys: ['G', 'C'], label: 'Ir para o Calendário', then: true, if: () => !state.config.user.caps.client },
  { keys: ['G', 'R'], label: 'Ir para Relatórios', then: true, if: () => state.config.user.caps.viewAll },
  { keys: ['?'], label: 'Mostrar esta lista de atalhos' },
  { keys: ['Esc'], label: 'Fechar painel, janela ou busca' },
  { keys: ['Alt', '←/→'], label: 'No Kanban: mover o cartão focado para a coluna vizinha', if: () => state.config.user.caps.manage },
  { keys: ['Enter'], label: 'Abrir a tarefa focada (lista, cartão, barra do Gantt)' },
];

const kbd = (k) => h('kbd', { class: 'rounded-md border border-outline-variant bg-surface-container-low px-1.5 py-0.5 font-body text-xs font-semibold shadow-sm' }, k);

export function shortcutsTable() {
  return h('table', { class: 'w-full text-sm' }, h('tbody', {}, SHORTCUTS.filter((s) => !s.if || s.if()).map((s) => h('tr', { class: 'border-b border-outline-variant/30 last:border-0' },
    h('td', { class: 'w-44 py-2 pr-4' }, h('span', { class: 'inline-flex items-center gap-1' }, s.keys.flatMap((k, i) => [i > 0 && h('span', { class: 'text-xs text-on-surface-variant' }, s.then ? 'depois' : '+'), kbd(k)]))),
    h('td', { class: 'py-2' }, s.label)))));
}

export function openShortcutsModal() {
  if (document.getElementById('ct-shortcuts')) return;
  const overlay = h('div', { id: 'ct-shortcuts', class: 'fixed inset-0 z-[70] flex items-center justify-center bg-black/40 p-4', onclick: (e) => e.target === overlay && close() },
    h('div', { class: 'max-h-[85vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-surface-container-lowest p-6 shadow-2xl', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Atalhos de teclado' },
      h('div', { class: 'mb-3 flex items-center justify-between' }, h('h2', { class: 'font-headline text-lg font-bold' }, 'Atalhos de teclado'), h('button', { class: 'ct-btn-ghost !p-1.5', 'aria-label': 'Fechar', onclick: () => close() }, icon('close'))),
      shortcutsTable()));
  const onKey = (e) => e.key === 'Escape' && close();
  function close() { overlay.remove(); document.removeEventListener('keydown', onKey); }
  document.addEventListener('keydown', onKey); document.body.append(overlay);
}

const section = (id, title, ic, ...body) => h('details', { class: 'group rounded-2xl bg-surface-container-lowest shadow-sm', open: id === 'comecar' },
  h('summary', { class: 'flex cursor-pointer list-none items-center gap-3 px-5 py-4 font-headline text-base font-bold' }, icon(ic, 'text-primary'), title, icon('expand_more', 'ml-auto transition group-open:rotate-180')),
  h('div', { class: 'space-y-3 px-5 pb-5 text-sm leading-relaxed' }, ...body));
const ul = (items) => h('ul', { class: 'list-disc space-y-1.5 pl-5' }, items.map((i) => h('li', {}, i)));
const b = (t) => h('strong', {}, t);

const ROLE_ROWS = [
  ['Ver tarefas e comentar', true, true, true, 'só visíveis'],
  ['Criar/editar tarefas, anexar arquivos', true, true, true, false],
  ['Registrar horas (cronômetro, manual)', true, true, true, false],
  ['Ver horas e relatórios de todos', true, true, false, false],
  ['Ver valores em R$ (taxas)', true, true, false, false],
  ['Gerir clientes, pastas, tags e metas', true, true, false, false],
  ['Convidar e gerir Colaboradores e Clientes', true, true, false, false],
  ['Gerir Gestores, armazenamento e diagnóstico', true, false, false, false],
  ['Baixar anexos', true, true, true, false],
];
const cell = (v) => (v === true ? icon('check', 'text-secondary') : v === false ? h('span', { class: 'text-on-surface-variant/50' }, '—') : h('span', { class: 'text-xs text-on-surface-variant' }, v));

export function mountHelp(root) {
  const caps = state.config.user.caps;
  const support = state.config.supportText;
  root.append(
    h('div', { class: 'space-y-3' },
      section('comecar', 'Primeiros passos', 'rocket_launch',
        h('ol', { class: 'list-decimal space-y-1.5 pl-5' }, [
          caps.workspace && h('li', {}, b('Crie um cliente e uma pasta'), ' pelo botão ', b('+'), ' da barra lateral (Clientes). Cada cliente tem uma sigla que forma os códigos das tarefas (ex.: ', b('#AQ-1082'), ').'),
          caps.manage && h('li', {}, b('Crie tarefas'), ' em ', b('Nova Tarefa'), ' (atalho ', kbd('N'), '). Clique numa tarefa para abrir os detalhes: tudo salva sozinho.'),
          !caps.client && h('li', {}, b('Registre o tempo'), ' com o cronômetro (▶ na lista, “Gravar” no Kanban ou no detalhe) ou manualmente. Só um cronômetro roda por vez.'),
          caps.team && h('li', {}, b('Convide a equipe'), ' em Configurações → Equipe. A pessoa recebe um e-mail para definir a própria senha.'),
          h('li', {}, 'Use ', b('Lista'), ', ', b('Kanban'), ', ', b('Calendário'), ', ', b('Linha do Tempo'), ' e ', b('Horas'), ' no topo de cada pasta: são o mesmo conjunto de tarefas em visões diferentes.')])),
      section('atalhos', 'Atalhos de teclado', 'keyboard', shortcutsTable(), h('p', { class: 'text-xs text-on-surface-variant' }, 'Os atalhos de uma tecla não funcionam enquanto você digita em um campo ou com uma janela aberta.')),
      !caps.client && section('tarefas', 'Tarefas, tempo e planejamento', 'task_alt', ul([
        [b('Detalhes da tarefa: '), 'status, prioridade, responsáveis, prazos, estimativa, checklist (atualiza o progresso), dependências, descrição, arquivos e links, comentários com ', b('@login'), ' e histórico.'],
        [b('Dependências: '), '“Bloqueada por” e “Bloqueia”. Se você mudar as datas de uma tarefa, as dependentes são ', b('reagendadas automaticamente'), ' para frente, mantendo a duração. Nunca puxamos para trás, e tarefas concluídas não são movidas. Você é avisado de quantas mudaram.'],
        [b('Gantt: '), 'arraste a barra para mover e as bordas para redimensionar; duplo clique numa tarefa sem datas a agenda. O ', b('caminho crítico'), ' mostra as tarefas encadeadas sem folga.'],
        [b('Timesheet: '), 'edite as células da grade semanal (1:30, 1,5, 2h30 ou 45m). Horas ficam gravadas no seu fuso e as metas vêm das Configurações.'],
        [b('Notificações: '), 'o sino avisa menções, atribuições e prazos críticos. Em ', b('Preferências'), ' você liga o e-mail (opcional) e o resumo diário.']])),
      section('papeis', 'Papéis e permissões', 'badge',
        h('div', { class: 'overflow-x-auto' }, h('table', { class: 'w-full min-w-[520px] text-sm' },
          h('thead', {}, h('tr', { class: 'text-xs uppercase tracking-wide text-on-surface-variant' }, ['O que a pessoa pode', 'Admin', 'Gestor', 'Colaborador', 'Cliente'].map((t, i) => h('th', { class: `py-2 ${i ? 'text-center' : 'text-left'}` }, t)))),
          h('tbody', {}, ROLE_ROWS.map(([label, ...vals]) => h('tr', { class: 'border-t border-outline-variant/30' }, h('td', { class: 'py-2 pr-3' }, label), vals.map((v) => h('td', { class: 'py-2 text-center' }, cell(v)))))))),
        h('p', { class: 'text-xs text-on-surface-variant' }, 'O Cliente nunca vê tarefas internas, comentários, histórico, horas, taxas, equipe nem anexos — só o que for marcado como “Visível ao cliente”, dos clientes vinculados a ele.')),
      section('privacidade', 'Privacidade e segurança', 'shield', ul([
        'Arquivos anexados ficam fora do alcance público do site e só são baixados por usuários autenticados da equipe; o nome gravado em disco é aleatório.',
        'Valores em R$ só aparecem para quem tem permissão de ver taxas; para os demais eles nem saem do servidor.',
        'O sistema não usa serviços externos: fontes, ícones e avatares são locais (nenhum dado de usuário vai para terceiros).',
        'Após 3 tentativas de login erradas o acesso é bloqueado por 10 minutos; reincidindo logo depois, por 60 minutos.',
        'Cada alteração importante em uma tarefa fica registrada no histórico, que não pode ser editado.'])),
      section('faq', 'Perguntas frequentes', 'help', ul([
        [b('Meu cronômetro parou sozinho. '), 'Uma sessão conta no máximo 12 horas; sessões esquecidas abertas por mais de 24 h são encerradas automaticamente.'],
        [b('Por que não consigo editar algo? '), 'Seu papel pode não permitir (veja a tabela acima). Peça a um gestor ou administrador.'],
        [b('Não recebi o e-mail de convite. '), 'Verifique o spam e peça para reenviar em Configurações → Equipe (“Reenviar convite”). Se o site não envia e-mails, o administrador deve configurar um plugin de SMTP.'],
        [b('As notificações por e-mail estão ligadas por padrão? '), 'Não. Cada pessoa liga o que quiser em Notificações → Preferências.']])),
      section('suporte', 'Suporte', 'support_agent', support ? h('p', { class: 'whitespace-pre-line' }, support) : h('p', { class: 'text-on-surface-variant' }, 'Fale com o administrador do seu workspace. Ele pode configurar aqui o contato oficial de suporte (Configurações → Workspace).'),
        h('p', { class: 'text-xs text-on-surface-variant' }, `ChronoTask versão ${state.config.version}`))));
  return { destroy() {} };
}
