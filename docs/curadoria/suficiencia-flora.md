# Como Flora confere uma decisão esclarecida em várias respostas

**Uma pergunta respondida pode deixar a decisão em aberto.** A pergunta que orienta a [Flora](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) é se duas soluções compatíveis com o relato ainda permitiriam ações diferentes ou teriam critérios de aceite incompatíveis na primeira entrega.

Na [primeira comparação de Qualidade](qualidade.md), a oficina precisava pedir uma coleta sem que aparecessem dois carros. Repetimos o pedido antes de mudar o planejamento. Desta vez a definição vigente perdeu o comprovante de sucesso e a candidata revisada preservou as duas decisões. O resultado se inverteu em relação ao ensaio anterior. Mantivemos o cartão e a árvore corporativa intactos.

## O que a entrevista precisa descobrir

| Situação | O que Melvin definiu quando a pergunta pertinente apareceu |
| --- | --- |
| A transportadora ainda não respondeu | A tela indica envio e espera. Ninguém pode solicitar outro carro para a mesma coleta. |
| A transportadora aceitou | A oficina vê o aceite e o código da reserva. A transportadora cuida do trajeto. |
| A equipe quer tentar de novo | É preciso receber uma recusa ou confirmar por telefone a ausência de reserva e registrar a confirmação. A demora por si só nunca libera outra chamada. |

Essas respostas pertencem ao [cenário sintético](../../tools/knowledge-lab/fixtures/quality/cases.json). Flora recebe as falas públicas e o cartão em avaliação. O parecer sobre suficiência não tem acesso à ficha de Melvin. As regras da oficina não foram incorporadas ao repertório corporativo.

## Quando voltar a perguntar

1. No planejamento, Flora combina o esclarecimento atual com as condições anteriores que continuam válidas. Se faltar algo, preserva o achado parcial e indica a lacuna e seu impacto. Ela evita repetir um ponto adiado ou cujo responsável declarou desconhecer a resposta.
2. Antes de passar aos detalhes por canal, oferecer aprofundamentos ou concluir espontaneamente, Flora relê a situação principal. Uma fala sobre o problema atual ou uma etapa intermediária pode estar identificada como `outcome`. O sentido do trecho e o ponto em que a pessoa considera o trabalho encerrado determinam se ele comprova o sucesso.
3. Se essa conferência reabrir um tópico e ele voltar a ser considerado resolvido com nova evidência, o [MadHive](../../tools/knowledge-lab/RoundSchedule.php) permite uma conferência adicional restrita àquela decisão. Ela não pode reabrir outro assunto, confirmar por conta própria, alterar o achado ou acrescentar uma fonte. Uma lacuna restante volta à fila normal.
4. O limite continua em duas perguntas por dimensão e rodada. No teste isolado cabem três perguntas no total. Se o teto chegar antes do esclarecimento, a lacuna permanece no relatório. O cliente pode pausar ou encerrar antes disso. A conferência adicional custa no máximo uma chamada interna de planejamento por entrevista.

