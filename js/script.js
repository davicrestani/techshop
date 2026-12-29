/*
 * Funções compartilhadas da loja (todas as páginas com o cabeçalho da TechShop).
 * Os endpoints PHP respondem JSON no formato { ok: true|false, message, ... }.
 */

/** Token anti-CSRF que o PHP coloca na <meta name="csrf-token"> de cada página. */
function tsCsrf() {
  return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

/** fetch() com JSON, cookie de sessão e token CSRF. Lança Error (com .status) se a resposta não for ok. */
async function tsRequest(url, options = {}) {
  const method = (options.method || 'GET').toUpperCase();
  const headers = { ...(options.headers || {}) };
  if (options.body && !(options.body instanceof FormData)) headers['Content-Type'] = 'application/json';
  if (method !== 'GET') headers['X-CSRF-Token'] = tsCsrf();
  const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', ...options, method, headers });
  const data = await response.json().catch(() => ({}));
  if (!response.ok || data.ok === false) {
    const error = new Error(data.message || 'Não foi possível concluir a operação.');
    error.status = response.status;
    error.data = data;
    throw error;
  }
  return data;
}

function tsMoney(value) {
  return Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function tsEl(tag, className, text) {
  const el = document.createElement(tag);
  if (className) el.className = className;
  if (text !== undefined && text !== null) el.textContent = text;
  return el;
}

let tsToastTimer;
function tsToast(message, isError = false) {
  let el = document.getElementById('tsToast');
  if (!el) {
    el = tsEl('div', 'ts-toast');
    el.id = 'tsToast';
    el.setAttribute('role', 'status');
    el.setAttribute('aria-live', 'polite');
    document.body.appendChild(el);
  }
  el.textContent = message;
  el.classList.toggle('error', isError);
  el.classList.add('show');
  clearTimeout(tsToastTimer);
  tsToastTimer = setTimeout(() => el.classList.remove('show'), 3500);
}

/** Atualiza o número de itens no ícone do carrinho. */
async function tsRefreshCartCount() {
  try {
    const data = await tsRequest('dados-carrinho.php');
    document.querySelectorAll('.cart-count').forEach(el => { el.textContent = data.quantidade ?? 0; });
  } catch (_) { /* visitante: mantém o valor que veio do servidor */ }
}
// nome antigo, mantido para compatibilidade
const tsRefreshHeader = tsRefreshCartCount;

/** Leva o visitante ao login e depois o traz de volta para esta página. */
function tsGoLogin() {
  const aqui = location.pathname.split('/').pop() + location.search;
  location.href = 'login.php?voltar=' + encodeURIComponent(aqui);
}

async function tsAddToCart(productId, quantidade = 1) {
  try {
    await tsRequest('dados-carrinho.php', {
      method: 'POST',
      body: JSON.stringify({ produto_id: Number(productId), quantidade: Number(quantidade) })
    });
    await tsRefreshCartCount();
    tsToast('Produto adicionado ao carrinho!');
    return true;
  } catch (error) {
    if (error.status === 401) {
      tsToast('Entre na sua conta para adicionar produtos ao carrinho.', true);
      setTimeout(tsGoLogin, 1300);
    } else {
      tsToast(error.message, true);
    }
    return false;
  }
}

/** Estrelas de avaliação (ex.: ★★★★☆ 4,5 (3)). */
function tsStars(nota, total) {
  const wrap = tsEl('div', 'prod-rating');
  if (!total) return wrap;
  const n = Math.round(Number(nota));
  const stars = tsEl('span', 'stars-text', '★★★★★'.slice(0, n) + '☆☆☆☆☆'.slice(0, 5 - n));
  stars.setAttribute('aria-label', `Nota ${Number(nota).toLocaleString('pt-BR')} de 5`);
  wrap.append(stars, tsEl('span', 'rating-count', `${Number(nota).toLocaleString('pt-BR')} (${total})`));
  return wrap;
}

function tsThumb(product, container, maxHeight = 150) {
  const img = document.createElement('img');
  img.src = product.imagem_exibicao || product.imagem || 'img/categorias/produto.svg';
  img.alt = product.nome;
  img.loading = 'lazy';
  img.style.cssText = `max-width:90%;max-height:${maxHeight}px;object-fit:contain`;
  img.onerror = () => { img.onerror = null; img.src = 'img/categorias/produto.svg'; };
  container.appendChild(img);
}

function tsBuyButton(product) {
  const inStock = Number(product.estoque) > 0;
  const button = tsEl('button', 'add-cart', inStock ? 'Adicionar ao carrinho' : 'Esgotado');
  button.type = 'button';
  button.disabled = !inStock;
  button.addEventListener('click', async () => {
    button.disabled = true;
    await tsAddToCart(product.id);
    button.disabled = false;
  });
  return button;
}

function tsProductLink(product, child) {
  const a = tsEl('a', 'prod-link');
  a.href = 'produto.php?id=' + encodeURIComponent(product.id);
  a.append(child);
  return a;
}

function tsStockLabel(product) {
  const n = Number(product.estoque);
  const el = tsEl('small', 'stock-label ' + (n <= 0 ? 'out' : n <= 5 ? 'low' : 'ok'),
    n <= 0 ? 'Esgotado' : n <= 5 ? `Últimas ${n} unidades` : 'Em estoque');
  return el;
}

function tsMakeProductCard(product) {
  const card = tsEl('article', 'prod-card');
  card.dataset.productId = product.id;
  const thumb = tsEl('div', 'prod-thumb');
  if (product.em_oferta) thumb.appendChild(tsEl('span', 'badge badge-green', `-${product.desconto}%`));
  if (product.oferta_semana) thumb.appendChild(tsEl('span', 'badge badge-week', '⭐ Oferta da semana'));
  tsThumb(product, thumb);
  const body = tsEl('div', 'prod-body');
  const priceRow = tsEl('div', 'prod-price-row');
  priceRow.appendChild(tsEl('span', 'price', tsMoney(product.preco)));
  if (product.em_oferta) priceRow.appendChild(tsEl('span', 'price-old', tsMoney(product.preco_antigo)));
  body.append(
    tsEl('span', 'prod-brand', product.fabricante || 'TechShop'),
    tsProductLink(product, tsEl('h3', 'prod-name', product.nome)),
    tsStars(product.nota_media, product.total_avaliacoes),
    priceRow,
    tsStockLabel(product),
    tsBuyButton(product)
  );
  card.append(tsProductLink(product, thumb), body);
  return card;
}

function tsMakeOfferCard(product) {
  const card = tsEl('article', 'offer-card');
  card.dataset.productId = product.id;
  const thumb = tsEl('div', 'offer-thumb');
  thumb.append(tsEl('span', 'offer-tag', 'OFERTA'), tsEl('span', 'discount-pill', `-${product.desconto}%`));
  tsThumb(product, thumb);
  const row = tsEl('div', 'offer-price-row');
  row.append(tsEl('span', 'price-old', tsMoney(product.preco_antigo)), tsEl('span', 'offer-price', tsMoney(product.preco)));
  const body = tsEl('div', 'offer-body');
  body.append(tsEl('span', 'prod-brand', product.fabricante || 'TechShop'), tsProductLink(product, tsEl('h3', 'prod-name', product.nome)), row, tsBuyButton(product));
  card.append(tsProductLink(product, thumb), body);
  return card;
}

function tsShowMessage(grid, text) {
  grid.replaceChildren(tsEl('p', 'grid-message', text));
}

/** Lista de produtos. params: categoria, grupo, q, oferta, ordem, limite, excluir */
async function tsFetchProducts(params = {}) {
  const qs = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== null && v !== '' && v !== false) qs.set(k, v === true ? '1' : v);
  });
  return tsRequest('dados-produtos.php' + (qs.toString() ? '?' + qs : ''));
}

