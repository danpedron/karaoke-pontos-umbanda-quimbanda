-- 002-imagens.sql — Biblioteca de imagens do karaokê
-- Uma imagem pode ser usada em vários pontos e um ponto pode ter várias
-- imagens (slideshow): relação muitos-para-muitos em ponto_imagem, com a
-- ordem do slideshow na coluna `ordem`. O arquivo é guardado uma só vez
-- em data/imagens/ e reutilizado por vínculo, sem duplicar.
-- Idempotente: pode rodar de novo.
SET NAMES utf8mb4;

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
