# Constituição no Sapient e no MadHive

O Sapient reúne Briefing e Constituição em Discovery. No MadHive, a Flora conduzirá as duas fases em trabalhos distintos. O Briefing delimita o produto. A Constituição estabelece os compromissos duradouros que devem orientar as funcionalidades e as soluções futuras. Cada fase mantém seu próprio artefato e critério de conclusão.

> [!NOTE]
> A revisão atual trata da Base de Conhecimento. A Flora ainda usa o repertório anterior. O [cartão 11, Restrições técnicas](../../definitions/cards/constraints.technical.json), já pertence à Constituição na nova árvore.

## Sequência de trabalho

1. Revisar os assuntos da segunda skill na ordem da fonte. Para cada um, comparar os cartões existentes e decidir se falta conhecimento, se basta aprofundar uma definição ou se o assunto pertence a outra fase. Aplicar os [critérios do MadHive](../repertorios/fases-da-navegacao.md#como-escolher-a-fase).
2. Retomar os [rascunhos de respostas](rascunhos-de-respostas.md) e o [item 3 da auditoria](auditoria-cobertura-briefing.md#ordem-sugerida-de-revisão). Definir como uma resposta por cartão, suas ocorrências na árvore e a síntese de cada fase preservam o que já foi esclarecido.
3. Rever a Flora à luz desse contrato. Preservar o aproveitamento da fala inicial, as perguntas individuais, a cobertura em rodadas e as garantias já demonstradas. Validar a condução do Briefing e da Constituição e migrar os recursos que ainda dependem da estrutura anterior antes de retirá-la.

## Leitura da segunda skill

Referência consultada em `skillSapientAIDevelopment`, revisão `a0fe9c4fde09a7283f84a62d618bf4cae503e180`, diretório `skills/dev-pipeline/2-discovery-constitution/`. A referência recomenda partir de um Briefing. No fluxo previsto para o MadHive, a Constituição parte do Briefing aceito.

| Ordem na fonte | O que examinar no MadHive |
| --- | --- |
| Contexto e coleta, `SKILL.md` §§1–2.2 | A leitura dos documentos e a distinção entre princípios declarados, inferidos e pendentes orientam o trabalho futuro da Flora. Só o conteúdo da decisão pode justificar um cartão. Uma tecnologia em uso, por exemplo, ainda precisa de evidência de que sua manutenção é obrigatória. |
| Datas e versões, §2.3 | Adoção, revisão e histórico pertencem ao artefato. A numeração da Constituição é independente da versão das definições da base. |
| Princípios fundamentais, §3 e `templates/constitution.md` linhas 3–23 | Primeiro assunto em análise. Identificar regras duradouras e verificáveis do produto. A referência sugere de três a cinco princípios e permite ajustar essa quantidade. |
| Seções opcionais, §3 e modelo linhas 25–31 | Examinar arquitetura e qualidade conforme o produto. Os exemplos ao fim da skill abrangem arquitetura, qualidade, experiência e acessibilidade, segurança e conformidade, e processo. Separar as exigências do produto dos padrões internos da software house. |
| Governança e rodapé, modelo linhas 33–37 | Examinar os limites e exceções das regras. Reservar a gestão da revisão e os metadados para o processo de manutenção do documento. |
| Propagação e salvamento, §§4–5 | Conferência de impacto, sincronização e gravação são operações sobre os artefatos. |

## Primeiro assunto em análise

O [cartão 9](../../definitions/cards/scope.decision-priorities.json) registra como escolher entre objetivos concorrentes. O [cartão 11](../../definitions/cards/constraints.technical.json) já cobre exigências, proibições e condições técnicas. A síntese pode aproveitar essas respostas sem pedir ao cliente que as repita.

Uma possível lacuna é a regra que orienta várias funcionalidades do produto. Por exemplo, o total de um pedido confirmado precisa coincidir no portal, na API e no relatório para a mesma revisão do pedido. A Especificação detalha o comportamento de cada consulta. O Planejamento escolhe como manter os valores consistentes.

O candidato **Princípios fundamentais do produto** permanece em discussão. A avaliação deve distinguir uma regra própria do produto de uma preferência, uma restrição já registrada ou um exemplo ilustrativo da skill.
