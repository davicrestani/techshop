<?php
require __DIR__ . '/_bootstrap.php';
$u = pagina_exige_login('usuario');
$titulo = 'Minha conta';
$css = ['styles/conta.css'];
$bodyClass = 'account-page';
$iniciais = strtoupper(implode('', array_map(fn($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($u['nome'])), 0, 2))));

/** Ícones SVG (traço) da página. */
function ic(string $nome): string {
    static $p = [
        'bag'    => '<path d="M5.5 7.5h13l-1 12.5h-11z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/>',
        'truck'  => '<path d="M2.5 6h11.5v10H2.5z"/><path d="M14 9h4l3 3.5V16h-7"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'star'   => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
        'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-3.5 4.5-5 8-5s6.5 1.5 8 5"/>',
        'lock'   => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 16l-4-4 4-4M6 12h10"/>',
        'cart'   => '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2.5 3.5h3l2.4 11.5h11l2-8H6.6"/>',
        'money'  => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
        'pin'    => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'eye'    => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
        'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17v.01"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">' . ($p[$nome] ?? '') . '</svg>';
}
$olho = '<button type="button" class="toggle-pass" aria-label="Mostrar senha" aria-pressed="false">' . ic('eye') . '</button>';

require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="account-wrap" id="conteudo">

  <!-- Cabeçalho com o perfil -->
  <section class="profile-hero">
    <div class="profile-main">
      <div class="profile-avatar" aria-hidden="true"><?= e($iniciais ?: '?') ?></div>
      <div>
        <span class="hero-kicker">MINHA CONTA</span>
        <h1>Olá, <span id="customerName"><?= e(strtok($u['nome'], ' ')) ?></span>!</h1>
        <p><span id="customerEmail"><?= e($u['email']) ?></span><span class="dot">·</span><span id="memberSince">Cliente TechShop</span></p>
      </div>
    </div>
    <div class="hero-actions">
      <a class="action" href="produtos.php"><?= ic('bag') ?> Continuar comprando</a>
      <a class="action ghost" href="techshop-carrinho.php"><?= ic('cart') ?> Carrinho <b class="count-chip" id="cartChip" hidden></b></a>
    </div>
  </section>

  <!-- Números -->
  <div class="metrics">
    <div class="metric"><span class="metric-icon blue"><?= ic('bag') ?></span><div><span>Pedidos</span><strong id="ordersMetric">—</strong></div></div>
    <div class="metric"><span class="metric-icon amber"><?= ic('truck') ?></span><div><span>A caminho</span><strong id="activeMetric">—</strong></div></div>
    <div class="metric"><span class="metric-icon green"><?= ic('money') ?></span><div><span>Total em compras</span><strong id="spentMetric">—</strong></div></div>
    <div class="metric"><span class="metric-icon purple"><?= ic('cart') ?></span><div><span>Itens no carrinho</span><strong id="cartMetric">—</strong></div></div>
  </div>

  <div class="account-layout">
    <!-- Menu da conta -->
    <nav class="account-nav" aria-label="Seções da conta" role="tablist">
      <button type="button" class="nav-item active" role="tab" data-tab="pedidos" aria-selected="true"><?= ic('bag') ?><span>Meus pedidos</span></button>
      <button type="button" class="nav-item" role="tab" data-tab="avaliacoes" aria-selected="false"><?= ic('star') ?><span>Avaliações</span><b class="nav-badge" id="reviewBadge" hidden></b></button>
      <button type="button" class="nav-item" role="tab" data-tab="dados" aria-selected="false"><?= ic('user') ?><span>Meus dados</span></button>
      <button type="button" class="nav-item" role="tab" data-tab="seguranca" aria-selected="false"><?= ic('lock') ?><span>Segurança</span></button>
      <hr>
      <a class="nav-item" href="mailto:contato@techshop.com.br"><?= ic('help') ?><span>Ajuda</span></a>
      <button type="button" class="nav-item danger" id="logoutBtn"><?= ic('logout') ?><span>Sair da conta</span></button>
    </nav>

    <div class="account-content">

      <!-- PEDIDOS -->
      <section class="tab-panel" id="pedidos" data-panel="pedidos">
        <div id="spotlight"></div>
        <div class="panel">
          <div class="panel-head">
            <div><h2>Meus pedidos</h2><p>Clique em um pedido para ver os detalhes, o rastreio e avaliar os produtos.</p></div>
          </div>
          <div class="chips" id="orderChips" role="group" aria-label="Filtrar pedidos">
            <button type="button" class="chip active" data-filter="todos">Todos <b></b></button>
            <button type="button" class="chip" data-filter="andamento">Em andamento <b></b></button>
            <button type="button" class="chip" data-filter="entregues">Entregues <b></b></button>
            <button type="button" class="chip" data-filter="cancelados">Cancelados <b></b></button>
          </div>
          <div id="ordersList" class="orders-list"><div class="empty">Carregando pedidos…</div></div>
        </div>
      </section>

      <!-- AVALIAÇÕES -->
      <section class="tab-panel" data-panel="avaliacoes" hidden>
        <div class="panel">
          <div class="panel-head"><div><h2>Avaliações</h2><p>Conte o que achou dos produtos que você comprou. Sua opinião ajuda outros clientes.</p></div></div>
          <div id="reviewsList"><div class="empty">Carregando…</div></div>
        </div>
      </section>

      <!-- MEUS DADOS -->
      <section class="tab-panel" data-panel="dados" hidden>
        <div class="panel">
          <div class="panel-head"><div><h2>Meus dados</h2><p>Seu nome aparece nos pedidos e nos e-mails da loja.</p></div></div>
          <form id="profileForm" class="mini-form">
            <div class="form-row">
              <label>Nome completo<input name="nome" id="profileName" required minlength="3" maxlength="100" autocomplete="name" value="<?= e($u['nome']) ?>"></label>
              <label>E-mail<input value="<?= e($u['email']) ?>" disabled><small class="hint">O e-mail é usado para entrar e não pode ser alterado.</small></label>
            </div>
            <button type="submit" class="action">Salvar alterações</button>
          </form>
        </div>
        <div class="panel">
          <div class="panel-head"><div><h2>Endereço de entrega</h2><p>Usado no seu último pedido. O checkout já vem preenchido com ele.</p></div></div>
          <div id="addressBox" class="address-card"><div class="empty">Carregando…</div></div>
        </div>
      </section>

      <!-- SEGURANÇA -->
      <section class="tab-panel" data-panel="seguranca" hidden>
        <div class="panel">
          <div class="panel-head"><div><h2>Trocar senha</h2><p>Use uma senha que você não usa em outros sites.</p></div></div>
          <form id="passwordForm" class="mini-form narrow">
            <label>Senha atual<span class="control"><input type="password" name="senha_atual" autocomplete="current-password" required><?= $olho ?></span></label>
            <label>Nova senha<span class="control"><input type="password" name="nova_senha" id="newPass" autocomplete="new-password" minlength="8" required><?= $olho ?></span></label>
            <div class="strength" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
            <ul class="pass-rules">
              <li data-rule="len">8 ou mais caracteres</li><li data-rule="letter">Uma letra</li><li data-rule="number">Um número</li>
            </ul>
            <label>Confirmar nova senha<span class="control"><input type="password" name="confirmar" autocomplete="new-password" minlength="8" required><?= $olho ?></span></label>
            <button type="submit" class="action">Alterar senha</button>
          </form>
        </div>
        <div class="panel tips">
          <span class="tips-icon"><?= ic('shield') ?></span>
          <div>
            <h3>Dicas de segurança</h3>
            <ul>
              <li>A TechShop nunca pede sua senha por e-mail, telefone ou WhatsApp.</li>
              <li>Esqueceu a senha? Use “Esqueci minha senha” na tela de login: enviamos um código para o seu e-mail.</li>
              <li>Depois de alterar a senha, as outras sessões abertas precisam entrar de novo.</li>
            </ul>
          </div>
        </div>
      </section>
    </div>
  </div>
  <p class="status" id="accountMessage" role="status"></p>
</main>

<div class="modal" id="orderModal" role="dialog" aria-modal="true" aria-labelledby="orderTitle" hidden>
  <div class="modal-card">
    <button type="button" class="modal-close" data-close aria-label="Fechar">×</button>
    <div id="orderDetail"></div>
  </div>
</div>
<?php $js = ['js/conta.js']; require __DIR__ . '/partials/footer.php'; ?>
