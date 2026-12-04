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
        ];
    }

    public function rawSearchOptions(): array
    {
        $tab = parent::rawSearchOptions();
        $tab[] = ['id' => 8, 'table' => self::getTable(), 'field' => 'is_active', 'name' => __('Active'), 'datatype' => 'bool'];

        return $tab;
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
     * @return array<int, string>
     */
    public static function ativos(): array
    {
        return self::nomes(['is_active' => 1]);
    }

    /**
     * Nome de cada motivo (ativo ou não), na ordem de cadastro: o relatório mostra também os desativados.
     *
     * @param array<string, mixed> $where
     * @return array<int, string>
     */
    public static function nomes(array $where = []): array
    {
        global $DB;

        $nomes = [];
        foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => self::getTable(), 'WHERE' => $where, 'ORDER' => 'id']) as $row) {
            $nomes[(int) $row['id']] = (string) $row['name'];
        }

        return $nomes;
    }

    /** O motivo existe e está ativo (o formulário só oferece ativos; o POST pode mandar qualquer id). */
    public static function valido(int $id): bool
    {
        return $id > 0 && countElementsInTable(self::getTable(), ['id' => $id, 'is_active' => 1]) === 1;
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
