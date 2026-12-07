# Instalação — Karaokê de Pontos

Stack: PHP 8.4 + MariaDB + Nginx + JavaScript vanilla (sem CDNs externos).
O app é servido sob o subcaminho **`/karaoke/`**.

## 1. Instalação local (desenvolvimento)

Pré-requisitos: PHP 8.4 com extensões `pdo_mysql` e `mbstring`, e MariaDB.

```bash
# 1. Copiar o projeto (exemplo) e entrar nele
cd karaoke-mvp

# 2. Configurar (copie o exemplo e ajuste o banco)
cp config.example.php config.php
# edite config.php: $db_host, $db_name, $db_user, $db_pass
# $app_base pode ficar null (detecção automática: raiz local, /karaoke/ no servidor)

# 3. Banco (os arquivos SQL já trazem SET NAMES utf8mb4 — não importe
#    com cliente em latin1 sem ele, ou os acentos saem com mojibake)
mariadb -e "CREATE DATABASE karaoke CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mariadb karaoke < database/schema.sql
mariadb karaoke < database/seed.sql

# 4. Diretórios de upload graváveis pelo PHP
mkdir -p data/audio data/pontos
chmod 775 data data/audio data/pontos

# 5. Servidor embutido (o app fica na raiz: http://localhost:8000/)
php -S localhost:8000
```

Para testar sob o subcaminho local, sirva a pasta **pai** do projeto e
acesse `http://localhost:8000/karaoke-mvp/` — o `BASE_PATH` é detectado
pelo segmento `karaoke` no `SCRIPT_NAME`; se a pasta não se chamar
`karaoke`, fixe `$app_base = '/karaoke-mvp';` no `config.php` do teste.

## 2. Instalação no servidor (geekserver)

O deploy é feito pelo script `deploy/setup-server.sh` (rodar como root no
servidor, com o código já em `/var/www/karaoke`). Ele é idempotente e faz:

1. Cria o banco `karaoke` e o usuário `karaoke` com senha gerada, e grava
   o `config.php` a partir do `config.example.php` (a senha fica **só** no
   `config.php`, nunca versionada);
2. Importa `database/schema.sql` + `database/seed.sql` (só se o banco
   ainda não tiver tabelas);
2b. Aplica as migrations de `database/migrations/` (idempotentes — seguro
   rodar a cada deploy; ex.: `001-plays.sql` adiciona a coluna `plays`
   do ranking de Mais Tocadas);
3. Ajusta dono/permissões de `data/` para `www-data`;
4. Cria o symlink `/var/www/geekserver/karaoke -> /var/www/karaoke`
   (o vhost `geekserver.dynu.net` serve o app em `/karaoke/`);
5. Insere o bloco de `deploy/nginx-karaoke-location.conf` no vhost (só
   cabeçalhos anti-cache para `sw.js`, `manifest.json` e `/karaoke/`);
6. Roda `php -l` em todos os PHP, `nginx -t` e recarrega o nginx.

```bash
# no servidor, como root:
bash /var/www/karaoke/deploy/setup-server.sh
```

### Nginx — o que precisa existir no vhost

- O PHP sob `/karaoke/` já é atendido pelo `location ~ \.php$` genérico
  do vhost, com PHP-FPM no socket `unix:/run/php/php-fpm.sock`.
  Confira que esse bloco existe e aponta para esse socket; o script de
  deploy não o cria.
- O bloco de `deploy/nginx-karaoke-location.conf` garante `Cache-Control:
  no-store` para o service worker, o manifest e a entrada `/karaoke/`
  (sem isso o navegador pode servir um `sw.js` velho).
- **Regra de ouro do cache: ao mudar CSS ou JS, suba `APP_VERSAO`
  (`includes/bootstrap.php`) e `VERSAO_CACHE` (`sw.js`) JUNTOS.** As
  páginas pedem os arquivos com `?v=...` e o SW usa o nome do cache
  novo — sem isso o navegador serve CSS/JS velhos do cache (o SW é
  cache-first) enquanto o HTML já é o novo, e a tela quebra sem nenhum
  erro visível. Foi o que aconteceu em 07/12/2026: a v2 nunca foi subida
  entre o redesign Spotify e a legenda sobre a imagem, e a letra ficou
  travada como lista estática abaixo da imagem.
