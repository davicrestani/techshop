<?php
require __DIR__ . '/_bootstrap.php';
$titulo = 'Componentes e eletrônicos';
$css = ['styles/home.css'];
$ts_ativo = 'inicio';
try { $totalProdutos = (int)db()->query('SELECT COUNT(*) FROM pecas WHERE ativo = 1')->fetchColumn(); } catch (Throwable $e) { $totalProdutos = null; }
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<section class="hero hero-store">
  <div class="container hero-store-grid hero-solo">
    <div class="hero-copy">
      <div class="hero-eyebrow">TECHSHOP • HARDWARE & SETUP</div>
      <h1>Seu próximo upgrade começa <span>aqui.</span></h1>
      <p class="desc">Peças, periféricos e eletrônicos para montar um setup do seu jeito, com preço justo e informação clara.</p>
      <div class="hero-actions"><a href="produtos.php" class="btn btn-primary">Ver produtos</a><a href="monte-seu-pc.php" class="btn btn-ghost">Montar meu PC →</a></div>
      <div class="hero-mini-stats"><div><strong id="statProdutos"><?= $totalProdutos === null ? '—' : $totalProdutos ?></strong><span>produtos no catálogo</span></div><div><strong><?= pagamento_simulado() ? 'Pix' : 'Pix e boleto' ?></strong><span>formas de pagamento</span></div><div><strong>Seguro</strong><span>sem dados de cartão</span></div></div>
    </div>
    <a class="hero-offer-card" id="heroOffer" href="produtos.php?oferta=1" hidden>
      <span class="hero-offer-label">⭐ OFERTA DA SEMANA <b class="discount-pill" id="heroOfferDiscount"></b></span>
      <div class="hero-product-visual" id="heroOfferArt"></div>
      <div class="hero-offer-info">
        <small id="heroOfferCategory"></small>
        <h3 id="heroOfferName"></h3>
        <del id="heroOfferOld"></del>
        <strong id="heroOfferPrice"></strong>
        <span class="hero-offer-cta">Ver produto →</span>
      </div>
    </a>
  </div>
</section>

<section class="quick-benefits"><div class="container quick-benefits-grid"><div><b>✓</b><span><strong>Compra segura</strong><small>Pagamento protegido</small></span></div><div><b>⚡</b><span><strong>Envio para todo o Brasil</strong><small>PAC ou SEDEX</small></span></div><div><b>↺</b><span><strong>7 dias para desistir</strong><small>Direito de arrependimento</small></span></div><div><b>♢</b><span><strong>Monte seu PC</strong><small>Compatibilidade guiada</small></span></div></div></section>

<section class="offers" id="ofertas">
  <div class="container">
    <div class="section-head">
      <div><span class="section-kicker">PREÇO BAIXO POR TEMPO LIMITADO</span><h2>Mais ofertas</h2></div>
      <a href="produtos.php?oferta=1" class="view-all">Ver todas as ofertas →</a>
    </div>
    <div class="prod-grid" id="offersGrid"><p class="grid-message">Carregando ofertas…</p></div>
  </div>
</section>

<section class="pc-builder-promo"><div class="container pc-promo-inner"><div><span class="promo-kicker">NOVO NA TECHSHOP</span><h2>Monte seu PC sem medo de errar.</h2><p>Escolha processador, placa-mãe, RAM, GPU, fonte e muito mais. Nosso configurador verifica soquete, memória, formato e potência da fonte para você.</p><a href="monte-seu-pc.php" class="btn btn-primary">Começar minha montagem →</a></div><div class="promo-chip"><span>✓</span><strong>Compatibilidade automática</strong><small>Socket • RAM • Fonte • Formato</small></div></div></section>

<section id="produtos">
  <div class="container">
    <div class="product-toolbar">
      <div><span class="section-kicker">OS MAIS BEM AVALIADOS</span><h3>Destaques</h3></div>
      <div class="filter-chips" role="group" aria-label="Filtrar destaques">
        <button type="button" class="filter-chip active" data-grupo="" aria-pressed="true">Todos</button>
        <button type="button" class="filter-chip" data-grupo="hardware" aria-pressed="false">Hardware</button>
        <button type="button" class="filter-chip" data-grupo="monitores" aria-pressed="false">Monitores</button>
        <button type="button" class="filter-chip" data-grupo="perifericos" aria-pressed="false">Periféricos</button>
      </div>
    </div>
    <div class="prod-grid featured-products" id="featuredGrid"><p class="grid-message">Carregando produtos…</p></div>
  </div>
</section>

