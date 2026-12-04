# Briefing — Landing Page do ChronoTask (Elementor + Claude Code)

> Documento para o Claude Code usar junto com a skill `/elementor` e construir a LP no Elementor.
> Tudo aqui vem do que o produto **realmente faz hoje** (versão 1.0.0-rc.1). Onde não há informação, está marcado como **[PREENCHER]**. Não invente números, depoimentos, preços ou logos de clientes.

---

## 0. Como usar este documento (instruções para o Claude Code)

1. Leia este arquivo inteiro antes de montar qualquer coisa.
2. Use a skill `/elementor` para criar a página. Se a skill pedir um formato (JSON de template, widgets, seções), siga o formato dela e use este briefing como **conteúdo, estrutura e design tokens**.
3. Monte a página na ordem da seção 5, com os textos da seção 6.
4. Itens **[PREENCHER]** devem aparecer como placeholders visíveis no editor (ex.: `[PREÇO]`), nunca como texto inventado.
5. Antes de finalizar, confira o checklist da seção 10.
6. Se algo estiver ambíguo, pergunte ao usuário. Ele é iniciante em programação, trabalha com Design de Produto e prefere dúvidas em formato de **Quiz** (ex.: "1A, 2B"), em português.

---

## 1. O produto em uma frase

**ChronoTask** é um plugin de WordPress que transforma o seu site em uma central de **tarefas por cliente, controle de tempo e planejamento** — tudo dentro do seu próprio WordPress, sem mensalidade por usuário de uma ferramenta externa e sem enviar dados para terceiros.

- Nome: **ChronoTask** (escrever sempre assim, "C" e "T" maiúsculos).
- Tipo: plugin WordPress (instalação em hospedagem própria, Apache, inclusive compartilhada).
- Onde roda: página própria do site, em `seusite.com/chronotask/`, com atalho no menu do painel do WordPress.
- Versão atual: **1.0.0-rc.1** (release candidate).

### Status honesto (importante para o texto da LP)
- Foi testado com testes automatizados e em um WordPress de teste do próprio usuário (instalou, ativou, o app abre, o tema claro/escuro funciona).
- **Ainda não passou por validação completa em produção.** A LP deve ser de **lançamento / lista de espera / acesso antecipado**, não de "produto consolidado com milhares de clientes".
- Proibido: depoimentos, número de usuários, "mais de X empresas", selos de segurança/certificação, prêmios.

---

## 2. Público-alvo e dor

**Quem compra:** agências, estúdios, freelancers e equipes pequenas que atendem **vários clientes** e já usam WordPress.

**Dores que a LP deve nomear:**
- Tarefas de clientes diferentes misturadas em uma lista só.
- Não saber quanto tempo foi realmente gasto em cada cliente/projeto (e quanto cobrar).
- Ferramentas SaaS cobrando por usuário e guardando dados da empresa e dos clientes fora do seu controle.
- Cliente que pergunta "como está meu projeto?" e a equipe responde por WhatsApp/e-mail.
- Prazos que escorregam e ninguém reagenda as tarefas dependentes.

**Promessa central:** organizar clientes, tarefas e horas num só lugar, **dentro do seu WordPress**, com o cliente vendo só o que você liberar.

---

## 3. Funcionalidades (todas existem no produto)

Use somente estas. Cada uma pode virar um card/bloco.

| Bloco | O que faz |
|---|---|
| **Clientes, pastas e fases** | Organização por cliente → pasta (projeto) → fase. Código sequencial por cliente (ex.: `#AB-12`). |
| **Lista de tarefas** | Agrupamento, filtros, busca, ações em massa, prioridade, prazo vencido destacado, subtarefas, tags, comentários com `@menção`. |
| **Kanban** | Quatro colunas (A fazer, Em andamento, Revisão, Concluído) com arrastar e soltar. |
| **Calendário** | Tarefas e marcos por período. |
| **Gantt com dependências** | Dependências entre tarefas; ao mudar uma data, as dependentes são **reagendadas automaticamente** (preservando a duração). Mostra o caminho crítico. |
| **Cronômetro e Timesheet** | Cronômetro global (play/stop) em qualquer tarefa, apontamento manual, grade semanal editável, metas diárias e semanais, exportação em CSV. |
| **Pomodoro** | Temporizador de foco integrado. |
| **Dashboard de Início** | Visão do dia: o que vence, o que está atrasado, meta de tarefas. |
| **Relatórios** | Produtividade, entregas no prazo, faturamento, aproveitamento e valor por hora. |
| **Anexos** | Upload de arquivos e links; **só a equipe** vê e baixa (o Cliente nunca). |
| **Notificações** | Sino no app (menções, atribuições, prazos críticos) + e-mail **opcional** (desligado por padrão) com resumo diário. |
| **Portal do Cliente** | Perfil Cliente vê somente tarefas marcadas como visíveis a ele, dos seus clientes. Nunca vê tarefas internas, comentários, histórico, horas nem taxas. |
| **Equipe e permissões** | Perfis: Administrador, Gestor, Colaborador, Cliente. Convite por e-mail com link de senha. |
| **Tema claro e escuro** | Botão sol/lua; segue o tema do sistema por padrão. |
| **Atalhos de teclado** | `Ctrl/⌘+K` busca global, `?` lista de atalhos, `n` nova tarefa, `g` + `i/m/t/c/r` navega. |
| **Diagnóstico de instalação** | Tela que confere PHP, vault, tabelas, cron, e-mail e diz como corrigir. |

