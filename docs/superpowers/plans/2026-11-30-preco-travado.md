# Preço travado e preço mínimo — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** cada item do modelo ganha a regra de preço livre/travado/mínimo, copiada para a proposta e conferida no servidor, e a aba Itens ganha edição por linha.

**Architecture:** a regra vive em funções puras de `Calculo` (testadas); `PropostaItem` aplica a regra na edição, na inclusão e na remoção; a cópia (`itensDaCopia` + `copiarLinhas`) grava `regra_preco` e `valor_modelo`; o Twig compartilhado da aba Itens ganha a linha editável.

**Tech Stack:** PHP 8.2+, GLPI 11 (CommonDBChild, Migration), Twig, JS sem dependências, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-11-30-preco-travado-design.md`

## Global Constraints

- Branch `feat/preco-travado`; versão `1.13.0`.
- Valores de regra: `'livre'`, `'travado'`, `'minimo'`; padrão `'livre'`.
- Colunas: `regra_preco varchar(10) NOT NULL DEFAULT 'livre'` em `glpi_plugin_propostas_modeloitems` e `glpi_plugin_propostas_propostaitems`; `valor_modelo decimal(20,4) DEFAULT NULL` só em `glpi_plugin_propostas_propostaitems`.
- O desconto nunca é limitado pela regra.
- Textos da tela em português, com `__('…', 'propostas')`; código e comentários seguem o estilo do arquivo.
- Repositório público: nada de nomes, domínios ou IPs em código, commits ou docs.
- Commits em Conventional Commits, em inglês, terminando com `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Testes: `vendor/bin/phpunit` (174 passam antes da mudança).

## Review Focus

1. **Vírgula decimal na linha editável** ("230,50"): `validarItem` normaliza antes da conferência da regra; a ordem importa (Task 2, teste de `precoPermitido` recebe float já normalizado; o passo de código fixa a ordem).
2. **Piso com 4 casas contra valor digitado com 2** (piso 210.7300, digitado 210.73): é igual, então é permitido. Comparar arredondando a 4 casas (teste em Task 1).
3. **Item travado salvo pela linha** com o campo de valor desabilitado (o navegador não envia o campo): o update sem `valor_unitario` passa (Task 2, a conferência só roda quando o campo vem).
4. **Propostas antigas** (`regra_preco = 'livre'`, `valor_modelo = NULL`) continuam como hoje: editáveis, removíveis, lista aberta (testes em Task 1).
5. **Regra com `valor_modelo` NULL** (dado incompleto): tratada como livre, sem erro (teste em Task 1).

---

### Task 1: Regra de preço em `Calculo`

**Files:**
- Modify: `src/Calculo.php` (constantes perto de `TIPO_*`; `itensDaCopia` em ~197)
- Test: `tests/PrecoTest.php` (novo, no estilo de `tests/ModeloValoresTest.php`)

**Interfaces:**
- Produces:
  - `Calculo::REGRA_LIVRE = 'livre'`, `REGRA_TRAVADO = 'travado'`, `REGRA_MINIMO = 'minimo'`
  - `Calculo::getRegras(): array<string,string>` — rótulos: `'Livre'`, `'Travado'`, `'Mínimo (só pode subir)'`
  - `Calculo::normalizarRegra(mixed $regra): string` — desconhecido vira `'livre'`
  - `Calculo::precoPermitido(string $regra, mixed $valor_modelo, float $valor): bool`
  - `Calculo::listaFechada(iterable $itens): bool` — true se algum item tem regra ≠ livre e `valor_modelo` não nulo
  - `Calculo::itensDaCopia(array $itens_modelo, array $valores, array $descontos = []): array` — mesma assinatura; cada item sai com `regra_preco`, `valor_modelo` e, quando o valor digitado subiu para o piso, `_ajustado => true`

- [ ] **Step 1: Escrever os testes**

