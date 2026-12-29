/*
 * Monte seu PC.
 * As especificações vêm do campo "Compatibilidade" de cada produto (ex.: socket=AM4;ram=DDR4;form=ATX;watt=65),
 * que o PHP coloca nos atributos data-* de cada <option>.
 */

/* ===================== Regras de compatibilidade (funções puras, testadas em tests/pc-builder.test.js) ===================== */

const PCB_FORMATOS = { itx: 1, matx: 2, atx: 3 };   // um gabinete aceita placas do mesmo tamanho ou menores
const PCB_MARGEM_FONTE = 1.25;                       // 25% de folga na potência da fonte
const PCB_CONSUMO_PLACA_PADRAO = 100;                // placa-mãe + memória + SSD + ventoinhas quando a placa não informa

function pcbFormato(v) {
  const f = String(v || '').toLowerCase().replace(/[^a-z]/g, '').replace('mini', '').replace('micro', 'm');
  return PCB_FORMATOS[f] ? f : null;
}

/** Potência mínima recomendada (W) para as peças escolhidas. 0 = ainda não dá para calcular. */
function pcbPotenciaRecomendada(p) {
  if (!p.cpu && !p.gpu) return 0;
  const consumo = Number(p.cpu?.watt || 0) + Number(p.gpu?.watt || 0) + Number(p.motherboard?.watt || PCB_CONSUMO_PLACA_PADRAO);
  return Math.ceil(consumo * PCB_MARGEM_FONTE / 50) * 50;   // arredonda para cima, de 50 em 50 W
}

/**
 * Verifica a montagem. p = { cpu, motherboard, ram, gpu, storage, psu, case }, cada um com as specs
 * (socket, ram, form, watt) ou null. Retorna { problemas: [{msg, partes}], avisos: [texto], potencia }.
 * Peças sem a especificação não geram alerta.
 */
function pcbVerificar(p) {
  const problemas = [];
  const avisos = [];
  const { cpu, motherboard: mb, ram, gpu, psu } = p;
  const gab = p.case;

  if (cpu?.socket && mb?.socket && cpu.socket.toUpperCase() !== mb.socket.toUpperCase()) {
    problemas.push({ msg: `Processador (${cpu.socket}) e placa-mãe (${mb.socket}) têm soquetes diferentes.`, partes: ['cpu', 'motherboard'] });
  }
  if (mb?.ram && ram?.ram && mb.ram.toUpperCase() !== ram.ram.toUpperCase()) {
    problemas.push({ msg: `A placa-mãe usa memória ${mb.ram}, mas a memória escolhida é ${ram.ram}.`, partes: ['motherboard', 'ram'] });
  }
  const fMb = pcbFormato(mb?.form), fGab = pcbFormato(gab?.form);
  if (fMb && fGab && PCB_FORMATOS[fMb] > PCB_FORMATOS[fGab]) {
    problemas.push({ msg: `A placa-mãe (${mb.form}) é maior do que o gabinete aceita (${gab.form}).`, partes: ['motherboard', 'case'] });
  }
  const potencia = pcbPotenciaRecomendada(p);
  if (psu?.watt && potencia && Number(psu.watt) < potencia) {
    problemas.push({ msg: `Fonte fraca: esta montagem pede pelo menos ${potencia}W (com margem de segurança), mas a fonte tem ${psu.watt}W.`, partes: ['psu'] });
  }
  if (cpu && !gpu) avisos.push('Sem placa de vídeo dedicada: confira se o processador tem vídeo integrado (os Intel com "F" no nome e a maioria dos Ryzen 5000 não têm).');
  return { problemas, avisos, potencia };
}


/* ===================== Tela ===================== */

