# ChronoTask — Checklist de testes manuais (WordPress real)

Os testes automatizados do repositório (PHP e navegador com API simulada) **não substituem** este roteiro: aqui se valida a integração real com WordPress, MySQL, e-mail e o servidor.
Use **um site de teste/staging** com um administrador e 3 usuários extras (Gestor, Colaborador, Cliente). Marque cada item.

## 0. Instalação
- [ ] Ativar o plugin sem erros/avisos no log do PHP (`WP_DEBUG_LOG`).
- [ ] Existem as 16 tabelas `wp_ct_*`; **Diagnóstico** sem itens em vermelho.
- [ ] `https://site/chronotask/` carrega a aplicação (logado) e redireciona ao login (deslogado) voltando ao app.
- [ ] Desativar e reativar: nada some; agendamentos únicos (sem duplicar).

## 1. Autenticação (anônimo e login)
- [ ] 3 senhas erradas → bloqueio ~10 min; mensagem não revela se o usuário existe.
- [ ] Nova falha logo após o desbloqueio → bloqueio de ~60 min.
- [ ] Login certo zera o contador.
- [ ] (Se usa Cloudflare/proxy) bloquear um IP **não** bloqueia os demais usuários (constante configurada).

## 2. Núcleo: clientes, pastas, tarefas
- [ ] Criar cliente (sigla) e pasta; criar tarefas → códigos sequenciais `#SIGLA-1`, `-2`…
- [ ] Editar no drawer com **auto-save** (título, prioridade, prazos, responsáveis, tags, timebox, fase).
- [ ] Checklist atualiza o progresso %; mover o status por Kanban (arrastar) e por Lista.
- [ ] Ações em massa (status, prioridade, responsável, prazo, excluir).
- [ ] Comentário com `@login` de um colega.

## 3. Dependências e reagendamento
- [ ] A bloqueia B: B começa depois do fim de A.
- [ ] Adiar o término de A → B/C (dependentes) são empurradas mantendo a duração; aparece o aviso; histórico mostra "reagendada em cascata".
- [ ] Adiantar A **não** puxa as dependentes. Tarefas concluídas não se movem.
- [ ] Gantt: arrastar/redimensionar barras, fases, marco, caminho crítico, conectores.
- [ ] Calendário: barras multi-dia, arrastar para outro dia.

## 4. Tempo
- [ ] Iniciar cronômetro: pill no header contando; iniciar outro encerra o anterior.
- [ ] Parar: sessão aparece no drawer; total e Timesheet batem.
- [ ] Registro manual e ajuste de célula na grade (1:30, 1,5, 45m); dias futuros bloqueados.
- [ ] Fuso: sessão às 23:30 locais cai no dia **local** correto no Timesheet.
- [ ] Exportar CSV abre no Excel (acentos e `;`); PDF via impressão.

## 5. Anexos (crítico)
- [ ] Enviar PNG, PDF e um arquivo acima do limite (deve recusar com mensagem).
- [ ] No servidor, o arquivo está **fora** de `public_html` com nome aleatório (sem extensão).
- [ ] Tentar abrir a URL direta do vault/fallback → **403/404**.
- [ ] Baixar/visualizar como equipe: funciona; **como Cliente**: não vê a lista e `.../chronotask/download/ID` → **403**.
- [ ] Deslogado: `.../chronotask/download/ID` → login/403, nunca o arquivo.
- [ ] Link `javascript:` é recusado; link https abre em nova aba.
- [ ] Excluir anexo e excluir tarefa: arquivos somem do vault.

## 6. Papéis e privacidade
- [ ] **Cliente**: vê só tarefas "Visível ao cliente" dos clientes vinculados; sem horas, taxas, equipe, comentários, histórico, anexos, relatórios.
- [ ] **Colaborador**: não vê Relatórios/Configurações; não vê horas de outros.
- [ ] **Gestor**: convida Colaborador/Cliente; **não** consegue criar/alterar Gestor nem Admin; não vê Armazenamento/Diagnóstico.
- [ ] Valores em R$ aparecem só para quem tem permissão (Admin/Gestor).
- [ ] Gestor convidando um e-mail já existente no site recebe mensagem neutra.

## 7. E-mail e notificações
- [ ] Diagnóstico → **E-mail de teste** chega (caixa de entrada, não spam).
- [ ] Convite: o e-mail chega; o link define a senha; o selo "Convite pendente" some após o primeiro login; reenviar funciona.
- [ ] Sino: menção, atribuição e prazo (atrasada/hoje/amanhã) aparecem; marcar lida/todas.
- [ ] Preferências: e-mail desligado por padrão; ligar menção e testar; resumo diário às 07h (ou rodar o cron manualmente).

## 8. Cron
- [ ] `wp cron event list` (ou plugin WP Crontrol) mostra `chronotask_hourly_scan`, `chronotask_daily_digest`, `chronotask_daily_cleanup`.
- [ ] Executar `chronotask_hourly_scan` manualmente gera avisos de prazo sem duplicar ao repetir.

## 9. Relatórios
- [ ] Os totais batem com o Timesheet e as tarefas concluídas do período.
- [ ] "Entregas no prazo": tarefa concluída depois do prazo conta como atrasada.
- [ ] Orçamento de horas de uma pasta passando de 100% fica vermelho.

## 10. Desempenho e navegadores
- [ ] Lista com ~500 tarefas, Gantt com ~100 tarefas: fluido.
- [ ] Chrome, Firefox, Safari e um celular (menu lateral, drawer, Kanban).
- [ ] Modo escuro; teclado: `?`, `g m`, `n`, `/`, Ctrl/⌘+K, Alt+←/→ no Kanban.

## 11. Desinstalação
- [ ] Sem marcar as opções: desinstalar **não** remove dados.
- [ ] Marcando: remove tabelas, opções, metadados; o vault só perde o que é do ChronoTask.
