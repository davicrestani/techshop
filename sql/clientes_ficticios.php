<?php
declare(strict_types=1);
/*
 * Cadastra clientes FICTÍCIOS de demonstração: compras pagas (com baixa no estoque e uso de cupom),
 * avaliações dos produtos recebidos e conversas com o suporte já encerradas.
 *
 * Uso (pelo terminal, na pasta do projeto):   php sql/clientes_ficticios.php
 *
 * - Os nomes, CPFs, telefones e endereços são inventados; os e-mails usam o domínio example.com,
 *   reservado para exemplos (nenhum e-mail é enviado).
 * - Senha de todos: a mesma do cliente de demonstração (veja o LEIA-ME.txt).
 * - Pode rodar de novo: quem já existe (mesmo e-mail) é pulado.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__));
require 'config/database.php';
require 'config/loja.php';
require 'config/frete.php';
require 'config/validacao.php';

const SENHA_DEMO = 'Cliente@123';

$pdo = db();
$preco = [];
foreach ($pdo->query('SELECT id, nome, preco, estoque FROM pecas') as $p) $preco[(int)$p['id']] = $p;

/** CPF fictício válido a partir de 9 dígitos (calcula os verificadores). */
function cpf_ficticio(string $base): string {
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) $soma += (int)$base[$i] * (($t + 1) - $i);
        $base .= (string)(((10 * $soma) % 11) % 10);
    }
    return cpf_formatar($base);
}

$clientes = [
    ['Mariana Souza Lima',     'mariana.souza@example.com',   '2026-06-10 19:12:00', '418273650', '(48) 90000-1101', '88801-010', 'SC', 'Criciúma',      'Centro',          'Rua das Palmeiras',        '215', 'Apto 302'],
    ['Rafael Oliveira Santos', 'rafael.oliveira@example.com', '2026-07-18 21:40:00', '527381946', '(48) 90000-2202', '88015-200', 'SC', 'Florianópolis', 'Trindade',        'Rua dos Ipês',             '88',  null],
    ['Camila Ferreira Rocha',  'camila.ferreira@example.com', '2026-08-05 10:05:00', '639174285', '(51) 90000-3303', '90040-150', 'RS', 'Porto Alegre',  'Bom Fim',         'Avenida das Acácias',      '1040', 'Casa 2'],
    ['Lucas Martins Pereira',  'lucas.martins@example.com',   '2026-08-29 16:30:00', '742658193', '(41) 90000-4404', '80230-030', 'PR', 'Curitiba',      'Rebouças',        'Rua das Araucárias',       '377', null],
    ['Beatriz Almeida Costa',  'beatriz.almeida@example.com', '2026-10-14 08:50:00', '851936472', '(48) 90000-5505', '88701-100', 'SC', 'Tubarão',       'Vila Moema',      'Rua dos Girassóis',        '59',  'Bloco B'],
    ['Gabriel Ribeiro Alves',  'gabriel.ribeiro@example.com', '2026-10-28 13:15:00', '963847125', '(47) 90000-6606', '89201-300', 'SC', 'Joinville',     'América',         'Rua das Orquídeas',        '1290', null],
];

// pedidos: cliente, data, entrega, cupom, status, itens [id_peca => quantidade], data da última atualização
$pedidos = [
    [0, '2026-06-14 20:31:00', 'PAC',   null,         'Entregue',      [1 => 1, 7 => 1, 14 => 1, 18 => 1, 24 => 1, 27 => 1, 31 => 1], '2026-06-23 14:10:00'],
    [1, '2026-07-22 22:05:00', 'SEDEX', 'TECH50',     'Entregue',      [19 => 1, 37 => 1],                                             '2026-07-26 11:45:00'],
    [2, '2026-08-09 11:20:00', 'PAC',   'BEMVINDO10', 'Entregue',      [39 => 1, 40 => 1, 41 => 1],                                    '2026-08-18 16:00:00'],
    [3, '2026-09-05 17:48:00', 'SEDEX', null,         'Entregue',      [5 => 1, 10 => 1, 14 => 1, 20 => 1, 23 => 1, 28 => 1, 32 => 1, 35 => 1], '2026-09-09 10:30:00'],
    [0, '2026-10-03 09:15:00', 'PAC',   null,         'Entregue',      [40 => 1, 42 => 1],                                             '2026-10-11 15:20:00'],
    [4, '2026-10-20 19:02:00', 'PAC',   null,         'Entregue',      [25 => 1, 15 => 1],                                             '2026-10-29 12:05:00'],
    [5, '2026-11-02 14:40:00', 'SEDEX', null,         'Entregue',      [3 => 1, 8 => 1, 29 => 1],                                      '2026-11-06 09:50:00'],
    [5, '2026-11-12 21:10:00', 'SEDEX', 'BEMVINDO10', 'Enviado',       [22 => 1],                                                      '2026-11-13 10:15:00'],
    [1, '2026-11-18 18:25:00', 'PAC',   null,         'Enviado',       [41 => 1],                                                      '2026-11-19 09:40:00'],
    [3, '2026-11-21 10:05:00', 'SEDEX', null,         'Em preparação', [38 => 1],                                                      '2026-11-21 15:30:00'],
    [4, '2026-11-24 20:45:00', 'PAC',   null,         'Recebido',      [36 => 1],                                                      null],
    [0, '2026-11-25 12:10:00', 'PAC',   null,         'Recebido',      [37 => 1],                                                      null],
];

