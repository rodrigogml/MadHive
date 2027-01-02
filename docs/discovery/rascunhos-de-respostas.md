# Arquivos de resposta dos cartões no Discovery

> [!NOTE]
> O [JSON Schema da resposta](../../definitions/schemas/card-response.schema.json) formaliza os sete campos atuais e as [regras de preenchimento por estado](#investigar-e-consolidar). A inclusão dos [metadados de revisão de coerência](registro-de-navegacao.md#revisão-de-coerência) no contrato e a gravação dos arquivos no projeto ainda serão implementadas.

## Diretório das respostas

Os arquivos JSON de preenchimento dos cartões ficam em `mh-docs/cards/`, na raiz de cada projeto. Briefing e Constituição compartilham a mesma pasta. Cada cartão tem uma única resposta no projeto, mesmo que tenha [vínculos com vários grupos](../repertorios/navegador-corporativo.md#identidade-de-grupos-e-vínculos).

As [definições corporativas](../repertorios/cartao-individual.md) permanecem em `definitions/cards/` no MadHive.

## Identificação da resposta

Cada resposta ocupa um arquivo `mh-docs/cards/<id>.json`. O nome usa o ID exato do cartão seguido de `.json`. O campo obrigatório `id` contém esse mesmo identificador para que a resposta continue identificável quando lida separadamente do arquivo.

O campo obrigatório `version` registra a versão da definição corporativa usada no preenchimento. Use um inteiro positivo a partir de `1`. O histórico de edições da resposta é independente dessa versão.

O campo obrigatório `title` preserva o título exato da definição usada no preenchimento. Copie-o do cartão para que o assunto da resposta seja compreensível sem consultar a base corporativa. O objetivo (`intent`), os critérios de suficiência e as instruções de preenchimento permanecem na base corporativa.

Publicar uma nova versão do cartão não invalida a resposta nem altera automaticamente os valores de `version` e `title`. O especialista avalia se mudanças no formato ou nos critérios de suficiência exigem revisão. A fase, a posição na árvore e a versão não alteram o nome do arquivo.

## Conteúdo da resposta

Na definição corporativa, `answer` descreve o formato esperado. No arquivo do projeto, `answer` contém diretamente o valor preenchido, sem copiar o schema. O valor pode ser texto, número, booleano, objeto, lista ou matriz multidimensional, conforme a versão do cartão utilizada.

Uma resposta parcial pode preservar os dados conhecidos mesmo quando ainda faltam elementos exigidos pelo formato. `false` e `0` podem ser respostas válidas. Se ainda não houver resposta, omita `answer` em vez de usar `null` ou texto em branco. Essa regra vale para o campo em si. Uma matriz pode ter células pendentes.

### Validação do arquivo

1. Valide a estrutura comum com `card-response.schema.json`. O schema exige `id`, `version`, `title`, `status` e `origin` mesmo no rascunho que só contém observações.
2. Na leitura do arquivo, confira se o nome corresponde ao ID e se a versão está escrita como inteiro. Confira o título com a definição da versão indicada. Uma versão posterior do catálogo não substitui essa referência.
3. Para concluir, valide também `answer` com o [formato específico do cartão](../repertorios/cartao-individual.md#contrato-de-answer) usando `CardAnswerSchema::forValue`. Cabe ao especialista avaliar se o conteúdo satisfaz os critérios do cartão.

O trecho abaixo mostra a resposta de **Função ou propósito do projeto** em `mh-docs/cards/vision.project-purpose.json`.

```json
{
  "id": "vision.project-purpose",
  "version": 1,
  "title": "Função ou propósito do projeto",
  "status": "complete",
  "origin": "explicit",
  "answer": "Calculadora financeira destinada a profissionais bancários para agilizar as simulações de financiamento e a comparação de propostas."
}
```

Se o cliente disser apenas “Quero uma calculadora financeira”, o texto já cabe em `answer`. Enquanto aguarda avaliação, a resposta é um rascunho (`draft`). Se a avaliação identificar que ainda faltam a necessidade e o público-alvo, a resposta passa a `incomplete`. A origem permanece `explicit` nos dois estados porque o próprio cliente forneceu a informação.

## Observações do especialista

`notes` é um campo de texto livre com suporte ao [Markdown simplificado dos cartões](../repertorios/cartao-individual.md#formatação-na-ficha). É obrigatório apenas quando o rascunho ainda não tem `answer`. Use-o para registrar dúvidas, ressalvas, ambiguidades, fundamentos de inferências ou o alcance e a justificativa de uma decisão delegada pelo cliente.

Por exemplo, se o cliente precisa consultar a equipe de infraestrutura antes de dizer se existem restrições técnicas, há apenas uma observação sobre o andamento do preenchimento. Registre essa pendência em `notes` com o estado `draft` e omita `answer`.

```json
{
  "id": "constraints.technical",
  "version": 1,
  "title": "Restrições técnicas",
  "status": "draft",
  "origin": "explicit",
  "notes": "O cliente precisa consultar a equipe de infraestrutura antes de confirmar se existem restrições técnicas obrigatórias."
}
```

No exemplo da calculadora, a observação indica o que ainda precisa ser esclarecido. A origem `explicit` continua descrevendo o conteúdo de `answer`, mesmo quando o especialista redige a observação.

```json
{
  "id": "vision.project-purpose",
  "version": 1,
  "title": "Função ou propósito do projeto",
  "status": "incomplete",
  "origin": "explicit",
  "answer": "Calculadora financeira.",
  "notes": "O cliente ainda não esclareceu o **público-alvo** nem quais dificuldades pretende resolver."
}
```

Ao revisar a resposta, retire as observações que perderam a pertinência. Uma justificativa ainda relevante pode permanecer mesmo após a conclusão. Omita `notes` quando não houver observações. As versões anteriores ficam a cargo do histórico de revisões.

## Modelo escolhido na criação do projeto

Antes da primeira chamada da Flora, o MadHive oferecerá modelos de aplicação, como ERP, aplicativo móvel e terminal Linux. Ao escolher um modelo, o usuário seleciona um conjunto de respostas iniciais. O MadHive copia os valores para o diretório das respostas do projeto novo. A cópia pertence ao projeto. Uma revisão posterior do modelo não altera as definições do produto.

**O cartão já está preenchido.** A liberação de um caminho na fase correspondente determina quando avaliar a resposta. A simples presença do valor não libera dependências nem torna seu ramo aplicável. A escolha do modelo tampouco substitui a apresentação inicial do cliente sobre a finalidade do produto.

Registre a origem separadamente do conteúdo de `answer` e do estado da resposta. No exemplo abaixo, a Flora já verificou que a resposta do modelo web é suficiente e compatível com o projeto.

```json
{
  "id": "access.default-policy",
  "version": 1,
  "title": "Política padrão de autorização",
  "status": "complete",
  "origin": "template",
  "answer": [
    {
      "scope": "Operações sujeitas a controle de acesso",
      "policy": "deny"
    }
  ]
}
```

| Ao avaliar a resposta | Tratamento previsto |
| --- | --- |
| A Flora apenas conferiu a compatibilidade de uma resposta suficiente. | Manter `template` sem pedir confirmação, inclusive quando a recomendação habitual da Flora seria outra. |
| Uma declaração ou uma inferência fundamentada resolve a definição. | Consolidar a resposta inteira conforme a [precedência de origem](#origem-única-da-resposta). |
| Falta um detalhe ou persiste uma contradição. | Preservar o que continua válido e esclarecer apenas a decisão em aberto. |
| A fase ou uma dependência ainda não foi alcançada. | Conservar o preenchimento e aguardar a liberação. |
| Um ramo foi descartado. | Aplicar o [critério de descarte por caminho](#descartar-com-segurança) à resposta compartilhada. |

Depois da consolidação, todas as definições têm o mesmo peso para a produção. A origem explica como a decisão chegou ao projeto. A documentação do produto deve ser compreensível sem consultar o modelo ou o catálogo corporativo.

Uma coleção [consultada pela Flora durante a entrevista](../repertorios/fatos-e-templates.md) continua servindo para sugerir respostas. Só a escolha do modelo de projeto pelo usuário inicia o preenchimento automático descrito aqui.

## Origem única da resposta

O campo `origin` é obrigatório em todos os estados (`draft`, `incomplete` e `complete`) e admite exatamente um valor por resposta entre `template`, `inferred` e `explicit`. Uma mudança de estado, por si só, preserva a origem.

A precedência é **`explicit` > `inferred` > `template`**. Ela vale para a resposta inteira, inclusive listas, tabelas e matrizes. Consolide os dados aproveitados em um só valor de `answer`. A origem nunca fica em linhas, células ou campos individuais. Eventuais revisões anteriores pertencem ao histórico.

| Situação | Origem da resposta inteira |
| --- | --- |
| O MadHive copiou a resposta do modelo selecionado. | `template`. A escolha do modelo não confirma individualmente cada definição. |
| A Flora deduziu a mesma conclusão a partir das informações do cliente, ou substituiu, acrescentou ou retirou conteúdo do modelo por inferência fundamentada. | `inferred`, mesmo se o valor continuar idêntico. Apenas constatar que o modelo é compatível não constitui uma inferência. |
| O cliente declarou ou confirmou a resposta, ou alterou uma única linha da tabela apresentada. | `explicit`, incluindo tudo o que ele manteve. A alteração de uma linha dispensa confirmar as demais separadamente. |
| Uma inferência posterior sugere alterar uma resposta explícita ou uma nova fala parece contradizê-la. | Preservar integralmente a resposta `explicit` até o cliente decidir. Se autorizar a revisão, substituir o conteúdo consolidado e manter `explicit`. Se rejeitar, preservar o valor anterior. |

Por exemplo, o modelo permite a leitura de artigos pelos membros e nega as demais operações sem regra aplicável. O cliente restringe a primeira linha aos artigos de treinamento. A segunda linha passa a ser explícita junto com a primeira.

```json
{
  "id": "access.default-policy",
  "version": 1,
  "title": "Política padrão de autorização",
  "status": "complete",
  "origin": "explicit",
  "answer": [
    { "scope": "Leitura de artigos de treinamento pelos membros", "policy": "allow" },
    { "scope": "Demais operações sujeitas a controle de acesso", "policy": "deny" }
  ]
}
```

Uma possível mudança fica na conversa de revisão, fora da resposta vigente. Reapresente o cartão, indique o dado novo, explique o impacto e recomende uma solução. Peça ao cliente que decida o que manter, alterar ou descartar. Uma confirmação inequívoca já dada pelo cliente dispensa outra pergunta. A precedência também protege respostas explícitas ainda incompletas.

## Aproveitar o que o cliente já disse

Desde a apresentação inicial, uma fala pode antecipar informações de vários cartões, inclusive em ramos de aplicabilidade incerta ou com pré-requisitos pendentes. Cada projeto mantém **uma única resposta por ID de cartão**, compartilhada por todos os caminhos. A primeira informação pertinente já permite criar o rascunho. Cartões sem informação antecipada podem aguardar o início da investigação.

Por exemplo, na abertura o cliente diz “A segurança vem primeiro. Talvez eu ofereça o sistema a outras empresas no futuro”. A primeira frase antecipa uma definição de [Prioridades em caso de conflito](../../definitions/cards/scope.decision-priorities.json).

```json
{
  "id": "scope.decision-priorities",
  "version": 1,
  "title": "Prioridades em caso de conflito",
  "status": "draft",
  "origin": "explicit",
  "answer": [
    { "priority": "security" }
  ]
}
```

## Investigar e consolidar

Cada ocorrência na [navegação](../repertorios/navegador-corporativo.md) tem sua própria aplicabilidade e seus pré-requisitos. Basta um caminho aplicável com as dependências satisfeitas para iniciar a investigação dirigida. Um rascunho, por si só, não confirma condições nem satisfaz dependências.

O campo obrigatório `status` descreve o estado da resposta compartilhada e admite somente três valores. Todo arquivo deve conter pelo menos um dos campos `answer` ou `notes`.

| Estado | Só `answer` | Só `notes` | Ambos | Nenhum | Regra |
| --- | --- | --- | --- | --- | --- |
| `draft` | Sim | Sim | Sim | Não | Há uma resposta aguardando avaliação ou apenas uma observação sobre o preenchimento. |
| `incomplete` | Sim | Não | Sim | Não | Já existe uma resposta e a avaliação identificou lacunas ou contradições. |
| `complete` | Sim | Não | Sim | Não | A resposta atende ao formato e aos critérios de suficiência do cartão. |

> [!NOTE]
> A [dispensa de investigação](registro-de-navegacao.md#avaliações-e-dispensa-de-investigação) fica em `ignored` no registro de navegação do grupo ou vínculo. Os três estados da resposta compartilhada permanecem independentes dessa decisão.

No exemplo, depois de esclarecer propósito, atores e escopo, a Flora pode aproveitar a prioridade explícita por segurança. A venda futura a outras empresas pode motivar uma sugestão sobre escalabilidade. Só inclua essa nova prioridade se o cliente autorizar. Quando o conteúdo já é suficiente, a resposta pode passar diretamente de `draft` para `complete`, sem repetir perguntas.

Uma delegação e sua justificativa fazem parte do contexto da decisão, conforme o [roteiro de autonomia](roteiro-flora.md#autonomia-de-preenchimento-nas-duas-fases). Não criam uma quarta origem nem autorizam modificar decisões explícitas fora do que o cliente aprovou.

## Descartar com segurança

Ao excluir o terminal do produto, o especialista revê as observações específicas de ASCII. Se a identidade visual também aparecer no ramo gráfico, as informações comuns continuam úteis. A avaliação de inaplicabilidade e sua justificativa pertencem ao caminho descartado.

> [!IMPORTANT]
> Preserve o rascunho enquanto houver ao menos um caminho aplicável ou indeterminado, inclusive quando faltar resolver uma dependência. Só elimine o rascunho inteiro quando todos os caminhos tiverem sido confirmados como inaplicáveis.

Uma falha ao carregar um ramo mantém a situação em aberto. O descarte automático proposto se limita a rascunhos de origem `template` ou `inferred`. Se o fechamento do último caminho exigir descartar uma definição explícita, mesmo em rascunho, apresente a incompatibilidade ao cliente e aguarde sua decisão. Preserve as respostas consolidadas para revisão.
