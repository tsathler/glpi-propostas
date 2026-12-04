<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CalculoTest extends TestCase
{
    /**
     * Hash do exemplo abaixo. Conferido contra o algoritmo anterior à criação desta classe
     * (Proposta::calcularHashValores() na versão 0.4.0). Se este teste quebrar, os aceites já
     * gravados deixam de "conferir" com os valores: só mude de propósito.
     */
    private const HASH_EXEMPLO = '63d46bc1d75406eefa9290deeecc80f72049606ff616029042b1aabcd14f1638';

    /**
     * @return array{numero: string, versao: int, titulo: string, emissao: string, validade_dias: int, aviso_previo: int, condicoes: string}
     */
    private static function cabecalho(): array
    {
        return [
            'numero'        => '00042',
            'versao'        => 3,
            'titulo'        => 'Plataforma de atendimento',
            'emissao'       => '2026-11-24',
            'validade_dias' => 15,
            'aviso_previo'  => 60,
            'condicoes'     => '<p>Implantação em até 5 dias úteis.</p>',
        ];
    }

    /**
     * Itens como vêm do banco (DECIMAL chega como string).
     *
     * @return list<array{tipo: string, name: string, quantidade: string, valor_unitario: string, desconto_pct: string}>
     */
    private static function itens(): array
    {
        return [
            ['tipo' => 'recorrente', 'name' => 'Licença', 'quantidade' => '80.00', 'valor_unitario' => '149.9000', 'desconto_pct' => '40.00'],
            ['tipo' => 'pontual', 'name' => 'Onboarding', 'quantidade' => '1.00', 'valor_unitario' => '5000.0000', 'desconto_pct' => '40.00'],
        ];
    }

    /**
     * @return iterable<string, array{mixed, mixed, mixed, float}>
     */
    public static function subtotais(): iterable
    {
        yield 'com desconto' => ['80.00', '149.9000', '40.00', 7195.20];
        yield 'sem desconto' => [2, 10.5, 0, 21.0];
        yield 'desconto total' => ['5', '89.94', '100', 0.0];
        yield 'quantidade fracionada' => ['1.50', '10.0000', '0.00', 15.0];
        yield 'arredonda a 2 casas' => ['3', '0.3333', '0', 1.0];
        yield 'zero itens' => ['0', '100', '0', 0.0];
    }

    #[DataProvider('subtotais')]
    public function testSubtotal(mixed $quantidade, mixed $unitario, mixed $desconto, float $esperado): void
    {
        self::assertSame($esperado, Calculo::subtotal($quantidade, $unitario, $desconto));
    }

    public function testTotaisSeparaPorTipo(): void
    {
        self::assertSame(['recorrente' => 7195.2, 'pontual' => 3000.0], Calculo::totais(self::itens()));
    }

    public function testTotaisSemItens(): void
    {
        self::assertSame(['recorrente' => 0.0, 'pontual' => 0.0], Calculo::totais([]));
    }

    public function testTotaisNaoAcumulaErroDeFloat(): void
    {
        $itens = [
            ['tipo' => 'recorrente', 'quantidade' => '1', 'valor_unitario' => '0.10', 'desconto_pct' => '0'],
            ['tipo' => 'recorrente', 'quantidade' => '1', 'valor_unitario' => '0.20', 'desconto_pct' => '0'],
        ];

        self::assertSame(0.3, Calculo::totais($itens)['recorrente']);
    }

    public function testHashDoExemploNaoMudou(): void
    {
        self::assertSame(self::HASH_EXEMPLO, Calculo::hashValores(self::cabecalho(), self::itens()));
    }

    public function testHashIgualParaOsMesmosValores(): void
    {
        // Mesmo valor escrito de outro jeito (como o banco pode devolver) dá o mesmo hash.
        $itens = self::itens();
        $itens[0]['valor_unitario'] = '149.9';
        $itens[0]['quantidade'] = 80;

        self::assertSame(self::HASH_EXEMPLO, Calculo::hashValores(self::cabecalho(), $itens));
    }

    /**
     * @return iterable<string, array{callable(array, array): array{0: array, 1: array}}>
     */
    public static function alteracoes(): iterable
    {
        yield 'preço' => [static function (array $c, array $i): array { $i[0]['valor_unitario'] = '149.9100'; return [$c, $i]; }];
        yield 'desconto' => [static function (array $c, array $i): array { $i[1]['desconto_pct'] = '39.00'; return [$c, $i]; }];
        yield 'quantidade' => [static function (array $c, array $i): array { $i[0]['quantidade'] = '81.00'; return [$c, $i]; }];
        yield 'nome do item' => [static function (array $c, array $i): array { $i[0]['name'] = 'Licença anual'; return [$c, $i]; }];
        yield 'tipo do item' => [static function (array $c, array $i): array { $i[1]['tipo'] = 'recorrente'; return [$c, $i]; }];
        yield 'ordem dos itens' => [static fn (array $c, array $i): array => [$c, array_reverse($i)]];
        yield 'item a mais' => [static function (array $c, array $i): array { $i[] = $i[1]; return [$c, $i]; }];
        yield 'versão' => [static function (array $c, array $i): array { $c['versao'] = 4; return [$c, $i]; }];
        yield 'condições' => [static function (array $c, array $i): array { $c['condicoes'] .= ' '; return [$c, $i]; }];
        yield 'validade' => [static function (array $c, array $i): array { $c['validade_dias'] = 30; return [$c, $i]; }];
        yield 'emissão' => [static function (array $c, array $i): array { $c['emissao'] = '2026-11-25'; return [$c, $i]; }];
    }

    #[DataProvider('alteracoes')]
    public function testHashMudaQuandoAlgoAceitoMuda(callable $alterar): void
    {
        [$cabecalho, $itens] = $alterar(self::cabecalho(), self::itens());

        self::assertNotSame(self::HASH_EXEMPLO, Calculo::hashValores($cabecalho, $itens));
    }

    /** Hash do exemplo no formato 2. Mesma regra do HASH_EXEMPLO: só mude de propósito. */
    private const HASH_EXEMPLO_FORMATO2 = 'b7218b34cae6cce2632b7c54ddaae3024f6c9eca23c528094c123cd6d4f94f8e';

    /**
     * @return array<string, mixed>
     */
    private static function cabecalhoFormato2(): array
    {
        return self::cabecalho() + ['razao_social' => 'Empresa Exemplo Ltda', 'cnpj' => '12.ABC.345/01DE-35'];
    }

    /**
     * @return list<array{titulo: string, conteudo: string}>
     */
    private static function blocos(): array
    {
        return [['titulo' => 'Sobre o programa', 'conteudo' => '<p>Texto de exemplo.</p>']];
    }

    public function testFormato2DoExemploNaoMudou(): void
    {
        self::assertSame(
            self::HASH_EXEMPLO_FORMATO2,
            Calculo::hashValoresFormato2(self::cabecalhoFormato2(), self::itens(), self::blocos(), 'Diretora')
        );
    }

    public function testFormato2EDiferenteDoFormato1(): void
    {
        self::assertNotSame(self::HASH_EXEMPLO, self::HASH_EXEMPLO_FORMATO2);
        // Aceites novos usam o formato 5 (o 4 mais a declaração marcada); os formatos 1 a 4 seguem conferidos.
        self::assertSame(5, Calculo::HASH_FORMATO_ATUAL);
    }

    public function testFormato5CobreADeclaracaoEO4Nao(): void
    {
        $aceite = self::aceite() + ['declaracao' => 'Declaro que li e aceito.'];
        $trocada = ['declaracao' => 'Declaro que li e aceito multa de 50%.'] + $aceite;
        $f5 = static fn (array $a): string => Calculo::hashValoresFormato5(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', $a, 'k');
        $f4 = static fn (array $a): string => Calculo::hashValoresFormato4(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', $a, 'k');

        self::assertNotSame($f5($aceite), $f5($trocada));
        self::assertSame($f4($aceite), $f4($trocada));
        self::assertNotSame($f4($aceite), $f5($aceite));
    }

    public function testFormato2IgnoraPontuacaoDoCnpj(): void
    {
        $cabecalho = self::cabecalhoFormato2();
        $cabecalho['cnpj'] = '12abc34501de35';

        self::assertSame(
            self::HASH_EXEMPLO_FORMATO2,
            Calculo::hashValoresFormato2($cabecalho, self::itens(), self::blocos(), 'Diretora')
        );
    }

    /**
     * @return iterable<string, array{callable(array, array, string): array{0: array, 1: array, 2: string}}>
     */
    public static function alteracoesFormato2(): iterable
    {
        yield 'CNPJ' => [static function (array $c, array $b, string $cargo): array { $c['cnpj'] = '11.222.333/0001-81'; return [$c, $b, $cargo]; }];
        yield 'razão social' => [static function (array $c, array $b, string $cargo): array { $c['razao_social'] .= ' ME'; return [$c, $b, $cargo]; }];
        yield 'cargo' => [static fn (array $c, array $b, string $cargo): array => [$c, $b, 'Gerente']];
        yield 'texto do bloco' => [static function (array $c, array $b, string $cargo): array { $b[0]['conteudo'] = '<p>Outro texto.</p>'; return [$c, $b, $cargo]; }];
        yield 'título do bloco' => [static function (array $c, array $b, string $cargo): array { $b[0]['titulo'] = 'Outro título'; return [$c, $b, $cargo]; }];
        yield 'bloco a mais' => [static function (array $c, array $b, string $cargo): array { $b[] = ['titulo' => 'Fechamento', 'conteudo' => '']; return [$c, $b, $cargo]; }];
        yield 'sem blocos' => [static fn (array $c, array $b, string $cargo): array => [$c, [], $cargo]];
        yield 'preço (como no formato 1)' => [static fn (array $c, array $b, string $cargo): array => [$c + ['_preco' => true], $b, $cargo]];
    }

    #[DataProvider('alteracoesFormato2')]
    public function testFormato2MudaQuandoAlgoAceitoMuda(callable $alterar): void
    {
        [$cabecalho, $blocos, $cargo] = $alterar(self::cabecalhoFormato2(), self::blocos(), 'Diretora');
        $itens = self::itens();
        if (isset($cabecalho['_preco'])) {
            unset($cabecalho['_preco']);
            $itens[0]['valor_unitario'] = '149.9100';
        }

        self::assertNotSame(self::HASH_EXEMPLO_FORMATO2, Calculo::hashValoresFormato2($cabecalho, $itens, $blocos, $cargo));
    }

    /** @return array{nome: string, cpf: string, momento: int} */
    private static function aceite(): array
    {
        return ['nome' => 'Maria Silva', 'cpf' => '52998224725', 'momento' => 1764512400];
    }

    /** @return array<string, mixed> */
    private static function cabecalhoFormato3(): array
    {
        return self::cabecalhoFormato2() + ['nome_fantasia' => 'Exemplo', 'solicitante' => 'João', 'exibicao' => 'total'];
    }

    /** @return list<array{titulo: string, conteudo: string, depois: bool}> */
    private static function blocosFormato3(): array
    {
        return [['titulo' => 'Sobre o programa', 'conteudo' => '<p>Texto de exemplo.</p>', 'depois' => false]];
    }

    /** @return iterable<string, array{callable(array, array): array{0: array, 1: array}}> */
    public static function camposMostradosFormato3(): iterable
    {
        yield 'nome fantasia' => [static function (array $c, array $b): array { $c['nome_fantasia'] = 'Outro'; return [$c, $b]; }];
        yield 'solicitante' => [static function (array $c, array $b): array { $c['solicitante'] = 'Joana'; return [$c, $b]; }];
        yield 'exibição' => [static function (array $c, array $b): array { $c['exibicao'] = 'unidade'; return [$c, $b]; }];
        yield 'depois dos valores' => [static function (array $c, array $b): array { $b[0]['depois'] = true; return [$c, $b]; }];
    }

    #[DataProvider('camposMostradosFormato3')]
    public function testFormato3MudaComNomeFantasiaSolicitanteExibicaoEDepois(callable $alterar): void
    {
        $original = Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', self::aceite(), 'k');
        [$c, $b] = $alterar(self::cabecalhoFormato3(), self::blocosFormato3());

        self::assertNotSame($original, Calculo::hashValoresFormato3($c, self::itens(), $b, 'Diretora', self::aceite(), 'k'));
    }

    /** Trava o formato 3. Só mude de propósito: os aceites gravados deixam de conferir. */
    public function testFormato3ValorDeReferencia(): void
    {
        self::assertSame(
            'eafd09388ebfe5eb3732b4c83ebd71747dafe2e6654bc75b18f8dcfb40cb9d48',
            Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', self::aceite(), 'k')
        );
    }

    public function testSeloLegadoDependeDaChaveEDoFormato(): void
    {
        $base = Calculo::seloLegado(7, 2, 'abc', 'k');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $base);
        self::assertSame($base, Calculo::seloLegado(7, 2, 'abc', 'k'));
        self::assertNotSame($base, Calculo::seloLegado(8, 2, 'abc', 'k'));
        self::assertNotSame($base, Calculo::seloLegado(7, 1, 'abc', 'k'));
        self::assertNotSame($base, Calculo::seloLegado(7, 2, 'abd', 'k'));
        self::assertNotSame($base, Calculo::seloLegado(7, 2, 'abc', 'k2'));
    }

    public function testFormato3UsaAChaveSecreta(): void
    {
        $com_a = Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', self::aceite(), 'chave-a');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $com_a);
        self::assertSame($com_a, Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', self::aceite(), 'chave-a'));
        // Sem a chave, quem edita o banco não consegue recalcular o código.
        self::assertNotSame($com_a, Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', self::aceite(), 'chave-b'));
        self::assertNotSame($com_a, Calculo::hashValoresFormato2(self::cabecalhoFormato2(), self::itens(), self::blocos(), 'Diretora'));
    }

    /** @return iterable<string, array{callable(array{nome: string, cpf: string, momento: int}): array{nome: string, cpf: string, momento: int}}> */
    public static function alteracoesDoAceite(): iterable
    {
        yield 'nome'    => [static fn (array $a): array => ['nome' => 'Outra Pessoa'] + $a];
        yield 'cpf'     => [static fn (array $a): array => ['cpf' => '11144477735'] + $a];
        yield 'momento' => [static fn (array $a): array => ['momento' => $a['momento'] + 1] + $a];
    }

    #[DataProvider('alteracoesDoAceite')]
    public function testFormato3MudaQuandoQuemAceitouMuda(callable $alterar): void
    {
        $original = Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', self::aceite(), 'k');
        self::assertNotSame($original, Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', $alterar(self::aceite()), 'k'));
    }

    public function testFormato3IgnoraPontuacaoDoCpf(): void
    {
        $com_pontos = ['cpf' => '529.982.247-25'] + self::aceite();
        self::assertSame(
            Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', self::aceite(), 'k'),
            Calculo::hashValoresFormato3(self::cabecalhoFormato3(), self::itens(), self::blocosFormato3(), 'Diretora', $com_pontos, 'k')
        );
    }

    public function testCodigo(): void
    {
        self::assertSame('63D4-6BC1-D754-06EE', Calculo::codigo(self::HASH_EXEMPLO));
        self::assertSame('', Calculo::codigo(null));
        self::assertSame('', Calculo::codigo(''));
    }

    public function testPropostaTravadaSoDeixaPassarComentarioEInternos(): void
    {
        $gravado = ['id' => 7, 'name' => 'Proposta', 'empresa_cnpj' => '11222333000181', 'comment' => ''];
        [$input, $ignorados] = Calculo::filtrarTravada([
            'id'           => 7,
            'name'         => 'Outro nome',
            'empresa_cnpj' => '11222333000181',
            'comment'      => 'nota interna',
            '_glpi_csrf_token' => 'x',
            'campo_novo'   => 'y',
        ], $gravado, ['id', 'comment']);

        self::assertSame(['id' => 7, 'comment' => 'nota interna', '_glpi_csrf_token' => 'x'], $input);
        self::assertSame(['name'], $ignorados, 'só avisa do que mudaria; o CNPJ igual e o campo desconhecido não contam');

        [, $ignorados] = Calculo::filtrarTravada(['empresa_cnpj' => '11.222.333/0001-81'], $gravado, []);
        self::assertSame([], $ignorados, 'CNPJ igual, só com pontuação, não é mudança');
        [, $ignorados] = Calculo::filtrarTravada(['empresa_cnpj' => '11.222.333/0001-82'], $gravado, []);
        self::assertSame(['empresa_cnpj'], $ignorados);
    }

    public function testDecimalSimples(): void
    {
        foreach (['0', '12', '1234.56', '-5', '-0.5', 3, 2.5] as $ok) {
            self::assertTrue(Calculo::decimalSimples($ok), (string) $ok);
        }
        foreach (['1e3', '.5', '5.', '0x1A', ' 5', '1,5', 'abc', '--1', '+5', ''] as $ruim) {
            self::assertFalse(Calculo::decimalSimples($ruim), $ruim);
        }
    }

    public function testLembretesComDiasDaConfiguracao(): void
    {
        $agora = new \DateTimeImmutable('2026-11-20 09:00:00');

        // Enviada há 3 dias: com 5 dias configurados ainda não cabe o "não vista".
        self::assertSame([], Calculo::lembretesDevidos(true, true, '2026-11-17 08:00:00', '2026-11-30 23:59:59', false, false, $agora, 5, 2));
        // Vence em 4 dias: com 5 dias de antecedência, já cabe o "vencendo".
        self::assertSame(['vencendo'], Calculo::lembretesDevidos(false, true, '2026-11-10 08:00:00', '2026-11-24 23:59:59', false, false, $agora, 2, 5));
    }

    public function testLembretes(): void
    {
        $agora = new \DateTimeImmutable('2026-11-20 09:00:00');
        $lembretes = static fn (bool $aguardando, bool $aberto, ?string $gerado, ?string $expira, bool $nv = false, bool $vc = false): array
            => Calculo::lembretesDevidos($aguardando, $aberto, $gerado, $expira, $nv, $vc, $agora);

        // Enviada há 3 dias, sem visualização, vence em 10: só "não vista".
        self::assertSame(['nao_vista'], $lembretes(true, true, '2026-11-17 08:00:00', '2026-11-30 23:59:59'));
        // Enviada há 1 dia: ainda cedo.
        self::assertSame([], $lembretes(true, true, '2026-11-19 10:00:00', '2026-11-30 23:59:59'));
        // Já avisou: não repete.
        self::assertSame([], $lembretes(true, true, '2026-11-17 08:00:00', '2026-11-30 23:59:59', true));
        // Vista (Visualizada/Com dúvida) e vence em menos de 2 dias: só "vencendo".
        self::assertSame(['vencendo'], $lembretes(false, true, '2026-11-10 08:00:00', '2026-11-21 23:59:59'));
        // Não vista e perto de vencer: os dois.
        self::assertSame(['nao_vista', 'vencendo'], $lembretes(true, true, '2026-11-10 08:00:00', '2026-11-21 23:59:59'));
        // Link gerado já dentro dos 2 dias finais: o consultor já sabia do prazo curto.
        self::assertSame([], $lembretes(false, true, '2026-11-20 08:00:00', '2026-11-21 23:59:59'));
        // Vencido, ou fora de "em aberto" (aceita, cancelada): nada.
        self::assertSame([], $lembretes(true, true, '2026-11-01 08:00:00', '2026-11-19 23:59:59'));
        self::assertSame([], $lembretes(false, false, '2026-11-10 08:00:00', '2026-11-21 23:59:59'));
        // Link de antes da 1.10 (sem data de geração): só o "vencendo".
        self::assertSame(['vencendo'], $lembretes(true, true, null, '2026-11-21 23:59:59'));
        // Enviada exatamente há 2 dias: já é devido; um segundo antes ainda não.
        self::assertSame(['nao_vista'], $lembretes(true, true, '2026-11-18 09:00:00', '2026-11-30 23:59:59'));
        self::assertSame([], $lembretes(true, true, '2026-11-18 09:00:01', '2026-11-30 23:59:59'));
        // "Vencendo" já avisado: não repete.
        self::assertSame([], $lembretes(false, true, '2026-11-10 08:00:00', '2026-11-21 23:59:59', false, true));
    }

    public function testErrosDoItem(): void
    {
        self::assertSame([], Calculo::errosDoItem(['quantidade' => '2', 'valor_unitario' => '10.5', 'desconto_pct' => '0'], true));
        self::assertSame([], Calculo::errosDoItem([], false), 'campo ausente não é validado');
        self::assertSame(['quantidade'], Calculo::errosDoItem(['quantidade' => '0'], true));
        self::assertSame(['quantidade'], Calculo::errosDoItem(['quantidade' => '0.004'], true), 'arredonda para 0,00');
        self::assertSame(['valor_unitario'], Calculo::errosDoItem(['valor_unitario' => '-1'], false));
        self::assertSame(['valor_unitario'], Calculo::errosDoItem(['valor_unitario' => '1e3'], false));
        self::assertSame(['quantidade'], Calculo::errosDoItem(['quantidade' => '1e3'], false));
        self::assertSame([], Calculo::errosDoItem(['valor_unitario' => '0'], false));
        self::assertSame([], Calculo::errosDoItem(['valor_unitario' => '999999999999999'], false));
        self::assertSame(['valor_unitario'], Calculo::errosDoItem(['valor_unitario' => '1000000000000000'], false), 'o máximo é exclusivo');
        self::assertSame(['desconto_pct'], Calculo::errosDoItem(['desconto_pct' => '100.01'], false));
        self::assertSame([], Calculo::errosDoItem(['desconto_pct' => '100'], false));
        self::assertSame(['quantidade', 'desconto_pct'], Calculo::errosDoItem(['quantidade' => '-2', 'desconto_pct' => '-1'], false));
    }

    // ---- meio centavo (arredondamento) ----

    /** @return list<array{tipo: string, name: string, quantidade: string, valor_unitario: string, desconto_pct: string}> */
    private static function itensMeioCentavo(): array
    {
        return [
            ['tipo' => 'recorrente', 'name' => 'Meio centavo', 'quantidade' => '1.00', 'valor_unitario' => '8.4500', 'desconto_pct' => '90.00'],
            ['tipo' => 'recorrente', 'name' => 'Matrícula', 'quantidade' => '57.00', 'valor_unitario' => '855.3500', 'desconto_pct' => '90.00'],
            ['tipo' => 'pontual', 'name' => 'Sem desconto', 'quantidade' => '2.00', 'valor_unitario' => '10.0000', 'desconto_pct' => '0.00'],
        ];
    }

    /**
     * Códigos calculados com o arredondamento antigo (antes do formato 4), com itens em meio centavo.
     * Os aceites gravados nos formatos 1 a 3 têm de continuar conferindo: só mude de propósito.
     */
    public function testCodigosAntigosNaoMudam(): void
    {
        self::pularSemRoundDoPhp84();
        $itens = self::itensMeioCentavo();
        self::assertSame('5d74c5f506a9f99b88f7a1d7a0ac1190c1c82bb2f923e44fb25090e682b1d960', Calculo::hashValores(self::cabecalho(), $itens));
        self::assertSame('01fd3296e4ec2efd72a35fccc76ef1653686437fa8f60eb2e2361402eba18287', Calculo::hashValoresFormato2(self::cabecalhoFormato2(), $itens, self::blocos(), 'Diretora'));
        self::assertSame(
            'c31a3b8fe1c0f44a9989efe670e5b96f77d9e8957a1821f04a050274a75bc49a',
            Calculo::hashValoresFormato3(self::cabecalhoFormato3(), $itens, self::blocosFormato3(), 'Diretora', self::aceite(), 'k')
        );
    }

    public function testSubtotalArredondaMeioCentavoParaCima(): void
    {
        self::assertSame(0.85, Calculo::subtotal(1, '8.45', 90));
        self::assertSame(4875.50, Calculo::subtotal(57, '855.35', 90));
        self::assertSame(2.16, Calculo::precoUnitarioFinal('4.31', 50));
        self::assertSame(['recorrente' => 4876.35, 'pontual' => 20.0], Calculo::totais(self::itensMeioCentavo()));
    }

    public function testLegadoRepeteORoundDoPhp84(): void
    {
        self::pularSemRoundDoPhp84();
        self::assertSame(0.84, Calculo::subtotal(1, '8.45', 90, true));
        self::assertSame(4875.49, Calculo::subtotal(57, '855.35', 90, true));
        self::assertSame(['recorrente' => 4876.33, 'pontual' => 20.0], Calculo::totais(self::itensMeioCentavo(), true));
    }

    /**
     * O modo legado é o round() do PHP em uso, o mesmo que gravou os aceites antigos. Até o 8.3 ele pré-arredonda
     * e dá o meio centavo para cima; os valores e códigos fixos destes testes foram calculados no 8.4.
     */
    private static function pularSemRoundDoPhp84(): void
    {
        if (PHP_VERSION_ID < 80400) {
            self::markTestSkipped('Valores de referência calculados com o round() do PHP 8.4.');
        }
    }

    public function testFormato4ExisteEDifereDo3(): void
    {
        $itens = self::itensMeioCentavo();
        $f4 = Calculo::hashValoresFormato4(self::cabecalhoFormato3(), $itens, self::blocosFormato3(), 'Diretora', self::aceite(), 'k');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $f4);
        self::assertNotSame(Calculo::hashValoresFormato3(self::cabecalhoFormato3(), $itens, self::blocosFormato3(), 'Diretora', self::aceite(), 'k'), $f4);
    }
}
