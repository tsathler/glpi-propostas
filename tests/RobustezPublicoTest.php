<?php

/**
 * Casos de borda da página pública: o que o cliente digita (nome, cargo, CPF, dúvida), de onde vem o envio
 * (limite por IP), robôs de prévia e o código de verificação do aceite.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

declare(strict_types=1);

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Acesso;
use GlpiPlugin\Propostas\Ajustes;
use GlpiPlugin\Propostas\Calculo;
use GlpiPlugin\Propostas\Cpf;
use GlpiPlugin\Propostas\Origem;
use GlpiPlugin\Propostas\Regras;
use GlpiPlugin\Propostas\Resposta;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

// Acesso estende uma classe do GLPI; basta uma casca vazia para carregar o método estático.
if (!class_exists('CommonGLPI')) {
    eval('class CommonGLPI {}');
}

final class RobustezPublicoTest extends TestCase
{
    /* ---------------- Nome e cargo ---------------- */

    /** @return iterable<string, array{string}> */
    public static function nomesSujos(): iterable
    {
        yield 'quebra de linha (cabeçalho de e-mail)' => ["Ana\r\nBcc: x@y.z Souza"];
        yield 'invertido (RLO)'                       => ["Ana \u{202E}azuoS"];
        yield 'BOM e hífen invisível'                 => ["\u{FEFF}Ana So\u{00AD}uza"];
        yield 'espaço não separável e tab'            => ["Ana\u{00A0}\u{00A0}\tSouza"];
        yield 'nulo e escape'                         => ["Ana\x00\x1B[31m Souza"];
        yield 'UTF-8 inválido'                        => ["Ana \xC3\x28 Souza \xFF"];
    }

    #[DataProvider('nomesSujos')]
    public function testNormalizarNomeNaoDeixaControleNemInvisivel(string $sujo): void
    {
        $nome = Regras::normalizarNome($sujo);

        self::assertTrue(mb_check_encoding($nome, 'UTF-8'), 'UTF-8 inválido faria o INSERT falhar (erro 500)');
        self::assertDoesNotMatchRegularExpression('/[\p{Cc}\p{Cf}]/u', $nome);
        self::assertStringNotContainsString('  ', $nome);
        self::assertSame(trim($nome), $nome);
    }

    #[DataProvider('nomesSujos')]
    public function testNormalizarNomeEIdempotente(string $sujo): void
    {
        // A aba Respostas recalcula o código com o nome lido do banco, sem normalizar de novo.
        $uma = Regras::normalizarNome($sujo);
        self::assertSame($uma, Regras::normalizarNome($uma));
    }

    public function testNormalizarNomeCortaEm255CaracteresNaoBytes(): void
    {
        $nome = Regras::normalizarNome(str_repeat('ç', 300));

        // VARCHAR(255) conta caracteres: 255 "ç" cabem (510 bytes), sem corte no meio de um caractere.
        self::assertSame(255, mb_strlen($nome));
        self::assertTrue(mb_check_encoding($nome, 'UTF-8'));
    }

    public function testNomeCompletoPedeDuasPartesComLetras(): void
    {
        self::assertTrue(Regras::isNomeCompleto('Zé Ávila'));
        self::assertTrue(Regras::isNomeCompleto('Ana Maria de Souza'));
        self::assertFalse(Regras::isNomeCompleto('A B'));
        self::assertFalse(Regras::isNomeCompleto('Ana'));
        self::assertFalse(Regras::isNomeCompleto('Ana 12'));
        // Invisíveis saem antes da conferência: sobra uma parte só.
        self::assertFalse(Regras::isNomeCompleto(Regras::normalizarNome("Ana \u{200B}\u{200B}")));
    }

    public function testCargoSoComInvisiveisERecusado(): void
    {
        $cargo = Regras::normalizarNome("\u{200B}\u{200C}\u{2060}");
        self::assertContains('Informe o seu cargo na empresa.', Regras::errosDoAceite('Maria Silva', '529.982.247-25', $cargo, true));
    }

    /**
     * O GLPI grava o texto exato "null"/"NULL" como NULL (DBmysql::quoteValue): o cargo entraria no código como
     * "null" e voltaria vazio, e um aceite verdadeiro mostraria "Não confere"; o nome da dúvida e o detalhe sumiriam.
     */
    public function testTextoNullQueOBancoApagaERecusado(): void
    {
        foreach (['null', 'NULL'] as $nulo) {
            self::assertContains('Informe o seu cargo na empresa.', Regras::errosDoAceite('Maria Silva', '529.982.247-25', $nulo, true), $nulo);
            self::assertSame(['Informe o seu nome.'], Regras::errosDaDuvida($nulo, 'Qual o prazo?'), $nulo);
            self::assertTrue(Regras::faltaDetalheRecusa(true, $nulo), $nulo);
        }
        // Só o texto exato some no banco: "Null", "nulo" e "null x" são gravados como foram digitados.
        self::assertSame([], Regras::errosDoAceite('Maria Silva', '529.982.247-25', 'Null', true));
        self::assertSame([], Regras::errosDaDuvida('Null Silva', 'Qual o prazo?'));
        self::assertFalse(Regras::faltaDetalheRecusa(true, 'nulo'));
    }

    public function testAceiteSemDeclaracaoERecusado(): void
    {
        self::assertSame(['Marque a declaração para confirmar o aceite.'], Regras::errosDoAceite('Maria Silva', '52998224725', 'Diretora', false));
    }

    /* ---------------- CPF ---------------- */

    public function testCpfAceitaComESemPontuacao(): void
    {
        self::assertTrue(Cpf::validar('529.982.247-25'));
        self::assertTrue(Cpf::validar('52998224725'));
        self::assertSame('52998224725', Cpf::somenteDigitos('529.982.247-25'));
    }

    public function testCpfRecusaTamanhoErradoERepetido(): void
    {
        self::assertFalse(Cpf::validar('5299822472'));
        self::assertFalse(Cpf::validar('529982247250'));
        self::assertFalse(Cpf::validar('000.000.000-00'));
        self::assertFalse(Cpf::validar(''));
        self::assertFalse(Cpf::validar(str_repeat('9', 5000)));
    }

    public function testMascaraNaoMostraOsDigitosDasPontas(): void
    {
        $mascara = Cpf::mascarar('52998224725');
        self::assertSame('***.982.247-**', $mascara);
        self::assertStringNotContainsString('529', $mascara);
        self::assertSame('', Cpf::mascarar('123'));
    }

    /* ---------------- Dúvida ---------------- */

    public function testDuvidaContaCaracteresNaoBytes(): void
    {
        // 3.000 "ç" são 6.000 bytes: ainda dentro do limite.
        self::assertSame([], Regras::errosDaDuvida('Ana', str_repeat('ç', 3000)));
        self::assertSame(['A dúvida pode ter até 3.000 caracteres.'], Regras::errosDaDuvida('Ana', str_repeat('ç', 3001)));
    }

    public function testDuvidaComNomeSoDeInvisiveisERecusada(): void
    {
        self::assertSame(['Informe o seu nome.'], Regras::errosDaDuvida(Regras::normalizarNome("\u{200B}\u{200B}\u{200B}"), 'Qual o prazo?'));
    }

    /* ---------------- Origem do envio (limite por hora) ---------------- */

    public function testIpv6EmGrafiasDiferentesCaiNaMesmaRede(): void
    {
        $rede = Origem::deIp('2001:db8:a:b::1');
        self::assertSame($rede, Origem::deIp('2001:0DB8:000A:000B:0000:0000:0000:0001'));
        self::assertSame($rede, Origem::deIp('2001:db8:a:b:ffff:ffff:ffff:ffff'));
        self::assertNotSame($rede, Origem::deIp('2001:db8:a:c::1'));
    }

    public function testIpv4MapeadoEmHexaVoltaASerIpv4(): void
    {
        // ::ffff:cb00:7105 é o mesmo 203.0.113.5: não pode virar outra "origem".
        self::assertSame('203.0.113.5', Origem::deIp('::ffff:cb00:7105'));
    }

    public function testIpv4NaoEAgrupado(): void
    {
        self::assertNotSame(Origem::deIp('203.0.113.5'), Origem::deIp('203.0.113.6'));
    }

    /* ---------------- Robôs de prévia ---------------- */

    public function testRoboNaoDependeDeMaiusculas(): void
    {
        self::assertTrue(Acesso::ehRobo('WHATSAPP/2.0'));
        self::assertTrue(Acesso::ehRobo('   '));
        self::assertTrue(Acesso::ehRobo('Wget/1.21'));
    }

    /* ---------------- Código de verificação ---------------- */

    /** @return array{numero: string, versao: int, titulo: string, emissao: string, validade_dias: int, aviso_previo: int, condicoes: string, razao_social: string, cnpj: string, nome_fantasia: string, solicitante: string, exibicao: string} */
    private static function cabecalho(): array
    {
        return [
            'numero' => '00042', 'versao' => 1, 'titulo' => 'Proposta', 'emissao' => '2026-12-01',
            'validade_dias' => 15, 'aviso_previo' => 30, 'condicoes' => '<p>Condições</p>',
            'razao_social' => 'Empresa Ltda', 'cnpj' => '11222333000181', 'nome_fantasia' => '',
            'solicitante' => '', 'exibicao' => 'total',
        ];
    }

    /** @return list<array{tipo: string, name: string, quantidade: string, valor_unitario: string, desconto_pct: string}> */
    private static function itens(): array
    {
        return [['tipo' => 'recorrente', 'name' => 'Item', 'quantidade' => '1', 'valor_unitario' => '100', 'desconto_pct' => '0']];
    }

    public function testCodigoDoAceiteComNomeEstranhoNaoQuebra(): void
    {
        // O que o aceite grava (nome normalizado) tem que virar JSON sem erro, senão o aceite dá 500.
        $nome = Regras::normalizarNome("Ana \xFF\u{202E} \u{1F600} Souza");
        $hash = Calculo::hashValores(self::cabecalho(), self::itens(), [], 'Diretora', ['nome' => $nome, 'cpf' => '52998224725', 'momento' => 1764547200, 'declaracao' => 'Li e aceito.'], 'k');

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        self::assertMatchesRegularExpression('/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/', Calculo::codigo($hash));
    }

    public function testCodigoDoAceiteNaoAceitaNomeComEspacoAMais(): void
    {
        // Um espaço a mais (ex.: alguém "corrigindo" o nome no banco) já não confere.
        $aceite = ['nome' => 'Ana Souza', 'cpf' => '52998224725', 'momento' => 1764547200, 'declaracao' => 'Li e aceito.'];
        self::assertNotSame(
            Calculo::hashValores(self::cabecalho(), self::itens(), [], 'Diretora', $aceite, 'k'),
            Calculo::hashValores(self::cabecalho(), self::itens(), [], 'Diretora', ['nome' => 'Ana  Souza'] + $aceite, 'k')
        );
    }

    public function testDataExibidaEhOMomentoSelado(): void
    {
        // A data mostrada do aceite é o momento que o código de verificação sela, não o date_creation.
        $fuso = date_default_timezone_get();
        date_default_timezone_set('America/Sao_Paulo');
        try {
            self::assertSame('2025-12-04 09:00:00', Resposta::dataExibida(['momento_aceite' => 1764849600, 'date_creation' => '2020-01-01 00:00:00']));
            self::assertSame('2026-11-28 10:00:00', Resposta::dataExibida(['momento_aceite' => 0, 'date_creation' => '2026-11-28 10:00:00']));
        } finally {
            date_default_timezone_set($fuso);
        }
    }

    public function testPaginaPublicaSoRodaScriptComNonce(): void
    {
        $raiz = __DIR__ . '/../';
        foreach (glob($raiz . 'templates/publico/*.twig') ?: [] as $arquivo) {
            $texto = (string) file_get_contents($arquivo);
            preg_match_all('/<script\b[^>]*>/', $texto, $m);
            foreach ($m[0] as $tag) {
                self::assertStringContainsString('nonce="{{ csp_nonce }}"', $tag, basename($arquivo));
            }
            self::assertDoesNotMatchRegularExpression('/<[^>]*\son[a-z]+\s*=/i', $texto, basename($arquivo) . ': atributo on...=');
        }
        $controller = (string) file_get_contents($raiz . 'src/Controller/PublicController.php');
        self::assertStringNotContainsString("script-src 'unsafe-inline'", $controller);
        self::assertStringContainsString("'nonce-", $controller);
    }

    /* ---------------- Página pública: avisos e visualização ---------------- */

    private static function controlador(): string
    {
        return (string) file_get_contents(__DIR__ . '/../src/Controller/PublicController.php');
    }

    /**
     * Página da proposta renderizada com o Twig do GLPI ($GLPI_DIR/vendor/twig); sem ele, o teste é pulado.
     *
     * @param array<string, mixed> $p
     * @param array<string, mixed> $extra
     */
    private static function pagina(array $p = [], array $extra = []): string
    {
        $src = (getenv('GLPI_DIR') ?: '') . '/vendor/twig/twig/src/';
        if (!is_dir($src)) {
            self::markTestSkipped('GLPI_DIR sem vendor/twig.');
        }
        if (!class_exists(Environment::class, false)) {
            spl_autoload_register(static function (string $classe) use ($src): void {
                $arq = $src . str_replace('\\', '/', substr($classe, 5)) . '.php';
                if (str_starts_with($classe, 'Twig\\') && is_file($arq)) {
                    require_once $arq;
                }
            });
        }
        $modelos = [];
        foreach (['_base', '_marca', 'proposta'] as $nome) {
            $modelos['@propostas/publico/' . $nome . '.html.twig'] = (string) file_get_contents(__DIR__ . '/../templates/publico/' . $nome . '.html.twig');
        }
        $twig = new Environment(new ArrayLoader($modelos), ['autoescape' => 'html']);
        $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => 'tok'));
        $twig->addFilter(new TwigFilter('safe_html', static fn ($v): string => (string) $v, ['is_safe' => ['html']]));

        return $twig->render('@propostas/publico/proposta.html.twig', $extra + [
            't'     => Ajustes::PADROES,
            'marca' => ['decoracao' => [], 'logo' => null, 'rodape' => '', 'privacidade' => 'aviso', 'cor_principal' => '#000000', 'cor_destaque' => '#000000', 'cor_destaque_forte' => '#000000'],
            'p'     => $p + [
                'numero' => '00012', 'versao' => 1, 'titulo' => 'T', 'empresa' => ['razao_social' => 'ACME', 'cnpj' => '1', 'nome_fantasia' => ''],
                'blocos' => [], 'recorrentes' => [], 'pontuais' => [], 'pode_responder' => true, 'aceite' => null, 'declaracao' => 'Declaro',
            ],
            'erros' => [], 'valores' => [], 'sucesso' => null, 'form_aberto' => null, 'csp_nonce' => 'n',
        ]);
    }

    /**
     * Dúvida enviada: o formulário posta em .../duvida#responder e o navegador mantém a âncora no redirecionamento
     * sem uma própria. Abriria no quadro de decisão, no fim da página, longe do aviso de sucesso no alto.
     */
    public function testDuvidaEnviadaAbreNoAvisoDeSucesso(): void
    {
        self::assertStringContainsString("'?ok=duvida#aviso'", self::controlador());
        self::assertStringContainsString('<div class="faixa ok" id="aviso" role="status">', self::pagina([], ['sucesso' => 'duvida']));
    }

    /** O ?ok=duvida fica no endereço: reaberto depois do aceite, não mostra "dúvida enviada" junto de "aceita". */
    public function testFaixaDaDuvidaNaoApareceNaPropostaAceita(): void
    {
        $html = self::pagina(['pode_responder' => false, 'aceite' => ['data' => '01/12/2026', 'codigo' => 'ABCD']], ['sucesso' => 'duvida']);
        self::assertStringContainsString('<strong>Proposta aceita</strong>', $html);
        self::assertStringNotContainsString('id="aviso"', $html);
    }

    /**
     * Dúvida enviada depois que outra pessoa aceitou: a página da aceita volta com o erro no alto (ela abre no
     * topo, porque não tem #responder), para o cliente saber que a dúvida não foi enviada.
     */
    public function testDuvidaNaPropostaJaAceitaMostraOErroNoAlto(): void
    {
        $html = self::pagina(['pode_responder' => false, 'aceite' => ['data' => '01/12/2026', 'codigo' => 'ABCD']], [
            'erros' => ['Esta proposta não aceita mais dúvidas por aqui. Fale com o seu consultor.'],
        ]);
        $erro = strpos($html, '<div class="faixa erro" role="alert">');
        self::assertNotFalse($erro);
        self::assertLessThan((int) strpos($html, '<strong>Proposta aceita</strong>'), $erro);
        self::assertStringNotContainsString('id="responder"', $html);

        // O aceite repetido continua indo para a página da aceita sem erro; a dúvida leva os erros.
        $controlador = self::controlador();
        self::assertStringContainsString('$this->encerradaAgora($token, $erros)', $controlador);
        self::assertSame(1, substr_count($controlador, '$this->encerradaAgora($token)'));
    }

    /**
     * Página aberta há mais de 24 min (sessão vencida) e link que deixou de valer no meio tempo (reaberta, cancelada,
     * recusada, vencida): /csrf responde 404 ou 410. Enviar com o token velho daria o erro de CSRF do GLPI; a página
     * recarrega e o cliente vê o aviso do plugin.
     */
    public function testLinkQueDeixouDeValerRecarregaEmVezDeEnviar(): void
    {
        $html = self::pagina();
        self::assertStringContainsString('if (r.status === 404 || r.status === 410) { return false; }', $html);
        self::assertStringContainsString('if (dados === false) { location.replace(location.pathname); return; }', $html);
    }

    /** Toda abertura confirma a visualização, não só a primeira: senão o último acesso e a contagem param na primeira. */
    public function testPaginaConfirmaVisualizacaoEmQualquerStatus(): void
    {
        $controlador = self::controlador();
        self::assertStringContainsString("'acao_visto'  => \$this->caminho(\$token) . '/visto',", $controlador);
        self::assertStringContainsString("'visto_csrf'  => \\Session::getNewCSRFToken(),", $controlador);
    }
}
