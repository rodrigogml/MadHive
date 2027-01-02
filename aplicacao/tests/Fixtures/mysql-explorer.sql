-- Exclusivo para uma instância descartável vazia. Não usar --force.
-- As contas de leitura são criadas pelo executor do ensaio, fora deste arquivo.
SET NAMES utf8mb4;
CREATE DATABASE loja CHARACTER SET utf8mb4;
CREATE DATABASE loja_extra CHARACTER SET utf8mb4;

CREATE TABLE loja.clientes (
    id INT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    cidade VARCHAR(80)
);
CREATE TABLE loja.produtos (
    id INT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    preco DECIMAL(10,2) NOT NULL
);
CREATE TABLE loja.pedidos (
    id INT PRIMARY KEY,
    cliente_id INT NULL COMMENT 'Vínculo opcional',
    status VARCHAR(12) DEFAULT 'Pendente',
    total DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_cliente FOREIGN KEY (cliente_id) REFERENCES loja.clientes(id) ON DELETE SET NULL
) COMMENT 'Pedidos da loja';
CREATE TABLE loja.itens_pedido (
    pedido_id INT NOT NULL,
    produto_id INT NOT NULL,
    quantidade INT NOT NULL,
    PRIMARY KEY (pedido_id, produto_id),
    CONSTRAINT fk_pedido FOREIGN KEY (pedido_id) REFERENCES loja.pedidos(id),
    CONSTRAINT fk_produto FOREIGN KEY (produto_id) REFERENCES loja.produtos(id)
);
CREATE TABLE loja.entregas (
    id INT PRIMARY KEY,
    pedido INT NOT NULL,
    produto INT NOT NULL,
    CONSTRAINT fk_item FOREIGN KEY (pedido, produto) REFERENCES loja.itens_pedido(pedido_id, produto_id)
);
CREATE TABLE loja.arquivo (
    id BIGINT UNSIGNED PRIMARY KEY,
    valor DECIMAL(25,5) NOT NULL,
    `select` TEXT,
    `A``B` BLOB,
    `função` VARCHAR(100)
);
CREATE TABLE loja.sem_chave (nome VARCHAR(80));
CREATE TABLE loja_extra.pedidos (id INT PRIMARY KEY);
CREATE SQL SECURITY INVOKER VIEW loja.pedidos_pagos AS SELECT id, total FROM loja.pedidos WHERE status = 'Pago';

INSERT INTO loja.clientes VALUES (21,'Ana Lima','Recife'),(38,'Bruno Reis','Curitiba'),(47,'Lia Rosa','Santos'),(62,'Tom Vaz','Manaus');
INSERT INTO loja.produtos VALUES (1,'Teclado',135),(2,'Mouse',54.90),(3,'Cabo',75),(4,'Fone',160),(5,'Suporte',129);
INSERT INTO loja.pedidos VALUES (1048,21,'Pago',189.90),(1047,38,'Pendente',75),(1046,47,'Pago',320),(1045,21,'Enviado',54.90),(1044,62,'Pago',129),(1043,NULL,'Pendente',0);
INSERT INTO loja.itens_pedido VALUES (1048,1,1),(1048,2,1),(1047,3,1),(1046,4,2),(1045,2,1),(1044,5,1);
INSERT INTO loja.arquivo VALUES (1,0,NULL,NULL,'maçã'),(2,0,'',X'',NULL),(18446744073709551615,12345678901234567890.12345,REPEAT('é',3000),X'00FF01','á_100%');
INSERT INTO loja.sem_chave VALUES ('ação'),('ação'),('ação');
INSERT INTO loja_extra.pedidos VALUES (8);

-- O usuário restrito pode ler a tabela filha, mas não o destino em loja_extra.
CREATE TABLE loja.estoque (
    id INT PRIMARY KEY,
    anterior INT,
    origem INT,
    descricao VARCHAR(40) NOT NULL,
    unidades INT NOT NULL,
    dobro INT GENERATED ALWAYS AS (unidades * 2) STORED,
    INDEX idx_descricao (descricao(8), unidades DESC),
    CONSTRAINT fk_anterior FOREIGN KEY (anterior) REFERENCES loja.estoque(id),
    CONSTRAINT fk_origem FOREIGN KEY (origem) REFERENCES loja_extra.pedidos(id)
    /*!80013 , INDEX idx_expressao ((unidades + 1)) */
    /*!80016 , CONSTRAINT chk_unidades CHECK (unidades >= 0) */
);
INSERT INTO loja.estoque (id, anterior, origem, descricao, unidades)
VALUES (1, NULL, 8, 'Primeiro', 3), (2, 1, 8, 'Segundo', 2);

CREATE TABLE loja.historico (id INT PRIMARY KEY)
PARTITION BY HASH(id) PARTITIONS 2;

CREATE TABLE loja.movimentos (id INT PRIMARY KEY);
INSERT INTO loja.movimentos
WITH digito (n) AS (
    SELECT 0 UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
    UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
)
SELECT 1+a.n+10*b.n+100*c.n+1000*d.n+10000*e.n+100000*f.n
FROM digito a CROSS JOIN digito b CROSS JOIN digito c CROSS JOIN digito d CROSS JOIN digito e CROSS JOIN digito f;
