# MadHive e a operação da software house

> [!NOTE]
> Estudo inicial para discussão. Os exemplos de serviços, papéis e critérios de aceite são propostas. A seção [Base verificada](#base-verificada) descreve o que já existe nos dois projetos. Para a proposta mais recente sobre a localização dos especialistas adaptados e suas definições, consulte [Cartões e navegador de repertórios](repertorios/cartoes.md).

Uma empresa nos pede uma consulta de pedidos pelo número. Podemos criar o produto, assumir um sistema que já oferece a consulta ou corrigir uma falha em um projeto que acompanhamos. O que muda entre os três casos é o conhecimento disponível, o trabalho autorizado e a evidência necessária para entregar.

**A proposta é organizar o MadHive em torno das demandas de cada produto.** O produto preserva decisões e histórico. Cada demanda identifica a mudança solicitada, os responsáveis, as execuções do The Last Fool (TLF) e as evidências que justificam o aceite.

Antes de iniciar um processo, o responsável verifica [se a intenção exige uma nova demanda](intencoes.md#quando-abrir-uma-demanda) ou pode ser atendida na própria conversa ou em um trabalho já aberto.

## Responsabilidades

| Quem | Responsabilidade | Exemplo |
| --- | --- | --- |
| MadHive | Definir serviços, tipos de produto, critérios de seleção da equipe, prioridades e regras de aceite. Manter os especialistas adaptados e acompanhar a carteira de projetos. | Determinar que a consulta envolve uma tela e uma API, com verificação de ambas. |
| BigHeads | Manter o catálogo de origem dos especialistas e os contratos dos trabalhos que sabem executar. | O mesmo especialista pode criar e revisar documentação OpenAPI em trabalhos distintos. |
| The Last Fool | Cadastrar projetos, executar workflows, validar dados, aplicar transições, guardar decisões e permitir retomadas. | Entregar ao executor a tarefa indicada pelo revisor e autorizada pelo criador. |
| Projeto do produto | Manter fontes, documentação, testes e demais entregáveis sob as regras daquele projeto. | Preservar o contrato da consulta e os testes de regressão na versão entregue. |

[Favo, Diretor de Operações da MadHive](favo.md), é o contato inicial para coordenação. A [IDE de projeto](ide-de-projeto.md) também permite falar diretamente com os especialistas. O MadHive controla as autorizações e efetua os disparos. A equipe responsável produz e avalia as entregas.

## Como compor a equipe

O cadastro de um tipo de software deve responder **o que muda no processo e no aceite quando fazemos esse produto?** Quatro informações permitem selecionar os trabalhos sem duplicar equipes para cada combinação.

| Informação | Exemplo | O que determina |
| --- | --- | --- |
| Tipo de produto e componentes | Sistema de gestão com aplicação web e API REST | Contratos, interfaces, padrões e verificações aplicáveis. |
| Forma de entrada | Desenvolvimento do zero ou incorporação de sistema existente | Descoberta inicial ou levantamento de fontes, restrições e divergências. |
| Demanda atual | Nova funcionalidade, alteração de regra, defeito ou manutenção técnica | Processo e tamanho do trabalho. Um sistema assumido também pode receber uma funcionalidade nova. |
| Contexto técnico | Linguagens, frameworks, repositórios e ambientes | Qualificação necessária para produzir, testar e revisar cada componente. |

O processo indica a responsabilidade de cada etapa. A equipe é a seleção de pares `especialista + trabalho` habilitados para cumpri-la. `production` e `audit` são categorias de **trabalho** no BigHeads. Se uma entrega exigir revisão independente, o MadHive deve verificar também quem produziu e quem revisou. Mudar a categoria, por si só, não garante independência.

### Exemplo de seleção por demanda

| Pedido | Trabalhos disponíveis nos dois catálogos | Evidência esperada para o aceite |
| --- | --- | --- |
| Alterar somente a tela de consulta | `planning-interface-design` quando aplicável, `implementation-execute-task` e `audit-interaction-standards` | Estados de carregamento, resultado vazio e erro verificados na interface. |
| Alterar também a resposta da API | Reutilizar o planejamento, implementar e testar a mudança. Incluir `create-openapi` ou `review-openapi` conforme a documentação existente. | Respostas da API conferidas contra o contrato e comportamento da tela verificado com os novos dados. |
| Corrigir uma consulta que deixou de encontrar pedidos | `implementation-bugfix` para investigar ou corrigir. Havendo tarefa vinculada, `implementation-execute-task` e `implementation-review-task` para sincronizar e revisar o backlog. | Caso reproduzido, correção demonstrada e teste de regressão identificado. |

Essas combinações ilustram a seleção de trabalhos. O workflow ainda precisa definir entradas, aprovações e o destino de cada resultado. Se o executor já delega uma auditoria obrigatória, o processo deve aproveitar o parecer obtido.

## Duas entradas para o mesmo processo de entrega

| Etapa | Consulta criada do zero | Consulta em sistema que assumimos |
| --- | --- | --- |
| Conhecer | Identificar usuários, finalidade, restrições e regras com o responsável pelo produto. | Inventariar repositórios, ambientes e dependências. Selecionar a consulta como primeiro recorte e confrontar código, testes e documentação. |
| Decidir | Definir o resultado para pedido encontrado, inexistente e sem permissão de acesso. | Se a documentação promete uma resposta e a aplicação devolve outra, registrar a divergência e decidir qual comportamento preservar. |
| Preparar | Especificar, esclarecer dúvidas, planejar contrato e interface, criar e analisar o backlog. | Reutilizar artefatos válidos, documentar as decisões e gerar tarefas apenas para as lacunas confirmadas. Preservar o código na fase documental. |
| Entregar | Implementar as tarefas autorizadas e verificar os cenários definidos. | Confirmar o que já funciona, aplicar as mudanças autorizadas e comprovar que o comportamento preservado continua válido. |

O BigHeads oferece desenvolvimento orientado por especificações (SDD). Para uma funcionalidade nova, os trabalhos de descoberta, especificação e planejamento podem alimentar o backlog. A triagem de `specification-specify` permite encaminhar um defeito ou ajuste pontual para uma rota menor e pede ao criador que confirme a escolha.

Em sistemas existentes, `adopt-sdd` já coordena outros especialistas por capacidade. No piloto, o TLF poderia chamar esse trabalho com `phase = documentation` e receber o registro, os artefatos e as pendências. A partir do backlog conferido, o TLF conduziria a execução autorizada. Assim fica claro onde termina a delegação interna da adoção e quem controla a implementação.

> [!IMPORTANT]
> A instância pode terminar enquanto a demanda continua aberta. No modelo `revisao-de-backlog`, o SDD 11 revisa, o criador autoriza uma tarefa, o SDD 10 executa e uma tarefa concluída volta à revisão. O fluxo também termina sem recomendação ou com `task_partial` ou `task_blocked`. Nesses casos, o MadHive deve conservar a pendência, seu motivo e o próximo responsável.

Para aceitar a consulta, a proposta é relacionar cada cenário ao resultado observado, à versão testada e ao parecer do revisor. O responsável pelo aceite deve conseguir identificar o que falta, inclusive quando todas as instâncias já terminaram.

## Base verificada

| Catálogo lido pelo TLF | Especialistas | Produção | Auditoria | Total de trabalhos |
| --- | ---: | ---: | ---: | ---: |
| BigHeads local, revisão `4d30f60` | 17 | 17 | 7 | 24 |
| Submódulo configurado no TLF, revisão `3baa95e` | 17 | 16 | 5 | 21 |

Dos 17 especialistas, dois apoiam a criação e a manutenção do próprio catálogo, 12 cobrem as etapas numeradas do SDD, dois tratam de adoção e padrões de interação e um cuida de documentação de APIs REST. O executor de tarefas é generalista. Não há trabalhos dedicados à gestão da carteira, à seleção da equipe por tecnologia ou à implantação e operação do produto. A publicação OpenAPI disponibiliza a documentação da API.

O BigHeads local está sete commits à frente do submódulo. Oferece ainda `specification-revise`, `change-impact` e `implementation-conformance`. A última auditoria compara regras e evidências disponíveis em leitura, sem executar testes. O TLF reconheceu cada catálogo separadamente. Ao simular as duas raízes juntas, a descoberta rejeitou todos os 17 IDs por duplicidade.

O TLF foi analisado na árvore local baseada em `d534427`, com alterações ainda sem commit, inclusive o único modelo global encontrado, `workflows/revisao-de-backlog.py`. A verificação `install.py --strict` e 12 testes de catálogo, backlog e relatórios passaram com o submódulo configurado. O modelo também passou na validação com o catálogo local isolado. As verificações usaram contratos e respostas controladas, sem execução real de especialistas.

### Integração a considerar no piloto

- **Processos.** O TLF aceita modelos globais e workflows locais de projeto. Para manter os processos da empresa no MadHive, podemos versionar as definições aqui e validá-las e cadastrá-las no TLF pela CLI ou API. A instalação atual não descobre automaticamente uma pasta de workflows do MadHive.
- **Histórico.** Uma demanda pode envolver várias instâncias. Guardar os identificadores de projeto e instância e as revisões do workflow, do catálogo e do produto. O TLF fixa o workflow na instância e revalida os especialistas instalados a cada chamada.
- **Execução.** Começar com uma escrita por vez no mesmo diretório de trabalho. O TLF protege cada instância individualmente e permite instâncias concorrentes. Para o piloto local, a CLI dispensa a exposição do portal, que ainda opera sem autenticação administrativa.
- **Documentação.** Os especialistas SDD usam caminhos sob `docs-tlf/` no produto. Ao adaptá-los ao MadHive, ajustar os contratos de leitura e escrita para que os artefatos do produto fiquem em subpastas de `mh-docs/`.

### Referências nos repositórios

| Projeto | Onde conferir |
| --- | --- |
| BigHeads | `docs/specialist-structure.md`, `catalog/TLF/tlf-sdd-project-adoption/references/adopt-sdd.md` e `references/sdd-workflow.md` do mesmo especialista. |
| The Last Fool | `docs/architecture.md`, `docs/projects.md`, `docs/specialists.md`, `docs/workflows/modelos-tlf.md` e `workflows/revisao-de-backlog.py`. |

## Primeiro uso na própria software house

O escopo inicial reúne sistemas de gestão, aplicativos, sites, APIs e automações. A [primeira missão de Favo](favo.md#primeiras-missões) é mobilizar a equipe para a [descoberta estruturada do próprio MadHive](discovery/README.md). Sistemas de gestão servem como primeiro exemplo para comparar o desenvolvimento do zero com a incorporação de um sistema existente.

A empresa também desenvolve [produtos internos reutilizáveis](produtos-internos.md). Uma necessidade de um projeto pode originar um componente, uma biblioteca ou uma ferramenta com equipe, documentação, versões e consumidores próprios.
