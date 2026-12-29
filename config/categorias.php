<?php
declare(strict_types=1);

/*
 * Categorias da loja.
 *  - 'valor'   é o texto gravado em pecas.categoria (o painel admin só oferece estes valores).
 *  - 'aliases' são nomes antigos que ainda podem existir no banco; a loja continua reconhecendo todos.
 */
const CATEGORIAS = [
    'gpu'           => ['nome' => 'Placas de vídeo', 'valor' => 'Placa de vídeo', 'grupo' => 'hardware',    'aliases' => ['GPU', 'Placa de vídeo', 'Placas de vídeo']],
    'cpu'           => ['nome' => 'Processadores',   'valor' => 'Processador',    'grupo' => 'hardware',    'aliases' => ['CPU', 'Processadores', 'Processador']],
    'ram'           => ['nome' => 'Memórias RAM',    'valor' => 'Memória RAM',    'grupo' => 'hardware',    'aliases' => ['Memória', 'Memória RAM', 'Memórias RAM', 'RAM']],
    'armazenamento' => ['nome' => 'Armazenamento',   'valor' => 'Armazenamento',  'grupo' => 'hardware',    'aliases' => ['Armazenamento', 'SSD', 'HD']],
    'placa-mae'     => ['nome' => 'Placas-mãe',      'valor' => 'Placa-mãe',      'grupo' => 'hardware',    'aliases' => ['Placa-mãe', 'Placa mãe', 'Placas-mãe']],
    'fonte'         => ['nome' => 'Fontes',          'valor' => 'Fonte',          'grupo' => 'hardware',    'aliases' => ['Fonte', 'Fontes']],
    'gabinete'      => ['nome' => 'Gabinetes',       'valor' => 'Gabinete',       'grupo' => 'hardware',    'aliases' => ['Gabinete', 'Gabinetes']],
    'refrigeracao'  => ['nome' => 'Refrigeração',    'valor' => 'Refrigeração',   'grupo' => 'hardware',    'aliases' => ['Refrigeração', 'Cooler', 'Water cooler']],
    'monitores'     => ['nome' => 'Monitores',       'valor' => 'Monitor',        'grupo' => 'monitores',   'aliases' => ['Monitores', 'Monitor']],
    'perifericos'   => ['nome' => 'Periféricos',     'valor' => 'Periférico',     'grupo' => 'perifericos', 'aliases' => ['Periféricos', 'Periférico']],
];

const GRUPOS = ['hardware' => 'Hardware', 'monitores' => 'Monitores', 'perifericos' => 'Periféricos'];

/** Nomes aceitos (aliases) de uma categoria ou de um grupo ('hardware', 'monitores', 'perifericos'). */
function categoria_nomes(string $slugOuGrupo): array {
    $slugOuGrupo = strtolower(trim($slugOuGrupo));
    $out = [];
    foreach (CATEGORIAS as $slug => $c) {
        if ($slug === $slugOuGrupo || $c['grupo'] === $slugOuGrupo) array_push($out, ...$c['aliases']);
    }
    return $out;
}

/** Descobre o slug de um texto de categoria vindo do banco (ou null se não reconhecer). */
function categoria_slug(?string $texto): ?string {
    $t = mb_strtolower(trim((string)$texto));
    foreach (CATEGORIAS as $slug => $c) {
        foreach ($c['aliases'] as $a) if (mb_strtolower($a) === $t) return $slug;
    }
    return null;
}

/** Converte qualquer nome aceito para o valor oficial gravado no banco (ou null se não existir). */
function categoria_valor(?string $texto): ?string {
    $slug = categoria_slug($texto);
    return $slug ? CATEGORIAS[$slug]['valor'] : null;
}

/** Imagem do produto ou, se não houver, um desenho padrão da categoria. */
function produto_imagem(array $p): string {
    $img = trim((string)($p['imagem'] ?? ''));
    if ($img !== '') return $img;
    $slug = categoria_slug($p['categoria'] ?? '') ?? 'produto';
    return 'img/categorias/' . $slug . '.svg';
}

/** Transforma 'socket=AM4;watt=65' em ['socket'=>'AM4','watt'=>'65']. */
function parse_specs(?string $s): array {
    $out = [];
    foreach (explode(';', (string)$s) as $par) {
        $kv = explode('=', $par, 2);
        if (count($kv) === 2 && trim($kv[0]) !== '') $out[strtolower(trim($kv[0]))] = trim($kv[1]);
    }
    return $out;
}

/** Nomes amigáveis das especificações, para a página do produto. */
const SPECS_ROTULOS = [
    'socket' => 'Soquete', 'ram' => 'Tipo de memória', 'form' => 'Formato', 'watt' => 'Consumo / potência (W)',
    'cap' => 'Capacidade (GB)',
];
