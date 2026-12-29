<?php
/**
 * Banco de mentira, em memoria, para renderizar o site sem encostar no MySQL.
 *
 * O PHP dos testes sobe com as funcoes mysqli_* desligadas (disable_functions) e
 * este arquivo coloca outras no lugar, em cima de um SQLite em memoria. O cenario
 * chega em JSON na variavel de ambiente CENARIO.
 */
final class ResultadoFalso {
    public $linhas; public $i = 0;
    public function __construct(array $linhas) { $this->linhas = $linhas; }
    public function proxima() { return isset($this->linhas[$this->i]) ? $this->linhas[$this->i++] : null; }
}

function bancoFalso() {
    static $pdo = null;
    if ($pdo) { return $pdo; }
    $c = json_decode(getenv('CENARIO') ?: '{}', true);
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->sqliteCreateFunction('RAND', function () { return 1; });
    $vnt = implode(',', array_map(function ($n) { return "vnt_$n TEXT DEFAULT ''"; }, range(1, 11)));
    $pdo->exec("CREATE TABLE planos (id INTEGER PRIMARY KEY, del TEXT DEFAULT 'N', url TEXT, valor TEXT, tipo_id TEXT, cat_id TEXT, titulo TEXT, download TEXT, locl_id TEXT DEFAULT '1', detalhes TEXT DEFAULT '', $vnt)");
    $pdo->exec("CREATE TABLE planos_categorias (id INTEGER, del TEXT, nome TEXT, intro TEXT)");
    $pdo->exec("INSERT INTO planos_categorias VALUES (1,'N','Fibra - Residencial',''),(2,'N','Fibra - Empresarial','')");
    $pdo->exec("CREATE TABLE planos_localidades (id INTEGER, del TEXT, nome TEXT, url TEXT, cep TEXT, endereco TEXT, funcionamento TEXT, telefone TEXT, telefone2 TEXT)");
    $pdo->prepare("INSERT INTO planos_localidades VALUES (1,'N','Divinopolis','divinopolis','35500-000','Rua X','Seg a sexta','(37) 3016-1212',?)")->execute([$c['whatsapp_cidade'] ?? '(37) 3016-1212']);
    foreach (['contratos' => 'titulo TEXT, foto TEXT', 'blog' => 'titulo TEXT', 'depoimentos' => 'nome TEXT, depoimento TEXT', 'duvidas' => 'titulo TEXT, detalhes TEXT', 'slides' => 'foto TEXT'] as $t => $col) {
        $pdo->exec("CREATE TABLE $t (id INTEGER PRIMARY KEY, del TEXT DEFAULT 'N', locl_id TEXT DEFAULT '1', url TEXT, $col)");
    }
    $pdo->exec("INSERT INTO contratos (titulo, foto) VALUES ('Contrato SCM', 'logomarca.png')");
    $pdo->exec("INSERT INTO slides (foto) VALUES ('nao-existe.jpg')");
    $config = ['tsite' => 'Link Net', 'fone_2' => $c['whatsapp_painel'] ?? 'https://wa.me/553730161212?text=Vim%20pelo%20site', 'sobre' => 'Nossa Historia'];
    foreach (['id' => 1, 'vnt_1' => 1, 'vnt_2' => 1, 'vnt_3' => 1, 'vnt_4' => 1, 'social_facebook' => '', 'social_instagram' => '', 'social_youtube' => '', 'social_twitter' => '', 'url_1' => '', 'url_2' => '', 'url_3' => '', 'url_4' => '', 'url_5' => '', 'url_area_cliente' => ''] as $k => $v) { $config[$k] = $v; }
    $pdo->exec('CREATE TABLE tb_config (' . implode(',', array_keys($config)) . ')');
    $pdo->prepare('INSERT INTO tb_config VALUES (' . implode(',', array_fill(0, count($config), '?')) . ')')->execute(array_values($config));
    $st = $pdo->prepare("INSERT INTO planos (url, valor, cat_id, titulo, download, vnt_1, vnt_7) VALUES (?,?,?,?,?,'Watch TV','S')");
    foreach ($c['planos'] ?? [] as $p) { $st->execute([$p['url'], $p['valor'] ?? '99.90', $p['cat'] ?? '1', $p['titulo'] ?? '', $p['download'] ?? '']); }
    return $pdo;
}

function mysqli_report($x) { return true; }
function mysqli_init() { return new stdClass; }
function mysqli_options($c, $o, $v) { return true; }
function mysqli_real_connect(...$x) { return true; }
function mysqli_connect_error() { return null; }
function mysqli_close($c) { return true; }
function gethostbyname($h) { return '127.0.0.1'; }
function mysqli_query($c, $sql) {
    try { return new ResultadoFalso(bancoFalso()->query(str_replace('&&', 'AND', $sql))->fetchAll(PDO::FETCH_ASSOC)); }
    catch (PDOException $e) { fwrite(STDERR, 'SQL: ' . $e->getMessage() . "\n"); return false; }
}
function mysqli_num_rows($r) { return count($r->linhas); }
function mysqli_fetch_assoc($r) { return $r->proxima(); }
function mysqli_fetch_object($r) { $l = $r->proxima(); return $l === null ? null : (object) $l; }
function mysqli_fetch_row($r) { $l = $r->proxima(); return $l === null ? null : array_values($l); }
function mysqli_fetch_array($r) { $l = $r->proxima(); return $l === null ? null : array_merge(array_values($l), $l); }
