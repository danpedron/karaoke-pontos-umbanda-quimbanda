# Karaokê de Pontos de Umbanda e Quimbanda

Aplicativo web progressivo (PWA) para aprender e praticar pontos de Umbanda e
Quimbanda cantando junto com o atabaque — com letra sincronizada, imagens da
entidade, avaliação pelo microfone e uso offline.

> O produto é uma ferramenta de prática e imersão, não apenas uma biblioteca
> de letras ou um player de áudio. Você escolhe o ponto, canta acompanhando a
> letra sincronizada e o toque de atabaque, e recebe uma nota ao final.

## O que o app faz

- **Acervo navegável** — menu lateral com Início, Buscar e Biblioteca,
  fileiras por entidade e cards dos pontos, no visual escuro estilo
  Spotify (sem copiar marca ou logotipo). Filtre por entidade ou linha
  (Oxalá, Oxum, Iansã, Ogum, Preto-Velho, Caboclo, Iemanjá, Geral) ou
  busque pelo título do ponto.
- **Mais Tocadas** — ranking Top 10 por execuções reais na home. Cada vez
  que o áudio de um ponto realmente começa a tocar, a execução é contada
  (pausar e retomar não conta de novo); sem áudio não há o que contar, e o
  ranking mostra 0 execuções sem inventar números.
- **Player global** — barra fixa embaixo toca qualquer ponto sem sair da
  página, com anterior/próximo, progresso e volume, e leva ao karaokê.
- **Tela de karaokê imersiva** — imagens da entidade em tela cheia com a
  letra como legenda sobre a imagem (linha anterior apagada, atual em
  destaque e próxima apagada, como legenda de filme), botão de tela cheia
  (tecla F) pensado para TV, e atabaque em destaque para cantar por cima.
- **Microfone e nota automática** — cante junto e, quando a música acabar,
  sua nota aparece sozinha, em letra grande, sobre a imagem — sem clicar
  em encerrar (o botão de encerrar fica só como atalho para terminar
  antes). A nota é por afinação e ritmo. Quem está logado salva a nota no
  histórico e entra no ranking de cantores; visitante vê a nota na tela,
  mas não é registrado.
- **Ranking de cantores** — melhores notas por usuário e ponto, na home.
  Só entram performances reais registradas a partir do canto com
  microfone; sem nenhuma performance, o ranking aparece vazio, sem
  inventar números.
- **Offline de verdade** — baixe os pontos desejados e pratique sem conexão:
  áudio, letra e imagens ficam no aparelho.
- **Login e cadastro** — visitantes exploram o acervo; o uso completo
  (microfone, notas, favoritos e downloads) exige conta.
- **Só pontos completos no catálogo** — sem estar logado como admin, a
  home, a busca, o ranking e o karaokê só mostram pontos com áudio + letra
  + sincronismo. Ponto sem um dos três fica oculto do público (não é
  apagado) e aparece só para o admin, com o selo "Rascunho".
- **Créditos de origem** — cada ponto pode ter autor/intérprete, fonte e
  link da origem (ex.: YouTube), exibidos na página do ponto com o link
  "Ver original no YouTube".
- **Pedido de remoção do áudio** — qualquer visitante pode pedir a remoção
  de um áudio na página do ponto, informando o motivo e um contato
  opcional. O pedido fica registrado para o admin, que pode despublicar o
  ponto com um clique e marcar o pedido como resolvido. Nada é apagado
  automaticamente.
- **Contribuição de membros** — usuário logado (não admin) pode enviar um
  ponto em "Contribuir". O envio fica pendente e oculto até o admin
  aprovar; aprovado, segue a mesma regra de só aparecer com áudio + letra
  + sincronismo.
- **Cadastro em tela exclusiva** — criar e editar ponto acontece numa
  página só dele (`admin/ponto-editar.php`), com dados, áudio, letra,
  imagens e créditos. Ao salvar, você continua na mesma tela, na seção
  que salvou. Áudio e letra só são substituídos com confirmação explícita,
  e o arquivo antigo vai para um backup antes da troca.
- **Editor de sincronismo** — ferramenta própria para marcar o tempo de cada
  linha da letra sobre o áudio e exportar o arquivo do ponto.
- **Biblioteca de imagens** — o admin envia imagens (JPG/PNG/WebP) e vincula
  a mesma imagem a vários pontos, na ordem do slideshow de cada um; sem
  imagem vinculada, o karaokê usa a arte da entidade. Detalhes em
  `docs/BIBLIOTECA-IMAGENS.md`.

