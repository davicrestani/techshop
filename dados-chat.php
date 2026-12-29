<?php
/*
 * Chat de atendimento — lado do cliente (botão flutuante da loja).
 *   GET  ?desde=<id da última mensagem>&lido=1  -> conversa atual + mensagens novas (lido=1 zera as não lidas do cliente)
 *   POST { texto, nome?, email?, pagina? }      -> envia mensagem (cria a conversa se não houver uma aberta)
 *   POST { acao: 'responder' }                  -> o assistente de IA responde à última mensagem do cliente
 *   POST { acao: 'humano' }                     -> o cliente pede um atendente (a IA para de responder)
 * O administrador responde pela seção "Atendimento" do painel (dados-admin.php?action=chat...).
 */
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/chat.php';
require_once __DIR__ . '/config/ia.php';

$u = usuario_atual();
if ($u && $u['nivel'] === 'admin') respond(['ok' => false, 'message' => 'O administrador responde pelo painel, na seção Atendimento.'], 403);

/** Conversa do cliente atual (a mais recente), ou null. Visitante: a conversa guardada na sessão. */
function chat_conversa_atual(PDO $pdo, ?array $u): ?array {
    $daSessao = (int)($_SESSION['chat_conversa'] ?? 0);
    if ($u) {
        // Começou como visitante e depois entrou na conta: a conversa passa a ser da conta.
        if ($daSessao) {
            $pdo->prepare('UPDATE chat_conversas SET id_usuario = ?, nome = ?, email = ? WHERE id = ? AND id_usuario IS NULL')
                ->execute([$u['id'], $u['nome'], $u['email'], $daSessao]);
            unset($_SESSION['chat_conversa']);
        }
        $q = $pdo->prepare('SELECT * FROM chat_conversas WHERE id_usuario = ? ORDER BY id DESC LIMIT 1');
        $q->execute([$u['id']]);
    } else {
        if (!$daSessao) return null;
        $q = $pdo->prepare('SELECT * FROM chat_conversas WHERE id = ? AND id_usuario IS NULL');
        $q->execute([$daSessao]);
    }
    return $q->fetch() ?: null;
}

