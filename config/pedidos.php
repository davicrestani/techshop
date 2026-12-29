<?php
declare(strict_types=1);
require_once __DIR__ . '/loja.php';
require_once __DIR__ . '/email.php';

/*
 * Regras de estoque dos pedidos.
 *
 * O estoque é RESERVADO quando o cliente finaliza o pedido (dados-pedido.php), para que duas
 * pessoas não comprem a última unidade. Se o pagamento não for confirmado pelo administrador em
 * PEDIDO_EXPIRA_HORAS, ou se o pedido for cancelado, a reserva é devolvida ao estoque.
 * A coluna estoque_baixado indica se o pedido está segurando estoque (1) ou não (0).
 *
 * Todas as funções abaixo devem ser chamadas DENTRO de uma transação.
 */

/** Devolve ao estoque os itens de um pedido que estava com estoque reservado. */
function pedido_liberar_estoque(PDO $pdo, int $pedidoId): void {
    $q = $pdo->prepare('SELECT estoque_baixado FROM finalizar_pedido WHERE id = ? FOR UPDATE');
    $q->execute([$pedidoId]);
    if (!(int)$q->fetchColumn()) return;
    $it = $pdo->prepare('SELECT id_peca, quantidade FROM pedido_itens WHERE id_pedido = ?');
    $it->execute([$pedidoId]);
    $up = $pdo->prepare('UPDATE pecas SET estoque = estoque + ? WHERE id = ?');
    foreach ($it->fetchAll() as $row) $up->execute([(int)$row['quantidade'], (int)$row['id_peca']]);
    $pdo->prepare('UPDATE finalizar_pedido SET estoque_baixado = 0 WHERE id = ?')->execute([$pedidoId]);
}

/** Baixa o estoque de um pedido que não está segurando estoque (ex.: pagamento aprovado depois de expirar). */
function pedido_baixar_estoque(PDO $pdo, int $pedidoId): void {
    $it = $pdo->prepare('SELECT id_peca, quantidade FROM pedido_itens WHERE id_pedido = ?');
    $it->execute([$pedidoId]);
    $sel = $pdo->prepare('SELECT estoque FROM pecas WHERE id = ? FOR UPDATE');
    $up = $pdo->prepare('UPDATE pecas SET estoque = GREATEST(estoque - ?, 0) WHERE id = ?');
    foreach ($it->fetchAll() as $row) {
        $sel->execute([(int)$row['id_peca']]);
        if ((int)$sel->fetchColumn() < (int)$row['quantidade']) {
            error_log("Pedido {$pedidoId}: pago, mas o estoque do produto {$row['id_peca']} é insuficiente. Verificar com o cliente.");
        }
        $up->execute([(int)$row['quantidade'], (int)$row['id_peca']]);
    }
    $pdo->prepare('UPDATE finalizar_pedido SET estoque_baixado = 1 WHERE id = ?')->execute([$pedidoId]);
}

/** Muda o status de pagamento para cancelado/expirado e devolve a reserva de estoque. */
function pedido_cancelar(PDO $pdo, int $pedidoId, string $novoStatus = 'cancelado'): void {
    pedido_liberar_estoque($pdo, $pedidoId);
    $pdo->prepare("UPDATE finalizar_pedido SET status_pagamento = ? WHERE id = ? AND status_pagamento NOT IN ('aprovado','legado','reembolsado')")
        ->execute([$novoStatus, $pedidoId]);
}

/**
 * Cancela pedidos não pagos que passaram do prazo. Não há "cron" no XAMPP, então esta função
 * é chamada em pontos de uso frequente (checkout, painel admin, minha conta). É rápida.
 */
function pedidos_expirar(PDO $pdo): int {
    $q = $pdo->prepare("SELECT id FROM finalizar_pedido
                         WHERE status_pagamento IN ('pendente','recusado','erro')
                           AND data_hora < NOW() - INTERVAL ? HOUR");
    $q->execute([PEDIDO_EXPIRA_HORAS]);
    $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $pdo->beginTransaction();
        try {
            pedido_cancelar($pdo, (int)$id, 'expirado');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('pedidos_expirar: ' . $e->getMessage());
        }
    }
    return count($ids);
}

