<?php
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/frete.php';
require_once __DIR__ . '/config/validacao.php';
$u = pagina_exige_login('usuario');
$simulado = pagamento_simulado(); // config/loja.php: pagamento aprovado na hora, sem cobrança

// Preenche com o endereço do último pedido, para o cliente não digitar tudo de novo.
$ultimo = [];
try {
    $q = db()->prepare('SELECT nome, email, cpf, telefone, cep, estado, cidade, bairro, rua, numero, complemento FROM finalizar_pedido WHERE id_usuario = ? ORDER BY id DESC LIMIT 1');
    $q->execute([$u['id']]);
    $ultimo = $q->fetch() ?: [];
} catch (Throwable $e) { error_log('finalizar-compra: ' . $e->getMessage()); }
$v = fn(string $k, string $padrao = ''): string => e($ultimo[$k] ?? $padrao);

$titulo = 'Finalizar compra';
$css = ['styles/checkout.css'];
$bodyClass = 'checkout-page';
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="checkout">
  <ol class="steps" aria-label="Etapas da compra"><li class="done">Carrinho</li><li class="current" aria-current="step">Entrega e pagamento</li><li>Pedido confirmado</li></ol>
  <h1>Finalizar compra</h1>
  <p class="lead">Informe os dados de entrega e escolha como prefere pagar.</p>
  <div class="layout">
    <form class="panel" id="checkoutForm" novalidate>
      <h2>Seus dados</h2>
      <div class="fields">
        <div class="field full"><label for="nome">Nome completo *</label><input id="nome" name="nome" autocomplete="name" required value="<?= $v('nome', $u['nome']) ?>"></div>
        <div class="field"><label for="email">E-mail *</label><input id="email" name="email" type="email" autocomplete="email" required value="<?= $v('email', $u['email']) ?>"></div>
        <div class="field"><label for="cpf">CPF *</label><input id="cpf" name="cpf" inputmode="numeric" placeholder="000.000.000-00" maxlength="14" required value="<?= $v('cpf') ?>"></div>
        <div class="field"><label for="telefone">Celular com DDD *</label><input id="telefone" name="telefone" type="tel" inputmode="tel" autocomplete="tel" placeholder="(11) 98765-4321" maxlength="15" required value="<?= $v('telefone') ?>"></div>
      </div>

      <h2>Endereço de entrega</h2>
      <div class="fields">
        <div class="field"><label for="cep">CEP *</label><input id="cep" name="cep" inputmode="numeric" autocomplete="postal-code" placeholder="00000-000" maxlength="9" required value="<?= $v('cep') ?>"><small class="hint" id="cepHint">Digite o CEP para preencher o endereço.</small></div>
        <div class="field"><label for="estado">Estado *</label><select id="estado" name="estado" autocomplete="address-level1" required><option value="">Selecione</option><?php foreach (UFS as $uf): ?><option<?= ($ultimo['estado'] ?? '') === $uf ? ' selected' : '' ?>><?= $uf ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="cidade">Cidade *</label><input id="cidade" name="cidade" autocomplete="address-level2" required value="<?= $v('cidade') ?>"></div>
        <div class="field"><label for="bairro">Bairro *</label><input id="bairro" name="bairro" required value="<?= $v('bairro') ?>"></div>
        <div class="field full"><label for="rua">Rua / avenida *</label><input id="rua" name="rua" autocomplete="address-line1" required value="<?= $v('rua') ?>"></div>
        <div class="field"><label for="numero">Número *</label><input id="numero" name="numero" required value="<?= $v('numero') ?>"></div>
        <div class="field"><label for="complemento">Complemento</label><input id="complemento" name="complemento" autocomplete="address-line2" value="<?= $v('complemento') ?>"></div>
      </div>

      <h2>Entrega</h2>
      <div class="shipping-options" role="radiogroup" aria-label="Forma de entrega">
        <?php foreach (FRETES as $tipo => $valor): ?>
          <label class="ship-option"><input type="radio" name="entrega" value="<?= e($tipo) ?>" data-valor="<?= $valor ?>" required>
            <span><strong><?= e($tipo) ?></strong><small><?= e(FRETE_PRAZOS[$tipo] ?? '') ?></small></span><b><?= dinheiro($valor) ?></b></label>
        <?php endforeach; ?>
      </div>

      <h2>Pagamento</h2>
      <div class="shipping-options pay-options" role="radiogroup" aria-label="Forma de pagamento" id="payOptions">
        <?php
        $ts_descricoes = $simulado
            ? ['Pix' => 'Aprovação na hora']
            : ['Pix' => 'Confirmação mais rápida', 'Boleto' => 'Compensa em até 3 dias úteis'];
        foreach (formas_pagamento() as $valor => $rotulo): ?>
          <label class="ship-option"><input type="radio" name="pagamento" value="<?= e($valor) ?>" required>
            <span><strong><?= e($rotulo) ?></strong><small><?= e($ts_descricoes[$valor] ?? '') ?></small></span></label>
        <?php endforeach; ?>
        <?php if ($simulado): ?>
          <label class="ship-option disabled" aria-disabled="true"><input type="radio" name="pagamento" value="Cartao" disabled>
            <span><strong>Cartão de crédito</strong><small>Esta opção ainda não está disponível</small></span><em class="soon-tag">Em desenvolvimento</em></label>
        <?php endif; ?>
      </div>

      <?php if ($simulado): ?>
        <p class="notice"><strong>Loja de demonstração (projeto acadêmico):</strong> o pagamento é simulado e aprovado assim que
          você finaliza o pedido. Nenhum valor é cobrado e nenhum dado de pagamento é pedido.</p>
      <?php else: ?>
        <p class="notice">Os produtos ficam reservados por <?= PEDIDO_EXPIRA_HORAS ?> horas enquanto o pagamento é confirmado pela loja.
          A TechShop nunca pede nem guarda dados de cartão. <strong>Loja de demonstração: nenhum valor é cobrado.</strong></p>
      <?php endif; ?>
      <button class="submit" type="submit" id="submitBtn"><?= $simulado ? 'Finalizar e pagar' : 'Finalizar pedido' ?></button>
      <p class="message" id="message" role="alert"></p>
    </form>

    <aside class="panel summary">
      <h2>Resumo</h2>
      <ul id="items" class="items"><li>Carregando carrinho…</li></ul>
      <div class="summary-line"><span>Subtotal</span><strong id="subtotal">—</strong></div>
      <div class="summary-line" id="discountLine" hidden><span>Desconto <small id="cupomCode"></small></span><strong id="discount">—</strong></div>
      <div class="summary-line"><span>Frete</span><strong id="shipping">Escolha a entrega</strong></div>
      <div class="summary-line total"><span>Total</span><strong id="total">—</strong></div>
      <a href="techshop-carrinho.php">← Voltar ao carrinho (alterar itens ou cupom)</a>
    </aside>
  </div>
</main>
<?php
$js = ['js/checkout.js'];
require __DIR__ . '/partials/footer.php'; ?>
