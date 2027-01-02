# Execução de especialistas no MadHive

> [!IMPORTANT]
> Toda execução de especialista na aplicação, inclusive uma retomada, passa por [SpecialistExecutor](../aplicacao/app/Execution/Service/SpecialistExecutor.php). Esse serviço concentra a criação e as chamadas de `BigHeadsExecutor` da biblioteca PHP oficial do BigHeads (`bigheads/executor`).

## Identidade dos especialistas

Um pacote próprio do MadHive usa `mh-<nome>-<função>`. O nome permite reconhecer a pessoa. A função permite descobrir o que ela faz antes de conhecer a equipe. Nos IDs usamos minúsculas, sem acentos, com hífens e a função em inglês, seguindo os identificadores dos trabalhos. O nome exibido continua em `specialist.name`.

| Especialista | Responsabilidade | ID do pacote |
| --- | --- | --- |
| Hexa | Curadora de Conhecimento | `mh-hexa-knowledge-curator` |
| Melvin | Simulador de Cliente | `mh-melvin-client-simulator` |
| [Flora](discovery/README.md) | Entrevistadora de Requisitos | `mh-flora-sdd-discovery-briefing` |
| [Abel](curadoria/abel.md) | Tutor de Especialistas | `mh-abel-tutor` |
| [Favo](favo.md) | Diretor de Operações | `mh-favo-operations-director` (previsto) |

Flora conduz a descoberta inicial e propõe revisões do Briefing. O nome remete às flores que as abelhas visitam para coletar recursos. Os IDs de trabalhos, como `discovery-briefing` e `assess-interview`, são independentes do nome de quem os executa. Pacotes externos mantêm a identidade de origem.

> [!IMPORTANT]
> Uma mudança de ID exige atualizar diretório, manifesto, instruções, referências no MadHive e registros persistidos. Concluir chamadas e pausas em aberto com o pacote original antes da troca, inclusive no laboratório. O BigHeads vincula a retomada à identidade e ao diretório que iniciaram a chamada. Recompilar o cliente e reiniciar os trabalhadores da fila para carregar os novos IDs.

## O que existe hoje

O [Melvin](../specialists/testing/mh-melvin-client-simulator/specialist.md) integra o catálogo de testes. O [laboratório de entrevistas](curadoria/laboratorio.md) chama o mesmo executor por um script PHP, sem registro no chat ou dependência do TLF. A separação permite substituir a condução do ensaio por um workflow no futuro e conservar os contratos do especialista.

