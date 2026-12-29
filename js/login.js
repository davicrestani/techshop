// Tela de login/cadastro.
const card = document.querySelector('.auth-card');
const tabs = { login: document.querySelector('#tab-login'), register: document.querySelector('#tab-register') };
const panels = { login: document.querySelector('#painel-login'), register: document.querySelector('#painel-register') };

// ---------- Abas Entrar / Criar conta ----------
function showTab(name, focusTab = false) {
  const other = name === 'login' ? 'register' : 'login';
  card?.classList.toggle('is-register', name === 'register');
  tabs[name].setAttribute('aria-selected', 'true');
  tabs[name].removeAttribute('tabindex');
  tabs[other].setAttribute('aria-selected', 'false');
  tabs[other].setAttribute('tabindex', '-1');
  panels[name].hidden = false;
  panels[other].hidden = true;
  if (focusTab) tabs[name].focus();
  else panels[name].querySelector('input:not([type=hidden])')?.focus({ preventScroll: true });
  // Mantém o endereço coerente (login.php?cadastro=1 abre direto no cadastro)
  const url = new URL(window.location.href);
  if (name === 'register') url.searchParams.set('cadastro', '1'); else url.searchParams.delete('cadastro');
  history.replaceState(null, '', url);
}
document.querySelectorAll('.register-btn').forEach(b => b.addEventListener('click', () => showTab('register')));
document.querySelectorAll('.login-btn').forEach(b => b.addEventListener('click', () => showTab('login')));
document.querySelector('.auth-tabs')?.addEventListener('keydown', event => {
  if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
  event.preventDefault();
  const atual = tabs.login.getAttribute('aria-selected') === 'true' ? 'login' : 'register';
  const destino = event.key === 'Home' ? 'login' : event.key === 'End' ? 'register' : (atual === 'login' ? 'register' : 'login');
  showTab(destino, true);
});

// ---------- Mostrar/ocultar senha e aviso de Caps Lock ----------
document.querySelectorAll('.toggle-pass').forEach(btn => {
  const input = btn.parentElement.querySelector('input');
  input.classList.add('has-toggle');
  btn.addEventListener('click', () => {
    const mostrar = input.type === 'password';
    input.type = mostrar ? 'text' : 'password';
    btn.setAttribute('aria-pressed', String(mostrar));
    btn.setAttribute('aria-label', mostrar ? 'Ocultar senha' : 'Mostrar senha');
    input.focus();
  });
});
document.querySelectorAll('.field').forEach(field => {
  const aviso = field.querySelector('.caps-warn');
  const input = field.querySelector('input');
  if (!aviso || !input) return;
  const checar = e => { if (e.getModifierState) aviso.hidden = !e.getModifierState('CapsLock'); };
  input.addEventListener('keydown', checar);
  input.addEventListener('keyup', checar);
  input.addEventListener('blur', () => { aviso.hidden = true; });
});

// ---------- Envio ----------
async function sendAuth(url, payload) {
  const response = await fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' },
    body: JSON.stringify(payload)
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok || data.ok === false) {
    const erro = new Error(data.message || 'Não foi possível concluir a operação.');
    erro.data = data;
    throw erro;
  }
  return data;
}

const showMessage = (form, message, isError = true, campo = null) => {
  let el = form.querySelector('.auth-message');
  if (!el) {
    el = document.createElement('p');
    el.className = 'auth-message';
    el.setAttribute('role', 'alert');
    form.querySelector('.btn-submit').before(el);
  }
  el.classList.toggle('ok', !isError);
  el.textContent = message;
  el.classList.remove('shake'); void el.offsetWidth; el.classList.add('shake');
  if (campo) { campo.setAttribute('aria-invalid', 'true'); campo.focus(); }
};
const clearMessage = form => form.querySelector('.auth-message')?.remove();

const setLoading = (button, loading) => {
  button.disabled = loading;
  button.classList.toggle('loading', loading);
  button.setAttribute('aria-busy', String(loading));
};

