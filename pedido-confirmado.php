<?php
// Tela depois de finalizar a compra: número do pedido, situação do pagamento e resumo.
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/pedidos.php';
$u = pagina_exige_login('usuario');

$pdo = db();
$q = $pdo->prepare('SELECT * FROM finalizar_pedido WHERE id = ? AND id_usuario = ?');
$q->execute([(int)($_GET['pedido'] ?? 0), $u['id']]);
$p = $q->fetch();
if (!$p) { header('Location: minha-conta.php#pedidos'); exit; }

$itens = pedido_itens($pdo, (int)$p['id']);
$pago = in_array($p['status_pagamento'], STATUS_PAGOS, true);
$pendente = $p['status_pagamento'] === 'pendente';

[$icone, $tituloTela] = match (true) {
    $pago     => ['✅', 'Pagamento confirmado!'],
    $pendente => ['🎉', 'Pedido recebido!'],
    default   => ['⚠️', 'Pagamento não concluído'],
};

$titulo = 'Pedido #' . $p['id'];
$css = ['styles/checkout.css'];
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="result-box" id="pedidoBox">
  <div class="result-icon" aria-hidden="true"><?= $icone ?></div>
  <h1><?= e($tituloTela) ?></h1>
  <p>Pedido <strong>#<?= (int)$p['id'] ?></strong> · <?= e(pedido_status_texto($p)) ?></p>

  <?php if ($pendente): ?>
    <div class="pay-box">
      <strong>Pagamento por <?= e(FORMAS_PAGAMENTO[$p['pagamento']] ?? $p['pagamento']) ?></strong>
      <p>Os produtos ficam reservados por <?= PEDIDO_EXPIRA_HORAS ?> horas. Assim que o pagamento for confirmado pela loja,
         o status muda para <b>Pago</b> e você recebe um e-mail.</p>
      <p class="demo-note">A TechShop é uma loja de demonstração (projeto acadêmico): não faça nenhum pagamento.
         Para continuar o fluxo, o administrador confirma o pagamento no painel.</p>
    </div>

  <?php elseif ($pago && pagamento_simulado()): ?>
    <div class="pay-box paid">
      <strong>Pagamento aprovado por <?= e(FORMAS_PAGAMENTO[$p['pagamento']] ?? $p['pagamento']) ?></strong>
      <p>Seu pedido já foi enviado para a loja e vai ser preparado. Você recebe um e-mail a cada atualização
         e pode acompanhar tudo em <b>Minha conta</b>.</p>
      <p class="demo-note">Loja de demonstração (projeto acadêmico): o pagamento foi simulado e nenhum valor foi cobrado.</p>
    </div>

  <?php elseif (!$pago): ?>
    <div class="pay-box">
      <strong><?= e(STATUS_PAGAMENTO[$p['status_pagamento']] ?? 'Pagamento não concluído') ?></strong>
      <p>Nenhum valor foi cobrado e os produtos voltaram para o estoque. Você pode fazer o pedido de novo quando quiser.</p>
    </div>
  <?php endif; ?>

  <ul class="items order-summary">
    <?php foreach ($itens as $i): ?>
      <li><span><?= (int)$i['quantidade'] ?> × <?= e($i['nome']) ?></span><b><?= dinheiro($i['subtotal']) ?></b></li>
    <?php endforeach; ?>
    <?php if ($p['desconto'] > 0): ?><li><span>Desconto (<?= e($p['cupom']) ?>)</span><b>− <?= dinheiro($p['desconto']) ?></b></li><?php endif; ?>
    <li><span>Frete (<?= e($p['entrega']) ?>)</span><b><?= dinheiro($p['frete']) ?></b></li>
    <li class="total"><span>Total</span><b><?= dinheiro($p['total']) ?></b></li>
  </ul>

  <div class="result-actions">
    <a class="btn-a" href="minha-conta.php?pedido=<?= (int)$p['id'] ?>#pedidos">Acompanhar pedido</a>
    <a class="btn-a sec" href="produtos.php">Continuar comprando</a>
  </div>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