O [Chat corporativo](conversas.md#chat-no-painel-de-ferramentas) atende consultas à [Hexa](hexa.md) sem exigir um projeto aberto. O [trabalho da fila](../aplicacao/app/Conversation/Jobs/ExecuteChatTurn.php) recupera o turno pelo recibo. O [serviço da Hexa](../aplicacao/app/Knowledge/Service/HexaService.php) fornece a referência de curadoria como instrução confiável. Uma nova consulta pode incluir o contexto público dos últimos oito turnos da mesma conversa, até 12 mil caracteres de texto anterior. Esse limite preserva o histórico completo no banco.

Mesmo com um projeto aberto, a Hexa trabalha em `Work/`, em leitura. O MadHive entrega os [arquivos selecionados pelo usuário](../aplicacao/docs/chat.md#anexar-arquivos-do-projeto) sem abrir acesso ao diretório do projeto. Ao [revisar um cartão](../aplicacao/docs/chat.md#revisar-um-cartão), a aplicação acrescenta à entrada do trabalho `focus`, `revision` e `resources` resolvidos no servidor. O recorte inclui o cartão e suas posições na árvore com as condições e os vínculos. Pausas e retomadas conservam a mesma seleção de evidências.

Somente uma revisão com essas evidências admite `change_proposed`. O serviço confere a revisão de origem, o alvo único, a ação `revise`, o tipo `card`, o alcance `corporate` e os identificadores citados em cada item. O [Chat](../aplicacao/docs/chat.md#comparar-e-decidir) permite comparar o objetivo do cartão com a orientação recebida, pedir ajustes ou registrar uma recusa.

### Configuração de cada conversa

No Chat, o primeiro turno registra os [padrões de conversa com especialistas](../aplicacao/docs/configuracoes.md#padrões-de-conversa-com-especialistas) vigentes. As próximas mensagens usam esse registro. O serviço revalida a disponibilidade da instalação ao preparar cada chamada. Configurações específicas de um especialista poderão ter precedência ao iniciar outra conversa. Operações internas, como geração de título, poderão ter padrões próprios.

A pasta de trabalho explícita do projeto tem precedência. Para chamadas sem uma pasta definida, use `config('madhive.workspace')`, que aponta para [Work](../Work/) na raiz do MadHive. Essa pasta contém apenas arquivos de trabalho descartáveis. Os artefatos do projeto permanecem em `mh-docs/`.

O [adaptador de conversas Codex](../aplicacao/app/Codex/Service/CodexConversationBackend.php) atende os especialistas do MadHive. Ele usa `CodexCli` do BigHeads por padrão. Para os parâmetros [`service_tier` e `model_reasoning_summary`](https://developers.openai.com/codex/config-reference/), ainda ausentes em `ExecutorConfig`, ou para restringir a saída de uma consulta à Hexa, implementa `ExecutionBackend` e reutiliza o comando e os eventos da biblioteca.

Em `mh-hexa-knowledge-curator / curate-knowledge`, sem o conjunto `focus`, `revision` e `resources` na entrada atual, o adaptador remove somente a conclusão `change_proposed` da cópia temporária do esquema enviada ao CLI. Uma revisão mencionada no histórico pode estar obsoleta. A consulta admite recomendações em `summary`, esclarecimentos e os demais estados do contrato. A seleção de blocos feita pelo BigHeads e a validação da resposta continuam em vigor. Uma revisão com o recorte completo conserva a possibilidade de proposta.

Ao atualizar o BigHeads ou o contrato da Hexa, execute os [testes do adaptador](../aplicacao/tests/Unit/CodexConversationBackendTest.php). Eles verificam o esquema entregue ao processo, inclusive sem opções adicionais do modelo. O adaptador depende do formato de `result.anyOf` e do arquivo indicado por `--output-schema`.

O adaptador separa o resultado validado da atividade pública opcional. O histórico pode incluir comentários, tipos de operação e resumos explicitamente públicos fornecidos pelo CLI. Os comandos, resultados das ferramentas e raciocínio privado ficam fora do histórico exibido.

> [!IMPORTANT]
> Ao acrescentar opções no Windows, o [transporte do MadHive](../aplicacao/app/Codex/Service/WindowsCodexProcess.php) entrega o vetor de argumentos diretamente ao processo. O caminho via Symfony Process passa pelo `cmd.exe` e pode perder o valor de `-c developer_instructions` em uma revisão de cartão. A falha ocorre antes da resposta da especialista. Manter o vetor preserva as instruções de curadoria, o esquema e as opções seguintes.

A entrada, os eventos JSON por linha e a saída de erro usam arquivos distintos no diretório temporário da chamada. O consumidor recompõe linhas partidas, inclusive no meio de um caractere UTF-8. O adaptador remove esses três arquivos ao terminar, também em caso de falha, cancelamento ou tempo esgotado. O [teste de regressão](../aplicacao/tests/Unit/CodexConversationBackendTest.php) reproduz a chamada longa com um executável de teste, sem rede ou consumo do Codex.

## Divisão de responsabilidades

| Responsável | Função |
| --- | --- |
| Janela **Configurações → Geral → Executor** | Gerenciar a instalação e as preferências do executor. O diagnóstico pode consultar o ambiente sem iniciar um turno. |
| Conversa ou workflow | Indicar o contexto corporativo ou o projeto de origem, o especialista, o trabalho, as entradas e as capacidades do canal. Interpretar o resultado conforme a finalidade do trabalho. |
| Serviço de execução do MadHive | Resolver a configuração do turno, selecionar o adaptador e concentrar a criação e as chamadas de `BigHeadsExecutor`. Entregar ao consumidor o resultado validado, incluindo os blocos e a eventual continuação. |
| Adaptador da IA | Traduzir as preferências para a configuração e o transporte do BigHeads. No Codex CLI, isso inclui o executável, o modelo, o esforço de raciocínio e o tempo limite. |
| Executor do BigHeads | Resolver o pacote, preparar a chamada, acionar o transporte e validar o resultado segundo o [contrato do especialista](conversas/bigheads.md). |

Para integrar outra IA, concentre suas opções e particularidades de chamada no adaptador correspondente. Reutilize o transporte da biblioteca quando disponível, como `CodexCli`. Um novo transporte pode implementar `ExecutionBackend`. Assim, os serviços de domínio continuam solicitando o mesmo trabalho sem montar comandos específicos da IA.

## Pausas e retomadas

Na [entrevista iterativa do laboratório](curadoria/laboratorio.md#entrevista-iterativa), o trabalho `plan-briefing-round` devolve `completed / round_planned` com os achados, lacunas e a ordem sugerida. O MadHive avalia o resultado do planejamento para selecionar a próxima ação. Uma prioridade indicada no plano não cria uma resposta nem altera a exigência de um cartão.

O trabalho `discovery-briefing` retoma a sessão original com `creatorResponse`. As perguntas usam os blocos de `needs_creator` do BigHeads. A síntese entrega `revision_proposed`.

Quando a Hexa pede esclarecimentos com `needs_creator`, o Chat exibe os [blocos de texto e pergunta](../aplicacao/app/Execution/Service/CreatorQuestion.php). A fila registra a continuação privada cifrada no servidor. A resposta do criador retoma a mesma execução. Se a pausa vier sem identificador de sessão, a Hexa pode recuperar a pergunta original e a resposta pelo contrato de reconstrução do BigHeads. O serviço confere o trabalho, as instruções e as permissões originais antes de retomar.

Um `continue` pede uma nova chamada sem resposta humana. A fila do Chat admite até duas retomadas técnicas por recibo. Cada uma tem seu próprio tempo de execução. Os estados `completed` e `failed` encerram o trabalho. Uma interrupção com entrega incerta exige conferência antes de uma nova tentativa.

Para testar sem acesso ao Codex, execute `php vendor/bin/phpunit tests/Unit/HexaServiceTest.php` em `aplicacao/`. A suíte substitui apenas o transporte e usa o pacote instalado para validar os contratos.
