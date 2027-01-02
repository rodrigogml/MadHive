# Chat corporativo com a Hexa

Ao atualizar o pacote da Hexa, seguir as [orientações sobre identidade, histórico e retomadas](../../docs/execucao-de-especialistas.md#identidade-dos-especialistas).

Abra **Chat** na [barra de ferramentas](navegacao.md#painel-de-ferramentas) ou no centro da barra inferior do celular. A Hexa é a Curadora de Conhecimento. A conversa é da empresa e funciona com ou sem projeto aberto.

![Início da conversa com a Hexa no celular, tablet e desktop](ferramentas/chat-aberto.png)

## Conversar e retomar

1. Confira a sessão do Codex em [Configurações → Geral → Executor](index.md#configurar-o-codex). O consumidor da fila de conversas aparece como **Chat** em `.\servidor.ps1 status`.
2. Selecione **Nova conversa** pelo botão **+** e escreva uma dúvida. Por exemplo, “Quando vale separar idiomas e direção da escrita em dois cartões?”.
3. Use o avião de papel ou Enter para enviar. Shift+Enter quebra a linha. O primeiro envio cria a conversa e fornece um título com o começo da mensagem.
4. Se a Hexa fizer uma pergunta, selecione opções, escreva uma resposta ou combine as duas formas. A seleção prepara o texto para conferência. Só o envio retoma a execução.
5. Clique no título para abrir a lista. Selecione outra conversa para consultar o histórico e retomar uma pergunta pendente. O Chat acompanha [o andamento do envio](ferramentas/celular-chat-fila.png) enquanto a conversa está visível. Fechar o painel mantém o trabalho na fila.

> [!IMPORTANT]
> O envio usa o Codex CLI do servidor e pode consumir tokens. A Hexa recebe a dúvida, o contexto recente da conversa e os anexos escolhidos para o envio.

![Exemplo de pergunta interativa com resposta de teste no transporte](ferramentas/chat-hexa.png)

[Ver a mesma pergunta no tema escuro](ferramentas/chat-hexa-escuro.png)

O servidor mantém o histórico enviado e as pausas por usuário. O navegador guarda o identificador da última conversa selecionada. Os rascunhos ficam na memória da aba, separados por conversa, durante a troca de projeto, ferramenta ou tamanho de tela. Fechar ou recarregar a página descarta o texto ainda não enviado.

## Anexar arquivos do projeto

Em **Arquivos do projeto**, use **Enviar para o Chat** no menu de contexto de um arquivo ou na barra de ferramentas. Escolha uma conversa ou use **Nova conversa**. O Chat aceita até 10 arquivos de texto UTF-8 e 64 KiB de conteúdo no conjunto. O X ao lado do nome remove esse arquivo do rascunho.

Ao enviar a mensagem, o servidor guarda uma cópia cifrada do conteúdo selecionado para a consulta e suas retomadas. O histórico mostra os nomes dos anexos. Cada conversa mantém seu rascunho na memória da aba.

## Revisar um cartão

1. Abra **Sistema → Conhecimento → Especificação de software → Cartões de definição**. Escolha **Interfaces e Canais → Canais e plataformas de interação** e clique em **Revisar**.
2. Selecione uma conversa ou use **Nova conversa**. O Chat preserva o rascunho do destino. O **×** no anexo retira o cartão e mantém o texto.
3. Escreva, por exemplo, “Como podemos deixar mais claro o objetivo deste cartão para quem precisa indicar a plataforma de uma aplicação web?”. Só **Enviar** inicia a consulta.
4. Se a Hexa pedir esclarecimentos, responda na mesma conversa. A pergunta carrega a revisão de origem. Ao concluir, a Hexa pode recomendar manter o cartão ou apresentar uma proposta com justificativa, impacto e evidências. Os arquivos permanecem intactos.

> [!TIP]
> Cada mensagem inicial pode anexar um cartão. Se a conversa aguarda resposta, conclua a pergunta ou escolha outro destino. Para trocar o cartão de um rascunho, remova o anexo atual e use **Revisar** na outra ficha. Fechar ou recarregar a página descarta também os anexos ainda não enviados.

## Comparar e decidir

Na resposta da Hexa, use **Comparar** para confrontar o objetivo do cartão (`intent`) com a recomendação da especialista e consultar a justificativa e o impacto. Confira as posições do cartão na árvore para analisar os efeitos de uma mudança.

| Ação | Resultado |
| --- | --- |
| Solicitar ajustes | Prepara um pedido de revisão na conversa. Confira o rascunho antes de enviar. |
| Recusar | Pede confirmação e encerra aquela proposta, mantendo o registro da recusa. |

> [!IMPORTANT]
> A recomendação é textual. O Chat preserva a definição corporativa. Se o cartão ou seus vínculos mudaram, abra a ficha atual e use **Revisar**. A [proposta de publicação mediante aprovação](../../docs/curadoria/validacao-da-base.md#a-proposta-pertence-à-conversa) depende de implementação.

## Integração

A [API](../app/Http/Controllers/ChatController.php) exige sessão e as mesmas regras de origem e CSRF das [operações com Codex](index.md#contrato-da-api). O canal corporativo usa o [serviço de execução do MadHive](../../docs/execucao-de-especialistas.md) e o pacote `mh-hexa-knowledge-curator / curate-knowledge`. O servidor determina o contexto, o especialista e o transporte.

| Operação | Resultado |
| --- | --- |
| `GET /api/chat/conversations` | Resumo das conversas corporativas do usuário, da mais recente para a mais antiga. |
| `GET /api/chat/conversations/{uuid}` | Título, estado do último turno e histórico público com autoria, respostas vinculadas e blocos interativos. |
| `POST /api/chat/conversations/{uuid}/messages` | Recebe `clientMessageId` (UUID), `text` (até 8.000 caracteres), `replyTo` (UUID da pergunta pendente ou nulo) e opcionalmente `reference` ao iniciar uma revisão. Devolve `202` e `receiptId`. |
| `GET /api/chat/conversations/{uuid}/proposals/{response}` | Recupera a comparação e eventual decisão a partir da mensagem da especialista. |
| `POST /api/chat/conversations/{uuid}/proposals/{response}` | Recebe `comparisonId` e `decision` com valor `declined`. Retorna a comparação com a recusa registrada. |

O [serviço de comparação](../app/Conversation/Service/CardProposalComparison.php) recupera os dados da cópia privada vinculada à mensagem original. A [decisão](../app/Conversation/Service/ChatProposalService.php) corresponde à comparação exibida.

### Revisões e execução

O navegador envia em `reference` somente o `id` e a `revision` obtida de `reviewRevision` em `GET /api/knowledge/navigation`. O [catálogo de navegação](../app/Knowledge/Service/NavigationCatalog.php) reconstrói a seleção no servidor. Um cartão indisponível resulta em `422`. Se a definição ou seus vínculos mudaram, o servidor responde `409` com `reference_changed` antes de iniciar a execução. Remova a referência, feche e reabra **Cartões de definição** para ler os dados atuais e anexe novamente ao mesmo rascunho.

O primeiro turno da revisão guarda uma cópia cifrada das evidências. A resposta a uma pergunta pendente identifica a pergunta com `replyTo` e omite `reference`. O servidor recupera a cópia original, inclusive nas retomadas técnicas. A próxima consulta livre começa sem anexo. O histórico público expõe `reference` com identificador, título e revisão na mensagem original e, quando houver, `proposal` na resposta. O conteúdo privado da execução permanece no servidor.

O [serviço de conversas](../app/Conversation/Service/ChatService.php) reserva a resposta e o recibo junto com a inclusão na fila. Uma repetição idêntica recupera o mesmo recibo. O servidor recusa com `409` o uso do mesmo identificador com outro conteúdo, uma resposta desatualizada ou um envio durante outro turno pendente. O projeto nulo identifica o contexto corporativo de um proprietário.

O [consumidor da fila](../app/Conversation/Jobs/ExecuteChatTurn.php) reabre a configuração do primeiro turno. Em `needs_creator`, guarda a continuação cifrada no servidor e publica a pergunta. Em `continue`, agenda outra chamada com o mesmo recibo e um número de etapa diferente. Após duas retomadas técnicas sem conclusão, informa a interrupção. Um resultado `uncertain` requer conferência do recibo antes de iniciar outra conversa. O sistema evita disparar novamente uma operação cujo resultado é desconhecido.

Os [testes da API e da fila](../tests/Feature/ChatTest.php), do [serviço da Hexa](../tests/Unit/HexaServiceTest.php) e do [painel](../tests/Browser/chat.test.mjs) usam respostas controladas. Para conferir a integração com uma conta real, envie a pergunta do exemplo e verifique a resposta no histórico após uma recarga.
