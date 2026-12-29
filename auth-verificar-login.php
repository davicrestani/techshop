<?php
// Verificação em duas etapas, 2ª etapa do login: confere o código enviado por e-mail e cria a sessão.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/verificacao.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$d = body();
// "Usar outra conta": desiste do login pendente.
if (!empty($d['cancelar'])) {
    unset($_SESSION['login_pendente']);
    respond(['ok' => true]);
}

$p = $_SESSION['login_pendente'] ?? null;
if (!$p || time() - (int)$p['desde'] > LOGIN_PENDENTE_MINUTOS * 60) {
    unset($_SESSION['login_pendente']);
    respond(['ok' => false, 'message' => 'O tempo para digitar o código acabou. Entre com seu e-mail e senha de novo.', 'reiniciar' => true], 401);
}

$pdo = db();
$r = codigo_verificar($pdo, (int)$p['id'], 'login', (string)($d['codigo'] ?? ''));
if (!$r['ok']) respond(['ok' => false, 'message' => $r['mensagem']], 422);

$q = $pdo->prepare('SELECT id, nome, email, nivel FROM usuarios WHERE id = ?');
$q->execute([(int)$p['id']]);
$u = $q->fetch();
if (!$u) {
    unset($_SESSION['login_pendente']);
    respond(['ok' => false, 'message' => 'Conta não encontrada.', 'reiniciar' => true], 401);
}
// "Confiar neste navegador por 30 dias": nos próximos logins daqui, só e-mail e senha.
if (!empty($d['confiar'])) dispositivo_confiar($pdo, (int)$u['id']);
respond(['ok' => true, 'message' => 'Código confirmado.', 'redirect' => login_concluir($u, (string)$p['voltar'])]);
