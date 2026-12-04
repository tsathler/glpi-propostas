<?php

/**
 * Propostas - quem modificou um registro por último, lido do log do GLPI.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDBTM;

final class Historico
{
    /**
     * O GLPI grava o usuário no log como "Nome (id)"; devolve só o nome.
     */
    public static function nomeDoLog(string $user_name): string
    {
        // Ações automáticas (cron_*) não têm autor humano.
        if (str_starts_with($user_name, 'cron_')) {
            return '';
        }

        return preg_replace('/ \(\d+\)$/', '', $user_name);
    }

    /**
     * Texto de uma alteração de item no histórico do pai. O GLPI só mostra o valor novo ("Item (minimo)"),
     * então o texto leva o nome do item, o campo e o antes e depois. Cabe nos 255 caracteres do log.
     */
    public static function mudancaDeItem(string $nome, string $campo, string $antes, string $depois): string
    {
        $texto = sprintf('%s: %s → %s', $campo, $antes, $depois);

        return mb_substr($nome !== '' ? $nome . ' — ' . $texto : $texto, 0, 255);
    }

    /**
     * Entrada mais recente do log do item, ou null se não houver.
     *
     * @return array{usuario: string, data: string}|null
     */
    public static function ultimaModificacao(CommonDBTM $item): ?array
    {
        global $DB;

        // O histórico é protegido pelo direito 'logs': sem ele, nem a data nem o autor da última alteração aparecem.
        if ($item->isNewItem() || !\Session::haveRight('logs', READ)) {
            return null;
        }

        $linhas = $DB->request([
            'FROM'   => 'glpi_logs',
            'WHERE'  => ['itemtype' => $item->getType(), 'items_id' => $item->getID()],
            'ORDER'  => 'id DESC',
            'LIMIT'  => 1,
        ]);

        foreach ($linhas as $linha) {
            return [
                'usuario' => self::nomeDoLog((string) $linha['user_name']),
                'data'    => (string) $linha['date_mod'],
            ];
        }

        return null;
    }
}
