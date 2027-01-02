# Laboratório de entrevistas do Discovery

> [!NOTE]
> O [laboratório](../../tools/knowledge-lab/run.php) é um ambiente isolado. Os comandos de execução usam o executor do MadHive, podem consumir tokens e mantêm os registros de teste fora dos projetos. A entrevista termina em uma proposta textual para avaliação, sem gravar um artefato do produto.

## Entrevista iterativa

[Melvin](../../specialists/testing/mh-melvin-client-simulator/specialist.md) representa o cliente. Na exploração, cria uma necessidade e responde às perguntas de acordo com o contexto que construiu. Nos ensaios controlados, respeita a ficha privada. A Flora recebe as falas públicas e os cartões pertinentes. O gabarito e as notas do cliente ficam fora do contexto da entrevistadora.

O [recorte do Briefing](../../tools/knowledge-lab/BriefingCards.php) usa as definições do [catálogo de navegação](../../aplicacao/app/Knowledge/Service/NavigationCatalog.php). Os caminhos dos exercícios usam `/cards/<id>`. O [planejamento](../../specialists/sdd/mh-flora-sdd-discovery-briefing/input-schema.plan-briefing-round.json) identifica achados, pendências, evidências e prioridades. O [controle da rodada](../../tools/knowledge-lab/RoundSchedule.php) seleciona a próxima ação. Uma resposta de planejamento concluída pode levar a uma pergunta, a uma nova conferência ou à síntese.

| Indicador | Como interpretar |
| --- | --- |
| `coverageNotes`, `coverageWarnings` | Ocorrências da Flora e avisos de validação por número da fala. Consulte a lista local com `observacoes`. |
| `round` e `questions` | Rodada atual e perguntas de investigação, com dimensão, caminho e número da fala. Máximo de duas por dimensão em cada rodada, compartilhado entre os canais. A abertura espontânea, a oferta e a síntese ficam fora da contagem. |
| `progress`, `sources` | Achados parciais, lacunas, impactos e trechos de falas. Uma decisão pode continuar aberta mesmo com informação útil. |
| `scenario.steps` | Retrato atual do episódio. Cada trecho aponta para uma fala de Melvin. A numeração começa em 1 e inclui as falas de Flora. Uma correção pode substituir o retrato. |
| `scenario.probe`, `questions[].probe` | O primeiro campo sugere uma pergunta sobre uma lacuna e explica o impacto. O segundo registra a sugestão encaminhada a Flora quando o alvo foi escolhido. Conferir a pergunta efetiva em `history`, na posição indicada por `questions[].turn`. |
| `urgency`, `questions[].urgency` | Antecipação por impacto sugerida no planejamento e justificativa efetivamente enviada com a pergunta. O trecho e a fala indicam a origem. O impacto é a interpretação de Flora. |
| `coverage` | Situação por dimensão após o planejamento. `insufficient` indica lacuna necessária, `minimum` indica aprofundamento disponível, `sufficient` indica cobertura suficiente e `exempt` indica dispensa justificada. |
| `remaining`, `agenda` | Caminhos ainda elegíveis e próxima intervenção. A ordem da Flora orienta a seleção. O MadHive completa omissões do plano e distribui a atenção entre as dimensões. |
| `check` e `check.followUp` | Conferência geral e eventual conferência da decisão reaberta. Cada registro guarda a última fala lida em `turn` e o caminho reaberto em `reopened`. O caminho nulo indica que a conferência preservou a decisão. |
| `minimum`, `offered`, `selected` | Após atender as decisões necessárias, a pessoa pode detalhar tudo, escolher temas, concluir ou pausar. Uma decisão adiada permanece pendente. |
| `result` | O balanço conserva os achados suficientes, os valores observados, as dispensas e as pendências. `proposal` guarda separadamente a proposta da síntese para conferência. Comparar os dois antes de sugerir alterações nos cartões. |

Quando não há progresso na rodada, o MadHive pausa antes de repeti-la. Também pode pausar a pedido do cliente ou por resposta ambígua à oferta. Conferir `pauseReason` antes de retomar. Uma resposta adiada sai das perguntas elegíveis até aparecer nova evidência. Se só restarem dúvidas obrigatórias adiadas, a síntese é parcial. `minimum` indica a avaliação da entrevista, sem aprovar nem gravar um artefato.

## Como acompanhar pelo terminal

Usar a raiz do repositório, com a [aplicação PHP configurada](../../aplicacao/docs/index.md), chave do Laravel, banco de preferências acessível e Codex CLI autenticado. A execução usa o [ponto único do MadHive](../execucao-de-especialistas.md) em modo de leitura e as preferências de conversa do início da rodada.

```powershell
php tools/knowledge-lab/run.php iniciar
```

O comando `rodada <2-5>` prepara entrevistas independentes. Para uma sessão, use o identificador devolvido em `id` e a posição `step` disponível em `mostrar`. Uma execução deve respeitar o estado atual do ensaio.

| Estado `next` | Comando após conferir o resultado | Efeito |
| --- | --- | --- |
| `client` ou `discovery` | `php tools/knowledge-lab/run.php avancar <id> <step>` | Uma fala de quem estiver na vez. |
| `plan` | `php tools/knowledge-lab/run.php avancar <id> <step>` | Reavaliar a suficiência, verificar a próxima rodada e selecionar a intervenção. |
| `check` | `php tools/knowledge-lab/run.php avancar <id> <step>` | Conferir a função principal ou, após reabertura e nova evidência, a decisão em foco. |
| `pause` | `php tools/knowledge-lab/run.php retomar <id> <step>` | Liberar a agenda para a próxima intervenção, sem consumir uma chamada. |
| `assessment` | `php tools/knowledge-lab/run.php avaliar <id> <step>` | Um parecer do simulador. |
| `review` | `php tools/knowledge-lab/run.php parecer <id> <step>` | Uma consulta independente à Hexa. |
| Qualquer estado | `php tools/knowledge-lab/run.php mostrar <id>` | Consulta local do relatório, inclusive depois de encerrado. |
| Qualquer estado ativo | `php tools/knowledge-lab/run.php encerrar <id> <step>` | Interrompe a entrevista. Quando há pelo menos duas falas e a síntese ainda está pendente, permite avaliar o trecho. |

Para acompanhar as indicações de cobertura, execute `php tools/knowledge-lab/run.php observacoes [<id>]`. As observações permanecem no laboratório. As mudanças propostas exigem nova avaliação em ambiente isolado antes de qualquer alteração da Base de Conhecimento.

## Regressões dirigidas

Para iniciar uma transição isolada, use `php tools/knowledge-lab/run.php replanejar <caso> <vigente|candidata>`. Consulte o `id` e o `step` antes de avançar.

Para testar o replanejamento, a próxima pergunta ou a síntese, siga o [protocolo de evolução](evolucao-dos-especialistas.md). Para acompanhar uma candidata com o Tutor, siga a [aula da Flora com Abel](aula-flora.md). A [homologação](homologacao-flora.md) exige conferir a transcrição, as fontes e uma leitura independente da proposta.
