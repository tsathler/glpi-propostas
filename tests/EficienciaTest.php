<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Eficiencia as E;
use PHPUnit\Framework\TestCase;

final class EficienciaTest extends TestCase
{
    /** @param array<string, mixed> $campos */
    private function p(array $campos): array
    {
        return $campos + [
            'consultor'    => 10,
            'versao'       => 1,
            'tickets_id'   => 0,
            'data_aceite'  => null,
            'por_unidade'  => false,
            'recorrente'   => 0.0,
            'pontual'      => 0.0,
        ];
    }

    public function testConversaoEFechamentoDoConsultor(): void
    {
        $r = E::porConsultor([
            $this->p(['consultor' => 10, 'status' => 'aceita', 'versao' => 1, 'tickets_id' => 5, 'data_emissao' => '2026-11-03', 'data_aceite' => '2026-11-05', 'recorrente' => 1000.0, 'pontual' => 500.0]),
            $this->p(['consultor' => 10, 'status' => 'visualizada', 'tickets_id' => 6, 'data_emissao' => '2026-11-10']),
            $this->p(['consultor' => 10, 'status' => 'expirada', 'tickets_id' => 7, 'data_emissao' => '2026-11-02']),
        ], '2026-11-01', '2026-11-30');
        $this->assertSame(['enviadas' => 3, 'aceitas_envio' => 1, 'em_aberto' => 1, 'recusadas' => 0, 'encerradas' => 1, 'taxa' => 1 / 3, 'aceitas' => 1, 'recorrente' => 1000.0, 'pontual' => 500.0, 'por_unidade' => 0, 'motivos_recusa' => []], $r[10]);
    }

    /** Expirada e cancelada depois do envio têm coluna própria: as colunas somam o total de enviadas. */
    public function testColunasSomamAsEnviadas(): void
    {
        $r = E::porConsultor([
            $this->p(['status' => 'aceita', 'tickets_id' => 1, 'data_emissao' => '2026-11-03']),
            $this->p(['status' => 'enviada', 'tickets_id' => 2, 'data_emissao' => '2026-11-03']),
            $this->p(['status' => 'recusada', 'tickets_id' => 3, 'data_emissao' => '2026-11-03', 'motivo_recusa' => 1]),
            $this->p(['status' => 'expirada', 'tickets_id' => 4, 'data_emissao' => '2026-11-03']),
            $this->p(['status' => 'cancelada', 'tickets_id' => 5, 'data_emissao' => '2026-11-03']),
            $this->p(['status' => 'rascunho', 'versao' => 2, 'data_emissao' => '2026-11-03']),
        ], '2026-11-01', '2026-11-30')[10];

        $this->assertSame(2, $r['encerradas']);
        $this->assertSame($r['enviadas'], $r['aceitas_envio'] + $r['em_aberto'] + $r['recusadas'] + $r['encerradas']);
        $this->assertSame(2, E::porEquipe([10 => $r], [1 => [10]])[1]['encerradas']);
    }

    /** Recusada foi enviada (baixa a taxa como a expirada), não está em negociação e conta por motivo. */
    public function testRecusadaContaComoEnviadaEPorMotivo(): void
    {
        $r = E::porConsultor([
            $this->p(['status' => 'recusada', 'tickets_id' => 5, 'data_emissao' => '2026-11-03', 'motivo_recusa' => 1]),
            $this->p(['status' => 'recusada', 'tickets_id' => 6, 'data_emissao' => '2026-11-04', 'motivo_recusa' => 2]),
            $this->p(['status' => 'recusada', 'tickets_id' => 7, 'data_emissao' => '2026-11-05', 'motivo_recusa' => 1]),
            $this->p(['status' => 'recusada', 'tickets_id' => 8, 'data_emissao' => '2026-10-05', 'motivo_recusa' => 1]),
            $this->p(['status' => 'enviada', 'tickets_id' => 9, 'data_emissao' => '2026-11-06']),
            $this->p(['status' => 'aceita', 'tickets_id' => 10, 'data_emissao' => '2026-11-06']),
        ], '2026-11-01', '2026-11-30');

        $this->assertTrue(E::enviada($this->p(['status' => 'recusada', 'data_emissao' => '2026-11-03'])));
        $this->assertSame(5, $r[10]['enviadas']);
        $this->assertSame(3, $r[10]['recusadas']);
        $this->assertSame(1, $r[10]['em_aberto']);
        $this->assertSame(1 / 5, $r[10]['taxa']);
        $this->assertSame([1 => 2, 2 => 1], $r[10]['motivos_recusa']);
    }