---

## 4. Diferenciais e provas (somente o que é verdade)

**Privacidade e controle (LGPD-friendly — não escrever "certificado LGPD")**
- Dados ficam no **seu** banco de dados WordPress.
- **Zero chamadas a terceiros** na interface: fontes e ícones são hospedados no próprio plugin (sem Google Fonts, sem CDN, sem Gravatar).
- Anexos guardados **fora da pasta pública** do site, com nome aleatório e download só para usuário autenticado da equipe.
- Cliente nunca recebe tarefas internas nem valores de hora.

**Segurança**
- Bloqueio automático após tentativas de login falhas (10 min; reincidência 60 min).
- Todas as ações da API exigem login e permissão; entradas sanitizadas.
- Política de segurança de conteúdo restritiva no app.
- Documentação pública dos limites conhecidos (`docs/SECURITY.md`).

**Praticidade**
- Funciona em hospedagem compartilhada Apache, sem cron de servidor (usa o WP-Cron).
- Pacote leve (~376 KB).
- Instalação pelo upload do `.zip` em Plugins → Adicionar plugin.

**Taxa por hora é um dado sensível:** só quem tem permissão específica vê valores; a LP pode citar "valores só para quem você autorizar".

---

## 5. Estrutura da página (ordem das seções)

1. **Header** — logo/nome, âncoras (Recursos, Como funciona, Segurança, Perguntas), botão CTA.
2. **Hero** — headline, subheadline, CTA primário + secundário, mockup do app (print/placeholder).
3. **Faixa de dores** — 3 a 4 frases curtas que o público reconhece.
4. **Recursos principais** — grade de 6 cards (Clientes/Pastas, Kanban, Gantt automático, Cronômetro/Timesheet, Portal do Cliente, Relatórios).
5. **Destaque: Gantt que se reagenda** — bloco texto + imagem alternado.
6. **Destaque: Portal do Cliente** — bloco texto + imagem alternado.
7. **Como funciona** — 3 passos (instalar → criar clientes e tarefas → acompanhar tempo e entregas).
8. **Segurança e privacidade** — 4 itens com ícone.
9. **Todos os recursos** — lista compacta em duas colunas (tabela da seção 3).
10. **Preço / acesso** — **[PREENCHER]**; padrão: acesso antecipado + lista de espera.
11. **Perguntas frequentes** — acordeão (respostas na seção 6).
12. **CTA final** — repetir a chamada principal.
13. **Rodapé** — nome, contato **[PREENCHER]**, links legais **[PREENCHER]** (Política de Privacidade, Termos), ano.

---

## 6. Textos (pt-BR) — usar como base

### Header
- CTA: **Entrar na lista de espera**

### Hero
- **Eyebrow:** Plugin para WordPress
- **H1:** Clientes, tarefas e horas num só lugar — dentro do seu WordPress.
- **Subheadline:** O ChronoTask organiza o trabalho da sua agência por cliente, controla o tempo de cada tarefa e mostra ao cliente só o que você liberar. Sem mensalidade por usuário e sem mandar seus dados para terceiros.
- **CTA primário:** Quero acesso antecipado
- **CTA secundário:** Ver como funciona
- **Microcopy:** Versão 1.0.0-rc.1 · Instala em minutos pelo painel do WordPress

### Faixa de dores
- "Tarefas de todos os clientes misturadas na mesma lista."
- "No fim do mês, ninguém sabe quantas horas foram para cada projeto."
- "Mudou um prazo e agora você reagenda tudo na mão."
- "O cliente pergunta como está o projeto — de novo."

