<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/categorias.php';
require_once __DIR__ . '/config/cupons.php';
require_once __DIR__ . '/config/frete.php';

$userId = require_login();
$pdo = db();

/**
 * Garante a coluna carrinho_itens.montagem (bancos criados antes desta versão não têm).
 * Faz o mesmo que sql/atualizar-montagem.sql, uma vez só, para ninguém precisar reimportar o banco.
 */
function carrinho_preparar_montagem(PDO $pdo): void {
    $q = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'carrinho_itens' AND COLUMN_NAME = 'montagem'");
    if ((int)$q->fetchColumn()) return;
    $pdo->exec("ALTER TABLE carrinho_itens ADD COLUMN montagem varchar(120) NOT NULL DEFAULT '' AFTER quantidade");
    $pdo->exec('CREATE UNIQUE INDEX uk_carrinho_peca_montagem ON carrinho_itens (id_carrinho, id_peca, montagem)');
    $pdo->exec('ALTER TABLE carrinho_itens DROP INDEX IF EXISTS uk_carrinho_peca');
}

/** Identificador de uma montagem do Monte seu PC: as peças escolhidas, ex. "cpu=1&motherboard=8&ram=14". '' = avulso. */
function carrinho_montagem_valida(mixed $m): string {
    $m = trim((string)$m);
    if ($m === '') return '';
    if (strlen($m) > 120 || !preg_match('/^[a-z]+=\d+(&[a-z]+=\d+)*$/', $m)) throw new InvalidArgumentException('Montagem inválida.');
    return $m;
}

/** Quanto deste produto já está no carrinho (somando avulso e montagens), sem contar a linha $excetoItem. */
function carrinho_qtd_produto(PDO $pdo, int $cartId, int $productId, int $excetoItem = 0): int {
    $q = $pdo->prepare('SELECT COALESCE(SUM(quantidade), 0) FROM carrinho_itens WHERE id_carrinho = ? AND id_peca = ? AND id <> ?');
    $q->execute([$cartId, $productId, $excetoItem]);
    return (int)$q->fetchColumn();
}

/** Adiciona uma quantidade de um produto ao carrinho, conferindo estoque. Lança Exception com a mensagem para o cliente. */
function carrinho_adicionar(PDO $pdo, int $cartId, int $productId, int $qty, string $montagem = ''): void {
    $q = $pdo->prepare('SELECT nome, estoque, ativo FROM pecas WHERE id = ?');
    $q->execute([$productId]);
    $p = $q->fetch();
    if (!$p || !(int)$p['ativo']) throw new InvalidArgumentException('Produto não encontrado.');
    // O estoque vale para o produto inteiro: soma o que já está no carrinho (avulso e em montagens).
    if (carrinho_qtd_produto($pdo, $cartId, $productId) + $qty > (int)$p['estoque']) {
        throw new InvalidArgumentException((int)$p['estoque'] > 0
            ? 'Só temos ' . (int)$p['estoque'] . ' unidade(s) de "' . $p['nome'] . '" em estoque.'
            : '"' . $p['nome'] . '" está esgotado.');
    }
    $q = $pdo->prepare('SELECT id FROM carrinho_itens WHERE id_carrinho = ? AND id_peca = ? AND montagem = ?');
    $q->execute([$cartId, $productId, $montagem]);
    $old = $q->fetchColumn();
    if ($old) $pdo->prepare('UPDATE carrinho_itens SET quantidade = quantidade + ? WHERE id = ?')->execute([$qty, $old]);
    else $pdo->prepare('INSERT INTO carrinho_itens (id_carrinho, id_peca, quantidade, montagem) VALUES (?, ?, ?, ?)')->execute([$cartId, $productId, $qty, $montagem]);
}

