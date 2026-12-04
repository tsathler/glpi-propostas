<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Marca;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarcaTest extends TestCase
{
    /** @return array<string, array{mixed, ?string}> */
    public static function cores(): array
    {
        return [
            'com #'           => ['#1A2B3C', '#1a2b3c'],
            'sem #'           => ['1a2b3c', '#1a2b3c'],
            'curta'           => ['#abc', '#aabbcc'],
            'curta maiúscula' => ['#ABC', '#aabbcc'],
            'maiúscula sem #' => ['ABCDEF', '#abcdef'],
            '# repetido'      => ['##abc', '#aabbcc'],
            'espaços'         => ['  #123456 ', '#123456'],
            'espaços sem #'   => [' 1a2b3c ', '#1a2b3c'],
            'quebras nas pontas' => ["\n#fff\n", '#ffffff'],
            'quebra no meio'  => ["#fff\n#000", null],
            'quebra no número' => ["#12345\n6", null],
            'lixo depois'     => ['#fff url(x)', null],
            'rgb()'           => ['rgb(0,0,0)', null],
            'curta inválida'  => ['#ggg', null],
            'vazia'           => ['', null],
            'nula'            => [null, null],
            'letra inválida'  => ['#12345g', null],
            'tamanho errado'  => ['#1234', null],
            'injeção de CSS'  => ['#123456;}body{display:none', null],
            'nome de cor'     => ['red', null],
        ];
    }

    #[DataProvider('cores')]
    public function testCorValida(mixed $entrada, ?string $esperado): void
    {
        self::assertSame($esperado, Marca::corValida($entrada));
    }

    public function testTextoRodape(): void
    {
        self::assertSame('Copyright © 2026 Exemplo | Desenvolvido por TI', Marca::textoRodape("  Copyright © 2026 Exemplo |\n Desenvolvido   por TI  "));
        self::assertSame('', Marca::textoRodape(null));
        self::assertSame(Marca::RODAPE_MAXIMO, mb_strlen(Marca::textoRodape(str_repeat('é', 300))));
        // O escape acontece no Twig; aqui só se garante que vira uma linha só.
        self::assertSame('<script>alert(1)</script> x', Marca::textoRodape("<script>alert(1)</script>\n\n x"));
        self::assertSame('', Marca::textoRodape("\xff\xfe"));
    }

    public function testTextoComLimiteProprio(): void
    {
        self::assertSame(Marca::PRIVACIDADE_MAXIMO, mb_strlen(Marca::textoRodape(str_repeat('á', 1500), Marca::PRIVACIDADE_MAXIMO)));
        self::assertSame(3, mb_strlen(Marca::textoRodape('ááááá', 3)));
        self::assertSame('Linha um linha dois', Marca::textoRodape("Linha um

linha   dois", Marca::PRIVACIDADE_MAXIMO));
    }

    public function testPadroesSaoValidos(): void
    {
        self::assertSame(Marca::COR_PRINCIPAL_PADRAO, Marca::corValida(Marca::COR_PRINCIPAL_PADRAO));
        self::assertSame(Marca::COR_DESTAQUE_PADRAO, Marca::corValida(Marca::COR_DESTAQUE_PADRAO));
    }

    public function testArquivosEnviadosDeCampoMultiplo(): void
    {
        $campo = [
            'name'     => ['a.png', '', 'c.webp'],
            'type'     => ['image/png', '', 'image/webp'],
            'tmp_name' => ['/tmp/a', '', '/tmp/c'],
            'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_INI_SIZE],
            'size'     => [10, 0, 0],
        ];
        $arquivos = Marca::arquivosEnviados($campo);

        self::assertCount(2, $arquivos, 'o campo vazio sai');
        self::assertSame(['name' => 'a.png', 'type' => 'image/png', 'tmp_name' => '/tmp/a', 'error' => UPLOAD_ERR_OK, 'size' => 10], $arquivos[0]);
        self::assertSame(UPLOAD_ERR_INI_SIZE, $arquivos[1]['error'], 'o erro segue para a validação');
    }

    public function testArquivosEnviadosDeCampoSimplesEVazio(): void
    {
        $simples = ['name' => 'a.png', 'type' => 'image/png', 'tmp_name' => '/tmp/a', 'error' => UPLOAD_ERR_OK, 'size' => 10];

        self::assertSame([$simples], Marca::arquivosEnviados($simples));
        self::assertSame([], Marca::arquivosEnviados([]));
        self::assertSame([], Marca::arquivosEnviados(['name' => [''], 'type' => [''], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE], 'size' => [0]]));
    }

    public function testContraste(): void
    {
        self::assertEqualsWithDelta(21.0, Marca::contraste('#000000', '#ffffff'), 0.01);
        self::assertEqualsWithDelta(1.0, Marca::contraste('#777777', '#777777'), 0.0001);
    }

    /** @return array<string, array{string}> */
    public static function coresParaTextoBranco(): array
    {
        return [
            'laranja'       => ['#f97316'],
            'amarelo'       => ['#facc15'],
            'branco'        => ['#ffffff'],
            'quase branco'  => ['#fefefe'],
            'amarelo puro'  => ['#ffff00'],
            'verde puro'    => ['#00ff00'],
            'preto'         => ['#000000'],
            'azul padrão'   => [Marca::COR_DESTAQUE_PADRAO],
            'escuro padrão' => [Marca::COR_PRINCIPAL_PADRAO],
        ];
    }

    #[DataProvider('coresParaTextoBranco')]
    public function testLegivelComBranco(string $cor): void
    {
        $legivel = Marca::legivelComBranco($cor);

        self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $legivel);
        self::assertGreaterThanOrEqual(Marca::CONTRASTE_MINIMO, Marca::contraste($legivel, '#ffffff'));
        if (Marca::contraste($cor, '#ffffff') >= Marca::CONTRASTE_MINIMO) {
            self::assertSame($cor, $legivel, 'cor que já é legível não muda');
        }
    }

    public function testDimensoesAceitas(): void
    {
        self::assertTrue(Marca::dimensoesAceitas([800, 800]));
        self::assertTrue(Marca::dimensoesAceitas([2000, 2000]));
        self::assertFalse(Marca::dimensoesAceitas([2001, 2000]), 'um pixel acima do limite');
        self::assertFalse(Marca::dimensoesAceitas([5000, 5000]), '25 milhões de pixels');
        self::assertFalse(Marca::dimensoesAceitas([20000, 20000]), '400 milhões de pixels');
        self::assertFalse(Marca::dimensoesAceitas([0, 10]));
        self::assertFalse(Marca::dimensoesAceitas([-1, -1]));
        self::assertFalse(Marca::dimensoesAceitas(false));
        self::assertFalse(Marca::dimensoesAceitas([]));
    }

    public function testVagaLivre(): void
    {
        self::assertSame(1, Marca::vagaLivre([]));
        self::assertSame(2, Marca::vagaLivre([1, 3]));
        self::assertSame(4, Marca::vagaLivre([3, 1, 2]));
        self::assertSame(1, Marca::vagaLivre([2, 3]));
        self::assertSame(1, Marca::vagaLivre([0, 7, 99]), 'números fora da faixa não ocupam vaga');
        self::assertSame(Marca::DECORACAO_MAXIMO, Marca::vagaLivre(range(1, Marca::DECORACAO_MAXIMO - 1)));
        self::assertNull(Marca::vagaLivre(range(1, Marca::DECORACAO_MAXIMO)));
    }

    private static function pastaTemporaria(): string
    {
        $pasta = sys_get_temp_dir() . '/propostas-marca-' . bin2hex(random_bytes(4));
        mkdir($pasta);

        return $pasta;
    }

    public function testTrocaDeArquivoMantemAntigoSeNovoNaoExiste(): void
    {
        $pasta = self::pastaTemporaria();
        file_put_contents($pasta . '/logo.jpg', 'antigo');

        self::assertFalse(@Marca::trocarArquivo($pasta . '/logo.novo', $pasta . '/logo.png', [$pasta . '/logo.jpg', $pasta . '/logo.png']));
        self::assertSame('antigo', file_get_contents($pasta . '/logo.jpg'));
        array_map('unlink', glob($pasta . '/*') ?: []);
        rmdir($pasta);
    }

    public function testTrocaDeArquivoSubstitui(): void
    {
        $pasta = self::pastaTemporaria();
        file_put_contents($pasta . '/logo.jpg', 'antigo');
        file_put_contents($pasta . '/logo.novo', 'novo');

        self::assertTrue(Marca::trocarArquivo($pasta . '/logo.novo', $pasta . '/logo.png', [$pasta . '/logo.jpg', $pasta . '/logo.png']));
        self::assertSame('novo', file_get_contents($pasta . '/logo.png'));
        self::assertFileDoesNotExist($pasta . '/logo.jpg');
        self::assertFileDoesNotExist($pasta . '/logo.novo');
        array_map('unlink', glob($pasta . '/*') ?: []);
        rmdir($pasta);
    }

    public function testTituloDoEmailPassaPorTextoPuro(): void
    {
        $codigo = (string) file_get_contents(__DIR__ . '/../src/NotificationTargetProposta.php');
        self::assertStringContainsString("self::textoPuro((string) \$proposta->fields['name'])", $codigo);
    }
}
