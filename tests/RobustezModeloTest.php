<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use GlpiPlugin\Propostas\ValidaItem;
use PHPUnit\Framework\TestCase;

// Tradução do GLPI: no teste, o texto como veio.
if (!function_exists('__')) {
    eval('function __(string $s, string $d = ""): string { return $s; }');
}

/** O trait dos itens sem o GLPI: só a validação, que não toca no banco quando o item é válido. */
final class ItemSemGlpi
{
    use ValidaItem;

    /** @param array<string, mixed> $input */
    public function validar(array $input, bool $is_add): array|false
    {
        return $this->validarItem($input, $is_add);
    }
}

/** Casos de borda: criação a partir do modelo com entrada hostil (ids de outro modelo, regra de preço, remoção). */
final class RobustezModeloTest extends TestCase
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

    public function testDescontoAcimaDe100FicaODoModelo(): void
    {
        $copia = Calculo::itensDaCopia($this->modelo(), [], [12 => '250'], []);

        // Inválido, como na edição do item: fica o desconto do modelo.
        self::assertSame($this->modelo()[2]['desconto_pct'], $copia[2]['desconto_pct']);
    }

    public function testDescontoApagadoNaTelaViraZero(): void
    {
        $item = ['name' => 'Mensalidade', 'quantidade' => '1', 'valor_unitario' => '10'];

        foreach (['', '  '] as $vazio) {
            $r = (new ItemSemGlpi())->validar($item + ['desconto_pct' => $vazio], true);
            self::assertIsArray($r, var_export($vazio, true));
            self::assertSame(0.0, $r['desconto_pct']);
        }
        self::assertArrayNotHasKey('desconto_pct', (new ItemSemGlpi())->validar(['quantidade' => '2'], false), 'campo ausente fica ausente');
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

    public function testEditarItemComRegraNaoMudaDescricaoTipoNemRegra(): void
    {
        $travado = ['regra_preco' => 'travado', 'valor_modelo' => '100.0000'];
        self::assertSame(
            ['quantidade' => '3'],
            Calculo::mudancaNoItemDaProposta(['quantidade' => '3', 'name' => 'Outro', 'tipo' => 'pontual', 'regra_preco' => 'livre', 'valor_modelo' => '1'], $travado)
        );
    }

    public function testEditarItemSemRegraMudaDescricaoETipoMasNaoARegra(): void
    {
        $livre = ['regra_preco' => 'livre', 'valor_modelo' => null];
        self::assertSame(
            ['name' => 'Outro', 'tipo' => 'pontual', 'valor_unitario' => '1'],
            Calculo::mudancaNoItemDaProposta(['name' => 'Outro', 'tipo' => 'pontual', 'valor_unitario' => '1', 'regra_preco' => 'travado', 'valor_modelo' => '999'], $livre)
        );
    }

    public function testEditarItemBarraPrecoForaDaRegra(): void
    {
        $travado = ['regra_preco' => 'travado', 'valor_modelo' => '100.0000'];
        $minimo = ['regra_preco' => 'minimo', 'valor_modelo' => '100.0000'];
        self::assertSame('travado', Calculo::mudancaNoItemDaProposta(['valor_unitario' => '99.99'], $travado));
        self::assertSame('minimo', Calculo::mudancaNoItemDaProposta(['valor_unitario' => '99.9999'], $minimo));
        self::assertSame(['valor_unitario' => '150'], Calculo::mudancaNoItemDaProposta(['valor_unitario' => '150'], $minimo));
        self::assertSame(['valor_unitario' => '100'], Calculo::mudancaNoItemDaProposta(['valor_unitario' => '100'], $travado));
    }

    /**
     * O banco grava 4 casas: a regra confere o número já arredondado pela validação (casasDoBanco), que é o que
     * vai para o banco. Nada fica gravado abaixo do mínimo.
     */
    public function testEditarItemComRegraConfereAsQuatroCasasGravadas(): void
    {
        $minimo = ['regra_preco' => 'minimo', 'valor_modelo' => '100.0000'];
        $editar = static fn (string $valor): array|string => Calculo::mudancaNoItemDaProposta(
            (array) (new ItemSemGlpi())->validar(['valor_unitario' => $valor], false),
            $minimo
        );

        self::assertSame('minimo', $editar('99.99994'));
        self::assertSame(['valor_unitario' => 100.0], $editar('99.999949999999999999'));
        self::assertSame(['valor_unitario' => 100.0001], $editar('100.00009'));
    }

}
