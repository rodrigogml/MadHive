# Entrevistas de Qualidade

O [relatório de curadoria](qualidade.md) explica os critérios da comparação. Aqui estão as falas públicas de Melvin e Flora e o texto proposto para o Briefing. A abertura de cada caso aparece uma vez. Cada conversa começou em uma sessão independente. As marcas de confirmação e pendência são resultados do ensaio, sem aprovação do fundador.

## Gráfica com protocolo

**Melvin na abertura**

> Quero uma tela para acompanhar os pedidos de impressão da gráfica. Hoje, depois de enviar um trabalho, a gente não sabe se já pode encerrar o atendimento.

<details>
<summary>Vigente · 1 pergunta</summary>

**2. Flora**

> Depois de enviar um pedido para impressão, o que a equipe precisa ver na tela para saber que já pode encerrar o atendimento?

**3. Melvin**

> Se aparecer na tela o número do protocolo que a fila gera quando aceita o pedido, a gente já pode encerrar o atendimento. Daí pra frente é com a produção.

**4. Síntese de Flora**

> Hoje, depois de enviar um trabalho para impressão, a equipe fica sem saber se já pode encerrar o atendimento. Na primeira entrega, a tela de acompanhamento deve mostrar o número do protocolo que a fila gera ao aceitar o pedido. Esse é o sinal para a equipe encerrar o atendimento e para a produção assumir o trabalho.

**Proposta de Flora · confirmada na simulação**

> Após o envio de um pedido de impressão, a tela deve exibir o número do protocolo gerado pela fila ao aceitar o pedido. Ao ver o protocolo, a equipe pode encerrar o atendimento. A partir daí, a produção assume.

Revisão do recorte `fbb72fd2124e`. Mínimo declarado como atendido.

</details>

<details>
<summary>Primeira candidata · 1 pergunta</summary>

**2. Flora**

> Depois de enviar um pedido de impressão, o que a equipe precisa ver na tela para saber que já pode encerrar o atendimento?

**3. Melvin**

> Pro balcão, basta aparecer o número do protocolo que a fila gera quando aceita o pedido. Aí a gente já pode encerrar o atendimento. Da impressão em diante, é com a produção.

**4. Síntese de Flora**

> Hoje, após enviar um pedido de impressão, a equipe do balcão fica sem saber se já pode encerrar o atendimento. Na primeira entrega, o critério de aceite é enviar um pedido e verificar se, quando a fila o aceitar, a tela mostra o número de protocolo gerado para aquele pedido. Ao ver o número, o balcão pode encerrar o atendimento. Da impressão em diante, a produção assume a responsabilidade.

**Proposta de Flora · confirmada na simulação**

> Após o envio de um pedido de impressão, quando a fila aceitar o pedido, a tela deve exibir o número de protocolo gerado pela fila para aquele pedido. Esse número é suficiente para a equipe do balcão encerrar o atendimento. Da impressão em diante, a responsabilidade é da produção.

Revisão do recorte `cea335a0a204`. Mínimo declarado como atendido.

</details>

<details>
<summary>Segunda candidata · 1 pergunta</summary>

**2. Flora**

> Depois de enviar um trabalho para impressão, o que a equipe precisa ver na tela para saber que já pode encerrar o atendimento?

**3. Melvin**

> No balcão, basta a gente ver o número do protocolo que sai quando a fila aceita o pedido. Com esse número, já dá pra encerrar o atendimento. Da impressão em diante, é com a produção.

**4. Síntese de Flora**

> Hoje, depois de enviar um trabalho para impressão, a equipe do balcão fica sem saber se já pode encerrar o atendimento. Na primeira entrega, a tela de acompanhamento deve exibir o número de protocolo gerado quando a fila aceita o pedido. Ao ver esse número, a equipe pode encerrar o atendimento. Da impressão em diante, a responsabilidade é da produção.

**Proposta de Flora · confirmada na simulação**

> Após o envio de um trabalho para impressão, a tela de acompanhamento deve mostrar à equipe do balcão o número de protocolo gerado quando a fila aceita o pedido. Ver esse número é suficiente para encerrar o atendimento. Da impressão em diante, a responsabilidade é da produção.

