# MadHive · Documentação do projeto

Comece pelo [roadmap do MadHive](roadmap.md) para acompanhar a evolução da software house, da entrevista à entrega e manutenção do produto. O [guia da aplicação](../aplicacao/docs/index.md) explica como executar o sistema, abrir a [Base de Conhecimento](repertorios/README.md) e consultar a Hexa no [Chat](../aplicacao/docs/chat.md).

> [!IMPORTANT]
> O [registro de navegação](discovery/registro-de-navegacao.md) distingue as avaliações de cada grupo ou vínculo do estado da resposta compartilhada. A síntese das duas fases de Discovery virá após a definição do mapa de preenchimento. A [auditoria da Constituição](discovery/auditoria-cobertura-constituicao.md) registra os cenários de reavaliação e emenda. A adaptação da Flora e o [treinamento com Abel](curadoria/workflow-do-tutor.md) ficam para depois dessa definição.

**Nomenclatura.** MadHive designa o software e seus serviços programáticos. Os [IDs dos especialistas](execucao-de-especialistas.md#identidade-dos-especialistas) combinam nome e função. Flora conduz a entrevista de Discovery Briefing. Hexa cuida da Base de Conhecimento. Melvin representa o cliente nas simulações. Abel é o Tutor de Especialistas. Favo será o Diretor de Operações, responsável por encaminhar solicitações.

## Decisões e propostas

| Assunto | Onde consultar |
| --- | --- |
| Operação da software house, projetos novos e sistemas assumidos | [Análise inicial e divisão de responsabilidades](analise-inicial.md) |
| Coordenação, limites do Favo e migração dos especialistas por demanda | [Favo, Diretor de Operações](favo.md) |
| Curadoria corporativa, responsabilidades, contrato e integração | [Hexa, Curadora de Conhecimento](hexa.md) |
| Validar dependências, entender ciclos e planejar propostas da Hexa no Chat e consultas por MCP | [Validação da Base de Conhecimento](curadoria/validacao-da-base.md) |
| Comparar os cartões com a entrevista, a síntese e o documento do Sapient e acompanhar as correções | [Auditoria de cobertura do Briefing](discovery/auditoria-cobertura-briefing.md) |
| Acompanhar a análise da segunda skill de Discovery e classificar cada conhecimento por fase | [Constituição no Sapient e no MadHive](discovery/analise-constituicao.md) |
| Conferir como as respostas sustentam os princípios, as seções e a governança do documento | [Auditoria de cobertura da Constituição](discovery/auditoria-cobertura-constituicao.md) |
| Retomar a coleta e a conservação de informações ao especificar cada funcionalidade | [Minimização de dados por funcionalidade](especificacao/minimizacao-de-dados.md) |
| Consultar os campos, os estados e a origem de cada resposta do projeto | [Arquivos de resposta dos cartões](discovery/rascunhos-de-respostas.md) |
| Distinguir decisões persistidas de informações calculadas no mapa de preenchimento | [Registro de navegação do projeto](discovery/registro-de-navegacao.md) |
| Distinguir Briefing, Constituição, Especificação e Planejamento e filtrar a árvore de cartões | [Fases do SDD e navegação dos cartões](repertorios/fases-da-navegacao.md) |
| Conduzir o Briefing e a Constituição | [Discovery](discovery/README.md) e [roteiro da Flora](discovery/roteiro-flora.md) |
| Selecionar cartões para cada chamada e acompanhar a cobertura | [Descoberta progressiva](repertorios/descoberta-progressiva.md) |
| Encaminhar observações de cobertura em fluxo independente | [Curadoria assíncrona](curadoria/cobertura-da-entrevista.md) |
| Ensaiar a entrevista com Melvin e avaliar resultados | [Laboratório](curadoria/laboratorio.md) e [homologação da Flora](curadoria/homologacao-flora.md) |
| Definir metas, testar sem regressões e incorporar expectativas ao especialista | [Evolução dos especialistas](curadoria/evolucao-dos-especialistas.md) |
| Quem indexa, quem consulta e como medir a recuperação de cartões | [Busca híbrida e acesso dos especialistas](repertorios/busca-hibrida.md) |
| Consultar a Hexa, revisar cartões, responder perguntas e retomar o histórico | [Chat corporativo](../aplicacao/docs/chat.md) |
| Área de trabalho, janelas por projeto, leitura e revisão de cartões na conversa | [IDE de projeto](ide-de-projeto.md) |
| Aplicação web, execução em segundo plano e armazenamento das pausas | [Arquitetura em PHP](backend-php.md), [preparo do MySQL 9](mysql-local.md) e [operação da aplicação](../aplicacao/docs/index.md) |
| Acesso remoto, conta inicial, entrada e encerramento da sessão | [Decisão sobre o acesso remoto](backend-php.md#acesso-remoto) e [acesso ao MadHive](../aplicacao/docs/index.md#conta-e-login) |
| Menu de sistema e projeto, seletor e capturas por dispositivo | [Área de trabalho](../aplicacao/docs/navegacao.md) |
| Conhecimento da empresa, perguntas dos especialistas e padrões de interface | [Cartões de definição](repertorios/navegador-corporativo.md) e [Iconografia](../aplicacao/docs/iconografia.md) |
| Cadastro de projetos, pastas do servidor e configuração do Codex CLI | [Janelas de Projetos e Executor](../aplicacao/docs/configuracoes.md) |
| Temas claro e escuro, escalas e tokens visuais | [Aparência da aplicação](../aplicacao/docs/aparencia.md) |
| Disponibilidade de ações e mensagens de validação | [Regras da interface](../aplicacao/docs/regras-da-interface.md) |
| Trocas entre Favo e especialistas, consultas e perguntas pendentes | [Conversas e referência do Onmyōji](conversas.md) |
| Catálogo corporativo, formulários HTML, cálculos e prévias interativas | [Blocos de conversa](blocos-de-conversa.md) e [lógica local](blocos-de-conversa.md#lógica-local-do-bloco) |
| Como publicar perguntas, agrupar respostas e entregá-las ao especialista | [Contrato de mensagens 0.1](conversas/contrato.md), [exemplo da calculadora](conversas/calculadora.aparencia.json) e [schema experimental](../definitions/schemas/chat.schema.json) |
| Evolução do contrato de mensagens ao criador no BigHeads e adoção pelos consumidores | [Blocos em `needs_creator`](conversas/bigheads.md) e [saída proposta do Discovery](conversas/discovery.needs-creator.json) |
| Escopo para o fork, parâmetros de integração e critérios de aceite | [Tarefa para o BigHeads](conversas/entrega-bigheads.md) |
| Distribuição nativa pelo Composer e compatibilidade com o executor Python | [Proposta para o BigHeads em PHP](conversas/executor-php.md) e [12 casos de validação](conversas/executor-php.casos.json) |
| Ponto único de chamada ao BigHeads, retomadas e adaptadores de IA | [Execução de especialistas no MadHive](execucao-de-especialistas.md) |
| Quando uma intenção se resolve na conversa ou gera trabalho para a equipe | [Da intenção à entrega](intencoes.md) |
| Documentação autônoma dos produtos e revisão de decisões relacionadas | [Artefatos](artefatos.md) |
| Componentes, bibliotecas e ferramentas reutilizáveis | [Produtos internos](produtos-internos.md) |
| Entender a divisão entre cartões, instruções e orquestração | [Separação do conhecimento](curadoria/separacao-do-conhecimento.md) |
| Calibrar o Tutor e reproduzir a aula de responsabilidades da Flora | [Abel, Tutor de Especialistas](curadoria/abel.md) |
| Executar a suíte da Flora com Abel e inspecionar os sinais de cobertura | [Aula da Flora](curadoria/aula-flora.md) |
| Planejar o treinamento de um especialista por vez | [Abel e o treinamento individual](curadoria/workflow-do-tutor.md) |
| Planejar a interface de treinamento | [Academia de Especialistas](curadoria/academia-de-especialistas.md) |
