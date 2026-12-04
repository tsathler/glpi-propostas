<?php

/**
 * Propostas - lista de motivos da recusa (Configurar > Listas suspensas).
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

use GlpiPlugin\Propostas\MotivoRecusa;

Session::checkRight(MotivoRecusa::$rightname, READ);

Html::header(MotivoRecusa::getTypeName(Session::getPluralNumber()), '', 'config', 'commondropdown', MotivoRecusa::class);
Search::show(MotivoRecusa::class);
Html::footer();
