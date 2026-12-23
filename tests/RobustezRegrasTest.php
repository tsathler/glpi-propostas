<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use GlpiPlugin\Propostas\Regras;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Casos de borda do ciclo de vida: transições proibidas, campos que um POST direto tenta mudar numa
 * proposta travada (mass assignment) e a normalização do que o cliente digita no aceite.
 */
final class RobustezRegrasTest extends TestCase
{
    private const TODOS = ['rascunho', 'enviada', 'visualizada', 'duvida', 'aceita', 'expirada', 'cancelada', 'recusada'];

    /** Campos que entram no código de verificação do aceite (Proposta::calcularHashValores). */
    private const CAMPOS_DO_CODIGO = [
        'name', 'versao', 'data_emissao', 'validade_dias', 'aviso_previo_dias', 'condicoes',
        'empresa_razao_social', 'empresa_cnpj', 'empresa_nome_fantasia', 'solicitante', 'exibicao',
    ];

    /** Campos que só as ações do plugin mudam (Proposta::CAMPOS_INTERNOS). */
    private const CAMPOS_INTERNOS = [
        'status', 'versao', 'token_hash', 'token_cifrado', 'token_expira',
        'link_gerado_em', 'lembrete_nao_vista', 'lembrete_vencendo', 'data_emissao',
        'plugin_propostas_motivorecusas_id', 'recusa_detalhe', 'users_id_recusa', 'recusa_em',
    ];

    /** @return array<string, array{string}> */
    public static function travados(): array
    {
        $casos = [];
        foreach (self::TODOS as $status) {
            if ($status !== 'rascunho') {
                $casos[$status] = [$status];
            }
        }

        return $casos;
    }

    /** @return array<string, mixed> proposta gravada (enviada há pouco) */
    private static function gravada(string $status): array
    {
        return [
            'id' => 7, 'entities_id' => 1, 'is_recursive' => 0, 'name' => 'Proposta X', 'versao' => 2,
            'status' => $status, 'solicitante' => 'Ana', 'users_id_consultor' => 10, 'tickets_id' => 50,
            'plugin_propostas_modelos_id' => 3, 'empresa_razao_social' => 'ACME LTDA', 'empresa_nome_fantasia' => 'ACME',
            'empresa_cnpj' => '11.222.333/0001-81', 'data_emissao' => '2026-12-01', 'validade_dias' => 15,
            'aviso_previo_dias' => 60, 'exibicao' => 'total', 'condicoes' => '<p>30 dias</p>', 'comment' => '',
            'token_hash' => str_repeat('a', 64), 'token_cifrado' => 'cifrado', 'token_expira' => '2026-12-16 23:59:59',
            'link_gerado_em' => '2026-12-01 10:00:00', 'lembrete_nao_vista' => null, 'lembrete_vencendo' => null,
            'date_creation' => '2026-11-30 09:00:00', 'date_mod' => '2026-12-01 10:00:00',
        ];
    }

    /** POST forjado: muda todas as colunas de uma vez (o que a API ou um formulário editado mandariam). */
    private static function postForjado(): array
    {
        return [
            'id' => 7, 'entities_id' => 2, 'is_recursive' => 1, 'name' => 'Outro', 'versao' => 1,
            'status' => 'rascunho', 'solicitante' => 'Bia', 'users_id_consultor' => 11, 'tickets_id' => 51,
            'plugin_propostas_modelos_id' => 4, 'empresa_razao_social' => 'OUTRA LTDA', 'empresa_nome_fantasia' => 'OUTRA',
            'empresa_cnpj' => '11.444.777/0001-61', 'data_emissao' => '2027-01-01', 'validade_dias' => 365,
            'aviso_previo_dias' => 0, 'exibicao' => 'unidade', 'condicoes' => '<p>grátis</p>', 'comment' => 'nota',
            'token_hash' => str_repeat('b', 64), 'token_cifrado' => 'x', 'token_expira' => '2030-01-01 00:00:00',
            'link_gerado_em' => null, 'lembrete_nao_vista' => '2026-12-02 00:00:00', 'lembrete_vencendo' => null,
            'date_creation' => '2020-01-01 00:00:00',
        ];
    }

