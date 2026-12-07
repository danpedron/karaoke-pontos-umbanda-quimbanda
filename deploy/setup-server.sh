#!/bin/bash
# Setup do Karaokê de Pontos no geekserver — rodar como root no servidor,
# com o código já sincronizado em /var/www/karaoke (ver docs/INSTALACAO.md).
# Idempotente: pode rodar de novo que não duplica banco, usuário nem bloco nginx.
# A senha do banco é gerada aqui e fica SÓ em /var/www/karaoke/config.php
# (nunca versionada, nunca impressa em log).
set -euo pipefail

APP_DIR=/var/www/karaoke
VHOST=/etc/nginx/sites-enabled/geekserver
DB_NAME=karaoke
DB_USER=karaoke

# 1. Banco de dados + usuário
if [ ! -f "$APP_DIR/config.php" ]; then
  DB_PASS=$(openssl rand -base64 24 | tr -d '/+=' | head -c 24)
  mariadb -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  mariadb -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
  mariadb -e "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"
  sed -e "s/^\(\$db_pass = \).*/\1'$DB_PASS';/" \
      -e "s/^\(\$db_name = \).*/\1'$DB_NAME';/" \
      -e "s/^\(\$db_user = \).*/\1'$DB_USER';/" \
      "$APP_DIR/config.example.php" > "$APP_DIR/config.php"
  chmod 640 "$APP_DIR/config.php"
  echo "config.php criado com senha gerada (só no arquivo)."
else
  echo "config.php já existe — mantido."
fi

# 2. Schema + seed (só se a tabela users ainda não existir)
if ! mariadb -N -e "SHOW TABLES FROM \`$DB_NAME\` LIKE 'users';" | grep -q users; then
  mariadb --default-character-set=utf8mb4 "$DB_NAME" < "$APP_DIR/database/schema.sql"
  mariadb --default-character-set=utf8mb4 "$DB_NAME" < "$APP_DIR/database/seed.sql"
  echo "Schema + seed importados."
else
  echo "Banco já com tabelas — schema/seed não reaplicados."
fi

# 2b. Migrations (idempotentes — seguro rodar a cada deploy)
for MIG in "$APP_DIR"/database/migrations/*.sql; do
  [ -f "$MIG" ] || continue
  mariadb --default-character-set=utf8mb4 "$DB_NAME" < "$MIG"
  echo "Migration aplicada: $(basename "$MIG")"
done

# 3. Permissões dos diretórios de upload (áudio, letra e imagens)
mkdir -p "$APP_DIR/data/audio" "$APP_DIR/data/pontos" "$APP_DIR/data/imagens"
chown -R www-data:www-data "$APP_DIR/data"
chmod 775 "$APP_DIR/data" "$APP_DIR/data/audio" "$APP_DIR/data/pontos" "$APP_DIR/data/imagens"

# 3b. Permissões de leitura (o rsync preserva o modo 2770 do staging, que o
# nginx/www-data não consegue atravessar — sem isto tudo dá 302 p/ /btc.html)
chmod 755 "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 755 {} +
find "$APP_DIR" -type f -exec chmod 644 {} +
chgrp www-data "$APP_DIR/config.php"
chmod 640 "$APP_DIR/config.php"
chown -R www-data:www-data "$APP_DIR/data"
chmod 775 "$APP_DIR/data" "$APP_DIR/data/audio" "$APP_DIR/data/pontos" "$APP_DIR/data/imagens"

# 4. Symlink no docroot do geekserver.dynu.net
ln -sfn /var/www/karaoke /var/www/geekserver/karaoke

# 5. Bloco nginx (inserção única, antes do acme-challenge)
if ! grep -q "karaoke/sw.js" "$VHOST"; then
  cp "$VHOST" "$VHOST.bak-karaoke-$(date +%Y%m%d%H%M%S)"
  python3 - "$VHOST" "$APP_DIR/deploy/nginx-karaoke-location.conf" <<'PYEOF'
import sys
vhost, snippet = sys.argv[1], sys.argv[2]
with open(vhost) as f:
    content = f.read()
with open(snippet) as f:
    block = f.read()
block = "\n".join(l for l in block.splitlines() if not l.startswith("#")) + "\n"
marker = "location /.well-known/acme-challenge"
assert marker in content, "marcador acme-challenge não encontrado no vhost"
content = content.replace(marker, block + "\n  " + marker, 1)
with open(vhost, "w") as f:
    f.write(content)
print("Bloco nginx inserido.")
PYEOF
else
  echo "Bloco nginx já presente."
fi

# 6. Sintaxe PHP + teste e reload do nginx
find "$APP_DIR" -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null
nginx -t
systemctl reload nginx
echo "Deploy concluído. Teste: https://geekserver.dynu.net/karaoke/"
