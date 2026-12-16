<?php

/**
 * Propostas - configuração: endereço externo do link público, busca de CNPJ e chamado automático.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Propostas\Ajustes;
use GlpiPlugin\Propostas\Equipe;
use GlpiPlugin\Propostas\Marca;
use GlpiPlugin\Propostas\Modelo;
use GlpiPlugin\Propostas\Proposta;

Session::checkRight('config', UPDATE);

const PROPOSTAS_CNPJ_URL_PADRAO = 'https://brasilapi.com.br/api/cnpj/v1/{cnpj}';

if (isset($_POST['sincronizar'])) {
    Equipe::sincronizarTudo();
    Session::addMessageAfterRedirect(htmlescape(__('Observadores dos chamados não fechados sincronizados.', 'propostas')));
    Html::back();
}

if (isset($_POST['update'])) {
    $config_antes = Config::getConfigurationValues('plugin:propostas', ['equipes_groups_id']);
    $url     = rtrim(trim((string) ($_POST['url_publica'] ?? '')), '/');
    // Sem aspas, sinais de menor/maior nem espaços: o endereço vai para os links e os e-mails.
    $url_ok  = $url === '' || preg_match('#^https?://[^/\s]+(/[^\s]*)?$#i', $url) === 1
        && preg_match('#["\'<>\s?\#]#', $url) !== 1
        && filter_var($url, FILTER_VALIDATE_URL) !== false;
    $cnpj    = trim((string) ($_POST['cnpj_consulta_url'] ?? '')) ?: PROPOSTAS_CNPJ_URL_PADRAO;
    $cnpj_ok = preg_match('#^https://[^/\s]+/\S*\{cnpj\}\S*$#i', $cnpj) === 1;
    // Cores da página do cliente: em branco volta ao padrão; inválida não é gravada.
    $cor_principal = trim((string) ($_POST['marca_cor_principal'] ?? ''));
    $cor_destaque  = trim((string) ($_POST['marca_cor_destaque'] ?? ''));
    $cores_ok = ($cor_principal === '' || Marca::corValida($cor_principal) !== null)
        && ($cor_destaque === '' || Marca::corValida($cor_destaque) !== null);

    $privacidade = Marca::textoRodape($_POST['aviso_privacidade'] ?? '', Marca::PRIVACIDADE_MAXIMO);

    // Números ajustáveis: inválido não grava nada.
    $numeros = [];
    $numero_invalido = null;
    foreach (Ajustes::NUMEROS as $chave => [, $minimo, $maximo]) {
        $valor = trim((string) ($_POST[$chave] ?? ''));
        if (!Ajustes::numeroValido($chave, $valor)) {
            $numero_invalido ??= sprintf(__('%1$s: informe um número de %2$d a %3$d.', 'propostas'), Ajustes::rotuloDoNumero($chave), $minimo, $maximo);
        }
        $numeros[$chave] = (string) (int) $valor;
    }
    // Opções do chamado: valor fora da lista volta ao padrão.
    $opcoes = [];
    foreach (array_keys(Ajustes::OPCOES) as $chave) {
        $opcoes[$chave] = Ajustes::opcaoDe($_POST, $chave);
    }
    // Categoria e grupo com os filtros do modelo: categoria que não serve para o tipo sairia do chamado sem aviso.
    $categoria    = new ITILCategory();
    $categoria_id = max(0, (int) ($_POST['chamado_itilcategories_id'] ?? 0));
    $categoria_ok = $categoria_id === 0
        || ($categoria->getFromDB($categoria_id) && Ajustes::categoriaServe($categoria->fields, (int) $opcoes['chamado_tipo']));
    $grupo    = new Group();
    $grupo_id = max(0, (int) ($_POST['chamado_groups_id'] ?? 0));
    $grupo_ok = $grupo_id === 0 || ($grupo->getFromDB($grupo_id) && !empty($grupo->fields['is_assign']));
    // Textos: igual ao padrão não grava; o do aceite não pode perder o código.
    $textos = [];
    $texto_invalido = null;
    foreach (array_keys(Ajustes::PADROES) as $chave) {
        $textos['texto_' . $chave] = Ajustes::normalizarTexto($chave, $_POST['texto_' . $chave] ?? '');
        foreach (Ajustes::marcadoresFaltando($chave, $textos['texto_' . $chave]) as $marcador) {
            $texto_invalido ??= sprintf(__('O texto "%1$s" precisa ter o marcador %2$s.', 'propostas'), Ajustes::rotuloDoTexto($chave), $marcador);
        }
    }

    $novos = [
        'url_publica'         => $url,
        'cnpj_consulta_ativa' => !empty($_POST['cnpj_consulta_ativa']) ? '1' : '0',
        'cnpj_consulta_url'   => $cnpj,
        'chamado_itilcategories_id' => (string) $categoria_id,
        'chamado_groups_id'         => (string) $grupo_id,
        'equipes_groups_id'         => (string) max(0, (int) ($_POST['equipes_groups_id'] ?? 0)),
        'propostas_entities_id'     => !empty($_POST['entidade_padrao_ativa'])
            ? (string) max(0, (int) ($_POST['propostas_entities_id'] ?? 0))
            : '-1',
        'marca_cor_principal'       => (string) Marca::corValida($cor_principal),
        'marca_cor_destaque'        => (string) Marca::corValida($cor_destaque),
        'marca_rodape'              => Marca::textoRodape($_POST['marca_rodape'] ?? ''),
        'aviso_privacidade'         => $privacidade === Marca::privacidadePadrao() ? '' : $privacidade,
        'campo_nome_ativo'          => !empty($_POST['campo_nome_ativo']) ? '1' : '0',
        'campo_condicoes_ativo'     => !empty($_POST['campo_condicoes_ativo']) ? '1' : '0',
        'chamado_solutiontypes_id'  => (string) max(0, (int) ($_POST['chamado_solutiontypes_id'] ?? 0)),
    ] + $numeros + $opcoes + $textos;

    $erro = match (true) {
        $numero_invalido !== null => $numero_invalido,
        $texto_invalido !== null  => $texto_invalido,
        !$cores_ok => __('Informe as cores no formato #rrggbb (ex.: #1e3a8a) ou deixe em branco.', 'propostas'),
        !$url_ok   => __('Informe um endereço completo, como https://propostas.exemplo.com.br', 'propostas'),
        !$cnpj_ok  => __('A URL da busca de CNPJ precisa começar com https:// e ter {cnpj} no lugar do número.', 'propostas'),
        !$categoria_ok => __('A categoria do chamado não serve para o tipo de chamado escolhido (requisição ou incidente): escolha outra (a lista já mostra as do tipo escolhido) ou deixe em branco.', 'propostas'),
        !$grupo_ok     => __('Escolha um grupo técnico que possa receber chamados atribuídos.', 'propostas'),
        default    => null,
    };
    if ($erro !== null) {
        Session::addMessageAfterRedirect(htmlescape($erro . ' ' . __('Os outros campos ficaram como você digitou; as imagens têm de ser escolhidas de novo.', 'propostas')), false, ERROR);
        // A tela volta com o que foi digitado (inclusive o valor errado), não com o que está gravado.
        $_SESSION['plugin_propostas_config_digitado'] = [
            'url_publica'         => $url,
            'cnpj_consulta_url'   => $cnpj,
            'marca_cor_principal' => $cor_principal,
            'marca_cor_destaque'  => $cor_destaque,
        ] + array_map(static fn (string $c): string => trim((string) ($_POST[$c] ?? '')), array_combine(array_keys(Ajustes::NUMEROS), array_keys(Ajustes::NUMEROS))) + $novos;
    } else {
        Config::setConfigurationValues('plugin:propostas', $novos);
        // Elementos decorativos: primeiro remove os marcados, depois guarda os enviados nas vagas livres.
        foreach ((array) ($_POST['remover_decoracao'] ?? []) as $vaga) {
            Marca::removerDecoracao((int) $vaga);
        }
        foreach (Marca::arquivosEnviados($_FILES['decoracao'] ?? []) as $arquivo) {
            $erro = Marca::salvarDecoracao($arquivo);
            if ($erro !== null) {
                Session::addMessageAfterRedirect(htmlescape($erro), false, ERROR);
            }
        }
        if (!empty($_POST['remover_logo'])) {
            Marca::removerLogo();
        } elseif ((int) ($_FILES['logo_publico']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $erro = Marca::salvarLogo($_FILES['logo_publico']);
            if ($erro !== null) {
                Session::addMessageAfterRedirect(htmlescape($erro), false, ERROR);
            }
        }
        // Grupo pai trocado: as equipes mudam, e com elas os gestores observadores.
        if ((int) ($_POST['equipes_groups_id'] ?? 0) !== (int) ($config_antes['equipes_groups_id'] ?? 0)) {
            Equipe::sincronizarTudo();
        }
        Session::addMessageAfterRedirect(htmlescape(__('Configuração salva.', 'propostas')));
    }
    Html::back();
}

Html::header(__('Propostas', 'propostas'), '', 'config', 'plugin');

$digitado = isset($_SESSION['plugin_propostas_config_digitado']);
$config = ($_SESSION['plugin_propostas_config_digitado'] ?? []) + Config::getConfigurationValues('plugin:propostas');
unset($_SESSION['plugin_propostas_config_digitado']);
$entidade_padrao = (int) ($config['propostas_entities_id'] ?? -1);
TemplateRenderer::getInstance()->display('@propostas/config.html.twig', [
    'url_publica'         => (string) ($config['url_publica'] ?? ''),
    'url_efetiva'         => Proposta::getUrlBasePublica(),
    'cnpj_consulta_ativa' => !empty($config['cnpj_consulta_ativa']),
    'cnpj_consulta_url'   => (string) ($config['cnpj_consulta_url'] ?? PROPOSTAS_CNPJ_URL_PADRAO),
    'cnpj_url_padrao'     => PROPOSTAS_CNPJ_URL_PADRAO,
    'chamado_itilcategories_id' => (int) ($config['chamado_itilcategories_id'] ?? 0),
    'chamado_groups_id'         => (int) ($config['chamado_groups_id'] ?? 0),
    'equipes_groups_id'         => (int) ($config['equipes_groups_id'] ?? 0),
    'entidade_padrao_ativa'     => $entidade_padrao >= 0,
    'propostas_entities_id'     => max(0, $entidade_padrao),
    'avisos_equipes'            => Equipe::avisos(),
    'equipes'                   => array_map(
        static fn (int $id): string => Dropdown::getDropdownName('glpi_groups', $id),
        Equipe::equipes()
    ),
    'marca_cor_principal'       => (string) ($config['marca_cor_principal'] ?? ''),
    'marca_cor_destaque'        => (string) ($config['marca_cor_destaque'] ?? ''),
    'marca_padrao'              => ['principal' => Marca::COR_PRINCIPAL_PADRAO, 'destaque' => Marca::COR_DESTAQUE_PADRAO],
    'marca_logo'                => Marca::logoDataUri(),
    'marca_decoracao'           => Marca::decoracaoPorVaga(),
    'marca_decoracao_maximo'    => Marca::DECORACAO_MAXIMO,
    'marca_rodape'              => (string) ($config['marca_rodape'] ?? ''),
    'marca_rodape_maximo'       => Marca::RODAPE_MAXIMO,
    // Em branco, o campo mostra o texto padrão (que é o que vale): salvar sem mexer não grava nada novo.
    'aviso_privacidade'         => (string) ($config['aviso_privacidade'] ?? '') ?: Marca::privacidadePadrao(),
    'privacidade_padrao'        => Marca::privacidadePadrao(),
    'privacidade_maximo'        => Marca::PRIVACIDADE_MAXIMO,
    'retencao_dias'             => $config['retencao_dias'] ?? Ajustes::NUMEROS['retencao_dias'][0],
    'retencao_minima'           => Ajustes::NUMEROS['retencao_dias'][1],
    'retencao_maxima'           => Ajustes::NUMEROS['retencao_dias'][2],
    'campo_nome_ativo'          => (string) ($config['campo_nome_ativo'] ?? '1') !== '0',
    'campo_condicoes_ativo'     => (string) ($config['campo_condicoes_ativo'] ?? '1') !== '0',
    'numeros'                   => array_map(
        static fn (string $chave): array => [
            'chave'  => $chave,
            'rotulo' => Ajustes::rotuloDoNumero($chave),
            // Digitado com erro: volta como foi digitado, para corrigir.
            'valor'  => Ajustes::numeroValido($chave, (string) ($config[$chave] ?? '')) || !isset($config[$chave]) ? Ajustes::numeroDe($config, $chave) : (string) $config[$chave],
            'minimo' => Ajustes::NUMEROS[$chave][1],
            'maximo' => Ajustes::NUMEROS[$chave][2],
        ],
        // O prazo de guarda tem campo próprio, junto do aviso de privacidade.
        array_diff(array_keys(Ajustes::NUMEROS), ['retencao_dias'])
    ),
    'opcoes'                    => array_combine(
        array_keys(Ajustes::OPCOES),
        array_map(static fn (string $chave): string => Ajustes::opcaoDe($config, $chave), array_keys(Ajustes::OPCOES))
    ),
    'chamado_solutiontypes_id'  => (int) ($config['chamado_solutiontypes_id'] ?? 0),
    'grupos_de_textos'          => Ajustes::gruposParaATela($config),
    'modelos_sem_vencendo'      => Modelo::semLembreteVencendo(Ajustes::numeroDe($config, 'lembrete_vencendo_dias')),
    'modelos_categoria_fora_do_tipo' => Ajustes::modelosComCategoriaForaDoTipo((int) Ajustes::opcaoDe($config, 'chamado_tipo')),
    // Acima do post_max_size o PHP descarta o envio inteiro (e o GLPI recusa por falta do token): o navegador avisa antes. 0 = sem limite.
    // A tela voltou de um salvamento recusado, com o que foi digitado e ainda não gravado.
    'digitado'                  => $digitado,
    'limite_envio'              =>Toolbox::return_bytes_from_ini_vars((string) ini_get('post_max_size')),
]);

Html::footer();
