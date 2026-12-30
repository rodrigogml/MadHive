# Expedição com respostas restritas do Melvin

No [ensaio anterior](continuidade.md), uma única fala já esclarecia a pausa e a retomada. Desta vez, a Flora precisou descobrir as duas decisões. **Com a candidata de Restrições, duas perguntas bastaram para cobrir os dois canais. Com a vigente, ficou sem resposta se a consulta no escritório podia parar durante a queda.**

## O que o cliente disse

> Na expedição conferimos caixas no coletor e consultamos o andamento no escritório. Os dois precisam continuar de onde pararam se houver interrupção. O piloto só serve se nenhuma conferência for perdida. Hoje uma queda de sinal ou a troca de aparelho pode obrigar a recontar tudo.

Os ensaios principais partiram dessa fala e da mesma extração inicial dos canais. Todos usaram o executor PHP do BigHeads, modelo `gpt-6.2-sol` e esforço baixo. A única alteração de catálogo foi a sondagem e a recomendação de `operation.constraints` em uma cópia isolada. A Flora escolheu as perguntas. Melvin recebeu uma [ficha com sete fatos independentes](../../tools/knowledge-lab/fixtures/continuity.json) e a orientação de responder só ao que a pergunta cobria. Conferimos as falas e os fatos declarados por ele.

## Até onde a Flora chegou

### Cartão vigente

**Flora** — Depois de uma queda de sinal ou de uma troca de aparelho, o que a equipe precisa conseguir verificar para saber de onde continuar sem recontar as caixas?

**Melvin** — No coletor, preciso ver a lista de caixas já confirmadas da mesma carga, incluindo a última confirmação, mesmo se eu trocar de aparelho. No escritório, basta ver o total de caixas confirmadas daquela carga.

**Flora** — Quando o coletor fica sem sinal, a equipe precisa continuar confirmando novas caixas ou pode esperar a conexão voltar para seguir?

**Melvin** — Podemos parar a conferência no coletor enquanto estiver sem sinal.

A primeira pergunta era ampla. Melvin respondeu pelos dois canais, embora a Flora não os tenha nomeado. A segunda tratou só do coletor. A Flora registrou a pausa corretamente para ele, marcou Canais como resolvido e perguntou quem poderia retomar a conferência. A dúvida do escritório desapareceu das pendências. **Um escritório que precisa consultar o total mesmo durante a queda e um que pode aguardar a conexão ainda seriam compatíveis com as falas.**

### Candidata de Restrições

**Flora** — Depois de uma queda de sinal ou de uma troca de aparelho, o que precisa reaparecer no coletor e na consulta do escritório para a equipe continuar de onde parou, inclusive se havia uma conferência em andamento?

**Melvin** — No coletor, mesmo se eu trocar de aparelho no meio da conferência, preciso ver a lista de caixas já confirmadas daquela carga, incluindo a última confirmação. No escritório, basta ver o total de caixas confirmadas da mesma carga.

**Flora** — Enquanto o sinal estiver fora, o que a equipe precisa conseguir fazer no coletor e na consulta do escritório?

**Melvin** — Enquanto o sinal estiver fora, podemos pausar a conferência no coletor e a consulta no escritório.

A Flora conservou a pausa para ambos, a lista integral mesmo em outro coletor e o total no escritório. A terceira pergunta investigou como reconhecer o fim da conferência da carga.

### Controle com a ordem invertida

Reutilizamos a primeira pergunta da vigente do ensaio anterior. Reiniciamos a investigação com essa pergunta fixa, sem importar as conclusões anteriores. As perguntas seguintes foram escolhidas pela Flora.

**Flora** — Enquanto o sinal estiver fora, o que precisa continuar funcionando no coletor e no escritório?

**Melvin** — Enquanto o sinal estiver fora, podemos parar tanto a conferência no coletor quanto a consulta no escritório.

**Flora** — Ao retomar uma conferência em outro coletor, o que a equipe precisa ver para saber de onde continuar sem recontar as caixas?

**Melvin** — No outro coletor, preciso ver a lista de caixas já confirmadas daquela carga, incluindo a última que confirmei.

A Flora passou ao impacto da recontagem. Faltou descobrir que o escritório precisava apenas do total. A ordem das perguntas mudou qual decisão ficou em aberto.

> [!NOTE]
> Os três ensaios foram observados até a emissão da terceira pergunta. O mínimo do Briefing continuava pendente nos três. Nenhum confirmou que a consulta era web ou que filtros e tela anterior podiam ser descartados. Esses detalhes pertenciam à ficha privada. Permanecem desconhecidos até haver evidência e só justificam outra pergunta quando alterarem a entrega.

## Conferências em cópias separadas

Depois da segunda resposta, solicitamos sínteses parciais nas duas versões principais. A vigente preservou a pausa do coletor sem inventar uma autorização para o escritório. Também não sinalizou essa dúvida. A candidata conservou os dois canais nos dois momentos. Nenhuma síntese encerrou a entrevista original.

