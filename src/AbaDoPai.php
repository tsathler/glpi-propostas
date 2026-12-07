<?php

/**
 * Propostas - aba dos itens e dos blocos na proposta ou no modelo (o pai em static::$itemtype).
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDBTM;
use CommonGLPI;
use Session;

trait AbaDoPai
{
    /** "Itens (3)" ou "Blocos (2)"; o ícone vem da constante ICONE_ABA da classe. */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !is_a($item, static::$itemtype) || $item->isNewItem()) {
            return '';
        }
        $nb = $_SESSION['glpishow_count_on_tabs']
            ? countElementsInTable(self::getTable(), [self::$items_id => $item->getID()])
            : 0;

        return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $nb, $item::class, self::ICONE_ABA);
    }
}
