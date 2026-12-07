# Biblioteca de imagens — Karaokê de Pontos

As imagens da reprodução do karaokê ficam na **Biblioteca de imagens**
(`admin/imagens.php`, só admin). A mesma imagem pode ser usada em vários
pontos: o arquivo é guardado uma só vez em `data/imagens/` e cada ponto só
**vincula** a imagem, na ordem do slideshow.

## Enviar uma imagem

1. Acesse **Admin → Imagens** (ou `admin/imagens.php`);
2. Preencha o título (ex.: "Xangô com machado"), a entidade/linha sugerida
   (opcional — ajuda o admin a sugerir a imagem ao editar um ponto da mesma
   entidade) e escolha o arquivo **JPG, PNG ou WebP, até 5 MB**;
3. Envie. A imagem aparece na lista com prévia (miniatura gerada
   automaticamente quando o GD está disponível; sem GD, a prévia usa o
   arquivo original), entidade, data e em quantos pontos ela já é usada.

## Vincular imagens a um ponto

1. Em **Admin → Acervo**, abra o ponto e desça até **"Imagens do slideshow"**;
2. Marque as imagens do ponto. A lista vem em três grupos:
   - **Neste ponto** — já vinculadas, com a ordem atual;
   - **Sugestões — mesma entidade** — imagens da biblioteca marcadas com a
     entidade do ponto (ex.: ao editar um ponto de Xangô, aparecem primeiro
     as imagens de Xangô);
   - **Outras imagens da biblioteca** — o restante.
3. Defina a **ordem** de cada imagem marcada (0 = primeira do slideshow).
   Imagem exclusiva de um ponto? Envie na biblioteca e marque só nele —
   nada impede que ela fique só em um ponto; compartilhar é uma opção,
   não uma obrigação.
4. Salve com **"Salvar imagens do ponto"**. Desmarcar uma imagem só tira o
   vínculo deste ponto — o arquivo continua na biblioteca e nos outros
   pontos que o usam.

## Como o slideshow usa as imagens

- O karaokê (`ponto.php`) mostra as imagens vinculadas **na ordem definida**,
  trocando a cada 8 segundos de reprodução. Com uma imagem só, ela fica fixa.
- Sem nenhuma imagem vinculada, o karaokê usa a arte da entidade (SVG local),
  como antes — nada quebra.
- A **capa do card** do ponto (catálogo, busca e ranking) e a capa do player
  global passam a ser a **primeira imagem vinculada** do ponto; sem vínculo,
  continua a arte da entidade.
- O **download offline** do ponto já incluía as imagens do slideshow
  (`K.imagens`): imagens vinculadas baixadas vão junto com áudio e letra.

## Excluir uma imagem

Em **Biblioteca de imagens**, o botão **Excluir** apaga o arquivo (e a
miniatura) do disco e desvincula a imagem de **todos** os pontos de uma vez.
Os pontos afetados voltam ao fallback da arte da entidade. A exclusão pede
confirmação e não apaga mais nada.

## Detalhes técnicos

- Tabelas: `imagens` (arquivo, miniatura, título, entidade) e `ponto_imagem`
  (ponto_id, imagem_id, ordem) — ver `database/migrations/002-imagens.sql`
  e `database/schema.sql`. A exclusão de ponto ou imagem remove os vínculos
  (`ON DELETE CASCADE`).
- Arquivos em `data/imagens/` com nome único `img-<aleatório>.<ext>` e
  miniatura `thumb-<arquivo>`; o nome enviado pelo navegador nunca é usado
  no disco. `data/imagens/` não vai ao repositório (ver `.gitignore`).
- Validação do upload: extensão e conteúdo (`getimagesize`, MIME
  image/jpeg, image/png ou image/webp), tamanho máximo de 5 MB.
- Helpers em `includes/bootstrap.php`: `imagens_do_ponto()`,
  `imagens_urls_do_ponto()` e `primeiras_imagens_pontos()`; validação e
  miniatura em `includes/uploads.php`.
