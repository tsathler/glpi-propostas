<?php

/**
 * Propostas - modelos de proposta (Ferramentas > Modelos de proposta).
 *
 * O modelo é escolhido na criação da proposta e tem o conteúdo copiado para ela: validade, aviso
 * prévio, condições comerciais, itens e blocos de texto. Depois disso a proposta é independente.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDBTM;
use Glpi\Application\View\TemplateRenderer;
use Log;
use Session;

class Modelo extends CommonDBTM
{
    public static $rightname = 'plugin_propostas_modelo';

    public $dohistory = true;

    public static function getTypeName($nb = 0): string
    {
        return _n('Modelo de proposta', 'Modelos de proposta', $nb, 'propostas');
    }

    public static function getIcon(): string
    {
        return 'ti ti-template';
    }

    public function defineTabs($options = []): array
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs);
        $this->addStandardTab(ModeloItem::class, $tabs, $options);
        $this->addStandardTab(ModeloBloco::class, $tabs, $options);
        $this->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function post_getEmpty(): void
    {
        $this->fields['is_active']         = 1;
        $this->fields['is_recursive']      = 1;
        $this->fields['validade_dias']     = Ajustes::numero('validade_padrao_dias');
        $this->fields['aviso_previo_dias'] = 60;
        $this->fields['ordem']             = 0;
        $this->fields['exibicao']          = Calculo::EXIBICAO_TOTAL;
    }

    public function prepareInputForAdd($input)
    {
        return $this->normalizarInput($input, true);
    }

    public function prepareInputForUpdate($input)
    {
        return $this->normalizarInput($input, false);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function normalizarInput(array $input, bool $is_add): array|false
    {
        $input = Regras::normalizarOrdem($input);
        // O nome do modelo entra no nome automático da proposta.
        if (($is_add || array_key_exists('name', $input)) && trim(is_string($input['name'] ?? null) ? $input['name'] : '') === '') {
            Session::addMessageAfterRedirect(htmlescape(__('Informe o nome do modelo.', 'propostas')), false, ERROR);
            return false;
        }
        if (!Proposta::conferirValidade($input)) {
            return false;
        }
        // Aviso prévio: campo antigo, fora da tela e da página do cliente; fica o padrão do banco (60).
        unset($input['aviso_previo_dias']);
        foreach (['chamado_itilcategories_id', 'chamado_groups_id'] as $campo) {
            if (array_key_exists($campo, $input)) {
                $input[$campo] = max(0, (int) $input[$campo]);
            }
        }
        // Os mesmos filtros da tela: categoria do tipo de chamado da configuração e grupo que recebe atribuição.
        $categoria = new \ITILCategory();
        $tipo = (int) Ajustes::opcaoDe(\Config::getConfigurationValues(Ajustes::CONTEXTO), 'chamado_tipo');
        if (($input['chamado_itilcategories_id'] ?? 0) > 0
            && (!$categoria->getFromDB($input['chamado_itilcategories_id']) || !Ajustes::categoriaServe($categoria->fields, $tipo))) {
            Session::addMessageAfterRedirect(htmlescape(__('A categoria do chamado não serve para o tipo de chamado da configuração do plugin (requisição ou incidente).', 'propostas')), false, ERROR);
            return false;
        }
        $grupo = new \Group();
        if (($input['chamado_groups_id'] ?? 0) > 0 && (!$grupo->getFromDB($input['chamado_groups_id']) || empty($grupo->fields['is_assign']))) {
            Session::addMessageAfterRedirect(htmlescape(__('Escolha um grupo técnico que possa receber chamados atribuídos.', 'propostas')), false, ERROR);
            return false;
        }
        if (array_key_exists('exibicao', $input)) {
            $input['exibicao'] = Calculo::exibicaoValida($input['exibicao']);
        }

        return $input;
    }

    /**
     * @return array<string, string>
     */
    public static function getOpcoesExibicao(): array
    {
        return [
            Calculo::EXIBICAO_TOTAL   => __('Quantidade, subtotal e totais', 'propostas'),
            Calculo::EXIBICAO_UNIDADE => __('Preço por unidade (de/por), sem totais', 'propostas'),
        ];
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        TemplateRenderer::getInstance()->display('@propostas/modelo.form.html.twig', [
            'item'      => $this,
            'params'    => $options,
            'exibicoes' => self::getOpcoesExibicao(),
            'ultima'    => Historico::ultimaModificacao($this),
            'chamado_tipo' => Ajustes::opcaoDe(\Config::getConfigurationValues(Ajustes::CONTEXTO), 'chamado_tipo'),
        ]);

        return true;
    }

    /**
     * Modelos ativos com validade menor que os dias do lembrete "vencendo": as propostas deles não recebem esse lembrete.
     *
     * @return list<string> "nome (N dias)"
     */
    public static function semLembreteVencendo(int $dias_vencendo): array
    {
        global $DB;

        $nomes = [];
        foreach ($DB->request(['SELECT' => ['name', 'validade_dias'], 'FROM' => self::getTable(), 'WHERE' => ['is_active' => 1], 'ORDER' => 'name']) as $row) {
            if (!Calculo::lembreteVencendoSai((int) $row['validade_dias'], $dias_vencendo)) {
                $nomes[] = sprintf(__('%1$s (%2$d dias)', 'propostas'), (string) $row['name'], (int) $row['validade_dias']);
            }
        }

        return $nomes;
    }

    public function cleanDBonPurge(): void
    {
        $this->deleteChildrenAndRelationsFromDb([ModeloItem::class, ModeloBloco::class]);
    }

    /** Quantas propostas foram criadas a partir deste modelo. */
    public function propostasQueUsam(): int
    {
        return $this->isNewItem() ? 0 : countElementsInTable(Proposta::getTable(), ['plugin_propostas_modelos_id' => $this->getID()]);
    }

    /** Modelo usado por propostas não pode ser excluído: desative em vez disso. */
    public function canPurgeItem(): bool
    {
        return parent::canPurgeItem() && $this->propostasQueUsam() === 0;
    }

    public function pre_deleteItem(): bool
    {
        if ($this->propostasQueUsam() > 0) {
            Session::addMessageAfterRedirect(htmlescape(__('Este modelo foi usado por propostas e não pode ser excluído. Desmarque "Ativo" para ele não aparecer mais.', 'propostas')), false, ERROR);
            return false;
        }

        return true;
    }

    /**
     * Copia validade, aviso prévio (campo antigo, fora da tela) e condições do modelo para o input de uma proposta nova. Categoria e
     * grupo do chamado ficam no modelo: o chamado é aberto no primeiro envio e lê o modelo nessa hora.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function aplicarNoInput(array $input): array
    {
        $input['validade_dias']     = $this->fields['validade_dias'];
        $input['aviso_previo_dias'] = $this->fields['aviso_previo_dias'];
        $input['condicoes']         = $this->fields['condicoes'];
        $input['exibicao']          = Calculo::exibicaoValida($this->fields['exibicao'] ?? null);

        return $input;
    }

    /**
     * Copia itens e blocos do modelo para a proposta.
     *
     * @param array<int|string, mixed> $valores valor digitado na criação, por id do item do modelo
     * @param array<int|string, mixed> $descontos desconto (%) digitado na criação, por id do item do modelo
     * @param array<int|string, mixed> $quantidades quantidade digitada na criação, por id do item do modelo
     */
    public function copiarParaProposta(int $propostas_id, array $valores = [], array $descontos = [], array $quantidades = []): void
    {
        $itens = Calculo::itensDaCopia(ModeloItem::itensDe($this->getID()), $valores, $descontos, $quantidades);
        if (array_filter(array_column($itens, '_ajustado')) !== []) {
            Session::addMessageAfterRedirect(htmlescape(
                __('Algum valor ficou abaixo do mínimo do modelo e foi ajustado para o mínimo.', 'propostas')
            ), false, WARNING);
        }
        Proposta::copiarLinhas(
            $propostas_id,
            $itens,
            // Bloco desativado na biblioteca não vai mais para propostas novas.
            array_filter(ModeloBloco::getBlocosDoModelo($this->getID()), static fn (array $b): bool => !empty($b['is_active']))
        );
    }

    public function rawSearchOptions(): array
    {
        return [
            ['id' => 'common', 'name' => __('Characteristics')],
            ['id' => 1, 'table' => self::getTable(), 'field' => 'name', 'name' => __('Name'), 'datatype' => 'itemlink', 'massiveaction' => false],
            ['id' => 2, 'table' => self::getTable(), 'field' => 'id', 'name' => __('ID'), 'datatype' => 'number', 'massiveaction' => false],
            ['id' => 3, 'table' => self::getTable(), 'field' => 'is_active', 'name' => __('Active'), 'datatype' => 'bool'],
            ['id' => 4, 'table' => self::getTable(), 'field' => 'ordem', 'name' => __('Ordem', 'propostas'), 'datatype' => 'integer'],
            ['id' => 5, 'table' => self::getTable(), 'field' => 'validade_dias', 'name' => __('Validade (dias)', 'propostas'), 'datatype' => 'integer', 'min' => Calculo::VALIDADE_MINIMA, 'max' => Calculo::VALIDADE_MAXIMA],
            ['id' => 16, 'table' => self::getTable(), 'field' => 'comment', 'name' => __('Comments'), 'datatype' => 'text'],
            ['id' => 19, 'table' => self::getTable(), 'field' => 'date_mod', 'name' => __('Last update'), 'datatype' => 'datetime', 'massiveaction' => false],
            ['id' => 121, 'table' => self::getTable(), 'field' => 'date_creation', 'name' => __('Creation date'), 'datatype' => 'datetime', 'massiveaction' => false],
            ['id' => 80, 'table' => 'glpi_entities', 'field' => 'completename', 'name' => \Entity::getTypeName(1), 'datatype' => 'dropdown'],
            ['id' => 86, 'table' => self::getTable(), 'field' => 'is_recursive', 'name' => __('Child entities'), 'datatype' => 'bool'],
            ['id' => 30, 'table' => self::getTable(), 'field' => 'aviso_previo_dias', 'name' => __('Aviso prévio (dias)', 'propostas'), 'datatype' => 'integer', 'nosearch' => true, 'nodisplay' => true, 'massiveaction' => false],
            ['id' => 33, 'table' => 'glpi_itilcategories', 'field' => 'completename', 'linkfield' => 'chamado_itilcategories_id', 'name' => __('Categoria do chamado', 'propostas'), 'datatype' => 'dropdown', 'massiveaction' => false],
            ['id' => 34, 'table' => 'glpi_groups', 'field' => 'completename', 'linkfield' => 'chamado_groups_id', 'name' => __('Grupo técnico do chamado', 'propostas'), 'datatype' => 'dropdown', 'massiveaction' => false],
            ['id' => 31, 'table' => self::getTable(), 'field' => 'condicoes', 'name' => __('Condições comerciais', 'propostas'), 'datatype' => 'text', 'nosearch' => true, 'nodisplay' => true, 'massiveaction' => false],
            ['id' => 32, 'table' => self::getTable(), 'field' => 'exibicao', 'name' => __('Valores na página do cliente', 'propostas'), 'datatype' => 'string', 'nosearch' => true, 'nodisplay' => true, 'massiveaction' => false],
        ];
    }
}
