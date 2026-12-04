# ChronoTask — instruções do projeto

- **Sempre que houver alteração no plugin** (qualquer arquivo em `chronotask/`): rodar os testes, gerar o pacote com
  `bash chronotask/tools/build-release.sh` e **enviar o `.zip` atualizado ao usuário** (SendUserFile, `chronotask/dist/chronotask-<versão>.zip`),
  para que ele baixe e teste no WordPress. Depois fazer commit e push na branch de desenvolvimento.
- Verificar sintaxe JS com `node --experimental-default-type=module --check <arquivo>`.
- Após mudar classes Tailwind ou `assets/src/chronotask.src.css`: `npm run build:css` (dentro de `chronotask/`) e commitar o CSS compilado.
- Usuário: iniciante em programação, trabalha com Design de Produto; dúvidas e decisões em formato de Quiz (ex.: "1A, 2B"); responder em português.
