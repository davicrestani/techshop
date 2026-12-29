<?php
declare(strict_types=1);

/* Valores de frete por tipo de entrega. Um só lugar: carrinho, checkout (tela) e dados-pedido.php (servidor) usam isto. */
const FRETES = ['PAC' => 29.00, 'SEDEX' => 49.00];
const FRETE_PRAZOS = ['PAC' => '6 a 10 dias úteis', 'SEDEX' => '2 a 4 dias úteis'];

function frete_valido(string $entrega): bool {
    return array_key_exists(strtoupper(trim($entrega)), FRETES);
}

function frete_valor(string $entrega): float {
    return FRETES[strtoupper(trim($entrega))] ?? 0.0;
}

function frete_minimo(): float {
    return (float)min(FRETES);
}
