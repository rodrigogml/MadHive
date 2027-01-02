# Hexa · Curadora de Conhecimento

![Retrato da Hexa](../specialists/knowledge/mh-hexa-knowledge-curator/profile.png)

A Hexa mantém a qualidade dos cartões da empresa e da navegação em todas as etapas do SDD. É a destinatária do [Chat corporativo](../aplicacao/docs/chat.md). A conversa pode começar com uma dúvida geral, inclusive sem projeto aberto.

> [!NOTE]
> A Hexa trabalha em modo de leitura. O [Chat](../aplicacao/docs/chat.md#comparar-e-decidir) compara o objetivo do cartão com a recomendação da especialista. A [proposta de publicação mediante aprovação](curadoria/validacao-da-base.md#integração-proposta-para-a-hexa) reserva o MCP à consulta e à validação sem gravação.

## Quem decide o quê

| Participante | Responsabilidade |
| --- | --- |
| Hexa | Curadoria de dimensões, grupos, cartões, condições, enumerações e vínculos. Formula as mudanças e avalia dependências. |
| Especialistas do SDD | Usam o conhecimento e cuidam dos documentos dos projetos. A proposta é registrar suspeitas de lacuna por uma ferramenta assíncrona do MadHive. |
| Favo | Coordena o encaminhamento quando solicitado. A conversa direta com a Hexa dispensa intermediação. |
| Fundador | Avalia a recomendação, pede ajustes ou recusa. |
| MadHive | Controla as permissões, monta as evidências e registra a conversa, a revisão de origem e a decisão. |

O fundador pode conversar diretamente com a Hexa. O Discovery consulta o conhecimento pelo MadHive e conduz a entrevista sem recorrer à Hexa. A [curadoria assíncrona](curadoria/cobertura-da-entrevista.md) prevê agrupar observações de projetos e instâncias para análise posterior e testar propostas em rodadas supervisionadas.

## Como fazer uma consulta

- **Dúvida geral.** Envie apenas `{"request":"Quando vale separar uma pergunta em dois cartões?"}`.
- **Revisão de uma definição.** Pelo comando [Revisar](../aplicacao/docs/chat.md#revisar-um-cartão), anexe a referência e descreva a dúvida. O servidor entrega à Hexa `request`, `resources`, `revision` e `focus`. Cada recurso tem `id`, `kind` e `content`.
- **Observação de um projeto.** Inclua como evidência somente o trecho autorizado. A conversa continua corporativa. A especialista pode recomendar uma alteração ou a manutenção da definição. A autoria de uma decisão do projeto continua com quem a registrou.

A [referência de trabalho](../specialists/knowledge/mh-hexa-knowledge-curator/references/curate-knowledge.md) explica como conferir os cartões e suas condições, comparar alternativas, avaliar efeitos nas outras etapas e identificar o que ainda precisa de verificação.

## Integração com o BigHeads

Use o [manifesto](../specialists/knowledge/mh-hexa-knowledge-curator/specialist.toml) do especialista `mh-hexa-knowledge-curator`, trabalho `curate-knowledge`, com os [dados de entrada](../specialists/knowledge/mh-hexa-knowledge-curator/input-schema.curate-knowledge.json) e o [contrato de saída](../specialists/knowledge/mh-hexa-knowledge-curator/output-schema.json). A execução pela aplicação passa pelo [serviço único](execucao-de-especialistas.md). O Chat corporativo trabalha em `Work/`, em leitura, com o recorte entregue na mensagem. A referência de trabalho acompanha a chamada em `developerInstructions` confiáveis. O executor carrega o arquivo principal, sem incorporar automaticamente o conteúdo de `references/`.

| Estado | Interpretação para a conversa |
| --- | --- |
| `completed / no_change` | Exibir a explicação em `summary`. |
| `completed / change_proposed` | Apresentar o resumo e os itens de `outputs.changes` associados à revisão recebida. A lista descreve propostas, sem comandos de escrita. |
| `needs_creator` | Apresentar a pergunta e guardar a continuação privada. O canal inicial admite `text` e `question` e pode ser limitado a texto. |
| `continue` | Retomar a mesma execução a partir do progresso informado. |
| `failed` | Mostrar o impedimento e manter a análise anterior disponível. |

Na mesma sessão, retome com a resposta do criador. Em uma reconstrução, preserve o objeto original `message_to_creator`, inclusive os blocos, e a resposta em `creator_response`. Uma restrição de blocos no novo turno afeta apenas a nova saída. Mantenha a revisão, a seleção e as evidências da pergunta. Uma mudança do recorte exige nova análise.

> [!IMPORTANT]
> O JSON Schema confere a forma da proposta. O consumidor ainda precisa verificar se a revisão coincide, se os IDs de evidência existem e se os alvos e o alcance são permitidos. Uma proposta desatualizada requer nova comparação.
