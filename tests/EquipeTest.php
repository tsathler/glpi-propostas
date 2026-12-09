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
}
