-- 004-usuarios-estatisticas.sql — Gerência de usuários e estatísticas.
-- Idempotente (ADD COLUMN IF NOT EXISTS / CREATE TABLE IF NOT EXISTS).
-- Aplicada pelo deploy/setup-server.sh.
-- Colunas novas em users: `bloqueado` (admin bloqueia o login) e
-- `ultimo_login` (atualizado a cada login com sucesso).
-- Tabelas novas:
--   `acessos`: uma linha por carregamento de página (GET, fora de /api/),
--     a partir da instalação desta migration — NÃO há dados retroativos.
--   `plays_log`: uma linha por execução contada em api/play.php, para
--     "plays hoje / 7 dias / 30 dias" — também só a partir daqui.
-- O contador total de plays continua sendo pontos.plays (histórico todo).
SET NAMES utf8mb4;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS bloqueado TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = conta bloqueada pelo admin (não consegue entrar)',
    ADD COLUMN IF NOT EXISTS ultimo_login DATETIME NULL
        COMMENT 'Último login com sucesso (NULL = nunca entrou)';

CREATE TABLE IF NOT EXISTS acessos (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id   INT UNSIGNED NULL COMMENT 'NULL = visitante sem login',
    pagina    VARCHAR(190) NOT NULL COMMENT 'Caminho da página (ex.: /karaoke/ponto.php)',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_acessos_data (criado_em),
    KEY idx_acessos_pagina (pagina, criado_em),
    CONSTRAINT fk_acessos_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plays_log (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ponto_id  INT UNSIGNED NOT NULL,
    user_id   INT UNSIGNED NULL COMMENT 'NULL = visitante sem login',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_playslog_data (criado_em),
    KEY idx_playslog_ponto (ponto_id, criado_em),
    CONSTRAINT fk_playslog_ponto FOREIGN KEY (ponto_id) REFERENCES pontos (id) ON DELETE CASCADE,
    CONSTRAINT fk_playslog_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
