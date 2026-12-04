<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Regras;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Regras que protegem o aceite: o que cada status permite, e o que o aceite e a dúvida exigem.
 * Mudar uma regra destas sem querer (ex.: reabrir uma proposta aceita) faz um teste falhar.
 */
final class RegrasTest extends TestCase
{
    /**
     * status => [editável, gerar link, reabrir, cancelar, responder (link no prazo), em aberto (expira)]
     *
     * @return array<string, array{string, bool, bool, bool, bool, bool, bool}>
     */
    public static function tabela(): array
    {
        return [
            'rascunho'    => ['rascunho',    true,  true,  false, true,  false, false],
            'enviada'     => ['enviada',     false, false, true,  true,  true,  true],
            'visualizada' => ['visualizada', false, false, true,  true,  true,  true],
            'duvida'      => ['duvida',      false, false, true,  true,  true,  true],
            'aceita'      => ['aceita',      false, false, false, false, false, false],
            'expirada'    => ['expirada',    false, false, true,  true,  false, false],
            'cancelada'   => ['cancelada',   false, false, true,  false, false, false],
            // Recusada já está encerrada: não cancela de novo, mas pode voltar como versão nova.
            'recusada'    => ['recusada',    false, false, true,  false, false, false],
        ];
    }

    /** O consultor registra a recusa só enquanto a proposta está com o cliente; rascunho só cancela. */
    public function testRecusaSoComPropostaEmAberto(): void
    {
        foreach (['enviada', 'visualizada', 'duvida'] as $status) {
            self::assertTrue(Regras::podeRecusar($status), $status);
        }
        foreach (['rascunho', 'aceita', 'expirada', 'cancelada', 'recusada', ''] as $status) {
            self::assertFalse(Regras::podeRecusar($status), $status);
        }
    }

    public function testMotivoDaRecusaSoDaLista(): void
    {
        self::assertSame(['preco', 'concorrente', 'desistiu', 'outro'], array_keys(Regras::MOTIVOS_RECUSA));
        foreach (array_keys(Regras::MOTIVOS_RECUSA) as $motivo) {
            self::assertTrue(Regras::motivoRecusaValido($motivo), $motivo);
        }
        foreach (['', 'PRECO', 'preco ', 'qualquer'] as $motivo) {
            self::assertFalse(Regras::motivoRecusaValido($motivo), $motivo);
        }
    }

    public function testDetalheDaRecusaNormalizadoECortadoEm255(): void
    {
        self::assertSame('Achou caro demais', Regras::normalizarDetalheRecusa("  Achou\u{200B} caro\n\tdemais\u{0007} "));
        self::assertSame('', Regras::normalizarDetalheRecusa("\u{3164} \u{200B}"));
        self::assertSame(255, mb_strlen(Regras::normalizarDetalheRecusa(str_repeat("é", 600))));
        self::assertTrue(mb_check_encoding(Regras::normalizarDetalheRecusa("\xFFa"), 'UTF-8'), 'UTF-8 inválido não derruba');
    }

    #[DataProvider('tabela')]
    public function testOQueCadaStatusPermite(string $status, bool $editavel, bool $gerar, bool $reabrir, bool $cancelar, bool $responder, bool $aberto): void
    {
        self::assertSame($editavel, Regras::editavel($status), 'editável');
        self::assertSame($gerar, Regras::podeGerarLink($status), 'gerar link');
        self::assertSame($reabrir, Regras::podeReabrir($status), 'reabrir');
        self::assertSame($cancelar, Regras::podeCancelar($status), 'cancelar');
        self::assertSame($responder, Regras::podeResponder($status, false), 'responder');
        self::assertSame($aberto, Regras::emAberto($status), 'em aberto');
    }

    public function testChamadoLivreSoComPropostaEmAberto(): void
    {
        self::assertContains('tickets_id', Regras::camposLivresTravada(Regras::STATUS_ENVIADA));
        foreach ([Regras::STATUS_EXPIRADA, Regras::STATUS_CANCELADA] as $status) {
            self::assertNotContains('tickets_id', Regras::camposLivresTravada($status), $status);
            self::assertSame(['id', 'comment', 'users_id_consultor'], Regras::camposLivresTravada($status));
        }
    }

    /** Decisão do comercial (03/12/2026): depois do aceite, a venda não muda de consultor. */
    public function testConsultorTravadoDepoisDoAceite(): void
    {
        self::assertSame(['id', 'comment'], Regras::camposLivresTravada(Regras::STATUS_ACEITA));
        foreach ([Regras::STATUS_ENVIADA, Regras::STATUS_VISUALIZADA, Regras::STATUS_DUVIDA] as $status) {
            self::assertContains('users_id_consultor', Regras::camposLivresTravada($status), $status);
        }
    }

    public function testLinkVencidoNaoRecebeResposta(): void
    {
        self::assertFalse(Regras::podeResponder('enviada', true));
    }

