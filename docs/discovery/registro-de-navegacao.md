# Registro de navegação do projeto

O registro preserva as avaliações e decisões que o MadHive não consegue reconstruir a partir da árvore corporativa e das respostas do projeto. Ele cresce à medida que a investigação exige essas decisões. Visitar um elemento, por si só, não gera registro.

> [!NOTE]
> A estrutura dos arquivos de navegação e a composição de `basisRevision` estão definidas. A implementação futura incluirá o cálculo das revisões, a gravação e a exclusão dos arquivos, além da ferramenta de avaliação de preenchimento.

## Arquivo por grupo

O projeto guarda as decisões em `mh-docs/navigation/<id-do-grupo>.json`. A mesma regra vale para dimensões (grupos na raiz) e subgrupos, em qualquer profundidade. Todos os arquivos ficam na mesma pasta. O ID único do grupo permite mover o ramo na árvore sem renomear o arquivo.

Cada arquivo reúne somente a avaliação do próprio grupo e as avaliações dos vínculos dos cartões diretamente associados a ele. Cada subgrupo guarda suas próprias decisões. O MadHive cria o arquivo ao precisar registrar a primeira decisão, mesmo que ela pertença apenas a um vínculo. Grupos resolvidos inteiramente pelas regras da árvore dispensam arquivo.

Por exemplo, a avaliação do vínculo `users/users.primary-actors` fica em `mh-docs/navigation/users.json`. A resposta de **Atores principais** fica em `mh-docs/cards/users.primary-actors.json`. Uma alteração na avaliação desse vínculo pode ser gravada sem reescrever a resposta nem os arquivos dos demais grupos. Essa divisão reduz a concorrência entre edições de grupos distintos.

### Estrutura do arquivo

A raiz admite somente os três campos abaixo. É obrigatório preencher `id` e pelo menos um entre `group` e `cards`.

| Campo | Conteúdo |
| --- | --- |
| `id` | ID do grupo, idêntico ao nome do arquivo sem a extensão `.json`. |
| `group` | Avaliação do próprio grupo. Omita o campo quando só houver avaliações de vínculos. |
| `cards` | Objeto indexado pelo ID de cada cartão diretamente vinculado ao grupo. Cada valor contém a avaliação daquele vínculo. Omita o campo quando não houver vínculos avaliados. |

`group` e cada valor de `cards` seguem o mesmo contrato de avaliação. Cada um tem sua própria justificativa, suas fontes quando houver e seus próprios `changedAt`, `reviewedAt` e `basisRevision`. Títulos, hierarquia, fases e condições são consultados na árvore corporativa.

### Remoção de avaliações

Ao remover a última avaliação de vínculo, o MadHive omite `cards` e conserva `group` se houver uma avaliação do grupo. Ao remover a avaliação do grupo, conserva os vínculos ainda registrados. **Quando a última avaliação do arquivo for removida, o MadHive exclui automaticamente o arquivo.** A operação preserva as respostas dos cartões e os arquivos dos outros grupos, inclusive os dos subgrupos.

Uma avaliação com resultado `false` ou `null` continua registrada. Por exemplo, `applicable: false` documenta por que o ramo ficou fora do escopo e pode exigir reavaliação se uma fonte mudar.

## Onde registrar uma decisão