    public function testEquipeSomaRecusadasEMotivos(): void
    {
        $por = E::porConsultor([
            $this->p(['consultor' => 10, 'status' => 'recusada', 'data_emissao' => '2026-11-03', 'motivo_recusa' => 1]),
            $this->p(['consultor' => 11, 'status' => 'recusada', 'data_emissao' => '2026-11-03', 'motivo_recusa' => 1]),
            $this->p(['consultor' => 11, 'status' => 'recusada', 'data_emissao' => '2026-11-03', 'motivo_recusa' => 4]),
        ], '2026-11-01', '2026-11-30');
        $eq = E::porEquipe($por, [1 => [10, 11]]);
        $this->assertSame(3, $eq[1]['recusadas']);
        $this->assertSame([1 => 2, 4 => 1], $eq[1]['motivos_recusa']);
    }

    public function testTextoDosMotivosNaOrdemDeCadastro(): void
    {
        $nomes = [1 => 'Preço', 2 => 'Fechou com outro fornecedor', 4 => 'Outro'];
        $this->assertSame('Preço: 8, Fechou com outro fornecedor: 3', E::textoMotivos([2 => 3, 1 => 8], $nomes));
        $this->assertSame('', E::textoMotivos([], $nomes));
        // Motivo renomeado aparece com o nome novo; excluído do banco à mão aparece pelo número.
        $this->assertSame('Valor alto: 1, Motivo nº 9: 2', E::textoMotivos([9 => 2, 1 => 1], [1 => 'Valor alto']));
    }

    public function testRascunhoNuncaEnviadoNaoConta(): void
    {
        $this->assertFalse(E::enviada($this->p(['status' => 'rascunho', 'versao' => 1, 'data_emissao' => '2026-11-03'])));
        $this->assertTrue(E::enviada($this->p(['status' => 'rascunho', 'versao' => 2, 'data_emissao' => '2026-11-03'])));
        // Rascunho com chamado vinculado à mão ainda não foi enviado (o cancelamento não fecha esse chamado).
        $this->assertFalse(E::enviada($this->p(['status' => 'rascunho', 'versao' => 1, 'tickets_id' => 9, 'data_emissao' => '2026-11-03'])));
    }

    public function testCanceladaSemEnvioNaoContaComoEnviada(): void
    {
        $this->assertFalse(E::enviada($this->p(['status' => 'cancelada', 'versao' => 1, 'tickets_id' => 0, 'data_emissao' => '2026-11-03'])));
        $this->assertTrue(E::enviada($this->p(['status' => 'cancelada', 'versao' => 1, 'tickets_id' => 9, 'data_emissao' => '2026-11-03'])));
    }

    public function testAceiteNoPeriodoDeEnvioAnterior(): void
    {
        $r = E::porConsultor([$this->p(['consultor' => 10, 'status' => 'aceita', 'tickets_id' => 5, 'data_emissao' => '2026-10-28', 'data_aceite' => '2026-11-02', 'recorrente' => 800.0])], '2026-11-01', '2026-11-30');
        $this->assertSame(0, $r[10]['enviadas']);
        $this->assertNull($r[10]['taxa']);
        $this->assertSame(1, $r[10]['aceitas']);
        $this->assertSame(800.0, $r[10]['recorrente']);
    }

    public function testEquipeSomaMembrosERecalculaTaxa(): void
    {
        $linha = static fn (int $env, int $ac): array => ['enviadas' => $env, 'aceitas_envio' => $ac, 'em_aberto' => 0, 'recusadas' => 0, 'encerradas' => 0, 'taxa' => E::taxa($ac, $env), 'aceitas' => $ac, 'recorrente' => 100.0 * $ac, 'pontual' => 0.0, 'por_unidade' => 0, 'motivos_recusa' => []];
        $r = E::porEquipe([10 => $linha(40, 12), 11 => $linha(10, 6)], [1 => [10, 11], 2 => [11], 3 => [99]]);
        $this->assertSame(50, $r[1]['enviadas']);
        $this->assertSame(18 / 50, $r[1]['taxa']);
        $this->assertSame(1800.0, $r[1]['recorrente']);
        $this->assertSame(10, $r[2]['enviadas']);  // consultor em duas equipes entra nas duas
        $this->assertSame(0, $r[3]['enviadas']);   // equipe sem linhas aparece zerada
        $this->assertNull($r[3]['taxa']);
    }

    public function testPeriodoInvalidoVoltaAoMesCorrente(): void
    {
        $hoje = new \DateTimeImmutable('2026-11-27');
        $this->assertSame(['2026-11-01', '2026-11-30'], E::periodo(null, null, $hoje));
        $this->assertSame(['2026-11-01', '2026-11-30'], E::periodo('abc', '2026-11-30', $hoje));
        $this->assertSame(['2026-11-01', '2026-11-30'], E::periodo('2026-12-01', '2026-11-01', $hoje));
        $this->assertSame(['2026-11-01', '2026-11-30'], E::periodo('2026-02-30', '2026-11-30', $hoje)); // data inexistente
        $this->assertSame(['2026-10-01', '2026-10-31'], E::periodo('2026-10-01', '2026-10-31', $hoje));
    }

