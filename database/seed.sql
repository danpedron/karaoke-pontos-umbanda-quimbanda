-- seed.sql — Acervo inicial do Karaokê de Pontos (11 pontos)
-- Todos nascem com status 'aguardando': sem áudio e sem letra até o Dan
-- enviar os arquivos. Exu e Pomba-Gira ficam para uma leva posterior
-- (não cadastrar aqui).
-- Importar com: mariadb karaoke < database/seed.sql
-- SET NAMES utf8mb4 (ver schema.sql): sem ele, o cliente mariadb com
-- latin1 padrão grava os acentos duplamente codificados.
SET NAMES utf8mb4;

INSERT INTO pontos (titulo, entidade, linha, status) VALUES
('Hino da Umbanda',            'Geral',       'Umbanda', 'aguardando'),
('Oxalá Meu Pai',              'Oxalá',       'Umbanda', 'aguardando'),
('Mamãe Oxum na Cachoeira',   'Oxum',        'Umbanda', 'aguardando'),
('Eparrei Iansã',              'Iansã',       'Umbanda', 'aguardando'),
('Ogum Jurou Bandeira',        'Ogum',        'Umbanda', 'aguardando'),
('Pisa na Linha de Umbanda',   'Geral',       'Umbanda', 'aguardando'),
('Lá Vem Vovó',                'Preto-Velho', 'Umbanda', 'aguardando'),
('Cobra Coral',                'Caboclo',     'Umbanda', 'aguardando'),
('Pena Dourada',               'Caboclo',     'Umbanda', 'aguardando'),
('Caboclo 7 Flechas',          'Caboclo',     'Umbanda', 'aguardando'),
('Rainha do Mar',              'Iemanjá',     'Umbanda', 'aguardando');
