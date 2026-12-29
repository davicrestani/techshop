<?php
// Reenvia o código por e-mail ("esqueci minha senha" ou verificação em duas etapas do login),
// respeitando o intervalo mínimo entre envios.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/verificacao.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$finalidade = (string)(body()['finalidade'] ?? '') === 'login' ? 'login' : 'senha';
$pdo = db();

if ($finalidade === 'login') {
    $p = $_SESSION['login_pendente'] ?? null;
    if (!$p || time() - (int)$p['desde'] > LOGIN_PENDENTE_MINUTOS * 60) {
        unset($_SESSION['login_pendente']);
        respond(['ok' => false, 'message' => 'Entre com seu e-mail e senha de novo.', 'reiniciar' => true], 401);
    }
} else {
    $p = $_SESSION['reset_pendente'] ?? null;
    if (!$p) respond(['ok' => false, 'message' => 'Informe seu e-mail novamente.', 'redirect' => 'esqueci-senha.php'], 401);
}

$q = $pdo->prepare('SELECT id, nome, email FROM usuarios WHERE id = ?');
$q->execute([(int)$p['id']]);
$u = $q->fetch();
// E-mail que não tem conta: responde igual, sem enviar nada (não revela quem é cliente).
if (!$u) respond(['ok' => true, 'message' => 'Se o e-mail estiver cadastrado, enviamos um novo código.', 'espera' => CODIGO_REENVIO_SEGUNDOS]);

$bloqueio = codigo_bloqueio_envio($pdo, (int)$u['id'], $finalidade);
if ($bloqueio) respond(['ok' => false, 'message' => $bloqueio], 429);
codigo_enviar_email((string)$u['email'], (string)$u['nome'], codigo_gerar($pdo, (int)$u['id'], $finalidade), $finalidade);
respond(['ok' => true, 'message' => 'Enviamos um novo código para ' . email_mascarado((string)$u['email']) . '.', 'espera' => CODIGO_REENVIO_SEGUNDOS]);