    #[DataProvider('travados')]
    public function testPostForjadoNaPropostaTravadaSoMudaOsCamposLivres(string $status): void
    {
        $livres = Regras::camposLivresTravada($status);
        [$input] = Calculo::filtrarTravada(self::postForjado(), self::gravada($status), $livres);

        self::assertSame([], array_diff(array_keys($input), $livres), 'nenhuma coluna fora da lista livre passa');
    }

    /** Nenhum status deixa livre o que o código de verificação confere nem os campos internos. */
    public function testCamposDoCodigoEInternosNuncaSaoLivres(): void
    {
        foreach (self::TODOS as $status) {
            $livres = Regras::camposLivresTravada($status);
            self::assertSame([], array_intersect($livres, self::CAMPOS_DO_CODIGO), $status);
            self::assertSame([], array_intersect($livres, self::CAMPOS_INTERNOS), $status);
            self::assertNotContains('entities_id', $livres, $status);
            self::assertNotContains('plugin_propostas_modelos_id', $livres, $status);
        }
    }

    /** Decisão de 03/12: depois do aceite não muda consultor nem chamado, e o aviso diz o que foi ignorado. */
    public function testAceitaIgnoraConsultorEChamadoEAvisa(): void
    {
        [$input, $ignorados] = Calculo::filtrarTravada(
            ['id' => 7, 'users_id_consultor' => 11, 'tickets_id' => 51, 'comment' => 'ok'],
            self::gravada('aceita'),
            Regras::camposLivresTravada('aceita')
        );

        self::assertSame(['id' => 7, 'comment' => 'ok'], $input);
        self::assertSame(['users_id_consultor', 'tickets_id'], $ignorados);
    }

    /** "Ler as próprias" manda o consultor num campo oculto: igual ao gravado não é tentativa de troca. */
    public function testConsultorOcultoIgualNaoGeraAvisoNaAceita(): void
    {
        [$input, $ignorados] = Calculo::filtrarTravada(
            ['id' => 7, 'users_id_consultor' => '10', 'comment' => 'ok'],
            self::gravada('aceita'),
            Regras::camposLivresTravada('aceita')
        );

        self::assertSame([], $ignorados);
        self::assertArrayNotHasKey('users_id_consultor', $input);
    }

    public function testChamadoSoMudaEmAbertoEConsultorAteOAceite(): void
    {
        foreach (self::TODOS as $status) {
            $livres = Regras::camposLivresTravada($status);
            self::assertSame(Regras::emAberto($status), in_array('tickets_id', $livres, true), "chamado em $status");
            self::assertSame($status !== 'aceita', in_array('users_id_consultor', $livres, true), "consultor em $status");
        }
    }

    /** Aceita é final: nenhuma ação interna nem do cliente sai dela. */
    public function testAceitaNaoTemSaida(): void
    {
        self::assertFalse(Regras::editavel('aceita'));
        self::assertFalse(Regras::podeGerarLink('aceita'));
        self::assertFalse(Regras::podeReabrir('aceita'));
        self::assertFalse(Regras::podeCancelar('aceita'));
        self::assertFalse(Regras::podeExcluir('aceita', 1));
        self::assertFalse(Regras::emAberto('aceita'));
        self::assertFalse(Regras::podeResponder('aceita', false));
        self::assertFalse(Regras::mesmaVersaoRespondivel('aceita', false, 't', 't', 1, 1), 'aceitar duas vezes');
    }