// Ao digitar de novo, tira a marcação de erro do campo
document.querySelectorAll('#login-form input, #register-form input').forEach(input =>
  input.addEventListener('input', () => input.removeAttribute('aria-invalid')));

const emailValido = email => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);

const loginForm = document.querySelector('#login-form');
loginForm?.addEventListener('submit', async event => {
  event.preventDefault();
  const button = loginForm.querySelector('button[type=submit]');
  const email = loginForm.email.value.trim();
  const senha = loginForm.senha.value;
  if (!email) return showMessage(loginForm, 'Informe seu e-mail.', true, loginForm.email);
  if (!emailValido(email)) return showMessage(loginForm, 'Este e-mail não parece válido.', true, loginForm.email);
  if (!senha) return showMessage(loginForm, 'Informe sua senha.', true, loginForm.senha);
  clearMessage(loginForm);
  setLoading(button, true);
  try {
    const data = await sendAuth('auth-login.php', { email, senha, voltar: loginForm.voltar.value });
    if (data.etapa === 'codigo') {
      // Verificação em duas etapas: a senha está certa, agora falta o código enviado por e-mail.
      setLoading(button, false);
      loginForm.senha.value = '';
      mostrarEtapaCodigo(data);
      return;
    }
    showMessage(loginForm, 'Tudo certo! Entrando…', false);
    window.location.assign(data.redirect || 'minha-conta.php');
  } catch (error) {
    showMessage(loginForm, error.message, true, loginForm.senha);
    setLoading(button, false);
  }
});

// ---------- Verificação em duas etapas (código por e-mail) ----------
const painelCodigo = document.querySelector('#painel-codigo');
const codeForm = document.querySelector('#code-form');
const codeInput = document.querySelector('#login-codigo');
const codeResend = document.querySelector('#code-resend');
const so6digitos = v => String(v || '').replace(/\D/g, '').slice(0, 6);

/** Botão "Reenviar código" com contagem regressiva. */
function iniciarReenvio(segundos) {
  clearInterval(codeResend._timer);
  let resta = Number(segundos) || 0;
  const tick = () => {
    codeResend.disabled = resta > 0;
    codeResend.textContent = resta > 0 ? `Reenviar código (${resta}s)` : 'Reenviar código';
    if (resta-- <= 0) clearInterval(codeResend._timer);
  };
  tick();
  codeResend._timer = setInterval(tick, 1000);
}

function mostrarEtapaCodigo(data) {
  document.querySelector('.auth-tabs').hidden = true;
  panels.login.hidden = true;
  panels.register.hidden = true;
  painelCodigo.hidden = false;
  const info = document.querySelector('#codigo-info');
  info.textContent = data.message;
  codeInput.value = '';
  codeInput.focus();
  iniciarReenvio(data.espera ?? codeResend.dataset.espera);
}

function voltarParaLogin(mensagem) {
  painelCodigo.hidden = true;
  document.querySelector('.auth-tabs').hidden = false;
  clearInterval(codeResend._timer);
  clearMessage(codeForm);
  showTab('login');
  if (mensagem) showMessage(loginForm, mensagem);
}

codeInput?.addEventListener('input', () => {
  codeInput.value = so6digitos(codeInput.value);
  codeInput.removeAttribute('aria-invalid');
});

codeForm?.addEventListener('submit', async event => {
  event.preventDefault();
  const button = codeForm.querySelector('button[type=submit]');
  if (button.disabled) return;
  const codigo = so6digitos(codeInput.value);
  if (codigo.length !== 6) return showMessage(codeForm, 'Digite os 6 números do código.', true, codeInput);
  clearMessage(codeForm);
  setLoading(button, true);
  try {
    const confiar = document.querySelector('#login-confiar')?.checked || false;
    const data = await sendAuth('auth-verificar-login.php', { codigo, confiar });
    showMessage(codeForm, 'Código confirmado! Entrando…', false);
    window.location.assign(data.redirect || 'minha-conta.php');
  } catch (error) {
    setLoading(button, false);
    if (error.data?.reiniciar) return voltarParaLogin(error.message);
    codeInput.select();
    showMessage(codeForm, error.message, true, codeInput);
  }
});

