-- schema.sql — Karaokê de Pontos de Umbanda e Quimbanda
-- MariaDB 10.6+ / MySQL 8. Importar com:
--   mariadb karaoke < database/schema.sql
-- Charset utf8mb4 para acentos (Oxum, Iansã, Iemanjá etc.).
-- SET NAMES abaixo é obrigatório: o cliente mariadb pode ter latin1 como
-- padrão, e sem ele os acentos do seed seriam gravados duplamente
-- codificados (mojibake na leitura via PDO utf8mb4).
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome        VARCHAR(120) NOT NULL,
    email       VARCHAR(190) NOT NULL,
    senha_hash  VARCHAR(255) NOT NULL,
    is_admin    TINYINT(1)   NOT NULL DEFAULT 0,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pontos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    titulo         VARCHAR(200) NOT NULL,
    entidade       VARCHAR(60)  NOT NULL,
    linha          VARCHAR(60)  NOT NULL DEFAULT 'Umbanda',
    audio_arquivo  VARCHAR(190) NULL COMMENT 'Nome do arquivo em data/audio/ (ex.: ponto-3.mp3)',
    ponto_arquivo  VARCHAR(190) NULL COMMENT 'Nome do arquivo em data/pontos/ (ex.: ponto-3.ponto)',
    plays          INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Número de execuções do áudio (ranking Mais Tocadas)',
    status         ENUM('aguardando','publicado','oculto') NOT NULL DEFAULT 'aguardando',
    criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pontos_entidade (entidade),
    KEY idx_pontos_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS favoritos (
    user_id   INT UNSIGNED NOT NULL,
    ponto_id  INT UNSIGNED NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, ponto_id),
    CONSTRAINT fk_fav_user  FOREIGN KEY (user_id)  REFERENCES users (id)  ON DELETE CASCADE,
    CONSTRAINT fk_fav_ponto FOREIGN KEY (ponto_id) REFERENCES pontos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Biblioteca de imagens: uma imagem pode ser usada em vários pontos e um
-- ponto pode ter várias imagens (slideshow), via ponto_imagem, com ordem.
CREATE TABLE IF NOT EXISTS imagens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    arquivo    VARCHAR(190) NOT NULL COMMENT 'Nome do arquivo em data/imagens/ (ex.: img-a1b2c3d4.jpg)',
    miniatura  VARCHAR(190) NULL COMMENT 'Miniatura em data/imagens/ (ex.: thumb-img-a1b2c3d4.jpg), ou NULL',
    titulo     VARCHAR(200) NOT NULL,
    entidade   VARCHAR(60)  NULL COMMENT 'Entidade/linha sugerida (ex.: Xangô). NULL = sem entidade.',
    criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_imagens_arquivo (arquivo),
    KEY idx_imagens_entidade (entidade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ponto_imagem (
    ponto_id  INT UNSIGNED NOT NULL,
    imagem_id INT UNSIGNED NOT NULL,
    ordem     INT NOT NULL DEFAULT 0 COMMENT 'Ordem da imagem no slideshow do ponto',
    PRIMARY KEY (ponto_id, imagem_id),
    KEY idx_pi_imagem (imagem_id),
    KEY idx_pi_ordem (ponto_id, ordem),
    CONSTRAINT fk_pi_ponto  FOREIGN KEY (ponto_id)  REFERENCES pontos (id)  ON DELETE CASCADE,
    CONSTRAINT fk_pi_imagem FOREIGN KEY (imagem_id) REFERENCES imagens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS historico_notas (
    id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id   INT UNSIGNED NOT NULL,
    ponto_id  INT UNSIGNED NOT NULL,
    nota      DECIMAL(5,2) NOT NULL COMMENT 'Nota final 0-100',
    afinacao  DECIMAL(5,2) NOT NULL COMMENT 'Componente de afinação 0-100',
    ritmo     DECIMAL(5,2) NOT NULL COMMENT 'Componente de ritmo 0-100',
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hist_user (user_id, criado_em),
    CONSTRAINT fk_hist_user  FOREIGN KEY (user_id)  REFERENCES users (id)  ON DELETE CASCADE,
    CONSTRAINT fk_hist_ponto FOREIGN KEY (ponto_id) REFERENCES pontos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
