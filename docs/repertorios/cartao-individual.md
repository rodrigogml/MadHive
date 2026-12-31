# Cartão individual e formato da resposta

Cada cartão descreve um conhecimento que o projeto deve registrar. O especialista formula as perguntas necessárias. Uma resposta pode reunir vários dados. A referência do cartão em várias posições da navegação continua identificando **uma resposta por projeto e ID** no novo modelo.

## Arquivo e identidade

O [contrato do cartão](../../definitions/schemas/card.schema.json) exige um objeto em `definitions/cards/<id>.json`. Veja [Função ou propósito do projeto](../../definitions/cards/vision.project-purpose.json). O nome do arquivo e o identificador devem coincidir exatamente.

O ID começa com uma letra minúscula de a a z. Aceita letras minúsculas e dígitos separados em segmentos por ponto ou hífen. O primeiro segmento antes de um ponto não pode ser um nome de dispositivo reservado no Windows (`con`, `prn`, `aux`, `nul`, `com1` a `com9`, `lpt1` a `lpt9`). O limite de 250 caracteres deixa cinco para `.json` em um componente de caminho de 255 caracteres.

Os seis campos são obrigatórios. `id` identifica o conhecimento, `title` dá seu nome, `version` identifica a versão do cartão e `intent` descreve o que se busca conhecer. `sufficiency.sufficient` e `sufficiency.insufficient` delimitam o conteúdo aceitável. `answer` descreve o formato do valor. O contrato rejeita campos extras, inclusive `question`, `probes`, `choices` e `recommendation`.

