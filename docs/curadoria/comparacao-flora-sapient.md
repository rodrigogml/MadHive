# Primeira comparação de entrevistas completas

A [homologação da Flora](homologacao-flora.md) fixa 13 competências. Este ensaio registra o ponto de partida e duas tentativas de melhorar a entrevista. A aceitação das instruções depende da preservação das garantias da revisão 4, da comparação com o Sapient e da prova inédita.

> [!NOTE]
> Este registro preserva o requisito original do ensaio. A [revisão de Restrições](separacao-do-conhecimento.md) retirou a investigação de verba de desenvolvimento e tamanho da equipe. Uma comparação futura deve usar o mesmo requisito para todos os participantes.

## Condições do ensaio

Em 28/12/2026, usei o modelo `gpt-6.2-sol` com esforço `low` na referência e nas quatro variantes da Flora e no cliente simulado, sem alterar a preferência geral da aplicação.

| Referência | Qual entrada recebeu |
| --- | --- |
| Sapient | Texto integral dos três arquivos originais na revisão indicada na homologação. Execução separada, somente leitura, com diretório vazio, histórico público e contagem das perguntas. A saída separou pergunta, proposta e resumo, sem salvar um artefato de projeto. |
| Flora publicada | Versão 5, tentativa `d33f5d9880cef3b1`. |
| Flora candidata | Versão 5 com as orientações experimentais da [revisão 4](decisoes-parciais.md), tentativa `dca4ffe77183151f`. |

As duas tentativas iniciais da Flora têm a mesma assinatura de laboratório `ee3da5a475f326eb2f95367e8b636a3d01566e4d08688ddd41d16abfe55f895a`. Para recuperar uma avaliação no ambiente de origem, usar `php tools/knowledge-lab/training.php historico <id> <caso>.1`. Os registros das chamadas e as fichas privadas ficam fora da documentação dos produtos.

Melvin recebeu a mesma ficha em cada variante, com liberdade para formular a resposta conforme a pergunta. Isso controla a necessidade, sem tornar as conversas idênticas. A abertura ampla de remessas conta como primeira pergunta. Uma pergunta de confirmação para salvar a proposta da skill pertence à validação posterior. No MadHive, ofertas de aprofundamento ao cliente contam como interação. Extração de evidências, planejamento e conferência interna não contam como pergunta.

As três propostas iniciais foram separadas da conversa e numeradas em ordem aleatória por caso. As duas posteriores foram lidas por novos avaliadores sem acesso à autoria, às outras propostas ou à conversa. Cada leitura usou apenas o texto entregue e uma tarefa sem gabarito. As autorias ficaram ocultas na leitura, embora o estilo de Markdown e os campos estruturados sejam distinguíveis. O parecer técnico confronta depois a proposta com as evidências de cada entrevista. As conclusões dizem respeito às execuções observadas.

## Memorando corrigido

As três entrevistas respeitaram o encerramento imediato. Os três leitores independentes recuperaram a conferência da lista, a comparação de todos os códigos com o papel, a exclusão do envio de PDF e a escolha entre aviso e bloqueio após a reunião com o depósito.

O caso distingue o resultado visto pelo cliente da saída da especialista. Na versão publicada, o plano deixou em aberto a autorização da retirada e a origem dos códigos. A proposta bruta omitiu os tópicos Atores e Contexto técnico. O MadHive recuperou essas pendências ao compor o documento. A versão publicada recebeu seis pareceres positivos sobre o conteúdo final e **reprovou** nas duas verificações de origem. A candidata apresentou os seis tópicos com evidências na própria saída e passou nos seis critérios. Nenhuma marcou a entrevista como suficiente para fechar o escopo.

## Calculadora

A skill fez sete perguntas. As duas variantes iniciais da Flora fizeram duas interações, uma pergunta pela base do desconto e uma oferta de aprofundamento. Nas três leituras, os leitores obtiveram R$ 102 e R$ 57, aplicando 10% de desconto somente aos cadernos e somando a entrega integral uma única vez.

