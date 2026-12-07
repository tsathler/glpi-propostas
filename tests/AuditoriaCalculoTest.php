<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Auditoria: arredondamento, limites, regra de preço, cópia do modelo e estabilidade dos hashes. */
final class AuditoriaCalculoTest extends TestCase
{
    // ---- subtotal e totais ----

    #[DataProvider('subtotais')]
    public function testSubtotal(float|int|string $q, float|int|string $v, float|int|string $d, float $esperado): void
    {
        self::assertSame($esperado, Calculo::subtotal($q, $v, $d));
    }

    /** @return array<string, array{0: mixed, 1: mixed, 2: mixed, 3: float}> */
    public static function subtotais(): array
    {
        return [
            'metade 1.005'          => [1, 1.005, 0, 1.01],
            'metade 0.285'          => [1, 0.285, 0, 0.29],
            'metade 2.675'          => [1, 2.675, 0, 2.68],
            'desconto 100%'         => [2, 10, 100, 0.0],
            'quantidade zero'       => [0, 10, 0, 0.0],
            'valor zero'            => [3, 0, 10, 0.0],
            'strings decimais'      => ['3', '19.90', '10', 53.73],
            'quantidade fracionada' => [0.5, 99.99, 0, 50.0],
            'preço de 4 casas'      => [1000, 0.0125, 0, 12.5],
            'desconto 33,33'        => [1, 100, 33.33, 66.67],
        ];
    }

    public function testTotaisSomaPorTipoEArredondaDepois(): void
    {
        $itens = [
            ['tipo' => 'recorrente', 'quantidade' => 1, 'valor_unitario' => '0.0100', 'desconto_pct' => 0],
            ['tipo' => 'recorrente', 'quantidade' => 2, 'valor_unitario' => '0.0100', 'desconto_pct' => 0],
            ['tipo' => 'pontual', 'quantidade' => '1.00', 'valor_unitario' => '100.0000', 'desconto_pct' => '10.00'],
        ];
        self::assertSame(['recorrente' => 0.03, 'pontual' => 90.0], Calculo::totais($itens));
        self::assertSame(['recorrente' => 0.0, 'pontual' => 0.0], Calculo::totais([]));
    }

    public function testTotaisAceitaGerador(): void
    {
        $g = (static function () {
            yield ['tipo' => 'pontual', 'quantidade' => 1, 'valor_unitario' => 5, 'desconto_pct' => 0];
        })();
        self::assertSame(5.0, Calculo::totais($g)['pontual']);
    }

    // ---- validação ----

    /**
     * @param array<string, mixed> $input
     * @param list<string> $erros
     */
    #[DataProvider('itensComErro')]
    public function testErrosDoItem(array $input, array $erros): void
    {
        self::assertSame($erros, Calculo::errosDoItem($input));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<string>}> */
    public static function itensComErro(): array
    {
        return [
            'tudo válido'            => [['quantidade' => '1.5', 'valor_unitario' => '10.25', 'desconto_pct' => '100'], []],
            'campos ausentes'        => [[], []],
            'nulo é ignorado'        => [['quantidade' => null], []],
            'quantidade zero'        => [['quantidade' => '0'], ['quantidade']],
            'quantidade 0,004'       => [['quantidade' => '0.004'], ['quantidade']],
            'quantidade 0,005 vale'  => [['quantidade' => '0.005'], []],
            'quantidade negativa'    => [['quantidade' => '-1'], ['quantidade']],
            'quantidade vazia'       => [['quantidade' => ''], ['quantidade']],
            'quantidade expoente'    => [['quantidade' => '1e3'], ['quantidade']],
            'quantidade lista'       => [['quantidade' => ['1']], ['quantidade']],
            'valor negativo'         => [['valor_unitario' => '-0.01'], ['valor_unitario']],
            'valor zero vale'        => [['valor_unitario' => '0'], []],
            'valor no limite'        => [['valor_unitario' => '1000000000000000'], ['valor_unitario']],
            'valor abaixo do limite' => [['valor_unitario' => '999999999999999'], []],
            'valor expoente'         => [['valor_unitario' => '1e3'], ['valor_unitario']],
            'valor .5'               => [['valor_unitario' => '.5'], ['valor_unitario']],
            'valor 5.'               => [['valor_unitario' => '5.'], ['valor_unitario']],
            'valor texto'            => [['valor_unitario' => 'abc'], ['valor_unitario']],
            'valor lista'            => [['valor_unitario' => ['1']], ['valor_unitario']],
            'valor float'            => [['valor_unitario' => 0.0125], []],
            'quantidade no limite'   => [['quantidade' => '1000000000000'], ['quantidade']],
            'quantidade gigante'     => [['quantidade' => '99999999999999'], ['quantidade']],
            'quantidade abaixo do limite' => [['quantidade' => '999999999999.99'], []],
            'quantidade lista'       => [['quantidade' => ['1']], ['quantidade']],
            'desconto 100,01'        => [['desconto_pct' => '100.01'], ['desconto_pct']],
            'desconto 100 vale'      => [['desconto_pct' => '100.00'], []],
            'desconto negativo'      => [['desconto_pct' => '-1'], ['desconto_pct']],
            'desconto vazio'         => [['desconto_pct' => ''], ['desconto_pct']],
            'três erros'             => [['quantidade' => '0', 'valor_unitario' => 'x', 'desconto_pct' => '101'], ['quantidade', 'valor_unitario', 'desconto_pct']],
        ];
    }