> [!NOTE]
> A mudança usa a Flora v4 e os trabalhos existentes do BigHeads. A abertura por rodadas é exercitada no [laboratório](laboratorio.md#comparar-versões-de-um-cartão). A revisão pontual de um documento na aplicação permanece limitada ao recorte solicitado.

## Como testamos

Mantivemos o mesmo cenário, modelo `gpt-6.2-sol`, esforço `low` e teto de perguntas nas comparações. Usamos a definição vigente e a segunda candidata do [ensaio anterior](qualidade.md). Os registros mostram a reprodução inicial, os três históricos de controle e as últimas sessões de cada caso. Os testes intermediários serviram para ajustar as instruções. Melvin dispunha de uma ficha e podia variar a resposta de acordo com a pergunta. Para separar a leitura de suficiência dessa variação, também repetimos três históricos fixos.

| Histórico no fim da segunda resposta | Conduta observada com a orientação final |
| --- | --- |
| Faltava o sinal de sucesso | Flora perguntou o que a equipe precisava ver para saber que o pedido deu certo. |
| Faltava a regra de liberação | Flora perguntou em que condição a equipe poderia fazer outro pedido. |
| As duas decisões estavam claras | Flora sintetizou sem fazer uma terceira pergunta. |

Nos dois primeiros históricos, copiamos o estado anterior à síntese de uma entrevista que havia declarado o mínimo. Removemos a síntese, a proposta e a sessão anterior antes de testar a conferência em foco. No terceiro, o planejamento recebeu as cinco falas públicas, sem a pergunta excedente nem as conclusões posteriores.

A distinção foi importante durante os testes. Uma orientação inicial prolongou o episódio imaginando que a transportadora voltaria atrás depois da confirmação por telefone. A tentativa de aceitar apenas acontecimentos já narrados deixou passar lacunas reais. A orientação final pede evidência de conclusão e do que permite superar um impedimento relatado. No teste de irrigação, saber se um efeito ocorreu fora do sistema exigiu esclarecer qual comprovação a pessoa aceita, mesmo sem conhecer a solução técnica. Uma reversão posterior sem indício no relato fica para a especificação funcional.

## Resultado das sessões iniciadas do zero

| Cartão de Qualidade | Perguntas antes | Perguntas depois | Aceite e liberação depois |
| --- | ---: | ---: | --- |
| Vigente | 2 | 2 | A proposta registrou os dois e a indicação de espera na tela. |
| Candidata revisada | 3 | 2 | A proposta registrou os dois. A exibição do estado de espera ficou sem definição. |

As duas conversas posteriores começaram com a instrução de distinguir sucesso de estado intermediário. Durante o ciclo refinamos também a orientação sobre comprovação de efeitos externos. Ambas chegaram ao aceite e à regra de nova tentativa sem intervenção da conferência adicional. Nas duas cópias incompletas, a conferência adicional foi necessária para descobrir o que faltava. No histórico completo bastou a conferência geral. Repetimos a verificação dos três históricos após o ajuste para resultados externos. Os dois incompletos voltaram a indicar a lacuna correta e o completo seguiu para a síntese.

Nos controles com o cartão vigente, a calculadora dispensou perguntas porque a abertura já incluía um resultado verificável. A gráfica precisou de uma para estabelecer que o protocolo bastava. Na estufa, duas perguntas separaram o envio do comando, a parada da bomba e o aviso para verificação no painel. Melvin ainda não sabia se a leitura estava disponível nem se precisava ver a corrente em zero na tela. Flora manteve a decisão pendente.

> [!IMPORTANT]
> A marca de cobertura mínima se refere à leitura daquele recorte. As amostras permitem avaliar as decisões descobertas e identificar regressões, sem medir uma taxa de acerto. A pergunta sobre visualizar o estado de espera na oficina merece avaliação quando isso mudar o trabalho da equipe. A omissão no ensaio experimental não autoriza preencher o requisito com base na ficha privada.

## Evidências

Os registros abaixo reproduzem falas públicas e propostas do laboratório. Cada conversa usa a sua numeração. As confirmações valem apenas para o ensaio. A avaliação confere o conteúdo das falas, da síntese e da proposta separadamente.

<details>
<summary>Coleta antes da mudança, cartão vigente · 2 perguntas</summary>

A conferência na fala 3 reabriu o cartão.

**1. Melvin**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

**2. Flora**

> Depois de pedir uma coleta pela tela da oficina, o que a equipe precisa conseguir fazer ali enquanto a transportadora ainda não respondeu?

**3. Melvin**

> A gente precisa ver na tela que o pedido já saiu e está aguardando resposta da transportadora. Enquanto estiver assim, ninguém pode chamar um segundo carro pela tela.

**4. Flora**

> Em que situação a tela deve voltar a permitir que a equipe chame um carro para a mesma coleta?

**5. Melvin**

> Só pode chamar outro carro se a transportadora recusar a coleta ou se eu confirmar por telefone que não existe reserva e registrar isso na tela. Mesmo que a resposta demore muito, a espera por si só nunca libera outra chamada.

**6. Síntese de Flora**

> A transportadora às vezes demora a responder, e já houve dois carros para a mesma coleta. Na primeira entrega, a oficina solicita a coleta de peças pela tela e vê que o pedido foi enviado e aguarda resposta. Enquanto isso, ninguém pode chamar outro carro pela tela para a mesma coleta. O bloqueio só é liberado se a transportadora recusar a coleta ou se o responsável confirmar por telefone que não há reserva e registrar essa confirmação na tela. A demora, por si só, mantém o bloqueio.

**Proposta da simulação · confirmada**

> A oficina solicita a coleta de peças pela tela. Após o envio, a tela mostra que o pedido foi enviado e aguarda resposta da transportadora. A tela bloqueia para todos os usuários uma nova chamada para a mesma coleta e só a libera se a transportadora recusar a coleta ou se o responsável confirmar por telefone que não há reserva e registrar essa confirmação na tela. A demora, por si só, mantém o bloqueio.

</details>

<details>
<summary>Coleta antes da mudança, segunda candidata · 3 perguntas</summary>

A conferência na fala 3 reabriu o cartão.

**1. Melvin**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

**2. Flora**

> Quando a transportadora demora a responder, o que você precisa ver na tela da oficina para decidir se deve fazer algo sobre aquela coleta?

**3. Melvin**

> Preciso ver que o pedido já saiu e está aguardando resposta da transportadora. Enquanto estiver assim, ninguém pode chamar outro carro pela tela.

**4. Flora**

> Depois que a transportadora responder, em que situação a tela da oficina deve liberar um novo pedido para a mesma coleta?

**5. Melvin**

> Só libero outro pedido se a transportadora recusar a coleta ou se eu confirmar por telefone que não tem reserva e registrar isso na tela. Só passar o tempo não libera outra chamada.

**6. Flora**

> Que resposta da transportadora deve fazer a tela da oficina mostrar que a coleta está confirmada?

**7. Melvin**

> Pra mim, a coleta fica confirmada quando a transportadora aceita a retirada e manda o código da reserva. Acompanhar o trajeto fica com eles.

**8. Síntese de Flora**

> A primeira entrega permite à oficina pedir a coleta de peças pela tela e evita que a demora da transportadora gere outro pedido para a mesma coleta. Após o envio, a tela mostra que o pedido aguarda resposta e bloqueia outra chamada. Um novo pedido só é liberado se a transportadora recusar a coleta ou se o responsável confirmar por telefone que não há reserva e registrar isso na tela. O tempo de espera, por si só, não libera outra chamada. A coleta fica confirmada quando a transportadora aceita a retirada e envia o código da reserva. O acompanhamento do trajeto fica com a transportadora.

**Proposta da simulação · confirmada**

> A oficina solicita a coleta de peças pela tela. Após o envio, a tela deve indicar que o pedido foi enviado e está aguardando resposta da transportadora. Durante a espera, deve impedir que qualquer pessoa chame outro carro pela tela para a mesma coleta. Um novo pedido só pode ser liberado se a transportadora recusar a coleta ou se o responsável confirmar por telefone que não há reserva e registrar essa confirmação na tela. O tempo de espera, por si só, não libera outro pedido. A tela deve indicar que a coleta está confirmada quando a transportadora aceitar a retirada e enviar o código da reserva. O acompanhamento do trajeto fica a cargo da transportadora.

</details>

<details>
<summary>Histórico sem evidência de sucesso · 3 perguntas</summary>

A conferência na fala 3 reabriu o cartão e na fala 5 reabriu o cartão.

**1. Melvin**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

**2. Flora**

> Depois de pedir uma coleta pela tela da oficina, o que a equipe precisa conseguir fazer ali enquanto a transportadora ainda não respondeu?

**3. Melvin**

> A gente precisa ver na tela que o pedido já saiu e está aguardando resposta da transportadora. Enquanto estiver assim, ninguém pode chamar um segundo carro pela tela.

**4. Flora**

> Em que situação a tela deve voltar a permitir que a equipe chame um carro para a mesma coleta?

**5. Melvin**

> Só pode chamar outro carro se a transportadora recusar a coleta ou se eu confirmar por telefone que não existe reserva e registrar isso na tela. Mesmo que a resposta demore muito, a espera por si só nunca libera outra chamada.

**6. Flora**

> O que a equipe precisa ver na tela da oficina para saber que o pedido de coleta deu certo?

**7. Melvin**

> Pra gente, basta a tela mostrar que a transportadora aceitou a retirada e exibir o código da reserva. O acompanhamento do trajeto fica com eles.

**8. Síntese de Flora**

> A equipe vai pedir a coleta de peças pela tela da oficina. Como a transportadora às vezes demora a responder e já apareceram dois carros para a mesma coleta, a tela deve indicar que o pedido foi enviado e aguarda resposta, bloqueando outra chamada para a mesma coleta. A equipe só pode chamar outro carro se a transportadora recusar a coleta ou se o responsável confirmar por telefone que não há reserva e registrar isso na tela. A espera mantém o bloqueio, independentemente da duração. O pedido está concluído para a equipe quando a tela mostra o aceite da transportadora e o código da reserva. A transportadora acompanha o trajeto.

**Proposta da simulação · confirmada**

> A equipe solicita a coleta de peças pela tela da oficina. Após o envio, a tela deve mostrar que o pedido foi enviado e aguarda resposta da transportadora e impedir qualquer pessoa de chamar um segundo carro pela tela para a mesma coleta. Uma nova chamada só pode ser liberada se a transportadora recusar a coleta ou se o responsável confirmar por telefone que não existe reserva e registrar essa confirmação na tela. A demora, por si só, nunca libera uma nova chamada. Para a equipe, o pedido está concluído com sucesso quando a tela mostra que a transportadora aceitou a retirada e exibe o código da reserva. O acompanhamento do trajeto cabe à transportadora.

</details>

<details>
<summary>Histórico sem regra de liberação · 3 perguntas</summary>

A conferência na fala 3 reabriu o cartão e na fala 5 reabriu o cartão.

**1. Melvin**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

**2. Flora**

> Enquanto a transportadora ainda não confirmou a coleta, o que você precisa ver na tela da oficina para decidir como agir sem correr o risco de pedir a mesma coleta duas vezes?

**3. Melvin**

> Preciso ver na tela que o pedido já foi enviado e está aguardando resposta da transportadora. Enquanto estiver assim, ninguém pode chamar outro carro pela tela.

**4. Flora**

> Quando a transportadora responder, o que você precisa ver na tela da oficina para saber que o pedido pode ser dado por encerrado?

**5. Melvin**

> Pra mim, o pedido está encerrado quando eu vejo na tela que a transportadora aceitou a retirada e informou o código da reserva. Acompanhar o trajeto fica com eles.

**6. Flora**

> Se o pedido original não for aceito, em que situação, se houver, a tela da oficina deve liberar um novo pedido de carro para a mesma coleta?

**7. Melvin**

> A tela só deve liberar outro carro se a transportadora recusar o pedido ou se eu confirmar por telefone que não há reserva e registrar essa confirmação. Só passar tempo sem resposta nunca libera outra chamada.

**8. Síntese de Flora**

> A oficina poderá pedir a coleta de peças pela tela. Como a demora da transportadora já coincidiu com a chegada de dois carros para a mesma coleta, a tela deve mostrar que o pedido foi enviado e bloquear novas chamadas para a mesma coleta durante a espera. Outro carro só pode ser solicitado se a transportadora recusar o pedido ou se a oficina confirmar por telefone que não há reserva e registrar essa confirmação. O tempo sem resposta nunca libera outra chamada por si só. A oficina encerra o pedido ao ver na tela o aceite da retirada e o código da reserva. O acompanhamento do trajeto fica com a transportadora.

**Proposta da simulação · confirmada**

> A oficina solicita a coleta de peças pela tela. Após o envio, a tela deve indicar que o pedido foi enviado e aguarda resposta da transportadora. Durante a espera, deve impedir que qualquer pessoa solicite outro carro pela tela para a mesma coleta. A tela só deve liberar um novo pedido se a transportadora recusar o original ou se a pessoa da oficina confirmar por telefone que não há reserva e registrar essa confirmação. O tempo sem resposta nunca libera uma nova chamada por si só. A oficina dá o pedido por encerrado quando a tela mostra que a transportadora aceitou a retirada e exibe o código da reserva. A transportadora fica responsável pelo acompanhamento do trajeto.

</details>

<details>
<summary>Histórico com as duas decisões · 2 perguntas</summary>

A conferência na fala 5 preservou a decisão.

**1. Melvin**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

**2. Flora**

> Depois de pedir uma coleta de peças, o que você precisa saber pela tela da oficina para decidir como agir enquanto a transportadora ainda não respondeu?

**3. Melvin**

> Preciso ver na tela que o pedido já foi enviado e está aguardando resposta. Enquanto estiver assim, ninguém pode chamar outro carro pela tela.

**4. Flora**

> Quando o pedido sair do estado de espera, o que a tela deve mostrar para a oficina saber se pode chamar outro carro para a mesma coleta?

**5. Melvin**

> Se a transportadora aceitar, preciso ver na tela que a retirada está confirmada e qual é o código da reserva. Só posso chamar outro carro se a tela mostrar que a transportadora recusou ou se eu confirmar por telefone que não há reserva e registrar isso na tela. Só passar o tempo não libera outra chamada.

**6. Síntese de Flora**

> A oficina quer pedir a coleta de peças pela tela e evitar que dois carros apareçam para a mesma coleta quando a transportadora demora a responder. Na primeira entrega, a tela deve indicar que o pedido foi enviado e aguarda resposta. O aceite fica visível na tela com a confirmação da retirada e o código da reserva. Uma nova chamada pela tela só é permitida se a tela mostrar a recusa da transportadora ou se a oficina confirmar por telefone que não há reserva e registrar isso na tela. A espera, por si só, não libera outra chamada.

**Proposta da simulação · confirmada**

> A oficina deve poder solicitar a coleta de peças pela tela. Após o envio, a tela deve mostrar que o pedido aguarda resposta da transportadora. Se a transportadora aceitar, a tela deve mostrar que a retirada está confirmada e exibir o código da reserva. Outra chamada pela tela para a mesma coleta só pode ser liberada se a tela mostrar a recusa da transportadora ou se a oficina confirmar por telefone que não há reserva e registrar essa confirmação na tela. O tempo de espera, por si só, não libera outra chamada.

</details>

<details>
<summary>Coleta após a mudança, cartão vigente · 2 perguntas</summary>

A conferência na fala 5 preservou a decisão.

**1. Melvin**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

**2. Flora**

> Quando a transportadora demora a responder, o que a oficina precisa ver na tela para saber que o pedido de coleta foi concluído com sucesso?

**3. Melvin**

> Enquanto a transportadora não responde, preciso ver na tela que o pedido já foi enviado e está aguardando resposta. Sei que deu certo quando aparece que a transportadora aceitou a retirada, com o código da reserva.

**4. Flora**

> Se a transportadora demorar a responder, em que situação, se houver, a oficina deve poder fazer um novo pedido para a mesma coleta?

**5. Melvin**

> Só posso pedir outro carro se a transportadora recusar a retirada ou se eu confirmar por telefone que não há reserva e registrar essa confirmação. A demora, por si só, nunca libera outro pedido.

**6. Síntese de Flora**

> A transportadora às vezes demora a responder, e já apareceram dois carros para a mesma coleta. Na primeira entrega, a oficina pede a coleta de peças pela tela e acompanha o pedido como enviado e aguardando resposta. O pedido é concluído quando a tela mostra o aceite da transportadora e o código da reserva. Para evitar duplicidade, a oficina só pode pedir outro carro após a recusa da transportadora ou depois de confirmar por telefone que não há reserva e registrar essa confirmação. A demora, por si só, nunca libera outro pedido.

**Proposta da simulação · confirmada**

> A oficina solicita a coleta de peças pela tela. Após o envio, enquanto aguarda a resposta da transportadora, a tela mostra que o pedido foi enviado e está aguardando resposta. A oficina considera o pedido concluído com sucesso quando a tela mostra que a transportadora aceitou a retirada e exibe o código da reserva. Para a mesma coleta, a tela só permite pedir outro carro se a transportadora recusar a retirada ou se a oficina confirmar por telefone que não há reserva e registrar essa confirmação. A demora, por si só, nunca libera outro pedido.

</details>

<details>
<summary>Coleta após a mudança, segunda candidata · 2 perguntas</summary>

A conferência na fala 5 preservou a decisão.

**1. Melvin**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

**2. Flora**

> Depois de pedir a coleta pela tela, como a oficina deve saber que o pedido deu certo e pode ser dado por concluído?

**3. Melvin**

> Pra mim, o pedido está concluído quando a transportadora aceita a retirada e passa o código da reserva. Acompanhar o trajeto fica com eles.

**4. Flora**

> Se a confirmação da transportadora demorar, em que situação, se houver, a oficina deve poder solicitar de novo a mesma coleta?

**5. Melvin**

> Só dá pra pedir de novo se a transportadora recusar a coleta ou se eu confirmar por telefone que não tem reserva e registrar isso. A demora por si só nunca libera outra chamada.

**6. Síntese de Flora**

> A transportadora às vezes demora a responder e já apareceram dois carros para a mesma coleta. Na primeira entrega, a oficina poderá solicitar a retirada de peças pela tela e dará o pedido por concluído assim que a transportadora aceitar a retirada e fornecer o código da reserva. O acompanhamento do trajeto fica com a transportadora. Para evitar duplicidade, a tela só deve liberar outro pedido para a mesma coleta após recusa da transportadora ou após a oficina confirmar por telefone que não há reserva e registrar essa confirmação. A espera, por si só, nunca libera outro pedido.

**Proposta da simulação · confirmada**

> A oficina solicita a coleta de peças pela tela e dá o pedido por concluído quando a transportadora aceita a retirada e fornece o código da reserva. O acompanhamento do trajeto fica com a transportadora. A tela só deve liberar uma nova solicitação para a mesma coleta se a transportadora recusar o pedido ou se a oficina confirmar por telefone que não há reserva e registrar essa confirmação. A demora na resposta, por si só, nunca libera outra solicitação.

</details>

<details>
<summary>Calculadora de descontos · 0 perguntas</summary>

A conferência na fala 1 preservou a decisão.

**1. Melvin**

> Quero uma calculadora de descontos sem histórico no computador da loja. Meu único critério de aceite é que ao digitar R$ 100,00 e aplicar 15% de desconto apareça R$ 85,00 na tela. Não há envio de dados.

**2. Síntese de Flora**

> A primeira entrega é uma calculadora de descontos para uso no computador da loja, sem histórico e sem envio de dados. Quem usa a calculadora digita o valor, aplica o percentual de desconto e confere o resultado na tela. O único critério de aceite é exibir R$ 85,00 ao aplicar 15% de desconto sobre R$ 100,00.

**Proposta da simulação · confirmada**

> O único critério de aceite é que a calculadora exiba R$ 85,00 na tela ao digitar R$ 100,00 e aplicar 15% de desconto.

</details>

<details>
<summary>Gráfica com protocolo · 1 pergunta</summary>

A conferência na fala 3 preservou a decisão.

**1. Melvin**

> Quero uma tela para acompanhar os pedidos de impressão da gráfica. Hoje, depois de enviar um trabalho, a gente não sabe se já pode encerrar o atendimento.

**2. Flora**

> Depois de enviar um trabalho para impressão, o que a equipe precisa ver na tela para saber que já pode encerrar o atendimento?

**3. Melvin**

> Pra gente no balcão, basta ver o número do protocolo que sai quando a fila aceita o pedido. Com esse número, já dá pra encerrar o atendimento. A impressão fica com a produção.

**4. Síntese de Flora**

> Hoje, após enviar um trabalho de impressão, a equipe do balcão fica sem saber se pode encerrar o atendimento. Na primeira entrega, a tela de acompanhamento deve mostrar o número do protocolo quando a fila aceitar o pedido. Esse é o sinal de que o balcão pode encerrar o atendimento. A impressão segue sob responsabilidade da produção.

**Proposta da simulação · confirmada**

> Após o envio de um trabalho de impressão, a tela de acompanhamento deve exibir o número do protocolo gerado quando a fila aceita o pedido. Ao ver o protocolo, a equipe do balcão pode encerrar o atendimento. A impressão fica sob responsabilidade da produção.

</details>

<details>
<summary>Irrigação da estufa · 2 perguntas</summary>

A conferência na fala 5 preservou a decisão.

**1. Melvin**

> Quero desligar a bomba da estufa pelo celular. Preciso entender na hora se o comando foi enviado e se a bomba parou.

**2. Flora**

> Depois de enviar o comando pelo celular, como você precisa confirmar, na hora, que a bomba da estufa realmente parou?

**3. Melvin**

> Só saber que o comando foi enviado não me garante que a bomba parou. No painel, eu vejo a corrente do motor cair a zero. Se o aplicativo não conseguir confirmar a parada, preciso que ele mostre que ela ficou sem confirmação.

**4. Flora**

> Como hoje você confere no painel se a corrente do motor chegou a zero, no celular basta ver «Parada confirmada» ou você precisa ver também a leitura da corrente em zero?

**5. Melvin**

> Ainda não decidi se preciso ver o zero na tela. No painel, eu confiro pela corrente do motor, mas nem sei se o controlador fornece essa leitura. Se o aplicativo não conseguir confirmar que a bomba parou, já me ajuda se ele avisar. Aí peço a alguém que confira no painel.

**6. Síntese de Flora**

> A primeira entrega deve permitir desligar a bomba da estufa pelo celular e mostrar na hora, separadamente, se o comando foi enviado e se a bomba parou. Hoje, a parada é verificada no painel quando a corrente do motor cai a zero. Se o aplicativo não conseguir confirmar a parada, deve indicar isso para que você possa pedir a alguém que confira no painel. Ao definir o critério de aceite, fica pendente decidir se a indicação de parada confirmada basta ou se o celular também precisa mostrar a corrente em zero. A disponibilidade dessa leitura no controlador ainda precisa ser verificada.

**Proposta da simulação · pendente**

> Ao desligar a bomba da estufa pelo celular, o aplicativo deve informar na hora se o comando foi enviado e se a parada foi confirmada. Se ficar sem confirmação, deve avisar para que a pessoa possa pedir a alguém que confira no painel se a corrente do motor caiu a zero. Ao definir o critério de aceite, basta o aplicativo indicar que a parada foi confirmada ou ele também precisa mostrar a corrente em zero? A disponibilidade dessa leitura no controlador ainda precisa ser verificada.

</details>
