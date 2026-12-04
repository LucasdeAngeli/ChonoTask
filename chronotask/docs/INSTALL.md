# ChronoTask — Guia de instalação (hospedagem compartilhada)

Este guia assume o cenário mais comum: **hospedagem compartilhada com Apache**, `open_basedir` ativo e **sem acesso a cron de servidor** (ou com acesso limitado). Depois de instalar, a aba **Configurações → Diagnóstico** confere quase tudo abaixo e diz o que corrigir.

## 1. Requisitos

| Item | Mínimo | Como conferir |
|---|---|---|
| PHP | 8.0 (recomendado 8.2) | Diagnóstico → "Versão do PHP" |
| WordPress | 6.0 | idem |
| MySQL / MariaDB | MySQL 5.7+ / MariaDB 10.3+ | painel da hospedagem |
| Extensões PHP | `fileinfo`, `mbstring`; `gd` (para foto de perfil) | Diagnóstico → "Extensões PHP" |
| HTTPS | obrigatório em produção | Diagnóstico → "HTTPS" |
| Links permanentes | qualquer opção ≠ "Simples" | Configurações → Links permanentes |

## 2. Instalar

1. Gere o pacote (`tools/build-release.sh`) ou use o `.zip` recebido (contém a pasta `chronotask/`).
2. **WordPress → Plugins → Adicionar novo → Enviar plugin** → escolha o `.zip` → Ativar.
   *Alternativa (FTP):* envie a pasta `chronotask/` para `wp-content/plugins/` e ative.
3. A ativação cria as 16 tabelas (`wp_ct_*`), os papéis (Gestor, Colaborador, Cliente), o vault de anexos, um workspace inicial e os agendamentos.
4. Abra **`https://seusite.com/chronotask/`**. Entre com um administrador do WordPress.

> Se `/chronotask/` der "página não encontrada": **Configurações → Links permanentes → Salvar** (sem mudar nada) para regravar as regras.

## 3. Primeiros ajustes (10 minutos)

1. **Configurações → Diagnóstico**: resolva todos os itens em vermelho e leia os amarelos.
2. **Fuso horário** (Configurações → Geral do WordPress): ex. `America/Sao_Paulo`. Prazos, "hoje" e o resumo das 07h dependem dele.
3. **Configurações → Workspace**: nome, metas de horas e mensagem de suporte.
4. **Clientes e Pastas** (botão **+** da barra lateral) e **Equipe → Convidar pessoa**.
5. **Equipe**: defina a taxa por hora (se for usar valores em R$) e vincule usuários Cliente aos seus clientes.

## 4. Cofre de anexos (vault)

Os anexos **nunca** ficam em pasta pública. Ordem de escolha do diretório:

1. constante `CHRONOTASK_VAULT_PATH` (wp-config.php);
2. caminho salvo em Configurações → Armazenamento;
3. **`dirname(ABSPATH)/chronotask-vault/`** (padrão: uma pasta *acima* do WordPress);
4. fallback: `wp-content/chronotask-vault-<aleatório>/` — usado quando o `open_basedir` impede o item 3.

Em hospedagem compartilhada, se o WordPress está em `public_html`, o padrão cai na sua pasta pessoal (fora da web): ideal. Se o Diagnóstico acusar **fallback**, funciona, mas prefira definir um caminho fora da raiz:

```php
// wp-config.php (antes de "That's all, stop editing")
define( 'CHRONOTASK_VAULT_PATH', '/home/SEU_USUARIO/chronotask-vault' );
```

- Permissões: pasta `750`, arquivos `640` (o plugin já cria assim).
- O plugin **recusa** diretórios existentes, não vazios e que ele não criou (evita adotar uma pasta de terceiros por engano).
- **Faça backup do vault junto do banco de dados.** Trocar o caminho depois **não move** arquivos já enviados.
- No Fallback com **Nginx**, o `.htaccess` não vale: bloqueie `location ~ /chronotask-vault- { deny all; }`.

## 5. Tarefas agendadas (cron) — sem cron de servidor

O ChronoTask usa o WP-Cron para: avisos de **prazo crítico** (de hora em hora), **resumo diário** (07h), e-mails de menção/atribuição, fechamento de cronômetros esquecidos e limpezas.

