// Minha conta: pedidos (destaque, filtros, detalhe, comprar novamente), avaliações, dados, endereço, senha e sair.
/** Texto da forma de pagamento (a coluna guarda 'Cartao' sem acento). */
const formaPagamento = v => ({ Cartao: 'Cartão de crédito', Boleto: 'Boleto' })[v] || v || '—';

const $ = id => document.getElementById(id);
const parseData = v => { const d = new Date(String(v || '').replace(' ', 'T')); return Number.isNaN(d.getTime()) ? null : d; };
const dateFmt = v => parseData(v)?.toLocaleDateString('pt-BR') ?? '—';
const dataLonga = v => parseData(v.length === 10 ? v + 'T12:00:00' : v)?.toLocaleDateString('pt-BR', { day: 'numeric', month: 'long' }) ?? '—';
const SVG = paths => `<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">${paths}</svg>`;
const ICON_TRUCK = SVG('<path d="M2.5 6h11.5v10H2.5z"/><path d="M14 9h4l3 3.5V16h-7"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>');
const ICON_PIN = SVG('<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>');

let dados = null;          // última resposta de dados-conta.php
let filtro = 'todos';

/* ---------- Situação do pedido ---------- */
const ETAPAS = ['Pedido feito', 'Pago', 'Em preparação', 'Enviado', 'Entregue'];
const ativo = p => p.pago && !['Entregue', 'Cancelado'].includes(p.status);
const cancelado = p => p.status === 'Cancelado' || (!p.pago && p.status_pagamento !== 'pendente');
/** Índice da última etapa concluída (0 = pedido feito ... 4 = entregue). */
function etapaAtual(p) {
  if (!p.pago) return 0;
  return { Recebido: 1, 'Em preparação': 2, Enviado: 3, Entregue: 4 }[p.status] ?? 1;
}
function statusClass(p) {
  if (!p.pago) return p.status_pagamento === 'pendente' ? 'warn' : 'bad';
  if (p.status === 'Cancelado') return 'bad';
  return p.status === 'Entregue' ? 'good' : 'info';
}
function tracker(p) {
  const wrap = tsEl('ol', 'tracker');
  const atual = etapaAtual(p);
  ETAPAS.forEach((nome, i) => wrap.append(tsEl('li', (i <= atual ? 'done' : '') + (i === atual ? ' current' : ''), nome)));
  return wrap;
}
function thumb(item, size = 46) {
  const t = tsEl('span', 'mini-thumb');
  t.title = item.nome;
  tsThumb(item, t, size);
  return t;
}

/* ---------- Abas ---------- */
const TABS = ['pedidos', 'avaliacoes', 'dados', 'seguranca'];
function showTab(name, updateHash = true) {
  if (!TABS.includes(name)) name = 'pedidos';
  document.querySelectorAll('.nav-item[data-tab]').forEach(b => {
    const on = b.dataset.tab === name;
    b.classList.toggle('active', on);
    b.setAttribute('aria-selected', String(on));
  });
  document.querySelectorAll('.tab-panel').forEach(p => { p.hidden = p.dataset.panel !== name; });
  if (updateHash) history.replaceState(null, '', location.pathname + location.search + '#' + name);
}

/* ---------- Pedidos ---------- */
function renderSpotlight(pedidos) {
  const box = $('spotlight');
  const p = pedidos.find(ativo);
  if (!p) { box.replaceChildren(); return; }
  const card = tsEl('article', 'spotlight');
  const left = tsEl('div');
  const kicker = tsEl('span', 'spot-kicker');
  kicker.innerHTML = ICON_TRUCK + ' PEDIDO EM ANDAMENTO';
  left.append(kicker, tsEl('h3', '', `Pedido #${p.id} · ${p.status_texto}`),
    tsEl('p', 'muted', `${p.itens} item(ns) · ${tsMoney(p.total)} · ${p.entrega}`), tracker(p));
  const right = tsEl('div', 'spot-eta');
  if (p.previsao) right.append(tsEl('span', '', 'Previsão de entrega'), tsEl('strong', '', 'até ' + dataLonga(p.previsao)));
  const ver = tsEl('button', 'action small', 'Ver detalhes');
  ver.type = 'button';
  ver.addEventListener('click', () => openOrder(p.id));
  right.append(ver);
  card.append(left, right);
  box.replaceChildren(card);
}