    public function testLinhasDeExportacaoSeguemOCabecalho(): void
    {
        $linhas = E::linhasExportacao([
            ['nome' => 'Ana', 'enviadas' => 10, 'aceitas_envio' => 6, 'em_aberto' => 1, 'recusadas' => 2, 'encerradas' => 1, 'taxa' => 0.6, 'aceitas' => 5, 'recorrente' => 18400.0, 'pontual' => 2000.5, 'por_unidade' => 1, 'motivos_recusa' => [1 => 2], 'motivos_texto' => 'Preço: 2'],
            ['nome' => 'Bruno', 'enviadas' => 0, 'aceitas_envio' => 0, 'em_aberto' => 0, 'recusadas' => 0, 'encerradas' => 0, 'taxa' => null, 'aceitas' => 0, 'recorrente' => 0.0, 'pontual' => 0.0, 'por_unidade' => 0, 'motivos_recusa' => [], 'motivos_texto' => ''],
        ]);

        $this->assertCount(count(E::CABECALHO_EXPORTACAO), $linhas[0]);
        // Valores crus: quem formata é cada formato de saída (a planilha precisa de números).
        $this->assertSame(['Ana', 10, 6, 1, 2, 1, 0.6, 5, 18400.0, 2000.5, 1, 'Preço: 2'], $linhas[0]);
        $this->assertSame(['Bruno', 0, 0, 0, 0, 0, null, 0, 0.0, 0.0, 0, ''], $linhas[1]);
        foreach (E::COLUNAS_VALOR as $c) {
            $this->assertIsFloat($linhas[0][$c]);
        }
        $this->assertSame(E::COLUNA_TAXA, array_search(0.6, $linhas[0], true));
    }

    public function testLinhaCsvNuncaLevaFormulaEFormataNumeros(): void
    {
        $linha = E::linhasExportacao([
            ['nome' => '=Ana', 'enviadas' => 10, 'aceitas_envio' => 6, 'em_aberto' => 1, 'recusadas' => 2, 'encerradas' => 1, 'taxa' => 0.6, 'aceitas' => 5, 'recorrente' => 18400.0, 'pontual' => 2000.5, 'por_unidade' => 1, 'motivos_recusa' => [1 => 2], 'motivos_texto' => '=HYPERLINK("http://x";"Clique"): 2'],
        ])[0];

        $this->assertSame(
            ['Consultor', "'=Ana", '10', '6', '1', '2', '1', '60,0%', '5', '18400,00', '2000,50', '1', "'=HYPERLINK(\"http://x\";\"Clique\"): 2"],
            array_map('strval', E::linhaCsv('Consultor', $linha))
        );
        $this->assertSame('1.234,50', E::emTexto([6 => null, 8 => 1234.5, 9 => 0.0], '.')[8]);
        $this->assertSame('', E::emTexto([6 => null, 8 => 0.0, 9 => 0.0], '.')[6]);
    }

    /** O rótulo "Em aberto" do relatório passou a "Em negociação" (a recusada sai dessa conta). */
    public function testCabecalhoTemEmNegociacaoERecusadas(): void
    {
        $this->assertContains('Em negociação', E::CABECALHO_EXPORTACAO);
        $this->assertContains('Recusadas', E::CABECALHO_EXPORTACAO);
        $this->assertNotContains('Em aberto', E::CABECALHO_EXPORTACAO);
    }

    public function testCriteriosDoPeriodoNaoPerdemFiltroComOrDasEntidades(): void
    {
        $visibilidade = ['t.users_id_consultor' => [10, 11]];
        // Formato da restrição de entidades do GLPI quando a entidade ativa tem entidades acima.
        $entidades = ['OR' => [['t.entities_id' => [5]], ['t.is_recursive' => 1, 't.entities_id' => [1]]]];
        $where = E::criteriosPeriodo($visibilidade, $entidades, 't', '2026-11-01', '2026-11-30', 'SUBCONSULTA');

        $this->assertSame([10, 11], $where['t.users_id_consultor']);
        $this->assertContains($entidades, $where);
        $this->assertContains(['OR' => [
            ['AND' => [['t.data_emissao' => ['>=', '2026-11-01']], ['t.data_emissao' => ['<=', '2026-11-30']]]],
            ['t.id' => 'SUBCONSULTA'],
        ]], $where);
    }

    /** Consultor com só rascunhos (ou cancelada sem envio) no período não aparece com uma linha zerada. */
    public function testConsultorSemNadaContadoNaoTemLinha(): void
    {
        $r = E::porConsultor([
            $this->p(['consultor' => 10, 'status' => 'rascunho', 'data_emissao' => '2026-11-03']),
            $this->p(['consultor' => 11, 'status' => 'cancelada', 'data_emissao' => '2026-11-03']),
            $this->p(['consultor' => 12, 'status' => 'enviada', 'tickets_id' => 1, 'data_emissao' => '2026-11-03']),
        ], '2026-11-01', '2026-11-30');
        $this->assertSame([12], array_keys($r));
    }
}
