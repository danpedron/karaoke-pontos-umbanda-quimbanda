# Editor de sincronismo — fluxo de produção de um ponto

O editor vive em `/karaoke/editor/` (só admin). Ele transforma um MP3 +
um TXT com a letra no arquivo `.ponto` sincronizado que o karaokê lê.

## Antes de começar

1. O ponto precisa existir no acervo (criado no admin ou no seed inicial).
2. Tenha em mãos:
   - o **MP3** do ponto (128 kbps, máx. 20 MB);
   - o **TXT** da letra original — texto puro, **uma linha por linha do
     ponto**, sem tempos, sem numeração, sem cabeçalho.

## Passo a passo

### 1. Escolher o ponto
Abra o editor e selecione o ponto na lista. Se o ponto ainda não tem
áudio, o editor avisa.

### 2. Enviar o MP3
No passo 1 do editor, escolha o arquivo `.mp3` e clique em **Enviar MP3**.
O arquivo é salvo como `data/audio/ponto-{id}.mp3` e a página recarrega
com o player pronto. (Também dá para enviar pelo admin.)

### 3. Carregar a letra (TXT)
No passo 2, escolha o arquivo `.txt`. As linhas aparecem na lista, todas
sem tempo. Se o ponto já tiver uma letra salva, use **carregar letra já
salva** para revisar os tempos em vez de recomeçar.

### 4. Marcar os tempos
Dê play no áudio e, a cada linha cantada, clique em **Marcar agora** na
linha correspondente — o tempo atual do áudio vira o tempo da linha.
Detalhes:

- **Corrigir:** edite o tempo direto na caixinha (`mm:ss.cc`, ex.:
  `00:04.50`). Também aceita segundos (`4.5`).
- **Ouvir a partir da linha:** o botão **Ouvir daqui** posiciona o áudio
  no tempo da linha e toca — use para conferir se o tempo ficou certo.
- **Ordem:** os tempos precisam ser crescentes. O editor avisa se houver
  tempo fora de ordem e não deixa salvar assim.
- A linha que está tocando fica destacada enquanto o áudio roda.

### Excluir linhas que sobram

Se a letra tiver mais texto que o áudio (foi o caso do Hino da Umbanda,
que tinha 20 linhas a mais marcadas no fim do áudio), exclua o que sobra:

- Cada linha tem o botão **✕ Excluir**, que pede confirmação antes de
  remover. Dá para excluir uma ou várias linhas, inclusive as do fim.
- Linhas com tempo **além da duração do áudio** aparecem destacadas em
  vermelho, com o aviso "⚠ além do áudio" e um aviso no topo da lista —
  esse texto nunca chega a ser cantado, então normalmente é o que deve
  sair. O destaque só aparece depois que o áudio carrega (o navegador
  precisa ler a duração do MP3).
- A exclusão só vale depois de **Salvar no ponto** ou **Exportar .ponto**:
  até lá, dá para recarregar a letra salva e recomeçar.
- Excluir também resolve o bloqueio de tempos duplicados: em vez de
  corrigir um a um os tempos iguais, exclua as linhas que sobram e salve.

### 5. Exportar ou salvar
- **Exportar .ponto:** baixa o arquivo `ponto-{id}.ponto` no seu
  computador (para revisar ou guardar como backup).
- **Salvar no ponto:** grava o arquivo direto em
  `data/pontos/ponto-{id}.ponto` e vincula ao ponto no banco. Exige que
  **todas** as linhas tenham tempo.

## Depois de salvar

1. Abra a tela do ponto (`/karaoke/ponto.php?id={id}`) e confira: o áudio
   toca, a letra rola e a linha atual destaca no tempo certo.
2. No admin, mude o status de **aguardando** para **publicado** — só
   então o ponto aparece como completo no catálogo.
3. Se precisar corrigir um tempo depois, volte ao editor, carregue a
   letra já salva, ajuste e salve de novo.

## Erros comuns

| Sintoma | Causa provável |
|---|---|
| Linha nunca destaca | Linha sem tempo no `.ponto` (o editor não deixa salvar assim, mas um arquivo enviado direto pelo admin pode ter). |
| Letra "adiantada/atrasada" | Tempo marcado com atraso (o clique acontece depois de ouvir a linha). Marque no **início** da linha cantada. |
| Upload de MP3 recusado | Arquivo maior que 20 MB, ou não é MP3 (o app confere o início do arquivo: ID3 ou frame MP3). |
| Editor sem áudio | O MP3 ainda não foi enviado, ou o `upload_max_filesize` do PHP é menor que o arquivo. |
