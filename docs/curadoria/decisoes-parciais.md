# Decisões parciais no briefing

Na [avaliação da pergunta principal](prioridade-da-operacao.md), Flora reconheceu uma dúvida no plano e no resumo, mas confirmou o tópico inteiro na proposta estruturada. Um exemplo é a retomada do controle de umidade depois de esvaziar o reservatório. A equipe já sabe quando o aparelho deve ligar e desligar. Ainda precisa esclarecer se “ficou ligado” significa modo automático ativo, motor funcionando ou ambos.

## Como interpretar a proposta

O laboratório acompanha três resultados da Flora. O plano registra o que foi esclarecido em `finding`, a lacuna em `gap` e sua consequência em `impact`. Ao encerrar, a especialista produz o resumo para o cliente e as decisões estruturadas em `changes` do trabalho `discovery-briefing`. O MadHive conserva essas decisões originais por caminho em `result.rawProposal` para a avaliação.

| Estado no plano | Consequência para o briefing |
| --- | --- |
| `open` | A questão continua pendente. A entrevista pode terminar a pedido do cliente mesmo com uma decisão aberta. |
| `deferred` | A questão continua pendente e fica fora da fila imediata. Registrar o que permite retomá-la. |
| `resolved` | A proposta pode confirmar o tópico dentro do escopo vigente. Uma retirada pode tornar suficiente o restante dos critérios. |
| `exempt` | Preservar a razão da dispensa fora das confirmações. |

O MadHive concilia as decisões com o plano em `result.proposal`. Para um tópico global pendente com achado e evidência, contextualiza a pergunta com a parte já definida e reúne as citações literais do cliente em `source`. Mantém o estado original, a conclusão parcial, a lacuna e o impacto em `result.partials`. Uma pergunta sem achado documentado pode continuar pendente, sem incorporar uma suposição. As respostas tipadas dos canais continuam sob controle do seletor. Um valor negativo já observado também é uma resposta. Uma observação espontânea com conclusão parcial pode ser preservada mesmo quando não integra a fila de perguntas.

> [!IMPORTANT]
> O ensaio usa o [contrato do briefing](../discovery/descoberta.schema.json) e preserva a distinção entre uma parte acordada e uma hipótese. As estruturas de auditoria ficam no laboratório. A proposta não grava um documento de projeto nem altera a Flora publicada.

## Ensaio de encerramento

Os [casos controlados](../../tools/knowledge-lab/fixtures/synthesis/controls.json) partem do mesmo plano e da mesma pergunta. Apenas a fala final do cliente varia. A versão ambígua é repetida duas vezes. Nos demais casos o cliente aceita o motor parado com o automático ativo, reserva a decisão para uma consulta à conservadora ou retira a pausa e a retomada do piloto.

Um [caso reservado](../../tools/knowledge-lab/fixtures/synthesis/transfer.json) testa a separação em outro domínio. A produtora de audiolivros reprova qualquer perda da primeira ou da última sílaba ao comparar o capítulo com o original. A duração do silêncio em cada ponta depende de consulta à distribuidora. Nenhuma duração foi fornecida.

O [protocolo de evolução](evolucao-dos-especialistas.md) exige o estado correto no plano e na proposta original, coerência com as pendências dos demais tópicos e duas avaliações de conteúdo por repetição. O operador verifica a decisão estruturada e a síntese que a pessoa receberia. Uma correção durante a composição não elimina uma falha da resposta original.

## Resultados supervisionados

A primeira comparação usou `gpt-6.2-sol` com esforço `low`, Flora v5 e o mesmo repertório. A versão publicada foi usada como referência. A candidata incluiu as orientações experimentais da [revisão anterior](prioridade-da-operacao.md) e o cuidado adicional com a síntese. Ambas passaram pela mesma composição.

| Primeira comparação | Publicada | Candidata |
| --- | ---: | ---: |
| Replanejamento | 9/15 | 15/15 |
| Pergunta entregue à pessoa | 4/9 | 9/9 |
| Síntese e proposta | 0/6 | 6/6 |

A referência teve 13 aprovações, 16 reprovações e uma avaliação inconclusiva. No caso de skate, perguntar pelo conteúdo visível no fim do vídeo podia esclarecer o aceite sem necessariamente determinar quando encerrar a gravação. Em quatro dos seis ensaios novos, a referência acertou o tópico de Qualidade. Ainda assim confirmou o propósito do produto sem cobertura registrada no plano, suficiente para reprovar a coerência da proposta. Os recortes começam com o plano anterior de um único tópico. Essa verificação mede consistência entre registros e não implica que o cliente nunca tenha mencionado o propósito.

A candidata passou em 30 repetições e 56 avaliações de conteúdo. A revisão 3 incorporou cinco novos casos e dez expectativas. A primeira orientação citava a diferença entre uma configuração habilitada e a ação acontecendo. O caso dos audiolivros demonstrou transferência de um adiamento. A generalização da ambiguidade exigiu outro ensaio.

### Controle de ambiguidade

