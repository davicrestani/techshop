<?php
require __DIR__ . '/_bootstrap.php';
http_response_code(404);
$titulo = 'Página não encontrada';
$css = ['styles/checkout.css'];
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="result-box">
  <div class="result-icon" aria-hidden="true">🔍</div>
  <h1>Página não encontrada</h1>
  <p>O endereço que você abriu não existe ou foi removido.</p>
  <div class="result-actions"><a class="btn-a" href="techshop-loja-virtual.php">Ir para a página inicial</a><a class="btn-a sec" href="produtos.php">Ver produtos</a></div>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
