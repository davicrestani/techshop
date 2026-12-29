<?php
/*
 * Upload da foto do produto (painel admin). Recebe o campo "imagem" (multipart/form-data)
 * e devolve o caminho salvo (img/produtos/xxxx.jpg), que vai no campo "imagem" do produto.
 * Segurança: só admin, máx. 2 MB, confere o conteúdo real do arquivo (não só a extensão)
 * e gera um nome aleatório (o nome enviado pelo usuário nunca é usado).
 */
require __DIR__ . '/_init.php';
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['ok' => false, 'message' => 'Use POST.'], 405);

$f = $_FILES['imagem'] ?? null;
if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $erro = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    respond(['ok' => false, 'message' => in_array($erro, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Imagem grande demais (máximo 2 MB).' : 'Escolha uma imagem para enviar.'], 422);
}
if ($f['size'] > 2 * 1024 * 1024) respond(['ok' => false, 'message' => 'Imagem grande demais (máximo 2 MB).'], 422);

$tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
if (!isset($tipos[$mime]) || @getimagesize($f['tmp_name']) === false) respond(['ok' => false, 'message' => 'Envie uma imagem JPG, PNG, WEBP ou GIF.'], 422);

$pasta = __DIR__ . '/img/produtos';
if (!is_dir($pasta) && !mkdir($pasta, 0775, true) && !is_dir($pasta)) respond(['ok' => false, 'message' => 'Não foi possível criar a pasta img/produtos.'], 500);
$nome = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $tipos[$mime];
if (!move_uploaded_file($f['tmp_name'], $pasta . '/' . $nome)) respond(['ok' => false, 'message' => 'Não foi possível salvar a imagem.'], 500);
respond(['ok' => true, 'caminho' => 'img/produtos/' . $nome, 'message' => 'Imagem enviada.'], 201);