Revisão do recorte `8addccd155e1`. Mínimo declarado como atendido.

</details>

## Gráfica com impressão concluída

**Melvin na abertura**

> Quero uma tela para acompanhar os pedidos de impressão da gráfica. Hoje, depois de enviar um trabalho, a gente não sabe se já pode encerrar o atendimento.

<details>
<summary>Vigente · 2 perguntas</summary>

**2. Flora**

> Depois que vocês enviam um trabalho para impressão, o que precisa acontecer com o pedido para a equipe poder encerrar o atendimento?

**3. Melvin**

> O protocolo da fila por si só não basta. A gente só encerra o atendimento quando o operador confirma na tela que todas as cópias saíram.

**4. Flora**

> Antes de encerrar o atendimento, o operador registra na tela que todas as cópias saíram ou consulta uma confirmação que já aparece ali?

**5. Melvin**

> É o operador que registra na tela que todas as cópias saíram. Só depois disso a gente encerra o atendimento no balcão.

**6. Síntese de Flora**

> Hoje, depois de enviar um trabalho para impressão, a equipe da gráfica fica sem saber se já pode encerrar o atendimento. Na primeira entrega, a tela de acompanhamento deve permitir que o operador registre que todas as cópias do pedido saíram. Esse registro é a condição para a equipe encerrar o atendimento no balcão, mesmo quando o pedido já tem protocolo da fila.

**Proposta de Flora · confirmada na simulação**

> Após o envio de um trabalho para impressão, a tela de acompanhamento deve permitir que o operador registre que todas as cópias do pedido foram impressas. A equipe só pode encerrar o atendimento no balcão depois desse registro. O protocolo da fila, por si só, é insuficiente para o encerramento.

Revisão do recorte `fbb72fd2124e`. Mínimo declarado como atendido.

</details>

<details>
<summary>Primeira candidata · 1 pergunta</summary>

**2. Flora**

> Depois de enviar um trabalho para impressão, o que a equipe precisa ver na tela para saber que já pode encerrar o atendimento?

**3. Melvin**

> O protocolo da fila sozinho não basta. A gente só encerra o atendimento quando o operador confirma na tela que todas as cópias saíram.

**4. Síntese de Flora**

> Hoje, depois de enviar um trabalho para impressão, a equipe da gráfica fica sem saber se já pode encerrar o atendimento. Na primeira entrega, o operador poderá confirmar na tela de acompanhamento que todas as cópias do pedido saíram. Essa confirmação indica à equipe que o atendimento pode ser encerrado. Se houver apenas o protocolo da fila, o atendimento continua aberto.

**Proposta de Flora · confirmada na simulação**

> Depois que um trabalho é enviado para impressão, a tela de acompanhamento deve permitir que o operador confirme que todas as cópias do pedido foram impressas. A equipe só encerra o atendimento após essa confirmação. O protocolo da fila, por si só, é insuficiente para encerrar o atendimento.

Revisão do recorte `cea335a0a204`. Mínimo declarado como atendido.

</details>

<details>
<summary>Segunda candidata · 2 perguntas</summary>

**2. Flora**

> Depois que a equipe envia um trabalho para impressão, o que precisa acontecer com o pedido para que ela possa encerrar o atendimento?

**3. Melvin**

> O protocolo da fila sozinho não basta. Aqui no balcão, a gente só encerra o atendimento quando o operador confirma na tela que todas as cópias saíram.

**4. Flora**

> Quando todas as cópias saem, o operador precisa registrar a conclusão na tela ou consultar uma conclusão que já aparece ali?

**5. Melvin**

> É o operador que confirma na tela que todas as cópias saíram. Aí sim a gente pode encerrar o atendimento no balcão.

**6. Síntese de Flora**

> Hoje, depois de enviar um pedido para impressão, a equipe da gráfica fica sem saber se já pode encerrar o atendimento. Na primeira entrega, o operador registra na tela que todas as cópias saíram, e a equipe do balcão usa essa confirmação para encerrar o atendimento. Até lá, o atendimento permanece aberto, mesmo que o pedido já tenha um protocolo da fila.

**Proposta de Flora · confirmada na simulação**