    public function testRespostaSoNaMesmaVersaoEMesmoLink(): void
    {
        self::assertTrue(Regras::mesmaVersaoRespondivel('enviada', false, 'abc', 'abc', 2, 2));
        self::assertFalse(Regras::mesmaVersaoRespondivel('enviada', false, 'abc', 'xyz', 2, 2), 'link trocado');
        self::assertFalse(Regras::mesmaVersaoRespondivel('enviada', false, 'abc', 'abc', 3, 2), 'versão reaberta');
        self::assertFalse(Regras::mesmaVersaoRespondivel('aceita', false, 'abc', 'abc', 2, 2), 'já aceita');
    }

    public function testPodeExcluirSoForaDoCliente(): void
    {
        foreach (['rascunho', 'expirada', 'cancelada', 'recusada'] as $status) {
            self::assertTrue(Regras::podeExcluir($status), $status);
        }
        foreach (['enviada', 'visualizada', 'duvida', 'aceita'] as $status) {
            self::assertFalse(Regras::podeExcluir($status), $status);
        }
    }

    public function testCanceladaSemLinkNemChamadoNaoTeveLink(): void
    {
        self::assertFalse(Regras::teveLink('cancelada', null));
        self::assertFalse(Regras::teveLink('cancelada', ''));
    }

    public function testExpiradaSemDataDeLinkTeveLink(): void
    {
        self::assertTrue(Regras::teveLink('expirada', null));
    }

    public function testCanceladaComDataDeLinkTeveLink(): void
    {
        self::assertTrue(Regras::teveLink('cancelada', '2026-11-01 10:00:00'));
    }

    public function testCancelamentoSoApagaOLinkDoRascunho(): void
    {
        // Rascunho reaberto guarda a data do link da versão anterior; cancelado sem envio, não teve link.
        self::assertTrue(Regras::cancelamentoApagaLink('rascunho'));
        self::assertFalse(Regras::cancelamentoApagaLink('enviada'));
        self::assertFalse(Regras::cancelamentoApagaLink('expirada'));
    }

    public function testErrosDoAceite(): void
    {
        self::assertSame([], Regras::errosDoAceite('Maria Silva', '529.982.247-25', 'Diretora', true));
        self::assertSame(
            ['Informe o nome completo.', 'CPF inválido.', 'Informe o seu cargo na empresa.', 'Marque a declaração para confirmar o aceite.'],
            Regras::errosDoAceite('Maria', '111.111.111-11', 'X', false)
        );
        self::assertContains('Informe o nome completo.', Regras::errosDoAceite('M S', '529.982.247-25', 'Diretora', true));
    }

    public function testNomeSemLetrasRecusado(): void
    {
        self::assertFalse(Regras::isNomeCompleto('12 34'));
        self::assertFalse(Regras::isNomeCompleto('-- --'));
        self::assertTrue(Regras::isNomeCompleto('José Ávila'));
    }

    public function testCargoSemLetrasRecusado(): void
    {
        self::assertCount(1, Regras::errosDoAceite('Maria Silva', '529.982.247-25', '--', true));
    }

    public function testNormalizarNomeTiraInvisiveis(): void
    {
        self::assertSame('Ana Souza', Regras::normalizarNome("Ana\u{200B} Souza\u{0007}"));
        self::assertSame('Ana Souza', Regras::normalizarNome("Ana\nSouza"));
    }

    public function testErrosDaDuvida(): void
    {
        self::assertSame([], Regras::errosDaDuvida('Ana', 'Qual o prazo?'));
        self::assertSame(['Informe o seu nome.', 'Escreva a sua dúvida.'], Regras::errosDaDuvida('Al', 'Oi'));
        self::assertSame(['A dúvida pode ter até 3.000 caracteres.'], Regras::errosDaDuvida('Ana', str_repeat('a', 3001)));
        self::assertSame([], Regras::errosDaDuvida('Ana', str_repeat('a', 3000)));
    }

    public function testVinculoDoModeloSoMudaAOrdem(): void
    {
        $atual = ['plugin_propostas_blocos_id' => 5, 'plugin_propostas_modelos_id' => 3];

        self::assertFalse(Regras::trocaDeVinculo([], $atual));
        self::assertFalse(Regras::trocaDeVinculo(['ordem' => '2', 'plugin_propostas_blocos_id' => '5', 'plugin_propostas_modelos_id' => '3'], $atual));
        self::assertTrue(Regras::trocaDeVinculo(['plugin_propostas_blocos_id' => '6'], $atual));
        self::assertTrue(Regras::trocaDeVinculo(['plugin_propostas_blocos_id' => ['6']], $atual), 'lista conta como troca');
        self::assertTrue(Regras::trocaDeVinculo(['plugin_propostas_modelos_id' => '4'], $atual), 'mudar de modelo também é troca');
    }

    public function testNomeECargoInvisiveisSaoRecusados(): void
    {
        // Preenchimento Hangul (U+3164) parece espaço e não é \s nem \p{Cf}.
        $branco = Regras::normalizarNome("\u{3164}\u{3164} \u{3164}\u{3164}");
        self::assertSame('', $branco);
        $erros = Regras::errosDoAceite($branco, '529.982.247-25', Regras::normalizarNome("\u{115F}\u{FFA0}\u{2800}"), true);
        self::assertContains('Informe o nome completo.', $erros);
        self::assertContains('Informe o seu cargo na empresa.', $erros);
        self::assertSame('José Ñúñez 李雷', Regras::normalizarNome('José Ñúñez 李雷'));
    }
}
