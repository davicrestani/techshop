<?php
require __DIR__ . '/_init.php';
require_once __DIR__ . '/config/validacao.php';
require_once __DIR__ . '/config/verificacao.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$data = body();
$name = trim((string)($data['nome'] ?? ''));
$email = strtolower(trim((string)($data['email'] ?? '')));
$password = (string)($data['senha'] ?? '');
if (mb_strlen($name) < 3 || mb_strlen($name) > 100) respond(['ok' => false, 'message' => 'Informe seu nome completo.'], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) respond(['ok' => false, 'message' => 'Informe um e-mail válido.'], 422);
if (!senha_valida($password)) respond(['ok' => false, 'message' => SENHA_REGRA], 422);

try {
    $pdo = db();
    $pdo->prepare('INSERT INTO usuarios (nome, email, senha, nivel) VALUES (?, ?, ?, ?)')
        ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'usuario']);
    $u = ['id' => (int)$pdo->lastInsertId(), 'nome' => $name, 'email' => $email, 'nivel' => 'usuario'];
    respond(['ok' => true, 'message' => 'Conta criada com sucesso.', 'redirect' => login_concluir($u)], 201);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') respond(['ok' => false, 'message' => 'Este e-mail já está cadastrado.'], 409);
    error_log($e->getMessage());
    respond(['ok' => false, 'message' => 'Erro ao criar a conta.'], 500);
}
