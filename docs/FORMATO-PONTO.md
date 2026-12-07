# Formato `.ponto` — arquivo de letra sincronizada

Um ponto é **um arquivo de texto** por ponto, com cabeçalho de metadados e
uma linha por linha do ponto, cada uma com sua marca de tempo. O arquivo
vive em `data/pontos/ponto-{id}.ponto` e o áudio correspondente em
`data/audio/ponto-{id}.mp3`.

## Exemplo

```ponto
#titulo: Título de Exemplo
#entidade: Oxum
#linha: Umbanda
#audio: exemplo.mp3
[00:02.50] Primeira linha de exemplo do ponto
[00:06.00] Segunda linha de exemplo do ponto
[00:09.75] Terceira linha de exemplo do ponto
```

(O arquivo `data/pontos/FORMATO-EXEMPLO.ponto` no repositório é só este
exemplo genérico — não é um ponto real.)

## Regras

| Parte | Regra |
|---|---|
| Cabeçalho | Linhas `#chave: valor`, uma por linha, no início do arquivo. Chaves conhecidas: `titulo`, `entidade`, `linha`, `audio`. |
| Tempo | `[mm:ss.cc]` no início da linha — minutos com 2 dígitos, segundos com 2 dígitos, centésimos com 2 dígitos. `[mm:ss]` (sem centésimos) também vale. |
| Texto | O que vem depois do `]` é a linha cantada, exatamente como deve aparecer na tela. |
| Linha sem tempo | Uma linha sem `[tempo]` é aceita (letra sem sincronismo), mas o karaokê só destaca linhas com tempo, e o editor exige tempo em todas as linhas antes de salvar. |
| Ordem | Os tempos devem ser crescentes, na ordem em que as linhas são cantadas. |
| Codificação | UTF-8, uma linha por linha do ponto, sem linhas em branco no meio da letra. |

## Áudio

- Formato: **MP3, 128 kbps** (estéreo ou mono).
- Nome: `ponto-{id}.mp3`, na pasta `data/audio/`.
- Tamanho máximo de upload: 20 MB (configurável em `config.php`, `$upload_max_mb`).

## Letra original

A letra original fica no **TXT** usado no editor: texto puro, uma linha
por linha do ponto, sem tempos. O editor gera o `.ponto` a partir dele.
Guarde o TXT junto com o MP3 como fonte — o `.ponto` é o derivado
sincronizado que o app lê.