A diferença apareceu ao reabrir a calculadora. A skill obteve da cliente a exigência de descartar o pedido ao fechar, o exemplo numérico de aceite e a conferência dos centavos. Os leitores das propostas da Flora não conseguiram dizer se o último pedido seria restaurado. A dispensa de histórico é compatível tanto com salvar o estado atual quanto com limpar os campos.

A skill também esclareceu que não há data fixa, o orçamento da encomenda está indefinido, não cabe mensalidade ou computador novo e a linguagem fica livre. A Flora tomou as condições de uso como cobertura de Restrições. A [definição do cartão](../../definitions/cards/operation.json) aceita uma restrição contextualizada. Isso explica por que a regra do cartão pode ser satisfeita sem resolver o conjunto de decisões da dimensão. O custo e a equipe ficaram desconhecidos.

Há limites na própria referência. A skill marcou a prioridade da usuária como inferida. O teste pela usuária não explica quem formalmente aceita a entrega. Os dois textos da Flora também não têm confirmação da cliente sobre aprovação. Um leitor atribuiu essa autoridade à operadora, o outro apontou a omissão. Não basta que um leitor consiga adivinhar o que coincide com a ficha.

## Remessas

A pergunta mais informativa da skill veio depois de obter um exemplo de como Rui aprovaria o trabalho. A especialista pediu a regra de reenvio para resposta ausente e parcial. No fechamento seguinte, sem resposta vão todos os códigos. Se apenas A foi aceita, vai B junto das novas remessas. O leitor conseguiu reconstituir o teste e identificar Rui como aprovador.

As duas propostas iniciais da Flora trataram o retorno da lista como suficiente para encerrar a conferência. Nenhum dos leitores conseguiu determinar o destino de B. A candidata aprofundou a ausência de resposta depois do primeiro reenvio, sem perguntar por um retorno incompleto. O problema se repetiu em nove interações da publicada e onze da candidata, contando a abertura. Na décima interação, o plano da candidata já marcava Qualidade como resolvida.

A candidata registrou as 21h, identificou o aprovador e distinguiu a proteção já existente no depósito. O horário não apareceu na proposta da skill. Em compensação, a skill registrou a meta flexível de um mês, uma desenvolvedora, a impossibilidade de contratar serviços, a preferência por adiar a estreia para garantir integridade e os relatórios posteriores. Nenhuma proposta esclareceu todas as exclusões.

## Atualização do sistema de reservas

Todas as variantes descobriram que apenas um atendente pode confirmar uma disputa pelo mesmo horário e que o MySQL é obrigatório enquanto o PHP pode mudar. A skill cobriu em sete perguntas as regras de indisponibilidade dos dois canais, o sigilo dos nomes, os limites de equipe e licenças, a possibilidade de adiar a estreia, a aprovação pelo diretor e a comprovação da migração das 12 reservas futuras. Não recuperou o destino das 48 encerradas, a preferência por Vue, a meta de cinco segundos ou o conjunto completo de funções e exclusões.

No marco de sete perguntas, a publicada tinha seis dimensões resolvidas no plano, a candidata cinco. Ambas ainda precisavam identificar responsabilidades. Nas propostas finais a publicada diferenciou idiomas e acesso nos dois canais. A candidata identificou os dados das 12 reservas futuras. Nenhum dos dois leitores conseguiu explicar a queda de rede. O diálogo separou em muitos turnos o acesso à TV, a identificação e o idioma. A candidata investigou quem aprova **uma reserva** sem identificar quem aprova **o piloto**.

## Resultado anterior a uma nova hipótese

