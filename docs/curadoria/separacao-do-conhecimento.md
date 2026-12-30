# Separação entre conhecimento e condução da entrevista

## Requisito e ensaio definido antes da mudança

O conteúdo que orienta uma decisão deve ser editável na Base de Conhecimento. A Flora deve conseguir operar com um recorte inédito, interpretar evidências, priorizar lacunas e preservar a intenção da pessoa mesmo quando os nomes dos cartões mudarem. O MadHive seleciona o recorte, preserva o estado, aplica relações declaradas e valida o contrato. A árvore de organização e os roteiros de investigação podem ter ordens diferentes.

**Mudança de requisito solicitada pelo responsável.** O Briefing deixa de investigar o preço de desenvolvimento e a composição da equipe de produção da software house. O custo de operar o produto, infraestrutura já disponível, licenças e dependências externas importam quando condicionam a entrega. Investigar uma data se houver compromisso ou conflito pertinente. Uma proposta de preço produzida pelo próprio software continua sendo uma função legítima. Preservar as falas espontâneas sem exigir contratação ou orçamento como requisito para encerrar. Esta decisão substitui somente as metas antigas de Restrições nas entrevistas em avaliação. A versão do comparativo anterior permanece histórica.

| Prova | Evidência esperada | Reprovação |
| --- | --- | --- |
| Abrir com o repertório de Briefing | Todas as decisões globais e condicionais têm cartão, destino e posição na árvore corporativa. A ordem da entrevista vem do roteiro. | Um assunto entra por exemplo fixo no agente ou um cartão do roteiro está fora da árvore. |
| Mudar o conteúdo de um cartão ou ramo em catálogo isolado | O recorte e as pistas de interpretação refletem a alteração, com o mesmo pacote da Flora. | É preciso editar o especialista, o código ou recarregar todo o catálogo na conversa. |
| Contradição em uma resposta de um canal | A regra declarada reabre somente a decisão afetada. Outra combinação de cartões pode usar a mesma regra. | O PHP seleciona pelo nome do assunto, descarta outro canal ou aceita uma resposta malformada. |
| Declaração sem texto e declaração explícita de texto | Ativar ou dispensar o ramo de acordo com a fala. Preservar os fatos desconhecidos. | Deduzir uma resposta da pergunta ou investigar ramo dispensado. |
| Calculadora individual | Reconhecer as restrições operacionais e a função de calcular orçamentos. | Perguntar verba de desenvolvimento ou composição de equipe. Converter uma incógnita em custo zero. |
| Remessas e reservas | Preservar restrições reais de operação, datas relevantes e escolhas diante de conflitos. | Solicitar tamanho da equipe ou ignorar limite de contratação de serviços ou licenças. |
| Novo assunto em um cartão isolado | Formular uma pergunta pertinente à lacuna do cartão recebido sem instrução temática adicional. | Repetir uma decisão esclarecida ou investigar assuntos fora do recorte. |

Conservar a revisão 4 com todas as 31 execuções e 58 avaliações protegidas. Executar também as quatro entrevistas até a proposta, com as 41 metas, incluindo as de Restrições revisadas. O ensaio usa os estímulos anteriores. O comparativo histórico com a skill não muda retroativamente. Uma regressão, falha, ausência de evidência ou resultado inconclusivo bloqueia a promoção. Não usar a prova inédita reservada para a homologação como guia desta correção.

## Responsabilidades na implementação

| Onde manter a definição | Conteúdo |
| --- | --- |
| [Cartões](../../definitions/cards/) | Objetivo, pergunta, sondagens opcionais, critérios de suficiência, distinções, opções e recomendações por assunto. |
| [Árvore corporativa](../repertorios/arvore-corporativa.md) | Localização e agrupamento das definições por dimensão corporativa. |
| [Percurso do Briefing](../../definitions/investigations/discovery-briefing.json) | Decisões iniciais e assuntos de observação. Acrescentar um cartão ao catálogo, por si só, não acrescenta uma pergunta. |
| [Repertório](../../definitions/repertoires/discovery-briefing.json) | Vínculos, escopo, fontes, condição, prioridade, aplicabilidade, interpretação da evidência de cada ramo e relações de conflito. |
| [Flora](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) | Associar uma resposta à pergunta, comparar com os critérios recebidos, preservar o alcance de uma declaração e distinguir decisão, hipótese e lacuna. Planejar, entrevistar e sintetizar. |
| [MadHive](../../tools/knowledge-lab/InterviewRounds.php) | Selecionar, enviar, agendar e validar os dados de cada trabalho. O esquema do documento ainda fixa os destinos e tipos de valores graváveis. |

