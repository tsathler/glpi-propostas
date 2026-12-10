<?php

/**
 * Propostas - regras que protegem o aceite, sem depender do GLPI (testadas em tests/RegrasTest.php):
 * o que cada status permite e o que o aceite e a dúvida do cliente exigem.
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

final class Regras
{
    public const STATUS_RASCUNHO    = 'rascunho';
    public const STATUS_ENVIADA     = 'enviada';
    public const STATUS_VISUALIZADA = 'visualizada';
    public const STATUS_ACEITA      = 'aceita';
    public const STATUS_DUVIDA      = 'duvida';
    public const STATUS_EXPIRADA    = 'expirada';
    public const STATUS_CANCELADA   = 'cancelada';
    public const STATUS_RECUSADA    = 'recusada';

    /** Status que ainda esperam resposta do cliente: podem ser respondidos e podem expirar. */
    public const STATUS_EM_ABERTO = [self::STATUS_ENVIADA, self::STATUS_VISUALIZADA, self::STATUS_DUVIDA];

    public const DETALHE_RECUSA_MAXIMO = 255;

    /** Só o rascunho pode ter dados e itens alterados. */
    public static function editavel(string $status): bool
    {
        return $status === self::STATUS_RASCUNHO;
    }

    public static function podeGerarLink(string $status): bool
    {
        return $status === self::STATUS_RASCUNHO;
    }

    /** Proposta aceita nunca é reaberta: a versão aceita é a prova do contrato. */
    public static function podeReabrir(string $status): bool
    {
        return in_array($status, [...self::STATUS_EM_ABERTO, self::STATUS_EXPIRADA, self::STATUS_CANCELADA, self::STATUS_RECUSADA], true);
    }

    /**
     * O "não" do cliente por fora (telefone, e-mail) vale com a proposta com ele ou já expirada (a expiração
     * roda uma vez por dia, e o mesmo fato não pode virar recusa ou não conforme a hora); rascunho só cancela.
     */
    public static function podeRecusar(string $status): bool
    {
        return self::emAberto($status) || $status === self::STATUS_EXPIRADA;
    }

    /**
     * O chamado já está como o plugin deixa: fechado ou, no modo "só solucionar", solucionado ou fechado.
     *
     * @param list<int> $solucionados status de solucionado do GLPI
     * @param list<int> $fechados status de fechado do GLPI
     */
    public static function chamadoPronto(int $status, bool $solucionar, array $solucionados, array $fechados): bool
    {
        return in_array($status, $solucionar ? [...$solucionados, ...$fechados] : $fechados, false);
    }

    /**
     * Localização a gravar no chamado antes de fechá-lo (0 = não mexer): regras de "localização
     * obrigatória" recusam a solução de um chamado sem local. Nunca troca um local já preenchido.
     */
    public static function localizacaoParaFechar(int $local_chamado, int $local_consultor): int
    {
        return $local_chamado <= 0 && $local_consultor > 0 ? $local_consultor : 0;
    }

    /** A declaração que o cliente leu (hash enviado pela página) é a que vale agora. */
    public static function declaracaoConfere(string $texto, string $hash): bool
    {
        return $hash !== '' && hash_equals(hash('sha256', $texto), $hash);
    }

    /**
     * Ordem e posição do bloco vindas de fora viram número que o banco aceita (texto ou número enorme
     * davam erro 500).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalizarOrdem(array $input): array
    {
        if (array_key_exists('ordem', $input)) {
            $input['ordem'] = is_scalar($input['ordem']) ? max(0, min(2147483647, (int) $input['ordem'])) : 0;
        }
        if (array_key_exists('depois_dos_valores', $input)) {
            $input['depois_dos_valores'] = (int) !empty($input['depois_dos_valores']);
        }

        return $input;
    }

    /** Detalhe opcional da recusa numa linha, com a mesma limpeza do nome, até 255 caracteres (o histórico do GLPI corta nesse tamanho). */
    public static function normalizarDetalheRecusa(string $detalhe): string
    {
        return self::normalizarLinha($detalhe, self::DETALHE_RECUSA_MAXIMO);
    }

    /** Motivo marcado "Exige detalhe" (como o "Outro") sem detalhe depois da limpeza. */
    public static function faltaDetalheRecusa(bool $exige_detalhe, string $detalhe_normalizado): bool
    {
        return $exige_detalhe && ($detalhe_normalizado === '' || self::someNoBanco($detalhe_normalizado));
    }

    /**
     * Duplicar com o CNPJ ou a razão social apagados na tela (estavam gravados e vieram vazios): a cópia não pode
     * sair sem eles. Proposta antiga sem esses dados continua podendo ser duplicada.
     *
     * @param array<string, mixed> $salvos
     * @param array<string, mixed> $tela
     */
    public static function empresaApagadaNaTela(array $salvos, array $tela): bool
    {
        foreach (['empresa_cnpj', 'empresa_razao_social'] as $campo) {
            if (
                array_key_exists($campo, $tela) && is_scalar($tela[$campo]) && trim((string) $tela[$campo]) === ''
                && trim((string) ($salvos[$campo] ?? '')) !== ''
            ) {
                return true;
            }
        }

        return false;
    }

    /** O GLPI grava o texto exato "null" ou "NULL" como NULL (DBmysql::quoteValue): o que foi digitado sumiria. */
    public static function someNoBanco(string $texto): bool
    {
        return $texto === 'null' || $texto === 'NULL';
    }

    /** Cancelada sem data de link nunca foi enviada: reabri-la é edição, não nova versão. O chamado não conta: pode ter sido vinculado à mão no rascunho. */
    public static function teveLink(string $status, ?string $link_gerado_em): bool
    {
        if ($status !== self::STATUS_CANCELADA) {
            return true;
        }

        return $link_gerado_em !== null && $link_gerado_em !== '';
    }

    /**
     * O POST de um vínculo modelo/texto padrão tenta trocar o texto ou o modelo? A troca pularia as checagens
     * de entidade e de duplicado da inclusão; só a ordem muda, trocar é remover e incluir. Lista conta como troca.
     *
     * @param array<string, mixed> $input
     * @param array<string, int>   $atual valores gravados dos campos que não podem mudar
     */
    public static function trocaDeVinculo(array $input, array $atual): bool
    {
        foreach ($atual as $campo => $valor) {
            if (array_key_exists($campo, $input) && (!is_scalar($input[$campo]) || (int) $input[$campo] !== $valor)) {
                return true;
            }
        }

        return false;
    }

    /** Rascunho reaberto guarda a data do link da versão anterior; cancelado sem ser enviado de novo, perde a data. */
    public static function cancelamentoApagaLink(string $status): bool
    {
        return $status === self::STATUS_RASCUNHO;
    }

    public static function podeCancelar(string $status): bool
    {
        return !in_array($status, [self::STATUS_ACEITA, self::STATUS_CANCELADA, self::STATUS_RECUSADA], true);
    }

    /**
     * Com o cliente (link válido) a proposta não pode sumir: só rascunho, expirada, cancelada e recusada podem ser excluídas.
     * Rascunho reaberto (versão > 1) já foi enviado e o chamado segue aberto: cancelar (que encerra o chamado) antes.
     */
    public static function podeExcluir(string $status, int $versao): bool
    {
        if ($status === self::STATUS_RASCUNHO) {
            return $versao <= 1;
        }

        return in_array($status, [self::STATUS_EXPIRADA, self::STATUS_CANCELADA, self::STATUS_RECUSADA], true);
    }

    public static function emAberto(string $status): bool
    {
        return in_array($status, self::STATUS_EM_ABERTO, true);
    }

    /**
     * Com a proposta travada (já enviada), o formulário só pode mudar estes campos. Consultor e chamado
     * não entram no código de verificação do aceite: trocá-los não muda o que o cliente vê nem invalida
     * o link. O chamado só muda enquanto o cliente ainda tem o link (em aberto).
     *
     * @return list<string>
     */
    public static function camposLivresTravada(string $status): array
    {
        $campos = ['id', 'comment'];
        // Depois do aceite, a venda não muda de consultor (decisão do comercial, 03/12/2026).
        if ($status !== self::STATUS_ACEITA) {
            $campos[] = 'users_id_consultor';
        }
        if (self::emAberto($status)) {
            $campos[] = 'tickets_id';
        }
        return $campos;
    }

    /**
     * A tela foi aberta antes da última gravação: a data lida (_read_date_mod, enviada pelo formulário do GLPI)
     * não é a gravada. Sem a data lida (API, POST montado à mão), não há como saber: false.
     */
    public static function telaDesatualizada(mixed $data_lida, ?string $date_mod): bool
    {
        return is_string($data_lida) && $data_lida !== (string) $date_mod;
    }

    /**
     * Entrada de criação, alteração ou exclusão, antes das regras do plugin (ganchos PRE_ITEM_* em hook.php).
     * Tira o que o núcleo honra e o pedido não pode mandar: `_raw<campo>` (CommonDBTM::add grava no lugar do campo
     * validado), `_no_history` (tira a mudança do histórico) e, na criação, `id` (o máximo esgota a numeração).
     * Id fora do formato recusa o pedido (null): o plugin confere `(int)"500.9"` (500), o núcleo lê o pai com
     * `cleanInteger` (5009) e o MariaDB grava 501. O plugin nunca usa essas chaves nem manda id quebrado.
     *
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>|null
     */
    public static function entradaSegura(array $input, bool $criando): ?array
    {
        $limpo = [];
        foreach ($input as $chave => $valor) {
            $chave_texto = (string) $chave;
            if (str_starts_with($chave_texto, '_raw') || $chave_texto === '_no_history' || ($criando && $chave_texto === 'id')) {
                continue;
            }
            $eh_id = $chave_texto === 'id' || str_ends_with($chave_texto, '_id') || str_contains($chave_texto, '_id_');
            if ($eh_id && !($valor === null || $valor === '' || (is_int($valor) && $valor >= 0) || (is_string($valor) && ctype_digit($valor)))) {
                return null;
            }
            $limpo[$chave] = $valor;
        }

        return $limpo;
    }

    /**
     * Proposta já enviada com o chamado ainda aberto: trocar ou apagar o vínculo deixaria esse chamado aberto para
     * sempre, porque o aceite, a recusa, a expiração e o cancelamento só encerram o chamado vinculado.
     */
    public static function trocaDeChamadoPresa(int $atual, int $novo, bool $foi_enviada, bool $atual_encerrado): bool
    {
        return $novo !== $atual && $atual > 0 && $foi_enviada && !$atual_encerrado;
    }

    /**
     * "Válida até" mostrado ao cliente: a data do vencimento gravado no link (token_expira, já no fuso de quem vê),
     * que é o que vale; sem link, a conta pela emissão.
     */
    public static function dataDeValidade(?string $token_expira, string $data_emissao, int $validade_dias): string
    {
        return $token_expira !== null && $token_expira !== ''
            ? (new \DateTimeImmutable($token_expira))->format('d/m/Y')
            : self::expiracao($data_emissao, $validade_dias)->format('d/m/Y');
    }

    /** Fim do último dia de validade: 23:59:59 de (emissão + validade). Emissão inválida conta de hoje; validade negativa vale zero. */
    public static function expiracao(string $data_emissao, int $validade_dias): \DateTimeImmutable
    {
        $emissao = \DateTimeImmutable::createFromFormat('!Y-m-d', $data_emissao) ?: new \DateTimeImmutable('today');

        return $emissao->modify(sprintf('+%d days', max(0, $validade_dias)))->setTime(23, 59, 59);
    }

    /** O link expira no instante gravado; sem data gravada, nunca expira. */
    public static function expirado(string $token_expira, \DateTimeImmutable $agora): bool
    {
        return !empty($token_expira) && new \DateTimeImmutable($token_expira) <= $agora;
    }

    /** O cliente pode aceitar ou mandar dúvida enquanto a proposta está em aberto e no prazo. */
    public static function podeResponder(string $status, bool $link_expirado): bool
    {
        return self::emAberto($status) && !$link_expirado;
    }

    /** Ainda é o mesmo link e a mesma versão que o cliente abriu, e ela ainda aceita resposta. */
    public static function mesmaVersaoRespondivel(
        string $status,
        bool $link_expirado,
        string $token_gravado,
        string $token_aberto,
        int $versao_gravada,
        int $versao_aberta
    ): bool {
        return self::podeResponder($status, $link_expirado)
            && $token_gravado === $token_aberto
            && $versao_gravada === $versao_aberta;
    }

    /**
     * Erros do formulário de aceite (nome e cargo já normalizados).
     *
     * @return list<string>
     */
    public static function errosDoAceite(string $nome, string $cpf, string $cargo, bool $declaracao): array
    {
        $erros = [];
        if (!self::isNomeCompleto($nome)) {
            $erros[] = 'Informe o nome completo.';
        }
        if (!Cpf::validar($cpf)) {
            $erros[] = 'CPF inválido.';
        }
        // O cargo entra no código do aceite: gravado como NULL, o aceite deixaria de conferir.
        if (mb_strlen($cargo) < 2 || !preg_match('/\p{L}/u', $cargo) || self::someNoBanco($cargo)) {
            $erros[] = 'Informe o seu cargo na empresa.';
        }
        if (!$declaracao) {
            $erros[] = 'Marque a declaração para confirmar o aceite.';
        }

        return $erros;
    }

    /**
     * Erros do formulário de dúvida (nome e mensagem já normalizados).
     *
     * @return list<string>
     */
    public static function errosDaDuvida(string $nome, string $mensagem): array
    {
        $erros = [];
        if (mb_strlen($nome) < 3 || self::someNoBanco($nome)) {
            $erros[] = 'Informe o seu nome.';
        }
        if (mb_strlen($mensagem) < 5) {
            $erros[] = 'Escreva a sua dúvida.';
        } elseif (mb_strlen($mensagem) > 3000) {
            $erros[] = 'A dúvida pode ter até 3.000 caracteres.';
        }

        return $erros;
    }

    /** Nome e sobrenome, cada um com ao menos 2 letras. */
    public static function isNomeCompleto(string $nome): bool
    {
        $partes = array_filter(explode(' ', $nome), static fn (string $p): bool => preg_match_all('/\p{L}/u', $p) >= 2);

        return count($partes) >= 2;
    }

    /** Tira invisíveis (\p{Cf}) e controles (viram espaço), junta espaços e limita a 255 caracteres. */
    public static function normalizarNome(string $nome): string
    {
        return self::normalizarLinha($nome, 255);
    }

    private static function normalizarLinha(string $texto, int $maximo): string
    {
        // mb_scrub antes dos preg_replace com /u, que devolvem null para UTF-8 inválido.
        // Os preenchimentos Hangul e o braile em branco parecem espaço, mas não são \s nem \p{Cf}.
        $texto = preg_replace(['/[\p{Cf}\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}]/u', '/\p{Cc}/u', '/\s+/u'], ['', ' ', ' '], mb_scrub($texto, 'UTF-8')) ?? '';

        return mb_substr(trim($texto), 0, $maximo);
    }

    /**
     * O que o link público mostra: 'encerrada' (recusada, mesmo que o prazo também tenha passado),
     * 'expirada' (prazo vencido; a aceita continua visível como prova) ou null (a proposta).
     */
    public static function situacaoDoLink(string $status, bool $expirado): ?string
    {
        if ($status === self::STATUS_RECUSADA) {
            return 'encerrada';
        }

        return $expirado && $status !== self::STATUS_ACEITA ? 'expirada' : null;
    }
}