```php
public function testPrecoPermitido(): void
{
    self::assertTrue(Calculo::precoPermitido('livre', null, 0.0));
    self::assertTrue(Calculo::precoPermitido('livre', 210.73, 1.0));
    self::assertTrue(Calculo::precoPermitido('travado', '210.7300', 210.73));
    self::assertFalse(Calculo::precoPermitido('travado', '210.7300', 210.74));
    self::assertTrue(Calculo::precoPermitido('minimo', '210.7300', 210.73));
    self::assertTrue(Calculo::precoPermitido('minimo', '210.7300', 300.0));
    self::assertFalse(Calculo::precoPermitido('minimo', '210.7300', 210.72));
    self::assertTrue(Calculo::precoPermitido('minimo', null, 1.0));   // dado incompleto: livre
    self::assertTrue(Calculo::precoPermitido('xyz', '210.73', 1.0));  // regra desconhecida: livre
}

public function testNormalizarRegra(): void
{
    self::assertSame('travado', Calculo::normalizarRegra('travado'));
    self::assertSame('livre', Calculo::normalizarRegra(null));
    self::assertSame('livre', Calculo::normalizarRegra('TRAVADO'));
}

public function testListaFechada(): void
{
    self::assertFalse(Calculo::listaFechada([]));
    self::assertFalse(Calculo::listaFechada([['regra_preco' => 'livre', 'valor_modelo' => null]]));
    self::assertFalse(Calculo::listaFechada([['regra_preco' => 'travado', 'valor_modelo' => null]]));
    self::assertTrue(Calculo::listaFechada([
        ['regra_preco' => 'livre', 'valor_modelo' => null],
        ['regra_preco' => 'minimo', 'valor_modelo' => '372.8300'],
    ]));
}

public function testCopiaRespeitaRegra(): void
{
    $modelo = [
        ['id' => 1, 'valor_unitario' => '250.0000', 'desconto_pct' => '0.00', 'regra_preco' => 'travado'],
        ['id' => 2, 'valor_unitario' => '210.7300', 'desconto_pct' => '0.00', 'regra_preco' => 'minimo'],
        ['id' => 3, 'valor_unitario' => '372.8300', 'desconto_pct' => '0.00', 'regra_preco' => 'minimo'],
        ['id' => 4, 'valor_unitario' => '100.0000', 'desconto_pct' => '0.00', 'regra_preco' => 'livre'],
    ];
    $copia = Calculo::itensDaCopia($modelo, [1 => '999', 2 => '200', 3 => '400', 4 => '50'], [1 => '7']);

    self::assertSame(250.0, (float) $copia[0]['valor_unitario']);   // travado ignora o digitado
    self::assertSame(7.0, (float) $copia[0]['desconto_pct']);       // desconto livre
    self::assertSame(210.73, (float) $copia[1]['valor_unitario']);  // abaixo do piso: vira o piso
    self::assertTrue($copia[1]['_ajustado'] ?? false);
    self::assertSame(400.0, (float) $copia[2]['valor_unitario']);   // acima do piso: fica
    self::assertArrayNotHasKey('_ajustado', $copia[2]);
    self::assertSame(50.0, (float) $copia[3]['valor_unitario']);
    self::assertSame('210.7300', $copia[1]['valor_modelo']);        // piso = preço do modelo
    self::assertNull($copia[3]['valor_modelo']);                     // livre não guarda piso
    self::assertSame('minimo', $copia[1]['regra_preco']);
}

public function testCopiaDeModeloAntigoSemRegra(): void
{
    $copia = Calculo::itensDaCopia([['id' => 1, 'valor_unitario' => '10.0000', 'desconto_pct' => '0.00']], [1 => '5']);
    self::assertSame('livre', $copia[0]['regra_preco']);
    self::assertSame(5.0, (float) $copia[0]['valor_unitario']);
}
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/phpunit tests/PrecoTest.php`
Expected: FAIL (`Calculo::precoPermitido` indefinido).

- [ ] **Step 3: Implementar em `src/Calculo.php`**

`precoPermitido`: regra normalizada; `valor_modelo` não numérico → true; compara `round($valor, 4)` com `round((float) $valor_modelo, 4)` (`==` para travado, `>=` para mínimo). `itensDaCopia`: `valor_modelo` = `$item['valor_unitario']` do modelo quando a regra não é livre, senão null; travado ignora `$valores[$id]`; mínimo com digitado abaixo do piso grava o piso e `_ajustado => true`.

