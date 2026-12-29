<?php
// "Esqueci minha senha": 1) informa o e-mail  2) digita o código recebido + a nova senha.
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/verificacao.php';
sem_cache();
$pendente = $_SESSION['reset_pendente'] ?? null;
$etapa2 = $pendente && time() - (int)$pendente['desde'] < 30 * 60;
$titulo = 'Esqueci minha senha';
$css = ['styles/checkout.css'];
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/header.php';
?>
<main class="result-box narrow">
  <div class="result-icon" aria-hidden="true">🔑</div>
  <h1>Esqueci minha senha</h1>

  <form id="emailForm" class="stack-form"<?= $etapa2 ? ' hidden' : '' ?>>
    <p>Informe o e-mail da sua conta. Vamos enviar um <strong>código de 6 dígitos</strong> para você criar uma nova senha.</p>
    <label for="email">E-mail</label>
    <input id="email" name="email" type="email" autocomplete="email" required value="<?= e($pendente['email'] ?? '') ?>">
    <button type="submit" class="btn-a">Enviar código</button>
    <p class="form-msg" id="emailMsg" role="status"></p>
  </form>

  <form id="resetForm" class="stack-form" novalidate<?= $etapa2 ? '' : ' hidden' ?>>
    <p id="resetInfo">Se <strong id="resetEmail"><?= e($etapa2 ? email_mascarado($pendente['email']) : '') ?></strong> estiver cadastrado, você vai receber um código em instantes.
       Ele vale por <?= CODIGO_VALIDADE_MINUTOS ?> minutos.</p>
    <label for="codigo">Código recebido por e-mail</label>
    <input id="codigo" name="codigo" class="code-input" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" placeholder="000000" required>
    <label for="senha">Nova senha</label>
    <input id="senha" name="senha" type="password" autocomplete="new-password" minlength="8" required>
    <label for="confirmar">Confirmar nova senha</label>
    <input id="confirmar" name="confirmar" type="password" autocomplete="new-password" minlength="8" required>
    <small class="hint">Mínimo 8 caracteres, com letras e números.</small>
    <button type="submit" class="btn-a">Salvar nova senha e entrar</button>
    <p class="form-msg" id="msg" role="status"></p>
    <div class="code-actions">
      <button type="button" class="link-btn" id="resend" data-finalidade="senha" data-espera="<?= CODIGO_REENVIO_SEGUNDOS ?>">Reenviar código</button>
      <button type="button" class="link-btn" id="otherEmail">Usar outro e-mail</button>
    </div>
    <?php if (email_modo_teste()): ?>
      <p class="test-note">Modo de teste: o SMTP não está configurado, então o e-mail com o código foi salvo em <code>storage/emails/</code>.</p>
    <?php endif; ?>
  </form>
  <p class="small"><a href="login.php">← Voltar para o login</a></p>
</main>
<?php $js = ['js/codigo.js']; require __DIR__ . '/partials/footer.php'; ?>