Uma avaliação pertence ao grupo ou ao [vínculo entre o grupo imediato e o cartão](../repertorios/navegador-corporativo.md#identidade-de-grupos-e-vínculos) em que a condição foi interpretada. A [resposta do cartão](rascunhos-de-respostas.md) permanece única no projeto.

Se a Flora concluir que o grupo Web está fora do escopo, basta registrar a decisão nesse grupo. O MadHive pode deduzir o efeito sobre seus descendentes. Um vínculo do mesmo cartão em Desktop continua sujeito às condições daquele caminho.

## O que preservar

- O resultado de cada [condição textual](../repertorios/navegador-corporativo.md#condições-de-navegação) avaliada pelo especialista, com a justificativa e as informações que fundamentaram a avaliação.
- Decisões do especialista ou do usuário que afetem a investigação e não possam ser deduzidas dos dados disponíveis, como dispensar um aprofundamento opcional.

Em [Atores principais](../../definitions/navigation/users.json), a aplicabilidade depende de interpretar se há interação com pessoas ou sistemas externos. Registre essa avaliação. A obrigatoriedade já está definida por `requiredWhen: true` e pode ser lida diretamente da árvore.

## Avaliações e dispensa de investigação

Cada registro de grupo ou vínculo deve conter pelo menos uma avaliação ou decisão. Os quatro atributos são individualmente opcionais.

| Atributo | O que registra | Valores |
| --- | --- | --- |
| `applicable` | Resultado de `applicableWhen` para o escopo do projeto. | `true`, `false` ou `null` |
| `required` | Resultado de `requiredWhen` sobre a obrigação de preencher. | `true`, `false` ou `null` |
| `preferred` | Resultado de `preferredWhen` sobre a conveniência de aprofundar. | `true`, `false` ou `null` |
| `ignored` | Decisão deliberada sobre dispensar a investigação de um assunto aplicável. | `true` ou `false` |

Para cada condição textual, `true` indica que a condição foi satisfeita e `false` indica que foi descartada. Use `null` quando o especialista avaliou a condição e ainda faltam informações para concluir. A ausência do atributo indica que nenhuma avaliação foi registrada para aquela condição.

Quando `applicable` é `false`, o assunto está fora do escopo daquele caminho. Quando `ignored` é `true`, o assunto continua aplicável e houve uma decisão de dispensar seu aprofundamento. Por exemplo, o cliente pode dispensar a definição de um logotipo ASCII opcional para uma interface de terminal confirmada.

> [!IMPORTANT]
> Uma dispensa só é válida quando a investigação é facultativa. Uma obrigação aplicável continua exigindo resolução, inclusive se for herdada de um grupo. A decisão em um caminho preserva os demais vínculos e a resposta compartilhada.

## Fundamentação do registro

Uma única justificativa explica todas as decisões do registro de um grupo ou vínculo. Quando houver respostas que fundamentem essas decisões, reúna seus IDs em uma única lista.

| Atributo | Tipo | Preenchimento |
| --- | --- | --- |
| `reason` | Texto com [Markdown simplificado](../repertorios/cartao-individual.md#formatação-na-ficha) | Obrigatório. Explique o motivo das decisões registradas. Para uma avaliação inconclusiva, indique o que falta esclarecer. |
| `basedOn` | Lista de IDs de cartões | Opcional. Indique as respostas que de fato fundamentaram as decisões. Omita o campo quando a justificativa se apoiar apenas em uma manifestação direta do usuário. |

No exemplo de `mh-docs/navigation/users.json`, a Flora avaliou apenas o vínculo `users/users.primary-actors` com base na resposta sobre os canais do produto. O grupo dispensa avaliação própria. As datas e o hash são ilustrativos.

```json
{
  "id": "users",
  "cards": {
    "users.primary-actors": {
      "applicable": true,
      "reason": "A API é o único canal confirmado. Os sistemas externos que a utilizam são atores do produto.",
      "basedOn": ["interaction.channels"],
      "changedAt": "2027-01-02T15:30:00.000Z",
      "reviewedAt": "2027-01-02T15:30:00.000Z",
      "basisRevision": "a85c7fa612407eb33508ec95de44285f5a749aa1b08b104130245b223cd657aa"
    }
  }
}
```

Uma [dependência](../repertorios/navegador-corporativo.md#dependências-diretas) define o conhecimento necessário para iniciar a investigação. Uma referência no texto permite consultar outro cartão. Em `basedOn`, inclua as respostas utilizadas, mesmo que o vínculo não as mencione. Evite copiar automaticamente as dependências e referências. Se uma fonte mudar de conteúdo, reavalie o conjunto das decisões do registro.

## Preenchimento, coerência e cobertura

Cada cartão tem uma única resposta no projeto. O MadHive deverá avaliar separadamente três questões.

| Aspecto | O que verificar | Onde acompanhar |
| --- | --- | --- |
| Preenchimento | A resposta atende ao formato e aos critérios de suficiência no escopo avaliado? | Campo `status` da [resposta](rascunhos-de-respostas.md#investigar-e-consolidar). |
| Coerência | As fontes consideradas na última avaliação continuam válidas? | Comparação com o `basisRevision` da resposta e cálculo de `outdated`. |
| Cobertura | Quais vínculos da fase já foram atendidos e quais ainda exigem investigação ou revisão? | Mapa de preenchimento calculado por vínculo. |

Uma resposta `complete` pode estar `outdated`. Uma revisão pendente preserva o estado de preenchimento até que o especialista avalie se há lacunas.

Considere o [exemplo de identidade visual em Web e Desktop](../repertorios/navegador-corporativo.md#identidade-de-grupos-e-vínculos). Com Web liberado, a resposta pode estar `complete` e coerente para o escopo avaliado. Se Desktop também for obrigatório e ainda aguardar um pré-requisito, a pendência de cobertura nesse vínculo impede a conclusão da fase. A investigação pode prosseguir por Web.

Quando Desktop for liberado, o especialista deverá conferir se a mesma resposta atende aos dois contextos. Se o conteúdo já for suficiente, basta confirmar a revisão sem repetir a pergunta ao cliente. Se houver uma lacuna, a complementação pertence à mesma resposta. A dispensa ou a exclusão de um caminho preserva as obrigações dos demais.

## Revisão de coerência

O MadHive controla duas datas independentes, em UTC com precisão de milissegundos, tanto na Base de Conhecimento quanto nos artefatos do projeto. `changedAt` indica a última alteração efetiva do conteúdo. `reviewedAt` indica a última avaliação de coerência. Uma revisão que confirma o conteúdo existente atualiza apenas `reviewedAt`, evitando propagar uma alteração fictícia aos sucessores.

Somente as respostas dos cartões e os registros de navegação do projeto terão `basisRevision`. O MadHive calculará um único hash por resposta ou registro. A divergência indica necessidade de revalidação. Por si só, ela não demonstra que a definição está errada.

> [!IMPORTANT]
> O histórico pertence ao Git. Para revalidar, o MadHive apresenta ao especialista a definição, a resposta e as fontes vigentes. Esse fluxo deve funcionar mesmo sem acesso ao Git. Dispensa cópias anteriores, identificação da alteração e comparação entre versões. O especialista verifica a coerência atual e apresenta ao usuário as lacunas ou incompatibilidades que exigirem sua decisão, com o impacto e as alternativas.

As definições corporativas ficam sem `basisRevision`. Para conferir se o conteúdo mudou entre a consulta e a proposta de alteração, o MadHive pode comparar em memória as [revisões do catálogo](../repertorios/navegador-corporativo.md#arquivos-e-revisões).

### Cálculo da revisão de uma resposta

O MadHive monta em memória uma única estrutura para os caminhos considerados na avaliação da resposta compartilhada.

| Bloco temporário | Conteúdo |
| --- | --- |
| `definition` | `id`, `intent`, `sufficiency` com os exemplos e o formato de `answer` com as enumerações resolvidas. O título fica de fora. |
| `bindings` | Para cada [vínculo](../repertorios/navegador-corporativo.md#identidade-de-grupos-e-vínculos) aplicável, liberado e considerado, sua chave, as instruções efetivas da raiz até a posição e os IDs dos pré-requisitos diretos efetivos. |
| `dependencies` | Para cada pré-requisito, somente o ID e o valor atual de `answer`. Uma resposta compartilhada entra uma vez, preservando em `bindings` a associação com cada vínculo. |

As condições determinam a navegação. O estado dos pré-requisitos determina a liberação de cada posição. Uma confirmação que apenas muda a origem de `inferred` para `explicit`, mantendo o mesmo valor, dispensa nova revisão dos sucessores. Títulos, observações, datas e hashes dos pré-requisitos também ficam fora do cálculo.

Ordene as chaves dos objetos, as chaves dos vínculos e os IDs das dependências. Preserve os tipos, os textos e a ordem das instruções, listas e matrizes. Serialize o JSON de forma determinística, sem espaços de apresentação. Calcule o SHA-256 sobre o conjunto e grave somente o resultado em `basisRevision`. Descarte a estrutura temporária.

Um rascunho antecipado aguarda a primeira avaliação para receber o hash. Nas verificações seguintes, recalcule o hash com os dados atuais e compare-o com `basisRevision`. Se faltar um pré-requisito necessário, sinalize a espera naquele caminho e preserve a resposta e a revisão aceita. Os demais caminhos liberados continuam disponíveis. Ao liberar um novo vínculo, avalie a resposta para o conjunto de contextos atendidos.

Antes de consolidar, confira se a base usada na análise continua atual. Se divergir, reavalie com os dados vigentes. Ao confirmar a resposta sem alterar o conteúdo, atualize `basisRevision` e `reviewedAt`. Se o conteúdo também mudar, atualize `changedAt`. Uma [resposta explícita](rascunhos-de-respostas.md#origem-única-da-resposta) continua exigindo autorização do usuário para ser alterada.

### Cálculo da revisão de um registro de navegação

O MadHive calcula um único `basisRevision` para o conjunto das decisões de um grupo ou vínculo. A base reúne quatro elementos.

| Elemento | Conteúdo considerado |
| --- | --- |
| Posição | ID do grupo ou [chave do vínculo](../repertorios/navegador-corporativo.md#identidade-de-grupos-e-vínculos). |
| Condições locais | `applicableWhen`, `requiredWhen` e `preferredWhen` da própria posição que afetam a avaliação ou a dispensa. |
| Resultado herdado | Somente o efeito combinado das avaliações dos grupos superiores sobre a posição, incluindo aplicabilidade, obrigatoriedade, preferência e eventual dispensa. Na raiz, não há contexto herdado. |
| Fundamentação | ID e valor atual de `answer` de cada cartão em `basedOn`. Quando a decisão se apoia apenas em uma declaração direta, não há respostas a incluir. |

O MadHive resolve o contexto da raiz até a posição. Os textos das condições dos ancestrais, suas justificativas, fontes, datas e hashes ficam fora do resultado herdado. Uma fonte de um ancestral só entra diretamente na fundamentação do descendente se o próprio registro a citar em `basedOn`.

Os resultados locais (`applicable`, `required`, `preferred` e `ignored`) e a justificativa `reason` pertencem à decisão. Exclua-os do cálculo do próprio registro, assim como títulos, datas e ordem visual. Ordene as fontes por ID e aplique a mesma serialização determinística e o mesmo SHA-256 usados nas respostas.

Por exemplo, se a condição textual do grupo Web mudar, reavalie o grupo primeiro. Se o efeito herdado permanecer igual e as demais fontes continuarem válidas, os registros descendentes permanecem válidos. Se o grupo passar a exigir uma definição antes opcional, reveja a dispensa local que se tornou incompatível com a obrigação. A decisão do ramo Desktop continua independente.

### Propagação das revisões

O MadHive deverá calcular as pendências da cadeia e encaminhar ao especialista apenas as avaliações que já possam ser realizadas. A regra vale para as definições corporativas e os artefatos do projeto, conforme os relacionamentos disponíveis em cada um.

- Uma mudança em um pré-requisito de `dependsOn` exige revisar o que depende dele na posição afetada.
- Uma mudança em uma resposta de `basedOn` exige reavaliar o registro de navegação fundamentado por ela. Isso inclui decisões que fecharam um ramo.
- A simples menção de `{{card:id}}` em um texto permite consultar a definição e, por si só, não gera revisão.

Por exemplo, [Canais e plataformas de interação](../../definitions/cards/interaction.channels.json) fundamenta [Interfaces e diferenciação funcional](../../definitions/cards/interaction.channel-interfaces.json), que por sua vez é pré-requisito de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). Considere as demais dependências satisfeitas.

| Evento | Interfaces | Escopo funcional |
| --- | --- | --- |
| A resposta de Canais mudou. | Requer revisão. | Aguarda a revisão de Interfaces. |
| O especialista confirmou Interfaces sem alterar seu conteúdo. | Atualiza apenas `reviewedAt` entre as duas datas. | Pode prosseguir sem nova análise. |
| A revisão mudou a resposta de Interfaces. | Atualiza `changedAt` e `reviewedAt`. | Requer revisão. |
| A resposta de Canais foi removida e continua necessária. | Aguarda o pré-requisito. | Aguarda a resolução de Interfaces. |

A espera preserva a resposta existente. Nessa cadeia, uma revisão só torna o sucessor `outdated` quando altera o conteúdo de uma fonte direta. Se o sucessor também depender diretamente da primeira fonte, a confirmação do intermediário não dispensa essa revisão. Avalie cada vínculo separadamente para preservar caminhos alternativos válidos.

## O que calcular em memória

O MadHive montará o mapa de preenchimento combinando a árvore corporativa, as respostas e o registro de navegação. O mapa poderá mostrar condições booleanas e herdadas, dependências pendentes, estados das respostas, conclusão dos grupos, cobertura e indícios de que uma decisão precisa ser revista. O registro de navegação dispensa um campo geral `status`.

> [!IMPORTANT]
> A ausência de registro não significa que um elemento foi ignorado. Um vínculo pode estar inteiramente resolvido pelas regras da árvore, ficar fora do escopo por decisão em um ancestral ou ainda aguardar avaliação.
