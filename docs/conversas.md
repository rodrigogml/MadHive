# Uma conversa com vários especialistas

O histórico pertence ao projeto. Quem conduz uma entrevista, quem recebe o próximo envio e quem assina uma resposta podem ser pessoas diferentes. Mostrar o destinatário antes do envio permite falar diretamente com o especialista certo. O [Favo](favo.md) coordena quando necessário.

> [!NOTE]
> O [protótipo](../prototipos/index.html#conversas) simula os participantes. Cada conversa conserva seu histórico, destinatário e rascunho ao trocar de janela ou projeto. Os dados ficam em memória até recarregar a página. O envio de uma mensagem preserva o documento vigente. O [roteiro de teste](../prototipos/docs/index.md#conversar-com-vários-especialistas) permite reproduzir as trocas.

## O que aproveitar do Onmyōji

| Recurso observado | Adaptação ao MadHive |
| --- | --- |
| O seletor e a busca por `@` definem um destinatário por conversa. | Uma conversa livre começa com o Favo. Escolher `@Design` direciona as próximas mensagens livres a Design e preserva o texto já digitado. |
| Uma resposta interativa identifica a mensagem e o bloco de origem. | Responder a uma pergunta antiga recupera seu autor e assunto. As escolhas de vários blocos da mesma mensagem podem seguir com um comentário em um único envio. |
| O histórico identifica quem solicitou um trabalho e quem devolveu o resultado. | Distinguir uma consulta pontual de uma transferência. Só a transferência passa a condução ao colega. |
| A conversa pública continua disponível ao trocar de participante. | **Revisar** leva a referência do cartão ao curador na conversa escolhida. Assim, o usuário pode discutir uma decisão no contexto em que surgiu. |

## Como funciona o destinatário no protótipo

Uma transferência explícita muda o destino das próximas mensagens livres. Uma consulta mostra o pedido e o parecer atribuído ao convidado. O responsável original segue conduzindo a conversa. Apenas o destinatário escolhido recebe o próximo envio.

**Responder** cria um rascunho vinculado ao autor e à mensagem de origem. Ao pausar a resposta, as opções e o comentário ficam com a pergunta. O usuário pode falar com outro especialista e retomar a resposta pelo indicador de pendências. Ao enviá-la, volta ao rascunho livre anterior.

**Revisar** vincula a mensagem ao curador. Retirar o anexo restaura o destino anterior. Na simulação, enviar a revisão torna o curador o interlocutor das próximas mensagens livres. Essa escolha permite continuar a discussão do cartão.

### Exemplo da calculadora

O Favo transfere o Briefing ao Discovery. Enquanto a pergunta sobre espaçamento está em aberto, o usuário revisa os idiomas do desktop. O Discovery consulta Design sobre escrita da direita para a esquerda e continua a entrevista. Se o usuário conversar diretamente com Design e depois responder à pergunta sobre espaçamento, a resposta chega ao Discovery, autor daquela pergunta.

## Anatomia em avaliação

O [ensaio visual](../prototipos/docs/index.md#anatomia-das-mensagens) organiza a mensagem em autoria e horário, contexto, conteúdo e ações. No corpo, uma referência pode abrir o cartão de origem e uma consulta pode revelar a solicitação feita ao colega. O rodapé e o menu atuam sobre a mensagem inteira.

A proposta híbrida agrupa as escolhas de uma entrevista e o comentário em um único envio. Uma decisão sobre uma proposta específica tem seus próprios botões. Pedir ajustes volta à conversa com o autor e aguarda a mensagem do usuário. A validação visual precede a escolha do contrato definitivo dos blocos.

Os especialistas priorizam os componentes do catálogo corporativo. Quando uma pergunta pede uma apresentação própria, podem descrever um formulário em HTML. A [proposta para os blocos de conversa](blocos-de-conversa.md) detalha como reunir as respostas, recuperar o autor e preservar o layout do chat.

O [contrato experimental de mensagens](conversas/contrato.md) usa grupos para separar o que pode ser respondido de uma vez. O [exemplo de idiomas](conversas/calculadora.idiomas.json) mostra como a pergunta sobre RTL pode continuar aberta depois do envio dos idiomas e do formato numérico. O [Discovery atual do BigHeads](conversas/bigheads.md) faz uma pergunta por vez, com uma retomada por solicitação.

## Próxima integração

No [piloto funcional](piloto-briefing.md), vale testar a retomada desse exemplo após reiniciar o serviço. O histórico precisa preservar autoria, destinatário e vínculos com perguntas e revisões. Uma consulta deve entregar ao colega apenas a questão e os dados pertinentes. A conversa pública pode registrar o pedido e o resultado resumido. Tabelas editáveis, gráficos e diagramas do Onmyōji podem esperar até que um artefato exija essas formas de interação.

## Referências no repositório Onmyōji

- `onmyoji-daemon/docs/especialistas-web.md` descreve a troca de participante e o contexto das delegações.
- `webui/public/assets/chat-specialists.js` trata a seleção e as menções no rascunho.
- `webui/public/assets/chat-specialist-interactions.js` apresenta pedidos, resultados e detalhes recolhíveis.
- `webui/public/assets/chat-response-blocks.js` apresenta os blocos e `webui/public/assets/chat-live.js` vincula a resposta à origem.
