<?php
// Login: confere e-mail e senha (com limite de tentativas) e cria a sessão.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/verificacao.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$data = body();
$email = strtolower(trim((string)($data['email'] ?? '')));
$password = (string)($data['senha'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') respond(['ok' => false, 'message' => 'Informe e-mail e senha.'], 422);

$pdo = db();
$ip = ip_cliente();

// Limite de tentativas: protege contra quem tenta adivinhar senhas (força bruta).
// Por conta: LOGIN_MAX_TENTATIVAS erros. Por IP: um limite maior (várias pessoas podem dividir o mesmo IP, ex.: laboratório).
$q = $pdo->prepare("SELECT SUM(email = ?), SUM(ip = ?) FROM login_tentativas
                     WHERE (email = ? OR ip = ?) AND email NOT LIKE 'reset:%' AND criado_em > NOW() - INTERVAL ? MINUTE");
$q->execute([$email, $ip, $email, $ip, LOGIN_JANELA_MINUTOS]);
[$errosConta, $errosIp] = array_map('intval', $q->fetch(PDO::FETCH_NUM));
if ($errosConta >= LOGIN_MAX_TENTATIVAS || $errosIp >= LOGIN_MAX_TENTATIVAS * 4) {
    respond(['ok' => false, 'message' => 'Muitas tentativas erradas. Aguarde ' . LOGIN_JANELA_MINUTOS . ' minutos e tente de novo, ou use "Esqueci minha senha".'], 429);
}

$q = $pdo->prepare('SELECT id, nome, email, senha, nivel FROM usuarios WHERE email = ? LIMIT 1');
$q->execute([$email]);
$u = $q->fetch();
$valid = false;
if ($u) {
    $valid = password_verify($password, (string)$u['senha']);
    // Compatibilidade com senhas MD5 de bancos antigos: no primeiro login certo, troca por bcrypt.
    if (!$valid && strlen((string)$u['senha']) === 32 && hash_equals((string)$u['senha'], md5($password))) {
        $valid = true;
        $pdo->prepare('UPDATE usuarios SET senha = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
} else {
    password_verify($password, '$2y$10$gpiTvcMXG7qNRNe9WlHdRe8SuWb.OzmleYmoIf5anzbXFc8UlQNLq'); // mesmo tempo de resposta com e sem usuário
}

if (!$valid) {
    $pdo->prepare('INSERT INTO login_tentativas (email, ip) VALUES (?, ?)')->execute([$email, $ip]);
    respond(['ok' => false, 'message' => 'E-mail ou senha incorretos.'], 401);
}

$pdo->prepare('DELETE FROM login_tentativas WHERE email = ? OR criado_em < NOW() - INTERVAL 1 DAY')->execute([$email]);
$voltar = (string)($data['voltar'] ?? '');

// Login direto: duas etapas desligada, ou este navegador foi marcado como confiável há menos de CONFIAR_DIAS dias.
if (!LOGIN_DUAS_ETAPAS || dispositivo_atual_confiavel($pdo, (int)$u['id'])) {
    respond(['ok' => true, 'message' => 'Login realizado.', 'redirect' => login_concluir($u, $voltar)]);
}

// Verificação em duas etapas: a senha está certa, mas só entra depois de digitar o código enviado por e-mail.
$r = login_pedir_codigo($pdo, $u, $voltar);
respond($r, (int)($r['status'] ?? 200));