- [ ] **Step 4: Rodar a suíte toda**

Run: o comando de testes das Global Constraints. Expected: todos passam (174 + os novos).

- [ ] **Step 5: Commit** — `feat: add price rule helpers for template items`

---

### Task 2: Banco, cópia e regra no servidor

**Files:**
- Modify: `hook.php` (depois do bloco "1.4.0: exibição…", ~313)
- Modify: `src/Proposta.php` (`copiarLinhas`, ~891)
- Modify: `src/Modelo.php` (`copiarParaProposta`, ~154)
- Modify: `src/ValidaItem.php` (`validarItem`)
- Modify: `src/PropostaItem.php`
- Modify: `front/propostaitem.form.php`

**Interfaces:**
- Consumes: tudo que a Task 1 produz.
- Produces:
  - `PropostaItem::listaFechadaDaProposta(int $propostas_id): bool` (usa `getItensDaProposta` + `Calculo::listaFechada`)
  - `PropostaItem::podeRemover(array $row): bool` — false quando `regra_preco` ≠ livre e `valor_modelo` não nulo

- [ ] **Step 1: Migração.** No `hook.php`, comentário `// 1.13.0: regra de preço do item (livre, travado, mínimo) e o preço do modelo copiado para a proposta.`; `addField` de `regra_preco` nas duas tabelas (`after => 'desconto_pct'`) e de `valor_modelo` em propostaitems (`after => 'regra_preco'`); `migrationOneTable` em cada uma.

- [ ] **Step 2: Cópia.** `copiarLinhas` passa também `'regra_preco' => $item['regra_preco'] ?? 'livre'` e `'valor_modelo' => $item['valor_modelo'] ?? null` (vale para modelo e para Duplicar). `copiarParaProposta`: se algum item da cópia tem `_ajustado`, `Session::addMessageAfterRedirect(htmlescape(__('Algum valor ficou abaixo do mínimo do modelo e foi ajustado para o mínimo.', 'propostas')), false, WARNING)`.

- [ ] **Step 3: Validação comum.** Em `validarItem`, se `regra_preco` vier no input e não estiver em `Calculo::getRegras()`, erro `__('Regra de preço inválida.', 'propostas')`.

- [ ] **Step 4: Regras do `PropostaItem`.**
  - `use LinhaDoRascunho { canCreateItem as private podeCriarNoRascunho; canPurgeItem as private podeRemoverDoRascunho; }` e os overrides: `canCreateItem()` = `podeCriarNoRascunho() && !self::listaFechadaDaProposta(<id do input>)`; `canPurgeItem()` = `podeRemoverDoRascunho() && self::podeRemover($this->fields)`. (`copiarLinhas` chama `add()` direto e não passa por aqui.)
  - `prepareInputForUpdate`: depois de `validarItem` (que normaliza "230,50"), sempre `unset` de `regra_preco` e `valor_modelo`; se o item tem regra, `unset` de `name` e `tipo`; se `valor_unitario` veio e `!Calculo::precoPermitido($this->fields['regra_preco'], $this->fields['valor_modelo'], (float) $input['valor_unitario'])`, mensagem de erro e `return false`. Mensagens: travado → `'O valor deste item é travado pelo modelo.'`; mínimo → `sprintf('O valor deste item não pode ficar abaixo de R$ %s.', Html::formatNumber(piso))`.

- [ ] **Step 5: Front.** Em `front/propostaitem.form.php`, `unset($_POST['regra_preco'], $_POST['valor_modelo'])` antes de `add`/`update`.

- [ ] **Step 6: Suíte + lint.** Run: comando de testes; `php -l` em cada arquivo mudado. Expected: tudo passa, "No syntax errors".

- [ ] **Step 7: Commit** — `feat: copy and enforce template price rules on proposal items`

---

### Task 3: Linha editável na aba Itens (proposta e modelo)

**Files:**
- Modify: `templates/propostaitem.list.html.twig`
- Modify: `src/PropostaItem.php` (`showForProposta`)
- Modify: `src/ModeloItem.php` (`displayTabContentForItem`)

