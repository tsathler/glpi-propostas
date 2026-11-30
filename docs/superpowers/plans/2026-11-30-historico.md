# Histórico de modificações — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** o Histórico nativo do GLPI registra todas as mudanças editáveis de modelos, blocos e propostas, e a ficha de cada um mostra quem fez a última modificação.

**Architecture:** o GLPI só registra campos com opção de busca; o plano acrescenta as que faltam (fora da busca, `nosearch`) e liga `$dohistory` em `ModeloBloco`. A "última modificação" lê a entrada mais recente de `glpi_logs` do item, por uma classe pequena `Historico`, e cada formulário mostra uma linha.

**Tech Stack:** PHP 8.2+, GLPI 11 (Log, CommonDBTM), Twig, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-30-historico-design.md`

## Global Constraints

- Branch `feat/historico`. Sem migração de banco.
- Quem vê a aba Histórico é configuração de perfil (direito "Histórico" do GLPI), não código.
- Textos da tela em português com `__('…', 'propostas')`; repositório público sem nomes, domínios ou IPs.
- Commits Conventional Commits em inglês, com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Testes: `vendor/bin/phpunit` (180 passam antes da mudança).

## Review Focus

1. **Item sem nenhuma entrada no histórico** (antigo, ou histórico limpo pelo GLPI): a ficha não mostra a linha, sem erro (teste em Task 1 para o nome vazio; Task 2 trata o `null`).
2. **Nome no log sem o "(id)"** ou com parênteses no próprio nome ("Ana (TI) (12)"): mostra o nome sem só o último "(id)" (teste em Task 1).
3. **Mudança feita pelo sistema** (ação automática, aceite do cliente): a entrada do GLPI não tem usuário; a linha mostra o que o GLPI gravou, sem quebrar (Task 1).
4. **Opção de busca nova aparecendo na busca e nas ações em massa:** precisa de `nosearch` e `massiveaction => false` (Task 2, passo de código).
5. **IDs de opção de busca reaproveitados** (o 6 do modelo foi o desconto sugerido): usar ids novos a partir de 30 (Task 2).

---

### Task 1: `Historico` — última modificação a partir do log

**Files:**
- Create: `src/Historico.php`
- Test: `tests/HistoricoTest.php`

**Interfaces:**
- Produces:
  - `Historico::nomeDoLog(string $user_name): string` — tira o " (id)" do fim, que o GLPI acrescenta ao nome; vazio fica vazio.
  - `Historico::ultimaModificacao(CommonDBTM $item): ?array` — `['usuario' => string, 'data' => string]` da entrada mais recente de `glpi_logs` com o `itemtype` e o `items_id` do item (`ORDER BY id DESC`, `LIMIT 1`); `null` se não houver.

- [ ] **Step 1: Testes**

```php
public function testNomeDoLog(): void
{
    self::assertSame('Fulano de Tal', Historico::nomeDoLog('Fulano de Tal (12)'));
    self::assertSame('Ana (TI)', Historico::nomeDoLog('Ana (TI) (7)'));
    self::assertSame('Sem id', Historico::nomeDoLog('Sem id'));
    self::assertSame('', Historico::nomeDoLog(''));
}
```

- [ ] **Step 2: Rodar e ver falhar** — `vendor/bin/phpunit tests/HistoricoTest.php` → FAIL (classe não existe).
- [ ] **Step 3: Implementar** `nomeDoLog` (regex do último ` (\d+)` no fim) e `ultimaModificacao` (`$DB->request` em `glpi_logs`).
- [ ] **Step 4: Suíte toda** → passa.
- [ ] **Step 5: Commit** — `feat: read the last modifier from the GLPI log`

### Task 2: Registro completo e a linha na ficha

**Files:**
- Modify: `src/Modelo.php`, `src/Bloco.php`, `src/Proposta.php` (`rawSearchOptions`, `showForm`)
- Modify: `src/ModeloBloco.php` (`$dohistory = true`)
- Modify: `templates/modelo.form.html.twig`, `templates/bloco.form.html.twig`, `templates/proposta.form.html.twig`
- Modify: `CHANGELOG.md` ([Unreleased] Added/Changed), `README.md` (seção de histórico e o direito "Histórico")

**Interfaces:**
- Consumes: `Historico::ultimaModificacao`.

- [ ] **Step 1: Opções de busca que faltam**, com `nosearch => true` e `massiveaction => false`, ids a partir de 30:
  - Modelo: `aviso_previo_dias` (integer), `condicoes` (text), `exibicao` (string).
  - Bloco: `conteudo` (text), `depois_dos_valores` (bool).
  - Proposta: `aviso_previo_dias` (integer), `condicoes` (text), `exibicao` (string).
- [ ] **Step 2:** `ModeloBloco::$dohistory = true`.
- [ ] **Step 3: Linha na ficha.** `showForm` dos três passa `ultima => Historico::ultimaModificacao($this)` (só quando o item não é novo). Cada template mostra, quando `ultima` existe, `<div class="col-12 text-muted small"><i class="ti ti-history"></i> Última modificação: {usuario}, {data|formatted_datetime}</div>` (texto traduzível `'Última modificação: %s, %s'`).
- [ ] **Step 4:** CHANGELOG e README.
- [ ] **Step 5:** `php -l` nos arquivos e a suíte → passa.
- [ ] **Step 6: Staging (rc):** como Super-Admin, mudar as condições de um modelo, o texto de um bloco e incluir/remover um bloco no modelo → as três mudanças aparecem no Histórico; a linha "Última modificação" mostra o nome certo nos três formulários; como Gestor comercial, a linha aparece e a aba não (sem o direito).
- [ ] **Step 7: Commit** — `feat: complete the change history and show the last modifier`
