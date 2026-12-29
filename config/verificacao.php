<?php
declare(strict_types=1);
require_once __DIR__ . '/loja.php';
require_once __DIR__ . '/email.php';

/*
 * Código de verificação de 6 dígitos enviado por e-mail. Prova que a pessoa é dona do e-mail. Finalidades:
 *   'senha' = "Esqueci minha senha": só deixa criar uma nova senha depois do código.
 *   'login' = verificação em duas etapas: depois de acertar a senha, só entra com o código (LOGIN_DUAS_ETAPAS).
 *
 * O código nunca fica guardado em texto no banco, só o hash (como uma senha). Ele vale por
 * CODIGO_VALIDADE_MINUTOS, aceita CODIGO_MAX_TENTATIVAS erros e só pode ser usado uma vez.
 */

/** Gera um código novo de 6 dígitos para o usuário (invalida os anteriores da mesma finalidade). */
function codigo_gerar(PDO $pdo, int $userId, string $finalidade): string {
    $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->prepare('UPDATE codigos_verificacao SET usado_em = NOW() WHERE id_usuario = ? AND finalidade = ? AND usado_em IS NULL')
        ->execute([$userId, $finalidade]);
    $pdo->prepare('INSERT INTO codigos_verificacao (id_usuario, finalidade, codigo_hash, expira_em) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)')
        ->execute([$userId, $finalidade, password_hash($codigo, PASSWORD_DEFAULT), CODIGO_VALIDADE_MINUTOS]);
    return $codigo;
}

/**
 * Pode enviar outro código agora? Retorna null se pode, ou a mensagem explicando por que não.
 * (Espera CODIGO_REENVIO_SEGUNDOS se ainda houver um código válido e no máximo CODIGO_MAX_POR_HORA por hora.)
 */
