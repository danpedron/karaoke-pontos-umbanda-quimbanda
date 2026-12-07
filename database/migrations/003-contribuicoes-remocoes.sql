-- 003-contribuicoes-remocoes.sql — Créditos, contribuições de membros e
-- pedidos de remoção do áudio.
-- Idempotente: pode rodar de novo (ADD COLUMN IF NOT EXISTS / CREATE TABLE
-- IF NOT EXISTS). Aplicada pelo deploy/setup-server.sh.
SET NAMES utf8mb4;

-- Créditos de origem de cada ponto (a maioria dos áudios vem do YouTube):
-- autor/intérprete, fonte e link da origem. Exibidos na página do ponto.
ALTER TABLE pontos
    ADD COLUMN IF NOT EXISTS credito_autor VARCHAR(200) NULL
        COMMENT 'Autor/intérprete do ponto (texto livre)',
    ADD COLUMN IF NOT EXISTS credito_fonte VARCHAR(60) NULL
        COMMENT 'Fonte do áudio/letra (ex.: YouTube)',
    ADD COLUMN IF NOT EXISTS credito_url VARCHAR(500) NULL
        COMMENT 'Link da origem (ex.: URL do YouTube de onde veio)';

-- Contribuições de membros: usuário logado (não admin) envia um ponto, que
-- nasce pendente e só aparece ao público depois que o admin aprova — e,
-- aprovado, ainda segue a regra de ocultar incompletas (só vai para a
-- home com áudio + letra + sincronismo).
ALTER TABLE pontos
    ADD COLUMN IF NOT EXISTS contribuicao_status ENUM('aprovado','pendente','rejeitado') NOT NULL DEFAULT 'aprovado'
        COMMENT 'Aprovação de contribuição de membro (pontos do admin nascem aprovados)',
    ADD COLUMN IF NOT EXISTS contribuido_por INT UNSIGNED NULL
        COMMENT 'Usuário que enviou o ponto (NULL = criado pelo admin)',
    ADD COLUMN IF NOT EXISTS contribuicao_motivo VARCHAR(500) NULL
        COMMENT 'Motivo da rejeição, quando o admin rejeita';
-- Sem FOREIGN KEY em contribuido_por aqui: o ADD CONSTRAINT não é
-- idempotente (não existe IF NOT EXISTS para ele) e a migration roda a
-- cada deploy. Instalações novas ganham a FK no schema.sql; nas
-- existentes, o código trata id órfão como "contribuidor removido".

-- Pedidos de remoção do áudio: qualquer visitante/usuário pode pedir,
-- informando motivo e contato (opcional). O pedido fica registrado para o
-- admin (lista em admin/remocoes.php); nada é apagado automaticamente.
CREATE TABLE IF NOT EXISTS remocao_pedidos (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ponto_id   INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NULL COMMENT 'Quem pediu, quando logado (NULL = visitante)',
    motivo     TEXT NOT NULL COMMENT 'Motivo do pedido de remoção',
    contato    VARCHAR(190) NULL COMMENT 'Contato de quem pediu (opcional)',
    status     ENUM('pendente','resolvido') NOT NULL DEFAULT 'pendente',
    criado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolvido_em DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_remocao_ponto (ponto_id, status),
    KEY idx_remocao_status (status, criado_em),
    CONSTRAINT fk_remocao_ponto FOREIGN KEY (ponto_id) REFERENCES pontos (id) ON DELETE CASCADE,
    CONSTRAINT fk_remocao_user  FOREIGN KEY (user_id)  REFERENCES users (id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
