-- =====================================================================
--  TechShop — INSTALAÇÃO NOVA do banco de dados (MySQL/MariaDB)
--
--  ATENÇÃO: este arquivo APAGA e recria as tabelas do banco projeto_tcc.
--
--  Contas criadas:
--    Administrador: admin@example.com / Admin@123
--    Cliente:       cliente@example.com    / Cliente@123
--  (CPFs, endereços e pedidos abaixo são fictícios, só para demonstração)
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '-03:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `projeto_tcc` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `projeto_tcc`;

-- (senha_resets é de uma versão antiga do projeto: só é apagada, se existir)
DROP TABLE IF EXISTS `chat_mensagens`, `chat_conversas`, `senha_resets`, `codigos_verificacao`, `dispositivos_confiaveis`, `login_tentativas`, `avaliacoes`, `pedido_itens`, `finalizar_pedido`,
                     `cupons`, `carrinho_itens`, `carrinho`, `fornecedores`, `pecas`, `usuarios`;

-- ---------------------------------------------------------------------
-- Usuários (clientes e administradores)
-- ---------------------------------------------------------------------
CREATE TABLE `usuarios` (
  `id`        int(11) NOT NULL AUTO_INCREMENT,
  `nome`      varchar(100) NOT NULL,
  `email`     varchar(100) NOT NULL,
  `senha`     varchar(255) NOT NULL,                 -- hash bcrypt (password_hash), nunca a senha pura
  `nivel`     enum('admin','usuario') NOT NULL DEFAULT 'usuario',
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_usuarios_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Produtos (peças, monitores e periféricos)
-- ---------------------------------------------------------------------
CREATE TABLE `pecas` (
  `id`           int(11) NOT NULL AUTO_INCREMENT,
  `nome`         varchar(120) NOT NULL,
  `categoria`    varchar(80) NOT NULL,                -- valores oficiais em config/categorias.php
  `fabricante`   varchar(80) DEFAULT NULL,
  `preco`        decimal(10,2) NOT NULL,
  `preco_antigo` decimal(10,2) DEFAULT NULL,          -- preço normal; se for maior que o preço, o produto está em oferta
  `oferta_semana` tinyint(1) NOT NULL DEFAULT 0,     -- 1 = "Oferta da semana" (destaque da página inicial), escolhida no admin
  -- Coluna calculada só para garantir no banco que existe no máximo UMA "Oferta da semana" (1 ou NULL, com índice único)
  `oferta_semana_unica` tinyint(1) GENERATED ALWAYS AS (IF(`oferta_semana` = 1, 1, NULL)) VIRTUAL,
  `estoque`      int(11) NOT NULL DEFAULT 0,
  `descricao`    text DEFAULT NULL,
  `imagem`       varchar(255) DEFAULT NULL,
  `specs`        varchar(255) DEFAULT NULL,           -- compatibilidade do Monte seu PC (ex.: socket=AM4;ram=DDR4;form=ATX;watt=65)
  `ativo`        tinyint(1) NOT NULL DEFAULT 1,       -- 0 = arquivado (já vendido, não pode ser apagado)
  `criado_em`    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pecas_categoria` (`categoria`),
  UNIQUE KEY `uk_pecas_oferta_semana` (`oferta_semana_unica`),
  CONSTRAINT `ck_pecas_preco`        CHECK (`preco` >= 0),
  CONSTRAINT `ck_pecas_preco_antigo` CHECK (`preco_antigo` IS NULL OR `preco_antigo` > 0),
  CONSTRAINT `ck_pecas_estoque`      CHECK (`estoque` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Carrinho (um por usuário) e seus itens
-- ---------------------------------------------------------------------
CREATE TABLE `carrinho` (
  `id`         int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_carrinho_usuario` (`id_usuario`),
  CONSTRAINT `fk_carrinho_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `carrinho_itens` (
  `id`          int(11) NOT NULL AUTO_INCREMENT,
  `id_carrinho` int(11) NOT NULL,
  `id_peca`     int(11) NOT NULL,
  `quantidade`  int(11) NOT NULL DEFAULT 1,
  `montagem`    varchar(120) NOT NULL DEFAULT '',  -- '' = produto avulso; senão, as peças escolhidas no Monte seu PC (cpu=1&motherboard=8...)
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_carrinho_peca_montagem` (`id_carrinho`, `id_peca`, `montagem`),
  KEY `fk_carrinho_item_peca` (`id_peca`),
  CONSTRAINT `fk_carrinho_item_carrinho` FOREIGN KEY (`id_carrinho`) REFERENCES `carrinho` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_carrinho_item_peca` FOREIGN KEY (`id_peca`) REFERENCES `pecas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ck_carrinho_quantidade` CHECK (`quantidade` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Cupons de desconto
-- ---------------------------------------------------------------------
CREATE TABLE `cupons` (
  `id`        int(11) NOT NULL AUTO_INCREMENT,
  `codigo`    varchar(30) NOT NULL,
  `tipo`      enum('percentual','valor') NOT NULL DEFAULT 'percentual',
  `valor`     decimal(10,2) NOT NULL,                 -- 10 = 10% ou R$ 10,00, conforme o tipo
  `minimo`    decimal(10,2) NOT NULL DEFAULT 0.00,    -- valor mínimo do carrinho
  `validade`  date DEFAULT NULL,                      -- NULL = sem data de validade
  `max_usos`  int(11) DEFAULT NULL,                   -- NULL = ilimitado
  `usos`      int(11) NOT NULL DEFAULT 0,
  `ativo`     tinyint(1) NOT NULL DEFAULT 1,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cupons_codigo` (`codigo`),
  CONSTRAINT `ck_cupons_valor`    CHECK (`valor` > 0),
  CONSTRAINT `ck_cupons_minimo`   CHECK (`minimo` >= 0),
  CONSTRAINT `ck_cupons_usos`     CHECK (`usos` >= 0),
  CONSTRAINT `ck_cupons_max_usos` CHECK (`max_usos` IS NULL OR `max_usos` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Pedidos. Pagamento simulado (padrão): Pix aprovado na hora. Modo manual: Pix ou boleto, confirmados pelo
-- administrador no painel. A loja não usa API de pagamento e nunca guarda número nem CVV de cartão.
-- ---------------------------------------------------------------------
CREATE TABLE `finalizar_pedido` (
  `id`               int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario`       int(11) NOT NULL,
  `id_carrinho`      int(11) DEFAULT NULL,
  `nome`             varchar(120) NOT NULL,
  `cpf`              varchar(14) NOT NULL,
  `email`            varchar(100) NOT NULL,
  `telefone`         varchar(20) NOT NULL,
  `cep`              varchar(9) NOT NULL,
  `estado`           char(2) NOT NULL,
  `cidade`           varchar(100) NOT NULL,
  `bairro`           varchar(100) NOT NULL,
  `rua`              varchar(255) NOT NULL,
  `numero`           varchar(20) NOT NULL,
  `complemento`      varchar(255) DEFAULT NULL,
  `entrega`          varchar(20) NOT NULL,            -- PAC / SEDEX
  `pagamento`        varchar(50) NOT NULL DEFAULT 'Pix',      -- forma escolhida: Pix, Cartao ou Boleto (ver FORMAS_PAGAMENTO)
  `subtotal`         decimal(10,2) NOT NULL DEFAULT 0.00,
  `desconto`         decimal(10,2) NOT NULL DEFAULT 0.00,
  `cupom`            varchar(30) DEFAULT NULL,
  `frete`            decimal(10,2) NOT NULL DEFAULT 0.00,
  `total`            decimal(10,2) NOT NULL,
  `status_pagamento` varchar(20) NOT NULL DEFAULT 'pendente',   -- ver STATUS_PAGAMENTO em config/loja.php
  `status`           varchar(30) NOT NULL DEFAULT 'Recebido',   -- andamento da entrega (depois de pago)
  `codigo_rastreio`  varchar(40) DEFAULT NULL,
  `estoque_baixado`  tinyint(1) NOT NULL DEFAULT 0,  -- 1 = estoque reservado/baixado para este pedido
  `data_hora`        datetime NOT NULL DEFAULT current_timestamp(),
  `atualizado_em`    datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pedido_usuario` (`id_usuario`),
  KEY `idx_pedido_status` (`status_pagamento`, `data_hora`),
  KEY `idx_pedido_carrinho` (`id_carrinho`),
  -- RESTRICT: não deixa apagar um cliente que tem pedidos (o histórico de vendas precisa ficar)
  CONSTRAINT `fk_pedido_usuario`  FOREIGN KEY (`id_usuario`)  REFERENCES `usuarios` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pedido_carrinho` FOREIGN KEY (`id_carrinho`) REFERENCES `carrinho` (`id`) ON DELETE SET NULL,
  CONSTRAINT `ck_pedido_valores`  CHECK (`subtotal` >= 0 AND `desconto` >= 0 AND `frete` >= 0 AND `total` >= 0),
  -- mesmos valores de STATUS_PAGAMENTO e STATUS_ENTREGA em config/loja.php
  CONSTRAINT `ck_pedido_status_pagamento` CHECK (`status_pagamento` IN ('pendente','aprovado','recusado','cancelado','expirado','reembolsado','erro','legado')),
  CONSTRAINT `ck_pedido_status` CHECK (`status` IN ('Recebido','Em preparação','Enviado','Entregue','Cancelado'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Foto dos itens no momento da compra (nome e preço não mudam se o produto for editado depois)
CREATE TABLE `pedido_itens` (
  `id`             int(11) NOT NULL AUTO_INCREMENT,
  `id_pedido`      int(11) NOT NULL,
  `id_peca`        int(11) NOT NULL,
  `nome`           varchar(120) NOT NULL,
  `preco_unitario` decimal(10,2) NOT NULL,
  `quantidade`     int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pedido_itens_pedido` (`id_pedido`),
  KEY `idx_pedido_itens_peca` (`id_peca`),
  CONSTRAINT `fk_pedido_itens_pedido` FOREIGN KEY (`id_pedido`) REFERENCES `finalizar_pedido` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pedido_itens_peca`   FOREIGN KEY (`id_peca`)   REFERENCES `pecas` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `ck_pedido_itens_valores` CHECK (`quantidade` > 0 AND `preco_unitario` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Avaliações (qualquer cliente logado; quem comprou e pagou ganha o selo "Compra verificada", calculado pelos pedidos)
-- ---------------------------------------------------------------------
CREATE TABLE `avaliacoes` (
  `id`         int(11) NOT NULL AUTO_INCREMENT,
  `id_peca`    int(11) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  `nota`       tinyint(4) NOT NULL,
  `comentario` varchar(500) DEFAULT NULL,
  `criado_em`  datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_avaliacao_usuario_peca` (`id_peca`, `id_usuario`),
  KEY `fk_avaliacao_usuario` (`id_usuario`),
  CONSTRAINT `fk_avaliacao_peca`    FOREIGN KEY (`id_peca`)    REFERENCES `pecas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_avaliacao_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ck_avaliacao_nota` CHECK (`nota` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Fornecedores (painel admin)
-- ---------------------------------------------------------------------
CREATE TABLE `fornecedores` (
  `id`        int(11) NOT NULL AUTO_INCREMENT,
  `nome`      varchar(120) NOT NULL,
  `email`     varchar(120) NOT NULL,
  `categoria` varchar(120) DEFAULT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---------------------------------------------------------------------
-- Segurança: tentativas de login (contra força bruta), códigos por e-mail e navegadores confiáveis
-- ---------------------------------------------------------------------
CREATE TABLE `login_tentativas` (
  `id`        int(11) NOT NULL AUTO_INCREMENT,
  `email`     varchar(100) NOT NULL,
  `ip`        varchar(45) NOT NULL,
  `criado_em` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_login_email` (`email`, `criado_em`),
  KEY `idx_login_ip` (`ip`, `criado_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Códigos de 6 dígitos enviados por e-mail ("esqueci minha senha" e verificação em duas etapas do login)
CREATE TABLE `codigos_verificacao` (
  `id`          int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario`  int(11) NOT NULL,
  `finalidade`  enum('senha','login') NOT NULL DEFAULT 'senha',  -- senha = esqueci minha senha; login = verificação em duas etapas
  `codigo_hash` varchar(255) NOT NULL,               -- só o hash do código (password_hash), nunca o código em si
  `tentativas`  tinyint(4) NOT NULL DEFAULT 0,       -- códigos errados digitados (CHECK abaixo)
  `expira_em`   datetime NOT NULL,
  `usado_em`    datetime DEFAULT NULL,
  `criado_em`   datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_codigo_usuario` (`id_usuario`, `finalidade`, `criado_em`),
  CONSTRAINT `fk_codigo_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE,
  CONSTRAINT `ck_codigo_tentativas` CHECK (`tentativas` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Navegadores em que a pessoa marcou "Confiar neste navegador por 30 dias" (verificação em duas etapas):
-- nesses navegadores o login pede só e-mail e senha, sem o código. Trocar a senha apaga todos.
CREATE TABLE `dispositivos_confiaveis` (
  `id`          int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario`  int(11) NOT NULL,
  `token_hash`  char(64) NOT NULL,                   -- SHA-256 do token guardado no cookie (nunca o token em si)
  `expira_em`   datetime NOT NULL,
  `criado_em`   datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_dispositivo_token` (`token_hash`),
  KEY `idx_dispositivo_usuario` (`id_usuario`, `expira_em`),
  CONSTRAINT `fk_dispositivo_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET FOREIGN_KEY_CHECKS = 1;


-- Chat de atendimento (botão flutuante da loja <-> seção Atendimento do painel admin)
CREATE TABLE chat_conversas (
  id                 int(11) NOT NULL AUTO_INCREMENT,
  id_usuario         int(11) DEFAULT NULL,
  nome               varchar(100) NOT NULL,
  email              varchar(100) NOT NULL,
  status             enum('aberta','encerrada') NOT NULL DEFAULT 'aberta',
  atendimento        enum('ia','humano') NOT NULL DEFAULT 'humano',   -- ia = o assistente (Gemini) responde; humano = o admin
  nao_lidas_admin    int(11) NOT NULL DEFAULT 0,
  nao_lidas_cliente  int(11) NOT NULL DEFAULT 0,
  pagina             varchar(200) DEFAULT NULL,
  criado_em          datetime NOT NULL DEFAULT current_timestamp(),
  atualizado_em      datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_chat_usuario (id_usuario),
  KEY idx_chat_status (status, atualizado_em),
  CONSTRAINT fk_chat_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE chat_mensagens (
  id           int(11) NOT NULL AUTO_INCREMENT,
  id_conversa  int(11) NOT NULL,
  autor        enum('cliente','admin','ia') NOT NULL,          -- ia = resposta do assistente de IA
  texto        varchar(1000) NOT NULL,
  criado_em    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY idx_chat_msg_conversa (id_conversa, id),
  CONSTRAINT fk_chat_msg_conversa FOREIGN KEY (id_conversa) REFERENCES chat_conversas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
--  DADOS DE EXEMPLO
-- =====================================================================

-- Senhas: Admin@123 e Cliente@123 (guardadas como hash bcrypt)
INSERT INTO `usuarios` (`id`, `nome`, `email`, `senha`, `nivel`, `criado_em`) VALUES
(1, 'Administrador', 'admin@example.com', '$2y$10$yVwuBmcQc8fLlXxWQcgfYe2LQqg9zeT5./GOMnm.WHnZdgoNLvfcu', 'admin',   NOW() - INTERVAL 200 DAY),
(2, 'Cliente Demo', 'cliente@example.com',    '$2y$10$ccbfCPkjfn67U/WxIsZPCea1.5Vc/GVMLHHQ4h6cuNjXGLJTcOVvK', 'usuario', NOW() - INTERVAL 160 DAY);

INSERT INTO `pecas` (`id`, `nome`, `categoria`, `fabricante`, `preco`, `preco_antigo`, `estoque`, `descricao`, `specs`) VALUES
-- Processadores
(1,  'AMD Ryzen 5 5600 3.5GHz',            'Processador',    'AMD',      749.90,  NULL,    15, '6 núcleos, 12 threads, até 4.4GHz, soquete AM4.', 'socket=AM4;watt=65'),
(2,  'AMD Ryzen 7 5700 3.7GHz',            'Processador',    'AMD',     1149.90, 1299.90,  8, '8 núcleos, 16 threads, até 4.6GHz, cache 20MB, soquete AM4.', 'socket=AM4;watt=65'),
(3,  'AMD Ryzen 7 5800X',                  'Processador',    'AMD',     1299.90,  NULL,    12, '8 núcleos, 16 threads, até 4.7GHz, soquete AM4.', 'socket=AM4;watt=105'),
(4,  'AMD Ryzen 5 7600',                   'Processador',    'AMD',     1299.90,  NULL,    10, '6 núcleos, 12 threads, até 5.1GHz, soquete AM5 (DDR5).', 'socket=AM5;watt=65'),
(5,  'Intel Core i5-12400F',               'Processador',    'Intel',   1099.90,  NULL,    15, '6 núcleos, 12 threads, até 4.4GHz, soquete LGA1700.', 'socket=LGA1700;watt=65'),
(6,  'Intel Core i7-12700K',               'Processador',    'Intel',   1599.90,  NULL,     4, '12 núcleos, 20 threads, até 5.0GHz, soquete LGA1700.', 'socket=LGA1700;watt=125'),
-- Placas-mãe
(7,  'ASUS Prime B450M-A II',                   'Placa-mãe',      'ASUS',     499.90,  NULL,    15, 'Placa-mãe AM4 com DDR4, formato mATX.', 'socket=AM4;ram=DDR4;form=mATX;watt=100'),
(8,  'MSI B550 Gaming WiFi 6E',                    'Placa-mãe',      'MSI',      699.90,  NULL,    15, 'Placa-mãe AM4 com DDR4, formato ATX.', 'socket=AM4;ram=DDR4;form=ATX;watt=120'),
(9,  'ASRock B550M-ITX/ac',                'Placa-mãe',      'ASRock',   899.90,  NULL,     6, 'Placa-mãe AM4 compacta com Wi-Fi, DDR4, formato Mini-ITX.', 'socket=AM4;ram=DDR4;form=ITX;watt=90'),
(10, 'Gigabyte H610M K DDR4',                     'Placa-mãe',      'Gigabyte', 549.90,  NULL,    15, 'Placa-mãe LGA1700 com DDR4, formato mATX.', 'socket=LGA1700;ram=DDR4;form=mATX;watt=100'),
(11, 'ASUS Prime B660-Plus D4',                  'Placa-mãe',      'ASUS',      799.90,  NULL,    15, 'Placa-mãe LGA1700 com DDR4, formato ATX.', 'socket=LGA1700;ram=DDR4;form=ATX;watt=130'),
(12, 'ASUS TUF Gaming B650M-Plus',                'Placa-mãe',      'ASUS',    1199.90,  NULL,     7, 'Placa-mãe AM5 com DDR5 e PCIe 5.0, formato mATX.', 'socket=AM5;ram=DDR5;form=mATX;watt=110'),
-- Memórias
(13, 'Kingston Fury Beast 8GB DDR4 3200MHz',     'Memória RAM',    'Kingston', 139.90,  NULL,    20, '8GB DDR4 3200MHz.', 'ram=DDR4;cap=8'),
(14, 'Kingston Fury Beast 16GB DDR4 3200MHz',    'Memória RAM',    'Kingston', 279.90,  NULL,    20, 'Kit 16GB DDR4 3200MHz.', 'ram=DDR4;cap=16'),
(15, 'Corsair Vengeance LPX 32GB (2x16GB) DDR4 3200MHz',        'Memória RAM',    'Corsair',  499.90,  NULL,    10, '32GB DDR4 para multitarefa pesada.', 'ram=DDR4;cap=32'),
(16, 'Kingston Fury Beast 16GB DDR5 5600MHz',    'Memória RAM',    'Kingston', 329.90,  NULL,    12, '16GB DDR5 para plataformas novas.', 'ram=DDR5;cap=16'),
(17, 'Kingston Fury Beast 32GB (2x16GB) DDR5 6000MHz',      'Memória RAM',    'Kingston', 649.90,  749.90,   5, 'Kit 2x16GB DDR5 6000MHz.', 'ram=DDR5;cap=32'),
-- Placas de vídeo
(18, 'AMD Radeon RX 6600 8GB',             'Placa de vídeo', 'AMD',     1399.90,  NULL,    10, '8GB GDDR6, ótima para 1080p.', 'watt=132'),
(19, 'ASUS Dual GeForce RTX 4060 8GB',        'Placa de vídeo', 'ASUS',  1899.90, 2199.90, 15, '8GB GDDR6, DLSS 3, ótima para 1080p/1440p.', 'watt=115'),
(20, 'Zotac GeForce RTX 3060 Twin Edge 12GB',       'Placa de vídeo', 'Zotac',  1399.90, 1699.90,  3, '12GB GDDR6, muito custo-benefício.', 'watt=170'),
(21, 'ASUS Dual GeForce RTX 4070 12GB',       'Placa de vídeo', 'ASUS',  3499.90,  NULL,     6, '12GB GDDR6X para 1440p com folga.', 'watt=200'),
(22, 'AMD Radeon RX 7800 XT 16GB',         'Placa de vídeo', 'AMD',     3299.90,  NULL,     0, '16GB GDDR6 para 1440p em ultra.', 'watt=263'),
-- Armazenamento
(23, 'SSD NVMe Kingston NV2 500GB',        'Armazenamento',  'Kingston', 297.90,  349.90, 25, 'SSD NVMe M.2 500GB.', NULL),
(24, 'SSD NVMe Kingston NV2 1TB',          'Armazenamento',  'Kingston', 499.90,  NULL,    25, 'SSD NVMe M.2 1TB.', NULL),
(25, 'SSD NVMe Kingston NV2 2TB',          'Armazenamento',  'Kingston', 799.90,  NULL,    10, 'SSD NVMe M.2 2TB.', NULL),
(26, 'HD Seagate BarraCuda 1TB',           'Armazenamento',  'Seagate',  279.90,  NULL,    10, 'HD 3,5" 7200RPM para arquivos.', NULL),
-- Fontes
(27, 'Fonte Corsair CX550 550W 80 Plus Bronze',  'Fonte',          'Corsair',  329.90,  NULL,    15, '550W certificada 80 Plus Bronze.', 'watt=550'),
(28, 'Fonte Corsair CX650 650W 80 Plus Bronze',  'Fonte',          'Corsair',  429.90,  NULL,    15, '650W certificada 80 Plus Bronze.', 'watt=650'),
(29, 'Fonte Corsair RM750e 750W 80 Plus Gold',    'Fonte',          'Corsair',  549.90,  NULL,    10, '750W certificada 80 Plus Gold.', 'watt=750'),
(30, 'Fonte Corsair RM850e 850W 80 Plus Gold Branca',    'Fonte',          'Corsair',  699.90,  NULL,     8, '850W certificada 80 Plus Gold.', 'watt=850'),
-- Gabinetes
(31, 'Gabinete Redragon Eternal CA-612B ATX',    'Gabinete',       'Redragon', 299.90,  NULL,    15, 'Mid Tower com suporte a placas ATX, mATX e ITX.', 'form=ATX'),
(32, 'Gabinete Redragon Aeroglass CA-602B ATX',      'Gabinete',       'Redragon', 399.90,  NULL,    15, 'Painel frontal em malha para melhor fluxo de ar.', 'form=ATX'),
(33, 'Gabinete Redragon Wideload Mini Lite mATX',             'Gabinete',       'Redragon', 349.90,  NULL,    10, 'Compacto para placas mATX e ITX.', 'form=mATX'),
(34, 'Gabinete Cooler Master MasterBox NR200 ITX',   'Gabinete',       'Cooler Master', 459.90, NULL, 5, 'Gabinete pequeno para placas Mini-ITX.', 'form=ITX'),
-- Refrigeração
(35, 'Cooler para CPU DeepCool AK400 120mm',              'Refrigeração',   'DeepCool', 149.90,  179.90, 20, 'Air cooler com 4 heatpipes, compatível com AM4/AM5/LGA1700.', NULL),
(36, 'Water Cooler Rise Mode Black 240mm ARGB',            'Refrigeração',   'Rise Mode',449.90,  NULL,    8, 'Water cooler 240mm com iluminação ARGB.', NULL),
-- Monitores
(37, 'Monitor LG 24MS500-B 24" Full HD 100Hz IPS',   'Monitor',        'LG',       719.90,  899.90, 12, 'Painel IPS 24 polegadas, 100Hz.', NULL),
(38, 'Monitor Samsung Odyssey G5 27" QHD 165Hz',      'Monitor',        'Samsung', 1599.90,  NULL,     6, 'Painel VA 27 polegadas, 2560x1440, 165Hz.', NULL),
-- Periféricos
(39, 'Teclado mecânico Redragon Fizz+ 60%',      'Periférico',     'Redragon', 263.90,  299.90, 18, 'Teclado mecânico 60% com switches lineares.', NULL),
(40, 'Mouse gamer Logitech G203 Lightsync',          'Periférico',     'Logitech', 149.90,  NULL,    25, 'Sensor de 8.000 DPI, iluminação RGB.', NULL),
(41, 'Headset gamer HyperX Cloud Stinger 2', 'Periférico',     'HyperX',   249.90,  299.90, 14, 'Headset leve com microfone com cancelamento de ruído.', NULL),
(42, 'Mousepad Redragon Flick XL P032 90x40cm',                  'Periférico',     'Redragon',  79.90,  NULL,     2, 'Mousepad 90x40cm com base emborrachada.', NULL);

-- Fotos do catálogo (ilustrações em img/catalogo/). Troque pelo painel admin quando quiser.
UPDATE `pecas` SET `imagem` = CASE `id`
  WHEN 1 THEN 'img/catalogo/01-amd-ryzen-5-5600-3-5ghz.webp'
  WHEN 2 THEN 'img/catalogo/02-amd-ryzen-7-5700-3-7ghz.jpg'
  WHEN 3 THEN 'img/catalogo/03-amd-ryzen-7-5800x.jpg'
  WHEN 4 THEN 'img/catalogo/04-amd-ryzen-5-7600.jpg'
  WHEN 5 THEN 'img/catalogo/05-intel-core-i5-12400f.jpg'
  WHEN 6 THEN 'img/catalogo/06-intel-core-i7-12700k.jpg'
  WHEN 7 THEN 'img/catalogo/07-asus-prime-b450m.jpg'
  WHEN 8 THEN 'img/catalogo/08-msi-b550-gaming.jpg'
  WHEN 9 THEN 'img/catalogo/09-asrock-b550m-itx-ac.jpg'
  WHEN 10 THEN 'img/catalogo/10-gigabyte-h610m.jpg'
  WHEN 11 THEN 'img/catalogo/11-msi-b660-tomahawk.jpg'
  WHEN 12 THEN 'img/catalogo/12-asus-tuf-b650m-plus.jpg'
  WHEN 13 THEN 'img/catalogo/13-kingston-fury-8gb-ddr4-3200mhz.jpg'
  WHEN 14 THEN 'img/catalogo/14-kingston-fury-16gb-ddr4-3200mhz.jpg'
  WHEN 15 THEN 'img/catalogo/15-corsair-vengeance-32gb-ddr4.jpg'
  WHEN 16 THEN 'img/catalogo/16-kingston-fury-16gb-ddr5-5600mhz.jpg'
  WHEN 17 THEN 'img/catalogo/17-kingston-fury-beast-32gb-ddr5.jpg'
  WHEN 18 THEN 'img/catalogo/18-amd-radeon-rx-6600-8gb.jpg'
  WHEN 19 THEN 'img/catalogo/19-nvidia-geforce-rtx-4060-8gb.jpg'
  WHEN 20 THEN 'img/catalogo/20-nvidia-geforce-rtx-3060-12gb.jpg'
  WHEN 21 THEN 'img/catalogo/21-nvidia-geforce-rtx-4070-12gb.jpg'
  WHEN 22 THEN 'img/catalogo/22-amd-radeon-rx-7800-xt-16gb.jpg'
  WHEN 23 THEN 'img/catalogo/23-ssd-nvme-kingston-nv2-500gb.jpg'
  WHEN 24 THEN 'img/catalogo/24-ssd-nvme-kingston-nv2-1tb.jpg'
  WHEN 25 THEN 'img/catalogo/25-ssd-nvme-kingston-nv2-2tb.jpg'
  WHEN 26 THEN 'img/catalogo/26-hd-seagate-barracuda-1tb.jpg'
  WHEN 27 THEN 'img/catalogo/27-fonte-corsair-550w-80-plus-bronze.jpg'
  WHEN 28 THEN 'img/catalogo/28-fonte-corsair-650w-80-plus-bronze.jpg'
  WHEN 29 THEN 'img/catalogo/29-fonte-corsair-750w-80-plus-gold.jpg'
  WHEN 30 THEN 'img/catalogo/30-fonte-corsair-850w-80-plus-gold.jpg'
  WHEN 31 THEN 'img/catalogo/31-gabinete-redragon-mid-tower-atx.jpg'
  WHEN 32 THEN 'img/catalogo/32-gabinete-redragon-airflow-atx.jpg'
  WHEN 33 THEN 'img/catalogo/33-gabinete-compacto-matx.jpg'
  WHEN 34 THEN 'img/catalogo/34-gabinete-cooler-master-nr200-itx.jpg'
  WHEN 35 THEN 'img/catalogo/35-cooler-para-cpu-120mm.jpg'
  WHEN 36 THEN 'img/catalogo/36-water-cooler-240mm-argb.jpg'
  WHEN 37 THEN 'img/catalogo/37-monitor-lg-24-full-hd-100hz-ips.jpg'
  WHEN 38 THEN 'img/catalogo/38-monitor-samsung-27-qhd-165hz.jpg'
  WHEN 39 THEN 'img/catalogo/39-teclado-mecanico-compacto-60.jpg'
  WHEN 40 THEN 'img/catalogo/40-mouse-gamer-logitech-g203.jpg'
  WHEN 41 THEN 'img/catalogo/41-headset-gamer-hyperx-cloud-stinger.jpg'
  WHEN 42 THEN 'img/catalogo/42-mousepad-gamer-xl.jpg'
END WHERE `id` BETWEEN 1 AND 42;

-- Oferta da semana inicial (o administrador troca em Painel > Ofertas)
UPDATE `pecas` SET `oferta_semana` = 1 WHERE `id` = 19;

INSERT INTO `carrinho` (`id`, `id_usuario`) VALUES (1, 2);

INSERT INTO `cupons` (`codigo`, `tipo`, `valor`, `minimo`, `validade`, `max_usos`) VALUES
('BEMVINDO10', 'percentual', 10.00,   0.00, NULL, NULL),
('TECH50',     'valor',      50.00, 500.00, NULL, 100);

INSERT INTO `fornecedores` (`nome`, `email`, `categoria`) VALUES
('Distribuidora Alfa Hardware', 'vendas@alfahardware.com.br', 'Processadores e placas-mãe'),
('Beta Periféricos',            'contato@betaperifericos.com.br', 'Periféricos');

-- Pedidos de exemplo do Cliente Demo nos últimos meses (para o dashboard e os gráficos de relatório)
INSERT INTO `finalizar_pedido` (`id`, `id_usuario`, `id_carrinho`, `nome`, `cpf`, `email`, `telefone`, `cep`, `estado`, `cidade`, `bairro`, `rua`, `numero`, `entrega`, `pagamento`, `subtotal`, `desconto`, `cupom`, `frete`, `total`, `status_pagamento`, `status`, `codigo_rastreio`, `estoque_baixado`, `data_hora`) VALUES
(1, 2, 1, 'Cliente Demo',          '529.982.247-25', 'cliente@example.com',     '(11) 98765-4321', '01310-100', 'SP', 'São Paulo', 'Bela Vista', 'Avenida Paulista', '1000', 'SEDEX', 'Pix',    2259.50,   0.00, NULL,        49.00, 2308.50, 'aprovado', 'Entregue',      'BR123456789BR', 1, NOW() - INTERVAL 150 DAY),
(2, 2, 1, 'Cliente Demo',          '529.982.247-25', 'cliente@example.com',     '(21) 99876-5432', '20040-002', 'RJ', 'Rio de Janeiro', 'Centro', 'Rua da Assembleia', '10', 'PAC',   'Pix',               1899.90, 0.00, NULL, 29.00, 1928.90, 'aprovado', 'Entregue',      'BR223456789BR', 1, NOW() - INTERVAL 118 DAY),
(3, 2, 1, 'Cliente Demo',          '529.982.247-25', 'cliente@example.com',     '(11) 98765-4321', '01310-100', 'SP', 'São Paulo', 'Bela Vista', 'Avenida Paulista', '1000', 'PAC',   'Boleto', 1063.60, 106.36, 'BEMVINDO10', 29.00,  986.24, 'aprovado', 'Entregue',      'BR323456789BR', 1, NOW() - INTERVAL 85 DAY),
(4, 2, 1, 'Cliente Demo',          '529.982.247-25', 'cliente@example.com',     '(21) 99876-5432', '20040-002', 'RJ', 'Rio de Janeiro', 'Centro', 'Rua da Assembleia', '10', 'SEDEX', 'Pix',    3999.80,  50.00, 'TECH50',    49.00, 3998.80, 'aprovado', 'Entregue',      'BR423456789BR', 1, NOW() - INTERVAL 55 DAY),
(5, 2, 1, 'Cliente Demo',          '529.982.247-25', 'cliente@example.com',     '(11) 98765-4321', '01310-100', 'SP', 'São Paulo', 'Bela Vista', 'Avenida Paulista', '1000', 'PAC',   'Pix',     719.90,   0.00, NULL,        29.00,  748.90, 'aprovado', 'Enviado',       'BR523456789BR', 1, NOW() - INTERVAL 20 DAY),
(6, 2, 1, 'Cliente Demo',          '529.982.247-25', 'cliente@example.com',     '(21) 99876-5432', '20040-002', 'RJ', 'Rio de Janeiro', 'Centro', 'Rua da Assembleia', '10', 'SEDEX', 'Pix',               1647.70, 0.00, NULL, 49.00, 1696.70, 'aprovado', 'Em preparação', NULL, 1, NOW() - INTERVAL 3 DAY);

INSERT INTO `pedido_itens` (`id_pedido`, `id_peca`, `nome`, `preco_unitario`, `quantidade`) VALUES
(1, 1,  'AMD Ryzen 5 5600 3.5GHz',         749.90, 1),
(1, 7,  'ASUS Prime B450M',                499.90, 1),
(1, 14, 'Kingston Fury 16GB DDR4 3200MHz', 279.90, 1),
(1, 28, 'Fonte Corsair 650W 80 Plus Bronze', 429.90, 1),
(1, 31, 'Gabinete Redragon Mid Tower ATX', 299.90, 1),
(2, 19, 'NVIDIA GeForce RTX 4060 8GB',    1899.90, 1),
(3, 39, 'Teclado mecânico compacto 60%',   263.90, 1),
(3, 40, 'Mouse gamer Logitech G203',       149.90, 1),
(3, 24, 'SSD NVMe Kingston NV2 1TB',       499.90, 1),
(3, 35, 'Cooler para CPU 120mm',           149.90, 1),
(4, 21, 'NVIDIA GeForce RTX 4070 12GB',   3499.90, 1),
(4, 24, 'SSD NVMe Kingston NV2 1TB',       499.90, 1),
(5, 37, 'Monitor LG 24" Full HD 100Hz IPS', 719.90, 1),
(6, 5,  'Intel Core i5-12400F',           1099.90, 1),
(6, 41, 'Headset gamer HyperX Cloud Stinger', 249.90, 1),
(6, 23, 'SSD NVMe Kingston NV2 500GB',     297.90, 1);

INSERT INTO `avaliacoes` (`id_peca`, `id_usuario`, `nota`, `comentario`, `criado_em`) VALUES
(1,  2, 5, 'Ótimo custo-benefício, roda tudo que eu preciso e esquenta pouco.', NOW() - INTERVAL 140 DAY),
(19, 2, 5, 'Silenciosa e muito eficiente. Jogos em 1080p no ultra sem problema.', NOW() - INTERVAL 110 DAY),
(40, 2, 4, 'Mouse leve e preciso. Só achei o cabo um pouco duro.', NOW() - INTERVAL 80 DAY),
(37, 2, 5, 'Cores muito boas e os 100Hz fazem diferença.', NOW() - INTERVAL 15 DAY);
