<?php

/**
 * Confere a sintaxe dos templates Twig do plugin (tags abertas e fechadas, expressões) com o Twig do
 * GLPI, sem renderizar: só passam os filtros, funções e testes do Twig e os que as extensões do GLPI
 * registram. Uso: GLPI_DIR=/caminho/do/glpi php tests/twig-lint.php [pasta de templates]
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Extension\DebugExtension;
use Twig\Extra\String\StringExtension;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

$glpi = getenv('GLPI_DIR') ?: '';
require_once $glpi . '/vendor/autoload.php';

// Nomes que as extensões do GLPI registram: um filtro, função ou teste fora desta lista (e do Twig) é erro
// de digitação, que só apareceria como erro 500 ao abrir a página.
$nomes = ['Filter' => [], 'Function' => [], 'Test' => []];
foreach (glob($glpi . '/src/Glpi/Application/View/Extension/*.php') ?: [] as $extensao) {
    preg_match_all('/new Twig(Filter|Function|Test)\(\s*\'([^\']+)\'/', (string) file_get_contents($extensao), $m, PREG_SET_ORDER);
    foreach ($m as [, $tipo, $nome]) {
        $nomes[$tipo][] = $nome;
    }
}
if ($nomes['Filter'] === [] || $nomes['Function'] === []) {
    fwrite(STDERR, "GLPI_DIR sem as extensões Twig do GLPI (src/Glpi/Application/View/Extension).\n");
    exit(1);
}

$twig = new Environment(new ArrayLoader());
// As duas extensões do Twig que o TemplateRenderer do GLPI também carrega.
$twig->addExtension(new DebugExtension());
$twig->addExtension(new StringExtension());
$twig->registerUndefinedFunctionCallback(static fn (string $nome): TwigFunction|false => in_array($nome, $nomes['Function'], true) ? new TwigFunction($nome, static fn () => null) : false);
$twig->registerUndefinedFilterCallback(static fn (string $nome): TwigFilter|false => in_array($nome, $nomes['Filter'], true) ? new TwigFilter($nome, static fn () => null) : false);
$twig->registerUndefinedTestCallback(static fn (string $nome): TwigTest|false => in_array($nome, $nomes['Test'], true) ? new TwigTest($nome, static fn () => false) : false);

$erros = 0;
$arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1] ?? dirname(__DIR__) . '/templates'));
foreach ($arquivos as $arquivo) {
    if (!$arquivo->isFile() || !str_ends_with($arquivo->getFilename(), '.twig')) {
        continue;
    }
    try {
        $twig->parse($twig->tokenize(new Source((string) file_get_contents($arquivo->getPathname()), $arquivo->getFilename())));
    } catch (SyntaxError $e) {
        $erros++;
        fwrite(STDERR, $arquivo->getPathname() . ': ' . $e->getMessage() . PHP_EOL);
    }
}

echo $erros === 0 ? "Templates Twig: sintaxe ok.\n" : "Templates Twig com erro: {$erros}\n";
exit($erros === 0 ? 0 : 1);