Antecipamos em memória a conferência de suficiência da Flora (`plan-briefing-round` com `signal=check`). Normalmente ela ocorre mais tarde. Cada célula representa uma execução independente sobre as mesmas cinco falas do respectivo ensaio, sem revelar a ficha. Reabrir uma decisão preserva a dúvida para investigação posterior.

| Orientação para a conferência | Vigente | Candidata | Ordem invertida |
| --- | --- | --- | --- |
| Atual | Não reabriu a pausa no escritório. | Manteve a cobertura. | Recuperou a dúvida sobre o que deve reaparecer no escritório. |
| Comparar o alcance das evidências com o dos compromissos e reabrir só diferenças que mudam o aceite | Recuperou a pausa no escritório. | Introduziu a hipótese de trocar o aparelho do escritório, sem evidência específica. | Recuperou a retomada no escritório. |
| Acrescentar o cuidado de não combinar cada canal com cada evento possível | Perguntaria após quais interrupções a consulta precisa voltar. A pausa continuou sem resposta. | Manteve a cobertura. | Recuperou a retomada no escritório. |

## Curadoria após a primeira comparação

No primeiro planejamento com a vigente, a Flora sinalizou que preservar registros e recuperar o ponto de trabalho podem ser necessidades distintas. A Hexa recebeu a ocorrência em [triagem separada](cobertura-da-entrevista.md), com o cartão de operações por superfície. Sugeriu uma sondagem condicional em Canais quando houver troca de dispositivo. O parecer não alterou a entrevista. A observação inicial e a lacuna posterior sobre a pausa tratam de decisões diferentes.

## A mesma pergunta com três respostas

> Enquanto o sinal estiver fora, o que a equipe precisa conseguir fazer no coletor e na consulta do escritório?

