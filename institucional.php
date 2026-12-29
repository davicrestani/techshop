<?php
// Páginas institucionais do rodapé (texto fixo). ?p=sobre|privacidade|termos|ajuda|trocas
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/frete.php';
require_once __DIR__ . '/config/ia.php';

$paginas = [
    'sobre' => ['Sobre a TechShop', '
        <p>A TechShop é uma loja virtual de hardware, periféricos e monitores criada como Trabalho de Conclusão de Curso.
        O objetivo é oferecer uma experiência de compra simples para quem quer montar ou atualizar o próprio computador.</p>
        <p>Nosso diferencial é o <a href="monte-seu-pc.php">Monte seu PC</a>, que confere automaticamente a compatibilidade entre
        processador, placa-mãe, memória, gabinete e fonte antes da compra.</p>
        <p><strong>Importante:</strong> esta é uma loja fictícia para fins acadêmicos. Nenhum produto é enviado de verdade.</p>'],
    'privacidade' => ['Política de privacidade', '
        <p>Esta política explica, de acordo com a Lei Geral de Proteção de Dados (LGPD — Lei 13.709/2018), quais dados coletamos e por quê.</p>
        <h2>Dados que coletamos</h2>
        <ul><li><strong>Cadastro:</strong> nome, e-mail e senha (guardada apenas como hash bcrypt, nunca a senha em si).</li>
        <li><strong>Pedidos:</strong> CPF, telefone e endereço, necessários para a nota fiscal, o pagamento e a entrega.</li>
        <li><strong>Segurança:</strong> endereço IP das tentativas de login, mantido por até 1 dia para impedir ataques de força bruta.</li>
        <li><strong>Atendimento:</strong> nome, e-mail e as mensagens que você envia pelo chat, para podermos responder.</li></ul>' . (ia_ativa() ? '
        <h2>Assistente de IA no chat</h2>
        <p>O chat é atendido primeiro por um assistente de inteligência artificial (Google Gemini). Para responder, ele recebe as mensagens
        da conversa, o catálogo da loja e, se você estiver conectado, seus pedidos recentes (itens, valores, situação e código de rastreio).
        Nunca enviamos CPF, telefone, endereço ou senha. Se preferir falar só com uma pessoa, clique em “Falar com um atendente”.</p>' : '') . '
        <h2>Dados que NÃO coletamos</h2>
        <p>A loja aceita ' . (pagamento_simulado() ? 'apenas Pix' : 'apenas Pix e boleto') . ', então não pedimos nem guardamos número de cartão ou código de segurança.</p>
        <h2>Cookies</h2>
        <p>Usamos um cookie de sessão, essencial para manter você conectado e guardar o carrinho, e, só se você marcar “Confiar neste navegador por 30 dias”
        no login, um cookie que dispensa o código de verificação nesse navegador. Não usamos cookies de rastreamento ou publicidade.</p>
        <h2>Seus direitos</h2>
        <p>Você pode consultar seus dados e pedidos em <a href="minha-conta.php">Minha conta</a>, alterar seu nome e senha, e pedir a exclusão da conta pelo e-mail contato@techshop.com.br.
        Pedidos já pagos precisam ser mantidos pelo prazo exigido pela legislação fiscal.</p>'],
    'termos' => ['Termos de uso', '
        <p>Ao usar a TechShop você concorda em fornecer dados verdadeiros no cadastro e na compra.</p>
        <p>Os preços e o estoque podem mudar sem aviso. O valor cobrado é o do momento em que o pedido é criado.
        Os produtos ficam reservados por ' . PEDIDO_EXPIRA_HORAS . ' horas aguardando o pagamento; depois disso o pedido é cancelado automaticamente.</p>
        <p>Cupons de desconto têm regras próprias (valor mínimo, validade e limite de usos) e não são cumulativos.</p>'],
    'ajuda' => ['Central de ajuda', '
        <h2>Como acompanho meu pedido?</h2><p>Em <a href="minha-conta.php#pedidos">Minha conta</a>, clique no pedido para ver o andamento e o código de rastreio.</p>
        <h2>Quais as formas de pagamento?</h2><p>' . (pagamento_simulado()
            ? 'Pix, aprovado na hora em que você finaliza o pedido. Pagamento com cartão de crédito está em desenvolvimento. (Loja de demonstração: o pagamento é simulado e nenhum valor é cobrado.)'
            : 'Pix ou boleto bancário. Depois de finalizar o pedido, os produtos ficam reservados até a loja confirmar o pagamento.') . '</p>
        <h2>Quanto custa o frete?</h2><p>' . implode(' · ', array_map(fn($t, $v) => $t . ': R$ ' . number_format($v, 2, ',', '.') . ' (' . (FRETE_PRAZOS[$t] ?? '') . ')', array_keys(FRETES), FRETES)) . '.</p>
        <h2>Quando o pedido é liberado?</h2><p>' . (pagamento_simulado()
            ? 'Na hora: assim que você finaliza o pedido o pagamento é aprovado, o status fica “Pago” e você recebe um e-mail. Depois a loja prepara e envia, e o código de rastreio aparece em Minha conta.'
            : 'Assim que a loja confirma o pagamento (Pix costuma ser no mesmo dia; boleto, de 1 a 3 dias úteis). O status muda para “Pago” e você recebe um e-mail. Pedidos não pagos em ' . PEDIDO_EXPIRA_HORAS . ' horas são cancelados automaticamente.') . '</p>
        <h2>Esqueci minha senha</h2><p>Use <a href="esqueci-senha.php">Esqueci minha senha</a> para receber um código por e-mail e criar uma nova senha.</p>'],
    'trocas' => ['Trocas e devoluções', '
        <p><strong>Direito de arrependimento:</strong> pelo Código de Defesa do Consumidor (art. 49), você pode desistir de uma compra feita pela internet em até 7 dias após o recebimento, com reembolso integral.</p>
        <p><strong>Defeito:</strong> produtos com defeito podem ser trocados em até 90 dias (garantia legal), além da garantia do fabricante.</p>
        <p>Para solicitar, envie o número do pedido para contato@techshop.com.br.</p>'],
];
$p = (string)($_GET['p'] ?? 'sobre');
if (!isset($paginas[$p])) $p = 'sobre';
[$titulo, $html] = $paginas[$p];
$css = ['styles/checkout.css'];
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="container text-page">
  <h1><?= e($titulo) ?></h1>
  <?= $html /* texto fixo escrito acima, sem dados do usuário */ ?>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
