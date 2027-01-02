# Bancos de dados no MadHive · implementação e próximos passos

[Pesquisa e motores](pesquisa.md) · [Painel, janela e exemplos visuais](interface.md) · [Conexões, adaptadores e diagrama](arquitetura.md)

> [!NOTE]
> **Fases 1 e 2 implementadas.** Consulte [conexões e leitura](conexoes.md) e [catálogo, relações e diagramas](relacoes.md). É possível manter vários servidores MySQL conectados, percorrer registros vinculados, guardar vistas e comparar a estrutura com uma nova leitura. As fases 3 a 7 são propostas de evolução. O estudo visual original inclui simulações dessas próximas etapas.

## Para que serve em uma IDE orientada por IA

A pessoa responsável pelo projeto precisa conferir o que existe, entender a informação usada pelos agentes e avaliar o impacto de uma mudança. Por exemplo, antes de aceitar uma proposta para tornar obrigatório o cliente de um pedido, ela deve conseguir ver a restrição atual, se o campo aceita nulos, quais tabelas o referenciam e, se autorizada, conferir os registros afetados. A estrutura, os dados observados e a proposta de alteração têm origens e permissões distintas.

**Bancos de dados** fica na barra direita, logo abaixo de Git. O painel localiza conexões e objetos. Uma única janela na área de trabalho recebe as tabelas e views em abas. A mesma janela já recebe diagramas e rotinas e, na fase 3, receberá consultas. O MadEditor continua responsável por arquivos e diferenças textuais. [Ver a proposta de distribuição](interface.md).

Quatro decisões mantêm o piloto pequeno e preservam o caminho de evolução.

