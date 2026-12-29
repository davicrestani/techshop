<?php
/*
 * Carregado por TODAS as páginas e endpoints: sessão segura, banco e funções comuns.
 * (O acesso direto pelo navegador a este arquivo é bloqueado no .htaccess.)
 */
declare(strict_types=1);
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/loja.php';
require_once __DIR__ . '/config/pagamento.php';   // formas_pagamento() e pagamento_simulado(), usados nas páginas

if (session_status() === PHP_SESSION_NONE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');   // não aceita IDs de sessão inventados
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,    // JavaScript não lê o cookie (protege contra roubo de sessão via XSS)
        'samesite' => 'Lax',   // outros sites não enviam o cookie em POST (proteção extra contra CSRF)
    ]);
    session_start();
}

/** Token anti-CSRF da sessão. Vai numa <meta> das páginas e o JS o envia no cabeçalho X-CSRF-Token. */
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

/**
 * Endereço de um CSS/JS com a data do arquivo (styles/x.css?v=...). Quando o arquivo muda, o endereço muda
 * e o navegador baixa a versão nova em vez de usar a antiga guardada no cache.
 */
function asset(string $arquivo): string {
    return $arquivo . '?v=' . (@filemtime(__DIR__ . '/' . $arquivo) ?: 1);
}

/** Escapa texto para HTML. */
function e(mixed $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function dinheiro(float|string|null $v): string {
    return 'R$ ' . number_format((float)$v, 2, ',', '.');
}

/** Usuário logado (ou null). */
function usuario_atual(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    return [
        'id'    => (int)$_SESSION['user_id'],
        'nome'  => (string)($_SESSION['nome'] ?? ''),
        'email' => (string)($_SESSION['email'] ?? ''),
        'nivel' => (string)($_SESSION['nivel'] ?? 'usuario'),
    ];
}

/** Páginas: impede o navegador de guardar em cache telas com dados pessoais. */
function sem_cache(): void {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

/** Páginas que exigem login. $nivel: 'admin', 'usuario' (cliente) ou null (qualquer um logado). */
function pagina_exige_login(?string $nivel = null): array {
    sem_cache();
    $u = usuario_atual();
    if (!$u) {
        header('Location: login.php?voltar=' . rawurlencode(basename($_SERVER['SCRIPT_NAME'] ?? '') . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING'])));
        exit;
    }
    if ($nivel === 'admin' && $u['nivel'] !== 'admin') { header('Location: minha-conta.php'); exit; }
    if ($nivel === 'usuario' && $u['nivel'] === 'admin') { header('Location: admin.php'); exit; }
    return $u;
}

/** Carrinho do usuário (cria se ainda não existir). */
function get_cart_id(PDO $pdo, int $userId): int {
    $q = $pdo->prepare('SELECT id FROM carrinho WHERE id_usuario = ? ORDER BY id DESC LIMIT 1');
    $q->execute([$userId]);
    $id = $q->fetchColumn();
    if ($id) return (int)$id;
    $pdo->prepare('INSERT INTO carrinho (id_usuario) VALUES (?)')->execute([$userId]);
    return (int)$pdo->lastInsertId();
}

/** Quantidade de itens no carrinho do usuário (para o número no ícone do carrinho). */
function ts_itens_no_carrinho(int $userId): int {
    try {
        $q = db()->prepare('SELECT COALESCE(SUM(ci.quantidade), 0) FROM carrinho c JOIN carrinho_itens ci ON ci.id_carrinho = c.id WHERE c.id_usuario = ?');
        $q->execute([$userId]);
        return (int)$q->fetchColumn();
    } catch (Throwable $e) {
        return 0;   // sem banco: mostra 0
    }
}

/** IP do visitante (usado no limite de tentativas de login). */
function ip_cliente(): string {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}
