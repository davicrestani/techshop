<?php
// "Esqueci minha senha", 2ª etapa: confere o código, grava a nova senha e já entra na conta.
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/validacao.php';
require_once __DIR__ . '/config/verificacao.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$p = $_SESSION['reset_pendente'] ?? null;
if (!$p || time() - (int)$p['desde'] > 30 * 60) {
    unset($_SESSION['reset_pendente']);
    respond(['ok' => false, 'message' => 'O pedido expirou. Informe seu e-mail novamente.', 'redirect' => 'esqueci-senha.php'], 401);
}
$d = body();
$senha = (string)($d['senha'] ?? '');
if (!senha_valida($senha)) respond(['ok' => false, 'message' => SENHA_REGRA], 422);

$pdo = db();
if (!(int)$p['id']) {
    // E-mail sem conta: responde como código errado, sem revelar que a conta não existe.
    $_SESSION['reset_pendente']['erros'] = ++$p['erros'];
    respond(['ok' => false, 'message' => $p['erros'] >= CODIGO_MAX_TENTATIVAS ? 'Código incorreto. Peça um novo código.' : 'Código incorreto.'], 422);
}
$r = codigo_verificar($pdo, (int)$p['id'], 'senha', (string)($d['codigo'] ?? ''));
if (!$r['ok']) respond(['ok' => false, 'message' => $r['mensagem']], 422);

$pdo->prepare('UPDATE usuarios SET senha = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $p['id']]);
dispositivos_revogar($pdo, (int)$p['id']);   // senha nova: nenhum navegador continua "confiável"
$q = $pdo->prepare('SELECT id, nome, email, nivel FROM usuarios WHERE id = ?');
$q->execute([$p['id']]);
$u = $q->fetch();
$pdo->prepare('DELETE FROM login_tentativas WHERE email = ?')->execute([$u['email']]);
// Quem acabou de provar que é dono do e-mail e criou a senha já entra direto.
respond(['ok' => true, 'message' => 'Senha alterada! Entrando na sua conta…', 'redirect' => login_concluir($u)]);
