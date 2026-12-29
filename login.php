<?php
require __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/config/verificacao.php';
sem_cache();
if ($u = usuario_atual()) {
    header('Location: ' . ($u['nivel'] === 'admin' ? 'admin.php' : 'minha-conta.php'));
    exit;
}
$voltar = (string)($_GET['voltar'] ?? '');
$abrirCadastro = isset($_GET['cadastro']);
// Já acertou a senha e falta o código (ex.: recarregou a página): abre direto na etapa do código.
$pendente = $_SESSION['login_pendente'] ?? null;
$abrirCodigo = LOGIN_DUAS_ETAPAS && $pendente && time() - (int)$pendente['desde'] < LOGIN_PENDENTE_MINUTOS * 60;
if ($abrirCodigo) {
    $abrirCadastro = false;
    $q = db()->prepare('SELECT email FROM usuarios WHERE id = ?');
    $q->execute([(int)$pendente['id']]);
    $emailPendente = email_mascarado((string)$q->fetchColumn());
}
// Ícones (SVG embutido: não depende de biblioteca externa)
$ic = [
    'mail'  => '<path d="M4 6h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1z"/><path d="M3.5 7l8.5 6 8.5-6"/>',
    'lock'  => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    'user'  => '<circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-3.5 4.5-5 8-5s6.5 1.5 8 5"/>',
    'shield' => '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>',
    'eye'   => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
];
$svg = fn(string $k, string $cls = 'field-icon') => '<svg class="' . $cls . '" viewBox="0 0 24 24" aria-hidden="true">' . $ic[$k] . '</svg>';
$olho = '<button type="button" class="toggle-pass" aria-label="Mostrar senha" aria-pressed="false">'
      . '<svg viewBox="0 0 24 24" aria-hidden="true">' . $ic['eye'] . '<path class="slash" d="M4 4l16 16"/></svg></button>';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="description" content="Entre na sua conta TechShop ou crie uma nova para comprar, montar seu PC e acompanhar pedidos.">
