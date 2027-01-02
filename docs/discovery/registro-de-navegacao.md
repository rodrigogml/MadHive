# Registro de navegação do projeto

O registro preserva as avaliações e decisões que o MadHive não consegue reconstruir a partir da árvore corporativa e das respostas do projeto. Ele cresce à medida que a investigação exige essas decisões. Visitar um elemento, por si só, não gera registro.

> [!NOTE]
> O critério de persistência está definido. Os estados, o formato dos arquivos e a ferramenta de avaliação de preenchimento ainda estão em discussão.

## Onde registrar uma decisão

Uma avaliação pertence ao grupo ou ao [vínculo entre o grupo imediato e o cartão](../repertorios/navegador-corporativo.md#identidade-de-grupos-e-vínculos) em que a condição foi interpretada. A [resposta do cartão](rascunhos-de-respostas.md) permanece única no projeto.

Se a Flora concluir que o grupo Web está fora do escopo, basta registrar a decisão nesse grupo. O MadHive pode deduzir o efeito sobre seus descendentes. Um vínculo do mesmo cartão em Desktop continua sujeito às condições daquele caminho.

## O que preservar

- O resultado de cada [condição textual](../repertorios/navegador-corporativo.md#condições-de-navegação) avaliada pelo especialista, com a justificativa e as informações que fundamentaram a avaliação.
- Decisões do especialista ou do usuário que afetem a investigação e não possam ser deduzidas dos dados disponíveis, como dispensar um aprofundamento opcional.

Em [Atores principais](../../definitions/navigation/users.json), a aplicabilidade depende de interpretar se há interação com pessoas ou sistemas externos. Registre essa avaliação. A obrigatoriedade já está definida por `requiredWhen: true` e pode ser lida diretamente da árvore.

## O que calcular em memória

O MadHive montará o mapa de preenchimento combinando a árvore corporativa, as respostas e o registro de navegação. O mapa poderá mostrar condições booleanas e herdadas, dependências pendentes, estados das respostas, conclusão dos grupos, cobertura e indícios de que uma decisão precisa ser revista.

> [!IMPORTANT]
> A ausência de registro não significa que um elemento foi ignorado. Um vínculo pode estar inteiramente resolvido pelas regras da árvore, ficar fora do escopo por decisão em um ancestral ou ainda aguardar avaliação.
