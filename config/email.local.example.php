<?php
// Para os códigos de verificação chegarem DE VERDADE no seu Gmail:
//  1) Copie este arquivo para config/email.local.php (este .local.php não deve ir para o GitHub nem para ninguém).
//  2) Na sua conta Google: Gerenciar conta > Segurança > ative a "Verificação em duas etapas".
//  3) Depois acesse https://myaccount.google.com/apppasswords , crie uma senha de app (nome: TechShop)
//     e cole abaixo a senha de 16 letras que o Google mostrar. NÃO use a senha normal do Gmail.
//  4) Rode "composer install" na pasta do projeto (instala o PHPMailer).
// Sem este arquivo, os e-mails são salvos em storage/emails/ (bom para testar sem internet).
return [
    'smtp_host'      => 'smtp.gmail.com',
    'smtp_port'      => 587,
    'smtp_usuario'   => 'seu-email@gmail.com',     // o Gmail que vai ENVIAR os e-mails da loja
    'smtp_senha'     => 'SENHA_DE_APP_AQUI',       // senha de app de 16 letras (pode colar com ou sem espaços)
    'remetente'      => 'seu-email@gmail.com',     // normalmente o mesmo e-mail acima
    'remetente_nome' => 'TechShop',
];
