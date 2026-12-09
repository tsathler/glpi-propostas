<?php

/**
 * Propostas - números e textos ajustáveis pela página de configuração (Configurar > Plug-ins > Propostas).
 *
 * Ficam na tabela de configuração do GLPI (contexto plugin:propostas). Em branco ou inválido, vale o
 * padrão daqui, que é o comportamento de antes. Texto igual ao padrão não é gravado: se o padrão mudar
 * numa versão nova, quem não personalizou acompanha.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

final class Ajustes
{
    public const CONTEXTO = 'plugin:propostas';

    /** Números: chave => [padrão, mínimo, máximo]. */
    public const NUMEROS = [
        'lembrete_nao_vista_dias'  => [2, 1, 30],
        'lembrete_vencendo_dias'   => [2, 1, 30],
        'validade_padrao_dias'     => [15, Calculo::VALIDADE_MINIMA, Calculo::VALIDADE_MAXIMA],
        'duvidas_por_dia'          => [5, 1, 50],
        // Dias que o IP e o navegador de quem abre o link (e de quem manda dúvida) ficam guardados; o aceite guarda os dele.
        'retencao_dias'            => [180, 1, 3650],
    ];

    /** Opções do chamado aberto pelo plugin: chave => [padrão, valores aceitos]. Tipo: 1 incidente, 2 requisição. */
    public const OPCOES = [
        'chamado_tipo'         => ['2', ['1', '2']],
        'chamado_urgencia'     => ['0', ['0', '1', '2', '3', '4', '5']],
        'chamado_requerente'   => ['consultor', ['consultor', 'nenhum']],
        'chamado_tecnico'      => ['consultor', ['consultor', 'nenhum']],
        'chamado_encerramento' => ['fechar', ['fechar', 'solucionar']],
    ];

    /** @param array<string, mixed> $config */
    public static function opcaoDe(array $config, string $chave): string
    {
        [$padrao, $aceitos] = self::OPCOES[$chave];
        $valor = (string) ($config[$chave] ?? '');

        return in_array($valor, $aceitos, true) ? $valor : $padrao;
    }

    /**
     * Campos do chamado novo, sem a entidade: categoria e grupo do modelo antes dos da configuração,
     * tipo, urgência, requerente e técnico pelas opções, título cortado no tamanho do banco. Quem chama
     * ainda confere no banco se a categoria serve para o tipo.
     *
     * @param array<string, mixed> $config
     * @param array<string, string|int> $valores marcadores dos textos
     * @return array<string, mixed>
     */
    public static function entradaDoChamado(array $config, int $categoria_modelo, int $grupo_modelo, int $consultor, array $valores, string $link): array
    {
        $input = [
            'type'              => (int) self::opcaoDe($config, 'chamado_tipo'),
            'name'              => mb_substr(self::preencher(self::textoDe($config, 'chamado_titulo'), $valores), 0, 255),
            'content'           => self::preencherHtml(self::textoDe($config, 'chamado_descricao'), $valores, ['link' => $link]),
            'itilcategories_id' => $categoria_modelo ?: max(0, (int) ($config['chamado_itilcategories_id'] ?? 0)),
        ];
        // Urgência 0: a padrão do GLPI (as regras de negócio do chamado ainda podem mudar).
        $urgencia = (int) self::opcaoDe($config, 'chamado_urgencia');
        if ($urgencia > 0) {
            $input['urgency'] = $urgencia;
        }
        if ($consultor > 0 && self::opcaoDe($config, 'chamado_requerente') === 'consultor') {
            $input['_users_id_requester'] = $consultor;
        }
        if ($consultor > 0 && self::opcaoDe($config, 'chamado_tecnico') === 'consultor') {
            $input['_users_id_assign'] = $consultor;
        }
        $grupo = $grupo_modelo ?: max(0, (int) ($config['chamado_groups_id'] ?? 0));
        if ($grupo > 0) {
            $input['_groups_id_assign'] = $grupo;
        }

        return $input;
    }

    /**
     * Papéis do consultor no chamado (CommonITILActor: 1 = requerente, 2 = técnico), os mesmos de entradaDoChamado.
     *
     * @param array<string, mixed> $config
     * @return list<int>
     */
    public static function atoresDoConsultor(array $config): array
    {
        $papeis = [];
        if (self::opcaoDe($config, 'chamado_requerente') === 'consultor') {
            $papeis[] = 1;
        }
        if (self::opcaoDe($config, 'chamado_tecnico') === 'consultor') {
            $papeis[] = 2;
        }

        return $papeis;
    }

    /**
     * A categoria serve para o tipo do chamado (1 = incidente, 2 = requisição)?
     *
     * @param array<string, mixed> $categoria campos da ITILCategory
     */
    public static function categoriaServe(array $categoria, int $tipo): bool
    {
        return !empty($categoria[$tipo === 1 ? 'is_incident' : 'is_request']);
    }

    /**
     * Modelos ativos cuja categoria do chamado não serve para o tipo da configuração (ou foi apagada): o chamado
     * aberto pelas propostas deles sai sem categoria.
     *
     * @return list<string> nomes dos modelos
     */
    public static function modelosComCategoriaForaDoTipo(int $tipo): array
    {
        global $DB;

        $nomes = [];
        $categoria = new \ITILCategory();
        foreach ($DB->request([
            'SELECT' => ['name', 'chamado_itilcategories_id'],
            'FROM'   => Modelo::getTable(),
            'WHERE'  => ['is_active' => 1, 'chamado_itilcategories_id' => ['>', 0]],
            'ORDER'  => 'name',
        ]) as $row) {
            if (!$categoria->getFromDB((int) $row['chamado_itilcategories_id']) || !self::categoriaServe($categoria->fields, $tipo)) {
                $nomes[] = (string) $row['name'];
            }
        }

        return $nomes;
    }

    /** Tamanho máximo de um texto de várias linhas (os de uma linha seguem o do rodapé). */
    public const TEXTO_MAXIMO = 2000;

    /** Textos: chave => padrão (o texto de antes). Os marcadores {x} são trocados pelos valores. */
    public const PADROES = [
        // Chamado aberto pelo plugin e o que ele escreve nele (o texto vale para o acompanhamento e para a solução).
        'chamado_titulo'    => 'Proposta nº {numero} - {empresa}',
        'chamado_descricao' => "Chamado aberto automaticamente pelo plugin Propostas.\nProposta: {link}\nEmpresa: {empresa} (CNPJ {cnpj})",
        'acomp_envio'       => "Proposta nº {numero} (versão {versao}) enviada ao cliente.\nLink válido até {validade}.",
        'acomp_aceite'      => "Proposta nº {numero} (versão {versao}) aceita pelo cliente.\nEmpresa: {empresa} (CNPJ {cnpj})\nCódigo de verificação: {codigo}",
        'acomp_duvida'      => "Dúvida do cliente sobre a proposta nº {numero} (versão {versao}).\nDe: {cliente}\n{mensagem}",
        'acomp_recusa'      => "Proposta nº {numero} (versão {versao}) recusada pelo cliente.\nMotivo: {motivo}\nDetalhe: {detalhe}\nO link não aceita mais respostas.",
        'acomp_expirada'    => 'Proposta nº {numero} (versão {versao}) expirou sem resposta do cliente.',
        'acomp_cancelada'   => 'Proposta nº {numero} (versão {versao}) cancelada.',
        'acomp_reaberta'    => 'Proposta nº {numero} reaberta para edição como versão {versao}. O link anterior deixou de funcionar.',
        // Página do cliente: decisão, aceite e rodapé.
        'decisao_titulo'       => 'Vamos avançar?',
        'decisao_texto'        => 'Aceite a proposta para o seu consultor dar andamento, ou envie suas dúvidas antes.',
        'botao_aceitar'        => 'Aceitar proposta',
        'botao_duvidas'        => 'Tenho dúvidas',
        'botao_confirmar'      => 'Confirmar aceite',
        'botao_enviar_duvida'  => 'Enviar dúvida',
        'declaracao'           => 'Declaro ter poderes para aceitar esta proposta em nome de {empresa}, CNPJ {cnpj}, e que li e concordo com as condições desta proposta.',
        'aceite_agradecimento' => '',
        'duvida_enviada'       => 'Sua dúvida foi enviada. O consultor foi avisado e vai responder.',
        'rodape_contato'       => 'Para aceitar ou tirar dúvidas, fale com o seu consultor.',
        // Páginas de aviso do link (os títulos e os códigos HTTP não mudam).
        'erro_nao_encontrada' => 'Este link não existe ou não é mais válido. Fale com o seu consultor para receber um link atualizado.',
        'erro_encerrada'      => 'Esta proposta foi encerrada. Fale com o seu consultor.',
        'erro_expirada'       => 'A validade da proposta nº {numero} terminou. Fale com o seu consultor para receber uma versão atualizada.',
        'erro_limite'         => 'Recebemos muitos envios a partir desta conexão. Aguarde alguns minutos e tente de novo, ou fale com o seu consultor.',
        // Vocabulário da página do cliente.
        'rotulo_documento'          => 'Proposta comercial',
        'rotulo_investimento'       => 'Investimento',
        'rotulo_recorrente'         => 'Investimento mensal',
        'rotulo_recorrente_nota'    => 'Recorrente',
        'rotulo_recorrente_unidade' => 'Valor mensal',
        'rotulo_recorrente_itens'   => 'O que está incluído por mês',
        'rotulo_recorrente_total'   => 'Total mensal',
        'rotulo_pontual'            => 'Implantação',
        'rotulo_pontual_nota'       => 'Pagamento único',
        'rotulo_pontual_itens'      => 'Implantação (pagamento único)',
        'rotulo_pontual_total'      => 'Total da implantação',
        'rotulo_por_mes'            => '/mês',
        'rotulo_condicoes'          => 'Condições comerciais',
    ];

    /** Grupo do texto na página de configuração, pelo prefixo da chave (o resto é da página do cliente). */
    public static function grupoDoTexto(string $chave): string
    {
        return match (true) {
            str_starts_with($chave, 'chamado_'), str_starts_with($chave, 'acomp_') => 'chamado',
            str_starts_with($chave, 'erro_')   => 'erro',
            str_starts_with($chave, 'rotulo_') => 'vocabulario',
            default                            => 'pagina',
        };
    }

    /** Textos de uma linha só (títulos, botões, rótulos): o resto aceita várias. */
    private const UMA_LINHA = ['chamado_titulo', 'decisao_titulo', 'botao_aceitar', 'botao_duvidas', 'botao_confirmar', 'botao_enviar_duvida', 'rodape_contato'];

    /** Marcadores que o texto não pode perder: o código do aceite é a prova no chamado. */
    public const OBRIGATORIOS = ['acomp_aceite' => ['{codigo}']];

    public static function numeroValido(string $chave, mixed $valor): bool
    {
        [, $minimo, $maximo] = self::NUMEROS[$chave];
        $texto = trim((string) $valor);

        return preg_match('/^\d{1,5}$/', $texto) === 1 && (int) $texto >= $minimo && (int) $texto <= $maximo;
    }

    /** @param array<string, mixed> $config */
    public static function numeroDe(array $config, string $chave): int
    {
        $valor = $config[$chave] ?? null;

        return self::numeroValido($chave, $valor) ? (int) $valor : self::NUMEROS[$chave][0];
    }

    public static function numero(string $chave): int
    {
        return self::numeroDe(self::config(), $chave);
    }

    /** @param array<string, mixed> $config */
    public static function textoDe(array $config, string $chave): string
    {
        $valor = trim((string) ($config['texto_' . $chave] ?? ''));

        return $valor !== '' ? $valor : self::PADROES[$chave];
    }

    public static function texto(string $chave): string
    {
        return self::textoDe(self::config(), $chave);
    }

    /** @return array<string, string> todos os textos em vigor, numa leitura só */
    public static function textos(): array
    {
        $config = self::config();
        $textos = [];
        foreach (array_keys(self::PADROES) as $chave) {
            $textos[$chave] = self::textoDe($config, $chave);
        }

        return $textos;
    }

    public static function variasLinhas(string $chave): bool
    {
        return self::grupoDoTexto($chave) !== 'vocabulario' && !in_array($chave, self::UMA_LINHA, true);
    }

    /** O que vem do formulário, limpo. Igual ao padrão vira '' (não grava). */
    public static function normalizarTexto(string $chave, mixed $valor): string
    {
        if (self::variasLinhas($chave)) {
            $texto = mb_substr(trim(str_replace("\r\n", "\n", mb_scrub((string) $valor, 'UTF-8'))), 0, self::TEXTO_MAXIMO);
        } else {
            $texto = Marca::textoRodape(mb_scrub((string) $valor, 'UTF-8'));
        }

        return $texto === self::PADROES[$chave] ? '' : $texto;
    }

    /** @return list<string> marcadores obrigatórios que o texto (já normalizado) perdeu */
    public static function marcadoresFaltando(string $chave, string $texto): array
    {
        if ($texto === '') {
            return [];
        }

        return array_values(array_filter(self::OBRIGATORIOS[$chave] ?? [], static fn (string $m): bool => !str_contains($texto, $m)));
    }

    /**
     * Troca os marcadores pelos valores, em texto puro (título do chamado, páginas do cliente: o
     * template escapa). Marcador desconhecido fica como foi digitado.
     *
     * @param array<string, string|int> $valores
     */
    public static function preencher(string $texto, array $valores): string
    {
        return strtr($texto, self::mapa($valores));
    }

    /**
     * Mesmo que preencher(), em HTML para o chamado: escapa o texto e os valores, troca as quebras de
     * linha por <br>. $html leva valores já em HTML (o link da proposta).
     *
     * @param array<string, string|int> $valores
     * @param array<string, string> $html
     */
    public static function preencherHtml(string $texto, array $valores, array $html = []): string
    {
        $escapar = static fn (string|int $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<p>' . nl2br(strtr($escapar($texto), array_map($escapar, self::mapa($valores)) + self::mapa($html)), false) . '</p>';
    }

    /**
     * @param array<string, string|int> $valores
     * @return array<string, string|int>
     */
    private static function mapa(array $valores): array
    {
        $mapa = [];
        foreach ($valores as $chave => $valor) {
            $mapa['{' . $chave . '}'] = $valor;
        }

        return $mapa;
    }

    public static function rotuloDoNumero(string $chave): string
    {
        return [
            'lembrete_nao_vista_dias'  => __('Lembrete "cliente não viu": dias depois do envio', 'propostas'),
            'lembrete_vencendo_dias'   => __('Lembrete "vencendo": dias antes do fim da validade', 'propostas'),
            'validade_padrao_dias'     => __('Validade padrão de modelo novo (dias)', 'propostas'),
            'duvidas_por_dia'          => __('Dúvidas aceitas por proposta a cada 24 horas', 'propostas'),
            'retencao_dias'            => __('Prazo de guarda de IP e navegador (dias)', 'propostas'),
        ][$chave];
    }

    public static function rotuloDoTexto(string $chave): string
    {
        return [
            'chamado_titulo'    => __('Título do chamado', 'propostas'),
            'chamado_descricao' => __('Descrição do chamado', 'propostas'),
            'acomp_envio'       => __('Envio ao cliente', 'propostas'),
            'acomp_aceite'      => __('Aceite', 'propostas'),
            'acomp_duvida'      => __('Dúvida do cliente', 'propostas'),
            'acomp_recusa'      => __('Recusa', 'propostas'),
            'acomp_expirada'    => __('Expiração', 'propostas'),
            'acomp_cancelada'   => __('Cancelamento', 'propostas'),
            'acomp_reaberta'    => __('Reabertura', 'propostas'),
            'decisao_titulo'       => __('Título do quadro de decisão', 'propostas'),
            'decisao_texto'        => __('Texto do quadro de decisão', 'propostas'),
            'botao_aceitar'        => __('Botão de aceitar', 'propostas'),
            'botao_duvidas'        => __('Botão de dúvidas', 'propostas'),
            'botao_confirmar'      => __('Botão de confirmar o aceite', 'propostas'),
            'botao_enviar_duvida'  => __('Botão de enviar a dúvida', 'propostas'),
            'declaracao'           => __('Declaração do aceite (caixa que o cliente marca)', 'propostas'),
            'aceite_agradecimento' => __('Agradecimento depois do aceite (opcional)', 'propostas'),
            'duvida_enviada'       => __('Confirmação da dúvida enviada', 'propostas'),
            'rodape_contato'       => __('Aviso de contato no rodapé (proposta que não aceita mais resposta)', 'propostas'),
            'erro_nao_encontrada' => __('Link não encontrado', 'propostas'),
            'erro_encerrada'      => __('Proposta encerrada (recusada)', 'propostas'),
            'erro_expirada'       => __('Proposta expirada', 'propostas'),
            'erro_limite'         => __('Muitas tentativas', 'propostas'),
            'rotulo_documento'          => __('Nome do documento, no topo', 'propostas'),
            'rotulo_investimento'       => __('Título da seção de valores', 'propostas'),
            'rotulo_recorrente'         => __('Total recorrente', 'propostas'),
            'rotulo_recorrente_nota'    => __('Nota do total recorrente', 'propostas'),
            'rotulo_recorrente_unidade' => __('Etiqueta do preço recorrente (exibição por unidade)', 'propostas'),
            'rotulo_recorrente_itens'   => __('Título da lista de itens recorrentes', 'propostas'),
            'rotulo_recorrente_total'   => __('Linha do total recorrente', 'propostas'),
            'rotulo_pontual'            => __('Total pontual', 'propostas'),
            'rotulo_pontual_nota'       => __('Nota do total pontual e etiqueta do preço pontual', 'propostas'),
            'rotulo_pontual_itens'      => __('Título da lista de itens pontuais', 'propostas'),
            'rotulo_pontual_total'      => __('Linha do total pontual', 'propostas'),
            'rotulo_por_mes'            => __('Sufixo dos valores recorrentes', 'propostas'),
            'rotulo_condicoes'          => __('Título das condições comerciais', 'propostas'),
        ][$chave];
    }

    /** Marcadores que cada texto entende (ajuda da tela). */
    public static function marcadoresDoTexto(string $chave): string
    {
        $proprios = [
            'chamado_descricao' => ' {link}', 'acomp_envio' => ' {validade}', 'acomp_aceite' => ' {codigo}',
            'acomp_duvida' => ' {cliente} {mensagem}', 'acomp_recusa' => ' {motivo} {detalhe}',
        ];

        return match (true) {
            self::grupoDoTexto($chave) === 'chamado' => '{numero} {versao} {empresa} {cnpj} {nome}' . ($proprios[$chave] ?? ''),
            $chave === 'declaracao'            => '{empresa} {cnpj}',
            $chave === 'erro_expirada'         => '{numero}',
            default                            => '',
        };
    }

    /**
     * Textos agrupados para a página de configuração, com o valor em vigor (o padrão, se em branco).
     *
     * @param array<string, mixed> $config
     * @return list<array{titulo: string, ajuda: string, textos: list<array{chave: string, rotulo: string, valor: string, linhas: bool, marcadores: string}>}>
     */
    public static function gruposParaATela(array $config): array
    {
        $titulos = [
            'chamado'     => [__('Chamado: título, descrição, acompanhamentos e solução', 'propostas'), __('Texto puro; cada quebra de linha vira uma linha no chamado. O mesmo texto vai no acompanhamento e na solução do evento. O do aceite precisa manter o {codigo}.', 'propostas')],
            'pagina'      => [__('Página do cliente: decisão, aceite e rodapé', 'propostas'), __('Texto puro. A declaração que o cliente marca fica gravada junto com o aceite, na aba Respostas.', 'propostas')],
            'erro'        => [__('Páginas de aviso do link', 'propostas'), __('Texto puro. Bom lugar para o contato do comercial. A página "não encontrado" não diz se o link existiu.', 'propostas')],
            'vocabulario' => [__('Vocabulário da página do cliente', 'propostas'), __('Títulos e etiquetas dos valores. Os nomes dos itens e os valores não mudam.', 'propostas')],
        ];
        $grupos = [];
        foreach ($titulos as $grupo => [$titulo, $ajuda]) {
            $textos = [];
            foreach (array_filter(array_keys(self::PADROES), static fn (string $c): bool => self::grupoDoTexto($c) === $grupo) as $chave) {
                $textos[] = [
                    'chave'      => $chave,
                    'rotulo'     => self::rotuloDoTexto($chave),
                    'valor'      => self::textoDe($config, $chave),
                    'linhas'     => self::variasLinhas($chave),
                    'marcadores' => self::marcadoresDoTexto($chave),
                ];
            }
            $grupos[] = ['titulo' => $titulo, 'ajuda' => $ajuda, 'textos' => $textos];
        }

        return $grupos;
    }

    /** @return array<string, mixed> */
    private static function config(): array
    {
        return \Config::getConfigurationValues(self::CONTEXTO);
    }
}
