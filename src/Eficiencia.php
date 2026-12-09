<?php

/**
 * Propostas - conta do relatório de eficiência (conversão e fechamento por consultor e equipe).
 *
 * Sem dependência do GLPI: recebe as propostas já carregadas (testável sozinho).
 *
 * Linha de proposta (entrada): consultor int, status string, versao int, tickets_id int,
 * data_emissao 'Y-m-d', data_aceite ?'Y-m-d', por_unidade bool, recorrente float, pontual float,
 * motivo_recusa ?int (id do MotivoRecusa, só a recusada).
 *
 * @license GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 */

namespace GlpiPlugin\Propostas;

final class Eficiencia
{
    /** Em negociação no relatório: com o cliente ou reaberta para ajuste. */
    private const EM_ABERTO = [...Regras::STATUS_EM_ABERTO, Regras::STATUS_RASCUNHO];

    private const VAZIA = [
        'enviadas'      => 0,
        'aceitas_envio' => 0,
        'em_aberto'     => 0,
        'recusadas'     => 0,
        'encerradas'    => 0, // expiradas ou canceladas depois do envio
        'taxa'          => null,
        'aceitas'       => 0,
        'recorrente'    => 0.0,
        'pontual'       => 0.0,
        'por_unidade'   => 0,
        'motivos_recusa' => [], // código do motivo => quantidade
    ];

    /**
     * A proposta chegou a ser enviada? Todo rascunho nasce com data de emissão, então ela não basta.
     * Rascunho só conta reaberto (versão > 1); cancelada, se teve chamado (aberto ao gerar o link)
     * ou passou de uma versão.
     */
    public static function enviada(array $p): bool
    {
        // shortcut: enviada cuja abertura de chamado falhou e foi cancelada na versão 1 não conta; guardar a data de envio numa coluna se isso incomodar
        return match ($p['status']) {
            Regras::STATUS_RASCUNHO  => (int) $p['versao'] > 1,
            Regras::STATUS_CANCELADA => (int) $p['tickets_id'] > 0 || (int) $p['versao'] > 1,
            default         => true,
        };
    }

    /**
     * Conversão pela data de envio e fechamento (com valor) pela data do aceite, ambos em [inicio, fim].
     *
     * @param list<array> $propostas
     * @return array<int, array> chave = id do consultor
     */
    public static function porConsultor(array $propostas, string $inicio, string $fim): array
    {
        $linhas = [];
        foreach ($propostas as $p) {
            $enviada_no_periodo = self::enviada($p) && self::dentro($p['data_emissao'] ?? null, $inicio, $fim);
            $aceita_no_periodo  = $p['status'] === Regras::STATUS_ACEITA && self::dentro($p['data_aceite'] ?? null, $inicio, $fim);
            // Rascunho e cancelada sem envio entram na consulta, mas não criam linha zerada do consultor.
            if (!$enviada_no_periodo && !$aceita_no_periodo) {
                continue;
            }
            $l = $linhas[(int) $p['consultor']] ?? self::VAZIA;

            if ($enviada_no_periodo) {
                $l['enviadas']++;
                if ($p['status'] === Regras::STATUS_ACEITA) {
                    $l['aceitas_envio']++;
                } elseif (in_array($p['status'], self::EM_ABERTO, true)) {
                    $l['em_aberto']++;
                } elseif ($p['status'] === Regras::STATUS_RECUSADA) {
                    $l['recusadas']++;
                    $motivo = (int) ($p['motivo_recusa'] ?? 0);
                    $l['motivos_recusa'][$motivo] = ($l['motivos_recusa'][$motivo] ?? 0) + 1;
                } else {
                    $l['encerradas']++;
                }
            }

            if ($aceita_no_periodo) {
                $l['aceitas']++;
                if ($p['por_unidade']) {
                    $l['por_unidade']++;
                } else {
                    $l['recorrente'] += (float) $p['recorrente'];
                    $l['pontual']    += (float) $p['pontual'];
                }
            }

            $linhas[(int) $p['consultor']] = $l;
        }

        foreach ($linhas as &$l) {
            $l['taxa'] = self::taxa($l['aceitas_envio'], $l['enviadas']);
        }

        return $linhas;
    }

    /**
     * Soma as linhas dos membros de cada equipe (consultor em duas equipes entra nas duas).
     *
     * @param array<int, array> $por_consultor
     * @param array<int, list<int>> $membros_por_equipe
     * @return array<int, array> chave = id do grupo
     */
    public static function porEquipe(array $por_consultor, array $membros_por_equipe): array
    {
        $equipes = [];
        foreach ($membros_por_equipe as $grupo => $membros) {
            $soma = self::VAZIA;
            foreach (array_unique($membros) as $id) {
                if (!isset($por_consultor[$id])) {
                    continue;
                }
                foreach (['enviadas', 'aceitas_envio', 'em_aberto', 'recusadas', 'encerradas', 'aceitas', 'recorrente', 'pontual', 'por_unidade'] as $campo) {
                    $soma[$campo] += $por_consultor[$id][$campo];
                }
                foreach ($por_consultor[$id]['motivos_recusa'] as $motivo => $n) {
                    $soma['motivos_recusa'][$motivo] = ($soma['motivos_recusa'][$motivo] ?? 0) + $n;
                }
            }
            $soma['taxa'] = self::taxa($soma['aceitas_envio'], $soma['enviadas']);
            $equipes[$grupo] = $soma;
        }

        return $equipes;
    }

