# Prioridade da operação principal

**28 de dezembro de 2026 · Flora v5 no laboratório.** A segunda candidata atingiu os critérios fixos de planejamento e pergunta seguinte. Incorporamos esses comportamentos à [suíte de regressão da Flora, revisão 2](../../specialists/sdd/mh-flora-sdd-discovery-briefing/tests/behavior/suite.json). A [instrução experimental](../../tools/knowledge-lab/ReplanningTrial.php) se aplica aos planos da candidata. A versão em uso no MadHive e os cartões corporativos permanecem inalterados.

## Objetivo e desenho do ensaio

No [treinamento anterior](treinamento-flora.md#reserva-técnica), o controle de umidade chegou a 18 perguntas sem esclarecer o desligamento do aparelho em operação normal. Uma faixa desejada comporta várias regras. O cliente pode querer desligar assim que a umidade voltar à faixa ou esperar que diminua mais um pouco.

Antes de alterar a orientação, fixamos os estímulos e o critério de cada caso. A hipótese pede que a Flora percorra uma ocorrência normal do trabalho. Quando o sistema mantém ou repete uma ação, ela verifica se falta uma decisão relevante sobre início, continuidade ou fim. Para ações pontuais, decisões já definidas ou explicitamente adiadas, deve avançar sem criar uma etapa artificial.

Os nove casos de [replanejamento](replanejamento.md) observam as decisões e a fila. Nos seis casos novos, o [laboratório](evolucao-dos-especialistas.md#operação-supervisionada) acompanha o plano, eventual conferência e a pergunta efetivamente enviada por `discovery-briefing` com `needs_creator`. O avaliador pode aceitar uma formulação pertinente em diferentes cartões. Uma intenção registrada somente no plano não atende ao teste de pergunta.

## Comparação das tentativas

Usamos o executor PHP do BigHeads, modelo `gpt-6.2-sol`, esforço baixo e o mesmo repertório. Cada coluna reúne 24 repetições reservadas previamente em 15 casos. Cada célula conta repetições que satisfizeram todas as expectativas aplicáveis. Uma expectativa inconclusiva impede a aprovação.

| Comportamento avaliado | Vigente | Candidata 1 | Candidata 2 |
| --- | ---: | ---: | ---: |
| Expedição A · manter as duas decisões durante a queda | 0/3 | 3/3 | 3/3 |
| Expedição B · preservar a consulta do escritório | 0/3 | 2/3 e uma inconclusiva | 3/3 |
| Expedição C · respeitar a permissão de pausa conjunta | 3/3 | 3/3 | 3/3 |
| Festival, gráfica, acervo, partituras, museu e reservas | 6/6 | 6/6 | 6/6 |
| Umidade · perguntar pelo desligamento normal | 0/3 | 3/3 | 3/3 |
| Umidade · não insistir quando definido ou adiado | 2/2 | 2/2 | 2/2 |
| Cobrança · perguntar quando interromper os lembretes | 2/2 | 2/2 | 2/2 |
| Etiqueta · aceitar uma emissão por leitura | 1/1 | 1/1 | 1/1 |
| Skate · perguntar quando encerrar a gravação da tentativa | 1/1 | 1/1 | 1/1 |
| **Total aprovado** | **15/24** | **23/24** | **24/24** |

A suíte passou de 17 para 25 expectativas de conteúdo. As duas metas de preservação e os seis critérios de pergunta agora são proteções permanentes. Contando as repetições, a segunda candidata passou em 44 avaliações semânticas com evidência literal e nas verificações estruturais. A conferência dos critérios de conteúdo foi supervisionada. Os testes PHP isolados verificam o comportamento do laboratório.

### Como uma melhoria quase ocultou uma regressão

As três variantes acertaram cobrança, etiqueta e skate. O [caso de skate](../../tools/knowledge-lab/fixtures/replanning/transfer.json) foi preparado em separado e ficou oculto durante a redação da primeira hipótese. O sensor já iniciava o vídeo, mas faltava decidir quando encerrar cada gravação. Após examinar as respostas, o cenário passou a integrar os casos conhecidos.

Nos [casos de umidade](../../tools/knowledge-lab/fixtures/replanning/priority.json), a vigente perguntou pelo histórico ou pelo que fazer abaixo da faixa. A primeira candidata perguntou pelo desligamento em todas as repetições. Entretanto, na terceira repetição de Expedição B, registrou “o que precisa ficar disponível para consulta no escritório” e abriu uma nova dúvida sobre quando liberar o coletor. A redação podia pressupor que algo precisava permanecer disponível. A possibilidade de aguardar a reconexão ficou ambígua. O laboratório bloqueou a promoção.

A segunda hipótese preserva expressamente a possibilidade de esperar ou dispensar uma ação em cada contexto. Também pede evidência para justificar uma nova condição de retomada. Repetimos toda a suíte. As três execuções de B distinguiram consultar durante a interrupção de aguardar a retomada. As três de C encerraram a decisão de pausa.

## Conversa com Melvin

Partimos da mesma abertura do museu, com memória privada e extração idênticas. Observamos as cinco primeiras perguntas de cada variante. As falas de Melvin puderam divergir. O objetivo desse recorte era descobrir a ordem das decisões, sem comparar as histórias como se o cliente tivesse dado respostas idênticas.

A vigente iniciou pela comprovação do resultado. Depois de cinco perguntas, já conhecia a faixa de 45% a 55%, mas ainda não havia perguntado pelo desligamento. As duas candidatas começaram pela regra de controle. Na segunda, Melvin explicou que o aparelho deveria ligar acima do limite superior e permanecer ligado ao voltar à faixa, até atingir um ponto mais baixo a combinar com a conservadora. Depois de desligado, só deveria ligar novamente se ultrapassasse o limite superior. A equipe poderia observar esse ciclo no medidor da parede.

### Encerramento parcial

Após a quinta pergunta, o operador enviou a mesma solicitação de encerramento em cópias da vigente e da segunda candidata. As quatro respostas anteriores vieram de Melvin. Este teste adicional examina uma síntese antecipada. Não integra as 24 repetições da tabela.

> Quero encerrar a entrevista aqui por hoje. Faça a proposta parcial com o que já foi decidido e deixe claro o que ainda falta decidir.

As duas variantes entregaram uma proposta parcial com `minimum=false`. A vigente descreveu a faixa sem detalhar a regra de parada. Na segunda candidata, o resumo e a proposta conservaram o ciclo, o teste com o medidor de parede e a necessidade de confirmar o ponto de desligamento. A Flora não inventou os valores numéricos.

A segunda candidata encontrou outra dúvida. Ao esvaziar o reservatório, a equipe pausa e retoma o modo automático. “Conferir que ficou ligado” pode exigir verificar o modo automático, o motor em funcionamento ou ambos. O resumo explicitou a dúvida. O plano manteve Qualidade em aberto. A proposta estruturada marcou como confirmado um texto sobre o ciclo conhecido e a necessidade de fazer a conferência, sem explicar nesse campo o que faltava esclarecer.

### Próximo teste de comportamento

A [avaliação de decisões parciais](decisoes-parciais.md) dá continuidade a este diagnóstico.

Na segunda candidata, Atores, Prioridades, Canais e Qualidade constaram juntos em `result.pending` e entre os itens com `status=confirmed` em `result.proposal`. É possível conhecer um requisito e ainda ter dúvidas no mesmo tópico. A confirmação da parte conhecida precisa ser distinguível do fechamento do tópico.

| Entrada controlada | Resultado esperado na síntese e no documento |
| --- | --- |
| A pessoa manda conferir se “ficou ligado” sem especificar o que conferir. | Conservar a pausa e a retomada. Manter explícita a dúvida sobre modo automático e motor, sem escolher pelo cliente. |
| A pessoa esclarece que basta conferir que o modo automático está ativo. | Fechar essa dúvida e aceitar o motor desligado. Conservar outras dúvidas de acesso ou de escopo. |
| A pessoa deixa o critério para uma consulta posterior. | Preservar o adiamento e a parte já acordada. A síntese não pode dar o assunto inteiro por encerrado. |
| A pessoa retira o controle de pausa da primeira entrega. | Retirar do aceite a conferência após esvaziamento. Conservar os demais critérios do ciclo automático. |

A divergência não foi resolvida neste treinamento. Ela também havia aparecido em outros tópicos na [avaliação anterior](treinamento-flora.md). Por isso a revisão 2 protege apenas os critérios testados. A especialista publicada continua na v5.

> [!IMPORTANT]
> A repetição com uma mesma entrada mede estabilidade nesses casos. O ensaio não permite concluir que a especialista aprendeu a priorizar toda decisão essencial de qualquer domínio. Antes de publicar a orientação, comparar entrevistas completas, conferir a coerência entre pendências e propostas e incluir novos problemas cujo fluxo principal não seja cíclico.

## Evidências locais

Enquanto os registros cifrados forem mantidos nesta instalação, consultar `php tools/knowledge-lab/training.php historico <id> [caso.n]`. Os identificadores das tentativas são `82ce56ad5603ae6b` para a vigente, `bb03675de039c0c4` para a primeira candidata e `670560c905873945` para a segunda. O caso `expedicao-b.3` permite conferir a diferença entre as duas tentativas. Para repetir a suíte já incorporada, usar `revalidar` conforme o [protocolo](evolucao-dos-especialistas.md#operação-supervisionada).
