<?php
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/categorias.php';

/* chave do select => categoria da loja e textos do cartão */
$partes = [
    'cpu'         => ['cat' => 'cpu',           'num' => '01', 'titulo' => 'Processador (CPU)',    'sub' => 'O cérebro do computador',         'obrigatorio' => true,  'vazio' => 'Selecione um processador...',  'icone' => 'CPU'],
    'motherboard' => ['cat' => 'placa-mae',     'num' => '02', 'titulo' => 'Placa-mãe',            'sub' => 'Define o soquete e a memória',    'obrigatorio' => true,  'vazio' => 'Selecione uma placa-mãe...',   'icone' => 'MB'],
    'ram'         => ['cat' => 'ram',           'num' => '03', 'titulo' => 'Memória RAM',          'sub' => 'Capacidade e velocidade',         'obrigatorio' => true,  'vazio' => 'Selecione a memória...',       'icone' => 'RAM'],
    'gpu'         => ['cat' => 'gpu',           'num' => '04', 'titulo' => 'Placa de vídeo (GPU)', 'sub' => 'Para jogos, criação e gráficos',  'obrigatorio' => false, 'vazio' => 'Sem placa de vídeo dedicada',  'icone' => 'GPU'],
    'storage'     => ['cat' => 'armazenamento', 'num' => '05', 'titulo' => 'Armazenamento',        'sub' => 'SSD para sistema e arquivos',     'obrigatorio' => true,  'vazio' => 'Selecione o armazenamento...', 'icone' => 'SSD'],
    'psu'         => ['cat' => 'fonte',         'num' => '06', 'titulo' => 'Fonte de alimentação', 'sub' => 'Potência e segurança do sistema', 'obrigatorio' => true,  'vazio' => 'Selecione uma fonte...',       'icone' => 'PSU'],
    'case'        => ['cat' => 'gabinete',      'num' => '07', 'titulo' => 'Gabinete',             'sub' => 'O espaço para acomodar tudo',     'obrigatorio' => true,  'vazio' => 'Selecione um gabinete...',     'icone' => 'CASE'],
];
$erroBanco = false;
try {
    $pdo = db();
    foreach ($partes as &$p) {
        $nomes = categoria_nomes($p['cat']);
        $q = $pdo->prepare('SELECT id, nome, preco, estoque, specs FROM pecas WHERE ativo = 1 AND categoria IN (' . implode(',', array_fill(0, count($nomes), '?')) . ') ORDER BY preco ASC, nome ASC');
        $q->execute($nomes);
        $p['itens'] = $q->fetchAll();
    }
    unset($p);
} catch (Throwable $e) {
    error_log('monte-seu-pc: ' . $e->getMessage());
    $erroBanco = true;
    foreach ($partes as &$p) $p['itens'] = [];
    unset($p);
}

$titulo = 'Monte seu PC';
$css = ['styles/pc-builder.css'];
$bodyClass = 'builder-page';
$ts_ativo = 'pc';
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main>
<section class="builder-hero"><div class="container">
  <span class="eyebrow">CONFIGURADOR TECHSHOP</span>
  <h1>Monte seu PC do seu jeito.</h1>
  <p>Escolha cada componente e a TechShop confere automaticamente soquete, tipo de memória, formato do gabinete e potência da fonte.</p>
  <div class="builder-progress">
    <div class="progress-track"><span id="progressBar"></span></div>
    <div class="progress-info"><span id="progressText">0 de 7 componentes selecionados</span><strong id="compatibilityTop">● Aguardando componentes</strong></div>
  </div>
</div></section>

<section class="builder-area"><div class="container builder-layout">
  <div class="parts-column">
    <div class="builder-toolbar">
      <div><h2>Escolha suas peças</h2><p>Opções marcadas com ⚠ não combinam com o que você já escolheu.</p></div>
      <button type="button" id="clearBuild" class="clear-btn">Limpar montagem</button>
    </div>
    <div id="alerts" class="alerts" aria-live="polite"><?php if ($erroBanco): ?><div class="alert">Não foi possível carregar as peças. Confira a conexão com o banco de dados.</div><?php endif; ?></div>

    <?php foreach ($partes as $chave => $p): ?>
    <div class="part-card" data-part="<?= $chave ?>">
      <div class="part-number"><?= $p['num'] ?></div>
      <div class="part-info">
        <div class="part-heading">
          <div><h3><label for="<?= $chave ?>Select"><?= e($p['titulo']) ?></label></h3><span><?= e($p['sub']) ?></span></div>
          <span class="<?= $p['obrigatorio'] ? 'required' : 'optional' ?>"><?= $p['obrigatorio'] ? 'OBRIGATÓRIO' : 'OPCIONAL' ?></span>
        </div>
        <select class="part-select" id="<?= $chave ?>Select">
          <option value=""><?= e($p['vazio']) ?></option>
          <?php foreach ($p['itens'] as $it):
              $attrs = '';
              foreach (parse_specs($it['specs'] ?? '') as $k => $v) if (preg_match('/^[a-z]+$/', $k)) $attrs .= ' data-' . $k . '="' . e($v) . '"';
              $esgotado = (int)$it['estoque'] <= 0; ?>
            <option value="<?= (int)$it['id'] ?>" data-label="<?= e($it['nome']) ?>" data-price="<?= number_format((float)$it['preco'], 2, '.', '') ?>"<?= $attrs ?><?= $esgotado ? ' disabled' : '' ?>><?= e($it['nome']) ?> — <?= dinheiro($it['preco']) ?><?= $esgotado ? ' (esgotado)' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!$p['itens']): ?><small class="part-empty">Nenhum produto desta categoria no estoque ainda.</small><?php endif; ?>
      </div>
      <div class="part-icon" aria-hidden="true"><?= $p['icone'] ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <aside class="build-summary"><div class="summary-sticky">
    <div class="summary-head"><div><span>SEU COMPUTADOR</span><h2>Resumo da montagem</h2></div><div id="buildStatus" class="status-dot waiting" aria-hidden="true">●</div></div>
    <div id="selectedParts" class="selected-parts"><div class="empty-summary">Selecione as peças ao lado para começar sua montagem.</div></div>
    <div class="compatibility-box" id="compatibilityBox" role="status">
      <div class="compatibility-icon">✓</div>
      <div><strong>Compatibilidade</strong><p>Selecione os componentes para verificarmos sua montagem.</p></div>
    </div>
    <div class="power-box" id="powerBox" hidden></div>
    <div class="total-row"><span>Total estimado</span><strong id="totalPrice">R$ 0,00</strong></div>
    <button type="button" id="addBuild" class="build-btn" disabled>Adicionar montagem ao carrinho</button>
    <div class="share-row">
      <button type="button" id="shareBuild" class="share-btn">📋 Copiar resumo</button>
    </div>
    <small class="share-hint">Copia a lista de peças, os preços e o total para você colar onde quiser.</small>
  </div></aside>
</div></section>
</main>
<div id="toast" class="builder-toast" role="status" aria-live="polite"></div>
<?php $js = ['js/pc-builder.js']; require __DIR__ . '/partials/footer.php'; ?>
