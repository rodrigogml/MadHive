# Prioridade das perguntas no Briefing

O [planejador de rodadas](../../tools/knowledge-lab/RoundSchedule.php) da Flora v4 distingue urgência de cobertura. Em um produto com texto, esclarecer a necessidade de traduções ou escrita da direita para a esquerda (RTL) continua obrigatório. Uma dessas decisões pode definir a utilidade do produto já no primeiro uso.

## O que muda na base

No início do ensaio, a base corporativa reunia 34 cartões em 22 módulos. O [repertório do Briefing](../../definitions/repertoires/discovery-briefing.json) usa 15 cartões distintos. São sete tópicos globais obrigatórios, um preferencial, um observacional e seis condicionais que podem reaparecer em vários canais. O cartão específico da extensão do MadHive fica fora da contagem corporativa.

A mudança de prioridade pertence ao repertório de Flora. `language.multilingual` e `language.rtl` passaram a ter prioridade inicial baixa nesse trabalho. A redação, as escolhas e a suficiência dos [cartões de idioma](../../definitions/cards/human-text.json) continuam válidas para os outros especialistas. O ensaio não publicou cartões.

## Como verificar uma antecipação

No [relatório do laboratório](laboratorio.md#entrevista-iterativa), localize a pergunta em `questions`. Quando houver `urgency`, compare a fala de origem e a pergunta feita. Ambas usam posições em `history` a partir de 1.

| Evidência da entrevista de anúncios | Interpretação |
| --- | --- |
| `urgency.turn = 1` | A cliente disse “Eu leio um pouco de árabe, então preciso conseguir conferir o texto original logo de cara.” |
| `urgency.path = /contexts/web/humanText/decisions/rtl` | Flora identificou que o alcance da direção de leitura afetava a comparação dos anúncios. O MadHive validou a origem da citação e o caminho em aberto. |
| `turn = 2` | “Ao comparar os anúncios lado a lado, a leitura da direita para a esquerda precisa valer só para os trechos originais em árabe ou também para outras partes da página?” |
| Fala 3 | “Só nos trechos em árabe. Os botões e as minhas anotações em português podem seguir da esquerda pra direita, como de costume.” |

A fala 1 justificou a pergunta. A fala 3 sustentou a resposta. O booleano `rtl = true` sinaliza a necessidade no canal. O texto do Briefing precisa conservar a distinção entre os originais e a interface.

### Parecer da Hexa

Em consulta independente com o cartão e as três falas, Hexa recomendou preservar a pergunta geral de **Direção de escrita** e sondar o alcance quando houver conteúdo misto. Numa interface em português, uma negativa explícita dispensa essa sondagem. Um cartão novo faria sentido se surgisse uma decisão independente com impacto próprio, por exemplo se o produto também precisasse aceitar a escrita de anotações em RTL.

## Dois clientes inéditos

O Codex CLI executou as entrevistas com Melvin e Flora no laboratório. Para comparar os casos, pedimos a Melvin uma entrega pequena com textos apenas em português e outra cuja função principal envolvesse ler originais em árabe ou hebraico. Melvin inventou os dois produtos e os clientes. Flora recebeu apenas a conversa pública. O esforço foi reduzido para `low` nesses ensaios, preservando as preferências da aplicação. Não há comparação controlada de custo ou duração com ensaios anteriores.

### Irrigação da cooperativa

O pedido inicial era substituir um aplicativo de celular que travava ao controlar uma bomba. A primeira pergunta explorou o que o operador precisa saber para encerrar a tarefa. A resposta distinguiu o envio do comando da confirmação de que a bomba parou. O cliente também explicou que, sem conexão, prefere saber imediatamente que a ordem não saiu e que ela não deve ser executada mais tarde. Ligar a bomba pelo celular pode esperar.

O painel físico da estufa entrou indevidamente na seleção de canais quando o operador explicou como confere a parada. Acrescentamos o pedido inicial como contexto da extração de evidências. Repetimos a leitura daquela resposta e testamos mais duas variações separadas da conversa.

| Condição | Canais identificados após o ajuste |
| --- | --- |
| O cliente explica como consulta o painel existente | Celular |
| Também solicita refazer a tela do painel | Celular e painel |
| Um painel já selecionado é excluído expressamente da entrega | Celular |

Repetimos a extração das nove primeiras falas da cliente em ordem, incluindo as referências posteriores ao painel. Só o celular permaneceu como canal. Surgiu uma decisão distinta sobre a identidade dos sistemas que trocam informações. A existência dessa interação não confirma que o equipamento seja capaz de enviar a leitura usada para verificar a parada.

Na pergunta sobre a identidade do serviço, a resposta mencionou o painel como destinatário do comando. A primeira leitura criou uma segunda integração e gerou uma pergunta adicional. Repetimos a leitura indicando em `focus` o canal da pergunta. A decisão ficou na integração já existente. Uma resposta de controle, “Ainda não sei se essa verificação é necessária. Preciso consultar a equipe.”, manteve a integração sem resposta.

### Pesquisa de anúncios históricos

A cliente precisa comparar nomes e endereços em anúncios de uma mercearia. Pode transcrever os recortes e colar os textos. É ela quem avalia a correspondência entre as lojas e pode conservar uma dúvida. Precisa levar o trabalho da biblioteca para casa. A página deve abrir no navegador sem instalação nem conta própria. A primeira versão pode depender de internet.

A pergunta sobre RTL foi a primeira. A pergunta sobre preparar a interface para traduções foi a décima primeira. A resposta “Por enquanto, português dá conta. Se algum dia eu quiser que outra pessoa use a página em outro idioma, a gente vê isso depois.” foi inicialmente interpretada como negativa. Ajustamos as instruções de leitura e repetimos o fechamento desde essa resposta em uma cópia.

| Resposta à mesma pergunta | Resultado observado |
| --- | --- |
| A cliente prefere decidir depois | `deferred` no canal, proposta pendente e mínimo incompleto |
| “Não quero preparar a interface para traduções nesta primeira versão.” | `false` |
| “Sim. Preciso poder traduzir os botões e as mensagens depois.” | `true` |

As duas respostas de controle foram testadas isoladamente. Nenhuma substituiu a resposta de Melvin. A síntese corrigida manteve a direção de leitura apenas nos trechos originais e distinguiu o assunto adiado do idioma da estreia.

> [!NOTE]
> As leituras de escopo e de adiamento são interpretações da especialista. O MadHive confere a origem dos trechos, os tipos de resposta e a elegibilidade dos caminhos. Um trecho autêntico ainda pode receber uma interpretação incorreta. Por isso, os testes com o modelo complementam os testes de contrato.

## Resultado da comparação

Hexa comparou os dois históricos com os pareceres de Melvin. Cada fechamento foi retomado em cópias durante os ajustes. A contagem é a do histórico final de cada caso e exclui as chamadas internas, as tentativas anteriores e a síntese.

| Caso | Primeira rodada | Segunda rodada | Momento de tratar RTL | Pendência obrigatória |
| --- | ---: | ---: | --- | --- |
| Irrigação | 9 | 3 | 12ª pergunta, em conjunto com traduções | Verificar as capacidades do controlador existente |
| Anúncios | 8 | 3 | 1ª pergunta, com traduções na 11ª | A cliente adiou a preparação para traduções |

Os dois casos respeitaram o máximo de duas perguntas por dimensão em cada rodada. A prioridade mudou a ordem e preservou a cobertura. Em ambos, `minimum` ficou falso. Na pesquisa, o seletor ainda classifica traduções como `ask` por faltar uma resposta tipada. O planejamento exclui o item adiado da fila. Para saber se a pergunta será feita, consulte `agenda` e `progress`.

Na irrigação, Melvin e Hexa identificaram que a síntese podia sugerir confirmação instantânea da parada. Repetimos apenas a síntese, preservando as respostas. A nova redação limitou o aviso imediato à falta de sinal. O prazo para confirmação física permanece indefinido.

### Verificação da base

Hexa recomendou testar a suficiência do cartão **Qualidade** antes de sugerir outro sobre a confirmação de ações remotas. Comparar uma situação em que basta saber que o comando foi recebido com outra em que é preciso demonstrar o efeito final. Se a sondagem existente distinguir as duas necessidades e registrar o critério de aceite, preservar o cartão. Um cartão adicional merece avaliação quando houver uma decisão independente que outras etapas precisem consultar separadamente.

O [ensaio de Qualidade](qualidade.md) confronta as duas gráficas e verifica se a mesma orientação funciona em outros produtos.
