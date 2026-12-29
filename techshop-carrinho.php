<?php
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/frete.php';
sem_cache();
$titulo = 'Meu carrinho';
$css = ['styles/carrinho.css'];
$bodyClass = 'cart-page';
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="container">
  <div class="page-head">
    <h1>Meu carrinho</h1>
    <p class="count" id="cartCountText" role="status">Carregando…</p>
  </div>

  <div class="cart-layout hidden" id="cartLayout">
    <div>
      <div id="cartWarning" class="cart-warning" hidden></div>
      <div class="cart-items" id="cartItems" aria-live="polite"></div>
      <a href="produtos.php" class="continue-shopping">
        <svg class="icon-btn" style="width:16px;height:16px;" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>
        Continuar comprando
      </a>
    </div>

    <aside class="summary-card">
      <h3>Resumo do pedido</h3>
      <div class="summary-row"><span>Subtotal</span><span id="sumSubtotal">—</span></div>
      <div class="summary-row discount" id="discountRow" hidden><span>Desconto <small id="sumCupom"></small></span><span id="sumDesconto">—</span></div>
      <div class="summary-row"><span>Frete</span><span id="sumFrete">a partir de <?= dinheiro(frete_minimo()) ?></span></div>
      <div class="summary-divider"></div>
      <div class="summary-total"><span>Total</span><span id="sumTotal">—</span></div>
      <p class="secure-note" style="margin-top:4px">O frete é escolhido na próxima etapa.</p>

      <a class="btn btn-primary checkout-btn" id="checkoutBtn" href="finalizar-compra.php">Finalizar compra</a>
      <p class="secure-note">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 5-3.2 8.4-7 10-3.8-1.6-7-5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg>
        Compra segura e pagamento protegido.
      </p>

      <form class="coupon-block" id="couponForm">
        <label for="coupon">Possui um cupom?</label>
        <div class="coupon-row" id="couponInputRow">
          <input id="coupon" name="codigo" type="text" placeholder="Código do cupom" autocomplete="off" maxlength="30">
          <button type="submit" class="coupon-apply">Aplicar</button>
        </div>
        <div class="coupon-applied" id="couponApplied" hidden>
          <span id="couponText"></span>
          <button type="button" id="couponRemove">Remover</button>
        </div>
        <p class="coupon-msg" id="couponMsg" role="status"></p>
      </form>
    </aside>
  </div>

  <div class="empty-state" id="emptyState">
    <div class="empty-icon">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="20" r="1.4" fill="currentColor" stroke="none"/><circle cx="18" cy="20" r="1.4" fill="currentColor" stroke="none"/><path d="M2.5 3h2.4l2 12.2a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 2-1.6L21 7H5.2"/><path d="M2 2l20 20" stroke-width="1.4"/></svg>
    </div>
    <h2 id="emptyTitle">Seu carrinho está vazio</h2>
    <p id="emptyText">Adicione produtos para começar sua compra.</p>
    <a href="produtos.php" class="btn btn-primary" id="emptyLink">Ver produtos</a>
  </div>
</main>
<?php $js = ['js/carrinho.js']; require __DIR__ . '/partials/footer.php'; ?>
