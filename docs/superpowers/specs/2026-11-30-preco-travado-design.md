# Preço travado e preço mínimo nos itens do modelo — design

Data: 2026-11-30. Versão alvo: 1.13.0.

## Por quê

Hoje o consultor muda à vontade o preço que vem do modelo. A empresa quer que alguns preços não mudem (ex.: matrícula e mensalidades) e que outros só possam subir. O desconto continua livre: é a única margem de negociação do consultor.

## O que muda para quem usa

**No modelo**, cada item ganha o campo **Preço**:

- **Livre** (padrão, e o valor de todos os itens que já existem): como hoje.
- **Travado**: a proposta usa exatamente o preço do modelo.
- **Mínimo**: o preço do modelo é o piso; o consultor só pode cobrar igual ou mais.

**Na proposta:**

- O quadro "Valores" da criação respeita a regra: no item travado o campo de valor fica só de leitura; no mínimo, o campo mostra o piso e não aceita menos.
- A aba Itens ganha um **lápis em cada linha**. Ao clicar, a linha vira campos (quantidade, valor, desconto) com Salvar e Cancelar. O valor segue a regra do item: travado não muda, mínimo não desce do piso, livre muda à vontade. Quantidade e desconto mudam sempre.
- **Lista fechada:** se a proposta tiver ao menos um item travado ou mínimo, não se inclui item novo, e os itens com regra não podem ser removidos. Itens livres dessa proposta ainda podem ser removidos.
- Na linha, o item travado mostra um cadeado; o mínimo mostra "mín. R$ X".
- Tudo isso só enquanto a proposta é rascunho, como hoje. "Reabrir para edição" volta ao rascunho e a regra continua valendo.

**A aba Itens do modelo** usa a mesma tela, então ganha a mesma edição por linha, com o campo Preço editável (quem edita o modelo pode mudar tudo).

## Metas e não metas

- Metas: as duas regras por item; edição por linha na aba Itens (proposta e modelo); a regra conferida no servidor em todo caminho que cria ou muda item de proposta.
- Não metas: limite de desconto; exceção para administrador; mudar descrição, tipo ou regra de um item já na proposta; editar vários itens de uma vez; mudar a tela pública ou o PDF.
- Antimeta: uma regra que só a tela confere. Se um POST feito à mão passar por cima da trava, a função falhou.

## Abordagens consideradas

1. **Editar na linha** (escolhida): a linha vira campos e salva pelo `update` que `front/propostaitem.form.php` já trata. Menor código.
2. Tela própria por item (padrão GLPI): mais cliques e mais código, sem ganho para o consultor.
3. Tabela inteira editável com um Salvar: muda vários itens de uma vez, mas precisa de um salvamento em lote novo.

## Como fica por dentro

**Banco** (migração no `hook.php`, com `addField`, que também cobre instalação nova):

- `glpi_plugin_propostas_modeloitems.regra_preco` — `varchar(10) NOT NULL DEFAULT 'livre'` (`livre`, `travado`, `minimo`).
- `glpi_plugin_propostas_propostaitems.regra_preco` — igual.
- `glpi_plugin_propostas_propostaitems.valor_modelo` — `decimal(20,4) DEFAULT NULL`: o preço do modelo no momento da cópia; é o valor travado ou o piso. Fica fixo: se o modelo mudar depois, a proposta não muda (como hoje).

**Regra num lugar só:** uma função pura em `Calculo` diz se um valor é permitido para (regra, valor_modelo), e outra ajusta a cópia. Testadas em `tests/`.

**Caminhos que criam ou mudam item de proposta:**

- Criação pelo modelo (`Calculo::itensDaCopia`): copia `regra_preco` e grava `valor_modelo` = preço do modelo. Travado ignora o valor digitado; mínimo abaixo do piso vira o piso, com aviso na tela.
- Duplicar (`Proposta::copiarLinhas`): copia `regra_preco` e `valor_modelo` da proposta de origem.
- Editar (`PropostaItem::prepareInputForUpdate`): recusa valor fora da regra com mensagem; ignora mudança de `name`, `tipo`, `regra_preco` e `valor_modelo` em item com regra.
- Incluir (`PropostaItem::canCreateItem`): recusa quando a lista está fechada. `copiarLinhas` chama `add()` direto, sem essa checagem, então a cópia do modelo não se bloqueia sozinha.
- Remover (`PropostaItem::canPurgeItem`): recusa item com regra.
- `front/propostaitem.form.php`: tira `regra_preco` e `valor_modelo` do `$_POST` antes de incluir ou editar; só a cópia grava esses campos.

**Telas:**

- `templates/propostaitem.list.html.twig` (compartilhado): lápis por linha e linha editável com pouco JS; no modelo, também o campo Preço no formulário de inclusão e na edição; na proposta, formulário de inclusão escondido quando a lista está fechada e lixeira escondida nos itens com regra.
- `ajax/modelo.php` devolve `regra` de cada item; o JS do quadro "Valores" em `templates/proposta.form.html.twig` deixa o campo só de leitura (travado) ou com `min` e o piso visível (mínimo).

**Versão:** 1.13.0, com CHANGELOG e README.

## O que fica com quem constrói

- Texto exato das mensagens e rótulos.
- Detalhes do JS da linha editável, desde que funcione no celular como o quadro "Valores".
- Se a coluna Preço aparece na lista de itens do modelo ou só no formulário.