// avaliações: cliente, id_peca, nota, comentário, data (só de produtos comprados e já entregues)
$avaliacoes = [
    [0, 18, 5, 'Roda tudo o que eu jogo em Full HD no alto e fica bem silenciosa. Ótimo custo-benefício.', '2026-06-27 21:00:00'],
    [0, 1,  5, 'Processador frio e rápido, nem precisei trocar o cooler que vem na caixa.', '2026-06-27 21:05:00'],
    [0, 40, 4, 'Leve e preciso. Só achei o cabo um pouco duro no começo.', '2026-10-14 18:30:00'],
    [1, 19, 5, 'Chegou rápido pelo SEDEX e bem embalada. Consome pouca energia e esquenta pouco.', '2026-07-29 20:15:00'],
    [1, 37, 4, 'Imagem muito boa para o preço. O pé poderia ter ajuste de altura.', '2026-07-29 20:20:00'],
    [2, 39, 5, 'Teclado compacto e com ótimo toque. Libera muito espaço na mesa.', '2026-08-21 19:40:00'],
    [2, 41, 4, 'Muito confortável para usar por horas. O microfone capta um pouco de ruído de fundo.', '2026-08-21 19:45:00'],
    [3, 20, 5, 'Montei o PC com o Monte seu PC e tudo funcionou de primeira. Placa excelente.', '2026-09-14 22:10:00'],
    [3, 35, 5, 'Silencioso e mantém o processador frio mesmo em jogo.', '2026-09-14 22:12:00'],
    [3, 32, 4, 'Gabinete bonito e fácil de montar. Poderia vir com mais uma ventoinha.', '2026-09-14 22:15:00'],
    [4, 25, 5, 'Muito rápido, o Windows inicia em segundos.', '2026-11-01 10:00:00'],
    [5, 3,  4, 'Desempenho excelente, mas precisa de um cooler melhor porque não vem cooler na caixa.', '2026-11-10 23:00:00'],
    [5, 8,  5, 'Placa completa, com Wi-Fi 6E e bom acabamento. BIOS simples de usar.', '2026-11-10 23:05:00'],
];

