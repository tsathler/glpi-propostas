<?php

/**
 * Propostas - validação comum aos itens de proposta e aos itens de modelo.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDBTM;
use Html;
use Session;

trait ValidaItem
{
    /**
     * @return array<string, string>
     */
    public static function getTipos(): array
    {
        return [
            Calculo::TIPO_RECORRENTE => __('Recorrente (mensal)', 'propostas'),
            Calculo::TIPO_PONTUAL    => __('Pontual (pagamento único)', 'propostas'),
        ];
    }

    /**
     * Itens da proposta ou do modelo $pai_id, na ordem exibida (recorrentes antes, depois a ordem).
     *
     * @return list<array<string, mixed>>
     */
    public static function itensDe(int $pai_id): array
    {
        global $DB;

        return iterator_to_array($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => [self::$items_id => $pai_id],
            'ORDER' => ['tipo DESC', 'ordem ASC', 'id ASC'],
        ]), false);
    }

    /**
     * O histórico do pai ($item) mostra a descrição do item, não "Item (id)".
     */
    public function getHistoryNameForItem(CommonDBTM $item, $case)
    {
        $nome = trim((string) ($this->fields['name'] ?? ''));

        return $nome !== '' ? $nome : parent::getHistoryNameForItem($item, $case);
    }

    /**
     * Alteração de um campo, no histórico do pai: "Mensalidade — Preço: livre → minimo" em vez de "Item (minimo)".
     *
     * @param string $field
     * @return array{0: string, 1: string, 2: string}
     */
    public function getHistoryChangeWhenUpdateField($field)
    {
        $rotulos = [
            'name'           => __('Descrição', 'propostas'),
            'tipo'           => __('Tipo', 'propostas'),
            'quantidade'     => __('Qtd.', 'propostas'),
            'valor_unitario' => __('Valor unitário', 'propostas'),
            'desconto_pct'   => __('Desconto %', 'propostas'),
            'regra_preco'    => __('Preço', 'propostas'),
            'ordem'          => __('Ordem', 'propostas'),
        ];
        $antes = (string) ($this->oldvalues[$field] ?? '');

        return ['0', $antes, Historico::mudancaDeItem(
            trim((string) ($this->fields['name'] ?? '')),
            $rotulos[$field] ?? $field,
            $antes,
            (string) ($this->fields[$field] ?? '')
        )];
    }

    /**
     * Linha da aba Itens: valores formatados para ler e, em 'campos', os mesmos números para os
     * campos da edição na linha.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function linhaDaTabela(array $row): array
    {
        return [
            'id'             => $row['id'],
            'tipo'           => self::getTipos()[$row['tipo']] ?? $row['tipo'],
            'name'           => $row['name'],
            'quantidade'     => Html::formatNumber($row['quantidade'], false, 2),
            // Preço com as casas que tiver (até 4), para não mostrar R$ 0,01 num preço de R$ 0,0125.
            'valor_unitario' => Html::formatNumber($row['valor_unitario'], false, Calculo::casasDecimais($row['valor_unitario'])),
            'desconto_pct'   => Html::formatNumber($row['desconto_pct'], false, 2),
            'subtotal'       => Html::formatNumber(Calculo::subtotal($row['quantidade'], $row['valor_unitario'], $row['desconto_pct']), false, 2),
            'regra'          => Calculo::normalizarRegra($row['regra_preco'] ?? null),
            'campos'         => [
                'quantidade'     => Calculo::numeroParaCampo($row['quantidade']),
                'valor_unitario' => Calculo::numeroParaCampo($row['valor_unitario']),
                'desconto_pct'   => Calculo::numeroParaCampo($row['desconto_pct']),
            ],
        ];
    }

    /**
     * Normaliza números ("1.234,56" ou "1234.56") e confere descrição, tipo, quantidade, preço e desconto.
     * Erros vão para a mensagem da tela.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function validarItem(array $input, bool $is_add): array|false
    {
        $input = Regras::normalizarOrdem($input);
        foreach (['quantidade', 'valor_unitario', 'desconto_pct'] as $campo) {
            if (isset($input[$campo]) && is_string($input[$campo])) {
                $input[$campo] = Calculo::normalizarNumero($input[$campo]);
            }
        }
        // Desconto apagado na tela = sem desconto (quantidade e valor são obrigatórios no formulário; o desconto não).
        if (($input['desconto_pct'] ?? null) === '') {
            $input['desconto_pct'] = '0';
        }
        // Com as casas da coluna: o histórico e as regras de preço veem o número gravado.
        $input = Calculo::casasDoBanco($input);

        $erros = [];
        if (($is_add || array_key_exists('name', $input)) && trim(is_string($input['name'] ?? null) ? $input['name'] : '') === '') {
            $erros[] = __('Informe a descrição do item.', 'propostas');
        }
        if (isset($input['tipo']) && (!is_string($input['tipo']) || !array_key_exists($input['tipo'], self::getTipos()))) {
            $erros[] = __('Tipo de item inválido.', 'propostas');
        }
        if (isset($input['regra_preco']) && (!is_string($input['regra_preco']) || !array_key_exists($input['regra_preco'], Calculo::getRegras()))) {
            $erros[] = __('Regra de preço inválida.', 'propostas');
        }
        $mensagens = [
            'quantidade'     => __('A quantidade deve ser maior que zero e menor que 1 milhão.', 'propostas'),
            'valor_unitario' => __('Valor unitário inválido.', 'propostas'),
            'desconto_pct'   => __('O desconto deve ficar entre 0 e 100%.', 'propostas'),
        ];
        foreach (Calculo::errosDoItem($input) as $campo) {
            $erros[] = $mensagens[$campo];
        }

        foreach ($erros as $erro) {
            Session::addMessageAfterRedirect(htmlescape($erro), false, ERROR);
        }

        return $erros === [] ? $input : false;
    }
}
