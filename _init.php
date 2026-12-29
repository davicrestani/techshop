<?php
/*
 * Base dos endpoints de dados (respondem JSON). Inclui _bootstrap.php e:
 *  - exige o token CSRF em toda requisição que altera dados (POST, PUT, PATCH, DELETE);
 *  - só aceita corpo em JSON (formulários de outros sites não conseguem enviar JSON).
 */
declare(strict_types=1);
require_once __DIR__ . '/_bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Corpo da requisição em JSON (array vazio se não for JSON válido). */
function body(): array {
    $json = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($json) ? $json : [];
}

function require_login(): int {
    if (empty($_SESSION['user_id'])) respond(['ok' => false, 'message' => 'Faça login para continuar.'], 401);
    return (int)$_SESSION['user_id'];
}

function require_admin(): int {
    $id = require_login();
    if (($_SESSION['nivel'] ?? '') !== 'admin') respond(['ok' => false, 'message' => 'Acesso permitido somente ao administrador.'], 403);
    return $id;
}

// Proteção CSRF automática para tudo que não seja leitura.
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($metodo, ['GET', 'HEAD', 'OPTIONS'], true)) {
    $enviado = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
        respond(['ok' => false, 'message' => 'Sessão expirada ou requisição inválida. Recarregue a página e tente novamente.'], 403);
    }
}