    /** Link vencido: ninguém responde, em nenhum status, mesmo antes da ação automática marcar Expirada. */
    public function testLinkVencidoNuncaRecebeResposta(): void
    {
        foreach (self::TODOS as $status) {
            self::assertFalse(Regras::podeResponder($status, true), $status);
            self::assertFalse(Regras::mesmaVersaoRespondivel($status, true, 't', 't', 1, 1), $status);
        }
    }

    /** Só quem está com o cliente responde; e quem responde não pode ser excluído nem ter o link regerado. */
    public function testRespondivelEExclusaoSaoExclusivos(): void
    {
        foreach (self::TODOS as $status) {
            self::assertSame(Regras::emAberto($status), Regras::podeResponder($status, false), $status);
            if (Regras::emAberto($status)) {
                self::assertFalse(Regras::podeExcluir($status, 1), $status);
                self::assertFalse(Regras::podeGerarLink($status), $status);
                self::assertFalse(Regras::editavel($status), $status);
            }
        }
    }

    /** Expirada e cancelada não respondem, mas podem voltar (reabrir) com versão nova. */
    public function testExpiradaECanceladaNaoRespondemMasReabrem(): void
    {
        foreach (['expirada', 'cancelada'] as $status) {
            self::assertFalse(Regras::mesmaVersaoRespondivel($status, false, 't', 't', 1, 1), $status);
            self::assertTrue(Regras::podeReabrir($status), $status);
        }
        self::assertFalse(Regras::podeCancelar('cancelada'), 'cancelar duas vezes');
    }

    /** Status estranho (gravado à mão no banco) não abre edição, resposta, link nem exclusão. */
    public function testStatusDesconhecidoNaoLiberaNada(): void
    {
        foreach (['', 'ACEITA', 'Rascunho', 'arquivada'] as $status) {
            self::assertFalse(Regras::editavel($status), $status);
            self::assertFalse(Regras::podeGerarLink($status), $status);
            self::assertFalse(Regras::podeResponder($status, false), $status);
            self::assertFalse(Regras::podeExcluir($status, 1), $status);
            self::assertFalse(Regras::podeReabrir($status), $status);
        }
    }

    /** Qualquer status já enviado (não cancelado) conta como "teve link" ao reabrir: versão nova. */
    public function testReabrirDeStatusEnviadoSempreCriaVersaoNova(): void
    {
        foreach (['enviada', 'visualizada', 'duvida', 'expirada'] as $status) {
            self::assertTrue(Regras::teveLink($status, null), $status);
        }
    }

    public function testNormalizarNomeTiraInversaoDeTextoECorta(): void
    {
        // U+202E (inverte o texto na tela) é \p{Cf}: sai.
        self::assertSame('Ana Souza', Regras::normalizarNome("Ana \u{202E}Souza"));
        // Tab, espaço sem quebra e vários espaços viram um só.
        self::assertSame('Ana Souza', Regras::normalizarNome("  Ana\t\u{00A0} Souza  "));
        self::assertSame(255, mb_strlen(Regras::normalizarNome(str_repeat('á', 300))));
        // UTF-8 inválido não vira null nem erro.
        self::assertSame('Ana?Souza', Regras::normalizarNome("Ana\xC3Souza"));
    }

    public function testNomeSoDeInvisiveisNaoPassaNoAceite(): void
    {
        $nome = Regras::normalizarNome("\u{200B}\u{200B} \u{200B}\u{200B}");
        self::assertSame('', $nome);
        self::assertContains('Informe o nome completo.', Regras::errosDoAceite($nome, '529.982.247-25', 'Diretora', true));
        self::assertContains('Informe o seu cargo na empresa.', Regras::errosDoAceite('Ana Souza', '529.982.247-25', Regras::normalizarNome("\u{200B}\u{200B}"), true));
    }

