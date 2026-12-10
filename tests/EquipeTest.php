<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Equipe;
use PHPUnit\Framework\TestCase;

final class EquipeTest extends TestCase
{
    private const EQUIPES = [7, 8];

    public function testSemFiltroDeGrupoUsaTodasAsEquipes(): void
    {
        $this->assertSame(
            ['users_id' => 10, 'groups_id' => [7, 8]],
            Equipe::restringirAsEquipes(self::EQUIPES, ['users_id' => 10])
        );
    }

    public function testFiltroDeGrupoNaoESubstituidoPelasEquipes(): void
    {
        // Regressão: ['groups_id' => equipes] + $where descartava o groups_id pedido,
        // e o gestor da equipe 7 via os membros da equipe 8.
        $this->assertSame(
            ['groups_id' => [7], 'is_manager' => 1],
            Equipe::restringirAsEquipes(self::EQUIPES, ['groups_id' => [7], 'is_manager' => 1])
        );
    }

    public function testGrupoQueNaoEEquipeFicaDeFora(): void
    {
        $this->assertSame(['groups_id' => [8]], Equipe::restringirAsEquipes(self::EQUIPES, ['groups_id' => [8, 99]]));
        $this->assertNull(Equipe::restringirAsEquipes(self::EQUIPES, ['groups_id' => [99]]));
    }

    public function testSemEquipesNaoHaConsulta(): void
    {
        $this->assertNull(Equipe::restringirAsEquipes([], ['users_id' => 10]));
        $this->assertNull(Equipe::restringirAsEquipes(self::EQUIPES, ['groups_id' => []]));
    }

    /** Gestores 1 e 2 devem observar; o plugin pôs 2 e 3; no chamado estão 2, 3 e 9 (o 9 posto à mão). */
    public function testDiferencaDeObservadoresNuncaTiraQuemFoiPostoAMao(): void
    {
        $this->assertSame(
            ['remover' => [3], 'incluir' => [1]],
            Equipe::diferencaObservadores([1, 2], [2, 3], [2, 3, 9])
        );
        // Gestor que já observava à mão não é incluído de novo nem passa a ser "do plugin".
        $this->assertSame(['remover' => [], 'incluir' => []], Equipe::diferencaObservadores([9], [], [9]));
        // Posto pelo plugin e tirado à mão do chamado, mas ainda gestor: volta.
        $this->assertSame(['remover' => [], 'incluir' => [2]], Equipe::diferencaObservadores([2], [2], []));
        // Sem equipes (grupo pai desligado): sai só o que o plugin pôs.
        $this->assertSame(['remover' => [2, 3], 'incluir' => []], Equipe::diferencaObservadores([], [2, 3], [2, 3, 9]));
    }

    public function testSoMudancaDeGrupoPaiMexeNasEquipes(): void
    {
        $pai = 5;
        // Equipe 7 renomeada ou com comentário novo: nada muda nos observadores.
        $this->assertFalse(Equipe::grupoMexeNasEquipes($pai, 7, $pai, $pai, ['name']));
        $this->assertFalse(Equipe::grupoMexeNasEquipes($pai, $pai, 0, 0, ['comment']));
        // Grupo que entra ou sai do grupo pai.
        $this->assertTrue(Equipe::grupoMexeNasEquipes($pai, 7, $pai, 3, ['groups_id']));
        $this->assertTrue(Equipe::grupoMexeNasEquipes($pai, 7, 3, $pai, ['groups_id', 'name']));
        // Inclusão ou exclusão (sem lista de campos alterados) de uma equipe ou do próprio grupo pai.
        $this->assertTrue(Equipe::grupoMexeNasEquipes($pai, 7, $pai, $pai, []));
        $this->assertTrue(Equipe::grupoMexeNasEquipes($pai, $pai, 0, 0, []));
        // Grupo de fora das equipes, ou equipes desligadas.
        $this->assertFalse(Equipe::grupoMexeNasEquipes($pai, 7, 3, 3, ['groups_id']));
        $this->assertFalse(Equipe::grupoMexeNasEquipes(0, 7, 0, 0, []));
    }

