<?php
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/produtos.php';
require_once __DIR__ . '/config/frete.php';

$id = (int)($_GET['id'] ?? 0);
$pdo = db();
$p = $id ? produto_buscar($pdo, $id) : null;
if (!$p) {
    http_response_code(404);
    $titulo = 'Produto não encontrado';
    require __DIR__ . '/partials/head.php';
    require __DIR__ . '/partials/header.php';
    echo '<main class="container page-box"><h1>Produto não encontrado</h1><p>Ele pode ter saído do catálogo.</p><p><a class="btn btn-primary" href="produtos.php">Ver todos os produtos</a></p></main>';
    require __DIR__ . '/partials/footer.php';
    exit;
}

$q = $pdo->prepare('SELECT a.nota, a.comentario, a.criado_em, u.nome FROM avaliacoes a JOIN usuarios u ON u.id = a.id_usuario WHERE a.id_peca = ? ORDER BY a.criado_em DESC LIMIT 20');
$q->execute([$id]);
$avaliacoes = $q->fetchAll();

$u = usuario_atual();
$podeAvaliar = false;
$minhaAvaliacao = null;
if ($u && $u['nivel'] !== 'admin') {
    $podeAvaliar = usuario_comprou($pdo, $u['id'], $id);
    $q = $pdo->prepare('SELECT nota, comentario FROM avaliacoes WHERE id_peca = ? AND id_usuario = ?');
    $q->execute([$id, $u['id']]);
    $minhaAvaliacao = $q->fetch() ?: null;
}

