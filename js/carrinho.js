// Página do carrinho: lista os itens, altera quantidades, remove e aplica cupom.
const $ = id => document.getElementById(id);

function renderSummary(data) {
  const count = Number(data.quantidade || 0);
  $('cartCountText').textContent = count + (count === 1 ? ' produto no carrinho' : ' produtos no carrinho');
  document.querySelectorAll('.cart-count').forEach(el => { el.textContent = count; });
  $('sumSubtotal').textContent = tsMoney(data.subtotal);

  const cupom = data.cupom;
  const desconto = Number(data.desconto || 0);
  $('discountRow').hidden = !(cupom && cupom.ok);
  $('sumDesconto').textContent = '− ' + tsMoney(desconto);
  $('sumCupom').textContent = cupom ? `(${cupom.codigo})` : '';
  $('sumTotal').textContent = tsMoney(Number(data.subtotal) - desconto);

  $('couponInputRow').hidden = !!cupom;
  $('couponApplied').hidden = !cupom;
  if (cupom) {
    $('couponText').textContent = cupom.ok ? `🏷️ ${cupom.codigo}: ${cupom.descricao}` : `⚠️ ${cupom.codigo}: ${cupom.mensagem}`;
  }
}

function makeItem(item, parte = '') {
  const card = tsEl('article', 'item-card' + (item.disponivel ? '' : ' unavailable'));
  const thumb = tsEl('a', 'item-thumb');
  thumb.href = 'produto.php?id=' + item.produto_id;
  tsThumb({ ...item, imagem_exibicao: item.imagem_exibicao }, thumb, 90);

  const info = tsEl('div', 'item-info');
  const name = tsEl('a', 'item-name', item.nome);
  name.href = 'produto.php?id=' + item.produto_id;
  info.append(tsEl('div', 'item-brand', parte || item.fabricante || item.categoria || 'TechShop'), name, tsEl('div', 'item-unit', 'Preço unitário: ' + tsMoney(item.preco)));
  if (!item.disponivel) {
    info.append(tsEl('div', 'item-alert', Number(item.estoque) > 0 && Number(item.ativo)
      ? `Só temos ${item.estoque} unidade(s). Diminua a quantidade.`
      : 'Produto indisponível. Remova-o para continuar.'));
  }

  const qty = tsEl('div', 'qty-control');
  const minus = tsEl('button', 'qty-minus', '−');
  const val = tsEl('span', 'qty-value', item.quantidade);
  const plus = tsEl('button', 'qty-plus', '+');
  minus.type = plus.type = 'button';
  minus.setAttribute('aria-label', 'Diminuir quantidade de ' + item.nome);
  plus.setAttribute('aria-label', 'Aumentar quantidade de ' + item.nome);
  minus.disabled = Number(item.quantidade) <= 1;
  plus.disabled = Number(item.quantidade) >= Number(item.estoque);
  minus.onclick = () => changeQty(item, Number(item.quantidade) - 1);
  plus.onclick = () => changeQty(item, Number(item.quantidade) + 1);
  qty.append(minus, val, plus);

  const remove = tsEl('button', 'item-remove', 'Remover');
  remove.type = 'button';
  remove.onclick = () => removeItem(item);
  card.append(thumb, info, qty, tsEl('div', 'item-total', tsMoney(item.subtotal)), remove);
  return card;
}

/* ---------- Montagens do "Monte seu PC": as peças ficam agrupadas num cartão que abre e fecha ---------- */
const PARTES = { cpu: 'Processador', motherboard: 'Placa-mãe', ram: 'Memória', gpu: 'Placa de vídeo', storage: 'Armazenamento', psu: 'Fonte', case: 'Gabinete' };
const abertas = new Set();   // montagens abertas (continuam abertas depois de mudar uma quantidade)
const SVG_PC = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/><path d="M7 8h4M7 11h7"/></svg>';

function makeBuild(montagem, items, numero, quantasMontagens) {
  const card = tsEl('article', 'build-card');
  const pecaDe = Object.fromEntries(new URLSearchParams(montagem));   // { cpu: '1', gpu: '19', ... }
  const porProduto = Object.fromEntries(items.map(i => [String(i.produto_id), i]));
  const destaque = ['cpu', 'gpu'].map(k => porProduto[pecaDe[k]]?.nome).filter(Boolean);
  const total = items.reduce((s, i) => s + Number(i.subtotal), 0);
  const pecas = items.reduce((s, i) => s + Number(i.quantidade), 0);
  const problema = items.filter(i => !i.disponivel).length;
  const aberta = abertas.has(montagem) || problema > 0;

  const head = tsEl('button', 'build-head');
  head.type = 'button';
  head.setAttribute('aria-expanded', String(aberta));
  const icon = tsEl('span', 'build-icon');
  icon.innerHTML = SVG_PC;
  const info = tsEl('span', 'build-info');
  info.append(
    tsEl('span', 'build-kicker', 'MONTE SEU PC'),
    tsEl('strong', '', 'PC montado' + (quantasMontagens > 1 ? ' ' + numero : '')),
    tsEl('small', '', (destaque.length ? destaque.join(' · ') + ' · ' : '') + pecas + ' peças')
  );
  if (problema) info.append(tsEl('em', 'build-alert', problema === 1 ? '1 peça sem estoque suficiente' : `${problema} peças sem estoque suficiente`));
  const right = tsEl('span', 'build-right');
  right.append(tsEl('b', 'build-total', tsMoney(total)), tsEl('span', 'build-toggle', aberta ? 'Ocultar peças' : 'Ver peças'));
  head.append(icon, info, right);

  const body = tsEl('div', 'build-body');
  body.hidden = !aberta;
  const lista = tsEl('div', 'build-items');
  // Mostra na ordem das etapas do Monte seu PC, com o nome da etapa
  const ordem = Object.keys(PARTES).map(k => porProduto[pecaDe[k]] && { parte: PARTES[k], item: porProduto[pecaDe[k]] }).filter(Boolean);
  items.filter(i => !ordem.some(o => o.item === i)).forEach(i => ordem.push({ parte: '', item: i }));
  ordem.forEach(({ parte, item }) => lista.append(makeItem(item, parte)));
  const acoes = tsEl('div', 'build-actions');
  const editar = tsEl('a', 'build-link', 'Editar no Monte seu PC');
  editar.href = 'monte-seu-pc.php?' + montagem;
  const remover = tsEl('button', 'build-remove', 'Remover montagem');
  remover.type = 'button';
  remover.onclick = () => removeBuild(montagem);
  acoes.append(editar, remover);
  body.append(lista, acoes);

  head.addEventListener('click', () => {
    const abrir = body.hidden;
    body.hidden = !abrir;
    head.setAttribute('aria-expanded', String(abrir));
    head.querySelector('.build-toggle').textContent = abrir ? 'Ocultar peças' : 'Ver peças';
    if (abrir) abertas.add(montagem); else abertas.delete(montagem);
  });
  card.append(head, body);
  return card;
}