### Recursos principais (cards)
1. **Por cliente, sem bagunça** — Clientes, pastas e fases com código próprio por cliente. Cada tarefa no lugar certo.
2. **Lista e Kanban** — Alterne entre lista com filtros e quadro com arrastar e soltar.
3. **Gantt que se reagenda** — Mudou uma data? As tarefas que dependem dela se ajustam sozinhas, mantendo a duração.
4. **Tempo sob controle** — Cronômetro em qualquer tarefa, grade semanal editável, metas e exportação em CSV.
5. **Portal do Cliente** — O cliente acompanha só as tarefas que você marcar como visíveis. O resto continua interno.
6. **Relatórios** — Produtividade, entregas no prazo, faturamento e valor por hora.

### Destaque: Gantt
- **Título:** Prazo mudou? O cronograma acompanha.
- **Texto:** Defina dependências entre tarefas. Ao empurrar uma data, o ChronoTask reagenda as dependentes automaticamente, preservando a duração de cada uma, e destaca o caminho crítico do projeto.
- **Imagem:** print da tela Gantt **[ASSET]**

### Destaque: Portal do Cliente
- **Título:** Transparência sem expor o que é interno.
- **Texto:** Dê acesso ao seu cliente e mostre apenas as tarefas liberadas para ele. Comentários, histórico, horas, valores e anexos permanecem restritos à equipe.
- **Imagem:** print da tela do Cliente **[ASSET]**

### Como funciona
1. **Instale** — Envie o `.zip` em Plugins → Adicionar plugin e ative.
2. **Organize** — Cadastre clientes, pastas e tarefas. Convide a equipe por e-mail.
3. **Acompanhe** — Registre o tempo, veja o Gantt e gere relatórios.

### Segurança e privacidade (4 itens)
- **Seus dados, no seu servidor** — tudo no banco do seu WordPress.
- **Sem terceiros na tela** — fontes e ícones hospedados no plugin; nada de CDN ou Gravatar.
- **Anexos protegidos** — guardados fora da pasta pública, com download só para a equipe autenticada.
- **Permissões por perfil** — Administrador, Gestor, Colaborador e Cliente; valores de hora só para quem você autorizar.

### Preço / acesso
- **[PREENCHER]** modelo de venda (licença anual? vitalícia? gratuito?), valores e ponto de compra.
- Texto padrão enquanto não houver preço: "Estamos liberando o acesso antecipado em lotes. Deixe seu e-mail e avisamos quando abrir sua vez."

### Perguntas frequentes
- **Funciona em qualquer hospedagem?** Em hospedagem com WordPress e Apache, inclusive compartilhada. O plugin traz uma tela de diagnóstico que confere o ambiente e indica o que ajustar.
- **Preciso de cron no servidor?** Não. Ele usa o WP-Cron do WordPress. Em sites com pouco acesso, recomendamos um monitor externo chamando o `wp-cron.php` (passo a passo na documentação).
- **O cliente vê minhas horas e valores?** Não. O perfil Cliente nunca vê tarefas internas, comentários, histórico, horas ou taxas.
- **Onde ficam os arquivos anexados?** Em uma pasta fora do acesso público do site (quando o servidor permite), com nome aleatório. O download exige login de equipe.
- **Tem integração com outras ferramentas?** **[PREENCHER — hoje não há integrações nativas]**
- **Posso migrar de outra ferramenta?** **[PREENCHER — hoje não há importador]**
- **O produto já está pronto?** É uma versão release candidate (1.0.0-rc.1): completa em recursos e em fase final de validação em sites reais.
- **Funciona em celular?** A interface é responsiva. **[CONFIRMAR com testes em dispositivos antes de prometer]**

### CTA final
- **Título:** Leve o controle do seu trabalho para dentro do seu WordPress.
- **Botão:** Entrar na lista de espera

---

## 7. Design — tokens do app (para a LP parecer do mesmo produto)

**Cores (tema claro)**
| Uso | Hex |
|---|---|
| Primária (botões, links, destaques) | `#4648D4` |
| Texto sobre primária | `#FFFFFF` |
| Primária suave (fundos de destaque) | `#E0E0FF` |
| Secundária (sucesso, "no prazo") | `#006C49` |
| Secundária suave | `#6FFBBE` |
| Terciária (informação) | `#00628D` |
| Terciária suave | `#C9E6FF` |
| Erro | `#BA1A1A` |
| Fundo da página | `#FAF8FF` |
| Superfície de cartão | `#FFFFFF` |
| Superfície alternativa (seções) | `#F2F3FF` |
| Superfície forte | `#E2E7FF` |
| Texto principal | `#131B2E` |
| Texto secundário | `#464555` |
| Bordas | `#C7C4D7` |

