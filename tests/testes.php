<?php
/*
 * Testes automatizados das regras de negócio. Rode no terminal, na pasta do projeto:
 *     php tests/testes.php
 * A parte "com banco" usa o banco configurado em config/database.php: cria um cliente e pedidos
 * de teste e apaga tudo no final (não mexe nos seus dados).
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/loja.php';
require __DIR__ . '/../config/validacao.php';
require __DIR__ . '/../config/frete.php';
require __DIR__ . '/../config/categorias.php';
require __DIR__ . '/../config/cupons.php';
require __DIR__ . '/../config/pedidos.php';
require __DIR__ . '/../config/verificacao.php';
require __DIR__ . '/../config/ia.php';

$passou = 0;
$falhou = 0;
function teste(string $nome, callable $fn): void {
    global $passou, $falhou;
    try { $fn(); $passou++; echo "✓ $nome\n"; }
    catch (Throwable $e) { $falhou++; echo "✗ $nome\n    " . $e->getMessage() . "\n"; }
}
function igual(mixed $esperado, mixed $obtido, string $msg = ''): void {
    if ($esperado !== $obtido) throw new Exception(($msg ? "$msg: " : '') . 'esperado ' . var_export($esperado, true) . ', obtido ' . var_export($obtido, true));
}

echo "== Validações ==\n";
teste('CPF válido com e sem máscara', function () {
    igual(true, cpf_valido('529.982.247-25'));
    igual(true, cpf_valido('52998224725'));
});
teste('CPF inválido: dígito errado, repetido, curto', function () {
    igual(false, cpf_valido('529.982.247-24'));
    igual(false, cpf_valido('111.111.111-11'));
    igual(false, cpf_valido('123'));
});
teste('CEP, telefone e UF', function () {
    igual(true, cep_valido('01310-100'));
    igual(false, cep_valido('0131010'));
    igual(true, telefone_valido('(11) 98765-4321'));
    igual(true, telefone_valido('1133334444'));
    igual(false, telefone_valido('98765-4321'));
    igual(true, uf_valida('sp'));
    igual(false, uf_valida('XX'));
});
teste('Regra de senha: 8+ caracteres com letra e número', function () {
    igual(true, senha_valida('Senha123'));
    igual(false, senha_valida('12345678'));
    igual(false, senha_valida('abcdefgh'));
    igual(false, senha_valida('abc12'));
});

echo "\n== Frete, categorias e especificações ==\n";
teste('Frete por tipo de entrega', function () {
    igual(29.0, frete_valor('pac'));
    igual(49.0, frete_valor('SEDEX'));
    igual(false, frete_valido('motoboy'));
    igual(29.0, frete_minimo());
});
teste('Categorias antigas são reconhecidas e convertidas para o valor oficial', function () {
    igual('Processador', categoria_valor('CPU'));
    igual('Placa de vídeo', categoria_valor('GPU'));
    igual('Memória RAM', categoria_valor('memória'));
    igual(null, categoria_valor('Geladeira'));
    igual('gpu', categoria_slug('Placas de vídeo'));
});
teste('Imagem padrão da categoria quando o produto não tem foto', function () {
    igual('img/categorias/cpu.svg', produto_imagem(['categoria' => 'Processador', 'imagem' => '']));
    igual('img/x.jpg', produto_imagem(['categoria' => 'Processador', 'imagem' => 'img/x.jpg']));
});
teste('Leitura das especificações do Monte seu PC', function () {
    igual(['socket' => 'AM4', 'ram' => 'DDR4', 'watt' => '65'], parse_specs('socket=AM4; ram=DDR4;watt=65;lixo'));
    igual([], parse_specs(null));
});

echo "\n== Cupons ==\n";
$cupom = fn(array $c) => $c + ['codigo' => 'X', 'tipo' => 'percentual', 'valor' => '10.00', 'minimo' => '0.00', 'validade' => null, 'max_usos' => null, 'usos' => 0, 'ativo' => 1];
teste('Cupom percentual', function () use ($cupom) {
    igual(['ok' => true, 'desconto' => 25.0, 'mensagem' => 'Cupom X aplicado.'], cupom_calcular($cupom([]), 250.0));
});
teste('Cupom de valor fixo nunca deixa o total negativo', function () use ($cupom) {
    igual(30.0, cupom_calcular($cupom(['tipo' => 'valor', 'valor' => '50.00']), 30.0)['desconto']);
});
teste('Cupom recusado: abaixo do mínimo, vencido, esgotado, desativado, inexistente', function () use ($cupom) {
    igual(false, cupom_calcular($cupom(['minimo' => '500.00']), 499.99)['ok']);
    igual(false, cupom_calcular($cupom(['validade' => '2020-01-01']), 100.0, '2026-01-01')['ok']);
    igual(true, cupom_calcular($cupom(['validade' => '2026-01-01']), 100.0, '2026-01-01')['ok'], 'vale até o fim do dia');
    igual(false, cupom_calcular($cupom(['max_usos' => 3, 'usos' => 3]), 100.0)['ok']);
    igual(false, cupom_calcular($cupom(['ativo' => 0]), 100.0)['ok']);
    igual(false, cupom_calcular(null, 100.0)['ok']);
});
teste('Texto do cupom', function () use ($cupom) {
    igual('10% de desconto', cupom_descricao($cupom([])));
    igual('R$ 50,00 de desconto', cupom_descricao($cupom(['tipo' => 'valor', 'valor' => '50.00'])));
});
teste('IA do chat: lê a resposta do Gemini (Interactions API e formato antigo)', function () {
    $interactions = ['status' => 'completed', 'steps' => [
        ['type' => 'thought', 'content' => [['type' => 'text', 'text' => 'pensando...']]],
        ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => '{"resposta":"Olá!","transferir":false}']]],
    ]];
    igual('{"resposta":"Olá!","transferir":false}', ia_extrair_texto($interactions), 'ignora o raciocínio, pega só a saída');
    igual('Oi', ia_extrair_texto(['candidates' => [['content' => ['parts' => [['text' => 'Oi']]]]]]));
});
teste('IA do chat: interpreta JSON, JSON com crases e texto solto', function () {
    igual(['texto' => 'Temos sim.', 'transferir' => false], ia_interpretar('{"resposta":"Temos sim.","transferir":false}'));
    igual(['texto' => 'Vou chamar alguém.', 'transferir' => true], ia_interpretar("```json\n{\"resposta\":\"Vou chamar alguém.\",\"transferir\":true}\n```"));
    igual(['texto' => 'Resposta sem JSON', 'transferir' => false], ia_interpretar('**Resposta** sem JSON'));
    igual(true, ia_interpretar('{"resposta":"","transferir":true}')['transferir'], 'resposta vazia com transferir vira a mensagem padrão');
});
teste('E-mail mascarado na tela do esqueci minha senha', function () {
    igual('cl•••••••@example.com', email_mascarado('cliente12@example.com'));
    igual('a•••@x.com', email_mascarado('ab@x.com'));
});
teste('Status do pedido mostrado ao cliente', function () {
    igual('Aguardando pagamento', pedido_status_texto(['status_pagamento' => 'pendente', 'status' => 'Recebido']));
    igual('Enviado', pedido_status_texto(['status_pagamento' => 'aprovado', 'status' => 'Enviado']));
    igual('Expirado (não pago)', pedido_status_texto(['status_pagamento' => 'expirado', 'status' => 'Recebido']));
});

echo "\n== Códigos, estoque e pagamento (com banco) ==\n";
try {
    $pdo = db();
    $pdo->query('SELECT 1 FROM finalizar_pedido LIMIT 1');
} catch (Throwable $e) {
    echo "(pulado: sem conexão com o banco — " . $e->getMessage() . ")\n";
    $pdo = null;
}
if ($pdo) {
    $email = 'teste-automatico-' . bin2hex(random_bytes(3)) . '@exemplo.com';
    $pdo->prepare("INSERT INTO usuarios (nome, email, senha) VALUES ('Teste Automático', ?, 'x')")->execute([$email]);
    $uid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO pecas (nome, categoria, preco, estoque) VALUES ('Peça de teste', 'Periférico', 100.00, 10)")->execute();
    $pid = (int)$pdo->lastInsertId();
    $cart = (function () use ($pdo, $uid) { $pdo->prepare('INSERT INTO carrinho (id_usuario) VALUES (?)')->execute([$uid]); return (int)$pdo->lastInsertId(); })();
    $estoque = fn() => (int)$pdo->query("SELECT estoque FROM pecas WHERE id = $pid")->fetchColumn();
    $statusDe = fn(int $id) => $pdo->query("SELECT status_pagamento, estoque_baixado FROM finalizar_pedido WHERE id = $id")->fetch();
    // Cria um pedido "reservado" do mesmo jeito que o dados-pedido.php
    $novoPedido = function (int $qtd, string $quando = 'NOW()') use ($pdo, $uid, $cart, $pid) {
        $pdo->exec("INSERT INTO finalizar_pedido (id_usuario, id_carrinho, nome, cpf, email, telefone, cep, estado, cidade, bairro, rua, numero, entrega, subtotal, total, estoque_baixado, data_hora)
                    VALUES ($uid, $cart, 'Teste', '529.982.247-25', 't@t.com', '11987654321', '01310-100', 'SP', 'SP', 'B', 'R', '1', 'PAC', " . (100 * $qtd) . ", " . (100 * $qtd + 29) . ", 1, $quando)");
        $id = (int)$pdo->lastInsertId();
        $pdo->exec("INSERT INTO pedido_itens (id_pedido, id_peca, nome, preco_unitario, quantidade) VALUES ($id, $pid, 'Peça de teste', 100, $qtd)");
        $pdo->exec("UPDATE pecas SET estoque = estoque - $qtd WHERE id = $pid");
        return $id;
    };

    try {
        teste('Código do esqueci minha senha: certo funciona e não pode ser usado de novo', function () use ($pdo, $uid) {
            $c = codigo_gerar($pdo, $uid, 'senha');
            igual(6, strlen($c));
            igual(true, codigo_verificar($pdo, $uid, 'senha', $c)['ok']);
            igual(false, codigo_verificar($pdo, $uid, 'senha', $c)['ok'], 'código já usado');
        });
        teste('Código: pedir outro invalida o anterior', function () use ($pdo, $uid) {
            $velho = codigo_gerar($pdo, $uid, 'senha');
            $novo = codigo_gerar($pdo, $uid, 'senha');
            if ($velho === $novo) return;   // (1 chance em 1 milhão)
            igual(false, codigo_verificar($pdo, $uid, 'senha', $velho)['ok']);
            igual(true, codigo_verificar($pdo, $uid, 'senha', $novo)['ok']);
        });
        teste('Código: bloqueia depois de ' . CODIGO_MAX_TENTATIVAS . ' erros, mesmo acertando depois', function () use ($pdo, $uid) {
            $c = codigo_gerar($pdo, $uid, 'senha');
            $errado = $c === '000000' ? '111111' : '000000';
            for ($i = 0; $i < CODIGO_MAX_TENTATIVAS; $i++) igual(false, codigo_verificar($pdo, $uid, 'senha', $errado)['ok']);
            igual(false, codigo_verificar($pdo, $uid, 'senha', $c)['ok']);
        });
        teste('Código: expira', function () use ($pdo, $uid) {
            $c = codigo_gerar($pdo, $uid, 'senha');
            $pdo->exec("UPDATE codigos_verificacao SET expira_em = NOW() - INTERVAL 1 MINUTE WHERE id_usuario = $uid AND finalidade = 'senha'");
            igual(false, codigo_verificar($pdo, $uid, 'senha', $c)['ok']);
        });
        teste('Código: intervalo mínimo entre envios e limite por hora', function () use ($pdo, $uid) {
            $pdo->exec("DELETE FROM codigos_verificacao WHERE id_usuario = $uid");
            codigo_gerar($pdo, $uid, 'senha');
            igual(true, codigo_bloqueio_envio($pdo, $uid, 'senha') !== null);
            $pdo->exec("UPDATE codigos_verificacao SET criado_em = NOW() - INTERVAL 2 MINUTE WHERE id_usuario = $uid");
            igual(null, codigo_bloqueio_envio($pdo, $uid, 'senha'));
            for ($i = 1; $i < CODIGO_MAX_POR_HORA; $i++) codigo_gerar($pdo, $uid, 'senha');
            $pdo->exec("UPDATE codigos_verificacao SET criado_em = NOW() - INTERVAL 2 MINUTE WHERE id_usuario = $uid");
            igual('Muitos códigos enviados. Tente de novo daqui a uma hora.', codigo_bloqueio_envio($pdo, $uid, 'senha'));
        });
        teste('Código do login (duas etapas) é separado do código do esqueci minha senha', function () use ($pdo, $uid) {
            $pdo->exec("DELETE FROM codigos_verificacao WHERE id_usuario = $uid");
            $login = codigo_gerar($pdo, $uid, 'login');
            $senha = codigo_gerar($pdo, $uid, 'senha');
            if ($login === $senha) return;   // (1 chance em 1 milhão)
            igual(false, codigo_verificar($pdo, $uid, 'login', $senha)['ok'], 'código de senha não serve para o login');
            igual(true, codigo_verificar($pdo, $uid, 'login', $login)['ok'], 'gerar o de senha não invalida o de login');
            igual(true, codigo_verificar($pdo, $uid, 'senha', $senha)['ok']);
        });
        teste('Confiar neste navegador: vale só para a conta certa, guarda só o hash e expira', function () use ($pdo, $uid) {
            $token = dispositivo_criar($pdo, $uid);
            igual(64, strlen($token));
            igual(true, dispositivo_valido($pdo, $uid, $token));
            igual(false, dispositivo_valido($pdo, $uid + 999999, $token), 'token de outra conta');
            igual(false, dispositivo_valido($pdo, $uid, str_repeat('a', 64)), 'token inventado');
            igual(false, dispositivo_valido($pdo, $uid, ''), 'sem cookie');
            igual(0, (int)$pdo->query("SELECT COUNT(*) FROM dispositivos_confiaveis WHERE token_hash = '$token'")->fetchColumn(), 'token em texto no banco');
            $pdo->exec("UPDATE dispositivos_confiaveis SET expira_em = NOW() - INTERVAL 1 MINUTE WHERE id_usuario = $uid");
            igual(false, dispositivo_valido($pdo, $uid, $token), 'vencido');
        });
        teste('Trocar a senha tira a confiança de todos os navegadores', function () use ($pdo, $uid) {
            $a = dispositivo_criar($pdo, $uid);
            $b = dispositivo_criar($pdo, $uid);
            dispositivos_revogar($pdo, $uid);
            igual(false, dispositivo_valido($pdo, $uid, $a));
            igual(false, dispositivo_valido($pdo, $uid, $b));
        });
        teste('IA do chat: contexto tem catálogo, frete e pedidos, mas nunca CPF, telefone ou endereço', function () use ($pdo, $uid, $pid, $novoPedido) {
            $loja = ia_contexto_loja($pdo);
            igual(true, str_contains($loja, 'produto.php?id='), 'catálogo com link');
            igual(true, str_contains($loja, 'SEDEX'), 'frete');
            $id = $novoPedido(1);
            $cliente = ia_contexto_cliente($pdo, $uid);
            // desfaz o pedido (os testes de estoque seguintes contam com o estoque inicial)
            $pdo->exec("DELETE FROM pedido_itens WHERE id_pedido = $id");
            $pdo->exec("DELETE FROM finalizar_pedido WHERE id = $id");
            $pdo->exec("UPDATE pecas SET estoque = estoque + 1 WHERE id = $pid");
            igual(true, str_contains($cliente, 'Peça de teste'), 'itens do pedido');
            foreach (['529.982.247-25', '11987654321', '01310-100'] as $sensivel) igual(false, str_contains($loja . $cliente, $sensivel), "não envia $sensivel");
            igual(true, str_contains(ia_contexto_cliente($pdo, null), 'VISITANTE'));
        });
        teste('O código não fica guardado em texto no banco', function () use ($pdo, $uid) {
            $c = codigo_gerar($pdo, $uid, 'senha');
            igual(0, (int)$pdo->query("SELECT COUNT(*) FROM codigos_verificacao WHERE codigo_hash LIKE '%$c%'")->fetchColumn());
        });
        teste('Pedido não pago expira e devolve o estoque', function () use ($pdo, $novoPedido, $estoque, $statusDe) {
            $id = $novoPedido(3, 'NOW() - INTERVAL ' . (PEDIDO_EXPIRA_HORAS + 1) . ' HOUR');
            igual(7, $estoque());
            pedidos_expirar($pdo);
            igual('expirado', $statusDe($id)['status_pagamento']);
            igual(10, $estoque());
        });
        teste('Cancelar pedido não pago devolve o estoque', function () use ($pdo, $novoPedido, $estoque, $statusDe) {
            $id = $novoPedido(2);
            igual(8, $estoque());
            $pdo->beginTransaction(); pedido_cancelar($pdo, $id); $pdo->commit();
            igual('cancelado', $statusDe($id)['status_pagamento']);
            igual(10, $estoque());
            igual('Este pedido está cancelado e não pode ser confirmado.', pedido_confirmar_pagamento($pdo, $id));
        });
        teste('Admin confirma o pagamento: o estoque baixa uma vez só e o cupom conta um uso', function () use ($pdo, $novoPedido, $estoque, $statusDe) {
            $pdo->exec("INSERT INTO cupons (codigo, tipo, valor) VALUES ('TESTEAUTO', 'percentual', 5)");
            $id = $novoPedido(2);
            $pdo->exec("UPDATE finalizar_pedido SET cupom = 'TESTEAUTO' WHERE id = $id");
            igual(null, pedido_confirmar_pagamento($pdo, $id));
            igual('aprovado', $statusDe($id)['status_pagamento']);
            igual(8, $estoque());
            igual(1, (int)$pdo->query("SELECT usos FROM cupons WHERE codigo = 'TESTEAUTO'")->fetchColumn());
            igual('Este pedido já está pago.', pedido_confirmar_pagamento($pdo, $id));
            igual(8, $estoque(), 'confirmar de novo não muda nada');
            $pdo->exec("DELETE FROM cupons WHERE codigo = 'TESTEAUTO'");
        });
        teste('Pagamento confirmado DEPOIS de expirar baixa o estoque de novo', function () use ($pdo, $novoPedido, $estoque, $statusDe) {
            $antes = $estoque();
            $id = $novoPedido(1, 'NOW() - INTERVAL ' . (PEDIDO_EXPIRA_HORAS + 1) . ' HOUR');
            pedidos_expirar($pdo);
            igual('expirado', $statusDe($id)['status_pagamento']);
            igual($antes, $estoque());
            igual(null, pedido_confirmar_pagamento($pdo, $id));
            igual('aprovado', $statusDe($id)['status_pagamento']);
            igual($antes - 1, $estoque());
        });
    } finally {
        // limpeza (pedidos primeiro: a chave estrangeira não deixa apagar cliente com pedidos)
        $pdo->exec("DELETE FROM finalizar_pedido WHERE id_usuario = $uid");
        $pdo->exec("DELETE FROM usuarios WHERE id = $uid");
        $pdo->exec("DELETE FROM pecas WHERE id = $pid");
        foreach (glob(email_pasta() . '/*.html') ?: [] as $f) if (str_contains((string)file_get_contents($f), 't@t.com')) unlink($f);
    }
}

echo "\n$passou passaram, $falhou falharam.\n";
exit($falhou ? 1 : 0);