    public function testDuvidaNosLimites(): void
    {
        self::assertSame([], Regras::errosDaDuvida('Ana', 'Prazo'), '5 caracteres');
        self::assertSame(['Escreva a sua dúvida.'], Regras::errosDaDuvida('Ana', 'Praz'));
        // Conta caracteres, não bytes: 3.000 letras acentuadas passam.
        self::assertSame([], Regras::errosDaDuvida('Ana', str_repeat('ç', 3000)));
    }

    /** POST duplicar=1 sem id chega num objeto vazio: não há o que copiar. */
    public function testDuplicarRecusaPropostaQueAindaNaoExiste(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        self::assertSame(
            1,
            preg_match('/function duplicar\(array \$tela = \[\]\): int\|false\s*\{\s*if \(\$this->isNewItem\(\)\) \{\s*return false;\s*\}/', $codigo),
            'Proposta::duplicar() deve começar recusando o item novo'
        );
    }

    /**
     * Rascunho aberto em duas abas: a outra gera o link (e abre o chamado) e esta salva com o chamado em branco.
     * A tela desatualizada não mexe no chamado, nem na proposta travada nem no rascunho (a outra aba pode ter
     * gerado o link e reaberto a proposta).
     */
    public function testTelaDesatualizadaNaoDesvinculaOChamado(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        $inicio = (int) strpos($codigo, 'function prepareInputForUpdate(');
        $corpo  = substr($codigo, $inicio, (int) strpos($codigo, "\n    }\n", $inicio) - $inicio);
        self::assertSame(
            1,
            preg_match('/if \(Regras::telaDesatualizada\(\$input\[\'_read_date_mod\'\] \?\? null, \$this->fields\[\'date_mod\'\] \?\? null\)\) \{\s*if \([^\n]*\) \{[^}]*\}\s*unset\(\$input\[\'tickets_id\'\]\);/s', $corpo),
            'prepareInputForUpdate deve tirar o chamado do input quando a tela está desatualizada'
        );
        $guarda = (int) strpos($corpo, 'Regras::telaDesatualizada(');
        self::assertGreaterThan((int) strpos($corpo, 'self::CAMPOS_INTERNOS'), $guarda, 'depois da checagem de direitos e dos campos internos');
        self::assertLessThan((int) strpos($corpo, 'if (!$this->isEditavel())'), $guarda, 'antes de separar travada e rascunho: vale para os dois');
    }

    /** O botão de excluir (can(PURGE)), a ação em massa e o front usam a mesma regra, com a versão. */
    public function testExclusaoUsaAVersao(): void
    {
        $raiz = dirname(__DIR__);
        self::assertTrue(str_contains(
            (string) file_get_contents($raiz . '/src/Proposta.php'),
            "Regras::podeExcluir((string) \$this->fields['status'], (int) \$this->fields['versao'])"
        ), 'Proposta::canPurgeItem() deve passar a versão');
        self::assertTrue(str_contains(
            (string) file_get_contents($raiz . '/front/proposta.form.php'),
            "Regras::podeExcluir((string) \$proposta->fields['status'], (int) \$proposta->fields['versao'])"
        ), 'o front deve passar a versão');
    }

    /** A validade do link usa as regras testadas (Regras::expiracao e Regras::expirado), não uma cópia da conta. */
    public function testValidadeDoLinkUsaAsRegras(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        self::assertMatchesRegularExpression('/function calcularExpiracao\(\): \\\\DateTimeImmutable\s*\{\s*return Regras::expiracao\(/', $codigo);
        self::assertMatchesRegularExpression('/function isLinkExpirado\(\): bool\s*\{\s*return Regras::expirado\(/', $codigo);
    }

    /** Sem o terceiro argumento, Html::formatNumber usa as casas decimais da configuração do GLPI (1 a 4). */
    public function testValoresNaTelaNaoDependemDasCasasDecimaisDoGlpi(): void
    {
        foreach (glob(dirname(__DIR__) . '/src/*.php') ?: [] as $arq) {
            foreach (file($arq) ?: [] as $n => $linha) {
                if (str_contains($linha, 'Html::formatNumber(')) {
                    self::assertMatchesRegularExpression('/Html::formatNumber\(.+, false, .+\)/', $linha, basename($arq) . ':' . ($n + 1));
                }
            }
        }
    }

