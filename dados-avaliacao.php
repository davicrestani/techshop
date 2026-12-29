<?php
// Cria ou atualiza a avaliação do cliente para um produto que ele comprou.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/produtos.php';
$userId = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$d = body();
$produtoId = (int)($d['produto_id'] ?? 0);
$nota = (int)($d['nota'] ?? 0);
$comentario = trim((string)($d['comentario'] ?? ''));
if ($nota < 1 || $nota > 5) respond(['ok' => false, 'message' => 'Escolha uma nota de 1 a 5 estrelas.'], 422);
if (mb_strlen($comentario) > 500) respond(['ok' => false, 'message' => 'O comentário pode ter no máximo 500 caracteres.'], 422);

try {
    $pdo = db();
    if (!usuario_comprou($pdo, $userId, $produtoId)) respond(['ok' => false, 'message' => 'Só quem comprou este produto pode avaliá-lo.'], 403);
    $pdo->prepare('INSERT INTO avaliacoes (id_peca, id_usuario, nota, comentario) VALUES (?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE nota = VALUES(nota), comentario = VALUES(comentario), criado_em = NOW()')
        ->execute([$produtoId, $userId, $nota, $comentario !== '' ? $comentario : null]);
    respond(['ok' => true, 'message' => 'Obrigado pela avaliação!']);
} catch (Throwable $e) {
    error_log('dados-avaliacao: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'Não foi possível salvar a avaliação.'], 500);
}