## Acervo inicial

| # | Ponto | Entidade / linha |
|---|-------|------------------|
| 1 | Hino da Umbanda | Geral |
| 2 | Oxalá Meu Pai | Oxalá |
| 3 | Mamãe Oxum na Cachoeira | Oxum |
| 4 | Eparrei Iansã | Iansã |
| 5 | Ogum Jurou Bandeira | Ogum |
| 6 | Pisa na Linha de Umbanda | Geral |
| 7 | Lá Vem Vovó | Preto-Velho |
| 8 | Cobra Coral | Caboclo |
| 9 | Pena Dourada | Caboclo |
| 10 | Caboclo 7 Flechas | Caboclo |
| 11 | Rainha do Mar | Iemanjá |

Pontos de Exu e Pomba-Gira entram na próxima leva de expansão do acervo.

## Stack

- **PHP 8.4** (sem framework) + **MariaDB** + **Nginx**
- **JavaScript vanilla** no navegador (Web Audio API para o microfone e a
  avaliação; Service Worker para o PWA offline)
- Sem dependências externas em tempo de execução — o app funciona offline
  depois de instalado

## Como rodar localmente

```bash
# 1. Suba o PHP embutido a partir da raiz do projeto
php -S localhost:8000

# 2. Crie o banco e o usuário (MariaDB/MySQL)
mysql -u root -p < database/schema.sql
mysql -u root -p < database/seed.sql

# 3. Configure a aplicação
cp config.example.php config.php
# edite config.php com as credenciais do banco

# 4. Abra http://localhost:8000
```

Para criar a primeira conta de administrador, abra `/admin/setup.php` uma
única vez (a página se bloqueia depois que já existe um admin).

Em produção o app foi pensado para rodar sob um subcaminho (ex.:
`https://servidor/karaoke/`). Ajuste `APP_BASE` no `config.php`. Veja
[`docs/INSTALACAO.md`](docs/INSTALACAO.md).

## Estrutura do projeto

```
index.php            Início (Mais Tocadas, fileiras por entidade), Buscar e Biblioteca
ponto.php            Tela de karaokê
auth.php             Cadastro, login e logout
admin/               Gestão do acervo: listagem, tela exclusiva de cadastro/edição
                     de cada ponto (admin/ponto-editar.php), pedidos de remoção
                     (admin/remocoes.php), biblioteca de imagens,
                     gerência de usuários (admin/usuarios.php: promover,
                     bloquear e excluir) e estatísticas de acesso e uso
                     (admin/estatisticas.php: cadastros, plays e visitas)
contribuir.php       Envio de ponto por membro logado (fica pendente p/ aprovar)
editor/              Editor de sincronismo de letra e áudio
api/                 Endpoints JSON (pontos, ranking, play, favoritos, notas, auth)
assets/              CSS, JS, ícones e imagens das entidades
database/            schema.sql, seed.sql (11 pontos iniciais) e migrations/
data/                Arquivos .ponto e áudios enviados (não versionado)
docs/                Formato do ponto, editor e instalação
```

## Formato do ponto

Cada ponto é um arquivo `.ponto` que consolida metadados e letra com tempos,
referenciando o áudio correspondente:

```
#titulo: Ogum Jurou Bandeira
#entidade: Ogum
#linha: Ogum
#audio: ogum-jurou-bandeira.mp3

[00:02.50] Primeira linha do ponto
[00:06.00] Linha seguinte do ponto
```

O sincronismo é por linha, não por palavra. Detalhes em
[`docs/FORMATO-PONTO.md`](docs/FORMATO-PONTO.md) e o fluxo de produção de um
ponto em [`docs/EDITOR.md`](docs/EDITOR.md).

## Como contribuir

Contribuições são bem-vindas! Algumas formas de ajudar:

- Novos pontos (letra sincronizada no formato `.ponto` + áudio)
- Imagens das entidades/linhas com uso permitido e tratamento respeitoso
- Melhorias na avaliação de afinação e ritmo
- Traduções, acessibilidade e testes em diferentes aparelhos

Abra uma issue para conversar sobre a ideia antes de enviar um pull request
grande. Por favor, mantenha o tom respeitoso com as tradições de Umbanda e
Quimbanda em todo o conteúdo do projeto.

## Licença

Distribuído sob a licença MIT — veja [`LICENSE`](LICENSE).
