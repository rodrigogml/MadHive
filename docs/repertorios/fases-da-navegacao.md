# Fases do SDD e navegação dos cartões

O MadHive organiza o trabalho anterior à implementação em **Briefing → Constituição → Especificação → Planejamento**. O assunto indica onde encontrar um cartão na árvore. A fase indica quando sua resposta precisa ser resolvida. A mesma dimensão pode atender a fases diferentes.

> [!NOTE]
> O catálogo v1 já reconhece fases, filtra posições e valida dependências. A integração da entrevista da Flora com esse recorte, a persistência das respostas e a progressão automática entre fases ainda dependem do contrato de respostas dos projetos. Os critérios de passagem abaixo orientam essa implementação.

## Como escolher a fase

| Fase | Unidade de decisão | Pergunta central | Resultado esperado |
| --- | --- | --- | --- |
| Briefing | Produto ou iniciativa | Para quem, para quê e com qual abrangência? | Visão, atores, canais e capacidades essenciais, desejáveis, futuras e excluídas. Prioridades, contexto existente e limites de operação. |
| Constituição | Produto e regras que atravessam funcionalidades | Quais compromissos duradouros toda solução deve respeitar? | Princípios verificáveis, justificativa, alcance, exceções e modo de rever cada regra. |
| Especificação | Funcionalidade | O que cada ator deve conseguir fazer e como saber que funcionou? | Comportamentos, regras de negócio, dados conceituais, cenários de aceite, erros e resultados observáveis por interface. |
| Planejamento | Solução para a funcionalidade | Como implementar e verificar o que foi especificado? | Escolhas técnicas justificadas, arquitetura, dependências, contratos, dados, desenho das interfaces e estratégia de testes. |

O Briefing e a Constituição orientam o conjunto do produto. A Especificação e o Planejamento aprofundam as funcionalidades selecionadas. Uma funcionalidade prevista para o futuro pode influenciar uma escolha de arquitetura sem gerar, agora, uma especificação completa ou tarefas de execução.

### Um caso nas quatro fases

Uma rede de lojas precisa consultar vendas e emitir relatórios. As filiais já possuem servidores MySQL 9.

1. **Briefing.** A gerência precisa consultar o fechamento diário de cada filial pela web. Já existem servidores MySQL 9 nas lojas. Esse fato deixa em aberto a possibilidade de migrar.
2. **Constituição.** O cliente confirma que toda filial deve conseguir operar usando seu servidor MySQL 9, sem instalar outro banco. A solução precisa demonstrar essa compatibilidade. Se for uma preferência substituível, a escolha continua aberta para o plano.
3. **Especificação.** Ao selecionar filial e data, a gerência vê o total das vendas confirmadas, com cancelamentos discriminados. Sem movimento, o relatório indica total zero. A indisponibilidade da filial deve aparecer como indisponibilidade, sem simular total zero.
4. **Planejamento.** A equipe escolhe o mecanismo de consulta, a conexão com cada filial, o contrato da API, os índices e os testes de compatibilidade e indisponibilidade. As escolhas precisam cumprir a Constituição e os cenários de aceite.

### Destino do cartão 11

[Restrições técnicas](../../definitions/cards/constraints.technical.json) abre a **Constituição** na dimensão [Restrições](../../definitions/navigation/constraints.json). A resposta deve distinguir imposições confirmadas de fatos observados, preferências e decisões ainda livres. A ausência confirmada de restrições também resolve o cartão.

| Declaração | Destino |
| --- | --- |
| “Usamos um servidor interno e gostaríamos de mantê-lo.” | Contexto e preferência no Briefing. |
| “Dados de clientes jamais podem sair da rede da empresa.” | Regra do produto na Constituição, com alcance e exceções esclarecidos. |
| “O operador deve receber uma mensagem se a consulta falhar.” | Comportamento da funcionalidade na Especificação. |
| “Vamos adotar esta biblioteca para conexão e repetição das consultas.” | Decisão de implementação no Planejamento. |
| “Não podemos assumir novas mensalidades.” | Limite de custo no [cartão 10](../../definitions/cards/constraints.operating-cost.json) do Briefing. |

