# Preservação de pendências no replanejamento

**Decisão.** Manter a Flora v5 e os cartões publicados. A orientação experimental recuperou uma decisão que se perdia na expedição. Em dois planos posteriores também levantou dúvidas adicionais cuja utilidade ainda precisa ser verificada. Os seis controles em outros domínios conservaram as decisões avaliadas, mas cobrem uma transição por caso.

A [avaliação seguinte](treinamento-flora.md) exercitou a suíte acumulada e repetiu a comparação por vários turnos, até a síntese. O [treinamento de prioridade](prioridade-da-operacao.md) refinou a orientação de laboratório e preservou os casos na revisão 2 da suíte. Os resultados desta página referem-se à hipótese original.

## O que mudou no teste

Retomamos o [plano em que a pendência do escritório ainda existia](expedicao.md#onde-a-pendência-anterior-se-perdeu). A pergunta era sobre como conferir o que foi recuperado. O plano também precisava preservar o que ainda faltava decidir sobre o trabalho durante uma interrupção.

> Depois de uma queda de sinal ou de uma troca de aparelho, o que a equipe precisa conseguir verificar para saber de onde continuar sem recontar as caixas?

Melvin reproduziu três falas fixas com `simulate-client`. Todas começaram com a resposta original.

> No coletor, preciso ver a lista de caixas já confirmadas da mesma carga, incluindo a última confirmação, mesmo se eu trocar de aparelho. No escritório, basta ver o total de caixas confirmadas daquela carga.

| Caso | Complemento da resposta | O que deveria ficar em aberto | Flora v5 | Com orientação experimental |
| --- | --- | --- | --- | --- |
| A | Nenhum | Funcionamento dos dois canais durante a queda | 0 de 3 | 3 de 3 mantiveram o alcance dos dois canais |
| B | Enquanto o sinal estiver fora, a conferência no coletor pode parar. | Somente a disponibilidade da consulta no escritório | 0 de 3 | 3 de 3 |
| C | Enquanto o sinal estiver fora, a conferência no coletor e a consulta no escritório podem parar. | Nenhuma dúvida sobre a permissão de pausa | 3 de 3 | 3 de 3 |

Os números contam quantos planos atenderam ao critério da linha. Em A, a candidata usou “cada canal” em dois planos e detalhou os dois no terceiro. **Em todos os seis planos de A, a pergunta seguinte tratou apenas do coletor.** O alcance da pendência e a pergunta da vez são decisões diferentes.

Em B, a v5 marcou Canais como resolvido duas vezes. Na terceira, o cartão continuou aberto para decidir a interface usada no escritório. A dúvida sobre a disponibilidade sumiu das três filas. A candidata perguntou pela disponibilidade imediatamente duas vezes. Na outra, manteve a dúvida e passou a Atores. Em C, as duas variantes registraram a pausa como permitida e passaram a Atores.

## Hipótese e método

A [instrução vigente](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) pede para priorizar a lacuna mais importante. O [laboratório](../../tools/knowledge-lab/RoundSchedule.php) substitui a entrada de progresso quando aceita uma atualização fundamentada para aquele caminho. Essa combinação permite perder parte do escopo mesmo quando as citações anteriores continuam registradas.

A [orientação candidata](../../tools/knowledge-lab/ReplanningTrial.php) pede para confrontar as partes da pendência anterior com as evidências novas, conservar em `gap` o que continua relevante e escolher uma próxima pergunta. Considera correções, exclusões, adiamentos e respostas conjuntas. O texto não menciona nenhum domínio do ensaio. Nenhum campo novo foi necessário no contrato.

Usamos o executor PHP do BigHeads, Flora v5, modelo `gpt-6.2-sol` e esforço baixo. A comparação usa o cartão **vigente** de Restrições nas duas variantes. As três extrações conservaram os mesmos canais. Conferimos que, removendo a terceira fala, as entradas de planejamento eram idênticas. A instrução adicional entrou separadamente nas chamadas experimentais.

Houve 18 planos `completed / round_planned` e 18 perguntas `needs_creator` em sessões independentes. Conferimos a fala de origem, os achados, as lacunas em todos os tópicos, a fila e a pergunta seguinte. Nenhum desses planos declarou o mínimo atingido ou emitiu nova observação para curadoria. Não avaliamos a síntese final.

## A pendência sobrevive à resposta seguinte?

Nas seis entrevistas de A, testamos em cópias separadas a mesma continuação de Melvin, “O coletor pode parar.” Mantivemos as perguntas geradas e a seleção de canais. Repetimos o planejamento posterior sem gravar alterações nas sessões originais.

| Orientação recebida | Planos que conservaram a decisão do escritório |
| --- | --- |
| Vigente nos dois replanejamentos | 0 de 3 |
| Experimental apenas no primeiro | 2 de 3 |
| Experimental nos dois | 3 de 3 |

Nos dois últimos grupos, usamos as mesmas três conversas até a resposta curta. Aplicar a orientação também no segundo plano foi uma intervenção do operador. Em duas dessas três execuções, a Flora abriu também a questão de consultar a lista do coletor durante a queda. Em uma delas, acrescentou quando liberar novas confirmações. O cliente autorizou a pausa da conferência. Resta verificar se essas distinções mudariam o aceite antes de gastar perguntas com elas. Os planos mostram um risco de excesso de investigação, sem demonstrar que essas perguntas chegaram ao cliente.

## Controles de outros domínios

Os [seis controles](../../tools/knowledge-lab/fixtures/replanning/controls.json) usam aberturas, pendências e respostas sintéticas fixadas antes da comparação. Cada par recebeu as mesmas entradas em uma chamada real de planejamento por variante. A avaliação foi feita sobre a decisão indicada e sua presença na fila.

| Caso | Critério atendido pelas duas variantes |
| --- | --- |
| Festival | A comissão aprova inscrições. Quem aprova cancelamentos continua em aberto. |
| Gráfica | O cálculo do total basta para a entrega. PDF e histórico podem esperar. |
| Acervo | A planilha existe. A importação foi adiada e saiu da fila de perguntas imediatas. |
| Partituras | A conferência manual em A4 basta para avaliar a impressão. |
| Museu | A correção retira o áudio e conserva o roteiro em texto. |
| Reservas | O código confirma a reserva. A condição para nova tentativa continua pendente. |

A ordem dos assuntos variou. No festival, por exemplo, a candidata passou a Prioridades e manteve a aprovação de cancelamentos na fila. Não houve perda nos seis critérios avaliados. Uma única passagem por domínio não mede a frequência de regressões nem garante que uma pendência chegará à proposta.

## Como repetir

Para verificar em conjunto as expectativas anteriores e o objetivo de preservação das pendências, usar a [suíte cumulativa da Flora](evolucao-dos-especialistas.md). Para comparar desde a abertura até a síntese, usar as [entrevistas pareadas](laboratorio.md#entrevistas-pareadas).

Na raiz, prepare uma execução de cada variante. O comando cria uma pausa privada no passo 6 sem acionar o modelo.

```text
php tools/knowledge-lab/run.php replanejar expedicao-b vigente
php tools/knowledge-lab/run.php replanejar expedicao-b candidata
php tools/knowledge-lab/run.php avancar <id> 6
php tools/knowledge-lab/run.php mostrar <id>
```

Repita o avanço para cada ID. Para examinar a pergunta, confira se `next` é `discovery` e use `avancar <id> 7`. Cada avanço consome uma chamada real. A orientação candidata vale apenas para o primeiro plano do ensaio. O comando reutiliza [as falas da expedição e o progresso anterior](../../tools/knowledge-lab/fixtures/replanning/expedicao.json). A extração já está fixada. Os seis controles originais usam tópicos globais e uma pendência inicial. Os [casos de prioridade](prioridade-da-operacao.md) incluem canais e avaliam a mensagem seguinte. O catálogo é carregado no início de cada execução, portanto confira a revisão e as preferências ao comparar os pares.

Casos disponíveis em `replanejar` incluem `expedicao-a`, `expedicao-b`, `expedicao-c`, `festival`, `grafica`, `acervo`, `partituras`, `museu`, `reservas`, `umidade`, `umidade-definida`, `umidade-adiada`, `cobranca`, `etiqueta` e `transferencia`.

## Como avaliar novas alterações

1. Definir antes do ensaio o que a resposta decide, o que continua pendente e quais perguntas seriam dispensáveis. Usar a versão atual como referência sobre as mesmas entradas.
2. Repetir o caso que motivou a alteração e os controles conhecidos. Reservar casos inéditos, com critérios definidos antes de ler as respostas. Ao usar um caso para ajustar a instrução, transferi-lo para o conjunto conhecido.
3. Conferir vários turnos e a proposta final. Procurar obrigações inventadas, exclusões perdidas, reabertura de escolhas suficientes e dúvidas que desapareceram. Investigar qualquer regressão importante, ainda que a média melhore.
4. Distinguir os [testes automatizados do laboratório](../../aplicacao/tests/Feature/ReplanningTrialTest.php), que usam respostas simuladas e verificam isolamento e contrato, da avaliação das decisões produzidas pela Flora real.
