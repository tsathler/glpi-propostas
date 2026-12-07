<?php

/**
 * Propostas - motivos da recusa (Configurar > Listas suspensas > Motivos da recusa).
 *
 * Lista editável: quem gerencia modelos inclui, renomeia e desativa motivos. Motivo já usado
 * numa proposta não é excluído (o relatório perderia o nome): desative-o.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDropdown;
use Session;

class MotivoRecusa extends CommonDropdown
{
    public static $rightname = 'plugin_propostas_modelo';

    public $dohistory = true;

    public static function getTypeName($nb = 0): string
    {
        return _n('Motivo da recusa', 'Motivos da recusa', $nb, 'propostas');
    }

    public static function getIcon(): string
    {
        return 'ti ti-thumb-down';
    }

    public function getAdditionalFields(): array
    {
        return [
            ['name' => 'is_active', 'label' => __('Active'), 'type' => 'bool'],
            ['name' => 'exige_detalhe', 'label' => __('Exige detalhe na recusa', 'propostas'), 'type' => 'bool'],
        ];
    }

    public function rawSearchOptions(): array
    {
        $tab = parent::rawSearchOptions();
        $tab[] = ['id' => 8, 'table' => self::getTable(), 'field' => 'is_active', 'name' => __('Active'), 'datatype' => 'bool'];
        $tab[] = ['id' => 9, 'table' => self::getTable(), 'field' => 'exige_detalhe', 'name' => __('Exige detalhe na recusa', 'propostas'), 'datatype' => 'bool'];

        return $tab;
    }

    /** O getEmpty do GLPI deixa todo campo vazio (ignora o DEFAULT 1): sem isso, o motivo novo nasce inativo. */
    public function post_getEmpty(): void
    {
        $this->fields['is_active'] = 1;
    }

    public function prepareInputForAdd($input)
    {
        return $this->temNome($input, true) ? parent::prepareInputForAdd($input) : false;
    }

    public function prepareInputForUpdate($input)
    {
        return $this->temNome($input, false) ? parent::prepareInputForUpdate($input) : false;
    }

    public function pre_deleteItem(): bool
    {
        if (countElementsInTable(Proposta::getTable(), [self::getForeignKeyField() => $this->getID()]) > 0) {
            Session::addMessageAfterRedirect(htmlescape(__('Este motivo já foi usado em propostas. Desative-o em vez de excluir.', 'propostas')), false, ERROR);
            return false;
        }

        return true;
    }

    /**
     * Motivos para o formulário de recusa: só os ativos, na ordem de cadastro.
     *
     * @return array<int, array{nome: string, exige_detalhe: bool}>
     */
    public static function ativos(): array
    {
        global $DB;

        $ativos = [];
        foreach ($DB->request(['SELECT' => ['id', 'name', 'exige_detalhe'], 'FROM' => self::getTable(), 'WHERE' => ['is_active' => 1], 'ORDER' => 'id']) as $row) {
            $ativos[(int) $row['id']] = ['nome' => (string) $row['name'], 'exige_detalhe' => (bool) $row['exige_detalhe']];
        }

        return $ativos;
    }

    /**
     * Nome de cada motivo (ativo ou não), na ordem de cadastro: o relatório mostra também os desativados.
     *
     * @return array<int, string>
     */
    public static function nomes(): array
    {
        global $DB;

        $nomes = [];
        foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => self::getTable(), 'ORDER' => 'id']) as $row) {
            $nomes[(int) $row['id']] = (string) $row['name'];
        }

        return $nomes;
    }

    /**
     * O motivo, se existe e está ativo (o formulário só oferece ativos; o POST pode mandar qualquer id).
     *
     * @return array{nome: string, exige_detalhe: bool}|null
     */
    public static function ativo(int $id): ?array
    {
        return $id > 0 ? (self::ativos()[$id] ?? null) : null;
    }

    /** @param array<string, mixed> $input */
    private function temNome(array $input, bool $is_add): bool
    {
        if (!$is_add && !array_key_exists('name', $input)) {
            return true;
        }
        if (trim((string) ($input['name'] ?? '')) === '') {
            Session::addMessageAfterRedirect(htmlescape(__('Informe o nome do motivo.', 'propostas')), false, ERROR);
            return false;
        }

        return true;
    }
}