**Interfaces:**
- Consumes: `Calculo::getRegras()`, `PropostaItem::listaFechadaDaProposta`, `PropostaItem::podeRemover`.
- Produces (variáveis do Twig): por linha, além das atuais, `quantidade_raw`, `valor_raw`, `desconto_raw` (números sem formatar, ponto decimal), `regra`, `piso` (formatado ou null), `pode_remover`; no contexto, `regras` (só no modelo; ausente na proposta) e `lista_fechada` (bool).

- [ ] **Step 1: Dados.** `showForProposta` e `ModeloItem::displayTabContentForItem` passam os campos acima (`pode_remover` = `podeRemover($row)` na proposta, `true` no modelo; `lista_fechada` = `listaFechadaDaProposta` na proposta, `false` no modelo).

- [ ] **Step 2: Linha.** Cada `<tr>` ganha o botão lápis (`ti ti-pencil`, `title="Editar"`) ao lado da lixeira. Clicar troca a linha por um `<form>` de update (POST `update`, `id`, CSRF) com campos texto `inputmode="decimal"`: quantidade, valor e desconto; no modelo também o `<select name="regra_preco">`. Na proposta, item travado: campo valor `disabled` com cadeado; mínimo: `placeholder`/rótulo "mín. R$ {piso}". Salvar e Cancelar (Cancelar restaura a linha sem recarregar). JS pequeno no próprio template; funciona no celular.

- [ ] **Step 3: Indicadores e fechamento.** Na leitura, travado mostra `ti ti-lock` ao lado do valor; mínimo mostra "mín. R$ {piso}" em `text-muted small`. Formulário de inclusão escondido quando `lista_fechada`, com aviso `ti ti-lock`: "Esta proposta usa preços do modelo: não dá para incluir itens, e os itens com regra não podem ser removidos." Lixeira só quando `pode_remover`. No modelo, o formulário de inclusão ganha o select "Preço" (`regras`). Ajustar os `colspan` do vazio e do rodapé.

- [ ] **Step 4: Ver no staging** (Chrome, perfil consultor): proposta do modelo "Completo" com Matrícula travada e Estágio mínimo → lápis edita desconto de Matrícula, recusa valor de Estágio abaixo do piso com a mensagem, aceita "230,50"; sem formulário de inclusão; sem lixeira nos itens com regra. Proposta antiga continua igual.

- [ ] **Step 5: Commit** — `feat: edit proposal and template items inline`

---

### Task 4: Quadro "Valores" da criação respeita a regra

**Files:**
- Modify: `ajax/modelo.php`
- Modify: `templates/proposta.form.html.twig` (`campoNumero`, `linha`, ~142–200)

**Interfaces:**
- Produces: item JSON ganha `regra` (`Calculo::normalizarRegra($item['regra_preco'] ?? null)`); docblock do arquivo atualizado.

- [ ] **Step 1:** `ajax/modelo.php` devolve `regra`.
- [ ] **Step 2:** Em `linha(item)`, travado: campo valor `readOnly` com cadeado no prefixo; mínimo: `campo.min = String(item.valor)` e texto "mín. R$ …" sob o campo (mesmo `textos` do template, com a string nova traduzível).
- [ ] **Step 3: Ver no staging:** escolher o modelo, conferir o campo travado e o mínimo; forçar 200 no Estágio pelo DevTools e criar → proposta grava 210,73 e mostra o aviso da Task 2.
- [ ] **Step 4: Commit** — `feat: show price rules in the new proposal values box`

---

### Task 5: Documentação e versão

**Files:**
- Modify: `setup.php` (`PLUGIN_PROPOSTAS_VERSION` → `'1.13.0'`)
- Modify: `CHANGELOG.md` (seção `[1.13.0]` com Added: regra de preço por item, edição por linha; link de comparação `v1.12.1...v1.13.0`)
- Modify: `README.md` (itens do modelo: a regra de preço e a lista fechada)
- Modify: `src/ModeloItem.php` (aviso da aba: mencionar que o preço pode ser travado ou mínimo)

- [ ] **Step 1:** Editar os quatro arquivos.
- [ ] **Step 2:** Suíte completa. Expected: tudo passa.
- [ ] **Step 3: Commit** — `docs: document template price rules`
