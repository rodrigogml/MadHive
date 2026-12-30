# Fases de preenchimento na navegação

> [!NOTE]
> Proposta para discussão. A [navegação atual](../../definitions/schemas/navigation.schema.json) ainda não aceita `stage`. O cartão 10 foi incluído na base. O cartão 11 está reservado para uma etapa futura. Este esboço não altera os especialistas nem as respostas dos projetos.

## O que uma fase delimita

A fase indica em qual etapa um conhecimento precisa ser resolvido. O especialista responsável pode consultar respostas anteriores. A autorização para corrigi-las é uma decisão separada do trabalho em curso.

O [percurso do laboratório](../../definitions/investigations/discovery-briefing.json) já usa `stages.briefing`. O [exemplo de inventário](../../tools/knowledge-lab/fixtures/investigation/route.json) distingue observar, decidir e consumir uma resposta ao longo de várias etapas. A proposta aproveita essa distinção dentro da árvore atual, mantendo os critérios de suficiência e o formato da resposta no cartão individual.

Usar **Briefing** (`briefing`) para a entrevista conduzida pela Flora. Na referência Sapient, Discovery também inclui a Constituição. Usar **Especificação técnica** (`technical-specification`) para o aprofundamento técnico pretendido no MadHive. A ordem entre etapas cabe ao fluxo de trabalho. O filtro pode ser definido sem fechar a sequência inteira do SDD.

## Atributo proposto

Declarar `stage` na referência de navegação. Uma dimensão ou grupo pode fornecer um padrão aos descendentes. A declaração mais próxima do cartão prevalece. A fase efetiva deve estar definida em cada posição. Uma dimensão mista pode deixar a atribuição para os filhos.

Exemplo reduzido da dimensão Restrições, omitindo instruções e dependências para destacar as fases.

```json
{
  "id": "constraints",
  "title": "Restrições",
  "version": 1,
  "children": [
    { "card": {
      "id": "constraints.operating-cost",
      "stage": "briefing",
      "conditions": { "requiredWhen": true }
    } },
    { "card": {
      "id": "constraints.technical",
      "stage": "technical-specification"
    } }
  ]
}
```

A base corporativa permanece completa. O MadHive seleciona as posições da fase ativa, preserva seus ancestrais e omite os grupos que ficaram vazios. Uma fase herdada pode mudar em um descendente. O filtro precisa considerar as fases efetivas das folhas antes de ocultar um ramo.

- `stage` delimita o trabalho atual. Um cartão de fase futura permanece reservado, sem receber uma decisão de inaplicabilidade.
- `applicableWhen`, `requiredWhen` e `preferredWhen` continuam determinando pertinência e cobertura no projeto.
- `dependsOn` continua indicando conhecimentos prévios. Uma dependência anterior pode ser satisfeita por uma resposta já consolidada. A validação deve sinalizar uma dependência que só possa ser resolvida em fase posterior, mesmo sem ciclo explícito.
- O projeto mantém uma resposta por ID, inclusive em posições repetidas. O filtro de fase não concede permissão de edição nem exige nova resposta para consultar uma decisão anterior.

## Conclusão e revisão

O Briefing atinge a cobertura mínima quando todas as obrigações aplicáveis estão completas, nenhuma condição indeterminada pode ocultar uma obrigação e não resta conflito que impeça a conclusão. A contagem considera IDs únicos. Cartões preferenciais podem ser oferecidos para aprofundamento. Encerrar a conversa com pendências preserva um trabalho parcial. A especificação técnica aguarda a conclusão do Briefing.

Se o cliente antecipar uma restrição técnica, a Flora pode preservar a fala para a fase seguinte conforme o [esboço dos rascunhos](../discovery/rascunhos-de-respostas.md). A informação antecipada não exige investigação técnica no Briefing.

Se durante a especificação o cliente corrigir “sem custos recorrentes” para “até R$ 500 por mês”, o especialista autorizado pode propor a correção da resposta do cartão 10. O MadHive preserva o histórico e identifica decisões afetadas. Uma correção confirmada e suficiente permite prosseguir. Se uma obrigação do Briefing voltar a ficar em aberto, a pendência precisa ser resolvida antes de avançar. As respostas que continuam válidas permanecem concluídas.

A permissão de uso ou redistribuição de uma biblioteca será avaliada na escolha das ferramentas. O cartão 10 cobre o efeito financeiro. O cartão 11 tratará de restrições técnicas como compatibilidade obrigatória e tecnologias proibidas.
