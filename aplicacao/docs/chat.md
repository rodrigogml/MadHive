# Chat corporativo com a Hexa

Ao atualizar o pacote da Hexa, seguir as [orientações sobre identidade, histórico e retomadas](../../docs/execucao-de-especialistas.md#identidade-dos-especialistas).

Abra **Chat** na [barra de ferramentas](navegacao.md#painel-de-ferramentas) ou no centro da barra inferior do celular. A Hexa é a Curadora de Conhecimento. A conversa é da empresa e funciona com ou sem projeto aberto.

![Início da conversa com a Hexa no celular, tablet e desktop](ferramentas/chat-aberto.png)

## Conversar e retomar

1. Confira a sessão do Codex em [Configurações → Geral → Executor](index.md#codex-e-discovery). O consumidor da fila de conversas aparece como **Discovery** em `.\servidor.ps1 status`.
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

1. Abra **Conhecimento → Especificação de software → Cartões de definição**. Escolha **Interação humana → Canais** e clique em **Revisar**.
2. Selecione uma conversa ou use **Nova conversa**. O Chat preserva o rascunho do destino. O **×** no anexo retira o cartão e mantém o texto.
3. Escreva, por exemplo, “Como podemos diferenciar canais de uso e ambientes de execução na pergunta deste cartão?”. Só **Enviar** inicia a consulta.
4. Se a Hexa pedir esclarecimentos, responda na mesma conversa. A pergunta carrega a revisão de origem. Ao concluir, a Hexa pode recomendar manter o cartão ou apresentar uma [proposta com justificativa, impacto e evidências](ferramentas/desktop-revisar-proposta.png). O exemplo usa uma resposta de teste. Os arquivos permanecem intactos.

![Escolha da conversa no celular, tablet e desktop](ferramentas/revisar-conversas.png)

![Rascunho com a referência removível do cartão](ferramentas/revisar-anexo.png)

[Ver o diálogo de primeira conversa](ferramentas/revisar-destino.png) · [Ver o Chat no tema escuro](ferramentas/revisar-escuro.png)

> [!TIP]
> Cada mensagem inicial pode anexar um cartão. Se a conversa aguarda resposta, conclua a pergunta ou escolha outro destino. Para trocar o cartão de um rascunho, remova o anexo atual e use **Revisar** na outra ficha. Fechar ou recarregar a página descarta também os anexos ainda não enviados.

## Comparar e decidir

> [!NOTE]
> O fluxo abaixo atende às perguntas do modelo anterior. Para os cartões individuais, o [desenho dos blocos de consulta e proposta](../../docs/curadoria/validacao-da-base.md#a-proposta-pertence-à-conversa) mantém a comparação e a decisão na mensagem de origem. Essa extensão ainda será implementada.

Na resposta da Hexa, clique em **Comparar**. O diálogo recupera a pergunta da revisão enviada, inclusive quando a conversa teve pausas. No celular, os dois textos aparecem um abaixo do outro. No tablet e no desktop, ficam lado a lado. **Onde o cartão é usado** mostra os trabalhos e destinos da época da revisão. Expanda **Justificativa e impacto** para ver a explicação e as evidências.

![Comparação de uma pergunta em três larguras, com resposta de teste](ferramentas/comparar-pergunta.png)

| Ação | Resultado |
| --- | --- |
| Solicitar ajustes | Volta ao Chat com o cartão, a sugestão anterior e o pedido de redação final. Preserve ou edite o rascunho e envie quando quiser. A proposta anterior continua no histórico. |
| Recusar | Pede confirmação e encerra aquela proposta, mantendo o registro da recusa. |
| Aprovar | Mostra novamente os dois textos. A confirmação registra a redação exata, a revisão de origem, o responsável e a data. A publicação fica pendente. |
| Publicar | Permite conferir a alteração aprovada. **Confirmar publicação** atualiza a pergunta no catálogo corporativo. |

> [!IMPORTANT]
> Apenas uma substituição estruturada da pergunta vigente admite aprovação. Uma [recomendação antiga em texto livre](ferramentas/comparar-historico.png) pode ser recusada ou servir de base para um pedido de ajuste. Se o cartão ou seus vínculos mudaram, abra a ficha atual e use **Revisar**. A comparação original permanece disponível para consulta e recusa.

Cada resposta tem uma decisão independente. Reabrir o diálogo após decidir mostra o resultado e a data. É possível deixar uma pergunta aprovada para publicar em outro momento.

[Tema escuro](ferramentas/comparar-escuro.png) · [Impacto e evidências](ferramentas/comparar-impacto.png) · [Confirmação](ferramentas/comparar-confirmar.png) · [Exemplos de decisões em banco de teste](ferramentas/comparar-decisao.png)

## Publicar a pergunta aprovada

Abra **Comparar** na resposta aprovada e escolha **Publicar**. Confira as duas perguntas e use **Confirmar publicação**. **Voltar** preserva a aprovação para depois. O exemplo abaixo usa uma cópia isolada do cartão Canais e uma resposta de teste.

![Confirmação da publicação no celular, no tablet e no desktop](ferramentas/publicar-confirmar.png)

O Chat passa a mostrar **Publicada** com a data. A comparação preserva as duas redações. O navegador de cartões aberto na mesma página recarrega a pergunta e mantém a seleção. As respostas já registradas nos Briefings dos projetos permanecem intactas.

[Resultado no tema claro](ferramentas/publicar-resultado.png) · [Resultado no tema escuro](ferramentas/publicar-escuro.png)

> [!IMPORTANT]
> Se o cartão ou seus vínculos mudaram, solicite uma nova revisão. Se o sistema exibir **Retomar publicação** após uma interrupção, ele confere a revisão disponível. Quando a troca já ocorreu, conclui o registro sem repetir a escrita. Se o conteúdo divergir tanto da origem quanto do resultado esperado, a operação termina em conflito.

## Integração

A [API](../app/Http/Controllers/ChatController.php) exige sessão e as mesmas regras de origem e CSRF das [operações com Codex](index.md#contrato-do-piloto). O canal corporativo usa o [serviço de execução do MadHive](../../docs/execucao-de-especialistas.md) e o pacote `mh-hexa-knowledge-curator / curate-knowledge`. O servidor determina o contexto, o especialista e o transporte.

| Operação | Resultado |
| --- | --- |
| `GET /api/chat/conversations` | Resumo das conversas corporativas do usuário, da mais recente para a mais antiga. |
| `GET /api/chat/conversations/{uuid}` | Título, estado do último turno e histórico público com autoria, respostas vinculadas e blocos interativos. |
| `POST /api/chat/conversations/{uuid}/messages` | Recebe `clientMessageId` (UUID), `text` (até 8.000 caracteres), `replyTo` (UUID da pergunta pendente ou nulo) e opcionalmente `reference` ao iniciar uma revisão. Devolve `202` e `receiptId`. |
| `GET /api/chat/conversations/{uuid}/proposals/{response}` | Recupera uma resposta concluída da Hexa na conversa do usuário. Retorna `comparisonId`, cartão de origem, consumidores, vigência, proposta e eventual decisão. |
| `POST /api/chat/conversations/{uuid}/proposals/{response}` | Aceita apenas `comparisonId` e `decision` com valor `approved` ou `declined`. Devolve a comparação com a decisão registrada. |
| `POST /api/chat/conversations/{uuid}/proposals/{response}/publish` | Aceita somente `comparisonId`. Devolve a comparação com `decision.publication.at` e `decision.publication.revision`. Repetições devolvem o registro original. |

O [serviço de comparação](../app/Conversation/Service/CardProposalComparison.php) identifica a mensagem original e recupera os dados da cópia privada. A lista de recursos completa permanece no servidor. A [decisão](../app/Conversation/Service/ChatProposalService.php) fica vinculada à comparação exibida. A confirmação confere novamente a proposta armazenada e, para aprovar, a vigência do cartão. Repetir a mesma decisão recupera o registro original. Uma decisão oposta ou uma comparação divergente resulta em `409`. Se a confirmação perder a resposta de rede, a interface consulta o estado antes de oferecer nova tentativa.

Ao atualizar a instalação, aplique as migrações de [decisões](../database/migrations/2026_12_27_000003_create_chat_proposal_decisions.php) e [publicações](../database/migrations/2026_12_27_000004_create_chat_proposal_publications.php) antes de carregar o histórico e reinicie os consumidores da fila.

### Garantias da publicação

1. O [serviço de publicação](../app/Conversation/Service/ApprovedCardPublication.php) identifica o dono da decisão, confere o conteúdo aprovado e registra no banco a revisão de destino antes da escrita. A decisão conserva a revisão de origem. A troca apenas da redação gera uma nova revisão do cartão e preserva a versão do contrato do módulo usada pelos repertórios.
2. O [preparo](../app/Knowledge/Service/CardQuestionPublication.php) resolve o arquivo em `definitions/cards/` pelo catálogo do servidor. A operação exige catálogo consistente, vínculos vigentes e resultado válido pelo schema. Apenas o literal JSON de `question` muda. Não há caminho ou texto de substituição no pedido HTTP.
3. A [gravação](../app/Knowledge/Service/CardModuleWriter.php) serializa as publicações nesta instalação com um bloqueio em `storage/framework/`. Confere o arquivo original antes de substituir o módulo por um temporário da mesma pasta. Se a conferência posterior falhar, restaura o original somente se os bytes ainda corresponderem à própria gravação. Editores externos ao MadHive não participam desse bloqueio.
4. Banco e arquivo têm confirmações separadas. Enquanto o recibo estiver incompleto, `decision.pending` permite retomar a operação. Após a publicação, `current` continua indicando se a revisão **original** coincide com o catálogo. O recibo identifica a revisão publicada mesmo após novas alterações.

Os testes de [publicação](../tests/Feature/ChatProposalTest.php), [preparo](../tests/Unit/CardQuestionPublicationTest.php) e [gravação](../tests/Unit/CardModuleWriterTest.php) exercitam o fluxo em cópias isoladas, inclusive concorrência e recuperação após falhas.

### Revisões e execução

O navegador envia em `reference` somente o `id` e a `revision` obtida de `reviewRevision` em `GET /api/knowledge`. O [serviço de revisão](../app/Knowledge/Service/CardReview.php) reconstrói a seleção no servidor. Um cartão indisponível resulta em `422`. Se a definição ou seus vínculos mudaram, o servidor responde `409` com `reference_changed` antes de iniciar a execução. Remova a referência, feche e reabra **Cartões de definição** para ler os dados atuais e anexe novamente ao mesmo rascunho.

O primeiro turno da revisão guarda uma cópia cifrada das evidências. A resposta a uma pergunta pendente identifica a pergunta com `replyTo` e omite `reference`. O servidor recupera a cópia original, inclusive nas retomadas técnicas. A próxima consulta livre começa sem anexo. O histórico público expõe `reference` com identificador, título e revisão na mensagem original e, quando houver, `proposal` na resposta. O conteúdo privado da execução permanece no servidor.

O [serviço de conversas](../app/Conversation/Service/ChatService.php) reserva a resposta e o recibo junto com a inclusão na fila. Uma repetição idêntica recupera o mesmo recibo. O servidor recusa com `409` o uso do mesmo identificador com outro conteúdo, uma resposta desatualizada ou um envio durante outro turno pendente. O proprietário distingue as conversas da área de trabalho das entrevistas do piloto. O projeto nulo identifica o contexto corporativo de um proprietário.

O [consumidor da fila](../app/Conversation/Jobs/ExecuteChatTurn.php) reabre a configuração do primeiro turno. Em `needs_creator`, guarda a continuação cifrada no servidor e publica a pergunta. Em `continue`, agenda outra chamada com o mesmo recibo e um número de etapa diferente. Após duas retomadas técnicas sem conclusão, informa a interrupção. Um resultado `uncertain` requer conferência do recibo antes de iniciar outra conversa. O sistema evita disparar novamente uma operação cujo resultado é desconhecido.

Os [testes da API e da fila](../tests/Feature/ChatTest.php), do [serviço da Hexa](../tests/Unit/HexaServiceTest.php) e do [painel](../tests/Browser/chat.test.mjs) usam respostas controladas. Para conferir a integração com uma conta real, envie a pergunta do exemplo e verifique a resposta no histórico após uma recarga.