<title>Entrar ou cadastrar — TechShop</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('styles/login.css')) ?>">
<link rel="icon" type="image/svg+xml" href="img/icone.svg">
<link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32.png">
<link rel="apple-touch-icon" href="img/favicon-180.png">
</head>
<body>
<div class="auth-page">

  <!-- Lado esquerdo: identidade da loja -->
  <aside class="auth-brand">
    <a href="techshop-loja-virtual.php" class="brand-logo"><img src="img/logo-navbar.svg" alt="TechShop — voltar para a loja"></a>

    <div class="brand-copy">
      <span class="brand-eyebrow">SUA CONTA TECHSHOP</span>
      <h2>Seu próximo setup <br>começa <span>aqui.</span></h2>
      <p>Entre para finalizar compras mais rápido, salvar seu carrinho e acompanhar cada pedido.</p>

      <ul class="brand-perks">
        <li>
          <span class="perk-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/></svg></span>
          <div><strong>Monte seu PC</strong><small>Verificação de compatibilidade entre as peças</small></div>
        </li>
        <li>
          <span class="perk-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg></span>
          <div><strong>Pagamento seguro</strong><small>Seus dados protegidos do carrinho ao checkout</small></div>
        </li>
        <li>
          <span class="perk-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/></svg></span>
          <div><strong>Acompanhe seus pedidos</strong><small>Status, pagamento e histórico em “Minha conta”</small></div>
        </li>
      </ul>
    </div>

    <p class="brand-foot">© <?= date('Y') ?> TechShop · Peças e periféricos com preço justo</p>
  </aside>

  <!-- Lado direito: formulários -->
  <main class="auth-main">
    <a href="techshop-loja-virtual.php" class="back-link">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>Voltar para a loja
    </a>

    <div class="auth-card<?= $abrirCadastro ? ' is-register' : '' ?>">
      <div class="auth-tabs"<?= $abrirCodigo ? ' hidden' : '' ?> role="tablist" aria-label="Acesso à conta">
        <button type="button" role="tab" id="tab-login" class="auth-tab login-btn" aria-controls="painel-login" aria-selected="<?= $abrirCadastro ? 'false' : 'true' ?>"<?= $abrirCadastro ? ' tabindex="-1"' : '' ?>>Entrar</button>
        <button type="button" role="tab" id="tab-register" class="auth-tab register-btn" aria-controls="painel-register" aria-selected="<?= $abrirCadastro ? 'true' : 'false' ?>"<?= $abrirCadastro ? '' : ' tabindex="-1"' ?>>Criar conta</button>
        <span class="tab-indicator" aria-hidden="true"></span>
      </div>

      <!-- Entrar -->
      <section class="auth-panel" id="painel-login" role="tabpanel" aria-labelledby="tab-login"<?= $abrirCadastro || $abrirCodigo ? ' hidden' : '' ?>>
        <header class="panel-head">
          <h1>Bem-vindo de volta</h1>
          <p>Entre com seu e-mail e senha para continuar.</p>
        </header>
        <form id="login-form" novalidate>
          <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
          <div class="field">
            <label for="login-email">E-mail</label>
            <div class="control">
              <?= $svg('mail') ?>
              <input id="login-email" type="email" name="email" placeholder="voce@exemplo.com" autocomplete="email" required>
            </div>
          </div>
          <div class="field">
            <div class="label-row">
              <label for="login-senha">Senha</label>
              <a href="esqueci-senha.php" class="forgot-link">Esqueci minha senha</a>
            </div>
            <div class="control">
              <?= $svg('lock') ?>
              <input id="login-senha" type="password" name="senha" placeholder="Sua senha" autocomplete="current-password" required>
              <?= $olho ?>
            </div>
            <small class="caps-warn" hidden>Caps Lock está ativado</small>
          </div>
          <button type="submit" class="btn-submit"><span>Entrar</span></button>
        </form>
        <p class="switch-text">Ainda não tem conta? <button type="button" class="link-btn register-btn">Crie uma agora</button></p>
      </section>

      <!-- Verificação em duas etapas: código enviado por e-mail -->
      <section class="auth-panel" id="painel-codigo" aria-labelledby="codigo-titulo"<?= $abrirCodigo ? '' : ' hidden' ?>>
        <header class="panel-head">
          <span class="code-badge" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor"><?= $ic['mail'] ?></svg></span>
          <h1 id="codigo-titulo">Confirme que é você</h1>
          <p id="codigo-info"><?= $abrirCodigo
              ? 'Enviamos um código de 6 dígitos para <strong>' . e($emailPendente) . '</strong>. Ele vale por ' . CODIGO_VALIDADE_MINUTOS . ' minutos.'
              : 'Enviamos um código de 6 dígitos para o seu e-mail.' ?></p>
        </header>
        <form id="code-form" novalidate>
          <div class="field">
            <label for="login-codigo">Código de verificação</label>
            <div class="control">
              <?= $svg('shield') ?>
              <input id="login-codigo" name="codigo" class="code-input" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" placeholder="000000" required>
            </div>
          </div>
          <label class="trust-check">
            <input type="checkbox" name="confiar" id="login-confiar">
            <span>Confiar neste navegador por <?= CONFIAR_DIAS ?> dias
              <small>Aqui o login vai pedir só e-mail e senha. Não marque em computadores públicos ou compartilhados.</small></span>
          </label>
          <button type="submit" class="btn-submit"><span>Verificar e entrar</span></button>
        </form>
        <div class="code-actions">
          <button type="button" class="link-btn" id="code-resend" data-espera="<?= CODIGO_REENVIO_SEGUNDOS ?>">Reenviar código</button>
          <button type="button" class="link-btn" id="code-back">Usar outra conta</button>
        </div>
        <?php if (email_modo_teste()): ?>
          <p class="test-note">Modo de teste: o SMTP não está configurado, então o e-mail com o código foi salvo em <code>storage/emails/</code>.</p>
        <?php endif; ?>
      </section>

      <!-- Criar conta -->
      <section class="auth-panel" id="painel-register" role="tabpanel" aria-labelledby="tab-register"<?= $abrirCadastro ? '' : ' hidden' ?>>
        <header class="panel-head">
          <h1>Crie sua conta</h1>
          <p>Leva menos de um minuto. É grátis.</p>
        </header>
        <form id="register-form" novalidate>
          <div class="field">
            <label for="reg-nome">Nome completo</label>
            <div class="control">
              <?= $svg('user') ?>
              <input id="reg-nome" type="text" name="nome" placeholder="Nome e sobrenome" autocomplete="name" minlength="3" maxlength="100" required>
            </div>
          </div>
          <div class="field">
            <label for="reg-email">E-mail</label>
            <div class="control">
              <?= $svg('mail') ?>
              <input id="reg-email" type="email" name="email" placeholder="voce@exemplo.com" autocomplete="email" maxlength="100" required>
            </div>
          </div>
          <div class="field">
            <label for="reg-senha">Senha</label>
            <div class="control">
              <?= $svg('lock') ?>
              <input id="reg-senha" type="password" name="senha" placeholder="Crie uma senha" autocomplete="new-password" minlength="8" required aria-describedby="senha-regras">
              <?= $olho ?>
            </div>
            <div class="strength" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
            <ul class="pass-rules" id="senha-regras">
              <li data-rule="len">8 ou mais caracteres</li>
              <li data-rule="letter">Uma letra</li>
              <li data-rule="number">Um número</li>
            </ul>
            <small class="caps-warn" hidden>Caps Lock está ativado</small>
          </div>
          <div class="field">
            <label for="reg-confirmar">Confirmar senha</label>
            <div class="control">
              <?= $svg('lock') ?>
              <input id="reg-confirmar" type="password" name="confirmar_senha" placeholder="Repita a senha" autocomplete="new-password" minlength="8" required>
              <?= $olho ?>
            </div>
            <small class="match-hint" aria-live="polite"></small>
          </div>
          <button type="submit" class="btn-submit"><span>Criar minha conta</span></button>
        </form>
        <p class="switch-text">Já tem uma conta? <button type="button" class="link-btn login-btn">Entrar</button></p>
      </section>
    </div>

    <p class="secure-note">
      <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
      A TechShop nunca pede sua senha por e-mail ou telefone.
    </p>
  </main>
</div>
<script src="<?= e(asset('js/login.js')) ?>"></script>
</body>
</html>