try {
    $pdo = db();
    chat_preparar_tabelas($pdo);
    $c = chat_conversa_atual($pdo, $u);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $desde = max(0, (int)($_GET['desde'] ?? 0));
        if ($c && !empty($_GET['lido']) && (int)$c['nao_lidas_cliente'] > 0) {
            $pdo->prepare('UPDATE chat_conversas SET nao_lidas_cliente = 0 WHERE id = ?')->execute([$c['id']]);
            $c['nao_lidas_cliente'] = 0;
        }
        respond([
            'ok' => true,
            'logado' => (bool)$u,
            'nome' => $u ? strtok($u['nome'], ' ') : ($c ? strtok($c['nome'], ' ') : null),
            'conversa' => $c ? ['id' => (int)$c['id'], 'status' => $c['status'], 'atendimento' => $c['atendimento']] : null,
            'ia' => ia_ativa(),
            'nao_lidas' => $c ? (int)$c['nao_lidas_cliente'] : 0,
            'mensagens' => $c ? chat_mensagens($pdo, (int)$c['id'], $desde) : [],
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $d = body();
        $acao = (string)($d['acao'] ?? '');

        // Assistente de IA responde à última mensagem do cliente (chamado logo depois do envio).
        if ($acao === 'responder') {
            if (!$c || $c['status'] !== 'aberta' || $c['atendimento'] !== 'ia' || !ia_ativa()) respond(['ok' => true, 'mensagens' => [], 'atendimento' => $c['atendimento'] ?? 'humano']);
            $ultima = $pdo->prepare('SELECT autor FROM chat_mensagens WHERE id_conversa = ? ORDER BY id DESC LIMIT 1');
            $ultima->execute([$c['id']]);
            if ($ultima->fetchColumn() !== 'cliente') respond(['ok' => true, 'mensagens' => [], 'atendimento' => 'ia']);   // já respondida
            $r = ia_responder($pdo, $c);
            $id = chat_gravar($pdo, (int)$c['id'], 'ia', $r['texto']);
            if ($r['transferir']) {
                // Passa para o atendente: a conversa aparece como não lida no painel.
                $pdo->prepare("UPDATE chat_conversas SET atendimento = 'humano', nao_lidas_admin = GREATEST(nao_lidas_admin, 1) WHERE id = ?")->execute([$c['id']]);
            } else {
                $pdo->prepare('UPDATE chat_conversas SET nao_lidas_admin = 0 WHERE id = ?')->execute([$c['id']]);   // a IA já atendeu
            }
            respond(['ok' => true, 'atendimento' => $r['transferir'] ? 'humano' : 'ia',
                     'mensagens' => [['id' => $id, 'autor' => 'ia', 'texto' => $r['texto'], 'criado_em' => date('Y-m-d H:i:s')]]]);
        }

        // Cliente pede para falar com uma pessoa.
        if ($acao === 'humano') {
            if (!$c || $c['status'] !== 'aberta') respond(['ok' => false, 'message' => 'Mande uma mensagem para começar a conversa.'], 422);
            if ($c['atendimento'] === 'humano') respond(['ok' => true, 'mensagens' => [], 'atendimento' => 'humano']);
            $txt = 'Certo! Chamei um atendente da nossa equipe. Ele responde por aqui mesmo, em poucos minutos.';
            $id = chat_gravar($pdo, (int)$c['id'], 'ia', $txt);
            $pdo->prepare("UPDATE chat_conversas SET atendimento = 'humano', nao_lidas_admin = nao_lidas_admin + 1 WHERE id = ?")->execute([$c['id']]);
            respond(['ok' => true, 'atendimento' => 'humano',
                     'mensagens' => [['id' => $id, 'autor' => 'ia', 'texto' => $txt, 'criado_em' => date('Y-m-d H:i:s')]]]);
        }

        $texto = chat_texto($d['texto'] ?? '');
        if ($texto === null) respond(['ok' => false, 'message' => 'Escreva uma mensagem.'], 422);

        // Sem conversa (ou a última foi encerrada pelo atendimento): abre uma nova.
        if (!$c || $c['status'] === 'encerrada') {
            if ($u) {
                [$nome, $email, $idUsuario] = [$u['nome'], $u['email'], $u['id']];
            } else {
                $nome = trim((string)($d['nome'] ?? ''));
                $email = strtolower(trim((string)($d['email'] ?? '')));
                if (mb_strlen($nome) < 2 || mb_strlen($nome) > 100) respond(['ok' => false, 'message' => 'Informe seu nome.', 'precisa_identificar' => true], 422);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) respond(['ok' => false, 'message' => 'Informe um e-mail válido para a resposta.', 'precisa_identificar' => true], 422);
                $idUsuario = null;
            }
            $pagina = mb_substr(preg_replace('/[^\w\-.?=&\/]/u', '', (string)($d['pagina'] ?? '')) ?? '', 0, 200) ?: null;
            $atendimento = ia_ativa() ? 'ia' : 'humano';   // com a IA ligada, ela atende primeiro
            $pdo->prepare('INSERT INTO chat_conversas (id_usuario, nome, email, pagina, atendimento) VALUES (?, ?, ?, ?, ?)')->execute([$idUsuario, $nome, $email, $pagina, $atendimento]);
            $c = ['id' => (int)$pdo->lastInsertId(), 'status' => 'aberta', 'atendimento' => $atendimento];
            if (!$u) $_SESSION['chat_conversa'] = $c['id'];
        }

        try { $id = chat_gravar($pdo, (int)$c['id'], 'cliente', $texto); }
        catch (InvalidArgumentException $e) { respond(['ok' => false, 'message' => $e->getMessage()], 429); }
        $comIa = $c['atendimento'] === 'ia' && ia_ativa();
        respond(['ok' => true, 'conversa' => ['id' => (int)$c['id'], 'status' => 'aberta', 'atendimento' => $c['atendimento']],
                 'ia_pendente' => $comIa,   // o navegador pede a resposta da IA em seguida (acao: 'responder')
                 'mensagem' => ['id' => $id, 'autor' => 'cliente', 'texto' => $texto, 'criado_em' => date('Y-m-d H:i:s')]], 201);
    }

    respond(['ok' => false, 'message' => 'Método não permitido.'], 405);
} catch (Throwable $e) {
    error_log('dados-chat: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'O chat está indisponível agora. Tente de novo em instantes.'], 500);
}
