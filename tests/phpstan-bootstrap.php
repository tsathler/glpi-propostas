<?php

/**
 * Constantes do GLPI para a análise estática (phpstan.neon.dist). Algumas são definidas em tempo de
 * execução, pela configuração do servidor; aqui ganham um valor qualquer só para a análise.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

$glpi = getenv('GLPI_DIR') ?: '';
require_once $glpi . '/vendor/autoload.php';
require_once $glpi . '/src/autoload/constants.php';

defined('GLPI_PLUGIN_DOC_DIR') || define('GLPI_PLUGIN_DOC_DIR', sys_get_temp_dir());
