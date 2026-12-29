<?php
// Aplica (POST {codigo}) ou remove (DELETE) o cupom do carrinho. O desconto é recalculado no servidor no checkout.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/cupons.php';
$userId = require_login();

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        unset($_SESSION['cupom']);
        respond(['ok' => true, 'message' => 'Cupom removido.']);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Método não permitido.'], 405);

    $codigo = strtoupper(trim((string)(body()['codigo'] ?? '')));
    if ($codigo === '' || !preg_match('/^[A-Z0-9_-]{2,30}$/', $codigo)) respond(['ok' => false, 'message' => 'Digite um código de cupom válido.'], 422);

    $q = $pdo->prepare('SELECT COALESCE(SUM(p.preco * ci.quantidade), 0) FROM carrinho_itens ci JOIN pecas p ON p.id = ci.id_peca WHERE ci.id_carrinho = ?');
    $q->execute([get_cart_id($pdo, $userId)]);
    $subtotal = (float)$q->fetchColumn();
    if ($subtotal <= 0) respond(['ok' => false, 'message' => 'Adicione produtos ao carrinho antes de usar um cupom.'], 422);

    $r = cupom_calcular(cupom_buscar($pdo, $codigo), $subtotal);
    if (!$r['ok']) respond(['ok' => false, 'message' => $r['mensagem']], 422);
    $_SESSION['cupom'] = $codigo;
    respond(['ok' => true, 'message' => $r['mensagem'], 'desconto' => $r['desconto']]);
} catch (Throwable $e) {
    error_log('dados-cupom: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'Não foi possível aplicar o cupom.'], 500);
}
