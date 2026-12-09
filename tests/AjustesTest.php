<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Ajustes;
use PHPUnit\Framework\TestCase;

// Tradução do GLPI: no teste, o texto como veio.
if (!function_exists('__')) {
    eval('function __(string $s, string $d = ""): string { return $s; }');
}

final class AjustesTest extends TestCase
{
    public function testNumeroEmBrancoOuForaDoLimiteUsaOPadrao(): void
    {
        self::assertSame(5, Ajustes::numeroDe([], 'duvidas_por_dia'));
        self::assertSame(5, Ajustes::numeroDe(['duvidas_por_dia' => ''], 'duvidas_por_dia'));
        self::assertSame(5, Ajustes::numeroDe(['duvidas_por_dia' => '0'], 'duvidas_por_dia'));
        self::assertSame(5, Ajustes::numeroDe(['duvidas_por_dia' => '51'], 'duvidas_por_dia'));
        self::assertSame(5, Ajustes::numeroDe(['duvidas_por_dia' => '3.5'], 'duvidas_por_dia'));
        self::assertSame(12, Ajustes::numeroDe(['duvidas_por_dia' => '12'], 'duvidas_por_dia'));
    }

    public function testValidadePadraoNoLimiteDaValidade(): void
    {
        self::assertTrue(Ajustes::numeroValido('validade_padrao_dias', '365'));
        self::assertFalse(Ajustes::numeroValido('validade_padrao_dias', '0'));
        self::assertFalse(Ajustes::numeroValido('validade_padrao_dias', '366'));
    }

    /** Prazo de guarda de IP e navegador (LGPD): 1 a 3650 dias, padrão 180. */
    public function testPrazoDeGuardaDentroDosLimites(): void
    {
        foreach (['45', ' 1 ', 3650] as $valor) {
            self::assertTrue(Ajustes::numeroValido('retencao_dias', $valor), var_export($valor, true));
        }
        foreach (['', '0', '3651', '-5', '45.5', '45,0', 'abc', null] as $valor) {
            self::assertFalse(Ajustes::numeroValido('retencao_dias', $valor), var_export($valor, true));
        }
        self::assertSame(180, Ajustes::numeroDe([], 'retencao_dias'));
        self::assertSame(180, Ajustes::numeroDe(['retencao_dias' => '0'], 'retencao_dias'));
        self::assertSame(45, Ajustes::numeroDe(['retencao_dias' => '45'], 'retencao_dias'));
        self::assertNotSame('', Ajustes::rotuloDoNumero('retencao_dias'));
    }

    public function testTextoEmBrancoUsaOPadrao(): void
    {
        self::assertSame(Ajustes::PADROES['decisao_titulo'], Ajustes::textoDe([], 'decisao_titulo'));
        self::assertSame(Ajustes::PADROES['decisao_titulo'], Ajustes::textoDe(['texto_decisao_titulo' => '  '], 'decisao_titulo'));
        self::assertSame('Fechamos?', Ajustes::textoDe(['texto_decisao_titulo' => 'Fechamos?'], 'decisao_titulo'));
    }

    public function testTextoIgualAoPadraoNaoEGravado(): void
    {
        self::assertSame('', Ajustes::normalizarTexto('acomp_envio', str_replace("\n", "\r\n", Ajustes::PADROES['acomp_envio'])));
        self::assertSame("Enviada.\nVale até {validade}.", Ajustes::normalizarTexto('acomp_envio', "  Enviada.\r\nVale até {validade}.  "));
    }

    public function testTextoDeUmaLinhaPerdeAsQuebras(): void
    {
        self::assertSame('Aceitar agora', Ajustes::normalizarTexto('botao_aceitar', "Aceitar\n  agora"));
    }

    public function testAceiteExigeOCodigo(): void
    {
        self::assertSame(['{codigo}'], Ajustes::marcadoresFaltando('acomp_aceite', 'Aceita pelo cliente.'));
        self::assertSame([], Ajustes::marcadoresFaltando('acomp_aceite', 'Aceita. Código: {codigo}'));
        // Em branco volta ao padrão, que tem o código.
        self::assertSame([], Ajustes::marcadoresFaltando('acomp_aceite', ''));
    }