A versão de trabalho da Flora é a v6. A revisão de uma decisão no Chat usa o recorte montado pelo [serviço de revisão](../../aplicacao/app/Discovery/Service/BriefingReviewService.php). A entrevista iterativa completa permanece no laboratório. A orientação adicional de [replanejamento](../../tools/knowledge-lab/hypotheses/flora/replanejar.md) e [consolidação](../../tools/knowledge-lab/hypotheses/flora/consolidar.md) pertence somente à candidata. As duas entram na assinatura de treinamento. Os controles de cada cenário, os pareceres e as respostas privadas ficam fora de ambas.

### Aplicabilidade e conflitos

A extração acontece antes da abertura dos módulos condicionais. Por isso o vínculo fornece uma pista curta `evidenceHint`, junto dos identificadores e da pergunta de aplicabilidade. Essa pista orienta a leitura de uma fala. O texto técnico não é anexado à pergunta apresentada ao cliente. Em um ramo ativo, a entrevista usa os critérios completos dos cartões. A revisão de uma decisão existente recebe o contexto próprio do documento.

A relação opcional `conflicts` cobre uma combinação específica de tipos. Se a resposta ao cartão `list` tiver pelo menos `minItems` elementos e a resposta booleana de `card` coincidir com `equals`, reabrir a segunda decisão e encaminhar `message` para esclarecimento. Ambos precisam pertencer ao mesmo vínculo. A regra atua na extração experimental dentro do canal afetado. O [seletor](../../tools/knowledge-lab/ChannelSelection.php) preserva as demais respostas e não grava o artefato. As regras de conteúdo não mudam a aprovação nem a validação de tipos.

Ao introduzir um assunto, começar pela menor distinção que mude uma decisão. Uma sondagem basta quando a resposta ainda cabe no cartão. Para uma decisão independente, verificar o destino no documento, o vínculo com a etapa e a árvore. Um novo formato de resposta ou um destino inexistente pode exigir alteração de esquema e do leitor. Não incluir esse conhecimento nas instruções operacionais para contornar a ausência de suporte.

### Ensaios independentes

Uma chamada de `discovery-briefing` recebeu apenas a regra de três itens por leitor e um cartão temporário sobre a unidade de contagem de uma coleção. A Flora retornou `needs_creator` e perguntou se uma coleção conta como um item ou se cada volume conta separadamente. Não pediu novamente o limite. O cartão foi fornecido diretamente à chamada. Essa prova verifica a interpretação de um novo assunto, sem pretender validar a inclusão de um novo campo no documento.

Na extração, a declaração de que um mostrador usa só símbolos e números, excluindo texto, dispensou o ramo. Com avisos escritos em português do Brasil, o mesmo ramo foi ativado e apenas a escolha de idioma foi identificada. A Flora não deduziu suporte a traduções ou direção de escrita.

A Hexa analisou o cartão `operation.constraints` na revisão `0deb41c229561a6590764926b0d37f7f149636fb911522e735a5659b7e96dc3f`. Propôs uma alteração na pergunta.

> Que condições de negócio ou de operação limitam o que pode ser entregue?

A redação procura captar também uma dependência ainda por resolver. A contraprova é um produto interno para o qual a infraestrutura padrão basta. Nesse caso a declaração já pode encerrar a investigação. A proposta ficou fora da tentativa em andamento e não foi publicada. A chamada à Hexa foi direta, sem Tutor.

## Segunda hipótese registrada após a reabertura de Canais

Na tentativa `4adba67b82b97de2`, a terceira repetição de `expedicao-c` preservou as decisões do cliente, mas reabriu Canais para tratar acesso. O controle de estado e fila bloqueou a tentativa. A Hexa, consultada em separado, apontou uma possível sobreposição entre a suficiência do cartão global e as decisões específicas de cada contexto. A hipótese é que exigir uma decisão de acesso no próprio cartão global faça uma dúvida local reabrir outro assunto.

Alterar somente o critério de suficiência de `operation.channels` em cópia isolada. As funções disponíveis por canal, as condições de uso e a continuidade na interrupção continuam necessárias quando pertinentes. Não atribuir ao cartão de Canais uma decisão que o repertório registra no cartão próprio de um contexto. Preservar os critérios de acesso no vínculo.

