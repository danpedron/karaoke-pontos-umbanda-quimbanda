-- 001-plays.sql — Ranking de mais tocadas
-- Adiciona a coluna `plays` (execuções) à tabela pontos.
-- Idempotente (ADD COLUMN IF NOT EXISTS, MariaDB 10.0+): pode rodar de novo.
-- Aplicada pelo deploy/setup-server.sh e, na instalação manual, com:
--   mariadb karaoke < database/migrations/001-plays.sql
SET NAMES utf8mb4;

ALTER TABLE pontos
    ADD COLUMN IF NOT EXISTS plays INT UNSIGNED NOT NULL DEFAULT 0
    COMMENT 'Número de execuções do áudio (ranking Mais Tocadas)';