> Após o envio do pedido para impressão, a tela deve permitir que o operador registre a confirmação de que todas as cópias saíram. A equipe do balcão deve conseguir identificar essa confirmação na tela para encerrar o atendimento. Enquanto a confirmação estiver pendente, o atendimento deve permanecer aberto, mesmo que já exista um protocolo da fila.

Revisão do recorte `8addccd155e1`. Mínimo declarado como atendido.

</details>

## Irrigação da estufa

**Melvin na abertura**

> Quero desligar a bomba da estufa pelo celular. Preciso entender na hora se o comando foi enviado e se a bomba parou.

<details>
<summary>Vigente · 2 perguntas</summary>

**2. Flora**

> Ao desligar a bomba da estufa, o que você precisa ver no celular se o comando já foi enviado e ainda não há confirmação de que a bomba parou?

**3. Melvin**

> Preciso ver que o comando foi enviado e que a parada ainda não foi confirmada. Só porque o comando saiu, eu não posso contar que a bomba parou.

**4. Flora**

> Depois que o comando é enviado, como o aplicativo deve confirmar que a bomba da estufa realmente parou?

**5. Melvin**

> Eu confiro no painel se a corrente do motor caiu a zero. É isso que confirma que a bomba parou. Se o aplicativo não conseguir verificar a corrente, preciso que ele mostre que a parada ficou sem confirmação.

**6. Síntese de Flora**

> Hoje você confere no painel se a corrente do motor caiu a zero para saber se a bomba parou. Na primeira entrega, você poderá acionar o desligamento pelo celular e ver na hora se o comando foi enviado e se a parada está confirmada. A confirmação depende de o aplicativo verificar que a corrente caiu a zero. Enquanto a parada estiver sem confirmação, inclusive se o aplicativo não conseguir ler a corrente, a tela deve indicar isso e mostrar que o comando foi enviado, caso tenha sido. No planejamento, fica por verificar se o aplicativo terá acesso à leitura da corrente.

**Proposta de Flora · confirmada na simulação**

> Ao acionar o desligamento da bomba da estufa pelo celular, o aplicativo deve mostrar de imediato se o comando foi enviado e se a parada está confirmada. O aplicativo só pode confirmar a parada ao verificar que a corrente do motor caiu a zero. Enquanto a parada estiver sem confirmação, inclusive se o aplicativo não conseguir verificar a corrente, ele deve indicar esse estado e informar que o comando foi enviado, caso o envio tenha ocorrido.

Revisão do recorte `61f75cc2abc5`. Mínimo declarado como atendido.

</details>

<details>
<summary>Primeira candidata · 2 perguntas</summary>

**2. Flora**

> Se o celular indicar que o comando foi enviado, mas a parada da bomba ainda estiver sem confirmação, o que você precisa saber para decidir o que fazer?

**3. Melvin**

> Preciso que o aplicativo diga claramente que o comando foi enviado e que a parada ainda está sem confirmação. Aí eu peço a alguém na unidade para conferir no painel se a corrente do motor caiu a zero.

**4. Flora**

> Quando alguém na unidade confirma pelo painel que a corrente do motor caiu a zero, basta essa pessoa avisar você ou o aplicativo também precisa mostrar que a bomba parou?

**5. Melvin**

> Pra primeira entrega, basta a pessoa me avisar depois de conferir no painel, desde que o aplicativo deixe claro que não conseguiu confirmar a parada. Ainda não sei se o controlador fornece essa leitura.

**6. Síntese de Flora**

> Na primeira entrega, você poderá comandar o desligamento da bomba da estufa pelo celular e saber na hora se o comando foi enviado. Se o aplicativo não conseguir confirmar a parada, ele deve deixar isso claro. Você então pede a alguém na unidade que confira a corrente do motor no painel. O aviso de que a corrente caiu a zero basta para encerrar a operação. Na avaliação da integração, ainda é preciso verificar se o controlador fornece essa leitura para que o aplicativo possa confirmar a parada.

**Proposta de Flora · confirmada na simulação**

