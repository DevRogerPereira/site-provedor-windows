<?php
/**
 * Testes dos botoes "Assine ja" que abrem o WhatsApp (unitario + integracao)
 * e das paginas de campanha /oferta e /planos.
 *
 *     php .github/testes/testa.php
 *
 * Moram dentro de .github porque o deploy por FTP nao envia nada que comeca com
 * .git: assim nenhum teste vai parar no servidor.
 */
$raiz = dirname(__DIR__, 2);
$falhas = 0; $total = 0;

function confere($nome, $esperado, $obtido) {
    global $falhas, $total; $total++;
    if ($esperado === $obtido) { echo "ok    $nome\n"; return; }
    $falhas++;
    echo "FALHA $nome\n      esperado: " . json_encode($esperado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
       . "\n      obtido:   " . json_encode($obtido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}

function pagina($aparelho, array $cenario, $rota = 'cidade=divinopolis&pagina=inicial') {
    $desliga = 'mysqli_report,mysqli_init,mysqli_options,mysqli_real_connect,mysqli_connect_error,mysqli_close,mysqli_query,mysqli_num_rows,mysqli_fetch_assoc,mysqli_fetch_object,mysqli_fetch_row,mysqli_fetch_array,gethostbyname';
    $cmd = [PHP_BINARY, '-d', "disable_functions=$desliga", '-d', 'display_errors=0', '-d', 'log_errors=0',
            '-d', 'auto_prepend_file=' . __DIR__ . '/banco_falso.php', __DIR__ . '/renderiza.php', $aparelho, $rota];
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $canos, null, ['CENARIO' => json_encode($cenario), 'PATH' => getenv('PATH')]);
    $html = stream_get_contents($canos[1]); $erro = stream_get_contents($canos[2]);
    if (proc_close($p) !== 0 || strpos($html, '</html>') === false) { fwrite(STDERR, "pagina nao renderizou: $erro\n"); exit(2); }
    if ($erro !== '') { fwrite(STDERR, $erro); }
    $dom = new DOMDocument; @$dom->loadHTML('<?xml encoding="utf-8">' . $html);
    return new DOMXPath($dom);
}

// link => [para onde vai, mensagem que chega no WhatsApp, abre em nova aba?]
function destino($a) {
    $href = $a->getAttribute('href'); $u = parse_url($href);
    if (($u['host'] ?? '') !== 'wa.me') { return [$u['path'] ?? $href, null, $a->getAttribute('target') === '_blank']; }
    parse_str(str_replace('+', '%2B', $u['query'] ?? ''), $q);
    return ['wa.me' . $u['path'], $q['text'] ?? null, $a->getAttribute('target') === '_blank'];
}

// cards de plano: para cada um, os destinos DISTINTOS de todos os links dele
function cards($x) {
    $saida = [];
    foreach ($x->query('//section[@id="ini-planos"]//li') as $li) {
        $links = $x->query('.//a', $li);
        if ($links->length < 3) { echo "card com poucos links: teste sem sentido\n"; exit(2); }
        $d = [];
        foreach ($links as $a) { $d[json_encode(destino($a))] = destino($a); }
        $saida[] = array_values($d);
    }
    return $saida;
}
function destinos($x, $xpath) {
    $s = []; foreach ($x->query($xpath) as $a) { $s[] = destino($a); } return $s;
}

const ZAP = 'wa.me/553730161212';
const GERAL = 'Vim pelo site da LinkNet e quero saber dos planos';
$planos = [
    ['url' => 'aaa800', 'valor' => '59.90', 'download' => '800'],
    ['url' => 'aaa500', 'valor' => '89.90', 'download' => '500'],
    ['url' => 'aaa600', 'valor' => '99.90', 'download' => '600'],
    ['url' => 'eee500', 'valor' => '0.00', 'download' => '500', 'cat' => '2'],
];

// ---------- unitario ----------
if (is_file("$raiz/inc/whatsapp_assine.php")) {
    require_once "$raiz/inc/whatsapp_assine.php";
    foreach ([
        ['(37) 3016-1212', '553730161212'], ['37 99999-8888', '5537999998888'], ['553730161212', '553730161212'],
        ['+55 (37) 3016-1212', '553730161212'], ['(55) 99999-8888', '5555999998888'],
        ['https://wa.me/553730161212?text=Vim%20pelo%20site%20123', '553730161212'],
        ['http://api.whatsapp.com/send?1=pt_BR&phone=553730161212&text=Oi', '553730161212'],
        ['', ''], [null, ''], ['3016-1212', ''], ['0800 123 4567', ''], ['https://linknetbandalarga.net', ''],
    ] as $c) { confere('CA-05 numero ' . json_encode($c[0], JSON_UNESCAPED_SLASHES), $c[1], whatsappNumero($c[0])); }

    $p = function ($cat, $download, $titulo) { return (object) ['cat_id' => $cat, 'download' => $download, 'titulo' => $titulo]; };
    confere('CA-01 frase do 800', 'Vim pelo site da LinkNet e quero o plano 800 Mega', assineMensagemPlano($p('1', '800', '')));
    confere('CA-01 frase do 600', 'Vim pelo site da LinkNet e quero o plano 600 Mega', assineMensagemPlano($p('1', '600', 'Turbo')));
    confere('CA-02 frase do empresarial', 'Vim pelo site da LinkNet e quero o plano empresarial 500 Mega', assineMensagemPlano($p('2', '500', '')));
    confere('CA-04 sem velocidade usa o titulo', 'Vim pelo site da LinkNet e quero o plano Família & Cia', assineMensagemPlano($p('1', '', ' Família & Cia ')));
    confere('CA-04 sem velocidade e sem titulo', GERAL, assineMensagemPlano($p('1', null, null)));
    confere('CA-04 velocidade zero', GERAL, assineMensagemPlano($p('1', '0', '')));
    confere('CA-05 sem numero volta ao formulario', 'href="https://x/divinopolis/assine/"', assineLink('', GERAL, 'https://x/divinopolis/assine/'));
    confere('CA-04 acento e & seguem inteiros no link', 'href="https://wa.me/553730161212?text=Fam%C3%ADlia%20%26%20Cia" target="_blank" rel="noopener"', assineLink('553730161212', 'Família & Cia', '/f'));
} else { confere('existe inc/whatsapp_assine.php', true, false); }

// ---------- integracao: a home inteira, nos dois aparelhos ----------
foreach (['PC', 'MV'] as $ap) {
    $x = pagina($ap, ['planos' => $planos]);
    $frase = function ($t) { return [[ZAP, "Vim pelo site da LinkNet e quero o plano $t Mega", true]]; };
    confere("CA-01 CA-02 $ap: cada card, por inteiro, leva ao proprio plano",
        [$frase('800'), $frase('500'), $frase('600'), $frase('empresarial 500')], cards($x));
    $geral = [ZAP, GERAL, true];
    confere("CA-03 $ap: banner", [$geral], destinos($x, '//section[@id="ini-slides"]//a[contains(@style,"600px")]'));
    confere("CA-03 $ap: botao Assine sem plano", [$geral],
        destinos($x, $ap === 'PC' ? '//a[contains(@class,"cbl-li-assine")]' : '//a[contains(@class,"nav-flt-rdp-assine")]'));
    confere("CA-06 $ap: o formulario segue no pe da home", 1, $x->query('//section[@id="cadastro"]//form[@id="form"]//button[@id="enviar"]')->length);
    confere("CA-06 $ap: textos institucionais nao mudam", [['/divinopolis/assine/', null, false]],
        array_values(array_unique(destinos($x, '//section[@id="ini-institucional"]//a'), SORT_REGULAR)));

    $x = pagina($ap, ['planos' => [['url' => 't1', 'titulo' => 'Família & Cia'], ['url' => 't2']]]);
    $msgs = []; foreach (cards($x) as $c) { $msgs[] = count($c) . '|' . $c[0][1]; }
    confere("CA-04 $ap: plano sem velocidade", ['1|Vim pelo site da LinkNet e quero o plano Família & Cia', '1|' . GERAL], $msgs);

    $x = pagina($ap, ['planos' => [$planos[0]], 'whatsapp_cidade' => '', 'whatsapp_painel' => 'https://wa.me/5537911112222?text=Oi']);
    confere("CA-05 $ap: cidade sem WhatsApp usa o do painel", 'wa.me/5537911112222', cards($x)[0][0][0]);

    $x = pagina($ap, ['planos' => [$planos[0]], 'whatsapp_cidade' => '', 'whatsapp_painel' => '']);
    confere("CA-05 $ap: sem numero nenhum, formulario do plano", [[['/divinopolis/assine/inicial/aaa800', null, false]]], cards($x));

    $x = pagina($ap, ['planos' => $planos], 'cidade=divinopolis&pagina=assine');
    confere("CA-06 $ap: Canais de atendimento com o 55 no numero", 1, $x->query('//a[@class="cnt-li-1"][contains(@href,"phone=553730161212&")]')->length);
}

// ---------- paginas de campanha: /oferta usa as imagens de /planos, entao uma nao vive sem a outra ----------
foreach (['oferta/index.html', 'planos/index.html', 'planos/politica-de-privacidade.html'] as $arq) {
    $html = (string) @file_get_contents("$raiz/$arq");
    preg_match_all('#img/((?:[\w-]+/)*[\w.-]+\.(?:webp|png|jpe?g|svg))#', $html, $m);
    preg_match_all('#[\'"]([\w.-]+\.(?:webp|png|jpe?g|svg))[\'"]#', $html, $sva); // logos dos aplicativos, montados no script
    $usadas = array_unique(array_merge($m[1], array_map(function ($n) { return "sva/$n"; }, $sva[1])));
    confere("$arq usa imagens", true, count($usadas) >= 2);
    confere("$arq: nenhuma imagem faltando", [], array_values(array_filter($usadas, function ($i) use ($raiz) { return !is_file("$raiz/planos/img/$i"); })));
}

echo "\n" . ($total - $falhas) . " de $total passaram\n";
exit($falhas ? 1 : 0);
