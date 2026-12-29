<?php
declare(strict_types=1);

/*
 * Conexão com o MySQL/MariaDB.
 * XAMPP normalmente usa usuário root e senha vazia.
 */
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'projeto_tcc');
define('DB_USER', 'root');
define('DB_PASS', '');

date_default_timezone_set('America/Sao_Paulo');

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Mesmo fuso do PHP (Brasília), para NOW() e as datas dos pedidos baterem.
    $pdo->exec("SET time_zone = '-03:00'");
    return $pdo;
}