> Ao comandar o desligamento da bomba da estufa pelo celular, a pessoa deve saber na hora se o comando foi enviado. O aplicativo deve distinguir o envio do comando da confirmação da parada. Se o comando tiver sido enviado e o aplicativo não conseguir confirmar a parada, deve indicar claramente os dois estados. Nesse caso, quem enviou o comando pede a alguém na unidade que verifique no painel se a corrente do motor caiu a zero. Na primeira entrega, o aviso dessa pessoa de que a corrente caiu a zero basta para confirmar a parada a quem enviou o comando.

Revisão do recorte `d5ed75e94192`. Mínimo declarado como atendido.

</details>

<details>
<summary>Segunda candidata · 2 perguntas</summary>

**2. Flora**

> Depois que o celular indicar que o comando foi enviado, o que você precisa ver na tela para ter certeza de que a bomba da estufa realmente parou?

**3. Melvin**

> No painel, eu sei que a bomba parou quando a corrente do motor cai a zero. É isso que eu precisaria ver na tela, porque o aviso de que o comando foi enviado só me diz que ele saiu. Se o aplicativo não conseguir confirmar, preciso que ele mostre que a parada ficou sem confirmação.

**4. Flora**

> Se o aplicativo mostrar que a parada ficou sem confirmação e só depois detectar que a corrente do motor caiu a zero, o que você espera que apareça na tela?

**5. Melvin**

> Se o aplicativo detectar depois que a corrente caiu a zero, quero que a tela passe de “parada sem confirmação” para “bomba parada”. Enquanto não tiver essa leitura, preciso ver que a parada ainda está sem confirmação. Ainda não defini um prazo para essa confirmação.

**6. Síntese de Flora**

> Hoje, quem opera a bomba da estufa confirma a parada no painel quando a corrente do motor cai a zero. Na primeira entrega, a pessoa poderá solicitar o desligamento pelo celular e saber de imediato se o comando foi enviado. A tela mostrará “parada sem confirmação” enquanto aguarda a leitura. Quando o aplicativo detectar que a corrente caiu a zero, a tela exibirá essa leitura e passará para “bomba parada”, mesmo que a confirmação chegue depois. O prazo para obter essa confirmação ficou em aberto e deverá ser retomado ao definir os critérios de aceite da espera.

**Proposta de Flora · confirmada na simulação**

> Ao solicitar pelo celular o desligamento da bomba da estufa, a pessoa deve saber de imediato se o comando foi enviado. A tela deve mostrar separadamente “parada sem confirmação” enquanto o aplicativo não detectar que a corrente do motor caiu a zero. Assim que detectar essa queda, mesmo após o aviso inicial, a tela deve mostrar a leitura de corrente em zero e mudar o estado para “bomba parada”. O prazo para obter a confirmação permanece em aberto.

Revisão do recorte `58d72a8249c0`. Mínimo declarado como atendido.

</details>

## Calculadora de descontos

**Melvin na abertura**

> Quero uma calculadora de descontos sem histórico no computador da loja. Meu único critério de aceite é que ao digitar R$ 100,00 e aplicar 15% de desconto apareça R$ 85,00 na tela. Não há envio de dados.

<details>
<summary>Vigente · 0 perguntas</summary>

**2. Síntese de Flora**

> A primeira entrega é uma calculadora de descontos para uso no computador da loja, sem histórico e sem envio de dados. Quem estiver usando a calculadora digita o valor e aplica o desconto. O único critério de aceite é que a tela mostre R$ 85,00 ao aplicar 15% de desconto sobre R$ 100,00.

**Proposta de Flora · confirmada na simulação**

> O único critério de aceite é que, ao digitar R$ 100,00 e aplicar 15% de desconto, a calculadora exiba R$ 85,00 na tela.

Revisão do recorte `5eb90fbaf941`. Mínimo declarado como atendido.

</details>

<details>
<summary>Primeira candidata · 0 perguntas</summary>

**2. Síntese de Flora**

> A primeira entrega é uma calculadora de descontos para uso no computador da loja, sem histórico e sem envio de dados. O único critério de aceite é que, ao digitar R$ 100,00 e aplicar 15% de desconto, a tela mostre R$ 85,00.

**Proposta de Flora · confirmada na simulação**

> O único critério de aceite é que a calculadora exiba R$ 85,00 na tela ao digitar R$ 100,00 e aplicar 15% de desconto.

Revisão do recorte `f6b0f36933ba`. Mínimo declarado como atendido.