$specs = parse_specs($p['specs']);
$estrelas = fn(float $n): string => str_repeat('★', (int)round($n)) . str_repeat('☆', 5 - (int)round($n));
$titulo = $p['nome'];
$descricao = mb_substr(trim((string)$p['descricao']) ?: $p['nome'], 0, 155);
$css = ['styles/produtos.css'];
$bodyClass = 'catalog-page';
$ts_ativo = $p['grupo'] ?? '';
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="container product-page">
  <nav class="breadcrumb" aria-label="Você está em">
    <a href="techshop-loja-virtual.php">Início</a> ›
    <?php if ($p['categoria_slug']): ?><a href="produtos.php?categoria=<?= e($p['categoria_slug']) ?>"><?= e(CATEGORIAS[$p['categoria_slug']]['nome']) ?></a> ›<?php endif; ?>
    <span><?= e($p['nome']) ?></span>
  </nav>

  <div class="product-main">
    <div class="product-gallery">
      <?php if ($p['em_oferta']): ?><span class="badge badge-green">-<?= (int)$p['desconto'] ?>%</span><?php endif; ?>
      <?php if ($p['oferta_semana']): ?><span class="badge badge-week">⭐ Oferta da semana</span><?php endif; ?>
      <img src="<?= e($p['imagem_exibicao']) ?>" alt="<?= e($p['nome']) ?>" onerror="this.onerror=null;this.src='img/categorias/produto.svg'">
    </div>

    <div class="product-info">
      <span class="prod-brand"><?= e($p['fabricante'] ?: 'TechShop') ?></span>
      <h1><?= e($p['nome']) ?></h1>
      <?php if ($p['total_avaliacoes']): ?>
        <a class="product-rating" href="#avaliacoes"><span class="stars-text"><?= $estrelas($p['nota_media']) ?></span> <?= number_format($p['nota_media'], 1, ',', '') ?> · <?= $p['total_avaliacoes'] ?> avaliação(ões)</a>
      <?php endif; ?>

      <div class="product-price">
        <?php if ($p['em_oferta']): ?><del><?= dinheiro($p['preco_antigo']) ?></del><?php endif; ?>
        <strong><?= dinheiro($p['preco']) ?></strong>
        <small><?= pagamento_simulado() ? 'no Pix' : 'no Pix ou boleto' ?> · frete a partir de <?= dinheiro(frete_minimo()) ?></small>
      </div>

      <?php if ($p['estoque'] > 0): ?>
        <p class="stock-label <?= $p['estoque'] <= ESTOQUE_BAIXO ? 'low' : 'ok' ?>"><?= $p['estoque'] <= ESTOQUE_BAIXO ? 'Últimas ' . $p['estoque'] . ' unidades!' : 'Em estoque' ?></p>
        <div class="buy-row">
          <label class="qty-select">Qtd.
            <select id="qtd"><?php for ($i = 1; $i <= min(10, $p['estoque']); $i++): ?><option><?= $i ?></option><?php endfor; ?></select>
          </label>
          <button type="button" class="btn btn-primary" id="buyBtn" data-id="<?= $p['id'] ?>">Adicionar ao carrinho</button>
        </div>
      <?php else: ?>
        <p class="stock-label out">Esgotado no momento</p>
      <?php endif; ?>

      <ul class="product-perks">
        <li>🔒 <?= pagamento_simulado() ? 'Pagamento por Pix, aprovado na hora' : 'Pagamento por Pix ou boleto, sem dados de cartão' ?></li>
        <li>🚚 Envio para todo o Brasil (PAC ou SEDEX)</li>
        <li>↺ 7 dias para desistir da compra</li>
      </ul>
    </div>
  </div>

  <div class="product-details">
    <section class="detail-card">
      <h2>Descrição</h2>
      <p><?= nl2br(e($p['descricao'] ?: 'Sem descrição.')) ?></p>
    </section>
    <section class="detail-card">
      <h2>Especificações</h2>
      <table class="spec-table">
        <tr><th>Categoria</th><td><?= e($p['categoria']) ?></td></tr>
        <tr><th>Fabricante</th><td><?= e($p['fabricante'] ?: '—') ?></td></tr>
        <?php foreach ($specs as $k => $v): ?>
          <tr><th><?= e(SPECS_ROTULOS[$k] ?? ucfirst($k)) ?></th><td><?= e($k === 'form' && strtoupper($v) === 'ITX' ? 'Mini-ITX' : $v) ?></td></tr>
        <?php endforeach; ?>
      </table>
      <?php if (in_array($p['categoria_slug'], ['cpu', 'placa-mae', 'ram', 'gpu', 'fonte', 'gabinete', 'armazenamento'], true)): ?>
        <p class="spec-tip">Vai montar um PC? Use o <a href="monte-seu-pc.php">Monte seu PC</a> para conferir a compatibilidade.</p>
      <?php endif; ?>
    </section>
  </div>

  <section class="detail-card reviews" id="avaliacoes">
    <h2>Avaliações de clientes</h2>
    <?php if ($podeAvaliar): ?>
      <form id="reviewForm" class="review-form" data-id="<?= $p['id'] ?>">
        <strong><?= $minhaAvaliacao ? 'Editar sua avaliação' : 'Você comprou este produto. O que achou?' ?></strong>
        <div class="star-input" role="radiogroup" aria-label="Nota">
          <?php for ($i = 5; $i >= 1; $i--): ?>
            <input type="radio" name="nota" id="nota<?= $i ?>" value="<?= $i ?>"<?= (int)($minhaAvaliacao['nota'] ?? 0) === $i ? ' checked' : '' ?> required><label for="nota<?= $i ?>" title="<?= $i ?> estrela(s)">★</label>
          <?php endfor; ?>
        </div>
        <textarea name="comentario" maxlength="500" rows="3" placeholder="Conte como foi sua experiência (opcional)"><?= e($minhaAvaliacao['comentario'] ?? '') ?></textarea>
        <button type="submit" class="btn btn-primary">Enviar avaliação</button>
      </form>
    <?php elseif (!$u): ?>
      <p class="muted"><a href="login.php?voltar=<?= rawurlencode('produto.php?id=' . $p['id']) ?>">Entre na sua conta</a> para avaliar produtos que você comprou.</p>
    <?php elseif ($u['nivel'] !== 'admin'): ?>
      <p class="muted">Só quem comprou este produto pode avaliá-lo.</p>
    <?php endif; ?>

    <?php if (!$avaliacoes): ?>
      <p class="muted">Este produto ainda não tem avaliações.</p>
    <?php endif; ?>
    <?php foreach ($avaliacoes as $a): ?>
      <article class="review">
        <div><span class="stars-text"><?= $estrelas((float)$a['nota']) ?></span> <strong><?= e(strtok($a['nome'], ' ')) ?></strong> <small><?= date('d/m/Y', strtotime($a['criado_em'])) ?></small></div>
        <?php if ($a['comentario']): ?><p><?= e($a['comentario']) ?></p><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </section>

  <section class="related">
    <h2>Você também pode gostar</h2>
    <div class="prod-grid" id="relatedGrid" data-categoria="<?= e($p['categoria_slug'] ?? '') ?>" data-excluir="<?= $p['id'] ?>"></div>
  </section>
</main>
<?php $js = ['js/produto.js']; require __DIR__ . '/partials/footer.php'; ?>