    public function testPreencherTrocaSoOsMarcadoresConhecidos(): void
    {
        self::assertSame('Proposta 00012 de {outro}', Ajustes::preencher('Proposta {numero} de {outro}', ['numero' => '00012']));
    }

    public function testPreencherHtmlEscapaTextoEValoresEMantemOLink(): void
    {
        $html = Ajustes::preencherHtml(
            "Empresa <b>{empresa}</b>\nVer {link}",
            ['empresa' => 'A & B <script>'],
            ['link' => '<a href="x">nº 1</a>']
        );

        self::assertSame('<p>Empresa &lt;b&gt;A &amp; B &lt;script&gt;&lt;/b&gt;<br>' . "\n" . 'Ver <a href="x">nº 1</a></p>', $html);
    }

    public function testOpcaoDesconhecidaUsaOPadrao(): void
    {
        self::assertSame('fechar', Ajustes::opcaoDe([], 'chamado_encerramento'));
        self::assertSame('fechar', Ajustes::opcaoDe(['chamado_encerramento' => 'apagar'], 'chamado_encerramento'));
        self::assertSame('solucionar', Ajustes::opcaoDe(['chamado_encerramento' => 'solucionar'], 'chamado_encerramento'));
        self::assertSame('2', Ajustes::opcaoDe(['chamado_tipo' => '9'], 'chamado_tipo'));
    }

    public function testChamadoUsaCategoriaEGrupoDoModeloAntesDaConfiguracao(): void
    {
        $config = ['chamado_itilcategories_id' => '3', 'chamado_groups_id' => '4'];

        $do_modelo = Ajustes::entradaDoChamado($config, 7, 8, 10, [], '');
        self::assertSame(7, $do_modelo['itilcategories_id']);
        self::assertSame(8, $do_modelo['_groups_id_assign']);

        $da_config = Ajustes::entradaDoChamado($config, 0, 0, 10, [], '');
        self::assertSame(3, $da_config['itilcategories_id']);
        self::assertSame(4, $da_config['_groups_id_assign']);

        $sem_grupo = Ajustes::entradaDoChamado([], 0, 0, 10, [], '');
        self::assertSame(0, $sem_grupo['itilcategories_id']);
        self::assertArrayNotHasKey('_groups_id_assign', $sem_grupo);
    }

    public function testChamadoSegueAsOpcoes(): void
    {
        $padrao = Ajustes::entradaDoChamado([], 0, 0, 10, [], '');
        self::assertSame(2, $padrao['type']);
        self::assertArrayNotHasKey('urgency', $padrao);
        self::assertSame(10, $padrao['_users_id_requester']);
        self::assertSame(10, $padrao['_users_id_assign']);

        $outro = Ajustes::entradaDoChamado(['chamado_tipo' => '1', 'chamado_urgencia' => '4', 'chamado_requerente' => 'nenhum', 'chamado_tecnico' => 'nenhum'], 0, 0, 10, [], '');
        self::assertSame(1, $outro['type']);
        self::assertSame(4, $outro['urgency']);
        self::assertArrayNotHasKey('_users_id_requester', $outro);
        self::assertArrayNotHasKey('_users_id_assign', $outro);

        // Sem consultor (cron sem usuário), ninguém é posto no chamado.
        self::assertArrayNotHasKey('_users_id_requester', Ajustes::entradaDoChamado([], 0, 0, 0, [], ''));
    }

    public function testTituloDoChamadoCabeNoBanco(): void
    {
        $input = Ajustes::entradaDoChamado(['texto_chamado_titulo' => '{nome} {nome}'], 0, 0, 10, ['nome' => str_repeat('é', 200)], '<a href="x">link</a>');
        self::assertSame(255, mb_strlen($input['name']));
        self::assertStringContainsString('<a href="x">link</a>', $input['content']);
    }

    public function testGrupoDoTextoPeloPrefixo(): void
    {
        self::assertSame('chamado', Ajustes::grupoDoTexto('acomp_aceite'));
        self::assertSame('chamado', Ajustes::grupoDoTexto('chamado_titulo'));
        self::assertSame('erro', Ajustes::grupoDoTexto('erro_limite'));
        self::assertSame('vocabulario', Ajustes::grupoDoTexto('rotulo_por_mes'));
        self::assertSame('pagina', Ajustes::grupoDoTexto('declaracao'));
        self::assertStringContainsString('{codigo}', Ajustes::marcadoresDoTexto('acomp_aceite'));
        self::assertSame('{empresa} {cnpj}', Ajustes::marcadoresDoTexto('declaracao'));
        self::assertSame('', Ajustes::marcadoresDoTexto('rotulo_por_mes'));
    }

