# Cartões de definição

> [!NOTE]
> O catálogo reúne os conhecimentos que a empresa precisa registrar sobre os produtos. Para ler as decisões de um produto específico, selecione o projeto e abra **Artefatos → Especificações → Discovery Briefing**.

## Acesso e organização

Abra **Sistema → Base de Conhecimento → Especificação de software → Cartões de definição**. O [menu Base de Conhecimento](../../aplicacao/docs/navegacao.md#menu) reúne as ferramentas de consulta da empresa. **Configurações** permanece como último item da seção Sistema.

A consulta exige a sessão do MadHive e funciona mesmo sem projeto aberto ou Codex configurado. Minimizar a janela e trocar de projeto preservam a seleção, a pesquisa e os ramos abertos. Fechar e abrir a janela lê novamente as definições do servidor.

Na ficha de um cartão, **Revisar** permite [preparar uma conversa com a Hexa](../../aplicacao/docs/chat.md#revisar-um-cartão). A ficha e a posição na árvore ficam abertas. A ação pertence ao catálogo corporativo. A ficha de origem acessível por **Ver cartão** no Briefing permanece de consulta.

## Navegação atual

A janela abre a [dimensão Visão e Propósito](../../definitions/navigation/vision-purpose.json). Dimensões e grupos abrem na aba **Cartões**, que lista os cartões e subgrupos do nível selecionado. Em [Proposta de valor do produto](../../definitions/cards/vision.value-proposition.json), consulte os exemplos de benefícios e use **Dependências diretas** para voltar a **Função ou propósito do projeto**.

Na aba **Origem**, expanda **Arquivo da dimensão** para consultar o JSON completo da dimensão. Ao navegar para um grupo, **Trecho do grupo** mostra só o objeto desse grupo e seus descendentes. O caminho e a versão no cabeçalho pertencem ao arquivo da dimensão.

O navegador mantém **Visão e Propósito** em primeiro lugar. Em [Usuários e Responsáveis](../../definitions/navigation/users.json), **Atores principais** mostra como registrar vários papéis e suas respectivas atividades em uma única resposta. Em seguida, [Interfaces e Canais](../../definitions/navigation/interfaces-channels.json) apresenta **Canais e plataformas de interação**, [Interfaces e diferenciação funcional](../../definitions/cards/interaction.channel-interfaces.json), **Atores por interface**, **Cobertura das interfaces** e [Conectividade das interfaces](../../definitions/cards/interaction.channel-connectivity.json). A ordem visual da árvore não determina a sequência de perguntas da entrevista.

Nos exemplos do ERP, selecione **Interface** em **Linhas** e **Dispositivo** em **Colunas** para comparar os dois portais no mesmo navegador. O [exemplo de leitura conjunta](../discovery/roteiro-flora.md#exemplo-de-leitura-conjunta) mostra o efeito dessa distinção nas três matrizes.

Na quarta dimensão, [Escopo e Prioridades](../../definitions/navigation/scope-priorities.json), o cartão [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json) apresenta uma linha por funcionalidade. No exemplo financeiro, a emissão de NF-e tem **Entrega posterior confirmada** (`committed-later`) e a gestão multiempresa permanece como **Previsão futura** (`future`). Interprete cada código pela enumeração de seu cartão. Em [Cobertura das interfaces](../../definitions/cards/interaction.channel-coverage.json), `future` representa a disponibilidade confirmada de uma interface em entrega futura.

Na mesma dimensão, [Prioridades em caso de conflito](../../definitions/cards/scope.decision-priorities.json) mostra de uma a cinco prioridades em ordem decrescente de importância. A posição na tabela expressa a precedência. A ficha exibe os rótulos da [enumeração de prioridades](../../definitions/enumerations/product.priorities.json) e preserva o texto das escolhas personalizadas.

A quinta dimensão, [Restrições](../../definitions/navigation/constraints.json), começa por [Custos de operação e distribuição](../../definitions/cards/constraints.operating-cost.json). A aba **Exemplos de avaliação** mostra a resposta **Sim** com uma tabela de limites e exceções e a resposta **Não** para a ausência confirmada de restrições.

Na mesma dimensão, [Restrições técnicas](../../definitions/cards/constraints.technical.json) pertence à Constituição. O cabeçalho apresenta a **Fase** efetiva na posição do cartão e a **Fase padrão** nas dimensões e grupos que a definem ou herdam. A árvore corporativa exibe todas as fases juntas. O [filtro da API](fases-da-navegacao.md#contrato-implementado) seleciona uma fase por vez.

A sexta dimensão, [Contexto Técnico](../../definitions/navigation/technical-context.json), reúne duas definições do Briefing. [Recursos tecnológicos do sistema](../../definitions/cards/technology.resources.json) associa cada recurso à sua finalidade. [Integrações do sistema](../../definitions/cards/technology.integrations.json) associa cada participante externo à interação esperada. Ambas as fichas podem ser abertas pelas dependências diretas de **Restrições técnicas**.

A sétima dimensão, [Qualidade e Padrões](../../definitions/navigation/quality-standards.json), começa com [Dados e informações do sistema](../../definitions/cards/data.categories.json). A tabela nas instruções oferece exemplos para a conversa. Na aba **Exemplos de avaliação**, cada resposta associa **Categoria**, **Conteúdo** e **Finalidade**, inclusive para informações de uso temporário.

Em [Sensibilidade e privacidade dos dados](../../definitions/cards/data.privacy.json), a coluna **Abrangência** distingue partes da mesma categoria quando os cuidados variam. O exemplo dos contatos da loja mostra como comparar o uso de um número público e o de um número pessoal. A seção **Dependências diretas** leva ao cartão que identifica as categorias.

Em [Controle de acesso e autenticação](../../definitions/cards/access.control.json), compare os acessos ao mesmo portal na aba **Exemplos de avaliação**. A coluna **Exige autenticação?** mostra **Não** para o visitante que consulta preços e **Sim** para o comprador que acompanha os próprios pedidos. A ficha distingue três alternativas de aplicabilidade das duas dependências diretas. Nos exemplos do **Portal de resultados**, observe como a mesma resposta muda de avaliação quando a API passa de hipótese a entrega confirmada.

Em [Auditoria e rastreabilidade das operações](../../definitions/cards/audit.operations.json), a aba **Exemplos de avaliação** mostra a tabela **Operações a reconstituir** nas respostas positivas. Compare a alteração de preço com o desconto excepcional para ver por que operações que afetam a mesma venda podem exigir comprovações diferentes. O exemplo do mural de avisos ilustra a dispensa confirmada, sem tabela.

Em [Exigências de conformidade do produto](../../definitions/cards/compliance.requirements.json), compare a homologação de remessas pelo banco e a aprovação interna de pagamentos. A tabela distingue **Origem**, **Abrangência** e **Exigência**. Nos exemplos com resposta **Não**, a justificativa da avaliação distingue a ausência de exigências conhecidas de uma verificação ainda pendente.

Em [Observabilidade e acompanhamento da operação](../../definitions/cards/operation.observability.json), a aba **Exemplos de avaliação** mostra como a mesma atualização de preços gera duas necessidades. O gerente consulta o resultado e o suporte recebe um aviso. Compare as colunas **Quem acompanha** e **Acompanhamento esperado** para identificar quando a informação precisa chegar a cada um.

Em [Desempenho e capacidade de operação](../../definitions/cards/operation.performance.json), compare na aba **Exemplos de avaliação** a consulta no caixa e a importação de preços. As colunas **Carga de referência** e **Resultado esperado** distinguem a simultaneidade no atendimento do volume de um lote que precisa estar disponível antes da abertura.

Em [Acessibilidade do produto](../../definitions/cards/interaction.accessibility.json), o exemplo do portal de inscrições mostra duas necessidades no mesmo **Contexto**. Compare as colunas **Barreira ou exigência** e **Resultado esperado** para distinguir a conclusão da inscrição por teclado do uso com texto ampliado. A ficha também apresenta um extrato destinado a pessoas, produzido por um serviço sem tela própria.

Em [Internacionalização do produto](../../definitions/cards/interaction.internationalization.json), compare o painel da loja com o comprovante do comprador. A coluna **Idiomas** indica o que estará disponível na próxima entrega. A coluna **Preparação** permite registrar a necessidade de acrescentar uma tradução mais tarde. Os exemplos de atendimento por voz e de mostrador numérico distinguem **Direção** inaplicável de conteúdo sem idioma.

Em [Documentação do produto](../../definitions/cards/product.documentation.json), o exemplo da filial reúne dois públicos. Compare o guia de fechamento do operador com o roteiro que o responsável precisa consultar sem internet. A dispensa confirmada na calculadora pessoal aparece como **Não**, sem tabela de materiais.

A oitava dimensão, [Visão de Futuro](../../definitions/navigation/future-outlook.json), começa com [Crescimento previsto de uso e operação](../../definitions/cards/operation.growth.json). Nos exemplos, compare a expansão para 80 lojas condicionada a uma parceria com as duas estimativas de cadastros para seis e doze meses. O traço indica um campo opcional sem valor. A estabilidade confirmada aparece como **Não**, sem tabela de cenários.

Em [Evolução do modelo de oferta do produto](../../definitions/cards/product.offering-evolution.json), compare as duas linhas da calculadora. A versão gratuita pode continuar disponível enquanto os profissionais ganham uma opção paga. O exemplo das clínicas mostra uma assinatura cuja cobrança permanece fora do sistema.

### Abas da ficha de cartão

| Aba | Conteúdo |
| --- | --- |
| Cartão | Objetivo, formato resumido, condições, dependências diretas, instruções, posições na árvore e critérios de suficiência. |
| Exemplos de avaliação | [Respostas de exemplo](cartao-individual.md#exemplos-de-avaliação), classificação e justificativa. |
| Origem | Caminhos e versões dos arquivos, definição completa do cartão e trecho de navegação selecionado. |

Em **Origem**, expanda **Arquivo do cartão** para consultar a definição original, incluindo o formato da resposta em `answer` e os IDs das enumerações compartilhadas. **Referência na árvore** mostra apenas o item `{"card": {...}}` da posição selecionada, com o ID e as condições e instruções declaradas nesse vínculo. Se o cartão aparecer em vários caminhos, cada posição mostra sua própria referência. Os dois blocos começam recolhidos e podem ficar abertos ao mesmo tempo.

As abas ocupam uma única linha. Quando faltar espaço, deslize a faixa horizontalmente para revelar as demais abas. Com foco em uma aba, use as setas esquerda e direita para trocar a seleção e Home ou End para ir aos extremos. Cada cartão abre na aba **Cartão**. **Voltar à ficha anterior** recupera a aba e a posição de leitura.

Nos [exemplos de matriz](exemplos/calculadora.matriz.json), **Linhas** e **Colunas** escolhem os eixos da tabela. Cada outro eixo tem um seletor para fixar um valor. A visualização começa pelos dois últimos eixos e preserva o recorte ao alternar as abas do mesmo cartão. Os títulos dos eixos vêm da resposta e os das células vêm do formato declarado. Se o exemplo estiver incompleto a ponto de impedir a montagem da tabela, o navegador mostra o JSON recebido.

Em **Exemplos de avaliação**, listas de objetos aparecem como tabelas. Expanda a legenda acima da primeira tabela para consultar as descrições das colunas. Campos ausentes aparecem com um traço. Campos extras permanecem visíveis, inclusive em exemplos insuficientes.

O componente `FormattedText` usa o analisador de tokens do Marked e monta apenas os elementos permitidos pela [formatação da ficha](cartao-individual.md#formatação-na-ficha). O Vue recebe texto e elementos explícitos. As referências internas navegam entre fichas. Links externos têm ícone próprio, `target="_blank"` e `rel="noopener noreferrer external"` para preservar a ficha e isolar a página aberta. Em uma PWA instalada, [a plataforma decide](https://web.dev/learn/pwa/windows) se abre outro navegador ou uma janela sobreposta.

### Arquivos e versões

Cada dimensão ocupa um arquivo em `definitions/navigation/<id>.json`. O [schema de navegação](../../definitions/schemas/navigation.schema.json) exige `version` na raiz como inteiro positivo, começando em `1`. Cada item de `children` contém apenas um grupo recursivo ou uma referência de cartão. Os grupos internos e as referências não recebem versão. A ordem do arquivo determina a ordem dos filhos.

A ficha mostra a versão do item selecionado. Em **Origem**, cada arquivo aparece com sua própria versão. Até nova orientação, mantenha as [definições em elaboração na v1](cartao-individual.md#arquivo-e-identidade). A revisão enviada ao chat identifica mudanças de conteúdo mesmo quando o número da versão permanece igual.

A rota autenticada `GET /api/knowledge/navigation` usa `NavigationCatalog` para validar as dimensões e resolver os cartões por ID. Uma referência inválida gera um aviso e preserva o restante do catálogo válido. A revisão considera o conteúdo do cartão, seus caminhos e os IDs, versões e valores das enumerações compartilhadas. Se uma dependência mudar, reabra o cartão antes de enviar a revisão. O adaptador `navigation.ts` compartilha a árvore e a pesquisa com o navegador anterior. A ficha atual é renderizada por `NavigationDetails.vue`.

### Identidade de grupos e vínculos

Cada grupo tem um ID único em toda a árvore corporativa, inclusive entre dimensões e grupos internos. Cada ID de cartão identifica uma única definição e [uma única resposta por projeto](../discovery/rascunhos-de-respostas.md#diretório-das-respostas). Um cartão pode aparecer em vários grupos, uma vez diretamente em cada um, mesmo que as condições ou fases sejam diferentes.

O [índice de navegação](../../aplicacao/app/Knowledge/Service/NavigationIndex.php) calcula a chave de cada vínculo como `<id do grupo imediato>/<id do cartão>`. A dimensão faz o papel de grupo imediato para os cartões da raiz. A barra separa os IDs e a chave existe apenas em memória. Os arquivos de definição e de resposta continuam com seus campos originais.

Por exemplo, se dois grupos fizerem referência ao cartão de identidade visual, os vínculos `interfaces.web/interaction.visual-identity` e `interfaces.desktop/interaction.visual-identity` permitem avaliar cada caminho separadamente. A resposta continua em `mh-docs/cards/interaction.visual-identity.json`.

| Alteração | Efeito no vínculo |
| --- | --- |
| Reordenar itens, editar títulos, condições, dependências ou instruções | Preserva a chave. |
| Mover o grupo inteiro ou inserir outro ancestral acima dele | Preserva as chaves dos cartões do grupo. |
| Transferir o cartão para outro grupo imediato | Cria outro vínculo e preserva a resposta do cartão. |

> [!IMPORTANT]
> Uma chave estável identifica a mesma ocorrência ao longo das revisões. Uma mudança de contexto, inclusive nas condições herdadas, pode exigir nova avaliação. O [validador corporativo](../curadoria/validacao-da-base.md) verifica a unicidade antes do filtro por fase.

### Condições de navegação

A dimensão, cada grupo interno e cada referência de cartão podem declarar `conditions`. Omita o objeto se não houver critérios locais. Para um cartão sempre obrigatório dentro de seu ramo, use `"conditions": { "requiredWhen": true }`.

| Campo | Significado | Padrão local |
| --- | --- | --- |
| `applicableWhen` | O assunto pertence ao escopo do projeto? | `true` |
| `requiredWhen` | É necessário obter essa definição? | `false` |
| `preferredWhen` | É desejável aprofundar essa definição? | `false` |

Cada campo aceita um booleano ou uma lista não vazia de textos. Basta uma alternativa satisfeita. Escreva na mesma frase os requisitos que devem ocorrer juntos. O exemplo a seguir ilustra uma condição de grupo.

```json
{
  "conditions": {
    "applicableWhen": [
      "A resposta de {{card:interaction.channels}} confirmar uma interface de linha de comando.",
      "O produto oferecer uma interface textual interativa em terminal."
    ],
    "preferredWhen": [
      "As definições de {{group:users}} indicarem que os operadores usarão o terminal diariamente."
    ]
  }
}
```

O especialista interpreta as frases com as informações do projeto. Uma alternativa confirmada basta para satisfazer a condição. Se todas forem descartadas, a condição é falsa. Se nenhuma estiver confirmada e alguma continuar em aberto, a condição permanece indeterminada.

O escopo dos grupos delimita os descendentes. Em um caminho aplicável, uma exigência de preenchimento tem precedência sobre uma preferência. Na ausência de ambas, o assunto é opcional. Uma referência sem condições próprias conserva as do caminho. A mesma [definição individual](cartao-individual.md) pode ocupar vários caminhos e aparece uma vez na busca. Descartar um caminho preserva os demais.

O navegador mantém todos os ramos disponíveis para consulta. A indicação **Condicional** sinaliza texto a interpretar. A seção **Condições de navegação** identifica onde cada regra foi declarada. `{{card:id}}` abre a ficha do cartão e `{{group:id}}` aponta para um grupo ou dimensão. Referências sem destino e IDs de grupo ambíguos permanecem visíveis como texto. **Origem** conserva a redação original.

> [!IMPORTANT]
> O MadHive verifica o formato das condições e permite consultar as referências. A interpretação de cada frase cabe ao especialista. A base corporativa não registra decisões de escopo de um projeto.

### Dependências diretas

Na referência de um cartão, `dependsOn` lista os IDs dos cartões cujo conhecimento é necessário antes da investigação dirigida ou da consolidação da resposta naquela posição. Omita o campo quando não houver pré-requisitos. A lista exige IDs distintos, em qualquer ordem. Grupos e definições individuais não recebem esse campo.

Trecho de [Prioridades em caso de conflito](../../definitions/navigation/scope-priorities.json) com as dependências da posição.

```json
{
  "card": {
    "id": "scope.decision-priorities",
    "dependsOn": ["vision.project-purpose", "users.primary-actors", "scope.functional-scope"]
  }
}
```

Cada pré-requisito aplicável precisa de resposta suficiente. Um pré-requisito comprovadamente fora do escopo em todos os caminhos é dispensado. A aplicabilidade indeterminada permanece pendente. O especialista escolhe qual dos cartões disponíveis investigar em seguida. A ordem da árvore e as menções como `{{card:id}}` no texto não criam dependências.

Um cartão compartilhado pode ter pré-requisitos diferentes em cada posição. Basta um caminho aplicável e liberado para investigar a resposta única do projeto. As informações antecipadas pelo cliente podem ser aproveitadas mesmo durante a espera, conforme o [esboço dos rascunhos](../discovery/rascunhos-de-respostas.md).

Na ficha, selecione um nome em **Dependências diretas** para consultar o cartão. **Voltar à ficha anterior** recupera o caminho de origem. A aba **Origem** mostra a lista no JSON daquela posição. A [validação da navegação](../curadoria/validacao-da-base.md) sinaliza dependências quebradas e ciclos. A interpretação das respostas do projeto será tratada na migração da entrevista.

### Instruções de preenchimento

Use `instructions` para orientar como preencher a resposta naquele contexto. A propriedade é opcional na dimensão, em cada grupo e na referência de cartão. Quando presente, deve conter uma lista não vazia de textos preenchidos. As orientações se somam na ordem do caminho, da dimensão até o cartão, preservando a ordem das frases em cada lista. Elas independem da presença de `conditions`.

A ficha identifica a origem das orientações e permite abrir as referências `{{card:id}}` e `{{group:id}}`. Ao mudar de caminho, o navegador exibe somente as instruções desse caminho. A resposta do projeto continua única por cartão. Se houver várias posições, as orientações devem ser compatíveis.

Escreva cada instrução diretamente para quem preenche o cartão, com verbos como **investigue**, **selecione** e **registre**. Identifique separadamente as falas de exemplo dirigidas ao cliente. Em **Recursos tecnológicos do sistema**, uma única instrução reúne uma tabela de exemplos. As linhas contextualizam a conversa e permitem selecionar apenas os aspectos úteis ao produto.

Em [Interfaces e Canais](../../definitions/navigation/interfaces-channels.json), as instruções de [Atores por interface](../../definitions/cards/interaction.channel-actors.json) indicam de onde vêm os papéis e como identificar cada interface pelo canal e pelo nome. O cartão descreve o conhecimento esperado, os critérios de suficiência e o formato da matriz. Procedimentos de manutenção de outras respostas ficam fora das instruções de preenchimento.

## Consulta da estrutura anterior

O catálogo anterior preserva seus módulos e só incorpora cartões individuais referenciados pelo índice antigo. Novos cartões como `users.primary-actors` ficam na navegação atual.

**Consultar estrutura anterior** carrega o catálogo anterior sob demanda, sem a ação **Revisar**. Use **Voltar à estrutura atual** para sair da consulta. A rota `GET /api/knowledge` e a ficha `KnowledgeDetails.vue` permanecem separadas. As imagens e os vínculos descritos a seguir documentam a estrutura anterior.

![Árvore de conhecimento no celular, tablet e desktop](../../aplicacao/docs/conhecimento/inicio.png)

A vista **Árvore** segue a ordem do [índice corporativo](../../definitions/knowledge.json), das dimensões e de seus filhos. Em **Visão e Propósito**, a ficha **Função ou propósito do projeto** mostra a cobertura obrigatória do Discovery Briefing em **Condições e vínculos**. A seta expande ou recolhe o ramo. Selecione o nome para ler o resumo da dimensão, conhecer um grupo ou consultar a ficha de um cartão.

A vista **Todos os cartões** apresenta o catálogo em ordem alfabética, com uma linha por definição. Inclui módulos que ainda não têm posição em uma dimensão. O [repertório de um trabalho](../../definitions/repertoires/discovery-briefing.json) seleciona apenas parte desses cartões. Seus vínculos aparecem na ficha e preservam a organização da árvore corporativa.

Use **Ctrl+K** ou **⌘K** na janela ativa para pesquisar por título, identificador ou texto da pergunta. A [busca](../../aplicacao/docs/conhecimento/pesquisa.png) ignora acentos e maiúsculas e também encontra os grupos. Use as setas verticais para percorrer as entradas, as horizontais para expandir ou recolher e Enter para selecionar.

Em uma janela com ao menos 680 px de largura, árvore e conteúdo têm rolagem independente. Com menos espaço, a [árvore ocupa a janela](../../aplicacao/docs/conhecimento/celular-arvore.png). O comando **Voltar à árvore** recupera a navegação. A trilha da ficha leva aos ancestrais. **Voltar à ficha anterior** recupera a posição de leitura após seguir um vínculo.

## Explorar uma ficha

Abra **Interação humana → Operação direta → Terminal → Modo de uso do terminal**. A pergunta e suas alternativas vêm do [módulo de terminal](../../definitions/cards/terminal-modes.json). Os links para menus interativos e comandos seguem as condições da [dimensão](../../definitions/dimensions/human-interaction.json). É possível percorrer os dois caminhos sem responder à pergunta ou alterar qualquer arquivo.

![Pergunta e alternativas ligadas a ramos do terminal](../../aplicacao/docs/conhecimento/cartao.png)

- **Aprofundamento e suficiência** reúne perguntas complementares, exemplos suficientes e insuficientes e a recomendação do autor, quando disponível.
- **Condições e vínculos** mostra o escopo e as condições herdadas ao longo do caminho. Inclui os vínculos com trabalhos, destinos declarados, revisões relacionadas e exemplos de respostas disponíveis para a definição. Os [templates](fatos-e-templates.md) são sugestões.
- **Origem** mostra o módulo, as versões, os caminhos relativos e os trechos JSON pertinentes.

### Como ler os vínculos de Canais

Abra **Interação humana → Canais → Condições e vínculos**. O cartão se aplica ao produto inteiro. **Trabalho** identifica o Discovery Briefing e a versão do repertório usado na entrevista. **Especialista** identifica quem conduz esse trabalho. **Módulo** indica a coleção que fornece a pergunta.

O repertório combina suas definições gerais com as particularidades do cartão. Em Canais, a prioridade alta orienta quando abordar a pergunta. A cobertura obrigatória indica que a entrevista deve esclarecer o assunto. O responsável pelo produto e os documentos aprovados são fontes aceitas. **Tipo de artefato** identifica o documento e a versão do esquema. **Destino no artefato** aponta para `/topics/channels`, onde a decisão será registrada.

![Vínculos do cartão Canais nas três larguras](../../aplicacao/docs/conhecimento/canais.png)

No celular, o [Voltar do sistema](../../aplicacao/docs/navegacao.md#voltar-e-retomar-a-aplicação) percorre os vínculos na ordem inversa e retorna à navegação.

### Exemplos para conferência

| Busca | O que conferir |
| --- | --- |
| `ui.recovery` | [Correção após erro](../../aplicacao/docs/conhecimento/catalogo.png) aparece uma vez no catálogo. Alterne entre Desktop, Menus interativos e Comandos e argumentos para conferir as condições de cada posição. |
| `tui.ascii-mark` | Em [Condições e vínculos](../../aplicacao/docs/conhecimento/condicoes.png), acompanhe o caminho até a marca textual e volte à pergunta que determina o modo do terminal. |
| `language.rtl` | [Direção de escrita](../../aplicacao/docs/conhecimento/vinculos.png) mostra o destino da decisão no Discovery e o template de traduções futuras do desktop. |
| `operation.constraints` | A ficha de Restrições informa **Sem posição na árvore**. A pergunta continua disponível no catálogo e no repertório. |

## Integração e validação

A rota autenticada `GET /api/knowledge` entrega índice de versão, dimensões, módulos corporativos, repertórios, templates e avisos. O [serviço PHP](../../aplicacao/app/Knowledge/Service/KnowledgeCatalog.php) lê os arquivos em [definitions/](../../definitions/) e verifica os contratos e as referências. A consulta não recebe caminhos do navegador, não abre diretórios de projetos e não chama agentes. Extensões específicas de um projeto ficam fora do catálogo geral.

O [índice da interface](../../aplicacao/resources/js/knowledge/catalog.ts) distingue a definição identificada pelo ID do cartão de suas ocorrências, identificadas pelo caminho da dimensão até a folha. A janela calcula contagens e relações a partir da resposta. Na primeira entrega são 34 cartões em 22 módulos, dos quais 20 ocupam 24 posições em 9 grupos da dimensão Interação humana. As quatro posições adicionais vêm da repetição de `ui.coverage` e `ui.recovery` em três superfícies.

> [!IMPORTANT]
> Se o índice for ilegível ou incompatível, a API responde HTTP 422 e a janela permite repetir a consulta. Falhas locais resultam em avisos com a origem do problema. O serviço omite vínculos ambíguos e conserva os dados que podem ser consultados.

A [suíte PHP](../../aplicacao/tests/Feature/KnowledgeTest.php) verifica leitura e recuperação de falhas. Os [testes da árvore](../../aplicacao/tests/Unit/knowledgeCatalog.test.mjs) e os [testes de navegador](../../aplicacao/tests/Browser/knowledge.test.mjs) usam as definições reais. Consulte os [comandos de validação](../../aplicacao/docs/index.md#verificar-a-instalação).

## Capturas por dispositivo

| Estado | Celular | Tablet | Desktop |
| --- | --- | --- | --- |
| Abertura | [Celular](../../aplicacao/docs/conhecimento/celular-inicio.png) | [Tablet](../../aplicacao/docs/conhecimento/tablet-inicio.png) | [Desktop](../../aplicacao/docs/conhecimento/desktop-inicio.png) |
| Ficha do terminal | [Celular](../../aplicacao/docs/conhecimento/celular-cartao.png) | [Tablet](../../aplicacao/docs/conhecimento/tablet-cartao.png) | [Desktop](../../aplicacao/docs/conhecimento/desktop-cartao.png) |
| Tema escuro | [Celular](../../aplicacao/docs/conhecimento/celular-escuro.png) | [Tablet](../../aplicacao/docs/conhecimento/tablet-escuro.png) | [Desktop](../../aplicacao/docs/conhecimento/desktop-escuro.png) |
| Catálogo completo | [Celular](../../aplicacao/docs/conhecimento/celular-catalogo.png) | [Tablet](../../aplicacao/docs/conhecimento/tablet-catalogo.png) | [Desktop](../../aplicacao/docs/conhecimento/desktop-catalogo.png) |
| Condições herdadas | [Celular](../../aplicacao/docs/conhecimento/celular-condicoes.png) | [Tablet](../../aplicacao/docs/conhecimento/tablet-condicoes.png) | [Desktop](../../aplicacao/docs/conhecimento/desktop-condicoes.png) |
