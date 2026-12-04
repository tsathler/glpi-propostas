<?php

/**
 * Propostas - cálculos de valores e do código de verificação.
 *
 * Sem dependência do GLPI, para poder ser testado sozinho (tests/CalculoTest.php).
 * Mudar o formato de hashValores() faz os aceites antigos deixarem de "conferir".
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

final class Calculo
{
    /** Limite do valor digitado: cabe em DECIMAL(20,4) com folga. */
    public const VALOR_MAXIMO = 1e15;

    /** Limite da quantidade: cabe em DECIMAL(15,2) com folga (acima disso o banco recusa e a tela dá erro). */
    public const QUANTIDADE_MAXIMA = 1e12;

    public const TIPO_RECORRENTE = 'recorrente';
    public const TIPO_PONTUAL    = 'pontual';

    /**
     * Arredonda metade para cima pelo valor decimal: 8,45 × 10% = 0,845 vira 0,85. O float guarda 0,8449999…,
     * e o round() do PHP 8.4 arredonda esse número exato para baixo; o primeiro round descarta o resíduo.
     */
    public static function arredondar(float $valor, int $casas = 2): float
    {
        return round(round($valor, 8), $casas);
    }

    /**
     * Quantidade x valor unitário, menos o desconto, arredondado a 2 casas.
     * $legado: o arredondamento antigo (meio centavo às vezes para baixo), usado só para conferir os
     * códigos dos aceites nos formatos 1 a 3.
     */
    public static function subtotal(float|int|string $quantidade, float|int|string $valor_unitario, float|int|string $desconto_pct, bool $legado = false): float
    {
        $valor = (float) $quantidade * (float) $valor_unitario * (1 - ((float) $desconto_pct / 100));

        return $legado ? round($valor, 2) : self::arredondar($valor);
    }

    /**
     * @param iterable<array{tipo: string, quantidade: mixed, valor_unitario: mixed, desconto_pct: mixed}> $itens
     * @return array{recorrente: float, pontual: float}
     */
    public static function totais(iterable $itens, bool $legado = false): array
    {
        $totais = [self::TIPO_RECORRENTE => 0.0, self::TIPO_PONTUAL => 0.0];
        foreach ($itens as $item) {
            $totais[$item['tipo']] = ($totais[$item['tipo']] ?? 0.0)
                + self::subtotal($item['quantidade'], $item['valor_unitario'], $item['desconto_pct'], $legado);
        }

        return array_map(static fn (float $v): float => $legado ? round($v, 2) : self::arredondar($v), $totais);
    }

    /**
     * Proposta enviada ou aceita: só os campos livres (e os internos, com "_") passam. É o que mantém a
     * proposta igual ao que o código de verificação do aceite confere.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $fields valores gravados
     * @param list<string> $livres
     * @return array{array<string, mixed>, list<string>} [input filtrado, campos que mudariam e foram ignorados]
     */
    public static function filtrarTravada(array $input, array $fields, array $livres): array
    {
        $ignorados = [];
        foreach ($input as $campo => $valor) {
            if (str_starts_with((string) $campo, '_') || in_array($campo, $livres, true)) {
                continue;
            }
            if (array_key_exists($campo, $fields) && self::valorDoCampo($campo, $fields[$campo]) !== self::valorDoCampo($campo, $valor)) {
                $ignorados[] = (string) $campo;
            }
            unset($input[$campo]);
        }

        return [$input, $ignorados];
    }

    /** A tela e o banco têm o CNPJ formatado, mas a pontuação pode variar: compara só os dígitos e letras. */
    private static function valorDoCampo(string|int $campo, mixed $valor): string
    {
        return $campo === 'empresa_cnpj' ? Cnpj::normalizar((string) $valor) : (string) $valor;
    }

    /**
     * Número já normalizado (normalizarNumero) em formato decimal simples, o mesmo que lerValor aceita:
     * sem notação científica nem ".5"; o sinal de menos fica para a validação de negativo.
     */
    public static function decimalSimples(mixed $valor): bool
    {
        return is_int($valor) || is_float($valor) || (is_string($valor) && preg_match('/^-?\d+(\.\d+)?$/', $valor) === 1);
    }

    /**
     * Confere quantidade, valor unitário e desconto (já normalizados). Só olha os campos presentes.
     * Devolve os nomes dos campos com erro; a mensagem traduzida fica em ValidaItem.
     *
     * @param array<string, mixed> $input
     * @return list<string>
     */
    public static function errosDoItem(array $input, bool $is_add): array
    {
        $erros = [];
        if (isset($input['quantidade']) && (!self::decimalSimples($input['quantidade']) || round((float) $input['quantidade'], 2) <= 0 || (float) $input['quantidade'] >= self::QUANTIDADE_MAXIMA)) {
            $erros[] = 'quantidade';
        }
        if (isset($input['valor_unitario']) && (!self::decimalSimples($input['valor_unitario']) || $input['valor_unitario'] < 0 || (float) $input['valor_unitario'] >= self::VALOR_MAXIMO)) {
            $erros[] = 'valor_unitario';
        }
        if (isset($input['desconto_pct']) && (!self::decimalSimples($input['desconto_pct']) || $input['desconto_pct'] < 0 || $input['desconto_pct'] > 100)) {
            $erros[] = 'desconto_pct';
        }

        return $erros;
    }

    /** Dias depois do envio sem o cliente ver a proposta até o lembrete "não vista" (padrão; ajustável na configuração). */
    public const LEMBRETE_SEM_VISTA_DIAS = 2;

    /** Dias antes do vencimento para o lembrete "vencendo" (padrão; ajustável na configuração). */
    public const LEMBRETE_VENCENDO_DIAS = 2;

    /**
     * Lembretes ao consultor que já cabem para uma proposta (ação automática diária "lembrar").
     * - nao_vista: enviada há $dias_sem_vista dias ou mais e o cliente ainda não viu.
     * - vencendo: ainda em aberto, faltam $dias_vencendo dias ou menos, e o link foi gerado antes dessa janela.
     *
     * @param bool $aguardando_visto status Enviada (o cliente ainda não viu)
     * @param bool $em_aberto status Enviada, Visualizada ou Com dúvida
     * @return list<string>
     */
    public static function lembretesDevidos(
        bool $aguardando_visto,
        bool $em_aberto,
        ?string $gerado_em,
        ?string $expira,
        bool $avisou_nao_vista,
        bool $avisou_vencendo,
        \DateTimeImmutable $agora,
        int $dias_sem_vista = self::LEMBRETE_SEM_VISTA_DIAS,
        int $dias_vencendo = self::LEMBRETE_VENCENDO_DIAS
    ): array {
        if (!$em_aberto || $expira === null || new \DateTimeImmutable($expira) <= $agora) {
            return [];
        }
        $janela = (new \DateTimeImmutable($expira))->modify(sprintf('-%d days', $dias_vencendo));
        $gerado = $gerado_em !== null ? new \DateTimeImmutable($gerado_em) : null;

        $devidos = [];
        if ($aguardando_visto && !$avisou_nao_vista && $gerado !== null
            && $gerado->modify(sprintf('+%d days', $dias_sem_vista)) <= $agora) {
            $devidos[] = 'nao_vista';
        }
        if (!$avisou_vencendo && $agora >= $janela && ($gerado === null || $gerado < $janela)) {
            $devidos[] = 'vencendo';
        }

        return $devidos;
    }

    /** Validade da proposta em dias: mínimo e máximo aceitos. */
    public const VALIDADE_MINIMA = 1;
    public const VALIDADE_MAXIMA = 365;

    /** Validade dentro dos limites? Aceita "15" ou 15; o resto é inválido. */
    public static function validadeValida(mixed $dias): bool
    {
        $texto = trim((string) $dias);

        return preg_match('/^\d+$/', $texto) === 1
            && (int) $texto >= self::VALIDADE_MINIMA
            && (int) $texto <= self::VALIDADE_MAXIMA;
    }

    /** Exibição ao cliente: itens com quantidade, subtotal e totais somados (o padrão). */
    public const EXIBICAO_TOTAL = 'total';

    /** Exibição ao cliente: preço por unidade ("de R$ X por R$ Y"), sem somar totais. */
    public const EXIBICAO_UNIDADE = 'unidade';

    public static function exibicaoValida(mixed $valor): string
    {
        return $valor === self::EXIBICAO_UNIDADE ? self::EXIBICAO_UNIDADE : self::EXIBICAO_TOTAL;
    }

    /** Regra de preço do item: o consultor muda o valor à vontade (o padrão). */
    public const REGRA_LIVRE = 'livre';

    /** Regra de preço do item: a proposta usa exatamente o preço do modelo. */
    public const REGRA_TRAVADO = 'travado';

    /** Regra de preço do item: o preço do modelo é o piso; o consultor só pode cobrar mais. */
    public const REGRA_MINIMO = 'minimo';

    /**
     * @return array<string, string>
     */
    public static function getRegras(): array
    {
        return [
            self::REGRA_LIVRE   => __('Livre', 'propostas'),
            self::REGRA_TRAVADO => __('Travado', 'propostas'),
            self::REGRA_MINIMO  => __('Mínimo (só pode subir)', 'propostas'),
        ];
    }

    public static function normalizarRegra(mixed $regra): string
    {
        return in_array($regra, [self::REGRA_TRAVADO, self::REGRA_MINIMO], true) ? $regra : self::REGRA_LIVRE;
    }

    /**
     * O valor respeita a regra do item? Sem preço do modelo gravado (dado antigo ou incompleto), vale
     * como livre. Compara em 4 casas, a precisão da coluna (210.7300 é igual a 210.73).
     */
    public static function precoPermitido(string $regra, mixed $valor_modelo, float $valor): bool
    {
        if (!is_numeric($valor_modelo)) {
            return true;
        }
        $valor = round($valor, 4);
        $piso  = round((float) $valor_modelo, 4);

        return match (self::normalizarRegra($regra)) {
            self::REGRA_TRAVADO => $valor == $piso,
            self::REGRA_MINIMO  => $valor >= $piso,
            default             => true,
        };
    }

    /**
     * Número do banco ("210.7300") para um campo de edição, em formato brasileiro, com 2 casas ou
     * mais quando o número tiver ("250,00", "0,0125"); sem ponto de milhar, para voltar igual por
     * normalizarNumero().
     */
    public static function numeroParaCampo(mixed $valor): string
    {
        $texto = preg_replace('/(\.\d\d\d*?)0+$/', '$1', sprintf('%.4F', (float) $valor));

        return str_replace('.', ',', $texto);
    }

    /**
     * Campos salvos com o que está na tela por cima, só nos campos permitidos (Duplicar leva a
     * tela para a cópia sem gravar na original).
     *
     * @param array<string, mixed> $salvos
     * @param array<string, mixed> $tela
     * @param list<string> $permitidos
     * @return array<string, mixed>
     */
    public static function mesclarTela(array $salvos, array $tela, array $permitidos): array
    {
        // Só valores simples: um campo enviado como lista (name[]=...) fica com o salvo.
        $tela = array_filter($tela, static fn (mixed $v): bool => is_scalar($v) || $v === null);

        return array_intersect_key($tela, array_flip($permitidos)) + $salvos;
    }

    /**
     * Casas para mostrar um preço: 2, ou até 4 quando o preço tem mais (R$ 0,0125), como no banco.
     */
    public static function casasDecimais(mixed $valor): int
    {
        $texto = rtrim(sprintf('%.4F', round((float) $valor, 4)), '0');
        $casas = strlen((string) strrchr($texto, '.')) - 1;

        return max(2, min(4, $casas));
    }

    /**
     * Preço de uma unidade já com o desconto, com as casas do preço original: R$ 210,73 com 10%
     * é R$ 189,66; R$ 0,0125 com 10% é R$ 0,0113.
     */
    public static function precoUnitarioFinal(mixed $valor_unitario, mixed $desconto_pct): float
    {
        return self::arredondar((float) $valor_unitario * (1 - (float) $desconto_pct / 100), self::casasDecimais($valor_unitario));
    }

    /** "R$ 1.234,50" ou "R$ 0,0125": formato brasileiro, com as casas do próprio preço. */
    public static function moeda(float|int|string $valor): string
    {
        return 'R$ ' . number_format((float) $valor, self::casasDecimais($valor), ',', '.');
    }

    /**
     * Item com regra de preço (e o preço do modelo gravado): não sai da proposta.
     *
     * @param array<string, mixed> $item
     */
    public static function temRegra(array $item): bool
    {
        return self::normalizarRegra($item['regra_preco'] ?? null) !== self::REGRA_LIVRE
            && is_numeric($item['valor_modelo'] ?? null);
    }

    /**
     * Proposta com algum item de regra: não recebe itens novos.
     *
     * @param iterable<array<string, mixed>> $itens
     */
    public static function listaFechada(iterable $itens): bool
    {
        foreach ($itens as $item) {
            if (self::temRegra($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Valor digitado no formulário: "123.45", "123,45", "1.234,56" ou "1.500" (milhar). Null se vazio, inválido ou negativo.
     */
    public static function lerValor(mixed $valor): ?float
    {
        if (is_int($valor) || is_float($valor)) {
            return $valor >= 0 ? (float) $valor : null;
        }
        // Campo mandado como lista (campo[]=...) não é valor.
        if (!is_scalar($valor) && $valor !== null) {
            return null;
        }
        $texto = self::normalizarNumero((string) $valor);
        if ($texto === '') {
            return null;
        }
        if (!preg_match('/^\d+(\.\d+)?$/', $texto)) {
            return null;
        }

        return (float) $texto;
    }

    /**
     * Número digitado no formato brasileiro para o formato do PHP ("1.234,56" → "1234.56").
     * Só pontos em grupos de 3 ("1.500", "12.000.000") são milhar; "0.125" e "1.5" continuam decimais.
     * Não valida: o que não for número segue como veio, para a validação recusar.
     */
    public static function normalizarNumero(string $texto): string
    {
        $texto = trim($texto);
        // Ponto depois da última vírgula ("1,234.56", formato americano): não é brasileiro; segue como
        // veio, para a validação recusar em vez de gravar 1,23456.
        if (str_contains($texto, ',') && strrpos($texto, '.') > strrpos($texto, ',')) {
            return $texto;
        }
        if (str_contains($texto, ',')) {
            // Com ponto e vírgula, o ponto só vale como milhar em grupos de 3 ("1.5,00" segue como veio).
            if (str_contains($texto, '.') && preg_match('/^[1-9]\d{0,2}(\.\d{3})+,\d*$/', $texto) !== 1) {
                return $texto;
            }

            return str_replace(['.', ','], ['', '.'], $texto);
        }
        if (preg_match('/^[1-9]\d{0,2}(\.\d{3})+$/', $texto) === 1) {
            return str_replace('.', '', $texto);
        }

        return $texto;
    }

    /**
     * Quantidade, valor e desconto digitados na tentativa de criação que falhou, por id do item do modelo,
     * para a tela voltar com eles. Só chaves inteiras positivas e valores simples, em texto.
     *
     * @param array<string, mixed> $input
     * @return array{quantidades: array<int, string>, valores: array<int, string>, descontos: array<int, string>}
     */
    public static function digitadosDaTentativa(array $input): array
    {
        $ler = static function (mixed $lista): array {
            $saida = [];
            foreach (is_array($lista) ? $lista : [] as $id => $valor) {
                if (is_scalar($valor) && preg_match('/^[1-9]\d*$/', (string) $id) === 1) {
                    $saida[(int) $id] = (string) $valor;
                }
            }

            return $saida;
        };

        return [
            'quantidades' => $ler($input['_modelo_quantidades'] ?? null),
            'valores'     => $ler($input['_modelo_valores'] ?? null),
            'descontos'   => $ler($input['_modelo_descontos'] ?? null),
        ];
    }

    /**
     * Itens do modelo como vão para a proposta: o valor e o desconto (%) digitados para cada item
     * (quando válidos) substituem os do modelo; vazio ou inválido mantém o do modelo. Cada item sai
     * com a regra de preço e o preço do modelo (valor_modelo, o valor travado ou o piso); '_ajustado'
     * marca o valor digitado abaixo do piso, que ficou no piso.
     *
     * @param list<array<string, mixed>> $itens_modelo linhas de ModeloItem (com id)
     * @param array<int|string, mixed> $valores valor digitado por id do item do modelo
     * @param array<int|string, mixed> $descontos desconto (%) digitado por id do item do modelo
     * @param array<int|string, mixed> $quantidades quantidade digitada por id do item do modelo (maior que zero)
     * @return list<array<string, mixed>>
     */
    public static function itensDaCopia(array $itens_modelo, array $valores, array $descontos = [], array $quantidades = []): array
    {
        // Os campos do quadro são numéricos: o navegador manda ponto decimal ("1.125" é 1,125). Só
        // texto com vírgula passa pela leitura brasileira (ponto de milhar).
        $ler = static function (mixed $v): ?float {
            $n = is_string($v) && self::decimalSimples($v) ? (float) $v : self::lerValor($v);

            return $n !== null && $n >= 0 && $n < self::VALOR_MAXIMO ? $n : null;
        };
        $copia = [];
        foreach ($itens_modelo as $item) {
            $id = (int) ($item['id'] ?? 0);
            $regra = self::normalizarRegra($item['regra_preco'] ?? null);
            $item['regra_preco']  = $regra;
            $item['valor_modelo'] = $regra === self::REGRA_LIVRE ? null : $item['valor_unitario'];
            // Travado ignora o digitado; mínimo abaixo do piso fica no preço do modelo (o piso).
            $digitado = $regra === self::REGRA_TRAVADO ? null : $ler($valores[$id] ?? null);
            if ($digitado !== null && !self::precoPermitido($regra, $item['valor_modelo'], $digitado)) {
                $item['_ajustado'] = true;
            } elseif ($digitado !== null) {
                $item['valor_unitario'] = $digitado;
            }
            $desconto = $ler($descontos[$id] ?? null);
            if ($desconto !== null) {
                $item['desconto_pct'] = round(min(100.0, $desconto), 2);
            }
            // Quantidade vale para qualquer regra de preço (a matrícula é travada, mas a empresa pode querer várias).
            $quantidade = $ler($quantidades[$id] ?? null);
            if ($quantidade !== null && round($quantidade, 2) > 0 && $quantidade < self::QUANTIDADE_MAXIMA) {
                $item['quantidade'] = round($quantidade, 2);
            }
            $copia[] = $item;
        }

        return $copia;
    }

    /**
     * Nome da proposta quando não é digitado: "{modelo} – {razão social}", com o que houver;
     * sem nenhum dos dois, "Proposta".
     */
    public static function nomeAutomatico(string $modelo, string $empresa): string
    {
        $partes = array_values(array_filter([trim($modelo), trim($empresa)], static fn (string $p): bool => $p !== ''));

        return $partes === [] ? 'Proposta' : mb_substr(implode(' – ', $partes), 0, 255);
    }

    /** Formato do código gravado nos aceites novos. Os formatos 1 a 4 continuam valendo para os antigos. */
    public const HASH_FORMATO_ATUAL = 5;

    /**
     * SHA-256 do que o cliente aceita, no formato 1 (aceites da versão 1.0.0).
     *
     * @param array{numero: string, versao: int, titulo: string, emissao: string, validade_dias: int, aviso_previo: int, condicoes: string} $cabecalho
     * @param list<array{tipo: string, name: string, quantidade: mixed, valor_unitario: mixed, desconto_pct: mixed}> $itens na ordem exibida
     */
    public static function hashValores(array $cabecalho, array $itens): string
    {
        return self::sha256(self::conteudoFormato1($cabecalho, $itens, true));
    }

    /**
     * SHA-256 do que o cliente aceita, no formato 2: o do formato 1 mais a empresa (razão social e
     * CNPJ), os blocos de texto da proposta e o cargo de quem aceitou.
     *
     * @param array{numero: string, versao: int, titulo: string, emissao: string, validade_dias: int, aviso_previo: int, condicoes: string, razao_social: string, cnpj: string} $cabecalho
     * @param list<array{tipo: string, name: string, quantidade: mixed, valor_unitario: mixed, desconto_pct: mixed}> $itens na ordem exibida
     * @param list<array{titulo: string, conteudo: string}> $blocos na ordem exibida
     */
    public static function hashValoresFormato2(array $cabecalho, array $itens, array $blocos, string $cargo): string
    {
        return self::sha256(self::conteudoFormato2($cabecalho, $itens, $blocos, $cargo, true));
    }

    /**
     * Código do aceite no formato 3: o conteúdo do formato 2 mais o que o cliente vê (nome fantasia,
     * solicitante, modo de exibição dos valores e a posição de cada bloco) e quem aceitou (nome, CPF e o
     * momento, em segundos desde 1970, que não muda com o fuso de quem confere), assinado com a chave
     * secreta do GLPI (HMAC-SHA256). Sem a chave, quem edita o banco não recalcula o código.
     *
     * @param array{numero: string, versao: int, titulo: string, emissao: string, validade_dias: int, aviso_previo: int, condicoes: string, razao_social: string, cnpj: string, nome_fantasia: string, solicitante: string, exibicao: string} $cabecalho
     * @param list<array{tipo: string, name: string, quantidade: mixed, valor_unitario: mixed, desconto_pct: mixed}> $itens na ordem exibida
     * @param list<array{titulo: string, conteudo: string, depois: bool}> $blocos na ordem exibida
     * @param array{nome: string, cpf: string, momento: int} $aceite
     */
    public static function hashValoresFormato3(array $cabecalho, array $itens, array $blocos, string $cargo, array $aceite, string $chave): string
    {
        return self::assinado(3, $cabecalho, $itens, $blocos, $cargo, $aceite, $chave, true);
    }

    /**
     * Código do aceite no formato 4: o mesmo conteúdo do formato 3, com o subtotal e os totais no
     * arredondamento certo (meio centavo para cima; ver arredondar()).
     *
     * @param array{numero: string, versao: int, titulo: string, emissao: string, validade_dias: int, aviso_previo: int, condicoes: string, razao_social: string, cnpj: string, nome_fantasia: string, solicitante: string, exibicao: string} $cabecalho
     * @param list<array{tipo: string, name: string, quantidade: mixed, valor_unitario: mixed, desconto_pct: mixed}> $itens na ordem exibida
     * @param list<array{titulo: string, conteudo: string, depois: bool}> $blocos na ordem exibida
     * @param array{nome: string, cpf: string, momento: int} $aceite
     */
    public static function hashValoresFormato4(array $cabecalho, array $itens, array $blocos, string $cargo, array $aceite, string $chave): string
    {
        return self::assinado(4, $cabecalho, $itens, $blocos, $cargo, $aceite, $chave, false);
    }

    /**
     * Código do aceite no formato 5: o do formato 4 mais a declaração que o cliente marcou, que é
     * editável na configuração desde a 1.19.0.
     *
     * @param array<string, mixed> $cabecalho
     * @param list<array<string, mixed>> $itens na ordem exibida
     * @param list<array{titulo: string, conteudo: string, depois: bool}> $blocos na ordem exibida
     * @param array{nome: string, cpf: string, momento: int, declaracao: string} $aceite
     */
    public static function hashValoresFormato5(array $cabecalho, array $itens, array $blocos, string $cargo, array $aceite, string $chave): string
    {
        return self::assinado(5, $cabecalho, $itens, $blocos, $cargo, $aceite, $chave, false);
    }

    /**
     * @param array<string, mixed> $cabecalho
     * @param list<array<string, mixed>> $itens
     * @param list<array{titulo: string, conteudo: string, depois: bool}> $blocos
     * @param array{nome: string, cpf: string, momento: int, declaracao?: string} $aceite
     */
    private static function assinado(int $formato, array $cabecalho, array $itens, array $blocos, string $cargo, array $aceite, string $chave, bool $legado): string
    {
        $base = self::conteudoFormato2($cabecalho, $itens, $blocos, $cargo, $legado);
        $base['empresa']['nome_fantasia'] = (string) $cabecalho['nome_fantasia'];
        $base['blocos'] = array_map(
            static fn (array $b): array => ['titulo' => (string) $b['titulo'], 'conteudo' => (string) $b['conteudo'], 'depois' => (bool) $b['depois']],
            array_values($blocos)
        );
        $conteudo = ['formato' => $formato] + $base + [
            'solicitante' => (string) $cabecalho['solicitante'],
            'exibicao'    => self::exibicaoValida($cabecalho['exibicao']),
            'aceite'      => [
                'nome'    => (string) $aceite['nome'],
                'cpf'     => Cpf::somenteDigitos((string) $aceite['cpf']),
                'momento' => (int) $aceite['momento'],
            ],
        ];
        if ($formato >= 5) {
            $conteudo['aceite']['declaracao'] = (string) ($aceite['declaracao'] ?? '');
        }

        return hash_hmac('sha256', json_encode($conteudo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $chave);
    }

    /**
     * Selo dos códigos dos formatos 1 e 2, calculado na atualização com a chave do GLPI. Sem ele, quem
     * só tem o banco rebaixaria um aceite do formato 3 para o 2 e recalcularia o código.
     */
    public static function seloLegado(int $id, int $formato, string $hash, string $chave): string
    {
        return hash_hmac('sha256', "legado|$id|$formato|$hash", $chave);
    }

    /**
     * @param array{numero: string, versao: int, titulo: string, emissao: string, validade_dias: int, aviso_previo: int, condicoes: string, razao_social: string, cnpj: string} $cabecalho
     * @param list<array{tipo: string, name: string, quantidade: mixed, valor_unitario: mixed, desconto_pct: mixed}> $itens
     * @param list<array{titulo: string, conteudo: string}> $blocos
     * @return array<string, mixed>
     */
    private static function conteudoFormato2(array $cabecalho, array $itens, array $blocos, string $cargo, bool $legado): array
    {
        return self::conteudoFormato1($cabecalho, $itens, $legado) + [
            'formato' => 2,
            'empresa' => [
                'razao_social' => (string) $cabecalho['razao_social'],
                'cnpj'         => Cnpj::normalizar((string) $cabecalho['cnpj']),
            ],
            'blocos'  => array_map(
                static fn (array $b): array => ['titulo' => (string) $b['titulo'], 'conteudo' => (string) $b['conteudo']],
                array_values($blocos)
            ),
            'cargo'   => (string) $cargo,
        ];
    }

    /**
     * @param array<string, mixed> $conteudo
     */
    private static function sha256(array $conteudo): string
    {
        return hash('sha256', json_encode($conteudo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $cabecalho
     * @param list<array<string, mixed>> $itens
     * @return array<string, mixed>
     */
    private static function conteudoFormato1(array $cabecalho, array $itens, bool $legado): array
    {
        $dec = static fn ($v, int $casas): string => number_format((float) $v, $casas, '.', '');

        $linhas = [];
        foreach ($itens as $item) {
            $linhas[] = [
                'tipo'           => (string) $item['tipo'],
                'nome'           => (string) $item['name'],
                'quantidade'     => $dec($item['quantidade'], 2),
                'valor_unitario' => $dec($item['valor_unitario'], 4),
                'desconto_pct'   => $dec($item['desconto_pct'], 2),
                'subtotal'       => $dec(self::subtotal($item['quantidade'], $item['valor_unitario'], $item['desconto_pct'], $legado), 2),
            ];
        }
        $totais = self::totais($itens, $legado);

        return [
            'numero'        => (string) $cabecalho['numero'],
            'versao'        => (int) $cabecalho['versao'],
            'titulo'        => (string) $cabecalho['titulo'],
            'emissao'       => (string) $cabecalho['emissao'],
            'validade_dias' => (int) $cabecalho['validade_dias'],
            'aviso_previo'  => (int) $cabecalho['aviso_previo'],
            'condicoes'     => (string) $cabecalho['condicoes'],
            'itens'         => $linhas,
            'total_mensal'  => $dec($totais[self::TIPO_RECORRENTE], 2),
            'total_unico'   => $dec($totais[self::TIPO_PONTUAL], 2),
        ];
    }

    /**
     * Código de verificação exibido: os 16 primeiros caracteres do hash, em grupos de 4 (ex.: 77EB-0631-CBC7-0772).
     */
    public static function codigo(?string $hash): string
    {
        if ($hash === null || $hash === '') {
            return '';
        }

        return implode('-', str_split(strtoupper(substr($hash, 0, 16)), 4));
    }
}