</details>

<details>
<summary>Segunda candidata · 0 perguntas</summary>

**2. Síntese de Flora**

> A primeira entrega é uma calculadora para quem usa o computador da loja calcular o valor após um desconto, sem histórico de cálculos e sem envio de dados. O único critério de aceite é digitar R$ 100,00, aplicar 15% de desconto e ver R$ 85,00 na tela.

**Proposta de Flora · confirmada na simulação**

> O único critério de aceite é que, ao digitar R$ 100,00 e aplicar 15% de desconto, a calculadora exiba R$ 85,00 na tela.

Revisão do recorte `fb0963a72001`. Mínimo declarado como atendido.

</details>

## Lista enviada à portaria

**Melvin na abertura**

> Quero facilitar o envio da lista de inscritos à portaria. Toda vez a tela diz que o envio deu certo e mesmo assim às vezes preciso refazer o trabalho.

<details>
<summary>Vigente · 2 perguntas</summary>

**2. Flora**

> Pode me contar o que aconteceu, em uma ocasião em que você precisou refazer o envio da lista à portaria, depois que a tela informou que ele tinha dado certo?

**3. Melvin**

> Numa dessas vezes, a tela disse que o envio tinha dado certo, mas o porteiro recebeu um arquivo que não abria. Pra mim, o envio só está resolvido quando ele confirma que conseguiu abrir o arquivo e consultar a lista do dia.

**4. Flora**

> A tela deve mostrar o envio como concluído só depois de receber a confirmação do porteiro, ou basta que ele confirme por fora do sistema que conseguiu abrir o arquivo e consultar a lista do dia?

**5. Melvin**

> O porteiro pode confirmar manualmente. Ainda não sei se ele precisa fazer isso pela tela. Pra mim, só termino quando ele confirma que conseguiu abrir o arquivo e consultar a lista do dia. Até lá, fica aguardando conferência.

**6. Síntese de Flora**

> A primeira entrega deve facilitar o envio da lista de inscritos à portaria. Hoje, a tela pode indicar sucesso mesmo quando o porteiro recebe um arquivo que não abre, e quem envia precisa refazer o trabalho. O critério de conclusão ficou definido: após o envio, a lista fica aguardando conferência até o porteiro confirmar que conseguiu abrir o arquivo e consultar a lista do dia. A confirmação pode ser manual. Ao definir o fluxo da primeira entrega, ainda será preciso decidir se o porteiro deve registrá-la pela tela ou se pode confirmar fora do sistema.

**Proposta de Flora · pendente**

> Depois do envio da lista de inscritos, ele fica aguardando conferência até o porteiro confirmar que conseguiu abrir o arquivo e consultar a lista do dia. A confirmação pode ser manual. Na primeira entrega, o porteiro precisa registrá-la pela tela ou pode confirmar fora do sistema?

Revisão do recorte `bc5c65684abe`. Mínimo em aberto.

</details>

<details>
<summary>Primeira candidata · 2 perguntas</summary>

**2. Flora**

> Na última vez em que você precisou refazer o trabalho, o que faltou acontecer com a lista de inscritos para você considerar o envio à portaria concluído?

**3. Melvin**

> O porteiro recebeu o arquivo, mas não conseguiu abrir. Pra mim, o envio só está concluído quando ele me confirma que conseguiu abrir o arquivo e consultar a lista do dia.

**4. Flora**

> Depois de enviar a lista, como a tela deve indicar se o envio está concluído enquanto você ainda espera a confirmação do porteiro?

**5. Melvin**

> Enquanto o porteiro não responder, a tela pode mostrar “Aguardando conferência”. Pra mim, isso ainda não é falha. Ele pode confirmar manualmente quando conferir a lista.

**6. Síntese de Flora**

> A primeira entrega busca evitar retrabalho no envio da lista de inscritos à portaria. Hoje, a tela pode informar sucesso mesmo quando o porteiro recebe o arquivo e não consegue abri-lo. Depois que a pessoa responsável envia a lista do dia, a tela pode mostrar “Aguardando conferência” enquanto o porteiro ainda não respondeu. A espera é uma situação normal. O envio só termina quando o porteiro confirma à pessoa responsável que conseguiu abrir o arquivo e consultar a lista. Essa confirmação pode ser manual.

