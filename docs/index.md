# MadHive · Documentação do projeto

Para retomar a definição do MadHive, comece pelo [Briefing em andamento](../mh-docs/discovery/madhive.json). Os registros `confirmed` identificam decisões do fundador. Os registros `pending` guardam perguntas em aberto e eventuais hipóteses. O Briefing ainda tem cobertura parcial.

Para discutir a próxima entrega, consulte o [roadmap de conversas e Discovery](roadmap.md). A proposta começa por revisar o cartão **Prioridades** do próprio MadHive e distingue a área de trabalho atual, o piloto da calculadora e as próximas integrações.

## Decisões e propostas

| Assunto | Onde consultar |
| --- | --- |
| Operação da software house, projetos novos e sistemas assumidos | [Análise inicial e divisão de responsabilidades](analise-inicial.md) |
| Coordenação, limites do Favo e migração dos especialistas por demanda | [Favo, Diretor de Operações](favo.md) |
| Área de trabalho, janelas por projeto, leitura e revisão de cartões na conversa | [IDE de projeto](ide-de-projeto.md) e [guia do protótipo](../prototipos/docs/index.md) |
| Aplicação web, execução em segundo plano e armazenamento das pausas | [Arquitetura em PHP](backend-php.md), [preparo do MySQL 9](mysql-local.md) e [operação da aplicação](../aplicacao/docs/index.md) |
| Acesso remoto, conta inicial, entrada e encerramento da sessão | [Decisão sobre o acesso remoto](backend-php.md#acesso-remoto) e [acesso ao MadHive](../aplicacao/docs/index.md#conta-e-login) |
| Menu de sistema e projeto, seletor e capturas por dispositivo | [Área de trabalho](../aplicacao/docs/navegacao.md) |
| Cadastro de projetos, pastas do servidor e configuração do Codex CLI | [Janelas de Projetos e Executor](../aplicacao/docs/configuracoes.md) |
| Temas claro e escuro, escalas e tokens visuais | [Aparência da aplicação](../aplicacao/docs/aparencia.md) |
| Disponibilidade de ações e mensagens de validação | [Regras da interface](../aplicacao/docs/regras-da-interface.md) |
| Trocas entre Favo e especialistas, consultas e perguntas pendentes | [Conversas e referência do Onmyōji](conversas.md) e [demonstração](../prototipos/index.html#conversas) |
| Catálogo corporativo, formulários HTML, cálculos e prévias interativas | [Blocos de conversa](blocos-de-conversa.md) e [lógica local](blocos-de-conversa.md#lógica-local-do-bloco) |
| Como publicar perguntas, agrupar respostas e entregá-las ao especialista | [Contrato de mensagens 0.1](conversas/contrato.md), [exemplo da calculadora](conversas/calculadora.aparencia.json) e [schema experimental](../definitions/schemas/chat.schema.json) |
| Evolução do contrato de mensagens ao criador no BigHeads e adoção pelos consumidores | [Blocos em `needs_creator`](conversas/bigheads.md) e [saída proposta do Discovery](conversas/discovery.needs-creator.json) |
| Escopo para o fork, parâmetros de integração e critérios de aceite | [Tarefa para o BigHeads](conversas/entrega-bigheads.md) |
| Distribuição nativa pelo Composer e compatibilidade com o executor Python | [Proposta para o BigHeads em PHP](conversas/executor-php.md) e [12 casos de validação](conversas/executor-php.casos.json) |
| Ponto único de chamada ao BigHeads, retomadas e adaptadores de IA | [Execução de especialistas no MadHive](execucao-de-especialistas.md) |
| Quando uma intenção se resolve na conversa ou gera trabalho para a equipe | [Da intenção à entrega](intencoes.md) |
| Documentação autônoma dos produtos e revisão de decisões relacionadas | [Artefatos](artefatos.md) |
| Componentes, bibliotecas e ferramentas reutilizáveis | [Produtos internos](produtos-internos.md) |

## Piloto do Discovery Briefing

O [piloto do Discovery](piloto-briefing.md) oferece uma simulação e uma entrevista via Codex com o [primeiro especialista do MadHive](discovery/revisao.md). O [guia da aplicação](../aplicacao/docs/index.md) descreve como iniciar os serviços, [configurar o executor](../aplicacao/docs/index.md#codex-e-discovery) e conferir a proposta no histórico.

| Para entender | Onde consultar |
| --- | --- |
| Como conduzir a entrevista e registrar a cobertura | [Discovery](discovery/README.md) e [contrato do artefato 0.1](discovery/descoberta.schema.json) |
| Como o MadHive valida o JSON do Discovery e retoma uma pergunta | [Contrato em uso no PHP](discovery/revisao.md) e [ensaio anterior em Python](conversas/executor.md) |
| Como estruturar perguntas e selecionar as que cabem em cada contexto | [Cartões e repertórios](repertorios/cartoes.md), [árvore corporativa](repertorios/arvore-corporativa.md) e [definições experimentais 0.2](../definitions/knowledge.json) |
| Como sugerir respostas em bloco, preservando a escolha do usuário | [Fatos e templates de entrevista](repertorios/fatos-e-templates.md) |
| Como aplicar o desenho a um produto com desktop e console | [Simulação da entrevista](repertorios/exemplos/calculadora.simulacao.md) e [Briefing resultante](repertorios/exemplos/calculadora.briefing-completo.md) |

> [!NOTE]
> A calculadora é um exemplo fictício. Suas escolhas de idiomas, RTL e aparência pertencem ao cenário de teste. As decisões sobre a interface do MadHive ficam no próprio Briefing.
