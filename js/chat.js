/*
 * Chat de atendimento: botão flutuante (arrastável, gruda na borda esquerda ou direita) + janelinha de conversa.
 * Aparece em todas as páginas da loja. A posição do botão e se a janela está aberta ficam salvas no navegador,
 * então o chat "acompanha" o cliente de página em página. As mensagens vêm de dados-chat.php.
 */
(() => {
  if (window.__tsChat) return;
  window.__tsChat = true;

  const MARGEM = 16;                 // distância da borda da tela
  const TAM = 60;                    // tamanho do botão
  const ARRASTE_MIN = 6;             // px para considerar arraste (e não clique)
  const POLL_ABERTO = 3000;          // consulta mensagens novas a cada 3 s com a janela aberta
  const POLL_FECHADO = 15000;        // e a cada 15 s fechada (só para o contador de não lidas)
  const POS_KEY = 'tsChatPos', ABERTO_KEY = 'tsChatAberto';

  const svg = d => `<svg viewBox="0 0 24 24" aria-hidden="true">${d}</svg>`;
  const ICON_CHAT = svg('<path d="M4 5h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H9l-5 4v-4H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z"/><path d="M8 10h8M8 13h5"/>');
  const ICON_X = svg('<path d="M6 6l12 12M18 6 6 18"/>');
  const ICON_SEND = svg('<path d="M4 12 20 4l-6 16-3-7z"/><path d="M11 13 20 4"/>');

  /* ---------- Montagem dos elementos ---------- */
  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'ts-chat-btn';
  btn.setAttribute('aria-label', 'Abrir chat com o suporte');
  btn.innerHTML = ICON_CHAT + '<b class="ts-chat-badge" hidden></b>';

  const painel = document.createElement('div');   // div (e não section) para não herdar estilos de <section> das páginas
  painel.className = 'ts-chat-panel';
  painel.setAttribute('role', 'dialog');
  painel.setAttribute('aria-label', 'Chat com o suporte TechShop');
  painel.hidden = true;
  painel.innerHTML = `
    <header class="ts-chat-head">
      <span class="ts-chat-avatar">TS</span>
      <div><strong>Suporte TechShop</strong><small><i class="ts-chat-dot"></i><span class="ts-chat-sub">Respondemos em poucos minutos</span></small></div>
      <button type="button" class="ts-chat-close" aria-label="Fechar chat">${ICON_X}</button>
    </header>
    <div class="ts-chat-body" aria-live="polite">
      <div class="ts-chat-msg admin intro"><p></p></div>
      <div class="ts-chat-list"></div>
      <div class="ts-chat-msg ia digitando" hidden><p><i></i><i></i><i></i></p></div>
      <p class="ts-chat-note" hidden></p>
      <button type="button" class="ts-chat-humano" hidden>Falar com um atendente</button>
    </div>
    <form class="ts-chat-form" novalidate>
      <div class="ts-chat-ident" hidden>
        <input name="nome" placeholder="Seu nome" autocomplete="name" maxlength="100" aria-label="Seu nome">
        <input name="email" type="email" placeholder="Seu e-mail (para a resposta)" autocomplete="email" maxlength="100" aria-label="Seu e-mail">
      </div>
      <div class="ts-chat-compose">
        <textarea name="texto" rows="1" maxlength="1000" placeholder="Escreva sua mensagem…" aria-label="Mensagem"></textarea>
        <button type="submit" class="ts-chat-send" aria-label="Enviar">${ICON_SEND}</button>
      </div>
      <p class="ts-chat-err" role="alert" hidden></p>
    </form>`;
  document.body.append(btn, painel);

  const $ = s => painel.querySelector(s);
  const lista = $('.ts-chat-list'), corpo = $('.ts-chat-body'), form = $('.ts-chat-form');
  const texto = form.elements.texto, badge = btn.querySelector('.ts-chat-badge');

  /* ---------- Posição: arrastar e grudar na borda ---------- */
  let pos = { lado: 'left', y: 1 };   // y: 0 = topo ... 1 = embaixo
  try { pos = { ...pos, ...JSON.parse(localStorage.getItem(POS_KEY) || '{}') }; } catch (_) { /* padrão */ }
  let atual = { x: 0, y: 0 };

  const limitesY = () => [MARGEM + 64, window.innerHeight - TAM - MARGEM];   // não fica atrás do cabeçalho
  function coordenadas() {
    const [min, max] = limitesY();
    return { x: pos.lado === 'left' ? MARGEM : window.innerWidth - TAM - MARGEM, y: min + (max - min) * pos.y };
  }
  function mover(x, y) {
    atual = { x, y };
    btn.style.transform = `translate3d(${x}px, ${y}px, 0)`;
  }
  function encaixar(animar = true) {
    btn.classList.toggle('snap', animar);
    const c = coordenadas();
    mover(c.x, c.y);
    btn.classList.toggle('lado-direito', pos.lado === 'right');
    posicionarPainel();
  }

  let arraste = null;
  btn.addEventListener('pointerdown', e => {
    if (e.button !== 0) return;
    btn.setPointerCapture(e.pointerId);
    arraste = { id: e.pointerId, x0: e.clientX, y0: e.clientY, bx: atual.x, by: atual.y, moveu: false, t: performance.now(), vx: 0, ult: { x: e.clientX, t: performance.now() } };
  });
  btn.addEventListener('pointermove', e => {
    if (!arraste || e.pointerId !== arraste.id) return;
    const dx = e.clientX - arraste.x0, dy = e.clientY - arraste.y0;
    if (!arraste.moveu && Math.hypot(dx, dy) < ARRASTE_MIN) return;
    if (!arraste.moveu) { arraste.moveu = true; btn.classList.remove('snap'); btn.classList.add('arrastando'); }
    const agora = performance.now();
    arraste.vx = (e.clientX - arraste.ult.x) / Math.max(1, agora - arraste.ult.t);   // px/ms, para o "arremesso"
    arraste.ult = { x: e.clientX, t: agora };
    const x = Math.min(Math.max(arraste.bx + dx, 4), window.innerWidth - TAM - 4);
    const y = Math.min(Math.max(arraste.by + dy, 4), window.innerHeight - TAM - 4);
    mover(x, y);
  });
  function soltar(e) {
    if (!arraste || e.pointerId !== arraste.id) return;
    const { moveu, vx } = arraste;
    arraste = null;
    btn.classList.remove('arrastando');
    if (!moveu) { alternar(); return; }
    // Gruda no lado mais perto; um "arremesso" rápido decide o lado pela direção do movimento.
    const centro = atual.x + TAM / 2;
    pos.lado = Math.abs(vx) > 0.6 ? (vx > 0 ? 'right' : 'left') : (centro < window.innerWidth / 2 ? 'left' : 'right');
    const [min, max] = limitesY();
    pos.y = Math.min(1, Math.max(0, (atual.y - min) / Math.max(1, max - min)));
    localStorage.setItem(POS_KEY, JSON.stringify(pos));
    encaixar(true);
  }
  btn.addEventListener('pointerup', soltar);
  btn.addEventListener('pointercancel', soltar);
  btn.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); alternar(); } });
  window.addEventListener('resize', () => encaixar(false));

  /** A janela abre do mesmo lado do botão, para cima ou para baixo dele conforme houver espaço. */
  function posicionarPainel() {
    if (painel.hidden) return;
    const celular = window.innerWidth < 520;
    painel.classList.toggle('celular', celular);
    btn.classList.toggle('escondido', celular);
    if (celular) { painel.style.cssText = ''; return; }
    const largura = Math.min(370, window.innerWidth - 2 * MARGEM);
    const altura = Math.min(540, window.innerHeight - 2 * MARGEM - 70);
    const c = coordenadas();
    const x = pos.lado === 'left' ? MARGEM : window.innerWidth - largura - MARGEM;
    const emCima = c.y + TAM / 2 > window.innerHeight / 2;
    let y = emCima ? c.y - altura - 12 : c.y + TAM + 12;
    y = Math.min(Math.max(y, MARGEM), window.innerHeight - altura - MARGEM);
    painel.style.cssText = `width:${largura}px;height:${altura}px;transform:translate(${x}px, ${y}px);transform-origin:${pos.lado === 'left' ? 'left' : 'right'} ${emCima ? 'bottom' : 'top'}`;
  }

  /* ---------- Conversa ---------- */
  let estado = { conversa: null, logado: false, nome: null, ultimoId: 0 };
  let timer = null;
  const horario = v => { const d = new Date(String(v).replace(' ', 'T')); return Number.isNaN(d.getTime()) ? '' : d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }); };

  /*
   * Escreve o texto e transforma em link só os endereços internos conhecidos da loja (lista fixa),
   * com um nome amigável: "produto.php?id=5" vira "ver produto". Tudo é montado com nós de texto
   * e <a> criados aqui, nunca com HTML vindo da mensagem.
   */
  const LINKS = /(produto\.php\?id=\d+|produtos\.php(?:\?[\w=&%-]*)?|monte-seu-pc\.php|minha-conta\.php|techshop-carrinho\.php|esqueci-senha\.php|institucional\.php\?p=[a-z]+)/g;
  const PAGINAS = { 'produtos.php': 'catálogo', 'monte-seu-pc.php': 'Monte seu PC', 'minha-conta.php': 'Minha conta', 'techshop-carrinho.php': 'carrinho', 'esqueci-senha.php': 'Esqueci minha senha' };
  const INSTITUCIONAL = { trocas: 'Trocas e devoluções', ajuda: 'Central de ajuda', privacidade: 'Política de privacidade', termos: 'Termos de uso', sobre: 'Sobre a TechShop' };
  function nomeDoLink(url) {
    if (url.startsWith('produto.php')) return 'ver produto';
    if (url.startsWith('institucional.php')) return INSTITUCIONAL[url.split('=')[1]] || 'saiba mais';
    return PAGINAS[url.split('?')[0]] || url;
  }
  function textoComLinks(el, texto) {
    let ultimo = 0;
    for (const m of texto.matchAll(LINKS)) {
      el.append(texto.slice(ultimo, m.index));
      const a = document.createElement('a');
      a.href = m[0];
      a.textContent = nomeDoLink(m[0]);
      el.append(a);
      ultimo = m.index + m[0].length;
    }
    el.append(texto.slice(ultimo));
  }

  function adicionar(m) {
    if (m.id <= estado.ultimoId) return;
    estado.ultimoId = m.id;
    const el = document.createElement('div');
    el.className = 'ts-chat-msg ' + m.autor;
    const p = document.createElement('p');
    if (m.autor === 'cliente') p.textContent = m.texto;   // texto puro: nada de HTML vindo do usuário
    else textoComLinks(p, m.texto);                       // respostas da loja/IA: endereços da loja viram links
    const t = document.createElement('time');
    t.textContent = ({ admin: 'Suporte · ', ia: 'Assistente IA · ' }[m.autor] || '') + horario(m.criado_em);
    el.append(p, t);
    lista.append(el);
  }
  const rolarParaFim = () => { corpo.scrollTop = corpo.scrollHeight; };

  function atualizarTela() {
    $('.intro p').textContent = `Olá${estado.nome ? ', ' + estado.nome : ''}! 👋 Como podemos ajudar? Tire dúvidas sobre produtos, montagem do PC ou o seu pedido.`;
    const encerrada = estado.conversa?.status === 'encerrada';
    const nota = $('.ts-chat-note');
    nota.hidden = !encerrada;
    nota.textContent = encerrada ? 'Esta conversa foi encerrada pelo atendimento. Mande uma nova mensagem para abrir outra.' : '';
    // Visitante sem conversa aberta informa nome e e-mail antes da primeira mensagem
    $('.ts-chat-ident').hidden = estado.logado || (estado.conversa && !encerrada);
    // Assistente de IA: aviso no cabeçalho e botão para chamar uma pessoa
    const comIa = estado.ia && (!estado.conversa || encerrada || estado.conversa.atendimento === 'ia');
    $('.ts-chat-sub').textContent = comIa ? 'Assistente com IA · atendente quando precisar' : 'Respondemos em poucos minutos';
    $('.ts-chat-humano').hidden = !(estado.ia && estado.conversa && !encerrada && estado.conversa.atendimento === 'ia');
  }

  /** Pede ao servidor a resposta do assistente de IA (mostra "digitando…" enquanto espera). */
  async function respostaIa() {
    const digitando = $('.digitando');
    digitando.hidden = false;
    lista.after(digitando);
    rolarParaFim();
    try {
      const d = await tsRequest('dados-chat.php', { method: 'POST', body: JSON.stringify({ acao: 'responder' }) });
      d.mensagens.forEach(adicionar);
      if (estado.conversa) estado.conversa.atendimento = d.atendimento;
    } catch (_) { /* a mensagem chega pela atualização automática */ }
    finally {
      digitando.hidden = true;
      rolarParaFim();
      atualizarTela();
    }
  }

  $('.ts-chat-humano').addEventListener('click', async () => {
    const b = $('.ts-chat-humano');
    b.disabled = true;
    try {
      const d = await tsRequest('dados-chat.php', { method: 'POST', body: JSON.stringify({ acao: 'humano' }) });
      d.mensagens.forEach(adicionar);
      if (estado.conversa) estado.conversa.atendimento = d.atendimento;
      rolarParaFim();
      atualizarTela();
    } catch (err) {
      $('.ts-chat-err').hidden = false;
      $('.ts-chat-err').textContent = err.message;
    } finally { b.disabled = false; }
  });

  async function buscar(marcarLido) {
    try {
      const d = await tsRequest(`dados-chat.php?desde=${estado.ultimoId}${marcarLido ? '&lido=1' : ''}`);
      if (d.conversa && estado.conversa && d.conversa.id !== estado.conversa.id) { lista.replaceChildren(); estado.ultimoId = 0; }
      Object.assign(estado, { conversa: d.conversa, logado: d.logado, nome: d.nome, ia: d.ia });
      const novas = d.mensagens.filter(m => m.id > estado.ultimoId);
      const estavaNoFim = corpo.scrollHeight - corpo.scrollTop - corpo.clientHeight < 40;
      novas.forEach(adicionar);
      if (novas.length && (estavaNoFim || marcarLido)) rolarParaFim();
      const naoLidas = painel.hidden ? d.nao_lidas : 0;
      badge.hidden = !naoLidas;
      badge.textContent = naoLidas > 9 ? '9+' : naoLidas;
      if (naoLidas && novas.some(m => m.autor !== 'cliente')) { btn.classList.remove('pulo'); void btn.offsetWidth; btn.classList.add('pulo'); }
      atualizarTela();
    } catch (_) { /* sem conexão agora: tenta de novo na próxima volta */ }
  }
  function agendar() {
    clearTimeout(timer);
    // Fechado e sem conversa: nada pode chegar, então não consulta o servidor.
    if (painel.hidden && !estado.conversa) return;
    timer = setTimeout(async () => { if (!document.hidden) await buscar(!painel.hidden); agendar(); }, painel.hidden ? POLL_FECHADO : POLL_ABERTO);
  }

  function abrir() {
    painel.hidden = false;
    btn.classList.add('aberto');
    btn.setAttribute('aria-label', 'Fechar chat');
    btn.setAttribute('aria-expanded', 'true');
    sessionStorage.setItem(ABERTO_KEY, '1');
    badge.hidden = true;
    posicionarPainel();
    requestAnimationFrame(() => painel.classList.add('visivel'));
    buscar(true).then(() => { rolarParaFim(); agendar(); });
    setTimeout(() => (($('.ts-chat-ident').hidden ? texto : form.elements.nome).focus({ preventScroll: true })), 150);
  }
  function fechar() {
    painel.classList.remove('visivel');
    btn.classList.remove('aberto', 'escondido');
    btn.setAttribute('aria-label', 'Abrir chat com o suporte');
    btn.setAttribute('aria-expanded', 'false');
    sessionStorage.removeItem(ABERTO_KEY);
    setTimeout(() => { painel.hidden = true; }, 180);
    agendar();
  }
  const alternar = () => (painel.hidden ? abrir() : fechar());
  $('.ts-chat-close').addEventListener('click', () => { fechar(); btn.focus(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !painel.hidden) fechar(); });

  // Campo de texto cresce com o conteúdo; Enter envia e Shift+Enter quebra linha
  texto.addEventListener('input', () => { texto.style.height = 'auto'; texto.style.height = Math.min(texto.scrollHeight, 120) + 'px'; });
  texto.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });

  form.addEventListener('submit', async e => {
    e.preventDefault();
    const erro = $('.ts-chat-err');
    const msg = texto.value.trim();
    if (!msg) return;
    const corpoReq = { texto: msg, pagina: location.pathname.split('/').pop() + location.search };
    if (!$('.ts-chat-ident').hidden) {
      corpoReq.nome = form.elements.nome.value.trim();
      corpoReq.email = form.elements.email.value.trim();
      if (corpoReq.nome.length < 2) { erro.hidden = false; erro.textContent = 'Informe seu nome.'; form.elements.nome.focus(); return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(corpoReq.email)) { erro.hidden = false; erro.textContent = 'Informe um e-mail válido para a resposta.'; form.elements.email.focus(); return; }
    }
    const enviar = $('.ts-chat-send');
    enviar.disabled = true;
    erro.hidden = true;
    try {
      const d = await tsRequest('dados-chat.php', { method: 'POST', body: JSON.stringify(corpoReq) });
      if (estado.conversa && d.conversa.id !== estado.conversa.id) { lista.replaceChildren(); estado.ultimoId = 0; }
      estado.conversa = d.conversa;
      if (!estado.nome && corpoReq.nome) estado.nome = corpoReq.nome.split(' ')[0];
      adicionar(d.mensagem);
      texto.value = '';
      texto.style.height = 'auto';
      rolarParaFim();
      atualizarTela();
      if (d.ia_pendente) await respostaIa();   // o assistente de IA responde em seguida
      agendar();
    } catch (err) {
      erro.hidden = false;
      erro.textContent = err.message;
    } finally {
      enviar.disabled = false;
      texto.focus();
    }
  });

  /* ---------- Início ---------- */
  encaixar(false);
  requestAnimationFrame(() => btn.classList.add('pronto'));
  if (sessionStorage.getItem(ABERTO_KEY)) abrir();
  else buscar(false).then(agendar);
})();