<section id="categorias">
  <div class="container">
    <div class="section-head">
      <div>
        <h2>Encontre por categoria</h2>
      </div>
      <a href="produtos.php" class="view-all">Ver todos os produtos →</a>
    </div>

    <div class="cat-grid">
      <a href="produtos.php?categoria=gpu" class="cat-card">
        <span class="cat-icon"><svg viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="10" rx="2"/><circle cx="7" cy="12" r="1.6"/><circle cx="11.5" cy="12" r="1.6"/><path d="M16 9.5h4M16 14.5h4"/></svg></span>
        <h4>Placas de vídeo</h4>
        <span>GPUs de alta performance</span>
      </a>
      <a href="produtos.php?categoria=cpu" class="cat-card">
        <span class="cat-icon"><svg viewBox="0 0 24 24"><rect x="7" y="7" width="10" height="10" rx="1.5"/><rect x="10" y="10" width="4" height="4"/><path d="M9 2v3M12 2v3M15 2v3M9 19v3M12 19v3M15 19v3M2 9h3M2 12h3M2 15h3M19 9h3M19 12h3M19 15h3"/></svg></span>
        <h4>Processadores</h4>
        <span>Alto desempenho e eficiência</span>
      </a>
      <a href="produtos.php?categoria=ram" class="cat-card">
        <span class="cat-icon"><svg viewBox="0 0 24 24"><rect x="3" y="9" width="18" height="7" rx="1.5"/><path d="M6 9V6.5M10 9V6.5M14 9V6.5M18 9V6.5M6 16v2M9 16v2M12 16v2M15 16v2M18 16v2"/></svg></span>
        <h4>Memórias RAM</h4>
        <span>Velocidade para multitarefa</span>
      </a>
      <a href="produtos.php?categoria=armazenamento" class="cat-card">
        <span class="cat-icon"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M7 15h5"/></svg></span>
        <h4>Armazenamento</h4>
        <span>SSDs e HDs de confiança</span>
      </a>
      <a href="produtos.php?categoria=monitores" class="cat-card">
        <span class="cat-icon"><svg viewBox="0 0 24 24"><rect x="2.5" y="4" width="19" height="12" rx="1.8"/><path d="M8 20h8M12 16v4"/></svg></span>
        <h4>Monitores</h4>
        <span>Cores fiéis e alta taxa</span>
      </a>
      <a href="produtos.php?categoria=perifericos" class="cat-card">
        <span class="cat-icon"><svg viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M9 10h.01M12 10h.01M15 10h.01M18 10h.01M8 14h8"/></svg></span>
        <h4>Periféricos</h4>
        <span>Teclados, mouses e headsets</span>
      </a>
    </div>
  </div>
</section>


<section class="brands-strip"><div class="container"><div class="brands-head"><span class="section-kicker">MARCAS QUE VOCÊ CONFIA</span><a href="produtos.php">Ver todos →</a></div><div class="brand-list"><a href="produtos.php?q=amd">AMD</a><a href="produtos.php?q=intel">INTEL</a><a href="produtos.php?q=nvidia">NVIDIA</a><a href="produtos.php?q=kingston">KINGSTON</a><a href="produtos.php?q=corsair">CORSAIR</a><a href="produtos.php?q=logitech">LOGITECH</a><a href="produtos.php?q=asus">ASUS</a></div></div></section>

<section>
  <div class="container">
    <div class="section-head">
      <div>
        <h2>Por que comprar conosco?</h2>
      </div>
    </div>

    <div class="benefits-grid">
      <div class="benefit">
        <span class="benefit-icon"><svg viewBox="0 0 24 24"><path d="M12 3l7 3v5c0 5-3.2 8.4-7 10-3.8-1.6-7-5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg></span>
        <h4>Compra segura</h4>
        <p>Ambiente protegido em todas as etapas da sua compra, do carrinho ao pagamento.</p>
      </div>
      <div class="benefit">
        <span class="benefit-icon"><svg viewBox="0 0 24 24"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7.5" cy="18" r="1.6"/><circle cx="17.5" cy="18" r="1.6"/></svg></span>
        <h4>Frete rápido</h4>
        <p>Entrega para todo o país por PAC ou SEDEX, com código de rastreio informado em "Minha conta".</p>
      </div>
      <div class="benefit">
        <span class="benefit-icon"><svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span>
        <h4>Pagamento seguro</h4>
        <p><?= pagamento_simulado() ? 'Pague por Pix, com aprovação na hora. A TechShop não pede nem guarda dados de cartão.' : 'Pague por Pix ou boleto. A TechShop não pede nem guarda dados de cartão.' ?></p>
      </div>
      <div class="benefit">
        <span class="benefit-icon"><svg viewBox="0 0 24 24"><path d="M10 2l1.5 3.6L15 6l-2.6 2.4.7 3.6L10 10.2 6.9 12l.7-3.6L5 6l3.5-.4z"/><path d="M5 15.5l1.6 1.4L10 15l-1.4 3.4L10 22l-3.4-1.4L5 22l1.4-3.6L5 15.5z"/></svg></span>
        <h4>Produtos de qualidade</h4>
        <p>Marcas reconhecidas e avaliações de quem realmente comprou.</p>
      </div>
    </div>
  </div>
</section>


<?php require __DIR__ . '/partials/footer.php'; ?>
