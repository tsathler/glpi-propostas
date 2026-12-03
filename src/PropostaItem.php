<?php

/**
 * Propostas - itens (linhas) de uma proposta.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDBChild;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Html;
use Session;

class PropostaItem extends CommonDBChild
{
    use ValidaItem;

    public static $itemtype = Proposta::class;
    public static $items_id = 'plugin_propostas_propostas_id';

    public static $rightname = 'plugin_propostas_proposta';

    // Só mudam enquanto a proposta é rascunho (permissões compartilhadas com a outra linha da proposta).
    use LinhaDoRascunho {
        canCreateItem as private podeCriarNoRascunho;
        canPurgeItem as private podeRemoverDoRascunho;
    }

    public $dohistory = true;

    public const TIPO_RECORRENTE = Calculo::TIPO_RECORRENTE;
    public const TIPO_PONTUAL    = Calculo::TIPO_PONTUAL;

    public static function getTypeName($nb = 0): string
    {
        return _n('Item', 'Itens', $nb, 'propostas');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function getItensDaProposta(int $propostas_id): array
    {
        global $DB;

        $itens = [];
        foreach (
            $DB->request([
                'FROM'  => self::getTable(),
                'WHERE' => [self::$items_id => $propostas_id],
                'ORDER' => ['tipo DESC', 'ordem ASC', 'id ASC'],
            ]) as $row
        ) {
            $itens[] = $row;
        }

        return $itens;
    }

    /** Ligado só em Proposta::copiarLinhas: a regra de preço e o preço do modelo não vêm de fora. */
    public static bool $copiando = false;

    public function prepareInputForAdd($input)
    {
        if (!self::$copiando) {
            unset($input['regra_preco'], $input['valor_modelo']);
        }
        $input = $this->validarItem($input, true);

        return $input === false ? false : parent::prepareInputForAdd($input);
    }

    public function prepareInputForUpdate($input)
    {
        $input = $this->validarItem($input, false);
        if ($input === false) {
            return false;
        }

        // A regra e o preço do modelo vêm só da cópia; item com regra também não muda de descrição nem de tipo.
        unset($input['regra_preco'], $input['valor_modelo']);
        if (Calculo::temRegra($this->fields)) {
            unset($input['name'], $input['tipo']);
        }
        if (
            isset($input['valor_unitario'])
            && !Calculo::precoPermitido((string) $this->fields['regra_preco'], $this->fields['valor_modelo'], (float) $input['valor_unitario'])
        ) {
            $erro = $this->fields['regra_preco'] === Calculo::REGRA_TRAVADO
                ? __('O valor deste item é travado pelo modelo.', 'propostas')
                : sprintf(__('O valor deste item não pode ficar abaixo de R$ %s.', 'propostas'), Calculo::numeroParaCampo($this->fields['valor_modelo']));
            Session::addMessageAfterRedirect(htmlescape($erro), false, ERROR);

            return false;
        }

        return parent::prepareInputForUpdate($input);
    }

    /** Proposta com item de regra de preço: a lista fica só com os itens do modelo. */
    public static function listaFechadaDaProposta(int $propostas_id): bool
    {
        return Calculo::listaFechada(self::getItensDaProposta($propostas_id));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function podeRemover(array $row): bool
    {
        return !Calculo::temRegra($row);
    }

    // Incluir pela tela passa por aqui; a cópia do modelo e a duplicação chamam add() direto.
    public function canCreateItem(): bool
    {
        return $this->podeCriarNoRascunho()
            && !self::listaFechadaDaProposta((int) ($this->fields[self::$items_id] ?? $this->input[self::$items_id] ?? 0));
    }

    public function canPurgeItem(): bool
    {
        return $this->podeRemoverDoRascunho() && self::podeRemover($this->fields);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof Proposta && !$item->isNewItem()) {
            $nb = $_SESSION['glpishow_count_on_tabs']
                ? countElementsInTable(self::getTable(), [self::$items_id => $item->getID()])
                : 0;

            return self::createTabEntry(self::getTypeName(Session::getPluralNumber()), $nb, $item::class, 'ti ti-list-details');
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof Proposta) {
            self::showForProposta($item);
        }

        return true;
    }

    public static function showForProposta(Proposta $proposta): void
    {
        $linhas = [];
        $itens = self::getItensDaProposta($proposta->getID());
        foreach ($itens as $row) {
            // Sem preço do modelo gravado, a regra não vale (Calculo::precoPermitido): a linha fica livre.
            $linhas[] = array_merge(self::linhaDaTabela($row), [
                'regra'        => Calculo::temRegra($row) ? Calculo::normalizarRegra($row['regra_preco']) : Calculo::REGRA_LIVRE,
                'piso'         => Calculo::temRegra($row) ? Calculo::numeroParaCampo($row['valor_modelo']) : null,
                'pode_remover' => self::podeRemover($row),
            ]);
        }

        TemplateRenderer::getInstance()->display('@propostas/propostaitem.list.html.twig', [
            'pai'       => $proposta,
            'linhas'    => $linhas,
            'totais'    => $proposta->getTotaisFormatados(),
            'tipos'     => self::getTipos(),
            'canedit'   => $proposta->isEditavel() && $proposta->can($proposta->getID(), UPDATE),
            'travada'   => !$proposta->isEditavel(),
            'lista_fechada' => Calculo::listaFechada($itens),
            'form_url'  => self::getFormURL(),
            'items_id'  => self::$items_id,
        ]);
    }
}
