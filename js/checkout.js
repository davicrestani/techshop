// Checkout: máscaras, validação de CPF, busca de endereço pelo CEP (ViaCEP) e envio do pedido para dados-pedido.php.
const $ = id => document.getElementById(id);
const digits = v => String(v || '').replace(/\D/g, '');
let subtotal = 0;
let desconto = 0;

const masks = {
  cpf: v => digits(v).slice(0, 11).replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2'),
  cep: v => digits(v).slice(0, 8).replace(/(\d{5})(\d)/, '$1-$2'),
  telefone: v => {
    const d = digits(v).slice(0, 11);
    if (d.length <= 2) return d.length ? '(' + d : '';
    if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`;
    if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`;
    return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
  }
};

/** Mesmo cálculo de config/validacao.php (dígitos verificadores). */
function cpfValido(cpf) {
  const c = digits(cpf);
  if (c.length !== 11 || /^(\d)\1{10}$/.test(c)) return false;
  for (let t = 9; t < 11; t++) {
    let soma = 0;
    for (let i = 0; i < t; i++) soma += Number(c[i]) * ((t + 1) - i);
    if (Number(c[t]) !== ((10 * soma) % 11) % 10) return false;
  }
  return true;
}

function setError(input, message) {
  const field = input.closest('.field') || input.closest('.shipping-options');
  field?.classList.toggle('invalid', !!message);
  let el = field?.querySelector('.error');
  if (message && field && !el) { el = tsEl('small', 'error'); field.appendChild(el); }
  if (el) el.textContent = message || '';
  input.setAttribute('aria-invalid', message ? 'true' : 'false');
}

function validate(form) {
  const f = form.elements;
  const checks = [
    [f.nome, f.nome.value.trim().split(/\s+/).length >= 2 || 'Informe nome e sobrenome.'],
    [f.email, /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.email.value.trim()) || 'E-mail inválido.'],
    [f.cpf, cpfValido(f.cpf.value) || 'CPF inválido.'],
    [f.telefone, [10, 11].includes(digits(f.telefone.value).length) || 'Telefone com DDD inválido.'],
    [f.cep, digits(f.cep.value).length === 8 || 'CEP inválido.'],
    [f.estado, !!f.estado.value || 'Escolha o estado.'],
    [f.cidade, !!f.cidade.value.trim() || 'Informe a cidade.'],
    [f.bairro, !!f.bairro.value.trim() || 'Informe o bairro.'],
    [f.rua, !!f.rua.value.trim() || 'Informe a rua.'],
    [f.numero, !!f.numero.value.trim() || 'Informe o número (ou S/N).'],
  ];
  let first = null;
  checks.forEach(([input, result]) => {
    setError(input, result === true ? '' : result);
    if (result !== true && !first) first = input;
  });
  // Entrega e pagamento: um botão de opção de cada grupo precisa estar marcado
  ['entrega', 'pagamento'].forEach(nome => {
    const marcado = form.querySelector(`input[name=${nome}]:checked`);
    form.querySelector(`input[name=${nome}]`).closest('.shipping-options').classList.toggle('invalid', !marcado);
    if (!marcado && !first) first = form.querySelector(`input[name=${nome}]`);
  });
  return first;
}

async function buscarCep() {
  const cep = digits($('cep').value);
  const hint = $('cepHint');
  if (cep.length !== 8) return;
  hint.textContent = 'Buscando endereço…';
  try {
    const r = await fetch(`https://viacep.com.br/ws/${cep}/json/`);
    const d = await r.json();
    if (d.erro) { hint.textContent = 'CEP não encontrado. Preencha o endereço manualmente.'; return; }
    $('estado').value = d.uf || '';
    $('cidade').value = d.localidade || '';
    if (d.bairro) $('bairro').value = d.bairro;
    if (d.logradouro) $('rua').value = d.logradouro;
    hint.textContent = 'Endereço encontrado. Confira e informe o número.';
    $('numero').focus();
  } catch (_) {
    hint.textContent = 'Não foi possível buscar o CEP agora. Preencha o endereço manualmente.';
  }
}

function updateTotals() {
  const ship = document.querySelector('input[name=entrega]:checked');
  const frete = ship ? Number(ship.dataset.valor) : null;
  $('shipping').textContent = frete === null ? 'Escolha a entrega' : tsMoney(frete);
  $('total').textContent = tsMoney(subtotal - desconto + (frete || 0));
}