function codigo_bloqueio_envio(PDO $pdo, int $userId, string $finalidade): ?string {
    // A espera só vale enquanto existir um código ainda utilizável (não usado, não vencido, sem tentativas esgotadas).
    $q = $pdo->prepare('SELECT COUNT(*) AS total,
                               TIMESTAMPDIFF(SECOND, MAX(CASE WHEN usado_em IS NULL AND expira_em > NOW() AND tentativas < ? THEN criado_em END), NOW()) AS desde
                          FROM codigos_verificacao WHERE id_usuario = ? AND finalidade = ? AND criado_em > NOW() - INTERVAL 1 HOUR');
    $q->execute([CODIGO_MAX_TENTATIVAS, $userId, $finalidade]);
    $r = $q->fetch();
    if ((int)$r['total'] >= CODIGO_MAX_POR_HORA) return 'Muitos códigos enviados. Tente de novo daqui a uma hora.';
    if ($r['desde'] !== null && (int)$r['desde'] < CODIGO_REENVIO_SEGUNDOS) {
        return 'Aguarde ' . (CODIGO_REENVIO_SEGUNDOS - (int)$r['desde']) . ' segundos para pedir outro código.';
    }
    return null;
}

/**
 * Confere o código digitado. Retorna ['ok' => bool, 'mensagem' => string].
 * Cada erro conta uma tentativa; ao acertar, o código é marcado como usado (não serve de novo).
 */
function codigo_verificar(PDO $pdo, int $userId, string $finalidade, string $codigo): array {
    $codigo = preg_replace('/\D/', '', $codigo) ?? '';
    $q = $pdo->prepare('SELECT id, codigo_hash, tentativas, expira_em > NOW() AS valido FROM codigos_verificacao
                         WHERE id_usuario = ? AND finalidade = ? AND usado_em IS NULL ORDER BY id DESC LIMIT 1');
    $q->execute([$userId, $finalidade]);
    $c = $q->fetch();
    if (!$c) return ['ok' => false, 'mensagem' => 'Peça um novo código.'];
    if (!(int)$c['valido']) return ['ok' => false, 'mensagem' => 'Este código expirou. Peça um novo.'];
    if ((int)$c['tentativas'] >= CODIGO_MAX_TENTATIVAS) return ['ok' => false, 'mensagem' => 'Muitas tentativas erradas. Peça um novo código.'];

    if (strlen($codigo) !== 6 || !password_verify($codigo, (string)$c['codigo_hash'])) {
        $pdo->prepare('UPDATE codigos_verificacao SET tentativas = tentativas + 1 WHERE id = ?')->execute([$c['id']]);
        $restam = CODIGO_MAX_TENTATIVAS - (int)$c['tentativas'] - 1;
        return ['ok' => false, 'mensagem' => $restam > 0 ? "Código incorreto. Você ainda tem {$restam} tentativa(s)." : 'Código incorreto. Peça um novo código.'];
    }
    $pdo->prepare('UPDATE codigos_verificacao SET usado_em = NOW() WHERE id = ?')->execute([$c['id']]);
    return ['ok' => true, 'mensagem' => 'Código confirmado.'];
}

/** Envia o código para o e-mail da conta ($finalidade: 'senha' ou 'login'). */
function codigo_enviar_email(string $email, string $nome, string $codigo, string $finalidade = 'senha'): bool {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $login = $finalidade === 'login';
    $html = email_layout($login ? 'Seu código de acesso' : 'Código para criar uma nova senha',
        '<p>Olá, ' . $h(strtok($nome, ' ') ?: $nome) . '! '
        . ($login ? 'Alguém acabou de entrar na sua conta TechShop com a senha correta. Para concluir o login, use o código abaixo:'
                  : 'Recebemos um pedido para criar uma nova senha na sua conta TechShop. Use o código abaixo:') . '</p>'
        . '<p style="font:bold 34px/1.2 Arial,sans-serif;letter-spacing:10px;background:#f1f5f9;border-radius:10px;padding:16px;text-align:center;margin:18px 0">' . $h($codigo) . '</p>'
        . '<p style="font-size:13px;color:#667085">O código vale por ' . CODIGO_VALIDADE_MINUTOS . ' minutos e só pode ser usado uma vez. '
        . 'Nunca informe este código a ninguém — a TechShop não pede códigos por telefone ou mensagem.</p>'
        . '<p style="font-size:13px;color:#667085">' . ($login
            ? 'Não foi você? Não informe o código e troque sua senha em "Esqueci minha senha": alguém pode conhecê-la.'
            : 'Não foi você? Ignore este e-mail; sua senha continua a mesma.') . '</p>');
    return enviar_email($email, $login ? 'Seu código de acesso — TechShop' : 'Seu código para redefinir a senha — TechShop', $html);
}

/**
 * 1ª etapa do login concluída (senha certa): guarda o login pendente na sessão e envia o código por e-mail.
 * Retorna a resposta para o navegador mostrar a tela do código.
 */
function login_pedir_codigo(PDO $pdo, array $u, string $voltar = ''): array {
    unset($_SESSION['reset_pendente'], $_SESSION['user_id']);
    session_regenerate_id(true);
    $_SESSION['login_pendente'] = ['id' => (int)$u['id'], 'voltar' => $voltar, 'desde' => time()];
    $email = email_mascarado((string)$u['email']);

    $bloqueio = codigo_bloqueio_envio($pdo, (int)$u['id'], 'login');
    $espera = CODIGO_REENVIO_SEGUNDOS;
    if ($bloqueio === null) {
        codigo_enviar_email((string)$u['email'], (string)$u['nome'], codigo_gerar($pdo, (int)$u['id'], 'login'), 'login');
        $msg = "Enviamos um código de 6 dígitos para {$email}. Ele vale por " . CODIGO_VALIDADE_MINUTOS . ' minutos.';
    } elseif (str_starts_with($bloqueio, 'Muitos')) {
        unset($_SESSION['login_pendente']);
        return ['ok' => false, 'message' => $bloqueio, 'status' => 429];
    } else {
        // Entrou de novo logo em seguida: o código enviado há pouco continua valendo.
        $msg = "Já enviamos um código para {$email} há pouco. Use esse código ou peça outro daqui a pouco.";
        if (preg_match('/(\d+) segundos/', $bloqueio, $m)) $espera = (int)$m[1];
    }
    return ['ok' => true, 'etapa' => 'codigo', 'message' => $msg, 'email' => $email, 'espera' => $espera];
}

/** "cr******@gmail.com" — mostra o e-mail sem revelar tudo. */
function email_mascarado(string $email): string {
    [$usuario, $dominio] = array_pad(explode('@', $email, 2), 2, '');
    $visivel = mb_substr($usuario, 0, min(2, max(1, mb_strlen($usuario) - 1)));
    return $visivel . str_repeat('•', max(3, mb_strlen($usuario) - mb_strlen($visivel))) . '@' . $dominio;
}

/* ---------- "Confiar neste navegador por 30 dias" ----------
 * O navegador guarda num cookie um token aleatório; no banco fica só o SHA-256 dele (dispositivos_confiaveis).
 * Enquanto o token valer, o login desse navegador pede só e-mail e senha. A senha continua obrigatória sempre.
 * O token só vale para a conta que o criou, e trocar a senha apaga todos os navegadores confiáveis da conta.
 */
const COOKIE_CONFIAVEL = 'ts_confiavel';

/** Registra um navegador confiável e devolve o token (que vai para o cookie). */
function dispositivo_criar(PDO $pdo, int $userId): string {
    $pdo->exec('DELETE FROM dispositivos_confiaveis WHERE expira_em < NOW()');   // limpeza dos vencidos
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('INSERT INTO dispositivos_confiaveis (id_usuario, token_hash, expira_em) VALUES (?, ?, NOW() + INTERVAL ? DAY)')
        ->execute([$userId, hash('sha256', $token), CONFIAR_DIAS]);
    return $token;
}

/** O token pertence a esta conta e ainda está no prazo? */
function dispositivo_valido(PDO $pdo, int $userId, string $token): bool {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    $q = $pdo->prepare('SELECT 1 FROM dispositivos_confiaveis WHERE token_hash = ? AND id_usuario = ? AND expira_em > NOW()');
    $q->execute([hash('sha256', $token), $userId]);
    return (bool)$q->fetchColumn();
}

/** Tira a confiança de todos os navegadores da conta (ao trocar a senha). */
function dispositivos_revogar(PDO $pdo, int $userId): void {
    $pdo->prepare('DELETE FROM dispositivos_confiaveis WHERE id_usuario = ?')->execute([$userId]);
}

/** Marca o navegador atual como confiável (grava o cookie). */
function dispositivo_confiar(PDO $pdo, int $userId): void {
    // Se este navegador já era confiável para outra conta, troca pelo novo token (um cookie por navegador).
    $antigo = (string)($_COOKIE[COOKIE_CONFIAVEL] ?? '');
    if ($antigo !== '') $pdo->prepare('DELETE FROM dispositivos_confiaveis WHERE token_hash = ?')->execute([hash('sha256', $antigo)]);
    setcookie(COOKIE_CONFIAVEL, dispositivo_criar($pdo, $userId), [
        'expires'  => time() + CONFIAR_DIAS * 86400,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,     // o JavaScript não lê o token
        'samesite' => 'Lax',
    ]);
}

/** Este navegador é confiável para esta conta? */
function dispositivo_atual_confiavel(PDO $pdo, int $userId): bool {
    return dispositivo_valido($pdo, $userId, (string)($_COOKIE[COOKIE_CONFIAVEL] ?? ''));
}

/* ---------- Sessão ---------- */

/** Conclui o login: cria a sessão do usuário e devolve para onde ir. */
function login_concluir(array $u, string $voltar = ''): string {
    $nivel = strtolower(trim((string)($u['nivel'] ?? 'usuario')));
    if (!in_array($nivel, ['admin', 'usuario'], true)) $nivel = 'usuario';
    unset($_SESSION['reset_pendente'], $_SESSION['login_pendente']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$u['id'];
    $_SESSION['nome'] = $u['nome'];
    $_SESSION['email'] = $u['email'];
    $_SESSION['nivel'] = $nivel;
    // Volta para a página onde o cliente estava (só páginas internas, nunca outro site).
    if ($nivel === 'admin') return 'admin.php';
    if (preg_match('/^[a-z0-9\-]+\.php(\?[A-Za-z0-9_=&%\-]*)?$/', $voltar) && !str_starts_with($voltar, 'auth-')) return $voltar;
    return 'minha-conta.php';
}

/** Os e-mails estão sendo salvos em arquivo (SMTP não configurado)? Usado para avisar na tela em modo de teste. */
function email_modo_teste(): bool {
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (is_file($autoload)) require_once $autoload;
    return empty(email_config()['smtp_host']) || !class_exists(\PHPMailer\PHPMailer\PHPMailer::class);
}
