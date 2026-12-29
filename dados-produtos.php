<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/produtos.php';

/** Lê e valida os campos de produto enviados pelo painel admin. */
function produto_dados_do_formulario(array $d): array {
    $nome = trim((string)($d['nome'] ?? ''));
    $categoria = categoria_valor((string)($d['categoria'] ?? ''));
    $preco = filter_var($d['preco'] ?? null, FILTER_VALIDATE_FLOAT);
    $estoque = filter_var($d['estoque'] ?? null, FILTER_VALIDATE_INT);
    if ($nome === '' || mb_strlen($nome) > 120) respond(['ok' => false, 'message' => 'Informe o nome do produto (até 120 caracteres).'], 422);
    if (!$categoria) respond(['ok' => false, 'message' => 'Escolha uma categoria válida.'], 422);
    if ($preco === false || $preco <= 0) respond(['ok' => false, 'message' => 'Informe um preço maior que zero.'], 422);
    if ($estoque === false || $estoque < 0) respond(['ok' => false, 'message' => 'O estoque deve ser um número inteiro (0 ou mais).'], 422);

    // Preço antigo só vale se for maior que o preço (é ele que coloca o produto em "Ofertas").
    $velho = filter_var($d['preco_antigo'] ?? null, FILTER_VALIDATE_FLOAT);
    $velho = ($velho !== false && $velho > $preco) ? number_format((float)$velho, 2, '.', '') : null;

    $specs = trim((string)($d['specs'] ?? ''));
    if ($specs !== '' && !preg_match('/^([a-z]+=[A-Za-z0-9\-\. ]+;?)+$/', $specs)) {
        respond(['ok' => false, 'message' => 'Compatibilidade no formato chave=valor separado por ";" (ex.: socket=AM4;ram=DDR4;form=ATX;watt=65).'], 422);
    }
    // Imagem: arquivo enviado pelo upload (img/...) ou um endereço https://
    $imagem = trim((string)($d['imagem'] ?? ''));
    if ($imagem !== '' && !preg_match('#^(img/[A-Za-z0-9_\-/]+\.(jpe?g|png|webp|gif|svg)|https://[^\s"\'<>]+)$#i', $imagem)) {
        respond(['ok' => false, 'message' => 'Imagem inválida. Use o botão de enviar imagem ou um endereço https://.'], 422);
    }
    return [
        'nome' => $nome, 'categoria' => $categoria, 'fabricante' => mb_substr(trim((string)($d['fabricante'] ?? '')), 0, 80),
        'preco' => number_format((float)$preco, 2, '.', ''), 'preco_antigo' => $velho, 'estoque' => (int)$estoque,
        'descricao' => trim((string)($d['descricao'] ?? '')), 'imagem' => $imagem !== '' ? $imagem : null,
        'specs' => $specs !== '' ? mb_substr(rtrim($specs, ';'), 0, 255) : null,
        'ativo' => array_key_exists('ativo', $d) ? (int)(bool)$d['ativo'] : 1,
    ];
}