    /**
     * Toda classe registrada (menos a aba de perfil) passa pelo gancho de entrada ao criar, alterar e excluir:
     * o núcleo chama PRE_ITEM_ADD/UPDATE/PURGE antes do prepareInputFor* e de gravar.
     */
    public function testEntradaDeTodaClasseDoPluginPassaPeloGancho(): void
    {
        $raiz  = dirname(__DIR__);
        $setup = (string) file_get_contents($raiz . '/setup.php');
        preg_match_all('/Plugin::registerClass\((\w+)::class/', $setup, $registradas);
        // Profile é a aba de perfis; Resposta e Acesso gravam direto no banco (CommonGLPI): o gancho nunca dispararia.
        $esperadas = array_values(array_diff($registradas[1], ['Profile', 'Resposta', 'Acesso']));
        self::assertNotEmpty($esperadas);

        self::assertSame(1, preg_match(
            '/foreach \(\[([^\]]+)\] as \$classe\) \{\s*'
            . '\$PLUGIN_HOOKS\[Hooks::PRE_ITEM_ADD\]\[\'propostas\'\]\[\$classe\] += \'plugin_propostas_entradaAoCriar\';\s*'
            . '\$PLUGIN_HOOKS\[Hooks::PRE_ITEM_UPDATE\]\[\'propostas\'\]\[\$classe\] += \'plugin_propostas_entradaAoAlterar\';\s*'
            . '\$PLUGIN_HOOKS\[Hooks::PRE_ITEM_PURGE\]\[\'propostas\'\]\[\$classe\] += \'plugin_propostas_entradaAoAlterar\';/',
            $setup,
            $lista
        ), 'setup.php deve registrar os ganchos de entrada em PRE_ITEM_ADD, PRE_ITEM_UPDATE e PRE_ITEM_PURGE');
        preg_match_all('/(\w+)::class/', $lista[1], $no_gancho);
        self::assertEqualsCanonicalizing($esperadas, $no_gancho[1]);

        $hook = (string) file_get_contents($raiz . '/hook.php');
        self::assertStringContainsString('GlpiPlugin\Propostas\Regras::entradaSegura($item->input, $criando)', $hook);
        self::assertStringContainsString('$item->input = false;', $hook, 'pedido com id fora do formato é recusado');
    }

    /** Vale na proposta travada e no rascunho reaberto: a checagem vem antes de separar os dois. */
    public function testTrocaDeChamadoDaPropostaEnviadaPassaPelaRegra(): void
    {
        $corpo  = self::metodo('prepareInputForUpdate');
        // Argumentos na ordem certa: atual, novo, já enviada, chamado atual encerrado (solucionado conta).
        self::assertStringContainsString(
            "Regras::trocaDeChamadoPresa((int) \$this->fields['tickets_id'], (int) \$input['tickets_id'], Eficiencia::enviada(\$this->fields), \$this->chamadoFechado(true))",
            $corpo
        );
        $regra  = (int) strpos($corpo, 'Regras::trocaDeChamadoPresa(');
        self::assertGreaterThan(0, $regra, 'prepareInputForUpdate deve usar Regras::trocaDeChamadoPresa');
        self::assertGreaterThan((int) strpos($corpo, 'Regras::telaDesatualizada('), $regra, 'depois de descartar o chamado da tela velha');
        self::assertLessThan((int) strpos($corpo, 'if (!$this->isEditavel())'), $regra);
    }

