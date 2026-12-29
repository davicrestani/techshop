<?php
/*
 * Finaliza a compra: cria o pedido a partir do carrinho REAL, com os preços do BANCO (nunca do navegador),
 * reserva o estoque e esvazia o carrinho.
 *   - Pagamento simulado (PAGAMENTO_SIMULADO em config/loja.php, o padrão): o pagamento é aprovado na hora,
 *     sem cobrança, e o pedido já chega ao admin como "Pago".
 *   - Modo manual: o pedido fica "Aguardando pagamento" e o administrador confirma no painel.
 * A loja não usa API de pagamento (veja config/pagamento.php).
 */
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/validacao.php';
require_once __DIR__ . '/config/cupons.php';
require_once __DIR__ . '/config/frete.php';
require_once __DIR__ . '/config/pedidos.php';

$userId = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);
if ((usuario_atual()['nivel'] ?? '') === 'admin') respond(['ok' => false, 'message' => 'Use uma conta de cliente para comprar.'], 403);

// ---------- 1) Validação dos dados ----------
$d = array_map(fn($v) => is_string($v) ? trim($v) : $v, body());
$campo = fn(string $k): string => (string)($d[$k] ?? '');
$erros = [];
if (mb_strlen($campo('nome')) < 5 || !str_contains($campo('nome'), ' ')) $erros['nome'] = 'Informe nome e sobrenome.';
if (!filter_var($campo('email'), FILTER_VALIDATE_EMAIL)) $erros['email'] = 'E-mail inválido.';
if (!cpf_valido($campo('cpf'))) $erros['cpf'] = 'CPF inválido.';
if (!telefone_valido($campo('telefone'))) $erros['telefone'] = 'Telefone com DDD inválido.';
if (!cep_valido($campo('cep'))) $erros['cep'] = 'CEP inválido.';
if (!uf_valida($campo('estado'))) $erros['estado'] = 'Escolha o estado.';
foreach (['cidade' => 'Cidade', 'bairro' => 'Bairro', 'rua' => 'Rua', 'numero' => 'Número'] as $k => $rotulo) {
    if ($campo($k) === '') $erros[$k] = $rotulo . ' é obrigatório.';
}
if (!frete_valido($campo('entrega'))) $erros['entrega'] = 'Escolha a forma de entrega.';
if (!isset(formas_pagamento()[$campo('pagamento')])) $erros['pagamento'] = 'Escolha a forma de pagamento.';
if ($erros) respond(['ok' => false, 'message' => reset($erros), 'erros' => $erros], 422);

$entrega = strtoupper($campo('entrega'));
$pdo = db();