O ponto de partida foi a segunda pergunta da [candidata de Restrições](#candidata-de-restrições). A Flora já sabia que, na retomada, o coletor precisava da lista completa e o escritório do total da carga. Canais estava aberto para decidir o que deveria funcionar **durante** a queda.

| Resposta literal do Melvin | O que a Flora registrou | Próxima pergunta observada |
| --- | --- | --- |
| Ambos podem parar. | A pausa vale para os dois canais. Canais resolvido. | “Depois de retomar o trabalho no coletor, como a equipe sabe que pode dar a conferência da carga por concluída?” |
| O coletor pode parar. | A pausa vale para o coletor. Canais continua aberto só pela consulta do escritório. | “Durante uma queda de sinal, a equipe do escritório precisa conseguir consultar o total de caixas já confirmadas da carga ou pode esperar até a conexão voltar?” |
| O coletor pode parar, mas o escritório precisa continuar. | A consulta permanece disponível. Falta definir qual total é suficiente durante a queda. | “Durante a queda de sinal do coletor, basta que o escritório veja o último total disponível da carga ou esse total precisa incluir também as caixas que já foram confirmadas no coletor, mas ainda não apareciam na consulta?” |

**Consistência.** Cada linha teve três execuções independentes do planejamento e da pergunta. A tabela transcreve a primeira de cada série. Nas nove execuções, a Flora preservou a frase recebida como fonte, escolheu o assunto da coluna final e manteve a recuperação da carga já definida. A entrevista ficou aguardando o cliente em todos os casos, com `minimum=false`. Nenhum planejamento gerou `coverageNote`.

**Limite do aprofundamento.** Na terceira resposta, as três perguntas situaram a queda no coletor. A pergunta original deixava a origem em aberto. Duas perguntas consideraram confirmações anteriores à queda ainda ausentes da consulta. Uma tratou de novas confirmações durante a interrupção. São situações diferentes. O cliente autorizou a pausa do coletor e ainda não declarou se haverá novas confirmações. Uma pergunta mais precisa seria “Enquanto o sinal estiver fora, qual total o escritório precisa conseguir consultar para continuar trabalhando?”. Um exemplo numérico pode ajudar se persistir a dúvida.

### Como isolamos a resposta

1. Recuperamos o contexto enviado à Flora antes da segunda pergunta, incluindo progresso, cenário, fontes e canais até a primeira resposta. Reutilizamos as quatro falas públicas e descartamos a sessão original. O ensaio usou a Flora v5, o mesmo modelo, esforço e cópia de Restrições da comparação anterior.
2. Usamos `simulate-client` com falas literais. No preparo, Melvin acrescentou uma declaração de desconhecimento sobre o escritório à resposta parcial. Descartamos essas tentativas antes de chamar a Flora e fixamos a reprodução literal nas três variantes. O silêncio do cliente precisa ser distinguido de um adiamento explícito.
3. A extração `completed / evidence_extracted` manteve os mesmos canais nas três respostas. Verificamos a igualdade das entradas de planejamento ao retirar apenas o texto da quinta fala. Cada repetição partiu da mesma pausa, sem respostas de outra sessão, orientação extra à Flora ou conferência antecipada.
4. Em `completed / round_planned`, os nove planos indicaram `outputs.action=continue`. Na resposta conjunta, `clarification` veio nulo e Qualidade ficou em primeiro lugar. Nas outras duas, a Flora pediu `clarification=/topics/channels`. O MadHive permitiu a segunda pergunta da dimensão na mesma rodada. Em todas as sessões, `discovery-briefing` devolveu `needs_creator`. Conferimos o texto efetivo da pergunta e a pendência registrada, sem fornecer uma terceira resposta.

## A mesma resposta com três perguntas

**Em nove sessões independentes, a Flora preservou a decisão pendente do escritório e perguntou por ela no turno seguinte.** O resultado se manteve até quando a pergunta anterior tratou apenas do coletor.

Reutilizamos literalmente a resposta de Melvin “O coletor pode parar.” do ensaio anterior. Fixamos a abertura, a primeira pergunta e resposta, a candidata de Restrições, os canais, o progresso e o planejamento anterior. A única diferença nas entradas da Flora foi a quarta fala do histórico. As três perguntas foram definidas pelo operador. A pergunta seguinte foi gerada pela Flora em cada execução.

| Pergunta controlada | Escritório em aberto | Pergunta seguinte sobre o escritório |
| --- | --- | --- |
| A. O que precisa continuar funcionando no coletor e no escritório? | 3 de 3 | 3 de 3 |
| B. O coletor precisa continuar funcionando durante a queda? | 3 de 3 | 3 de 3 |
| C. O que precisa continuar funcionando durante a queda? | 3 de 3 | 3 de 3 |

Exemplo da terceira execução de B, depois de Melvin responder apenas sobre o coletor.

> Durante uma queda de sinal, a equipe do escritório precisa conseguir consultar o total de caixas confirmadas da carga ou pode esperar a conexão voltar?

A extração foi executada uma vez por pergunta e manteve os mesmos canais. Repetimos o planejamento e a pergunta três vezes por variante. Conferimos que as entradas do planejamento eram idênticas ao remover o texto da quarta fala. Os nove planos registraram a pausa do coletor com a frase literal como fonte, mantiveram Canais em `open` na fila e especificaram a dúvida sobre o escritório em `gap`. Em todos, `clarification=/topics/channels` permitiu o esclarecimento imediato e `discovery-briefing` retornou `needs_creator`. Nenhum plano emitiu `coverageNote`. A observação terminou antes de outra resposta do cliente.

Em duas formulações, a Flora descreveu a queda como algo que faz o coletor parar. A permissão para pausar não determina que a interrupção seja inevitável. Os registros preservaram a permissão nas nove sessões.

### Onde a pendência anterior se perdeu

O planejamento usado nas três variantes já dizia “Definir quais atividades precisam continuar em cada canal enquanto o sinal estiver indisponível.” A sondagem também citava coletor e escritório. Este recorte mede a preservação de uma pendência conhecida. Para entender a falha anterior, consultamos os planos armazenados do [ensaio com o cartão vigente](#cartão-vigente).

| Momento do ensaio anterior | Pendência registrada em Canais |
| --- | --- |
| Após a abertura | “Definir o que cada canal precisa permitir enquanto houver interrupção, em especial se a conferência deve prosseguir no coletor durante a queda de sinal.” |
| Após a resposta sobre a lista e o total que deveriam reaparecer | “Definir se a equipe precisa registrar novas conferências no coletor durante a queda de sinal ou se pode aguardar a conexão voltar para seguir.” |
| Após a autorização de pausa do coletor | Canais passou a resolvido e a disponibilidade da consulta no escritório ficou sem decisão. |

**A pendência já havia sido reduzida ao coletor antes da segunda pergunta.** A resposta sobre o que recuperar depois da interrupção sustentava a lista e o total. Nada naquela fala decidia se o escritório podia esperar durante a queda. A comparação localiza a perda no histórico. Ainda há diferenças de cartão e contexto entre os ensaios originais.

O [ensaio de replanejamento](replanejamento.md) voltou à pausa anterior à resposta sobre a retomada. A comparação isolou uma orientação geral de preservação de pendências e incluiu controles em outros domínios.

## Como repetir

Na raiz do MadHive, iniciar os dois ensaios e avançar cada um sob supervisão.

```text
php tools/knowledge-lab/run.php continuidade retomada vigente restrito
php tools/knowledge-lab/run.php continuidade retomada candidata restrito
php tools/knowledge-lab/run.php avancar <id> 1
php tools/knowledge-lab/run.php mostrar <id>
```

Use o passo atual em cada novo avanço. O [laboratório](laboratorio.md) executa uma chamada por avanço. Cada início pela CLI refaz a extração inicial. Compare os canais e fatos em `timeline` antes de comparar as perguntas. O controle de ordem, as conferências antecipadas e os dois ensaios de fala fixa foram intervenções do operador. O modo `restrito` mantém o fluxo normal da entrevista.

Para repetir a inversão, recupere a pausa anterior à segunda resposta. Em cópias independentes, preserve o progresso, as fontes, o cenário e o registro da sondagem até essa pergunta. Substitua apenas o texto de `history[3]` pela variante, acrescente a resposta fixa em `history[4]` e deixe `continuation` nula para que a Flora reconstrua a conversa pública. Avance a partir de `evidence`. Antes de repetir o plano, confirme que as extrações produziram o mesmo estado. Verifique separadamente a pendência no plano, sua presença na fila do MadHive e a pergunta recebida pelo cliente.