    public function testCategoriaPrecisaServirAoTipoDoChamado(): void
    {
        $so_requisicao = ['is_request' => 1, 'is_incident' => 0];
        self::assertTrue(Ajustes::categoriaServe($so_requisicao, 2));
        self::assertFalse(Ajustes::categoriaServe($so_requisicao, 1));
        self::assertTrue(Ajustes::categoriaServe(['is_request' => 0, 'is_incident' => 1], 1));
        self::assertFalse(Ajustes::categoriaServe([], 2));
    }

    /**
     * Trocar o tipo do chamado na configuração não pode tirar a categoria em silêncio: a categoria e o grupo da
     * configuração passam pelos mesmos filtros do modelo, e a tela avisa dos modelos cuja categoria deixou de servir.
     */
    public function testConfiguracaoConfereCategoriaEGrupoDoChamado(): void
    {
        $raiz = dirname(__DIR__);
        $form = (string) file_get_contents("$raiz/front/config.form.php");
        self::assertStringContainsString("Ajustes::categoriaServe(\$categoria->fields, (int) \$opcoes['chamado_tipo'])", $form);
        self::assertStringContainsString("!empty(\$grupo->fields['is_assign'])", $form);
        // Recusa como os outros erros: nada é gravado e a tela volta com o que foi digitado.
        self::assertMatchesRegularExpression('/\$erro = match \(true\) \{.*!\$categoria_ok\s+=>.*!\$grupo_ok\s+=>.*default\s+=> null,/s', $form);
        self::assertStringContainsString(
            "'modelos_categoria_fora_do_tipo' => Ajustes::modelosComCategoriaForaDoTipo((int) Ajustes::opcaoDe(\$config, 'chamado_tipo')),",
            $form
        );
        $ajustes = (string) file_get_contents("$raiz/src/Ajustes.php");
        self::assertMatchesRegularExpression("/function modelosComCategoriaForaDoTipo\(int \\\$tipo\): array.*'is_active' => 1.*!self::categoriaServe\(\\\$categoria->fields, \\\$tipo\)/s", $ajustes);
        $tela = (string) file_get_contents("$raiz/templates/config.html.twig");
        self::assertStringContainsString('{% if modelos_categoria_fora_do_tipo is not empty %}', $tela);
        self::assertStringContainsString('|format(modelos_categoria_fora_do_tipo|join(\', \'))', $tela);
    }

    /** Toda proposta nasce de um modelo, que traz a validade: a padrão da configuração só vale para modelo novo. */
    public function testValidadePadraoFalaSoDeModeloNovo(): void
    {
        $rotulo = Ajustes::rotuloDoNumero('validade_padrao_dias');
        self::assertStringNotContainsString('proposta', $rotulo);
        self::assertStringContainsString('modelo novo', $rotulo);
    }

    /** Papéis do consultor no chamado (1 = requerente, 2 = técnico), os mesmos da abertura do chamado. */
    public function testAtoresDoConsultorSeguemAConfiguracao(): void
    {
        self::assertSame([1, 2], Ajustes::atoresDoConsultor([]));
        self::assertSame([2], Ajustes::atoresDoConsultor(['chamado_requerente' => 'nenhum']));
        self::assertSame([1], Ajustes::atoresDoConsultor(['chamado_tecnico' => 'nenhum']));
        self::assertSame([], Ajustes::atoresDoConsultor(['chamado_requerente' => 'nenhum', 'chamado_tecnico' => 'nenhum']));
        // Mesma decisão da abertura: com o papel ligado, o chamado nasce com o consultor nele.
        $entrada = Ajustes::entradaDoChamado(['chamado_requerente' => 'nenhum'], 0, 0, 9, [], '');
        self::assertArrayNotHasKey('_users_id_requester', $entrada);
        self::assertSame(9, $entrada['_users_id_assign']);
    }
}
