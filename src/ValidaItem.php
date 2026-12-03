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
            'quantidade'     => Html::formatNumber($row['quantidade']),
            // Preço com as casas que tiver (até 4), para não mostrar R$ 0,01 num preço de R$ 0,0125.
            'valor_unitario' => Html::formatNumber($row['valor_unitario'], false, Calculo::casasDecimais($row['valor_unitario'])),
            'desconto_pct'   => Html::formatNumber($row['desconto_pct']),
            'subtotal'       => Html::formatNumber(Calculo::subtotal($row['quantidade'], $row['valor_unitario'], $row['desconto_pct'])),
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
        foreach (['quantidade', 'valor_unitario', 'desconto_pct'] as $campo) {
            if (isset($input[$campo]) && is_string($input[$campo])) {
                $input[$campo] = Calculo::normalizarNumero($input[$campo]);
            }
        }

        $erros = [];
        if ($is_add && trim((string) ($input['name'] ?? '')) === '') {
            $erros[] = __('Informe a descrição do item.', 'propostas');
        }
        if (isset($input['tipo']) && !array_key_exists($input['tipo'], self::getTipos())) {
            $erros[] = __('Tipo de item inválido.', 'propostas');
        }
        if (isset($input['regra_preco']) && !array_key_exists($input['regra_preco'], Calculo::getRegras())) {
            $erros[] = __('Regra de preço inválida.', 'propostas');
        }
        if (isset($input['quantidade']) && (!Calculo::decimalSimples($input['quantidade']) || round((float) $input['quantidade'], 2) <= 0)) {
            $erros[] = __('A quantidade deve ser maior que zero.', 'propostas');
        }
        if (isset($input['valor_unitario']) && (!Calculo::decimalSimples($input['valor_unitario']) || $input['valor_unitario'] < 0 || (float) $input['valor_unitario'] >= Calculo::VALOR_MAXIMO)) {
            $erros[] = __('O valor unitário não pode ser negativo.', 'propostas');
        }
        if (
            isset($input['desconto_pct'])
            && (!Calculo::decimalSimples($input['desconto_pct']) || $input['desconto_pct'] < 0 || $input['desconto_pct'] > 100)
        ) {
            $erros[] = __('O desconto deve ficar entre 0 e 100%.', 'propostas');
        }

        foreach ($erros as $erro) {
            Session::addMessageAfterRedirect(htmlescape($erro), false, ERROR);
        }

        return $erros === [] ? $input : false;
    }
}
