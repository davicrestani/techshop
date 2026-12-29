// "Esqueci minha senha" (esqueci-senha.php): pede o código por e-mail e cria a nova senha.
const $ = id => document.getElementById(id);
const so6digitos = v => String(v || '').replace(/\D/g, '').slice(0, 6);

function mensagem(el, texto, ok = false) {
  el.className = 'form-msg ' + (ok ? 'ok' : 'error');
  el.textContent = texto;
}

/** Botão "Reenviar código" com contagem regressiva. */
function iniciarReenvio(botao, segundos) {
  const texto = 'Reenviar código';
  clearInterval(botao._timer);
  let resta = segundos;
  const tick = () => {
    botao.disabled = resta > 0;
    botao.textContent = resta > 0 ? `${texto} (${resta}s)` : texto;
    resta--;
    if (resta < -1) clearInterval(botao._timer);
  };
  tick();
  botao._timer = setInterval(tick, 1000);
}

document.addEventListener('DOMContentLoaded', () => {
  const codigo = $('codigo');
  codigo?.addEventListener('input', () => { codigo.value = so6digitos(codigo.value); });

  const resend = $('resend');
  if (resend) {
    if (!resend.closest('[hidden]')) iniciarReenvio(resend, Number(resend.dataset.espera));
    resend.addEventListener('click', async () => {
      const msg = $('msg');
      try {
        const out = await tsRequest('auth-reenviar.php', { method: 'POST', body: JSON.stringify({ finalidade: resend.dataset.finalidade }) });
        mensagem(msg, out.message, true);
        iniciarReenvio(resend, Number(out.espera || resend.dataset.espera));
      } catch (e) {
        if (e.data?.redirect) { location.href = e.data.redirect; return; }
        mensagem(msg, e.message);
      }
    });
  }

  /* ---------- Esqueci minha senha ---------- */
  const emailForm = $('emailForm');
  const resetForm = $('resetForm');
  emailForm?.addEventListener('submit', async event => {
    event.preventDefault();
    const botao = emailForm.querySelector('button');
    botao.disabled = true;
    try {
      const out = await tsRequest('auth-esqueci.php', { method: 'POST', body: JSON.stringify({ email: emailForm.email.value.trim() }) });
      $('resetInfo').textContent = out.message;
      emailForm.hidden = true;
      resetForm.hidden = false;
      codigo.focus();
      iniciarReenvio(resend, Number(resend.dataset.espera));
    } catch (e) {
      mensagem($('emailMsg'), e.message);
    } finally {
      botao.disabled = false;
    }
  });
  $('otherEmail')?.addEventListener('click', () => { resetForm.hidden = true; emailForm.hidden = false; emailForm.email.focus(); });
  resetForm?.addEventListener('submit', async event => {
    event.preventDefault();
    const msg = $('msg');
    if (so6digitos(codigo.value).length !== 6) { mensagem(msg, 'Digite os 6 números do código.'); codigo.focus(); return; }
    if (resetForm.senha.value !== resetForm.confirmar.value) { mensagem(msg, 'As senhas não coincidem.'); return; }
    const botao = resetForm.querySelector('button[type=submit]');
    botao.disabled = true;
    try {
      const out = await tsRequest('auth-redefinir.php', { method: 'POST', body: JSON.stringify({ codigo: codigo.value, senha: resetForm.senha.value }) });
      mensagem(msg, out.message, true);
      setTimeout(() => { location.href = out.redirect; }, 900);
    } catch (e) {
      if (e.data?.redirect) { location.href = e.data.redirect; return; }
      mensagem(msg, e.message);
      botao.disabled = false;
    }
  });
});
