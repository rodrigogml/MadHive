# Registro de navegação do projeto

O registro preserva as avaliações e decisões que o MadHive não consegue reconstruir a partir da árvore corporativa e das respostas do projeto. Ele cresce à medida que a investigação exige essas decisões. Visitar um elemento, por si só, não gera registro.

> [!NOTE]
> Estão definidos o critério de persistência, as avaliações, sua fundamentação e o alcance dos metadados de revisão. O cálculo detalhado das revisões, a gravação dos arquivos e a ferramenta de avaliação de preenchimento ainda serão implementados.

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

Por exemplo, a Flora pode avaliar o vínculo `users/users.primary-actors` com base na resposta sobre os canais do produto.

```json
{
  "applicable": true,
  "reason": "A API é o único canal confirmado. Os sistemas externos que a utilizam são atores do produto.",
  "basedOn": ["interaction.channels"]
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

Somente as respostas dos cartões e os registros de navegação do projeto terão `basisRevision`. O MadHive calculará esse identificador a partir das fontes efetivamente consideradas na avaliação. O campo permite detectar se alguma delas mudou, inclusive durante a análise. O especialista recebe o diagnóstico e o motivo da revisão sem precisar calcular ou reproduzir o identificador.

As definições corporativas ficam sem `basisRevision`. Para conferir se o conteúdo mudou entre a consulta e a proposta de alteração, o MadHive pode comparar em memória as [revisões do catálogo](../repertorios/navegador-corporativo.md#arquivos-e-revisões).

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
