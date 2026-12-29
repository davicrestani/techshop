<?php
// Área do cliente: dados da conta, pedidos (lista e detalhe), editar nome e trocar senha.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/pedidos.php';
require_once __DIR__ . '/config/categorias.php';
require_once __DIR__ . '/config/validacao.php';
require_once __DIR__ . '/config/frete.php';
$userId = require_login();

/**
 * Previsão de entrega: data do pedido + o maior prazo do frete escolhido, em dias úteis (seg. a sex.).
 * Só para pedidos pagos que ainda não foram entregues nem cancelados.
 */
function previsao_entrega(array $p): ?string {
    if (!in_array($p['status_pagamento'], STATUS_PAGOS, true) || in_array($p['status'], ['Entregue', 'Cancelado'], true)) return null;
    preg_match_all('/\d+/', FRETE_PRAZOS[strtoupper((string)$p['entrega'])] ?? '', $m);
    $dias = $m[0] ? max(array_map('intval', $m[0])) : 10;
    $d = new DateTime(substr((string)$p['data_hora'], 0, 10));
    while ($dias > 0) { $d->modify('+1 day'); if ((int)$d->format('N') <= 5) $dias--; }
    return $d->format('Y-m-d');
}

try {
    $pdo = db();
    $q = $pdo->prepare('SELECT id, nome, email, nivel, criado_em FROM usuarios WHERE id = ? LIMIT 1');
    $q->execute([$userId]);
    $user = $q->fetch();
    if (!$user || $user['nivel'] === 'admin') respond(['ok' => false, 'message' => 'Esta página é destinada a clientes.'], 403);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        pedidos_expirar($pdo);

        // Detalhe de um pedido (só do próprio cliente)
        $pedidoId = filter_input(INPUT_GET, 'pedido', FILTER_VALIDATE_INT);
        if ($pedidoId) {
            $q = $pdo->prepare('SELECT id, data_hora, nome, email, telefone, cep, estado, cidade, bairro, rua, numero, complemento, entrega, pagamento,
                                       subtotal, desconto, cupom, frete, total, status_pagamento, status, codigo_rastreio
                                  FROM finalizar_pedido WHERE id = ? AND id_usuario = ?');
            $q->execute([$pedidoId, $userId]);
            $p = $q->fetch();
            if (!$p) respond(['ok' => false, 'message' => 'Pedido não encontrado.'], 404);
            $p['status_texto'] = pedido_status_texto($p);
            $p['pago'] = in_array($p['status_pagamento'], STATUS_PAGOS, true);
            $p['itens'] = array_map(fn($i) => $i + ['imagem_exibicao' => produto_imagem($i)], pedido_itens($pdo, $pedidoId));
            $p['previsao'] = previsao_entrega($p);
            $p['prazo_texto'] = FRETE_PRAZOS[strtoupper((string)$p['entrega'])] ?? null;
            respond(['ok' => true, 'pedido' => $p]);
        }

        $q = $pdo->prepare('SELECT f.id, f.total, f.data_hora, f.pagamento, f.entrega, f.status_pagamento, f.status, f.codigo_rastreio,
                                   (SELECT COALESCE(SUM(i.quantidade), 0) FROM pedido_itens i WHERE i.id_pedido = f.id) AS itens
                              FROM finalizar_pedido f WHERE f.id_usuario = ? ORDER BY f.data_hora DESC, f.id DESC');
        $q->execute([$userId]);
        $orders = array_map(fn($p) => $p + ['status_texto' => pedido_status_texto($p), 'pago' => in_array($p['status_pagamento'], STATUS_PAGOS, true),
                                           'previsao' => previsao_entrega($p)], $q->fetchAll());

        // Produtos de cada pedido (para mostrar as fotos na lista e o "Comprar novamente")
        $q = $pdo->prepare('SELECT i.id_pedido, i.id_peca, i.nome, i.quantidade, p.imagem, p.categoria, p.ativo, p.estoque
                              FROM pedido_itens i JOIN finalizar_pedido f ON f.id = i.id_pedido LEFT JOIN pecas p ON p.id = i.id_peca
                             WHERE f.id_usuario = ? ORDER BY i.id');
        $q->execute([$userId]);
        $porPedido = [];
        foreach ($q->fetchAll() as $i) {
            $porPedido[(int)$i['id_pedido']][] = ['id_peca' => (int)$i['id_peca'], 'nome' => $i['nome'], 'quantidade' => (int)$i['quantidade'],
                                                  'imagem_exibicao' => produto_imagem($i), 'disponivel' => (int)$i['ativo'] === 1 && (int)$i['estoque'] > 0];
        }
        foreach ($orders as &$o) $o['produtos'] = $porPedido[(int)$o['id']] ?? [];
        unset($o);

        // Produtos comprados (pedidos pagos) e a avaliação que o cliente já deu, se deu
        $q = $pdo->prepare("SELECT i.id_peca, MAX(i.nome) AS nome, MAX(f.data_hora) AS comprado_em, MAX(p.imagem) AS imagem, MAX(p.categoria) AS categoria,
                                   MAX(a.nota) AS nota, MAX(a.comentario) AS comentario
                              FROM pedido_itens i
                              JOIN finalizar_pedido f ON f.id = i.id_pedido
                              LEFT JOIN pecas p ON p.id = i.id_peca
                              LEFT JOIN avaliacoes a ON a.id_peca = i.id_peca AND a.id_usuario = f.id_usuario
                             WHERE f.id_usuario = ? AND f.status_pagamento IN ('aprovado','legado')
                             GROUP BY i.id_peca ORDER BY (MAX(a.nota) IS NOT NULL), comprado_em DESC");
        $q->execute([$userId]);
        $avaliar = array_map(fn($r) => ['id_peca' => (int)$r['id_peca'], 'nome' => $r['nome'], 'comprado_em' => $r['comprado_em'],
                                        'imagem_exibicao' => produto_imagem($r), 'nota' => $r['nota'] !== null ? (int)$r['nota'] : null,
                                        'comentario' => $r['comentario']], $q->fetchAll());

        // Endereço e contato usados no último pedido (o checkout já preenche com eles)
        $q = $pdo->prepare('SELECT cpf, telefone, cep, estado, cidade, bairro, rua, numero, complemento FROM finalizar_pedido WHERE id_usuario = ? ORDER BY id DESC LIMIT 1');
        $q->execute([$userId]);
        $endereco = $q->fetch() ?: null;
        if ($endereco) $endereco['cpf'] = preg_replace('/^\d{3}\.\d{3}/', '***.***', (string)$endereco['cpf']);   // mostra só o final

        $q = $pdo->prepare('SELECT COALESCE(SUM(ci.quantidade), 0) FROM carrinho c LEFT JOIN carrinho_itens ci ON ci.id_carrinho = c.id WHERE c.id_usuario = ?');
        $q->execute([$userId]);
        $gasto = array_sum(array_map(fn($p) => $p['pago'] ? (float)$p['total'] : 0, $orders));
        $itensCarrinho = (int)$q->fetchColumn();
        $emAndamento = count(array_filter($orders, fn($p) => $p['pago'] && !in_array($p['status'], ['Entregue', 'Cancelado'], true)));
        respond(['ok' => true, 'usuario' => $user, 'pedidos' => $orders, 'total_pedidos' => count($orders), 'total_gasto' => round($gasto, 2),
                 'itens_carrinho' => $itensCarrinho, 'em_andamento' => $emAndamento, 'avaliar' => $avaliar, 'endereco' => $endereco]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
        $d = body();
        $acao = (string)($d['acao'] ?? '');
        if ($acao === 'perfil') {
            $nome = trim((string)($d['nome'] ?? ''));
            if (mb_strlen($nome) < 3 || mb_strlen($nome) > 100) respond(['ok' => false, 'message' => 'Informe seu nome completo.'], 422);
            $pdo->prepare('UPDATE usuarios SET nome = ? WHERE id = ?')->execute([$nome, $userId]);
            $_SESSION['nome'] = $nome;
            respond(['ok' => true, 'message' => 'Nome atualizado.']);
        }
        if ($acao === 'senha') {
            $atual = (string)($d['senha_atual'] ?? '');
            $nova = (string)($d['nova_senha'] ?? '');
            $q = $pdo->prepare('SELECT senha FROM usuarios WHERE id = ?');
            $q->execute([$userId]);
            if (!password_verify($atual, (string)$q->fetchColumn())) respond(['ok' => false, 'message' => 'A senha atual está incorreta.'], 422);
            if (!senha_valida($nova)) respond(['ok' => false, 'message' => SENHA_REGRA], 422);
            $pdo->prepare('UPDATE usuarios SET senha = ? WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $userId]);
            // Senha nova: nenhum navegador continua "confiável" (se alguém sabia a senha antiga, perde o atalho).
            require_once __DIR__ . '/config/verificacao.php';
            dispositivos_revogar($pdo, $userId);
            session_regenerate_id(true);
            respond(['ok' => true, 'message' => 'Senha alterada com sucesso.']);
        }
        if ($acao === 'cancelar_pedido') {
            // O cliente só pode cancelar um pedido próprio que ainda não foi pago.
            $id = (int)($d['id'] ?? 0);
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT status_pagamento FROM finalizar_pedido WHERE id = ? AND id_usuario = ? FOR UPDATE');
            $q->execute([$id, $userId]);
            $st = $q->fetchColumn();
            if ($st === false) { $pdo->rollBack(); respond(['ok' => false, 'message' => 'Pedido não encontrado.'], 404); }
            if ($st !== 'pendente') { $pdo->rollBack(); respond(['ok' => false, 'message' => 'Só pedidos aguardando pagamento podem ser cancelados. Para pedidos pagos, fale com a loja.'], 422); }
            pedido_cancelar($pdo, $id, 'cancelado');
            $pdo->commit();
            respond(['ok' => true, 'message' => 'Pedido cancelado.']);
        }
        respond(['ok' => false, 'message' => 'Ação desconhecida.'], 422);
    }

    respond(['ok' => false, 'message' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    error_log('dados-conta: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'Não foi possível carregar sua conta. Confira a conexão e as tabelas do banco.'], 500);
}
