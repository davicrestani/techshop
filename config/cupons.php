<?php
declare(strict_types=1);

/* Cupons de desconto. O cupom aplicado fica na sessão ($_SESSION['cupom']) e é sempre revalidado no servidor. */

function cupom_buscar(PDO $pdo, string $codigo): ?array {
    $q = $pdo->prepare('SELECT * FROM cupons WHERE codigo = ? LIMIT 1');
    $q->execute([strtoupper(trim($codigo))]);
    return $q->fetch() ?: null;
}

/**
 * Valida o cupom para um subtotal e calcula o desconto.
 * Retorna ['ok'=>bool, 'desconto'=>float, 'mensagem'=>string].
 */
function cupom_calcular(?array $c, float $subtotal, ?string $hoje = null): array {
    $hoje ??= date('Y-m-d');
    if (!$c || !(int)$c['ativo'])                          return ['ok' => false, 'desconto' => 0.0, 'mensagem' => 'Cupom inválido.'];
    if ($c['validade'] !== null && $c['validade'] < $hoje)  return ['ok' => false, 'desconto' => 0.0, 'mensagem' => 'Este cupom expirou.'];
    if ($c['max_usos'] !== null && (int)$c['usos'] >= (int)$c['max_usos'])
                                                            return ['ok' => false, 'desconto' => 0.0, 'mensagem' => 'Este cupom já atingiu o limite de usos.'];
    if ($subtotal < (float)$c['minimo'])
        return ['ok' => false, 'desconto' => 0.0, 'mensagem' => 'Este cupom vale para compras a partir de R$ ' . number_format((float)$c['minimo'], 2, ',', '.') . '.'];

    $desconto = $c['tipo'] === 'percentual'
        ? round($subtotal * (float)$c['valor'] / 100, 2)
        : (float)$c['valor'];
    $desconto = min($desconto, $subtotal);   // nunca deixa o produto sair de graça/negativo
    return ['ok' => true, 'desconto' => round($desconto, 2), 'mensagem' => 'Cupom ' . $c['codigo'] . ' aplicado.'];
}

/** Texto curto do benefício: "10% de desconto" ou "R$ 50,00 de desconto". */
function cupom_descricao(array $c): string {
    return $c['tipo'] === 'percentual'
        ? rtrim(rtrim(number_format((float)$c['valor'], 2, ',', ''), '0'), ',') . '% de desconto'
        : 'R$ ' . number_format((float)$c['valor'], 2, ',', '.') . ' de desconto';
}

/** Cupom da sessão já calculado para o subtotal informado (ou null se não houver / não valer mais). */
function cupom_da_sessao(PDO $pdo, float $subtotal): ?array {
    $codigo = (string)($_SESSION['cupom'] ?? '');
    if ($codigo === '') return null;
    $c = cupom_buscar($pdo, $codigo);
    $r = cupom_calcular($c, $subtotal);
    return ['codigo' => $codigo, 'cupom' => $c, 'descricao' => $c ? cupom_descricao($c) : ''] + $r;
}