// conversas encerradas: cliente, página, atendimento, [autor, texto, data]...
$conversas = [
    [0, 'minha-conta.php', 'humano', [
        ['cliente', 'Oi! Fiz um pedido ontem com as peças do meu PC. Como eu acompanho a entrega?', '2026-06-15 09:12:00'],
        ['admin',   'Olá, Mariana! Seu pedido já foi pago e está sendo separado. Assim que for enviado, o código de rastreio aparece em Minha conta, no detalhe do pedido.', '2026-06-15 09:20:00'],
        ['cliente', 'Perfeito, obrigada!', '2026-06-15 09:22:00'],
        ['admin',   'Por nada! Qualquer dúvida, é só chamar.', '2026-06-15 09:23:00'],
    ]],
    [1, 'techshop-carrinho.php', 'humano', [
        ['cliente', 'O cupom TECH50 não está funcionando no meu carrinho.', '2026-07-22 21:40:00'],
        ['admin',   'Oi, Rafael! O TECH50 dá R$ 50,00 de desconto em compras a partir de R$ 500,00. Seu carrinho estava abaixo desse valor; com a placa de vídeo e o monitor ele já vale.', '2026-07-22 21:48:00'],
        ['cliente', 'Agora foi! Valeu.', '2026-07-22 21:55:00'],
    ]],
    [2, 'minha-conta.php', 'humano', [
        ['cliente', 'O microfone do headset que comprei está muito baixo no computador.', '2026-08-19 14:02:00'],
        ['admin',   'Olá, Camila! No Windows, abra Configurações > Sistema > Som, escolha o headset como dispositivo de entrada e aumente o volume do microfone. Confira também se a chave de mudo do fio está desligada.', '2026-08-19 14:15:00'],
        ['cliente', 'Era a chave de mudo, que vergonha haha. Funcionou, obrigada!', '2026-08-19 14:30:00'],
        ['admin',   'Acontece! Bom proveito com o headset.', '2026-08-19 14:31:00'],
    ]],
    [3, 'monte-seu-pc.php', 'ia', [
        ['cliente', 'O Intel Core i5-12400F funciona na placa Gigabyte H610M K DDR4?', '2026-09-03 20:10:00'],
        ['ia',      "Funciona, sim! As duas usam o soquete LGA1700 e a placa aceita memória DDR4. Lembre que o i5-12400F não tem vídeo integrado, então você vai precisar de uma placa de vídeo:\n• Zotac GeForce RTX 3060 Twin Edge 12GB — R$ 1.399,90 — produto.php?id=20\n• AMD Radeon RX 6600 8GB — R$ 1.399,90 — produto.php?id=18", '2026-09-03 20:10:20'],
        ['cliente', 'Ótimo, vou montar com a RTX 3060. Obrigado!', '2026-09-03 20:12:00'],
        ['ia',      'Boa escolha! No Monte seu PC você confere a compatibilidade de todas as peças antes de finalizar.', '2026-09-03 20:12:15'],
    ]],
    [5, 'minha-conta.php', 'humano', [
        ['cliente', 'Qual o prazo de entrega da minha RX 7800 XT? Escolhi SEDEX.', '2026-11-13 08:30:00'],
        ['ia',      'Pelo SEDEX o prazo é de 2 a 4 dias úteis depois do envio. Para ver a situação exata do seu pedido, vou chamar um atendente.', '2026-11-13 08:30:15'],
        ['admin',   'Bom dia, Gabriel! Seu pedido foi enviado hoje cedo. O código de rastreio já está em Minha conta, no detalhe do pedido.', '2026-11-13 10:20:00'],
        ['cliente', 'Show, já vi aqui. Obrigado!', '2026-11-13 10:25:00'],
    ]],
    [4, 'minha-conta.php', 'humano', [
        ['cliente', 'Oi! Comprei o water cooler ontem à noite. Quando ele sai para entrega?', '2026-11-25 09:05:00'],
        ['ia',      'O pagamento do seu pedido já foi aprovado. Para saber a previsão de envio, vou chamar um atendente.', '2026-11-25 09:05:12'],
        ['admin',   'Bom dia, Beatriz! Seu pedido está na fila de separação e deve ser enviado em até 2 dias úteis. Quando sair, o código de rastreio aparece em Minha conta.', '2026-11-25 09:40:00'],
        ['cliente', 'Combinado, obrigada!', '2026-11-25 09:42:00'],
    ]],
];

