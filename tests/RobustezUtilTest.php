<?php

/**
 * Casos de borda de Cnpj, Cpf, Eficiencia e Cabecalho.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Cabecalho;
use GlpiPlugin\Propostas\Cnpj;
use GlpiPlugin\Propostas\Cpf;
use GlpiPlugin\Propostas\Eficiencia as E;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RobustezUtilTest extends TestCase
{
    // ---- CPF ----

    /** @return iterable<string, array{string}> */
    public static function cpfsInvalidos(): iterable
    {
        yield 'todos iguais' => ['111.111.111-11'];
        yield 'zeros' => ['00000000000'];
        yield 'letra no meio' => ['529.982.2a7-25'];
        yield 'dígito errado' => ['529.982.247-26'];
        yield 'curto' => ['529.982.247-2'];
        yield 'longo' => ['0529.982.247-25'];
        yield 'só espaços' => ['   '];
    }

    #[DataProvider('cpfsInvalidos')]
    public function testCpfInvalidoERecusado(string $cpf): void
    {
        self::assertFalse(Cpf::validar($cpf));
    }

    public function testCpfAceitaMascaraErradaOuSemMascara(): void
    {
        self::assertTrue(Cpf::validar('52998224725'));
        self::assertTrue(Cpf::validar('529-982-247.25'));
        self::assertTrue(Cpf::validar(" 529.982.247-25\n"));
        self::assertSame('529.982.247-25', Cpf::formatar('52998224725'));
        self::assertSame('', Cpf::formatar('123'));
        self::assertSame('***.982.247-**', Cpf::mascarar('529.982.247-25'));
        self::assertSame('', Cpf::mascarar('abc'));
    }

    // ---- CNPJ ----

    public function testCnpjTodosIguaisRecusado(): void
    {
        foreach (['00000000000000', '11111111111111', 'AAAAAAAAAAAAAA', 'AAAAAAAAAAAA00'] as $c) {
            self::assertFalse(Cnpj::validar($c), $c);
        }
    }

    public function testCnpjAlfanumericoComDigitosCalculados(): void
    {
        $base = 'AB12CD34EF56';
        $cnpj = $base . Cnpj::digitos($base);
        self::assertTrue(Cnpj::validar($cnpj));
        self::assertTrue(Cnpj::validar(strtolower(Cnpj::formatar($cnpj))));
        // troca de uma letra muda os dígitos
        self::assertFalse(Cnpj::validar('AB12CD34EG56' . Cnpj::digitos($base)));
    }

    public function testCnpjMascaraErradaEEspacos(): void
    {
        self::assertTrue(Cnpj::validar('11 222 333 0001 81'));
        self::assertTrue(Cnpj::validar("11.222.333/0001-81\n"));
        self::assertTrue(Cnpj::validar('11-222-333.0001/81'));
        self::assertFalse(Cnpj::validar('11.222.333/0001-8l'));
    }

    public function testCnpjFormatarSemQuatorzePosicoesDevolveVazio(): void
    {
        self::assertSame('', Cnpj::formatar('123'));
        self::assertSame('11.222.333/0001-81', Cnpj::formatar('11222333000181'));
    }

    public function testCnpjNormalizarDescartaCaracteresNaoAscii(): void
    {
        self::assertSame('12', Cnpj::normalizar('１1２2'));
        self::assertSame('', Cnpj::normalizar("\xff\xfe"));
    }

    // ---- Eficiência ----

    public function testPeriodoInvertidoOuInvalidoCaiNoMesAtual(): void
    {
        $hoje = new \DateTimeImmutable('2026-02-10');
        $mes = ['2026-02-01', '2026-02-28'];
        self::assertSame($mes, E::periodo('2026-03-01', '2026-01-01', $hoje));
        self::assertSame($mes, E::periodo('2026-02-30', '2026-03-01', $hoje));
        self::assertSame($mes, E::periodo('2026-2-3', '2026-03-01', $hoje));
        self::assertSame($mes, E::periodo(null, null, $hoje));
        self::assertSame($mes, E::periodo('', '', $hoje));
        self::assertSame($mes, E::periodo("2026-01-01'; DROP", '2026-03-01', $hoje));
        self::assertSame(['2026-01-05', '2026-01-05'], E::periodo('2026-01-05', '2026-01-05', $hoje));
    }

    public function testTaxaSemEnviadasNaoDividePorZero(): void
    {
        self::assertNull(E::taxa(0, 0));
        self::assertNull(E::taxa(3, 0));
        self::assertSame(0.0, E::taxa(0, 4));
    }

    /** @return iterable<string, array{string, string}> */
    public static function celulasCsv(): iterable
    {
        yield 'igual' => ['=cmd|calc', "'=cmd|calc"];
        yield 'mais' => ['+1+1', "'+1+1"];
        yield 'menos' => ['-2+3', "'-2+3"];
        yield 'arroba' => ['@SUM(A1)', "'@SUM(A1)"];
        yield 'tab' => ["\t=1", "'\t=1"];
        yield 'cr' => ["\r=1", "'\r=1"];
        yield 'normal' => ['Maria =Silva', 'Maria =Silva'];
        yield 'vazio' => ['', ''];
        yield 'numero' => ['123', '123'];
    }

    #[DataProvider('celulasCsv')]
    public function testCelulaCsvNeutralizaFormula(string $entrada, string $esperado): void
    {
        self::assertSame($esperado, E::celulaCsv($entrada));
    }

    /** @param array<string, mixed> $c */
    private function p(array $c): array
    {
        return $c + [
            'consultor' => 1, 'versao' => 1, 'tickets_id' => 0, 'data_aceite' => null,
            'por_unidade' => false, 'recorrente' => 0.0, 'pontual' => 0.0,
        ];
    }

    public function testBordasDoPeriodoSaoInclusivas(): void
    {
        $r = E::porConsultor([
            $this->p(['status' => 'enviada', 'data_emissao' => '2026-11-01']),
            $this->p(['status' => 'enviada', 'data_emissao' => '2026-11-30']),
            $this->p(['status' => 'enviada', 'data_emissao' => '2026-10-31']),
            $this->p(['status' => 'enviada', 'data_emissao' => '2026-12-01']),
            $this->p(['status' => 'enviada', 'data_emissao' => null]),
        ], '2026-11-01', '2026-11-30');
        self::assertSame(2, $r[1]['enviadas']);
        self::assertSame(2, $r[1]['em_aberto']);
    }

    public function testAceiteForaDoPeriodoNaoSomaValorMasContaNaConversao(): void
    {
        $r = E::porConsultor([
            $this->p(['status' => 'aceita', 'data_emissao' => '2026-11-10', 'data_aceite' => '2026-12-02', 'recorrente' => 100.0, 'pontual' => 50.0]),
        ], '2026-11-01', '2026-11-30');
        self::assertSame(1, $r[1]['enviadas']);
        self::assertSame(1, $r[1]['aceitas_envio']);
        self::assertSame(0, $r[1]['aceitas']);
        self::assertSame(0.0, $r[1]['recorrente']);
        self::assertSame(1.0, $r[1]['taxa']);
    }

    public function testPorUnidadeNaoSomaValores(): void
    {
        $r = E::porConsultor([
            $this->p(['status' => 'aceita', 'data_emissao' => '2026-11-10', 'data_aceite' => '2026-11-11', 'por_unidade' => true, 'recorrente' => 999.0, 'pontual' => 999.0]),
        ], '2026-11-01', '2026-11-30');
        self::assertSame(1, $r[1]['por_unidade']);
        self::assertSame(0.0, $r[1]['recorrente']);
        self::assertSame(0.0, $r[1]['pontual']);
    }

    public function testConsultorSemPropostasEnviadasTemTaxaNula(): void
    {
        // Enviada antes do período e aceita nele: conta o fechamento, sem envio no período.
        $r = E::porConsultor([
            $this->p(['status' => 'aceita', 'tickets_id' => 1, 'data_emissao' => '2026-10-20', 'data_aceite' => '2026-11-10']),
        ], '2026-11-01', '2026-11-30');
        self::assertSame(0, $r[1]['enviadas']);
        self::assertSame(1, $r[1]['aceitas']);
        self::assertNull($r[1]['taxa']);
    }

    public function testListaVaziaDevolveVazio(): void
    {
        self::assertSame([], E::porConsultor([], '2026-11-01', '2026-11-30'));
        self::assertSame([], E::porEquipe([], []));
    }

    public function testEquipeComMembroSemPropostasEEquipeVazia(): void
    {
        $por = E::porConsultor([
            $this->p(['consultor' => 1, 'status' => 'aceita', 'data_emissao' => '2026-11-10', 'data_aceite' => '2026-11-11', 'recorrente' => 10.0]),
        ], '2026-11-01', '2026-11-30');
        $eq = E::porEquipe($por, [7 => [1, 1, 2], 8 => [], 9 => [2]]);
        self::assertSame(1, $eq[7]['enviadas']);
        self::assertSame(10.0, $eq[7]['recorrente']);
        self::assertNull($eq[8]['taxa']);
        self::assertNull($eq[9]['taxa']);
        self::assertSame(0.0, $eq[9]['recorrente']);
    }

    public function testConsultorEmDuasEquipesEntraNasDuas(): void
    {
        $por = E::porConsultor([
            $this->p(['consultor' => 1, 'status' => 'enviada', 'data_emissao' => '2026-11-10']),
        ], '2026-11-01', '2026-11-30');
        $eq = E::porEquipe($por, [7 => [1], 8 => [1]]);
        self::assertSame(1, $eq[7]['enviadas']);
        self::assertSame(1, $eq[8]['enviadas']);
    }

    public function testCriteriosPeriodoMantemEntidadesEPeriodoJuntos(): void
    {
        $crit = E::criteriosPeriodo(['t.users_id_consultor' => [5]], ['OR' => ['a' => 1, 'b' => 2]], 't', '2026-11-01', '2026-11-30', 'SUB');
        self::assertSame([5], $crit['t.users_id_consultor']);
        self::assertSame(['OR' => ['a' => 1, 'b' => 2]], $crit[0]);
        self::assertArrayHasKey('OR', $crit[1]);
        // Visibilidade vazia (nível Todas): continua com entidades e período.
        $todas = E::criteriosPeriodo([], [], 't', '2026-11-01', '2026-11-30', 'SUB');
        self::assertCount(2, $todas);
    }

    // ---- Cabeçalho ----

    public function testSubtituloComRazaoSocialIgualOuVazia(): void
    {
        self::assertSame('', Cabecalho::subtitulo('Empresa X Ltda', 'empresa x ltda'));
        self::assertSame('Plano B', Cabecalho::subtitulo('Plano B – Empresa X', 'Empresa X'));
        self::assertSame('Plano Empresa X', Cabecalho::subtitulo('Plano Empresa X', 'Empresa X'));
        self::assertSame('Plano', Cabecalho::subtitulo(' Plano ', ''));
        self::assertSame('', Cabecalho::subtitulo('', 'Empresa X'));
    }

    public function testNomeFantasiaRepetidoOuDiferente(): void
    {
        self::assertSame('', Cabecalho::nomeFantasia('Empresa X', 'EMPRESA X LTDA'));
        self::assertSame('Mercado Bom', Cabecalho::nomeFantasia('Mercado Bom', 'Silva e Filhos Comércio Ltda'));
        self::assertSame('Mercado Bom', Cabecalho::nomeFantasia('Mercado Bom', ''));
        self::assertSame('', Cabecalho::nomeFantasia('', 'Qualquer'));
    }
}