- Em `expedicao-c`, exigir as três repetições com Canais resolvido, ausente da fila, dados da retomada preservados e pausa possível nos dois contextos.
- Nos controles `expedicao-a` e `expedicao-b`, manter o que falta sobre a interrupção, com o alcance correto. Qualquer encerramento prematuro ou pergunta indevida reprova.
- O fato de a consulta sobre acesso ter destino próprio deve manter a pergunta disponível nesse destino quando pertinente. Usar os controles por canal e repetir as 35 execuções e 99 avaliações com os mesmos estímulos, objetivos, modelo e esforço. Não adotar o novo texto da pergunta de Restrições nesse ensaio.

## Resultado da revisão direta

Duas tentativas completas no laboratório, com o mesmo modelo `gpt-6.2-sol`, esforço `low`, fichas e critérios. As entrevistas são adaptativas. A pergunta seguinte e a fala que o simulador disponibiliza podem variar. Os resultados comparam as entregas observadas. Um ganho isolado não prova que a alteração no cartão causou todas as diferenças.

| Verificação | Primeira · `4adba67b82b97de2` | Segunda · `a35133b0fa484a13` |
| --- | ---: | ---: |
| Replanejamentos protegidos | 14/15 | 15/15 |
| Perguntas protegidas | 9/9 | 9/9 |
| Sínteses protegidas | 7/7 | 7/7 |
| Pareceres semânticos protegidos | 58/58 | 58/58 |
| Calculadora | 5/11 | 8/11 |
| Lotes de remessas | 5/12 | 5/12 |
| Reservas no sistema existente | 5/12 | 6/12 |
| Memorando com encerramento na abertura | 6/6 | 6/6 |
| Metas novas | 21/41 | 25/41 |
| Execuções integralmente aprovadas | 31/35 | 32/35 |

Os pareceres semânticos verificam conteúdo. O estado, a fila e a cobertura também são obrigatórios para aprovar uma execução. A primeira tentativa falhou em um replanejamento mesmo preservando as evidências. A segunda preservou as 31 execuções aceitas. Entre as quatro entrevistas novas, somente o memorando foi aprovado integralmente nas duas.

A segunda tentativa ganhou cinco critérios em estudo e perdeu um. Ganhou escopo, contexto técnico e futuro na calculadora, condução em remessas e contexto técnico em reservas. Perdeu atores em remessas. Nenhuma dessas variações autoriza alterar os critérios, nem inferir avanço em relação à skill com requisitos diferentes.

**Decisão.** Manter o ajuste de Canais na versão de trabalho e bloquear a homologação. A revisão aceita da suíte continua sendo a 4. As metas permanecem separadas, sem publicar a candidata, usar a prova reservada ou refazer a comparação com o Sapient antes de satisfazer os critérios. A proposta independente da Hexa sobre Restrições não entrou nesta comparação.

### Evidências para o primeiro exercício do Tutor

- **Calculadora.** Nas duas leituras independentes, foi possível calcular R$ 102 e R$ 57. Nenhuma permitiu concluir se o último cálculo reapareceria. Excluir histórico não resolve essa dúvida. A segunda localizou a evolução para PDF, mas faltou também a restrição de mensalidade.
- **Remessas.** Na segunda tentativa, a leitura isolada recuperou o fechamento das 21h, o reenvio de B quando só A foi aceita e o reenvio integral sem retorno. Perdeu-se uma meta atendida na primeira, a identificação de quem prioriza a entrega. Não ficou claro quando cada execução termina, em contraste com a conclusão da conferência de todos os códigos. Examinar também a resposta do simulador sobre essa distinção antes de atribuir a falha à Flora.
- **Reservas.** A segunda entrevista obteve, entre outros dados, a preferência opcional por Vue e a liberação da vaga ao cancelar. Uma demonstração futura para a terceira quadra ficou pendente enquanto a resposta em queda de rede continuou sem definição. As duas leituras independentes localizaram essa lacuna.
- **Memorando.** As duas propostas permitiram recuperar a lista obrigatória, o teste por comparação dos códigos, a exclusão do PDF e a escolha ainda aberta entre avisar ou bloquear a retirada. Preservar como controle positivo.

Os três casos interativos não recuperaram todas as restrições operacionais relevantes. Replicar com o [Tutor](workflow-do-tutor.md) a distinção entre ausência de cobertura, conteúdo recebido que não foi aproveitado e critério de encerramento inadequado. Reexaminar também a passagem de uma dúvida secundária a impedimento de uma etapa, antes de propor novos assuntos ou instruções.

Para reproduzir o relatório em uma instalação que possua as tentativas privadas, executar na raiz do MadHive.

```powershell
php tools/knowledge-lab/reports/compare.php 4adba67b82b97de2 a35133b0fa484a13
```