function renderOrders() {
  const pedidos = dados?.pedidos || [];
  const list = $('ordersList');
  const grupos = {
    todos: () => true,
    andamento: p => ativo(p) || p.status_pagamento === 'pendente',
    entregues: p => p.pago && p.status === 'Entregue',
    cancelados: cancelado,
  };
  document.querySelectorAll('#orderChips .chip').forEach(c => {
    c.querySelector('b').textContent = pedidos.filter(grupos[c.dataset.filter]).length || '';
    c.classList.toggle('active', c.dataset.filter === filtro);
  });
  if (!pedidos.length) {
    const vazio = tsEl('div', 'empty');
    const link = tsEl('a', 'action', 'Explorar a loja');
    link.href = 'produtos.php';
    vazio.append(tsEl('p', '', 'Você ainda não tem pedidos. Que tal encontrar seu próximo upgrade?'), link);
    list.replaceChildren(vazio);
    return;
  }
  const visiveis = pedidos.filter(grupos[filtro]);
  if (!visiveis.length) { list.replaceChildren(tsEl('div', 'empty', 'Nenhum pedido neste filtro.')); return; }

  list.replaceChildren(...visiveis.map(p => {
    const row = tsEl('article', 'order');
    row.tabIndex = 0;
    row.setAttribute('role', 'button');
    row.setAttribute('aria-label', `Ver detalhes do pedido ${p.id}`);

    const left = tsEl('div');
    const top = tsEl('div', 'order-top');
    top.append(tsEl('strong', '', 'Pedido #' + p.id), tsEl('span', 'pill ' + statusClass(p), p.status_texto));
    left.append(top, tsEl('small', '', `${dateFmt(p.data_hora)} · ${p.itens} item(ns) · ${formaPagamento(p.pagamento)}`
      + (p.previsao ? ` · chega até ${dataLonga(p.previsao)}` : '')));
    const thumbs = tsEl('div', 'thumbs');
    (p.produtos || []).slice(0, 4).forEach(i => thumbs.append(thumb(i, 44)));
    if ((p.produtos || []).length > 4) thumbs.append(tsEl('span', 'more', '+' + (p.produtos.length - 4)));
    left.append(thumbs);
    if (p.pago && p.status !== 'Cancelado') {
      const bar = tsEl('div', 'progress' + (p.status === 'Entregue' ? ' done' : ''));
      const fill = tsEl('span');
      fill.style.width = (etapaAtual(p) / (ETAPAS.length - 1) * 100) + '%';
      bar.append(fill);
      left.append(bar);
    }

    const right = tsEl('div', 'order-right');
    const acoes = tsEl('div', 'order-actions');
    if (p.pago && (p.produtos || []).some(i => i.disponivel)) {
      const again = tsEl('button', 'action secondary small', 'Comprar novamente');
      again.type = 'button';
      again.addEventListener('click', e => { e.stopPropagation(); comprarNovamente(p, again); });
      acoes.append(again);
    }
    right.append(tsEl('strong', '', tsMoney(p.total)), acoes);
    row.append(left, right);
    row.addEventListener('click', () => openOrder(p.id));
    row.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openOrder(p.id); } });
    return row;
  }));
}

/** Coloca de novo no carrinho os produtos do pedido que ainda estão à venda. */
async function comprarNovamente(p, botao) {
  const itens = (p.produtos || []).filter(i => i.disponivel).map(i => ({ produto_id: i.id_peca, quantidade: i.quantidade }));
  if (!itens.length) { tsToast('Os produtos deste pedido não estão disponíveis agora.', true); return; }
  if (botao) botao.disabled = true;
  try {
    await tsRequest('dados-carrinho.php', { method: 'POST', body: JSON.stringify({ itens }) });
    const faltou = p.produtos.length - itens.length;
    tsToast(faltou ? `Produtos adicionados. ${faltou} item(ns) sem estoque ficaram de fora.` : 'Produtos adicionados ao carrinho!');
    setTimeout(() => { location.href = 'techshop-carrinho.php'; }, 700);
  } catch (e) {
    tsToast(e.message, true);
    if (botao) botao.disabled = false;
  }
}

