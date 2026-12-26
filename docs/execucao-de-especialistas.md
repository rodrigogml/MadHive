# Execução de especialistas no MadHive

> [!IMPORTANT]
> Toda execução de especialista, inclusive uma retomada, deve passar por um único serviço do MadHive. Esse serviço usa o executor PHP oficial do BigHeads (`bigheads/executor`). A primeira etapa do [roadmap de conversas e Discovery](roadmap.md) propõe centralizar as chamadas ao conectar o chat ao projeto.

## O que existe hoje

No piloto, o [serviço de conversas](../aplicacao/app/Conversation/Service/ConversationService.php) registra o turno e envia o recibo à fila. O [trabalho de execução](../aplicacao/app/Conversation/Jobs/ExecuteDiscovery.php) recupera a configuração e a eventual pausa da conversa.

A integração com o BigHeads ainda está distribuída. A [fábrica do Discovery](../aplicacao/app/Discovery/Service/DiscoveryFactory.php) configura o executor para o [curador do Briefing](../aplicacao/app/Discovery/Service/BriefingReviewService.php). O [Discovery textual](../aplicacao/app/Discovery/Service/DiscoveryService.php) cria seu próprio executor. Ambos chamam `execute` e `resume`. O Codex CLI é a única integração real com IA. O piloto também dispõe de um [transporte simulado](../aplicacao/app/Discovery/Component/SimulatedDiscoveryBackend.php).

### Configuração de cada conversa

O primeiro turno registra os [padrões de conversa com especialistas](../aplicacao/docs/configuracoes.md#padrões-de-conversa-com-especialistas) vigentes. As próximas mensagens usam esse registro. Configurações específicas de um especialista poderão ter precedência ao iniciar outra conversa. Operações internas, como geração de título, poderão ter padrões próprios.

A pasta de trabalho explícita do projeto tem precedência. Para chamadas sem uma pasta definida, use `config('madhive.workspace')`, que aponta para [Work](../Work/) na raiz do MadHive. Essa pasta contém apenas arquivos de trabalho descartáveis. Os artefatos do projeto permanecem em `mh-docs/`.

O [adaptador de conversas Codex](../aplicacao/app/Codex/Service/CodexConversationBackend.php) atende os dois fluxos de Discovery. Ele usa `CodexCli` do BigHeads por padrão. Para os parâmetros [`service_tier` e `model_reasoning_summary`](https://developers.openai.com/codex/config-reference/), ainda ausentes em `ExecutorConfig`, implementa `ExecutionBackend` e reutiliza o comando e os eventos da biblioteca. Verifique essa integração ao atualizar o BigHeads, pois ela usa classes internas do transporte.

O adaptador separa o resultado validado da atividade pública opcional. O histórico pode incluir comentários, tipos de operação e resumos explicitamente públicos fornecidos pelo CLI. Os comandos, resultados das ferramentas e raciocínio privado ficam fora do histórico exibido.

## Divisão de responsabilidades prevista

| Responsável | Função |
| --- | --- |
| Janela **Configurações → Geral → Executor** | Gerenciar a instalação e as preferências do executor. O diagnóstico pode consultar o ambiente sem iniciar um turno. |
| Conversa ou workflow | Indicar o projeto, o especialista, o trabalho, as entradas e as capacidades do canal. Interpretar o resultado conforme a finalidade do trabalho. |
| Serviço de execução do MadHive | Resolver a configuração do turno, selecionar o adaptador e concentrar a criação e as chamadas de `BigHeadsExecutor`. Entregar ao consumidor o resultado validado, incluindo os blocos e a eventual continuação. |
| Adaptador da IA | Traduzir as preferências para a configuração e o transporte do BigHeads. No Codex CLI, isso inclui o executável, o modelo, o esforço de raciocínio e o tempo limite. |
| Executor do BigHeads | Resolver o pacote, preparar a chamada, acionar o transporte e validar o resultado segundo o [contrato do especialista](conversas/bigheads.md). |

Para integrar outra IA, concentre suas opções e particularidades de chamada no adaptador correspondente. Reutilize o transporte da biblioteca quando disponível, como `CodexCli`. Um novo transporte pode implementar `ExecutionBackend`. Assim, os serviços de domínio continuam solicitando o mesmo trabalho sem montar comandos específicos da IA.

## Exemplo de retomada

O curador recebe um pedido de revisão e devolve `needs_creator`. O MadHive guarda a continuação privada no servidor. Se o operador trocar o modelo em **Executor** antes de responder, a resposta à pergunta pendente retoma a execução com o especialista, a revisão, o transporte e as preferências originais. A nova escolha vale para novas execuções.

O serviço deve preservar os estados `needs_creator`, `continue`, `completed` e `failed`. Uma continuação técnica usa `resume` sem resposta humana. A decisão de prosseguir cabe ao fluxo que solicitou o trabalho.
