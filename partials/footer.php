<?php /* Rodapé da loja + scripts. Defina $js = ['js/arquivo.js', ...] antes de incluir para scripts extras da página. */ ?>
<footer>
  <div class="container">
    <div class="footer-grid">
      <div class="footer-about">
        <div class="footer-logo">
          <span class="logo-mark"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 17V7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v10M4 17h16M4 17l-1.5 3h17L18 17" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          TechShop
        </div>
        <p>Componentes e eletrônicos selecionados para quem monta, atualiza e cuida do próprio setup com cuidado técnico e bom gosto.</p>
      </div>
      <div class="footer-col">
        <h5>Institucional</h5>
        <ul>
          <li><a href="institucional.php?p=sobre">Sobre nós</a></li>
          <li><a href="institucional.php?p=privacidade">Política de privacidade</a></li>
          <li><a href="institucional.php?p=termos">Termos de uso</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h5>Atendimento</h5>
        <ul>
          <li><a href="institucional.php?p=ajuda">Central de ajuda</a></li>
          <li><a href="institucional.php?p=trocas">Trocas e devoluções</a></li>
          <li><a href="minha-conta.php#pedidos">Acompanhar meus pedidos</a></li>
          <li><a href="mailto:contato@techshop.com.br">contato@techshop.com.br</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h5>Formas de pagamento</h5>
        <div class="payments"><?php foreach (formas_pagamento() as $ts_forma => $ts_rotulo): ?><span class="pay-chip"><?= $ts_forma === 'Cartao' ? 'Cartão' : e($ts_forma) ?></span><?php endforeach; ?></div>
        <?php if (pagamento_simulado()): ?>
          <p class="footer-note">Loja de demonstração: o pagamento por Pix é simulado e nenhum valor é cobrado. Cartão de crédito em desenvolvimento.</p>
        <?php else: ?>
          <p class="footer-note">O pagamento é confirmado pela própria loja. A TechShop não pede nem guarda dados de cartão.</p>
        <?php endif; ?>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© <?= date('Y') ?> TechShop — projeto de TCC. Loja fictícia para fins acadêmicos.</span>
    </div>
  </div>
</footer>
<script src="<?= e(asset('js/script.js')) ?>"></script>
<script src="<?= e(asset('js/confirmar.js')) ?>"></script>
<?php if ((usuario_atual()['nivel'] ?? '') !== 'admin'): // chat com o suporte (o admin responde pelo painel) ?>
<script src="<?= e(asset('js/chat.js')) ?>" defer></script>
<?php endif; ?>
<?php foreach (($js ?? []) as $ts_arquivo): ?>
<script src="<?= e(asset($ts_arquivo)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