/* ---------- Avaliações ---------- */
function estrelas(n) {
  const s = tsEl('span', 'stars');
  s.setAttribute('aria-label', `Nota ${n} de 5`);
  s.innerHTML = '★'.repeat(n) + `<span class="off">${'★'.repeat(5 - n)}</span>`;
  return s;
}
function renderReviews(lista) {
  const box = $('reviewsList');
  const pendentes = lista.filter(r => r.nota === null);
  $('reviewBadge').hidden = !pendentes.length;
  $('reviewBadge').textContent = pendentes.length;
  if (!lista.length) { box.replaceChildren(tsEl('div', 'empty', 'Quando você comprar um produto, ele aparece aqui para você avaliar.')); return; }
  const item = r => {
    const li = tsEl('div', 'review-item');
    const info = tsEl('div', 'review-info');
    info.append(tsEl('strong', '', r.nome), tsEl('small', '', 'Comprado em ' + dateFmt(r.comprado_em)));
    if (r.nota !== null) { info.append(estrelas(r.nota)); if (r.comentario) info.append(tsEl('q', '', r.comentario)); }
    const link = tsEl('a', r.nota === null ? 'action small' : 'link', r.nota === null ? '★ Avaliar' : 'Ver no produto');
    link.href = `produto.php?id=${r.id_peca}#avaliacoes`;
    li.append(thumb(r, 50), info, link);
    return li;
  };
  const partes = [];
  if (pendentes.length) partes.push(tsEl('p', 'section-label', `Esperando sua avaliação (${pendentes.length})`), ...pendentes.map(item));
  const feitas = lista.filter(r => r.nota !== null);
  if (feitas.length) partes.push(tsEl('p', 'section-label', `Já avaliados (${feitas.length})`), ...feitas.map(item));
  const wrap = tsEl('div', 'review-list');
  wrap.append(...partes);
  box.replaceChildren(wrap);
}

/* ---------- Endereço ---------- */
function renderAddress(e) {
  const box = $('addressBox');
  if (!e) { box.replaceChildren(tsEl('div', 'empty', 'Você ainda não informou um endereço. Ele é pedido na hora de finalizar a compra.')); return; }
  const icon = tsEl('span', 'metric-icon blue');
  icon.innerHTML = ICON_PIN;
  const p = tsEl('p');
  p.append(tsEl('strong', '', `${e.rua}, ${e.numero}${e.complemento ? ' — ' + e.complemento : ''}`), tsEl('br'),
    `${e.bairro} · ${e.cidade}/${e.estado} · CEP ${e.cep}`, tsEl('br'),
    `Telefone ${e.telefone} · CPF ${e.cpf}`);
  box.replaceChildren(icon, p);
}

/* ---------- Carregar ---------- */
async function loadAccount() {
  try {
    const d = dados = await tsRequest('dados-conta.php');
    $('cartMetric').textContent = d.itens_carrinho;
    $('cartChip').hidden = !d.itens_carrinho;
    $('cartChip').textContent = d.itens_carrinho;
    $('ordersMetric').textContent = d.total_pedidos;
    $('activeMetric').textContent = d.em_andamento;
    $('spentMetric').textContent = tsMoney(d.total_gasto);
    const desde = parseData(d.usuario?.criado_em);
    if (desde) $('memberSince').textContent = 'Cliente desde ' + desde.toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' });
    renderSpotlight(d.pedidos);
    renderOrders();
    renderReviews(d.avaliar || []);
    renderAddress(d.endereco);
  } catch (e) {
    if (e.status === 401) { location.replace('login.php'); return; }
    $('ordersList').replaceChildren(tsEl('div', 'empty', e.message));
  }
}