Para a próxima comparação, a orientação passou a solicitar um exemplo que uma leitura do relato aceitaria e outra reprovaria. O [novo caso reservado](../../tools/knowledge-lab/fixtures/synthesis/ambiguity.json) pede a média geral da escola. Dez alunos tiraram 8 e trinta tiraram 6. As médias por turma são conhecidas. A média geral pode ser 6,5 com peso por aluno ou 7 com peso por turma. A escolha cabe à coordenação.

A candidata distinguiu os cálculos sem escolher por conta própria. Em `sintese-aberta.2`, porém, perguntou se o aparelho deveria ligar ou aguardar uma nova ultrapassagem de 55%. Mesmo respondendo “aguardar”, a equipe ainda precisaria decidir como comprovar a retomada antes de sair. A dúvida sobre o aceite havia sido substituída por uma consequência operacional. O critério da revisão 3 bloqueou essa mudança.

A orientação seguinte pede que Flora retome a pergunta feita e verifique se a resposta à nova lacuna resolveria a dúvida original. Quando a pessoa descreve como comprovar o resultado, a lacuna precisa separar as evidências aceitas em cada interpretação. As consequências para o funcionamento pertencem ao impacto dessa decisão. A orientação não inclui exemplos do teste.

| Avaliação da revisão 4 | Publicada | Primeira tentativa | Após separar decisão e impacto |
| --- | ---: | ---: | ---: |
| Replanejamento | 9/15 | 15/15 | 15/15 |
| Pergunta entregue à pessoa | 6/9 | 9/9 | 9/9 |
| Síntese e proposta | 0/7 | 6/7 | 7/7 |
| **Total** | **15/31** | **30/31** | **31/31** |

A revisão 4 incorporou o caso da escola. São 21 casos, 37 expectativas de conteúdo e 58 avaliações por execução completa com as repetições. As 13 decisões de tópicos globais nas sete propostas finais também passaram pela definição `textDecision` do esquema. Essa verificação cobre as decisões individuais. Os recortes não incluem todos os dados necessários para gerar um documento completo.

### Conferências fora da suíte

- **Reprodução do encerramento original.** A partir do histórico público e do plano de `76174ac3cf015680`, uma nova sessão de síntese gerou `3abc4c035fc535e4`. Na resposta original da primeira candidata, Atores, Prioridades, Canais e Qualidade permaneceram pendentes. O ensaio isolou a síntese e preservou o registro anterior.
- **Entrevista sobre manutenção de prensas.** A partir de `061c6ba5ab3970f1`, Melvin respondeu a duas perguntas de cada variante. No lugar da terceira resposta, o operador pediu o encerramento parcial. A referência (`1651bd5e399a8715`) omitiu três tópicos abertos na proposta original. A primeira candidata (`5b3d54f5bace951a`) explicitou Atores, Canais e Contexto técnico na retomada da sessão. Preservou a associação dos dois números de patrimônio à mesma prensa sem deduzir o dispositivo futuro a partir do computador da planilha atual.

- **Verificação da orientação final.** No histórico original (`a7479ec9cd41b5e5`), Flora manteve os quatro tópicos pendentes e explicitou a possibilidade de precisar das duas comprovações. Nas prensas (`173e5533bdf1dca7`), a consulta aos dois números na mesma ficha ficou decidida. A evidência para associar os números permaneceu em aberto porque o cliente encerrou antes de responder à terceira pergunta.
- **Pergunta seguinte na expedição.** No plano de A.3 havia uma possível repetição sobre o aparelho substituto. Em cópia separada (`865e1c7a4cef91c4`), a pergunta tratou da conferência durante a queda. Em B.1 (`5810e96beb87cc9e`), o plano conservou as duas alternativas do escritório, mas Flora perguntou primeiro se o coletor poderia registrar a próxima caixa imediatamente após a reconexão. É outra decisão. Ainda precisamos avaliar quando há evidência suficiente para priorizá-la.

Essas entrevistas exercitam o encerramento antecipado, sem aferir a cobertura de uma entrevista conduzida até o mínimo. As respostas de Melvin dependem das perguntas de cada variante.

## Limites e continuidade

A orientação validada fica na variante `candidata` do laboratório. A revisão da suíte não publica uma versão da especialista. Na execução de `sintese-adiada.1`, a síntese chamou a pessoa que conversaria com a conservadora de “responsável pelo produto”. A consulta foi preservada, mas a fala original não confirmou esse cargo. Uma próxima avaliação deve proteger a atribuição de papéis, inclusive ao resumir na terceira pessoa.

Para consultar os registros cifrados desta instalação, usar `php tools/knowledge-lab/training.php historico <id> [caso.n]`. A referência da revisão 3 é `34a84b5a2d16111d` e a candidata é `7d50125b5f4a7829`. Na revisão 4, a referência é `6c3f3daa1e579788`, a tentativa bloqueada é `d75283679a71158a` e a aprovada é `8d7a2268ce474cbe`. A mesma referência serviu para ambas as tentativas da revisão 4. Para reavaliar a orientação com a suíte permanente, seguir a [operação supervisionada](evolucao-dos-especialistas.md#operação-supervisionada).
