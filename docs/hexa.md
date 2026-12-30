# Hexa · Curadora de Conhecimento

![Retrato da Hexa](../specialists/knowledge/mh-hexa-knowledge-curator/profile.png)

A Hexa mantém a qualidade dos cartões da empresa e dos repertórios usados em todas as etapas do SDD. É a primeira destinatária do [Chat corporativo](../aplicacao/docs/chat.md). A conversa pode começar com uma dúvida geral, inclusive sem projeto aberto.

> [!NOTE]
> O [Chat](../aplicacao/docs/chat.md#comparar-e-decidir) permite comparar, aprovar e publicar a pergunta de um cartão do modelo anterior. A Hexa continua trabalhando em modo de leitura. Para os cartões individuais, o [desenho previsto](curadoria/validacao-da-base.md#integração-proposta-para-a-hexa) mantém as propostas e decisões no Chat e reserva o MCP à consulta e à validação sem gravação.

## Quem decide o quê

| Participante | Responsabilidade |
| --- | --- |
| Hexa | Curadoria exclusiva de dimensões, grupos, módulos, cartões, condições, fatos, templates, repertórios, extensões e vínculos. Formula as mudanças, avalia dependências e preserva o histórico. |
| Especialistas do SDD | Usam o conhecimento e cuidam dos documentos dos projetos. A proposta é registrar suspeitas de lacuna por uma ferramenta assíncrona do MadHive. |
| Favo | Coordena o encaminhamento quando solicitado. A conversa direta com a Hexa dispensa intermediação. |
| Fundador | Avalia a proposta, pede ajustes, recusa ou aprova a pergunta. Decide separadamente quando publicá-la. |
| MadHive | Controla as permissões, confere a comparação aprovada e registra as revisões de origem e de publicação. |

O [serviço de publicação](../aplicacao/docs/chat.md#publicar-a-pergunta-aprovada) pode substituir exclusivamente a pergunta do cartão corporativo revisado. Mudanças de alternativas, condições, vínculos, instruções ou artefatos exigem tratamento próprio.

O fundador pode conversar diretamente com a Hexa. O Discovery consulta o conhecimento pelo MadHive e conduz a entrevista sem recorrer à Hexa. A [curadoria assíncrona](curadoria/cobertura-da-entrevista.md) prevê agrupar observações de projetos e instâncias para análise posterior e testar propostas em rodadas supervisionadas.

## Como fazer uma consulta

- **Dúvida geral.** Envie apenas `{"request":"Quando vale separar uma pergunta em dois cartões?"}`.
- **Revisão de uma definição.** Informe `request`, `resources` e `revision`. Para apontar uma seleção, use `focus` com o ID de um recurso. Envie apenas os trechos necessários, com os consumidores e vínculos relevantes. Cada recurso tem `id`, `kind` e `content`.
- **Observação de um projeto.** Inclua como evidência somente o trecho autorizado. A conversa continua corporativa. A especialista pode recomendar uma extensão específica, uma alteração geral ou a manutenção do repertório. A autoria de uma decisão do projeto continua com quem a registrou.

A [referência de trabalho](../specialists/knowledge/mh-hexa-knowledge-curator/references/curate-knowledge.md) explica como conferir as perguntas e suas condições, comparar alternativas, avaliar efeitos nas outras etapas e identificar o que ainda precisa de verificação. Templates continuam sendo sugestões de respostas.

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
> O JSON Schema confere a forma da proposta. O consumidor ainda precisa verificar se a revisão coincide, se os IDs de evidência existem e se os alvos e o alcance são permitidos. O aceite deve se referir à alteração concreta exibida. Uma proposta desatualizada precisa voltar à comparação antes da publicação.

## Redação exata de uma pergunta

O resultado `completed / change_proposed` conserva o envelope do BigHeads e a revisão recebida. Cada item de `outputs.changes` usa uma das duas formas de `proposal`.

| Forma | Uso |
| --- | --- |
| String | Recomendação descritiva, inclusive nas respostas anteriores à comparação. Pode ser lida, discutida ou recusada. |
| Objeto fechado com `question` | Redação final da pergunta. Deve ser a única mudança da resposta, para o cartão corporativo em foco. Admite aprovação após comparação. |

Exemplo de um item estruturado para `operation.channels` em uma resposta de teste.

```json
{
  "action": "revise",
  "scope": "corporate",
  "kind": "card",
  "target": "operation.channels",
  "proposal": {
    "question": "Como as pessoas vão usar o produto e onde ele vai funcionar em cada caso?"
  },
  "rationale": "A pergunta separa a forma de uso do local de execução.",
  "impact": "A resposta continua em /topics/channels no Discovery Briefing.",
  "evidence": ["operation.channels", "repertoire:discovery-briefing"]
}
```

O [serviço da Hexa](../aplicacao/app/Knowledge/Service/HexaService.php) recusa um valor vazio, com caractere nulo ou igual à pergunta original após desconsiderar espaços nas extremidades. A redação válida é mantida integralmente. O servidor lê a pergunta original no recorte da consulta e confere cada evidência. A Hexa não precisa reproduzir o texto anterior ou fornecer um caminho de arquivo. A decisão do usuário pertence ao MadHive.

## Primeiro ensaio

O [cenário de teste](../aplicacao/tests/Fixtures/HexaBriefing.php) reúne os três tópicos técnicos do Briefing do MadHive, o contrato de tópicos, o módulo de engenharia, o repertório e a extensão. A revisão do ensaio identifica esse recorte, sem substituir a versão de cada módulo.

> Avalie Tecnologias da aplicação e Banco de dados no Briefing do MadHive. O que pertence ao Briefing, à Constituição ou ao planejamento? Confira os vínculos e recomende como tratar as lacunas, considerando também um produto sem persistência.

O executor PHP preparou a entrada e validou a [resposta estruturada do ensaio](curadoria/ensaio-tecnologias.json). Uma sessão de modelo isolada recebeu as instruções, os dados e o esquema preparados, sem usar o chat da aplicação ou o transporte Codex CLI do servidor.

| Questão | Resultado observado |
| --- | --- |
| Decisões existentes | O fundador confirmou as tecnologias e o banco. O Briefing admite os tópicos adicionais. |
| Lacuna de cobertura | `engineering.context` cobre `/topics/technicalContext`. Os destinos `/topics/applicationStack` e `/topics/database` ainda estão sem vínculo. |
| Etapa do SDD | O Briefing conserva restrições e escolhas já aceitas. Princípios duradouros dependem de adoção na Constituição. Alternativas em aberto ficam para o planejamento. |
| Proposta em avaliação | Um módulo, dois cartões e dois vínculos na extensão do MadHive. Conferir colisões, versões, aplicabilidade e compatibilidade antes de qualquer publicação. |
| Produto sem persistência | Confirmada a dispensa, preservar o motivo e pular o detalhamento do banco. Se a persistência for necessária e a tecnologia estiver em aberto, levar a escolha ao planejamento. |

O ensaio preserva os dois vínculos em aberto. Uma associação adicionada depois não comprovaria qual pergunta originou uma resposta histórica.

Para repetir a verificação em `aplicacao/`, execute `php vendor/bin/phpunit tests/Unit/HexaContractTest.php`. O teste usa o executor PHP instalado, um transporte simulado para a pausa e a proposta registrada para verificar compatibilidade. Ele não inicia outra execução de IA.

## Consulta real sobre tecnologias e banco de dados

O [parecer da etapa 9](curadoria/tecnologias-e-banco.md) separa as decisões confirmadas do MadHive, os possíveis princípios da Constituição e o trabalho de especificação e planejamento. A resposta no Chat propõe uma pergunta para **Contexto técnico**. A extensão com dois novos cartões continua uma hipótese em avaliação.

O [estudo de Tecnologia e arquitetura](curadoria/tecnologia-e-arquitetura.md) registra a consulta seguinte, com casos da calculadora ao treinamento de modelos. A Hexa deve justificar por que conservar, aprofundar ou reorganizar uma decisão, mostrar o que a entrevista pode dispensar e conferir pelo menos um percurso que precisa continuar funcionando. Uma consulta conceitual admite recomendações amplas em `summary`. Para propor uma redação publicável, use **Revisar** na ficha do cartão.

## Revisão real de Canais

O Chat corporativo enviou o cartão [Canais](../definitions/cards/operation.json) à Hexa pela fila, com o executor PHP do BigHeads e o Codex CLI em leitura. O pedido usou a mesma calculadora pela janela do programa e pelo terminal para avaliar se a pergunta distingue o canal de uso do ambiente de execução. A resposta concluiu com `completed / change_proposed` e uma única sugestão para `operation.channels`.

| Texto | Pergunta |
| --- | --- |
| Módulo Operação e limites v0.2 no momento da consulta | Quais canais e ambientes serão usados para operar o produto? |
| Proposta da Hexa | Como as pessoas vão usar o produto (por exemplo, pela janela de um programa ou digitando comandos no terminal) e onde o produto vai funcionar em cada caso (por exemplo, no próprio computador da pessoa ou em um servidor)? |

“Pelo terminal” identifica o canal. “Pela janela e pelo terminal, ambos no meu computador” identifica dois canais no mesmo ambiente. O segundo exemplo permite conferir a suficiência da resposta. A Hexa citou o cartão, o módulo `operation`, a dimensão `human-interaction` e o repertório `discovery-briefing`. A revisão coincidiu com a seleção enviada e o vínculo com `/topics/channels` permaneceu intacto.

![Histórico real da revisão exibido no celular, tablet e desktop em ambiente de teste](../aplicacao/docs/ferramentas/canais-hexa.png)

> [!NOTE]
> A sugestão foi emitida no formato textual original. [Comparar](../aplicacao/docs/ferramentas/comparar-historico.png) conserva seu significado de recomendação. Para obter uma nova resposta estruturada, use **Solicitar ajustes** e envie o pedido após conferir o rascunho.

<details>
<summary>Produção do retrato de perfil</summary>

O gerador de imagens integrado criou a ilustração a partir do pedido abaixo. O pacote inclui o PNG em 300 × 300 pixels.

> Retrato quadrado para o avatar de Hexa, curadora de conhecimento do MadHive. Ilustração original em desenho de mascote editorial vetorial, cores chapadas, contorno preto grosso e arredondado como num adesivo. Fundo sólido amarelo-ouro #ffca00 sem moldura. Em primeiro plano uma simpática personagem de cabeça grande em forma de um hexágono regular cor de mel claro com cantos arredondados, olhos expressivos e grandes óculos redondos pretos sobre fundo branco, uma sobrancelha levantada e sorriso atento. Pequeno coque preto visível no topo, blazer verde-petróleo com gola branca. Ela segura com as duas mãozinhas uma pequena coleção em leque de três cartões de fichário em cores creme, coral e turquesa. No cartão da frente um pequeno hexágono com dois traços ao lado. Composição central, rosto e cartões grandes, legíveis em miniatura, corte na altura do busto, margens livres para recorte circular. Sem letras nem palavras, sem outras figuras, sem degradê nem textura.

</details>
