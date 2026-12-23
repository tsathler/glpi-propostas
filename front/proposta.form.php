<?php

/**
 * Propostas - formulário da proposta.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

use GlpiPlugin\Propostas\Proposta;
use GlpiPlugin\Propostas\Regras;

Session::checkRightsOr(Proposta::$rightname, \GlpiPlugin\Propostas\Visibilidade::LEITURA);

$proposta = new Proposta();

if (isset($_POST['add'])) {
    $proposta->check(-1, CREATE, $_POST);
    // Sempre abre a proposta criada: o próximo passo é incluir os itens.
    if ($proposta->add($_POST) !== false) {
        Html::redirect($proposta->getLinkURL());
    }
    Html::back();
} elseif (isset($_POST['duplicar'])) {
    $proposta->check($_POST['id'], READ);
    Session::checkRight(Proposta::$rightname, CREATE);
    // O botão fica no formulário: a cópia leva o que está na tela; a original não muda.
    $id = $proposta->duplicar($_POST);
    if ($id !== false) {
        Html::redirect(Proposta::getFormURLWithID($id));
    }
    Html::back();
} elseif (isset($_POST['gerar_link']) || isset($_POST['reabrir']) || isset($_POST['cancelar']) || isset($_POST['recusar'])) {
    $proposta->check($_POST['id'], UPDATE);
    // Gerar o link com o que está na tela (razão social, CNPJ...), não com o último salvo.
    if (isset($_POST['gerar_link']) && $proposta->update($_POST) === false) {
        Html::back();
    }
    // Nas outras ações, só o comentário (anotação interna, livre em qualquer status): o resto da tela não é gravado.
    if (!isset($_POST['gerar_link']) && is_string($_POST['comment'] ?? null)) {
        $proposta->update(['id' => $_POST['id'], 'comment' => $_POST['comment']]);
    }
    match (true) {
        isset($_POST['gerar_link']) => $proposta->gerarLink(),
        isset($_POST['reabrir'])    => $proposta->reabrir(),
        isset($_POST['cancelar'])   => $proposta->cancelar(),
        isset($_POST['recusar'])    => $proposta->registrarRecusa(
            // Lista no lugar do número viraria 1, o id de um motivo.
            is_scalar($_POST['plugin_propostas_motivorecusas_id'] ?? null) ? (int) $_POST['plugin_propostas_motivorecusas_id'] : 0,
            is_string($_POST['recusa_detalhe'] ?? null) ? $_POST['recusa_detalhe'] : ''
        ),
    };
    Html::back();
} elseif (isset($_POST['update'])) {
    $proposta->check($_POST['id'], UPDATE);
    $proposta->update($_POST);
    Html::back();
} elseif (isset($_POST['purge'])) {
    // Direitos antes de dizer se há aceite (quem lê a proposta já vê o aceite na aba Respostas);
    // o check(PURGE) completo vem depois, porque canPurgeItem já recusa a que tem aceite.
    $proposta->check($_POST['id'], READ);
    Session::checkRight(Proposta::$rightname, PURGE);
    if ($proposta->temAceite()) {
        Session::addMessageAfterRedirect(htmlescape(__('Proposta aceita não pode ser excluída: ela é a prova do aceite.', 'propostas')), false, ERROR);
        Html::back();
    }
    if (!Regras::podeExcluir((string) $proposta->fields['status'], (int) $proposta->fields['versao'])) {
        Session::addMessageAfterRedirect(htmlescape($proposta->fields['status'] === Proposta::STATUS_RASCUNHO
            ? __('Proposta já enviada: cancele antes de excluir (cancelar encerra o chamado).', 'propostas')
            : __('A proposta está com o cliente. Cancele antes de excluir.', 'propostas')), false, ERROR);
        Html::back();
    }
    $proposta->check($_POST['id'], PURGE);
    $proposta->delete($_POST, true);
    $proposta->redirectToList();
} else {
    Html::header(Proposta::getTypeName(Session::getPluralNumber()), '', 'tools', Proposta::class);
    $proposta->display(['id' => (int) ($_GET['id'] ?? 0)]);
    Html::footer();
}