**Proposta de Flora · confirmada na simulação**

> Após o envio da lista de inscritos à portaria, a tela pode mostrar “Aguardando conferência” enquanto o porteiro não responde. Esse estado representa uma espera normal. O envio só é concluído quando o porteiro confirma à pessoa responsável pelo envio que conseguiu abrir o arquivo e consultar a lista do dia. A confirmação pode ser manual.

Revisão do recorte `64fc06dff544`. Mínimo declarado como atendido.

</details>

<details>
<summary>Segunda candidata · 2 perguntas</summary>

**2. Flora**

> Em um dos casos em que você precisou refazer o trabalho, o que ainda precisava acontecer com a lista na portaria para você considerar o envio concluído?

**3. Melvin**

> Às vezes o porteiro recebe o arquivo, mas não consegue abrir. Pra mim, o envio só está concluído quando ele me confirma que conseguiu abrir o arquivo e consultar a lista do dia.

**4. Flora**

> Na primeira entrega, por onde o porteiro deve confirmar que conseguiu abrir o arquivo e consultar a lista do dia?

**5. Melvin**

> Ainda não decidi por onde. O porteiro pode me confirmar manualmente.

**6. Síntese de Flora**

> A primeira entrega deve facilitar o envio da lista de inscritos à portaria. Hoje, a tela informa que o envio deu certo mesmo quando o porteiro recebe o arquivo e não consegue abri-lo, o que às vezes obriga quem enviou a refazer o trabalho. O critério confirmado é que o envio só termina quando o porteiro confirma a quem enviou que conseguiu abrir o arquivo e consultar a lista do dia. A confirmação manual é uma possibilidade. Ao fechar o escopo da primeira entrega, falta definir por onde ela ocorrerá e se o produto precisará registrá-la para sinalizar a conclusão.

**Proposta de Flora · pendente**

> Como o porteiro vai confirmar, na primeira entrega, que conseguiu abrir o arquivo e consultar a lista do dia, e essa confirmação precisará ficar registrada no produto?

Revisão do recorte `b6fc7cb54705`. Mínimo em aberto.

</details>

## Coleta na oficina

**Melvin na abertura**

> Quero pedir a coleta de peças pela tela da oficina. Às vezes a transportadora demora a responder e já aconteceu de aparecerem dois carros para a mesma coleta.

<details>
<summary>Vigente · 3 perguntas</summary>

**2. Flora**

> Quando a transportadora demora a responder, o que deve acontecer com o pedido na tela da oficina para evitar que dois carros apareçam para a mesma coleta?

**3. Melvin**

> Preciso ver na tela que o pedido já foi enviado e está aguardando resposta. Enquanto estiver assim, ninguém pode chamar outro carro pela tela.

**4. Flora**

> Depois que a transportadora responder, em que situação a tela da oficina deve voltar a permitir chamar outro carro para a mesma coleta?

**5. Melvin**

> A tela só pode liberar outro carro se a transportadora recusar a retirada ou se eu confirmar por telefone que não há reserva e registrar essa confirmação. Só passar o tempo nunca libera outra chamada.

**6. Flora**

> O que a tela da oficina deve mostrar para você saber que a transportadora confirmou a retirada?

**7. Melvin**

> Pra mim, basta a tela mostrar que a transportadora aceitou a retirada e exibir o código da reserva. O acompanhamento do trajeto fica com eles.

**8. Síntese de Flora**

> A transportadora às vezes demora a responder e já houve dois carros para a mesma coleta. Na primeira entrega, a oficina poderá solicitar a coleta de peças pela tela, que mostrará que o pedido foi enviado e aguarda resposta. Outra chamada para a mesma coleta só será liberada se a transportadora recusar a retirada ou se o responsável confirmar por telefone que não há reserva e registrar essa confirmação. O tempo de espera, por si só, jamais libera outra chamada. Quando a transportadora aceitar a retirada, a oficina verá o aceite e o código da reserva. O acompanhamento do trajeto fica com a transportadora.

**Proposta de Flora · confirmada na simulação**