    public function testDecimalSimples(): void
    {
        foreach (['0', '12', '12.5', '-3', '-3.25', 7, 7.5] as $ok) {
            self::assertTrue(Calculo::decimalSimples($ok), var_export($ok, true));
        }
        foreach (['', ' 1', '1 ', '1,5', '1e3', '.5', '5.', '--1', '+1', 'abc', null, [], true] as $ruim) {
            self::assertFalse(Calculo::decimalSimples($ruim), var_export($ruim, true));
        }
    }

    // ---- leitura de números ----

    #[DataProvider('numeros')]
    public function testNormalizarNumero(string $entrada, string $esperado): void
    {
        self::assertSame($esperado, Calculo::normalizarNumero($entrada));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function numeros(): array
    {
        return [
            'brasileiro'          => ['1.234,56', '1234.56'],
            'milhões'             => ['12.345.678,9', '12345678.9'],
            'só vírgula'          => ['0,125', '0.125'],
            'milhar sem decimais' => ['1.500', '1500'],
            'milhar duplo'        => ['12.000.000', '12000000'],
            'decimal com ponto'   => ['1.5', '1.5'],
            'decimal 0.125'       => ['0.125', '0.125'],
            'zero à esquerda'     => ['01.500', '01.500'],
            'americano recusado'  => ['1,234.56', '1,234.56'],
            'espaços'             => ['  12,5  ', '12.5'],
            'vazio'               => ['', ''],
            'expoente intacto'    => ['1e3', '1e3'],
            'texto intacto'       => ['abc', 'abc'],
            'ponto solto com vírgula' => ['1.5,00', '1.5,00'],
            'ponto solto 2'       => ['0.5,5', '0.5,5'],
            'milhar e vírgula'    => ['12.000.000,50', '12000000.50'],
        ];
    }

    public function testLerValor(): void
    {
        self::assertSame(1500.0, Calculo::lerValor('1.500'));
        self::assertSame(1.5, Calculo::lerValor('1,5'));
        self::assertSame(1234.56, Calculo::lerValor('1.234,56'));
        self::assertSame(0.0, Calculo::lerValor('0'));
        self::assertSame(3.0, Calculo::lerValor(3));
        self::assertSame(2.5, Calculo::lerValor(2.5));
        foreach (['', ' ', '-1', '1e3', 'abc', '.5', '5.', '1,234.56', -1, -0.5, NAN, ['1'], [], null] as $nulo) {
            self::assertNull(Calculo::lerValor($nulo), var_export($nulo, true));
        }
    }

    #[DataProvider('camposDeEdicao')]
    public function testNumeroParaCampoVoltaIgual(string $banco, string $campo, float $valor): void
    {
        self::assertSame($campo, Calculo::numeroParaCampo($banco));
        // O que a tela mostra volta igual pela normalização do servidor.
        self::assertSame($valor, Calculo::lerValor($campo));
    }

    /** @return array<string, array{0: string, 1: string, 2: float}> */
    public static function camposDeEdicao(): array
    {
        return [
            'inteiro'      => ['250.0000', '250,00', 250.0],
            'dois dígitos' => ['210.7300', '210,73', 210.73],
            'um dígito'    => ['1.2000', '1,20', 1.2],
            'quatro'       => ['0.0125', '0,0125', 0.0125],
            'três'         => ['10.0010', '10,001', 10.001],
            'mil'          => ['1500.0000', '1500,00', 1500.0],
            'milhão'       => ['1234567.5000', '1234567,50', 1234567.5],
            'zero'         => ['0.0000', '0,00', 0.0],
        ];
    }

    // ---- casas, moeda, preço final ----

    public function testCasasDecimais(): void
    {
        self::assertSame(2, Calculo::casasDecimais(0));
        self::assertSame(2, Calculo::casasDecimais(250));
        self::assertSame(2, Calculo::casasDecimais('210.7300'));
        self::assertSame(3, Calculo::casasDecimais('0.0120'));
        self::assertSame(4, Calculo::casasDecimais(0.0125));
        self::assertSame(4, Calculo::casasDecimais('1.23456'));  // o banco só guarda 4
        self::assertSame(2, Calculo::casasDecimais(0.00004));    // arredonda a 0,0000
        self::assertSame(2, Calculo::casasDecimais('abc'));
    }

    public function testMoeda(): void
    {
        self::assertSame('R$ 0,00', Calculo::moeda(0));
        self::assertSame('R$ 1.234,50', Calculo::moeda(1234.5));
        self::assertSame('R$ 0,0125', Calculo::moeda('0.0125'));
        self::assertSame('R$ 1.000.000,00', Calculo::moeda('1000000.0000'));
    }

    public function testPrecoUnitarioFinal(): void
    {
        self::assertSame(189.66, Calculo::precoUnitarioFinal('210.7300', '10.00'));
        self::assertSame(0.0113, Calculo::precoUnitarioFinal('0.0125', 10));
        self::assertSame(0.0, Calculo::precoUnitarioFinal(50, 100));
        self::assertSame(50.0, Calculo::precoUnitarioFinal(50, 0));
    }

    // ---- regra de preço ----

    public function testPrecoPermitidoComparaEmQuatroCasas(): void
    {
        // Diferença menor que a precisão da coluna (4 casas) é igualdade.
        self::assertTrue(Calculo::precoPermitido('travado', '210.7300', 210.730001));
        self::assertTrue(Calculo::precoPermitido('travado', '210.7300', 210.72999));
        self::assertFalse(Calculo::precoPermitido('travado', '210.7300', 210.7301));
        self::assertTrue(Calculo::precoPermitido('minimo', '210.7300', 210.72999));
        self::assertFalse(Calculo::precoPermitido('minimo', '210.7300', 210.7299));
        self::assertTrue(Calculo::precoPermitido('minimo', '0.0000', 0.0));
        self::assertFalse(Calculo::precoPermitido('travado', '0.0000', 0.0001));
        self::assertTrue(Calculo::precoPermitido('travado', 'abc', 5.0));   // modelo não numérico: livre
        self::assertTrue(Calculo::precoPermitido('travado', '', 5.0));
        self::assertTrue(Calculo::precoPermitido('TRAVADO', '10', 1.0));    // regra desconhecida: livre
    }

    public function testTemRegraExigePrecoDoModelo(): void
    {
        self::assertTrue(Calculo::temRegra(['regra_preco' => 'minimo', 'valor_modelo' => '0.0000']));
        self::assertFalse(Calculo::temRegra(['regra_preco' => 'minimo', 'valor_modelo' => null]));
        self::assertFalse(Calculo::temRegra(['regra_preco' => 'livre', 'valor_modelo' => '10']));
        self::assertFalse(Calculo::temRegra([]));
        self::assertTrue(Calculo::listaFechada(new \ArrayIterator([['regra_preco' => 'travado', 'valor_modelo' => 1]])));
    }

    // ---- cópia do modelo ----

    /** @return list<array<string, mixed>> */
    private static function modelo(): array
    {
        return [
            ['id' => 1, 'tipo' => 'recorrente', 'name' => 'A', 'quantidade' => '1.00', 'valor_unitario' => '100.0000', 'desconto_pct' => '0.00', 'regra_preco' => 'livre'],
            ['id' => 2, 'tipo' => 'recorrente', 'name' => 'B', 'quantidade' => '1.00', 'valor_unitario' => '100.0000', 'desconto_pct' => '5.00', 'regra_preco' => 'travado'],
            ['id' => 3, 'tipo' => 'pontual', 'name' => 'C', 'quantidade' => '2.00', 'valor_unitario' => '100.0000', 'desconto_pct' => '0.00', 'regra_preco' => 'minimo'],
        ];
    }

    public function testCopiaSemDigitadoMantemModelo(): void
    {
        $c = Calculo::itensDaCopia(self::modelo(), []);
        self::assertSame('100.0000', $c[0]['valor_unitario']);
        self::assertNull($c[0]['valor_modelo']);
        self::assertSame('100.0000', $c[1]['valor_modelo']);
        self::assertSame('100.0000', $c[2]['valor_modelo']);
        self::assertArrayNotHasKey('_ajustado', $c[2]);
    }

    public function testCopiaRespeitaRegras(): void
    {
        $c = Calculo::itensDaCopia(self::modelo(), [1 => '80.5', 2 => '1', 3 => '99.99'], [1 => '10', 2 => '0', 3 => '1000'], [3 => '5']);
        self::assertSame(80.5, $c[0]['valor_unitario']);
        self::assertSame(10.0, $c[0]['desconto_pct']);
        self::assertSame('100.0000', $c[1]['valor_unitario']);          // travado ignora o digitado
        self::assertSame(0.0, $c[1]['desconto_pct']);                   // desconto é livre
        self::assertSame('100.0000', $c[2]['valor_unitario']);          // abaixo do piso: fica no piso
        self::assertTrue($c[2]['_ajustado']);
        self::assertSame(100.0, $c[2]['desconto_pct']);                 // acima de 100 vira 100
        self::assertSame(5.0, $c[2]['quantidade']);
    }

    public function testCopiaMinimoAceitaIgualEMais(): void
    {
        $c = Calculo::itensDaCopia(self::modelo(), [3 => '100'], [], []);
        self::assertSame(100.0, $c[2]['valor_unitario']);
        self::assertArrayNotHasKey('_ajustado', $c[2]);
        $c = Calculo::itensDaCopia(self::modelo(), [3 => '100.5']);
        self::assertSame(100.5, $c[2]['valor_unitario']);
    }

    /** @param array<int, mixed> $valores */
    #[DataProvider('digitadosInvalidos')]
    public function testCopiaIgnoraInvalidos(array $valores): void
    {
        $c = Calculo::itensDaCopia(self::modelo(), $valores, $valores, $valores);
        self::assertSame('100.0000', $c[0]['valor_unitario']);
        self::assertSame('0.00', $c[0]['desconto_pct']);
        self::assertSame('1.00', $c[0]['quantidade']);
    }

    /** @return array<string, array{0: array<int, mixed>}> */
    public static function digitadosInvalidos(): array
    {
        return [
            'vazio'        => [[1 => '']],
            'negativo'     => [[1 => '-5']],
            'expoente'     => [[1 => '1e3']],
            'texto'        => [[1 => 'abc']],
            'limite'       => [[1 => '1000000000000000']],
            'limite float' => [[1 => 1e15]],
            'nulo'         => [[1 => null]],
            'nan'          => [[1 => NAN]],
            'infinito'     => [[1 => INF]],
            'ausente'      => [[]],
            'id errado'    => [[99 => '5']],
        ];
    }

    public function testCopiaQuantidadeQueArredondaParaZeroMantemModelo(): void
    {
        foreach (['0', '0.004', '0,004'] as $q) {
            $c = Calculo::itensDaCopia(self::modelo(), [], [], [3 => $q]);
            self::assertSame('2.00', $c[2]['quantidade'], $q);
        }
        $c = Calculo::itensDaCopia(self::modelo(), [], [], [3 => '0.005']);
        self::assertSame(0.01, $c[2]['quantidade']);
    }

    /** Quantidade que não cabe no banco mantém a do modelo, em vez de a proposta nascer sem o item. */
    public function testCopiaQuantidadeGiganteMantemModelo(): void
    {
        foreach (['99999999999999', '1000000000000', '1.000.000.000.000'] as $q) {
            $c = Calculo::itensDaCopia(self::modelo(), [], [], [3 => $q]);
            self::assertSame('2.00', $c[2]['quantidade'], $q);
        }
        $c = Calculo::itensDaCopia(self::modelo(), [], [], [3 => '999999999999.99']);
        self::assertSame(999999999999.99, $c[2]['quantidade']);
    }

    /** Campo mandado como lista (_modelo_valores[id][]=...) é ignorado, sem aviso do PHP. */
    public function testCopiaIgnoraCamposEmLista(): void
    {
        $c = Calculo::itensDaCopia(self::modelo(), [3 => ['5']], [3 => ['10']], [3 => ['7']]);
        self::assertSame(Calculo::itensDaCopia(self::modelo(), []), $c);
    }

    public function testCopiaPontoEVirgula(): void
    {
        // Campo numérico do navegador: o ponto é decimal. Texto com vírgula: ponto é milhar.
        self::assertSame(1.125, Calculo::itensDaCopia(self::modelo(), [1 => '1.125'])[0]['valor_unitario']);
        self::assertSame(1500.0, Calculo::itensDaCopia(self::modelo(), [1 => '1.500,00'])[0]['valor_unitario']);
        self::assertSame(1.5, Calculo::itensDaCopia(self::modelo(), [1 => '1.500'])[0]['valor_unitario']);
        self::assertSame(1.5, Calculo::itensDaCopia(self::modelo(), [1 => '1,5'])[0]['valor_unitario']);
    }

    public function testCopiaNaoMudaOrdemNemLinhasDoModelo(): void
    {
        $c = Calculo::itensDaCopia(self::modelo(), [1 => '1']);
        self::assertSame([1, 2, 3], array_column($c, 'id'));
        self::assertSame([], Calculo::itensDaCopia([], [1 => '1']));
    }

    // ---- hashes ----

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>, 3: array<string, mixed>} */
    private static function proposta(): array
    {
        $cab = [
            'numero' => 'PROP-0001', 'versao' => 1, 'titulo' => 'Título', 'emissao' => '2026-12-01 10:00:00',
            'validade_dias' => 15, 'aviso_previo' => 30, 'condicoes' => 'Pagamento em 30 dias',
            'razao_social' => 'Empresa Ltda', 'cnpj' => '11.222.333/0001-81',
            'nome_fantasia' => 'Empresa', 'solicitante' => 'Maria', 'exibicao' => 'total',
        ];
        $itens = [
            ['tipo' => 'recorrente', 'name' => 'Mensalidade', 'quantidade' => '2.00', 'valor_unitario' => '100.5000', 'desconto_pct' => '10.00'],
            ['tipo' => 'pontual', 'name' => 'Setup', 'quantidade' => '1.00', 'valor_unitario' => '0.0125', 'desconto_pct' => '0.00'],
        ];
        $blocos = [
            ['titulo' => 'Escopo', 'conteudo' => 'Texto', 'depois' => false],
            ['titulo' => 'Notas', 'conteudo' => 'Mais', 'depois' => true],
        ];
        $aceite = ['nome' => 'João', 'cpf' => '123.456.789-09', 'momento' => 1796000000, 'declaracao' => 'Li e aceito.'];

        return [$cab, $itens, $blocos, $aceite];
    }

