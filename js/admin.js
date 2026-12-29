// Painel administrativo. O PHP (admin.php) já garante que só administradores chegam aqui.

/** Texto da forma de pagamento (a coluna guarda 'Cartao' sem acento). */
const formaPagamento = v => ({ Cartao: 'Cartão de crédito', Boleto: 'Boleto' })[v] || v || '';

window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });

document.addEventListener('DOMContentLoaded', () => {
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

  /** fetch com JSON + token CSRF. */
  async function api(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = { ...(options.headers || {}) };
    if (options.body && !(options.body instanceof FormData)) headers['Content-Type'] = 'application/json';
    if (method !== 'GET') headers['X-CSRF-Token'] = csrf;
    const response = await fetch(path, { credentials: 'same-origin', cache: 'no-store', ...options, method, headers });
    let data;
    try { data = await response.json(); } catch { throw new Error('Resposta inválida do servidor. Confira se o PHP está sendo executado pelo localhost.'); }
    if (response.status === 401) { window.location.replace('login.php'); throw new Error('Sessão encerrada.'); }
    if (!response.ok || data.ok === false) { const e = new Error(data.message || 'Não foi possível concluir a operação.'); e.data = data; throw e; }
    return data;
  }
  const post = (path, body, method = 'POST') => api(path, { method, body: JSON.stringify(body) });

  const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
  const money = value => Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const date = value => { if (!value) return '—'; const d = new Date(String(value).replace(' ', 'T')); return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString('pt-BR'); };
  const $ = id => document.getElementById(id);

  let toastTimer;
  function showToast(message, isError = false) {
    const toast = $('toast');
    toast.textContent = message;
    toast.classList.toggle('error', isError);
    toast.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('show'), 4000);
  }
  const setLoading = (tbody, cols, message = 'Carregando...') => { tbody.innerHTML = `<tr><td colspan="${cols}">${escapeHtml(message)}</td></tr>`; };

  /* Etiqueta colorida de status (sempre com texto, nunca só cor) */
  function pill(o) {
    const cls = !o.pago ? (o.status_pagamento === 'pendente' ? 'pending' : 'cancel') : o.status === 'Entregue' ? 'paid' : o.status === 'Cancelado' ? 'cancel' : o.status === 'Enviado' ? 'shipping' : 'low';
    return `<span class="status ${cls}">${escapeHtml(o.status_texto)}</span>`;
  }

  /* ---------- Sair ---------- */
  $('adminLogout')?.addEventListener('click', async () => {
    const nome = document.querySelector('.admin-user-info strong')?.textContent.trim() || 'administrador';
    try {
      await tsConfirmar({
        titulo: 'Sair do painel?',
        texto: `A sessão de ${nome} será encerrada neste navegador. Para voltar, é só entrar de novo com seu e-mail e senha.`,
        confirmar: 'Sair', cancelar: 'Continuar no painel', tipo: 'perigo', icone: 'sair', iconeNoBotao: true,
        carregando: 'Saindo…',
        acao: async () => { await post('auth-logout.php', {}); window.location.replace('login.php'); }
      });
    } catch (error) { showToast(error.message, true); }
  });

  /* ---------- Navegação entre seções ---------- */
  const sections = document.querySelectorAll('.admin-section');
  const links = document.querySelectorAll('.side-link');
  const titles = { atendimento: 'Atendimento', dashboard: 'Dashboard', produtos: 'Produtos', ofertas: 'Ofertas', clientes: 'Clientes', fornecedores: 'Fornecedores', pedidos: 'Pedidos', cupons: 'Cupons', relatorios: 'Relatórios' };
  const loaders = {};
  const filterSetters = {};   // seção -> função que marca o filtro (chips)
  function go(name, filter) {
    if (!titles[name]) name = 'dashboard';
    if (filter) filterSetters[name]?.(filter, false);
    sections.forEach(s => s.classList.toggle('active', s.id === `section-${name}`));
    links.forEach(l => { l.classList.toggle('active', l.dataset.section === name); l.setAttribute('aria-current', l.dataset.section === name ? 'page' : 'false'); });
    $('pageTitle').textContent = titles[name];
    $('sidebar').classList.remove('open');
    $('adminOverlay').classList.remove('show');
    loaders[name]?.();
    if (location.hash !== '#' + name) history.replaceState(null, '', '#' + name);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  links.forEach(link => link.addEventListener('click', () => go(link.dataset.section)));
  document.querySelectorAll('[data-go-section]').forEach(b => b.addEventListener('click', () => go(b.dataset.goSection, b.dataset.filter)));
  $('topAlerts')?.addEventListener('click', () => go('pedidos', 'a-enviar'));

  /** Grupo de "chips" de filtro. onChange(valor) é chamado quando o usuário troca. */
  function chipGroup(id, onChange) {
    const box = $(id);
    let value = 'all';
    const set = (v, fire = true) => {
      value = v;
      box.querySelectorAll('.chip').forEach(c => { const on = c.dataset.filter === v; c.classList.toggle('active', on); c.setAttribute('aria-pressed', String(on)); });
      if (fire) onChange(v);
    };
    box.addEventListener('click', e => { const c = e.target.closest('.chip'); if (c) set(c.dataset.filter); });
    const counts = map => box.querySelectorAll('.chip').forEach(c => { c.querySelector('b').textContent = map[c.dataset.filter] ?? ''; });
    return { get: () => value, set, counts };
  }

  // Data no topo
  const hojeEl = $('todayDate')?.querySelector('span');
  if (hojeEl) { const t = new Date().toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' }); hojeEl.textContent = t.charAt(0).toUpperCase() + t.slice(1); }

  const LIMITE_BAIXO = Number(document.body.dataset.estoqueBaixo || 5);
  const iniciais = nome => String(nome || '?').trim().split(/\s+/).slice(0, 2).map(x => x[0] || '').join('').toUpperCase();
  const corAvatar = texto => { let h = 0; for (const ch of String(texto)) h = (h * 31 + ch.charCodeAt(0)) % 360; return `hsl(${h} 55% 48%)`; };
  const emptyRow = (cols, msg) => `<tr><td colspan="${cols}"><div class="empty-state"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M3.5 8 12 4l8.5 4v8L12 20l-8.5-4z"/><path d="M8.5 12h7"/></svg>${escapeHtml(msg)}</div></td></tr>`;
  $('mobileMenu')?.addEventListener('click', () => { $('sidebar').classList.add('open'); $('adminOverlay').classList.add('show'); });
  $('adminOverlay')?.addEventListener('click', () => { $('sidebar').classList.remove('open'); $('adminOverlay').classList.remove('show'); });

  /* ---------- Modais ---------- */
  const openModal = id => { const m = $(id); m?.classList.add('open'); m?.querySelector('input:not([type=hidden]),select,button.modal-close')?.focus(); };
  const closeModal = modal => modal?.classList.remove('open');
  document.querySelectorAll('[data-open-modal]').forEach(b => b.addEventListener('click', () => openModal(b.dataset.openModal)));
  document.querySelectorAll('[data-close-modal]').forEach(b => b.addEventListener('click', () => closeModal(b.closest('.modal'))));
  document.querySelectorAll('.modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) closeModal(m); }));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('.modal.open').forEach(closeModal); });

  /* Filtro de texto simples para tabelas */
  function applyTextFilter(inputId, tableId) {
    const q = ($(inputId)?.value || '').toLowerCase().trim();
    document.querySelectorAll(`#${tableId} tbody tr`).forEach(row => { row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none'; });
  }

  /* ================= DASHBOARD ================= */
  async function loadDashboard() {
    try {
      const data = await api('dados-admin.php?action=dashboard');
      const d = data.dashboard;
      $('statRevenue').textContent = money(d.faturamento_mes);
      // Comparação com o mesmo período do mês passado
      const trend = $('statRevenueTrend');
      const antes = Number(d.faturamento_mes_anterior), agora = Number(d.faturamento_mes);
      if (antes > 0) {
        const pct = Math.round((agora - antes) / antes * 100);
        trend.className = 'trend ' + (pct > 0 ? 'up' : pct < 0 ? 'down' : 'flat');
        trend.textContent = (pct > 0 ? '▲ ' : pct < 0 ? '▼ ' : '') + Math.abs(pct) + '%';
        $('statRevenueSub').textContent = `vs. ${money(antes)} no mesmo período do mês passado`;
      } else {
        trend.textContent = ''; trend.className = 'trend';
        $('statRevenueSub').textContent = `${d.pedidos_mes} pedido(s) pago(s) neste mês`;
      }
      $('statOrders').textContent = d.pedidos;
      $('statOrdersSub').textContent = `${d.pedidos_a_enviar} a enviar · ${d.pedidos_pendentes} aguardando pagamento`;
      $('statClients').textContent = d.clientes;
      $('statClientsSub').textContent = d.clientes_mes ? `+${d.clientes_mes} novo(s) neste mês` : 'Nenhum cadastro novo neste mês';
      $('statLowStock').textContent = d.estoque_baixo;
      $('statLowStockSub').textContent = d.sem_estoque ? `${d.sem_estoque} sem estoque · até ${d.estoque_baixo_limite} un.` : `Até ${d.estoque_baixo_limite} unidades`;
      $('statLowStockSub').classList.toggle('warning', d.sem_estoque > 0);

      // Pendências, contadores do menu e sino
      const todo = { todoShip: d.pedidos_a_enviar, todoPending: d.pedidos_pendentes, todoOut: d.sem_estoque, todoLow: d.estoque_baixo };
      Object.entries(todo).forEach(([id, n]) => { const el = $(id); el.querySelector('.todo-count').textContent = n ? n : '✓'; el.classList.toggle('done', !n); });
      const aviso = (el, n, warn = false) => { if (!el) return; el.hidden = !n; el.textContent = n; el.classList.toggle('warn', warn); };
      aviso($('badgePedidos'), d.pedidos_a_enviar + d.pedidos_pendentes);
      aviso($('badgeProdutos'), d.estoque_baixo, true);
      aviso($('alertCount'), d.pedidos_a_enviar);

      if (data.vendas_mensais) columnChart($('dashChart'), data.vendas_mensais);

      const recent = data.recentes || [];
      $('recentOrdersBody').innerHTML = recent.length
        ? recent.map(o => `<tr class="clickable" data-order="${Number(o.id)}"><td><strong>#TS-${Number(o.id)}</strong></td><td><div class="person-cell"><span class="mini-avatar" style="background:${corAvatar(o.email || o.nome)}">${escapeHtml(iniciais(o.nome))}</span>${escapeHtml(o.nome || '—')}</div></td><td>${date(o.data_hora)}</td><td><strong>${money(o.total)}</strong></td><td>${pill({ ...o, pago: ['aprovado', 'legado'].includes(o.status_pagamento) })}</td></tr>`).join('')
        : emptyRow(5, 'Ainda não há pedidos registrados.');
      const low = data.estoque_baixo_itens || [];
      $('lowStockList').innerHTML = low.length
        ? low.map(p => `<div class="stock-item"><span class="product-mini">${escapeHtml((p.categoria || 'PC').slice(0, 3).toUpperCase())}</span><div><strong>${escapeHtml(p.nome)}</strong><small>${escapeHtml(p.categoria)} · <b class="${Number(p.estoque) === 0 ? 'zero' : ''}">${Number(p.estoque) === 0 ? 'sem estoque' : Number(p.estoque) + ' un.'}</b></small></div><button type="button" class="restock" data-restock="${Number(p.id)}" data-nome="${escapeHtml(p.nome)}">+ Repor</button></div>`).join('')
        : '<div class="empty-state"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12.2 2.8 2.8L16 9.5"/></svg>Nenhum produto com estoque baixo.</div>';
    } catch (e) { showToast(e.message, true); }
  }
  loaders.dashboard = loadDashboard;
  $('recentOrdersBody').addEventListener('click', e => { const tr = e.target.closest('[data-order]'); if (tr) openOrder(tr.dataset.order); });

  /** Ajusta o estoque no servidor. body = { delta } ou { estoque }. */
  async function saveStock(id, body) {
    const out = await post('dados-admin.php?action=stock', { id: Number(id), ...body });
    const p = productsCache.find(x => Number(x.id) === Number(id));
    if (p) p.estoque = out.estoque;
    return out;
  }
  $('lowStockList').addEventListener('click', async e => {
    const b = e.target.closest('[data-restock]');
    if (!b) return;
    const qtd = prompt(`Quantas unidades de "${b.dataset.nome}" chegaram?`, '10');
    if (qtd === null) return;
    const n = parseInt(qtd, 10);
    if (!(n > 0)) { showToast('Informe um número de unidades maior que zero.', true); return; }
    try { const out = await saveStock(b.dataset.restock, { delta: n }); showToast(out.message); loadDashboard(); }
    catch (err) { showToast(err.message, true); }
  });

  /* ================= PRODUTOS ================= */
  const productBody = document.querySelector('#productsTable tbody');
  let productsCache = [];
  async function loadProducts() {
    setLoading(productBody, 6);
    try { productsCache = (await api('dados-produtos.php?todos=1')).produtos || []; renderProducts(); }
    catch (e) { setLoading(productBody, 6, e.message); }
  }
  loaders.produtos = loadProducts;
  const stockState = p => !p.ativo ? 'archived' : Number(p.estoque) === 0 ? 'out' : Number(p.estoque) <= LIMITE_BAIXO ? 'low' : 'ok';
  const stockChips = chipGroup('stockChips', () => renderProducts());
  filterSetters.produtos = stockChips.set;
  function renderProducts() {
    const query = ($('productSearch')?.value || '').toLowerCase().trim();
    const filter = stockChips.get();
    const busca = productsCache.filter(p => `${p.nome} ${p.categoria} ${p.fabricante || ''}`.toLowerCase().includes(query));
    const conta = { all: 0, ok: 0, low: 0, out: 0, archived: 0 };
    busca.forEach(p => { const s = stockState(p); conta[s]++; if (s !== 'archived') conta.all++; });
    stockChips.counts(conta);
    const list = busca.filter(p => filter === 'all' ? stockState(p) !== 'archived' : stockState(p) === filter);
    if (!list.length) { productBody.innerHTML = emptyRow(6, 'Nenhum produto encontrado.'); return; }
    const label = { ok: ['paid', 'Disponível'], low: ['low', 'Estoque baixo'], out: ['cancel', 'Sem estoque'], archived: ['pending', 'Arquivado'] };
    productBody.innerHTML = list.map(p => {
      const st = stockState(p);
      const [cls, txt] = label[st];
      const estoque = p.ativo
        ? `<div class="stock-stepper ${st}" data-stock="${Number(p.id)}"><button type="button" data-delta="-1" aria-label="Diminuir estoque de ${escapeHtml(p.nome)}">−</button><input type="number" min="0" step="1" value="${Number(p.estoque)}" aria-label="Estoque de ${escapeHtml(p.nome)}"><button type="button" data-delta="1" aria-label="Aumentar estoque de ${escapeHtml(p.nome)}">+</button></div>`
        : Number(p.estoque);
      return `<tr>
        <td><div class="product-cell"><img src="${escapeHtml(p.imagem_exibicao)}" alt="" loading="lazy"><div><strong>${escapeHtml(p.nome)}</strong><small class="table-sub">${escapeHtml(p.fabricante || '—')}${p.em_oferta ? ' · <b class="offer-tag-mini">oferta -' + Number(p.desconto) + '%</b>' : ''}</small></div></div></td>
        <td>${escapeHtml(p.categoria)}</td><td><strong>${money(p.preco)}</strong>${p.em_oferta ? `<small class="table-sub"><del>${money(p.preco_antigo)}</del></small>` : ''}</td><td>${estoque}</td>
        <td><span class="status ${cls}">${txt}</span></td>
        <td class="actions-cell"><a class="action" href="produto.php?id=${Number(p.id)}" target="_blank" rel="noopener">Ver</a><button type="button" class="action edit" data-id="${Number(p.id)}">Editar</button>${p.ativo ? `<button type="button" class="action delete" data-id="${Number(p.id)}">Excluir</button>` : ''}</td></tr>`;
    }).join('');
  }
  $('productSearch')?.addEventListener('input', renderProducts);

  // Estoque rápido: botões − / + e digitação direta (salva ao sair do campo ou apertar Enter)
  async function stockChange(box, body) {
    box.classList.add('saving');
    try {
      const out = await saveStock(box.dataset.stock, body);
      box.querySelector('input').value = out.estoque;
      const p = productsCache.find(x => Number(x.id) === Number(box.dataset.stock));
      const st = p ? stockState(p) : 'ok';
      box.className = 'stock-stepper ' + st;
      const pillEl = box.closest('tr')?.querySelector('.status');
      const label = { ok: ['paid', 'Disponível'], low: ['low', 'Estoque baixo'], out: ['cancel', 'Sem estoque'] }[st];
      if (pillEl && label) { pillEl.className = 'status ' + label[0]; pillEl.textContent = label[1]; }
      showToast(out.message);
      loadDashboard();
    } catch (e) { showToast(e.message, true); }
    finally { box.classList.remove('saving'); }
  }
  productBody.addEventListener('click', e => {
    const b = e.target.closest('.stock-stepper [data-delta]');
    if (b) stockChange(b.closest('.stock-stepper'), { delta: Number(b.dataset.delta) });
  });
  productBody.addEventListener('change', e => {
    const input = e.target.closest('.stock-stepper input');
    if (!input) return;
    const n = Number(input.value);
    if (!Number.isInteger(n) || n < 0) { showToast('O estoque deve ser um número inteiro (0 ou mais).', true); return; }
    stockChange(input.closest('.stock-stepper'), { estoque: n });
  });
  productBody.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.closest('.stock-stepper input')) e.target.blur(); });

  /* ---------- Enviar várias fotos: cada arquivo vai para o produto certo pelo nome ---------- */
  const normaliza = t => String(t || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
  /** Descobre o produto pelo nome do arquivo: "19.jpg" (número do produto) ou "rtx-4060.jpg" (parte do nome). */
  function produtoDoArquivo(nomeArquivo) {
    const base = nomeArquivo.replace(/\.[^.]+$/, '');
    const num = base.match(/^(\d+)(?:\D|$)/);
    if (num) { const p = productsCache.find(x => Number(x.id) === Number(num[1])); if (p) return p; }
    const partes = normaliza(base).split(' ').filter(t => t.length > 1 || /\d/.test(t));
    let melhor = null, nota = 0, empate = false;
    productsCache.filter(p => p.ativo).forEach(p => {
      const nome = ' ' + normaliza(`${p.nome} ${p.fabricante || ''}`) + ' ';
      // números (4060, 16gb, 650w) valem mais que palavras comuns
      const n = partes.reduce((s, t) => s + (nome.includes(' ' + t + ' ') ? (/\d/.test(t) ? 3 : 1) : 0), 0);
      if (n > nota) { melhor = p; nota = n; empate = false; } else if (n === nota && n > 0) empate = true;
    });
    return nota >= 2 && !empate ? melhor : null;
  }
  let bulkItens = [];   // [{ file, url, produtoId, status }]
  const LIMITE_FOTO = 2 * 1024 * 1024;
  /** Foto grande (celular, site do fabricante): reduz para no máximo 1600 px e JPG, que cabe no limite de 2 MB. */
  async function reduzirFoto(file) {
    const img = await createImageBitmap(file);
    const escala = Math.min(1, 1600 / Math.max(img.width, img.height));
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(img.width * escala), height: Math.round(img.height * escala) });
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    for (const q of [0.88, 0.75, 0.6]) {
      const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', q));
      if (blob && blob.size <= LIMITE_FOTO) return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
    }
    throw new Error('Não foi possível reduzir esta foto.');
  }
  function renderBulk() {
    const opcoes = '<option value="">Escolha o produto…</option>' + productsCache.filter(p => p.ativo)
      .map(p => `<option value="${Number(p.id)}">#${Number(p.id)} · ${escapeHtml(p.nome)}</option>`).join('');
    $('bulkList').innerHTML = bulkItens.map((it, i) => `<div class="bulk-row" data-i="${i}">
        <img src="${it.url}" alt="">
        <div class="bulk-file"><strong>${escapeHtml(it.file.name)}</strong><small>${(it.file.size / 1024).toFixed(0)} KB</small></div>
        <select aria-label="Produto da foto ${escapeHtml(it.file.name)}" class="${it.produtoId ? '' : 'unmatched'}">${opcoes}</select>
        <span class="bulk-status ${it.classe || ''}">${escapeHtml(it.status || '')}</span>
        <button type="button" class="bulk-remove" aria-label="Tirar ${escapeHtml(it.file.name)} da lista">×</button></div>`).join('');
    $('bulkList').querySelectorAll('.bulk-row').forEach(row => { row.querySelector('select').value = bulkItens[row.dataset.i].produtoId || ''; });
    $('bulkSave').disabled = !bulkItens.some(it => it.produtoId && it.classe !== 'ok');
  }
  function addBulkFiles(files) {
    [...files].forEach(file => {
      if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) return;
      const p = produtoDoArquivo(file.name);
      const grande = file.size > LIMITE_FOTO;   // será reduzida automaticamente ao salvar
      bulkItens.push({ file, url: URL.createObjectURL(file), produtoId: p ? String(p.id) : '', grande,
        status: (p ? 'Encontrado' : 'Escolha o produto') + (grande ? ' · será reduzida' : ''), classe: p ? '' : 'warn' });
    });
    renderBulk();
  }
  $('openBulkPhotos').addEventListener('click', async () => {
    if (!productsCache.length) await loadProducts();
    bulkItens.forEach(it => URL.revokeObjectURL(it.url));
    bulkItens = [];
    renderBulk();
    openModal('bulkPhotoModal');
  });
  $('bulkFiles').addEventListener('change', e => { addBulkFiles(e.target.files); e.target.value = ''; });
  const drop = $('bulkDrop');
  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
  drop.addEventListener('drop', e => addBulkFiles(e.dataTransfer.files));
  $('bulkList').addEventListener('change', e => {
    const row = e.target.closest('.bulk-row');
    if (!row || e.target.tagName !== 'SELECT') return;
    const it = bulkItens[row.dataset.i];
    it.produtoId = e.target.value;
    if (it.classe !== 'ok') { it.status = (it.produtoId ? 'Pronto' : 'Escolha o produto') + (it.grande ? ' · será reduzida' : ''); it.classe = it.produtoId ? '' : 'warn'; }
    renderBulk();
  });
  $('bulkList').addEventListener('click', e => {
    const b = e.target.closest('.bulk-remove');
    if (!b) return;
    const i = Number(b.closest('.bulk-row').dataset.i);
    URL.revokeObjectURL(bulkItens[i].url);
    bulkItens.splice(i, 1);
    renderBulk();
  });
  $('bulkSave').addEventListener('click', async () => {
    const fila = bulkItens.filter(it => it.produtoId && it.classe !== 'ok');
    $('bulkSave').disabled = true;
    let ok = 0;
    for (const it of fila) {
      it.status = 'Enviando…'; it.classe = ''; renderBulk(); $('bulkSave').disabled = true;
      try {
        const fd = new FormData();
        fd.append('imagem', it.grande ? await reduzirFoto(it.file) : it.file);
        const up = await api('dados-upload.php', { method: 'POST', body: fd });
        await post('dados-admin.php?action=product-image', { id: Number(it.produtoId), imagem: up.caminho });
        it.status = '✓ Salva'; it.classe = 'ok'; ok++;
      } catch (err) { it.status = err.message; it.classe = 'err'; }
    }
    renderBulk();
    await loadProducts();
    showToast(ok === fila.length ? `${ok} foto(s) salva(s)!` : `${ok} de ${fila.length} foto(s) salvas. Veja os erros na lista.`, ok !== fila.length);
  });

  const productForm = $('productForm');
  function setPreview(src) {
    const box = $('imagePreview');
    box.replaceChildren();
    if (src) { const img = document.createElement('img'); img.src = src; img.alt = 'Prévia da imagem'; img.onerror = () => { box.innerHTML = '<span>Imagem não encontrada</span>'; }; box.append(img); }
    else box.innerHTML = '<span>Sem foto</span>';
  }
  function resetProductForm() {
    productForm.reset();
    productForm.elements.id.value = '';
    productForm.elements.active.checked = true;
    setPreview('');
    $('productModalTitle').textContent = 'Adicionar produto';
    $('productSubmit').textContent = 'Cadastrar produto';
  }
  document.querySelectorAll('[data-open-modal="productModal"]').forEach(b => b.addEventListener('click', resetProductForm));
  productForm.elements.image.addEventListener('change', () => setPreview(productForm.elements.image.value.trim()));

  $('imageFile').addEventListener('change', async e => {
    const file = e.target.files[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) { showToast('Imagem grande demais (máximo 2 MB).', true); return; }
    const fd = new FormData();
    fd.append('imagem', file);
    try {
      const out = await api('dados-upload.php', { method: 'POST', body: fd });
      productForm.elements.image.value = out.caminho;
      setPreview(out.caminho);
      showToast('Imagem enviada. Clique em salvar para gravar no produto.');
    } catch (err) { showToast(err.message, true); }
    e.target.value = '';
  });

  productForm.addEventListener('submit', async event => {
    event.preventDefault();
    const f = productForm.elements;
    const product = {
      nome: f.name.value.trim(), categoria: f.category.value, fabricante: f.manufacturer.value.trim(),
      preco: Number(f.price.value), estoque: Number(f.stock.value), descricao: f.description.value.trim(),
      imagem: f.image.value.trim(), preco_antigo: f.old_price.value ? Number(f.old_price.value) : null,
      specs: f.specs.value.trim(), ativo: f.active.checked
    };
    if (!product.nome || !(product.preco > 0) || !Number.isInteger(product.estoque) || product.estoque < 0) { showToast('Confira nome, preço e estoque.', true); return; }
    if (product.preco_antigo && product.preco_antigo <= product.preco) showToast('Aviso: o preço antigo é menor que o preço, então o produto não aparecerá em Ofertas.');
    const id = f.id.value;
    $('productSubmit').disabled = true;
    try {
      const out = await post('dados-produtos.php', id ? { ...product, id: Number(id) } : product, id ? 'PUT' : 'POST');
      closeModal($('productModal'));
      resetProductForm();
      await loadProducts();
      showToast(out.message);
    } catch (e) { showToast(e.message, true); }
    finally { $('productSubmit').disabled = false; }
  });

  productBody.addEventListener('click', async event => {
    const button = event.target.closest('button[data-id]');
    if (!button) return;
    const product = productsCache.find(p => Number(p.id) === Number(button.dataset.id));
    if (!product) return;
    if (button.classList.contains('edit')) {
      const f = productForm.elements;
      f.id.value = product.id; f.name.value = product.nome || ''; f.category.value = product.categoria;
      if (f.category.value !== product.categoria) f.category.selectedIndex = 0;
      f.stock.value = product.estoque ?? 0; f.price.value = Number(product.preco || 0).toFixed(2);
      f.manufacturer.value = product.fabricante || ''; f.description.value = product.descricao || '';
      f.image.value = product.imagem || ''; f.old_price.value = product.preco_antigo ? Number(product.preco_antigo).toFixed(2) : '';
      f.specs.value = product.specs || ''; f.active.checked = !!product.ativo;
      setPreview(product.imagem || '');
      $('productModalTitle').textContent = 'Editar produto';
      $('productSubmit').textContent = 'Salvar alterações';
      openModal('productModal');
    } else if (button.classList.contains('delete') && await tsConfirmar({
      titulo: 'Excluir produto?',
      texto: `"${product.nome}" será excluído. Se ele já foi vendido, será arquivado: sai da loja, mas continua no histórico de pedidos.`,
      confirmar: 'Excluir', cancelar: 'Voltar', tipo: 'perigo', icone: 'lixeira'
    })) {
      try { const out = await api(`dados-produtos.php?id=${Number(product.id)}`, { method: 'DELETE' }); await loadProducts(); showToast(out.message); }
      catch (e) { showToast(e.message, true); }
    }
  });

  /* ================= CLIENTES ================= */
  const clientsBody = document.querySelector('#clientsTable tbody');
  async function loadClients() {
    setLoading(clientsBody, 6);
    try {
      const clients = (await api('dados-admin.php?action=clients')).clientes || [];
      clientsBody.innerHTML = clients.length
        ? clients.map(c => `<tr class="clickable" data-client="${Number(c.id)}">
            <td><div class="person-cell"><span class="mini-avatar" style="background:${corAvatar(c.email || c.nome)}">${escapeHtml(iniciais(c.nome))}</span><div><strong>${escapeHtml(c.nome || '—')}</strong><small class="table-sub">${escapeHtml(c.email || '—')}</small></div></div></td>
            <td>${date(c.criado_em)}</td><td>${Number(c.pedidos || 0)}</td><td><strong>${money(c.total_gasto)}</strong></td><td>${date(c.ultimo_pedido)}</td>
            <td class="actions-cell"><button type="button" class="action">Ver ficha →</button></td></tr>`).join('')
        : emptyRow(6, 'Nenhum cliente cadastrado.');
      applyTextFilter('clientSearch', 'clientsTable');
    } catch (e) { setLoading(clientsBody, 6, e.message); }
  }
  loaders.clientes = loadClients;
  clientsBody.addEventListener('click', e => { const tr = e.target.closest('[data-client]'); if (tr) openClient(tr.dataset.client); });

  /** Ficha do cliente: números, produtos mais comprados e todos os pedidos. */
  async function openClient(id) {
    const box = $('clientDetail');
    box.innerHTML = '<p>Carregando…</p>';
    openModal('clientDetailModal');
    try {
      const { cliente: c, pedidos } = await api('dados-admin.php?action=client&id=' + encodeURIComponent(id));
      box.innerHTML = `
        <div class="client-head"><span class="mini-avatar" style="background:${corAvatar(c.email)}">${escapeHtml(iniciais(c.nome))}</span>
          <div><h2>${escapeHtml(c.nome)}</h2><p><a href="mailto:${escapeHtml(c.email)}" class="text-btn">${escapeHtml(c.email)}</a>${c.telefone ? ' · ' + escapeHtml(c.telefone) : ''}${c.local ? ' · ' + escapeHtml(c.local) : ''}</p></div></div>
        <div class="client-stats">
          <div><span>Cliente desde</span><strong>${date(c.criado_em)}</strong></div>
          <div><span>Pedidos pagos</span><strong>${Number(c.pedidos_pagos)}</strong></div>
          <div><span>Total gasto</span><strong>${money(c.total_gasto)}</strong></div>
          <div><span>Ticket médio</span><strong>${money(c.ticket_medio)}</strong></div>
        </div>
        ${c.favoritos.length ? `<p class="client-section-title">Produtos que mais compra</p><div class="fav-list">${c.favoritos.map(f => `<span>${escapeHtml(f.nome)} · ${Number(f.unidades)} un.</span>`).join('')}</div>` : ''}
        <p class="client-section-title">Pedidos (${pedidos.length})</p>
        ${pedidos.length ? `<table class="detail-table"><thead><tr><th>Pedido</th><th>Data</th><th>Itens</th><th>Status</th><th>Total</th></tr></thead><tbody>
          ${pedidos.map(o => `<tr class="clickable" data-order="${Number(o.id)}"><td><strong>#TS-${Number(o.id)}</strong></td><td>${date(o.data_hora)}</td><td>${Number(o.itens)}</td><td>${pill(o)}</td><td>${money(o.total)}</td></tr>`).join('')}
        </tbody></table>` : '<p class="muted-line">Este cliente ainda não fez pedidos.</p>'}`;
      box.querySelectorAll('[data-order]').forEach(tr => tr.addEventListener('click', () => { closeModal($('clientDetailModal')); openOrder(tr.dataset.order); }));
    } catch (e) { box.innerHTML = `<p>${escapeHtml(e.message)}</p>`; }
  }
  $('clientSearch')?.addEventListener('input', () => applyTextFilter('clientSearch', 'clientsTable'));
  $('clientForm').addEventListener('submit', async event => {
    event.preventDefault();
    const form = event.currentTarget;
    try { const out = await post('dados-admin.php?action=clients', Object.fromEntries(new FormData(form).entries())); form.reset(); closeModal($('clientModal')); await loadClients(); showToast(out.message); }
    catch (e) { showToast(e.message, true); }
  });

  /* ================= PEDIDOS ================= */
  const ordersBody = document.querySelector('#ordersTable tbody');
  let ordersCache = [];
  let statusEntrega = ['Recebido', 'Em preparação', 'Enviado', 'Entregue', 'Cancelado'];
  /** silencioso = atualização automática: sem "Carregando…" e sem apagar a tabela se der erro. */
  async function loadOrders(silencioso = false) {
    if (!silencioso) setLoading(ordersBody, 7);
    try {
      const antes = new Map(ordersCache.map(o => [Number(o.id), o]));
      const data = await api('dados-admin.php?action=orders');
      ordersCache = data.pedidos || [];
      statusEntrega = data.status_entrega || statusEntrega;
      renderOrders();
      // Pedidos que acabaram de ser pagos (ex.: confirmados em outra aba do painel)
      const pagosAgora = ordersCache.filter(o => o.pago && antes.has(Number(o.id)) && !antes.get(Number(o.id)).pago);
      if (pagosAgora.length) {
        showToast(pagosAgora.map(o => `Pedido #TS-${Number(o.id)} pago!`).join(' '));
        loadDashboard();
      }
    } catch (e) { if (!silencioso) setLoading(ordersBody, 7, e.message); }
  }
  loaders.pedidos = () => loadOrders();

  // Atualização automática: enquanto a seção Pedidos estiver aberta e houver pedido aguardando pagamento,
  // a lista é recarregada a cada 10 s, para um pagamento confirmado aparecer sem precisar apertar F5.
  setInterval(() => {
    const aberta = $('section-pedidos')?.classList.contains('active');
    const ocupado = document.querySelector('.modal.open') || document.activeElement?.closest?.('#ordersTable select');
    const aguardando = ordersCache.some(o => o.status_pagamento === 'pendente');
    if (aberta && aguardando && !ocupado && !document.hidden) loadOrders(true);
  }, 10000);
  const orderChips = chipGroup('orderChips', () => renderOrders());
  filterSetters.pedidos = orderChips.set;
  function renderOrders() {
    const query = ($('orderSearch')?.value || '').toLowerCase().trim();
    const filter = orderChips.get();
    const match = (o, f) => f === 'all' || (f === 'pagos' && o.pago) || (f === 'a-enviar' && o.pago && ['Recebido', 'Em preparação'].includes(o.status))
      || (f === 'pendente' && o.status_pagamento === 'pendente') || (f === 'nao-pagos' && !o.pago && o.status_pagamento !== 'pendente');
    const busca = ordersCache.filter(o => `#ts-${o.id} ${o.id} ${o.nome || ''} ${o.email || ''}`.toLowerCase().includes(query));
    orderChips.counts(Object.fromEntries(['all', 'a-enviar', 'pendente', 'pagos', 'nao-pagos'].map(f => [f, busca.filter(o => match(o, f)).length])));
    const list = busca.filter(o => match(o, filter));
    ordersBody.innerHTML = list.length ? list.map(o => `<tr>
      <td><strong>#TS-${Number(o.id)}</strong><small class="table-sub">${Number(o.itens)} item(ns)</small></td>
      <td>${escapeHtml(o.nome || '—')}<small class="table-sub">${escapeHtml(o.email || '')}</small></td>
      <td>${date(o.data_hora)}</td><td>${money(o.total)}</td>
      <td><span class="status ${o.pago ? 'paid' : o.status_pagamento === 'pendente' ? 'pending' : 'cancel'}">${escapeHtml(o.pagamento_texto)}</span><small class="table-sub">${escapeHtml(formaPagamento(o.pagamento))}</small></td>
      <td>${o.pago
        ? `<select class="order-status" data-id="${Number(o.id)}" aria-label="Andamento do pedido ${Number(o.id)}">${statusEntrega.map(s => `<option${s === o.status ? ' selected' : ''}>${escapeHtml(s)}</option>`).join('')}</select>`
        : o.status_pagamento === 'pendente'
          ? `<button type="button" class="action confirm-pay" data-pay="${Number(o.id)}">✓ Confirmar pagamento</button>`
          : '<small class="table-sub">—</small>'}</td>
      <td><button type="button" class="action edit" data-order="${Number(o.id)}">Detalhes</button></td></tr>`).join('')
      : emptyRow(7, 'Nenhum pedido encontrado.');
  }
  $('orderSearch')?.addEventListener('input', renderOrders);

  async function updateStatus(id, status, rastreio = '') {
    if (status === 'Cancelado' && !await tsConfirmar({
      titulo: 'Cancelar este pedido pago?',
      texto: 'Os produtos voltam para o estoque. Lembre-se de devolver o valor pago ao cliente.',
      confirmar: 'Cancelar pedido', cancelar: 'Voltar', tipo: 'perigo', icone: 'alerta'
    })) return false;
    try {
      const out = await post('dados-admin.php?action=order-status', { id: Number(id), status, codigo_rastreio: rastreio });
      showToast(out.message);
      return true;
    } catch (e) {
      if (e.data?.precisa_rastreio) {
        const codigo = prompt('Código de rastreio dos Correios (ex.: BR123456789BR):');
        if (codigo) return updateStatus(id, status, codigo.trim());
      } else showToast(e.message, true);
      return false;
    }
  }
  ordersBody.addEventListener('change', async event => {
    const select = event.target.closest('.order-status');
    if (!select) return;
    await updateStatus(select.dataset.id, select.value);
    await loadOrders();
  });
  ordersBody.addEventListener('click', e => {
    const pay = e.target.closest('[data-pay]');
    if (pay) { paymentAction(pay.dataset.pay, 'confirmar'); return; }
    const b = e.target.closest('[data-order]');
    if (b) openOrder(b.dataset.order);
  });

  /** Confirmar o pagamento (Pix/boleto recebido) ou cancelar um pedido que não foi pago. */
  async function paymentAction(id, acao) {
    const ok = await tsConfirmar(acao === 'confirmar'
      ? { titulo: 'Confirmar pagamento?', texto: `Confirme apenas se o pagamento do pedido #TS-${id} já caiu na conta. O pedido passa para "Pago" e o estoque é baixado.`,
          confirmar: 'Confirmar pagamento', cancelar: 'Voltar', tipo: 'normal', icone: 'ok' }
      : { titulo: `Cancelar o pedido #TS-${id}?`, texto: 'Os produtos reservados voltam para o estoque.',
          confirmar: 'Cancelar pedido', cancelar: 'Voltar', tipo: 'perigo', icone: 'alerta' });
    if (!ok) return false;
    try {
      const out = await post('dados-admin.php?action=order-payment', { id: Number(id), acao });
      showToast(out.message);
      closeModal($('orderModal'));
      loadOrders();
      loadDashboard();
      return true;
    } catch (e) { showToast(e.message, true); return false; }
  }

  async function openOrder(id) {
    const box = $('orderDetail');
    box.innerHTML = '<p>Carregando…</p>';
    openModal('orderModal');
    try {
      const { pedido: p, status_entrega: etapas } = await api('dados-admin.php?action=order&id=' + encodeURIComponent(id));
      const itens = p.itens.map(i => `<tr><td>${escapeHtml(i.nome)}</td><td>${Number(i.quantidade)}</td><td>${money(i.preco_unitario)}</td><td>${money(i.subtotal)}</td></tr>`).join('');
      // Linha do tempo: pedido feito → pago → preparação → enviado → entregue
      const etapasOk = ['Em preparação', 'Enviado', 'Entregue'];
      const passos = [
        ['Pedido feito', true],
        ['Pago', p.pago],
        ['Em preparação', p.pago && etapasOk.includes(p.status)],
        ['Enviado', p.pago && ['Enviado', 'Entregue'].includes(p.status)],
        ['Entregue', p.pago && p.status === 'Entregue'],
      ];
      const cancelado = p.status === 'Cancelado' || (!p.pago && p.status_pagamento !== 'pendente');
      if (cancelado) { passos.splice(0, passos.length, ...passos.filter(s => s[1]), ['Cancelado', true]); }
      const ultimo = passos.map(s => s[1]).lastIndexOf(true);
      const timeline = `<ol class="timeline${cancelado ? ' cancelled' : ''}">${passos.map(([t, ok], i) => `<li class="${ok ? 'done' : ''}${i === ultimo ? ' current' : ''}">${escapeHtml(t)}</li>`).join('')}</ol>`;
      box.innerHTML = `
        <p class="print-only"><strong>TechShop</strong> — comprovante do pedido</p>
        <div class="order-title"><h2>Pedido #TS-${Number(p.id)}</h2>${pill(p)}<button type="button" class="btn-admin secondary no-print" id="printOrder" style="margin-left:auto;height:34px">🖨 Imprimir</button></div>
        <p class="muted-line">${new Date(String(p.data_hora).replace(' ', 'T')).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' })} · ${escapeHtml(p.pagamento_texto)} · ${escapeHtml(formaPagamento(p.pagamento))}${p.codigo_rastreio ? ' · Rastreio <strong>' + escapeHtml(p.codigo_rastreio) + '</strong>' : ''}</p>
        ${timeline}
        <div class="order-cols">
          <div><h4>Cliente</h4><p>${escapeHtml(p.nome)}<br>${escapeHtml(p.email)}<br>CPF ${escapeHtml(p.cpf)}<br>${escapeHtml(p.telefone)}</p></div>
          <div><h4>Entrega (${escapeHtml(p.entrega)})</h4><p>${escapeHtml(p.rua)}, ${escapeHtml(p.numero)}${p.complemento ? ' — ' + escapeHtml(p.complemento) : ''}<br>${escapeHtml(p.bairro)} · ${escapeHtml(p.cidade)}/${escapeHtml(p.estado)}<br>CEP ${escapeHtml(p.cep)}</p></div>
        </div>
        <table class="detail-table"><thead><tr><th>Produto</th><th>Qtd.</th><th>Unitário</th><th>Subtotal</th></tr></thead><tbody>${itens}</tbody>
          <tfoot><tr><td colspan="3">Subtotal</td><td>${money(p.subtotal)}</td></tr>
          ${Number(p.desconto) > 0 ? `<tr><td colspan="3">Desconto (${escapeHtml(p.cupom || '')})</td><td>− ${money(p.desconto)}</td></tr>` : ''}
          <tr><td colspan="3">Frete</td><td>${money(p.frete)}</td></tr><tr class="total"><td colspan="3">Total</td><td>${money(p.total)}</td></tr></tfoot></table>
        ${p.pago ? `<form class="admin-form status-form" id="orderStatusForm">
          <div class="form-row"><label>Andamento<select name="status">${etapas.map(s => `<option${s === p.status ? ' selected' : ''}>${escapeHtml(s)}</option>`).join('')}</select></label>
          <label>Código de rastreio<input name="rastreio" value="${escapeHtml(p.codigo_rastreio || '')}" placeholder="BR123456789BR"></label></div>
          <div class="modal-actions"><button type="submit" class="btn-admin primary">Salvar andamento</button></div></form>`
        : p.status_pagamento === 'pendente'
          ? `<div class="pay-actions"><p class="muted-line">Aguardando pagamento por ${escapeHtml(formaPagamento(p.pagamento))}. Confirme quando o valor for recebido.</p>
              <div class="modal-actions"><button type="button" class="btn-admin secondary" id="cancelOrder">Cancelar pedido</button><button type="button" class="btn-admin primary" id="confirmPay">✓ Confirmar pagamento</button></div></div>`
          : '<p class="muted-line">Este pedido não foi pago, então não pode ser preparado nem enviado.</p>'}`;
      $('printOrder')?.addEventListener('click', () => {
        document.body.classList.add('printing-order');
        window.addEventListener('afterprint', () => document.body.classList.remove('printing-order'), { once: true });
        window.print();
      });
      $('confirmPay')?.addEventListener('click', () => paymentAction(p.id, 'confirmar'));
      $('cancelOrder')?.addEventListener('click', () => paymentAction(p.id, 'cancelar'));
      $('orderStatusForm')?.addEventListener('submit', async e => {
        e.preventDefault();
        const f = e.currentTarget.elements;
        if (await updateStatus(p.id, f.status.value, f.rastreio.value.trim())) { closeModal($('orderModal')); loadOrders(); loadDashboard(); }
      });
    } catch (e) { box.innerHTML = `<p>${escapeHtml(e.message)}</p>`; }
  }

  /* ================= CUPONS ================= */
  const couponsBody = document.querySelector('#couponsTable tbody');
  async function loadCoupons() {
    setLoading(couponsBody, 7);
    try {
      const list = (await api('dados-admin.php?action=coupons')).cupons || [];
      const hoje = new Date().toISOString().slice(0, 10);
      couponsBody.innerHTML = list.length ? list.map(c => {
        const vencido = c.validade && c.validade < hoje;
        const esgotado = c.max_usos !== null && Number(c.usos) >= Number(c.max_usos);
        const [cls, txt] = !Number(c.ativo) ? ['cancel', 'Desativado'] : vencido ? ['pending', 'Vencido'] : esgotado ? ['pending', 'Esgotado'] : ['paid', 'Ativo'];
        return `<tr><td><strong>${escapeHtml(c.codigo)}</strong></td>
          <td>${c.tipo === 'percentual' ? Number(c.valor).toLocaleString('pt-BR') + '%' : money(c.valor)}</td>
          <td>${Number(c.minimo) > 0 ? money(c.minimo) : '—'}</td><td>${c.validade ? date(c.validade) : 'Sem validade'}</td>
          <td>${Number(c.usos)}${c.max_usos !== null ? ' / ' + Number(c.max_usos) : ''}</td>
          <td><span class="status ${cls}">${txt}</span></td>
          <td class="actions-cell"><button type="button" class="action edit" data-toggle="${Number(c.id)}">${Number(c.ativo) ? 'Desativar' : 'Ativar'}</button> <button type="button" class="action delete" data-del="${Number(c.id)}">Excluir</button></td></tr>`;
      }).join('') : '<tr><td colspan="7">Nenhum cupom cadastrado.</td></tr>';
    } catch (e) { setLoading(couponsBody, 7, e.message); }
  }
  loaders.cupons = loadCoupons;

  /* ================= OFERTAS ================= */
  const offersBody = document.querySelector('#offersTable tbody');
  let offersData = { ofertas: [], sem_oferta: [], semana: null, semana_automatica: true };
  const pctDe = (normal, oferta) => Math.round((1 - Number(oferta) / Number(normal)) * 100);

  async function loadOffers() {
    setLoading(offersBody, 6);
    try {
      offersData = await api('dados-admin.php?action=offers');
      const { ofertas, semana, semana_automatica: auto } = offersData;
      $('offersCount').textContent = ofertas.length === 1 ? '1 produto em oferta' : `${ofertas.length} produtos em oferta`;

      // Cartão da Oferta da semana
      const atual = ofertas.find(o => Number(o.id) === Number(semana));
      $('weekCard').innerHTML = atual
        ? `<img src="${escapeHtml(atual.imagem_exibicao)}" alt="">
           <div><strong>${escapeHtml(atual.nome)}</strong>
             <span class="week-prices"><del>${money(atual.preco_antigo)}</del> <b>${money(atual.preco)}</b> <span class="status paid">-${Number(atual.desconto)}%</span></span>
             <small class="table-sub">${auto ? 'Escolha automática: é a oferta com maior desconto agora.' : 'Escolhida por você.'}</small></div>`
        : '<p>Nenhum produto em oferta. Coloque um produto em oferta para ele aparecer em destaque.</p>';
      $('weekSelect').innerHTML = '<option value="0">Automática (a oferta com maior desconto)</option>'
        + ofertas.map(o => `<option value="${Number(o.id)}">${escapeHtml(o.nome)} — ${money(o.preco)} (-${Number(o.desconto)}%)</option>`).join('');
      $('weekSelect').value = auto ? '0' : String(semana);

      offersBody.innerHTML = ofertas.length ? ofertas.map(o => `<tr>
        <td><div class="product-cell"><img src="${escapeHtml(o.imagem_exibicao)}" alt="" loading="lazy"><div><strong>${escapeHtml(o.nome)}</strong>
          <small class="table-sub">${escapeHtml(o.categoria)}${o.oferta_semana ? ' · <b class="week-tag">⭐ Oferta da semana</b>' : ''}</small></div></div></td>
        <td><del>${money(o.preco_antigo)}</del></td><td><strong>${money(o.preco)}</strong></td>
        <td><span class="status paid">-${Number(o.desconto)}%</span></td><td>${Number(o.estoque)}</td>
        <td class="actions-cell"><button type="button" class="action edit" data-offer-edit="${Number(o.id)}">Editar</button>
          ${o.oferta_semana ? '' : `<button type="button" class="action" data-offer-week="${Number(o.id)}">⭐ Da semana</button>`}
          <button type="button" class="action delete" data-offer-remove="${Number(o.id)}">Tirar da oferta</button></td></tr>`).join('')
        : '<tr><td colspan="6">Nenhum produto em oferta. Clique em "+ Colocar produto em oferta".</td></tr>';
    } catch (e) { setLoading(offersBody, 6, e.message); }
  }
  loaders.ofertas = loadOffers;

  $('weekForm').addEventListener('submit', async e => {
    e.preventDefault();
    try { const out = await post('dados-admin.php?action=offer-week', { id: Number($('weekSelect').value) }); showToast(out.message); loadOffers(); }
    catch (err) { showToast(err.message, true); }
  });

  // Janela de oferta: novo (escolhe o produto) ou editar (produto fixo)
  const offerForm = $('offerForm');
  let offerNormal = 0;
  function offerPreview() {
    const pct = Number($('offerPct').value), preco = Number($('offerPrice').value);
    const final = pct ? offerNormal * (1 - pct / 100) : preco;
    $('offerPreview').textContent = offerNormal && final > 0
      ? (final < offerNormal ? `Na loja: de ${money(offerNormal)} por ${money(final)} (-${pctDe(offerNormal, final)}%)` : 'O preço da oferta precisa ser menor que o preço normal.')
      : '';
  }
  function offerSelectChange() {
    const id = Number($('offerProduct').value);
    const p = [...offersData.ofertas, ...offersData.sem_oferta].find(x => Number(x.id) === id);
    offerNormal = p ? Number(p.preco_antigo || p.preco) : 0;
    $('offerNormal').textContent = p ? `Preço normal: ${money(offerNormal)}` : '';
    offerPreview();
  }
  function openOfferModal(editId = null) {
    offerForm.reset();
    const editar = offersData.ofertas.find(o => Number(o.id) === Number(editId));
    $('offerModalTitle').textContent = editar ? 'Editar oferta' : 'Colocar produto em oferta';
    $('offerProductLabel').hidden = !!editar;
    $('offerProduct').innerHTML = editar
      ? `<option value="${Number(editar.id)}">${escapeHtml(editar.nome)}</option>`
      : '<option value="">Escolha um produto…</option>' + offersData.sem_oferta.map(p => `<option value="${Number(p.id)}">${escapeHtml(p.nome)} — ${money(p.preco)}</option>`).join('');
    if (editar) { $('offerPrice').value = Number(editar.preco).toFixed(2); $('offerWeek').checked = !!editar.oferta_semana; $('offerModalTitle').textContent = 'Editar oferta: ' + editar.nome; }
    offerSelectChange();
    openModal('offerModal');
  }
  $('newOffer').addEventListener('click', async () => { if (!offersData.sem_oferta.length) await loadOffers(); openOfferModal(); });
  $('offerProduct').addEventListener('change', offerSelectChange);
  $('offerPct').addEventListener('input', () => { if ($('offerPct').value) $('offerPrice').value = ''; offerPreview(); });
  $('offerPrice').addEventListener('input', () => { if ($('offerPrice').value) $('offerPct').value = ''; offerPreview(); });
  offerForm.addEventListener('submit', async e => {
    e.preventDefault();
    const f = offerForm.elements;
    if (!f.id.value) { showToast('Escolha um produto.', true); return; }
    $('offerSubmit').disabled = true;
    try {
      const out = await post('dados-admin.php?action=offer-save', { id: Number(f.id.value), desconto: f.desconto.value, preco_oferta: f.preco_oferta.value, semana: f.semana.checked });
      closeModal($('offerModal')); showToast(out.message); loadOffers();
    } catch (err) { showToast(err.message, true); }
    finally { $('offerSubmit').disabled = false; }
  });
  offersBody.addEventListener('click', async e => {
    const editar = e.target.closest('[data-offer-edit]'), semana = e.target.closest('[data-offer-week]'), tirar = e.target.closest('[data-offer-remove]');
    try {
      if (editar) { openOfferModal(editar.dataset.offerEdit); return; }
      if (semana) { const out = await post('dados-admin.php?action=offer-week', { id: Number(semana.dataset.offerWeek) }); showToast(out.message); }
      else if (tirar) {
        const o = offersData.ofertas.find(x => Number(x.id) === Number(tirar.dataset.offerRemove));
        if (!await tsConfirmar({
          titulo: 'Tirar da oferta?',
          texto: `"${o?.nome}" sai das ofertas e o preço volta para ${money(o?.preco_antigo)}.`,
          confirmar: 'Tirar da oferta', cancelar: 'Voltar', tipo: 'aviso', icone: 'etiqueta'
        })) return;
        const out = await post('dados-admin.php?action=offer-remove', { id: Number(tirar.dataset.offerRemove) }); showToast(out.message);
      } else return;
      loadOffers();
    } catch (err) { showToast(err.message, true); }
  });
  couponsBody.addEventListener('click', async e => {
    const t = e.target.closest('[data-toggle]'), d = e.target.closest('[data-del]');
    try {
      if (t) { await post('dados-admin.php?action=coupon-toggle', { id: Number(t.dataset.toggle) }); }
      else if (d && await tsConfirmar({
        titulo: 'Excluir cupom?',
        texto: 'O cupom deixa de funcionar na loja. Os pedidos que já usaram continuam registrados.',
        confirmar: 'Excluir', cancelar: 'Voltar', tipo: 'perigo', icone: 'lixeira'
      })) { await api('dados-admin.php?action=coupons&id=' + Number(d.dataset.del), { method: 'DELETE' }); }
      else return;
      loadCoupons();
    } catch (err) { showToast(err.message, true); }
  });
  $('couponForm').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.currentTarget;
    try { const out = await post('dados-admin.php?action=coupons', Object.fromEntries(new FormData(form).entries())); form.reset(); closeModal($('couponModal')); loadCoupons(); showToast(out.message); }
    catch (err) { showToast(err.message, true); }
  });

  /* ================= FORNECEDORES ================= */
  const suppliersGrid = $('suppliersGrid');
  async function loadSuppliers() {
    suppliersGrid.innerHTML = '<p>Carregando fornecedores...</p>';
    try {
      const list = (await api('dados-admin.php?action=suppliers')).fornecedores || [];
      suppliersGrid.innerHTML = list.length ? list.map(s => `<article class="supplier-card"><div class="supplier-avatar">${escapeHtml((s.nome || 'F').trim().split(/\s+/).slice(0, 2).map(x => x[0]).join('').toUpperCase())}</div><div><h3>${escapeHtml(s.nome)}</h3><p>${escapeHtml(s.categoria || 'Sem categoria')}</p><a href="mailto:${escapeHtml(s.email)}">${escapeHtml(s.email)}</a></div><button type="button" class="more-btn supplier-delete" data-id="${Number(s.id)}" aria-label="Excluir fornecedor ${escapeHtml(s.nome)}">×</button></article>`).join('') : '<p>Nenhum fornecedor cadastrado.</p>';
    } catch (e) { suppliersGrid.innerHTML = `<p>${escapeHtml(e.message)}</p>`; }
  }
  loaders.fornecedores = loadSuppliers;
  $('supplierForm').addEventListener('submit', async event => {
    event.preventDefault();
    const form = event.currentTarget;
    try { const out = await post('dados-admin.php?action=suppliers', Object.fromEntries(new FormData(form).entries())); form.reset(); closeModal($('supplierModal')); await loadSuppliers(); showToast(out.message); }
    catch (e) { showToast(e.message, true); }
  });
  suppliersGrid.addEventListener('click', async event => {
    const button = event.target.closest('.supplier-delete');
    if (!button) return;
    const nomeFornecedor = button.closest('.supplier-card')?.querySelector('strong, h3')?.textContent.trim();
    if (!await tsConfirmar({
      titulo: 'Excluir fornecedor?',
      texto: (nomeFornecedor ? `"${nomeFornecedor}" será removido` : 'Este fornecedor será removido') + ' da lista de fornecedores.',
      confirmar: 'Excluir', cancelar: 'Voltar', tipo: 'perigo', icone: 'lixeira'
    })) return;
    try { await api(`dados-admin.php?action=suppliers&id=${Number(button.dataset.id)}`, { method: 'DELETE' }); await loadSuppliers(); showToast('Fornecedor removido.'); }
    catch (e) { showToast(e.message, true); }
  });

  /* ================= RELATÓRIOS (gráficos em HTML/CSS, sem bibliotecas) ================= */
  const mesNome = m => { const [a, n] = m.split('-'); return new Date(Number(a), Number(n) - 1, 1).toLocaleDateString('pt-BR', { month: 'short' }).replace('.', '') + '/' + a.slice(2); };

  function columnChart(el, rows) {
    const max = Math.max(...rows.map(r => r.faturamento), 1);
    el.innerHTML = `<div class="bars">${rows.map(r => `
      <div class="bar-col" tabindex="0" data-tip="${escapeHtml(mesNome(r.mes))}: ${money(r.faturamento)} em ${r.pedidos} pedido(s)">
        <span class="bar-value">${r.faturamento ? money(r.faturamento).replace(',00', '') : ''}</span>
        <span class="bar" style="height:${Math.max(r.faturamento / max * 100, r.faturamento ? 2 : 0)}%"></span>
        <span class="bar-label">${escapeHtml(mesNome(r.mes))}</span>
      </div>`).join('')}</div>`;
  }
  function hbarChart(el, rows, valueKey, format) {
    if (!rows.length) { el.innerHTML = '<p class="muted-line">Ainda não há vendas pagas.</p>'; return; }
    const max = Math.max(...rows.map(r => Number(r[valueKey])), 1);
    el.innerHTML = rows.map(r => `<div class="hbar-row" tabindex="0" data-tip="${escapeHtml(r.label)}: ${format(r[valueKey])}">
      <span class="hbar-label">${escapeHtml(r.label)}</span>
      <span class="hbar-track"><span class="hbar" style="width:${Number(r[valueKey]) / max * 100}%"></span></span>
      <span class="hbar-value">${format(r[valueKey])}</span></div>`).join('');
  }

  async function loadReports() {
    try {
      const data = await api('dados-admin.php?action=reports');
      const d = data.dashboard;
      $('reportRevenue').textContent = money(d.faturamento_mes);
      $('reportRevenueSub').textContent = `${d.pedidos_mes} pedido(s) pago(s) neste mês`;
      $('reportTotal').textContent = money(d.faturamento_total);
      $('reportOrders').textContent = `${d.pedidos} pedido(s) pago(s)`;
      $('reportAverage').textContent = money(d.ticket_medio);
      $('reportPending').textContent = d.pedidos_pendentes;
      columnChart($('monthlyChart'), data.vendas_mensais);
      document.querySelector('#monthlyTable tbody').innerHTML = data.vendas_mensais.map(r => `<tr><td>${escapeHtml(mesNome(r.mes))}</td><td>${r.pedidos}</td><td>${money(r.faturamento)}</td></tr>`).join('');
      hbarChart($('categoryChart'), data.por_categoria.map(r => ({ label: r.categoria, v: r.receita })), 'v', money);
      hbarChart($('topChart'), data.top_produtos.map(r => ({ label: r.nome, v: Number(r.unidades) })), 'v', v => v + ' un.');
      document.querySelector('#couponReport tbody').innerHTML = data.cupons.length
        ? data.cupons.map(c => `<tr><td><strong>${escapeHtml(c.cupom)}</strong></td><td>${Number(c.usos)}</td><td>${money(c.desconto)}</td></tr>`).join('')
        : '<tr><td colspan="3">Nenhum cupom usado ainda.</td></tr>';
    } catch (e) { showToast(e.message, true); }
  }
  loaders.relatorios = loadReports;

  // Tooltip único para os gráficos (mouse e teclado)
  const tip = document.createElement('div');
  tip.className = 'chart-tip';
  tip.setAttribute('role', 'tooltip');
  document.body.append(tip);
  const showTip = el => { const r = el.getBoundingClientRect(); tip.textContent = el.dataset.tip; tip.style.left = (r.left + r.width / 2 + window.scrollX) + 'px'; tip.style.top = (r.top + window.scrollY - 8) + 'px'; tip.classList.add('show'); };
  ['mouseover', 'focusin'].forEach(ev => document.addEventListener(ev, e => { const el = e.target.closest?.('[data-tip]'); if (el) showTip(el); }));
  ['mouseout', 'focusout'].forEach(ev => document.addEventListener(ev, e => { if (e.target.closest?.('[data-tip]')) tip.classList.remove('show'); }));

  /*
   * Botões "Imprimir" (Relatórios e Pedidos): imprimem só a seção, sem menu lateral nem botões,
   * com um cabeçalho "TechShop — <seção>", a data e o filtro/busca em uso (em Pedidos).
   */
  document.querySelectorAll('[data-imprimir]').forEach(botao => botao.addEventListener('click', () => {
    const secao = botao.closest('.admin-section');
    let cab = secao.querySelector('.print-cabecalho');
    if (!cab) { cab = document.createElement('div'); cab.className = 'print-cabecalho print-only'; secao.prepend(cab); }
    const filtro = secao.querySelector('.toolbar .chip.active')?.firstChild?.textContent.trim();
    const busca = secao.querySelector('.toolbar input[type=search], .toolbar input[type=text]')?.value.trim();
    const detalhes = [`Gerado em ${new Date().toLocaleString('pt-BR')}`];
    if (filtro) detalhes.push(`Filtro: ${filtro}`);
    if (busca) detalhes.push(`Busca: “${busca}”`);
    const titulo = document.createElement('strong'); titulo.textContent = `TechShop — ${botao.dataset.imprimir}`;
    const info = document.createElement('small'); info.textContent = detalhes.join(' · ');
    cab.replaceChildren(titulo, info);
    document.body.classList.add('printing-section');
    window.addEventListener('afterprint', () => document.body.classList.remove('printing-section'), { once: true });
    window.print();
  }));

  /* ================= ATENDIMENTO (chat da loja) ================= */
  let chatLista = [], chatFiltro = 'aberta', chatAtual = null, chatUltimo = 0, chatNaoLidas = null, chatIaAtiva = false;
  const horaCurta = v => { const d = new Date(String(v).replace(' ', 'T')); if (Number.isNaN(d.getTime())) return '';
    return d.toDateString() === new Date().toDateString() ? d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' }); };
  const diaDe = v => String(v).slice(0, 10);

  /** Contador do menu: consulta leve a cada 10 s, em qualquer seção. Avisa quando chega mensagem nova. */
  async function chatContador() {
    try {
      const { nao_lidas: n } = await api('dados-admin.php?action=chat-unread');
      const b = $('badgeChat');
      b.hidden = !n; b.textContent = n;
      if (chatNaoLidas !== null && n > chatNaoLidas && !$('section-atendimento').classList.contains('active')) showToast('💬 Nova mensagem no Atendimento');
      chatNaoLidas = n;
    } catch (_) { /* tenta de novo depois */ }
  }
  setInterval(() => { if (!document.hidden) chatContador(); }, 10000);
  chatContador();

  async function loadChats() {
    try {
      chatLista = (await api('dados-admin.php?action=chats')).conversas || [];
      renderChats();
    } catch (e) { $('chatList').innerHTML = `<p class="loading-cell">${escapeHtml(e.message)}</p>`; }
  }
  loaders.atendimento = () => { loadChats(); chatContador(); };
  function renderChats() {
    const conta = { aberta: 0, encerrada: 0, todas: chatLista.length };
    chatLista.forEach(c => conta[c.status]++);
    document.querySelectorAll('#chatChips .chip').forEach(c => { c.querySelector('b').textContent = conta[c.dataset.filter] || ''; c.classList.toggle('active', c.dataset.filter === chatFiltro); });
    const lista = chatLista.filter(c => chatFiltro === 'todas' || c.status === chatFiltro);
    $('chatList').innerHTML = lista.length ? lista.map(c => `<button type="button" class="chat-item${Number(c.nao_lidas_admin) ? ' unread' : ''}${chatAtual && Number(chatAtual.id) === Number(c.id) ? ' ativo' : ''}" data-chat="${Number(c.id)}">
        <span class="mini-avatar" style="background:${corAvatar(c.email || c.nome)}">${escapeHtml(iniciais(c.nome))}</span>
        <span><strong>${escapeHtml(c.nome)}${c.id_usuario ? '' : ' <small style="display:inline;font-weight:500">(visitante)</small>'}</strong>
          <small>${c.atendimento === 'ia' && c.status === 'aberta' ? '<b class="chat-ia-tag">IA</b> ' : ''}${c.ultima ? ({ admin: 'Você: ', ia: 'IA: ' }[c.ultima_autor] || '') + escapeHtml(c.ultima) : '—'}</small></span>
        <span class="chat-meta"><time>${horaCurta(c.atualizado_em)}</time>${Number(c.nao_lidas_admin) ? `<b class="chat-unread">${Number(c.nao_lidas_admin)}</b>` : c.status === 'encerrada' ? '<span class="chat-closed">encerrada</span>' : ''}</span>
      </button>`).join('')
      : `<div class="empty-state"><svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9l-5 4v-4H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/></svg>${chatFiltro === 'aberta' ? 'Nenhuma conversa aberta. 🎉' : 'Nenhuma conversa aqui.'}</div>`;
  }
  $('chatChips').addEventListener('click', e => { const c = e.target.closest('.chip'); if (c) { chatFiltro = c.dataset.filter; renderChats(); } });
  $('chatList').addEventListener('click', e => { const b = e.target.closest('[data-chat]'); if (b) abrirChat(b.dataset.chat); });

  function bolha(m) {
    if (Number(m.id) <= chatUltimo) return;   // já está na tela (o envio e a atualização automática podem trazer a mesma)
    const caixa = $('chatMsgs');
    const ultimoDia = caixa.dataset.dia;
    if (diaDe(m.criado_em) !== ultimoDia) {
      caixa.dataset.dia = diaDe(m.criado_em);
      caixa.insertAdjacentHTML('beforeend', `<span class="chat-dia">${escapeHtml(date(m.criado_em))}</span>`);
    }
    const el = document.createElement('div');
    el.className = 'chat-bolha ' + m.autor;
    const p = document.createElement('p'); p.textContent = m.texto;   // texto puro (nunca HTML do cliente)
    const t = document.createElement('time'); t.textContent = ({ admin: 'Você · ', ia: 'Assistente IA · ' }[m.autor] || '') + new Date(String(m.criado_em).replace(' ', 'T')).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    el.append(p, t);
    caixa.append(el);
    chatUltimo = Math.max(chatUltimo, Number(m.id));
  }
  function cabecalhoChat(c) {
    $('chatAvatar').textContent = iniciais(c.nome);
    $('chatAvatar').style.background = corAvatar(c.email || c.nome);
    $('chatNome').textContent = c.nome + (c.id_usuario ? '' : ' (visitante)');
    $('chatInfo').textContent = `${c.email} · desde ${date(c.criado_em)}${c.pagina ? ' · começou em ' + c.pagina : ''}`;
    $('chatFicha').hidden = !c.id_usuario;
    $('chatStatusBtn').textContent = c.status === 'aberta' ? 'Encerrar conversa' : 'Reabrir';
    // Assistente de IA: assumir a conversa ou devolver para a IA
    $('chatIaBtn').hidden = !(chatIaAtiva || c.atendimento === 'ia') || c.status !== 'aberta';
    $('chatIaBtn').textContent = c.atendimento === 'ia' ? 'Assumir conversa' : 'Devolver para a IA';
    if (c.atendimento === 'ia' && c.status === 'aberta') $('chatInfo').textContent += ' · atendida pelo assistente de IA';
  }
  async function abrirChat(id) {
    try {
      const d = await api('dados-admin.php?action=chat&id=' + encodeURIComponent(id));
      chatAtual = d.conversa; chatUltimo = 0; chatIaAtiva = !!d.ia;
      $('chatEmpty').hidden = true; $('chatView').hidden = false;
      $('chatMsgs').innerHTML = ''; delete $('chatMsgs').dataset.dia;
      cabecalhoChat(chatAtual);
      d.mensagens.forEach(bolha);
      $('chatMsgs').scrollTop = $('chatMsgs').scrollHeight;
      const item = chatLista.find(c => Number(c.id) === Number(id)); if (item) item.nao_lidas_admin = 0;
      renderChats(); chatContador();
      $('chatReply').elements.texto.focus();
    } catch (e) { showToast(e.message, true); }
  }
  // Atualização automática: lista a cada 4 s e mensagens da conversa aberta a cada 3 s (só com a seção aberta)
  setInterval(async () => {
    if (document.hidden || !$('section-atendimento').classList.contains('active')) return;
    loadChats();
  }, 4000);
  setInterval(async () => {
    if (document.hidden || !chatAtual || !$('section-atendimento').classList.contains('active')) return;
    try {
      const d = await api(`dados-admin.php?action=chat&id=${Number(chatAtual.id)}&desde=${chatUltimo}`);
      const caixa = $('chatMsgs');
      const noFim = caixa.scrollHeight - caixa.scrollTop - caixa.clientHeight < 60;
      d.mensagens.forEach(bolha);
      if (d.mensagens.length && noFim) caixa.scrollTop = caixa.scrollHeight;
      if (d.conversa.status !== chatAtual.status || d.conversa.atendimento !== chatAtual.atendimento) { chatAtual = d.conversa; cabecalhoChat(chatAtual); }
    } catch (_) { /* tenta de novo */ }
  }, 3000);

  const resposta = $('chatReply').elements.texto;
  resposta.addEventListener('input', () => { resposta.style.height = 'auto'; resposta.style.height = Math.min(resposta.scrollHeight, 140) + 'px'; });
  resposta.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); $('chatReply').requestSubmit(); } });
  $('chatQuick').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; resposta.value = b.textContent; resposta.focus(); resposta.dispatchEvent(new Event('input')); });
  $('chatReply').addEventListener('submit', async e => {
    e.preventDefault();
    const texto = resposta.value.trim();
    if (!texto || !chatAtual) return;
    const botao = e.currentTarget.querySelector('button[type=submit]');
    botao.disabled = true;
    try {
      const d = await post('dados-admin.php?action=chat-send', { id: Number(chatAtual.id), texto });
      bolha(d.mensagem);
      $('chatMsgs').scrollTop = $('chatMsgs').scrollHeight;
      resposta.value = ''; resposta.style.height = 'auto';
      if (chatAtual.status !== 'aberta' || chatAtual.atendimento !== 'humano') { chatAtual.status = 'aberta'; chatAtual.atendimento = 'humano'; cabecalhoChat(chatAtual); }
      loadChats();
    } catch (err) { showToast(err.message, true); }
    finally { botao.disabled = false; resposta.focus(); }
  });
  $('chatStatusBtn').addEventListener('click', async () => {
    if (!chatAtual) return;
    const novo = chatAtual.status === 'aberta' ? 'encerrada' : 'aberta';
    try {
      const out = await post('dados-admin.php?action=chat-status', { id: Number(chatAtual.id), status: novo });
      chatAtual.status = novo; cabecalhoChat(chatAtual); showToast(out.message); loadChats();
    } catch (err) { showToast(err.message, true); }
  });
  $('chatFicha').addEventListener('click', () => { if (chatAtual?.id_usuario) openClient(chatAtual.id_usuario); });
  $('chatIaBtn').addEventListener('click', async () => {
    if (!chatAtual) return;
    const novo = chatAtual.atendimento === 'ia' ? 'humano' : 'ia';
    try {
      const out = await post('dados-admin.php?action=chat-status', { id: Number(chatAtual.id), atendimento: novo });
      chatAtual.atendimento = novo; cabecalhoChat(chatAtual); showToast(out.message); loadChats();
    } catch (err) { showToast(err.message, true); }
  });

  // Abre a seção indicada no endereço (ex.: admin.php#pedidos) ou o dashboard
  loadDashboard();
  const inicial = location.hash.slice(1);
  if (inicial && inicial !== 'dashboard') go(inicial);
});