async function loadCart() {
  const data = await tsRequest('dados-carrinho.php');
  const items = data.itens || [];
  if (!items.length) {
    $('items').replaceChildren(tsEl('li', '', 'Seu carrinho está vazio.'));
    $('submitBtn').disabled = true;
    throw new Error('Adicione produtos ao carrinho antes de finalizar.');
  }
  // Peças do Monte seu PC aparecem juntas: "PC montado (7 peças)", com os nomes embaixo
  const grupos = new Map();
  const linhas = [];
  items.forEach(i => {
    if (!i.montagem) { linhas.push(i); return; }
    if (!grupos.has(i.montagem)) { grupos.set(i.montagem, []); linhas.push(grupos.get(i.montagem)); }
    grupos.get(i.montagem).push(i);
  });
  let n = 0;
  $('items').replaceChildren(...linhas.map(l => {
    const li = tsEl('li');
    if (!Array.isArray(l)) { li.append(tsEl('span', '', `${l.quantidade} × ${l.nome}`), tsEl('b', '', tsMoney(l.subtotal))); return li; }
    li.className = 'build-line';
    const nome = tsEl('span');
    const pecas = l.reduce((s, i) => s + Number(i.quantidade), 0);
    nome.append(tsEl('strong', '', `🖥️ PC montado${grupos.size > 1 ? ' ' + (++n) : ''} (${pecas} peças)`), tsEl('small', '', l.slice().reverse().map(i => i.nome).join(' · ')));
    li.append(nome, tsEl('b', '', tsMoney(l.reduce((s, i) => s + Number(i.subtotal), 0))));
    return li;
  }));
  subtotal = Number(data.subtotal);
  desconto = Number(data.desconto || 0);
  $('subtotal').textContent = tsMoney(subtotal);
  $('discountLine').hidden = !desconto;
  $('discount').textContent = '− ' + tsMoney(desconto);
  $('cupomCode').textContent = data.cupom?.ok ? `(${data.cupom.codigo})` : '';
  if (items.some(i => !i.disponivel)) {
    $('submitBtn').disabled = true;
    throw new Error('Há itens sem estoque suficiente. Volte ao carrinho para ajustar.');
  }
  updateTotals();
}

document.addEventListener('DOMContentLoaded', () => {
  const form = $('checkoutForm');
  Object.keys(masks).forEach(id => {
    const input = $(id);
    input.value = masks[id](input.value);
    input.addEventListener('input', () => { input.value = masks[id](input.value); });
  });
  $('cep').addEventListener('input', () => { if (digits($('cep').value).length === 8) buscarCep(); });
  form.querySelectorAll('input[name=entrega], input[name=pagamento]').forEach(r => r.addEventListener('change', () => {
    r.closest('.shipping-options').classList.remove('invalid');
    updateTotals();
  }));
  form.querySelectorAll('input, select').forEach(el => el.addEventListener('blur', () => {
    if (el.getAttribute('aria-invalid') === 'true') validate(form);
  }));

  const msg = $('message');
  const button = $('submitBtn');

  /** Envia o pedido (dados de entrega + forma de pagamento). */
  async function enviarPedido() {
    const first = validate(form);
    if (first) { first.focus(); msg.className = 'message'; msg.textContent = 'Confira os campos destacados.'; throw new Error('formulário inválido'); }
    button.disabled = true;
    msg.className = 'message';
    msg.textContent = 'Reservando seus produtos e registrando o pedido…';
    const corpo = Object.fromEntries(new FormData(form).entries());
    try {
      const out = await tsRequest('dados-pedido.php', { method: 'POST', body: JSON.stringify(corpo) });
      msg.className = 'message ok';
      msg.textContent = out.status_pagamento === 'aprovado' ? 'Pagamento aprovado!' : 'Pedido registrado!';
      location.href = out.redirect;
    } catch (error) {
      msg.className = 'message';
      msg.textContent = error.message;
      if (error.data?.erros) Object.entries(error.data.erros).forEach(([k, m]) => { if (form.elements[k] && form.elements[k].focus) setError(form.elements[k], m); });
      button.disabled = false;
      throw error;
    }
  }

  loadCart().catch(error => { msg.textContent = error.message; });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    enviarPedido().catch(() => {});
  });
});
