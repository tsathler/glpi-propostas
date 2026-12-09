<?php

/**
 * Casos de borda de autorização: consistência entre as regras de Visibilidade (ver, filtrar a busca,
 * atribuir, listar consultores) e guardas de código nos front/ajax (sem GLPI).
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Calculo;
use GlpiPlugin\Propostas\Regras;
use GlpiPlugin\Propostas\Visibilidade as V;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RobustezVisibilidadeTest extends TestCase
{
    private const USUARIO = 20;
    private const UNIVERSO = [10, 11, 20, 30, 40];

    /** Todas as combinações dos três níveis de leitura mais os bits comuns de edição (UPDATE=2, CREATE=4, PURGE=16). */
    private static function combinacoes(): array
    {
        $saida = [];
        foreach ([0, V::MINHAS] as $a) {
            foreach ([0, V::EQUIPE] as $b) {
                foreach ([0, V::TODAS] as $c) {
                    foreach ([0, 2 | 4 | 16] as $extra) {
                        $saida[] = [$a | $b | $c | $extra];
                    }
                }
            }
        }

        return $saida;
    }

    public static function direitos(): iterable
    {
        foreach (self::combinacoes() as [$d]) {
            yield "direitos $d" => [$d];
        }
    }

    /** O filtro da busca e o "pode ver" do formulário nunca divergem: lista e URL com id mostram o mesmo. */
    #[DataProvider('direitos')]
    public function testFiltroDaBuscaIgualAoPodeVer(int $direitos): void
    {
        if (!V::temLeitura($direitos)) {
            $this->addToAssertionCount(1); // a página já recusa antes (checkRightsOr)
            return;
        }
        foreach ([[], [10, 11]] as $geridos) {
            $filtro = V::consultoresVisiveis($direitos, self::USUARIO, $geridos);
            foreach (self::UNIVERSO as $consultor) {
                $esperado = $filtro === null || in_array($consultor, $filtro, true);
                self::assertSame(
                    $esperado,
                    V::podeVer($direitos, self::USUARIO, $consultor, $geridos),
                    "direitos=$direitos consultor=$consultor geridos=" . json_encode($geridos)
                );
            }
        }
    }

    /** "Pode atribuir" e a lista do campo Consultor são a mesma regra (equipes ligadas). */
    #[DataProvider('direitos')]
    public function testAtribuirIgualAListaDeConsultores(int $direitos): void
    {
        $membros_equipes = [10, 11, 20];
        $geridos         = [10, 11];
        $em_equipe       = static fn (int $id): bool => in_array($id, $membros_equipes, true);

        $lista = V::consultoresPermitidos($direitos, self::USUARIO, true, $em_equipe(self::USUARIO), $membros_equipes, $geridos);
        self::assertIsArray($lista);
        foreach (self::UNIVERSO as $alvo) {
            self::assertSame(
                in_array($alvo, $lista, true),
                V::podeAtribuir($direitos, self::USUARIO, $alvo, true, $em_equipe($alvo), $geridos),
                "direitos=$direitos alvo=$alvo"
            );
        }
    }

    /** Sem nenhum nível de leitura ninguém atribui nada, nem a si mesmo, com as equipes ligadas ou não. */
    public function testSemLeituraNaoAtribuiNada(): void
    {
        foreach ([0, 2, 4, 16, 2 | 4 | 16] as $direitos) {
            foreach ([true, false] as $ativas) {
                foreach (self::UNIVERSO as $alvo) {
                    self::assertFalse(V::podeAtribuir($direitos, self::USUARIO, $alvo, $ativas, true, [10, 11]), "direitos=$direitos");
                }
            }
        }
    }

    /** Alvo inválido (0 ou negativo) nunca vale, mesmo com o nível Todas. */
    public function testAlvoInvalidoNuncaValeAtribuir(): void
    {
        foreach ([0, -1] as $alvo) {
            self::assertFalse(V::podeAtribuir(V::TODAS | V::MINHAS, self::USUARIO, $alvo, false, true, []));
        }
    }

    /** Quem só lê as próprias nunca passa a proposta para outra pessoa, nem com as equipes desligadas. */
    public function testMinhasSoAtribuiASiMesmo(): void
    {
        foreach ([true, false] as $ativas) {
            foreach ([10, 11, 30] as $alvo) {
                self::assertFalse(V::podeAtribuir(V::MINHAS, self::USUARIO, $alvo, $ativas, true, [10, 11]), "ativas=" . (int) $ativas);
            }
            self::assertTrue(V::podeAtribuir(V::MINHAS, self::USUARIO, self::USUARIO, $ativas, true, []));
        }
    }

    /** Consultor 0 (proposta sem dono) e usuário 0 (sem sessão) não se casam por engano. */
    public function testUsuarioZeroNaoVeProposta(): void
    {
        self::assertFalse(V::podeVer(V::MINHAS, 0, 0, []));
        self::assertFalse(V::podeVer(V::MINHAS, 0, 10, []));
    }

    /** O nível da equipe sem Responsável em nenhuma equipe enxerga só as próprias. */
    public function testEquipeSemMembrosVeSoAsProprias(): void
    {
        self::assertSame([self::USUARIO], V::consultoresVisiveis(V::EQUIPE, self::USUARIO, []));
        self::assertFalse(V::podeVer(V::EQUIPE, self::USUARIO, 10, []));
    }

    /** Os bits do plugin não colidem com os bits padrão do GLPI (UPDATE 2, CREATE 4, DELETE 8, PURGE 16...). */
    public function testBitsDoPluginNaoColidemComOsDoGlpi(): void
    {
        $padrao = 1 | 2 | 4 | 8 | 16 | 32 | 64 | 128 | 256 | 512; // READ..UNLOCK
        self::assertSame(1, V::MINHAS, 'MINHAS é o próprio READ');
        self::assertSame(0, (V::EQUIPE | V::TODAS) & $padrao);
        self::assertSame(0, V::EQUIPE & V::TODAS);
    }

    /** Direito de equipe/todas sem o bit de edição não deixa mudar nada: a visibilidade só amplia o alcance. */
    public function testNiveisDeLeituraNaoConcedemEscrita(): void
    {
        foreach ([V::EQUIPE, V::TODAS, V::MINHAS] as $nivel) {
            self::assertSame(0, $nivel & (2 | 4 | 8 | 16), 'bit de escrita escondido no nível');
        }
    }

    /** Equipes do relatório: a URL não consegue ampliar além do nível do perfil. */
    public function testEquipesVisiveisNuncaPassamDoNivel(): void
    {
        self::assertSame([], V::equipesVisiveis(V::MINHAS, true, [7, 8], [7]));
        self::assertSame([7], V::equipesVisiveis(V::EQUIPE, true, [7, 8], [7]));
        self::assertSame([7, 8], V::equipesVisiveis(V::TODAS, true, [7, 8], [7]));
        self::assertSame([], V::equipesVisiveis(V::TODAS | V::EQUIPE, false, [7, 8], [7]));
        self::assertSame([], V::equipesVisiveis(0, true, [7, 8], [7, 8]));
    }

    /**
     * Ação em massa e formulário passam por Calculo::filtrarTravada: depois do aceite só o
     * comentário sobrevive (consultor, chamado, status e valores caem).
     */
    public function testProspostaAceitaIgnoraTudoMenosComentario(): void
    {
        $salvo = ['id' => 5, 'status' => 'aceita', 'users_id_consultor' => 10, 'tickets_id' => 3, 'validade_dias' => 15, 'comment' => 'a'];
        $input = ['id' => 5, 'status' => 'rascunho', 'users_id_consultor' => 11, 'tickets_id' => 4, 'validade_dias' => 99, 'comment' => 'b', 'entities_id' => 2, '_extra' => 'x'];

        [$limpo, $ignorados] = Calculo::filtrarTravada($input, $salvo, Regras::camposLivresTravada('aceita'));

        self::assertSame(['id' => 5, 'comment' => 'b', '_extra' => 'x'], $limpo);
        self::assertContains('users_id_consultor', $ignorados);
        self::assertContains('tickets_id', $ignorados);
        self::assertContains('status', $ignorados);
        self::assertContains('validade_dias', $ignorados);
    }

    /** Proposta enviada: o consultor e o chamado passam; status, entidade e valores não. */
    public function testPropostaEnviadaSoLiberaConsultorEChamado(): void
    {
        $salvo = ['id' => 5, 'status' => 'enviada', 'users_id_consultor' => 10, 'tickets_id' => 3, 'entities_id' => 1];
        $input = ['id' => 5, 'status' => 'aceita', 'users_id_consultor' => 11, 'tickets_id' => 4, 'entities_id' => 2, 'is_recursive' => 1, 'token_hash' => 'x'];

        [$limpo] = Calculo::filtrarTravada($input, $salvo, Regras::camposLivresTravada('enviada'));

        self::assertSame(['id' => 5, 'users_id_consultor' => 11, 'tickets_id' => 4], $limpo);
    }

    /* ------------------------------------------------------------------
     * Guardas de código: cada front/ajax confere direito antes de agir
     * ------------------------------------------------------------------ */

    /** @return array<string, array{string}> */
    public static function arquivosDeEntrada(): array
    {
        $raiz = dirname(__DIR__);
        $saida = [];
        foreach (array_merge(glob($raiz . '/front/*.php') ?: [], glob($raiz . '/ajax/*.php') ?: []) as $caminho) {
            $saida[basename(dirname($caminho)) . '/' . basename($caminho)] = [$caminho];
        }

        return $saida;
    }

    #[DataProvider('arquivosDeEntrada')]
    public function testToDoFrontEAjaxConferemDireito(string $caminho): void
    {
        $codigo = (string) file_get_contents($caminho);
        // A primeira conferência vem antes de qualquer $_POST/$_GET ser lido.
        $pos_check = strpos($codigo, 'Session::check');
        self::assertNotFalse($pos_check, 'sem Session::check*');
        foreach (['$_POST', '$_GET', '$_FILES'] as $entrada) {
            $pos = strpos($codigo, $entrada);
            if ($pos !== false) {
                self::assertLessThan($pos, $pos_check, "$entrada lido antes de conferir o direito");
            }
        }
    }

    #[DataProvider('arquivosDeEntrada')]
    public function testCadaAcaoDeEscritaTemCheckDoItem(string $caminho): void
    {
        $codigo = (string) file_get_contents($caminho);
        $casos = [
            "isset(\$_POST['add'])"    => 'check(-1, CREATE',
            "isset(\$_POST['update'])" => ', UPDATE)',
            "isset(\$_POST['purge'])"  => ', PURGE)',
        ];
        foreach ($casos as $gatilho => $esperado) {
            if (str_contains($codigo, $gatilho) && !str_contains($caminho, 'config.form')) {
                self::assertStringContainsString($esperado, $codigo, "$gatilho sem $esperado");
            }
        }
        // Escrita só por POST: nenhuma ação lê o gatilho de $_GET.
        self::assertDoesNotMatchRegularExpression('/\$_GET\[\'(add|update|purge|gerar_link|reabrir|cancelar|duplicar)\'\]/', $codigo);
    }

    public function testPaginasSensiveisExigemODireitoCerto(): void
    {
        $raiz = dirname(__DIR__);
        self::assertStringContainsString("Session::checkRight('config', UPDATE)", (string) file_get_contents($raiz . '/front/config.form.php'));
        self::assertStringContainsString('Visibilidade::LEITURA', (string) file_get_contents($raiz . '/front/relatorio.php'));
        self::assertStringContainsString('Session::checkLoginUser', (string) file_get_contents($raiz . '/ajax/cnpj.php'));
        self::assertStringContainsString('Session::checkLoginUser', (string) file_get_contents($raiz . '/ajax/modelo.php'));
        // Na criação o GLPI já copiou o POST para fields: sem novo: true, o consultor escolhido não seria conferido.
        self::assertStringContainsString('validarVinculos($input, $entidade, novo: true)', (string) file_get_contents($raiz . '/src/Proposta.php'));
    }

    /** A busca e a API restringem itens e blocos pela visibilidade da proposta (hook addDefaultWhere). */
    public function testHookDeBuscaCobreItensEBlocos(): void
    {
        $hook = (string) file_get_contents(dirname(__DIR__) . '/hook.php');
        self::assertStringContainsString('function plugin_propostas_addDefaultWhere', $hook);
        self::assertStringContainsString('PropostaItem::class', $hook);
        self::assertStringContainsString('PropostaBloco::class', $hook);
        self::assertStringContainsString('subconsultaVisiveis', $hook);
    }

    /** Itens e blocos dos modelos não têm entities_id: o hook restringe pelos modelos das entidades ativas. */
    public function testHookDeBuscaCobreItensEBlocosDosModelos(): void
    {
        $hook = (string) file_get_contents(dirname(__DIR__) . '/hook.php');
        $funcao = substr($hook, (int) strpos($hook, 'function plugin_propostas_addDefaultWhere'));
        self::assertStringContainsString('ModeloItem::class', $funcao);
        self::assertStringContainsString('ModeloBloco::class', $funcao);
        self::assertStringContainsString("getEntitiesRestrictCriteria(\$modelos, '', '', true)", $funcao);
    }

    /** Sem lixeira, o GLPI trata excluir como remover: as duas permissões têm que ser a mesma (proposta com aceite fica). */
    public function testExcluirPropostaSegueAsCondicoesDeRemover(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        self::assertSame(
            1,
            preg_match('/function canDeleteItem\(\): bool\s*\{\s*return \$this->canPurgeItem\(\);\s*\}/', $codigo),
            'Proposta::canDeleteItem() deve devolver canPurgeItem()'
        );
    }

    /** Campos que o formulário nunca pode gravar (status, token, versão) saem do input na criação e na edição. */
    public function testCamposInternosSaemNaCriacaoENaEdicao(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        self::assertSame(2, substr_count($codigo, 'foreach (self::CAMPOS_INTERNOS as $campo)'));
        foreach (['status', 'versao', 'token_hash', 'token_cifrado', 'token_expira'] as $campo) {
            self::assertMatchesRegularExpression("/CAMPOS_INTERNOS = \\[[^\\]]*'$campo'/s", $codigo);
        }
    }

    /**
     * A ação em massa "Modificar" do GLPI só confere canEdit(), que aceita o direito de criar: o update
     * de fora das ações do plugin também exige poder editar esta proposta (nível de leitura incluído).
     */
    public function testUpdateDeForaExigePoderEditarAProposta(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        self::assertSame(
            1,
            preg_match('/function prepareInputForUpdate\(\$input\)\s*\{(?:\s*\/\/[^\n]*)*\s*if \(\$this->acao_interna\) \{\s*return \$input;\s*\}(?:\s*\/\/[^\n]*)*\s*if \(!static::canUpdate\(\) \|\| !\$this->canUpdateItem\(\)\) \{/', $codigo),
            'prepareInputForUpdate deve recusar, logo depois das ações internas, quem não pode editar a proposta'
        );
    }

    /** As listas suspensas do GLPI (operador "é" da busca, API) usam getSystemSQLCriteria, não o hook da busca. */
    public function testListaSuspensaDePropostasSegueOFiltroDeLeitura(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        self::assertSame(
            1,
            preg_match('/public static function getSystemSQLCriteria\(\?string \$tablename = null\): array\s*\{\s*if \(Session::getLoginUserID\(\) === false\) \{\s*return \[\];\s*\}\s*return self::criteriosVisibilidade\(\$tablename\);/', $codigo),
            'Proposta::getSystemSQLCriteria deve devolver criteriosVisibilidade($tablename) (e nada sem usuário logado)'
        );
        self::assertStringContainsString("(\$tabela ?? self::getTable()) . '.users_id_consultor'", $codigo);
    }

    /** O id nunca vem do input na criação: travaria o auto incremento ou reusaria o número de uma excluída. */
    public function testCriacaoIgnoraIdEnviado(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Proposta.php');
        self::assertSame(
            1,
            preg_match('/function prepareInputForAdd\(\$input\)\s*\{(?:\s*\/\/[^\n]*)*\s*unset\(\$input\[\'id\'\], \$this->fields\[\'id\'\]\);/', $codigo),
            'prepareInputForAdd deve começar tirando o id do input e dos campos'
        );
    }
}
