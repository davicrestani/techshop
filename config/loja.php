<?php
declare(strict_types=1);

/* Regras gerais da loja. Altere aqui em vez de espalhar números pelo código. */
/*
 * PAGAMENTO SIMULADO (projeto acadêmico).
 *   true  = ao clicar em "Finalizar pedido" o pagamento é aprovado na hora, sem cobrança e sem falar com
 *           nenhum serviço externo. O pedido já chega ao painel do admin como Pago, pronto para enviar.
 *           O cartão aparece como "Em desenvolvimento".
 *   false = modo manual: Pix ou boleto, e o administrador confirma o pagamento no painel.
 * Veja config/pagamento.php.
 */
const PAGAMENTO_SIMULADO = true;

const ESTOQUE_BAIXO = 5;            // produtos com estoque até este valor aparecem como "estoque baixo"
const PEDIDO_EXPIRA_HORAS = 72;     // pedido não pago é cancelado e o estoque reservado volta depois deste tempo
const LOGIN_MAX_TENTATIVAS = 5;     // tentativas erradas permitidas...
const LOGIN_JANELA_MINUTOS = 15;    // ...dentro desta janela de tempo

/*
 * VERIFICAÇÃO EM DUAS ETAPAS no login.
 *   true  = depois de acertar a senha, a pessoa recebe um código de 6 dígitos no e-mail e só entra digitando-o.
 *   false = login só com e-mail e senha.
 */
const LOGIN_DUAS_ETAPAS = true;
const LOGIN_PENDENTE_MINUTOS = 15;  // tempo para digitar o código depois de acertar a senha
const CONFIAR_DIAS = 30;            // "Confiar neste navegador": por quantos dias o login não pede o código

/* Código enviado por e-mail (esqueci minha senha e verificação em duas etapas) */
const CODIGO_VALIDADE_MINUTOS = 10;   // o código vale por 10 minutos
const CODIGO_MAX_TENTATIVAS = 5;      // depois de 5 códigos errados é preciso pedir outro
const CODIGO_REENVIO_SEGUNDOS = 60;   // espera mínima para pedir um novo código
const CODIGO_MAX_POR_HORA = 6;        // máximo de códigos enviados por conta em 1 hora (evita spam)

/* Status do pagamento (coluna finalizar_pedido.status_pagamento) e o texto mostrado ao usuário */
const STATUS_PAGAMENTO = [
    'pendente'    => 'Aguardando pagamento',
    'aprovado'    => 'Pago',
    'recusado'    => 'Pagamento recusado',
    'cancelado'   => 'Cancelado',
    'expirado'    => 'Expirado (não pago)',
    'reembolsado' => 'Reembolsado',
    'erro'        => 'Erro no pagamento',
    'legado'      => 'Pago (sistema antigo)',
];
const STATUS_PAGOS = ['aprovado', 'legado'];

/*
 * Todas as formas de pagamento que um pedido pode ter (coluna finalizar_pedido.pagamento => texto na tela).
 * As que aparecem no checkout: veja formas_pagamento() em config/pagamento.php.
 *   Pagamento simulado: só Pix, aprovado na hora (cartão aparece como "Em desenvolvimento").
 *   Modo manual:        Pix e boleto, confirmados pelo administrador no painel.
 * "Cartão de crédito" fica na lista só para mostrar o nome certo em pedidos antigos.
 */
const FORMAS_PAGAMENTO = ['Pix' => 'Pix', 'Cartao' => 'Cartão de crédito', 'Boleto' => 'Boleto bancário'];

/* Andamento do pedido depois de pago (coluna finalizar_pedido.status) */
const STATUS_ENTREGA = ['Recebido', 'Em preparação', 'Enviado', 'Entregue', 'Cancelado'];

/** Texto único que resume o pedido: enquanto não pago mostra o pagamento; depois, a entrega. */
function pedido_status_texto(array $p): string {
    $pg = (string)($p['status_pagamento'] ?? 'pendente');
    if (in_array($pg, STATUS_PAGOS, true)) return (string)($p['status'] ?? 'Recebido');
    return STATUS_PAGAMENTO[$pg] ?? $pg;
}
