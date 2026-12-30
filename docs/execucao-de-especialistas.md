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
> Uma mudança de ID exige atualizar diretório, manifesto, instruções, referências no MadHive e registros persistidos. Concluir chamadas e pausas em aberto com o pacote original antes da troca, inclusive no laboratório. O BigHeads vincula a retomada à identidade e ao diretório que iniciaram a chamada. As migrações de [Hexa e Melvin](../aplicacao/database/migrations/2026_12_27_000006_name_specialists_by_role.php) e de [Flora](../aplicacao/database/migrations/2026_12_27_000007_name_discovery_flora.php) preservam o texto e a autoria dos turnos. Recompilar o cliente e reiniciar os trabalhadores da fila para carregar os novos IDs.

## O que existe hoje

O [Melvin](../specialists/testing/mh-melvin-client-simulator/specialist.md) integra o catálogo de testes. O [laboratório de entrevistas](curadoria/laboratorio.md) chama o mesmo executor por um script PHP, sem registro no chat ou dependência do TLF. A separação permite substituir a condução do ensaio por um workflow no futuro e conservar os contratos do especialista.

O [Chat corporativo](conversas.md#chat-no-painel-de-ferramentas) atende consultas à [Hexa](hexa.md) sem exigir um projeto aberto. O [trabalho da fila](../aplicacao/app/Conversation/Jobs/ExecuteChatTurn.php) recupera o turno pelo recibo. O [serviço da Hexa](../aplicacao/app/Knowledge/Service/HexaService.php) fornece a referência de curadoria como instrução confiável. Uma nova consulta pode incluir o contexto público dos últimos oito turnos da mesma conversa, até 12 mil caracteres de texto anterior. Esse limite preserva o histórico completo no banco.

Mesmo com um projeto aberto, a Hexa trabalha em `Work/`, em leitura, sem receber pastas adicionais ou arquivos do projeto. Ao [revisar um cartão](../aplicacao/docs/chat.md#revisar-um-cartão), o MadHive acrescenta à entrada do trabalho `focus`, `revision` e `resources` resolvidos no servidor. O recorte inclui o cartão, os dados do módulo, caminhos e condições na árvore, consumidores e exemplos pertinentes. Ele segue como evidência em JSON. O transporte continua sem anexos de arquivo. Pausas e retomadas conservam a mesma seleção e evidências.

Somente uma revisão com essas evidências admite `change_proposed`. O serviço confere a revisão de origem, o alvo único, a ação `revise`, o tipo `card`, o alcance `corporate` e os identificadores citados em cada item. A [redação exata de uma pergunta](hexa.md#redação-exata-de-uma-pergunta) vem em `completed / change_proposed`, no campo `outputs.changes[0].proposal.question`. O MadHive compara, registra a decisão e [publica a pergunta](../aplicacao/docs/chat.md#publicar-a-pergunta-aprovada) sem nova chamada ao executor. O contrato de blocos de `needs_creator` permanece o mesmo.

No piloto, o [serviço de conversas](../aplicacao/app/Conversation/Service/ConversationService.php) registra o turno e envia o recibo à fila. O [trabalho de execução](../aplicacao/app/Conversation/Jobs/ExecuteDiscovery.php) recupera a configuração e a eventual pausa da conversa.

A [fábrica do Discovery](../aplicacao/app/Discovery/Service/DiscoveryFactory.php) seleciona o [curador do Briefing](../aplicacao/app/Discovery/Service/BriefingReviewService.php) ou o [Discovery textual](../aplicacao/app/Discovery/Service/DiscoveryService.php). Ambos usam o mesmo serviço de execução da Hexa. O piloto textual conserva seu catálogo BigHeads e o [transporte simulado](../aplicacao/app/Discovery/Component/SimulatedDiscoveryBackend.php) para os ensaios da calculadora.

### Configuração de cada conversa

No Chat, o primeiro turno registra os [padrões de conversa com especialistas](../aplicacao/docs/configuracoes.md#padrões-de-conversa-com-especialistas) vigentes. As próximas mensagens usam esse registro. O serviço revalida a disponibilidade da instalação ao preparar cada chamada. Configurações específicas de um especialista poderão ter precedência ao iniciar outra conversa. Operações internas, como geração de título, poderão ter padrões próprios.

A pasta de trabalho explícita do projeto tem precedência. Para chamadas sem uma pasta definida, use `config('madhive.workspace')`, que aponta para [Work](../Work/) na raiz do MadHive. Essa pasta contém apenas arquivos de trabalho descartáveis. Os artefatos do projeto permanecem em `mh-docs/`.

O [adaptador de conversas Codex](../aplicacao/app/Codex/Service/CodexConversationBackend.php) atende a Hexa e os dois fluxos de Discovery. Ele usa `CodexCli` do BigHeads por padrão. Para os parâmetros [`service_tier` e `model_reasoning_summary`](https://developers.openai.com/codex/config-reference/), ainda ausentes em `ExecutorConfig`, ou para restringir a saída de uma consulta à Hexa, implementa `ExecutionBackend` e reutiliza o comando e os eventos da biblioteca.

Em `mh-hexa-knowledge-curator / curate-knowledge`, sem o conjunto `focus`, `revision` e `resources` na entrada atual, o adaptador remove somente a conclusão `change_proposed` da cópia temporária do esquema enviada ao CLI. Uma revisão mencionada no histórico pode estar obsoleta. A consulta admite recomendações em `summary`, esclarecimentos e os demais estados do contrato. A seleção de blocos feita pelo BigHeads e a validação da resposta continuam em vigor. Uma revisão com o recorte completo conserva a possibilidade de proposta.

Ao atualizar o BigHeads ou o contrato da Hexa, execute os [testes do adaptador](../aplicacao/tests/Unit/CodexConversationBackendTest.php). Eles verificam o esquema entregue ao processo, inclusive sem opções adicionais do modelo. O adaptador depende do formato de `result.anyOf` e do arquivo indicado por `--output-schema`.

O adaptador separa o resultado validado da atividade pública opcional. O histórico pode incluir comentários, tipos de operação e resumos explicitamente públicos fornecidos pelo CLI. Os comandos, resultados das ferramentas e raciocínio privado ficam fora do histórico exibido.

> [!IMPORTANT]
> Ao acrescentar opções no Windows, o [transporte do MadHive](../aplicacao/app/Codex/Service/WindowsCodexProcess.php) entrega o vetor de argumentos diretamente ao processo. O caminho via Symfony Process passa pelo `cmd.exe` e perdeu o valor de `-c developer_instructions` na revisão de Canais. A falha ocorre antes da resposta da especialista. Manter o vetor preserva as instruções de curadoria, o esquema e as opções seguintes.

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

Na [entrevista iterativa do laboratório](curadoria/laboratorio.md#entrevista-iterativa), o adaptador restringe o esquema enviado ao Codex conforme o trabalho da Flora. Duas execuções internas independentes preservam a pausa da conversa. `extract-briefing-evidence` devolve `completed / evidence_extracted` para o MadHive recalcular os ramos por canal. `plan-briefing-round` devolve `completed / round_planned` com achados, lacunas, evidências e a ordem sugerida. A partir da versão 3 de Flora, esse resultado inclui `scenario`, que aceita um [episódio de uso](curadoria/cenarios-de-uso.md) ou `null`. O MadHive seleciona o alvo considerando a rodada e o repertório. A pergunta continua usando os blocos existentes de `needs_creator` do BigHeads.

Na versão 4, o plano também exige `urgency`. O campo aceita `null` ou uma [justificativa de antecipação](discovery/abertura.md#prioridade-por-impacto) com caminho, posição da fala do cliente, trecho literal e impacto. O MadHive recusa uma fonte inválida e descarta uma antecipação fora da fila elegível. A prioridade não cria uma resposta e não muda a exigência do cartão.

O trabalho `discovery-briefing` retoma a sessão original com `creatorResponse` em JSON textual. A fala fica em `statement` e a orientação de perguntar, oferecer aprofundamento ou sintetizar em `mode`. As perguntas usam os blocos de `needs_creator` do BigHeads. A síntese entrega `revision_proposed`. O modo progressivo anterior continua recebendo apenas as mudanças de cartões e as condições, sem o planejamento de rodadas.

Quando a Hexa pede esclarecimentos com `needs_creator`, o Chat exibe os [blocos de texto e pergunta](../aplicacao/app/Execution/Service/CreatorQuestion.php). A fila registra a continuação privada cifrada no servidor. A resposta do criador retoma a mesma execução. Se a pausa vier sem identificador de sessão, a Hexa pode recuperar a pergunta original e a resposta pelo contrato de reconstrução do BigHeads. O serviço confere o trabalho, as instruções e as permissões originais antes de retomar.

Um `continue` pede uma nova chamada sem resposta humana. A fila do Chat admite até duas retomadas técnicas por recibo. Cada uma tem seu próprio tempo de execução. Os estados `completed` e `failed` encerram o trabalho. Uma interrupção com entrega incerta exige conferência antes de uma nova tentativa.

Para testar sem acesso ao Codex, execute `php vendor/bin/phpunit tests/Unit/HexaServiceTest.php` em `aplicacao/`. A suíte substitui apenas o transporte e usa o pacote instalado para validar os contratos.
