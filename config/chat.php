<?php
declare(strict_types=1);

/*
 * Chat de atendimento (botão flutuante da loja <-> seção "Atendimento" do painel admin).
 *
 * Cada cliente tem no máximo UMA conversa aberta. Cliente logado é identificado pela conta;
 * visitante informa nome e e-mail e a conversa fica guardada na sessão (se ele entrar na conta
 * depois, a conversa passa para a conta dele).
 * Com o assistente de IA ligado (config/ia.php), a conversa começa com atendimento = 'ia' e passa para
 * 'humano' quando o cliente pede um atendente, quando a IA decide transferir ou quando o admin responde.
 * As mensagens chegam por consulta periódica (o navegador pergunta a cada poucos segundos se há
 * mensagem nova), então funciona em qualquer hospedagem PHP comum, inclusive no XAMPP.
 */

const CHAT_MAX_TEXTO = 1000;          // caracteres por mensagem
const CHAT_MAX_POR_MINUTO = 15;       // anti-spam: mensagens por conversa a cada minuto

/** Cria as tabelas do chat se ainda não existirem (bancos criados antes desta versão). Mesmo SQL de sql/atualizar-chat.sql. */
function chat_preparar_tabelas(PDO $pdo): void {
    static $feito = false;
    if ($feito) return;
    $feito = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_conversas (
        id                 int(11) NOT NULL AUTO_INCREMENT,
        id_usuario         int(11) DEFAULT NULL,
        nome               varchar(100) NOT NULL,
        email              varchar(100) NOT NULL,
        status             enum('aberta','encerrada') NOT NULL DEFAULT 'aberta',
        atendimento        enum('ia','humano') NOT NULL DEFAULT 'humano',
        nao_lidas_admin    int(11) NOT NULL DEFAULT 0,
        nao_lidas_cliente  int(11) NOT NULL DEFAULT 0,
        pagina             varchar(200) DEFAULT NULL,
        criado_em          datetime NOT NULL DEFAULT current_timestamp(),
        atualizado_em      datetime NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (id),
        KEY idx_chat_usuario (id_usuario),
        KEY idx_chat_status (status, atualizado_em),
        CONSTRAINT fk_chat_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS chat_mensagens (
        id           int(11) NOT NULL AUTO_INCREMENT,
        id_conversa  int(11) NOT NULL,
        autor        enum('cliente','admin','ia') NOT NULL,
        texto        varchar(1000) NOT NULL,
        criado_em    datetime NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (id),
        KEY idx_chat_msg_conversa (id_conversa, id),
        CONSTRAINT fk_chat_msg_conversa FOREIGN KEY (id_conversa) REFERENCES chat_conversas (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    // Assistente de IA: bancos de antes desta versão ganham a coluna "atendimento" e o autor "ia".
    if (!$pdo->query("SHOW COLUMNS FROM chat_conversas LIKE 'atendimento'")->fetch()) {
        $pdo->exec("ALTER TABLE chat_conversas ADD atendimento enum('ia','humano') NOT NULL DEFAULT 'humano' AFTER status");
    }
    $autor = $pdo->query("SHOW COLUMNS FROM chat_mensagens LIKE 'autor'")->fetch();
    if ($autor && !str_contains((string)$autor['Type'], "'ia'")) {
        $pdo->exec("ALTER TABLE chat_mensagens MODIFY autor enum('cliente','admin','ia') NOT NULL");
    }
}

/** Limpa e valida o texto de uma mensagem. Retorna null se estiver vazio. */
function chat_texto(mixed $t): ?string {
    $t = trim(preg_replace("/\r\n?/", "\n", (string)$t) ?? '');
    $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? '';   // no máximo uma linha em branco seguida
    if ($t === '') return null;
    return mb_substr($t, 0, CHAT_MAX_TEXTO);
}

/** Mensagens de uma conversa com id maior que $desde (para buscar só as novas). */
function chat_mensagens(PDO $pdo, int $conversaId, int $desde = 0): array {
    $q = $pdo->prepare('SELECT id, autor, texto, criado_em FROM chat_mensagens WHERE id_conversa = ? AND id > ? ORDER BY id LIMIT 200');
    $q->execute([$conversaId, $desde]);
    return array_map(fn($m) => ['id' => (int)$m['id'], 'autor' => $m['autor'], 'texto' => $m['texto'], 'criado_em' => $m['criado_em']], $q->fetchAll());
}

/** Grava uma mensagem e atualiza a conversa (contador de não lidas do outro lado). */
function chat_gravar(PDO $pdo, int $conversaId, string $autor, string $texto): int {
    if ($autor === 'cliente') {
        $q = $pdo->prepare("SELECT COUNT(*) FROM chat_mensagens WHERE id_conversa = ? AND autor = 'cliente' AND criado_em >= NOW() - INTERVAL 1 MINUTE");
        $q->execute([$conversaId]);
        if ((int)$q->fetchColumn() >= CHAT_MAX_POR_MINUTO) throw new InvalidArgumentException('Muitas mensagens seguidas. Aguarde um pouco.');
    }
    $pdo->prepare('INSERT INTO chat_mensagens (id_conversa, autor, texto) VALUES (?, ?, ?)')->execute([$conversaId, $autor, $texto]);
    $id = (int)$pdo->lastInsertId();
    $campo = $autor === 'cliente' ? 'nao_lidas_admin' : 'nao_lidas_cliente';
    $pdo->prepare("UPDATE chat_conversas SET {$campo} = {$campo} + 1, atualizado_em = NOW() WHERE id = ?")->execute([$conversaId]);   // campo de lista fixa
    return $id;
}
