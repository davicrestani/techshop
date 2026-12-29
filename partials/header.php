<?php
/*
 * Cabeçalho da loja (todas as páginas, menos login e admin).
 * Antes de incluir, defina $ts_ativo = 'inicio' | 'hardware' | 'monitores' | 'perifericos' | 'ofertas' | 'pc' | ''.
 * ATENÇÃO: este arquivo roda dentro da página que o inclui, então todas as variáveis daqui começam com $ts_
 * (para não apagar variáveis da página, como $q ou $p).
 */
$ts_ativo = $ts_ativo ?? '';
$ts_q = (string)($_GET['q'] ?? '');
$ts_cls = fn(string $k): string => $ts_ativo === $k ? ' class="active"' : '';
$ts_user = usuario_atual();
$ts_qtd = ($ts_user && $ts_user['nivel'] !== 'admin') ? ts_itens_no_carrinho($ts_user['id']) : 0;
if (!$ts_user) { $ts_conta = ['login.php', 'Olá, visitante', 'Entrar / Cadastrar']; }
elseif ($ts_user['nivel'] === 'admin') { $ts_conta = ['admin.php', 'Olá, ' . strtok($ts_user['nome'], ' '), 'Painel admin']; }
else { $ts_conta = ['minha-conta.php', 'Olá, ' . strtok($ts_user['nome'], ' '), 'Minha conta']; }
?>
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<header class="navbar">
  <div class="container nav-main">
    <a href="techshop-loja-virtual.php" class="logo"><img src="img/logo-navbar.svg" alt="TechShop — página inicial"></a>
    <form class="search-box big-search" action="produtos.php" method="get" role="search">
      <svg class="icon-btn" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
      <input name="q" type="search" value="<?= e($ts_q) ?>" placeholder="O que você está procurando hoje?" aria-label="Buscar produtos">
      <button type="submit">Buscar</button>
    </form>
    <div class="nav-account">
      <a href="<?= $ts_conta[0] ?>"><span class="account-icon" aria-hidden="true">♙</span><span><small><?= e($ts_conta[1]) ?></small><strong><?= e($ts_conta[2]) ?></strong></span></a>
      <a class="cart-link" href="techshop-carrinho.php" aria-label="Carrinho (<?= $ts_qtd ?> itens)"><span class="account-icon" aria-hidden="true">🛒</span><span><small>Seu</small><strong>Carrinho</strong></span><b class="cart-count" id="navCartCount"><?= $ts_qtd ?></b></a>
    </div>
    <button class="nav-toggle" type="button" aria-label="Abrir menu" aria-expanded="false" aria-controls="menuLoja"><svg class="icon-btn" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg></button>
  </div>
  <div class="department-bar"><div class="container department-inner">
    <a class="department-button" href="produtos.php">☰ Todos os produtos</a>
    <nav class="nav-links" id="menuLoja" aria-label="Departamentos">
      <a href="techshop-loja-virtual.php"<?= $ts_cls('inicio') ?>>Início</a>
      <a href="produtos.php?grupo=hardware"<?= $ts_cls('hardware') ?>>Hardware</a>
      <a href="produtos.php?grupo=monitores"<?= $ts_cls('monitores') ?>>Monitores</a>
      <a href="produtos.php?grupo=perifericos"<?= $ts_cls('perifericos') ?>>Periféricos</a>
      <a href="produtos.php?oferta=1"<?= $ts_cls('ofertas') ?>>Ofertas</a>
      <a href="monte-seu-pc.php" class="builder-nav-link<?= $ts_ativo === 'pc' ? ' active' : '' ?>">⚙ Monte seu PC</a>
      <form class="mobile-search" action="produtos.php" method="get" role="search"><input name="q" type="search" value="<?= e($ts_q) ?>" placeholder="Buscar produtos" aria-label="Buscar produtos"></form>
    </nav>
    <span class="shipping-callout">🚚 Envio para todo o Brasil</span>
  </div></div>
</header>
<div id="conteudo"></div>
