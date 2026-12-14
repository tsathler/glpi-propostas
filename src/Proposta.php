<?php

/**
 * Propostas - propostas comerciais no GLPI.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

use CommonDBTM;
use Dropdown;
use Glpi\Application\View\TemplateRenderer;
use Html;
use Log;
use Session;

class Proposta extends CommonDBTM
{
    public static $rightname = 'plugin_propostas_proposta';

    public $dohistory = true;

    public const STATUS_RASCUNHO   = Regras::STATUS_RASCUNHO;
    public const STATUS_ENVIADA    = Regras::STATUS_ENVIADA;
    public const STATUS_VISUALIZADA = Regras::STATUS_VISUALIZADA;
    public const STATUS_ACEITA     = Regras::STATUS_ACEITA;
    public const STATUS_DUVIDA     = Regras::STATUS_DUVIDA;
    public const STATUS_EXPIRADA   = Regras::STATUS_EXPIRADA;
    public const STATUS_CANCELADA  = Regras::STATUS_CANCELADA;
    public const STATUS_RECUSADA   = Regras::STATUS_RECUSADA;

    public static function getTypeName($nb = 0): string
    {
        return _n('Proposta', 'Propostas', $nb, 'propostas');
    }

    public static function getIcon(): string
    {
        return 'ti ti-file-dollar';
    }

    /* ------------------------------------------------------------------
     * Níveis de leitura: as próprias, as da equipe ou todas
     * ------------------------------------------------------------------ */

    public function getRights($interface = 'central')
    {
        $values = parent::getRights($interface);
        $values[Visibilidade::MINHAS] = [
            'short' => __('Ler as próprias', 'propostas'),
            'long'  => __('Ler as propostas em que é o consultor', 'propostas'),
        ];
        $values[Visibilidade::EQUIPE] = [
            'short' => __('Ler da equipe', 'propostas'),
            'long'  => __('Ler as propostas dos consultores das equipes em que é Responsável (alterar depende dos outros direitos)', 'propostas'),
        ];
        $values[Visibilidade::TODAS] = [
            'short' => __('Ler todas', 'propostas'),
            'long'  => __('Ler todas as propostas das entidades do perfil (alterar depende dos outros direitos)', 'propostas'),
        ];
        $values[Visibilidade::DADOS_PESSOAIS] = [
            'short' => __('Ver dados pessoais do cliente', 'propostas'),
            'long'  => __('Ver o CPF completo de quem aceitou e o IP e o navegador de quem abriu o link ou respondeu (sem este direito, o CPF aparece mascarado e o IP e o navegador não aparecem)', 'propostas'),
        ];

        return $values;
    }

    public static function canView(): bool
    {
        return Session::haveRightsOr(self::$rightname, Visibilidade::LEITURA);
    }

    /** O usuário atual vê as propostas deste consultor? */
    public static function podeVerDoConsultor(int $consultor): bool
    {
        $direitos = Equipe::direitosAtuais();
        $usuario  = Equipe::usuarioAtual();
        return Visibilidade::podeVer($direitos, $usuario, $consultor, Equipe::geridosQueDecidem($direitos, $usuario));
    }

    /**
     * Filtro da lista e da busca (hook addDefaultWhere) e das listas suspensas (getSystemSQLCriteria).
     * Vazio = sem filtro. $tabela: apelido da tabela na consulta, quando houver.
     *
     * @return array<string, mixed>
     */
    public static function criteriosVisibilidade(?string $tabela = null): array
    {
        $direitos = Equipe::direitosAtuais();
        $usuario  = Equipe::usuarioAtual();
        $ids = Visibilidade::consultoresVisiveis($direitos, $usuario, Equipe::geridosQueDecidem($direitos, $usuario));

        return $ids === null ? [] : [($tabela ?? self::getTable()) . '.users_id_consultor' => $ids];
    }

    /**
     * Listas suspensas (operador "é" da busca, campos de outros itens), API e junções da busca usam este filtro,
     * não o hook addDefaultWhere. Sem usuário logado (cron pela linha de comando), sem filtro: o nível de
     * leitura é do usuário, e sem ele nenhuma proposta apareceria.
     */
    public static function getSystemSQLCriteria(?string $tablename = null): array
    {
        if (Session::getLoginUserID() === false) {
            return [];
        }

        return self::criteriosVisibilidade($tablename);
    }

    /**
     * Ids das propostas que o usuário vê (nível de leitura + entidades ativas), como subconsulta,
     * para filtrar itens e blocos na busca e na API.
     */
    public static function subconsultaVisiveis(): \Glpi\DBAL\QuerySubQuery
    {
        return new \Glpi\DBAL\QuerySubQuery([
            'SELECT' => self::getTable() . '.id',
            'FROM'   => self::getTable(),
            'WHERE'  => self::criteriosVisibilidade() + getEntitiesRestrictCriteria(self::getTable(), '', '', true),
        ]);
    }

    /**
     * Validade vinda do formulário (quando veio): de 1 a 365 dias. Mensagem na tela se não.
     *
     * @param array<string, mixed> $input
     */
    public static function conferirValidade(array $input): bool
    {
        if (!array_key_exists('validade_dias', $input) || Calculo::validadeValida($input['validade_dias'])) {
            return true;
        }
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('A validade deve ser de %1$d a %2$d dias.', 'propostas'),
            Calculo::VALIDADE_MINIMA,
            Calculo::VALIDADE_MAXIMA
        )), false, ERROR);

        return false;
    }

    /** Pode criar ou duplicar (com as equipes ligadas, só quem está numa equipe ou vê todas). */
    public static function podeCriarAgora(): bool
    {
        return Visibilidade::podeCriar(
            Equipe::direitosAtuais(),
            Equipe::ativas(),
            Equipe::usuarioEmEquipe(Equipe::usuarioAtual())
        );
    }

    private function visivelParaUsuario(): bool
    {
        return self::podeVerDoConsultor((int) ($this->fields['users_id_consultor'] ?? 0));
    }

    /**
     * Proposta que o usuário logado não vê sai só com o número: as mensagens de erro do GLPI (ação em massa sobre a
     * proposta de outro) usam este link e mostrariam o título, que costuma trazer a razão social do cliente.
     */
    public function getLink($options = [])
    {
        if (!$this->isNewItem() && Session::getLoginUserID() !== false && !$this->visivelParaUsuario()) {
            return htmlescape(sprintf(__('Proposta nº %s', 'propostas'), $this->getNumero()));
        }

        return parent::getLink($options);
    }

    public function canViewItem(): bool
    {
        return parent::canViewItem() && $this->visivelParaUsuario();
    }

    public function canUpdateItem(): bool
    {
        return parent::canUpdateItem() && $this->visivelParaUsuario();
    }

    /** Sem lixeira (a tabela não tem is_deleted): o GLPI troca excluir por remover, então valem as mesmas condições. */
    public function canDeleteItem(): bool
    {
        return $this->canPurgeItem();
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusList(): array
    {
        return [
            self::STATUS_RASCUNHO    => __('Rascunho', 'propostas'),
            self::STATUS_ENVIADA     => __('Enviada', 'propostas'),
            self::STATUS_VISUALIZADA => __('Visualizada', 'propostas'),
            self::STATUS_ACEITA      => __('Aceita', 'propostas'),
            self::STATUS_DUVIDA      => __('Com dúvida', 'propostas'),
            self::STATUS_EXPIRADA    => __('Expirada', 'propostas'),
            self::STATUS_CANCELADA   => __('Cancelada', 'propostas'),
            self::STATUS_RECUSADA    => __('Recusada', 'propostas'),
        ];
    }

    public function defineTabs($options = []): array
    {
        $tabs = [];
        $this->addDefaultFormTab($tabs);
        $this->addStandardTab(PropostaItem::class, $tabs, $options);
        $this->addStandardTab(PropostaBloco::class, $tabs, $options);
        $this->addStandardTab(Resposta::class, $tabs, $options);
        $this->addStandardTab(Acesso::class, $tabs, $options);
        $this->addStandardTab(Log::class, $tabs, $options);

        return $tabs;
    }

    public function post_getEmpty(): void
    {
        // O GLPI não traz os DEFAULT do banco para o formulário de item novo.
        $this->fields['versao']             = 1;
        $this->fields['validade_dias']      = Ajustes::numero('validade_padrao_dias');
        $this->fields['aviso_previo_dias']  = 60;
        $this->fields['data_emissao']       = date('Y-m-d');
        $this->fields['users_id_consultor'] = Session::getLoginUserID();
        $this->fields['status']             = self::STATUS_RASCUNHO;
        $this->fields['entities_id']        = self::entidadeDeCriacao();
    }

    /** Ligado só por atualizarInterno(): libera os campos internos e a proposta travada. */
    private bool $acao_interna = false;

    /** Duplicação: a cópia leva as condições da proposta original, mesmo sem o campo no formulário. */
    private bool $copia_de_proposta = false;

    /**
     * Update feito pelas ações do próprio plugin (link, reabrir, cancelar, respostas, cron).
     *
     * @param array<string, mixed> $input
     */
    private function atualizarInterno(array $input): bool
    {
        $this->acao_interna = true;
        try {
            return $this->update($input);
        } finally {
            $this->acao_interna = false;
        }
    }

    /**
     * Roda $acao com a linha da proposta travada (SELECT ... FOR UPDATE) e os campos relidos do banco.
     * Duas requisições ao mesmo tempo (aceite e dúvida, aceite e reabrir, duplo clique em gerar link)
     * passam uma depois da outra, e a segunda já vê o status que a primeira gravou.
     *
     * Se a proposta foi excluída nesse meio tempo, nada roda e volta $se_sumiu.
     *
     * @template T
     * @param callable(): T $acao
     * @param T $se_sumiu
     * @return T
     */
    private function comTrava(callable $acao, mixed $se_sumiu = false): mixed
    {
        global $DB;

        $DB->beginTransaction();
        try {
            $DB->doQuery(sprintf('SELECT `id` FROM `%s` WHERE `id` = %d FOR UPDATE', self::getTable(), $this->getID()));
            // Sem a linha, os campos antigos ficariam no objeto e a ação gravaria (ex.: um aceite) sem dono.
            if (!$this->getFromDB($this->getID())) {
                $DB->rollBack();

                return $se_sumiu;
            }
            $resultado = $acao();
            $DB->commit();

            return $resultado;
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
    }

    /** Campos que só as ações do plugin alteram (nunca o formulário). */
    private const CAMPOS_INTERNOS = [
        'status', 'versao', 'token_hash', 'token_cifrado', 'token_expira',
        'link_gerado_em', 'lembrete_nao_vista', 'lembrete_vencendo',
        'data_emissao', // data do envio: posta ao gerar o link
        'plugin_propostas_motivorecusas_id', 'recusa_detalhe', 'users_id_recusa', 'recusa_em',
    ];

    public function prepareInputForAdd($input)
    {
        // O número é do banco: um id enviado travaria o auto incremento ou reusaria o de uma excluída. Sai também
        // dos campos (check() copia o input para eles), senão isNewItem() seria falso e o CNPJ deixaria de ser exigido.
        unset($input['id'], $this->fields['id']);
        foreach (self::CAMPOS_INTERNOS as $campo) {
            unset($input[$campo]);
        }
        // Proposta nova nasce sem chamado: o plugin abre um ao gerar o link. Vincular um
        // chamado existente só depois da criação, pelo formulário da proposta.
        unset($input['tickets_id']);
        $input['data_emissao'] = date('Y-m-d');
        $input['status'] = self::STATUS_RASCUNHO;
        $input['versao'] = 1;

        if (!self::podeCriarAgora()) {
            Session::addMessageAfterRedirect(htmlescape(__('Você não está em nenhuma equipe de consultores e não pode criar propostas. Procure o administrador do GLPI.', 'propostas')), false, ERROR);
            return false;
        }
        if ((int) ($input['users_id_consultor'] ?? 0) <= 0) {
            $input['users_id_consultor'] = Equipe::usuarioAtual();
        }

        $padrao = self::entidadePadrao();
        if ($padrao !== null && (int) ($input['entities_id'] ?? -1) !== $padrao) {
            $input['entities_id']  = $padrao;
            $input['is_recursive'] = 0;
        }

        // Toda proposta nasce de um modelo (a duplicação herda o da original).
        // Validade, aviso prévio e condições vêm dele (itens e blocos em post_addItem).
        $modelos_id = (int) ($input['plugin_propostas_modelos_id'] ?? 0);
        if (!$this->copia_de_proposta) {
            if ($modelos_id <= 0) {
                Session::addMessageAfterRedirect(htmlescape(__('Escolha o modelo de proposta.', 'propostas')), false, ERROR);
                return false;
            }
            $modelo = new Modelo();
            $entidade = (int) ($input['entities_id'] ?? Session::getActiveEntity());
            if (
                !$modelo->getFromDB($modelos_id)
                || !$modelo->fields['is_active']
                || !self::visivelNaEntidade($modelo, $entidade)
            ) {
                Session::addMessageAfterRedirect(htmlescape(__('Modelo de proposta inválido ou inativo.', 'propostas')), false, ERROR);
                return false;
            }
            $input = $modelo->aplicarNoInput($input);
        }
        // Depois do modelo: a validade que vale é a dele (um modelo antigo pode ter passado do máximo).
        if (!self::conferirValidade($input)) {
            return false;
        }
        if (array_key_exists('exibicao', $input)) {
            $input['exibicao'] = Calculo::exibicaoValida($input['exibicao']);
        }

        $entidade = (int) ($input['entities_id'] ?? Session::getActiveEntity());
        if (!$this->validarVinculos($input, $entidade, novo: true)) {
            return false;
        }

        $input = $this->validarEmpresa($input);

        return $input === false ? false : $this->aplicarNome($input);
    }

    /** O formulário pede o nome da proposta? (Configuração; padrão: sim.) */
    public static function pedeNome(): bool
    {
        return (string) (\Config::getConfigurationValue('plugin:propostas', 'campo_nome_ativo') ?? '1') !== '0';
    }

    /**
     * Campos do formulário que a duplicação leva da tela para a cópia (as condições só quando o
     * formulário tem o campo).
     *
     * @return list<string>
     */
    private static function campoDaTelaNaCopia(): array
    {
        $campos = ['name', 'solicitante', 'empresa_razao_social', 'empresa_nome_fantasia', 'empresa_cnpj', 'validade_dias', 'exibicao'];

        return self::pedeCondicoes() ? [...$campos, 'condicoes'] : $campos;
    }

    /**
     * O formulário da proposta mostra o campo Condições comerciais para edição? (Configuração; padrão: sim.)
     * Desligado, a proposta só leva o texto do modelo.
     */
    public static function pedeCondicoes(): bool
    {
        return (string) (\Config::getConfigurationValue('plugin:propostas', 'campo_condicoes_ativo') ?? '1') !== '0';
    }

    /**
     * Sem o campo Nome no formulário, o nome sai sozinho ("{modelo} – {razão social}") e acompanha
     * a razão social. Com o campo, só preenche quando ele vem em branco.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function aplicarNome(array $input): array
    {
        $digitado = array_key_exists('name', $input) ? trim((string) $input['name']) : null;
        if (self::pedeNome() && $digitado !== '' && ($digitado !== null || !$this->isNewItem())) {
            return $input;
        }

        $modelos_id = (int) ($input['plugin_propostas_modelos_id'] ?? $this->fields['plugin_propostas_modelos_id'] ?? 0);
        $modelo = new Modelo();
        $nome_modelo = $modelos_id > 0 && $modelo->getFromDB($modelos_id) ? (string) $modelo->fields['name'] : '';
        $empresa = (string) ($input['empresa_razao_social'] ?? $this->fields['empresa_razao_social'] ?? '');
        $input['name'] = Calculo::nomeAutomatico($nome_modelo, $empresa);

        return $input;
    }

    /**
     * Campos padrão do formulário do GLPI: só o Nome (quando pedido na configuração). Os comentários
     * saem daqui e vão para o fim do formulário (proposta.form.html.twig), para o modelo ou o número
     * abrirem o formulário em vez de uma caixa de anotação.
     *
     * @return array<int|string, string>
     */
    public function getFormFields(): array
    {
        $fora = self::pedeNome() ? ['comment'] : ['comment', 'name'];

        return array_values(array_filter(parent::getFormFields(), static fn ($c): bool => !in_array($c, $fora, true)));
    }

    public function post_addItem(): void
    {
        $modelos_id = (int) ($this->fields['plugin_propostas_modelos_id'] ?? 0);
        if ($modelos_id > 0 && !$this->copia_de_proposta) {
            $modelo = new Modelo();
            if ($modelo->getFromDB($modelos_id)) {
                // Campos mostrados ao escolher o modelo: quantidade, valor e desconto (%) de cada item.
                $valores     = $this->input['_modelo_valores'] ?? [];
                $descontos   = $this->input['_modelo_descontos'] ?? [];
                $quantidades = $this->input['_modelo_quantidades'] ?? [];
                $modelo->copiarParaProposta(
                    $this->getID(),
                    is_array($valores) ? $valores : [],
                    is_array($descontos) ? $descontos : [],
                    is_array($quantidades) ? $quantidades : []
                );
            }
        }
    }

    public function post_updateItem($history = true): void
    {
        // Chamado ou consultor mudou: acerta o gestor observador no chamado antigo e no novo.
        if (in_array('tickets_id', $this->updates, true) || in_array('users_id_consultor', $this->updates, true)) {
            Equipe::sincronizarChamados([
                (int) ($this->oldvalues['tickets_id'] ?? 0),
                (int) $this->fields['tickets_id'],
            ]);
        }
        if (in_array('users_id_consultor', $this->updates, true)) {
            $this->consultorNoChamado((int) ($this->oldvalues['users_id_consultor'] ?? 0), (int) $this->fields['users_id_consultor']);
        }
    }

    /**
     * Consultor trocado: no chamado não fechado (o solucionado pode ser reaberto), o novo entra no lugar do antigo nos papéis em que a configuração
     * põe o consultor (requerente, técnico). Só troca onde o antigo está; quem foi posto à mão fica.
     */
    private function consultorNoChamado(int $antigo, int $novo): void
    {
        global $DB;

        $tickets_id = (int) $this->fields['tickets_id'];
        if ($tickets_id <= 0 || $antigo <= 0 || $novo <= 0 || $antigo === $novo || $this->chamadoFechado()) {
            return;
        }
        foreach (Ajustes::atoresDoConsultor(\Config::getConfigurationValues(Ajustes::CONTEXTO, array_keys(Ajustes::OPCOES))) as $tipo) {
            $do_antigo = iterator_to_array($DB->request([
                'SELECT' => ['id'],
                'FROM'   => \Ticket_User::getTable(),
                'WHERE'  => ['tickets_id' => $tickets_id, 'users_id' => $antigo, 'type' => $tipo],
            ]), false);
            if ($do_antigo === []) {
                continue;
            }
            $vinculo = new \Ticket_User();
            // Entra o novo antes de sair o antigo: sem técnico por um instante, o GLPI mudaria o status do chamado.
            if (countElementsInTable(\Ticket_User::getTable(), ['tickets_id' => $tickets_id, 'users_id' => $novo, 'type' => $tipo]) === 0) {
                $vinculo->add(['tickets_id' => $tickets_id, 'users_id' => $novo, 'type' => $tipo, '_disablenotif' => true]);
            }
            foreach ($do_antigo as $row) {
                $vinculo->delete(['id' => (int) $row['id'], '_disablenotif' => true], true);
            }
        }
    }

    /**
     * CNPJ e razão social obrigatórios na criação e não podem ser apagados depois; o CNPJ precisa ter
     * dígitos válidos e é gravado formatado. A duplicação copia os da original como estão (propostas antigas podem não ter).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|false
     */
    private function validarEmpresa(array $input): array|false
    {
        $obrigatorios = [
            'empresa_cnpj'         => __('Informe o CNPJ da empresa.', 'propostas'),
            'empresa_razao_social' => __('Informe a razão social da empresa.', 'propostas'),
        ];
        foreach ($obrigatorios as $campo => $erro) {
            if (
                trim((string) ($input[$campo] ?? '')) === '' && !$this->copia_de_proposta
                && ($this->isNewItem() || array_key_exists($campo, $input))
            ) {
                Session::addMessageAfterRedirect(htmlescape($erro), false, ERROR);
                return false;
            }
        }
        $cnpj = trim((string) ($input['empresa_cnpj'] ?? ''));
        if ($cnpj !== '') {
            if (!Cnpj::validar((string) $input['empresa_cnpj'])) {
                Session::addMessageAfterRedirect(htmlescape(__('CNPJ inválido: confira os dígitos.', 'propostas')), false, ERROR);
                return false;
            }
            $input['empresa_cnpj'] = Cnpj::formatar((string) $input['empresa_cnpj']);
        }
        foreach (['empresa_razao_social', 'empresa_nome_fantasia'] as $campo) {
            if (isset($input[$campo])) {
                $input[$campo] = trim((string) $input[$campo]);
            }
        }

        return $input;
    }

    public function prepareInputForUpdate($input)
    {
        // Ações do próprio plugin (gerar link, reabrir, cancelar, visualização...) passam direto.
        // O sinal é uma propriedade do objeto, nunca um campo vindo da requisição.
        if ($this->acao_interna) {
            return $input;
        }
        // A ação em massa "Modificar" do GLPI só confere canEdit(), que aceita o direito de criar: sem esta
        // checagem, quem lê só as próprias mudaria (até o consultor) uma proposta de outro na mesma entidade.
        if (!static::canUpdate() || !$this->canUpdateItem()) {
            Session::addMessageAfterRedirect(htmlescape(__('Você não tem permissão para alterar esta proposta.', 'propostas')), false, ERROR);
            return false;
        }

        foreach (self::CAMPOS_INTERNOS as $campo) {
            unset($input[$campo]);
        }
        // O modelo de origem e o aviso prévio (que vem dele; o formulário não tem o campo) não mudam depois da criação.
        unset($input['plugin_propostas_modelos_id'], $input['aviso_previo_dias']);
        // Sem o campo na configuração, as condições ficam as do modelo.
        if (!self::pedeCondicoes()) {
            unset($input['condicoes']);
        }
        if (array_key_exists('exibicao', $input)) {
            $input['exibicao'] = Calculo::exibicaoValida($input['exibicao']);
        }

        // Tela aberta antes de outra gravação (rascunho em duas abas, link gerado na outra, talvez já reaberto):
        // o chamado em branco da tela velha desvincularia o chamado aberto ao gerar o link, que nunca seria encerrado.
        if (Regras::telaDesatualizada($input['_read_date_mod'] ?? null, $this->fields['date_mod'] ?? null)) {
            if (array_key_exists('tickets_id', $input) && (int) $input['tickets_id'] !== (int) $this->fields['tickets_id']) {
                Session::addMessageAfterRedirect(htmlescape(__('O chamado vinculado não foi alterado: a proposta mudou depois que esta tela foi aberta. Recarregue a página e tente de novo.', 'propostas')), false, WARNING);
            }
            unset($input['tickets_id']);
        }
        if (
            array_key_exists('tickets_id', $input)
            && Regras::trocaDeChamadoPresa((int) $this->fields['tickets_id'], (int) $input['tickets_id'], Eficiencia::enviada($this->fields), $this->chamadoFechado(true))
        ) {
            Session::addMessageAfterRedirect(htmlescape(__('O chamado vinculado não pode ser trocado: a proposta já foi enviada e o chamado atual está aberto. Encerre-o antes de trocar.', 'propostas')), false, ERROR);
            return false;
        }

        if (!$this->isEditavel()) {
            [$input, $ignorados] = Calculo::filtrarTravada($input, $this->fields, Regras::camposLivresTravada((string) $this->fields['status']));
            if ($ignorados !== []) {
                Session::addMessageAfterRedirect(
                    htmlescape($this->fields['status'] === self::STATUS_ACEITA
                        ? __('A proposta já foi aceita: só os comentários podem mudar.', 'propostas')
                        : __('A proposta já foi enviada: só os comentários, o consultor e o chamado podem mudar. Para alterar valores ou condições, use "Reabrir para edição".', 'propostas')),
                    false,
                    WARNING
                );
            }
            if (array_key_exists('users_id_consultor', $input) && (int) $input['users_id_consultor'] <= 0) {
                unset($input['users_id_consultor']);
            }
            // O novo consultor passa pelas mesmas regras da proposta em rascunho (ativo, na entidade, equipes).
            if (!$this->validarVinculos($input, (int) $this->fields['entities_id'])) {
                return false;
            }

            return $input;
        }

        if (!self::conferirValidade($input)) {
            return false;
        }
        if (array_key_exists('users_id_consultor', $input) && (int) $input['users_id_consultor'] <= 0) {
            unset($input['users_id_consultor']);
        }
        // Mudar a entidade (ou a recursividade) só para uma entidade a que a pessoa tem acesso.
        if (array_key_exists('entities_id', $input) && (int) $input['entities_id'] !== (int) $this->fields['entities_id']
            && !Session::haveAccessToEntity((int) $input['entities_id'])) {
            Session::addMessageAfterRedirect(htmlescape(__('Você não tem acesso à entidade escolhida.', 'propostas')), false, ERROR);
            return false;
        }

        $mudou_entidade = array_key_exists('entities_id', $input) && (int) $input['entities_id'] !== (int) $this->fields['entities_id'];
        if (!$this->validarVinculos($input, (int) ($input['entities_id'] ?? $this->fields['entities_id']), $mudou_entidade)) {
            return false;
        }

        $input = $this->validarEmpresa($input);

        return $input === false ? false : $this->aplicarNome($input);
    }

    /**
     * Item de entidade (modelo, bloco) que pode ser usado numa proposta desta entidade:
     * da mesma entidade, ou recursivo de uma entidade acima.
     */
    public static function visivelNaEntidade(\CommonDBTM $item, int $entidade): bool
    {
        $entidade_item = (int) $item->fields['entities_id'];
        if ($entidade_item === $entidade) {
            return true;
        }

        return !empty($item->fields['is_recursive'])
            && in_array($entidade_item, getAncestorsOf('glpi_entities', $entidade), false);
    }

    /**
     * Chamado vinculado e consultor vindos do formulário (ou de ação em massa). Só valida o que mudou.
     *
     * Com $revalidar (a entidade mudou), vale também o que não mudou: o consultor e o chamado atuais
     * precisam servir à nova entidade. Com $novo (criação), tudo o que veio é novidade.
     *
     * @param array<string, mixed> $input
     */
    private function validarVinculos(array $input, int $entidade, bool $revalidar = false, bool $novo = false): bool
    {
        // Na criação, o check(-1, CREATE, $_POST) do GLPI já copiou o POST para fields: não há "antes".
        $antes = $novo ? ['id' => 0, 'tickets_id' => 0, 'users_id_consultor' => 0] : $this->fields;
        if ($revalidar) {
            $input += ['tickets_id' => $antes['tickets_id'], 'users_id_consultor' => $antes['users_id_consultor']];
        }
        $tickets_id = (int) ($input['tickets_id'] ?? 0);
        if ($tickets_id > 0 && ($revalidar || $tickets_id !== (int) ($antes['tickets_id'] ?? 0))) {
            $ticket = new \Ticket();
            $mesmo_ramo = array_merge(
                getAncestorsOf('glpi_entities', $entidade),
                getSonsOf('glpi_entities', $entidade)
            );
            // O aceite e a expiração solucionam e fecham o chamado: só vale um chamado que a pessoa
            // pode editar, da entidade da proposta, e que não esteja ligado a outra proposta.
            if (
                !$ticket->getFromDB($tickets_id)
                || !$ticket->can($tickets_id, UPDATE)
                || !in_array((int) $ticket->fields['entities_id'], $mesmo_ramo, false)
            ) {
                Session::addMessageAfterRedirect(htmlescape(__('Chamado vinculado inválido: escolha um chamado que você pode editar, da entidade da proposta.', 'propostas')), false, ERROR);
                return false;
            }
            // Mesma regra do envio (chamadoFechado(true)): solucionado, fechado ou na lixeira seria trocado
            // por um chamado novo ao gerar o link. Só ao trocar o chamado: o do aceite já foi fechado pelo plugin.
            $trocou = $tickets_id !== (int) ($antes['tickets_id'] ?? 0);
            if (
                $trocou
                && (!empty($ticket->fields['is_deleted'])
                    || Regras::chamadoPronto((int) $ticket->fields['status'], true, $ticket->getSolvedStatusArray(), $ticket->getClosedStatusArray()))
            ) {
                Session::addMessageAfterRedirect(htmlescape(__('Chamado vinculado inválido: o chamado está solucionado, fechado ou na lixeira.', 'propostas')), false, ERROR);
                return false;
            }
            $outras = countElementsInTable(self::getTable(), [
                'tickets_id' => $tickets_id,
                'NOT'        => ['id' => (int) ($antes['id'] ?? 0)],
            ]);
            if ($outras > 0) {
                Session::addMessageAfterRedirect(htmlescape(__('Este chamado já está vinculado a outra proposta.', 'propostas')), false, ERROR);
                return false;
            }
        }

        $users_id = (int) ($input['users_id_consultor'] ?? 0);
        if ($users_id > 0 && ($revalidar || $users_id !== (int) ($antes['users_id_consultor'] ?? 0))) {
            $user = new \User();
            if (
                !$user->getFromDB($users_id)
                || !$user->fields['is_active']
                || $user->fields['is_deleted']
                || !in_array($entidade, \Profile_User::getUserEntities($users_id, true), false)
            ) {
                Session::addMessageAfterRedirect(htmlescape(__('Consultor inválido: escolha um usuário ativo com acesso à entidade da proposta.', 'propostas')), false, ERROR);
                return false;
            }

            $usuario = Equipe::usuarioAtual();
            $direitos = Equipe::direitosAtuais();
            if (!Visibilidade::podeAtribuir(
                $direitos,
                $usuario,
                $users_id,
                Equipe::ativas(),
                Equipe::usuarioEmEquipe($users_id),
                Equipe::geridosQueDecidem($direitos, $usuario)
            )) {
                $erro = ($direitos & Visibilidade::TODAS) !== 0
                    ? __('Você não pode pôr este usuário como consultor: ele precisa estar numa equipe de consultores.', 'propostas')
                    : __('Você não pode pôr este usuário como consultor: escolha você mesmo ou um consultor de uma equipe que você gere (o consultor precisa estar numa equipe).', 'propostas');
                Session::addMessageAfterRedirect(htmlescape($erro), false, ERROR);
                return false;
            }
        }

        return true;
    }

    /**
     * Só o rascunho pode ter dados e itens alterados.
     */
    public function isEditavel(): bool
    {
        return Regras::editavel((string) ($this->fields['status'] ?? self::STATUS_RASCUNHO));
    }

    public function showForm($ID, array $options = []): bool
    {
        $this->initForm($ID, $options);
        $pode_editar = !$this->isNewItem() && $this->can($this->getID(), UPDATE);

        TemplateRenderer::getInstance()->display('@propostas/proposta.form.html.twig', [
            'item'          => $this,
            'params'        => $options,
            'numero'        => $this->getNumero(),
            'ultima'        => Historico::ultimaModificacao($this),
            'status_label'  => self::getStatusList()[$this->fields['status']] ?? $this->fields['status'],
            'editavel'      => $this->isEditavel(),
            'totais'        => $this->isNewItem() ? null : $this->getTotaisFormatados(),
            // O link dá acesso de cliente (aceitar, mandar dúvida): só quem pode editar a proposta o vê.
            'link_publico'  => !$this->isNewItem() && $pode_editar ? $this->getLinkPublico() : null,
            'link_oculto'   => !$this->isNewItem() && !$pode_editar && !empty($this->fields['token_cifrado']),
            'link_expira'   => $this->fields['token_expira'] ?? null,
            'link_expirado' => $this->isLinkExpirado(),
            // Aberturas do link e visualizações confirmadas da versão atual (a aba Acessos tem o detalhe).
            'acessos'       => !$this->isNewItem() && !empty($this->fields['token_hash'])
                ? Acesso::resumo($this->getID(), (int) $this->fields['versao']) : null,
            // Consultor e chamado seguem Regras::camposLivresTravada (consultor travado depois do aceite; chamado só em aberto).
            'consultor_editavel' => $this->isEditavel() || ($pode_editar && in_array('users_id_consultor', Regras::camposLivresTravada((string) $this->fields['status']), true)),
            'chamado_editavel'   => $this->isEditavel() || ($pode_editar && Regras::emAberto((string) $this->fields['status'])),
            'pode_gerar'    => $pode_editar && $this->podeGerarLink(),
            'pode_reabrir'  => $pode_editar && $this->podeReabrir(),
            // Mesma regra de reabrirTravado(): só cria versão nova se a proposta já teve link.
            'reabrir_nova_versao' => !$this->isNewItem() && Regras::teveLink((string) $this->fields['status'], $this->fields['link_gerado_em'] ?? null),
            'pode_cancelar' => $pode_editar && $this->podeCancelar(),
            'pode_recusar'  => $pode_editar && $this->podeRecusar(),
            'motivos_recusa' => $this->podeRecusar() ? MotivoRecusa::ativos() : [],
            'recusa'        => ($this->fields['status'] ?? '') === self::STATUS_RECUSADA ? [
                'motivo'  => Dropdown::getDropdownName(MotivoRecusa::getTable(), (int) $this->fields['plugin_propostas_motivorecusas_id']),
                'detalhe' => (string) $this->fields['recusa_detalhe'],
                'usuario' => (int) $this->fields['users_id_recusa'] > 0 ? getUserName((int) $this->fields['users_id_recusa']) : '',
                'data'    => $this->fields['recusa_em'],
            ] : null,
            'pode_duplicar' => !$this->isNewItem() && Session::haveRight(self::$rightname, CREATE) && self::podeCriarAgora(),
            'modelo'        => $this->getModelo(),
            // Criação que falhou: o GLPI devolve a tentativa em $this->input; os valores digitados voltam ao quadro.
            'digitados'     => Calculo::digitadosDaTentativa($this->isNewItem() && is_array($this->input) ? $this->input : []),
            'cnpj_consulta' => (bool) (\Config::getConfigurationValue('plugin:propostas', 'cnpj_consulta_ativa') ?? false),
            'cnpj_url'      => \Plugin::getWebDir('propostas') . '/ajax/cnpj.php',
            'consultores'   => $this->opcoesConsultor(),
            // Só "Ler as próprias": o consultor é sempre o próprio usuário, então o campo vira texto fixo.
            'consultor_fixo' => (Equipe::direitosAtuais() & (Visibilidade::EQUIPE | Visibilidade::TODAS)) === 0,
            'consultor_id'   => $consultor_id = (int) ($this->fields['users_id_consultor'] ?: Session::getLoginUserID()),
            'consultor_nome' => getUserName($consultor_id),
            'modelo_url'    => \Plugin::getWebDir('propostas') . '/ajax/modelo.php',
            'exibicoes'     => Modelo::getOpcoesExibicao(),
            'pede_condicoes' => self::pedeCondicoes(),
        ]);

        return true;
    }

    /**
     * Entidade em que uma proposta nova vai ser criada: a entidade padrão do plugin, quando
     * configurada e acessível ao usuário; senão, a entidade ativa.
     */
    public static function entidadeDeCriacao(): int
    {
        return self::entidadePadrao() ?? (int) Session::getActiveEntity();
    }

    /** Entidade padrão das propostas (configuração), quando o usuário tem acesso a ela. */
    private static function entidadePadrao(): ?int
    {
        $padrao = (int) (\Config::getConfigurationValue('plugin:propostas', 'propostas_entities_id') ?? -1);

        return $padrao >= 0 && Session::haveAccessToEntity($padrao) ? $padrao : null;
    }

    /**
     * Opções do campo Consultor com as equipes ligadas: só quem a regra de atribuição aceita,
     * ativo e com acesso à entidade da proposta, mais o consultor atual (para não sumir do campo).
     * Null com as equipes desligadas: o campo lista os usuários da entidade, como antes.
     *
     * @return array<int, string>|null
     */
    private function opcoesConsultor(): ?array
    {
        $usuario  = Equipe::usuarioAtual();
        $direitos = Equipe::direitosAtuais();
        $ids = Visibilidade::consultoresPermitidos(
            $direitos,
            $usuario,
            Equipe::ativas(),
            Equipe::usuarioEmEquipe($usuario),
            ($direitos & Visibilidade::TODAS) !== 0 ? Equipe::membrosDasEquipes() : [],
            Equipe::geridosQueDecidem($direitos, $usuario)
        );
        if ($ids === null) {
            return null;
        }

        // Proposta nova: a entidade em que ela vai ser criada.
        $entidade = $this->isNewItem() ? self::entidadeDeCriacao() : (int) $this->fields['entities_id'];

        // Uma consulta só: ativos, não excluídos e com perfil na entidade (ou recursivo numa acima).
        global $DB;
        $opcoes = [];
        $acima = getAncestorsOf('glpi_entities', $entidade);
        $na_entidade = [['pu.entities_id' => $entidade]];
        if ($acima !== []) {
            $na_entidade[] = ['pu.entities_id' => array_values($acima), 'pu.is_recursive' => 1];
        }
        $linhas = $ids === [] ? [] : $DB->request([
            'SELECT'     => ['u.id', 'u.name', 'u.realname', 'u.firstname'],
            'DISTINCT'   => true,
            'FROM'       => \User::getTable() . ' AS u',
            'INNER JOIN' => [\Profile_User::getTable() . ' AS pu' => ['ON' => ['pu' => 'users_id', 'u' => 'id']]],
            'WHERE'      => ['u.id' => $ids, 'u.is_active' => 1, 'u.is_deleted' => 0, 'OR' => $na_entidade],
        ]);
        foreach ($linhas as $u) {
            $opcoes[(int) $u['id']] = formatUserName((int) $u['id'], $u['name'], $u['realname'], $u['firstname']);
        }
        $atual = (int) ($this->fields['users_id_consultor'] ?? 0);
        if ($atual > 0 && !isset($opcoes[$atual])) {
            $opcoes[$atual] = getUserName($atual);
        }
        asort($opcoes, SORT_NATURAL | SORT_FLAG_CASE);

        return $opcoes;
    }

    /**
     * Ação em massa "Consultor": o menu lista só quem este usuário pode pôr (o mesmo do formulário),
     * em vez de todos os usuários. Cada proposta ainda passa por podeAtribuir ao gravar.
     */
    public function getValueToSelect($field_id_or_search_options, $name = '', $values = '', $options = [])
    {
        if (
            $name === 'users_id_consultor'
            && is_array($field_id_or_search_options)
            && ($field_id_or_search_options['linkfield'] ?? '') === 'users_id_consultor'
            && ($opcoes = $this->opcoesConsultor()) !== null
        ) {
            return \Dropdown::showFromArray($name, $opcoes, ['display' => false, 'display_emptychoice' => true]);
        }

        return parent::getValueToSelect($field_id_or_search_options, $name, $values, $options);
    }

    public function getModelo(): ?Modelo
    {
        $modelo = new Modelo();

        return (int) ($this->fields['plugin_propostas_modelos_id'] ?? 0) > 0
            && $modelo->getFromDB((int) $this->fields['plugin_propostas_modelos_id']) ? $modelo : null;
    }

    /* ------------------------------------------------------------------
     * Link público
     * ------------------------------------------------------------------ */

    public function podeGerarLink(): bool
    {
        return !$this->isNewItem() && Regras::podeGerarLink((string) $this->fields['status']);
    }

    public function podeReabrir(): bool
    {
        return !$this->isNewItem() && Regras::podeReabrir((string) $this->fields['status']);
    }

    public function podeCancelar(): bool
    {
        return !$this->isNewItem() && Regras::podeCancelar((string) $this->fields['status']);
    }

    public function podeRecusar(): bool
    {
        return !$this->isNewItem() && Regras::podeRecusar((string) $this->fields['status']);
    }

    /* ------------------------------------------------------------------
     * Expiração automática (Configurar > Ações automáticas > expirar)
     * ------------------------------------------------------------------ */

    /** Status que ainda esperam resposta do cliente e, portanto, podem expirar. */
    private const STATUS_EM_ABERTO = Regras::STATUS_EM_ABERTO;

    public static function cronInfo($name)
    {
        if ($name === 'expirar') {
            return ['description' => __('Marca como expiradas as propostas enviadas que passaram da validade', 'propostas')];
        }
        if ($name === 'lembrar') {
            return ['description' => __('Avisa o consultor de proposta ainda não vista pelo cliente ou perto de vencer', 'propostas')];
        }

        return [];
    }

    /**
     * Enviada / Visualizada / Com dúvida com o link vencido -> Expirada.
     * O link já para de funcionar no vencimento; aqui só o status acompanha.
     *
     * @return int 1 se expirou alguma proposta, 0 se não havia nada a fazer
     */
    public static function cronExpirar(\CronTask $task): int
    {
        global $DB;

        $vencidas = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => [
                'status'       => self::STATUS_EM_ABERTO,
                'NOT'          => ['token_expira' => null],
                'token_expira' => ['<', date('Y-m-d H:i:s')],
            ],
        ]);

        $expiradas = 0;
        foreach ($vencidas as $row) {
            $proposta = new self();
            if (
                $proposta->getFromDB((int) $row['id'])
                && $proposta->comTrava(static fn (): bool => in_array($proposta->fields['status'], self::STATUS_EM_ABERTO, true)
                    && $proposta->isLinkExpirado()
                    && $proposta->atualizarInterno(['id' => $proposta->getID(), 'status' => self::STATUS_EXPIRADA]))
            ) {
                $expiradas++;
                $texto = $proposta->textoDoChamado('acomp_expirada');
                $proposta->adicionarAcompanhamento($texto);
                $proposta->fecharChamado($texto);
                $proposta->notificar('expirada');
                $task->log(sprintf('Proposta %s (versão %d) expirada', $proposta->getNumero(), (int) $proposta->fields['versao']));
            }
        }
        $task->addVolume($expiradas);

        return $expiradas > 0 ? 1 : 0;
    }

    /**
     * Lembretes ao consultor, uma vez por link: "não vista" (enviada há N dias sem o cliente ver) e
     * "vencendo" (faltam N dias e ainda não foi aceita), com os dias da configuração. Regras em Calculo::lembretesDevidos().
     *
     * @return int 1 se mandou algum lembrete, 0 se não havia nada a fazer
     */
    public static function cronLembrar(\CronTask $task): int
    {
        global $DB;

        $agora = new \DateTimeImmutable();
        $dias_sem_vista = Ajustes::numero('lembrete_nao_vista_dias');
        $dias_vencendo  = Ajustes::numero('lembrete_vencendo_dias');
        $campos = ['nao_vista' => 'lembrete_nao_vista', 'vencendo' => 'lembrete_vencendo'];
        $devidos_de = static fn (array $f): array => Calculo::lembretesDevidos(
            $f['status'] === self::STATUS_ENVIADA,
            Regras::emAberto((string) $f['status']),
            $f['link_gerado_em'],
            $f['token_expira'],
            !empty($f['lembrete_nao_vista']),
            !empty($f['lembrete_vencendo']),
            $agora,
            $dias_sem_vista,
            $dias_vencendo
        );
        $enviados = 0;
        foreach ($DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['status' => self::STATUS_EM_ABERTO, 'token_expira' => ['>', $agora->format('Y-m-d H:i:s')]],
        ]) as $row) {
            $devidos = $devidos_de($row);
            $proposta = new self();
            if ($devidos === [] || !$proposta->getFromDB((int) $row['id'])) {
                continue;
            }
            foreach ($devidos as $evento) {
                // Sob a trava, decide de novo com a linha relida: nesse meio tempo o cliente pode ter visto,
                // a proposta pode ter sido reenviada, encerrada ou já avisada.
                $enviados += $proposta->comTrava(function () use ($proposta, $evento, $campos, $agora, $task, $devidos_de): int {
                    if (!in_array($evento, $devidos_de($proposta->fields), true)) {
                        return 0;
                    }
                    global $DB;
                    // Direto no banco: é só a marca de "já avisei", sem histórico nem ganchos.
                    $DB->update(self::getTable(), [$campos[$evento] => $agora->format('Y-m-d H:i:s')], ['id' => $proposta->getID()]);
                    $proposta->notificar($evento);
                    $task->log(sprintf('Proposta %s (versão %d): lembrete "%s"', $proposta->getNumero(), (int) $proposta->fields['versao'], $evento));

                    return 1;
                }, 0);
            }
        }
        $task->addVolume($enviados);

        return $enviados > 0 ? 1 : 0;
    }

    /* ------------------------------------------------------------------
     * Duplicar
     * ------------------------------------------------------------------ */

    /**
     * Cria um rascunho novo com os dados e os itens desta proposta.
     * Não copia status, versão, link, chamado vinculado, respostas nem acessos.
     *
     * @param array<string, mixed> $tela campos do formulário na hora do clique: vão só para a cópia
     * @return int|false id da proposta nova
     */
    public function duplicar(array $tela = []): int|false
    {
        if ($this->isNewItem()) {
            return false;
        }
        if (Regras::empresaApagadaNaTela($this->fields, $tela)) {
            Session::addMessageAfterRedirect(htmlescape(__('Informe o CNPJ e a razão social da empresa antes de duplicar.', 'propostas')), false, ERROR);
            return false;
        }
        $nova = new self();
        $nova->copia_de_proposta = true;
        $entidade = $this->entidadeDeTrabalho();
        $campos = Calculo::mesclarTela($this->fields, $tela, self::campoDaTelaNaCopia());
        $id = $nova->add([
            'entities_id'        => $entidade,
            'is_recursive'       => $entidade === (int) $this->fields['entities_id'] ? $this->fields['is_recursive'] : 0,
            'name'               => sprintf(__('%s (cópia)', 'propostas'), mb_substr((string) $campos['name'], 0, 255 - mb_strlen(sprintf(__('%s (cópia)', 'propostas'), '')))),
            'solicitante'        => $campos['solicitante'],
            'empresa_razao_social'        => $campos['empresa_razao_social'],
            'empresa_nome_fantasia'       => $campos['empresa_nome_fantasia'],
            'empresa_cnpj'                => $campos['empresa_cnpj'],
            'plugin_propostas_modelos_id' => $this->fields['plugin_propostas_modelos_id'],
            'users_id_consultor' => Session::getLoginUserID() ?: $this->fields['users_id_consultor'],
            'validade_dias'      => $campos['validade_dias'],
            'aviso_previo_dias'  => $this->fields['aviso_previo_dias'],
            'condicoes'          => $campos['condicoes'],
            'exibicao'           => $campos['exibicao'] ?? Calculo::EXIBICAO_TOTAL,
        ]);
        if (!$id) {
            return false;
        }

        self::copiarLinhas((int) $id, PropostaItem::itensDe($this->getID()), PropostaBloco::getBlocosDaProposta($this->getID()));

        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('Proposta duplicada a partir da nº %s. Confira os dados e os itens antes de gerar o link.', 'propostas'),
            $this->getNumero()
        )));

        return (int) $id;
    }

    /**
     * Copia itens e blocos para a proposta $destino (criação pelo modelo e duplicação).
     *
     * @param iterable<array<string, mixed>> $itens
     * @param iterable<array<string, mixed>> $blocos
     */
    public static function copiarLinhas(int $destino, iterable $itens, iterable $blocos): void
    {
        $falhas = 0;
        PropostaItem::$copiando = true;
        try {
            foreach ($itens as $item) {
                $falhas += (new PropostaItem())->add([
                    PropostaItem::$items_id => $destino,
                    'tipo'                  => $item['tipo'],
                    'name'                  => $item['name'],
                    'quantidade'            => $item['quantidade'],
                    'valor_unitario'        => $item['valor_unitario'],
                    'desconto_pct'          => $item['desconto_pct'],
                    'ordem'                 => $item['ordem'],
                    'regra_preco'           => $item['regra_preco'] ?? Calculo::REGRA_LIVRE,
                    'valor_modelo'          => $item['valor_modelo'] ?? null,
                ]) === false ? 1 : 0;
            }
        } finally {
            PropostaItem::$copiando = false;
        }
        foreach ($blocos as $bloco) {
            $falhas += (new PropostaBloco())->add([
                PropostaBloco::$items_id => $destino,
                'name'                   => $bloco['name'],
                'conteudo'               => $bloco['conteudo'],
                'ordem'                  => $bloco['ordem'],
                'depois_dos_valores'     => (int) ($bloco['depois_dos_valores'] ?? 0),
            ]) === false ? 1 : 0;
        }
        // Uma linha recusada (ex.: bloco sem título) deixaria a proposta incompleta sem ninguém notar.
        if ($falhas > 0) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                _n('%d linha não foi copiada para a nova proposta. Confira os itens e os blocos de texto.', '%d linhas não foram copiadas para a nova proposta. Confira os itens e os blocos de texto.', $falhas, 'propostas'),
                $falhas
            )), false, WARNING);
        }
    }

    /**
     * Gera o link público, trava a proposta e marca como enviada.
     * Um link anterior deixa de valer.
     */
    public function gerarLink(): bool
    {
        return $this->comTrava(fn (): bool => $this->gerarLinkTravado());
    }

    private function gerarLinkTravado(): bool
    {
        if (!$this->podeGerarLink()) {
            $this->avisarStatusMudou();
            return false;
        }
        if (PropostaItem::itensDe($this->getID()) === []) {
            Session::addMessageAfterRedirect(htmlescape(__('Inclua ao menos um item antes de gerar o link.', 'propostas')), false, ERROR);
            return false;
        }
        if (trim((string) $this->fields['empresa_razao_social']) === '' || !Cnpj::validar((string) $this->fields['empresa_cnpj'])) {
            Session::addMessageAfterRedirect(htmlescape(__('Informe a razão social e um CNPJ válido da empresa antes de gerar o link.', 'propostas')), false, ERROR);
            return false;
        }

        // A emissão é a data do envio; a validade conta a partir dela.
        $this->fields['data_emissao'] = date('Y-m-d');
        $expira = $this->calcularExpiracao();

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $ok = $this->atualizarInterno([
            'id'             => $this->getID(),
            'status'         => self::STATUS_ENVIADA,
            'data_emissao'   => $this->fields['data_emissao'],
            'token_hash'     => hash('sha256', $token),
            'token_cifrado'  => (new \GLPIKey())->encrypt($token),
            'token_expira'   => $expira->format('Y-m-d H:i:s'),
            // Base dos lembretes ao consultor (ação automática "lembrar"); cada link novo avisa de novo.
            'link_gerado_em'     => date('Y-m-d H:i:s'),
            'lembrete_nao_vista' => 'NULL',
            'lembrete_vencendo'  => 'NULL',
        ]);
        if ($ok) {
            Session::addMessageAfterRedirect(htmlescape(__('Link gerado. A proposta está travada para edição.', 'propostas')));
            // Chamado solucionado ou fechado (ex.: proposta expirada e reaberta) não recebe acompanhamentos: abre outro.
            if ((int) $this->fields['tickets_id'] > 0 && $this->chamadoFechado(true)) {
                $this->atualizarInterno(['id' => $this->getID(), 'tickets_id' => 0]);
            }
            if ((int) $this->fields['tickets_id'] <= 0) {
                $this->abrirChamado();
            }
            $this->adicionarAcompanhamento($this->textoDoChamado('acomp_envio', ['validade' => $expira->format('d/m/Y H:i')]));
        }

        return $ok;
    }

    /**
     * Abre o chamado da proposta (quando nenhum foi vinculado à mão) e grava o vínculo.
     * Falha não impede o link: fica no log e o consultor recebe um aviso.
     */
    private function abrirChamado(): void
    {
        global $CFG_GLPI;

        $config = \Config::getConfigurationValues(Ajustes::CONTEXTO);
        $consultor = (int) $this->fields['users_id_consultor'] ?: (int) Session::getLoginUserID();
        // Categoria e grupo do modelo de origem, se ele tiver; senão, os da configuração.
        $modelo = new Modelo();
        $do_modelo = (int) $this->fields['plugin_propostas_modelos_id'] > 0 && $modelo->getFromDB((int) $this->fields['plugin_propostas_modelos_id']);
        $link = sprintf(
            '<a href="%s">nº %s - %s</a>',
            htmlescape(rtrim((string) $CFG_GLPI['url_base'], '/') . self::getFormURLWithID($this->getID(), false)),
            htmlescape($this->getNumero()),
            htmlescape((string) $this->fields['name'])
        );
        $input = Ajustes::entradaDoChamado(
            $config,
            $do_modelo ? (int) $modelo->fields['chamado_itilcategories_id'] : 0,
            $do_modelo ? (int) $modelo->fields['chamado_groups_id'] : 0,
            $consultor,
            $this->valoresDosTextos(),
            $link
        ) + ['entities_id' => $this->entidadeDeTrabalho()];
        $categoria = (int) $input['itilcategories_id'];
        if ($categoria > 0) {
            $itilcategoria = new \ITILCategory();
            if (!$itilcategoria->getFromDB($categoria) || !Ajustes::categoriaServe($itilcategoria->fields, $input['type'])) {
                \Toolbox::logInFile('propostas', sprintf("Categoria %d não serve para o tipo %d; o chamado da proposta %d fica sem categoria.\n", $categoria, $input['type'], $this->getID()));
                $input['itilcategories_id'] = 0;
            }
        }

        try {
            $tickets_id = (int) (new \Ticket())->add($input);
        } catch (\Throwable $e) {
            \Toolbox::logInFile('propostas', sprintf("Abertura de chamado da proposta %d falhou: %s\n", $this->getID(), $e->getMessage()));
            $tickets_id = 0;
        }
        if ($tickets_id <= 0) {
            Session::addMessageAfterRedirect(htmlescape(__('Não foi possível abrir o chamado da proposta. Vincule um chamado manualmente.', 'propostas')), false, WARNING);
            return;
        }

        $this->atualizarInterno(['id' => $this->getID(), 'tickets_id' => $tickets_id]);
        Session::addMessageAfterRedirect(htmlescape(sprintf(__('Chamado %d aberto para esta proposta.', 'propostas'), $tickets_id)));
    }

    /**
     * Volta para rascunho como nova versão. O link anterior deixa de valer.
     */
    public function reabrir(): bool
    {
        return $this->comTrava(fn (): bool => $this->reabrirTravado());
    }

    private function reabrirTravado(): bool
    {
        if (!$this->podeReabrir()) {
            $this->avisarStatusMudou();
            return false;
        }

        // Antes do update: ele muda o status para rascunho.
        $teve = Regras::teveLink((string) $this->fields['status'], $this->fields['link_gerado_em'] ?? null);

        $ok = $this->atualizarInterno([
            'id'            => $this->getID(),
            'status'        => self::STATUS_RASCUNHO,
            'versao'        => (int) $this->fields['versao'] + ($teve ? 1 : 0),
            'token_hash'    => 'NULL',
            'token_cifrado' => 'NULL',
            'token_expira'  => 'NULL',
            // A recusa era da versão anterior; o histórico guarda o que foi registrado.
            'plugin_propostas_motivorecusas_id' => 0,
            'recusa_detalhe'  => 'NULL',
            'users_id_recusa' => 0,
            'recusa_em'       => 'NULL',
        ]);
        if ($ok && !$teve) {
            Session::addMessageAfterRedirect(htmlescape(__('Proposta reaberta para edição.', 'propostas')));
        } elseif ($ok) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(
                __('Proposta reaberta como versão %d. O link anterior não funciona mais.', 'propostas'),
                (int) $this->fields['versao']
            )));
            $this->adicionarAcompanhamento($this->textoDoChamado('acomp_reaberta'));
        }

        return $ok;
    }

    public function cancelar(): bool
    {
        return $this->comTrava(fn (): bool => $this->cancelarTravado());
    }

    private function cancelarTravado(): bool
    {
        if (!$this->podeCancelar()) {
            $this->avisarStatusMudou();
            return false;
        }
        // Rascunho nunca enviado com chamado vinculado à mão (ex.: o pedido do cliente): o chamado fica aberto.
        $foi_enviada = Eficiencia::enviada($this->fields);
        $anterior    = (string) $this->fields['status'];

        $input = [
            'id'            => $this->getID(),
            'status'        => self::STATUS_CANCELADA,
            'token_hash'    => 'NULL',
            'token_cifrado' => 'NULL',
            'token_expira'  => 'NULL',
        ];
        if (Regras::cancelamentoApagaLink($anterior)) {
            $input['link_gerado_em'] = 'NULL';
        }
        $ok = $this->atualizarInterno($input);
        $texto = $this->textoDoChamado('acomp_cancelada');
        if ($ok) {
            $this->adicionarAcompanhamento($texto);
        }
        // O chamado do rascunho nunca enviado (o pedido do cliente) fica livre para a próxima proposta; o acompanhamento guarda o vínculo.
        if ($ok && !$foi_enviada && (int) $this->fields['tickets_id'] > 0) {
            $this->atualizarInterno(['id' => $this->getID(), 'tickets_id' => 0]);
        }
        if ($ok && $foi_enviada && !$this->fecharChamado($texto)) {
            Session::addMessageAfterRedirect(htmlescape(__('A proposta foi cancelada, mas o chamado vinculado não pôde ser encerrado. Encerre-o à mão.', 'propostas')), false, WARNING);
        }

        return $ok;
    }

    /**
     * O cliente disse "não" por fora (telefone, e-mail): Recusada, com o motivo. O link deixa de aceitar
     * respostas e a página pública avisa que a proposta foi encerrada.
     */
    public function registrarRecusa(int $motivo, string $detalhe): bool
    {
        $dados = MotivoRecusa::ativo($motivo);
        if ($dados === null) {
            Session::addMessageAfterRedirect(htmlescape(__('Escolha o motivo da recusa na lista.', 'propostas')), false, ERROR);
            return false;
        }
        $detalhe = Regras::normalizarDetalheRecusa($detalhe);
        if (Regras::faltaDetalheRecusa($dados['exige_detalhe'], $detalhe)) {
            Session::addMessageAfterRedirect(htmlescape(sprintf(__('O motivo "%s" exige o detalhe.', 'propostas'), $dados['nome'])), false, ERROR);
            return false;
        }

        return $this->comTrava(fn (): bool => $this->registrarRecusaTravado($motivo, $detalhe));
    }

    private function registrarRecusaTravado(int $motivo, string $detalhe): bool
    {
        if (!$this->podeRecusar()) {
            $this->avisarStatusMudou();
            return false;
        }

        $ok = $this->atualizarInterno([
            'id'              => $this->getID(),
            'status'          => self::STATUS_RECUSADA,
            // O hash fica, para a página pública achar a proposta e dizer que foi encerrada; sem o
            // token cifrado, o formulário não oferece mais o link para copiar.
            'token_cifrado'   => 'NULL',
            'plugin_propostas_motivorecusas_id' => $motivo,
            'recusa_detalhe'  => $detalhe === '' ? 'NULL' : $detalhe,
            'users_id_recusa' => (int) Session::getLoginUserID(),
            'recusa_em'       => date('Y-m-d H:i:s'),
        ]);
        if (!$ok) {
            return false;
        }

        $texto = $this->textoDoChamado('acomp_recusa', [
            'motivo'  => Dropdown::getDropdownName(MotivoRecusa::getTable(), $motivo),
            'detalhe' => $detalhe === '' ? '—' : $detalhe,
        ]);
        $this->adicionarAcompanhamento($texto);
        if (!$this->fecharChamado($texto)) {
            Session::addMessageAfterRedirect(htmlescape(__('A recusa foi registrada, mas o chamado vinculado não pôde ser encerrado. Encerre-o à mão.', 'propostas')), false, WARNING);
        }

        return true;
    }

    /**
     * Fim do último dia de validade (emissão + validade em dias).
     */
    public function calcularExpiracao(): \DateTimeImmutable
    {
        return Regras::expiracao((string) $this->fields['data_emissao'], (int) $this->fields['validade_dias']);
    }

    public function isLinkExpirado(): bool
    {
        return Regras::expirado((string) ($this->fields['token_expira'] ?? ''), new \DateTimeImmutable());
    }

    /**
     * Endereço que o cliente recebe. Usa a URL externa configurada no plugin ou, sem ela, a do GLPI.
     */
    public function getLinkPublico(): ?string
    {
        if (empty($this->fields['token_cifrado'])) {
            return null;
        }
        $token = (new \GLPIKey())->decrypt($this->fields['token_cifrado']);
        if ($token === null || $token === '') {
            return null;
        }

        return self::getUrlBasePublica() . '/plugins/propostas/p/' . $token;
    }

    public static function getUrlBasePublica(): string
    {
        global $CFG_GLPI;

        $url = (string) (\Config::getConfigurationValue('plugin:propostas', 'url_publica') ?? '');
        if ($url === '') {
            $url = (string) $CFG_GLPI['url_base'];
        }

        return rtrim($url, '/');
    }

    /**
     * Procura a proposta pelo token do link (compara só o hash).
     */
    public static function buscarPorToken(string $token): ?self
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            return null;
        }
        $proposta = new self();
        if (!$proposta->getFromDBByCrit(['token_hash' => hash('sha256', $token)])) {
            return null;
        }

        return $proposta;
    }

    /**
     * Abertura do link (o endereço foi pedido): só fica na aba Acessos. Filtro de links do e-mail e
     * prévias também pedem o endereço, então isso não muda o status. Quem está logado no GLPI não conta.
     */
    public function registrarAbertura(string $ip, string $user_agent): void
    {
        if (Session::getLoginUserID() === false) {
            Acesso::registrar($this->getID(), (int) $this->fields['versao'], $ip, $user_agent);
        }
    }

    /**
     * Visualização confirmada pela página (ficou visível na tela ou foi rolada). Marca o acesso como
     * visto e, na primeira vez, muda Enviada -> Visualizada e avisa o consultor.
     */
    public function confirmarVisualizacao(string $ip, string $user_agent): void
    {
        if (Session::getLoginUserID() !== false) {
            return;
        }

        Acesso::registrar($this->getID(), (int) $this->fields['versao'], $ip, $user_agent, true);

        if ($this->fields['status'] !== self::STATUS_ENVIADA) {
            return;
        }
        $token_hash = (string) $this->fields['token_hash'];
        $mudou = $this->comTrava(fn (): bool => $this->fields['status'] === self::STATUS_ENVIADA
            && (string) $this->fields['token_hash'] === $token_hash
            && $this->atualizarInterno(['id' => $this->getID(), 'status' => self::STATUS_VISUALIZADA]));
        if ($mudou) {
            $this->notificar('aberta');
        }
    }

    /* ------------------------------------------------------------------
     * Respostas do cliente (aceite e dúvida)
     * ------------------------------------------------------------------ */

    /**
     * O cliente pode aceitar ou mandar dúvida enquanto a proposta está enviada e dentro da validade.
     */
    public function podeResponder(): bool
    {
        return Regras::podeResponder((string) $this->fields['status'], $this->isLinkExpirado());
    }

    /**
     * Código do aceite (Calculo::hashValores) com o que está gravado na proposta: gravado no aceite e
     * recalculado na aba Respostas para provar que nada mudou depois.
     *
     * @param array<string, mixed> $linha a linha do aceite (Calculo::aceiteDaLinha), com o CPF em 'cpf'
     */
    public function calcularHashValores(array $linha): string
    {
        $chave = (new \GLPIKey())->get();
        if ($chave === null || $chave === '') {
            throw new \RuntimeException('Proposta: código do aceite sem a chave do GLPI.');
        }

        // Valores crus, como gravados.
        $cabecalho = [
            'numero'        => $this->getNumero(),
            'versao'        => (int) $this->fields['versao'],
            'titulo'        => (string) $this->fields['name'],
            'emissao'       => (string) $this->fields['data_emissao'],
            'validade_dias' => (int) $this->fields['validade_dias'],
            'aviso_previo'  => (int) $this->fields['aviso_previo_dias'],
            'condicoes'     => (string) $this->fields['condicoes'],
            'razao_social'  => (string) $this->fields['empresa_razao_social'],
            'cnpj'          => (string) $this->fields['empresa_cnpj'],
            'nome_fantasia' => (string) $this->fields['empresa_nome_fantasia'],
            'solicitante'   => (string) $this->fields['solicitante'],
            'exibicao'      => (string) $this->fields['exibicao'],
        ];
        [$cargo, $aceite] = Calculo::aceiteDaLinha($linha);

        return Calculo::hashValores($cabecalho, PropostaItem::itensDe($this->getID()), $this->blocosDoCliente(), $cargo, $aceite, $chave);
    }

    /**
     * Blocos de texto como o cliente vê: a mesma lista vai para a página e para o código do aceite.
     *
     * @return list<array{titulo: string, conteudo: string, depois: bool}>
     */
    private function blocosDoCliente(): array
    {
        return array_map(
            static fn (array $b): array => ['titulo' => (string) $b['name'], 'conteudo' => (string) $b['conteudo'], 'depois' => !empty($b['depois_dos_valores'])],
            PropostaBloco::getBlocosDaProposta($this->getID())
        );
    }

    /**
     * Ainda é a mesma versão/link que o cliente abriu e ela ainda aceita resposta.
     */
    private function mesmaVersaoRespondivel(string $token_hash, int $versao): bool
    {
        return Regras::mesmaVersaoRespondivel(
            (string) $this->fields['status'],
            $this->isLinkExpirado(),
            (string) $this->fields['token_hash'],
            $token_hash,
            (int) $this->fields['versao'],
            $versao
        );
    }

    /**
     * @return list<string> mensagens de erro (vazio = aceite registrado)
     */
    public function aceitar(string $nome, string $cpf, string $cargo, bool $declaracao, string $ip, string $user_agent, string $declaracao_hash = ''): array
    {
        $nome  = Regras::normalizarNome($nome);
        $cargo = Regras::normalizarNome($cargo);
        // A frase é configurável: grava a que o cliente leu, e só se ela não mudou desde que a página abriu.
        $texto_declaracao = $this->textoDaDeclaracao();
        $erros = [];
        if (!$this->podeResponder()) {
            $erros[] = 'Esta proposta não pode mais ser aceita.';
        } elseif (!Regras::declaracaoConfere($texto_declaracao, $declaracao_hash)) {
            $erros[] = 'O texto da declaração mudou desde que a página foi aberta. Leia a declaração de novo e confirme.';
        }
        $erros = [...$erros, ...Regras::errosDoAceite($nome, $cpf, $cargo, $declaracao)];
        if ($erros !== []) {
            return $erros;
        }

        $digitos    = Cpf::somenteDigitos($cpf);
        $token_hash = (string) $this->fields['token_hash'];
        $versao     = (int) $this->fields['versao'];
        $registro   = $this->comTrava(function () use ($token_hash, $versao, $nome, $cargo, $digitos, $ip, $user_agent, $texto_declaracao): ?array {
            // Relido sob trava: outra resposta, reabrir ou cancelar podem ter mudado a proposta.
            if (!$this->mesmaVersaoRespondivel($token_hash, $versao)) {
                return null;
            }
            // O momento entra no código e fica gravado como número (momento_aceite): a data em texto
            // mudaria com o fuso do MySQL e do PHP quando fosse lida de novo.
            $momento = time();
            // O que entra no código é gravado tal como foi usado; a aba Respostas lê de volta pela mesma função.
            $linha = [
                'nome'           => $nome,
                'cargo'          => $cargo,
                'declaracao'     => $texto_declaracao,
                'momento_aceite' => $momento,
            ];
            $hash = $this->calcularHashValores($linha + ['cpf' => $digitos]);
            $id = Resposta::registrar($linha + [
                'plugin_propostas_propostas_id' => $this->getID(),
                'tipo'                          => Resposta::TIPO_ACEITE,
                'versao'                        => (int) $this->fields['versao'],
                'cpf_cifrado'                   => (new \GLPIKey())->encrypt($digitos),
                'cpf_mascarado'                 => Cpf::mascarar($digitos),
                'hash_valores'                  => $hash,
                'hash_formato'                  => Calculo::HASH_FORMATO_ATUAL,
                // O relatório filtra o período por date_creation e mostra o momento: os dois no mesmo segundo,
                // senão um aceite na virada do mês ficaria fora dos dois meses.
                'date_creation'                 => date('Y-m-d H:i:s', $momento),
                'ip'                            => mb_substr($ip, 0, 45),
                'user_agent'                    => mb_substr(mb_scrub($user_agent, 'UTF-8'), 0, 255),
                'users_id_logado'               => (int) (Session::getLoginUserID() ?: 0),
            ]);
            // Sem o status gravado, o aceite ficaria registrado e a proposta continuaria respondível:
            // a exceção desfaz tudo (comTrava).
            $this->atualizarInterno([
                'id'            => $this->getID(),
                'status'        => self::STATUS_ACEITA,
            ]) || throw new \RuntimeException('Proposta: o status do aceite não foi gravado.');

            return ['id' => $id, 'hash' => $hash];
        }, null);
        if ($registro === null) {
            return ['Esta proposta não pode mais ser aceita.'];
        }
        ['id' => $id, 'hash' => $hash] = $registro;

        $codigo = Calculo::codigo($hash);
        $texto = $this->textoDoChamado('acomp_aceite', ['codigo' => $codigo]);
        $this->adicionarAcompanhamento($texto);
        $this->fecharChamado($texto);
        $this->notificar('aceita', ['resposta_id' => $id, 'nome' => $nome, 'codigo' => $codigo, 'mensagem' => '']);

        return [];
    }

    /**
     * @return list<string> mensagens de erro (vazio = dúvida registrada)
     */
    public function registrarDuvida(string $nome, string $mensagem, string $ip, string $user_agent): array
    {
        $nome     = Regras::normalizarNome($nome);
        // Troca bytes que não são UTF-8 válido: senão o MySQL recusa o INSERT e a página dá erro 500.
        $mensagem = trim(str_replace("\r\n", "\n", mb_scrub($mensagem, 'UTF-8')));
        $erros = [];
        if (!$this->podeResponder()) {
            $erros[] = 'Esta proposta não aceita mais dúvidas por aqui. Fale com o seu consultor.';
        }
        $erros = [...$erros, ...Regras::errosDaDuvida($nome, $mensagem)];
        if ($erros !== []) {
            return $erros;
        }

        $token_hash = (string) $this->fields['token_hash'];
        $versao     = (int) $this->fields['versao'];
        $id = $this->comTrava(function () use ($token_hash, $versao, $nome, $mensagem, $ip, $user_agent): int|string {
            if (!$this->mesmaVersaoRespondivel($token_hash, $versao)) {
                return 'Esta proposta não aceita mais dúvidas por aqui. Fale com o seu consultor.';
            }
            if (countElementsInTable(Resposta::TABELA, [
                'plugin_propostas_propostas_id' => $this->getID(),
                'tipo'                          => Resposta::TIPO_DUVIDA,
                'date_creation'                 => ['>=', date('Y-m-d H:i:s', time() - DAY_TIMESTAMP)],
            // Limite da configuração: evita encher o chamado e o e-mail do consultor.
            ]) >= Ajustes::numero('duvidas_por_dia')) {
                return 'Esta proposta já recebeu muitas dúvidas hoje. Fale direto com o seu consultor.';
            }
            $id = Resposta::registrar([
                'plugin_propostas_propostas_id' => $this->getID(),
                'tipo'                          => Resposta::TIPO_DUVIDA,
                'versao'                        => (int) $this->fields['versao'],
                'nome'                          => $nome,
                'mensagem'                      => $mensagem,
                'ip'                            => mb_substr($ip, 0, 45),
                'user_agent'                    => mb_substr(mb_scrub($user_agent, 'UTF-8'), 0, 255),
                'users_id_logado'               => (int) (Session::getLoginUserID() ?: 0),
            ]);
            $this->atualizarInterno([
                'id'            => $this->getID(),
                'status'        => self::STATUS_DUVIDA,
            ]) || throw new \RuntimeException('Proposta: o status da dúvida não foi gravado.');

            return $id;
        }, 'Esta proposta não aceita mais dúvidas por aqui. Fale com o seu consultor.');
        if (is_string($id)) {
            return [$id];
        }

        $this->adicionarAcompanhamento($this->textoDoChamado('acomp_duvida', ['cliente' => $nome, 'mensagem' => $mensagem]));
        $this->notificar('duvida', ['resposta_id' => $id, 'nome' => $nome, 'codigo' => '', 'mensagem' => $mensagem]);

        return [];
    }

    /**
     * Valores dos marcadores dos textos do chamado (configuração > Textos).
     *
     * @return array<string, string|int>
     */
    private function valoresDosTextos(): array
    {
        $empresa = trim((string) $this->fields['empresa_razao_social']);

        return [
            'numero'  => $this->getNumero(),
            'versao'  => (int) $this->fields['versao'],
            'nome'    => (string) $this->fields['name'],
            'empresa' => $empresa !== '' ? $empresa : (string) $this->fields['name'],
            'cnpj'    => (string) $this->fields['empresa_cnpj'],
        ];
    }

    /**
     * Texto configurado de um acompanhamento ou solução, em HTML, com os marcadores preenchidos.
     *
     * @param array<string, string|int> $extras marcadores próprios do evento (código, motivo, dúvida...)
     */
    private function textoDoChamado(string $chave, array $extras = []): string
    {
        return Ajustes::preencherHtml(Ajustes::texto($chave), $extras + $this->valoresDosTextos());
    }

    /**
     * Acompanhamento privado no chamado vinculado, se houver (envio, aceite, dúvida, cancelamento
     * e expiração). Sem notificação do chamado: o consultor já recebe a do plugin.
     */
    private function adicionarAcompanhamento(string $html): void
    {
        $tickets_id = (int) $this->fields['tickets_id'];
        if ($tickets_id <= 0 || $this->chamadoFechado()) {
            return;
        }

        try {
            $gravado = (new \ITILFollowup())->add([
                'itemtype'      => \Ticket::class,
                'items_id'      => $tickets_id,
                'content'       => $html,
                'is_private'    => 1,
                '_disablenotif' => true,
                // Registro do plugin: nunca reabre um chamado solucionado.
                '_no_reopen'    => 1,
            ]);
            if ($gravado === false) {
                \Toolbox::logInFile('propostas', sprintf("Acompanhamento no chamado %d não foi gravado.\n", $tickets_id));
            }
        } catch (\Throwable $e) {
            \Toolbox::logInFile('propostas', sprintf("Acompanhamento no chamado %d falhou: %s\n", $tickets_id, $e->getMessage()));
        }
    }

    /** Ação recusada porque a tela estava desatualizada (outra pessoa mudou o status): diz o status atual. */
    private function avisarStatusMudou(): void
    {
        Session::addMessageAfterRedirect(htmlescape(sprintf(
            __('A proposta mudou de status (agora: %s). Recarregue a página e tente de novo.', 'propostas'),
            self::getStatusList()[(string) $this->fields['status']] ?? (string) $this->fields['status']
        )), false, ERROR);
    }

    /**
     * O chamado vinculado não serve mais? Fechado, na lixeira ou apagado: não recebe acompanhamentos,
     * então o próximo link abre outro chamado. No envio, solucionado também não serve: o GLPI pode
     * fechá-lo sozinho durante a validade do link (validarVinculos recusa o mesmo à mão).
     */
    private function chamadoFechado(bool $solucionado_tambem = false): bool
    {
        $tickets_id = (int) $this->fields['tickets_id'];
        if ($tickets_id <= 0) {
            return false;
        }
        $ticket = new \Ticket();

        return !$ticket->getFromDB($tickets_id)
            || !empty($ticket->fields['is_deleted'])
            || Regras::chamadoPronto((int) $ticket->fields['status'], $solucionado_tambem, $ticket->getSolvedStatusArray(), $ticket->getClosedStatusArray());
    }

    /**
     * Fecha o chamado vinculado (aceite e expiração): registra a solução e fecha, sem notificação do
     * chamado. Falha não quebra o aceite nem a expiração: fica no log do plugin e num acompanhamento
     * privado no chamado, para alguém fechar à mão.
     *
     * @return bool false quando o chamado ficou aberto
     */
    private function fecharChamado(string $solucao): bool
    {
        $tickets_id = (int) $this->fields['tickets_id'];
        $ticket = new \Ticket();
        $config = \Config::getConfigurationValues(Ajustes::CONTEXTO, [...array_keys(Ajustes::OPCOES), 'chamado_solutiontypes_id']);
        // "Só solucionar": o GLPI fecha depois, pelo prazo da entidade, e o cliente interno pode reabrir.
        $solucionar = Ajustes::opcaoDe($config, 'chamado_encerramento') === 'solucionar';
        $tipo_solucao = max(0, (int) ($config['chamado_solutiontypes_id'] ?? 0));
        $pronto = static fn (): bool => Regras::chamadoPronto((int) $ticket->fields['status'], $solucionar, $ticket->getSolvedStatusArray(), $ticket->getClosedStatusArray());
        if ($tickets_id <= 0 || !$ticket->getFromDB($tickets_id) || $pronto()) {
            return true;
        }

        // O aceite chega pela página pública, sem usuário logado: sem o direito de atualizar chamados,
        // o GLPI recusa a mudança de status. O fechamento roda como sistema (Session::callAsSystem,
        // GLPI 11), só aqui. A expiração já roda como ação automática, onde o GLPI não confere direitos.
        $consultor = (int) $this->fields['users_id_consultor'];
        $fechar = static function () use ($ticket, $tickets_id, $solucao, $solucionar, $tipo_solucao, $consultor): void {
            $usuario = new \User();
            $local = $consultor > 0 && $usuario->getFromDB($consultor) ? (int) $usuario->fields['locations_id'] : 0;
            $novo_local = Regras::localizacaoParaFechar((int) $ticket->fields['locations_id'], $local);
            if ($novo_local > 0) {
                $ticket->update(['id' => $tickets_id, 'locations_id' => $novo_local, '_disablenotif' => true]);
                $ticket->getFromDB($tickets_id);
            }
            if (!in_array((int) $ticket->fields['status'], $ticket->getSolvedStatusArray(), false)) {
                (new \ITILSolution())->add([
                    'itemtype'      => \Ticket::class,
                    'items_id'      => $tickets_id,
                    'content'       => $solucao,
                    '_disablenotif' => true,
                ] + ($tipo_solucao > 0 ? ['solutiontypes_id' => $tipo_solucao] : []));
            }
            if ($solucionar) {
                return;
            }
            $ticket->getFromDB($tickets_id);
            if (!in_array((int) $ticket->fields['status'], $ticket->getClosedStatusArray(), false)) {
                $ticket->update([
                    'id'            => $tickets_id,
                    'status'        => \CommonITILObject::CLOSED,
                    '_disablenotif' => true,
                ]);
            }
        };

        $fechado = false;
        try {
            if (method_exists(Session::class, 'callAsSystem')) {
                Session::callAsSystem($fechar);
            } else {
                $fechar();
            }
            $ticket->getFromDB($tickets_id);
            $fechado = $pronto();
            if (!$fechado) {
                \Toolbox::logInFile('propostas', sprintf("Chamado %d da proposta %d não foi encerrado (status %d).\n", $tickets_id, $this->getID(), (int) $ticket->fields['status']));
            }
        } catch (\Throwable $e) {
            \Toolbox::logInFile('propostas', sprintf("Fechamento do chamado %d falhou: %s\n", $tickets_id, $e->getMessage()));
        }
        if (!$fechado) {
            // Em geral é regra do chamado (campo obrigatório, como técnico ou localização).
            $this->adicionarAcompanhamento('<p><strong>O chamado não foi encerrado automaticamente.</strong> O GLPI recusou a solução ou o fechamento (confira os campos obrigatórios). Encerre-o à mão.</p>');
        }

        return $fechado;
    }

    /**
     * Dispara a notificação sem nunca quebrar a resposta do cliente.
     *
     * @param array<string, mixed> $resposta
     */
    private function notificar(string $evento, array $resposta = []): void
    {
        try {
            \NotificationEvent::raiseEvent($evento, $this, ['resposta' => $resposta]);
        } catch (\Throwable $e) {
            \Toolbox::logInFile('propostas', sprintf("Notificação '%s' da proposta %d falhou: %s\n", $evento, $this->getID(), $e->getMessage()));
        }
    }

    /**
     * Dados da página pública, já formatados (a página não tem sessão nem preferências de usuário).
     *
     * @return array<string, mixed>
     */
    public function getDadosPublicos(): array
    {
        $numero = static fn (float $v): string => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
        $cores = ['#2563eb', '#0ea5e9', '#8b5cf6', '#10b981', '#f59e0b', '#ef4444', '#14b8a6', '#6366f1'];

        $totais = $this->getTotais();
        $grupos = [Calculo::TIPO_RECORRENTE => [], Calculo::TIPO_PONTUAL => []];
        foreach (PropostaItem::itensDe($this->getID()) as $i => $item) {
            $subtotal = Calculo::subtotal($item['quantidade'], $item['valor_unitario'], $item['desconto_pct']);
            $total_tipo = $totais[$item['tipo']] ?? 0.0;
            $grupos[$item['tipo']][] = [
                'nome'        => (string) $item['name'],
                'quantidade'  => $numero((float) $item['quantidade']),
                // Preço de uma unidade com as casas do próprio preço (R$ 0,0125), como fica no aceite.
                'unitario'    => Calculo::moeda($item['valor_unitario']),
                'desconto'    => (float) $item['desconto_pct'] > 0 ? $numero((float) $item['desconto_pct']) . '%' : null,
                'subtotal'    => Calculo::moeda($subtotal),
                // Exibição por unidade: com quantidade diferente de 1, o cartão mostra a conta.
                'quantidade_um' => abs((float) $item['quantidade'] - 1.0) < 0.00001,
                // Exibição por unidade: o preço de uma unidade já com o desconto (de/por), que fecha com o subtotal.
                'final'       => Calculo::moeda(Calculo::precoUnitarioExibido($item['quantidade'], $item['valor_unitario'], $item['desconto_pct'])),
                'percentual'  => $total_tipo > 0 ? round($subtotal / $total_tipo * 100, 2) : 0,
                'cor'         => $cores[$i % count($cores)],
            ];
        }

        $consultor = '';
        if ((int) $this->fields['users_id_consultor'] > 0) {
            $user = new \User();
            if ($user->getFromDB((int) $this->fields['users_id_consultor'])) {
                $consultor = $user->getFriendlyName();
            }
        }

        $emissao = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $this->fields['data_emissao']);

        $aceite = null;
        if ($this->fields['status'] === self::STATUS_ACEITA) {
            $row = Resposta::getAceite($this->getID(), (int) $this->fields['versao']);
            if ($row !== null) {
                $quando = new \DateTimeImmutable(Resposta::dataExibida($row));
                $aceite = [
                    'data'   => $quando->format('d/m/Y') . ' às ' . $quando->format('H:i'),
                    'codigo' => Calculo::codigo($row['hash_valores']),
                ];
            }
        }

        return [
            'status'        => (string) $this->fields['status'],
            'pode_responder'=> $this->podeResponder(),
            'aceite'        => $aceite,
            'numero'        => $this->getNumero(),
            'titulo'        => (string) $this->fields['name'],
            // Topo sem repetir a razão social: título sem ela no fim e nome fantasia só quando é outro nome.
            'subtitulo'     => Cabecalho::subtitulo((string) $this->fields['name'], (string) $this->fields['empresa_razao_social']),
            'empresa'       => [
                'razao_social'  => (string) $this->fields['empresa_razao_social'],
                'nome_fantasia' => Cabecalho::nomeFantasia(
                    (string) $this->fields['empresa_nome_fantasia'],
                    (string) $this->fields['empresa_razao_social']
                ),
                'cnpj'          => Cnpj::formatar((string) $this->fields['empresa_cnpj']),
            ],
            'blocos'        => $this->blocosDoCliente(),
            'versao'        => (int) $this->fields['versao'],
            'emissao'       => $emissao ? $emissao->format('d/m/Y') : '',
            'validade_dias' => (int) $this->fields['validade_dias'],
            'valida_ate'    => Regras::dataDeValidade($this->fields['token_expira'] ?? null, (string) $this->fields['data_emissao'], (int) $this->fields['validade_dias']),
            'solicitante'   => (string) $this->fields['solicitante'],
            'consultor'     => $consultor,
            'condicoes'     => (string) $this->fields['condicoes'],
            'exibicao'      => Calculo::exibicaoValida($this->fields['exibicao'] ?? null),
            'recorrentes'   => $grupos[Calculo::TIPO_RECORRENTE],
            'pontuais'      => $grupos[Calculo::TIPO_PONTUAL],
            'total_mensal'  => Calculo::moeda($totais[Calculo::TIPO_RECORRENTE]),
            'total_unico'   => Calculo::moeda($totais[Calculo::TIPO_PONTUAL]),
            'declaracao'    => $declaracao = $this->textoDaDeclaracao(),
            'declaracao_hash' => hash('sha256', $declaracao),
        ];
    }

    /** Frase da declaração do aceite, como o cliente lê (configurável); a do momento do aceite fica gravada com ele. */
    public function textoDaDeclaracao(): string
    {
        return Ajustes::preencher(Ajustes::texto('declaracao'), [
            'empresa' => (string) $this->fields['empresa_razao_social'],
            'cnpj'    => Cnpj::formatar((string) $this->fields['empresa_cnpj']),
        ]);
    }

    /**
     * Número exibido ao cliente (ex.: 00069).
     */
    public function getNumero(): string
    {
        return $this->isNewItem() ? '' : sprintf('%05d', $this->getID());
    }

    /**
     * Soma os subtotais dos itens por tipo.
     *
     * @return array{recorrente: float, pontual: float}
     */
    public function getTotais(): array
    {
        return Calculo::totais(PropostaItem::itensDe($this->getID()));
    }

    /**
     * @return array{recorrente: string, pontual: string}
     */
    public function getTotaisFormatados(): array
    {
        return array_map(static fn (float $v): string => Html::formatNumber($v, false, 2), $this->getTotais());
    }

    /**
     * Proposta com aceite não pode ser excluída: levaria junto a prova do aceite
     * (respostas, código de verificação, acessos e histórico).
     */
    /**
     * Excluir de vez confere de novo com a linha travada: entre a tela e o DELETE, outra pessoa pode ter gerado o
     * link (e aberto o chamado) ou reaberto a proposta. A limpeza dos itens e o DELETE ficam na mesma transação.
     * Vale para o formulário e para a ação em massa.
     */
    public function delete(array $input, $force = false, $history = true)
    {
        $id = (int) ($input['id'] ?? 0);
        if (!$force || $id <= 0 || !$this->getFromDB($id)) {
            return parent::delete($input, $force, $history);
        }

        return $this->comTrava(function () use ($input, $force, $history): bool {
            if ($this->temAceite() || !Regras::podeExcluir((string) $this->fields['status'], (int) $this->fields['versao'])) {
                $this->avisarStatusMudou();
                return false;
            }
            return parent::delete($input, $force, $history);
        });
    }

    public function canPurgeItem(): bool
    {
        if (!parent::canPurgeItem() || !$this->visivelParaUsuario()) {
            return false;
        }
        return !$this->temAceite() && Regras::podeExcluir((string) $this->fields['status'], (int) $this->fields['versao']);
    }

    public function temAceite(): bool
    {
        return countElementsInTable(Resposta::TABELA, [
            'plugin_propostas_propostas_id' => $this->getID(),
            'tipo'                          => Resposta::TIPO_ACEITE,
        ]) > 0;
    }

    /**
     * Entidade em que o usuário pode criar a cópia ou o chamado: a da proposta, se ele tem acesso
     * direto a ela; senão (proposta recursiva de uma entidade acima), a entidade ativa.
     */
    private function entidadeDeTrabalho(): int
    {
        $entidade = (int) $this->fields['entities_id'];

        return Session::haveAccessToEntity($entidade) ? $entidade : (int) Session::getActiveEntity();
    }

    public function post_purgeItem(): void
    {
        Equipe::sincronizarChamados([(int) ($this->fields['tickets_id'] ?? 0)]);
    }

    public function cleanDBonPurge(): void
    {
        global $DB;

        $this->deleteChildrenAndRelationsFromDb([PropostaItem::class, PropostaBloco::class]);
        foreach ([Resposta::TABELA, Acesso::TABELA] as $tabela) {
            $DB->delete($tabela, ['plugin_propostas_propostas_id' => $this->getID()]);
        }
    }

    public function rawSearchOptions(): array
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => __('Characteristics'),
        ];

        $tab[] = [
            'id'            => 1,
            'table'         => self::getTable(),
            'field'         => 'name',
            'name'          => __('Name'),
            'datatype'      => 'itemlink',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'            => 2,
            'table'         => self::getTable(),
            'field'         => 'id',
            'name'          => __('ID'),
            'datatype'      => 'number',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'         => 3,
            'table'      => self::getTable(),
            'field'      => 'status',
            'name'       => __('Status'),
            'datatype'   => 'specific',
            'searchtype' => ['equals', 'notequals'],
            // Só as ações da proposta mudam o status.
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => 4,
            'table'    => self::getTable(),
            'field'    => 'data_emissao',
            'name'     => __('Emissão', 'propostas'),
            'datatype' => 'date',
            // Campo interno (CAMPOS_INTERNOS): a atualização o descarta.
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'        => 5,
            'table'     => 'glpi_users',
            'field'     => 'name',
            'linkfield' => 'users_id_consultor',
            'name'      => __('Consultor', 'propostas'),
            'datatype'  => 'dropdown',
            'right'     => 'all',
        ];

        $tab[] = [
            'id'        => 6,
            'table'     => 'glpi_tickets',
            'field'     => 'name',
            'linkfield' => 'tickets_id',
            'name'      => __('Chamado vinculado', 'propostas'),
            'datatype'  => 'dropdown',
        ];

        $tab[] = [
            'id'       => 7,
            'table'    => self::getTable(),
            'field'    => 'solicitante',
            'name'     => __('Solicitado por', 'propostas'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => 8,
            'table'    => self::getTable(),
            'field'    => 'versao',
            'name'     => __('Versão', 'propostas'),
            'datatype' => 'integer',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => 9,
            'table'    => self::getTable(),
            'field'    => 'validade_dias',
            'name'     => __('Validade (dias)', 'propostas'),
            'datatype' => 'integer',
            // Sem min/max, a ação em massa oferece 0 a 100 (padrão do Dropdown::showNumber).
            'min'      => Calculo::VALIDADE_MINIMA,
            'max'      => Calculo::VALIDADE_MAXIMA,
        ];

        $tab[] = ['id' => 10, 'table' => self::getTable(), 'field' => 'empresa_razao_social', 'name' => __('Razão social', 'propostas'), 'datatype' => 'string'];
        $tab[] = ['id' => 11, 'table' => self::getTable(), 'field' => 'empresa_cnpj', 'name' => __('CNPJ', 'propostas'), 'datatype' => 'string'];
        $tab[] = ['id' => 12, 'table' => self::getTable(), 'field' => 'empresa_nome_fantasia', 'name' => __('Nome fantasia', 'propostas'), 'datatype' => 'string'];
        $tab[] = [
            'id'            => 13,
            'table'         => Modelo::getTable(),
            'field'         => 'name',
            'linkfield'     => 'plugin_propostas_modelos_id',
            'name'          => Modelo::getTypeName(1),
            'datatype'      => 'dropdown',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => 16,
            'table'    => self::getTable(),
            'field'    => 'comment',
            'name'     => __('Comments'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id'            => 19,
            'table'         => self::getTable(),
            'field'         => 'date_mod',
            'name'          => __('Last update'),
            'datatype'      => 'datetime',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'            => 121,
            'table'         => self::getTable(),
            'field'         => 'date_creation',
            'name'          => __('Creation date'),
            'datatype'      => 'datetime',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => 80,
            'table'    => 'glpi_entities',
            'field'    => 'completename',
            'name'     => \Entity::getTypeName(1),
            'datatype' => 'dropdown',
        ];

        $tab[] = ['id' => 30, 'table' => self::getTable(), 'field' => 'aviso_previo_dias', 'name' => __('Aviso prévio (dias)', 'propostas'), 'datatype' => 'integer', 'nosearch' => true, 'nodisplay' => true, 'massiveaction' => false];
        $tab[] = ['id' => 31, 'table' => self::getTable(), 'field' => 'condicoes', 'name' => __('Condições comerciais', 'propostas'), 'datatype' => 'text', 'nosearch' => true, 'nodisplay' => true, 'massiveaction' => false];
        $tab[] = ['id' => 32, 'table' => self::getTable(), 'field' => 'exibicao', 'name' => __('Valores na página do cliente', 'propostas'), 'datatype' => 'string', 'nosearch' => true, 'nodisplay' => true, 'massiveaction' => false];
        // Com opção de busca, a mudança entra no histórico da proposta (o GLPI só registra campos com opção).
        $tab[] = ['id' => 33, 'table' => MotivoRecusa::getTable(), 'field' => 'name', 'name' => __('Motivo da recusa', 'propostas'), 'datatype' => 'dropdown', 'massiveaction' => false];
        $tab[] = ['id' => 34, 'table' => self::getTable(), 'field' => 'recusa_detalhe', 'name' => __('Detalhe da recusa', 'propostas'), 'datatype' => 'string', 'massiveaction' => false];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        if ($field === 'status') {
            return htmlescape(self::getStatusList()[$values[$field]] ?? (string) $values[$field]);
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    public static function getSpecificValueToSelect($field, $name = '', $values = '', array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }
        $options['display'] = false;
        if ($field === 'status') {
            $options['value'] = $values[$field];
            return Dropdown::showFromArray($name, self::getStatusList(), $options);
        }

        return parent::getSpecificValueToSelect($field, $name, $values, $options);
    }
}