try {
    $pdo = db();
    $metodo = $_SERVER['REQUEST_METHOD'];
    $ehAdmin = (usuario_atual()['nivel'] ?? '') === 'admin';

    if ($metodo === 'GET') {
        // Oferta da semana (destaque da página inicial)
        if (!empty($_GET['semana'])) respond(['ok' => true] + oferta_da_semana($pdo));

        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if ($id) {
            $p = produto_buscar($pdo, $id, $ehAdmin);
            if (!$p) respond(['ok' => false, 'message' => 'Produto não encontrado.'], 404);
            respond(['ok' => true, 'produto' => $p]);
        }

        // Filtros opcionais: categoria, grupo, q (busca), oferta, ordem, limite, excluir (id), todos (admin: inclui arquivados)
        $where = []; $args = [];
        if (!($ehAdmin && !empty($_GET['todos']))) $where[] = 'p.ativo = 1';
        $cat = trim((string)($_GET['categoria'] ?? ''));
        $grupo = trim((string)($_GET['grupo'] ?? ''));
        if ($cat !== '' || $grupo !== '') {
            $nomes = categoria_nomes($cat !== '' ? $cat : $grupo);
            if (!$nomes) respond(['ok' => true, 'produtos' => [], 'total' => 0]);
            $where[] = 'p.categoria IN (' . implode(',', array_fill(0, count($nomes), '?')) . ')';
            array_push($args, ...$nomes);
        }
        $busca = trim((string)($_GET['q'] ?? ''));
        if ($busca !== '') {
            // Cada palavra precisa aparecer no nome, fabricante, categoria ou descrição ("rtx 4060" acha "GeForce RTX 4060")
            foreach (array_slice(preg_split('/\s+/', mb_substr($busca, 0, 60)), 0, 5) as $palavra) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $palavra) . '%';
                $where[] = '(p.nome LIKE ? OR p.fabricante LIKE ? OR p.categoria LIKE ? OR p.descricao LIKE ?)';
                array_push($args, $like, $like, $like, $like);
            }
        }
        if (!empty($_GET['oferta'])) $where[] = 'p.preco_antigo IS NOT NULL AND p.preco_antigo > p.preco';
        $excluir = filter_input(INPUT_GET, 'excluir', FILTER_VALIDATE_INT);
        if ($excluir) { $where[] = 'p.id <> ?'; $args[] = $excluir; }

        $ordem = match ((string)($_GET['ordem'] ?? '')) {
            'menor'    => 'p.preco ASC, p.id DESC',
            'maior'    => 'p.preco DESC, p.id DESC',
            'nome'     => 'p.nome ASC',
            'desconto' => '(1 - p.preco / NULLIF(p.preco_antigo, 0)) DESC, p.id DESC',
            'avaliacao'=> 'nota_media IS NULL, nota_media DESC, total_avaliacoes DESC, p.id DESC',
            default    => 'p.id DESC',
        };
        $sql = PRODUTO_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY (p.estoque > 0) DESC, ' . $ordem;
        $limite = filter_input(INPUT_GET, 'limite', FILTER_VALIDATE_INT);
        if ($limite && $limite > 0) $sql .= ' LIMIT ' . min($limite, 100);
        $q = $pdo->prepare($sql);
        $q->execute($args);
        $lista = array_map('produto_enriquecer', $q->fetchAll());
        $total = (int)$pdo->query('SELECT COUNT(*) FROM pecas WHERE ativo = 1')->fetchColumn();
        respond(['ok' => true, 'produtos' => $lista, 'total' => $total]);
    }

    require_admin();

    if ($metodo === 'POST') {
        $p = produto_dados_do_formulario(body());
        $pdo->prepare('INSERT INTO pecas (nome, categoria, fabricante, preco, preco_antigo, estoque, descricao, imagem, specs, ativo) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute(array_values($p));
        respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'message' => 'Produto cadastrado.'], 201);
    }

    if ($metodo === 'PUT') {
        $d = body();
        $id = (int)($d['id'] ?? 0);
        if (!$id) respond(['ok' => false, 'message' => 'Produto inválido.'], 422);
        $p = produto_dados_do_formulario($d);
        $q = $pdo->prepare('SELECT 1 FROM pecas WHERE id = ?');
        $q->execute([$id]);
        if (!$q->fetchColumn()) respond(['ok' => false, 'message' => 'Produto não encontrado.'], 404);
        $pdo->prepare('UPDATE pecas SET nome=?, categoria=?, fabricante=?, preco=?, preco_antigo=?, estoque=?, descricao=?, imagem=?, specs=?, ativo=? WHERE id=?')
            ->execute([...array_values($p), $id]);
        // Saiu de oferta (sem preço antigo) ou foi desativado: deixa de ser a "Oferta da semana"
        if ($p['preco_antigo'] === null || !$p['ativo']) $pdo->prepare('UPDATE pecas SET oferta_semana = 0 WHERE id = ?')->execute([$id]);
        respond(['ok' => true, 'message' => 'Produto atualizado.']);
    }

    if ($metodo === 'DELETE') {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$id) respond(['ok' => false, 'message' => 'ID obrigatório.'], 422);
        // Produto que já foi vendido não pode sumir do histórico: ele é arquivado (some da loja).
        $q = $pdo->prepare('SELECT 1 FROM pedido_itens WHERE id_peca = ? LIMIT 1');
        $q->execute([$id]);
        if ($q->fetchColumn()) {
            $pdo->prepare('UPDATE pecas SET ativo = 0 WHERE id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM carrinho_itens WHERE id_peca = ?')->execute([$id]);
            respond(['ok' => true, 'arquivado' => true, 'message' => 'Este produto já foi vendido, então foi arquivado: saiu da loja, mas continua no histórico de pedidos.']);
        }
        $q = $pdo->prepare('DELETE FROM pecas WHERE id = ?');
        $q->execute([$id]);
        if (!$q->rowCount()) respond(['ok' => false, 'message' => 'Produto não encontrado.'], 404);
        respond(['ok' => true, 'message' => 'Produto excluído.']);
    }

    header('Allow: GET, POST, PUT, DELETE');
    respond(['ok' => false, 'message' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    error_log('dados-produtos: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'Não foi possível concluir a operação. Verifique o banco de dados.'], 500);
}