if (typeof document !== 'undefined') document.addEventListener('DOMContentLoaded', () => {
  const ids = ['cpu', 'motherboard', 'ram', 'gpu', 'storage', 'psu', 'case'];
  const labels = { cpu: 'Processador', motherboard: 'Placa-mãe', ram: 'Memória RAM', gpu: 'Placa de vídeo', storage: 'Armazenamento', psu: 'Fonte', case: 'Gabinete' };
  const required = ['cpu', 'motherboard', 'ram', 'storage', 'psu', 'case'];
  const selects = Object.fromEntries(ids.map(id => [id, document.getElementById(id + 'Select')]));
  const el = id => document.getElementById(id);
  const money = n => Number(n).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

  const option = id => { const s = selects[id]; return s && s.selectedIndex > 0 ? s.options[s.selectedIndex] : null; };
  const specs = opt => opt ? { ...opt.dataset } : null;
  const escolhidas = (troca = {}) => Object.fromEntries(ids.map(id => [id, id in troca ? troca[id] : specs(option(id))]));

  function toast(msg) {
    const t = el('toast');
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => t.classList.remove('show'), 2800);
  }

  /** Marca com ⚠ as opções que gerariam incompatibilidade de soquete, memória ou formato com o que já foi escolhido. */
  function marcarOpcoes() {
    ids.forEach(id => {
      [...selects[id].options].forEach(opt => {
        if (!opt.value) return;
        const { problemas } = pcbVerificar(escolhidas({ [id]: specs(opt), psu: null }));
        const ruim = problemas.some(pr => pr.partes.includes(id));
        const base = `${opt.dataset.label} — ${money(opt.dataset.price)}${opt.disabled ? ' (esgotado)' : ''}`;
        opt.textContent = (ruim ? '⚠ ' : '') + base;
      });
    });
  }

  function sugestaoFonte(potencia) {
    const box = el('powerBox');
    if (!potencia) { box.hidden = true; return; }
    const psu = option('psu');
    const ok = psu && Number(psu.dataset.watt) >= potencia;
    box.hidden = false;
    box.className = 'power-box ' + (ok ? 'good' : 'warn');
    box.replaceChildren(tsEl('span', '', `⚡ Potência recomendada: ${potencia}W`));
    if (!ok) {
      const melhor = [...selects.psu.options].find(o => o.value && !o.disabled && Number(o.dataset.watt) >= potencia);
      if (melhor) {
        const b = tsEl('button', 'link-btn', `Usar ${melhor.dataset.label} (${money(melhor.dataset.price)})`);
        b.type = 'button';
        b.addEventListener('click', () => { selects.psu.value = melhor.value; render(); });
        box.append(b);
      } else {
        box.append(tsEl('small', '', 'Nenhuma fonte em estoque atende essa potência.'));
      }
    }
  }

  function render() {
    const count = ids.filter(option).length;
    const total = ids.reduce((sum, id) => sum + (option(id) ? Number(option(id).dataset.price) : 0), 0);
    const full = required.every(option);
    el('progressBar').style.width = (count / ids.length * 100) + '%';
    el('progressText').textContent = `${count} de ${ids.length} componentes selecionados`;
    el('totalPrice').textContent = money(total);

    const lines = ids.filter(option).map(id => {
      const o = option(id);
      const line = tsEl('div', 'selected-line');
      const left = tsEl('div');
      left.append(tsEl('small', '', labels[id]), tsEl('strong', '', o.dataset.label));
      line.append(left, tsEl('b', '', money(o.dataset.price)));
      return line;
    });
    el('selectedParts').replaceChildren(...(lines.length ? lines : [tsEl('div', 'empty-summary', 'Selecione as peças ao lado para começar sua montagem.')]));

    const { problemas, avisos, potencia } = pcbVerificar(escolhidas());
    const ruins = new Set(problemas.flatMap(p => p.partes));
    document.querySelectorAll('.part-card').forEach(card => card.classList.toggle('invalid', ruins.has(card.dataset.part)));
    el('alerts').replaceChildren(
      ...problemas.map(p => tsEl('div', 'alert', '⚠ ' + p.msg)),
      ...avisos.map(a => tsEl('div', 'alert info', 'ℹ ' + a))
    );

    const box = el('compatibilityBox');
    const top = el('compatibilityTop');
    const [icon, titulo, texto, estado, cor] = problemas.length
      ? ['!', 'Atenção à compatibilidade', problemas.length === 1 ? problemas[0].msg : `${problemas.length} problemas encontrados. Veja os avisos ao lado.`, 'bad', '#fb923c']
      : full
        ? ['✓', 'Configuração compatível', 'Os componentes escolhidos são compatíveis entre si.', 'good', '#34d399']
        : ['✓', 'Compatibilidade', 'Continue escolhendo os componentes para validar a montagem.', 'waiting', ''];
    box.className = 'compatibility-box' + (estado === 'waiting' ? '' : ' ' + estado);
    box.querySelector('.compatibility-icon').textContent = icon;
    box.querySelector('strong').textContent = titulo;
    box.querySelector('p').textContent = texto;
    top.textContent = '● ' + (problemas.length ? 'Há incompatibilidades' : full ? 'Configuração compatível' : 'Aguardando componentes');
    top.style.color = cor;
    el('buildStatus').className = 'status-dot ' + estado;

    sugestaoFonte(potencia);
    marcarOpcoes();
    el('addBuild').disabled = !full || problemas.length > 0;
    el('addBuild').title = !full ? 'Escolha todas as peças obrigatórias' : problemas.length ? 'Resolva as incompatibilidades' : '';

    // Mantém a montagem no endereço da página, para poder compartilhar ou voltar depois
    const params = new URLSearchParams();
    ids.forEach(id => { if (option(id)) params.set(id, option(id).value); });
    history.replaceState(null, '', location.pathname + (params.toString() ? '?' + params : ''));
  }

  // Carrega uma montagem compartilhada (monte-seu-pc.php?cpu=1&motherboard=7...)
  const url = new URLSearchParams(location.search);
  ids.forEach(id => {
    const v = url.get(id);
    if (v && [...selects[id].options].some(o => o.value === v && !o.disabled)) selects[id].value = v;
  });

  ids.forEach(id => selects[id].addEventListener('change', render));
  el('clearBuild').addEventListener('click', () => { ids.forEach(id => { selects[id].selectedIndex = 0; }); render(); toast('Montagem limpa.'); });

  el('addBuild').addEventListener('click', async () => {
    const button = el('addBuild');
    if (button.disabled) return;
    const itens = ids.filter(option).map(id => ({ produto_id: Number(option(id).value), quantidade: 1 }));
    // A montagem vai junto: no carrinho as peças aparecem agrupadas num "PC montado" (e dá para voltar e editar).
    const montagem = ids.filter(option).map(id => `${id}=${option(id).value}`).join('&');
    const original = button.textContent;
    button.disabled = true;
    button.textContent = 'Adicionando…';
    try {
      // Uma requisição só: ou todas as peças entram no carrinho, ou nenhuma.
      await tsRequest('dados-carrinho.php', { method: 'POST', body: JSON.stringify({ itens, montagem }) });
      await tsRefreshCartCount();
      toast('Montagem adicionada ao carrinho!');
      setTimeout(() => { location.href = 'techshop-carrinho.php'; }, 1000);
    } catch (e) {
      if (e.status === 401) { toast('Entre na sua conta para adicionar ao carrinho.'); setTimeout(tsGoLogin, 1300); return; }
      toast(e.message);
    } finally {
      button.textContent = original;
      render();
    }
  });

  /**
   * Resumo da montagem em texto (peças, preços, total e compatibilidade), para colar onde quiser.
   */
  function textoMontagem() {
    const pecas = ids.filter(option);
    const total = pecas.reduce((s, id) => s + Number(option(id).dataset.price), 0);
    const { problemas, potencia } = pcbVerificar(escolhidas());
    const completa = required.every(option);
    const linhas = [
      '🖥️ Minha montagem de PC — TechShop',
      '',
      ...pecas.map(id => `▪️ ${labels[id]}: ${option(id).dataset.label} — ${money(option(id).dataset.price)}`),
      '',
      `💰 Total: ${money(total)}`,
    ];
    if (problemas.length) linhas.push('⚠️ Atenção: ' + problemas.map(p => p.msg).join(' '));
    else if (completa) linhas.push('✅ Configuração compatível' + (potencia ? ` (fonte recomendada: ${potencia}W)` : ''));
    else linhas.push(`🛠️ Montagem em andamento (${pecas.length} de ${ids.length} peças)`);
    return linhas.join('\n');
  }

  /** Copia texto (com plano B para navegadores sem a API de área de transferência). */
  async function copiar(texto) {
    try { await navigator.clipboard.writeText(texto); return true; } catch (_) { /* tenta o jeito antigo */ }
    const area = Object.assign(document.createElement('textarea'), { value: texto });
    area.style.cssText = 'position:fixed;opacity:0';
    document.body.append(area);
    area.select();
    const ok = document.execCommand('copy');
    area.remove();
    return ok;
  }

  el('shareBuild').addEventListener('click', async () => {
    if (!ids.some(option)) { toast('Escolha pelo menos uma peça.'); return; }
    if (await copiar(textoMontagem())) toast('Resumo copiado!');
    else prompt('Copie o resumo da sua montagem:', textoMontagem().replace(/\n/g, ' | '));
  });

  render();
});
