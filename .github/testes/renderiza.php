<?php
// Renderiza uma pagina do site como o IIS faria. Uso interno do testa.php.
$aparelhos = [
    'PC' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36',
    'MV' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1',
];
$_SERVER['HTTP_USER_AGENT'] = $aparelhos[$argv[1]];
$_SERVER['HTTP_HOST'] = 'site.test';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REQUEST_METHOD'] = 'POST'; // POST nao le nem grava o cache de pagina
$_SERVER['REQUEST_URI'] = '/divinopolis';
parse_str($argv[2], $_GET);
chdir(dirname(__DIR__, 2));
include 'index.php';
