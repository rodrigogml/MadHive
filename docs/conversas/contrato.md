# Contrato de mensagens da entrevista · proposta 0.1

A mensagem organiza o que aparece na conversa. **O grupo define o que se responde de uma vez.** Um bloco pode participar de uma resposta, explicar a pergunta ou servir apenas para experimentar uma ideia.

> [!NOTE]
> O contrato a seguir pertence à interface e ao serviço do MadHive. O [contrato de execução do BigHeads](bigheads.md) é obrigatório. Os exemplos são dados fictícios. O [protótipo](../../prototipos/docs/index.md#anatomia-das-mensagens) continua simulando as conversas.

## Uma pergunta do Discovery

No [rascunho da calculadora](../repertorios/exemplos/calculadora.entrevista.json), a janela segue o tamanho de texto do sistema e oferece dois espaçamentos. Falta escolher o modo inicial. A [pergunta 10 da entrevista](../repertorios/exemplos/calculadora.simulacao.md#10-retomada-da-lacuna) resolve esse ponto.

> **Discovery** · Na primeira abertura da janela, qual espaçamento deve vir selecionado?
>
> **Responsável pela loja** · Compacto. Os monitores do balcão são pequenos. Quem preferir pode mudar para confortável.

O [exemplo de aparência](calculadora.aparencia.json) apresenta os três registros em ordem. Cada item é validado separadamente pelo [JSON Schema experimental](../../definitions/schemas/chat.schema.json). A lista que os reúne é apenas o roteiro do exemplo.

| Registro | Quem produz | Responsabilidade |
| --- | --- | --- |
| `message` | MadHive, a partir da solicitação validada | Preservar o conteúdo publicado, a autoria, a origem e as possibilidades de resposta. |
| `reply` | Interface, após um envio explícito | Informar a pergunta de origem, os valores escolhidos e o texto do usuário. |
| `delivery` | Serviço do MadHive | Reunir internamente a origem, a pergunta e a resposta para preparar a retomada. |

A entrega é a preparação de uma chamada. O histórico mostra duas falas, a pergunta e a resposta do usuário. O adaptador usa `delivery` para reconstruir a resposta textual do criador e localizar a execução em espera. Os campos internos do chat ficam fora das entradas do trabalho.

## Saída do trabalho e apresentação

O executor usa o `output-schema.json` do especialista BigHeads. A [evolução proposta](bigheads.md) define no próprio schema do trabalho a mensagem por blocos em `result.message_to_creator`. O MadHive valida o resultado pelo contrato da versão do pacote e adapta os blocos para seus componentes. A definição `#/$defs/creatorPresentation` do [schema de conversa](../../definitions/schemas/chat.schema.json) valida a representação interna após essa adaptação.

Uma pergunta livre em um bloco `text` ou uma solicitação textual de pacote antigo podem gerar a mesma representação no chat. A ação **Responder** fica ligada à solicitação original.

```json
{
  "contractVersion": "0.1",
  "blocks": [
    { "id": "pergunta", "type": "text", "version": 1, "text": "A janela deve abrir no modo compacto ou confortável?" }
  ]
}
```

Compare a [saída proposta do Discovery](discovery.needs-creator.json) com o [ensaio de aparência no chat](calculadora.aparencia.json). O bloco comum `question` fornece a pergunta e as opções. O componente interno `choice` usa os identificadores das opções como valores e associa a escolha ao grupo de resposta. A referência ao cartão e a prévia dinâmica ilustram recursos adicionais do MadHive.

No `html-form`, o campo `html` permite compor o fragmento como texto. A [anotação `description`](https://json-schema.org/understanding-json-schema/reference/annotations) orienta o especialista. Regras como `required`, `maxLength` e `additionalProperties` permitem verificar a estrutura. O teto experimental de 12.288 caracteres é uma primeira barreira. O serviço ainda mede os 12 KiB em UTF-8 e [confere o conteúdo do bloco](../blocos-de-conversa.md#até-onde-vai-o-html), os nomes exportados e as expressões antes da exibição.

## Anatomia da publicação

O MadHive identifica o projeto pela conversa, atribui a identidade do autor pela execução e registra `conversationId`, `messageId` e `revision`. Confere as referências e a disponibilidade das versões dos componentes. Uma fala simples pode usar um único bloco de texto.

Cada bloco tem um `id` estável dentro da mensagem, um `type` e uma `version` do componente. A ordem da lista define a leitura. Rótulos podem ser traduzidos. Valores e identificadores preservam o sentido da resposta.

| Bloco do exemplo | O que o usuário vê | O que participa do envio |
| --- | --- | --- |
| `reference` · `origem` | Atalho para Desktop → Aparência → Espaçamento | O serviço recupera a referência publicada, inclusive a revisão do Briefing. |
| `text` · `intro` | Contexto do teste e decisões já tomadas | Permanece no histórico. |
| `html-form` · `amostra` | Cálculo de desconto e dois controles deslizantes | Apenas experimentação local. |
| `choice` · `inicio` | Compacto ou confortável | O campo `espacamentoInicial` no grupo `aparencia`. |

Quatro números têm funções distintas. `contractVersion` descreve o formato do registro. `block.version` identifica a implementação publicada. `revision` identifica a versão da pergunta. `artifactRevision` aponta para o documento que originou a conversa. Uma resposta pode chegar à pergunta certa quando o Briefing já mudou. Nesse caso o curador recebe o contexto de origem e precisa conferir a versão atual antes de propor uma revisão.

## Comportamento e rascunho

A [lógica local](../blocos-de-conversa.md#lógica-local-do-bloco) lê somente campos do bloco e produz saídas conhecidas. O MadHive atualiza a prévia quando as entradas mudam. O trecho abaixo é o comportamento da amostra.

```json
{
  "script": {
    "originalCentavos": "precoCentavos",
    "totalCentavos": "precoCentavos - round(precoCentavos * descontoPct / 100)",
    "preview.fontSizePx": "fontePx",
    "preview.rowGapPx": "espacamentoPx"
  },
  "answerFields": []
}
```

Com R$ 200,00 e 15%, o total exibido é R$ 170,00. Os controles ajustam o texto e a distância entre as linhas desse exemplo. `answerFields: []` mantém todos esses valores fora da resposta. Testar 22 px ajuda a comparar as opções e preserva a decisão anterior de acompanhar a fonte do sistema.

Se Design perguntar quais medidas experimentar em um protótipo, pode usar o mesmo bloco com `groupId`, `prompt` e `answerFields` contendo `fontePx` e `espacamentoPx`. A interface mostra os dois campos no resumo antes do envio. O preço, o percentual, a expressão e o resultado continuam locais. Um componente `choice` já declara o único campo de retorno em `name` e suas opções em `options`.

A publicação é imutável. A interface conserva um rascunho por conversa, mensagem e revisão, com os controles por `blockId` e os comentários por `groupId`. O rascunho de mensagem livre é independente. Pausar, redimensionar e retomar restauram os valores sem criar um turno. A resposta registrada é uma cópia dos valores enviados. O histórico pode mostrá-la mesmo se o componente mudar ou deixar de existir.

## Um envio e várias perguntas

> [!IMPORTANT]
> Este é um ensaio da capacidade geral do chat. O Discovery TLF vigente faz uma pergunta por vez. Com ele, cada solicitação admite um único envio para a retomada. Os tópicos de idiomas, números e RTL seriam tratados em pausas sucessivas, conforme as lacunas que restassem.

O [exemplo de idiomas](calculadora.idiomas.json) adapta uma [cena do protótipo](../../prototipos/index.html#mensagem-entrevista). Usa um formulário HTML para ilustrar a convivência das duas origens. No produto, uma escolha do catálogo já atenderia à pergunta sobre formato numérico.

| Grupo | Blocos | Resultado |
| --- | --- | --- |
| `estreia` | `idiomas` e `numeros` | Uma resposta com `["pt-BR"]`, `"brasileiro"` e um comentário sobre traduções. |
| `escrita` | `direcao` | Fica aberto até o usuário enviar por texto uma dúvida sobre RTL. |

O grupo é definido pelos blocos com o mesmo `groupId`. Cada bloco de resposta tem um `prompt` compreensível mesmo quando a interface visual falha. Um envio aceita escolhas, comentário ou ambos. No formulário agrupado, o MadHive controla a ação de envio e reúne os campos autorizados. Um componente ausente oferece o texto da pergunta e, quando disponível, o `fallback`.

- **Campo omitido** indica que o usuário não declarou uma escolha. Uma sugestão inicial ou um controle que ficou oculto não deve responder sozinho.
- **Lista vazia** expressa uma seleção explicitamente limpa, se a pergunta aceitar essa escolha. `false` e `0` também podem ser respostas válidas.
- **Apenas texto** usa `answers: []` e comentário preenchido. O serviço entrega as perguntas do grupo sem inventar valores.
- **Respostas divergentes** preservam tanto o comentário quanto a seleção. Se o usuário escolhe compacto e escreve “começar no confortável”, o Discovery esclarece a divergência.

> [!IMPORTANT]
> Receber uma resposta encerra aquele envio do grupo. A cobertura do cartão permanece sob responsabilidade do especialista. Uma pergunta sobre o impacto do RTL pode gerar uma explicação e outra pergunta, mantendo a decisão em aberto. Aceitar uma proposta de revisão exige a ação própria da proposta, com conferência da revisão do artefato.

## Retorno ao especialista

```mermaid
sequenceDiagram
    participant D as Discovery
    participant M as MadHive
    participant U as Usuário
    D->>M: needs_creator com a mensagem por blocos
    M->>U: Publica a pergunta e identifica o autor
    U->>U: Testa valores e prepara o comentário
    U->>M: Envia a resposta ao grupo aparencia
    M->>M: Confere versão, campos e duplicidade
    M->>D: Retoma a execução conforme o contrato do trabalho
    D->>M: Interpreta o alcance da decisão e continua a entrevista
```

O serviço confere a participação na conversa e recupera a publicação indicada por `replyTo`. Usa a versão publicada das opções para validar os valores, ainda que outro bloco com o mesmo nome apareça depois. `specialistId` vem da autoria registrada. O registro interno `delivery.input` contém as referências, perguntas, valores informados e comentário. Na mesma sessão, o especialista recebe somente a resposta do criador. Ao reconstruir a sessão, a solicitação volta integralmente no formato original da versão do pacote.

O Discovery pode então responder “A janela começa no modo compacto por causa dos monitores pequenos. A opção confortável continua disponível. O texto acompanha o sistema.” O alcance é o desktop. O terminal permanece como estava. A [revisão de um documento](../piloto-briefing.md) segue seu próprio fluxo.

## Situações a conferir no serviço

| Situação | Comportamento proposto |
| --- | --- |
| Responder ao Discovery com um rascunho aberto para Design | Exibir o destinatário vinculado, devolver a resposta ao Discovery e restaurar o rascunho para Design. Favo só participa se houver coordenação a fazer. |
| Citar, encaminhar ou ramificar | A citação conserva a origem como referência. Uma cópia em outra conversa exige uma nova publicação para aceitar respostas. |
| Várias perguntas abertas | Identificar visualmente o grupo ativo. Uma mensagem livre não fecha a última pergunta por proximidade. |
| Clique duplicado ou falha de rede | Usar o mesmo `clientMessageId` para repetir o mesmo envio. Recuperar o recibo sem criar outra mensagem nem enfileirar outra entrega. Reutilizar a chave com conteúdo diferente gera conflito. |
| Duas abas respondem ao mesmo grupo | Registrar a resposta, o fechamento do grupo e a entrega pendente numa única operação. Exibir o resultado já recebido à segunda aba e preservar seu texto. |
| Pergunta substituída | Mostrar a revisão atual e conservar o rascunho para comparação. A aplicação não reaplica escolhas antigas automaticamente. |
| Campo de teste forjado, grupo incorreto ou valor fora das opções | Recusar o envio e manter o rascunho. Um bloco com problema de apresentação ainda permite responder por texto. |
| Serviço aceita o envio e o especialista fica indisponível | Distinguir o recibo da entrega ao especialista. Retomar a entrega registrada sem pedir que o usuário responda outra vez. |

## Limites da versão experimental

O schema cobre `text`, `reference`, `choice` e `html-form`, a resposta vinculada e a preparação interna da entrega. Ações de propostas, consultas, transferências, mensagens livres do usuário e o protocolo do executor ficam fora deste recorte. As referências dos exemplos dizem respeito a toda a mensagem. Uma pergunta sobre outro assunto pode ser publicada separadamente.

O schema verifica a forma de **um registro**. O serviço ainda precisa conferir a unicidade de identificadores e opções, os vínculos entre registros, os campos autorizados e as regras de execução e apresentação dos [blocos](../blocos-de-conversa.md#até-onde-vai-o-html). A validade estrutural de um bloco HTML não autoriza sua execução.

Para conferir os exemplos na raiz do MadHive com Python e `jsonschema` em PowerShell, use o trecho abaixo.

```powershell
@'
import json
from pathlib import Path
from jsonschema import Draft202012Validator

schema = json.loads(Path("definitions/schemas/chat.schema.json").read_text(encoding="utf-8"))
Draft202012Validator.check_schema(schema)
validator = Draft202012Validator(schema)
presentation = validator.evolve(schema={"$ref": "#/$defs/creatorPresentation"})
for path in Path("docs/conversas").glob("calculadora.*.json"):
    for record in json.loads(path.read_text(encoding="utf-8")):
        validator.validate(record)
        if record["kind"] == "message":
            presentation.validate({key: record[key] for key in ("contractVersion", "blocks")})
    print(path.name, "OK")
'@ | python -B -
```