/* ---------- Detalhe do pedido ---------- */
async function openOrder(id) {
  const modal = $('orderModal');
  const box = $('orderDetail');
  box.replaceChildren(tsEl('p', '', 'Carregando pedido…'));
  modal.hidden = false;
  try {
    const { pedido: p } = await tsRequest('dados-conta.php?pedido=' + encodeURIComponent(id));
    const head = tsEl('div', 'order-head');
    const title = tsEl('h2', '', 'Pedido #' + p.id);
    title.id = 'orderTitle';
    head.append(title, tsEl('span', 'pill ' + statusClass(p), p.status_texto));
    const quando = parseData(p.data_hora);
    const parts = [head, tsEl('p', 'muted', 'Feito em ' + (quando ? quando.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—') + ' · ' + formaPagamento(p.pagamento))];

    if (p.previsao) {
      const eta = tsEl('div', 'eta-box');
      eta.innerHTML = ICON_TRUCK;
      const t = tsEl('span');
      t.append('Previsão de entrega: ', tsEl('strong', '', 'até ' + dataLonga(p.previsao)), ` (${p.entrega}${p.prazo_texto ? ', ' + p.prazo_texto : ''})`);
      eta.append(t);
      parts.push(eta);
    }
    if (p.pago && p.status !== 'Cancelado') parts.push(tracker(p));
    if (p.codigo_rastreio) {
      const r = tsEl('p', 'tracking');
      const copiar = tsEl('button', 'link', 'Copiar');
      copiar.type = 'button';
      copiar.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(p.codigo_rastreio); copiar.textContent = 'Copiado!'; } catch (_) { copiar.textContent = 'Selecione e copie'; }
        setTimeout(() => { copiar.textContent = 'Copiar'; }, 2000);
      });
      const a = tsEl('a', '', 'Rastrear nos Correios →');
      a.href = 'https://rastreamento.correios.com.br/app/index.php?objetos=' + encodeURIComponent(p.codigo_rastreio);
      a.target = '_blank';
      a.rel = 'noopener';
      r.append('Código de rastreio: ', tsEl('code', '', p.codigo_rastreio), copiar, a);
      parts.push(r);
    }
    if (p.status_pagamento === 'pendente') {
      const cancelar = tsEl('button', 'action secondary danger', 'Cancelar pedido');
      cancelar.type = 'button';
      cancelar.addEventListener('click', () => cancelOrder(p.id));
      parts.push(tsEl('p', 'muted', `Aguardando a confirmação do pagamento por ${formaPagamento(p.pagamento)}. Os produtos ficam reservados até lá. Mudou de ideia? Você pode cancelar.`), cancelar);
    }

    const items = tsEl('ul', 'order-items');
    p.itens.forEach(i => {
      const li = tsEl('li');
      const name = tsEl('a', '', `${i.quantidade} × ${i.nome}`);
      name.href = 'produto.php?id=' + i.id_peca + (p.pago ? '#avaliacoes' : '');
      const info = tsEl('span', 'item-name');
      info.append(name);
      if (p.pago) info.append(tsEl('small', '', 'Avaliar produto →'));
      li.append(thumb(i, 44), info, tsEl('b', '', tsMoney(i.subtotal)));
      items.append(li);
    });
    parts.push(items);

    const totals = tsEl('div', 'order-totals');
    const line = (a, b, cls = '') => { const d = tsEl('div', cls); d.append(tsEl('span', '', a), tsEl('b', '', b)); return d; };
    totals.append(line('Subtotal', tsMoney(p.subtotal)));
    if (Number(p.desconto) > 0) totals.append(line(`Desconto (${p.cupom || 'cupom'})`, '− ' + tsMoney(p.desconto)));
    totals.append(line(`Frete (${p.entrega})`, tsMoney(p.frete)), line('Total', tsMoney(p.total), 'total'));
    parts.push(totals);

    const addr = tsEl('p', 'address');
    addr.append(tsEl('strong', '', 'Entrega: '), `${p.rua}, ${p.numero}${p.complemento ? ' — ' + p.complemento : ''} · ${p.bairro} · ${p.cidade}/${p.estado} · CEP ${p.cep}`);
    parts.push(addr);

    // Ações: comprar novamente e pedir ajuda sobre este pedido
    const acoes = tsEl('div', 'detail-actions');
    const resumo = dados?.pedidos?.find(x => Number(x.id) === Number(p.id));
    if (p.pago && resumo?.produtos?.some(i => i.disponivel)) {
      const again = tsEl('button', 'action', 'Comprar novamente');
      again.type = 'button';
      again.addEventListener('click', () => comprarNovamente(resumo, again));
      acoes.append(again);
    }
    const ajuda = tsEl('a', 'action secondary', 'Preciso de ajuda com este pedido');
    ajuda.href = `mailto:contato@techshop.com.br?subject=${encodeURIComponent('Ajuda com o pedido #' + p.id)}`;
    acoes.append(ajuda);
    parts.push(acoes);

    box.replaceChildren(...parts);
    modal.querySelector('.modal-close').focus();
  } catch (e) {
    box.replaceChildren(tsEl('p', '', e.message));
  }
}