/** Preenche um grid com cards de produto (usado na home, catálogo e "relacionados"). */
async function tsFillGrid(grid, params, emptyText, makeCard = tsMakeProductCard) {
  if (!grid) return [];
  try {
    const data = await tsFetchProducts(params);
    const list = data.produtos || [];
    if (!list.length) tsShowMessage(grid, emptyText);
    else grid.replaceChildren(...list.map(makeCard));
    return list;
  } catch (error) {
    console.error(error);
    tsShowMessage(grid, 'Não foi possível carregar os produtos. Confira a conexão com o banco.');
    return [];
  }
}

/* ---------- Página inicial ---------- */
async function tsLoadHome() {
  const offers = document.getElementById('offersGrid');
  const featured = document.getElementById('featuredGrid');
  if (!offers && !featured) return;

  // Oferta da semana (escolhida no painel admin; se nenhuma, a de maior desconto) no destaque grande
  let top = null;
  try { top = (await tsFetchProducts({ semana: 1 })).produto; } catch (e) { console.error(e); }
  // Demais ofertas (sem repetir a da semana)
  await tsFillGrid(offers, { oferta: true, ordem: 'desconto', limite: 4, excluir: top?.id }, 'Sem outras ofertas no momento. Volte em breve!', tsMakeOfferCard);
  const hero = document.getElementById('heroOffer');
  if (hero && top) {
    hero.hidden = false;
    hero.href = 'produto.php?id=' + top.id;
    document.getElementById('heroOfferCategory').textContent = (top.categoria || 'Oferta').toUpperCase();
    document.getElementById('heroOfferName').textContent = top.nome;
    document.getElementById('heroOfferOld').textContent = tsMoney(top.preco_antigo);
    document.getElementById('heroOfferPrice').textContent = tsMoney(top.preco);
    document.getElementById('heroOfferDiscount').textContent = `-${top.desconto}%`;
    const art = document.getElementById('heroOfferArt');
    art.replaceChildren();
    tsThumb(top, art, 190);
    document.querySelector('.hero-store-grid')?.classList.remove('hero-solo');
  }

  // Destaques com filtro por grupo
  const load = grupo => tsFillGrid(featured, { grupo, limite: 8, ordem: grupo ? '' : 'avaliacao' }, 'Nenhum produto encontrado nesta categoria.');
  const chips = [...document.querySelectorAll('.filter-chip')];
  chips.forEach(chip => chip.addEventListener('click', () => {
    chips.forEach(c => { c.classList.remove('active'); c.setAttribute('aria-pressed', 'false'); });
    chip.classList.add('active');
    chip.setAttribute('aria-pressed', 'true');
    load(chip.dataset.grupo || '');
  }));
  load('');
}

document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.querySelector('.nav-toggle');
  const navLinks = document.querySelector('.nav-links');
  if (toggle && navLinks) toggle.addEventListener('click', () => {
    const open = navLinks.classList.toggle('mobile-open');
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.querySelector('.navbar')?.classList.toggle('mobile-menu-open', open);
  });
  tsLoadHome();
});
