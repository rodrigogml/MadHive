# Academia de Especialistas

> [!NOTE]
> A interface permanece para uma etapa posterior. O [treinamento individual com Abel](workflow-do-tutor.md) é o próximo trabalho no laboratório. O [primeiro ensaio independente](ensaio-tutor.md) usou agentes isolados para simular a avaliação.

A Academia seria uma ferramenta da empresa para criar e acompanhar exercícios, comparar versões e identificar o que precisa melhorar em um especialista, no material que ele recebeu ou no workflow. Cada aula ajusta apenas as instruções de uma cópia do especialista selecionado e demonstra o efeito dessa alteração em novos ensaios. Questões de conhecimento, contratos e software ficam registradas à parte. Não há ajuste de pesos do modelo neste projeto piloto.

## Experiência proposta

No menu corporativo, a entrada **Especialistas → Academia de Especialistas** abriria uma janela independente de projeto. A localização é uma sugestão. O menu de Configurações permanece por último.

- **Exercícios** reúne o especialista em treinamento, seu objetivo, a modalidade de execução, os critérios por trabalho, os cenários de controle e o limite de chamadas. A mesma configuração pode ser repetida contra outra versão.
- **Execuções** permite acompanhar as chamadas, distinguir novas execuções de retomadas e selecionar qualquer passo. Ao lado da decisão, mostrar o que o especialista sabia naquele instante, sua resposta, o encaminhamento feito pelo software e o parecer de Abel, quando esse passo tiver sido avaliado individualmente.
- **Comparações** apresenta evidências equivalentes antes e depois da mudança. O fundador pode concordar com o parecer, contestá-lo com uma justificativa ou deixar a decisão pendente. Preservar a versão original do parecer.
- **Calibração do Tutor** registra decisões de referência e compara a avaliação do Tutor com elas. Um alerta incorreto também vira caso de teste. Outra avaliação independente ou o fundador decide divergências sobre o próprio Tutor.

## Responsabilidades

A Academia acompanha o [treinamento conduzido por Abel](workflow-do-tutor.md). A tela identifica sempre o aluno e a versão da cópia. Aulas da Hexa usam chamadas diretas. Nas da Flora, Melvin participa somente dos cenários que exigem um cliente dinâmico. Uma indicação de cobertura permanece na área de teste.

O Favo poderá encaminhar o pedido de um ensaio. O MadHive controla o ambiente e executa os trabalhos pelo BigHeads. Abel conduz os testes e escreve as alterações da candidata. O observador define o objetivo de cada aula, acompanha o resultado e calibra o próprio Abel. O TLF poderá executar esse fluxo futuramente.

## O que permite aceitar uma evolução

> [!IMPORTANT]
> Cada melhoria começa com um teste de comportamento. Uma candidata só pode ser recomendada quando cumpre o novo objetivo e preserva **cada expectativa já aceita** para o especialista. Uma melhora na média não compensa uma regressão.

Hoje o responsável pelo ensaio aplica o [protocolo de evolução](evolucao-dos-especialistas.md) no laboratório supervisionado. Abel deverá assumir o planejamento, a edição da cópia e a avaliação das tentativas antes de existir uma interface de treinamento.

1. **Antes de alterar**, definir o comportamento esperado, os cenários e as evidências que demonstram o ganho. Registrar a versão de referência, os testes anteriores e os critérios de repetição. Reservar situações inéditas para verificar se a melhoria funciona fora dos exemplos usados no ajuste.
2. **A cada tentativa**, comparar a mesma candidata com o objetivo e com todos os testes acumulados. Se falhar em qualquer expectativa, indicar o caso, a evidência e a consequência. Repetir o ciclo de ajuste e avaliação quantas vezes forem necessárias, preservando o histórico. Uma repetição favorável isolada não apaga falhas anteriores.
3. **Após a aceitação**, incorporar os novos cenários e expectativas ao conjunto de testes versionado do especialista. O treinamento seguinte herda esse conjunto. O Tutor não pode excluir um caso ou enfraquecer um critério para aprovar uma candidata. Uma mudança intencional de requisito exige decisão explícita do fundador e registro do motivo.

Uma falha técnica pede recuperação da execução. Um parecer inconclusivo pede a evidência que faltou. Ambos deixam a aceitação pendente. Os limites de chamadas de um exercício podem interromper a tentativa para retomada posterior. A publicação continua sendo uma decisão separada.

Por exemplo, a Flora pode aprender a conservar a [pendência do escritório](replanejamento.md) após uma resposta parcial. Para recomendar a mudança, o Tutor também precisa verificar se ela evita insistir quando o cliente já respondeu pelos dois canais e se respeita adiamentos em outros domínios.

