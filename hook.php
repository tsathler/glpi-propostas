<?php

/**
 * Propostas - instalação e desinstalação.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

function plugin_propostas_install(): bool
{
    global $DB;

    $charset   = DBConnection::getDefaultCharset();
    $collation = DBConnection::getDefaultCollation();
    $sign      = DBConnection::getDefaultPrimaryKeySignOption();
    $migration = new Migration(PLUGIN_PROPOSTAS_VERSION);

    // Proposta (cabeçalho). Os campos do token já existem para a etapa 2 (link público).
    $table = 'glpi_plugin_propostas_propostas';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                 INT {$sign} NOT NULL AUTO_INCREMENT,
            `entities_id`        INT {$sign} NOT NULL DEFAULT 0,
            `is_recursive`       TINYINT NOT NULL DEFAULT 0,
            `name`               VARCHAR(255) DEFAULT NULL,
            `versao`             INT NOT NULL DEFAULT 1,
            `status`             VARCHAR(20) NOT NULL DEFAULT 'rascunho',
            `solicitante`        VARCHAR(255) DEFAULT NULL,
            `users_id_consultor` INT {$sign} NOT NULL DEFAULT 0,
            `tickets_id`         INT {$sign} NOT NULL DEFAULT 0,
            `data_emissao`       DATE DEFAULT NULL,
            `validade_dias`      INT NOT NULL DEFAULT 15,
            `aviso_previo_dias`  INT NOT NULL DEFAULT 60,
            `condicoes`          LONGTEXT,
            `comment`            TEXT,
            `token_hash`         CHAR(64) DEFAULT NULL,
            `token_expira`       TIMESTAMP NULL DEFAULT NULL,
            `date_creation`      TIMESTAMP NULL DEFAULT NULL,
            `date_mod`           TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `name` (`name`),
            KEY `status` (`status`),
            KEY `users_id_consultor` (`users_id_consultor`),
            KEY `tickets_id` (`tickets_id`),
            UNIQUE KEY `token_hash` (`token_hash`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 0.2.0: token do link guardado cifrado com a chave do GLPI, para o consultor poder copiar o link de novo.
    // A busca pelo link usa só o token_hash.
    $migration->addField($table, 'token_cifrado', 'text', ['after' => 'token_hash']);
    $migration->migrationOneTable($table);

    // Itens da proposta (recorrentes ou pontuais).
    $table = 'glpi_plugin_propostas_propostaitems';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                            INT {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_propostas_propostas_id` INT {$sign} NOT NULL DEFAULT 0,
            `tipo`                          VARCHAR(20) NOT NULL DEFAULT 'recorrente',
            `name`                          VARCHAR(255) DEFAULT NULL,
            `quantidade`                    DECIMAL(15,2) NOT NULL DEFAULT 1.00,
            `valor_unitario`                DECIMAL(20,4) NOT NULL DEFAULT 0.0000,
            `desconto_pct`                  DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `ordem`                         INT NOT NULL DEFAULT 0,
            `date_creation`                 TIMESTAMP NULL DEFAULT NULL,
            `date_mod`                      TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_propostas_propostas_id` (`plugin_propostas_propostas_id`),
            KEY `tipo` (`tipo`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 0.3.0: respostas do cliente (aceite e dúvida). CPF guardado cifrado com a chave do GLPI.
    $table = 'glpi_plugin_propostas_respostas';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                            INT {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_propostas_propostas_id` INT {$sign} NOT NULL DEFAULT 0,
            `tipo`                          VARCHAR(20) NOT NULL DEFAULT '',
            `versao`                        INT NOT NULL DEFAULT 1,
            `nome`                          VARCHAR(255) DEFAULT NULL,
            `cpf_cifrado`                   TEXT,
            `cpf_mascarado`                 VARCHAR(20) DEFAULT NULL,
            `mensagem`                      TEXT,
            `hash_valores`                  CHAR(64) DEFAULT NULL,
            `ip`                            VARCHAR(45) DEFAULT NULL,
            `user_agent`                    VARCHAR(255) DEFAULT NULL,
            `date_creation`                 TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_propostas_propostas_id` (`plugin_propostas_propostas_id`),
            KEY `tipo` (`tipo`),
            KEY `date_creation` (`date_creation`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 0.3.0: cada abertura do link por quem não está logado no GLPI.
    $table = 'glpi_plugin_propostas_acessos';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                            INT {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_propostas_propostas_id` INT {$sign} NOT NULL DEFAULT 0,
            `versao`                        INT NOT NULL DEFAULT 1,
            `ip`                            VARCHAR(45) DEFAULT NULL,
            `user_agent`                    VARCHAR(255) DEFAULT NULL,
            `date_creation`                 TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_propostas_propostas_id` (`plugin_propostas_propostas_id`),
            KEY `date_creation` (`date_creation`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 0.3.0: envios (aceite/dúvida) por IP, para o limite por hora. Só o hash do IP; linhas com
    // mais de 1 hora são apagadas a cada envio.
    $table = 'glpi_plugin_propostas_tentativas';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`            INT {$sign} NOT NULL AUTO_INCREMENT,
            `ip_hash`       CHAR(64) NOT NULL,
            `date_creation` TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `ip_data` (`ip_hash`, `date_creation`),
            KEY `date_creation` (`date_creation`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 0.4.0: ação automática diária que marca como Expirada a proposta enviada com o link vencido.
    // register() não duplica se já existir.
    CronTask::register('GlpiPlugin\\Propostas\\Proposta', 'expirar', DAY_TIMESTAMP, [
        'comment' => 'Marca como expiradas as propostas enviadas que passaram da validade',
        'mode'    => CronTask::MODE_EXTERNAL,
        'state'   => CronTask::STATE_WAITING,
    ]);

    // 1.10.0: ação automática diária que lembra o consultor (proposta não vista ou perto de vencer).
    CronTask::register('GlpiPlugin\\Propostas\\Proposta', 'lembrar', DAY_TIMESTAMP, [
        'comment' => 'Avisa o consultor de proposta ainda não vista pelo cliente ou perto de vencer',
        'mode'    => CronTask::MODE_EXTERNAL,
        'state'   => CronTask::STATE_WAITING,
    ]);

    // 1.8.0: ação automática diária que apaga IP e navegador antigos (LGPD).
    CronTask::register('GlpiPlugin\\Propostas\\Acesso', 'limpar', DAY_TIMESTAMP, [
        'comment' => 'Apaga IP e navegador de acessos e dúvidas mais antigos que o prazo configurado (LGPD)',
        'mode'    => CronTask::MODE_EXTERNAL,
        'state'   => CronTask::STATE_WAITING,
    ]);

    // 0.3.0: notificações para o consultor (aberta, aceita, dúvida). Só cria o que não existir.
    GlpiPlugin\Propostas\NotificationTargetProposta::instalar();

    // 1.1.0: modelo de origem e empresa cliente na proposta; cargo e formato do hash no aceite.
    $table = 'glpi_plugin_propostas_propostas';
    $migration->addField($table, 'plugin_propostas_modelos_id', "int {$sign} NOT NULL DEFAULT 0", ['after' => 'tickets_id']);
    $migration->addField($table, 'empresa_razao_social', 'string', ['after' => 'solicitante']);
    $migration->addField($table, 'empresa_nome_fantasia', 'string', ['after' => 'empresa_razao_social']);
    $migration->addField($table, 'empresa_cnpj', 'varchar(20) DEFAULT NULL', ['after' => 'empresa_nome_fantasia']);
    $migration->addKey($table, 'plugin_propostas_modelos_id');
    $migration->addKey($table, 'empresa_cnpj');
    $migration->migrationOneTable($table);

    $table = 'glpi_plugin_propostas_respostas';
    $migration->addField($table, 'cargo', 'string', ['after' => 'cpf_mascarado']);
    // Aceites antigos ficam com 1 (hash sem empresa, blocos e cargo); os novos gravam 2.
    $migration->addField($table, 'hash_formato', 'int NOT NULL DEFAULT 1', ['after' => 'hash_valores']);
    // 1.14.0: momento do aceite (segundos desde 1970) que entra no código do formato 3. Fica numa coluna
    // própria porque date_creation, ao ser lida, muda com o fuso do MySQL e do PHP.
    $migration->addField($table, 'momento_aceite', 'int unsigned NOT NULL DEFAULT 0', ['after' => 'hash_formato']);
    // Instalações com a coluna já criada como int (com sinal) são corrigidas aqui; em instalação nova, só o addField vale.
    $migration->changeField($table, 'momento_aceite', 'momento_aceite', 'int unsigned NOT NULL DEFAULT 0');
    // 1.14.0: selo dos códigos dos formatos 1 e 2 (HMAC com a chave do GLPI), para que o formato 3 não possa ser rebaixado.
    $migration->addField($table, 'selo', 'varchar(64) DEFAULT NULL', ['after' => 'momento_aceite']);
    // 1.15.0: quem estava logado no GLPI ao aceitar ou mandar dúvida pela página pública (0 = ninguém).
    $migration->addField($table, 'users_id_logado', 'fkey', ['after' => 'user_agent']);
    $migration->migrationOneTable($table);

    // shortcut: a marca fica no banco, então quem o edita apaga selo_legado_feito e espera uma reinstalação para selar um aceite rebaixado; corrigir exige guardar a marca fora do banco.
    if (empty(Config::getConfigurationValues('plugin:propostas', ['selo_legado_feito']))) {
        $chave = (new GLPIKey())->get();
        if ($chave === null || $chave === '') {
            Toolbox::logInFile('propostas', "Sem a chave do GLPI: aceites antigos não foram selados.\n");
        } else {
            foreach ($DB->request(['FROM' => $table, 'WHERE' => ['tipo' => 'aceite', 'hash_formato' => ['<', 3]]]) as $r) {
                $DB->update($table, [
                    'selo' => GlpiPlugin\Propostas\Calculo::seloLegado((int) $r['id'], (int) $r['hash_formato'], (string) $r['hash_valores'], $chave),
                ], ['id' => $r['id']]);
            }
            Config::setConfigurationValues('plugin:propostas', ['selo_legado_feito' => 1]);
        }
    }

    // 1.1.0: modelos de proposta (dados, condições, itens e blocos copiados na criação da proposta).
    $table = 'glpi_plugin_propostas_modelos';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                INT {$sign} NOT NULL AUTO_INCREMENT,
            `entities_id`       INT {$sign} NOT NULL DEFAULT 0,
            `is_recursive`      TINYINT NOT NULL DEFAULT 1,
            `name`              VARCHAR(255) DEFAULT NULL,
            `is_active`         TINYINT NOT NULL DEFAULT 1,
            `ordem`             INT NOT NULL DEFAULT 0,
            `validade_dias`     INT NOT NULL DEFAULT 15,
            `aviso_previo_dias` INT NOT NULL DEFAULT 60,
            `condicoes`         LONGTEXT,
            `comment`           TEXT,
            `date_creation`     TIMESTAMP NULL DEFAULT NULL,
            `date_mod`          TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `name` (`name`),
            KEY `is_active` (`is_active`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    $table = 'glpi_plugin_propostas_modeloitems';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                          INT {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_propostas_modelos_id` INT {$sign} NOT NULL DEFAULT 0,
            `tipo`                        VARCHAR(20) NOT NULL DEFAULT 'recorrente',
            `name`                        VARCHAR(255) DEFAULT NULL,
            `quantidade`                  DECIMAL(15,2) NOT NULL DEFAULT 1.00,
            `valor_unitario`              DECIMAL(20,4) NOT NULL DEFAULT 0.0000,
            `desconto_pct`                DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            `ordem`                       INT NOT NULL DEFAULT 0,
            `date_creation`               TIMESTAMP NULL DEFAULT NULL,
            `date_mod`                    TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_propostas_modelos_id` (`plugin_propostas_modelos_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 1.1.0: biblioteca de blocos de texto, os blocos que cada modelo usa e os blocos copiados para a proposta.
    $table = 'glpi_plugin_propostas_blocos';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`            INT {$sign} NOT NULL AUTO_INCREMENT,
            `entities_id`   INT {$sign} NOT NULL DEFAULT 0,
            `is_recursive`  TINYINT NOT NULL DEFAULT 1,
            `name`          VARCHAR(255) DEFAULT NULL,
            `conteudo`      LONGTEXT,
            `is_active`     TINYINT NOT NULL DEFAULT 1,
            `comment`       TEXT,
            `date_creation` TIMESTAMP NULL DEFAULT NULL,
            `date_mod`      TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`),
            KEY `is_recursive` (`is_recursive`),
            KEY `name` (`name`),
            KEY `is_active` (`is_active`),
            KEY `date_creation` (`date_creation`),
            KEY `date_mod` (`date_mod`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    $table = 'glpi_plugin_propostas_modelos_blocos';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                          INT {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_propostas_modelos_id` INT {$sign} NOT NULL DEFAULT 0,
            `plugin_propostas_blocos_id`  INT {$sign} NOT NULL DEFAULT 0,
            `ordem`                       INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`plugin_propostas_modelos_id`, `plugin_propostas_blocos_id`),
            KEY `plugin_propostas_blocos_id` (`plugin_propostas_blocos_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    $table = 'glpi_plugin_propostas_propostablocos';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`                            INT {$sign} NOT NULL AUTO_INCREMENT,
            `plugin_propostas_propostas_id` INT {$sign} NOT NULL DEFAULT 0,
            `name`                          VARCHAR(255) DEFAULT NULL,
            `conteudo`                      LONGTEXT,
            `ordem`                         INT NOT NULL DEFAULT 0,
            `date_creation`                 TIMESTAMP NULL DEFAULT NULL,
            `date_mod`                      TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `plugin_propostas_propostas_id` (`plugin_propostas_propostas_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 1.1.0: busca de CNPJ (desligada por padrão na instalação nova; a URL usa {cnpj} no lugar do número).
    Config::setConfigurationValues('plugin:propostas', array_diff_key(
        ['cnpj_consulta_ativa' => '0', 'cnpj_consulta_url' => 'https://brasilapi.com.br/api/cnpj/v1/{cnpj}'],
        Config::getConfigurationValues('plugin:propostas', ['cnpj_consulta_ativa', 'cnpj_consulta_url'])
    ));

    // Direitos próprios, criados só se ainda não existirem (reinstalar não mexe no que foi
    // ajustado em Administração > Perfis > Propostas). Perfis que administram a configuração
    // recebem acesso total; os outros começam sem acesso.
    foreach ([PLUGIN_PROPOSTAS_RIGHT, PLUGIN_PROPOSTAS_RIGHT_MODELO] as $direito) {
        if (countElementsInTable('glpi_profilerights', ['name' => $direito]) === 0) {
            plugin_propostas_criar_direito($direito);
        }
    }

    // Níveis de leitura (as próprias, da equipe, todas). Uma vez só: quem já lia propostas
    // continua vendo todas, até alguém ajustar o perfil em Administração > Perfis > Propostas.
    $marca = Config::getConfigurationValues('plugin:propostas', ['instalado_niveis_leitura']);
    if (empty($marca['instalado_niveis_leitura'])) {
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => PLUGIN_PROPOSTAS_RIGHT]]) as $row) {
            $rights = (int) $row['rights'];
            if (($rights & READ) === READ) {
                $DB->update('glpi_profilerights', ['rights' => $rights | GlpiPlugin\Propostas\Visibilidade::TODAS], ['id' => $row['id']]);
                if ((int) ($_SESSION['glpiactiveprofile']['id'] ?? 0) === (int) $row['profiles_id']) {
                    $_SESSION['glpiactiveprofile'][PLUGIN_PROPOSTAS_RIGHT] = $rights | GlpiPlugin\Propostas\Visibilidade::TODAS;
                }
            }
        }
        Config::setConfigurationValues('plugin:propostas', ['instalado_niveis_leitura' => '1']);
    }

    // Direito "Ver dados pessoais do cliente". Uma vez só: quem gerencia modelos (que já via o CPF
    // completo) ganha o direito; na instalação nova, são os perfis que acabaram de receber acesso total.
    $marca = Config::getConfigurationValues('plugin:propostas', ['instalado_dados_pessoais']);
    if (empty($marca['instalado_dados_pessoais'])) {
        $gerenciam = [];
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => PLUGIN_PROPOSTAS_RIGHT_MODELO]]) as $row) {
            if (((int) $row['rights'] & UPDATE) === UPDATE) {
                $gerenciam[] = (int) $row['profiles_id'];
            }
        }
        if ($gerenciam !== []) {
            foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => PLUGIN_PROPOSTAS_RIGHT, 'profiles_id' => $gerenciam]]) as $row) {
                $rights = (int) $row['rights'] | GlpiPlugin\Propostas\Visibilidade::DADOS_PESSOAIS;
                $DB->update('glpi_profilerights', ['rights' => $rights], ['id' => $row['id']]);
                if ((int) ($_SESSION['glpiactiveprofile']['id'] ?? 0) === (int) $row['profiles_id']) {
                    $_SESSION['glpiactiveprofile'][PLUGIN_PROPOSTAS_RIGHT] = $rights;
                }
            }
            // Quem já está logado recarrega o perfil (o GLPI compara essa data a cada página).
            $DB->update('glpi_profiles', ['last_rights_update' => Session::getCurrentTime() ?? date('Y-m-d H:i:s')], ['id' => $gerenciam]);
        }
        Config::setConfigurationValues('plugin:propostas', ['instalado_dados_pessoais' => '1']);
    }

    // Gestores que o próprio plugin pôs como observadores nos chamados das propostas
    // (a sincronização só remove esses; observador incluído à mão fica).
    $table = GlpiPlugin\Propostas\Equipe::TABELA_OBSERVADORES;
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`            INT {$sign} NOT NULL AUTO_INCREMENT,
            `tickets_id`    INT {$sign} NOT NULL DEFAULT 0,
            `users_id`      INT {$sign} NOT NULL DEFAULT 0,
            `date_creation` TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unicity` (`tickets_id`, `users_id`),
            KEY `users_id` (`users_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
    }

    // 1.4.0: exibição dos valores ao cliente: 'total' (quantidade, subtotal e totais, o padrão) ou
    // 'unidade' (preço por unidade, de/por). 1.12.0: sai o desconto sugerido do modelo.
    $table = 'glpi_plugin_propostas_modelos';
    $migration->addField($table, 'exibicao', "varchar(20) NOT NULL DEFAULT 'total'", ['after' => 'aviso_previo_dias']);
    $migration->dropField($table, 'desconto_especial_pct');
    $migration->migrationOneTable($table);

    $table = 'glpi_plugin_propostas_propostas';
    $migration->addField($table, 'exibicao', "varchar(20) NOT NULL DEFAULT 'total'", ['after' => 'aviso_previo_dias']);
    $migration->migrationOneTable($table);

    // 1.4.0: bloco de texto mostrado depois dos valores e das condições (ex.: agradecimento, assinatura).
    foreach (['glpi_plugin_propostas_blocos', 'glpi_plugin_propostas_propostablocos'] as $table) {
        $migration->addField($table, 'depois_dos_valores', 'tinyint NOT NULL DEFAULT 0', ['after' => 'conteudo']);
        $migration->migrationOneTable($table);
    }

    // 1.10.0: visualização confirmada pela página (não só o endereço pedido) e lembretes ao consultor.
    $table = 'glpi_plugin_propostas_acessos';
    $migration->addField($table, 'visto', 'bool', ['after' => 'user_agent']);
    $migration->migrationOneTable($table);
    $table = 'glpi_plugin_propostas_propostas';
    $migration->addField($table, 'link_gerado_em', 'timestamp', ['after' => 'token_expira']);
    $migration->addField($table, 'lembrete_nao_vista', 'timestamp', ['after' => 'link_gerado_em']);
    $migration->addField($table, 'lembrete_vencendo', 'timestamp', ['after' => 'lembrete_nao_vista']);
    $migration->migrationOneTable($table);

    // 1.13.0: regra de preço do item (livre, travado, mínimo) e, na proposta, o preço do modelo copiado
    // (o valor travado ou o piso), que não muda se o modelo mudar depois.
    $table = 'glpi_plugin_propostas_modeloitems';
    $migration->addField($table, 'regra_preco', "varchar(10) NOT NULL DEFAULT 'livre'", ['after' => 'desconto_pct']);
    $migration->migrationOneTable($table);

    $table = 'glpi_plugin_propostas_propostaitems';
    $migration->addField($table, 'regra_preco', "varchar(10) NOT NULL DEFAULT 'livre'", ['after' => 'desconto_pct']);
    $migration->addField($table, 'valor_modelo', 'decimal(20,4) DEFAULT NULL', ['after' => 'regra_preco']);
    $migration->migrationOneTable($table);

    // 1.17.0: recusa registrada pelo consultor (o cliente disse "não" por fora): detalhe, quem e quando.
    // O motivo era um código fixo (recusa_motivo); na 1.18.0 vira a lista editável abaixo.
    $table = 'glpi_plugin_propostas_propostas';
    $migration->addField($table, 'recusa_detalhe', 'varchar(255) DEFAULT NULL', ['after' => 'lembrete_vencendo']);
    $migration->addField($table, 'users_id_recusa', 'fkey', ['after' => 'recusa_detalhe']);
    $migration->addField($table, 'recusa_em', 'timestamp', ['after' => 'users_id_recusa']);
    $migration->migrationOneTable($table);

    // 1.18.0: motivos da recusa numa lista editável (Configurar > Listas suspensas). A instalação traz a lista
    // abaixo (nome => exige detalhe); a 1.17.0 gravava um código, que vira o motivo equivalente.
    $motivos_iniciais = [
        'Preço / taxa acima do esperado' => false,
        'Fechou com outro agente de integração' => false,
        'Vai contratar direto, sem agente' => false,
        'Já cumpre a cota de aprendizagem / não precisa agora' => false,
        'Sem vaga ou sem orçamento no momento' => false,
        'Condições do contrato' => false,
        'Outro' => true,
    ];
    $motivos_1_17 = [
        'preco'       => 'Preço / taxa acima do esperado',
        'concorrente' => 'Fechou com outro agente de integração',
        'desistiu'    => 'Outro',
        'outro'       => 'Outro',
    ];
    $table = 'glpi_plugin_propostas_motivorecusas';
    if (!$DB->tableExists($table)) {
        $DB->doQuery("CREATE TABLE `{$table}` (
            `id`            INT {$sign} NOT NULL AUTO_INCREMENT,
            `name`          VARCHAR(255) DEFAULT NULL,
            `comment`       TEXT,
            `is_active`     TINYINT NOT NULL DEFAULT 1,
            `exige_detalhe` TINYINT NOT NULL DEFAULT 0,
            `date_mod`      TIMESTAMP NULL DEFAULT NULL,
            `date_creation` TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `name` (`name`),
            KEY `is_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC");
        $agora = date('Y-m-d H:i:s');
        foreach ($motivos_iniciais as $nome => $exige_detalhe) {
            $DB->insert($table, [
                'name' => $nome, 'is_active' => 1, 'exige_detalhe' => (int) $exige_detalhe, 'date_mod' => $agora, 'date_creation' => $agora,
            ]);
        }
    }
    $tabela_motivos = $table;
    $table = 'glpi_plugin_propostas_propostas';
    $migration->addField($table, 'plugin_propostas_motivorecusas_id', 'fkey', ['after' => 'lembrete_vencendo']);
    $migration->addKey($table, 'plugin_propostas_motivorecusas_id');
    $migration->migrationOneTable($table);
    // Quem vem da 1.17.0: o código gravado vira o id do motivo de mesmo nome; depois a coluna antiga sai.
    if ($DB->fieldExists($table, 'recusa_motivo')) {
        foreach ($motivos_1_17 as $codigo => $nome) {
            $motivo = $DB->request(['SELECT' => ['id'], 'FROM' => $tabela_motivos, 'WHERE' => ['name' => $nome], 'ORDER' => 'id', 'LIMIT' => 1])->current();
            if ($motivo !== null) {
                $DB->update($table, ['plugin_propostas_motivorecusas_id' => (int) $motivo['id']], ['recusa_motivo' => $codigo]);
            }
        }
        $migration->dropField($table, 'recusa_motivo');
        $migration->migrationOneTable($table);
    }

    // Colunas padrão das listas, só se a lista ainda não tiver nenhuma.
    // Números = ids do rawSearchOptions() de cada classe.
    $colunas = [
        // 2 ID, 3 Status, 10 Razão social, 4 Emissão, 7 Solicitado por, 5 Consultor, 6 Chamado, 19 Última atualização
        'GlpiPlugin\\Propostas\\Proposta' => [2, 3, 10, 4, 7, 5, 6, 19],
        // 2 ID, 3 Ativo, 4 Ordem, 19 Última atualização
        'GlpiPlugin\\Propostas\\Modelo'   => [2, 3, 4, 19],
        // 2 ID, 3 Ativo, 19 Última atualização
        'GlpiPlugin\\Propostas\\Bloco'    => [2, 3, 19],
    ];
    foreach ($colunas as $itemtype => $numeros) {
        if (countElementsInTable('glpi_displaypreferences', ['itemtype' => $itemtype, 'users_id' => 0]) > 0) {
            continue;
        }
        foreach ($numeros as $rank => $num) {
            $DB->insert('glpi_displaypreferences', [
                'itemtype'  => $itemtype,
                'num'       => $num,
                'rank'      => $rank + 1,
                'users_id'  => 0,
                'interface' => 'central',
            ]);
        }
    }
    // 1.1.0: quem atualiza ganha a coluna "Razão social" na lista de propostas. Uma vez só:
    // se o administrador tirar a coluna depois, reinstalar não a devolve.
    $marca = Config::getConfigurationValues('plugin:propostas', ['instalado_colunas_1_1']);
    if (empty($marca['instalado_colunas_1_1'])) {
        $proposta = 'GlpiPlugin\\Propostas\\Proposta';
        if (countElementsInTable('glpi_displaypreferences', ['itemtype' => $proposta, 'users_id' => 0, 'num' => 10]) === 0) {
            $DB->insert('glpi_displaypreferences', [
                'itemtype' => $proposta, 'num' => 10, 'rank' => 99, 'users_id' => 0, 'interface' => 'central',
            ]);
        }
        Config::setConfigurationValues('plugin:propostas', ['instalado_colunas_1_1' => '1']);
    }

    $migration->executeMigration();
    return true;
}

function plugin_propostas_criar_direito(string $direito): void
{
    global $DB;

    ProfileRight::addProfileRights([$direito]);

    $admin_profiles = [];
    foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => 'config']]) as $row) {
        if (((int) $row['rights'] & UPDATE) === UPDATE) {
            $admin_profiles[] = (int) $row['profiles_id'];
        }
    }
    if ($admin_profiles === []) {
        return;
    }

    $DB->update(
        'glpi_profilerights',
        ['rights' => ALLSTANDARDRIGHT],
        ['name' => $direito, 'profiles_id' => $admin_profiles]
    );
    $active = (int) ($_SESSION['glpiactiveprofile']['id'] ?? 0);
    if (in_array($active, $admin_profiles, true)) {
        $_SESSION['glpiactiveprofile'][$direito] = ALLSTANDARDRIGHT;
    }
}

function plugin_propostas_uninstall(): bool
{
    global $DB;

    GlpiPlugin\Propostas\NotificationTargetProposta::desinstalar();
    CronTask::unregister('propostas');

    // Os gestores que o plugin pôs como observadores saem dos chamados antes de a lista sumir;
    // depois, ninguém saberia quais foram incluídos pelo plugin (observador posto à mão fica).
    // Chamados solucionados ou fechados ficam como estão; a remoção pelo objeto grava no histórico.
    $table = GlpiPlugin\Propostas\Equipe::TABELA_OBSERVADORES;
    if ($DB->tableExists($table)) {
        $encerrado = array_merge(Ticket::getSolvedStatusArray(), Ticket::getClosedStatusArray());
        foreach ($DB->request(['FROM' => $table]) as $row) {
            $ticket = new Ticket();
            if (!$ticket->getFromDB($row['tickets_id'])) {
                continue;
            }
            if (in_array((int) $ticket->fields['status'], $encerrado, true)) {
                continue;
            }
            GlpiPlugin\Propostas\Equipe::removerObservador((int) $row['tickets_id'], (int) $row['users_id']);
        }
    }

    $tabelas = [
        'glpi_plugin_propostas_observadores',
        'glpi_plugin_propostas_propostablocos',
        'glpi_plugin_propostas_modelos_blocos',
        'glpi_plugin_propostas_blocos',
        'glpi_plugin_propostas_modeloitems',
        'glpi_plugin_propostas_modelos',
        'glpi_plugin_propostas_tentativas',
        'glpi_plugin_propostas_acessos',
        'glpi_plugin_propostas_respostas',
        'glpi_plugin_propostas_propostaitems',
        'glpi_plugin_propostas_propostas',
        'glpi_plugin_propostas_motivorecusas',
    ];
    foreach ($tabelas as $table) {
        if ($DB->tableExists($table)) {
            $DB->dropTable($table);
        }
    }

    $itemtypes = array_map(static fn (string $c): string => 'GlpiPlugin\\Propostas\\' . $c, [
        'Proposta', 'PropostaItem', 'PropostaBloco', 'Modelo', 'ModeloItem', 'ModeloBloco', 'Bloco', 'MotivoRecusa',
    ]);
    $DB->delete('glpi_displaypreferences', ['itemtype' => $itemtypes]);
    $DB->delete('glpi_logs', ['itemtype' => $itemtypes]);

    // Pesquisas salvas das listas do plugin (e o que depende delas).
    $pesquisas = array_column(iterator_to_array($DB->request([
        'SELECT' => ['id'],
        'FROM'   => 'glpi_savedsearches',
        'WHERE'  => ['itemtype' => $itemtypes],
    ]), false), 'id');
    if ($pesquisas !== []) {
        foreach (['glpi_savedsearches_users', 'glpi_savedsearches_alerts'] as $tabela) {
            if ($DB->tableExists($tabela)) {
                $DB->delete($tabela, ['savedsearches_id' => $pesquisas]);
            }
        }
        $DB->delete('glpi_savedsearches', ['id' => $pesquisas]);
    }

    ProfileRight::deleteProfileRights([PLUGIN_PROPOSTAS_RIGHT, PLUGIN_PROPOSTAS_RIGHT_MODELO]);
    unset($_SESSION['glpiactiveprofile'][PLUGIN_PROPOSTAS_RIGHT], $_SESSION['glpiactiveprofile'][PLUGIN_PROPOSTAS_RIGHT_MODELO]);

    Config::deleteConfigurationValues('plugin:propostas', [
        'url_publica', 'cnpj_consulta_ativa', 'cnpj_consulta_url', 'chamado_itilcategories_id', 'chamado_groups_id',
        'instalado_notificacoes', 'instalado_colunas_1_1',
        'equipes_groups_id', 'propostas_entities_id', 'instalado_niveis_leitura', 'instalado_dados_pessoais', 'instalado_notificacoes_equipes', 'instalado_notificacoes_lembretes',
        'marca_cor_principal', 'marca_cor_destaque', 'marca_rodape', 'campo_nome_ativo', 'campo_condicoes_ativo', 'aviso_privacidade', 'retencao_dias',
        'selo_legado_feito',
    ]);
    // Logotipo da página do cliente (pasta de arquivos do plugin).
    GlpiPlugin\Propostas\Marca::removerLogo();
    GlpiPlugin\Propostas\Marca::removerDecoracoes();
    // Só remove a pasta se estiver vazia: o arquivo de log fica como registro.
    @rmdir(GLPI_PLUGIN_DOC_DIR . '/propostas');

    return true;
}

/**
 * Listas do plugin em Configurar > Listas suspensas.
 *
 * @return array<class-string, string>
 */
function plugin_propostas_getDropdown(): array
{
    return [GlpiPlugin\Propostas\MotivoRecusa::class => GlpiPlugin\Propostas\MotivoRecusa::getTypeName(2)];
}

/**
 * Filtro da lista e da busca de propostas pelo nível de leitura do perfil
 * (as próprias, as da equipe ou todas). Chamado pelo GLPI para os tipos do plugin.
 *
 * @return array<string, mixed>
 */
function plugin_propostas_addDefaultWhere($itemtype): array
{
    if ($itemtype === GlpiPlugin\Propostas\Proposta::class) {
        return GlpiPlugin\Propostas\Proposta::criteriosVisibilidade();
    }
    // Itens e blocos das propostas (busca e API REST): só os das propostas que o usuário vê,
    // nas entidades ativas. Sem isso, quem lê "as próprias" listaria os de todos pela API.
    if (in_array($itemtype, [GlpiPlugin\Propostas\PropostaItem::class, GlpiPlugin\Propostas\PropostaBloco::class], true)) {
        return [$itemtype::getTable() . '.' . $itemtype::$items_id => GlpiPlugin\Propostas\Proposta::subconsultaVisiveis()];
    }

    return [];
}