try {
    pedidos_expirar($pdo);

    // ---------- 2) Pedido + reserva de estoque (tudo numa transação: ou dá tudo certo, ou nada muda) ----------
    $pdo->beginTransaction();
    $cartId = get_cart_id($pdo, $userId);
    $q = $pdo->prepare('SELECT ci.id_peca, ci.quantidade, p.nome, p.preco, p.estoque, p.ativo
                          FROM carrinho_itens ci JOIN pecas p ON p.id = ci.id_peca
                         WHERE ci.id_carrinho = ? ORDER BY ci.id FOR UPDATE');
    $q->execute([$cartId]);
    // O mesmo produto pode estar avulso e dentro de uma montagem do Monte seu PC: no pedido vira uma linha só.
    $items = [];
    foreach ($q->fetchAll() as $it) {
        $id = (int)$it['id_peca'];
        if (isset($items[$id])) $items[$id]['quantidade'] += (int)$it['quantidade'];
        else $items[$id] = ['quantidade' => (int)$it['quantidade']] + $it;
    }
    $items = array_values($items);
    if (!$items) { $pdo->rollBack(); respond(['ok' => false, 'message' => 'Seu carrinho está vazio.'], 422); }

    $subtotal = 0.0;
    foreach ($items as $it) {
        if (!(int)$it['ativo'] || (int)$it['estoque'] < (int)$it['quantidade']) {
            $pdo->rollBack();
            respond(['ok' => false, 'message' => 'Estoque insuficiente para "' . $it['nome'] . '". Ajuste a quantidade no carrinho.'], 422);
        }
        $subtotal += round((float)$it['preco'] * (int)$it['quantidade'], 2);
    }
    $subtotal = round($subtotal, 2);

    $cupom = cupom_da_sessao($pdo, $subtotal);
    if ($cupom && !$cupom['ok']) {
        unset($_SESSION['cupom']);
        $pdo->rollBack();
        respond(['ok' => false, 'message' => $cupom['mensagem'] . ' O cupom foi removido do carrinho.'], 422);
    }
    $desconto = $cupom ? (float)$cupom['desconto'] : 0.0;
    $frete = frete_valor($entrega);
    $total = round($subtotal - $desconto + $frete, 2);

    $pdo->prepare('INSERT INTO finalizar_pedido (id_usuario, id_carrinho, nome, cpf, email, telefone, cep, estado, cidade, bairro, rua, numero, complemento,
                                                 entrega, pagamento, subtotal, desconto, cupom, frete, total, status_pagamento, estoque_baixado)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,\'pendente\',1)')
        ->execute([
            $userId, $cartId, $campo('nome'), cpf_formatar($campo('cpf')), strtolower($campo('email')), $campo('telefone'),
            substr(so_digitos($campo('cep')), 0, 5) . '-' . substr(so_digitos($campo('cep')), 5), strtoupper($campo('estado')),
            $campo('cidade'), $campo('bairro'), $campo('rua'), $campo('numero'), $campo('complemento') ?: null,
            $entrega, $campo('pagamento'), $subtotal, $desconto, $cupom['codigo'] ?? null, $frete, $total,
        ]);
    $orderId = (int)$pdo->lastInsertId();

    $insItem = $pdo->prepare('INSERT INTO pedido_itens (id_pedido, id_peca, nome, preco_unitario, quantidade) VALUES (?,?,?,?,?)');
    $baixa = $pdo->prepare('UPDATE pecas SET estoque = estoque - ? WHERE id = ?');
    foreach ($items as $it) {
        $insItem->execute([$orderId, (int)$it['id_peca'], $it['nome'], (float)$it['preco'], (int)$it['quantidade']]);
        $baixa->execute([(int)$it['quantidade'], (int)$it['id_peca']]);   // reserva
    }
    pedido_remover_do_carrinho($pdo, $orderId, $cartId);   // os itens comprados saem do carrinho
    $pdo->commit();
    unset($_SESSION['cupom']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('dados-pedido: ' . $e->getMessage());
    $resposta = ['ok' => false, 'message' => 'Não foi possível finalizar o pedido. Tente novamente.'];
    respond($resposta, 500);
}

// ---------- 3) Pagamento ----------
$statusPagamento = 'pendente';

// Pagamento simulado: aprova na hora, do mesmo jeito que o admin confirmaria no painel
// (status "Pago", conta o uso do cupom e envia o e-mail "Pagamento confirmado").
if (pagamento_simulado()) {
    try {
        $erro = pedido_confirmar_pagamento($pdo, $orderId);
        if ($erro === null) $statusPagamento = 'aprovado';
        else error_log("dados-pedido (pagamento simulado do pedido {$orderId}): {$erro}");
    } catch (Throwable $e) {
        error_log("dados-pedido (pagamento simulado do pedido {$orderId}): " . $e->getMessage());
    }
}

// Pago na hora (simulado) já recebeu o e-mail "Pagamento confirmado"; no modo manual vai o "Pedido recebido".
if ($statusPagamento === 'pendente') {
    try { email_pedido_recebido($pdo, $orderId); } catch (Throwable $e) { error_log('email pedido recebido: ' . $e->getMessage()); }
}
respond(['ok' => true, 'pedido_id' => $orderId, 'total' => $total, 'status_pagamento' => $statusPagamento,
         'redirect' => 'pedido-confirmado.php?pedido=' . $orderId], 201);
