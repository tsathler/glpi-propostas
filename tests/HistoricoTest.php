<?php

/**
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas\Tests;

use GlpiPlugin\Propostas\Historico;
use PHPUnit\Framework\TestCase;

/** Nome de quem modificou, como o GLPI grava no log. */
final class HistoricoTest extends TestCase
{
    public function testNomeDoLog(): void
    {
        self::assertSame('Fulano de Tal', Historico::nomeDoLog('Fulano de Tal (12)'));
        self::assertSame('Ana (TI)', Historico::nomeDoLog('Ana (TI) (7)'));
        self::assertSame('Sem id', Historico::nomeDoLog('Sem id'));
        self::assertSame('', Historico::nomeDoLog(''));
        self::assertSame('', Historico::nomeDoLog('cron_expirar'));
    }
}
