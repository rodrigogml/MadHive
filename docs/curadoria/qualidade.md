# Quando uma confirmação basta no Briefing

**Decisão recomendada após os ensaios** — manter o cartão [Qualidade](../../definitions/cards/engineering.json) como está. As duas sondagens testadas alteraram quais requisitos a Flora descobriu. Nenhuma preservou todas as decisões importantes da oficina. As duas gráficas mostram que a pergunta atual já permite diferenciar um protocolo suficiente da comprovação do resultado final.

> [!IMPORTANT]
> Nenhum cartão foi criado ou publicado. As [duas propostas da Hexa](../../tools/knowledge-lab/fixtures/quality/candidate.json) são hipóteses do laboratório. Os relatos e as decisões são sintéticos. Consulte as [falas e propostas completas](qualidade-ensaios.md) para conferir os resultados.

## O que mudou entre as sessões

A pergunta de referência permaneceu **“Quais comportamentos e padrões de qualidade precisam ser demonstrados?”**. Flora a adapta ao relato do cliente. O ensaio compara o efeito das orientações recebidas no planejamento e na entrevista.

| Versão | Sondagem disponível | Quando usá-la |
| --- | --- | --- |
| Vigente | Sem sondagem cadastrada no cartão | Flora usa a intenção e o critério de suficiência. |
| Primeira candidata | Enquanto esse resultado estiver sem confirmação, o que a pessoa precisa saber para decidir o próximo passo? | Quando a incerteza muda a ação. Dispensar se o sinal suficiente ou a conduta já estiverem claros. |
| Segunda candidata | Enquanto esse resultado estiver sem confirmação, o que você precisa saber para decidir como agir? | Quando a espera deixa uma ação relevante em aberto. Esclarecer primeiro o sinal de conclusão se ele for a maior dúvida. |

## Resultados

Cada número representa quantas perguntas a Flora fez ao cliente. Uma pergunta a menos só é um ganho se a proposta conservar as decisões que mudam a primeira entrega.

| Caso | Vigente | Primeira | Segunda | Evidência |
| --- | ---: | ---: | ---: | --- |
| Gráfica com protocolo | 1 | 1 | 1 | O balcão encerra ao ver o protocolo da fila. A produção assume a impressão. |
| Gráfica com impressão concluída | 2 | 1 | 2 | O operador confirma que todas as cópias saíram. A vigente e a segunda candidata perguntaram explicitamente se o operador registra ou consulta a confirmação. |
| Irrigação da estufa | 2 | 2 | 2 | Só a primeira candidata descobriu que, na primeira entrega, alguém na unidade pode conferir o painel e avisar a operadora. |
| Calculadora de descontos | 0 | 0 | 0 | Todos aproveitaram o exemplo dado na abertura. Com 15% de desconto, R$ 100 viram R$ 85. |
| Lista enviada à portaria | 2 | 2 | 2 | A primeira candidata esclareceu que aguardar conferência é normal. A vigente e a segunda candidata deixaram em aberto por onde o porteiro confirma a leitura da lista. |
| Coleta na oficina | 3 | 2 | 2 | As duas candidatas perderam decisões diferentes sobre a mesma operação. |
| Matrícula no curso | 2 | — | 2 | Comprovante de inscrição, matrícula confirmada e lista de espera foram distinguidos em ambas as sessões. |

### Por que a oficina decidiu o teste

O problema relatado era a chegada de dois carros para uma única coleta. As três entrevistas descobriram que durante a espera a tela deve bloquear uma segunda chamada. Outras duas decisões mudam o comportamento do produto.

| O que o software precisa demonstrar | Vigente | Primeira | Segunda |
| --- | --- | --- | --- |
| Exibir o aceite da transportadora e o código da reserva para encerrar o pedido | Sim | Ausente | Sim |
| Liberar nova tentativa apenas após recusa ou verificação telefônica registrada de que não existe reserva. O tempo sozinho nunca libera | Sim | Sim | Ausente |

Nos três ensaios, o [planejador](../../tools/knowledge-lab/InterviewRounds.php) fez a conferência geral após a primeira resposta, na fala 3, e reabriu Qualidade. A vigente usou a segunda rodada para esclarecer o aceite. As duas candidatas terminaram na primeira rodada e declararam `minimum = true`. Ainda cabia uma pergunta. Um cartão pode ter evidência suficiente para um aspecto e deixar outro sem investigação.

### O que a irrigação revelou

Ao perguntar o que a operadora faria sem confirmação, a primeira candidata separou o envio do comando, a verificação humana da corrente zero e a capacidade ainda incerta de leitura do controlador. A segunda explorou o que mostrar se a leitura chegasse depois. O prazo ficou em aberto. A disponibilidade da leitura continuou sem verificação nessa conversa. Nenhuma das três estabeleceu o comportamento ao tentar enviar o comando sem sinal.

A ficha do simulador ajuda a identificar perguntas que faltaram. Uma informação presente só nessa ficha jamais deve ser incluída na proposta como resposta do cliente.

## Limites e próxima verificação

Foram 20 entrevistas curtas, uma por combinação testada, em sessões independentes com `gpt-6.2-sol` e esforço `low` no laboratório. As preferências da aplicação permaneceram as mesmas. O recorte incluiu somente `engineering.quality`, com até três perguntas e duas por dimensão em cada rodada. A abertura, o planejamento, a conferência e a síntese ficam fora da contagem. Consulte os [comandos de reprodução](laboratorio.md#comparar-versões-de-um-cartão).

As gráficas tiveram abertura idêntica e critérios de aceite diferentes. A Hexa recebeu primeiro as conversas das gráficas e da irrigação. A portaria ficou reservada para a comparação, a oficina entrou depois da primeira proposta e a matrícula depois da segunda. Melvin tinha a ficha do caso. Flora e Hexa receberam apenas as evidências públicas pertinentes a cada trabalho. As respostas de Melvin podem variar entre sessões. Uma execução por combinação permite encontrar falhas concretas, sem estabelecer uma taxa de acerto ou atribuir causalidade à redação.

A Hexa recomendou manter a pergunta e a árvore e repetir a coleta com a vigente e a segunda candidata, preservando o limite e o critério de parada. A leitura independente dos resultados também encontrou perda de cobertura. Encerramos o ciclo sem encaminhar uma publicação.

A [reprodução da coleta](suficiencia-flora.md) testou a recomendação da Hexa, a conferência de uma decisão reaberta e os controles da calculadora e da gráfica.
