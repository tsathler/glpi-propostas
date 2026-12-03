<?php

/**
 * Confere a sintaxe dos templates Twig do plugin (tags abertas e fechadas, expressões) com o Twig do
 * GLPI, sem renderizar: funções e filtros do GLPI que o Twig puro não conhece são aceitos como
 * existentes. Uso: GLPI_DIR=/caminho/do/glpi php tests/twig-lint.php
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

$glpi = getenv('GLPI_DIR') ?: '';
require_once $glpi . '/vendor/autoload.php';

$twig = new Environment(new ArrayLoader());
$twig->registerUndefinedFunctionCallback(static fn (string $nome): TwigFunction => new TwigFunction($nome, static fn () => null));
$twig->registerUndefinedFilterCallback(static fn (string $nome): TwigFilter => new TwigFilter($nome, static fn () => null));
$twig->registerUndefinedTestCallback(static fn (string $nome): TwigTest => new TwigTest($nome, static fn () => false));

$erros = 0;
$arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/templates'));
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
