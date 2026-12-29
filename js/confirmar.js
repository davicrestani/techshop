// Janela de confirmação no visual da TechShop, no lugar do confirm() do navegador.
// Usada pela loja (carregada no rodapé) e pelo painel administrativo.
//
//   const ok = await tsConfirmar({
//     titulo: 'Excluir cupom?',             // pergunta curta
//     texto: 'Pedidos que já usaram...',    // explicação (texto simples)
//     confirmar: 'Excluir',                 // botão de confirmar
//     cancelar: 'Voltar',                   // botão de cancelar
//     tipo: 'perigo',                       // 'perigo' (vermelho), 'normal' (azul) ou 'aviso' (laranja)
//     icone: 'lixeira',                     // 'lixeira', 'sair', 'alerta', 'ok' ou 'etiqueta'
//     acao: async () => { ... },            // opcional: roda com o botão em "carregando"
//     carregando: 'Excluindo…'              // texto do botão enquanto a ação roda
//   });
//
// Devolve true (confirmou) ou false (cancelou, Esc ou clique fora). Se a "acao" falhar,
// a janela fecha e o erro é repassado para quem chamou tratar.
(function () {
  const ICONES = {
    sair: '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 16l-4-4 4-4M6 12h10"/>',
    lixeira: '<path d="M4 7h16"/><path d="M10 11v6M14 11v6"/><path d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12"/><path d="M9 7V4h6v3"/>',
    alerta: '<path d="M10.3 4.2 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.2a2 2 0 0 0-3.4 0z"/><path d="M12 9.5v4M12 17v.01"/>',
    ok: '<circle cx="12" cy="12" r="9"/><path d="m8 12.2 2.8 2.8L16 9.5"/>',
    etiqueta: '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>'
  };
  let raiz, titulo, texto, icone, btnSim, btnNao, resolver = null, rejeitar = null, focoAnterior = null, ocupado = false;

  function montar() {
    raiz = document.createElement('div');
    raiz.className = 'ts-confirm';
    raiz.hidden = true;
    raiz.setAttribute('role', 'alertdialog');
    raiz.setAttribute('aria-modal', 'true');
    raiz.setAttribute('aria-labelledby', 'tsConfirmTitulo');
    raiz.setAttribute('aria-describedby', 'tsConfirmTexto');
    raiz.innerHTML =
      '<div class="ts-confirm-card">' +
        '<span class="ts-confirm-icone" aria-hidden="true"><svg viewBox="0 0 24 24"></svg></span>' +
        '<h2 id="tsConfirmTitulo"></h2>' +
        '<p id="tsConfirmTexto"></p>' +
        '<div class="ts-confirm-acoes">' +
          '<button type="button" class="ts-confirm-nao"></button>' +
          '<button type="button" class="ts-confirm-sim"></button>' +
        '</div>' +
      '</div>';
    document.body.appendChild(raiz);
    titulo = raiz.querySelector('h2');
    texto = raiz.querySelector('p');
    icone = raiz.querySelector('svg');
    btnSim = raiz.querySelector('.ts-confirm-sim');
    btnNao = raiz.querySelector('.ts-confirm-nao');
    btnNao.addEventListener('click', () => fechar(false));
    btnSim.addEventListener('click', confirmar);
    raiz.addEventListener('click', e => { if (e.target === raiz) fechar(false); });
  }

  // Captura: o Esc fecha só esta janela (e não a janela do painel que estiver embaixo)
  function teclado(e) {
    if (raiz.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); fechar(false); return; }
    if (e.key === 'Tab') {   // mantém o foco dentro da janela
      e.preventDefault();
      (document.activeElement === btnSim ? btnNao : btnSim).focus();
    }
  }

  async function confirmar() {
    if (ocupado) return;
    if (!acaoAtual) { fechar(true); return; }
    ocupado = true;
    const original = btnSim.innerHTML;
    btnSim.disabled = true; btnNao.disabled = true;
    btnSim.textContent = carregandoAtual || 'Aguarde…';
    try {
      await acaoAtual();
      fechar(true);
    } catch (erro) {
      const r = rejeitar;
      fechar(null);
      if (r) r(erro);
    } finally {
      btnSim.innerHTML = original; btnSim.disabled = false; btnNao.disabled = false; ocupado = false;
    }
  }

  let acaoAtual = null, carregandoAtual = '';
  function fechar(valor) {
    if (ocupado && valor === false) return;   // não cancela no meio da ação
    raiz.classList.remove('aberta');
    document.removeEventListener('keydown', teclado, true);
    setTimeout(() => { if (!raiz.classList.contains('aberta')) raiz.hidden = true; }, 160);
    const r = resolver;
    resolver = null; rejeitar = null; acaoAtual = null;
    if (focoAnterior && document.contains(focoAnterior)) focoAnterior.focus({ preventScroll: true });
    if (r && valor !== null) r(valor);
  }

  window.tsConfirmar = function (opcoes = {}) {
    if (!raiz) montar();
    if (resolver) fechar(false);   // só uma pergunta por vez
    const tipo = ['perigo', 'normal', 'aviso'].includes(opcoes.tipo) ? opcoes.tipo : 'perigo';
    raiz.dataset.tipo = tipo;
    titulo.textContent = opcoes.titulo || 'Tem certeza?';
    texto.textContent = opcoes.texto || '';
    texto.hidden = !opcoes.texto;
    icone.innerHTML = ICONES[opcoes.icone] || ICONES.alerta;
    btnNao.textContent = opcoes.cancelar || 'Cancelar';
    btnSim.innerHTML = (opcoes.iconeNoBotao ? '<svg viewBox="0 0 24 24" aria-hidden="true">' + (ICONES[opcoes.icone] || '') + '</svg>' : '') +
      '<span></span>';
    btnSim.querySelector('span').textContent = opcoes.confirmar || 'Confirmar';
    acaoAtual = typeof opcoes.acao === 'function' ? opcoes.acao : null;
    carregandoAtual = opcoes.carregando || '';
    focoAnterior = document.activeElement;
    raiz.hidden = false;
    requestAnimationFrame(() => raiz.classList.add('aberta'));
    document.addEventListener('keydown', teclado, true);
    btnNao.focus({ preventScroll: true });   // o foco começa em "cancelar": um Enter sem querer não confirma
    return new Promise((ok, falha) => { resolver = ok; rejeitar = falha; });
  };
})();
