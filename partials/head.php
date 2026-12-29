<?php
/*
 * Início comum das páginas da loja. Antes de incluir, defina:
 *   $titulo (texto da aba), $css (lista de CSS extras), $bodyClass (opcional), $descricao (opcional, SEO).
 * Requer _bootstrap.php já carregado.
 */
$titulo = $titulo ?? 'TechShop';
$css = $css ?? [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($titulo) ?> — TechShop</title>
<meta name="description" content="<?= e($descricao ?? 'TechShop: peças de computador, periféricos e monitores com preço justo, Monte seu PC com verificação de compatibilidade e pagamento seguro.') ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('styles/common.css')) ?>">
<?php foreach ($css as $ts_arquivo): ?>
<link rel="stylesheet" href="<?= e(asset($ts_arquivo)) ?>">
<?php endforeach; ?>
<?php if ((usuario_atual()['nivel'] ?? '') !== 'admin'): ?><link rel="stylesheet" href="<?= e(asset('styles/chat.css')) ?>"><?php endif; ?>
<link rel="icon" type="image/svg+xml" href="img/icone.svg">
<link rel="icon" type="image/png" sizes="32x32" href="img/favicon-32.png">
<link rel="apple-touch-icon" href="img/favicon-180.png">
</head>
<body<?= !empty($bodyClass) ? ' class="' . e($bodyClass) . '"' : '' ?>>