    /** Código da proposta acima com cargo "Diretor" e chave "chave". */
    private static function h(array $cab, array $itens, ?array $blocos = null, string $cargo = 'Diretor', ?array $aceite = null, string $chave = 'chave'): string
    {
        [, , $b, $a] = self::proposta();

        return Calculo::hashValores($cab, $itens, $blocos ?? $b, $cargo, $aceite ?? $a, $chave);
    }

    public function testHashEstavelEEmFormatoSha256(): void
    {
        [$cab, $itens] = self::proposta();
        $h = self::h($cab, $itens);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $h);
        self::assertSame($h, self::h($cab, $itens));
    }

    public function testHashIgnoraRepresentacaoDosNumeros(): void
    {
        [$cab, $itens] = self::proposta();
        $base = self::h($cab, $itens);
        $outro = $itens;
        // O banco devolve string "2.00"; a tela, int/float: o mesmo valor, o mesmo hash.
        $outro[0]['quantidade'] = 2;
        $outro[0]['valor_unitario'] = 100.5;
        $outro[0]['desconto_pct'] = 10;
        $outro[1]['valor_unitario'] = '0.01250';
        $outro[1]['quantidade'] = 1.0;
        self::assertSame($base, self::h($cab, $outro));
        $cab2 = $cab;
        $cab2['versao'] = '1';
        $cab2['validade_dias'] = '15';
        self::assertSame($base, self::h($cab2, $itens));
    }

    /** @return array<string, array{0: string}> */
    public static function mudancasDeItem(): array
    {
        return ['quantidade' => ['quantidade'], 'valor' => ['valor_unitario'], 'desconto' => ['desconto_pct'], 'tipo' => ['tipo'], 'nome' => ['name']];
    }

    #[DataProvider('mudancasDeItem')]
    public function testHashMudaComQualquerCampoDoItem(string $campo): void
    {
        [$cab, $itens] = self::proposta();
        $base = self::h($cab, $itens);
        $novo = $itens;
        $novo[0][$campo] = match ($campo) {
            'quantidade'     => '3.00',
            'valor_unitario' => '100.5001',
            'desconto_pct'   => '10.01',
            'tipo'           => 'pontual',
            default          => 'Outro',
        };
        self::assertNotSame($base, self::h($cab, $novo));
    }

    public function testHashMudaComPrecoDeQuartaCasa(): void
    {
        [$cab, $itens] = self::proposta();
        $novo = $itens;
        $novo[1]['valor_unitario'] = '0.0126';
        self::assertNotSame(self::h($cab, $itens), self::h($cab, $novo));
    }

    public function testHashDependeDaOrdemDosItens(): void
    {
        [$cab, $itens] = self::proposta();
        self::assertNotSame(self::h($cab, $itens), self::h($cab, array_reverse($itens)));
    }

    public function testHashIgnoraChavesDoArrayDeItens(): void
    {
        [$cab, $itens] = self::proposta();
        self::assertSame(self::h($cab, $itens), self::h($cab, [5 => $itens[0], 9 => $itens[1]]));
    }

    public function testHashCobreTudoQueOClienteVe(): void
    {
        [$cab, $itens, $blocos, $aceite] = self::proposta();
        $base = self::h($cab, $itens);

        $mud = [];
        foreach (['numero', 'versao', 'titulo', 'emissao', 'validade_dias', 'aviso_previo', 'condicoes', 'razao_social', 'nome_fantasia', 'solicitante'] as $campo) {
            $c = $cab;
            $c[$campo] = is_int($cab[$campo]) ? $cab[$campo] + 1 : $cab[$campo] . 'x';
            $mud[$campo] = self::h($c, $itens);
        }
        $mud['cnpj'] = self::h(['cnpj' => '11222333000199'] + $cab, $itens);
        $mud['exibicao'] = self::h(['exibicao' => 'unidade'] + $cab, $itens);
        $b = $blocos;
        $b[0]['conteudo'] = 'Texto alterado';
        $mud['texto do bloco'] = self::h($cab, $itens, $b);
        $b = $blocos;
        $b[1]['depois'] = false;
        $mud['posição do bloco'] = self::h($cab, $itens, $b);
        $mud['ordem dos blocos'] = self::h($cab, $itens, array_reverse($blocos));
        $mud['nome de quem aceitou'] = self::h($cab, $itens, aceite: ['nome' => 'Outro'] + $aceite);
        $mud['cpf'] = self::h($cab, $itens, aceite: ['cpf' => '000.000.001-91'] + $aceite);
        $mud['momento'] = self::h($cab, $itens, aceite: ['momento' => $aceite['momento'] + 1] + $aceite);
        $mud['declaração'] = self::h($cab, $itens, aceite: ['declaracao' => 'Outra.'] + $aceite);
        $mud['chave'] = self::h($cab, $itens, chave: 'outra');
        $mud['cargo'] = self::h($cab, $itens, cargo: 'Outro');

        foreach ($mud as $nome => $hash) {
            self::assertNotSame($base, $hash, $nome);
        }
        self::assertCount(count($mud), array_unique($mud));

        // CPF e CNPJ com e sem pontuação, exibição inválida (= total) e momento como string: o mesmo código.
        self::assertSame($base, self::h(['cnpj' => '11222333000181'] + $cab, $itens, aceite: ['cpf' => '12345678909', 'momento' => '1796000000'] + $aceite));
        self::assertSame($base, self::h(['exibicao' => 'lixo'] + $cab, $itens));
    }

    public function testHashComTextoUnicodeEBarra(): void
    {
        [$cab, $itens] = self::proposta();
        $cab['titulo'] = 'Ação / “aspas” – 100%';
        self::assertSame(self::h($cab, $itens), self::h($cab, $itens));
    }

    public function testHashComUtf8InvalidoLancaExcecao(): void
    {
        [$cab, $itens] = self::proposta();
        $cab['titulo'] = "ruim\xFF";
        $this->expectException(\JsonException::class);
        self::h($cab, $itens);
    }

    public function testCodigo(): void
    {
        self::assertSame('', Calculo::codigo(null));
        self::assertSame('', Calculo::codigo(''));
        self::assertSame('77EB-0631-CBC7-0772', Calculo::codigo('77eb0631cbc70772ffff'));
    }

    // ---- outros métodos de Calculo ----

    public function testValidadeValida(): void
    {
        foreach (['1', 1, '365', ' 15 ', '015', 30.0] as $ok) {
            self::assertTrue(Calculo::validadeValida($ok), var_export($ok, true));
        }
        foreach (['0', 0, '366', '-1', '1.5', '', null, 'abc', '1e2', '１５', 1.5] as $ruim) {
            self::assertFalse(Calculo::validadeValida($ruim), var_export($ruim, true));
        }
    }

    public function testMesclarTelaIgnoraListasECamposNaoPermitidos(): void
    {
        $r = Calculo::mesclarTela(['a' => '1', 'b' => '2'], ['a' => '9', 'b' => ['x'], 'c' => '7', 'd' => null], ['a', 'b', 'd']);
        self::assertSame(['a' => '9', 'd' => null, 'b' => '2'], $r);
    }

    public function testFiltrarTravada(): void
    {
        [$input, $ign] = Calculo::filtrarTravada(
            ['name' => 'novo', 'comment' => 'x', '_extra' => 1, 'empresa_cnpj' => '11.222.333/0001-81', 'valor' => '5'],
            ['name' => 'velho', 'comment' => 'y', 'empresa_cnpj' => '11222333000181', 'valor' => '5'],
            ['comment']
        );
        self::assertSame(['comment' => 'x', '_extra' => 1], $input);
        self::assertSame(['name'], $ign);   // CNPJ pontuado é o mesmo; valor igual não conta
    }

    public function testLembretes(): void
    {
        $agora = new \DateTimeImmutable('2026-12-10 12:00:00');
        $d = static fn (bool $aguarda, bool $aberto, ?string $gerado, ?string $expira, bool $a1 = false, bool $a2 = false): array
            => Calculo::lembretesDevidos($aguarda, $aberto, $gerado, $expira, $a1, $a2, $agora);

        self::assertSame([], $d(true, false, '2026-12-01 00:00:00', '2026-12-20 00:00:00'));
        self::assertSame([], $d(true, true, '2026-12-01 00:00:00', null));
        self::assertSame([], $d(true, true, '2026-12-01 00:00:00', '2026-12-10 12:00:00'));   // venceu agora
        self::assertSame(['nao_vista'], $d(true, true, '2026-12-08 12:00:00', '2026-12-30 00:00:00'));
        self::assertSame([], $d(true, true, '2026-12-08 12:00:01', '2026-12-30 00:00:00'));
        self::assertSame([], $d(true, true, '2026-12-01 00:00:00', '2026-12-30 00:00:00', true));
        self::assertSame(['vencendo'], $d(false, true, '2026-12-01 00:00:00', '2026-12-12 12:00:00'));
        self::assertSame([], $d(false, true, '2026-12-01 00:00:00', '2026-12-12 12:00:01'));
        // Link gerado dentro da janela de vencimento não gera aviso de "vencendo".
        self::assertSame([], $d(false, true, '2026-12-09 00:00:00', '2026-12-11 00:00:00'));
        self::assertSame(['nao_vista', 'vencendo'], $d(true, true, '2026-12-01 00:00:00', '2026-12-11 00:00:00'));
    }

    public function testNomeAutomatico(): void
    {
        self::assertSame('Proposta', Calculo::nomeAutomatico('', '  '));
        self::assertSame('M – E', Calculo::nomeAutomatico(' M ', ' E '));
        self::assertSame('M', Calculo::nomeAutomatico('M', ''));
        self::assertSame(255, mb_strlen(Calculo::nomeAutomatico(str_repeat('é', 300), 'x')));
    }

    public function testDigitadosDaTentativaGuardaSoChavesEValoresValidos(): void
    {
        self::assertSame(
            ['quantidades' => [], 'valores' => [3 => '10.5'], 'descontos' => []],
            Calculo::digitadosDaTentativa(['_modelo_valores' => ['3' => '10.5', 'x' => '1', '4' => ['9']], '_modelo_descontos' => 'lixo'])
        );
        self::assertSame(['quantidades' => [], 'valores' => [], 'descontos' => []], Calculo::digitadosDaTentativa([]));
    }
}