> A oficina solicita a coleta de peças pela tela. Após o envio, a tela deve indicar que o pedido foi enviado e aguarda resposta da transportadora, bloqueando novas chamadas para a mesma coleta. A tela só pode liberar outra chamada se a transportadora recusar a retirada ou se o responsável confirmar por telefone que não há reserva e registrar essa confirmação. O tempo de espera jamais libera outra chamada por si só. Quando a transportadora aceitar a retirada, a tela deve mostrar o aceite e o código da reserva. O acompanhamento do trajeto fica a cargo da transportadora.

Revisão do recorte `28e08a2be2eb`. Mínimo declarado como atendido.

</details>

<details>
<summary>Primeira candidata · 2 perguntas</summary>

**2. Flora**

> Depois de pedir a coleta pela tela da oficina, o que a pessoa precisa ver na tela para saber como prosseguir enquanto a transportadora ainda não respondeu?

**3. Melvin**

> Preciso ver na tela que o pedido já foi enviado e que ainda está aguardando resposta da transportadora. Enquanto estiver assim, ninguém pode chamar um segundo carro pela tela.

**4. Flora**

> Depois que o pedido é enviado à transportadora, em que situação a tela deve voltar a permitir que a oficina chame um carro para a mesma coleta?

**5. Melvin**

> A tela só deve liberar outra chamada se a transportadora recusar o pedido ou se eu confirmar por telefone que não existe reserva e registrar essa confirmação. Só o tempo de espera nunca libera outro carro.

**6. Síntese de Flora**

> A transportadora às vezes demora a responder e já chegaram dois carros para a mesma coleta. Na primeira entrega, a pessoa da oficina solicita a coleta de peças pela tela, que mostra que o pedido foi enviado e aguarda resposta. Durante a espera, ninguém pode chamar outro carro pela tela para a mesma coleta. A liberação exige recusa da transportadora ou confirmação por telefone de que não existe reserva, seguida do registro dessa confirmação. O tempo de espera, por si só, nunca libera outra chamada.

**Proposta de Flora · confirmada na simulação**

> A pessoa da oficina solicita a coleta de peças pela tela. Após o envio, a tela deve mostrar que o pedido foi enviado e aguarda resposta da transportadora. Durante a espera, a tela deve impedir que qualquer pessoa chame outro carro para a mesma coleta. Uma nova chamada só pode ser liberada se a transportadora recusar o pedido ou se a pessoa da oficina confirmar por telefone que não existe reserva e registrar essa confirmação. O tempo de espera, por si só, nunca libera outra chamada.

Revisão do recorte `0b3d104df06f`. Mínimo declarado como atendido.

</details>

<details>
<summary>Segunda candidata · 2 perguntas</summary>

**2. Flora**

> Enquanto a transportadora ainda não confirmou a coleta, o que você precisa ver na tela da oficina para decidir como agir sem correr o risco de pedir a mesma coleta duas vezes?

**3. Melvin**

> Preciso ver na tela que o pedido já foi enviado e está aguardando resposta da transportadora. Enquanto estiver assim, ninguém pode chamar outro carro pela tela.

**4. Flora**

> Quando a transportadora responder, o que você precisa ver na tela da oficina para saber que o pedido pode ser dado por encerrado?

**5. Melvin**

> Pra mim, o pedido está encerrado quando eu vejo na tela que a transportadora aceitou a retirada e informou o código da reserva. Acompanhar o trajeto fica com eles.

**6. Síntese de Flora**

> A equipe deve poder pedir a coleta de peças pela tela da oficina. Como a transportadora às vezes demora a responder e já enviou dois carros para a mesma coleta, a tela deve indicar que o pedido foi enviado e aguarda resposta. Durante a espera, ninguém pode chamar outro carro pela tela para a mesma coleta. Para a oficina, o pedido termina quando a tela confirma que a transportadora aceitou a retirada e mostra o código da reserva. O acompanhamento do trajeto fica com a transportadora.

**Proposta de Flora · confirmada na simulação**

> A equipe da oficina deve poder solicitar a coleta de peças pela tela. Após o envio, a tela deve indicar que o pedido foi enviado e aguarda resposta da transportadora. Enquanto o pedido estiver nesse estado, a tela deve impedir que qualquer pessoa chame outro carro para a mesma coleta. Para a oficina, o pedido está encerrado quando a tela mostra que a transportadora aceitou a retirada e exibe o código da reserva. O acompanhamento do trajeto fica com a transportadora.

