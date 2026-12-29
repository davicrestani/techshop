<?php
declare(strict_types=1);

function so_digitos(?string $s): string {
    return preg_replace('/\D+/', '', (string)$s) ?? '';
}

/** Valida CPF pelos dígitos verificadores (rejeita 000.000.000-00, 111... etc.). */
function cpf_valido(?string $cpf): bool {
    $c = so_digitos($cpf);
    if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) return false;
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) $soma += (int)$c[$i] * (($t + 1) - $i);
        $dig = ((10 * $soma) % 11) % 10;
        if ((int)$c[$t] !== $dig) return false;
    }
    return true;
}

function cpf_formatar(string $cpf): string {
    $c = so_digitos($cpf);
    return strlen($c) === 11 ? substr($c, 0, 3) . '.' . substr($c, 3, 3) . '.' . substr($c, 6, 3) . '-' . substr($c, 9) : $cpf;
}

function cep_valido(?string $cep): bool {
    return strlen(so_digitos($cep)) === 8;
}

/** Telefone brasileiro com DDD: 10 (fixo) ou 11 (celular) dígitos. */
function telefone_valido(?string $tel): bool {
    $n = strlen(so_digitos($tel));
    return $n === 10 || $n === 11;
}

const UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','SC','SP','SE','TO'];

function uf_valida(?string $uf): bool {
    return in_array(strtoupper(trim((string)$uf)), UFS, true);
}

/** Senha forte o suficiente para um e-commerce: 8+ caracteres com letra e número. */
function senha_valida(string $senha): bool {
    return strlen($senha) >= 8 && preg_match('/[A-Za-z]/', $senha) && preg_match('/\d/', $senha);
}
const SENHA_REGRA = 'A senha precisa ter pelo menos 8 caracteres, com letras e números.';