1. Cadastrar conexões independentes na conta do usuário e permitir vinculá-las a vários projetos. A pessoa também pode inspecionar conexões pessoais sem projeto ativo. O vínculo não compartilha a senha com o projeto, outra pessoa ou um agente.
2. Começar por **MySQL Community 9.7.x** em uma instância descartável, alinhada à família do [ambiente documentado](../../../docs/mysql-local.md). Homologar também 8.4 LTS antes de declarar suporte. O [levantamento](pesquisa.md#quais-motores-priorizar) explica a sequência dos demais motores.
3. Entregar a inspeção visual e as relações cedo. A primeira grade usa consultas geradas pela aplicação. O console para escrever SQL vem depois que limites e cancelamento puderem ser verificados.
4. Usar um modelo de esquema independente da tela desde a primeira entrega. O mesmo componente poderá receber um esquema observado ou um modelo de planejamento. A autorização para consultar dados permanece separada.

### Exemplo de revisão de uma proposta da IA

Um agente sugere tornar `pedidos.cliente_id` obrigatório. A ferramenta deve permitir que a pessoa verifique o fundamento dessa proposta mesmo antes de o agente ter qualquer acesso ao banco.

| Quando | O que a pessoa consegue conferir | Como isso afeta a decisão |
| --- | --- | --- |
| Fase 1 | Nulidade, chave atual e filtro por valores nulos, quando a leitura de linhas for permitida | Um pedido sem cliente já exige uma regra de negócio para tratar os registros existentes. Uma página sem nulos não comprova a ausência deles no banco |
| Fases 2 e 3 | Relações declaradas, objetos fora do recorte e uma consulta autorizada que verifica a existência de exceções | Registrar em qual ambiente e instante a evidência foi obtida. Bloqueio de acesso ou limite de execução deixa a verificação inconclusiva |
| Fase 6 | Modelo proposto, alteração de nulidade, tratamento dos registros e migração gerada | Revisar a diferença e exigir nova validação dos dados antes da aplicação |
| Fase 7 | Quais metadados ou resultados o agente recebeu e quais operações solicitou | Permitir elaborar a proposta com o mínimo de contexto e autorização independente para executá-la |

## Ordem programável

Os números abaixo indicam dependências e ordem de entrega. Cada fase termina com uma demonstração verificável. Uma fase posterior pode ser adiada sem impedir o uso das anteriores.

| Fase | Entrega visível | Condição para começar |
| --- | --- | --- |
| 1 | Múltiplas conexões MySQL, árvore, estrutura e grade de leitura | Dois servidores descartáveis e contas de teste |
| 2 | Relações navegáveis, inspeção avançada e diagrama por engenharia reversa | Catálogo normalizado e identidades estáveis de 1 |
| 3 | Console SQL de leitura, planos, histórico e exportação limitada | Proteções e limites de 1. Pode começar em paralelo com 2 |
| 4 | Outros motores, por adaptador, e compatibilidade declarada por recurso | Contratos de 1 a 3 exercitados com MySQL |
| 5 | Alterações de registros, transações e transferência de dados | Grade estável e execução controlada de 3. Iniciar por MySQL sem esperar todos os motores |
| 6 | Modelagem, comparação de esquemas e migrações revisáveis | Modelo e diagrama de 2, dialetos de 4 e revisão de mudanças de 5 |
| 7 | Operação avançada e uso controlado por agentes | Cada comando depende do suporte e das permissões já validados |

### Fase 1 · Múltiplas conexões MySQL e leitura

**01. Preparar o laboratório.** Criar uma base de demonstração `loja` com `clientes`, `pedidos`, `itens_pedido`, `produtos` e uma view. Incluir uma tabela vazia, uma sem chave, uma chave composta, valores nulos, decimais e texto Unicode. Separar um segundo esquema com uma tabela homônima. Testar com uma conta de leitura restrita e outra sem acesso ao segundo esquema. Manter as credenciais fora dos exemplos e do Git.

**02. Criar a fronteira de acesso.** Resolver a identidade da conta, a autorização de destino e o perfil no servidor. Implementar somente o adaptador MySQL, com operações de teste, inspeção e página de dados. Disponibilizar os [contratos de leitura](arquitetura.md) para testes com respostas simuladas. Nenhuma API recebe um comando SQL livre nesta fase.

**03. Cadastrar e testar.** Criar, duplicar sem senha, alterar, testar, conectar, vincular, desvincular, desconectar e remover perfis pessoais independentes. Aceitar vários servidores e ambientes simultaneamente, inclusive no mesmo projeto. Mostrar nome, ambiente, motor, host, porta, banco opcional, usuário, senha solicitada ao conectar ou credencial protegida e opções TLS. Validar o destino antes da tentativa. Informar motor, versão e acesso ao catálogo. Permitir listar esquemas sem banco inicial.

**04. Integrar a navegação.** Registrar o ícone na barra direita, abrir a árvore por demanda, atualizar apenas o ramo necessário e buscar por nome com escopo explícito. Exibir conexão, esquemas visíveis, tabelas, views, colunas, índices e chaves. Distinguir ausência de objetos, metadados indisponíveis e falta de acesso. Ocultar os esquemas internos por padrão.

**05. Abrir o objeto.** Uma janela por sessão com abas por objeto. **Estrutura** abre primeiro com colunas, tipo nativo, nulidade, padrão, comentários, chaves, índices e definição disponível. **Dados** busca a primeira página apenas ao ser escolhida, com ordenação por chave, filtro simples, inspeção de valor e limite. Não executar contagem exata automaticamente. Preservar posição e seleção por aba.

**06. Validar o conjunto.** Ensaiar servidor indisponível, credencial inválida, certificado recusado, troca rápida de conexão, retorno tardio, perda de acesso e fechamento da sessão. Conferir ausência de segredos em respostas e registros. Testar desktop, painel estreito, celular, teclado, toque e ambos os temas.

**Aceite.** Cadastrar duas conexões sem projeto, vinculá-las ao mesmo projeto e abrir `loja.pedidos` em desenvolvimento e homologação. Conferir valores diferentes para a mesma chave. O mesmo objeto reativa a aba. Dois homônimos em esquemas ou servidores diferentes permanecem distintos. Desconectar um servidor mantém o outro e suas abas. Usuário sem permissão não acessa o segundo esquema pela API. Nenhum dado é buscado ao abrir a estrutura. Uma tabela com um milhão de registros entrega uma página limitada sem carregar a tabela inteira ou iniciar `COUNT(*)`. O banco do próprio MadHive permanece fora do teste.

### Fase 2 · Entender o modelo e percorrer os dados

**07. Completar o catálogo.** Inspecionar índices compostos e expressões, colunas geradas, regras de integridade, checks, dependências de views, gatilhos, rotinas, eventos, particionamento e propriedades do mecanismo quando disponíveis. Adicionar favoritos pessoais, recentes, filtros por tipo e busca de coluna em todo o esquema. Tornar explícitas as informações parciais.

**08. Navegar por relação.** Em `pedidos.cliente_id`, abrir o cliente correspondente. No sentido inverso, listar os pedidos daquele cliente. Exibir o detalhe em uma divisão opcional, com histórico de retorno. Suportar chave composta, alvo ausente, nulo, relação circular, outra base e destino não autorizado. Ampliar a grade com filtros combinados, ordenação múltipla, colunas fixas e ficha vertical.

**09. Gerar o diagrama.** Importar apenas metadados. Disponibilizar tabela e vizinhança imediata, seleção de objetos ou esquema inteiro. Mostrar as colunas que fazem parte de cada ligação, cardinalidade comprovada, PK, FK, unicidade e ações de atualização e exclusão. Oferecer diagrama e lista equivalente. Permitir reorganizar, buscar, ocultar campos, fixar posições, salvar vistas e exportar Mermaid ou SVG sanitizado.

**10. Guardar uma versão da estrutura.** Sob ação explícita, produzir um retrato com origem, versão, data, filtro e lacunas. Comparar com nova leitura sem perder o arranjo da pessoa. Separar a permissão para guardar ou exportar metadados da permissão de olhar a árvore.

**Aceite.** Partir de um pedido, encontrar cliente e itens e voltar à mesma linha. Desenhar uma FK composta uma única vez, com todos os pares na ordem correta. Em esquema com mil tabelas, começar pelo entorno e expandir por demanda. Reabrir uma vista depois de adicionar uma coluna à base de teste e reconhecer a alteração sem executar DDL.

### Fase 3 · Consultar e conferir resultados

**11. Abrir uma aba SQL.** Compartilhar editor, atalhos e realce do MadEditor. Selecionar destino explícito, gerar uma consulta a partir da tabela, inserir nomes qualificados, completar objetos visíveis e abrir ou salvar um arquivo `.sql` quando houver projeto. Abrir um arquivo nunca o executa.

**12. Executar com limites.** Começar com uma única instrução de leitura reconhecida, sob o cursor ou selecionada, e parâmetros tipados. Restringir construção, credencial e sessão conforme a [política do console](arquitetura.md#console-e-sessões). Disponibilizar andamento, cancelamento real ou indicação de interrupção limitada, erros com posição, tempo, truncamento e destino. A execução de roteiros completos fica para uma fase posterior.

**13. Revisar e reutilizar.** Mostrar resultados, mensagens e plano estimado conforme o motor. Comparar o texto executado com o texto atual. Salvar consultas favoritas sob escolha explícita. Guardar por padrão apenas histórico operacional sem valores. Exportar a página ou seleção para CSV e JSON com prévia, mascaramento e limite. Avaliar exportação de todo o filtro como tarefa em segundo plano.

**Aceite.** Editar a consulta A, executar e inspecionar o resultado enquanto outra aba consulta B. Mudar a seleção do painel não redireciona A. Interromper uma consulta lenta não interrompe B. Uma tentativa de escrita, segundo comando ou operação de arquivo é recusada antes da execução. Não enviar valores sensíveis ao histórico ou ao Chat.

### Fase 4 · Validar a independência do motor

**14. Homologar por capacidade.** Repetir a suíte de leitura no MySQL 8.4, depois introduzir PostgreSQL, SQLite e MariaDB, liberando cada adaptador individualmente. A seguir, priorizar SQL Server Express ou Oracle Free conforme projetos reais. Cada adaptador declara as versões e capacidades de leitura, planejamento e escrita que passaram nos testes.

**15. Comprovar a portabilidade.** Em PostgreSQL, testar nomes iguais em esquemas distintos. Em SQLite, preservar o arquivo original e impedir criação ou anexação indireta. Em MariaDB, detectar corretamente a família e as opções do servidor. Testar palavras reservadas, caixa, datas, decimais, NULL, binários e paginação. Uma instalação sem o driver opcional continua abrindo MySQL.

**Aceite.** Navegar de uma conexão MySQL a uma PostgreSQL sem recarregar a IDE. A janela reutiliza os componentes. A hierarquia e o SQL refletem o novo motor. Uma capacidade indisponível tem justificativa e não é executável pelo servidor.

### Fase 5 · Alterar registros com revisão

**16. Preparar alterações.** Habilitar escrita por conexão e política explícita, inicialmente MySQL em desenvolvimento. Editar, inserir, duplicar e excluir na grade. Diferenciar NULL, vazio e padrão do servidor. Destacar campos alterados. Exibir SQL parametrizado, quantidade e destino antes de enviar. Impedir atualização de linha sem identificação inequívoca ou com conflito de versão.

**17. Aplicar com controle.** Começar por lote atômico em uma requisição quando o motor permitir. Oferecer transação manual somente depois de garantir uma sessão física dedicada, expiração e reversão. Separar confirmar, reverter, descartar rascunho e fechar. Mostrar o estado sem depender da cor. Permitir SQL de escrita apenas em modo próprio com permissões adicionais.

**18. Transferir.** Assistente de CSV e JSON com mapeamento, codificação, separador, tipos, amostra, tratamento de duplicados, rejeitados e controle de lotes. Adicionar cópia entre origens autorizadas depois de validar transformação, limites e destino. Tratar exportação integral e BLOBs como operações com limites próprios.

**Aceite.** Dois usuários alteram o mesmo registro. O segundo recebe a diferença e conserva seu rascunho. Um erro no meio de um lote transacional reverte o conjunto. Uma queda após o envio exige reconciliação antes de repetir. Exportar respeita as colunas e linhas autorizadas.

### Fase 6 · Planejar o banco e revisar migrações

**19. Reutilizar o componente de diagrama.** Abrir um modelo vazio ou derivar um modelo proposto do retrato de inspeção. Criar tabelas, campos, índices, relações e regras. Validar tipos, nomes e chaves. Conservar decisões, comentários e autoria. Permitir vínculo explícito a uma definição do projeto.

**20. Comparar e gerar.** Mostrar modelo desejado, estado observado e diferenças. Pedir confirmação de renomeações ambíguas, ordenar dependências, separar riscos de perda de dados e gerar scripts por dialeto. Revisar o DDL em uma aba de comparação do MadEditor. Salvar a migração no projeto e usar o Git já existente.

**21. Aplicar somente quando aprovado.** Começar pela geração do arquivo. A execução exige uma etapa própria, ambiente de teste, revalidação do esquema, privilégio específico e plano de recuperação. Bloquear aplicação quando faltar visibilidade dos objetos afetados. Não prometer reversão universal de DDL.

**Aceite.** Planejar `pedidos.observacao`, conferir o diagrama, revisar o arquivo de migração e provar que o banco permaneceu intacto. Uma alteração concorrente no esquema invalida a prévia de aplicação.

### Fase 7 · Operação e agentes conforme a necessidade

**22. Inspecionar a operação.** Expor sessões, consultas demoradas, bloqueios, tamanho e estatísticas. Separar observação de encerramento de sessão. Acrescentar planos detalhados, comparação de custo e diagnósticos quando disponíveis. Conexões via túnel SSH, bastião ou certificados de cliente dependem da política da instalação.

**23. Administrar por módulos opcionais.** Priorizar conforme demanda as rotinas, eventos, usuários, papéis e concessões, execução de roteiros, backup e restauração com utilitários oficiais. Validar compatibilidade, progresso, autorização e recuperação em destino separado antes de liberar uma tarefa administrativa.

**24. Disponibilizar operações aos agentes.** Começar por uma seleção de metadados revisada pelo usuário. Depois, permitir propostas de consulta ou modelo com origem e escopo registrados. A política de cada projeto decide se um agente pode solicitar execução, com qual identidade e quais resultados podem sair do ambiente. Cada ampliação exige ensaios e autorização próprios.

**Aceite.** Uma conta com leitura de catálogo continua incapaz de ler linhas, encerrar sessões ou executar uma migração pela API de agentes. A IDE mostra o conteúdo que seria compartilhado e a origem da proposta. Desativar a automação preserva todos os fluxos manuais autorizados.

## Critério para mudar a prioridade

Se o uso imediato for investigar uma base já existente, concluir as fases 1 e 2 primeiro. Se um projeto precisar testar consultas com frequência, antecipar 3 logo após 1. Se surgir uma segunda família de banco, trazer sua homologação para depois da leitura básica e liberar as capacidades seguintes à medida que passarem nos testes. O desenho físico de um banco futuro pode avançar sem habilitar escrita em qualquer ambiente.