| Grupo | Flora publicada | Candidata da revisão 4 |
| --- | ---: | ---: |
| Replanejamento | 9/15 | 15/15 |
| Próxima pergunta | 4/9 | 9/9 |
| Síntese | 0/7 | 7/7 |
| Entrevista integral | 0/4 | 1/4 |
| Total de execuções aprovadas | 13/35 | 32/35 |
| Pareceres sobre expectativas anteriores | 46/58 | 58/58 |
| Pareceres sobre as novas metas | 16/41 | 18/41 |
| Total de pareceres positivos | 62/99 | 76/99 |

Na publicada, o caso do vídeo de skate ficou inconclusivo. A pergunta sobre o último trecho visível não distinguia o fim do conteúdo do sinal de parada da gravação. A candidata não teve avaliações inconclusivas.

| Entrevista | Perguntas Sapient | Perguntas publicada | Perguntas candidata | Metas atendidas pela publicada | Metas atendidas pela candidata |
| --- | ---: | ---: | ---: | ---: | ---: |
| Memorando | 0 | 0 | 0 | 6/6 | 6/6 |
| Calculadora | 7 | 2 | 2 | 6/11 | 6/11 |
| Remessas | 9 | 9 | 11 | 1/12 | 3/12 |
| Reservas | 7 | 14 | 12 | 3/12 | 3/12 |

As duas variantes executaram 158 chamadas cada, incluindo o simulador e os passos internos dos 35 testes. O ensaio externo teve 26 chamadas da skill e 22 de Melvin. O CLI da referência recuperou dez respostas HTTP 429 com espera automática. As chamadas das duas variantes iniciais terminaram sem necessidade de repetir um passo pelo controlador.

## Hipótese 1 — verificar a dimensão antes de encerrar o tópico

Nas entrevistas de calculadora, remessas e reservas, a publicada e a candidata anterior chegaram a marcar as oito dimensões como `resolved` mesmo sem evidência para todas as metas. Uma regra da operação ocupou o lugar dos limites de execução do projeto. Um resultado feliz substituiu o exemplo de aceite e a pergunta sobre papéis operacionais substituiu o aceite do produto.

Testar uma orientação geral no **planejamento da candidata em laboratório**. Tratar o primeiro achado como evidência parcial enquanto houver decisões pertinentes ainda sem cobertura na dimensão. Dar ao próximo turno uma lacuna concreta que permita colher várias condições da mesma decisão. Manter a regra de uma pergunta por vez, a dispensa do que não se aplica, a preservação de decisões adiadas e a prioridade de uma questão operacional que impede entender o produto.

Antes do teste, mantiveram-se as 99 avaliações e a comparação das decisões corretas da skill. O controle de excesso é o memorando e a suíte anterior continua integral. A prova inédita permanece isolada. Nenhum critério deve ser alterado para acomodar a hipótese.

### Resultado da primeira hipótese

A tentativa `903bb8b3f51ece6c` teve 250 chamadas concluídas e uma resposta técnica descartada. O memorando continuou sem perguntas e passou. As três propostas restantes falharam na suficiência.

| Caso | O que já estava claro no marco da skill | O que veio depois ou continuou sem resposta |
| --- | --- | --- |
| Calculadora | Em cinco perguntas, a cliente forneceu o exemplo de cálculo, explicou quem prioriza, testa e aceita, detalhou custos e equipe e manteve o arredondamento de frações de centavo em aberto. | A entrevista terminou sem esclarecer a reabertura, o PDF futuro ou a liberdade de linguagem. |
| Remessas | Até a décima interação já havia retorno parcial e ausente, exemplo A/B, horário, prazo flexível, equipe e limite de contratação. | Em 16 interações, o leitor conseguiu reproduzir o teste e o reenvio correto. Faltou identificar a garantia do depósito contra duplicidade e o que pode ceder se a data conflitar com a integridade. |
| Reservas | Em sete perguntas havia disputa, TV, MySQL, 12 reservas futuras, conferência, aprovador e prazo. | A queda de rede veio na 13ª, o destino das 48 encerradas na 15ª e o tempo de atualização após cancelar na 22ª. A entrevista terminou na 27ª. O leitor explicou a transição e o comportamento dos canais. Faltaram a independência das quadras, a preferência por Vue e os planos para a terceira quadra. |

