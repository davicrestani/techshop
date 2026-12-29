<?php
/*
 * Dados do painel administrativo. Só administradores.
 *   GET  ?action=dashboard | reports | clients | client&id= | chats | chat&id= | chat-unread | orders | order&id= | suppliers | coupons | offers
 *   POST ?action=clients | suppliers | stock | product-image | chat-send | chat-status | order-status | order-payment | coupons | coupon-toggle | offer-save | offer-remove | offer-week
 *   DELETE ?action=suppliers&id= | coupons&id=
 */
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/pedidos.php';
require_once __DIR__ . '/config/categorias.php';
require_once __DIR__ . '/config/validacao.php';
require_once __DIR__ . '/config/produtos.php';
require_once __DIR__ . '/config/chat.php';
require_once __DIR__ . '/config/ia.php';
require_admin();

const PAGOS_SQL = "('aprovado','legado')";

/** Executa uma consulta que devolve um único valor (COUNT, SUM...). */
function escalar(PDO $pdo, string $sql, array $args = []): mixed {
    $q = $pdo->prepare($sql);
    $q->execute($args);
    return $q->fetchColumn();
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    $action = trim((string)($_GET['action'] ?? 'dashboard'));

    if ($method === 'GET') {
        if (in_array($action, ['dashboard', 'reports', 'orders'], true)) pedidos_expirar($pdo);

        if ($action === 'dashboard' || $action === 'reports') {
            $num = fn(string $sql, array $args = []) => escalar($pdo, $sql, $args);
            $clientes = (int)$num("SELECT COUNT(*) FROM usuarios WHERE nivel = 'usuario'");
            $produtos = (int)$num('SELECT COUNT(*) FROM pecas WHERE ativo = 1');
            $baixo = (int)$num('SELECT COUNT(*) FROM pecas WHERE ativo = 1 AND estoque <= ?', [ESTOQUE_BAIXO]);
            $pagos = (int)$num('SELECT COUNT(*) FROM finalizar_pedido WHERE status_pagamento IN ' . PAGOS_SQL);
            $pendentes = (int)$num("SELECT COUNT(*) FROM finalizar_pedido WHERE status_pagamento = 'pendente'");
            $aEnviar = (int)$num("SELECT COUNT(*) FROM finalizar_pedido WHERE status_pagamento IN " . PAGOS_SQL . " AND status IN ('Recebido','Em preparação')");
            $mes = $pdo->query("SELECT COALESCE(SUM(total), 0) AS faturamento, COUNT(*) AS pedidos FROM finalizar_pedido
                                 WHERE status_pagamento IN " . PAGOS_SQL . " AND data_hora >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetch();
            $faturamentoTotal = (float)$num('SELECT COALESCE(SUM(total), 0) FROM finalizar_pedido WHERE status_pagamento IN ' . PAGOS_SQL);
            // Mesmo período do mês anterior (do dia 1 até o dia de hoje), para comparar de forma justa
            $anterior = $pdo->query("SELECT COALESCE(SUM(total), 0) AS faturamento, COUNT(*) AS pedidos FROM finalizar_pedido
                                      WHERE status_pagamento IN " . PAGOS_SQL . "
                                        AND data_hora >= DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01')
                                        AND data_hora < CURDATE() - INTERVAL 1 MONTH + INTERVAL 1 DAY")->fetch();
            $semEstoque = (int)$num('SELECT COUNT(*) FROM pecas WHERE ativo = 1 AND estoque = 0');
            $clientesMes = (int)$num("SELECT COUNT(*) FROM usuarios WHERE nivel = 'usuario' AND criado_em >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
            $dash = [
                'clientes' => $clientes, 'clientes_mes' => $clientesMes, 'produtos' => $produtos, 'estoque_baixo' => $baixo, 'estoque_baixo_limite' => ESTOQUE_BAIXO,
                'sem_estoque' => $semEstoque,
                'faturamento_mes_anterior' => (float)$anterior['faturamento'], 'pedidos_mes_anterior' => (int)$anterior['pedidos'],
                'pedidos' => $pagos, 'pedidos_pendentes' => $pendentes, 'pedidos_a_enviar' => $aEnviar,
                'faturamento_mes' => (float)$mes['faturamento'], 'pedidos_mes' => (int)$mes['pedidos'],
                'faturamento_total' => $faturamentoTotal,
                // Ticket médio = faturamento ÷ número de pedidos PAGOS (antes dividia por todos os pedidos, inclusive não pagos)
                'ticket_medio' => $pagos ? round($faturamentoTotal / $pagos, 2) : 0,
            ];
            // Vendas dos últimos 6 meses (usado no Dashboard e nos Relatórios)
            $mensal = $pdo->query("SELECT DATE_FORMAT(data_hora, '%Y-%m') AS mes, COUNT(*) AS pedidos, SUM(total) AS faturamento
                                     FROM finalizar_pedido
                                    WHERE status_pagamento IN " . PAGOS_SQL . " AND data_hora >= DATE_FORMAT(CURDATE() - INTERVAL 5 MONTH, '%Y-%m-01')
                                    GROUP BY mes ORDER BY mes")->fetchAll(PDO::FETCH_UNIQUE);
            $meses = [];
            for ($i = 5; $i >= 0; $i--) {
                $m = date('Y-m', strtotime("first day of -$i month"));
                $meses[] = ['mes' => $m, 'pedidos' => (int)($mensal[$m]['pedidos'] ?? 0), 'faturamento' => (float)($mensal[$m]['faturamento'] ?? 0)];
            }
            if ($action === 'dashboard') {
                $recent = $pdo->query('SELECT id, nome, email, total, data_hora, pagamento, status, status_pagamento FROM finalizar_pedido ORDER BY data_hora DESC, id DESC LIMIT 6')->fetchAll();
                $recent = array_map(fn($o) => $o + ['status_texto' => pedido_status_texto($o)], $recent);
                $q = $pdo->prepare('SELECT id, nome, categoria, estoque FROM pecas WHERE ativo = 1 AND estoque <= ? ORDER BY estoque ASC, nome ASC LIMIT 6');
                $q->execute([ESTOQUE_BAIXO]);
                respond(['ok' => true, 'dashboard' => $dash, 'recentes' => $recent, 'estoque_baixo_itens' => $q->fetchAll(), 'vendas_mensais' => $meses]);
            }
            // Relatórios: produtos mais vendidos e faturamento por categoria
            $top = $pdo->query('SELECT i.id_peca, i.nome, SUM(i.quantidade) AS unidades, SUM(i.quantidade * i.preco_unitario) AS receita
                                  FROM pedido_itens i JOIN finalizar_pedido f ON f.id = i.id_pedido
                                 WHERE f.status_pagamento IN ' . PAGOS_SQL . '
                                 GROUP BY i.id_peca, i.nome ORDER BY unidades DESC, receita DESC LIMIT 5')->fetchAll();
            $porCat = [];
            foreach ($pdo->query('SELECT p.categoria, SUM(i.quantidade * i.preco_unitario) AS receita
                                    FROM pedido_itens i JOIN finalizar_pedido f ON f.id = i.id_pedido JOIN pecas p ON p.id = i.id_peca
                                   WHERE f.status_pagamento IN ' . PAGOS_SQL . ' GROUP BY p.categoria') as $r) {
                $nome = ($s = categoria_slug($r['categoria'])) ? CATEGORIAS[$s]['nome'] : $r['categoria'];
                $porCat[$nome] = ($porCat[$nome] ?? 0) + (float)$r['receita'];
            }
            arsort($porCat);
            $cupons = $pdo->query("SELECT cupom, COUNT(*) AS usos, SUM(desconto) AS desconto FROM finalizar_pedido
                                    WHERE cupom IS NOT NULL AND status_pagamento IN " . PAGOS_SQL . ' GROUP BY cupom ORDER BY usos DESC')->fetchAll();
            respond(['ok' => true, 'dashboard' => $dash, 'vendas_mensais' => $meses, 'top_produtos' => $top,
                     'por_categoria' => array_map(fn($k, $v) => ['categoria' => $k, 'receita' => round($v, 2)], array_keys($porCat), $porCat),
                     'cupons' => $cupons]);
        }

        if ($action === 'clients') {
            $q = $pdo->query("SELECT u.id, u.nome, u.email, u.criado_em,
                                     (SELECT COUNT(*) FROM finalizar_pedido p WHERE p.id_usuario = u.id AND p.status_pagamento IN " . PAGOS_SQL . ") AS pedidos,
                                     (SELECT COALESCE(SUM(total), 0) FROM finalizar_pedido p WHERE p.id_usuario = u.id AND p.status_pagamento IN " . PAGOS_SQL . ") AS total_gasto,
                                     (SELECT MAX(data_hora) FROM finalizar_pedido p WHERE p.id_usuario = u.id) AS ultimo_pedido
                                FROM usuarios u WHERE u.nivel = 'usuario' ORDER BY u.id DESC");
            respond(['ok' => true, 'clientes' => $q->fetchAll()]);
        }

        // Ficha do cliente: dados da conta + todos os pedidos dele
        if ($action === 'client') {
            $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
            $q = $pdo->prepare("SELECT id, nome, email, criado_em FROM usuarios WHERE id = ? AND nivel = 'usuario'");
            $q->execute([$id]);
            $c = $q->fetch();
            if (!$c) respond(['ok' => false, 'message' => 'Cliente não encontrado.'], 404);
            $q = $pdo->prepare('SELECT f.id, f.total, f.data_hora, f.pagamento, f.status, f.status_pagamento, f.cidade, f.estado, f.telefone,
                                       (SELECT COALESCE(SUM(i.quantidade), 0) FROM pedido_itens i WHERE i.id_pedido = f.id) AS itens
                                  FROM finalizar_pedido f WHERE f.id_usuario = ? ORDER BY f.data_hora DESC, f.id DESC');
            $q->execute([$id]);
            $pedidos = array_map(fn($o) => $o + ['status_texto' => pedido_status_texto($o), 'pago' => in_array($o['status_pagamento'], STATUS_PAGOS, true)], $q->fetchAll());
            $pagos = array_values(array_filter($pedidos, fn($o) => $o['pago']));
            $total = array_sum(array_map(fn($o) => (float)$o['total'], $pagos));
            $q = $pdo->prepare('SELECT i.nome, SUM(i.quantidade) AS unidades FROM pedido_itens i JOIN finalizar_pedido f ON f.id = i.id_pedido
                                 WHERE f.id_usuario = ? AND f.status_pagamento IN ' . PAGOS_SQL . ' GROUP BY i.nome ORDER BY unidades DESC LIMIT 3');
            $q->execute([$id]);
            respond(['ok' => true, 'cliente' => $c + [
                'pedidos_pagos' => count($pagos), 'total_gasto' => round($total, 2),
                'ticket_medio' => $pagos ? round($total / count($pagos), 2) : 0,
                'telefone' => $pedidos[0]['telefone'] ?? null,
                'local' => $pedidos ? $pedidos[0]['cidade'] . '/' . $pedidos[0]['estado'] : null,
                'favoritos' => $q->fetchAll(),
            ], 'pedidos' => $pedidos]);
        }

        if ($action === 'orders') {
            $rows = $pdo->query('SELECT f.id, f.nome, f.email, f.cpf, f.telefone, f.cidade, f.estado, f.total, f.subtotal, f.desconto, f.cupom, f.frete,
                                        f.data_hora, f.pagamento, f.entrega, f.status, f.status_pagamento, f.codigo_rastreio,
                                        (SELECT COALESCE(SUM(i.quantidade), 0) FROM pedido_itens i WHERE i.id_pedido = f.id) AS itens
                                   FROM finalizar_pedido f ORDER BY f.data_hora DESC, f.id DESC')->fetchAll();
            $rows = array_map(fn($o) => $o + ['status_texto' => pedido_status_texto($o), 'pago' => in_array($o['status_pagamento'], STATUS_PAGOS, true),
                                               'pagamento_texto' => STATUS_PAGAMENTO[$o['status_pagamento']] ?? $o['status_pagamento']], $rows);
            respond(['ok' => true, 'pedidos' => $rows, 'status_entrega' => STATUS_ENTREGA, 'status_pagamento' => STATUS_PAGAMENTO]);
        }

        if ($action === 'order') {
            $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
            $q = $pdo->prepare('SELECT f.*, u.nome AS conta_nome, u.email AS conta_email FROM finalizar_pedido f JOIN usuarios u ON u.id = f.id_usuario WHERE f.id = ?');
            $q->execute([$id]);
            $p = $q->fetch();
            if (!$p) respond(['ok' => false, 'message' => 'Pedido não encontrado.'], 404);
            $p['status_texto'] = pedido_status_texto($p);
            $p['pagamento_texto'] = STATUS_PAGAMENTO[$p['status_pagamento']] ?? $p['status_pagamento'];
            $p['pago'] = in_array($p['status_pagamento'], STATUS_PAGOS, true);
            $p['itens'] = pedido_itens($pdo, (int)$id);
            respond(['ok' => true, 'pedido' => $p, 'status_entrega' => STATUS_ENTREGA]);
        }

        if ($action === 'suppliers') {
            respond(['ok' => true, 'fornecedores' => $pdo->query('SELECT id, nome, email, categoria, criado_em FROM fornecedores ORDER BY nome')->fetchAll()]);
        }

        // Ofertas: produtos em oferta + a "Oferta da semana" atual
        if ($action === 'offers') {
            $q = $pdo->query(PRODUTO_SELECT . ' WHERE p.ativo = 1 AND p.preco_antigo IS NOT NULL AND p.preco_antigo > p.preco ORDER BY p.oferta_semana DESC, (1 - p.preco / p.preco_antigo) DESC');
            $ofertas = array_map('produto_enriquecer', $q->fetchAll());
            $q = $pdo->query(PRODUTO_SELECT . ' WHERE p.ativo = 1 AND NOT (p.preco_antigo IS NOT NULL AND p.preco_antigo > p.preco) ORDER BY p.nome');
            $semOferta = array_map(fn($p) => ['id' => (int)$p['id'], 'nome' => $p['nome'], 'preco' => $p['preco'], 'categoria' => $p['categoria']], $q->fetchAll());
            $semana = oferta_da_semana($pdo);
            respond(['ok' => true, 'ofertas' => $ofertas, 'sem_oferta' => $semOferta,
                     'semana' => $semana['produto'] ? $semana['produto']['id'] : null, 'semana_automatica' => $semana['automatica']]);
        }

        if ($action === 'coupons') {
            respond(['ok' => true, 'cupons' => $pdo->query('SELECT * FROM cupons ORDER BY ativo DESC, codigo')->fetchAll()]);
        }

        // ---------- Atendimento (chat) ----------
        if ($action === 'chat-unread') {   // só o número, para o contador do menu (consultado com frequência)
            chat_preparar_tabelas($pdo);
            respond(['ok' => true, 'nao_lidas' => (int)$pdo->query("SELECT COALESCE(SUM(nao_lidas_admin), 0) FROM chat_conversas")->fetchColumn(),
                     'abertas' => (int)$pdo->query("SELECT COUNT(*) FROM chat_conversas WHERE status = 'aberta'")->fetchColumn()]);
        }
        if ($action === 'chats') {
            chat_preparar_tabelas($pdo);
            $lista = $pdo->query("SELECT c.id, c.id_usuario, c.nome, c.email, c.status, c.atendimento, c.nao_lidas_admin, c.atualizado_em, c.criado_em,
                                         (SELECT m.texto FROM chat_mensagens m WHERE m.id_conversa = c.id ORDER BY m.id DESC LIMIT 1) AS ultima,
                                         (SELECT m.autor FROM chat_mensagens m WHERE m.id_conversa = c.id ORDER BY m.id DESC LIMIT 1) AS ultima_autor
                                    FROM chat_conversas c
                                   ORDER BY (c.status = 'aberta') DESC, c.atualizado_em DESC LIMIT 100")->fetchAll();
            respond(['ok' => true, 'conversas' => $lista, 'ia' => ia_ativa()]);
        }
        if ($action === 'chat') {
            chat_preparar_tabelas($pdo);
            $id = (int)($_GET['id'] ?? 0);
            $q = $pdo->prepare('SELECT id, id_usuario, nome, email, status, atendimento, pagina, criado_em FROM chat_conversas WHERE id = ?');
            $q->execute([$id]);
            $c = $q->fetch();
            if (!$c) respond(['ok' => false, 'message' => 'Conversa não encontrada.'], 404);
            $pdo->prepare('UPDATE chat_conversas SET nao_lidas_admin = 0 WHERE id = ?')->execute([$id]);   // o admin abriu: lidas
            respond(['ok' => true, 'conversa' => $c, 'ia' => ia_ativa(), 'mensagens' => chat_mensagens($pdo, $id, max(0, (int)($_GET['desde'] ?? 0)))]);
        }

        respond(['ok' => false, 'message' => 'Consulta administrativa desconhecida.'], 404);
    }

    if ($method === 'POST') {
        $d = body();

        if ($action === 'clients') {
            $nome = trim((string)($d['nome'] ?? ''));
            $email = strtolower(trim((string)($d['email'] ?? '')));
            $senha = (string)($d['senha'] ?? '');
            if (mb_strlen($nome) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['ok' => false, 'message' => 'Informe nome e um e-mail válido.'], 422);
            if (!senha_valida($senha)) respond(['ok' => false, 'message' => SENHA_REGRA], 422);
            $q = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
            $q->execute([$email]);
            if ($q->fetchColumn()) respond(['ok' => false, 'message' => 'Este e-mail já está cadastrado.'], 409);
            $pdo->prepare("INSERT INTO usuarios (nome, email, senha, nivel) VALUES (?, ?, ?, 'usuario')")->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
            respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'message' => 'Cliente cadastrado.'], 201);
        }

        if ($action === 'suppliers') {
            $nome = trim((string)($d['nome'] ?? ''));
            $email = strtolower(trim((string)($d['email'] ?? '')));
            $categoria = trim((string)($d['categoria'] ?? ''));
            if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['ok' => false, 'message' => 'Informe o nome da empresa e um e-mail válido.'], 422);
            $pdo->prepare('INSERT INTO fornecedores (nome, email, categoria) VALUES (?, ?, ?)')->execute([mb_substr($nome, 0, 120), $email, mb_substr($categoria, 0, 120) ?: null]);
            respond(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'message' => 'Fornecedor cadastrado.'], 201);
        }

        if ($action === 'order-status') {
            $id = (int)($d['id'] ?? 0);
            $status = trim((string)($d['status'] ?? ''));
            $rastreio = strtoupper(trim((string)($d['codigo_rastreio'] ?? '')));
            if (!$id || !in_array($status, STATUS_ENTREGA, true)) respond(['ok' => false, 'message' => 'Pedido ou status inválido.'], 422);
            if ($rastreio !== '' && !preg_match('/^[A-Z0-9]{8,40}$/', $rastreio)) respond(['ok' => false, 'message' => 'Código de rastreio inválido.'], 422);

            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT status_pagamento, status FROM finalizar_pedido WHERE id = ? FOR UPDATE');
            $q->execute([$id]);
            $o = $q->fetch();
            if (!$o) { $pdo->rollBack(); respond(['ok' => false, 'message' => 'Pedido não encontrado.'], 404); }
            // Só dá para preparar/enviar um pedido que foi PAGO.
            if (!in_array($o['status_pagamento'], STATUS_PAGOS, true)) {
                $pdo->rollBack();
                respond(['ok' => false, 'message' => 'Este pedido ainda não foi pago (' . (STATUS_PAGAMENTO[$o['status_pagamento']] ?? $o['status_pagamento']) . '). Só pedidos pagos podem ser preparados ou enviados.'], 422);
            }
            if ($status === 'Enviado' && $rastreio === '') {
                $q = $pdo->prepare('SELECT codigo_rastreio FROM finalizar_pedido WHERE id = ?');
                $q->execute([$id]);
                if (!$q->fetchColumn()) { $pdo->rollBack(); respond(['ok' => false, 'message' => 'Informe o código de rastreio para marcar como Enviado.', 'precisa_rastreio' => true], 422); }
            }
            $pdo->prepare('UPDATE finalizar_pedido SET status = ?, codigo_rastreio = COALESCE(NULLIF(?, \'\'), codigo_rastreio) WHERE id = ?')->execute([$status, $rastreio, $id]);
            // Pedido pago e cancelado pela loja: os produtos voltam para o estoque.
            if ($status === 'Cancelado' && $o['status'] !== 'Cancelado') pedido_liberar_estoque($pdo, $id);
            $pdo->commit();
            respond(['ok' => true, 'message' => $status === 'Cancelado' ? 'Pedido cancelado e estoque devolvido. Lembre-se de devolver o valor pago ao cliente.' : 'Status do pedido atualizado.']);
        }

        // Pagamento confirmado manualmente pelo administrador (a loja não usa API de pagamento)
        if ($action === 'order-payment') {
            $id = (int)($d['id'] ?? 0);
            $acao = (string)($d['acao'] ?? '');
            if ($acao === 'confirmar') {
                $erro = pedido_confirmar_pagamento($pdo, $id);
                if ($erro) respond(['ok' => false, 'message' => $erro], 422);
                respond(['ok' => true, 'message' => 'Pagamento confirmado. O cliente recebeu um e-mail e o pedido já pode ser preparado.']);
            }
            if ($acao === 'cancelar') {
                $pdo->beginTransaction();
                $q = $pdo->prepare('SELECT status_pagamento FROM finalizar_pedido WHERE id = ? FOR UPDATE');
                $q->execute([$id]);
                $st = $q->fetchColumn();
                if ($st !== 'pendente') { $pdo->rollBack(); respond(['ok' => false, 'message' => 'Só pedidos aguardando pagamento podem ser cancelados aqui.'], 422); }
                pedido_cancelar($pdo, $id, 'cancelado');
                $pdo->commit();
                respond(['ok' => true, 'message' => 'Pedido cancelado e estoque devolvido.']);
            }
            respond(['ok' => false, 'message' => 'Ação inválida.'], 422);
        }

        // Coloca um produto em oferta ou muda o preço da oferta.
        // O preço normal fica guardado em preco_antigo; o preço da oferta vai para preco.
        if ($action === 'offer-save') {
            $id = (int)($d['id'] ?? 0);
            $q = $pdo->prepare('SELECT nome, preco, preco_antigo, ativo FROM pecas WHERE id = ?');
            $q->execute([$id]);
            $p = $q->fetch();
            if (!$p || !(int)$p['ativo']) respond(['ok' => false, 'message' => 'Produto não encontrado.'], 404);
            $emOferta = $p['preco_antigo'] !== null && (float)$p['preco_antigo'] > (float)$p['preco'];
            $normal = $emOferta ? (float)$p['preco_antigo'] : (float)$p['preco'];
            $pct = filter_var($d['desconto'] ?? null, FILTER_VALIDATE_FLOAT);
            $novo = filter_var($d['preco_oferta'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($pct !== false && $pct !== null && ($d['desconto'] ?? '') !== '') {
                if ($pct < 1 || $pct > 90) respond(['ok' => false, 'message' => 'O desconto deve ser de 1% a 90%.'], 422);
                $novo = round($normal * (1 - $pct / 100), 2);
            }
            if ($novo === false || $novo === null || $novo <= 0) respond(['ok' => false, 'message' => 'Informe o preço da oferta ou a porcentagem de desconto.'], 422);
            $novo = round((float)$novo, 2);
            if ($novo >= $normal) respond(['ok' => false, 'message' => 'O preço da oferta precisa ser menor que o preço normal (R$ ' . number_format($normal, 2, ',', '.') . ').'], 422);
            $pdo->prepare('UPDATE pecas SET preco = ?, preco_antigo = ? WHERE id = ?')->execute([$novo, $normal, $id]);
            if (!empty($d['semana'])) {
                $pdo->exec('UPDATE pecas SET oferta_semana = 0');
                $pdo->prepare('UPDATE pecas SET oferta_semana = 1 WHERE id = ?')->execute([$id]);
            }
            $pct = (int)round((1 - $novo / $normal) * 100);
            respond(['ok' => true, 'message' => ($emOferta ? 'Oferta atualizada' : 'Produto colocado em oferta') . ": {$p['nome']} por R$ " . number_format($novo, 2, ',', '.') . " (-{$pct}%)."]);
        }

        // Tira o produto da oferta: o preço normal volta.
        if ($action === 'offer-remove') {
            $id = (int)($d['id'] ?? 0);
            $q = $pdo->prepare('UPDATE pecas SET preco = preco_antigo, preco_antigo = NULL, oferta_semana = 0 WHERE id = ? AND preco_antigo IS NOT NULL AND preco_antigo > preco');
            $q->execute([$id]);
            if (!$q->rowCount()) respond(['ok' => false, 'message' => 'Este produto não está em oferta.'], 422);
            respond(['ok' => true, 'message' => 'Produto saiu da oferta e voltou ao preço normal.']);
        }

        // Escolhe a "Oferta da semana" (id 0 = automática: a de maior desconto)
        if ($action === 'offer-week') {
            $id = (int)($d['id'] ?? 0);
            if ($id) {
                $q = $pdo->prepare('SELECT 1 FROM pecas WHERE id = ? AND ativo = 1 AND preco_antigo IS NOT NULL AND preco_antigo > preco');
                $q->execute([$id]);
                if (!$q->fetchColumn()) respond(['ok' => false, 'message' => 'Só um produto em oferta pode ser a Oferta da semana.'], 422);
            }
            $pdo->beginTransaction();
            $pdo->exec('UPDATE pecas SET oferta_semana = 0');
            if ($id) $pdo->prepare('UPDATE pecas SET oferta_semana = 1 WHERE id = ?')->execute([$id]);
            $pdo->commit();
            respond(['ok' => true, 'message' => $id ? 'Oferta da semana atualizada.' : 'Oferta da semana automática (maior desconto).']);
        }

        if ($action === 'coupons') {
            $codigo = strtoupper(trim((string)($d['codigo'] ?? '')));
            $tipo = (string)($d['tipo'] ?? 'percentual');
            $valor = filter_var($d['valor'] ?? null, FILTER_VALIDATE_FLOAT);
            $minimo = filter_var($d['minimo'] ?? 0, FILTER_VALIDATE_FLOAT);
            $validade = trim((string)($d['validade'] ?? ''));
            $maxUsos = trim((string)($d['max_usos'] ?? ''));
            if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $codigo)) respond(['ok' => false, 'message' => 'Código com 3 a 30 letras/números, sem espaços.'], 422);
            if (!in_array($tipo, ['percentual', 'valor'], true) || $valor === false || $valor <= 0 || ($tipo === 'percentual' && $valor > 90)) {
                respond(['ok' => false, 'message' => 'Desconto inválido (porcentagem até 90% ou valor em reais maior que zero).'], 422);
            }
            if ($validade !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $validade)) respond(['ok' => false, 'message' => 'Data de validade inválida.'], 422);
            if ($maxUsos !== '' && (!ctype_digit($maxUsos) || (int)$maxUsos < 1)) respond(['ok' => false, 'message' => 'Limite de usos inválido.'], 422);
            try {
                $pdo->prepare('INSERT INTO cupons (codigo, tipo, valor, minimo, validade, max_usos) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$codigo, $tipo, $valor, max(0, (float)$minimo), $validade ?: null, $maxUsos !== '' ? (int)$maxUsos : null]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') respond(['ok' => false, 'message' => 'Já existe um cupom com este código.'], 409);
                throw $e;
            }
            respond(['ok' => true, 'message' => 'Cupom criado.'], 201);
        }

        // Atendimento: responder e encerrar/reabrir conversas
        if ($action === 'chat-send') {
            chat_preparar_tabelas($pdo);
            $id = (int)($d['id'] ?? 0);
            $texto = chat_texto($d['texto'] ?? '');
            if ($texto === null) respond(['ok' => false, 'message' => 'Escreva uma mensagem.'], 422);
            $q = $pdo->prepare('SELECT 1 FROM chat_conversas WHERE id = ?');
            $q->execute([$id]);
            if (!$q->fetchColumn()) respond(['ok' => false, 'message' => 'Conversa não encontrada.'], 404);
            $pdo->prepare("UPDATE chat_conversas SET status = 'aberta', atendimento = 'humano' WHERE id = ?")->execute([$id]);   // responder reabre e assume (a IA para)
            $msgId = chat_gravar($pdo, $id, 'admin', $texto);
            respond(['ok' => true, 'mensagem' => ['id' => $msgId, 'autor' => 'admin', 'texto' => $texto, 'criado_em' => date('Y-m-d H:i:s')]], 201);
        }
        if ($action === 'chat-status') {
            chat_preparar_tabelas($pdo);
            // Assumir a conversa (humano) ou devolver para o assistente de IA
            if (isset($d['atendimento'])) {
                $modo = (string)$d['atendimento'];
                if (!in_array($modo, ['ia', 'humano'], true)) respond(['ok' => false, 'message' => 'Modo de atendimento inválido.'], 422);
                if ($modo === 'ia' && !ia_ativa()) respond(['ok' => false, 'message' => 'Configure a chave do Gemini em config/gemini.local.php para usar o assistente de IA.'], 422);
                $pdo->prepare('UPDATE chat_conversas SET atendimento = ? WHERE id = ?')->execute([$modo, (int)($d['id'] ?? 0)]);
                respond(['ok' => true, 'message' => $modo === 'ia' ? 'Conversa devolvida para o assistente de IA.' : 'Você assumiu a conversa.']);
            }
            $status = (string)($d['status'] ?? '');
            if (!in_array($status, ['aberta', 'encerrada'], true)) respond(['ok' => false, 'message' => 'Status inválido.'], 422);
            $q = $pdo->prepare('UPDATE chat_conversas SET status = ? WHERE id = ?');
            $q->execute([$status, (int)($d['id'] ?? 0)]);
            respond(['ok' => true, 'message' => $status === 'encerrada' ? 'Conversa encerrada.' : 'Conversa reaberta.']);
        }

        // Troca só a foto de um produto (usado no "Enviar várias fotos" da tela Produtos).
        // A imagem já foi enviada por dados-upload.php, que devolve o caminho img/produtos/xxxx.jpg.
        if ($action === 'product-image') {
            $id = (int)($d['id'] ?? 0);
            $imagem = trim((string)($d['imagem'] ?? ''));
            if (!preg_match('#^(img/[A-Za-z0-9_\-/]+\.(jpe?g|png|webp|gif)|https://[^\s"\'<>]+)$#i', $imagem)) respond(['ok' => false, 'message' => 'Imagem inválida.'], 422);
            $q = $pdo->prepare('UPDATE pecas SET imagem = ? WHERE id = ?');
            $q->execute([$imagem, $id]);
            $q = $pdo->prepare('SELECT nome FROM pecas WHERE id = ?');
            $q->execute([$id]);
            $nome = $q->fetchColumn();
            if ($nome === false) respond(['ok' => false, 'message' => 'Produto não encontrado.'], 404);
            respond(['ok' => true, 'message' => "Foto de {$nome} atualizada."]);
        }

        // Ajuste rápido de estoque pela tabela de Produtos.
        // { id, delta } soma/subtrai (seguro mesmo se chegar uma venda ao mesmo tempo) ou { id, estoque } define o valor.
        if ($action === 'stock') {
            $id = (int)($d['id'] ?? 0);
            if (array_key_exists('delta', $d)) {
                $delta = filter_var($d['delta'], FILTER_VALIDATE_INT);
                if ($delta === false || abs($delta) > 100000) respond(['ok' => false, 'message' => 'Quantidade inválida.'], 422);
                $q = $pdo->prepare('UPDATE pecas SET estoque = GREATEST(0, estoque + ?) WHERE id = ?');
                $q->execute([$delta, $id]);
            } else {
                $novo = filter_var($d['estoque'] ?? null, FILTER_VALIDATE_INT);
                if ($novo === false || $novo === null || $novo < 0 || $novo > 1000000) respond(['ok' => false, 'message' => 'O estoque deve ser um número inteiro (0 ou mais).'], 422);
                $q = $pdo->prepare('UPDATE pecas SET estoque = ? WHERE id = ?');
                $q->execute([$novo, $id]);
            }
            $q = $pdo->prepare('SELECT nome, estoque FROM pecas WHERE id = ?');
            $q->execute([$id]);
            $p = $q->fetch();
            if (!$p) respond(['ok' => false, 'message' => 'Produto não encontrado.'], 404);
            respond(['ok' => true, 'estoque' => (int)$p['estoque'], 'message' => "Estoque de {$p['nome']}: {$p['estoque']} un."]);
        }

        if ($action === 'coupon-toggle') {
            $q = $pdo->prepare('UPDATE cupons SET ativo = 1 - ativo WHERE id = ?');
            $q->execute([(int)($d['id'] ?? 0)]);
            if (!$q->rowCount()) respond(['ok' => false, 'message' => 'Cupom não encontrado.'], 404);
            respond(['ok' => true, 'message' => 'Cupom atualizado.']);
        }
    }

    if ($method === 'DELETE' && in_array($action, ['suppliers', 'coupons'], true)) {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$id) respond(['ok' => false, 'message' => 'ID inválido.'], 422);
        $q = $pdo->prepare('DELETE FROM ' . ($action === 'suppliers' ? 'fornecedores' : 'cupons') . ' WHERE id = ?');   // tabela vem de lista fixa
        $q->execute([$id]);
        if (!$q->rowCount()) respond(['ok' => false, 'message' => 'Registro não encontrado.'], 404);
        respond(['ok' => true, 'message' => $action === 'suppliers' ? 'Fornecedor removido.' : 'Cupom excluído.']);
    }

    header('Allow: GET, POST, DELETE');
    respond(['ok' => false, 'message' => 'Ação ou método não permitido.'], 405);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('dados-admin: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'Erro ao consultar o painel. Confira a conexão com o banco de dados.'], 500);
}