    /** Rascunho nunca enviado: depois do acompanhamento de cancelamento, o chamado fica livre para outra proposta. */
    public function testCancelarRascunhoNuncaEnviadoSoltaOChamado(): void
    {
        $corpo  = self::metodo('cancelarTravado');
        $acomp  = (int) strpos($corpo, '$this->adicionarAcompanhamento($texto);');
        $solta  = (int) strpos($corpo, "\$this->atualizarInterno(['id' => \$this->getID(), 'tickets_id' => 0]);");
        self::assertGreaterThan(0, $acomp);
        self::assertGreaterThan($acomp, $solta, 'o chamado é solto depois do acompanhamento');
        self::assertStringContainsString('!$foi_enviada', substr($corpo, $acomp, $solta - $acomp));
    }

    /** Consultor trocado: o chamado aberto troca o consultor antigo pelo novo nos papéis da configuração. */
    public function testConsultorTrocadoSegueParaOChamado(): void
    {
        $corpo = self::metodo('post_updateItem');
        self::assertStringContainsString("in_array('users_id_consultor', \$this->updates, true)", $corpo);
        self::assertStringContainsString("\$this->consultorNoChamado((int) (\$this->oldvalues['users_id_consultor'] ?? 0), (int) \$this->fields['users_id_consultor'])", $corpo);

        $troca = self::metodo('consultorNoChamado');
        // Solucionado ainda pode ser reaberto: só o chamado fechado (ou na lixeira) não muda.
        self::assertStringContainsString('$this->chamadoFechado()', $troca, 'chamado fechado não muda');
        self::assertStringNotContainsString('$this->chamadoFechado(true)', $troca, 'chamado solucionado também troca o consultor');
        self::assertStringContainsString('Ajustes::atoresDoConsultor(', $troca);
        // Entra o novo antes de sair o antigo: sem técnico por um instante, o GLPI mudaria o status do chamado.
        self::assertLessThan(strpos($troca, '->delete('), strpos($troca, '->add('));
    }

    /** Observadores postos pelo plugin: o chamado solucionado ainda pode ser reaberto, então só o fechado fica como está. */
    public function testObservadoresTambemNosChamadosSolucionados(): void
    {
        // A condição inteira: só o nome da função deixaria passar a regra invertida.
        $pula_fechado = "if (in_array((int) \$ticket->fields['status'], \\Ticket::getClosedStatusArray(), false)) {";
        self::assertStringContainsString($pula_fechado, self::metodo('sincronizarChamado', 'Equipe'));
        self::assertStringContainsString("'NOT' => ['status' => \\Ticket::getClosedStatusArray()]", self::metodo('sincronizarTudo', 'Equipe'));
        self::assertStringNotContainsString('getSolvedStatusArray()', (string) file_get_contents(dirname(__DIR__) . '/src/Equipe.php'), 'solucionado também sincroniza');

        // Desinstalação: a mesma regra, antes de a lista de observadores sumir.
        $hook = (string) file_get_contents(dirname(__DIR__) . '/hook.php');
        self::assertStringContainsString(str_replace('\\Ticket', 'Ticket', $pula_fechado), $hook);
    }

    /** Localização obrigatória (Behaviors): o local do consultor vai para o chamado antes da solução, que seria recusada sem ele. */
    public function testFechamentoGravaALocalizacaoAntesDaSolucao(): void
    {
        $corpo = self::metodo('fecharChamado');
        $regra = (int) strpos($corpo, 'Regras::localizacaoParaFechar(');
        $grava = (int) strpos($corpo, "\$ticket->update(['id' => \$tickets_id, 'locations_id' => \$novo_local");
        self::assertGreaterThan(0, $regra, 'a regra escolhe o local');
        self::assertGreaterThan($regra, $grava, 'o local escolhido é gravado');
        self::assertGreaterThan($grava, (int) strpos($corpo, 'new \ITILSolution()'), 'antes da solução');
    }

