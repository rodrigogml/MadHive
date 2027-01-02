# Bancos de dados · painel e janela de trabalho

[Plano por fases](index.md) · [Inspeção das ferramentas](pesquisa.md) · [Contratos e modelo de esquema](arquitetura.md)

> [!NOTE]
> Consulte as capturas de [conexões simultâneas](conexoes.md) e de [navegação e diagramas](relacoes.md). As imagens abaixo pertencem ao estudo original. Elas combinam as fases 1 a 3 para avaliar a distribuição do espaço. A simulação apresenta uma aba de tabela por vez, uma consulta fixa e o resumo de uma conexão.

## Onde cada ação acontece

O ícone de banco abre o explorador no [painel de ferramentas](../navegacao.md#painel-de-ferramentas), abaixo de Git. Uma ação que precisa de largura abre ou reativa **uma única janela Bancos de dados**. Minimizar mantém suas abas. Trocar para Arquivos ou para o Chat mantém a janela disponível na barra de tarefas.

| Ação | Entrada no painel | Destino na área de trabalho |
| --- | --- | --- |
| Acessar um servidor | Conexões pessoais e vinculadas ao projeto, ambiente, conectar, desconectar, testar e abrir cadastro | Ficha do perfil da conta. Vinculação opcional ao projeto em ação separada |
| Localizar um objeto | Pesquisa por nome no escopo escolhido, favoritos, recentes, esquemas, pastas de objetos, colunas e indicadores de chave | Aba por objeto qualificado. Estrutura, restrições, referências, propriedades, DDL e dados |
| Conferir um valor | Abrir dados pelo menu da tabela | Grade paginada, filtros, ordenação, ficha do registro, inspetor de valor longo e vínculos |
| Entender relações | Abrir diagrama da tabela, seleção ou esquema | Desenho interativo, lista de relações e vistas salvas. A ficha mostra os pares de colunas e as regras da FK |
| Consultar | Nova consulta no destino escolhido ou gerar a partir de um objeto | Aba SQL com editor, parâmetros, resultados, mensagens, plano, histórico e exportação |
| Trabalhar com arquivo | Usar Arquivos ou enviar uma consulta ao MadEditor | MadEditor guarda o texto de arquivos `.sql` e exibe diferenças de scripts. A janela de banco controla a execução |
| Editar ou transferir mais adiante | Atalho contextual quando permitido | Alterações pendentes, prévia, importação, transferência e confirmação com destino explícito |
| Revisar uma proposta de agente | Mostrar quais objetos foram selecionados | Prévia do contexto a compartilhar, modelo proposto e diferenças contra o observado. A decisão fica com a pessoa autorizada |

## Desktop e tablet

![Janela da loja com a grade de pedidos, seus vínculos com clientes e o painel fixado à direita](painel.png)

A imagem mostra **Dados** após a escolha da pessoa. A abertura normal começa em **Estrutura**, sem buscar registros. Em uma primeira visita a `loja.pedidos`, deve ser possível identificar `cliente_id`, o tipo, a nulidade e a chave que aponta para `clientes.id`, mesmo com acesso apenas ao catálogo.

- **Painel fixado.** Preservar a regra atual de 30% da largura visível, incluindo a barra de ícones, mínimo de 240 px, até o ajuste manual. Manter uma árvore única. A barra curta reúne Conexão, SQL e Diagrama à medida que estiverem disponíveis. Ações específicas ficam no menu do objeto, também acessível por teclado.
- **Painel sobreposto.** Abrir uma tabela devolve o foco à janela e recolhe o painel. O comando “Revelar no painel” recupera o caminho, a rolagem e a seleção. O botão de fixação existente continua disponível na aplicação.
- **Árvore.** A seta expande ou recolhe. Clique seleciona. Duplo clique ou Enter abre uma aba. A troca de destino limpa o conteúdo do ramo substituído e exibe carregamento local. Se a consulta falhar, mostrar a causa e “Tentar novamente”. Preservar outros ramos e ignorar respostas do destino anterior.
- **Abas.** Abrir o mesmo objeto recupera a aba. Distinguir homônimos pelo perfil, banco e esquema. Consultas independentes recebem abas distintas. Dentro da aba de tabela, trocar entre Estrutura e Dados mantém filtros, ordenação e posição. Ao seguir `cliente_id = 21`, mostrar a linha correspondente com retorno ao pedido, sem perder o trabalho anterior.
- **Destino.** Manter nome da conexão, ambiente, banco, esquema quando aplicável e modo de acesso disponíveis na própria janela. Mostrar “Produção” por escrito quando for o caso. Um caminho longo permanece em linha única e abre a hierarquia ao acionar as reticências ou o título.
- **Espaço.** Reservar a largura da janela para o conteúdo ativo. Mostrar o registro ou valor em uma divisão recolhível. Manter cabeçalho da grade visível e restringir a rolagem horizontal à grade. Colunas de resultado homônimas conservam sua posição e origem.

## Cadastro da conexão

![Resumo do perfil de exemplo com motor, destino, autenticação e transporte](conexao.png)

O resumo acima é a vista de conferência de um perfil. Ao criar, abrir um formulário da conta com os [campos e validações](arquitetura.md#cadastro-em-duas-etapas). Usar o mesmo formulário quando a pessoa vier das configurações da conta ou do botão Conexão. Trazer as opções básicas primeiro e as específicas do motor quando necessárias.

1. Informar apelido, ambiente, motor, servidor, porta, usuário, autenticação e banco inicial opcional no MySQL. Mostrar que o endereço é resolvido pelo servidor do MadHive.
2. Usar **Testar conexão**. Mostrar separadamente destino, autenticação, proteção do transporte, versão encontrada e visibilidade de metadados. Distinguir driver ausente, certificado recusado e falta de privilégios.
3. Salvar o perfil pessoal. Oferecer **Vincular ao projeto** como ação opcional. Permitir restringir a árvore aos esquemas de interesse sem atribuir privilégios adicionais.
4. Retornar à conexão selecionada. Apresentar a árvore por demanda. Uma senha armazenada nunca é exibida no resumo.

## Diagrama e inspeção

![Diagrama de clientes, pedidos, produtos e itens, com PK, FK e três relações declaradas](diagrama.png)

A primeira versão do diagrama nasce da inspeção. A imagem simplifica as ligações entre tabelas para discutir o espaço. Na implementação, cada extremidade deve indicar os campos participantes e sua cardinalidade conhecida. A relação entre `pedidos` e `itens_pedido` pode ser lida pelo teclado e em uma lista textual.

- Clicar no cabeçalho abre a estrutura. Selecionar uma relação realça os pares de campos e revela as regras de atualização e exclusão.
- Começar pela tabela e seus vizinhos em esquemas grandes. O usuário pode acrescentar e ocultar objetos, organizar posições e salvar recortes como “Vendas” ou “Estoque”.
- Mostrar a origem do modelo, o instante da leitura e eventuais lacunas. Propostas e hipóteses aparecem em camada identificada. Arrastar uma tabela muda somente a vista.
- Na etapa de projeto, **Criar modelo a partir desta estrutura** gera uma cópia de trabalho. O mesmo componente passa a permitir modelagem, comparação e revisão conforme o [contrato do modelo](arquitetura.md#modelo-relacional-reutilizável).

## Console e celular

![No desktop, painel fixo ao lado do console e resultado na parte inferior da janela](consulta.png)

O console ocupa a parte superior da aba. Abaixo ficam os resultados, as mensagens e o plano, com separador ajustável no desktop. O exemplo simula a seleção dos pedidos pagos. A versão executável deve mostrar destino e limite antes da execução, a ação de cancelar durante a espera e a quantidade efetivamente recebida depois. Se o texto for alterado, o resultado anterior continua identificado pelo comando que o gerou.

![Em tela estreita, consulta de pedidos pagos e resultado na mesma janela, com acesso a Objetos](celular.png)

No celular, **Ferramentas → Bancos de dados** ocupa a largura disponível. Um toque no nome abre o objeto e devolve a janela ao primeiro plano. **Objetos** reabre a árvore na última posição. A seta, o X da ferramenta ou Voltar recuperam a janela e o foco anterior. Em largura reduzida, oferecer a ficha vertical do registro e a lista de relações. Com o teclado virtual aberto, manter destino e ação de execução acessíveis.

Usar os mesmos componentes e manter o estado fora da disposição visual. Mudar de largura ou orientação conserva a aba, a seleção, a consulta e a posição de leitura. Uma segunda execução exige ação explícita. Ao trocar o projeto ou revogar acesso, invalidar os resultados privados do contexto anterior.

## Convenções e integração com o MadHive

Adotar as [regras da interface](../regras-da-interface.md). Informar a versão com o prefixo v. Manter campos fora da barra de ações. Explicar uma operação indisponível e indicar como resolver quando for possível.

| Ponto existente | Como aproveitar |
| --- | --- |
| [Registro das ferramentas](../../resources/js/workspace/workspaceTools.ts), [área de trabalho](../../resources/js/Workspace.vue) e [Voltar](../../resources/js/workspace/useWorkspaceBack.ts) | Seguir os padrões de ferramenta, janela única, foco, minimização e retorno. A janela recebe uma entrada na barra de tarefas independentemente da quantidade de abas |
| [Abas de documentos](../../resources/js/documents/DocumentTabs.vue) e [indicador de alterações](../../resources/js/iconography/IconWithChanges.vue) | Reaproveitar o comportamento visual das abas com identidade própria dos objetos. Indicar rascunhos na aba, janela e ferramenta. Exibir transação aberta separadamente. Fechar uma aba com edição pendente exige decidir seu destino |
| [Editor de código](../../resources/js/documents/SourceEditor.vue) e [barra de comandos](../../resources/js/documents/EditorCommandBar.vue) | Compartilhar a superfície CodeMirror e avaliar [suporte SQL por dialeto](https://github.com/codemirror/lang-sql). Comandos contextuais à esquerda e de visualização à direita. “Enviar ao console” copia o texto, exige destino explícito e aguarda a execução |
| [Prévia de SQLite](../../app/Project/Service/ProjectSqlitePreview.php) | Conservar a inspeção do catálogo ao abrir um arquivo. Oferecer “Abrir em Bancos de dados” separadamente quando o adaptador de arquivo estiver homologado |

Sugerir cilindro para a ferramenta, grade para tabela, chave para PK, elo para FK, triângulo para executar, quadrado para interromper e nós conectados para o diagrama. Usar o catálogo de ícones do MadHive. Fornecer nome acessível, dica em foco ou ao passar o ponteiro e toque longo que revela a dica e suprime o comando ao soltar. Sinalizar por texto estados como conexão perdida, leitura parcial e alterações pendentes.

**Ensaio de aprovação visual.** Abrir a loja, expandir pedidos e seguir a referência para o cliente. Voltar ao pedido, abrir o diagrama, consultar os pedidos pagos e alternar para o Chat. Retomar a janela, reduzir a largura e retornar à árvore. Conferir o foco por teclado, o toque, os temas claro e escuro e a permanência do destino da consulta. A implementação também precisa comprovar as permissões e os limites de cada [fase](index.md#ordem-programável).