O cartão e a [dimensão de navegação](navegador-corporativo.md#navegação-atual) têm versões independentes. Em ambos os arquivos, grave `version` como inteiro positivo a partir de `1`, sem aspas nem ponto decimal. A interface acrescenta o prefixo `v` ao exibir o número. O ID permanece estável entre versões.

> [!IMPORTANT]
> Até nova orientação, mantenha todos os cartões individuais, dimensões de navegação e enumerações compartilhadas em **v1**, inclusive nas revisões. A base está em elaboração e ainda não houve publicação.

## Redação dos critérios

Expresse a exigência em termos do conteúdo da resposta. Prefira “A resposta deve identificar…” ou “A resposta deve esclarecer…”. Em caso de insuficiência, indique qual ausência ou ambiguidade impede a compreensão. Preserve o objetivo no infinitivo e deixe a condução da entrevista a cargo do especialista.

Em [Atores principais](../../definitions/cards/users.primary-actors.json), cada papel deve ter atividades concretas. “Operador” e “Realizar operações” preenchem os campos exigidos pelo formato, mas deixam a atividade indefinida. Esse caso ilustra a diferença entre validade estrutural e suficiência.

## Formatação na ficha

O leitor interpreta um subconjunto de Markdown no momento de exibir a ficha. A aba **Origem** preserva a escrita do arquivo. Pesquisas pelo objetivo e resumos na árvore usam o texto visível.

| Onde escrever | Formatação disponível |
| --- | --- |
| `intent`, `description` do formato da resposta e seus campos | Em linha |
| `sufficiency.sufficient` e `sufficiency.insufficient` | Em linha, parágrafos e listas simples, numeradas ou com marcadores |
| `sufficiency.examples[].reason` | Em linha e parágrafos |
| Texto livre de um exemplo de resposta, sem formato técnico, expressão regular ou enumeração | Em linha |
| Cada alternativa de condição da navegação | Em linha e [referências internas](navegador-corporativo.md#instruções-de-preenchimento) |
| Cada instrução da navegação | Em linha, referências internas e tabelas Markdown |
| Títulos, identificadores, enumerações, valores técnicos e JSON de origem | Texto literal |

Use `**negrito**`, `*itálico*`, `***ambos***` e `` `código` ``. Uma barra invertida escapa pontuação. No JSON, escreva `\\*` para exibir um asterisco literal. Use `\n` como quebra de linha e `\n\n` para separar parágrafos. Uma lista simples tem um item por linha e um único nível.

```json
{
  "sufficient": "A resposta deve identificar cada **interface**.\n\n- Canal de interação\n- Nome da interface\n- Descrição funcional",
  "insufficient": "A resposta é insuficiente quando faltar uma das informações seguintes.\n\n1. Finalidade da interface\n2. Abrangência funcional"
}
```

Para uma referência externa, use `[Portal do SPED](https://sped.rfb.gov.br/)`. Só links explícitos com rótulo e endereço absoluto HTTP ou HTTPS sem credenciais ficam clicáveis. Para exibir literalmente uma referência como `{{card:interaction.channels}}`, coloque-a entre crases. Mantenha as referências navegáveis fora dos rótulos de links.

> [!NOTE]
> A ficha aceita tabelas Markdown somente em `instructions`. Escreva a tabela dentro da própria instrução, separando-a do texto por `\n\n`. Use uma linha de cabeçalho, uma de separadores e uma por exemplo, como em [Contexto Técnico](../../definitions/navigation/technical-context.json). As tabelas de respostas vêm da estrutura de `answer`.
>
> A ficha não interpreta títulos Markdown, citações, tachado, imagens ou HTML. Blocos de código e diagramas Mermaid ficam para avaliação quando surgir um caso de uso.

## Exemplos de avaliação

O cartão pode incluir `sufficiency.examples`, uma lista de exemplos em ordem de leitura. Cada exemplo exige três campos.

| Campo | Conteúdo |
| --- | --- |
| `answer` | Resposta ilustrativa em qualquer valor JSON, inclusive uma resposta parcial. |
| `evaluation` | `sufficient` ou `insufficient`, conforme os critérios do cartão. |
| `reason` | Justificativa que explica o que a resposta esclarece ou deixa em aberto. |

Os exemplos orientam a interpretação dos critérios. Uma resposta pode usar outras palavras ou descrever outra situação. O campo `evaluation` classifica apenas o exemplo. O formato esperado para a resposta do projeto continua definido pelo `answer` da raiz.

## Contrato de answer

`answer` aceita um subconjunto de JSON Schema 2020-12 com suporte a [enumerações fechadas com títulos](#enumeração-fechada), [enumerações extensíveis](#enumeração-extensível) e [matrizes multidimensionais](#matriz-multidimensional). Após a leitura do cartão, `CardAnswerSchema::forValue` devolve um JSON Schema aplicável ao valor da resposta. Em seguida o especialista verifica a suficiência. Por exemplo, “Um aplicativo” pode passar na validação de texto e continuar insuficiente para explicar a função do produto.

| Valor | Exemplo de `answer` |
| --- | --- |
| Texto livre preenchido | `{"type":"string","pattern":"\\S"}` |
| Booleano | `{"type":"boolean"}` |
| Inteiro | `{"type":"integer","minimum":1}` |
| Decimal | `{"type":"number","minimum":0,"maximum":100}` |
| Data | `{"type":"string","format":"date"}` |
| Enumeração fechada simples | `{"type":"string","enum":["cli","tui","both"]}` |
| Enumeração fechada local com títulos | `{"type":"string","enum":{"cli":"Linha de comando","tui":"Interface textual interativa"}}` |
| Enumeração fechada compartilhada | `{"type":"string","enum":"delivery.coverage"}` |
| Enumeração extensível local | `{"type":"string","openEnum":{"cli":"Linha de comando","tui":"Interface textual interativa"}}` |
| Enumeração extensível compartilhada | `{"type":"string","openEnum":"interaction.channels"}` |
| Lista sem repetições | `{"type":"array","items":{"type":"string"},"minItems":1,"uniqueItems":true}` |
| Matriz multidimensional | [Canais × dispositivos × plataformas](exemplos/calculadora.matriz.json) |

Cada definição aceita `title` e `description` opcionais com texto não vazio. O título serve de rótulo visual. Por exemplo, [Atores principais](../../definitions/cards/users.primary-actors.json) exibe **Papel** para a chave `role`. A resposta continua gravando `role` e mantém as mesmas regras de validação. Sem título, o leitor usa a chave do campo. Eixos de matrizes continuam exigindo seus próprios títulos.

Os textos aceitam limites de comprimento, expressão regular e formatos de data, hora e data com hora. Para várias informações no mesmo cartão use `type: object`, `properties`, `additionalProperties: false` e a lista `required` dos campos indispensáveis. Objetos e listas podem conter outras definições de resposta.

### Enumeração fechada

Use `enum` em uma definição de texto quando somente os códigos previstos forem válidos. Para exibir títulos legíveis, informe um mapa local ou o ID de um arquivo em `definitions/enumerations/<id>.json`. A lista simples de códigos continua disponível quando o próprio código serve como título.

Em [Cobertura das interfaces](../../definitions/cards/interaction.channel-coverage.json), o leitor resolve a referência a [delivery.coverage](../../definitions/enumerations/delivery.coverage.json) e o gerador de schema converte o mapa em uma lista fechada de códigos. A resposta registra `"next"` e a ficha exibe “Próxima entrega”. O título e um objeto `other` são inválidos como resposta. A célula de uma matriz também admite `null` para uma pendência.

### Enumeração extensível

Use `openEnum` em textos, inclusive dentro de objetos, listas, alternativas, eixos e células. Para opções específicas do cartão, declare o mapa de códigos e títulos diretamente no campo. Para reutilizar o vocabulário, informe o ID de um arquivo em `definitions/enumerations/<id>.json`. O [schema de enumeração](../../definitions/schemas/enumeration.schema.json) exige identidade, título, versão inteira positiva e um mapa de valores. Exemplo de arquivo compartilhado para dois modos de terminal.

```json
{
  "id": "terminal.modes",
  "title": "Modos de terminal",
  "version": 1,
  "values": { "cli": "Linha de comando", "tui": "Interface textual interativa" }
}
```

O valor da resposta pode ser um código conhecido, como `"tui"`, ou um objeto com o único campo `other` preenchido, como `{"other":"Terminal braille"}`. Uma string desconhecida é inválida. Restrições de texto como `minLength` incidem sobre a alternativa livre. Use `enum` para uma lista fechada. Os dois campos são mutuamente exclusivos.

O leitor resolve os IDs antes de gerar o schema da resposta. O mapa compartilhado segue as mesmas regras do mapa local. Cada código começa com letra minúscula e aceita segmentos de letras minúsculas e dígitos separados por hífen. Os títulos devem conter texto. Ao editar um arquivo compartilhado, confira os cartões que o usam.

### Títulos dos eixos

Em cada eixo com enumeração fechada com títulos ou extensível, registre em `labels` os títulos exatos dos códigos presentes em `values`. Preserve `{}` quando todos os valores forem livres. Eixos com listas simples dispensam `labels`. O exemplo abaixo é um eixo da resposta, já independente do catálogo.

```json
{
  "id": "platform",
  "title": "Plataforma",
  "values": ["linux", { "other": "Termux no Android" }],
  "labels": { "linux": "Linux" }
}
```

### Matriz multidimensional

Use `type: "matrix"` na raiz de `answer` para cruzar dois ou mais eixos. O cartão declara os eixos na ordem de indexação e o formato de uma célula. Cada eixo exige `id` único, `title` e um tipo escalar (`string`, `integer`, `number` ou `boolean`). O campo `cell` aceita os formatos nativos de resposta, inclusive objetos, listas e alternativas.

```json
{
  "type": "matrix",
  "dimensions": [
    { "id": "channel", "title": "Canal", "type": "string" },
    { "id": "device", "title": "Dispositivo", "type": "string" },
    { "id": "platform", "title": "Plataforma", "type": "string" }
  ],
  "cell": { "type": "boolean" }
}
```

A resposta leva consigo os identificadores e títulos dos eixos na mesma ordem, os valores distintos de cada eixo e todas as células. Assim o leitor consegue exibir o documento sem consultar o catálogo corporativo.

```json
{
  "type": "matrix",
  "dimensions": [
    { "id": "channel", "title": "Canal", "values": ["Desktop", "TUI"] },
    { "id": "device", "title": "Dispositivo", "values": ["Computador"] },
    { "id": "platform", "title": "Plataforma", "values": ["Windows", "Linux", "macOS"] }
  ],
  "cells": [
    [[true, true, null]],
    [[false, true, null]]
  ]
}
```

Cada eixo tem pelo menos um valor. Em `cells[canal][dispositivo][plataforma]`, os índices começam em zero. No exemplo, `cells[1][0][0]` descarta a TUI no Windows, enquanto `cells[1][0][2]` mantém o suporte a macOS indefinido.

> [!IMPORTANT]
> A matriz é densa. Cada nível deve ter exatamente o tamanho do eixo correspondente. Uma célula pendente ocupa sua posição com `null`. Omissões, valores padrão e coordenadas esparsas não fazem parte do formato. Alterar a ordem dos valores de um eixo exige reordenar as células correspondentes.

O [gerador de schema](../../aplicacao/app/Knowledge/Service/CardAnswerSchema.php) recebe a definição já resolvida e o valor JSON decodificado com objetos preservados. Ele calcula os tamanhos e os títulos exigidos a partir de `dimensions[].values`. Gere novamente o schema ao alterar os valores dos eixos ou a definição e valide a resposta inteira. Uma resposta com pendências pode ser estruturalmente válida e ainda insuficiente.

## Transição

O primeiro cartão individual mantém o ID `vision.project-purpose`. Para os leitores existentes, o MadHive monta em memória um módulo com esse mesmo ID. A versão textual `"0.1"` pertence somente a esse módulo de compatibilidade e continua vinculada ao índice antigo. A entrada legada da Flora recebe o objetivo no campo obrigatório `question`. Cartões individuais aceitam recomendações textuais da Hexa e ficam fora da publicação de perguntas fixas.

A [navegação atual](navegador-corporativo.md#navegação-atual) resolve os cartões individuais por ID e mostra a obrigatoriedade de cada caminho. A entrevista da Flora e a persistência das respostas continuam usando os vínculos anteriores até a migração dessas camadas.
