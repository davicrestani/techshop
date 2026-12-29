<?php
// Assistente de IA do chat (Google Gemini). Para ligar:
//  1) Acesse https://aistudio.google.com/apikey , entre com uma conta Google e clique em "Create API key".
//  2) Copie este arquivo para config/gemini.local.php (este .local.php não deve ir para o GitHub nem para ninguém).
//  3) Cole a chave abaixo, no lugar de SUA_CHAVE_AQUI.
//  4) Teste no terminal, na pasta do projeto:  php tests/testar-gemini.php
// Sem este arquivo (ou com 'ativo' => false), o chat funciona só com atendimento humano.
// Atenção: no nível gratuito do Gemini, o Google pode usar o conteúdo das conversas para melhorar os produtos dele.
return [
    'chave'  => 'SUA_CHAVE_AQUI',
    'modelo' => 'gemini-3.5-flash-lite',   // rápido e com nível gratuito; outra opção: 'gemini-3.8-flash'
    'ativo'  => true,
];