As permissões de uso e redistribuição serão avaliadas na seleção de ferramentas e componentes. O cartão 11 não investiga licenciamento. A gestão da equipe, o orçamento do desenvolvimento, o cronograma de entrega e o aceite contratual seguem o [critério de escopo do Briefing](../discovery/roteiro-flora.md#critério-para-adaptar-a-skill-do-sapient).

## Relação com o Sapient

A referência é o diretório `skills/dev-pipeline/` do repositório `skillSapientAIDevelopment`. As quatro fases agrupam os trabalhos abaixo. A nomenclatura dos diretórios identifica as fontes consultadas.

- **`1-discovery-briefing`**. O guia `references/discovery-guide.md`, perguntas 5.1 e 6.1, sonda restrições e contexto técnico. O `briefing-template.md` aceita tecnologias impostas e a skill identifica inferências e pendências. No MadHive, a Flora preserva o que surgir espontaneamente sobre imposições técnicas. A investigação dirigida e a confirmação das regras duradouras ficam na Constituição, sem repetir o relato.
- **`2-discovery-constitution`**. Os princípios devem ser concretos, verificáveis e versionados. Uma mudança requer avaliar impacto nas especificações e planos dependentes. Decisões localizadas de implementação ficam no plano ou no registro de decisão arquitetural. No Sapient, tanto Briefing quanto Constituição fazem parte de Discovery.
- **`3-specification-specify` e `4-specification-clarify`**. O primeiro produz a especificação funcional com critérios mensuráveis. O segundo resolve ambiguidades na mesma especificação. Se uma dúvida técnica impedir a definição do comportamento, esclarecer o efeito necessário com o usuário. Uma regra transversal volta à Constituição. O mecanismo fica para o plano.
- **`5-planning-plan`, `6-planning-interface-design` e `7-planning-checklist`**. O plano investiga alternativas e verifica a Constituição antes e depois do desenho. Quando houver interação humana, detalha telas, comandos, estados e contratos de interação. Os checklists verificam os requisitos escritos. Criar tarefas e executar código vêm depois.

Esses documentos orientam o conteúdo das etapas. Os artefatos gerados pelo MadHive continuam autônomos e ficam em `mh-docs/` no projeto do cliente. Este guia é documentação interna do MadHive.

## Contrato implementado

A propriedade `stage` pertence ao [schema de navegação](../../definitions/schemas/navigation.schema.json). Cada posição de cartão precisa de uma fase efetiva. A declaração na referência prevalece sobre o grupo mais próximo, que prevalece sobre os ancestrais. Uma raiz pode omitir a fase quando todos os caminhos a definirem. A aba **Origem** mostra somente os atributos escritos no arquivo.

Recorte ilustrativo da dimensão Restrições, com instruções e dependências omitidas.

```json
{
  "id": "constraints",
  "title": "Restrições",
  "version": 1,
  "stage": "briefing",
  "children": [
    { "card": { "id": "constraints.operating-cost", "conditions": { "requiredWhen": true } } },
    { "card": { "id": "constraints.technical", "stage": "constitution", "conditions": { "requiredWhen": true } } }
  ]
}
```

A rota autenticada `GET /api/knowledge/navigation` preserva a árvore completa. O parâmetro opcional `?stage=briefing`, `?stage=constitution`, `?stage=specification` ou `?stage=planning` devolve somente as posições da fase, seus ancestrais e as definições dos cartões selecionados. Um valor inválido retorna HTTP 422. Uma fase sem cartões retorna listas vazias.

- **Reutilização.** A seleção considera cada posição antes de retirar grupos vazios. Um grupo de outra fase pode conter uma exceção. Cada definição aparece uma vez, mesmo que tenha várias posições. A revisão do cartão considera todos os caminhos originais.
- **Dependências.** O recorte preserva os IDs dos pré-requisitos de fases anteriores. O [validador](../curadoria/validacao-da-base.md) examina a base completa, aponta fases ausentes e rejeita pré-requisitos que só possam ser resolvidos depois. Uma posição anterior ou contemporânea realmente alcançável pode resolver a dependência. Condições textuais continuam em aberto até a avaliação do projeto.
- **Separação de responsabilidades.** O filtro organiza a investigação. A autorização para alterar uma resposta depende do trabalho em curso. A [estrutura anterior de investigação](../../definitions/investigations/discovery-briefing.json) continua disponível para o laboratório. O [exemplo legado](../../tools/knowledge-lab/fixtures/investigation/route.json) diferencia observar, decidir e consumir.

## Critérios para o futuro fluxo de projetos

1. O MadHive determina a fase ativa pelo fluxo do projeto. O especialista investiga apenas seu recorte e pode consultar decisões anteriores. A posição de fase futura fica reservada. Uma fala antecipada pode ser preservada conforme o [esboço dos rascunhos](../discovery/rascunhos-de-respostas.md).
2. O especialista avalia pertinência, obrigatoriedade, preferência e suficiência com as evidências do projeto. O MadHive deverá confrontar essas avaliações com as posições esperadas e identificar omissões. Um ramo fora da fase continua distinto de um ramo considerado inaplicável.
3. Para concluir, todos os cartões obrigatórios aplicáveis devem estar completos, sem dependência pendente, conflito impeditivo ou condição indeterminada capaz de ocultar uma obrigação. Uma resposta por ID atende às posições compatíveis. Preferenciais podem ser oferecidos para aprofundamento. Encerrar a conversa antes disso deixa o trabalho parcial.
4. Antes de avançar, o Briefing deve delimitar o produto. A Constituição deve estabelecer regras verificáveis e tratar conflitos entre elas. Cada especificação deve ser testável por seus cenários e critérios de aceite. Cada plano deve cobrir a especificação, justificar as escolhas e demonstrar conformidade com a Constituição.
5. Um especialista posterior autorizado pode propor uma correção pontual com confirmação do usuário. Se “sem gastos recorrentes” passar a “até R$ 500 por mês”, preservar o histórico do cartão 10 e reavaliar os vínculos afetados. Suspender o avanço das decisões dependentes quando a mudança reabrir uma obrigação anterior. Preservar as demais respostas.

Os testes futuros precisam distinguir pausa de conclusão, garantir que um cartão excluído de um ramo continue válido em outro e verificar que uma correção reabra apenas decisões afetadas. A análise estrutural de fases já disponível não certifica a completude de uma entrevista real.