    /**
     * "Preço: 8, Fechou com outro fornecedor: 3", na ordem de cadastro dos motivos (id); motivo sem nome
     * (excluído no banco) aparece como "Motivo nº id".
     *
     * @param array<int, int> $motivos id do motivo => quantidade
     * @param array<int, string> $nomes id do motivo => nome
     */
    public static function textoMotivos(array $motivos, array $nomes): string
    {
        ksort($motivos);
        $partes = [];
        foreach ($motivos as $motivo => $n) {
            $partes[] = ($nomes[$motivo] ?? 'Motivo nº ' . $motivo) . ': ' . $n;
        }

        return implode(', ', $partes);
    }

    /** Fração 0–1; null sem nenhuma enviada. */
    public static function taxa(int $aceitas, int $enviadas): ?float
    {
        return $enviadas === 0 ? null : $aceitas / $enviadas;
    }

    /**
     * Período pedido, se as duas datas forem válidas e em ordem; senão, o mês de $hoje.
     *
     * @return array{0: string, 1: string}
     */
    public static function periodo(?string $inicio, ?string $fim, \DateTimeImmutable $hoje): array
    {
        if (self::dataValida($inicio) && self::dataValida($fim) && $inicio <= $fim) {
            return [$inicio, $fim];
        }

        return [$hoje->format('Y-m-01'), $hoje->format('Y-m-t')];
    }

    /** Impede que a planilha leia a célula como fórmula. */
    public static function celulaCsv(string $valor): string
    {
        return $valor !== '' && str_contains("=+-@\t\r", $valor[0]) ? "'" . $valor : $valor;
    }

    /** Colunas de todos os formatos de exportação, na ordem de linhasExportacao(). */
    public const CABECALHO_EXPORTACAO = [
        'Nome', 'Enviadas', 'Aceitas (das enviadas)', 'Em negociação', 'Recusadas', 'Expiradas ou canceladas', 'Taxa',
        'Aceitas no período', 'R$ mensal', 'R$ pontual', 'Por unidade', 'Motivos da recusa',
    ];

    /** Índices (base 0) das colunas que cada formato precisa formatar. */
    public const COLUNA_TAXA = 6;
    public const COLUNAS_VALOR = [8, 9];

    /**
     * Linhas nomeadas (linha de resultado + 'nome' e 'motivos_texto') na ordem do cabeçalho, com valores crus:
     * taxa em fração 0–1 ou null, valores em float. Cada formato de saída formata do seu jeito.
     *
     * @param list<array> $linhas
     * @return list<list<mixed>>
     */
    public static function linhasExportacao(array $linhas): array
    {
        return array_map(static fn (array $l): array => [
            $l['nome'], $l['enviadas'], $l['aceitas_envio'], $l['em_aberto'], $l['recusadas'], $l['encerradas'], $l['taxa'],
            $l['aceitas'], $l['recorrente'], $l['pontual'], $l['por_unidade'], $l['motivos_texto'],
        ], $linhas);
    }

    /**
     * Linha de exportação em texto (CSV e PDF): taxa em %, valores com vírgula decimal.
     *
     * @param list<mixed> $linha
     * @return list<mixed>
     */
    public static function emTexto(array $linha, string $milhar): array
    {
        $linha[self::COLUNA_TAXA] = $linha[self::COLUNA_TAXA] === null
            ? ''
            : number_format($linha[self::COLUNA_TAXA] * 100, 1, ',', '') . '%';
        foreach (self::COLUNAS_VALOR as $c) {
            $linha[$c] = number_format($linha[$c], 2, ',', $milhar);
        }

        return $linha;
    }

    /**
     * Linha do CSV: o tipo (Consultor/Equipe) e as colunas em texto. Nome e motivos são texto livre:
     * nenhum sai como fórmula.
     *
     * @param list<mixed> $linha
     * @return list<mixed>
     */
    public static function linhaCsv(string $tipo, array $linha): array
    {
        $linha = array_map(static fn ($c) => is_string($c) ? self::celulaCsv($c) : $c, $linha);

        return [$tipo, ...self::emTexto($linha, '')];
    }

    /**
     * WHERE das propostas do relatório: visibilidade, entidades e "enviada ou aceita no período".
     * Entidades e período vão com chaves numéricas: os dois podem vir com 'OR', e a união de arrays
     * com + manteria só o primeiro.
     *
     * @param array<string, mixed> $visibilidade
     * @param array<int|string, mixed> $entidades
     * @param mixed $aceites_no_periodo subconsulta com os ids aceitos no período
     * @return array<int|string, mixed>
     */
    public static function criteriosPeriodo(array $visibilidade, array $entidades, string $tabela, string $inicio, string $fim, mixed $aceites_no_periodo): array
    {
        return $visibilidade + [
            $entidades,
            ['OR' => [
                ['AND' => [
                    [$tabela . '.data_emissao' => ['>=', $inicio]],
                    [$tabela . '.data_emissao' => ['<=', $fim]],
                ]],
                [$tabela . '.id' => $aceites_no_periodo],
            ]],
        ];
    }

    private static function dataValida(?string $data): bool
    {
        if ($data === null) {
            return false;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $data);

        return $d !== false && $d->format('Y-m-d') === $data;
    }

    private static function dentro(?string $data, string $inicio, string $fim): bool
    {
        return $data !== null && $data !== '' && $data >= $inicio && $data <= $fim;
    }
}
