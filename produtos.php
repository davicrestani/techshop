<?php
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/categorias.php';

$cat    = strtolower(trim((string)($_GET['categoria'] ?? '')));
$grupo  = strtolower(trim((string)($_GET['grupo'] ?? '')));
$q      = trim((string)($_GET['q'] ?? ''));
$oferta = !empty($_GET['oferta']);
$ordem  = (string)($_GET['ordem'] ?? '');

$titulo = 'Todos os produtos';
if ($cat !== '' && isset(CATEGORIAS[$cat])) $titulo = CATEGORIAS[$cat]['nome'];
elseif (isset(GRUPOS[$grupo])) $titulo = GRUPOS[$grupo];
elseif ($oferta) $titulo = 'Ofertas';
if ($q !== '') $titulo = 'Busca: ' . $q;

$ts_ativo = $oferta ? 'ofertas' : (isset(GRUPOS[$grupo]) ? $grupo : (isset(CATEGORIAS[$cat]) ? CATEGORIAS[$cat]['grupo'] : ''));
$css = ['styles/produtos.css'];
$bodyClass = 'catalog-page';
$ordens = ['' => 'Mais recentes', 'menor' => 'Menor preço', 'maior' => 'Maior preço', 'nome' => 'Nome (A–Z)', 'desconto' => 'Maior desconto', 'avaliacao' => 'Mais bem avaliados'];
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<section class="catalog-head"><div class="container">
  <span class="eyebrow">CATÁLOGO TECHSHOP</span>
  <h1 id="catalogTitle"><?= e($titulo) ?></h1>
  <p>Preço e disponibilidade atualizados direto do estoque.</p>
</div></section>

<main class="catalog-area"><div class="container catalog-layout">
  <aside class="catalog-side">
    <h2>Categorias</h2>
    <ul>
      <li><a href="produtos.php"<?= ($cat === '' && $grupo === '' && !$oferta && $q === '') ? ' class="active"' : '' ?>>Todos os produtos</a></li>
      <?php foreach (CATEGORIAS as $slug => $c): ?>
        <li><a href="produtos.php?categoria=<?= e($slug) ?>"<?= $cat === $slug ? ' class="active"' : '' ?>><?= e($c['nome']) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </aside>

  <div>
    <form class="catalog-top" method="get" action="produtos.php" id="catalogForm">
      <?php if ($cat !== ''): ?><input type="hidden" name="categoria" value="<?= e($cat) ?>"><?php endif; ?>
      <?php if ($grupo !== ''): ?><input type="hidden" name="grupo" value="<?= e($grupo) ?>"><?php endif; ?>
      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
      <span id="resultInfo" role="status">Carregando…</span>
      <div class="catalog-controls">
        <label class="offer-toggle"><input type="checkbox" name="oferta" value="1" <?= $oferta ? 'checked' : '' ?>> Só ofertas</label>
        <select name="ordem" aria-label="Ordenar por">
          <?php foreach ($ordens as $valor => $rotulo): ?>
            <option value="<?= e($valor) ?>"<?= $ordem === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button type="submit">Aplicar</button></noscript>
      </div>
    </form>
    <div class="prod-grid" id="catalogGrid"><p class="grid-message">Carregando produtos…</p></div>
  </div>
</div></main>

<?php $js = ['js/produtos.js']; require __DIR__ . '/partials/footer.php'; ?>