**Cores (tema escuro — opcional para seções escuras da LP)**
Fundo `#0F1320` · cartão `#0A0E1A` · alternativa `#171C2D` · primária `#6063EE` · texto `#DEE1F9` · texto secundário `#C6C4D9` · bordas `#464555`.

**Tipografia**
- Títulos: **Plus Jakarta Sans** (700/800).
- Corpo: **Inter** (400/500/600).
- Hospedar localmente se possível (o produto promete não depender de Google Fonts — a LP não precisa ser idêntica, mas é coerente).
- Números do cronômetro: fonte monoespaçada (`ui-monospace`) com algarismos tabulares.

**Forma e movimento**
- Raios: controles e botões **10px**, cartões **14px**, painéis e modais **18px**, chips e avatares **pill/full**.
- Botões: primário preenchido com leve sombra, sobe 1px no hover; ao clicar encolhe ~3%. Foco visível com anel na cor primária.
- Transições de 150–240 ms, curva suave. Entrada de seções com fade + leve subida (8–12px). Respeitar `prefers-reduced-motion`.
- Ícones: estilo **Material Symbols Outlined** (traço fino).

**Tom de voz:** direto, calmo, profissional, sem jargão técnico, sem exageros ("revolucionário", "incrível"). Segunda pessoa (você).

---

## 8. Assets necessários

| Asset | Situação |
|---|---|
| Logo do ChronoTask | **[PREENCHER]** — não há logo definido. Usar texto "ChronoTask" em Plus Jakarta Sans até existir. |
| Prints do app (Lista, Kanban, Gantt, Timesheet, Dashboard, Portal do Cliente) | **[ASSET]** — capturar do WordPress de teste do usuário, em tema claro e escuro. Usar dados fictícios. |
| Ícones | Material Symbols Outlined (ou widget de ícones do Elementor equivalente). |
| Imagem social (Open Graph 1200×630) | **[PREENCHER]** |
| Favicon | **[PREENCHER]** |

Regras para prints: nunca mostrar e-mails, nomes ou valores reais; usar clientes fictícios.

---

## 9. Conversão, SEO e dados pendentes

- **Objetivo da LP:** captar e-mails para lista de espera / acesso antecipado. **[CONFIRMAR]** se o objetivo é outro (venda direta, demo, download).
- **Formulário:** campos nome (opcional), e-mail, "quantas pessoas na equipe?" (opcional). Checkbox de consentimento + link para política de privacidade (LGPD). Destino dos leads: **[PREENCHER — Elementor Pro Forms, e-mail, CRM?]**
- **SEO:** `title` ~55 caracteres: "ChronoTask — tarefas, horas e clientes no seu WordPress". `meta description` ~150 caracteres. Um único H1. Textos alternativos nos prints.
- **Palavras-chave:** plugin WordPress gestão de tarefas, controle de tempo WordPress, timesheet WordPress, gestão de projetos por cliente, portal do cliente WordPress.
- **Analytics/pixels:** **[PREENCHER]** — se usar, informar no aviso de cookies.
- **Domínio da LP e do produto:** **[PREENCHER]**
- **Contato/suporte:** **[PREENCHER]**
- **Idioma:** pt-BR.

---

## 10. Checklist final antes de entregar

- [ ] Nenhum depoimento, número de clientes, selo ou preço inventado.
- [ ] Todos os **[PREENCHER]** e **[ASSET]** listados ao usuário no resumo final.
- [ ] Um único H1; hierarquia H2/H3 coerente.
- [ ] Contraste de texto adequado (WCAG AA) nos dois temas usados.
- [ ] Botões com área de toque ≥ 44px no celular; layout conferido em desktop, tablet e celular.
- [ ] Formulário com consentimento e link de privacidade.
- [ ] Animações desligam com `prefers-reduced-motion`.
- [ ] Imagens com texto alternativo e tamanho otimizado.
- [ ] Nenhuma promessa fora da seção 3 (ex.: "integra com Slack", "app mobile nativo", "IA").

---

## 11. Perguntas em aberto para o usuário (responder em Quiz)

1. **Objetivo da LP?** A) Lista de espera · B) Venda direta · C) Pedir demonstração
2. **Modelo de preço?** A) Gratuito · B) Licença anual · C) Licença vitalícia · D) Ainda não definido
3. **Logo e identidade?** A) Já tenho · B) Usar só o nome em texto por enquanto
4. **Prints do app?** A) Eu envio · B) Gerar mockups ilustrativos
5. **Cadastro de leads vai para…?** A) Elementor Forms (e-mail) · B) Ferramenta de e-mail marketing · C) Planilha/CRM
