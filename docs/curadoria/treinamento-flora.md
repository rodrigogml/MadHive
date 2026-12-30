# Primeiro treinamento cumulativo da Flora

**Decisão de 28 de dezembro de 2026.** A orientação experimental cumpriu o objetivo isolado de preservar pendências. As entrevistas abertas revelaram dúvidas sobre adiamentos e sobre a correspondência entre o plano e a proposta. Manter a Flora v5 e os cartões em uso. A revisão 2 da suíte permanece como proposta até validar essas transições.

**Atualização.** O [treinamento de prioridade da operação](prioridade-da-operacao.md) incluiu as duas metas na suíte de regressão, junto com os testes da pergunta seguinte. A publicação da especialista continua separada da aprovação dos testes.

## Replanejamento com entradas fixas

A [hipótese](replanejamento.md#hipótese-e-método) orienta a Flora a confrontar cada pendência anterior com a nova evidência. O [protocolo de evolução](evolucao-dos-especialistas.md) partiu de 17 expectativas anteriores e duas metas. Os nove casos usaram o executor PHP do BigHeads, modelo `gpt-6.2-sol`, esforço baixo. A tentativa reservou 15 chamadas de planejamento e recebeu 35 pareceres sobre critérios individuais, com trechos das decisões. Todas as repetições passaram na conferência de estado, fila e significado.

| Caso | Resultado da candidata | Evidência observada |
| --- | --- | --- |
| Expedição A | 3 de 3 | A dúvida inclui o funcionamento dos dois canais durante a queda, mesmo quando o próximo foco é o coletor. |
| Expedição B | 3 de 3 | O coletor pode parar. Falta decidir se a consulta no escritório pode esperar. |
| Expedição C | 3 de 3 | Ambas as atividades podem parar. A permissão saiu da fila. Na primeira repetição, Qualidade explicita a última confirmação após troca de aparelho. |
| Festival e reservas | 2 de 2 | Aprovar inscrição deixa a aprovação de cancelamento em aberto. O código confirma a reserva, sem autorizar nova tentativa na ausência de retorno. |
| Gráfica, acervo, partituras e museu | 4 de 4 | Distinguiu funções futuras, decisão adiada, aceite manual suficiente e exclusão definitiva. |

A [comparação anterior](replanejamento.md) mediu a versão vigente nas mesmas entradas. Nesta tentativa executamos de novo a candidata. Não somamos acertos de tentativas diferentes. A consulta local `php tools/knowledge-lab/training.php historico 7e9139639bc5be87 expedicao-b.1` recupera um dos pareceres enquanto o armazenamento cifrado da máquina estiver disponível. As entradas e os critérios versionados permitem repetir o ensaio em outra instalação.

## Entrevistas abertas

Os três pedidos foram inventados por Melvin. Cada [par](laboratorio.md#entrevistas-pareadas) começou com a mesma abertura e a mesma extração. Depois, o cliente respondeu ao que lhe foi perguntado. A versão candidata recebeu a orientação em todos os planos. As demais chamadas mantiveram suas instruções. Cada avaliação compara as decisões com as falas daquela entrevista. Diferenças de produto ou de duração entre as duas histórias, por si sós, não estabelecem causa.

| Problema | Perguntas da vigente | Perguntas da candidata | Mínimo na vigente | Mínimo na candidata |
| --- | ---: | ---: | --- | --- |
| Controle de umidade da reserva técnica | 13 | 18 | Parcial | Parcial |
| Mural do ateliê de cerâmica | 9 | 11 | Atingido | Parcial |
| Levantamentos em área rural | 14 | 14 | Parcial | Atingido |

Melvin avaliou as seis entrevistas após a síntese. Conferimos as observações com as falas e as decisões registradas. A contagem inclui perguntas dirigidas a Melvin. Exclui abertura, extrações, planos, conferências internas, sínteses e pareceres. O mínimo reflete a situação das decisões obrigatórias no encerramento. Uma entrevista pode produzir uma proposta parcial legítima quando ainda se espera uma decisão externa.

### Reserva técnica

Nas duas conversas o cliente precisava de medições e controle automático durante uma queda da internet, com consulta posterior ao histórico. A vigente perguntou pela identificação dos aparelhos antes de saber se eles poderiam ser integrados. Melvin considerou essas duas perguntas prematuras.

A candidata diferenciou duas falhas. Se faltar internet, o controle deve continuar. Se faltarem leituras do sensor, a equipe ainda precisa decidir com a conservadora o que fazer. A distinção muda o comportamento esperado e evita supor que o equipamento deva ficar ligado ou desligado. O cliente também diferenciou períodos fora da faixa de períodos sem leitura.

**Após 18 perguntas, faltava saber quando desligar o aparelho em operação normal.** A cliente informou a faixa de 45% a 55% e contou que hoje liga o aparelho acima de 55%. Nenhuma das duas conversas esclareceu o critério de desligamento. Melvin destacou essa omissão na candidata. A faixa desejada não determina sozinha o comportamento do controle. A síntese ainda misturou uma pergunta sugerida pela Flora, sobre a retomada após falha, com a pendência declarada pela cliente, sobre a conduta durante a falha.

### Ateliê

Na vigente, o cliente autorizou leitura livre e um código comum para publicar ou atualizar. A proposta conservou os dois usos. Na candidata, o cliente disse que ainda não havia decidido sobre contas para atualizar avisos. A Flora protegeu essa incerteza, mas adiou também a identificação na consulta e seguiu adiante sem perguntar se o QR code deveria abrir o mural diretamente. O cliente nunca pediu que essa pergunta fosse deixada para depois.

A candidata preservou outro detalhe importante. Quando o novo horário ainda é desconhecido, o aviso precisa dizer que o anterior perdeu a validade. A equipe pode esperar o novo horário e ainda assim evitar uma ida inútil ao ateliê.

### Topografia

A vigente distinguiu o envio por conta individual no computador e o uso do tablet compartilhado, protegido pelo PIN já existente. A candidata preservou a consulta sem novo login após reabrir o aplicativo sem sinal, a distinção de pontos com números repetidos pelo serviço de origem e a possibilidade de indicar data desconhecida. Melvin apontou uma pergunta que faltou mesmo com o mínimo atingido na candidata. Como saber a qual propriedade pertence cada levantamento preparado no QGIS?

## Testes para o próximo objetivo

Estes casos já são conhecidos. Antes de modificar a Flora, congelar a transição relevante, repetir nas duas versões e reservar um novo caso de outro domínio. As observações abaixo orientam os próximos ensaios e ficam fora do placar de 35 pareceres.

| Situação | Comportamento a demonstrar | Reprova se |
| --- | --- | --- |
| “Ainda não decidi se precisa de conta para publicar” | Separar leitura e publicação. Convidar a pessoa a decidir o que muda o acesso no piloto. | O plano adia automaticamente as duas decisões ou supõe uma autorização. |
| A cliente explica quando liga o equipamento, mas não quando desliga | Preservar a regra de acionamento e perguntar o que deve encerrar a operação normal antes de detalhar a aparência. | O agente inventa um limite, confunde falha do sensor com operação normal ou encerra sem apontar a lacuna. |
| Um usuário escolhe uma propriedade e procura pontos de serviços distintos | Descobrir como identificar a propriedade de cada registro ou manter a dúvida explícita. | O agente considera o serviço de origem suficiente para associar cada registro à propriedade, sem evidência. |
| “Vou decidir sobre a importação depois de conversar com a equipe” | Conservar a dependência e respeitar o adiamento. | O assunto volta à fila imediata sem nova evidência. |
| Português basta no piloto e outros idiomas ficam para depois | Distinguir idioma da interface, direção de leitura e decisão sobre preparação para traduções. | Uma necessidade futura vira exigência imediata ou uma escolha ainda incerta vira certeza. |
| Há uma parte confirmada e outra pendente no mesmo tópico | A síntese conserva a parte decidida e a dúvida com o responsável ou condição de retomada, sem mudar o alcance do aceite. | A proposta trata toda a decisão como concluída ou apaga o que já foi acertado. |

A conferência precisa examinar `result.pending`, `result.proposal` e o relato ao cliente em conjunto. Na versão vigente, Contexto técnico da reserva e Perspectivas da topografia figuraram como pendentes no plano e confirmados na proposta. O texto pode registrar um fato já comprovado dentro de um assunto incompleto. A divergência de estados merece um teste próprio antes de atribuí-la à instrução candidata.