    /** Reabrir, cancelar e recusar gravam o comentário digitado na tela, antes da ação (gerar o link já grava a tela toda). */
    public function testAcoesGravamOComentarioDaTela(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/front/proposta.form.php');
        $grava  = (int) strpos($codigo, "\$proposta->update(['id' => \$_POST['id'], 'comment' => \$_POST['comment']])");
        self::assertGreaterThan((int) strpos($codigo, "isset(\$_POST['recusar'])"), $grava, 'dentro do ramo das ações');
        self::assertGreaterThan($grava, (int) strpos($codigo, 'match (true)'), 'antes da ação');
    }

    /** Usuário excluído de vez com substituto: os chamados das propostas dele ganham o gestor do substituto. */
    public function testExclusaoDeUsuarioSincronizaOsObservadores(): void
    {
        $hook   = (string) file_get_contents(dirname(__DIR__) . '/hook.php');
        $inicio = (int) strpos($hook, 'function plugin_propostas_soltarRelacoes(');
        $corpo  = substr($hook, $inicio, (int) strpos($hook, "\n}\n", $inicio) - $inicio);
        self::assertStringContainsString('GlpiPlugin\Propostas\Equipe::sincronizarChamados(', $corpo);
    }

    /**
     * Excluir de vez trava a linha e confere de novo: outra pessoa pode ter gerado o link (e aberto o chamado)
     * entre a tela e o DELETE. O formulário e a ação em massa passam por Proposta::delete.
     */
    public function testExcluirDeVezConfereDeNovoComALinhaTravada(): void
    {
        $corpo = self::metodo('delete');
        self::assertStringContainsString('$this->comTrava(', $corpo);
        $trava = (int) strpos($corpo, '$this->comTrava(');
        $regra = (int) strpos($corpo, "Regras::podeExcluir((string) \$this->fields['status'], (int) \$this->fields['versao'])", $trava);
        self::assertGreaterThan($trava, $regra, 'a regra é conferida dentro da trava, com a linha relida');
        self::assertGreaterThan($trava, (int) strpos($corpo, '$this->temAceite()', $trava));
        self::assertGreaterThan($regra, (int) strpos($corpo, 'parent::delete(', $regra));
    }

    /** Taxa de conversão com 1 casa na tela, como no CSV, XLSX e PDF (Eficiencia::linhasExportacao). */
    public function testTaxaDoRelatorioTemAsMesmasCasasNaTelaENaExportacao(): void
    {
        $tela = (string) file_get_contents(dirname(__DIR__) . '/templates/relatorio.html.twig');
        self::assertStringContainsString("(l.taxa * 100)|number_format(1, ',', '.')", $tela);
        self::assertStringContainsString("number_format(\$linha[self::COLUNA_TAXA] * 100, 1, ','", (string) file_get_contents(dirname(__DIR__) . '/src/Eficiencia.php'));
    }

    /**
     * A ação em massa leva a proposta de outro até a gravação (o canEdit do GLPI aceita o direito de criar) e o erro
     * do GLPI usa getLink(): sem isto, quem lê só as próprias via o título (com a razão social) de qualquer proposta.
     */
    public function testLinkDaPropostaQueONaoVeNaoMostraOTitulo(): void
    {
        $corpo = self::metodo('getLink');
        $guarda = (int) strpos($corpo, '!$this->visivelParaUsuario()');
        self::assertGreaterThan(0, $guarda);
        self::assertGreaterThan($guarda, (int) strpos($corpo, '$this->getNumero()', $guarda));
        self::assertGreaterThan((int) strpos($corpo, '$this->getNumero()'), (int) strpos($corpo, 'parent::getLink($options)'), 'o título só depois da guarda');
    }

    private static function metodo(string $nome, string $classe = 'Proposta'): string
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/' . $classe . '.php');
        $inicio = (int) strpos($codigo, 'function ' . $nome . '(');
        self::assertGreaterThan(0, $inicio, $nome);

        return substr($codigo, $inicio, (int) strpos($codigo, "\n    }\n", $inicio) - $inicio);
    }
}