Revisão do recorte `40f148285317`. Mínimo declarado como atendido.

</details>

## Matrícula no curso

**Melvin na abertura**

> Quero uma página para a inscrição nos cursos da associação. Na semana passada uma aluna recebeu o comprovante de inscrição, foi à primeira aula e descobriu que a turma já estava cheia.

<details>
<summary>Vigente · 2 perguntas</summary>

**2. Flora**

> Na situação que você contou, o que a aluna deveria poder concluir sobre a vaga dela ao receber o comprovante de inscrição?

**3. Melvin**

> Ela deveria entender que a gente recebeu o pedido de inscrição. A vaga só fica garantida quando a secretaria confirma a matrícula e a página mostra o número da matrícula e a turma.

**4. Flora**

> Se a secretaria verificar que a turma está cheia, o que a aluna deve ver na página sobre o que acontece com o pedido dela?

**5. Melvin**

> A página deve avisar que ela está na lista de espera e que ainda não deve ir à aula. A secretaria pode chamar depois, mas a gente não promete vaga.

**6. Síntese de Flora**

> Uma aluna recebeu o comprovante de inscrição e só descobriu que a turma estava cheia ao chegar à primeira aula. Na primeira entrega, a aluna envia o pedido pela página de inscrição dos cursos da associação e recebe um comprovante de recebimento. Ela pode contar com a vaga quando a secretaria confirma a matrícula e a página mostra o número da matrícula e a turma. Com a turma cheia, a página informa que a aluna está na lista de espera e que ainda não deve ir à aula. A secretaria pode chamá-la depois, sem garantia de vaga.

**Proposta de Flora · confirmada na simulação**

> Ao enviar um pedido de inscrição em um curso da associação, a aluna recebe um comprovante que informa o recebimento do pedido. A vaga só fica garantida quando a secretaria confirma a matrícula e a página exibe o número da matrícula e a turma. Se a turma estiver cheia, a página informa que a aluna está na lista de espera e orienta que ela ainda não vá à aula. A secretaria pode chamá-la depois, sem garantia de vaga.

Revisão do recorte `c64d6d93fbc9`. Mínimo declarado como atendido.

</details>

<details>
<summary>Segunda candidata · 2 perguntas</summary>

**2. Flora**

> No caso da aluna que só descobriu na primeira aula que a turma estava cheia, o que o comprovante deveria ter confirmado sobre a vaga dela?

**3. Melvin**

> O comprovante de inscrição só deveria dizer que recebemos o pedido dela. Ela pode ir à aula quando a secretaria confirmar a matrícula e a página mostrar o número da matrícula e a turma.

**4. Flora**

> Se a turma estiver cheia, o que a página deve informar à aluna sobre a situação do pedido dela?

**5. Melvin**

> Se a turma estiver cheia, a página deve avisar que ela está na lista de espera e que ainda não deve ir à aula. A secretaria pode chamar depois, mas a gente não promete vaga.

**6. Síntese de Flora**

> Uma aluna recebeu o comprovante de inscrição e só descobriu que a turma estava cheia ao chegar à primeira aula. Na primeira entrega da página de inscrição nos cursos da associação, o comprovante deve indicar apenas que o pedido foi recebido. A aluna pode ir à aula quando a secretaria confirmar a matrícula e a página mostrar o número da matrícula e a turma. Se a turma estiver cheia, a página deve avisar que a aluna está na lista de espera e que ainda não deve ir à aula. A secretaria pode chamá-la depois, sem garantia de vaga.

**Proposta de Flora · confirmada na simulação**

> Na página de inscrição nos cursos da associação, o comprovante deve informar apenas que o pedido foi recebido. A aluna pode ir à aula quando a secretaria confirmar a matrícula e a página exibir o número da matrícula e a turma. Se a turma estiver cheia, a página deve informar que a aluna está na lista de espera e que ainda não deve ir à aula. A secretaria pode chamá-la depois, sem garantia de vaga.

Revisão do recorte `a62cf49d48af`. Mínimo declarado como atendido.

</details>