## Como observar uma execução

O laboratório registra as chamadas da execução. Depois da resposta direta ou da entrevista completa, Abel avalia o resultado em sessão separada. Um parecer pode apontar o passo exato em que uma decisão se perdeu. O histórico permite investigar esse passo sem repetir a conversa nem inserir orientação na entrada do especialista. Uma nova hipótese de instrução, por sua vez, exige repetir todos os casos.

Para cada chamada, propor um registro imutável que preserve o instante anterior e o posterior. O [armazenamento atual](../../tools/knowledge-lab/RunStore.php) substitui o estado cifrado a cada avanço. A conversa pública por si só não recupera cada plano intermediário.

| Grupo | Dados úteis |
| --- | --- |
| Identidade | Exercício, execução do workflow, passo, especialista e versão, `workId`, `executionId` e `callId`. Uma retomada muda a chamada e conserva a execução lógica. |
| Contexto | Revisões das instruções, esquema, critérios e cartões, modelo e esforço, objetivo e recorte público de entrada realmente disponível. |
| Saída | `status`, `outcome` se existir, mensagem pública e campos de `outputs` necessários à avaliação. Preservar ausências. |
| Transição | Estado anterior e seguinte, regra aplicada e valores usados. Indicar separadamente uma escolha do operador. |
| Avaliação | Versão do critério e do Tutor, referência à chamada avaliada, evidência, impacto, sugestão, parecer humano e resultado da repetição. |

> [!IMPORTANT]
> Montar a entrada de Abel conforme a tarefa. Uma leitura independente recebe apenas a entrega e a pergunta de verificação. O parecer recebe também os critérios privados pertinentes. Ao julgar um passo, considerar somente as evidências disponíveis naquele instante. Manter notas privadas de Melvin, credenciais, identificadores de sessão do provedor e conteúdo de continuações fora dessas chamadas.

## Contrato proposto para o Tutor

A [definição dos trabalhos de Abel](workflow-do-tutor.md#chamadas-de-abel) orienta o que exibir. O operador deve conseguir distinguir a conclusão da chamada de avaliação do veredito sobre a tentativa. Por exemplo, uma avaliação concluída pode apontar uma regressão com o trecho de evidência, a consequência e a diferença em relação à referência.

## Integração futura com o TLF

O código local consultado no repositório irmão permite escolher o destino pelo `outcome` e mapear saídas declaradas para variáveis usadas por uma decisão. O exemplo está em `workflows/revisao-de-backlog.py` e o contrato em `docs/contracts.md`. Para Abel, a atividade de avaliação terminaria em `run_assessed` e o controlador usaria os resultados por critério para decidir a próxima ação.

Há duas diferenças importantes no fluxo da Flora.

1. Em `core/engine.py`, `needs_creator` suspende a instância em `waiting_creator`. O mapeamento de saídas de trabalhos só ocorre em `completed`. O observador precisa receber também o evento de pausa. A análise não deve consumir a resposta do cliente nem encerrar a execução que aguarda por ela.
2. Na versão consultada, `core/specialists/schemas.py` e `core/specialists/responses.py` ainda exigem `message_to_creator` textual. A [Flora usa blocos](../../specialists/sdd/mh-flora-sdd-discovery-briefing/output-schema.json). A integração precisa preservar os blocos e a continuidade da sessão.

A recomendação é começar com o Tutor em observação sobre registros do laboratório. Depois do ciclo autônomo no laboratório, validar no TLF uma prova direta e uma entrevista que exija a retomada da mesma execução. Manter os limites de rodadas, a suspensão por falta de progresso e a autorização de publicação fora das decisões livres do modelo. A evolução do TLF cabe ao projeto respectivo.

## Calibração antes do ciclo autônomo

1. Preservar um registro público por chamada no laboratório e conferir por teste que uma pausa e sua retomada continuam vinculadas. O registro deve permitir avaliar um passo antigo sem ler informações posteriores.
2. Começar por `assess-run` sobre uma entrevista já realizada, com julgamentos de referência previamente fixados. Medir também o custo das avaliações em relação às chamadas da entrevista.
3. Comparar os pareceres com os casos conhecidos e uma família inédita. Separar alertas indevidos, falhas não detectadas e falta de evidência. Os pareceres de observação não interrompem a entrevista.
4. Aplicar o mesmo método à curadoria da Hexa. Uma sugestão de mudança requer um caso que revele a lacuna e um controle que deva permanecer simples. Depois da calibração, seguir as [provas e etapas do ciclo autônomo](workflow-do-tutor.md#primeiras-provas-do-tutor).
