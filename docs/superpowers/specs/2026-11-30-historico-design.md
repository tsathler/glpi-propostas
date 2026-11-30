# Histórico de modificações — design

Data: 2026-11-30.

## Por quê

A supervisão comercial quer saber quem mudou o quê nos modelos, nos blocos de texto e nas propostas, e quem foi o último a modificar cada um. O conteúdo antigo dos textos não é necessário.

## O que muda para quem usa

- **Aba Histórico** (a nativa do GLPI, que o plugin já usa em modelos, blocos e propostas): fica visível só para a supervisão comercial e acima (ex.: Super-Admin). Isso é feito com o direito **"Histórico"** do próprio GLPI, perfil por perfil, sem código. Esse direito vale para o GLPI inteiro (chamados, ativos etc.), e essa troca foi aceita.
- **O histórico passa a registrar o que hoje fica de fora:**
  - Modelo: condições comerciais, aviso prévio e exibição dos valores; inclusão e remoção de blocos de texto no modelo.
  - Bloco de texto: mudança no texto (aparece como alterado; o valor antigo pode vir cortado pelo GLPI, e tudo bem).
  - Proposta: os campos editáveis que ainda não são registrados (a conferir no código).
- **Última modificação:** a ficha do modelo, do bloco e da proposta mostra "Última modificação: Fulano, 30-11-2026 14:32", para todos que veem o item, inclusive quem não vê a aba Histórico. Conta como modificação mudar um item ou um bloco do modelo ou da proposta.

## Metas, não metas, antimetas

- Metas: registro completo das mudanças; aba restrita por perfil; "última modificação" visível na ficha.
- Não metas: guardar ou comparar versões de texto; histórico próprio do plugin; mudar quem vê o histórico de outras partes do GLPI por código.
- Antimeta: uma "última modificação" que diz um nome e o histórico diz outro.

## Abordagens consideradas

1. **Direito "Histórico" do GLPI por perfil** (escolhida pelo usuário): sem código para a aba; o direito é global no GLPI.
2. O plugin decide quem vê a aba nos itens dele: separa do resto do GLPI, mas é código a mais e depende de o GLPI permitir.
3. Histórico próprio do plugin: descartado, repete o nativo.

## Como fica por dentro (decisões do construtor, para conferir)

- **Registro:** o GLPI só registra campos que têm opção de busca. Acrescentar as opções de busca que faltam (`condicoes`, `aviso_previo_dias`, `exibicao` no modelo; `conteudo` no bloco; o que faltar na proposta) e `$dohistory = true` em `ModeloBloco`. Confirmar no staging que a mudança aparece no Histórico.
- **Última modificação:** vem do próprio histórico: a entrada mais recente de `glpi_logs` do item (as mudanças de itens e blocos já são registradas no pai). Sem coluna nova nem migração, e o nome sempre bate com o histórico. Limite: se a limpeza automática de histórico do GLPI apagar as entradas antigas de um item parado, a linha não aparece.
- **Perfis:** a configuração do direito "Histórico" é passo a passo para o usuário (Administração > Perfis), não código. A lista de quais perfis são "supervisão comercial e acima" é do usuário.

## O que fica com quem constrói

- Lugar exato da linha "Última modificação" na ficha e o texto quando não houver histórico.
- Quais campos da proposta ainda não são registrados.
