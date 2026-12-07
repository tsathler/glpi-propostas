<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use GlpiPlugin\Propostas\Regras;
use PHPUnit\Framework\TestCase;

/** Duplicar: a cópia leva o que está na tela, só nos campos permitidos. */
final class DuplicarTest extends TestCase
{
    public function testTelaSobrescreveSoCamposPermitidos(): void
    {
        $salvos = ['name' => 'A', 'empresa_cnpj' => '11', 'status' => 'enviada', 'validade_dias' => 15];
        $tela   = ['name' => 'B', 'empresa_cnpj' => '22', 'status' => 'aceita', 'id' => 9];

        $campos = Calculo::mesclarTela($salvos, $tela, ['name', 'empresa_cnpj', 'validade_dias']);

        self::assertSame('B', $campos['name']);
        self::assertSame('22', $campos['empresa_cnpj']);
        self::assertSame(15, $campos['validade_dias']);      // não veio da tela: fica o salvo
        self::assertSame('enviada', $campos['status']);       // fora da lista: a tela não muda
        self::assertArrayNotHasKey('id', $campos);
    }

    public function testValorEmListaNaTelaFicaOSalvo(): void
    {
        // Um campo enviado como lista (name[]=...) não vira "Array" na cópia.
        $campos = Calculo::mesclarTela(['name' => 'A', 'validade_dias' => 15], ['name' => ['x'], 'validade_dias' => ['1']], ['name', 'validade_dias']);
        self::assertSame(['name' => 'A', 'validade_dias' => 15], $campos);
    }

    public function testCopiaNaoSaiComCnpjOuRazaoSocialApagadosNaTela(): void
    {
        $salvos = ['empresa_cnpj' => '11.222.333/0001-81', 'empresa_razao_social' => 'Empresa X'];
        self::assertTrue(Regras::empresaApagadaNaTela($salvos, ['empresa_cnpj' => '']));
        self::assertTrue(Regras::empresaApagadaNaTela($salvos, ['empresa_razao_social' => '  ']));
        self::assertFalse(Regras::empresaApagadaNaTela($salvos, ['empresa_cnpj' => '11.222.333/0001-81']));
        self::assertFalse(Regras::empresaApagadaNaTela($salvos, []));
        // Proposta antiga sem CNPJ continua podendo ser duplicada.
        self::assertFalse(Regras::empresaApagadaNaTela(['empresa_cnpj' => null, 'empresa_razao_social' => ''], ['empresa_cnpj' => '', 'empresa_razao_social' => '']));
    }

    public function testSemTelaFicaOSalvo(): void
    {
        $salvos = ['name' => 'A'];
        self::assertSame($salvos, Calculo::mesclarTela($salvos, [], ['name']));
    }
}
