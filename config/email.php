<?php
declare(strict_types=1);
require_once __DIR__ . '/loja.php';

/*
 * Envio de e-mails (confirmação de pedido, redefinição de senha).
 *
 * - Com SMTP configurado em config/email.local.php (ex.: Gmail com "senha de app"), envia de verdade via PHPMailer.
 * - Sem configuração (padrão no XAMPP), o e-mail é SALVO em storage/emails/ como .html, para você abrir e
 *   demonstrar na apresentação sem precisar de um servidor de e-mail.
 */

function email_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $file = __DIR__ . '/email.local.php';
    $cfg = is_file($file) ? (array)(require $file) : [];
    // Senha de app do Gmail costuma ser copiada com espaços ("abcd efgh ijkl mnop"): o Gmail aceita sem eles.
    if (isset($cfg['smtp_senha'])) $cfg['smtp_senha'] = str_replace(' ', '', (string)$cfg['smtp_senha']);
    if (!empty($cfg['smtp_senha']) && str_contains((string)$cfg['smtp_senha'], 'SENHA_DE_APP')) $cfg['smtp_host'] = '';  // exemplo não preenchido
    return $cfg;
}

function email_pasta(): string {
    return dirname(__DIR__) . '/storage/emails';
}

function enviar_email(string $para, string $assunto, string $html): bool {
    $cfg = email_config();
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (is_file($autoload)) require_once $autoload;

    if (!empty($cfg['smtp_host']) && class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        try {
            $m = new \PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP();
            $m->Host = (string)$cfg['smtp_host'];
            $m->Port = (int)($cfg['smtp_port'] ?? 587);
            $m->SMTPAuth = !empty($cfg['smtp_usuario']);
            $m->Username = (string)($cfg['smtp_usuario'] ?? '');
            $m->Password = (string)($cfg['smtp_senha'] ?? '');
            // 587 = STARTTLS (Gmail), 465 = SSL. Outras portas: usa TLS automaticamente se o servidor oferecer.
            if ($m->Port === 465) $m->SMTPSecure = 'ssl';
            elseif ($m->Port === 587) $m->SMTPSecure = 'tls';
            $m->Timeout = 15;
            $m->CharSet = 'UTF-8';
            $m->setFrom((string)($cfg['remetente'] ?? $m->Username), (string)($cfg['remetente_nome'] ?? 'TechShop'));
            $m->addAddress($para);
            $m->isHTML(true);
            $m->Subject = $assunto;
            $m->Body = $html;
            // Versão em texto puro (para leitores de e-mail sem HTML): quebra linha no fim de cada bloco
            $texto = preg_replace('#<(br|/p|/div|/h1|/tr)[^>]*>#i', "\n", $html);
            $m->AltBody = trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($texto), ENT_QUOTES, 'UTF-8')));
            $m->send();
            return true;
        } catch (Throwable $e) {
            error_log('E-mail não enviado para ' . $para . ': ' . $e->getMessage());
            // continua e salva em arquivo, para não perder a mensagem
        }
    }

    $pasta = email_pasta();
    if (!is_dir($pasta) && !mkdir($pasta, 0775, true) && !is_dir($pasta)) return false;
    $arquivo = $pasta . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.html';
    $cabecalho = '<!-- Para: ' . htmlspecialchars($para) . ' | Assunto: ' . htmlspecialchars($assunto) . " -->\n"
               . '<p style="font:13px Arial;color:#667085;border-bottom:1px solid #ddd;padding-bottom:8px">'
               . '<b>Para:</b> ' . htmlspecialchars($para) . '<br><b>Assunto:</b> ' . htmlspecialchars($assunto)
               . '<br><i>(modo de teste: e-mail salvo em arquivo porque o SMTP não está configurado)</i></p>';
    return file_put_contents($arquivo, $cabecalho . $html) !== false;
}

