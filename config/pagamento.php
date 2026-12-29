<?php
declare(strict_types=1);
require_once __DIR__ . '/loja.php';

/*
 * Formas de pagamento da loja. A TechShop não usa nenhuma API de pagamento.
 *
 *   PAGAMENTO_SIMULADO = true  (config/loja.php, o padrão)
 *       O cliente paga por Pix e o pagamento é aprovado na hora, sem cobrança (loja de demonstração).
 *       O pedido já chega ao painel do admin como "Pago". Cartão aparece como "Em desenvolvimento".
 *   PAGAMENTO_SIMULADO = false
 *       Modo manual: Pix ou boleto; o pedido fica "Aguardando pagamento" e o ADMIN confirma no painel
 *       (Pedidos > "Confirmar pagamento") quando o dinheiro cai.
 */

/** Pagamento simulado ligado? (config/loja.php) */
function pagamento_simulado(): bool {
    return PAGAMENTO_SIMULADO;
}

/** Formas de pagamento oferecidas no checkout (subconjunto de FORMAS_PAGAMENTO em config/loja.php). */
function formas_pagamento(): array {
    $chaves = pagamento_simulado() ? ['Pix'] : ['Pix', 'Boleto'];
    return array_intersect_key(FORMAS_PAGAMENTO, array_flip($chaves));
}
