<?php

/**
 * Propostas - formulário: motivos da recusa.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

use GlpiPlugin\Propostas\MotivoRecusa;

Session::checkRight(MotivoRecusa::$rightname, READ);

$obj = new MotivoRecusa();

if (isset($_POST['add'])) {
    $obj->check(-1, CREATE, $_POST);
    if ($obj->add($_POST) !== false) {
        Html::redirect($obj->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['update'])) {
    $obj->check($_POST['id'], UPDATE);
    $obj->update($_POST);
    Html::back();
} elseif (isset($_POST['purge'])) {
    $obj->check($_POST['id'], PURGE);
    if ($obj->delete($_POST, true)) {
        $obj->redirectToList();
    }
    Html::back();
} else {
    Html::header(MotivoRecusa::getTypeName(Session::getPluralNumber()), '', 'config', 'commondropdown', MotivoRecusa::class);
    $obj->display(['id' => (int) ($_GET['id'] ?? 0)]);
    Html::footer();
}