codeResend?.addEventListener('click', async () => {
  codeResend.disabled = true;
  try {
    const data = await sendAuth('auth-reenviar.php', { finalidade: 'login' });
    showMessage(codeForm, data.message, false);
    iniciarReenvio(data.espera ?? codeResend.dataset.espera);
    codeInput.focus();
  } catch (error) {
    if (error.data?.reiniciar) return voltarParaLogin(error.message);
    showMessage(codeForm, error.message);
    codeResend.disabled = false;
  }
});

document.querySelector('#code-back')?.addEventListener('click', () => {
  sendAuth('auth-verificar-login.php', { cancelar: true }).catch(() => {});
  voltarParaLogin();
});

// Página aberta já na etapa do código (recarregou a página depois de acertar a senha)
if (painelCodigo && !painelCodigo.hidden) {
  codeInput.focus();
  iniciarReenvio(codeResend.dataset.espera);
}

// ---------- Cadastro: força da senha e confirmação ----------
const registerForm = document.querySelector('#register-form');
const regras = {
  len: s => s.length >= 8,
  letter: s => /[A-Za-z]/.test(s),
  number: s => /\d/.test(s),
};
function forcaSenha(s) {
  if (!s) return 0;
  let pontos = Object.values(regras).filter(r => r(s)).length;          // 0–3
  if (pontos === 3 && (s.length >= 12 || /[^A-Za-z0-9]/.test(s)) && /[a-z]/.test(s) && /[A-Z]/.test(s)) pontos = 4;
  return Math.max(1, pontos);
}
function atualizarSenha() {
  const senha = registerForm.senha.value;
  registerForm.querySelectorAll('.pass-rules li').forEach(li => li.classList.toggle('ok', regras[li.dataset.rule](senha)));
  registerForm.querySelector('.strength').dataset.level = forcaSenha(senha);
  atualizarConfirmacao();
}
function atualizarConfirmacao() {
  const hint = registerForm.querySelector('.match-hint');
  const conf = registerForm.confirmar_senha.value;
  if (!conf) { hint.textContent = ''; hint.className = 'match-hint'; return; }
  const igual = conf === registerForm.senha.value;
  hint.textContent = igual ? '✓ As senhas coincidem' : 'As senhas ainda não coincidem';
  hint.className = 'match-hint ' + (igual ? 'ok' : 'bad');
}
registerForm?.senha.addEventListener('input', atualizarSenha);
registerForm?.confirmar_senha.addEventListener('input', atualizarConfirmacao);

registerForm?.addEventListener('submit', async event => {
  event.preventDefault();
  const nome = registerForm.nome.value.trim();
  const email = registerForm.email.value.trim();
  const senha = registerForm.senha.value;
  if (nome.split(/\s+/).length < 2) return showMessage(registerForm, 'Informe nome e sobrenome.', true, registerForm.nome);
  if (!emailValido(email)) return showMessage(registerForm, 'Informe um e-mail válido.', true, registerForm.email);
  if (!Object.values(regras).every(r => r(senha))) return showMessage(registerForm, 'A senha precisa ter pelo menos 8 caracteres, com letras e números.', true, registerForm.senha);
  if (senha !== registerForm.confirmar_senha.value) return showMessage(registerForm, 'As senhas não coincidem.', true, registerForm.confirmar_senha);
  clearMessage(registerForm);
  const button = registerForm.querySelector('button[type=submit]');
  setLoading(button, true);
  try {
    const data = await sendAuth('auth-register.php', { nome, email, senha });
    showMessage(registerForm, 'Conta criada! Redirecionando…', false);
    window.location.href = data.redirect || 'minha-conta.php';
  } catch (error) {
    showMessage(registerForm, error.message, true, /e-mail/i.test(error.message) ? registerForm.email : null);
    setLoading(button, false);
  }
});
