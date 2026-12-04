# ChronoTask — Atualização e retorno (rollback)

## Antes de atualizar (sempre)

1. **Backup do banco de dados** (inclui as tabelas `wp_ct_*`).
2. **Backup do vault** de anexos (veja o caminho em Configurações → Armazenamento).
3. **Backup da pasta** `wp-content/plugins/chronotask/` (para voltar à versão anterior).
4. Anote a versão atual (rodapé de **Ajuda e Suporte**).

## Atualizar

1. Em horário de pouco uso, envie o novo `.zip` (Plugins → Adicionar novo → Enviar → **Substituir o atual**) ou troque a pasta por FTP.
2. Não é preciso reativar: ao carregar, o plugin **migra o banco sozinho** (`dbDelta`, só adiciona colunas/tabelas), **recria os papéis** quando mudam e **reagenda os crons**.
3. Abra **Configurações → Diagnóstico**: deve estar sem erros.
4. Faça o roteiro curto de `docs/TESTING_CHECKLIST.md` (seções 1, 2 e 4).

## Histórico de esquema

| Versão do esquema | O que mudou |
|---|---|
| 1.0.0 | 15 tabelas iniciais |
| 1.1.0 | + `ct_notificacoes` (sino de notificações) |

As migrações só **adicionam** estruturas (nunca removem), então uma versão anterior do plugin continua funcionando com o banco já migrado — mas **ignora** os dados novos.

## Voltar (rollback)

- **Falha visível logo após atualizar**: desative o plugin, restaure a pasta anterior do plugin e reative. O banco migrado é compatível (veja acima).
- **Dados corrompidos ou comportamento inesperado**: restaure o **backup do banco e do vault** feitos antes da atualização e a pasta anterior do plugin.
- Nunca apague as tabelas `wp_ct_*` manualmente para "recomeçar": use a desinstalação com a opção de limpeza (Armazenamento → Desinstalação).

## Notas por versão

- Atualizações que mexem em papéis/permissões incrementam `ROLES_VERSION`: os papéis são recriados automaticamente (administradores continuam com tudo; Gestores ganham/perdem permissões conforme a nova versão).
- Antes de uma atualização major, leia as notas desta página: mudanças que exijam ação manual serão listadas aqui.