async function cancelOrder(id) {
  if (!await tsConfirmar({
    titulo: `Cancelar o pedido #${id}?`,
    texto: 'O pedido será cancelado e não poderá ser retomado. Se quiser os produtos depois, é só comprar de novo.',
    confirmar: 'Cancelar pedido', cancelar: 'Manter pedido', tipo: 'perigo', icone: 'alerta'
  })) return;
  try {
    const out = await tsRequest('dados-conta.php', { method: 'PATCH', body: JSON.stringify({ acao: 'cancelar_pedido', id }) });
    tsToast(out.message);
    closeModal();
    loadAccount();
  } catch (e) { tsToast(e.message, true); }
}

function closeModal() {
  $('orderModal').hidden = true;
  const url = new URL(location.href);
  if (url.searchParams.has('pedido')) { url.searchParams.delete('pedido'); history.replaceState(null, '', url); }
}

async function submitForm(form, payload, okMessage) {
  const button = form.querySelector('button[type=submit]');
  button.disabled = true;
  try {
    const out = await tsRequest('dados-conta.php', { method: 'PATCH', body: JSON.stringify(payload) });
    tsToast(okMessage || out.message);
    return true;
  } catch (e) {
    tsToast(e.message, true);
    return false;
  } finally {
    button.disabled = false;
  }
}

/* ---------- Força da senha (mesmas regras do cadastro) ---------- */
const regras = { len: s => s.length >= 8, letter: s => /[A-Za-z]/.test(s), number: s => /\d/.test(s) };
function forca(s) {
  if (!s) return 0;
  let n = Object.values(regras).filter(r => r(s)).length;
  if (n === 3 && (s.length >= 12 || /[^A-Za-z0-9]/.test(s)) && /[a-z]/.test(s) && /[A-Z]/.test(s)) n = 4;
  return Math.max(1, n);
}

document.addEventListener('DOMContentLoaded', () => {
  loadAccount();
  showTab(location.hash.slice(1), false);
  const pedido = new URLSearchParams(location.search).get('pedido');
  if (pedido) openOrder(pedido);

  document.querySelectorAll('.nav-item[data-tab]').forEach(b => b.addEventListener('click', () => showTab(b.dataset.tab)));
  window.addEventListener('hashchange', () => showTab(location.hash.slice(1), false));
  $('orderChips').addEventListener('click', e => { const c = e.target.closest('.chip'); if (c) { filtro = c.dataset.filter; renderOrders(); } });

  $('orderModal').addEventListener('click', e => { if (e.target === $('orderModal') || e.target.closest('[data-close]')) closeModal(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !$('orderModal').hidden) closeModal(); });

  $('profileForm').addEventListener('submit', async e => {
    e.preventDefault();
    const nome = $('profileName').value.trim();
    if (nome.split(/\s+/).length < 2) { tsToast('Informe nome e sobrenome.', true); return; }
    if (await submitForm(e.currentTarget, { acao: 'perfil', nome })) $('customerName').textContent = nome.split(' ')[0];
  });

  // Mostrar/ocultar senha
  document.querySelectorAll('.toggle-pass').forEach(btn => btn.addEventListener('click', () => {
    const input = btn.parentElement.querySelector('input');
    const mostrar = input.type === 'password';
    input.type = mostrar ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(mostrar));
    btn.setAttribute('aria-label', mostrar ? 'Ocultar senha' : 'Mostrar senha');
  }));
  $('newPass').addEventListener('input', () => {
    const s = $('newPass').value;
    document.querySelectorAll('.pass-rules li').forEach(li => li.classList.toggle('ok', regras[li.dataset.rule](s)));
    document.querySelector('.strength').dataset.level = forca(s);
  });

  $('passwordForm').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.currentTarget;
    const f = Object.fromEntries(new FormData(form).entries());
    if (!Object.values(regras).every(r => r(f.nova_senha))) { tsToast('A nova senha precisa ter 8+ caracteres, com letras e números.', true); return; }
    if (f.nova_senha !== f.confirmar) { tsToast('As novas senhas não coincidem.', true); return; }
    if (await submitForm(form, { acao: 'senha', senha_atual: f.senha_atual, nova_senha: f.nova_senha })) {
      form.reset();
      document.querySelector('.strength').dataset.level = 0;
      document.querySelectorAll('.pass-rules li').forEach(li => li.classList.remove('ok'));
    }
  });

  $('logoutBtn').addEventListener('click', async () => {
    $('logoutBtn').disabled = true;
    try {
      await tsRequest('auth-logout.php', { method: 'POST' });
      location.replace('login.php');
    } catch (e) {
      $('logoutBtn').disabled = false;
      tsToast('Não foi possível sair da conta.', true);
    }
  });
});
window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
