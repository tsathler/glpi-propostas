<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use PHPUnit\Framework\TestCase;

/** Auditoria: criação a partir do modelo com entrada hostil (ids de outro modelo, regra de preço, remoção). */
final class AuditoriaModeloTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private function modelo(): array
    {
        return [
            ['id' => 10, 'tipo' => 'recorrente', 'name' => 'Mensalidade', 'quantidade' => '1.00', 'valor_unitario' => '100.0000', 'desconto_pct' => '0.00', 'ordem' => 1, 'regra_preco' => 'travado'],
            ['id' => 11, 'tipo' => 'pontual', 'name' => 'Implantação', 'quantidade' => '1.00', 'valor_unitario' => '500.0000', 'desconto_pct' => '0.00', 'ordem' => 2, 'regra_preco' => 'minimo'],
            ['id' => 12, 'tipo' => 'pontual', 'name' => 'Extra', 'quantidade' => '2.00', 'valor_unitario' => '50.0000', 'desconto_pct' => '0.00', 'ordem' => 3, 'regra_preco' => 'livre'],
        ];
    }

    public function testIdsDeOutroModeloSaoIgnorados(): void
    {
        $copia = Calculo::itensDaCopia($this->modelo(), [999 => '1', 1 => '1'], [999 => '90'], [999 => '50']);

        self::assertCount(3, $copia);
        self::assertSame('100.0000', $copia[0]['valor_unitario']);
        self::assertSame('0.00', $copia[2]['desconto_pct']);
        self::assertSame('2.00', $copia[2]['quantidade']);
    }

    public function testChavesNaoNumericasNaoViramItem(): void
    {
        $copia = Calculo::itensDaCopia($this->modelo(), ['abc' => '1', '' => '1', '10x' => '1'], [], []);

        self::assertCount(3, $copia);
        self::assertSame('100.0000', $copia[0]['valor_unitario']);
    }

    public function testTravadoIgnoraValorDigitadoMasAceitaQuantidade(): void
    {
        $copia = Calculo::itensDaCopia($this->modelo(), [10 => '1'], [], [10 => '3']);

        self::assertSame('100.0000', $copia[0]['valor_unitario']);
        self::assertSame('100.0000', $copia[0]['valor_modelo']);
        self::assertSame('travado', $copia[0]['regra_preco']);
        self::assertSame(3.0, $copia[0]['quantidade']);
        self::assertArrayNotHasKey('_ajustado', $copia[0]);
    }

    public function testMinimoAbaixoDoPisoVoltaAoPisoEMarcaAjuste(): void
    {
        $copia = Calculo::itensDaCopia($this->modelo(), [11 => '0'], [], []);

        self::assertSame('500.0000', $copia[1]['valor_unitario']);
        self::assertTrue($copia[1]['_ajustado']);

        $acima = Calculo::itensDaCopia($this->modelo(), [11 => '750,50'], [], []);
        self::assertSame(750.5, $acima[1]['valor_unitario']);
        self::assertSame('500.0000', $acima[1]['valor_modelo']);
    }

    public function testQuantidadeZeroOuMinusculaMantemADoModelo(): void
    {
        $copia = Calculo::itensDaCopia($this->modelo(), [], [], [12 => '0', 11 => '0.004', 10 => '-2']);

        self::assertSame('2.00', $copia[2]['quantidade']);
        self::assertSame('1.00', $copia[1]['quantidade']);
        self::assertSame('1.00', $copia[0]['quantidade']);
    }

    public function testDescontoAcimaDe100FicaEm100(): void
    {
        $copia = Calculo::itensDaCopia($this->modelo(), [], [12 => '250'], []);

        self::assertSame(100.0, $copia[2]['desconto_pct']);
    }

    public function testItemTravadoNaoPodeSerRemovidoMasLivreSim(): void
    {
        $travado = ['regra_preco' => 'travado', 'valor_modelo' => '100.0000'];
        $semPreco = ['regra_preco' => 'travado', 'valor_modelo' => null];

        self::assertTrue(Calculo::temRegra($travado));
        self::assertFalse(Calculo::temRegra($semPreco)); // dado incompleto: vale como livre
        self::assertFalse(Calculo::temRegra(['regra_preco' => 'livre', 'valor_modelo' => '1']));
        self::assertTrue(Calculo::listaFechada([$travado, ['regra_preco' => 'livre', 'valor_modelo' => null]]));
        self::assertFalse(Calculo::listaFechada([$semPreco]));
    }

    public function testEditarItemRespeitaARegraDaProposta(): void
    {
        // Proposta guarda a regra e o preço do modelo; a mudança de preço passa por precoPermitido.
        self::assertFalse(Calculo::precoPermitido('travado', '100.0000', 99.99));
        self::assertTrue(Calculo::precoPermitido('travado', '100.0000', 100.00001)); // 4 casas: igual
        self::assertFalse(Calculo::precoPermitido('minimo', '100.0000', 99.9999));
        self::assertTrue(Calculo::precoPermitido('minimo', '100.0000', 100.0));
    }

    public function testErrosDoItemRecusaNumeroForaDoFormato(): void
    {
        self::assertSame(['quantidade'], Calculo::errosDoItem(['quantidade' => '0'], true));
        self::assertSame(['quantidade'], Calculo::errosDoItem(['quantidade' => '1e3'], true));
        self::assertSame(['valor_unitario'], Calculo::errosDoItem(['valor_unitario' => '-1'], true));
        self::assertSame(['valor_unitario'], Calculo::errosDoItem(['valor_unitario' => ['1']], true));
        self::assertSame(['desconto_pct'], Calculo::errosDoItem(['desconto_pct' => '100.01'], true));
        self::assertSame([], Calculo::errosDoItem(['quantidade' => '1', 'valor_unitario' => '0', 'desconto_pct' => '100'], true));
    }

    public function testNomeAutomaticoCortaEm255(): void
    {
        $nome = Calculo::nomeAutomatico(str_repeat('é', 200), str_repeat('ç', 200));

        self::assertSame(255, mb_strlen($nome));
        self::assertSame('Proposta', Calculo::nomeAutomatico('  ', ''));
        self::assertSame('Modelo – Empresa', Calculo::nomeAutomatico(' Modelo ', ' Empresa '));
    }

    public function testMesclarTelaIgnoraCamposDeEstado(): void
    {
        $campos = Calculo::mesclarTela(['name' => 'A', 'status' => 'aceita'], ['status' => 'rascunho', 'name' => 'B'], ['name']);

        self::assertSame('B', $campos['name']);
        self::assertSame('aceita', $campos['status']);
    }
}
