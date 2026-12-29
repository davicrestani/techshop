<?php
// "Esqueci minha senha", 1ª etapa: envia um código de 6 dígitos para o e-mail da conta.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/verificacao.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$email = strtolower(trim((string)(body()['email'] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['ok' => false, 'message' => 'Informe um e-mail válido.'], 422);
// A resposta é a mesma exista ou não a conta: assim ninguém descobre quais e-mails são clientes.
$resposta = ['ok' => true, 'etapa' => 'codigo', 'message' => 'Se ' . email_mascarado($email) . ' estiver cadastrado, você vai receber um código em instantes. Ele vale por ' . CODIGO_VALIDADE_MINUTOS . ' minutos.'];

try {
    $pdo = db();
    // Limite de pedidos por IP, para não permitir disparo de e-mails em massa.
    $q = $pdo->prepare("SELECT COUNT(*) FROM login_tentativas WHERE ip = ? AND email LIKE 'reset:%' AND criado_em > NOW() - INTERVAL ? MINUTE");
    $q->execute([ip_cliente(), LOGIN_JANELA_MINUTOS]);
    if ((int)$q->fetchColumn() >= LOGIN_MAX_TENTATIVAS) respond(['ok' => false, 'message' => 'Muitas solicitações. Aguarde alguns minutos.'], 429);
    $pdo->prepare('INSERT INTO login_tentativas (email, ip) VALUES (?, ?)')->execute(['reset:' . $email, ip_cliente()]);

    $q = $pdo->prepare('SELECT id, nome, email FROM usuarios WHERE email = ? LIMIT 1');
    $q->execute([$email]);
    $u = $q->fetch();
    $_SESSION['reset_pendente'] = ['id' => $u ? (int)$u['id'] : 0, 'email' => $email, 'desde' => time(), 'erros' => 0];
    if ($u && codigo_bloqueio_envio($pdo, (int)$u['id'], 'senha') === null) {
        codigo_enviar_email((string)$u['email'], (string)$u['nome'], codigo_gerar($pdo, (int)$u['id'], 'senha'));
    }
    respond($resposta);
} catch (Throwable $e) {
    error_log('auth-esqueci: ' . $e->getMessage());
    respond(['ok' => false, 'message' => 'Não foi possível enviar agora. Tente novamente.'], 500);
}