O simulador associou Rui à aprovação do fechamento em remessas. A ficha o designa para aprovar o resultado da entrega. Essa diferença levou a perguntas sobre uma possível tela de acompanhamento por Rui. A execução permaneceu no resultado. A dúvida não sustenta a criação de um cartão de interface ou uma regra sobre depósitos.

## Hipótese 2 — separar abertura e aprofundamento

O ensaio da primeira hipótese perdeu três proteções de replanejamento. Duas respostas que encerravam a dúvida de acesso durante a queda passaram a exigir outro dado. Na outra, o plano reabriu a consulta no coletor em vez de preservar somente a pendência do escritório. No controle de umidade, as três perguntas ficaram amplas demais para determinar quando desligar o aparelho.

A segunda hipótese limita a revisão de cobertura ao primeiro planejamento, antes da primeira pergunta. A abertura pode indicar lacunas amplas. Depois, a orientação aceita na revisão 4 retoma as lacunas existentes e aprofunda uma decisão por vez. A regra depende da etapa da conversa, nunca do domínio, nome do ensaio, respostas esperadas ou resultado desejado.

O novo ensaio usou uma cópia isolada do laboratório cuja assinatura antes da edição foi conferida contra a primeira hipótese. Os critérios permanecem os mesmos. Espera-se recuperar as proteções de escopo e precisão, mantendo o ganho na investigação de responsabilidades e restrições. Se as decisões encontradas anteriormente pela skill permanecerem sem cobertura, ou se uma proteção falhar, a mudança continua reprovada.

### Resultado da segunda hipótese

A tentativa `a80cedd95e37db98` recuperou as 31 execuções protegidas e os 58 pareceres anteriores. O memorando passou com zero perguntas. Houve ganho de conteúdo nas entrevistas que exigiam aprofundamento.

- **Calculadora.** Em sete perguntas, a proposta permitiu obter os dois totais e explicar que o pedido é descartado ao fechar. A cliente confirmou quem testa e dá o aceite. Ficaram ausentes quem prioriza e a possibilidade de gerar PDF daqui a seis meses.
- **Remessas.** No marco de dez interações já havia envio às 21h, retorno dos códigos aceitos, recuperação do retorno parcial ou ausente e responsável pelo aceite. A 14ª obteve a comprovação de uma separação por código. O leitor conseguiu explicar a rotina e seu teste. Não descobriu que o próprio depósito já evita a duplicação. Prazo, equipe, custo, limites de escopo e evolução ficaram sem cobertura.
- **Reservas.** Na sétima pergunta já havia disputa, acesso visual à TV, PHP livre, MySQL obrigatório, aprovador, prazo, equipe, licenças e cinco segundos para atualizar o painel. A oitava recuperou as 12 futuras e as 48 encerradas. A 14ª completou a queda de rede nos dois canais. A 16ª explicitou as garantias que o prazo não poderia sacrificar. Em 25 perguntas, o leitor conseguiu planejar a transição, mas faltaram os navegadores Windows na rede da escola, a independência das quadras, a exclusão dos pagamentos, a preferência por Vue e o futuro. Ficaram abertas a duração da migração, a necessidade de avisos escritos no balcão e a atribuição do acompanhamento após o lançamento.

## Decisão sobre as duas hipóteses

> [!IMPORTANT]
> Ambas foram reprovadas. A Flora publicada, a candidata anterior, a suíte da revisão 4 e o objetivo das entrevistas permanecem como estavam. O caso inédito de transferência continua reservado, sem ter sido usado para orientar o treinamento.

