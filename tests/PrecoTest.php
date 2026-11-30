<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use PHPUnit\Framework\TestCase;

/** Regra de preço dos itens do modelo (livre, travado, mínimo). */
final class PrecoTest extends TestCase
{
    public function testPrecoPermitido(): void
    {
        self::assertTrue(Calculo::precoPermitido('livre', null, 0.0));
        self::assertTrue(Calculo::precoPermitido('livre', 210.73, 1.0));
        self::assertTrue(Calculo::precoPermitido('travado', '210.7300', 210.73));
        self::assertFalse(Calculo::precoPermitido('travado', '210.7300', 210.74));
        self::assertTrue(Calculo::precoPermitido('minimo', '210.7300', 210.73));
        self::assertTrue(Calculo::precoPermitido('minimo', '210.7300', 300.0));
        self::assertFalse(Calculo::precoPermitido('minimo', '210.7300', 210.72));
        self::assertTrue(Calculo::precoPermitido('minimo', null, 1.0));   // dado incompleto: livre
        self::assertTrue(Calculo::precoPermitido('xyz', '210.73', 1.0));  // regra desconhecida: livre
    }

    public function testNormalizarRegra(): void
    {
        self::assertSame('travado', Calculo::normalizarRegra('travado'));
        self::assertSame('livre', Calculo::normalizarRegra(null));
        self::assertSame('livre', Calculo::normalizarRegra('TRAVADO'));
    }

    public function testListaFechada(): void
    {
        self::assertFalse(Calculo::listaFechada([]));
        self::assertFalse(Calculo::listaFechada([['regra_preco' => 'livre', 'valor_modelo' => null]]));
        self::assertFalse(Calculo::listaFechada([['regra_preco' => 'travado', 'valor_modelo' => null]]));
        self::assertTrue(Calculo::listaFechada([
            ['regra_preco' => 'livre', 'valor_modelo' => null],
            ['regra_preco' => 'minimo', 'valor_modelo' => '372.8300'],
        ]));
    }

    public function testCopiaRespeitaRegra(): void
    {
        $modelo = [
            ['id' => 1, 'valor_unitario' => '250.0000', 'desconto_pct' => '0.00', 'regra_preco' => 'travado'],
            ['id' => 2, 'valor_unitario' => '210.7300', 'desconto_pct' => '0.00', 'regra_preco' => 'minimo'],
            ['id' => 3, 'valor_unitario' => '372.8300', 'desconto_pct' => '0.00', 'regra_preco' => 'minimo'],
            ['id' => 4, 'valor_unitario' => '100.0000', 'desconto_pct' => '0.00', 'regra_preco' => 'livre'],
        ];
        $copia = Calculo::itensDaCopia($modelo, [1 => '999', 2 => '200', 3 => '400', 4 => '50'], [1 => '7']);

        self::assertSame(250.0, (float) $copia[0]['valor_unitario']);   // travado ignora o digitado
        self::assertSame(7.0, (float) $copia[0]['desconto_pct']);       // desconto livre
        self::assertSame(210.73, (float) $copia[1]['valor_unitario']);  // abaixo do piso: vira o piso
        self::assertTrue($copia[1]['_ajustado'] ?? false);
        self::assertSame(400.0, (float) $copia[2]['valor_unitario']);   // acima do piso: fica
        self::assertArrayNotHasKey('_ajustado', $copia[2]);
        self::assertSame(50.0, (float) $copia[3]['valor_unitario']);
        self::assertSame('210.7300', $copia[1]['valor_modelo']);        // piso = preço do modelo
        self::assertNull($copia[3]['valor_modelo']);                     // livre não guarda piso
        self::assertSame('minimo', $copia[1]['regra_preco']);
    }

    public function testNumeroParaCampo(): void
    {
        self::assertSame('210,73', Calculo::numeroParaCampo('210.7300'));
        self::assertSame('250,00', Calculo::numeroParaCampo('250.0000'));
        self::assertSame('0,0125', Calculo::numeroParaCampo('0.0125'));
        self::assertSame('1500,00', Calculo::numeroParaCampo('1500.00'));
        self::assertSame('0,00', Calculo::numeroParaCampo('0.00'));
        self::assertSame('210,735', Calculo::numeroParaCampo('210.7350'));
        // Volta igual pela leitura do formulário.
        self::assertSame('1500.00', Calculo::normalizarNumero(Calculo::numeroParaCampo('1500.00')));
        self::assertSame('210.73', Calculo::normalizarNumero(Calculo::numeroParaCampo('210.7300')));
    }

    public function testCasasDecimais(): void
    {
        self::assertSame(4, Calculo::casasDecimais('0.0125'));
        self::assertSame(3, Calculo::casasDecimais('0.1250'));
        self::assertSame(2, Calculo::casasDecimais('210.7300'));
        self::assertSame(2, Calculo::casasDecimais(250));
        self::assertSame(2, Calculo::casasDecimais(0.1));
        self::assertSame(4, Calculo::casasDecimais(6.66666));   // mais de 4 casas: corta em 4
    }

    public function testPrecoUnitarioFinal(): void
    {
        // Com as casas do preço original: R$ 210,73 com 10% é R$ 189,66, não 189,657.
        self::assertSame(0.0125, Calculo::precoUnitarioFinal('0.0125', '0'));
        self::assertSame(0.0113, Calculo::precoUnitarioFinal('0.0125', '10'));
        self::assertSame(6.67, Calculo::precoUnitarioFinal(10, 33.33));
        self::assertSame(189.66, Calculo::precoUnitarioFinal('210.7300', '10.00'));
    }

    public function testMoeda(): void
    {
        self::assertSame('R$ 0,0125', Calculo::moeda(0.0125));
        self::assertSame('R$ 1.234,50', Calculo::moeda(1234.5));
        self::assertSame('R$ 250,00', Calculo::moeda(250));
        self::assertSame('R$ 6,667', Calculo::moeda(6.667));
    }

    public function testCopiaDeModeloAntigoSemRegra(): void
    {
        $copia = Calculo::itensDaCopia([['id' => 1, 'valor_unitario' => '10.0000', 'desconto_pct' => '0.00']], [1 => '5']);
        self::assertSame('livre', $copia[0]['regra_preco']);
        self::assertSame(5.0, (float) $copia[0]['valor_unitario']);
    }
}