O WP-Cron só dispara **quando alguém visita o site**. Em sites com pouco acesso, esses avisos atrasam (nada quebra). Opções, da melhor para a mais simples:

1. **Painel da hospedagem tem "Tarefas Cron"** (cPanel etc.): crie uma tarefa a cada 5–15 min:
   `curl -s https://seusite.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1`
   e então desligue o disparo por visita no `wp-config.php`: `define( 'DISABLE_WP_CRON', true );`
2. **Sem acesso a cron**: use um monitor externo gratuito (ex.: cron-job.org, UptimeRobot) para abrir `https://seusite.com/wp-cron.php?doing_wp_cron` a cada 5–15 min. **Não** desligue o WP-Cron nesse caso, a menos que o monitor seja confiável.
3. **Nada configurado**: deixe como está. Funciona, só com atrasos.

## 6. E-mail (convites, avisos, resumo)

A função `mail()` de hospedagens compartilhadas costuma cair no spam ou ser bloqueada. Instale um plugin de **SMTP** (ex.: *WP Mail SMTP*) com o e-mail do seu domínio e configure **SPF** e **DKIM** no DNS. Depois use **Diagnóstico → Enviar e-mail de teste**.

As notificações por e-mail são **opt-in por usuário** (desligadas por padrão).

## 7. Limites de upload

O limite efetivo é o **menor** entre `upload_max_filesize`, `post_max_size` e o limite do plugin (até 50 MB). Em hospedagem compartilhada, crie/edite o `.user.ini` na raiz do site:

```ini
upload_max_filesize = 64M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 120
```

(Algumas hospedagens usam o painel "Selecionar versão do PHP → Opções". O Diagnóstico mostra o valor efetivo.)

## 8. Cloudflare / proxy reverso

Atrás de proxy ou CDN, todos os visitantes chegam com o mesmo IP, e o bloqueio de login (3 falhas → 10 min → 60 min) poderia travar **todo mundo**. Declare o cabeçalho confiável no `wp-config.php`:

```php
define( 'CHRONOTASK_TRUSTED_PROXY_HEADER', 'HTTP_CF_CONNECTING_IP' ); // Cloudflare
// ou 'HTTP_X_FORWARDED_FOR' — somente se o seu proxy SOBRESCREVE esse cabeçalho
```

Sem essa constante, cabeçalhos de proxy **nunca** são confiados (anti-forja).

## 9. Segurança e LGPD (resumo)

- Anexos fora da raiz pública, nomes aleatórios, download só autenticado e só pela equipe; o perfil Cliente nunca baixa nem vê anexos.
- Sem serviços de terceiros (fontes, ícones e avatares são locais; nenhum hash de e-mail sai do site).
- IP guardado só como hash (HMAC); e-mails de convidados não vão para o log.
- Taxas por hora e valores só saem do servidor para quem tem `ct_view_rates`.
- Detalhes e limites conhecidos: `docs/SECURITY.md`.

## 10. Problemas comuns

| Sintoma | Causa provável | Solução |
|---|---|---|
| `/chronotask/` → 404 | links permanentes "Simples" ou regras não gravadas | Configurações → Links permanentes → Salvar |
| Upload falha com arquivo grande | limite do PHP menor que o do plugin | seção 7 |
| Aviso "vault em fallback" | `open_basedir` bloqueia a pasta acima do WP | seção 4 (definir `CHRONOTASK_VAULT_PATH`) |
| Convite não chega | `mail()` bloqueado/spam | seção 6 (SMTP + SPF/DKIM) |
| Resumo das 07h / avisos de prazo atrasados | WP-Cron depende de visitas | seção 5 |
| Todos bloqueados no login | atrás de proxy sem a constante | seção 8 |
| Horários "estranhos" (hoje/amanhã) | fuso do site em UTC | seção 3, item 2 |

## 11. Desinstalar

**Desativar** o plugin não apaga dados. Para remover tudo, antes de excluir o plugin marque em **Configurações → Armazenamento → Desinstalação** as opções de apagar tabelas/opções e (opcionalmente) os arquivos do vault. A limpeza do vault apaga **somente** o que o ChronoTask criou.