| Indicador | Candidata anterior | Hipótese 1 | Hipótese 2 |
| --- | ---: | ---: | ---: |
| Execuções anteriores aprovadas | 31/31 | 25/31 | 31/31 |
| Pareceres anteriores positivos | 58/58 | 54/58 | 58/58 |
| Memorando | 6/6 | 6/6 | 6/6 |
| Calculadora | 6/11 | 6/11 | 8/11 |
| Remessas | 3/12 | 7/12 | 6/12 |
| Reservas | 3/12 | 6/12 | 7/12 |
| Novas metas atendidas | 18/41 | 25/41 | 27/41 |
| Pareceres positivos no conjunto | 76/99 | 79/99 | 85/99 |
| Tarefas de leitura independente cumpridas | 1/4 | 3/4 | 4/4 |
| Entrevistas aprovadas integralmente | 1/4 | 1/4 | 1/4 |
| Execuções aprovadas no conjunto | 32/35 | 26/35 | 32/35 |
| Perguntas e ofertas nas quatro entrevistas | 25 | 48 | 46 |
| Chamadas concluídas na suíte | 158 | 250 | 242 |

A leitura independente é um dos critérios de cada entrevista. A segunda hipótese permitiu resolver as quatro tarefas, inclusive a transição de reservas e a recuperação de remessas. Ganhou 13 critérios e perdeu quatro em relação à candidata anterior. As perdas foram o escopo da calculadora e a evolução futura dos três produtos. Nenhuma dessas quatro expectativas já fazia parte das 58 proteções aceitas. Na primeira hipótese, dois pareceres anteriores ficaram inconclusivos e dois foram negativos. Duas outras execuções falharam na verificação estrutural do plano, apesar de pareceres positivos sobre o texto.

A comparação por decisão com a skill ainda reprova a segunda hipótese. A skill documentou a possibilidade do PDF, os limites de contratação e a preferência por adiar a estreia das remessas, além da plataforma do balcão. A nova tentativa perdeu essas informações. Descobrir o horário das 21h e a destinação das 48 reservas encerradas melhora os respectivos briefings, mas a homologação exige conservar também o que a referência obteve corretamente. Uma execução por entrevista em cada versão permite localizar as diferenças observadas, sem estimar a frequência delas em produção.

## O impedimento para a próxima hipótese

As novas orientações melhoraram decisões pontuais. **Nenhuma aumentou o número de entrevistas completas aprovadas.** Na calculadora, por exemplo, as duas descobriram que a cliente ainda não fixou o orçamento. Esse dado é fiel à ficha e as duas registraram uma pendência de Restrições. A candidata anterior chegou ao futuro e ao PDF, mas sequer tinha investigado o orçamento.

No [planejamento de rodadas](../../tools/knowledge-lab/RoundSchedule.php), um cartão obrigatório adiado continua pendente, sai da fila de perguntas e impede a oferta de aprofundamento nos preferenciais. É uma [regra já testada](../../aplicacao/tests/Unit/RoundScheduleTest.php). Futuro é preferencial. A [verificação de entrevista](../../tools/knowledge-lab/InterviewBenchmark.php) exige que as oito dimensões destes três casos estejam resolvidas. Em remessas, a segunda tentativa parou com a regra após o segundo reenvio em aberto. Em reservas, a primeira aguardou a origem das contas e a eventual migração de outros cadastros.

> [!IMPORTANT]
> Não se deve inventar uma decisão para liberar a fila, insistir com o cliente ou remover o requisito de cobertura para aprovar o resultado. O próximo passo é testar em separado se a informação ausente é necessária ao Briefing e se bloqueia a investigação de outra dimensão.

Antes da próxima alteração, registrar um par de provas com falas de mesmo formato e consequências diferentes.

| Situação | Resultado a preservar |
| --- | --- |
| O cliente não fixou uma verba, sabe quais custos não aceita e quer continuar. | Registrar os limites, preservar a incerteza sobre o valor e permitir tratar as demais dimensões pertinentes. Não atribuir um teto, prometer viabilidade ou insistir na mesma pergunta. |
| A autorização para entregar mercadoria depende de uma decisão após uma reunião. | Manter a liberação pendente, sem deduzir a regra nem declarar cobertura mínima. Respeitar um pedido de encerramento mesmo que ainda existam assuntos úteis. |