try {
    carrinho_preparar_montagem($pdo);
    $cartId = get_cart_id($pdo, $userId);
    $metodo = $_SERVER['REQUEST_METHOD'];

    if ($metodo === 'GET') {
        $q = $pdo->prepare('SELECT ci.id AS item_id, p.id AS produto_id, p.nome, p.categoria, p.fabricante, p.preco, p.estoque, p.imagem, p.ativo,
                                   ci.quantidade, ci.montagem, (p.preco * ci.quantidade) AS subtotal
                              FROM carrinho_itens ci JOIN pecas p ON p.id = ci.id_peca
                             WHERE ci.id_carrinho = ? ORDER BY ci.id DESC');
        $q->execute([$cartId]);
        $rows = $q->fetchAll();
        // Estoque é do produto: se ele está avulso e numa montagem, a soma das duas linhas precisa caber no estoque.
        $somaProduto = [];
        foreach ($rows as $x) $somaProduto[$x['produto_id']] = ($somaProduto[$x['produto_id']] ?? 0) + (int)$x['quantidade'];
        $items = array_map(function ($x) use ($somaProduto) {
            $x['imagem_exibicao'] = produto_imagem($x);
            $x['disponivel'] = (int)$x['ativo'] === 1 && (int)$x['estoque'] >= $somaProduto[$x['produto_id']];
            return $x;
        }, $rows);
        $subtotal = round(array_sum(array_map(fn($x) => (float)$x['subtotal'], $items)), 2);
        $cupom = cupom_da_sessao($pdo, $subtotal);
        respond([
            'ok' => true,
            'itens' => $items,
            'quantidade' => array_sum(array_map(fn($x) => (int)$x['quantidade'], $items)),
            'subtotal' => $subtotal,
            'total' => $subtotal, // compatibilidade com a versão anterior
            'cupom' => $cupom ? ['codigo' => $cupom['codigo'], 'ok' => $cupom['ok'], 'desconto' => $cupom['desconto'], 'mensagem' => $cupom['mensagem'], 'descricao' => $cupom['descricao']] : null,
            'desconto' => $cupom && $cupom['ok'] ? $cupom['desconto'] : 0,
            'fretes' => FRETES,
            'frete_prazos' => FRETE_PRAZOS,
        ]);
    }

    $d = body();

    if ($metodo === 'POST') {
        // Aceita um produto ({produto_id, quantidade}) ou vários de uma vez ({itens:[...]}, usado pelo Monte seu PC).
        // Com "montagem" (Monte seu PC), as peças ficam agrupadas no carrinho.
        $lista = isset($d['itens']) && is_array($d['itens']) ? $d['itens'] : [$d];
        if (!$lista || count($lista) > 20) respond(['ok' => false, 'message' => 'Nenhum produto informado.'], 422);
        $pdo->beginTransaction();   // tudo ou nada: se uma peça falhar, nenhuma é adicionada
        try {
            $montagem = carrinho_montagem_valida($d['montagem'] ?? '');
            foreach ($lista as $it) {
                $qty = (int)($it['quantidade'] ?? 1);
                if ($qty < 1 || $qty > 99) throw new InvalidArgumentException('Quantidade inválida.');
                carrinho_adicionar($pdo, $cartId, (int)($it['produto_id'] ?? 0), $qty, $montagem);
            }
            $pdo->commit();
        } catch (InvalidArgumentException $e) {
            $pdo->rollBack();
            respond(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        respond(['ok' => true, 'message' => $montagem !== '' ? 'Montagem adicionada ao carrinho.' : (count($lista) > 1 ? 'Produtos adicionados ao carrinho.' : 'Produto adicionado ao carrinho.')], 201);
    }

    if ($metodo === 'PATCH') {
        $itemId = (int)($d['item_id'] ?? 0);
        $qty = (int)($d['quantidade'] ?? 0);
        if ($qty < 1) respond(['ok' => false, 'message' => 'Quantidade deve ser pelo menos 1.'], 422);
        $q = $pdo->prepare('SELECT p.id, p.estoque, p.nome FROM carrinho_itens ci JOIN pecas p ON p.id = ci.id_peca WHERE ci.id = ? AND ci.id_carrinho = ?');
        $q->execute([$itemId, $cartId]);
        $p = $q->fetch();
        if (!$p) respond(['ok' => false, 'message' => 'Item não encontrado.'], 404);
        $outros = carrinho_qtd_produto($pdo, $cartId, (int)$p['id'], $itemId);   // o mesmo produto em outra linha (avulso/montagem)
        if ($qty + $outros > (int)$p['estoque']) {
            $max = max(0, (int)$p['estoque'] - $outros);
            respond(['ok' => false, 'message' => 'Só temos ' . (int)$p['estoque'] . ' unidade(s) em estoque' . ($outros ? " ({$outros} já está(ão) em outra parte do carrinho; aqui cabem {$max})" : '') . '.'], 422);
        }
        $pdo->prepare('UPDATE carrinho_itens SET quantidade = ? WHERE id = ? AND id_carrinho = ?')->execute([$qty, $itemId, $cartId]);
        respond(['ok' => true, 'message' => 'Carrinho atualizado.']);
    }

    if ($metodo === 'DELETE') {
        // Remove uma montagem inteira (todas as peças dela) ou um item
        if (isset($_GET['montagem'])) {
            try { $montagem = carrinho_montagem_valida($_GET['montagem']); }
            catch (InvalidArgumentException $e) { respond(['ok' => false, 'message' => $e->getMessage()], 422); }
            if ($montagem === '') respond(['ok' => false, 'message' => 'Montagem inválida.'], 422);
            $pdo->prepare('DELETE FROM carrinho_itens WHERE id_carrinho = ? AND montagem = ?')->execute([$cartId, $montagem]);
            respond(['ok' => true, 'message' => 'Montagem removida do carrinho.']);
        }
        $itemId = (int)($_GET['item_id'] ?? 0);
        $pdo->prepare('DELETE FROM carrinho_itens WHERE id = ? AND id_carrinho = ?')->execute([$itemId, $cartId]);
        respond(['ok' => true, 'message' => 'Item removido.']);
    }

    respond(['ok' => false, 'message' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('dados-carrinho: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'Erro ao acessar o carrinho.'], 500);
}
