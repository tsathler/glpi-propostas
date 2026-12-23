# Propostas (plugin para GLPI 11)

Propostas comerciais dentro do GLPI. O consultor monta a proposta com itens recorrentes e pontuais e gera um link. O cliente abre a proposta nesse link, sem login no GLPI, e pode aceitá-la ou enviar dúvidas.

## Requisitos

- GLPI 11.x (testado no 11.0.4; o GLPI 12 ainda não é aceito)
- PHP 8.2 ou superior, com `mbstring`

## Instalação

Baixe o zip da [última release](https://github.com/tsathler/glpi-propostas/releases/latest) e extraia dentro da pasta `plugins` do GLPI. A pasta precisa se chamar exatamente `propostas`.

```bash
cd /caminho/do/glpi
sudo -u www-data php bin/console plugin:install propostas
sudo -u www-data php bin/console plugin:activate propostas
sudo -u www-data php bin/console cache:clear
```

- **Acesso:** os perfis que podem alterar a Configuração recebem acesso total na instalação. Os outros perfis são liberados em **Administração > Perfis > Propostas**, com dois direitos: *Propostas* e *Gerenciar modelos e blocos de texto*. O direito *Propostas* tem três níveis de leitura: **Ler as próprias** (o usuário é o consultor), **Ler da equipe** (também as dos consultores das equipes em que é Responsável) e **Ler todas**. Criar, atualizar e excluir valem só sobre as propostas que o usuário vê. O direito **Ver dados pessoais do cliente**, também em *Propostas*, mostra o CPF completo de quem aceitou e o IP e o navegador de quem abriu o link ou respondeu; sem ele, o CPF aparece mascarado e o IP e o navegador não aparecem. Na instalação, os perfis que podem alterar a Configuração recebem também "Ler todas" e esse direito.
- **Menu:** saia e entre de novo no GLPI (ou troque de perfil) para os menus aparecerem em **Ferramentas**.
- **Atualizar:** troque a pasta e rode os mesmos comandos, com `plugin:install propostas --force`. O `cache:clear` faz o GLPI carregar as rotas novas. A atualização para a 2.0.0 ou mais nova parte da 1.18.0: de uma versão anterior, atualize primeiro para a 1.18.0.

## Funcionalidades

- **Propostas:** menu **Ferramentas > Propostas**, com lista e busca.
- **Cadastro:** título (opcional: em Configuração > Plug-ins > Propostas, "Pedir o nome da proposta" desligado tira o campo e gera o nome como "{modelo} – {razão social}"), empresa cliente (CNPJ e razão social obrigatórios, nome fantasia), contato na empresa, consultor, chamado vinculado, emissão (a data em que o link é gerado, sem edição), validade e condições comerciais (vêm do modelo; com "Permitir editar as condições comerciais na proposta" desligado, ficam só para leitura na proposta).
- **Modelos de proposta:** menu **Ferramentas > Modelos de proposta**. O modelo guarda validade, condições, itens (com os preços) e os blocos de texto que usa, e pode ter categoria e grupo técnico próprios para o chamado (em branco, valem os da configuração). Toda proposta nova precisa de um modelo (campo obrigatório). Na criação da proposta, tudo isso é **copiado** para ela; depois a proposta é independente e o modelo não pode ser trocado. Ao escolher o modelo na proposta nova, aparece o quadro "Valores desta proposta": os itens do modelo com o valor e o desconto (%) editáveis item a item e o valor final de cada um. Cada item do modelo tem uma regra de preço: **Livre** (o padrão), **Travado** (o valor não muda na proposta) ou **Mínimo** (o valor só pode subir); o desconto é sempre livre. Proposta com item travado ou mínimo fica só com os itens do modelo: não recebe itens novos, e os itens com regra não podem ser removidos. Na aba Itens, o lápis de cada linha muda quantidade, valor (conforme a regra) e desconto enquanto a proposta é rascunho. O modelo também define como os valores aparecem ao cliente: com quantidade, subtotal e totais (o padrão) ou **por unidade**, para preços cobrados por pessoa ou unidade (ex.: por participante ativo por mês), com "de R$ X por R$ Y" quando há desconto e sem somar totais. A proposta guarda essa escolha, que pode ser mudada enquanto ela é rascunho. Um bloco de texto marcado "Mostrar depois dos valores" aparece no fim da página do cliente, depois do investimento e das condições (bom para agradecimento, assinatura e contato).
- **Blocos de texto:** menu **Ferramentas > Blocos de texto**, uma biblioteca de textos formatados (título e texto). Cada modelo escolhe quais blocos usa e em que ordem. Na proposta, a aba **Blocos de texto** permite editar, incluir da biblioteca e remover enquanto ela é rascunho.
- **Busca de CNPJ:** o botão **Buscar CNPJ** preenche razão social e nome fantasia. A consulta sai do servidor do GLPI (com o proxy do GLPI, se houver), envia só o CNPJ e espera no máximo 5 segundos. Provedor padrão: BrasilAPI; a URL e o liga/desliga ficam em **Configuração > Plug-ins > Propostas**. Aceita CNPJ numérico e alfanumérico.
- **Itens:** aba **Itens** com linhas recorrentes (mensais) ou pontuais (pagamento único), cada uma com quantidade, valor unitário, desconto, subtotal e totais.
- **Link para o cliente:** gerar (exige razão social e CNPJ válido), copiar, reabrir como nova versão, cancelar ou registrar a recusa. A página pública não pede login e não usa CSS nem JavaScript do GLPI; mostra a empresa na capa e os blocos de texto antes dos itens.
- **Trava de edição:** a proposta enviada fica travada. Para mudar valores, é preciso reabrir, o que cria uma nova versão e invalida o link anterior.
- **Resposta do cliente:** o cliente **aceita** em nome da empresa (nome, CPF, cargo e declaração) ou envia **dúvidas**. O aceite grava um código de verificação dos valores aceitos.
- **Recusa:** quando o cliente diz "não" por fora (telefone, e-mail), **Registrar recusa** (proposta Enviada, Visualizada, Com dúvida ou Expirada; a mesma permissão do Cancelar) pede o motivo e um detalhe opcional. Os motivos ficam em **Configurar > Listas suspensas > Motivos da recusa** (quem gerencia modelos inclui, renomeia, desativa e marca **Exige detalhe na recusa**). A instalação traz: Preço / taxa acima do esperado; Fechou com outro fornecedor; Vai fazer por conta própria; Não precisa agora; Sem vaga ou sem orçamento no momento; Condições do contrato; Outro (este exige o detalhe). Motivo já usado não pode ser excluído: desative-o. A proposta passa a *Recusada*: o link mostra ao cliente que a proposta foi encerrada, o chamado recebe o motivo e é encerrado (fechado ou só solucionado, conforme a configuração; um chamado já fechado, como o de uma proposta expirada, não recebe o motivo, que fica na proposta), e lembretes e expiração param. Pode ser reaberta como nova versão.
- **Chamado da proposta:** ao gerar o link de uma proposta sem chamado vinculado, o plugin abre um chamado na entidade da proposta. Em **Configuração > Plug-ins > Propostas** ficam o tipo (requisição, o padrão, ou incidente), a urgência, quem é requerente e técnico (o consultor, o padrão, ou ninguém), o encerramento (solucionar e fechar, o padrão, ou só solucionar e deixar o GLPI fechar pelo prazo da entidade), o tipo de solução e a categoria e o grupo técnico opcionais (recomenda-se a categoria: se o GLPI exigir categoria em chamado atribuído, um chamado sem ela não pode ser editado pela tela; a página de configuração avisa quando ela está em branco). Envio, aceite, dúvida, recusa, cancelamento e expiração viram acompanhamentos privados no chamado. No aceite, na recusa, na expiração e no cancelamento de uma proposta já enviada, o plugin registra a solução e encerra o chamado (fecha ou só soluciona, conforme a configuração); um rascunho cancelado antes do primeiro envio deixa aberto o chamado vinculado a ele. Se uma proposta reaberta for reenviada com o chamado já solucionado ou fechado, o plugin abre um chamado novo. Quem preferir pode vincular um chamado existente antes de gerar o link, depois de criar a proposta (na criação o campo fica bloqueado).
- **Histórico:** os formulários de modelos, blocos de texto e propostas mostram quem fez a última mudança e quando. A aba Histórico registra as condições comerciais, o aviso prévio e a exibição dos valores de modelos e propostas, o texto e o "Mostrar depois dos valores" dos blocos, e a inclusão e remoção de blocos de texto em um modelo. Quem vê a aba é definido pelo direito "Histórico" do GLPI em cada perfil (Administração > Perfis).
- **Abas da proposta:** **Respostas do cliente** e **Acessos ao link**.
- **Visualização pelo cliente:** abrir o endereço só registra um acesso. A proposta passa a *Visualizada* (e o consultor é avisado) quando a própria página confirma que foi vista: ficou visível na tela por 3 segundos ou foi rolada. Assim o filtro de links do e-mail e as prévias de mensageiro, que pedem o endereço mas não rodam o JavaScript da página, não contam como o cliente. Ao lado do link, o formulário mostra quando o cliente viu pela primeira vez, o último acesso e quantos acessos houve; a aba **Acessos** marca quais foram confirmados.
- **Privacidade (LGPD):** IP e navegador de quem abre o link e de quem manda dúvida são apagados depois do prazo configurado (padrão 180 dias; ação automática `limpar`); o aceite guarda os dele como prova. O CPF de quem aceitou fica cifrado e aparece completo só para quem tem o direito "Ver dados pessoais do cliente", que também libera o IP e o navegador nas abas Acessos e Respostas; a página do cliente não mostra nome nem cargo de quem aceitou. O formulário de aceite tem um aviso de privacidade configurável.
- **Identidade visual (opcional):** em **Configuração > Plug-ins > Propostas**, logotipo e cores da página do cliente. Use a versão clara do logotipo (o topo é escuro), de preferência PNG com fundo transparente; o plugin corta as margens transparentes e reduz a altura para 160 px. Cor principal (topo e quadro de decisão) e cor de destaque (botão de aceite, etiquetas e títulos) no formato `#rrggbb`; em branco, ficam as cores padrão. Também dá para definir um texto de rodapé (ex.: direitos autorais), que aparece no fim da página do cliente, e enviar até 6 elementos decorativos (PNG ou WebP com fundo transparente), espalhados pelo topo, pelo quadro de decisão e pelas margens.
- **Equipes de consultores (opcional):** em **Configuração > Plug-ins > Propostas**, escolha um grupo pai. Cada grupo filho direto é uma equipe; o membro marcado como **Responsável** é o gestor. Com as equipes ligadas: quem não está em nenhuma equipe não cria propostas (exceto o nível *Ler todas*); o consultor só pode ser alguém de uma equipe; o gestor pode pôr como consultor só os membros das equipes que gere (o campo *Consultor* já lista só quem o usuário pode escolher); e o gestor entra como **observador** no chamado das propostas da equipe. A visão segue a equipe **atual**: quando alguém muda de equipe ou o Responsável muda, o plugin troca o observador nos chamados não fechados, inclusive os solucionados, que podem ser reabertos (os fechados não mudam, e um observador incluído à mão nunca é removido). A página de configuração avisa sobre consultor em mais de uma equipe e equipe sem ou com mais de um Responsável.
- **Entidade padrão (opcional):** as propostas nascem sempre na entidade escolhida, quando o usuário tem acesso a ela.
- **Notificações:** proposta vista pelo cliente, aceita, com dúvida e expirada, e os lembretes *ainda não vista* e *perto de vencer*. Destinatários próprios: *Consultor da proposta* e *Gestor da equipe do consultor* (calculado na hora do envio). Para avisar um nível acima do gestor, use o destinatário nativo por **perfil**. Exigem as notificações por e-mail ativas no GLPI.
- **Duplicar:** cria um rascunho novo a partir de uma proposta.
- **Relatório de propostas:** menu **Ferramentas > Relatório de propostas**, para o gestor acompanhar a eficiência dos consultores. Uma tabela por consultor e outra por equipe (só com as equipes ligadas), num período escolhido (padrão: o mês corrente) e com filtro por equipe. **Conversão** conta pela data de envio: enviadas, aceitas, em negociação (ainda com o cliente), recusadas (com a contagem por motivo) e taxa (aceitas ÷ enviadas; "—" sem nenhuma enviada; a recusada conta como enviada). **Fechamento** conta pela data do aceite: aceitas e o valor fechado, mensal (recorrente) e pontual, com a mesma conta da proposta. Proposta com preço **por unidade** conta como aceita, mas fica fora da soma de valores. Rascunho nunca enviado não conta; cancelada só conta como enviada se teve chamado ou mais de uma versão. Cada um vê só o que já vê na lista de propostas: as próprias, as das equipes que gere ou todas. Exporta em Excel (XLSX), PDF e CSV (separado por ponto e vírgula), com os mesmos filtros da tela; na planilha, consultores e equipes ficam em abas separadas e os valores saem como números.
- **Lembretes ao consultor:** a ação automática diária **lembrar** avisa uma vez por link quando a proposta foi enviada há 2 dias e o cliente ainda não a viu, e quando faltam 2 dias para vencer sem aceite (os dois prazos são ajustáveis na configuração) (só se o link foi gerado antes disso). Gerar um link novo avisa de novo.
- **Expiração automática:** a ação automática diária **expirar** marca como *Expirada* a proposta cujo link venceu. Ela roda pelo cron do sistema (modo CLI do GLPI); sem o cron configurado, o link vence no prazo, mas o status só muda quando a ação rodar.
- **Textos e prazos ajustáveis:** em **Configuração > Plug-ins > Propostas**, as seções **Prazos e limites** (dias dos lembretes, validade padrão de modelo novo, dúvidas por proposta a cada 24 horas) e **Textos**: título, descrição, acompanhamentos e solução do chamado; quadro de decisão, botões, declaração do aceite, confirmação da dúvida e aviso de contato da página do cliente; mensagens das páginas de aviso do link (não encontrado, encerrada, expirada, muitas tentativas); vocabulário dos valores ("Proposta comercial", "Investimento", "Implantação", "/mês" etc.). Os campos vêm com o texto em vigor; apagar volta ao padrão. Os marcadores entre chaves (ex.: `{numero}`, `{empresa}`, `{codigo}`) são trocados pelos dados da proposta, e o texto do aceite no chamado tem de manter o `{codigo}`. A declaração que o cliente marcou fica gravada com o aceite e aparece na aba Respostas.
- **Exclusão:** só rascunho, expirada, cancelada e recusada podem ser excluídas; proposta aceita nunca, para não perder a prova do aceite (ela também não pode ser cancelada nem reaberta). **Desinstalar o plugin apaga todas as propostas, aceites e acessos**: faça backup antes.

## O que se ajusta no próprio GLPI

O plugin usa os recursos nativos do GLPI, que já são editáveis pela tela:

- **Ações automáticas** (Configurar > Ações automáticas; `expirar` e `lembrar` no tipo *Proposta*, `limpar` no tipo *Acesso ao link*): frequência, horário ("Executar entre"), liga/desliga e o botão Executar de cada uma, com o log de cada execução.
- **E-mails** (Configurar > Notificações): assunto, corpo e destinatários de cada evento em *Notificações* e *Modelos de notificação*. Os eventos usam o modelo "Propostas"; para um texto diferente por evento, crie outro modelo e troque na notificação. Reinstalar o plugin não sobrescreve o que foi editado.
- **Regras de negócio para chamados** (Administração > Regras): urgência, impacto, SLA, grupo e outros campos do chamado aberto pelo plugin, com critério pela categoria ou pelo título ("Proposta nº").
- **Perfis** (Administração > Perfis, aba Propostas): quem vê, cria, gerencia modelos e vê dados pessoais.
- **Colunas das listas e pesquisas salvas:** pelos botões da própria lista; o plugin só define as colunas iniciais na instalação.
- **Fechamento automático do chamado solucionado** (Administração > Entidades > Valores padrão de chamados): vale quando o encerramento está em "só solucionar". O padrão do GLPI é "Nunca": com ele, os chamados solucionados nunca fecham e se acumulam, e cada mudança de equipe percorre todos eles para acertar os observadores. Ao usar "só solucionar", ligue o fechamento automático.

## Segurança do link público

- **Token:** 32 bytes aleatórios (base64url, 43 caracteres). O banco guarda o SHA-256 do token, usado na busca, e uma cópia cifrada com a chave do GLPI, que permite ao consultor copiar o link de novo.
- **Validade:** o link vale até as 23:59:59 do último dia de validade. Link vencido responde 410, exceto o de proposta aceita, que continua abrindo com o código do aceite; token inexistente ou revogado responde 404.
- **Proteção dos envios:** o GLPI confere o token anti-falsificação (CSRF). Antes de enviar, a página pede um token novo (`/csrf`), para o envio não falhar quando a sessão expira com a página aberta. O limite é de 20 envios por IP (ou rede /64 do IPv6) por hora, contando também os recusados pela validação, e de 5 dúvidas por proposta a cada 24 horas (ajustável em **Configuração > Plug-ins > Propostas**). Os pedidos de apoio da página (`/csrf` e a confirmação de "visto") têm um limite à parte, de 300 por IP por hora. O banco guarda só o hash do IP.
- **Respostas simultâneas:** aceite, dúvida e as ações do consultor travam a proposta no banco, então duas respostas ao mesmo tempo não geram aceite duplo nem aceite numa versão reaberta.
- **Quem vê o link:** só quem pode editar a proposta vê e copia o link; quem só lê vê que ele foi enviado e a validade.
- **CPF:** guardado cifrado, mais uma versão mascarada (`***.456.789-**`). O CPF completo só aparece para quem tem o direito *Ver dados pessoais do cliente*; os outros veem a máscara.
- **Código de verificação:** é o HMAC-SHA256, com a chave secreta do GLPI, de tudo o que o cliente vê e aceita: número, versão, título, datas, condições, itens e totais, empresa (razão social, CNPJ e nome fantasia), solicitante, modo de exibição dos valores, blocos de texto (e a posição de cada um, antes ou depois dos valores), o cargo, quem aceitou (nome, CPF e o momento do aceite) e a declaração que o cliente marcou. Quem só tem acesso ao banco não consegue trocar esses dados nem recalcular o código. A aba Respostas recalcula o código e mostra se ele confere. Só o formato atual (gravado na coluna `hash_formato`) é conferido: os aceites gravados antes da versão 2.0.0 aparecem com um aviso amarelo de formato antigo, sem conferência. Atenção: trocar a chave do GLPI (`glpi:security:change_key`) faz **todos** os aceites aparecerem como "não confere"; guarde a chave antiga junto com o backup.
- **Cabeçalhos:** a página envia `X-Robots-Tag: noindex`, `Cache-Control: no-store`, `Referrer-Policy: no-referrer` e `X-Frame-Options: DENY`.

## Expor só o link público

O GLPI pode ficar só na rede interna. Para o cliente abrir o link de fora, crie no Nginx um `server` para o endereço externo que libere **apenas** as rotas públicas do plugin. Depois informe esse endereço em **Configuração > Plug-ins > Propostas**. Exemplo:

```nginx
# No bloco http: até 10 pedidos por segundo por IP nas rotas públicas.
limit_req_zone $binary_remote_addr zone=propostas:1m rate=10r/s;

# No bloco http: o token é a única senha do link; o log grava o endereço com *** no lugar dele.
map $request_uri $uri_sem_token {
    "~^(/plugins/propostas/p/)[^/?]*(.*)$"  "$1***$2";
    default                                 $request_uri;
}
log_format propostas '$remote_addr - $remote_user [$time_local] "$request_method $uri_sem_token $server_protocol" $status $body_bytes_sent "$http_user_agent"';

server {
    listen 443 ssl;
    server_name propostas.exemplo.com.br;
    # ssl_certificate / ssl_certificate_key do seu certificado

    root /caminho/do/glpi/public;
    # Substitui o log padrão deste server, que gravaria o token.
    access_log /var/log/nginx/propostas.access.log propostas;

    # Todo endereço em /p/ vai ao plugin: o link cortado ao copiar recebe a página "Proposta não encontrada".
    location ^~ /plugins/propostas/p/ {
        # Sem limite, um script que pede tokens inventados ocupa o PHP-FPM do GLPI: o 404 também leva as imagens.
        limit_req zone=propostas burst=20 nodelay;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        # O GLPI roteia pelo caminho que recebe e acha a pasta de instalação pelo SCRIPT_NAME. Sem estas
        # duas linhas, um caminho com ".." que o Nginx resolve para /p/ abriria outras páginas do GLPI,
        # e /plugins/propostas/p/index.php abriria a tela de login dele.
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param REQUEST_URI $uri$is_args$args;
        fastcgi_pass unix:/run/php/php-fpm.sock;   # ajuste para o seu PHP-FPM
    }

    location / { return 404; }
}
```

**Token em outros logs:** quando a checagem de CSRF de um envio falha, o GLPI grava o endereço completo, com o token, em `files/_log/access-errors.log`, e o `error_log` do Nginx também traz a linha do pedido em alguns erros (por exemplo, pedido barrado pelo `limit_req`); restrinja o acesso a esses arquivos.

**IP real do cliente:** o exemplo acima entrega a requisição direto ao PHP, então o GLPI vê o IP de quem acessou. Se um proxy em outra máquina repassar as requisições (`proxy_pass`), todo cliente chega com o IP do proxy: o limite de 20 envios por hora passa a valer para todos os clientes juntos, e o aceite grava o IP do proxy. Nesse caso, configure o servidor do GLPI para confiar **só** no proxy e ler o IP do cabeçalho que ele envia. No Nginx do GLPI: `set_real_ip_from <IP do proxy>;` e `real_ip_header X-Forwarded-For;` (e no proxy: `proxy_set_header X-Forwarded-For $remote_addr;`). No Apache: `mod_remoteip` com `RemoteIPHeader X-Forwarded-For` e `RemoteIPInternalProxy <IP do proxy>`. Nunca confie nesse cabeçalho vindo de qualquer origem: o cliente poderia escolher o próprio IP.

Se o endereço externo ficar em branco, os links usam o "URL da aplicação" do GLPI. Em ambientes clonados, confira se esse endereço aponta para o servidor certo.

## Notas para quem mantém o plugin

- **Rotas POST no GLPI 11.0.4:** o `PluginsRouterListener` não passa o método HTTP ao roteador de plugins, então rotas com `methods: ['POST']` nunca casam. As rotas `/aceitar` e `/duvida` não restringem o método, e o controller confere o POST.
- **Testes:** cobrem as classes sem dependência do GLPI (`Calculo`, `Cpf`, `Cnpj`, `Cabecalho`, `Marca`, `Ajustes`, `Visibilidade`, `Equipe` e a leitura dos valores do modelo), em `tests/`. O que depende do banco e da sessão do GLPI (gerar link, aceite, expiração, duplicar) é conferido num GLPI de homologação. Para rodar os testes: `composer install && composer test`.
- **Hash do aceite:** os testes fixam o código de dois exemplos. Mudar o conteúdo de `Calculo::hashValores()` faz os aceites gravados deixarem de conferir.

## Licença

GPL-3.0-or-later. Veja [LICENSE](LICENSE).