/** Moldura padrão dos e-mails da loja. */
function email_layout(string $titulo, string $conteudo): string {
    $t = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');
    return '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#18212f">'
         . '<div style="background:#111827;color:#fff;padding:18px 24px;border-radius:12px 12px 0 0;font-size:20px;font-weight:bold">TechShop</div>'
         . '<div style="border:1px solid #e5e7eb;border-top:0;padding:24px;border-radius:0 0 12px 12px">'
         . '<h1 style="font-size:20px;margin:0 0 14px">' . $t . '</h1>' . $conteudo
         . '<p style="color:#667085;font-size:12px;margin-top:24px">Este é um e-mail automático da TechShop.</p></div></div>';
}

/** Tabela de itens + totais do pedido, usada nos e-mails. */
function email_resumo_pedido(PDO $pdo, array $p): string {
    require_once __DIR__ . '/pedidos.php';
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $r = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
    $linhas = '';
    foreach (pedido_itens($pdo, (int)$p['id']) as $i) {
        $linhas .= '<tr><td style="padding:6px 0">' . (int)$i['quantidade'] . ' × ' . $h($i['nome']) . '</td><td style="text-align:right">' . $r($i['subtotal']) . '</td></tr>';
    }
    return '<table style="width:100%;border-collapse:collapse;font-size:14px">' . $linhas
         . ($p['desconto'] > 0 ? '<tr><td>Desconto (' . $h($p['cupom']) . ')</td><td style="text-align:right">− ' . $r($p['desconto']) . '</td></tr>' : '')
         . '<tr><td>Frete (' . $h($p['entrega']) . ')</td><td style="text-align:right">' . $r($p['frete']) . '</td></tr>'
         . '<tr><td style="font-weight:bold;padding-top:8px">Total</td><td style="text-align:right;font-weight:bold">' . $r($p['total']) . '</td></tr></table>'
         . '<p style="margin-top:16px"><b>Entrega:</b> ' . $h($p['rua']) . ', ' . $h($p['numero']) . ' — ' . $h($p['bairro']) . ', ' . $h($p['cidade']) . '/' . $h($p['estado']) . ' — CEP ' . $h($p['cep']) . '</p>';
}

/** E-mail quando o cliente finaliza o pedido (ainda aguardando o pagamento). */
function email_pedido_recebido(PDO $pdo, int $pedidoId): void {
    $q = $pdo->prepare('SELECT * FROM finalizar_pedido WHERE id = ?');
    $q->execute([$pedidoId]);
    $p = $q->fetch();
    if (!$p) return;
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $html = '<p>Olá, ' . $h($p['nome']) . '! Recebemos o seu pedido <b>#' . $pedidoId . '</b>. Forma de pagamento escolhida: <b>' . $h($p['pagamento']) . '</b>.</p>'
          . email_resumo_pedido($pdo, $p)
          . '<p>Os produtos ficam reservados por ' . PEDIDO_EXPIRA_HORAS . ' horas enquanto aguardamos o pagamento. '
          . 'Assim que ele for confirmado, avisamos por e-mail. Acompanhe em <b>Minha conta &gt; Meus pedidos</b>.</p>'
          . '<p style="font-size:12px;color:#667085">A TechShop é uma loja de demonstração (projeto acadêmico): nenhum valor é cobrado.</p>';
    enviar_email((string)$p['email'], 'Pedido #' . $pedidoId . ' recebido — TechShop', email_layout('Pedido recebido!', $html));
}

/** E-mail quando o administrador confirma o pagamento. */
function email_pedido_aprovado(PDO $pdo, int $pedidoId): void {
    $q = $pdo->prepare('SELECT * FROM finalizar_pedido WHERE id = ?');
    $q->execute([$pedidoId]);
    $p = $q->fetch();
    if (!$p) return;
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $html = '<p>Olá, ' . $h($p['nome']) . '! O pagamento do seu pedido <b>#' . $pedidoId . '</b> foi confirmado. Agora é com a gente: '
          . 'vamos separar os produtos e avisar quando forem enviados.</p>'
          . email_resumo_pedido($pdo, $p)
          . '<p>Acompanhe em <b>Minha conta &gt; Meus pedidos</b>.</p>';
    enviar_email((string)$p['email'], 'Pagamento confirmado — pedido #' . $pedidoId, email_layout('Pagamento confirmado!', $html));
}
