<?php

/**
 * Casos de borda de instalação, notificações e ações automáticas.
 * Parte pura (lembretesDevidos) e análise estática do hook.php / src/ por regex, sem GLPI.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use PHPUnit\Framework\TestCase;

final class RobustezCronTest extends TestCase
{
    private const RAIZ = __DIR__ . '/..';

    private static function ler(string $caminho): string
    {
        $texto = file_get_contents(self::RAIZ . '/' . $caminho);
        self::assertIsString($texto, $caminho);

        return $texto;
    }

    /** @return list<string> */
    private static function lembretes(string $agora, ?string $gerado, ?string $expira, bool $visto = false, bool $nv = false, bool $vc = false): array
    {
        return Calculo::lembretesDevidos(!$visto, true, $gerado, $expira, $nv, $vc, new \DateTimeImmutable($agora));
    }

    /* ---------------- lembretesDevidos: limites exatos ---------------- */

    public function testExpiraNoMesmoInstanteNaoLembra(): void
    {
        // Link que vence neste segundo já não vale: nada a lembrar (quem expira é a outra ação).
        self::assertSame([], self::lembretes('2026-11-20 09:00:00', '2026-11-01 08:00:00', '2026-11-20 09:00:00'));
        self::assertSame(['vencendo'], self::lembretes('2026-11-20 08:59:59', '2026-11-18 08:00:00', '2026-11-20 09:00:00', true));
    }

    public function testJanelaDoVencendoComecaExatamenteDoisDiasAntes(): void
    {
        $expira = '2026-11-21 23:59:59';
        self::assertSame([], self::lembretes('2026-11-19 23:59:58', '2026-11-01 08:00:00', $expira, true));
        self::assertSame(['vencendo'], self::lembretes('2026-11-19 23:59:59', '2026-11-01 08:00:00', $expira, true));
    }

    public function testLinkGeradoDentroDaJanelaNaoGeraVencendo(): void
    {
        // Validade de 1 ou 2 dias: o link já nasce dentro da janela, o aviso "vencendo" não faz sentido.
        self::assertSame([], self::lembretes('2026-11-21 10:00:00', '2026-11-20 09:00:00', '2026-11-21 23:59:59', true));
        // Gerado exatamente no início da janela também fica de fora (estritamente antes).
        self::assertSame([], self::lembretes('2026-11-21 10:00:00', '2026-11-19 23:59:59', '2026-11-21 23:59:59', true));
        self::assertSame(['vencendo'], self::lembretes('2026-11-21 10:00:00', '2026-11-19 23:59:58', '2026-11-21 23:59:59', true));
    }

    public function testNaoVistaSoComStatusEnviada(): void
    {
        // Visualizada / Com dúvida (aguardando_visto = false) nunca recebe "não vista".
        self::assertSame([], self::lembretes('2026-11-20 09:00:00', '2026-11-10 08:00:00', '2026-11-30 23:59:59', true));
    }

    public function testSemDataDeGeracaoSoPodeVencendo(): void
    {
        // Proposta anterior à 1.10.0 (link_gerado_em nulo): sem base para "não vista".
        self::assertSame([], self::lembretes('2026-11-20 09:00:00', null, '2026-11-30 23:59:59'));
        self::assertSame(['vencendo'], self::lembretes('2026-11-29 09:00:00', null, '2026-11-30 23:59:59'));
    }

    public function testSemExpiracaoNaoLembra(): void
    {
        self::assertSame([], self::lembretes('2026-11-20 09:00:00', '2026-11-01 08:00:00', null));
    }

    public function testFlagsDeJaAvisadoSaoIndependentes(): void
    {
        $r = static fn (bool $nv, bool $vc): array => self::lembretes('2026-11-20 09:00:00', '2026-11-10 08:00:00', '2026-11-21 23:59:59', false, $nv, $vc);
        self::assertSame(['nao_vista', 'vencendo'], $r(false, false));
        self::assertSame(['vencendo'], $r(true, false));
        self::assertSame(['nao_vista'], $r(false, true));
        self::assertSame([], $r(true, true));
    }

    /**
     * Simula a ação diária por toda a vida de um link: cada lembrete sai uma única vez,
     * no máximo dois no total, e nunca depois do vencimento.
     */
    public function testCronDiarioEnviaCadaLembreteUmaSoVez(): void
    {
        foreach ([1, 2, 3, 4, 5, 7, 15, 30, 365] as $validade) {
            $gerado = new \DateTimeImmutable('2026-03-01 14:30:00');
            $expira = $gerado->setTime(0, 0)->modify("+$validade days")->setTime(23, 59, 59);
            $nv = false;
            $vc = false;
            $enviados = [];
            // Roda de hora em hora do dia seguinte ao envio até o vencimento (mais rigoroso que 1x/dia).
            for ($t = $gerado; $t <= $expira->modify('+1 day'); $t = $t->modify('+1 hour')) {
                foreach (Calculo::lembretesDevidos(true, true, $gerado->format('Y-m-d H:i:s'), $expira->format('Y-m-d H:i:s'), $nv, $vc, $t) as $e) {
                    $enviados[] = $e;
                    $nv = $nv || $e === 'nao_vista';
                    $vc = $vc || $e === 'vencendo';
                    self::assertLessThan($expira, $t, "lembrete depois do vencimento (validade $validade)");
                }
            }
            self::assertSame($enviados, array_values(array_unique($enviados)), "repetido (validade $validade)");
            self::assertLessThanOrEqual(2, count($enviados));
            // Validade de 3 dias ou mais: o aviso "não vista" cabe antes do fim.
            if ($validade >= 3) {
                self::assertContains('nao_vista', $enviados, "validade $validade");
            }
        }
    }

    public function testValidadeLongaTemOsDoisAvisosEmDiasDiferentes(): void
    {
        $gerado = '2026-03-01 14:30:00';
        $expira = '2026-03-16 23:59:59';
        self::assertSame(['nao_vista'], self::lembretes('2026-03-03 14:30:00', $gerado, $expira));
        self::assertSame([], self::lembretes('2026-03-10 00:00:00', $gerado, $expira, false, true));
        self::assertSame(['vencendo'], self::lembretes('2026-03-14 23:59:59', $gerado, $expira, false, true));
    }

    /* ---------------- hook.php: análise estática ---------------- */

    /**
     * Colunas por tabela que o install deixa, somando CREATE TABLE e addField().
     *
     * @return array<string, list<string>>
     */
    private static function colunasDoInstall(): array
    {
        $colunas = [];
        $tabelas = [];
        $criando = null;
        foreach (preg_split('/\R/', self::ler('hook.php')) ?: [] as $linha) {
            if (preg_match('/^\s*\$table\s*=\s*\'(glpi_\w+)\';/', $linha, $m)) {
                $tabelas = [$m[1]];
                $colunas[$m[1]] ??= [];
            } elseif (preg_match('/foreach \(\[([^\]]+)\] as \$table\)/', $linha, $m)) {
                preg_match_all('/glpi_\w+/', $m[1], $t);
                $tabelas = $t[0];
            } elseif (preg_match('/\$table\s*=\s*GlpiPlugin\\\\Propostas\\\\Equipe::TABELA_OBSERVADORES/', $linha)) {
                $tabelas = ['glpi_plugin_propostas_observadores'];
                $colunas[$tabelas[0]] ??= [];
            }
            if (str_contains($linha, 'CREATE TABLE')) {
                $criando = $tabelas[0] ?? null;
                continue;
            }
            if ($criando !== null) {
                if (str_contains($linha, 'ENGINE=')) {
                    $criando = null;
                } elseif (preg_match('/^\s+`(\w+)`\s+[A-Za-z]/', $linha, $m)) {
                    $colunas[$criando][] = $m[1];
                }
                continue;
            }
            if (preg_match('/->addField\(\$table,\s*\'(\w+)\'/', $linha, $m)) {
                foreach ($tabelas as $t) {
                    $colunas[$t][] = $m[1];
                }
            }
        }

        return $colunas;
    }

    public function testInstallDefineAsTabelasEsperadas(): void
    {
        $colunas = self::colunasDoInstall();
        foreach (['propostas', 'propostaitems', 'respostas', 'acessos', 'tentativas', 'modelos', 'modeloitems', 'blocos', 'modelos_blocos', 'propostablocos', 'observadores'] as $t) {
            self::assertArrayHasKey("glpi_plugin_propostas_$t", $colunas);
            self::assertContains('id', $colunas["glpi_plugin_propostas_$t"], $t);
        }
        // Colunas que vieram em migrações (não estão no CREATE TABLE) precisam aparecer.
        self::assertContains('users_id_logado', $colunas['glpi_plugin_propostas_respostas']);
        self::assertContains('lembrete_vencendo', $colunas['glpi_plugin_propostas_propostas']);
        self::assertContains('depois_dos_valores', $colunas['glpi_plugin_propostas_propostablocos']);
    }

    public function testTodaTabelaDoInstallERemovidaNoUninstall(): void
    {
        $hook = self::ler('hook.php');
        $criadas = array_keys(self::colunasDoInstall());
        [, $uninstall] = explode('function plugin_propostas_uninstall', $hook, 2);
        foreach ($criadas as $tabela) {
            self::assertStringContainsString("'$tabela'", $uninstall, "uninstall não apaga $tabela");
        }
    }

    public function testUninstallSoApagaTabelasDoPlugin(): void
    {
        [, $uninstall] = explode('function plugin_propostas_uninstall', self::ler('hook.php'), 2);
        preg_match_all("/'(glpi_[a-z_]+)'/", explode('$tabelas = [', $uninstall, 2)[1] ?? '', $m);
        $lista = array_slice($m[1], 0, 11);
        self::assertNotEmpty($lista);
        foreach ($lista as $t) {
            self::assertStringStartsWith('glpi_plugin_propostas_', $t);
        }
    }

    public function testTabelasCitadasNoCodigoExistemNoInstall(): void
    {
        $existentes = array_keys(self::colunasDoInstall());
        foreach (array_merge(glob(self::RAIZ . '/src/*.php') ?: [], glob(self::RAIZ . '/src/Controller/*.php') ?: [], glob(self::RAIZ . '/front/*.php') ?: [], glob(self::RAIZ . '/ajax/*.php') ?: []) as $arq) {
            preg_match_all('/glpi_plugin_propostas_\w+/', (string) file_get_contents($arq), $m);
            foreach ($m[0] as $t) {
                self::assertContains($t, $existentes, basename($arq) . " usa $t, que o install não cria");
            }
        }
    }

    /**
     * Colunas lidas por $this->fields['x'] em cada classe precisam existir na tabela dela.
     * (Cobre só o que é regex-visível; consultas montadas em outro lugar ficam de fora.)
     */
    public function testColunasLidasPelasClassesExistemNoInstall(): void
    {
        $colunas = self::colunasDoInstall();
        $classes = [
            'Proposta' => 'propostas', 'PropostaItem' => 'propostaitems', 'PropostaBloco' => 'propostablocos',
            'Modelo' => 'modelos', 'ModeloItem' => 'modeloitems', 'Bloco' => 'blocos',
            'ModeloBloco' => 'modelos_blocos', 'Resposta' => 'respostas',
        ];
        $comuns = ['id', 'entities_id', 'is_recursive', 'is_deleted', 'is_active', 'name', 'comment', 'date_creation', 'date_mod'];
        foreach ($classes as $classe => $tabela) {
            $tem = array_merge($colunas["glpi_plugin_propostas_$tabela"], ['id']);
            preg_match_all('/\$this->fields\[\'(\w+)\'\]/', self::ler("src/$classe.php"), $m);
            foreach (array_unique($m[1]) as $campo) {
                // Em Proposta/Modelo/Bloco o GLPI preenche campos comuns; só confere o que o install deveria ter.
                self::assertTrue(
                    in_array($campo, $tem, true) || ($classe !== 'Resposta' && in_array($campo, $comuns, true) && in_array($campo, $tem, true)),
                    "$classe lê \$this->fields['$campo'], mas glpi_plugin_propostas_$tabela não tem essa coluna no install"
                );
            }
        }
    }

    /**
     * A trava "atualize para a 1.18.0" olha se existe a tabela das propostas sem a dos motivos. Uma instalação nova
     * que parasse entre as duas nunca mais poderia ser refeita: a dos motivos tem de ser criada antes.
     */
    public function testTabelaDosMotivosNasceAntesDaDasPropostas(): void
    {
        $hook = self::ler('hook.php');
        $motivos = strpos($hook, "\$table = 'glpi_plugin_propostas_motivorecusas';");
        $propostas = strpos($hook, "\$table = 'glpi_plugin_propostas_propostas';");
        self::assertNotFalse($motivos);
        self::assertNotFalse($propostas);
        self::assertLessThan($propostas, $motivos);
    }

    public function testRespostaRegistrarSoGravaColunasQueOInstallCria(): void
    {
        $tem = self::colunasDoInstall()['glpi_plugin_propostas_respostas'];
        $codigo = self::ler('src/Proposta.php');
        preg_match_all('/Resposta::registrar\((?:\$linha \+ )?\[(.*?)\]\);/s', $codigo, $blocos);
        self::assertCount(2, $blocos[1]);
        // O aceite junta as colunas que entram no código ($linha) às demais.
        self::assertSame(1, preg_match('/\$linha = \[(.*?)\];/s', $codigo, $linha));
        $blocos[1][] = $linha[1];
        foreach ($blocos[1] as $bloco) {
            preg_match_all('/^\s*\'(\w+)\'\s*=>/m', $bloco, $m);
            foreach ($m[1] as $campo) {
                self::assertContains($campo, $tem, "Resposta::registrar grava $campo, que o install não cria");
            }
        }
    }

    public function testCamposDasOpcoesDeBuscaExistemNoInstall(): void
    {
        $colunas = self::colunasDoInstall();
        foreach (['Proposta' => 'propostas', 'Modelo' => 'modelos', 'Bloco' => 'blocos'] as $classe => $tabela) {
            preg_match_all('/\'table\'\s*=>\s*self::getTable\(\),\s*\'field\'\s*=>\s*\'(\w+)\'/', self::ler("src/$classe.php"), $m);
            self::assertNotEmpty($m[1], $classe);
            foreach ($m[1] as $campo) {
                self::assertContains($campo, array_merge($colunas["glpi_plugin_propostas_$tabela"], ['id']), "$classe: opção de busca usa $campo");
            }
        }
    }

    public function testUninstallApagaTodaAConfiguracaoDoPlugin(): void
    {
        [, $uninstall] = explode('function plugin_propostas_uninstall', self::ler('hook.php'), 2);
        // Todas as chaves do contexto, inclusive as dos números e textos ajustáveis (texto_*).
        self::assertStringContainsString(
            "Config::deleteConfigurationValues('plugin:propostas', array_keys(Config::getConfigurationValues('plugin:propostas')));",
            $uninstall
        );
    }

    public function testCronsRegistradosTemMetodoEInfo(): void
    {
        preg_match_all("/CronTask::register\('GlpiPlugin\\\\\\\\Propostas\\\\\\\\(\w+)', '(\w+)'/", self::ler('hook.php'), $m, PREG_SET_ORDER);
        self::assertCount(3, $m);
        foreach ($m as [, $classe, $nome]) {
            $fonte = self::ler("src/$classe.php");
            self::assertStringContainsString('function cron' . ucfirst($nome) . '(', $fonte, "$classe::cron" . ucfirst($nome));
            self::assertStringContainsString("'$nome'", $fonte, "cronInfo de $nome");
        }
    }

    public function testEventosTemNotificacaoNaInstalacao(): void
    {
        $fonte = self::ler('src/NotificationTargetProposta.php');
        preg_match('/getEvents\(\)\s*\{\s*return \[(.*?)\];/s', $fonte, $ev);
        preg_match_all("/'(\w+)'\s*=>/", $ev[1], $eventos);
        preg_match('/private const NOMES = \[(.*?)\];/s', $fonte, $no);
        preg_match_all("/'(\w+)'\s*=>/", $no[1], $nomes);
        self::assertSame([], array_diff($eventos[1], $nomes[1]), 'evento sem notificação criada');
        self::assertSame([], array_diff($nomes[1], $eventos[1]));
        // Todo evento que o código dispara existe.
        preg_match_all("/notificar\('(\w+)'/", self::ler('src/Proposta.php'), $disp);
        self::assertSame([], array_diff($disp[1], $eventos[1]));
    }

    public function testTagsDoModeloTemValorNoAddDataForTemplate(): void
    {
        $fonte = self::ler('src/NotificationTargetProposta.php');
        preg_match_all('/##(?:IF|ENDIF)?((?:lang\.)?proposta\.\w+)##/', $fonte, $usadas);
        preg_match_all("/this->data\['##((?:lang\.)?proposta\.\w+)##'\]/", $fonte, $definidas);
        $definidas = array_unique($definidas[1]);
        foreach (array_unique($usadas[1]) as $tag) {
            self::assertContains($tag, $definidas, "tag ##$tag## usada no modelo, sem valor");
        }
    }

    public function testCamposDeTextoDoClienteSaemSemMenorEMaiorNoEmail(): void
    {
        $fonte = self::ler('src/NotificationTargetProposta.php');
        foreach (['cliente', 'mensagem'] as $tag) {
            self::assertMatchesRegularExpression("/##proposta\.$tag##'\]\s*=\s*self::textoPuro\(/", $fonte);
        }
    }

    /**
     * Entidade ou usuário removido: toda tabela do plugin com entities_id e os usuários da proposta são declarados
     * ao GLPI, que move ou zera esses campos na remoção. As propostas ficam com '_' (o GLPI não mexe): Proposta::update
     * recusa mudar proposta enviada ou aceita, então o gancho de remoção grava direto.
     */
    public function testRelacoesComEntidadesEUsuariosCobremAsTabelasDoPlugin(): void
    {
        require_once self::RAIZ . '/hook.php';
        $relacoes = plugin_propostas_getDatabaseRelations();
        self::assertSame(['glpi_entities', 'glpi_users'], array_keys($relacoes));

        $com_entidade = array_keys(array_filter(self::colunasDoInstall(), static fn (array $c): bool => in_array('entities_id', $c, true)));
        self::assertEqualsCanonicalizing(
            $com_entidade,
            array_map(static fn (string $t): string => ltrim($t, '_'), array_keys($relacoes['glpi_entities']))
        );
        self::assertSame('entities_id', $relacoes['glpi_entities']['_glpi_plugin_propostas_propostas']);
        self::assertSame(['_glpi_plugin_propostas_propostas' => ['users_id_consultor', 'users_id_recusa']], $relacoes['glpi_users']);

        // O gancho de remoção usa a mesma declaração e o substituto escolhido na tela.
        $setup = self::ler('setup.php');
        foreach (['Entity', 'User'] as $classe) {
            self::assertStringContainsString("\$PLUGIN_HOOKS[Hooks::ITEM_PURGE]['propostas'][\\$classe::class] = 'plugin_propostas_soltarRelacoes';", $setup);
        }
        $hook = self::ler('hook.php');
        self::assertStringContainsString("plugin_propostas_getDatabaseRelations()[\$item::getTable()]['_glpi_plugin_propostas_propostas']", $hook);
        self::assertStringContainsString("(int) (\$item->input['_replace_by'] ?? 0)", $hook);
    }

    public function testArquivosDoPluginUsamSoLf(): void
    {
        foreach (['hook.php', 'setup.php', 'src/NotificationTargetProposta.php', 'tests/RobustezCronTest.php'] as $arq) {
            self::assertStringNotContainsString("\r", self::ler($arq), $arq);
        }
    }
}