/** Montagens primeiro (na ordem em que entraram), depois os produtos avulsos. */
function renderItems(items) {
  const grupos = new Map();
  const avulsos = [];
  items.forEach(i => { if (i.montagem) { if (!grupos.has(i.montagem)) grupos.set(i.montagem, []); grupos.get(i.montagem).push(i); } else avulsos.push(i); });
  let n = 0;
  return [...[...grupos].map(([m, its]) => makeBuild(m, its, ++n, grupos.size)), ...avulsos.map(i => makeItem(i))];
}

async function removeBuild(montagem) {
  if (!await tsConfirmar({
    titulo: 'Remover esta montagem?',
    texto: 'Todas as peças desta montagem saem do carrinho. Os outros produtos continuam lá.',
    confirmar: 'Remover montagem', cancelar: 'Manter no carrinho', tipo: 'perigo', icone: 'lixeira'
  })) return;
  try {
    const out = await tsRequest('dados-carrinho.php?montagem=' + encodeURIComponent(montagem), { method: 'DELETE' });
    abertas.delete(montagem);
    tsToast(out.message);
  } catch (error) { tsToast(error.message, true); }
  loadCart();
}

function showEmpty(title, text, link, linkText) {
  $('cartLayout').classList.add('hidden');
  $('emptyState').classList.add('show');
  $('emptyTitle').textContent = title;
  $('emptyText').textContent = text;
  $('emptyLink').href = link;
  $('emptyLink').textContent = linkText;
}

async function loadCart() {
  try {
    const data = await tsRequest('dados-carrinho.php');
    const items = data.itens || [];
    $('cartItems').replaceChildren(...renderItems(items));
    renderSummary(data);
    if (!items.length) return showEmpty('Seu carrinho está vazio', 'Adicione produtos para começar sua compra.', 'produtos.php', 'Ver produtos');
    $('cartLayout').classList.remove('hidden');
    $('emptyState').classList.remove('show');
    const problem = items.some(i => !i.disponivel);
    $('cartWarning').hidden = !problem;
    $('cartWarning').textContent = problem ? 'Alguns itens não têm estoque suficiente. Ajuste-os para finalizar a compra.' : '';
    $('checkoutBtn').classList.toggle('disabled', problem);
    $('checkoutBtn').setAttribute('aria-disabled', problem ? 'true' : 'false');
  } catch (error) {
    $('cartCountText').textContent = '';
    if (error.status === 401) showEmpty('Entre para ver seu carrinho', 'Faça login para adicionar e consultar seus produtos.', 'login.php?voltar=techshop-carrinho.php', 'Entrar na conta');
    else showEmpty('Não foi possível carregar o carrinho', error.message, 'techshop-carrinho.php', 'Tentar de novo');
  }
}

async function changeQty(item, quantidade) {
  try {
    await tsRequest('dados-carrinho.php', { method: 'PATCH', body: JSON.stringify({ item_id: Number(item.item_id), quantidade }) });
  } catch (error) { tsToast(error.message, true); }
  loadCart();
}

async function removeItem(item) {
  try {
    await tsRequest('dados-carrinho.php?item_id=' + encodeURIComponent(item.item_id), { method: 'DELETE' });
    tsToast(`"${item.nome}" removido do carrinho.`);
  } catch (error) { tsToast(error.message, true); }
  loadCart();
}

document.addEventListener('DOMContentLoaded', () => {
  $('checkoutBtn').addEventListener('click', event => {
    if ($('checkoutBtn').classList.contains('disabled')) { event.preventDefault(); tsToast('Ajuste os itens sem estoque antes de continuar.', true); }
  });
  $('couponForm').addEventListener('submit', async event => {
    event.preventDefault();
    const msg = $('couponMsg');
    try {
      const out = await tsRequest('dados-cupom.php', { method: 'POST', body: JSON.stringify({ codigo: $('coupon').value }) });
      msg.className = 'coupon-msg ok';
      msg.textContent = out.message;
      $('coupon').value = '';
    } catch (error) {
      msg.className = 'coupon-msg error';
      msg.textContent = error.message;
    }
    loadCart();
  });
  $('couponRemove').addEventListener('click', async () => {
    await tsRequest('dados-cupom.php', { method: 'DELETE' }).catch(() => {});
    $('couponMsg').textContent = '';
    loadCart();
  });
  loadCart();
});
