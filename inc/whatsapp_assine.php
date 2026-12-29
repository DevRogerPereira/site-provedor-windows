<?php
/**
 * Os botoes "Assine ja" abrem o WhatsApp com a mensagem pronta.
 *
 * Antes eles levavam ao formulario, e o interessado desistia de preencher. Agora
 * a conversa ja comeca dizendo qual plano ele quer. O formulario continua no pe da
 * home e em /{cidade}/assine/, e e para la que o botao volta se o painel ficar sem
 * nenhum WhatsApp cadastrado: botao morto, nunca.
 *
 * So regra pura aqui, sem banco e sem HTML em volta. Testes: .github/testes/testa.php
 */

// Mesma frase que o botao flutuante do WhatsApp ja usa (Configuracoes do painel).
const ASSINE_MENSAGEM_GERAL = 'Vim pelo site da LinkNet e quero saber dos planos';

// Categoria "Fibra - Empresarial" em planos_categorias.
const ASSINE_CATEGORIA_EMPRESARIAL = '2';

// Aceita telefone digitado no painel, "(37) 3016-1212", ou link do WhatsApp,
// "https://wa.me/5537...". Devolve so digitos com o 55 na frente, ou "" quando
// nao da para montar um link que funcione.
function whatsappNumero($texto) {
    $texto = (string) $texto;
    if (preg_match('#(?:wa\.me/|phone=)\+?([0-9]+)#', $texto, $achado)) {
        $texto = $achado[1];
    }
    $numero = preg_replace('/[^0-9]/', '', $texto);
    if (preg_match('/^[1-9][0-9]{9,10}$/', $numero)) {
        $numero = '55' . $numero;
    }
    return preg_match('/^55[1-9][0-9]{9,10}$/', $numero) ? $numero : '';
}

// A frase do plano: "... quero o plano 800 Mega". O empresarial vai com o nome
// porque ha 500 Mega residencial e 500 Mega empresarial, com precos diferentes.
function assineMensagemPlano($plano) {
    $nome = (int) $plano->download > 0 ? (int) $plano->download . ' Mega' : trim((string) $plano->titulo);
    if ($nome === '') {
        return ASSINE_MENSAGEM_GERAL;
    }
    $tipo = (string) $plano->cat_id === ASSINE_CATEGORIA_EMPRESARIAL ? 'empresarial ' : '';
    return 'Vim pelo site da LinkNet e quero o plano ' . $tipo . $nome;
}

// Atributos do <a>: WhatsApp em nova aba, ou o formulario quando nao ha numero.
function assineLink($whatsapp, $mensagem, $url_formulario) {
    if ($whatsapp === '') {
        return 'href="' . $url_formulario . '"';
    }
    return 'href="https://wa.me/' . $whatsapp . '?text=' . rawurlencode($mensagem) . '" target="_blank" rel="noopener"';
}
