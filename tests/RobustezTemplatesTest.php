<?php

/**
 * Escape dos templates Twig da interface interna. Renderiza com o Twig do GLPI ($GLPI_DIR/vendor/twig),
 * com autoescape de HTML ligado como no GLPI e os macros de formulário trocados por versões mínimas
 * (htmlField imprime o valor cru, como o GLPI faz). Sem GLPI_DIR, os testes de renderização são pulados.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Ajustes;
use GlpiPlugin\Propostas\Calculo;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class RobustezTemplatesTest extends TestCase
{
    private const XSS = '<img src=x onerror=alert(1)>"\'</script>';

    private static function raiz(): string
    {
        return dirname(__DIR__) . '/templates/';
    }

    private static function ler(string $arquivo): string
    {
        return (string) file_get_contents(self::raiz() . $arquivo);
    }

    private static function twig(): Environment
    {
        $glpi = getenv('GLPI_DIR') ?: '';
        $src = $glpi . '/vendor/twig/twig/src/';
        if ($glpi === '' || !is_dir($src)) {
            self::markTestSkipped('GLPI_DIR sem vendor/twig.');
        }
        if (!class_exists(Environment::class, false)) {
            spl_autoload_register(static function (string $classe) use ($src): void {
                if (str_starts_with($classe, 'Twig\\')) {
                    $arq = $src . str_replace('\\', '/', substr($classe, 5)) . '.php';
                    if (is_file($arq)) {
                        require_once $arq;
                    }
                }
            });
        }

        $modelos = [
            // O campo Nome vem do formulário genérico, com as opções de additional_field_options.name.
            'generic_show_form.html.twig'             => '[NOME:{{ (additional_field_options.name.disabled ?? false) ? "off" : "on" }}]{% block more_fields %}{% endblock %}',
            // Mesmo contrato do GLPI: htmlField não escapa; os campos de texto escapam.
            'components/form/fields_macros.html.twig' =>
                '{% macro htmlField(n, v, l, o) %}[HTML:{{ v|raw }}]{% endmacro %}'
                . '{% macro textField(n, v, l, o) %}[TXT:{{ v }}]{% endmacro %}'
                . '{% macro textareaField(n, v, l, o) %}[TA:{{ v }}]{% endmacro %}'
                . '{% macro numberField(n, v, l, o) %}[NUM:{{ v }}]{% endmacro %}'
                . '{% macro dropdownField(t, n, v, l, o) %}[DD]{% endmacro %}'
                . '{% macro dropdownArrayField(n, v, a, l, o) %}[DDA]{% endmacro %}',
        ];
        foreach (['proposta.form', 'respostas', 'acessos', 'propostaitem.list'] as $nome) {
            $modelos[$nome . '.html.twig'] = self::ler($nome . '.html.twig');
        }
        $modelos['@propostas/_ultima.html.twig'] = self::ler('_ultima.html.twig');
        foreach (['_base', '_marca', 'proposta', 'indisponivel'] as $nome) {
            $modelos['@propostas/publico/' . $nome . '.html.twig'] = self::ler('publico/' . $nome . '.html.twig');
        }

        $twig = new Environment(new ArrayLoader($modelos), ['autoescape' => 'html', 'strict_variables' => false]);
        $twig->addFunction(new TwigFunction('__', static fn (string $a, string $b = ''): string => $a));
        $twig->addFunction(new TwigFunction('_x', static fn (string $a, string $b = ''): string => $b));
        $twig->addFunction(new TwigFunction('_n', static fn (string $a, string $b = ''): string => $a));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => 'tok'));
        $twig->addFunction(new TwigFunction('get_plural_number', static fn (): int => 1));
        $twig->addFilter(new TwigFilter('formatted_datetime', static fn ($v): string => (string) $v));
        $twig->addFilter(new TwigFilter('formatted_date', static fn ($v): string => (string) $v));
        $twig->addFilter(new TwigFilter('safe_html', static fn ($v): string => (string) $v, ['is_safe' => ['html']]));

        return $twig;
    }

    /** @param array<string, mixed> $campos */
    private static function item(array $campos, bool $novo = false): object
    {
        return new class ($campos, $novo) {
            /** @param array<string, mixed> $fields */
            public function __construct(public array $fields, private bool $novo)
            {
            }

            public function isNewItem(): bool
            {
                return $this->novo;
            }

            public function getLinkURL(): string
            {
                return '/modelo.form.php?id=1';
            }

            public function getID(): int
            {
                return 7;
            }
        };
    }

    /** Nada do que o usuário digita pode virar tag: o payload tem de aparecer só escapado. */
    private static function semTagInjetada(string $html): void
    {
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringNotContainsString('onerror=alert(1)>', $html);
        self::assertStringContainsString('&lt;img src=x', $html);
    }

    public function testRespostasEscapaDadosDoCliente(): void
    {
        $html = self::twig()->render('respostas.html.twig', ['ver_dados_pessoais' => true, 'linhas' => [[
            'data' => '2026-01-01', 'tipo' => self::XSS, 'aceite' => false, 'versao' => 1, 'nome' => self::XSS,
            'cargo' => self::XSS, 'cpf' => self::XSS, 'mensagem' => self::XSS, 'codigo' => self::XSS, 'hash' => self::XSS,
            'ip' => self::XSS, 'agente' => self::XSS, 'logado' => self::XSS, 'confere' => null,
        ]]]);
        self::semTagInjetada($html);
        // O atributo title="{{ l.agente }}" não pode ser fechado pelas aspas do payload.
        self::assertStringNotContainsString('title="<img', $html);
        self::assertStringContainsString('&quot;', $html);
    }

    public function testPaginaDoClienteUsaOsTextosConfiguradosEscapados(): void
    {
        $t = Ajustes::PADROES;
        $t['decisao_titulo'] = 'Fechamos? <b>agora</b>';
        $t['botao_aceitar'] = '<img src=x onerror=alert(1)>';
        $t['rotulo_condicoes'] = 'Termos';
        $html = self::twig()->render('@propostas/publico/proposta.html.twig', [
            't' => $t,
            'marca' => ['decoracao' => [], 'logo' => null, 'rodape' => '', 'privacidade' => 'aviso', 'cor_principal' => '#000000', 'cor_destaque' => '#000000', 'cor_destaque_forte' => '#000000'],
            'p' => [
                'numero' => '00012', 'versao' => 1, 'titulo' => 'T', 'empresa' => ['razao_social' => 'ACME', 'cnpj' => '1', 'nome_fantasia' => ''],
                'blocos' => [], 'recorrentes' => [], 'pontuais' => [], 'pode_responder' => true, 'aceite' => null,
                'declaracao' => "Declaro <script>x</script>\nem nome da ACME",
            ],
            'erros' => [], 'valores' => [], 'csp_nonce' => 'n',
        ]);

        self::assertStringContainsString('Fechamos? &lt;b&gt;agora&lt;/b&gt;', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertStringContainsString('<h2>Termos</h2>', $html);
        self::assertStringContainsString('Declaro &lt;script&gt;x&lt;/script&gt;<br />', $html);
        self::semTagInjetada($html);
    }

    public function testPaginaDeAvisoMostraAMensagemConfiguradaEscapada(): void
    {
        $html = self::twig()->render('@propostas/publico/indisponivel.html.twig', [
            't' => Ajustes::PADROES,
            'marca' => ['decoracao' => [], 'logo' => null, 'rodape' => '', 'cor_principal' => '#000000', 'cor_destaque' => '#000000', 'cor_destaque_forte' => '#000000'],
            'titulo' => 'Proposta expirada', 'tipo' => 'expirada', 'csp_nonce' => 'n',
            'mensagem' => "Fale com <i>vendas</i>\n(31) 0000-0000",
        ]);

        self::assertStringContainsString('Fale com &lt;i&gt;vendas&lt;/i&gt;<br />', $html);
        self::assertStringContainsString(Ajustes::PADROES['rotulo_documento'], $html);
    }

    /**
     * Configuração: o aviso de alterações não salvas do GLPI só liga quando se digita. A tela que volta de um
     * salvamento recusado e o envio cancelado pelo limite de imagens têm de ligá-lo também.
     */
    public function testConfiguracaoLigaOAvisoDeAlteracoesNaoSalvas(): void
    {
        $tela = (string) file_get_contents(self::raiz() . 'config.html.twig');
        self::assertStringContainsString('{% if digitado %}setHasUnsavedChanges(true);{% endif %}', $tela);
        self::assertStringContainsString('setTimeout(() => setHasUnsavedChanges(true));', $tela);
        self::assertStringContainsString(
            "'digitado'                  => \$digitado,",
            (string) file_get_contents(dirname(self::raiz()) . '/front/config.form.php')
        );
    }

    /** A prévia do formulário (JavaScript) tenta as mesmas casas que Calculo::precoUnitarioExibido, na mesma ordem. */
    public function testPreviaDoPrecoPorUnidadeTentaAsMesmasCasasDoServidor(): void
    {
        self::assertStringContainsString(
            'for (const c of [casas(valor), 4, 5, 6])',
            (string) file_get_contents(self::raiz() . 'proposta.form.html.twig')
        );
        self::assertStringContainsString(
            'foreach ([self::casasDecimais($valor_unitario), 4, 5, 6] as $casas)',
            (string) file_get_contents(dirname(self::raiz()) . '/src/Calculo.php')
        );
    }

    /** Sem aviso de contato nem texto de rodapé, não sobra uma faixa vazia no fim da página. */
    public function testRodapeSemTextoNaoAparece(): void
    {
        $marca = ['decoracao' => [], 'logo' => 'data:image/png;base64,AAAA', 'rodape' => '', 'cor_principal' => '#000000', 'cor_destaque' => '#000000', 'cor_destaque_forte' => '#000000'];
        $aviso = ['t' => Ajustes::PADROES, 'titulo' => 'Proposta expirada', 'tipo' => 'expirada', 'csp_nonce' => 'n', 'mensagem' => 'm'];

        $html = self::twig()->render('@propostas/publico/indisponivel.html.twig', $aviso + ['marca' => $marca]);
        self::assertStringNotContainsString('<footer', $html);

        $html = self::twig()->render('@propostas/publico/indisponivel.html.twig', $aviso + ['marca' => ['rodape' => 'Rua A, 10'] + $marca]);
        self::assertStringContainsString('<footer class="rodape">', $html);
        self::assertStringContainsString('Rua A, 10', $html);
    }

    public function testRespostasAceiteEscapaCodigoEHash(): void
    {
        $html = self::twig()->render('respostas.html.twig', ['linhas' => [[
            'data' => 'x', 'tipo' => 'Aceite', 'aceite' => true, 'versao' => 1, 'nome' => 'a', 'cargo' => '', 'cpf' => '',
            'mensagem' => '', 'codigo' => self::XSS, 'hash' => self::XSS, 'ip' => '1.1.1.1', 'agente' => 'ua',
            'logado' => self::XSS, 'confere' => false,
        ]]]);
        self::semTagInjetada($html);
    }

    /** Aceite de antes da 2.0.0 não é conferido: aviso próprio, sem o alerta de "não confere" (que sugere fraude). */
    public function testAceiteDeFormatoAntigoNaoPareceAdulterado(): void
    {
        $html = self::twig()->render('respostas.html.twig', ['linhas' => [[
            'data' => 'x', 'tipo' => 'Aceite', 'aceite' => true, 'versao' => 1, 'nome' => 'a', 'cargo' => '', 'cpf' => '',
            'mensagem' => '', 'codigo' => 'c', 'hash' => 'h', 'ip' => '1.1.1.1', 'agente' => 'ua', 'logado' => '',
            'confere' => false, 'formato_antigo' => true,
        ]]]);
        self::assertStringContainsString('formato antigo', $html);
        self::assertStringNotContainsString('Não confere', $html);
    }

    public function testAcessosEscapaUserAgentEIp(): void
    {
        $html = self::twig()->render('acessos.html.twig', ['limite' => 100, 'ver_dados_pessoais' => true, 'linhas' => [[
            'date_creation' => 'x', 'versao' => 1, 'ip' => self::XSS, 'user_agent' => self::XSS, 'visto' => 1,
        ]]]);
        self::semTagInjetada($html);
    }

    public function testSemDireitoAcessosNaoMostraIpNemNavegador(): void
    {
        $html = self::twig()->render('acessos.html.twig', ['limite' => 100, 'ver_dados_pessoais' => false, 'linhas' => [[
            'date_creation' => '2026-01-01', 'versao' => 7, 'ip' => '203.0.113.9', 'user_agent' => 'NavegadorX/1.0', 'visto' => 1,
        ]]]);
        self::assertStringNotContainsString('203.0.113.9', $html);
        self::assertStringNotContainsString('NavegadorX', $html);
        self::assertStringNotContainsString('>IP<', $html);
        self::assertStringNotContainsString('Navegador<', $html);
        self::assertStringContainsString('<td>7</td>', $html);
        self::assertStringContainsString('ti-check', $html);
    }

    public function testSemDireitoRespostasNaoMostraIpNemNavegador(): void
    {
        $html = self::twig()->render('respostas.html.twig', ['ver_dados_pessoais' => false, 'linhas' => [[
            'data' => 'x', 'tipo' => 'Aceite', 'aceite' => true, 'versao' => 1, 'nome' => 'a', 'cargo' => '', 'cpf' => '***.456.789-**',
            'mensagem' => '', 'codigo' => 'ABC123', 'hash' => 'h', 'ip' => '203.0.113.9', 'agente' => 'NavegadorX/1.0',
            'logado' => 'fulano', 'confere' => true,
        ]]]);
        self::assertStringNotContainsString('203.0.113.9', $html);
        self::assertStringNotContainsString('NavegadorX', $html);
        // O resto continua: quem estava logado e o "Confere".
        self::assertStringContainsString('fulano', $html);
        self::assertStringContainsString('Confere com os valores atuais', $html);
    }

    public function testListaDeItensEscapaDescricaoEmTodoLugar(): void
    {
        $html = self::twig()->render('propostaitem.list.html.twig', [
            'pai' => self::item([]), 'canedit' => true, 'travada' => false, 'form_url' => '/f', 'items_id' => 'p_id',
            'tipos' => ['a' => 'A'], 'totais' => ['recorrente' => '1,00', 'pontual' => '0,00'], 'aviso' => self::XSS,
            'linhas' => [[
                'id' => 5, 'tipo' => 'Mensal', 'name' => self::XSS, 'quantidade' => '1', 'valor_unitario' => self::XSS,
                'desconto_pct' => '0', 'subtotal' => '1,00', 'regra' => 'minimo', 'piso' => self::XSS, 'pode_remover' => true,
                'campos' => ['quantidade' => self::XSS, 'valor_unitario' => self::XSS, 'desconto_pct' => self::XSS],
            ]],
        ]);
        self::semTagInjetada($html);
        // O id que entra em onclick/id é número do servidor, não texto do usuário.
        self::assertStringContainsString("getElementById('propostas-editar-5')", $html);
        // Toda caixa de quantidade tem nome acessível (label do formulário de inclusão e aria-label da edição).
        self::assertStringContainsString('for="prop_qtd"', $html);
        self::assertStringContainsString('aria-label="Qtd."', $html);
    }

    public function testFormularioDaPropostaEscapaEmpresaConsultorEMensagens(): void
    {
        $item = self::item([
            'versao' => 1, 'empresa_cnpj' => self::XSS, 'empresa_razao_social' => self::XSS, 'empresa_nome_fantasia' => self::XSS,
            'solicitante' => self::XSS, 'condicoes' => '', 'comment' => self::XSS, 'data_emissao' => 'x', 'entities_id' => 0,
            'exibicao' => 'total', 'validade_dias' => 10,
        ]);
        $modelo = self::item(['name' => self::XSS]);
        $html = self::twig()->render('proposta.form.html.twig', [
            'item' => $item, 'numero' => self::XSS, 'status_label' => self::XSS, 'editavel' => true, 'modelo' => $modelo,
            'ultima' => ['usuario' => self::XSS, 'data' => 'x'], 'consultor_fixo' => true, 'consultor_nome' => self::XSS,
            'consultor_id' => 3, 'link_publico' => 'http://x/?t="><script>', 'pode_reabrir' => true, 'reabrir_nova_versao' => true,
            'pode_cancelar' => true, 'cnpj_consulta' => true, 'cnpj_url' => '/ajax/cnpj.php', 'modelo_url' => '/ajax/modelo.php',
            'exibicoes' => [], 'totais' => null, 'acessos' => null, 'link_expira' => 'x',
            'pode_recusar' => true, 'motivos_recusa' => [1 => ['nome' => self::XSS, 'exige_detalhe' => true]],
            'recusa' => ['motivo' => self::XSS, 'detalhe' => self::XSS, 'usuario' => self::XSS, 'data' => self::XSS],
        ]);
        self::semTagInjetada($html);
        self::assertStringNotContainsString('t="><script>', $html);
        self::assertStringContainsString('name="recusar"', $html);
        self::assertStringContainsString('name="plugin_propostas_motivorecusas_id"', $html);
        self::assertStringContainsString('<option value="1" data-exige-detalhe="1">', $html);
        self::assertStringContainsString('maxlength="255"', $html);
    }

    /** No relatório, "Em aberto" passou a "Em negociação"; a recusada tem coluna própria. */
    public function testRelatorioMostraEmNegociacaoERecusadas(): void
    {
        $texto = self::ler('relatorio.html.twig');
        self::assertStringContainsString("__('Em negociação', 'propostas')", $texto);
        self::assertStringContainsString("__('Recusadas', 'propostas')", $texto);
        self::assertStringNotContainsString('Em aberto', $texto);
    }

    public function testFormularioNovoEmbuteUrlComoLiteralJson(): void
    {
        $item = self::item(['entities_id' => 0, 'empresa_cnpj' => '', 'empresa_razao_social' => '', 'comment' => ''], true);
        $html = self::twig()->render('proposta.form.html.twig', [
            'item' => $item, 'editavel' => true, 'modelo_url' => '/a"b</script>', 'exibicoes' => [], 'consultor_fixo' => true,
            'consultor_nome' => 'x', 'consultor_id' => 1,
        ]);
        // json_encode escapa "/" e aspas: o </script> do valor não fecha o bloco de script.
        self::assertStringContainsString('const url = "\/a\"b<\/script>";', $html);
    }

    /** Valores digitados na criação recusada voltam num atributo escapado, nunca como HTML ou JS cru. */
    public function testDigitadosVoltamEscapadosNoAtributo(): void
    {
        $item = self::item(['entities_id' => 0, 'empresa_cnpj' => '', 'empresa_razao_social' => '', 'comment' => ''], true);
        $html = self::twig()->render('proposta.form.html.twig', [
            'item' => $item, 'editavel' => true, 'modelo_url' => '/a', 'exibicoes' => [], 'consultor_fixo' => true,
            'consultor_nome' => 'x', 'consultor_id' => 1,
            'digitados' => ['quantidades' => [], 'valores' => [3 => '"><img src=x onerror=alert(1)>'], 'descontos' => []],
        ]);
        self::semTagInjetada($html);
        self::assertStringContainsString('data-digitados="{&quot;quantidades&quot;:[],&quot;valores&quot;:{&quot;3&quot;:&quot;\&quot;&gt;&lt;img', $html);
    }

    /**
     * Templates da interface interna e da página pública.
     *
     * @return list<string>
     */
    private static function templates(): array
    {
        return [...(glob(self::raiz() . '*.twig') ?: []), ...(glob(self::raiz() . 'publico/*.twig') ?: [])];
    }

    /**
     * Usos de |raw que não são json_encode de texto traduzido nem de endereço ou token montado no servidor.
     *
     * @return list<string>
     */
    private static function rawInesperado(string $texto): array
    {
        preg_match_all('/\{\{\s*((?:(?!\}\}).)*?)\|raw\s*\}\}/s', $texto, $m);
        $ruins = array_values(array_filter($m[1], static fn (string $e): bool => !str_ends_with($e, '|json_encode')
            || preg_match('/^(__\(\'|(modelo_url|acao_csrf|acao_visto|visto_csrf)\|json_encode$)/', $e) !== 1));
        // |raw fora da forma {{ ...|raw }} (num set, no meio da expressão) também não passa.
        if (preg_match_all('/\|\s*raw\b/', $texto) !== count($m[1])) {
            $ruins[] = '|raw fora de {{ ...|raw }}';
        }

        return $ruins;
    }

    /** Todo |raw do plugin recebe só json_encode de texto traduzido ou de endereço ou token montado no servidor. */
    public function testRawSoComJsonEncodeDeValoresDoServidor(): void
    {
        $arquivos = self::templates();
        self::assertContains(self::raiz() . 'publico/proposta.html.twig', $arquivos);
        self::assertContains(self::raiz() . 'proposta.form.html.twig', $arquivos);
        foreach ($arquivos as $arquivo) {
            self::assertSame([], self::rawInesperado((string) file_get_contents($arquivo)), $arquivo);
        }
    }

    /** A conferência do |raw recusa dado da proposta, mesmo com json_encode, e |raw fora de {{ }}. */
    public function testConferenciaDoRawRecusaDadoDaProposta(): void
    {
        self::assertSame([], self::rawInesperado("a {{ __('Mensal', 'propostas')|json_encode|raw }} b {{ acao_csrf|json_encode|raw }}"));
        self::assertSame(['p.titulo'], self::rawInesperado('<h1>{{ p.titulo|raw }}</h1>'));
        self::assertSame(['p.titulo|json_encode'], self::rawInesperado('{{ p.titulo|json_encode|raw }}'));
        self::assertSame(['acao_csrf'], self::rawInesperado('{{ acao_csrf|raw }}'));
        self::assertSame(['acao_csrf ~ p.titulo|json_encode'], self::rawInesperado('{{ acao_csrf ~ p.titulo|json_encode|raw }}'));
        self::assertSame(['|raw fora de {{ ...|raw }}'], self::rawInesperado('{% set x = p.titulo|raw %}{{ x }}'));
        self::assertSame(['|raw fora de {{ ...|raw }}'], self::rawInesperado('{{ p.titulo | raw | trim }}'));
    }

    /** Nenhum template desliga o autoescape nem usa innerHTML com dado variável. */
    public function testSemAutoescapeOffNemInnerHtmlComDados(): void
    {
        foreach (self::templates() as $arquivo) {
            $texto = (string) file_get_contents($arquivo);
            self::assertStringNotContainsString('autoescape false', $texto, basename($arquivo));
            preg_match_all('/innerHTML\s*=\s*([^\n]*)/', $texto, $m);
            foreach ($m[1] as $atribuicao) {
                // Só o literal fixo com o texto "Copiado" (escapado para JS) é aceito.
                self::assertStringContainsString("__('Copiado'", $atribuicao, basename($arquivo));
            }
        }
    }

    /** O JS do quadro Valores monta o DOM só com textContent/atributos, nunca com HTML. */
    public function testQuadroValoresNaoUsaHtmlDeDados(): void
    {
        $texto = self::ler('proposta.form.html.twig');
        foreach (['insertAdjacentHTML', 'outerHTML', 'document.write', '.html(', 'eval('] as $perigo) {
            self::assertStringNotContainsString($perigo, $texto, $perigo);
        }
        // Rótulo acessível da quantidade (nome do item no aria-label).
        self::assertStringContainsString("textos.quantidade + ' ' + item.nome", $texto);
    }

    /** Enter num campo do rascunho salva: o primeiro botão de envio é o update, antes do Gerar link. */
    public function testPrimeiroBotaoDeEnvioDoRascunhoEhSalvar(): void
    {
        preg_match_all('/<button type="submit" name="(\w+)"/', self::formularioTravado(true), $m);
        self::assertSame(['update', 'gerar_link'], array_slice($m[1], 0, 2));
    }

    /** Fora do rascunho, Enter também salva: nunca duplica nem reabre (o que invalidaria o link do cliente). */
    public function testEnterNaPropostaTravadaNaoDuplicaNemReabre(): void
    {
        preg_match_all('/<button type="submit" name="(\w+)"/', self::formularioTravado(false), $m);
        self::assertSame('update', $m[1][0] ?? null);
    }

    /** O Nome entra no código do aceite: fora do rascunho o campo fica desabilitado, como os outros. */
    public function testNomeSoEditavelNoRascunho(): void
    {
        self::assertStringContainsString('[NOME:off]', self::formularioTravado(false));
        self::assertStringContainsString('[NOME:on]', self::formularioTravado(true));
    }

    /** Formulário de uma proposta já criada; $rascunho decide se ela ainda é editável. */
    private static function formularioTravado(bool $rascunho): string
    {
        $item = self::item([
            'versao' => 1, 'empresa_cnpj' => '', 'empresa_razao_social' => '', 'empresa_nome_fantasia' => '',
            'solicitante' => '', 'condicoes' => '', 'comment' => '', 'data_emissao' => 'x', 'entities_id' => 0,
            'exibicao' => 'total', 'validade_dias' => 10,
        ]);

        return self::twig()->render('proposta.form.html.twig', [
            'item' => $item, 'numero' => '1', 'status_label' => 'x', 'editavel' => $rascunho, 'modelo' => self::item(['name' => 'm']),
            'ultima' => ['usuario' => 'x', 'data' => 'x'], 'consultor_fixo' => true, 'consultor_nome' => 'x', 'consultor_id' => 3,
            'pode_gerar' => $rascunho, 'pode_reabrir' => !$rascunho, 'reabrir_nova_versao' => true, 'pode_duplicar' => true,
            'exibicoes' => [], 'totais' => null, 'acessos' => null, 'link_expira' => 'x', 'modelo_url' => '/a',
        ]);
    }

    /** "Copiado" só depois que a área de transferência aceitou; sem ela, pede Ctrl+C. */
    public function testCopiarSoConfirmaQuandoCopiou(): void
    {
        $texto = self::ler('proposta.form.html.twig');
        $inicio = strpos($texto, "getElementById('propostas-copiar')");
        self::assertNotFalse($inicio);
        $script = substr($texto, $inicio, 900);
        self::assertStringContainsString('.then(', $script);
        self::assertStringContainsString("__('Link selecionado: use Ctrl+C', 'propostas')", $script);
    }

    /** O campo de validade tem o mesmo máximo que o servidor confere (Calculo::VALIDADE_MAXIMA). */
    public function testValidadeTemNaTelaOMaximoDoServidor(): void
    {
        // Texto do template, com a barra dobrada que a string do Twig pede.
        $esperado = <<<'TWIG'
            max: constant('GlpiPlugin\\Propostas\\Calculo::VALIDADE_MAXIMA')
            TWIG;
        foreach (['proposta.form.html.twig', 'modelo.form.html.twig'] as $arquivo) {
            preg_match("/numberField\('validade_dias'.*/", self::ler($arquivo), $m);
            self::assertNotEmpty($m, $arquivo);
            self::assertStringContainsString($esperado, $m[0], $arquivo);
        }
    }

    /** Os limites do quadro de valores vêm do Calculo, não de uma cópia à mão que poderia ficar para trás. */
    public function testQuadroDeValoresUsaOsLimitesDoServidor(): void
    {
        $texto = self::ler('proposta.form.html.twig');
        foreach (['VALOR_MAXIMO', 'QUANTIDADE_MAXIMA'] as $limite) {
            // Texto do template, com a barra dobrada que a string do Twig pede.
            self::assertStringContainsString('const ' . $limite . " = {{ constant('GlpiPlugin\\\\Propostas\\\\Calculo::" . $limite . "') }};", $texto);
        }
        $item = self::item(['entities_id' => 0, 'empresa_cnpj' => '', 'empresa_razao_social' => '', 'comment' => ''], true);
        $html = self::twig()->render('proposta.form.html.twig', [
            'item' => $item, 'editavel' => true, 'modelo_url' => '/x', 'exibicoes' => [], 'consultor_fixo' => true,
            'consultor_nome' => 'x', 'consultor_id' => 1,
        ]);
        self::assertSame(1, preg_match('/const VALOR_MAXIMO = ([^;]+);/', $html, $v));
        self::assertSame(1, preg_match('/const QUANTIDADE_MAXIMA = ([^;]+);/', $html, $q));
        self::assertSame(Calculo::VALOR_MAXIMO, (float) $v[1]);
        self::assertSame(Calculo::QUANTIDADE_MAXIMA, (float) $q[1]);
    }

    /** O servidor só aceita bloco visível na entidade do modelo: o menu não lista os das entidades filhas. */
    public function testMenuDeBlocosDoModeloNaoListaEntidadesFilhas(): void
    {
        self::assertStringNotContainsString('entity_sons', self::ler('modelobloco.list.html.twig'));
    }

    /** A ordem do bloco no modelo pode mudar na própria lista (o servidor aceita só a ordem). */
    public function testOrdemDoBlocoNoModeloEditavelNaLista(): void
    {
        $texto = self::ler('modelobloco.list.html.twig');
        self::assertMatchesRegularExpression('/name="ordem" form="\{\{ form_id \}\}"/', $texto);
        self::assertStringContainsString('<button type="submit" name="update"', $texto);
    }

    /** Categoria do chamado no modelo: a lista mostra só as que servem para o tipo de chamado da configuração. */
    public function testCategoriaDoModeloFiltradaPeloTipoDoChamado(): void
    {
        self::assertStringContainsString("condition: chamado_tipo == '1' ? {'is_incident': 1} : {'is_request': 1}", self::ler('modelo.form.html.twig'));
    }

    /**
     * Navegador sem color-mix() descarta a declaração inteira na hora de calcular (o var() a deixa passar
     * na leitura), e o fundo do topo e do rodapé some atrás do texto branco: a mistura só pode aparecer
     * dentro do @supports, com um valor simples antes.
     */
    public function testColorMixSoDentroDoSupports(): void
    {
        $css = self::ler('publico/_base.html.twig');
        $fora = preg_replace('/@supports \(color: color-mix\([^)]*\)\) \{\s*:root \{[^}]*\}\s*\}/', '', $css, -1, $blocos);
        self::assertSame(1, $blocos);
        self::assertStringNotContainsString('color-mix(', $fora);
    }
}