/** Tira do carrinho só os itens (e quantidades) que foram comprados neste pedido. */
function pedido_remover_do_carrinho(PDO $pdo, int $pedidoId, ?int $carrinhoId): void {
    if (!$carrinhoId) return;
    $it = $pdo->prepare('SELECT id_peca, quantidade FROM pedido_itens WHERE id_pedido = ?');
    $it->execute([$pedidoId]);
    // Primeiro apaga os itens comprados por inteiro e só depois diminui os que ainda sobram no carrinho.
    // (Subtrair até zero e apagar depois quebrava a regra CHECK quantidade > 0 da tabela no MariaDB.)
    $del = $pdo->prepare('DELETE FROM carrinho_itens WHERE id_carrinho = ? AND id_peca = ? AND quantidade <= ?');
    $up = $pdo->prepare('UPDATE carrinho_itens SET quantidade = quantidade - ? WHERE id_carrinho = ? AND id_peca = ? AND quantidade > ?');
    foreach ($it->fetchAll() as $row) {
        $qtd = (int)$row['quantidade'];
        $del->execute([$carrinhoId, (int)$row['id_peca'], $qtd]);
        $up->execute([$qtd, $carrinhoId, (int)$row['id_peca'], $qtd]);
    }
}

/** Itens de um pedido. */
function pedido_itens(PDO $pdo, int $pedidoId): array {
    $q = $pdo->prepare('SELECT i.id_peca, i.nome, i.preco_unitario, i.quantidade, (i.preco_unitario * i.quantidade) AS subtotal, p.imagem, p.categoria
                          FROM pedido_itens i LEFT JOIN pecas p ON p.id = i.id_peca WHERE i.id_pedido = ? ORDER BY i.id');
    $q->execute([$pedidoId]);
    return $q->fetchAll();
}

/**
 * O administrador confirma que recebeu o pagamento (Pix ou boleto). A loja não usa API de pagamento,
 * então esta é a única forma de um pedido virar "Pago".
 * Aceita pedidos aguardando pagamento ou que expiraram (pagamento que chegou atrasado).
 * Retorna null se deu certo ou a mensagem de erro.
 */
function pedido_confirmar_pagamento(PDO $pdo, int $pedidoId): ?string {
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT status_pagamento, estoque_baixado, cupom FROM finalizar_pedido WHERE id = ? FOR UPDATE');
        $q->execute([$pedidoId]);
        $o = $q->fetch();
        if (!$o) { $pdo->rollBack(); return 'Pedido não encontrado.'; }
        if (in_array($o['status_pagamento'], STATUS_PAGOS, true)) { $pdo->rollBack(); return 'Este pedido já está pago.'; }
        if (!in_array($o['status_pagamento'], ['pendente', 'expirado'], true)) {
            $pdo->rollBack();
            return 'Este pedido está ' . mb_strtolower(STATUS_PAGAMENTO[$o['status_pagamento']] ?? $o['status_pagamento']) . ' e não pode ser confirmado.';
        }
        // Pedido que expirou já devolveu o estoque: baixa de novo, porque o pagamento chegou.
        if (!(int)$o['estoque_baixado']) pedido_baixar_estoque($pdo, $pedidoId);
        $pdo->prepare("UPDATE finalizar_pedido SET status_pagamento = 'aprovado', status = 'Recebido' WHERE id = ?")->execute([$pedidoId]);
        if ($o['cupom']) $pdo->prepare('UPDATE cupons SET usos = usos + 1 WHERE codigo = ?')->execute([$o['cupom']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    try { email_pedido_aprovado($pdo, $pedidoId); } catch (Throwable $e) { error_log('email pedido: ' . $e->getMessage()); }
    return null;
}
