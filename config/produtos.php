<?php
declare(strict_types=1);
require_once __DIR__ . '/categorias.php';

/* Colunas lidas dos produtos + nota média das avaliações. */
const PRODUTO_SELECT = 'SELECT p.id, p.nome, p.categoria, p.fabricante, p.preco, p.preco_antigo, p.oferta_semana, p.estoque, p.descricao, p.imagem, p.specs, p.ativo,
        (SELECT ROUND(AVG(a.nota), 1) FROM avaliacoes a WHERE a.id_peca = p.id) AS nota_media,
        (SELECT COUNT(*) FROM avaliacoes a WHERE a.id_peca = p.id) AS total_avaliacoes
   FROM pecas p';

/** Acrescenta campos calculados: slug/grupo da categoria, oferta, % de desconto e imagem a exibir. */
function produto_enriquecer(array $p): array {
    $slug = categoria_slug($p['categoria'] ?? '');
    $p['id'] = (int)$p['id'];
    $p['estoque'] = (int)$p['estoque'];
    $p['ativo'] = (bool)(int)($p['ativo'] ?? 1);
    $p['categoria_slug'] = $slug;
    $p['grupo'] = $slug ? CATEGORIAS[$slug]['grupo'] : null;
    $velho = $p['preco_antigo'] !== null ? (float)$p['preco_antigo'] : 0.0;
    $novo = (float)$p['preco'];
    $p['em_oferta'] = $velho > $novo && $novo > 0;
    $p['desconto'] = $p['em_oferta'] ? (int)round((1 - $novo / $velho) * 100) : 0;
    if (!$p['em_oferta']) $p['preco_antigo'] = null;
    $p['oferta_semana'] = $p['em_oferta'] && (bool)(int)($p['oferta_semana'] ?? 0);
    $p['imagem_exibicao'] = produto_imagem($p);
    $p['nota_media'] = isset($p['nota_media']) && $p['nota_media'] !== null ? (float)$p['nota_media'] : null;
    $p['total_avaliacoes'] = (int)($p['total_avaliacoes'] ?? 0);
    return $p;
}

/** Busca um produto pelo id (ou null). $incluirInativos só para o admin. */
function produto_buscar(PDO $pdo, int $id, bool $incluirInativos = false): ?array {
    $q = $pdo->prepare(PRODUTO_SELECT . ' WHERE p.id = ?' . ($incluirInativos ? '' : ' AND p.ativo = 1'));
    $q->execute([$id]);
    $p = $q->fetch();
    return $p ? produto_enriquecer($p) : null;
}

/** O usuário comprou (e pagou) este produto? Só assim ele pode avaliar. */
function usuario_comprou(PDO $pdo, int $userId, int $produtoId): bool {
    $q = $pdo->prepare("SELECT 1 FROM pedido_itens i JOIN finalizar_pedido f ON f.id = i.id_pedido
                         WHERE f.id_usuario = ? AND i.id_peca = ? AND f.status_pagamento IN ('aprovado','legado') LIMIT 1");
    $q->execute([$userId, $produtoId]);
    return (bool)$q->fetchColumn();
}

/**
 * "Oferta da semana" (destaque grande da página inicial).
 * É o produto escolhido pelo administrador; se ele não escolheu nenhum (ou o escolhido saiu de oferta,
 * foi arquivado ou esgotou), a loja usa automaticamente a oferta com maior desconto.
 * Retorna ['produto' => array|null, 'automatica' => bool].
 */
function oferta_da_semana(PDO $pdo): array {
    $emOferta = 'p.ativo = 1 AND p.estoque > 0 AND p.preco_antigo IS NOT NULL AND p.preco_antigo > p.preco';
    $q = $pdo->query(PRODUTO_SELECT . " WHERE $emOferta AND p.oferta_semana = 1 LIMIT 1");
    if ($p = $q->fetch()) return ['produto' => produto_enriquecer($p), 'automatica' => false];
    $q = $pdo->query(PRODUTO_SELECT . " WHERE $emOferta ORDER BY (1 - p.preco / p.preco_antigo) DESC, p.id DESC LIMIT 1");
    $p = $q->fetch();
    return ['produto' => $p ? produto_enriquecer($p) : null, 'automatica' => true];
}
