# Changelog

Todas as mudanças relevantes deste plugin ficam registradas aqui.
O formato segue o [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o versionamento segue o [SemVer](https://semver.org/lang/pt-BR/).

## [Unreleased]

## [2.1.3] - 2026-12-28

### Fixed

- Desinstalar o plugin também tira os gestores que ele pôs como observadores dos chamados solucionados, que podem ser reabertos. Antes, eles ficavam no chamado sem registro de que foi o plugin que os pôs.
- O botão "Sincronizar observadores" e a documentação dizem "chamados não fechados", porque os solucionados também são acertados.
- "Reabrir para edição", "Cancelar proposta" e "Registrar recusa" gravam o comentário digitado na tela antes da ação.
- README e configuração: com "só solucionar", o fechamento automático da entidade precisa estar ligado (o padrão do GLPI é "Nunca"), senão os chamados solucionados se acumulam.

## [2.1.2] - 2026-12-14

### Fixed

- Chamado solucionado, que ainda pode ser reaberto, passa a acompanhar as mudanças como um chamado aberto: a troca do gestor da equipe acerta os observadores postos pelo plugin, e a troca do consultor da proposta troca o requerente e o técnico. Antes, quem saiu da equipe ou deixou de ser o consultor continuava no chamado quando ele era reaberto. Só o chamado fechado fica como está.

## [2.1.1] - 2026-12-10

### Fixed

- Fechamento do chamado vinculado: se o chamado está sem localização, recebe a do cadastro do consultor da proposta, para que regras de localização obrigatória deixem fechar. Uma localização já preenchida não muda.

## [2.1.0] - 2026-12-10

### Added

- Configuração, seção Prazos e limites: aviso com os modelos ativos cuja validade é menor que os dias do lembrete "vencendo". As propostas desses modelos não recebem esse lembrete.

### Changed

- Modelo: a categoria do chamado só é aceita se servir para o tipo de chamado da configuração (requisição ou incidente), e o grupo técnico só se puder receber chamados atribuídos. A lista de categorias da tela do modelo mostra só as do tipo configurado. Antes, uma categoria errada só era descartada ao abrir o chamado.
- Página do cliente: o logotipo é embutido uma vez só (fica no topo e sai do rodapé), e a página de aviso embute só os elementos decorativos que usa. As respostas ficam menores. Sem aviso de contato nem texto de rodapé, o rodapé não aparece.
- Configuração: o prazo de guarda de IP e navegador usa a mesma validação dos outros números. A mensagem de valor inválido passa a ser "Prazo de guarda de IP e navegador (dias): informe um número de 1 a 3650."
- Instalação nova: os motivos de recusa iniciais têm nomes genéricos (Fechou com outro fornecedor; Vai fazer por conta própria; Não precisa agora). Quem já tem o plugin instalado mantém os seus.
- Sincronização de observadores: os gestores de cada consultor são consultados uma vez por requisição.
- Validade do link: o cálculo do vencimento e a conferência de link vencido passam para `Regras::expiracao` e `Regras::expirado`, com testes na virada do dia. O comportamento não muda.
- CI: a conferência de versão exige a seção da versão do `setup.php` no CHANGELOG (antes, `[Unreleased]` bastava); o lint dos templates recusa filtro, função ou teste Twig que não existe; a conferência do `|raw` cobre `templates/publico/`; o job de testes falha sem gd ou exif.

### Removed

- Relatório de propostas: exportação em LibreOffice (ODS), que saía sem formato de número (taxa como 0,3333… e valores sem casas fixas). O XLSX abre no LibreOffice.
- Funções `plugin_propostas_check_prerequisites` e `plugin_propostas_check_config`, que sempre devolviam verdadeiro.

### Fixed

- Proposta com aceite não pode mais ser excluída pela ação em massa "Excluir". A tabela não tem lixeira, e o GLPI trata excluir como remover; as duas permissões passam a ter as mesmas condições.
- Duplicar sem uma proposta salva (pedido sem `id`) é recusado. Antes, criava uma proposta sem modelo e sem empresa.
- A busca e a API REST só listam itens e blocos dos modelos das entidades ativas. Antes, listavam os de todas as entidades.
- Quantidade, desconto, subtotal e totais saem sempre com 2 casas decimais, qualquer que seja a configuração de casas decimais do GLPI.
- Preço por unidade com desconto, na página do cliente e na prévia do formulário: quando precisa de 5 ou 6 casas para fechar com o subtotal, sai com essas casas (400 × R$ 19,99 com 12,5%: R$ 17,49125, e não R$ 17,4913).
- Trocar o usuário de um vínculo de equipe sincroniza de novo os observadores dos chamados. Antes, o gestor antigo continuava observando.
- Configuração: "Sincronizar observadores" tem formulário próprio e não descarta mais, sem aviso, o que foi digitado nos outros campos; com alterações não salvas, o navegador pede confirmação antes de sair da página.
- Identidade visual: imagem acima do limite de envio do PHP recebe a mensagem "a imagem pode ter no máximo 2 MB", e não "não foi possível receber o arquivo". Falha de gravação não deixa arquivo `.novo` na pasta do plugin.
- Motivo da recusa e ordem de item ou bloco: uma lista no lugar do número (`campo[]=x`) é tratada como vazio, e não como 1.
- A ação em massa "Modificar" segue o nível de leitura e o direito de alterar: quem só vê as próprias propostas não altera, nem assume como consultor, a proposta de outro. Antes, o direito de criar bastava.
- A lista suspensa de propostas (operador "é" do critério Nome, na busca) mostra só as propostas que o usuário pode ver. Antes, mostrava o nome de todas as propostas da entidade.
- O `id` enviado na criação de uma proposta é ignorado: o número vem sempre do banco, e o CNPJ e a razão social continuam obrigatórios.
- Formulário aberto antes de outra gravação (o mesmo rascunho em duas abas, com o link gerado na outra) não desvincula mais o chamado aberto ao gerar o link. O chamado em branco da tela antiga é ignorado, com aviso.
- O botão "Duplicar" funciona em propostas que o usuário só pode ler (por exemplo, recursivas de uma entidade acima). Antes, ficava fora do formulário e não enviava nada.
- Página do cliente: depois de enviar uma dúvida, a página abre no aviso de envio, e não no quadro de decisão no fim da página.
- Página do cliente: dúvida enviada para uma proposta aceita nesse meio-tempo volta com o erro no alto da página (HTTP 409). Antes, a página recarregava sem aviso e a dúvida se perdia.
- Acessos: a página confirma a visualização em qualquer status em que é exibida. "Último acesso" e o número de acessos deixam de parar na primeira visita.
- Página do cliente: em navegadores sem `color-mix()` (Chrome e Edge até 110, Safari até 16.1, Firefox até 112), o topo e o rodapé ficavam sem fundo, com o texto branco invisível. Os tons derivados têm agora um valor simples, e as misturas ficam dentro de `@supports`.
- README, exemplo de Nginx: todo endereço em `/plugins/propostas/p/` chega ao plugin, e o link cortado mostra a página "Proposta não encontrada" em vez do 404 do Nginx; o log de acesso grava `***` no lugar do token; um parágrafo avisa onde mais o token pode aparecer em log.
- README, exemplo de Nginx: o `location` público repassa ao PHP o caminho já resolvido (`REQUEST_URI $uri$is_args$args`). Antes, um caminho com `..` que o Nginx resolvia para `/plugins/propostas/p/` chegava ao GLPI como o original e abria outras páginas dele pelo servidor público.
- README: a ação automática `limpar` fica no tipo *Acesso ao link*, e não *Proposta*.
- README, exemplo de Nginx: o `location` público manda `SCRIPT_NAME /index.php`. Antes, `/plugins/propostas/p/index.php` abria a tela de login do GLPI pelo servidor público, porque o GLPI tomava `/plugins/propostas/p` como a pasta de instalação.
- Rascunho reaberto (versão 2 ou maior) não pode mais ser excluído: é preciso cancelar antes, o que encerra o chamado aberto no envio. Antes, a exclusão deixava o chamado aberto, sem proposta.
- A proteção contra tela antiga vale também no rascunho: o chamado em branco de uma aba aberta antes do envio e do reabrir não desvincula mais o chamado.
- Responsável desativado, na lixeira ou com a validade vencida deixa de contar como gestor (observador, destinatário dos e-mails de gestor e aviso de equipe sem Responsável). Alterar, pôr na lixeira ou restaurar o usuário sincroniza os observadores.
- A configuração recusa categoria de chamado que não serve para o tipo escolhido e grupo que não recebe atribuição, e avisa dos modelos ativos cuja categoria deixou de servir para o tipo. Antes, os chamados passavam a sair sem categoria, só com uma linha no log.
- Página do cliente: se o link deixou de valer com a página aberta (reaberta, cancelada, recusada, vencida), enviar recarrega a página e mostra o aviso do plugin. Antes, o envio ia com o token vencido e o GLPI mostrava o erro de ação não permitida.
- Entidade ou usuário excluído de vez: `plugin_propostas_getDatabaseRelations()` declara as ligações de modelos e blocos, e um gancho passa as propostas para o substituto escolhido (ou zera o campo). Antes, as propostas de uma entidade excluída sumiam de todas as listas.
- `docs/equipes-e-visibilidade.md`: quem pode ser escolhido como consultor e qual chamado pode ser vinculado, como o código faz.
- "Validade padrão" da configuração: o rótulo, a ajuda e o README diziam que ela valia para proposta nova, mas a proposta sempre usa a validade do modelo. Agora dizem "modelo novo".
- Criação de proposta, item, bloco, modelo e demais registros do plugin: as chaves `_raw<campo>` do pedido são descartadas antes da validação (gancho de entrada em criar, alterar e excluir). O GLPI grava `_raw<campo>` no lugar do campo validado, e um pedido montado à mão (ou pela API) gravava um item na proposta de outra pessoa, ou uma proposta já aceita ou noutra entidade.
- O chamado vinculado de uma proposta já enviada não pode ser trocado nem apagado enquanto estiver aberto. Antes, o chamado aberto no envio ficava aberto para sempre, porque o plugin só encerra o chamado vinculado.
- Rascunho nunca enviado, ao ser cancelado, solta o chamado vinculado (o acompanhamento de cancelamento fica nele). Antes, o chamado não podia ser vinculado a outra proposta.
- Relatório de propostas: consultor que só tem rascunhos no período não aparece com uma linha zerada.
- Página do cliente: a faixa "dúvida enviada" não aparece na proposta aceita (o endereço guardado com `?ok=duvida`).
- README: o link de proposta aceita continua abrindo depois da validade.
- CI: os testes que renderizam a página do cliente rodam no job com o código do GLPI; antes eram pulados.
- Criar, alterar ou excluir registros do plugin: pedido com número de registro fora do formato (`tickets_id=500.9`, `plugin_propostas_propostas_id=12.9`, `125e-1`) é recusado. O plugin conferia a parte inteira, o GLPI lia o pai sem o ponto e o banco gravava o número arredondado: o chamado, o consultor, a entidade ou a proposta gravados não eram os conferidos.
- Itens e blocos ignoram o `id` enviado na criação (como a proposta já fazia). Um `id` no máximo da coluna esgotava a numeração da tabela, e toda inclusão seguinte falhava.
- `_no_history` enviado no pedido é descartado: mudanças em itens e blocos não somem mais do histórico.
- Consultor trocado: no chamado aberto, o consultor novo entra no lugar do antigo como requerente e técnico, nos papéis em que a configuração põe o consultor. Antes, o antigo continuava no chamado.
- Usuário excluído de vez com substituto: os chamados abertos das propostas dele recebem o gestor do substituto como observador.
- Configuração: aviso de Responsável de equipe sem "Ler da equipe" nem "Ler todas", que recebe os e-mails de gestor e observa os chamados sem ver as propostas.
- Quadro "Valores" da proposta nova: o valor digitado com mais de 4 casas é arredondado para 4, como o banco grava. Antes, o total da tela não batia com o gravado.
- Excluir de vez confere de novo com a proposta travada, e a limpeza dos itens e a exclusão ficam na mesma transação. Antes, quem excluía enquanto outra pessoa gerava o link apagava a proposta já enviada e deixava o chamado aberto sem proposta.
- Itens: quantidade e desconto com 2 casas e valor com 4 antes de validar e gravar. O histórico mostrava o número digitado ("2.675"), não o gravado (2,68), e salvar de novo criava uma linha sem mudança.
- Relatório de propostas: a taxa de conversão tem 1 casa na tela, como nas exportações (antes, 13% na tela e 12,5% no CSV).
- Página do cliente: "Válida até" vem do vencimento gravado no link. Gerado por alguém com outro fuso no GLPI, a data mostrada era um dia antes do vencimento real.
- Limites de item: até R$ 1 bilhão por unidade e 1 milhão de unidades (antes, R$ 1 quatrilhão e 1 trilhão, além da precisão dos cálculos).
- Ação em massa sobre a proposta de outro consultor: a mensagem de erro mostra só o número da proposta. Antes mostrava o título, que costuma trazer a razão social do cliente, para quem só lê as próprias.

## [2.0.0] - 2026-12-07

Versão maior: os aceites gravados antes desta versão deixam de ser conferidos na aba Respostas (veja Removed).

### Added

- **Prazos e limites na configuração:** dias do lembrete "cliente não viu" e do "vencendo" (padrão 2 e 2), validade padrão de proposta e modelo novos (15) e dúvidas por proposta a cada 24 horas (5).
- **Textos na configuração:** título, descrição, acompanhamentos e solução do chamado; quadro de decisão, botões, declaração do aceite, agradecimento opcional depois do aceite, confirmação da dúvida e aviso de contato da página do cliente; mensagens das páginas de aviso do link; vocabulário dos valores. Marcadores como `{numero}`, `{versao}`, `{empresa}`, `{cnpj}` e `{codigo}`; o texto do aceite no chamado não pode perder o `{codigo}`. Em branco, vale o texto de antes.
- **Chamado:** tipo (requisição ou incidente), urgência, requerente e técnico (o consultor ou ninguém), encerramento (fechar ou só solucionar) e tipo de solução na configuração.
- **Modelo:** campos categoria e grupo técnico do chamado (em branco, valem os da configuração).
- **Aceite:** a declaração que o cliente marcou fica gravada com o aceite e aparece na aba Respostas (coluna nova `declaracao` nas respostas).
- **Aceite:** se a declaração mudou na configuração depois que o cliente abriu a página, o aceite é recusado com o pedido para ler de novo; assim o texto gravado é o que ele leu.
- README: seção "O que se ajusta no próprio GLPI" (ações automáticas, notificações, regras de negócio, perfis, colunas, fechamento automático).
- **Relatório:** coluna "Expiradas ou canceladas", também nas exportações; as colunas de conversão passam a somar o total de enviadas.
- README: limite de pedidos por IP (`limit_req`) no exemplo de Nginx do link público.

### Changed

- O aviso de privacidade da configuração vem preenchido com o texto padrão em vigor.
- Acompanhamentos e solução do chamado passam a usar o mesmo texto por evento, sem negrito; o cancelamento não diz mais se o link deixou de funcionar.
- Desinstalar apaga toda a configuração do plugin (inclusive os textos e números novos).
- **Aviso prévio** (campo antigo, fora da tela e da página do cliente desde a 1.4.0): também não muda mais por um POST direto no modelo; fica o padrão de 60 dias. A coluna continua no banco e no código de verificação dos aceites.
- Reenvio de proposta reaberta: chamado **solucionado** (não só o fechado) também leva à abertura de um chamado novo.
- Categoria que não serve para o tipo do chamado (requisição ou incidente) não é usada: o chamado abre sem categoria e o motivo vai para o log do plugin.
- As mensagens de falha falam em "encerrar" o chamado (fechar ou só solucionar).
- **Código de verificação, formato 5:** inclui a declaração marcada pelo cliente.
- A recusa pode ser registrada também com a proposta expirada (antes dependia de a expiração diária já ter rodado).
- Configuração: com um campo inválido, a tela volta com o que foi digitado (as imagens têm de ser escolhidas de novo). O navegador avisa quando as imagens de um envio passam do limite do servidor (`post_max_size`), que antes descartava o envio sem mensagem.
- Logotipo que a extensão GD não consegue abrir é recusado, como já acontecia com os elementos decorativos (antes era gravado sem corte nem redução).
- Equipes: renomear um grupo ou mudar o comentário não refaz mais os observadores dos chamados; várias mudanças de grupo na mesma operação (ação em massa, sincronização com o AD) refazem uma vez só, no fim.
- Quadro "Valores desta proposta" e cópia do modelo: desconto acima de 100% é inválido e fica o do modelo, como na edição do item (antes virava 100%).

### Fixed

- Os acompanhamentos do plugin não reabrem mais um chamado solucionado.
- O título do chamado é cortado em 255 caracteres; com um título maior o chamado não abria.
- Não é mais possível vincular à proposta um chamado solucionado, fechado ou na lixeira, onde a dúvida e o aceite não seriam registrados (o solucionado era trocado em silêncio por um chamado novo ao gerar o link).
- Lembretes: a decisão é refeita com a proposta relida sob a trava (cliente que acabou de ver, ou proposta reenviada no meio da rodada, não recebem lembrete errado).
- Página pública: aceite ou dúvida enviados no mesmo instante em que a proposta é reaberta ou cancelada mostram a página de aviso, não o rascunho em edição.
- Ordem de itens, blocos e modelos e a posição do bloco: valor inválido (texto ou número enorme) vira número aceito pelo banco, em vez de erro 500.
- Ação em massa "Validade (dias)" dos modelos oferece de 1 a 365 dias (antes, de 0 a 100).
- Excluir proposta aceita: a mensagem pedia para usar "Cancelar", que não vale para proposta aceita. Agora diz que ela não pode ser excluída por ser a prova do aceite (o README também).
- Motivo de recusa novo vinha com "Ativo: Não" no formulário; quem não mudasse o campo não via o motivo na recusa. Agora vem ativo.
- Enter num campo de uma proposta enviada ou aceita acionava "Duplicar" (sem confirmação) ou "Reabrir" (que invalida o link do cliente). Agora Enter sempre salva.
- O campo Nome ficava editável numa proposta fora do rascunho, mas a mudança era descartada ao salvar. Agora ele trava junto com os outros.
- Edição de item com preço mínimo ou travado, na aba Itens da proposta: um preço com mais de 4 casas (ex.: 99,99995 com piso de 100) passava na conferência e era gravado abaixo do piso (99,9999). Agora a conferência usa as 4 casas que o banco grava.
- Elemento decorativo em JPEG é recusado com a explicação (JPEG não tem fundo transparente); antes era aceito e aparecia como um retângulo.
- Logotipo em JPEG tirado de lado (foto de celular) aparecia deitado: a orientação gravada na foto (EXIF) agora é aplicada, quando o PHP tem a extensão `exif`.
- Configuração: com equipes ligadas e o grupo pai sem grupos filhos, aparece o aviso de que só quem tem "Ler todas" consegue criar propostas.
- Item com o campo Desconto apagado era recusado ("O desconto deve ficar entre 0 e 100%") e, na inclusão, o que foi digitado se perdia. Agora desconto em branco vale 0.
- Página pública: o cliente que aceitava numa aba e confirmava de novo noutra via "Proposta aceita" junto com um erro vermelho. Agora vê só a proposta aceita.
- Textos da recusa e do chamado (formulário, configuração, README e texto padrão do acompanhamento da recusa): o chamado é "encerrado" (fechado ou só solucionado, conforme a configuração), a recusa vale também para a proposta expirada e um chamado já fechado não recebe o motivo; no reenvio, o chamado solucionado também leva a um chamado novo.

- Página pública: cargo, nome de quem pergunta ou detalhe da recusa digitados exatamente "null" ou "NULL" eram gravados vazios pelo GLPI, e o aceite com esse cargo aparecia "Não confere". Agora o texto é recusado como os outros valores inválidos.
- Relatório: um aceite feito no último segundo antes da virada do mês podia ficar fora do período; a data de registro passa a ser o momento do aceite.
- Exibição por unidade: o preço "por R$ X" não fechava com o total da linha (R$ 10,00 com 33,33% em 3 unidades mostrava R$ 6,67 e total R$ 20,00). Quando o preço nas casas originais não fecha, ele aparece com até 4 casas (R$ 6,667); o total não muda.
- Instalação nova que parasse no meio não podia ser refeita (pedia para atualizar para a 1.18.0): a tabela dos motivos de recusa passa a ser criada antes da das propostas.
- Duplicar com o CNPJ ou a razão social apagados na tela criava a cópia sem eles. Agora a cópia é recusada com o pedido para preencher.
- Página pública com o GLPI numa subpasta (ex.: `https://host/glpi/`): aceite e dúvida enviavam para um endereço sem a subpasta (erro 404).
### Removed

- **Formatos antigos do código de verificação (1 a 4) e o selo dos formatos 1 e 2:** a aba Respostas confere só o formato atual (5). Aceites gravados antes da 2.0.0 aparecem com um aviso amarelo ("formato antigo, não é possível conferir"), não como adulterados. A coluna `selo` das respostas é apagada na atualização.
- **Atualização só a partir da 1.18.0:** as conversões de versões anteriores saíram do instalador. Uma instalação mais antiga recusa a atualização com aviso: atualize primeiro para a 1.18.0. Na instalação nova, os perfis que administram a configuração continuam recebendo "Ler todas" e "Ver dados pessoais do cliente".
- Planos de desenvolvimento já executados (`docs/superpowers`).
- Parâmetro sem uso em `Calculo::errosDoItem()`.
- Métodos e constantes repetidos: `PropostaItem::getItensDaProposta()` e `ModeloItem::getItensDoModelo()` (use `itensDe()`), `PropostaItem::TIPO_*` (use `Calculo::TIPO_*`) e `Acesso::mesmaOrigem()` (use `Origem::deIp()`).

### Security

- Exportação do relatório (CSV, XLSX e ODS): todo texto, inclusive a coluna "Motivos da recusa", sai como texto e nunca como fórmula.
- **Criar proposta:** o consultor passa pelas mesmas conferências da edição (usuário ativo e com acesso à entidade, regra das equipes). Antes, na criação, um pedido montado à mão punha qualquer usuário como consultor.

## [1.18.0] - 2026-12-04

### Changed

- **Motivos da recusa editáveis:** a lista sai do código e vai para **Configurar > Listas suspensas > Motivos da recusa**. Quem gerencia modelos e blocos inclui, renomeia e desativa motivos; o formulário de recusa oferece só os ativos, e o relatório mostra o nome atual. Motivo já usado em proposta não pode ser excluído (desative-o).
- **Motivos novos, mais detalhados:** preço acima do esperado, fechou com outro fornecedor, vai fazer por conta própria, não precisa agora, sem vaga ou orçamento no momento, condições do contrato e Outro.
- **Exige detalhe:** cada motivo pode exigir o detalhe da recusa; o "Outro" já vem assim.
- A pesquisa "Motivo da recusa" passa a ser uma lista suspensa com os motivos cadastrados.
- Banco: tabela nova `glpi_plugin_propostas_motivorecusas`. A coluna `recusa_motivo` das propostas vira `plugin_propostas_motivorecusas_id`; as recusas da 1.17.0 passam ao motivo equivalente (Preço → Preço / taxa acima do esperado; Fechou com outro fornecedor → o motivo equivalente; Desistiu e Outro → Outro).

## [1.17.0] - 2026-12-04

### Added

- **Ver dados pessoais do cliente:** direito novo em Administração > Perfis > Propostas. Com ele, o usuário vê o CPF completo de quem aceitou e o IP e o navegador de quem abriu o link ou respondeu. A atualização dá o direito aos perfis que gerenciam modelos e blocos; na instalação nova, aos perfis que recebem acesso total.
- **Registrar recusa:** quando o cliente diz "não" por fora (telefone, e-mail), o consultor registra a recusa na proposta Enviada, Visualizada ou Com dúvida, com o motivo (Preço, Fechou com outro fornecedor, Desistiu ou não tem mais interesse, Outro) e um detalhe opcional de até 255 caracteres. A mesma permissão do Cancelar. A proposta passa ao novo status **Recusada**: o link deixa de aceitar respostas e mostra ao cliente "Esta proposta foi encerrada" (HTTP 410), o chamado recebe um acompanhamento privado com o motivo e é fechado (com aviso se o GLPI recusar), e lembretes e expiração automática param. Motivo, detalhe, quem e quando ficam na proposta e no histórico; o motivo e o detalhe também entram na busca. A recusada pode ser reaberta como nova versão (a recusa é limpa; o histórico guarda a anterior) e pode ser excluída, como a expirada. A atualização cria as colunas `recusa_motivo`, `recusa_detalhe`, `users_id_recusa` e `recusa_em` nas propostas.
- **Relatório:** coluna **Recusadas** na conversão, separada das canceladas, com a contagem por motivo (na tela, embaixo do número; nas exportações, na coluna "Motivos da recusa"). A recusada conta como enviada (baixa a taxa, como a expirada) e não conta em negociação.

### Changed

- **CPF completo:** deixa de depender de "Gerenciar modelos e blocos de texto" e passa a depender de "Ver dados pessoais do cliente".
- **Relatório:** a coluna "Em aberto" passa a se chamar **Em negociação** (na tela e nas exportações).

### Security

- **IP e navegador do cliente:** sem "Ver dados pessoais do cliente", a aba Acessos não mostra as colunas IP e Navegador e a aba Respostas não mostra o IP e o navegador na coluna Origem. O código de verificação e o "Confere" continuam iguais.

## [1.16.0] - 2026-12-04

### Added

- **Ordem dos textos do modelo:** a aba "Blocos de texto" do modelo deixa mudar a ordem de cada texto na própria lista; antes só dava para remover e incluir de novo.

### Changed

- **Níveis de leitura:** "Ler da equipe" e "Ler todas" não dizem mais "ler e agir"; alterar, criar e apagar continuam dependendo dos outros direitos.
- **Ação em massa Consultor:** o menu lista só os consultores que o usuário pode escolher (o mesmo do formulário), em vez de todos os usuários.
- **Consultor recusado:** quem tem "Ler todas" recebe a mensagem certa (o consultor precisa estar numa equipe).

### Fixed

- **Validade na tela:** os campos de validade da proposta e do modelo têm o máximo de 365 dias, o mesmo do servidor.
- **Textos do modelo:** o menu de inclusão não lista mais textos de entidades filhas, que o servidor recusava; texto inativo é recusado também num POST direto.
- **Validade vinda do modelo:** a criação confere a validade depois de aplicar a do modelo (um modelo antigo com mais de 365 dias criava a proposta assim).
- **Descrição do item:** a descrição não pode ficar vazia também ao editar um item.
- **Nome do modelo:** o modelo exige nome, que entra no nome automático da proposta.
- **Chamado que não fecha:** quando o GLPI recusa fechar o chamado da proposta (aceite, expiração ou cancelamento), o chamado recebe um acompanhamento privado pedindo para fechar à mão, e o cancelamento mostra um aviso; antes ficava só no log do plugin.

### Security

- **Pedidos de apoio da página do cliente:** o token anti-falsificação e a confirmação de "visto" têm limite por IP (300 por hora, separado do limite de envios); o token não é mais entregue para link vencido.

## [1.15.0] - 2026-12-04

### Added

- **Quantidade na criação:** o quadro "Valores" da nova proposta tem a coluna Qtd. para cada item, inclusive os de preço travado (por exemplo, várias matrículas). O servidor aceita só quantidade maior que zero; vazio ou inválido mantém a do modelo. Com quantidade diferente de 1, o quadro mostra o total da linha.
- **Quem estava logado ao responder:** quando alguém logado no GLPI aceita ou manda dúvida pela página pública, a resposta é gravada normalmente e a aba Respostas mostra o usuário logado. A atualização cria a coluna `users_id_logado` nas respostas.

### Changed

- **Consultor de proposta aceita:** depois do aceite, o consultor não pode mais ser trocado (na tela, no formulário e nas ações em massa), para a venda não mudar de dono no relatório. Antes do aceite, a troca continua liberada.

### Fixed

- **Enter no rascunho:** apertar Enter num campo da proposta em rascunho agora salva, em vez de gerar o link (que trava a proposta e a envia ao cliente sem confirmação).
- **Quantidade muito grande:** quantidade de 1 trilhão ou mais é recusada na aba Itens (antes dava erro na tela) e, na criação pelo modelo, mantém a do modelo (antes a proposta era criada sem o item).
- **Campos enviados como lista:** tipo ou regra de preço mandados como lista num POST dão a mensagem de campo inválido, em vez de erro na tela; valor, desconto ou quantidade da criação em lista são ignorados, sem aviso do PHP.
- **Aviso prévio:** vem do modelo e não muda mais por um POST direto no rascunho (o formulário nunca teve o campo).
- **Ponto fora do lugar:** valor digitado como `1.5,00` é recusado; antes era gravado como 15,00. Pontos de milhar em grupos de 3 (`1.234,56`) continuam valendo.
- **Botão Copiar:** só mostra "Copiado" quando o navegador copiou o link; sem acesso à área de transferência, deixa o link selecionado e pede Ctrl+C.
- **Criação recusada:** quando a nova proposta não é criada (ex.: CNPJ inválido), a tela volta com o modelo escolhido e as quantidades, valores e descontos digitados; antes o modelo sumia e o quadro Valores ficava vazio.
- **Meio centavo:** o desconto que cai exatamente na metade de um centavo arredonda para cima (1 × 8,45 com 90% dá 0,85, não 0,84), no subtotal, nos totais e no valor final. A prévia da criação usa o mesmo arredondamento do servidor. Os aceites novos usam o código de verificação no formato 4; os dos formatos 1 a 3 continuam conferindo com o arredondamento antigo.
- **Cancelar e reabrir sem link:** rascunho cancelado sem ter sido enviado (nem na versão atual) reabre na mesma versão, mesmo com chamado vinculado à mão. O acompanhamento do cancelamento só diz que o link deixou de funcionar quando havia link valendo, e chamado fechado não recebe mais acompanhamentos.
- **Tela desatualizada:** Gerar link, Reabrir e Cancelar numa proposta que outra pessoa já mudou de status mostram uma mensagem com o status atual, em vez de não fazer nada em silêncio.
- **Troca do logotipo:** o logotipo (e o elemento decorativo) novo é gravado ao lado e só então substitui o anterior; se a gravação falhar, o anterior continua. A mensagem de imagem grande demais fala no limite real, 4 milhões de pixels.

### Security

- **Data do aceite:** a aba Respostas, a página do cliente e o relatório mostram o momento do aceite que o código de verificação protege; antes mostravam a data de criação da linha, que quem altera o banco podia mudar sem a aba deixar de mostrar "Confere".
- **Título no e-mail:** o título da proposta vai para as notificações sem `<` e `>`, como o nome e a mensagem do cliente.
- **Texto padrão do modelo:** o vínculo entre um modelo e um texto padrão não aceita mais trocar o texto nem o modelo por um POST direto (a troca pulava as checagens de entidade e de duplicado da inclusão); só a ordem muda. Para trocar, remova e inclua.
- **Acessos por IPv6:** aberturas do link vindas da mesma rede /64 do IPv6 contam como a mesma origem a cada 10 minutos, como já acontecia com o mesmo IPv4; antes, um aparelho que troca o fim do endereço criava uma linha por abertura.
- **Busca de CNPJ:** até 10 consultas ao serviço externo por minuto em cada sessão; o mesmo CNPJ buscado de novo em até 10 minutos usa a resposta guardada, sem nova consulta.
- **Nome e cargo em branco:** o aceite recusa nome e cargo feitos só de caracteres que parecem espaço (preenchimentos Hangul, braile em branco), que antes passavam pela conferência.
- **Scripts da página do cliente:** a Content-Security-Policy só deixa rodar os scripts do próprio plugin (com um código novo a cada resposta), não mais qualquer script embutido na página. O botão Imprimir deixou de usar `onclick`.

## [1.14.0] - 2026-12-03

### Added

- **Chamado vinculado depois do envio:** com a proposta em aberto (Enviada, Visualizada ou Com dúvida), o campo Chamado vinculado fica editável, com as mesmas conferências do rascunho. Se o acompanhamento no chamado falhar, o plugin registra no log.
- **Trocar o consultor de uma proposta enviada:** o campo Consultor fica editável também depois do envio, para quem pode editar a proposta (o novo consultor passa pelas mesmas regras do rascunho). O consultor não entra no código de verificação: o link e o aceite não mudam.
- **Código de verificação no formato 3:** os aceites novos incluem quem aceitou (nome, CPF e o momento do aceite) e são assinados com a chave secreta do GLPI; quem só tem acesso ao banco não consegue trocar esses dados nem recalcular o código. O formato 3 cobre também nome fantasia, solicitante, modo de exibição dos valores e a posição de cada bloco. Os aceites dos formatos 1 e 2 que já existiam são selados uma única vez na atualização, com a chave do GLPI, e só conferem se o selo bater (isso impede rebaixar um aceite novo para o formato antigo). Trocar a chave do GLPI faz os aceites de todos os formatos aparecerem como "não confere". A atualização cria as colunas `momento_aceite` e `selo` nas respostas.
- **Verificação automática:** a CI analisa o plugin com o código do GLPI 11 (PHPStan) e confere a sintaxe dos templates Twig. Novos testes cobrem o que cada status permite, as regras do aceite e da dúvida, o formato 3 e o selo, a máscara do CPF, a validação dos itens e os lembretes.

### Changed

- **Instalação nova:** a busca de CNPJ no serviço externo vem desligada; para usar, ligue na configuração.

### Security

- **Página do cliente:** envia Content-Security-Policy e `X-Content-Type-Options: nosniff`; nome e cargo precisam ter letras e perdem os caracteres invisíveis; o IP é guardado com HMAC da chave do GLPI; a mensagem de erro não some quando a proposta deixa de aceitar respostas no meio do envio; o acompanhamento do chamado não leva mais o nome nem o CPF de quem aceitou.
- **Excluir proposta com o cliente:** com o link valendo (Enviada, Visualizada ou Com dúvida), a exclusão é recusada e pede para cancelar antes; antes, um aceite feito no mesmo instante podia ser apagado junto.

### Fixed

- **Reabrir rascunho nunca enviado:** volta a rascunho na mesma versão, sem a mensagem sobre o link e sem contar como enviada no relatório. A confirmação do botão só fala em nova versão quando a proposta já teve link.
- **Quadro "Valores" na criação:** faz a mesma conta do servidor (campo vazio usa o preço do modelo, item travado e mínimo respeitados, desconto em 2 casas). Números como "1e3" e valores acima do limite são recusados na tela e no servidor.
- **Momento do aceite:** a coluna `momento_aceite` passa a ser sem sinal e continua valendo depois de 2038.

- **Duplicar:** a cópia leva o que está na tela, e a proposta original não é mais alterada.
- **Aviso de "proposta vista":** a página busca um token novo antes de avisar, como os formulários; antes, quem abria o link numa aba de fundo e lia depois de 24 minutos não era registrado.
- **Bloco de texto sem título:** o título passa a ser exigido ao incluir e ao editar; e a criação da proposta avisa quando alguma linha do modelo não foi copiada.
- **Aceite e dúvida:** se a proposta for excluída no mesmo instante, nada é gravado; se o status não for gravado, o aceite ou a dúvida são desfeitos.
- **Relatório em PDF:** a exportação dava erro 500 no GLPI 11.
- **Ações em massa:** a validade vai de 1 a 365 dias (antes, 0 a 100); a emissão, que não muda por ali, saiu da lista.
- **Desinstalação:** tira dos chamados abertos os gestores que o plugin tinha posto como observadores, pelo GLPI (fica no histórico do chamado) e sem mandar e-mail; chamados fechados não mudam. A sincronização das equipes também deixou de mandar e-mail ao remover um observador. A pasta de arquivos do plugin só é removida se estiver vazia (o log fica como registro).
- **Ajuda da configuração:** explica que cancelar fecha o chamado só quando a proposta já tinha sido enviada.
- **Correções menores:** números só no formato decimal; URL pública sem aspas nem `<>`; permissão conferida antes do aceite na exclusão; consultor e chamado conferidos de novo ao mudar a entidade do rascunho; regra de preço não pode ser enviada pela API ao incluir item; tentativas de envio antigas apagadas na ação automática `limpar`; aviso falso de "proposta travada" com CNPJ pontuado; nome do item e do bloco no histórico do modelo, e nas alterações de item o campo com o antes e depois ("Mensalidade — Preço: livre → minimo"); colunas só de histórico fora das listas; "Última modificação" só com o autor para quem tem o direito Histórico; nome da cópia cortado em 255 caracteres; URL pública sem `?` e `#`; marcas de instalação das notificações gravadas só depois de criá-las; ação `lembrar` com a trava da proposta; logotipo limitado a 4 milhões de pixels.

### Removed

- `Calculo::percentual`, sem uso desde a 1.12.0.

## [1.13.1] - 2026-11-30

### Fixed

- **Preço com mais de 2 casas na página do cliente e na aba Itens:** um preço como R$ 0,0125 aparecia como R$ 0,01 (o cliente via um valor diferente do registrado no aceite). O preço unitário passa a mostrar as casas que tiver, até 4; o valor por unidade com desconto usa as casas do preço original.
- **Diferença no quadro "Valores desta proposta":** a economia mostrada era calculada por unidade e depois multiplicada pela quantidade, e não batia com a proposta gravada (ex.: −R$ 9,99 em vez de −R$ 10,00). Agora a conta é a mesma do servidor.
- **Validade e condições na proposta nova:** os campos apareciam para editar, mas o valor digitado era trocado pelo do modelo ao salvar, sem aviso. Na criação, os campos saem do formulário com o aviso de que vêm do modelo; depois de criada, a proposta continua permitindo ajustar os dois.

## [1.13.0] - 2026-11-30

### Added

- **Regra de preço nos itens do modelo:** cada item do modelo tem o campo "Preço": **Livre** (o padrão, como antes), **Travado** (a proposta usa exatamente o preço do modelo) ou **Mínimo** (o preço do modelo é o piso; o consultor só pode cobrar igual ou mais). O desconto continua livre. A proposta guarda a regra e o preço do modelo no momento da criação; mudar o modelo depois não muda as propostas já criadas. Proposta com item travado ou mínimo fica só com os itens do modelo: não recebe itens novos, e os itens com regra não podem ser removidos. O servidor confere a regra na criação, na edição e na duplicação. No quadro "Valores" da proposta nova, o item travado aparece com um cadeado no lugar do "R$" e o mínimo mostra o piso embaixo do valor. A atualização cria as colunas `regra_preco` (itens do modelo e da proposta) e `valor_modelo` (itens da proposta); os itens que já existem ficam **Livre**.
- **Última modificação na ficha e histórico completo:** os formulários de modelos, blocos de texto e propostas mostram quem fez a última mudança e quando. A aba Histórico passa a registrar também as condições comerciais, o aviso prévio e a exibição dos valores de modelos e propostas, o texto e o "Mostrar depois dos valores" dos blocos, e a inclusão e remoção de blocos de texto em um modelo. Quem vê a aba Histórico é definido pelo direito "Histórico" do GLPI em cada perfil (Administração > Perfis).
- **Editar itens na linha:** a aba Itens da proposta e do modelo ganha um lápis em cada linha para mudar quantidade, valor e desconto sem remover e incluir de novo. Na proposta, o valor segue a regra de preço do item.

## [1.12.1] - 2026-11-30

### Changed

- **Itens do modelo:** o aviso da aba Itens não chama mais os preços de "valores de exemplo". Os modelos guardam os preços de verdade, copiados para cada proposta nova, onde o consultor ainda pode ajustar quantidade, valor e desconto.

## [1.12.0] - 2026-11-30

### Removed

- **Desconto sugerido do modelo:** saem o campo "Desconto sugerido (%)" do modelo e, na proposta nova, a dica com o botão "Usar X% em todos". O desconto de cada item continua vindo do item do modelo. A atualização apaga a coluna `desconto_especial_pct` dos modelos.

### Fixed

- **Relatório de propostas:** propostas antigas sem consultor aparecem na linha "(sem consultor)", não numa linha sem nome.

## [1.11.0] - 2026-11-30

### Added

- **Relatório de propostas:** novo menu **Ferramentas > Relatório de propostas**, com conversão (pela data de envio) e fechamento com valor mensal e pontual (pela data do aceite), por consultor e por equipe, filtro de período e equipe e exportação em Excel (XLSX), LibreOffice (ODS), PDF e CSV. Segue a mesma visibilidade da lista de propostas.

### Fixed

- **Cancelar rascunho não fecha o chamado vinculado:** cancelar uma proposta que nunca foi enviada deixava solucionado e fechado o chamado vinculado à mão (por exemplo, o pedido do próprio cliente). Agora só a proposta já enviada fecha o chamado ao ser cancelada.

## [1.10.1] - 2026-11-27

### Changed

- **Modelo, CNPJ e razão social obrigatórios:** não dá mais para adicionar uma proposta sem escolher o modelo e informar o CNPJ e a razão social da empresa, nem apagar esses dados depois. A duplicação continua herdando o modelo e a empresa da original.
- **Emissão automática:** a data de emissão deixou de ser editável. Ela passa a ser a data em que o link é gerado (também no link de cada nova versão), e a validade conta a partir dela.

## [1.10.0] - 2026-11-27

### Changed

- **Visualização confirmada:** abrir o endereço só registra um acesso. A proposta passa a *Visualizada*, e o consultor é avisado, quando a página confirma que foi vista (visível na tela por 3 segundos ou rolada). O filtro de links do e-mail e as prévias de mensageiro deixam de marcar a proposta como vista. Rota nova `/p/{token}/visto`: **libere-a no Nginx externo** (exemplo atualizado no README).

### Added

- **Resumo ao lado do link:** quando o cliente viu pela primeira vez, o último acesso e quantos acessos houve; ou o aviso de que o link foi aberto sem visualização confirmada. A aba **Acessos** ganhou a coluna *Visto*.
- **Lembretes ao consultor** (ação automática diária **lembrar** e duas notificações novas): proposta enviada há 2 dias e ainda não vista, e proposta a 2 dias de vencer sem aceite. Uma vez por link.

## [1.9.4] - 2026-11-27

### Changed

- **Campo Consultor** monta a lista com uma consulta só ao banco, em vez de duas por usuário.

### Documentation

- **README:** como manter o IP real do cliente quando um proxy em outra máquina repassa o link público (sem isso, o limite de envios vale para todos os clientes juntos e o aceite grava o IP do proxy).

## [1.9.3] - 2026-11-26

### Fixed

- **Envio da página do cliente:** clique duplo em "Enviar dúvida" ou "Confirmar aceite" manda uma vez só; a busca do token novo desiste em 5 segundos e envia com o da página, em vez de travar o envio com a internet ruim.

## [1.9.2] - 2026-11-26

### Fixed

- **Botões "Gerar link", "Reabrir" e "Cancelar"** aparecem só para quem pode editar a proposta (antes, quem só lia via os botões e recebia "acesso negado").
- **Pular a cópia do modelo** deixou de ser um campo da requisição: só a duplicação faz isso, e um envio direto não liga mais a proposta a um modelo inativo ou de outra entidade.
- **Excluir uma proposta com chamado** tira do chamado os observadores que o plugin tinha posto por ela.
- **Quantidade que arredonda para zero** (0,004) é recusada; antes virava 0 na gravação.
- **Lista de modelos ao criar** usa a entidade em que a proposta será criada (com entidade padrão configurada, aparecia um modelo que depois era recusado).

### Changed

- Código: um só laço de cópia de itens e blocos (criação pelo modelo e duplicação); filtro da proposta travada numa função testada; remoção de código morto e de um repasse sem lógica.

## [1.9.1] - 2026-11-26

### Fixed

- **Aceite e dúvida com a página aberta por muito tempo:** antes de enviar, a página pede um token anti-falsificação novo. Antes, depois de 24 minutos parada, o GLPI recusava o envio com "ação não permitida" e o cliente perdia o que tinha digitado. Quem expõe o plugin por Nginx precisa liberar a rota `/csrf` (exemplo atualizado no README).
- **Prévias de link** (WhatsApp, Teams, Slack, Telegram, buscadores) não contam mais como visualização do cliente nem disparam o aviso de proposta aberta.
- **Consultor em branco ao editar** mantém o consultor atual; antes, gravava "ninguém" e a proposta sumia para quem não vê todas.
- **"Gerar link" e "Duplicar"** salvam antes o que está na tela; antes, o link podia sair com a razão social ou o CNPJ antigos.
- **Página do cliente, item com quantidade:** mostra "3 unidades: R$ 20,00" em vez de "3 × R$ 6,67 = R$ 20,00", conta que não fechava por causa do arredondamento por unidade.
- **Número no formato americano** ("1,234.56") é recusado em vez de virar 1,23456.
- **"Diferença" ao criar a proposta** conta a quantidade de cada item do modelo.
- **README:** limite de envios e quem vê o CPF completo, como no código.

## [1.9.0] - 2026-11-26

### Added

- **Prazo de guarda de IP e navegador configurável** em Configuração > Plug-ins > Propostas (de 1 a 3650 dias; padrão 180). A ação automática `limpar` usa o prazo configurado.

## [1.8.0] - 2026-11-25

### Added

- **Privacidade (LGPD):**
  - ação automática diária `limpar` que apaga IP e navegador de acessos ao link e de dúvidas com mais de 180 dias (a linha fica com a data; o aceite mantém os dele, que são a prova do contrato);
  - aviso de privacidade no formulário de aceite, configurável em Configuração > Plug-ins > Propostas (em branco, aparece um texto padrão sobre os dados registrados).

### Changed

- **CPF de quem aceitou** aparece completo só para quem gerencia modelos e blocos de texto (a supervisão); consultores e gestores veem a máscara.
- **Página do cliente depois do aceite** mostra só a data e o código de verificação, sem nome nem cargo de quem aceitou (o link pode ser repassado). Nome e cargo continuam na aba "Respostas do cliente".
- **Limite de tentativas** conta também os envios recusados (CPF inválido, campo vazio), para ninguém testar CPFs à vontade; o limite por hora passa de 10 para 20.

## [1.7.5] - 2026-11-25

### Fixed

- **Preço do modelo com mais de 2 casas** (ex.: R$ 0,0125 por unidade) é copiado inteiro para a proposta. Antes o quadro da criação arredondava para 2 casas e a proposta gravava R$ 0,01. Os campos desse quadro são numéricos: neles o ponto é decimal ("1.125" é 1,125); o ponto de milhar ("1.500") vale nos campos de texto dos itens.
- **Mudança numa equipe** acerta os observadores só dos chamados em andamento (antes carregava todos os chamados de proposta, inclusive solucionados e fechados), e alteração de membro que não mexe em grupo nem em Responsável não dispara a sincronização.
- **Limite de tentativas da página pública:** IPv4 escrito como IPv6 (`::ffff:1.2.3.4`, em servidor que escuta os dois num socket só) volta a contar como o próprio IPv4; antes todos esses clientes dividiam o mesmo limite.

### Changed

- Permissões de itens e blocos de texto num arquivo só (`LinhaDoRascunho`), e checagens de imagem enviada (logotipo e elementos decorativos) numa função só, com as mesmas mensagens para os dois.
- Testes novos: separação por IP, regra de visibilidade igual na lista e no formulário, cópia de preço com 4 casas.

## [1.7.4] - 2026-11-25

### Fixed

Correções menores:

- **Cancelar a proposta** soluciona e fecha o chamado, como o aceite e a expiração. **Reabrir** registra um acompanhamento no chamado.
- **Chamado vinculado apagado ou na lixeira** conta como fechado: o próximo link abre um chamado novo (antes os acompanhamentos se perdiam).
- **Modelo usado por propostas** não pode ser excluído (o vínculo ficaria órfão); a mensagem orienta a desativar.
- **Bloco de texto desativado** na biblioteca deixa de ser copiado para propostas novas.
- **Validade** conferida no servidor: de 1 a 365 dias, na proposta e no modelo (antes só o navegador limitava).
- **Entidade da proposta** só muda para uma entidade a que a pessoa tem acesso.
- **Imagens enviadas** (logotipo e elementos decorativos) com mais de 25 milhões de pixels são recusadas antes de abrir, para não esgotar a memória.
- **Notificações na instalação:** o marcador é gravado depois de tudo criado (se falhar, reinstalar tenta de novo) e o destinatário Gestor é conferido também nas notificações que já existiam.
- **Status e Versão** saem da ação em massa (o servidor ignorava a mudança e o GLPI dizia que salvou).
- **Página do cliente:** o botão fixo "Aceitar proposta" escondido não recebe mais o foco do teclado; o aviso do CPF é lido uma vez pelo leitor de tela e o CPF incompleto é avisado ao sair do campo; cor de fundo de reserva para navegadores sem `color-mix()`.
- **Impressão:** blocos longos não pulam mais para a página seguinte; o texto do rodapé (direitos) sai no PDF.
- **Formulário da proposta:** o valor final calculado na tela usa o mesmo arredondamento do servidor; trocar de modelo rápido não mistura mais os itens de dois modelos.
- **Documentação:** README (o que os testes cobrem) e o documento das equipes atualizados.

## [1.7.3] - 2026-11-25

### Fixed

Correções:

- **Itens e blocos das propostas na busca e na API REST** seguem a visibilidade da proposta (nível de leitura e entidades ativas). Antes, quem lia só as próprias propostas listava itens, preços e textos de todas pela API.
- **Chamado vinculado à mão** precisa ser um chamado que a pessoa pode editar e que não esteja em outra proposta (o aceite e a expiração solucionam e fecham o chamado). Antes bastava ver o chamado.
- **Números com ponto de milhar sem vírgula** ("1.500", "12.000.000") passam a valer mil e quinhentos, doze milhões, nos itens e nos valores da criação. Antes "1.500" virava 1,50. "0.125" e "1.5" continuam decimais.
- **Exibição por unidade com quantidade diferente de 1:** o cartão do item mostra a conta (quantidade × preço = subtotal), que é o valor registrado no aceite.
- **Erro no aceite ou na dúvida** (CPF inválido, campo vazio): a página volta no quadro de decisão, onde está o aviso, e não mais no topo.
- **Contraste:** cor principal ou de destaque clara demais para texto branco é escurecida na página (contraste mínimo 4,5:1) nos botões, no topo e nos textos; a cor original continua nos detalhes.
- **Remover item ou bloco de texto de um rascunho** pede só a permissão de editar a proposta, como adicionar. Antes exigia a de excluir propostas, e o consultor via o botão "Remover" mas recebia "Acesso negado".
- **Textos longos sem espaço** (links, nomes) quebram em vez de alargar a página no celular; tabelas nos blocos rolam sozinhas; logo do rodapé não passa da largura da tela; cartão de item único alinhado à esquerda no celular.

## [1.7.2] - 2026-11-25

### Changed

- Formulário da proposta: "Comentários" sai do topo e vai para o fim, em largura total, como anotação interna (o cliente não vê). Sem o campo Nome, o formulário abre pelo modelo (na criação) ou pelo número (na edição), em vez de uma caixa de comentário com o modelo na outra coluna.

## [1.7.1] - 2026-11-25

### Changed

- Páginas de aviso do link (proposta expirada, link não encontrado, muitas tentativas) com a mesma identidade visual da página da proposta: topo com logotipo e elementos decorativos, cartão com ícone, título e mensagem, e o rodapé configurado. O rodapé e os elementos decorativos passam a vir de um arquivo compartilhado pelas páginas públicas.
- Endereço em `/p/` fora do formato de um link de proposta (token cortado ao copiar, caminho extra) mostra o aviso "Proposta não encontrada" da marca (404), em vez da página de erro do GLPI.

## [1.7.0] - 2026-11-25

### Added

- Elementos decorativos na página do cliente (Configuração > Plug-ins > Propostas > Identidade visual): até 6 imagens em PNG ou WebP com fundo transparente (formas e grafismos da marca), espalhadas, giradas e cortadas nas bordas no topo, no quadro de decisão e, em telas largas, bem claras nas margens. Cada proposta usa uma combinação delas, sempre a mesma para a mesma proposta. O plugin corta as margens transparentes, reduz o lado para 360 px e grava em WebP; as imagens vão embutidas na página. No celular aparecem menos; na impressão, sem as das margens. Sem imagens, a página fica sem decoração.

### Changed

- Página do cliente reorganizada e com novo visual:
  - topo com "Proposta para", a razão social e, abaixo, o título da proposta sem repetir a razão social (o nome automático "{modelo} – {razão social}" aparece só como "{modelo}"); o nome fantasia só aparece quando é outro nome, não uma repetição (ou um corte) da razão social;
  - a versão sai do subtítulo e só aparece a partir da segunda, como "revisão N", ao lado do número da proposta (o texto do aceite continua citando a versão);
  - ficha única com emissão, validade ("válida até"), contato, consultor e o botão de imprimir, logo abaixo do topo; o cartão "Condições comerciais" deixa de repetir emissão e consultor e fica com o prazo de validade e o texto das condições;
  - seções numeradas; listas e subtítulos dos blocos de texto com mais destaque; blocos "depois dos valores" como fecho, mais discretos;
  - "Investimento" numa seção só: por unidade, um cartão de preço por item (tipo, "de/por" e selo de desconto); com totais, o resumo e as listas de itens ficam juntos;
  - formulário de aceite com CPF e cargo lado a lado, campos maiores e foco visível; atalho fixo "Aceitar proposta" enquanto o quadro de decisão está fora da tela;
  - ajustes para celular e impressão.

## [1.6.0] - 2026-11-25

### Added

- Opção "Pedir o nome da proposta" (Configuração > Plug-ins > Propostas, padrão: ligada). Desligada, o campo Nome sai do formulário e o nome é gerado sozinho como "{modelo} – {razão social}", acompanhando a razão social. Ligada, um nome em branco também é gerado assim, em vez de a proposta ficar sem título.
- Opção "Permitir editar as condições comerciais na proposta" (mesma tela, padrão: ligada). Desligada, o campo Condições comerciais sai do formulário da proposta: ela leva só o texto do modelo, mostrado para leitura, e o servidor ignora o campo se ele vier na requisição. O texto continua editável no modelo.

### Changed

- Desconto por item no quadro "Valores desta proposta": cada item tem o seu campo de desconto (%), que vem com o desconto do item no modelo. Sai a opção "Aplicar desconto a todos os itens"; o desconto sugerido do modelo vira uma dica com o botão "Usar X% em todos", que só preenche os campos quando clicado.
- Campo Consultor: para quem só tem o nível *Ler as próprias*, que só pode ser consultor das próprias propostas, o campo vira um texto fixo com o nome da pessoa, sem menu.

## [1.5.1] - 2026-11-25

### Changed

- Rodapé da página do cliente sem a linha fixa "Proposta nº … · versão … O acesso a esta proposta é registrado e informado ao consultor responsável." (o número e a versão já estão no topo). Fica o texto configurado e, quando a proposta não pode mais ser respondida pela página, o aviso para falar com o consultor.

## [1.5.0] - 2026-11-25

### Added

- Identidade visual da página do cliente, em **Configuração > Plug-ins > Propostas**: logotipo (PNG, JPEG ou WebP; as margens transparentes são cortadas e a altura reduzida para 160 px) e duas cores, a principal (topo e quadro de decisão) e a de destaque (botão de aceite, etiquetas e detalhe dos títulos). O logotipo fica na pasta de arquivos do plugin e vai embutido na página. Sem configuração, a página fica com as cores de antes.
- Texto do rodapé da página do cliente (uma linha de texto puro, até 255 caracteres), na mesma configuração. Em branco, não aparece.

### Changed

- Topo da página do cliente: logotipo à esquerda e o número da proposta à direita, acima do nome da empresa; sem a sobra embaixo quando não há os cartões de total (exibição por unidade).
- Títulos das seções com um detalhe na cor de destaque; rodapé com o logotipo.

## [1.4.3] - 2026-11-24

### Changed

- Campo CPF do aceite: os pontos e o traço entram sozinhos enquanto o cliente digita (com ou sem pontuação, colado ou digitado) e, com os 11 dígitos, um CPF com dígitos verificadores errados mostra "CPF inválido — confira os números." no próprio campo e não deixa enviar. O servidor continua conferindo.

## [1.4.2] - 2026-11-24

### Changed

- O chamado da proposta é fechado automaticamente no aceite e na expiração (o plugin registra a solução e fecha). Na proposta cancelada, ele continua aberto. Antes, o chamado era sempre fechado à mão.
- Ao gerar o link de uma proposta reaberta cujo chamado já está fechado, o plugin abre um chamado novo (chamado fechado não recebe acompanhamentos).

## [1.4.1] - 2026-11-24

### Changed

- Quadro de valores da proposta nova alinhado ao formulário: o rótulo "Valores" fica na coluna dos rótulos e a tabela na coluna dos campos; campos com a mesma altura, fonte e cantos dos outros; linhas no ritmo do formulário; o desconto (%) virou a última linha, alinhado com os valores, com a diferença total em "Valor final". Sem cartão, sombra nem cabeçalho escuro. Em telas estreitas, cada item vira um bloco, com o campo na largura toda e o valor final embaixo.
- Na criação da proposta, "Chamado vinculado" fica bloqueado ("Aberto automaticamente ao gerar o link") e um chamado enviado na criação é ignorado. Depois de criada, a proposta pode ser vinculada a um chamado existente, como antes.

## [1.4.0] - 2026-11-24

### Added

- Quadro "Valores desta proposta" ao escolher o modelo na proposta nova: os itens do modelo com o valor editável (o valor digitado vai para a proposta no lugar do valor do modelo), a opção "Aplicar desconto a todos os itens" com o percentual editável e o valor final de cada item já com o desconto.
- Desconto sugerido no modelo (%): vem preenchido no percentual do quadro; o consultor decide se aplica e pode mudá-lo.
- Exibição dos valores ao cliente "por unidade", definida no modelo e ajustável na proposta em rascunho: cada item mostra o preço de uma unidade, com "de R$ X por R$ Y" quando há desconto, sem os cartões e as linhas de total. O padrão continua sendo quantidade, subtotal e totais.
- Bloco de texto "Mostrar depois dos valores": na página do cliente, o bloco vai para o fim, depois do investimento e das condições comerciais (ex.: agradecimento, assinatura, contato). A opção é copiada do bloco para a proposta e pode ser mudada no bloco da proposta.

### Changed

- O aviso prévio saiu dos formulários do modelo e da proposta e da página do cliente. A coluna continua no banco (e no código de verificação dos aceites), sem uso na tela.

### Fixed

- Os formulários do modelo e do bloco de texto mostravam o campo "Ativo" duas vezes.

## [1.3.1] - 2026-11-24

### Changed

- Com as equipes ligadas, o campo *Consultor* da proposta lista só quem o usuário pode escolher pela regra de atribuição (ele mesmo e, conforme o nível, os membros das equipes que gere ou de todas as equipes), ativos e com acesso à entidade da proposta. Antes, a lista trazia todos os usuários da entidade e a escolha errada só era recusada ao salvar. Com as equipes desligadas, nada muda.
- A página de configuração avisa quando a categoria do chamado automático está em branco: se o GLPI exigir categoria em chamado atribuído, os chamados abertos pelo plugin não podem ser editados pela tela até alguém escolher uma.

## [1.3.0] - 2026-11-24

### Added

- Níveis de leitura no direito *Propostas*: **Ler as próprias**, **Ler da equipe** e **Ler todas**. O filtro vale na lista, na busca, no formulário, nas abas, no duplicar e nas ações. Na atualização, todo perfil que já lia propostas ganha *Ler todas*, e ninguém perde acesso.
- Equipes de consultores: grupos filhos de um grupo pai configurado, com o Responsável do grupo como gestor. O gestor vê e age nas propostas da equipe e entra como observador nos chamados delas. A troca de equipe ou de Responsável atualiza os chamados abertos.
- Bloqueio: com as equipes ligadas, quem não está numa equipe não cria nem duplica propostas (exceto o nível *Ler todas*). A troca de consultor obedece ao nível de leitura.
- Notificação "Proposta expirada" e destinatário "Gestor da equipe do consultor" (incluído também nas notificações que já existem).
- Entidade padrão das propostas e avisos de cadastro das equipes na página de configuração.

## [1.2.1] - 2026-11-24

### Security

- O campo interno que libera as ações do plugin (gerar link, reabrir, cancelar, respostas, expiração) podia ser enviado no formulário de edição: quem podia editar uma proposta conseguia mudar status, versão, link e condições de uma proposta travada ou aceita. Agora o sinal é só interno.
- O link público (que permite aceitar ou mandar dúvida como cliente) aparece só para quem pode editar a proposta; quem só lê vê que o link foi enviado e a validade.
- Chamado vinculado validado: precisa ser um chamado que o usuário vê, da entidade da proposta (ou de uma entidade acima ou abaixo).
- Consultor validado: usuário ativo com acesso à entidade da proposta.
- Modelo e bloco de texto copiados por ID validados: ativos e visíveis na entidade da proposta (ou do modelo).
- Mudanças de status com a proposta travada no banco (aceite, dúvida, visualização, gerar link, reabrir, cancelar, expiração): respostas simultâneas não geram aceite duplo, "dúvida" depois do aceite, aceite numa versão reaberta nem dois chamados por duplo clique.
- Limite de envios: grava antes de contar (envios simultâneos não furam o limite), conta o IPv6 pela rede /64 e não conta envio recusado pela validação.
- No máximo 5 dúvidas por proposta a cada 24 horas.
- O registro de acessos ao link grava no máximo uma linha por proposta, versão e IP a cada 10 minutos.
- Link e CPF cifrados registrados no hook `secured_fields`: entram na troca de chave do GLPI (`glpi:security:change_key`) em vez de ficarem ilegíveis.
- Nome e dúvida digitados pelo cliente vão como texto puro no e-mail ao consultor (antes, tags HTML viravam links e imagens no e-mail).
- A busca de CNPJ não segue redirecionamentos.
- Proposta com aceite registrado não pode ser excluída (a exclusão apagava a prova do aceite).

### Fixed

- Duplicar uma proposta recursiva de uma entidade acima, ou gerar o link dela, criava a cópia ou o chamado numa entidade sem acesso do usuário. Agora usa a entidade ativa.
- Reinstalar (`plugin:install --force`) recriava notificação apagada, duplicava o modelo de notificação renomeado e devolvia a coluna "Razão social" retirada da lista. Agora isso é feito só uma vez.
- Desinstalar deixava as pesquisas salvas das listas do plugin.
- README: requisito "GLPI 11.x" (o 12 ainda não é aceito), dependência do cron do sistema para a expiração e aviso de que desinstalar apaga propostas e aceites.

## [1.2.0] - 2026-11-24

### Added

- **Chamado automático:** ao gerar o link de uma proposta sem chamado vinculado, o plugin abre um chamado (requisição) na entidade da proposta, com o consultor como requerente e técnico, e grava o vínculo. Se a abertura falhar, o link é gerado mesmo assim e o consultor recebe um aviso.
- Categoria e grupo técnico do chamado automático na configuração do plugin (opcionais).
- Acompanhamentos privados no chamado vinculado também no envio do link (com a validade), no cancelamento e na expiração.

## [1.1.0] - 2026-11-24

### Added

- **Modelos de proposta** (Ferramentas > Modelos de proposta): validade, aviso prévio, condições, itens com valores de exemplo e blocos de texto, copiados para a proposta na criação. O modelo de origem fica registrado e não pode ser trocado.
- **Blocos de texto** (Ferramentas > Blocos de texto): biblioteca de textos formatados; cada modelo escolhe quais usa e em que ordem. A proposta guarda a própria cópia (aba Blocos de texto, editável enquanto rascunho) e a página pública os mostra antes dos itens.
- **Empresa cliente** na proposta: CNPJ (numérico ou alfanumérico, com dígitos conferidos), razão social e nome fantasia. Razão social e CNPJ válido são obrigatórios para gerar o link.
- **Buscar CNPJ**: consulta pelo servidor do GLPI (proxy do GLPI, 5 s), BrasilAPI por padrão, URL e liga/desliga configuráveis; avisa quando a situação cadastral não é ATIVA.
- **Cargo** no aceite e declaração em nome da empresa (razão social e CNPJ).
- Aba **Propostas** em Administração > Perfis, com os direitos *Propostas* e o novo *Gerenciar modelos e blocos de texto*.
- Testes de CNPJ e do hash formato 2.

### Changed

- Código de verificação no **formato 2**: inclui empresa, blocos de texto e cargo. Aceites anteriores continuam conferidos no formato 1 (coluna `hash_formato`).
- "Solicitado por" passa a ser "Contato na empresa".
- Validação de itens compartilhada entre itens de proposta e de modelo.

### Fixed

- O README dizia que os outros perfis eram liberados em Administração > Perfis, mas faltava a aba de direitos do plugin.

## [1.0.0] - 2026-11-24

Primeira versão publicada. Reúne o que foi desenvolvido nas versões 0.x (abaixo), que não tiveram release própria.

### Added

- Ação automática diária **expirar** (Configurar > Ações automáticas): marca como *Expirada* as propostas *Enviada*, *Visualizada* ou *Com dúvida* cujo link já venceu.
- Botão **Duplicar**: cria um rascunho com os dados, condições e itens da proposta, emissão de hoje e o usuário atual como consultor. Não copia chamado vinculado, status, versão, link, respostas nem acessos.
- Testes PHPUnit (`composer test`) para subtotal, totais, hash dos valores aceitos, código de verificação e CPF.
- CI no GitHub Actions: `composer validate`, sintaxe de todos os arquivos e PHPUnit no PHP 8.2, 8.3 e 8.4; conferência de CRLF, da seção do CHANGELOG e do conteúdo do zip da release.

### Changed

- Cálculos e CPF saíram das classes ligadas ao GLPI para `Calculo` e `Cpf`, testáveis sem o GLPI. O hash dos valores aceitos não mudou (aceites antigos continuam conferindo). Os totais agora são arredondados a 2 casas depois da soma.
- README com instalação pela release, funcionalidades, segurança do link público e exemplo de Nginx para expor só as rotas públicas.

## [0.3.0]

### Added

- **Aceitar proposta** na página pública: nome completo, CPF (com conferência dos dígitos) e declaração. Grava data, IP, navegador, CPF cifrado com a chave do GLPI (e mascarado) e o SHA-256 dos valores aceitos; a página passa a mostrar "Proposta aceita" com o código de verificação.
- **Tenho dúvidas** na página pública: nome e mensagem; status *Com dúvida*.
- Aceite e dúvida viram acompanhamento **privado** no chamado vinculado, sem disparar as notificações do chamado.
- Notificações para o consultor: proposta aberta, aceita e com dúvida (Configurar > Notificações).
- Abas **Respostas do cliente** (CPF completo só para quem pode editar; indica se o código do aceite confere com os valores atuais) e **Acessos ao link** (data, IP e navegador de cada abertura).
- Limite de 10 envios por IP por hora (resposta 429), contado na tabela `glpi_plugin_propostas_tentativas` só com o hash do IP.

### Fixed

- Rotas só-POST de plugin não casam no GLPI 11.0.4 (o roteador de plugins compara tudo como GET). As rotas de aceite e dúvida aceitam qualquer método e conferem o POST no controller.
- Texto com bytes que não são UTF-8 válido (nome, mensagem, User-Agent) é limpo antes de gravar, em vez de causar erro 500.

## [0.2.0]

### Added

- Link público da proposta (`/plugins/propostas/p/{token}`), sem login: página própria (sem CSS/JS do GLPI) com resumo de valores, itens recorrentes com barra de proporção, implantação, condições comerciais e impressão/PDF. Envia `noindex` e `no-store`.
- Botões **Gerar link**, **Reabrir para edição** (nova versão, invalida o link) e **Cancelar proposta** na aba Proposta.
- Token aleatório de 256 bits: o banco guarda o SHA-256 para a busca e uma cópia cifrada com a chave do GLPI para o consultor copiar o link de novo. O link expira no fim do último dia de validade.
- Status *Visualizada* na primeira abertura pelo cliente (quem está logado no GLPI não conta).
- Configuração > Plug-ins > Propostas: endereço externo usado nos links.

### Changed

- Depois de enviada, a proposta fica travada: só os comentários mudam e os itens não podem ser incluídos, alterados ou removidos (inclusive por POST direto). Status e versão só mudam pelas ações.

## [0.1.0]

### Added

- Esqueleto do plugin para GLPI 11: menu **Ferramentas > Propostas**, lista com busca e formulário da proposta.
- Itens da proposta (recorrentes e pontuais) com quantidade, valor unitário, desconto, subtotal e totais.
- Direito `plugin_propostas_proposta`, concedido na instalação aos perfis que administram a configuração.
- Colunas `token_hash` e `token_expira`, reservadas para o link público.
- Colunas padrão na lista: ID, status, emissão, solicitante, consultor, chamado e última atualização.

### Fixed

- Proposta nova vinha com validade 1 e aviso prévio 0. Agora vem com versão 1, validade 15 e aviso prévio 60.
- Depois de criar uma proposta, o GLPI volta para ela, independentemente da preferência "voltar ao item criado".
- Reinstalar (`plugin:install --force`) falhava com "Duplicate entry" em `glpi_profilerights`. Agora o direito só é criado na primeira instalação e os ajustes feitos nos perfis são mantidos.

[Unreleased]: https://github.com/tsathler/glpi-propostas/compare/v2.1.3...HEAD
[2.1.3]: https://github.com/tsathler/glpi-propostas/compare/v2.1.2...v2.1.3
[2.1.2]: https://github.com/tsathler/glpi-propostas/compare/v2.1.1...v2.1.2
[2.1.1]: https://github.com/tsathler/glpi-propostas/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/tsathler/glpi-propostas/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/tsathler/glpi-propostas/compare/v1.18.0...v2.0.0
[1.18.0]: https://github.com/tsathler/glpi-propostas/compare/v1.17.0...v1.18.0
[1.17.0]: https://github.com/tsathler/glpi-propostas/compare/v1.16.0...v1.17.0
[1.16.0]: https://github.com/tsathler/glpi-propostas/compare/v1.15.0...v1.16.0
[1.15.0]: https://github.com/tsathler/glpi-propostas/compare/v1.14.0...v1.15.0
[1.14.0]: https://github.com/tsathler/glpi-propostas/compare/v1.13.1...v1.14.0
[1.13.1]: https://github.com/tsathler/glpi-propostas/compare/v1.13.0...v1.13.1
[1.13.0]: https://github.com/tsathler/glpi-propostas/compare/v1.12.1...v1.13.0
[1.12.1]: https://github.com/tsathler/glpi-propostas/compare/v1.12.0...v1.12.1
[1.12.0]: https://github.com/tsathler/glpi-propostas/compare/v1.11.0...v1.12.0
[1.11.0]: https://github.com/tsathler/glpi-propostas/compare/v1.10.1...v1.11.0
[1.10.1]: https://github.com/tsathler/glpi-propostas/compare/v1.10.0...v1.10.1
[1.10.0]: https://github.com/tsathler/glpi-propostas/compare/v1.9.4...v1.10.0
[1.9.3]: https://github.com/tsathler/glpi-propostas/compare/v1.9.2...v1.9.3
[1.9.2]: https://github.com/tsathler/glpi-propostas/compare/v1.9.1...v1.9.2
[1.9.1]: https://github.com/tsathler/glpi-propostas/compare/v1.9.0...v1.9.1
[1.9.0]: https://github.com/tsathler/glpi-propostas/compare/v1.8.0...v1.9.0
[1.8.0]: https://github.com/tsathler/glpi-propostas/compare/v1.7.5...v1.8.0
[1.7.5]: https://github.com/tsathler/glpi-propostas/compare/v1.7.4...v1.7.5
[1.7.4]: https://github.com/tsathler/glpi-propostas/compare/v1.7.3...v1.7.4
[1.7.3]: https://github.com/tsathler/glpi-propostas/compare/v1.7.2...v1.7.3
[1.7.2]: https://github.com/tsathler/glpi-propostas/compare/v1.7.1...v1.7.2
[1.7.1]: https://github.com/tsathler/glpi-propostas/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/tsathler/glpi-propostas/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/tsathler/glpi-propostas/compare/v1.5.1...v1.6.0
[1.5.1]: https://github.com/tsathler/glpi-propostas/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/tsathler/glpi-propostas/compare/v1.4.3...v1.5.0
[1.4.3]: https://github.com/tsathler/glpi-propostas/compare/v1.4.2...v1.4.3
[1.4.2]: https://github.com/tsathler/glpi-propostas/compare/v1.4.1...v1.4.2
[1.4.1]: https://github.com/tsathler/glpi-propostas/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/tsathler/glpi-propostas/compare/v1.3.1...v1.4.0
[1.3.1]: https://github.com/tsathler/glpi-propostas/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/tsathler/glpi-propostas/compare/v1.2.1...v1.3.0
[1.2.1]: https://github.com/tsathler/glpi-propostas/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/tsathler/glpi-propostas/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/tsathler/glpi-propostas/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/tsathler/glpi-propostas/releases/tag/v1.0.0
