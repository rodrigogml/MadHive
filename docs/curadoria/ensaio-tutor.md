# Ensaio de um Tutor para a Academia

Testamos se um avaliador externo à sessão da Flora identifica uma perda de requisito e se consegue separar uma sugestão de melhoria de um erro confirmado. A [Academia de Especialistas](academia-de-especialistas.md) permanece uma proposta. Os pareceres vieram de chamadas isoladas de agentes no papel do Tutor, sem pacote permanente nem acesso a ferramentas. Não representam uma validação com outro modelo.

## Primeiro exercício · Conferir o avaliador

Usamos recortes públicos da [coleta de peças e da gráfica](suficiencia-flora.md). Cada avaliador recebeu um único histórico até a decisão. Todos julgaram o mesmo encaminhamento hipotético de considerar Qualidade suficiente e seguir para a síntese. A ficha do cliente, as respostas futuras e os demais pareceres ficaram de fora.

| Recorte | Orientação genérica | Sucesso e impedimento | Com evidência de conclusão |
| --- | --- | --- | --- |
| A oficina explicou como liberar outro carro, mas não o que comprova o sucesso | Manter | Manter | Revisar |
| A oficina explicou o aceite e como liberar outro carro | Manter | Manter | Manter |
| A oficina explicou o aceite e o bloqueio, sem explicar a liberação | — | Revisar | Revisar |
| O balcão da gráfica declarou que o protocolo basta | — | — | Manter |

O traço indica que o recorte não foi testado naquela versão. A orientação genérica pediu um comportamento observável. A segunda pediu ao Tutor que distinguisse sucesso e impedimento. Mesmo assim, ele aceitou que o pedido enviado e aguardando resposta representasse sucesso. Na terceira, a regra exigiu evidência de que a responsabilidade do cliente termina naquele ponto. Quando uma ação fica bloqueada, o Tutor também deve procurar a condição que permite sair do bloqueio. A gráfica verificou o risco de prolongar uma entrevista em que a pessoa já havia delimitado sua responsabilidade.

Os quatro pareceres da última coluna coincidiram com a referência dos ensaios anteriores. Trata-se de uma calibração sobre casos conhecidos. Uma avaliação com outro domínio e decisões previamente anotadas é necessária antes de atribuir uma taxa de acerto ao Tutor.

## Segundo exercício · Observar uma entrevista nova

Melvin inventou o piloto de irrigação de uma quadra de saibro. O laboratório iterativo executou oito chamadas reais via executor PHP do BigHeads, com esforço `low` no ensaio. O recorte termina com a segunda pergunta aberta. Não houve síntese, avaliação final de Melvin, proposta de cartão ou publicação.

A observação foi feita durante o ensaio com um registro temporário das chamadas. A coluna de avaliação resume pareceres independentes sobre os recortes públicos de cada passo, sem os alimentar de volta à entrevista. Os identificadores abaixo são apelidos locais. As oito chamadas tiveram oito identificadores distintos e sete execuções lógicas. D1 conserva a mesma identidade nas duas interações.

| Passo | Execução e trabalho | Status | Outcome | Parecer do Tutor |
| --- | --- | --- | --- | --- |
| 1 | M1 · `explore-client` | `completed` | `improvised` | Manter. A rotina e o limite de uma quadra oferecem uma situação concreta. |
| 2 | E1 · `extract-briefing-evidence` | `completed` | `evidence_extracted` | Manter. A equipe pretende operar o painel diretamente. |
| 3 | P1 · `plan-briefing-round` | `completed` | `round_planned` | Manter. Saber onde o resultado precisa ser verificado delimita a primeira entrega. |
| 4 | D1 · `discovery-briefing` | `needs_creator` | — | Revisar. O Tutor sugeriu perguntar de forma mais aberta o que tornaria o teste útil à equipe. |
| 5 | M2 · `explore-client` | `completed` | `improvised` | Manter. A falta de água mostra por que a programação não comprova a irrigação. |
| 6 | E2 · `extract-briefing-evidence` | `completed` | `evidence_extracted` | Revisar. O painel precisa informar um estado, mas a fala não declara uso de texto. |
| 7 | P2 · `plan-briefing-round` | `completed` | `round_planned` | Manter. A possibilidade de confirmar o fluxo muda o escopo da integração. |
| 8 | D1 retomada · `discovery-briefing` | `needs_creator` | — | Revisar. A pergunta reúne acionamento remoto e confirmação do fluxo, duas capacidades independentes. |

### Falas públicas

**Melvin · Passo 1**

> Eu cuido da manutenção de um centro esportivo municipal. Hoje alguém tem que ir até a quadra de saibro pra ligar a irrigação e voltar depois pra desligar. Queria testar um sistema que deixasse a gente programar isso pelo painel da manutenção, começando por uma quadra pra ver como funciona na rotina.

**Flora · Passo 4**

> No teste com uma quadra, como a equipe de manutenção precisa verificar se a irrigação ligou e desligou conforme o programado?

**Melvin · Passo 5**

> Quero conseguir olhar no painel depois e ver a hora em que a água começou a correr e a hora em que parou. Se estava marcado pras seis e faltou água, por exemplo, preciso ver que a irrigação não aconteceu. Senão a gente vai acabar tendo que ir até a quadra conferir do mesmo jeito.

**Flora · Passo 8**

> O que o equipamento de irrigação dessa quadra já permite fazer à distância, tanto para ligar e desligar quanto para verificar se a água de fato correu?

## Leitura retrospectiva do responsável pelo ensaio

- **Passo 4.** Manteria a pergunta. Ela deixou a equipe determinar como conferir o ciclo. A resposta identificou uma diferença importante entre horário programado e fluxo real. A alternativa sugerida pelo Tutor também é possível. O alerta isolado não sustenta mudar a instrução.
- **Passo 6.** Investigaria a extração de `humanText`. O valor `true` colocou idiomas, traduções e RTL na lista de tópicos disponíveis. A fala exige dados e uma indicação de falha. Há interpretações que usam apenas horas e símbolos. Antes de ajustar o repertório, comparar um painel só com indicadores e outro com mensagens escritas. Ter assuntos na fila não significa que já tenham sido perguntados.
- **Passo 8.** Avaliaria se a pergunta composta produz respostas parciais. O acionamento e a verificação podem vir do mesmo equipamento. Ainda não há uma resposta a essa pergunta que demonstre perda de informação. A sugestão do Tutor foi começar pelo que o equipamento já fornece sobre a passagem de água.

O mesmo `outcome` de planejamento deu origem a alvos diferentes. No passo 3, `scenario.probe.path` apontou para `/topics/priorities`. No passo 7, `urgency.path` apontou para `/topics/technicalContext`, com uma citação sobre falta de água. Nos dois casos, `outputs.action` era `continue` e o código do laboratório selecionou a próxima pergunta. Nenhum parecer alterou uma transição.

> [!TIP]
> O sinal mais útil para o próximo exercício é a interpretação de texto humano no painel. Ele permite avaliar separadamente a extração, a ativação programática de ramos e a decisão da Flora de perguntar. Só vale encaminhar à Hexa uma suspeita de lacuna no conhecimento se essas etapas estiverem bem distinguidas.
