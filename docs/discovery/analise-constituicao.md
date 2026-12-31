# Constituição no Sapient e no MadHive

O Sapient reúne Briefing e Constituição em Discovery. No MadHive, a Flora conduzirá as duas fases em trabalhos distintos. O Briefing delimita o produto. A Constituição estabelece os compromissos duradouros que devem orientar as funcionalidades e as soluções futuras. Cada fase mantém seu próprio artefato e critério de conclusão.

> [!NOTE]
> A revisão atual trata da Base de Conhecimento. A Flora ainda usa o repertório anterior. O [cartão 11, Restrições técnicas](../../definitions/cards/constraints.technical.json), já pertence à Constituição na nova árvore.

## Sequência de trabalho

1. Revisar os assuntos da segunda skill na ordem da fonte. Para cada um, comparar os cartões existentes e decidir se falta conhecimento, se basta aprofundar uma definição ou se o assunto pertence a outra fase. Incluir o que a skill deduz sozinha. Aplicar os [critérios do MadHive](../repertorios/fases-da-navegacao.md#como-escolher-a-fase).
2. Retomar os [rascunhos de respostas](rascunhos-de-respostas.md) e o [item 3 da auditoria](auditoria-cobertura-briefing.md#ordem-sugerida-de-revisão). Definir como uma resposta por cartão, suas ocorrências na árvore e a síntese de cada fase preservam o que já foi esclarecido.
3. Rever a Flora à luz desse contrato. Preservar o aproveitamento da fala inicial, as perguntas individuais, a cobertura em rodadas e as garantias já demonstradas. Validar a condução do Briefing e da Constituição e migrar os recursos que ainda dependem da estrutura anterior antes de retirá-la.

## Leitura da segunda skill

Referência consultada em `skillSapientAIDevelopment`, revisão `a0fe9c4fde09a7283f84a62d618bf4cae503e180`, diretório `skills/dev-pipeline/2-discovery-constitution/`. A referência recomenda partir de um Briefing. No fluxo previsto para o MadHive, a Constituição parte do Briefing aceito.

| Ordem na fonte | O que examinar no MadHive |
| --- | --- |
| Contexto, `SKILL.md` §1 | Ler arquivos e localizar lacunas são operações. Para cada definição encontrada, identificar o cartão correspondente. Por exemplo, o uso pretendido de uma tecnologia pertence ao [12](../../definitions/cards/technology.resources.json) e uma obrigação de preservá-la pertence ao [11](../../definitions/cards/constraints.technical.json). |
| Coleta e derivação, §§2.1–2.2 | O primeiro conhecimento a extrair são os princípios do produto, tanto os declarados quanto os derivados do contexto. Conferir se cada princípio tem lugar em um cartão e se sua resposta permite preencher a Constituição. A [autonomia de preenchimento](roteiro-flora.md#autonomia-de-preenchimento-nas-duas-fases) orienta a futura atuação da Flora. |
| Datas e versões, §2.3 | Adoção, revisão e histórico pertencem ao artefato. A numeração da Constituição é independente da versão das definições da base. |
| Princípios fundamentais, §3 e `templates/constitution.md` linhas 3–23 | O modelo apresenta os princípios coletados na etapa 2. Cada regra deve ser compreensível e verificável, com alcance, grau de obrigatoriedade e justificativa. A referência sugere de três a cinco princípios e permite ajustar essa quantidade. |
| Seções opcionais, §3 e modelo linhas 25–31 | Examinar arquitetura e qualidade conforme o produto. Os exemplos ao fim da skill abrangem arquitetura, qualidade, experiência e acessibilidade, segurança e conformidade, e processo. Separar as exigências do produto dos padrões internos da software house. |
| Governança e rodapé, modelo linhas 33–37 | Examinar os limites e exceções das regras. Reservar a gestão da revisão e os metadados para o processo de manutenção do documento. |
| Propagação e salvamento, §§4–5 | Conferência de impacto, sincronização e gravação são operações sobre os artefatos. |

## Cartão 27 — Princípios fundamentais do produto

O [cartão 27](../../definitions/cards/vision.product-principles.json) reúne compromissos verificáveis que devem sobreviver à evolução do produto. Em [Visão e Propósito](../../definitions/navigation/vision-purpose.json), ele pertence à Constituição e depende da finalidade (1), da proposta de valor (26) e do escopo funcional (8).

> [!IMPORTANT]
> Todo produto precisa resolver o cartão. A ausência confirmada de princípios próprios é uma resposta válida. Uma pendência permanece aberta. Cada princípio adotado pode ser obrigatório ou recomendado. Uma recomendação é uma orientação já adotada que admite desvios justificados. Uma sugestão em discussão continua pendente.

O [cartão 9](../../definitions/cards/scope.decision-priorities.json) registra como escolher entre objetivos concorrentes. O [cartão 11](../../definitions/cards/constraints.technical.json) já cobre exigências, proibições e condições técnicas. A síntese pode aproveitar essas respostas sem pedir ao cliente que as repita.

Se o cliente já definiu que o portal, a API e o relatório exibem o total da mesma revisão confirmada do pedido na mesma moeda, a Flora pode derivar que os três valores devem coincidir. A simples menção ao portal, à API e ao relatório deixa essa regra em aberto. A Especificação detalha o comportamento de cada consulta. O Planejamento escolhe como manter os valores consistentes.

## Próxima análise

As seções opcionais do modelo têm títulos livres. Para examinar sua cobertura, seguir a sequência de exemplos da skill e verificar separadamente arquitetura, qualidade, experiência e acessibilidade, segurança e conformidade, e processo. A existência de uma seção geral de princípios não basta para considerar esses assuntos cobertos.