    /** Os gestores de um consultor são consultados uma vez por requisição; limparCache() esquece. */
    public function testGestoresDoConsultorFicamNaMemoriaAteLimparCache(): void
    {
        $classe = new \ReflectionClass(Equipe::class);
        $classe->setStaticPropertyValue('cache_gestores', [7 => [3, 4]]);
        try {
            $this->assertSame([3, 4], Equipe::gestoresDoConsultor(7));
        } finally {
            Equipe::limparCache();
        }
        $this->assertSame([], $classe->getStaticPropertyValue('cache_gestores'));
        // O resultado consultado é guardado.
        $this->assertStringContainsString('return self::$cache_gestores[$users_id] = ', (string) file_get_contents(dirname(__DIR__) . '/src/Equipe.php'));
    }

    /** Trocar só o usuário de um vínculo (users_id) muda quem é gestor: os chamados são sincronizados de novo. */
    public function testTrocaDeUsuarioNoVinculoSincronizaObservadores(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Equipe.php');
        $this->assertStringContainsString("array_intersect(['groups_id', 'is_manager', 'users_id'], \$item->updates)", $codigo);
    }

    /** Corpo do método, da assinatura até a chave que o fecha (4 espaços). */
    private static function corpo(string $codigo, string $metodo): string
    {
        $inicio = strpos($codigo, "function $metodo(");
        self::assertNotFalse($inicio, $metodo);

        return substr($codigo, $inicio, (int) strpos($codigo, "\n    }\n", $inicio) - $inicio);
    }

    /**
     * Responsável desativado, na lixeira ou com a validade vencida não é gestor: não vira observador e a equipe
     * aparece como sem Responsável. O consultor desativado continua na equipe (o gestor ainda vê e repassa as propostas dele).
     */
    public function testResponsavelInativoNaoContaComoGestor(): void
    {
        $codigo = (string) file_get_contents(dirname(__DIR__) . '/src/Equipe.php');
        $filtro = self::corpo($codigo, 'gestoresAtivos');
        foreach (["'is_manager' => 1", "'is_active'  => 1", "'is_deleted' => 0", "['end_date' => null]", "['end_date' => ['>', "] as $trecho) {
            $this->assertStringContainsString($trecho, $filtro);
        }
        $this->assertStringContainsString('self::gestoresAtivos([', self::corpo($codigo, 'gestoresDoConsultor'));
        $this->assertStringContainsString('foreach (self::gestoresAtivos() as $v)', self::corpo($codigo, 'avisos'));
        $this->assertStringNotContainsString('is_active', self::corpo($codigo, 'vinculos'));
    }

    /** Desativar, mandar para a lixeira, restaurar ou mudar a validade de um usuário sincroniza os observadores. */
    public function testUsuarioDesativadoSincronizaObservadores(): void
    {
        $setup = (string) file_get_contents(dirname(__DIR__) . '/setup.php');
        $this->assertStringContainsString(
            "foreach ([Hooks::ITEM_UPDATE, Hooks::ITEM_DELETE, Hooks::ITEM_RESTORE] as \$hook) {\n        \$PLUGIN_HOOKS[\$hook]['propostas'][\\User::class] = [Equipe::class, 'aoMudarUsuario'];",
            $setup
        );
        $metodo = self::corpo((string) file_get_contents(dirname(__DIR__) . '/src/Equipe.php'), 'aoMudarUsuario');
        $this->assertStringContainsString("array_intersect(['is_active', 'is_deleted', 'end_date'], \$item->updates) === []", $metodo);
        // Só sincroniza se o usuário é Responsável de alguma equipe.
        $this->assertStringContainsString('self::equipesGeridas((int) $item->getID()) !== []', $metodo);
    }

    /** Responsável sem "Ler da equipe" nem "Ler todas" em nenhum perfil: recebe e-mail e observa o que não vê. */
    public function testResponsavelSemNivelDeEquipeEntraNoAviso(): void
    {
        $linhas = [
            ['users_id' => 1, 'rights' => 1 | 2048],
            ['users_id' => 2, 'rights' => 1],
            ['users_id' => 2, 'rights' => 0],
            ['users_id' => 3, 'rights' => 1024],
        ];
        $this->assertSame([2, 4], Equipe::semVisaoDaEquipe([1, 2, 3, 4], $linhas));
    }
}
