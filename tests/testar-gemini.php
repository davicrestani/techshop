<?php
/*
 * Testa o assistente de IA do chat (Google Gemini) com os dados reais da loja.
 * Rode no terminal, na pasta do projeto:   php tests/testar-gemini.php
 * Opcional: escreva a pergunta entre aspas:  php tests/testar-gemini.php "Tem placa de vídeo com 12GB?"
 * Não grava nada no banco: só consulta o catálogo e mostra a resposta.
 */
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/ia.php';

$cfg = ia_config();
if (!ia_ativa()) {
    echo "O assistente de IA está DESLIGADO.\n";
    echo $cfg['chave'] === '' ? "  - Falta a chave: copie config/gemini.local.example.php para config/gemini.local.php e cole a chave do Google AI Studio.\n" : '';
    echo !$cfg['ativo'] ? "  - Em config/gemini.local.php, 'ativo' está como false.\n" : '';
    echo !function_exists('curl_init') ? "  - O PHP está sem a extensão cURL (habilite extension=curl no php.ini).\n" : '';
    exit(1);
}

$pergunta = $argv[1] ?? 'Olá! Quero montar um PC para jogos com Ryzen. Qual placa-mãe combina e quanto custa o frete SEDEX?';
echo "Modelo: {$cfg['modelo']}\nPergunta: {$pergunta}\n\n";
$instrucoes = ia_instrucoes(ia_contexto_loja(db()), ia_contexto_cliente(db(), null));
$entrada = "CONVERSA ATÉ AGORA:\nCliente: {$pergunta}\n\nResponda à última mensagem do Cliente.";
$inicio = microtime(true);
try {
    $json = ia_chamar_com_reserva($instrucoes, $entrada);
    $texto = ia_extrair_texto($json);
    $r = ia_interpretar($texto);
    printf("Resposta (%.1f s):\n%s\n\nPassar para atendente? %s\n", microtime(true) - $inicio, $r['texto'], $r['transferir'] ? 'sim' : 'não');
    echo "\nTudo certo: o chat da loja já vai responder com a IA.\n";
} catch (Throwable $e) {
    echo "ERRO: " . $e->getMessage() . "\n";
    echo "Enquanto houver erro, o chat passa as conversas para o atendimento humano (nada quebra para o cliente).\n";
    exit(1);
}
