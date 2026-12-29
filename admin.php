<?php
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/categorias.php';
$admin = pagina_exige_login('admin');
$iniciais = strtoupper(implode('', array_map(fn($p) => mb_substr($p, 0, 1), array_slice(preg_split('/\s+/', trim($admin['nome'])), 0, 2))));
$primeiroNome = strtok(trim($admin['nome']), ' ') ?: 'Admin';

/** Ícones SVG (traço), usados no menu, nos cartões e nos botões. */
function icone(string $nome, string $cls = 'ic'): string {
    static $p = [
        'home'     => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/><path d="M10 20v-5h4v5"/>',
        'box'      => '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>',
        'tag'      => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'users'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.8.7 3 2.5 3.5 5.2"/>',
        'truck'    => '<path d="M2.5 6h11.5v10H2.5z"/><path d="M14 9h4l3 3.5V16h-7"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'bag'      => '<path d="M5.5 7.5h13l-1 12.5h-11z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/>',
        'ticket'   => '<path d="M3 7h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4z"/><path d="M14.5 7v10" stroke-dasharray="2 2.2"/>',
        'chart'    => '<path d="M3 21h18"/><rect x="5" y="11" width="3" height="7" rx="1"/><rect x="10.5" y="5" width="3" height="13" rx="1"/><rect x="16" y="13" width="3" height="5" rx="1"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        'logout'   => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 16l-4-4 4-4M6 12h10"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'print'    => '<path d="M7 8V4h10v4"/><rect x="4" y="8" width="16" height="8" rx="2"/><path d="M7 13h10v7H7z"/>',
        'money'    => '<rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9.5v5M18 9.5v5"/>',
        'check'    => '<circle cx="12" cy="12" r="9"/><path d="m8 12.2 2.8 2.8L16 9.5"/>',
        'alert'    => '<path d="M10.3 4.2 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0z"/><path d="M12 9.5v4M12 17v.01"/>',
        'bell'     => '<path d="M6 9a6 6 0 0 1 12 0c0 5 2 7 2 7H4s2-2 2-7"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'send'     => '<path d="M3 11.5 21 3l-8.5 18-2.2-7.3z"/><path d="M10.3 13.7 21 3"/>',
        'empty'    => '<path d="M3.5 8 12 4l8.5 4v8L12 20l-8.5-4z"/><path d="M8.5 12h7"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'sum'      => '<path d="M18 5H6l6 7-6 7h12"/>',
        'avg'      => '<path d="M4 18 9 12l4 3 7-9"/><path d="M15 6h5v5"/>',
        'chat'     => '<path d="M4 5h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9l-5 4v-4H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/><path d="M8 10h8M8 13h5"/>',
        'send2'    => '<path d="M4 12 20 4l-6 16-3-7z"/><path d="M11 13 20 4"/>',
        'image'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'upload'   => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>',
    ];
    return '<svg class="' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . ($p[$nome] ?? '') . '</svg>';
}
$menu = [
    'Visão geral' => [['dashboard', 'home', 'Dashboard', ''], ['relatorios', 'chart', 'Relatórios', '']],
    'Vendas'      => [['pedidos', 'bag', 'Pedidos', 'badgePedidos'], ['ofertas', 'tag', 'Ofertas', ''], ['cupons', 'ticket', 'Cupons', '']],
    'Catálogo'    => [['produtos', 'box', 'Produtos', 'badgeProdutos'], ['fornecedores', 'truck', 'Fornecedores', '']],
    'Pessoas'     => [['atendimento', 'chat', 'Atendimento', 'badgeChat'], ['clientes', 'users', 'Clientes', '']],
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>TechShop — Painel Administrativo</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(asset('styles/common.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('styles/admin.css')) ?>">
  <link rel="icon" type="image/svg+xml" href="img/icone.svg">
  <link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32.png">
  <link rel="apple-touch-icon" href="img/favicon-180.png">
</head>
<body class="admin-page" data-estoque-baixo="<?= ESTOQUE_BAIXO ?>">

  <aside class="sidebar" id="sidebar">
    <a href="techshop-loja-virtual.php" class="admin-logo"><img src="img/logo-navbar.svg" alt="TechShop"><span class="admin-chip">Admin</span></a>

    <nav class="sidebar-nav" aria-label="Seções do painel">
<?php foreach ($menu as $grupo => $itens): ?>
      <div class="sidebar-title"><?= e($grupo) ?></div>
<?php foreach ($itens as [$sec, $ic, $rotulo, $badge]): ?>
      <button type="button" class="side-link<?= $sec === 'dashboard' ? ' active' : '' ?>" data-section="<?= $sec ?>">
        <?= icone($ic, 'side-icon') ?><span><?= $rotulo ?></span><?php if ($badge): ?><b class="side-badge" id="<?= $badge ?>" hidden></b><?php endif; ?>
      </button>
<?php endforeach; endforeach; ?>
    </nav>

    <div class="sidebar-bottom">
      <a href="techshop-loja-virtual.php" class="store-link" target="_blank" rel="noopener"><?= icone('external') ?> Ver a loja</a>
      <div class="admin-user">
        <div class="avatar"><?= e($iniciais ?: 'AD') ?></div>
        <div class="admin-user-info">
          <strong><?= e($admin['nome']) ?></strong>
          <small><?= e($admin['email']) ?></small>
        </div>
        <button type="button" class="admin-logout" id="adminLogout" aria-label="Sair da conta" title="Sair da conta"><?= icone('logout') ?></button>
      </div>
    </div>
  </aside>

  <div class="admin-overlay" id="adminOverlay"></div>

  <div class="admin-content">
    <header class="admin-topbar">
      <button type="button" class="mobile-menu" id="mobileMenu" aria-label="Abrir menu"><?= icone('menu') ?></button>
      <div class="topbar-title">
        <span class="topbar-label">Painel administrativo</span>
        <h1 id="pageTitle">Dashboard</h1>
      </div>
      <div class="topbar-actions">
        <span class="topbar-date" id="todayDate"><?= icone('calendar') ?><span></span></span>
        <button type="button" class="icon-button" id="topAlerts" aria-label="Pedidos pagos aguardando envio" title="Pedidos pagos aguardando envio">
          <?= icone('bell') ?><b class="dot-count" id="alertCount" hidden></b>
        </button>
      </div>
    </header>

    <main class="admin-main">

      <!-- DASHBOARD -->
      <section class="admin-section active" id="section-dashboard">
        <div class="section-intro">
          <div>
            <h2>Olá, <?= e($primeiroNome) ?> 👋</h2>
            <p>Este é o resumo da sua loja. Os números consideram somente pedidos pagos.</p>
          </div>
          <div class="intro-actions">
            <button type="button" class="btn-admin secondary" data-go-section="relatorios"><?= icone('chart') ?> Relatórios</button>
            <button type="button" class="btn-admin primary" data-open-modal="productModal"><?= icone('plus') ?> Adicionar produto</button>
          </div>
        </div>

        <div class="stats-grid">
          <article class="stat-card">
            <div class="stat-top"><span>Vendas no mês</span><div class="stat-icon blue"><?= icone('money') ?></div></div>
            <strong id="statRevenue">R$ 0,00</strong>
            <small><span class="trend" id="statRevenueTrend"></span> <span id="statRevenueSub">vs. mesmo período do mês passado</span></small>
          </article>
          <article class="stat-card">
            <div class="stat-top"><span>Pedidos pagos</span><div class="stat-icon green"><?= icone('bag') ?></div></div>
            <strong id="statOrders">0</strong>
            <small id="statOrdersSub">—</small>
          </article>
          <article class="stat-card">
            <div class="stat-top"><span>Clientes</span><div class="stat-icon purple"><?= icone('users') ?></div></div>
            <strong id="statClients">0</strong>
            <small id="statClientsSub">Contas de clientes</small>
          </article>
          <article class="stat-card">
            <div class="stat-top"><span>Estoque baixo</span><div class="stat-icon orange"><?= icone('alert') ?></div></div>
            <strong id="statLowStock">0</strong>
            <small id="statLowStockSub">Até <?= ESTOQUE_BAIXO ?> unidades</small>
          </article>
        </div>

        <div class="dashboard-grid">
          <article class="panel chart-panel dash-chart">
            <div class="panel-head">
              <div><h3>Faturamento</h3><p>Últimos 6 meses · pedidos pagos</p></div>
              <button type="button" class="text-btn" data-go-section="relatorios">Ver relatórios →</button>
            </div>
            <div class="bar-chart" id="dashChart" role="img" aria-label="Gráfico de faturamento dos últimos 6 meses"></div>
          </article>

          <article class="panel todo-panel">
            <div class="panel-head"><div><h3>Precisa da sua atenção</h3><p>Tarefas pendentes da loja</p></div></div>
            <ul class="todo-list">
              <li><button type="button" class="todo" id="todoShip" data-go-section="pedidos" data-filter="a-enviar">
                <span class="todo-icon blue"><?= icone('send') ?></span>
                <span class="todo-text"><strong>Pedidos pagos para enviar</strong><small>Prepare e informe o rastreio</small></span>
                <b class="todo-count">0</b></button></li>
              <li><button type="button" class="todo" id="todoPending" data-go-section="pedidos" data-filter="pendente">
                <span class="todo-icon amber"><?= icone('clock') ?></span>
                <span class="todo-text"><strong>Aguardando pagamento</strong><small>Estoque reservado até o pagamento</small></span>
                <b class="todo-count">0</b></button></li>
              <li><button type="button" class="todo" id="todoOut" data-go-section="produtos" data-filter="out">
                <span class="todo-icon red"><?= icone('empty') ?></span>
                <span class="todo-text"><strong>Produtos sem estoque</strong><small>Não podem ser comprados</small></span>
                <b class="todo-count">0</b></button></li>
              <li><button type="button" class="todo" id="todoLow" data-go-section="produtos" data-filter="low">
                <span class="todo-icon orange"><?= icone('alert') ?></span>
                <span class="todo-text"><strong>Estoque baixo</strong><small>Até <?= ESTOQUE_BAIXO ?> unidades</small></span>
                <b class="todo-count">0</b></button></li>
            </ul>
          </article>

          <article class="panel sales-panel">
            <div class="panel-head">
              <div><h3>Vendas recentes</h3><p>Últimos pedidos realizados</p></div>
              <button type="button" class="text-btn" data-go-section="pedidos">Ver todos →</button>
            </div>
            <div class="table-wrap">
              <table>
                <thead><tr><th>Pedido</th><th>Cliente</th><th>Data</th><th>Valor</th><th>Status</th></tr></thead>
                <tbody id="recentOrdersBody"><tr><td colspan="5" class="loading-cell">Carregando pedidos…</td></tr></tbody>
              </table>
            </div>
          </article>

          <article class="panel low-stock">
            <div class="panel-head">
              <div><h3>Estoque baixo</h3><p>Reponha direto por aqui</p></div>
              <button type="button" class="text-btn" data-go-section="produtos" data-filter="low">Gerenciar →</button>
            </div>
            <div class="stock-list" id="lowStockList"><p class="loading-cell">Carregando estoque…</p></div>
          </article>
        </div>
      </section>

      <!-- PRODUTOS -->
      <section class="admin-section" id="section-produtos">
        <div class="section-intro">
          <div><h2>Produtos</h2><p>Cadastre, edite e ajuste o estoque. Use <b>−</b> e <b>+</b> na coluna Estoque para repor rapidamente.</p></div>
          <div class="intro-actions">
            <button type="button" class="btn-admin secondary" id="openBulkPhotos"><?= icone('image') ?> Enviar várias fotos</button>
            <button type="button" class="btn-admin primary" data-open-modal="productModal"><?= icone('plus') ?> Adicionar produto</button>
          </div>
        </div>
        <div class="toolbar">
          <div class="search-admin"><?= icone('search') ?><input id="productSearch" type="search" placeholder="Buscar por nome, categoria ou fabricante…" aria-label="Buscar produto"></div>
          <div class="chips" id="stockChips" role="group" aria-label="Filtrar por estoque">
            <button type="button" class="chip active" data-filter="all">Todos <b></b></button>
            <button type="button" class="chip" data-filter="ok">Disponíveis <b></b></button>
            <button type="button" class="chip" data-filter="low">Estoque baixo <b></b></button>
            <button type="button" class="chip" data-filter="out">Sem estoque <b></b></button>
            <button type="button" class="chip" data-filter="archived">Arquivados <b></b></button>
          </div>
        </div>
        <div class="panel">
          <div class="table-wrap">
            <table id="productsTable">
              <thead><tr><th>Produto</th><th>Categoria</th><th>Preço</th><th>Estoque</th><th>Status</th><th class="th-actions">Ações</th></tr></thead>
              <tbody><tr><td colspan="6" class="loading-cell">Carregando produtos…</td></tr></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- ATENDIMENTO (chat da loja) -->
      <section class="admin-section" id="section-atendimento">
        <div class="section-intro">
          <div><h2>Atendimento</h2><p>Conversas do chat da loja. As mensagens novas aparecem sozinhas, e o contador no menu avisa mesmo se você estiver em outra seção.</p></div>
        </div>
        <div class="chat-admin">
          <aside class="panel chat-inbox">
            <div class="chips" id="chatChips" role="group" aria-label="Filtrar conversas">
              <button type="button" class="chip active" data-filter="aberta">Abertas <b></b></button>
              <button type="button" class="chip" data-filter="encerrada">Encerradas <b></b></button>
              <button type="button" class="chip" data-filter="todas">Todas <b></b></button>
            </div>
            <div class="chat-list" id="chatList"><p class="loading-cell">Carregando conversas…</p></div>
          </aside>
          <section class="panel chat-room" id="chatRoom">
            <div class="chat-empty" id="chatEmpty"><?= icone('chat') ?><strong>Escolha uma conversa</strong><span>As mensagens dos clientes aparecem na lista ao lado.</span></div>
            <div class="chat-view" id="chatView" hidden>
              <header class="chat-room-head">
                <span class="mini-avatar" id="chatAvatar"></span>
                <div><strong id="chatNome"></strong><small id="chatInfo"></small></div>
                <button type="button" class="btn-admin secondary" id="chatFicha" hidden>Ver ficha</button>
                <button type="button" class="btn-admin secondary" id="chatIaBtn" hidden></button>
                <button type="button" class="btn-admin secondary" id="chatStatusBtn"></button>
              </header>
              <div class="chat-msgs" id="chatMsgs" aria-live="polite"></div>
              <div class="chat-quick" id="chatQuick">
                <button type="button">Olá! Como posso ajudar?</button>
                <button type="button">Vou verificar e já te respondo.</button>
                <button type="button">O código de rastreio aparece em Minha conta, no detalhe do pedido.</button>
                <button type="button">Use o Monte seu PC: ele confere a compatibilidade das peças.</button>
                <button type="button">Obrigado pelo contato! Qualquer dúvida, é só chamar.</button>
              </div>
              <form class="chat-reply" id="chatReply">
                <textarea name="texto" rows="1" maxlength="1000" placeholder="Escreva a resposta… (Enter envia, Shift+Enter quebra a linha)" aria-label="Resposta"></textarea>
                <button type="submit" class="btn-admin primary"><?= icone('send2') ?> Enviar</button>
              </form>
            </div>
          </section>
        </div>
      </section>

      <!-- CLIENTES -->
      <section class="admin-section" id="section-clientes">
        <div class="section-intro">
          <div><h2>Clientes</h2><p>Clique em um cliente para ver a ficha completa e o histórico de pedidos.</p></div>
          <button type="button" class="btn-admin primary" data-open-modal="clientModal"><?= icone('plus') ?> Adicionar cliente</button>
        </div>
        <div class="toolbar"><div class="search-admin"><?= icone('search') ?><input id="clientSearch" type="search" placeholder="Buscar por nome ou e-mail…" aria-label="Buscar cliente"></div></div>
        <div class="panel">
          <div class="table-wrap">
            <table id="clientsTable">
              <thead><tr><th>Cliente</th><th>Cadastro</th><th>Pedidos pagos</th><th>Total gasto</th><th>Último pedido</th><th></th></tr></thead>
              <tbody><tr><td colspan="6" class="loading-cell">Carregando clientes…</td></tr></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- FORNECEDORES -->
      <section class="admin-section" id="section-fornecedores">
        <div class="section-intro">
          <div><h2>Fornecedores</h2><p>Controle os fornecedores e contatos da loja.</p></div>
          <button class="btn-admin primary" data-open-modal="supplierModal"><?= icone('plus') ?> Adicionar fornecedor</button>
        </div>
        <div class="supplier-grid" id="suppliersGrid"><p>Carregando fornecedores...</p></div>
      </section>

      <!-- PEDIDOS -->
      <section class="admin-section" id="section-pedidos">
        <div class="section-intro">
          <div><h2>Pedidos</h2><p>Só pedidos <strong>pagos</strong> podem ser preparados e enviados. Clique em “Detalhes” para ver tudo e imprimir.</p></div>
          <button type="button" class="btn-admin secondary no-print" data-imprimir="Pedidos"><?= icone('print') ?> Imprimir</button>
        </div>
        <div class="toolbar">
          <div class="search-admin"><?= icone('search') ?><input id="orderSearch" type="search" placeholder="Buscar pedido, cliente ou e-mail…" aria-label="Buscar pedido"></div>
          <div class="chips" id="orderChips" role="group" aria-label="Filtrar pedidos">
            <button type="button" class="chip active" data-filter="all">Todos <b></b></button>
            <button type="button" class="chip" data-filter="a-enviar">A enviar <b></b></button>
            <button type="button" class="chip" data-filter="pendente">Aguardando pagamento <b></b></button>
            <button type="button" class="chip" data-filter="pagos">Pagos <b></b></button>
            <button type="button" class="chip" data-filter="nao-pagos">Cancelados <b></b></button>
          </div>
        </div>
        <div class="panel">
          <div class="table-wrap">
            <table id="ordersTable">
              <thead><tr><th>Pedido</th><th>Cliente</th><th>Data</th><th>Total</th><th>Pagamento</th><th>Andamento</th><th></th></tr></thead>
              <tbody><tr><td colspan="7" class="loading-cell">Carregando pedidos…</td></tr></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- OFERTAS -->
      <section class="admin-section" id="section-ofertas">
        <div class="section-intro">
          <div><h2>Ofertas</h2><p>Escolha a Oferta da semana (destaque da página inicial) e quais produtos estão em oferta. Ao tirar um produto da oferta, o preço normal volta.</p></div>
          <button class="btn-admin primary" type="button" id="newOffer"><?= icone('plus') ?> Colocar produto em oferta</button>
        </div>

        <article class="panel week-panel">
          <div class="panel-head"><div><h3>⭐ Oferta da semana</h3><p>Aparece em destaque no topo da página inicial.</p></div></div>
          <div class="week-body">
            <div class="week-card" id="weekCard"><p>Carregando…</p></div>
            <form class="admin-form week-form" id="weekForm">
              <label>Trocar a Oferta da semana
                <select name="id" id="weekSelect"><option value="0">Automática (a oferta com maior desconto)</option></select>
              </label>
              <button type="submit" class="btn-admin primary">Salvar Oferta da semana</button>
              <small class="field-help">Só produtos que estão em oferta podem ser escolhidos.</small>
            </form>
          </div>
        </article>

        <div class="panel">
          <div class="panel-head"><div><h3>Produtos em oferta</h3><p id="offersCount">—</p></div></div>
          <div class="table-wrap">
            <table id="offersTable">
              <thead><tr><th>Produto</th><th>Preço normal</th><th>Preço da oferta</th><th>Desconto</th><th>Estoque</th><th>Ações</th></tr></thead>
              <tbody><tr><td colspan="6">Carregando ofertas...</td></tr></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- CUPONS -->
      <section class="admin-section" id="section-cupons">
        <div class="section-intro">
          <div><h2>Cupons de desconto</h2><p>O cliente digita o código no carrinho. O desconto é conferido de novo no servidor ao finalizar.</p></div>
          <button class="btn-admin primary" data-open-modal="couponModal"><?= icone('plus') ?> Criar cupom</button>
        </div>
        <div class="panel">
          <div class="table-wrap">
            <table id="couponsTable">
              <thead><tr><th>Código</th><th>Desconto</th><th>Pedido mínimo</th><th>Validade</th><th>Usos</th><th>Status</th><th>Ações</th></tr></thead>
              <tbody><tr><td colspan="7">Carregando cupons...</td></tr></tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- RELATÓRIOS -->
      <section class="admin-section" id="section-relatorios">
        <div class="section-intro"><div><h2>Relatórios</h2><p>Calculados a partir dos pedidos pagos.</p></div><div class="intro-actions no-print"><button type="button" class="btn-admin secondary" data-imprimir="Relatórios"><?= icone('print') ?> Imprimir</button></div></div>
        <div class="report-grid">
          <article class="report-card"><span>Faturamento no mês</span><strong id="reportRevenue">R$ 0,00</strong><small id="reportRevenueSub">—</small><div class="report-icon"><?= icone('money') ?></div></article>
          <article class="report-card"><span>Faturamento total</span><strong id="reportTotal">R$ 0,00</strong><small id="reportOrders">—</small><div class="report-icon"><?= icone('sum') ?></div></article>
          <article class="report-card"><span>Ticket médio</span><strong id="reportAverage">R$ 0,00</strong><small>Faturamento ÷ pedidos pagos</small><div class="report-icon"><?= icone('avg') ?></div></article>
          <article class="report-card"><span>Aguardando pagamento</span><strong id="reportPending">0</strong><small>Pedidos com estoque reservado</small><div class="report-icon"><?= icone('clock') ?></div></article>
        </div>
        <div class="charts-grid">
          <article class="panel chart-panel">
            <div class="panel-head"><div><h3>Faturamento por mês</h3><p>Últimos 6 meses</p></div></div>
            <div class="bar-chart" id="monthlyChart" role="img" aria-label="Gráfico de faturamento por mês"></div>
            <details class="chart-table"><summary>Ver dados em tabela</summary><table id="monthlyTable"><thead><tr><th>Mês</th><th>Pedidos</th><th>Faturamento</th></tr></thead><tbody></tbody></table></details>
          </article>
          <article class="panel chart-panel">
            <div class="panel-head"><div><h3>Faturamento por categoria</h3><p>Desde o início</p></div></div>
            <div class="hbar-chart" id="categoryChart"></div>
          </article>
          <article class="panel chart-panel">
            <div class="panel-head"><div><h3>Produtos mais vendidos</h3><p>Unidades vendidas</p></div></div>
            <div class="hbar-chart" id="topChart"></div>
          </article>
          <article class="panel chart-panel">
            <div class="panel-head"><div><h3>Cupons usados</h3><p>Em pedidos pagos</p></div></div>
            <div class="table-wrap"><table id="couponReport"><thead><tr><th>Cupom</th><th>Usos</th><th>Desconto dado</th></tr></thead><tbody></tbody></table></div>
          </article>
        </div>
      </section>

    </main>
  </div>

  <!-- MODAL PRODUTO -->
  <div class="modal" id="productModal">
    <div class="modal-card">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">CATÁLOGO</span>
      <h2 id="productModalTitle">Adicionar produto</h2>
      <p>Preencha os dados do produto.</p>
      <form id="productForm" class="admin-form">
        <input type="hidden" name="id" value="">
        <label>Nome do produto<input name="name" required maxlength="120" placeholder="Ex.: Mouse Gamer Pro"></label>
        <div class="form-row"><label>Categoria<select name="category" required><?php foreach (CATEGORIAS as $c): ?><option><?= e($c['valor']) ?></option><?php endforeach; ?></select></label><label>Estoque<input name="stock" type="number" min="0" step="1" value="10" required></label></div>
        <div class="form-row"><label>Preço (R$)<input name="price" type="number" min="0.01" step="0.01" required placeholder="0,00"></label><label>Preço antigo (opcional)<input name="old_price" type="number" min="0" step="0.01" placeholder="Se maior, vira oferta"></label></div>
        <label>Fabricante<input name="manufacturer" maxlength="80" placeholder="Ex.: AMD"></label>
        <label>Compatibilidade (opcional, usada no Monte seu PC)<input name="specs" placeholder="Ex.: socket=AM4;ram=DDR4;form=ATX;watt=65"><small class="field-help">Chaves: socket, ram (DDR4/DDR5), form (ATX/mATX/ITX), watt (consumo da peça ou potência da fonte).</small></label>
        <label>Descrição<textarea name="description" rows="3" placeholder="Descrição do produto"></textarea></label>
        <div class="image-field">
          <div class="image-preview" id="imagePreview"><span>Sem foto</span></div>
          <div>
            <label class="upload-btn">Enviar foto do computador<input type="file" id="imageFile" accept="image/jpeg,image/png,image/webp,image/gif" hidden></label>
            <label>ou endereço da imagem<input name="image" placeholder="img/produtos/foto.jpg ou https://..."></label>
            <small class="field-help">JPG, PNG, WEBP ou GIF até 2 MB. Sem foto, a loja mostra um desenho da categoria.</small>
          </div>
        </div>
        <label class="check-line"><input type="checkbox" name="active" checked> Produto ativo (aparece na loja)</label>
        <div class="modal-actions"><button type="button" class="btn-admin secondary" data-close-modal>Cancelar</button><button type="submit" class="btn-admin primary" id="productSubmit">Cadastrar produto</button></div>
      </form>
    </div>
  </div>

  <!-- MODAL CLIENTE -->
  <div class="modal" id="clientModal">
    <div class="modal-card">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">CLIENTES</span>
      <h2>Adicionar cliente</h2>
      <p>Cadastre um novo cliente manualmente.</p>
      <form class="admin-form" id="clientForm">
        <label>Nome completo<input name="nome" required placeholder="Nome do cliente"></label>
        <label>E-mail<input name="email" type="email" required placeholder="cliente@email.com"></label>
        <label>Senha temporária<input name="senha" type="password" minlength="8" required placeholder="8+ caracteres, letras e números"></label>
        <div class="modal-actions"><button type="button" class="btn-admin secondary" data-close-modal>Cancelar</button><button type="submit" class="btn-admin primary">Cadastrar cliente</button></div>
      </form>
    </div>
  </div>

  <!-- MODAL FORNECEDOR -->
  <div class="modal" id="supplierModal">
    <div class="modal-card">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">FORNECEDORES</span>
      <h2>Adicionar fornecedor</h2>
      <p>Cadastre os dados do fornecedor.</p>
      <form class="admin-form" id="supplierForm">
        <label>Empresa<input name="nome" required placeholder="Nome da empresa"></label>
        <label>E-mail<input name="email" type="email" required placeholder="contato@empresa.com"></label>
        <label>Categoria fornecida<input name="categoria" placeholder="Ex.: Componentes"></label>
        <div class="modal-actions"><button type="button" class="btn-admin secondary" data-close-modal>Cancelar</button><button type="submit" class="btn-admin primary">Cadastrar fornecedor</button></div>
      </form>
    </div>
  </div>

  <!-- MODAL OFERTA -->
  <div class="modal" id="offerModal">
    <div class="modal-card">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">OFERTAS</span>
      <h2 id="offerModalTitle">Colocar produto em oferta</h2>
      <p>Defina o preço da oferta ou a porcentagem de desconto sobre o preço normal.</p>
      <form class="admin-form" id="offerForm">
        <label id="offerProductLabel">Produto<select name="id" id="offerProduct" required></select></label>
        <p class="offer-normal" id="offerNormal"></p>
        <div class="form-row">
          <label>Desconto (%)<input name="desconto" id="offerPct" type="number" min="1" max="90" step="1" placeholder="Ex.: 15"></label>
          <label>ou preço da oferta (R$)<input name="preco_oferta" id="offerPrice" type="number" min="0.01" step="0.01" placeholder="Ex.: 1699.90"></label>
        </div>
        <p class="offer-preview" id="offerPreview"></p>
        <label class="check-line"><input type="checkbox" name="semana" id="offerWeek"> Também tornar a ⭐ Oferta da semana</label>
        <div class="modal-actions"><button type="button" class="btn-admin secondary" data-close-modal>Cancelar</button><button type="submit" class="btn-admin primary" id="offerSubmit">Salvar oferta</button></div>
      </form>
    </div>
  </div>

  <!-- MODAL CUPOM -->
  <div class="modal" id="couponModal">
    <div class="modal-card">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">CUPONS</span>
      <h2>Criar cupom</h2>
      <p>Os clientes digitam o código no carrinho.</p>
      <form class="admin-form" id="couponForm">
        <label>Código<input name="codigo" required maxlength="30" pattern="[A-Za-z0-9_-]{3,30}" placeholder="Ex.: BLACKFRIDAY" style="text-transform:uppercase"></label>
        <div class="form-row"><label>Tipo<select name="tipo"><option value="percentual">Porcentagem (%)</option><option value="valor">Valor fixo (R$)</option></select></label><label>Desconto<input name="valor" type="number" min="0.01" step="0.01" required placeholder="Ex.: 10"></label></div>
        <div class="form-row"><label>Pedido mínimo (R$)<input name="minimo" type="number" min="0" step="0.01" value="0"></label><label>Válido até (opcional)<input name="validade" type="date"></label></div>
        <label>Limite de usos (opcional)<input name="max_usos" type="number" min="1" step="1" placeholder="Sem limite"></label>
        <div class="modal-actions"><button type="button" class="btn-admin secondary" data-close-modal>Cancelar</button><button type="submit" class="btn-admin primary">Criar cupom</button></div>
      </form>
    </div>
  </div>

  <!-- MODAL DETALHE DO PEDIDO -->
  <div class="modal" id="orderModal">
    <div class="modal-card wide">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">PEDIDO</span>
      <div id="orderDetail"><p>Carregando…</p></div>
    </div>
  </div>

  <!-- MODAL ENVIAR VÁRIAS FOTOS -->
  <div class="modal" id="bulkPhotoModal">
    <div class="modal-card wide">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">CATÁLOGO</span>
      <h2>Enviar várias fotos</h2>
      <p>Selecione ou arraste as fotos. Dê a cada arquivo o <b>número do produto</b> (ex.: <code>19.jpg</code>) ou <b>parte do nome</b> (ex.: <code>rtx-4060.jpg</code>):
         a loja encontra o produto sozinha. Confira a coluna “Produto” antes de salvar.</p>
      <label class="drop-zone" id="bulkDrop">
        <input type="file" id="bulkFiles" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden>
        <?= icone('upload') ?>
        <strong>Clique para escolher as fotos</strong>
        <span>ou arraste os arquivos para cá · JPG, PNG, WEBP ou GIF (fotos grandes são reduzidas automaticamente)</span>
      </label>
      <div class="bulk-list" id="bulkList"></div>
      <div class="modal-actions">
        <button type="button" class="btn-admin secondary" data-close-modal>Cancelar</button>
        <button type="button" class="btn-admin primary" id="bulkSave" disabled>Salvar fotos</button>
      </div>
    </div>
  </div>

  <!-- MODAL FICHA DO CLIENTE -->
  <div class="modal" id="clientDetailModal">
    <div class="modal-card wide">
      <button type="button" class="modal-close" data-close-modal aria-label="Fechar janela">×</button>
      <span class="modal-kicker">CLIENTE</span>
      <div id="clientDetail"><p>Carregando…</p></div>
    </div>
  </div>

  <div class="toast" id="toast" role="status" aria-live="polite"></div>
  <script src="<?= e(asset('js/confirmar.js')) ?>"></script>
  <script src="<?= e(asset('js/admin.js')) ?>"></script>
</body>
</html>
