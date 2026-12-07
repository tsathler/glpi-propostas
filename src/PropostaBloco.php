<?php

/**
 * Propostas - blocos de texto da proposta (cópia feita na criação; editável enquanto rascunho).
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDBChild;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Session;

class PropostaBloco extends CommonDBChild
{
    use AbaDoPai;
    public static $itemtype = Proposta::class;
    public static $items_id = 'plugin_propostas_propostas_id';
    private const ICONE_ABA = 'ti ti-text-caption';

    public static $rightname = 'plugin_propostas_proposta';

    // Só mudam enquanto a proposta é rascunho (permissões compartilhadas com a outra linha da proposta).
    use LinhaDoRascunho;

    public $dohistory = true;

    public static function getTypeName($nb = 0): string
    {
        return _n('Bloco de texto', 'Blocos de texto', $nb, 'propostas');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function getBlocosDaProposta(int $propostas_id): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => [self::$items_id => $propostas_id],
            'ORDER' => ['ordem ASC', 'id ASC'],
        ]), false);
    }

    public function prepareInputForAdd($input)
    {
        $input = Regras::normalizarOrdem($input);
        // "Da biblioteca": copia título e texto do bloco escolhido.
        $blocos_id = (int) ($input['_plugin_propostas_blocos_id'] ?? 0);
        if ($blocos_id > 0) {
            $bloco    = new Bloco();
            $proposta = new Proposta();
            if (
                !$bloco->getFromDB($blocos_id)
                || !$bloco->fields['is_active']
                || !$proposta->getFromDB((int) ($input[self::$items_id] ?? 0))
                || !Proposta::visivelNaEntidade($bloco, (int) $proposta->fields['entities_id'])
            ) {
                Session::addMessageAfterRedirect(htmlescape(__('Bloco de texto inválido ou inativo.', 'propostas')), false, ERROR);
                return false;
            }
            $input['name']     = $bloco->fields['name'];
            $input['conteudo'] = $bloco->fields['conteudo'];
            $input['depois_dos_valores'] = (int) ($bloco->fields['depois_dos_valores'] ?? 0);
        }
        if (!Bloco::temTitulo($input, true)) {
            return false;
        }

        return parent::prepareInputForAdd($input);
    }

    public function prepareInputForUpdate($input)
    {
        $input = Regras::normalizarOrdem($input);
        if (!Bloco::temTitulo($input, false)) {
            return false;
        }

        return parent::prepareInputForUpdate($input);
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        $proposta = new Proposta();
        $proposta->getFromDB((int) $this->fields[self::$items_id]);
        TemplateRenderer::getInstance()->display('@propostas/propostabloco.form.html.twig', [
            'item'      => $this,
            'params'    => $options + ['canedit' => $this->can($ID, UPDATE)],
            'proposta'  => $proposta,
        ]);

        return true;
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Proposta) {
            return false;
        }

        TemplateRenderer::getInstance()->display('@propostas/propostabloco.list.html.twig', [
            'proposta' => $item,
            'linhas'   => self::getBlocosDaProposta($item->getID()),
            'canedit'  => $item->isEditavel() && $item->can($item->getID(), UPDATE),
            'travada'  => !$item->isEditavel(),
            'form_url' => self::getFormURL(),
            'items_id' => self::$items_id,
        ]);

        return true;
    }
}