$hash = password_hash(SENHA_DEMO, PASSWORD_DEFAULT);
$ids = [];
$pdo->beginTransaction();
try {
    foreach ($clientes as $i => $c) {
        $q = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?'); $q->execute([$c[1]]);
        if ($q->fetchColumn()) { echo "pulado (já existe): {$c[1]}\n"; $ids[$i] = null; continue; }
        $pdo->prepare("INSERT INTO usuarios (nome, email, senha, nivel, criado_em) VALUES (?, ?, ?, 'usuario', ?)")->execute([$c[0], $c[1], $hash, $c[2]]);
        $ids[$i] = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO carrinho (id_usuario) VALUES (?)')->execute([$ids[$i]]);
        echo "cliente: {$c[0]} (id {$ids[$i]})\n";
    }
    $cupons = [];
    foreach ($pdo->query('SELECT codigo, tipo, valor, minimo FROM cupons') as $cp) $cupons[$cp['codigo']] = $cp;
    foreach ($pedidos as $n => [$ci, $data, $entrega, $cupom, $status, $itens, $atualizado]) {
        if (!$ids[$ci]) continue;
        $c = $clientes[$ci];
        $subtotal = 0.0;
        foreach ($itens as $pid => $qtd) {
            if ((int)$preco[$pid]['estoque'] < $qtd) throw new RuntimeException('Sem estoque: ' . $preco[$pid]['nome']);
            $subtotal += round((float)$preco[$pid]['preco'] * $qtd, 2);
        }
        $desconto = 0.0;
        if ($cupom) {
            $cp = $cupons[$cupom];
            if ($subtotal < (float)$cp['minimo']) throw new RuntimeException("Cupom $cupom abaixo do mínimo no pedido " . ($n + 1));
            $desconto = $cp['tipo'] === 'percentual' ? round($subtotal * (float)$cp['valor'] / 100, 2) : min((float)$cp['valor'], $subtotal);
        }
        $frete = frete_valor($entrega);
        $total = round($subtotal - $desconto + $frete, 2);
        $rastreio = in_array($status, ['Enviado', 'Entregue'], true) ? sprintf('%s%09dBR', $entrega === 'SEDEX' ? 'SX' : 'QB', 284917365 + $n * 1137) : null;
        $cart = (int)$pdo->query('SELECT id FROM carrinho WHERE id_usuario = ' . $ids[$ci])->fetchColumn();
        $pdo->prepare("INSERT INTO finalizar_pedido (id_usuario, id_carrinho, nome, cpf, email, telefone, cep, estado, cidade, bairro, rua, numero, complemento,
                         entrega, pagamento, subtotal, desconto, cupom, frete, total, status_pagamento, status, codigo_rastreio, estoque_baixado, data_hora, atualizado_em)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Pix',?,?,?,?,?,'aprovado',?,?,1,?,?)")
            ->execute([$ids[$ci], $cart, $c[0], cpf_ficticio($c[3]), $c[1], $c[4], $c[5], $c[6], $c[7], $c[8], $c[9], $c[10], $c[11],
                       $entrega, $subtotal, $desconto, $cupom, $frete, $total, $status, $rastreio, $data, $atualizado]);
        $oid = (int)$pdo->lastInsertId();
        foreach ($itens as $pid => $qtd) {
            $pdo->prepare('INSERT INTO pedido_itens (id_pedido, id_peca, nome, preco_unitario, quantidade) VALUES (?,?,?,?,?)')->execute([$oid, $pid, $preco[$pid]['nome'], $preco[$pid]['preco'], $qtd]);
            $pdo->prepare('UPDATE pecas SET estoque = estoque - ? WHERE id = ?')->execute([$qtd, $pid]);
            $preco[$pid]['estoque'] -= $qtd;
        }
        if ($cupom) $pdo->prepare('UPDATE cupons SET usos = usos + 1 WHERE codigo = ?')->execute([$cupom]);
        echo sprintf("pedido #%d: %s, %s, R$ %s (%s)\n", $oid, $c[0], $status, number_format($total, 2, ',', '.'), $cupom ?: 'sem cupom');
    }
    foreach ($avaliacoes as [$ci, $pid, $nota, $txt, $data]) {
        if (!$ids[$ci]) continue;
        $pdo->prepare('INSERT INTO avaliacoes (id_peca, id_usuario, nota, comentario, criado_em) VALUES (?,?,?,?,?)')->execute([$pid, $ids[$ci], $nota, $txt, $data]);
    }
    echo 'avaliações: ' . count($avaliacoes) . "\n";
    foreach ($conversas as [$ci, $pagina, $atendimento, $msgs]) {
        if (!$ids[$ci]) continue;
        $c = $clientes[$ci];
        $pdo->prepare("INSERT INTO chat_conversas (id_usuario, nome, email, status, atendimento, nao_lidas_admin, nao_lidas_cliente, pagina, criado_em, atualizado_em)
                       VALUES (?,?,?,'encerrada',?,0,0,?,?,?)")->execute([$ids[$ci], $c[0], $c[1], $atendimento, $pagina, $msgs[0][2], end($msgs)[2]]);
        $cid = (int)$pdo->lastInsertId();
        foreach ($msgs as [$autor, $texto, $data]) $pdo->prepare('INSERT INTO chat_mensagens (id_conversa, autor, texto, criado_em) VALUES (?,?,?,?)')->execute([$cid, $autor, $texto, $data]);
    }
    echo 'conversas encerradas: ' . count($conversas) . "\n";
    $pdo->commit();
    echo "pronto.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'ERRO (nada foi gravado): ' . $e->getMessage() . "\n");
    exit(1);
}