- O service worker é registrado com escopo `/karaoke/` (o arquivo vive
  em `/karaoke/sw.js`); o PWA só instala com HTTPS — o vhost já tem
  certificado válido.

### PHP — ajustes recomendados no `php.ini` do FPM

```ini
upload_max_filesize = 20M
post_max_size = 22M
```

## 3. Primeira conta de administrador

Não existe senha padrão. Com o app no ar:

1. Acesse `https://geekserver.dynu.net/karaoke/admin/setup.php`;
2. Crie a conta de admin (nome, e-mail, senha com 8+ caracteres);
3. Depois disso o `setup.php` se bloqueia sozinho (só funciona quando
   não há nenhum admin). Recomenda-se apagar ou restringir o arquivo
   após o uso.

## 4. Testes (verificação)

Mesmo sem PHP local, dá para validar a maior parte antes do deploy:

```bash
node --check assets/js/app.js
node --check assets/js/karaoke.js
node --check assets/js/editor.js
node --check sw.js
python3 -c "import json; json.load(open('manifest.json')); print('manifest ok')"
```

No servidor, após o deploy:

1. `https://geekserver.dynu.net/karaoke/` — home com Mais Tocadas (Top 10,
   todos com 0 execuções até o primeiro play), fileiras por entidade e
   todos os 11 pontos, todos como "Aguardando envio" (sem áudio/letra ainda);
2. Busca por "Oxum" e filtro por entidade funcionam;
3. `auth.php?a=register` cria conta; login libera favorito e download;
4. `admin/setup.php` cria o admin; `admin/` lista os 11 pontos;
5. `editor/` abre com o ponto selecionado (sem MP3, pede o envio);
6. No navegador (DevTools → Application): manifest reconhecido,
   service worker ativo com escopo `/karaoke/`, e a página abre offline
   após a primeira visita.

## 5. Estrutura de arquivos

```text
karaoke-mvp/
├── index.php            catálogo (busca + filtro por entidade)
├── ponto.php            tela de karaokê (player, letra, microfone)
├── auth.php             cadastro / login / logout
├── manifest.json        PWA (start_url/scope relativos: funciona em /karaoke/ e na raiz)
├── sw.js                service worker (cache do app shell + fallback offline)
├── config.example.php   modelo do config.php (config.php não vai ao repo)
├── includes/            bootstrap (BASE_PATH, PDO, sessão, CSRF), parser .ponto, uploads, layout
├── api/                 pontos, ponto, ranking, play, favorito, nota, historico, upload, auth (JSON)
├── admin/               gestão do acervo + setup.php (primeiro admin) + imagens.php (biblioteca de imagens)
├── editor/              editor de sincronismo (MP3 + TXT → .ponto)
├── assets/              css, js, ícones SVG, imagens das entidades (SVG locais)
├── data/audio/          MP3s enviados (não versionado)
├── data/pontos/         arquivos .ponto (não versionado, exceto o exemplo de formato)
├── data/imagens/        imagens da biblioteca (não versionado) — ver docs/BIBLIOTECA-IMAGENS.md
├── database/            schema.sql + seed.sql (11 pontos, status "aguardando") + migrations/ (ex.: plays, imagens)
├── docs/                FORMATO-PONTO.md, EDITOR.md, BIBLIOTECA-IMAGENS.md, INSTALACAO.md (este arquivo)
└── deploy/              nginx-karaoke-location.conf + setup-server.sh
```

## 6. Notas de segurança

- Senhas com `password_hash`; sessão com cookie `httponly` + `SameSite=Lax`
  (+ `Secure` sob HTTPS); CSRF em todos os formulários e POSTs de API.
- Todas as consultas usam prepared statements (PDO).
- Uploads: só `.mp3` (com checagem de assinatura ID3/frame) e
  `.ponto`/`.txt`, com tamanho máximo; os arquivos são renomeados para
  `ponto-{id}.mp3` / `ponto-{id}.ponto` — o nome enviado pelo navegador
  nunca é usado no disco.
- Saída HTML com `htmlspecialchars` em todo dado do banco/usuário.