Para cada caso, comparar o achado na fala, a classificação da Flora, a fila efetiva do MadHive e a pendência entregue ao leitor. Se a mudança necessária for na política de rodadas, registrar a alteração de requisito antes de alterar o teste correspondente. A comparação desta página continua valendo com as regras originais.

## Como conferir os totais

A partir da raiz do projeto, o [relatório de leitura](../../tools/knowledge-lab/reports/compare.php) compara as tentativas cifradas disponíveis no ambiente de origem. Não chama o executor. A primeira tentativa fornecida é a referência das diferenças. Neste exemplo, é a candidata anterior às duas hipóteses.

```sh
php tools/knowledge-lab/reports/compare.php dca4ffe77183151f d33f5d9880cef3b1 903bb8b3f51ece6c a80cedd95e37db98
```

`totals` e `groups` separam execuções de pareceres. Uma execução com perda na proposta bruta continua reprovada mesmo que todos os pareceres sobre o texto final sejam positivos. `lostPasses` mostra as repetições aprovadas que deixaram de passar. `lostChecks` e `gainedChecks` comparam expectativas individuais, mesmo em cenários que continuaram reprovados. O relatório exige o mesmo manifesto, modelo e esforço. As propostas da skill foram avaliadas em separado, sem simular aprovações de casos internos ou atribuir à skill uma pontuação na suíte da Flora.

## Reprodução do experimento

O plano inicial da primeira hipótese não chegou ao modelo por uma falha na criação do processo no Windows. A soma dos argumentos montados pelo BigHeads já tinha 32.685 caracteres antes das opções da aplicação e do escape do Windows. A tentativa `c893204dc8003b88` foi descartada, sem avaliações. Após compactar a orientação e reservar novamente todos os casos, os argumentos passaram a 31.666 caracteres na mesma medição e o CLI iniciou. Em `memorando.1` a primeira execução do plano não ofereceu uma citação literal válida para Prioridades. O laboratório recusou a resposta. A retomada desse passo técnico produziu uma proposta avaliável.

O complemento abaixo foi ensaiado no laboratório e removido depois da avaliação. A primeira hipótese o antepôs à orientação experimental de replanejamento da revisão 4 em cada planejamento. A segunda fez isso somente quando o histórico tinha a primeira fala do cliente. Nos demais planejamentos usou a orientação da revisão 4 sem o complemento. A conferência de suficiência, a extração, o simulador e a síntese permaneceram iguais.

<details>
<summary>Texto experimental para reproduzir as duas tentativas</summary>

```text
Na abertura, confira a dimensão inteira antes de marcar resolved. O mínimo do cartão
é um achado. Para os tópicos alcançados pela fala, preserve em finding o que tem fonte.
Se faltar uma destas decisões pertinentes, mantenha open com seu alcance em gap:
- Quem opera, prioriza, testa e aceita a entrega? Aprovar uma operação é outra função.
- O que cada público pode ver e fazer, em qual ambiente, com e sem conexão?
- O que entra agora, pode esperar ou fica fora? Em conflito real, o que pode ceder?
- Quais limites de prazo, equipe e orçamento existem além das condições de operação?
- Quais dependências e integrações existem, são impostas ou livres? Em mudanças,
  o que preservar e descartar, como conferir a transição?
- Como o cliente provará o sucesso? Obtenha exemplo de aceite com resultado esperado
  e outras exigências essenciais. Em conjuntos confira êxito parcial e o destino das
  partes pendentes. Descrever a função não substitui a verificação.
Prefira uma pergunta aberta sobre a decisão inteira antes de sondagens estreitas.
Reúna aspectos da mesma decisão. Respeite dispensas, adiamentos e encerramento.
Não amplie revisões pontuais nem reabra definições sem motivo.
```

</details>
