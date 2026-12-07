<?php
/**
 * config.example.php — Karaokê de Pontos
 *
 * Copie para config.php e ajuste os valores. O config.php NUNCA vai para o
 * repositório (está no .gitignore). No servidor, o deploy/setup-server.sh
 * gera o config.php a partir deste arquivo com a senha do banco.
 *
 * ATENÇÃO ao formato das 4 primeiras variáveis: o script de deploy faz
 * substituição por sed nas linhas `$db_host`, `$db_name`, `$db_user` e
 * `$db_pass` — mantenha o formato `$variavel = 'valor';` no início da linha.
 */

// --- Banco de dados (MariaDB) ---
$db_host = 'localhost';
$db_name = 'karaoke';
$db_user = 'karaoke';
$db_pass = 'troque-esta-senha';

// --- Aplicativo ---
// Caminho base sob o qual o app é servido. null = detecção automática:
// '/karaoke' quando a URL contém /karaoke/, '' (raiz) quando roda localmente
// com `php -S` apontando para a pasta do projeto. Fixe '/karaoke' se preferir.
$app_base = null;

// Nome exibido no app e no PWA.
$app_name = 'Karaokê de Pontos';

// Tamanho máximo de upload de áudio (MB). O PHP também precisa permitir:
// upload_max_filesize e post_max_size >= a este valor no php.ini.
$upload_max_mb = 20;
