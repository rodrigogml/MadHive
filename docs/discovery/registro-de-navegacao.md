# Registro de navegação do projeto

O registro preserva as avaliações e decisões que o MadHive não consegue reconstruir a partir da árvore corporativa e das respostas do projeto. Ele cresce à medida que a investigação exige essas decisões. Visitar um elemento, por si só, não gera registro.

> [!NOTE]
> O critério de persistência e os quatro atributos de avaliação estão definidos. A estrutura das justificativas, o formato dos arquivos e a ferramenta de avaliação de preenchimento ainda serão definidos.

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

## O que calcular em memória

O MadHive montará o mapa de preenchimento combinando a árvore corporativa, as respostas e o registro de navegação. O mapa poderá mostrar condições booleanas e herdadas, dependências pendentes, estados das respostas, conclusão dos grupos, cobertura e indícios de que uma decisão precisa ser revista. O registro de navegação dispensa um campo geral `status`.

> [!IMPORTANT]
> A ausência de registro não significa que um elemento foi ignorado. Um vínculo pode estar inteiramente resolvido pelas regras da árvore, ficar fora do escopo por decisão em um ancestral ou ainda aguardar avaliação.
