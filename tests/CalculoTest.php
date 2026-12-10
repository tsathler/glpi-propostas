<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use GlpiPlugin\Propostas\Regras;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CalculoTest extends TestCase
{
    /**
     * Código do exemplo (formato 5). Se este teste quebrar, os aceites já gravados deixam de "conferir"
     * com os valores: só mude de propósito.
     */
    private const HASH_EXEMPLO = 'ef3d1995e3b772f90c1c5d29ff8209cded25b749fd344187d41332d9a279b21e';

    /**
     * @return array<string, mixed>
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
            'razao_social'  => 'Empresa Exemplo Ltda',
            'cnpj'          => '12.ABC.345/01DE-35',
            'nome_fantasia' => 'Exemplo',
            'solicitante'   => 'João',
            'exibicao'      => 'total',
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

    /** @return list<array{titulo: string, conteudo: string, depois: bool}> */
    private static function blocos(): array
    {
        return [['titulo' => 'Sobre o programa', 'conteudo' => '<p>Texto de exemplo.</p>', 'depois' => false]];
    }

    /** @return array{nome: string, cpf: string, momento: int, declaracao: string} */
    private static function aceite(): array
    {
        return ['nome' => 'Maria Silva', 'cpf' => '52998224725', 'momento' => 1764512400, 'declaracao' => 'Declaro que li e aceito.'];
    }

    /** Código do exemplo, trocando só o que for passado. */
    private static function hash(?array $cabecalho = null, ?array $itens = null, ?array $blocos = null, string $cargo = 'Diretora', ?array $aceite = null, string $chave = 'k'): string
    {
        return Calculo::hashValores($cabecalho ?? self::cabecalho(), $itens ?? self::itens(), $blocos ?? self::blocos(), $cargo, $aceite ?? self::aceite(), $chave);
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
        self::assertSame(5, Calculo::HASH_FORMATO_ATUAL);
        self::assertSame(self::HASH_EXEMPLO, self::hash());
    }

    public function testHashIgualParaOsMesmosValores(): void
    {
        // Mesmo valor escrito de outro jeito (como o banco pode devolver), CNPJ e CPF sem pontuação: mesmo código.
        $itens = self::itens();
        $itens[0]['valor_unitario'] = '149.9';
        $itens[0]['quantidade'] = 80;
        $cabecalho = ['cnpj' => '12abc34501de35'] + self::cabecalho();
        $aceite = ['cpf' => '529.982.247-25'] + self::aceite();

        self::assertSame(self::HASH_EXEMPLO, self::hash($cabecalho, $itens, null, 'Diretora', $aceite));
    }

    /**
     * Cada caso devolve [cabeçalho, itens, blocos, cargo, aceite] com uma coisa trocada.
     *
     * @return iterable<string, array{callable(array, array, array, string, array): array}>
     */
    public static function alteracoes(): iterable
    {
        $item = static fn (callable $f): callable => static fn (array $c, array $i, array $b, string $cargo, array $a): array => [$c, $f($i), $b, $cargo, $a];
        $cab = static fn (string $campo, mixed $valor): callable => static fn (array $c, array $i, array $b, string $cargo, array $a): array => [[$campo => $valor] + $c, $i, $b, $cargo, $a];
        $bloco = static fn (callable $f): callable => static fn (array $c, array $i, array $b, string $cargo, array $a): array => [$c, $i, $f($b), $cargo, $a];
        $quem = static fn (string $campo, mixed $valor): callable => static fn (array $c, array $i, array $b, string $cargo, array $a): array => [$c, $i, $b, $cargo, [$campo => $valor] + $a];

        yield 'preço' => [$item(static function (array $i): array { $i[0]['valor_unitario'] = '149.9100'; return $i; })];
        yield 'desconto' => [$item(static function (array $i): array { $i[1]['desconto_pct'] = '39.00'; return $i; })];
        yield 'quantidade' => [$item(static function (array $i): array { $i[0]['quantidade'] = '81.00'; return $i; })];
        yield 'nome do item' => [$item(static function (array $i): array { $i[0]['name'] = 'Licença anual'; return $i; })];
        yield 'tipo do item' => [$item(static function (array $i): array { $i[1]['tipo'] = 'recorrente'; return $i; })];
        yield 'ordem dos itens' => [$item(static fn (array $i): array => array_reverse($i))];
        yield 'item a mais' => [$item(static function (array $i): array { $i[] = $i[1]; return $i; })];
        yield 'versão' => [$cab('versao', 4)];
        yield 'condições' => [$cab('condicoes', '<p>Implantação em até 5 dias úteis.</p> ')];
        yield 'validade' => [$cab('validade_dias', 30)];
        yield 'emissão' => [$cab('emissao', '2026-11-25')];
        yield 'CNPJ' => [$cab('cnpj', '11.222.333/0001-81')];
        yield 'razão social' => [$cab('razao_social', 'Empresa Exemplo Ltda ME')];
        yield 'nome fantasia' => [$cab('nome_fantasia', 'Outro')];
        yield 'solicitante' => [$cab('solicitante', 'Joana')];
        yield 'exibição' => [$cab('exibicao', 'unidade')];
        yield 'texto do bloco' => [$bloco(static function (array $b): array { $b[0]['conteudo'] = '<p>Outro texto.</p>'; return $b; })];
        yield 'título do bloco' => [$bloco(static function (array $b): array { $b[0]['titulo'] = 'Outro título'; return $b; })];
        yield 'depois dos valores' => [$bloco(static function (array $b): array { $b[0]['depois'] = true; return $b; })];
        yield 'bloco a mais' => [$bloco(static function (array $b): array { $b[] = ['titulo' => 'Fechamento', 'conteudo' => '', 'depois' => true]; return $b; })];
        yield 'sem blocos' => [$bloco(static fn (array $b): array => [])];
        yield 'cargo' => [static fn (array $c, array $i, array $b, string $cargo, array $a): array => [$c, $i, $b, 'Gerente', $a]];
        yield 'nome de quem aceitou' => [$quem('nome', 'Outra Pessoa')];
        yield 'CPF' => [$quem('cpf', '11144477735')];
        yield 'momento' => [$quem('momento', 1764512401)];
        yield 'declaração' => [$quem('declaracao', 'Declaro que li e aceito multa de 50%.')];
    }

    #[DataProvider('alteracoes')]
    public function testHashMudaQuandoAlgoAceitoMuda(callable $alterar): void
    {
        [$cabecalho, $itens, $blocos, $cargo, $aceite] = $alterar(self::cabecalho(), self::itens(), self::blocos(), 'Diretora', self::aceite());

        // Compara com o exemplo calculado agora, não com a constante: um campo que saia do código faz o caso falhar.
        self::assertNotSame(self::hash(), self::hash($cabecalho, $itens, $blocos, $cargo, $aceite));
    }

    /** O aceite e a aba Respostas tiram cargo e quem aceitou da mesma linha gravada, pela mesma função. */
    public function testAceiteDaLinhaGravada(): void
    {
        $linha = [
            'id' => 9, 'nome' => 'Maria Silva', 'cargo' => 'Diretora', 'declaracao' => 'Declaro que li e aceito.',
            'momento_aceite' => '1764512400', 'cpf' => '52998224725', 'cpf_cifrado' => 'xyz', 'hash_valores' => 'abc',
        ];

        self::assertSame(['Diretora', self::aceite()], Calculo::aceiteDaLinha($linha));
        self::assertSame(self::HASH_EXEMPLO, Calculo::hashValores(self::cabecalho(), self::itens(), self::blocos(), ...Calculo::aceiteDaLinha($linha), chave: 'k'));
        // Coluna NULL no banco vira texto vazio, como no código gravado.
        self::assertSame(['', ['nome' => 'Maria Silva', 'cpf' => '52998224725', 'momento' => 0, 'declaracao' => '']], Calculo::aceiteDaLinha(['cargo' => null, 'declaracao' => null, 'momento_aceite' => null] + $linha));
    }

    public function testHashUsaAChaveSecreta(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', self::HASH_EXEMPLO);
        // Sem a chave, quem edita o banco não consegue recalcular o código.
        self::assertNotSame(self::HASH_EXEMPLO, self::hash(chave: 'outra'));
    }

    public function testCodigo(): void
    {
        self::assertSame('EF3D-1995-E3B7-72F9', Calculo::codigo(self::HASH_EXEMPLO));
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

    public function testSubtotalArredondaMeioCentavoParaCima(): void
    {
        self::assertSame(0.85, Calculo::subtotal(1, '8.45', 90));
        self::assertSame(4875.50, Calculo::subtotal(57, '855.35', 90));
        self::assertSame(2.16, Calculo::precoUnitarioFinal('4.31', 50));
        self::assertSame(['recorrente' => 4876.35, 'pontual' => 20.0], Calculo::totais(self::itensMeioCentavo()));
    }

    /** Trava o código com itens em meio centavo. Só mude de propósito: os aceites gravados deixam de conferir. */
    public function testHashComMeioCentavoNaoMudou(): void
    {
        self::assertSame('f1e0b897cd102d09c0d96d1f97825d774781638694bbc6c1e768d95b7285053b', self::hash(itens: self::itensMeioCentavo()));
    }

    /** O aviso da configuração usa a mesma conta dos lembretes: com N dias acima da validade, o "vencendo" nunca sai. */
    public function testLembreteVencendoSaiConfereComOsLembretes(): void
    {
        foreach (range(1, 6) as $validade) {
            foreach (range(1, 6) as $dias) {
                $gerado = new \DateTimeImmutable('2026-12-07 10:00:00');
                $expira = Regras::expiracao($gerado->format('Y-m-d'), $validade);
                $saiu = false;
                for ($agora = $gerado; $agora < $expira; $agora = $agora->modify('+1 hour')) {
                    $devidos = Calculo::lembretesDevidos(false, true, $gerado->format('Y-m-d H:i:s'), $expira->format('Y-m-d H:i:s'), false, false, $agora, 2, $dias);
                    $saiu = $saiu || in_array('vencendo', $devidos, true);
                }
                self::assertSame($saiu, Calculo::lembreteVencendoSai($validade, $dias), sprintf('validade %d, lembrete %d', $validade, $dias));
            }
        }
    }
    /**
     * Quantidade e desconto com 2 casas e valor com 4, como as colunas gravam: a validação e o histórico veem o
     * número gravado (antes, "2,675" virava 2,68 no banco e o histórico dizia 2.675).
     */
    public function testCasasDoBancoArredondaComoAColuna(): void
    {
        self::assertSame(
            ['quantidade' => 2.68, 'desconto_pct' => 12.35, 'valor_unitario' => 1.2346, 'name' => 'x'],
            Calculo::casasDoBanco(['quantidade' => '2.675', 'desconto_pct' => '12.345', 'valor_unitario' => '1.23456', 'name' => 'x'])
        );
        self::assertSame(['quantidade' => 0.0], Calculo::casasDoBanco(['quantidade' => '0.004']));
        self::assertSame(['quantidade' => ['quantidade']], ['quantidade' => Calculo::errosDoItem(Calculo::casasDoBanco(['quantidade' => '0.004']))]);
        // Texto que não é número fica como veio, para a validação recusar.
        self::assertSame(['quantidade' => 'abc', 'valor_unitario' => '1e3'], Calculo::casasDoBanco(['quantidade' => 'abc', 'valor_unitario' => '1e3']));
    }

    /** Limites menores que a precisão do float: até R$ 1 bilhão por unidade e 1 milhão de unidades. */
    public function testLimitesCabemNaPrecisaoDoFloat(): void
    {
        self::assertSame(1e9, Calculo::VALOR_MAXIMO);
        self::assertSame(1e6, Calculo::QUANTIDADE_MAXIMA);
    }
}
