# Laboratório de entrevistas do Discovery

> [!IMPORTANT]
> O [Melvin](../../specialists/testing/mh-melvin-client-simulator/specialist.md) é um especialista permanente de testes do MadHive. A condução em [PHP CLI](../../tools/knowledge-lab/run.php) é provisória. Cada chamada depende de uma decisão do operador. A entrevista ocorre fora do chat, da fila da aplicação e do TLF.

![Melvin, o urso com seu pote de mel](../../specialists/testing/mh-melvin-client-simulator/profile.png)

**Melvin · Simulador de Cliente** representa quem consome o produto da colmeia. O urso vem buscar mel e o cliente vem buscar software. Essa identidade pertence ao catálogo do MadHive. Cada entrevista tem uma pessoa e uma necessidade próprias.

## Exploração livre

O [ensaio da estamparia](ensaio-estamparia.md) mostra as oito falas, o recorte proposto pelo Discovery, a avaliação do cliente e a análise da Hexa. A [primeira comparação](melvin-aberturas.md) verifica se Melvin percebe uma pergunta redundante ou prematura. A [segunda rodada](rodada-diversidade.md) varia os pedidos e investiga quando aprofundar a necessidade de operação sem internet.

Começar sem fornecer uma história. Na primeira fala, com memória e histórico vazios, o MadHive oferece a Melvin [cinco sugestões independentes](../../tools/knowledge-lab/Diversity.php) de atividade, perfil de cliente, origem da necessidade, ambiente de uso e familiaridade técnica. O especialista inventa o domínio, o produto, a dimensão do problema e as circunstâncias. A chave da entrevista permite reconstruir as sugestões. Duas entrevistas ainda podem compartilhar temas ou níveis de complexidade.

| Participante | O que recebe | O que entrega |
| --- | --- | --- |
| Melvin em `explore-client` | Chave, histórico público e suas notas privadas | Inventa uma pessoa física ou representante de uma organização, a necessidade e o contexto. Entrega uma fala por vez e guarda novos fatos para preservar coerência. |
| Flora, leitura de evidências | Fala atual, pergunta anterior, descrições curtas dos ramos e fatos já identificados em cada canal | Mudanças sustentadas por um trecho da fala. É um trabalho separado, sem acesso à sessão da entrevista. |
| Flora, planejamento da rodada | Conversa pública, cartões aplicáveis, lacunas, última pergunta e condições do caso | Atualiza o que a pessoa esclareceu, identifica as lacunas de maior consequência e pode emitir uma [observação de cobertura](cobertura-da-entrevista.md). |
| Flora, Discovery Briefing | Na abertura, objetivos globais e cartões aplicáveis. Na mesma sessão, recebe a resposta e o próximo objetivo | Uma pergunta, uma oferta de aprofundamento ou a síntese e proposta. |
| Melvin em `assess-interview` | Conversa, notas e motivo do encerramento | Avalia a experiência do cliente em uma chamada separada. Cada observação cita falas públicas e sugere o que melhorar ou preservar. |
| Hexa, por iniciativa do operador | Histórico público, parecer do cliente, recorte dos cartões, proposta, pendências e limite da rodada | Confere as críticas e distingue possíveis questões de condução, seleção e cobertura. Pode discordar e recomendar manter os cartões. |

O cliente pode desejar uma ferramenta pessoal, um sistema empresarial, uma integração ou a continuidade de um legado. O porte, a tecnologia e a complexidade são escolhas dele. O simulador fixa alguns fatos no começo e elabora os demais quando perguntado. Pode hesitar, discordar, corrigir ou desconhecer um detalhe. A ficha é construída durante a entrevista. Não existe gabarito prévio nesse modo.

A [separação entre conteúdo e condução](separacao-do-conhecimento.md) define as responsabilidades do catálogo, da Flora e do MadHive. O script usa o contrato de revisão do Discovery para ensaiar a [abertura](../discovery/abertura.md). O [percurso](../../definitions/investigations/discovery-briefing.json) seleciona oito objetivos e o tópico de reúso, que aproveita evidências espontâneas. O [leitor do repertório](../../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php) resolve apenas os tópicos globais solicitados. Um novo cartão no mesmo módulo fica fora da abertura até ser selecionado. Uma associação condicionada ou por canal exige o percurso correspondente.

### Entrevista iterativa

O [ensaio da recepção e do acervo](rodadas-flora.md) reúne as conversas, a distribuição das perguntas, as sínteses e as limitações encontradas.

O [ensaio com cenários de uso](cenarios-de-uso.md) examina a abertura e o fechamento dessas entrevistas. Flora reconstrói um episódio durante o planejamento já existente. O MadHive [confere a origem dos trechos](../../tools/knowledge-lab/UsageScenario.php) antes de avançar. Se uma citação falhar, o passo permanece disponível para nova tentativa.

> [!NOTE]
> O BigHeads vincula uma pausa à versão da especialista. Ao continuar um ensaio iterativo da Flora v3, v4 ou v5, o laboratório valida a identidade, o trabalho e a revisão e abre uma nova sessão com a Flora v6. Ela recebe as falas públicas e as decisões em andamento. A ficha privada de Melvin continua reservada. A próxima pergunta já planejada é mantida. As prioridades são recalculadas após a resposta. Essa reconstrução é exclusiva do fluxo por rodadas.

O modo padrão de `iniciar` e `rodada` é `iterativo`. Em cada resposta de Melvin, a leitura de evidências precede o [plano de Flora](../../specialists/sdd/mh-flora-sdd-discovery-briefing/input-schema.plan-briefing-round.json). O [MadHive distribui as perguntas](../../tools/knowledge-lab/RoundSchedule.php) seguindo o [roteiro de rodadas](../discovery/abertura.md#entrevista-por-rodadas). Cada avanço executa no máximo uma chamada. Uma pergunta e sua resposta normalmente envolvem quatro chamadas, incluindo as duas leituras internas.

| Indicador | Como interpretar |
| --- | --- |
| `coverageNotes`, `coverageWarnings` | Ocorrências da Flora e avisos de validação por número da fala. Consulte a [caixa local](cobertura-da-entrevista.md#caixa-local-do-laboratório) com `observacoes`. O parecer independente de uma ocorrência é solicitado com `triar`. |
| `round` e `questions` | Rodada atual e perguntas de investigação, com dimensão, caminho e número da fala. Máximo de duas por dimensão em cada rodada, compartilhado entre os canais. A abertura espontânea, a oferta e a síntese ficam fora da contagem. |
| `progress`, `sources` | Achados parciais, lacunas, impactos e trechos de falas. Uma decisão pode continuar aberta mesmo com informação útil. Para os valores tipados dos canais, conferir também a evidência literal em `timeline`. |
| `scenario.steps` | Retrato atual do episódio. Cada trecho aponta para uma fala de Melvin. A numeração começa em 1 e inclui as falas de Flora. Uma correção pode substituir o retrato. |
| `scenario.probe`, `questions[].probe` | O primeiro campo sugere uma pergunta sobre uma lacuna e explica o impacto. O segundo registra a sugestão encaminhada a Flora quando o alvo foi escolhido. Conferir a pergunta efetiva em `history`, na posição indicada por `questions[].turn`. |
| `urgency`, `questions[].urgency` | [Antecipação por impacto](prioridade-flora.md) sugerida no planejamento e justificativa efetivamente enviada com a pergunta. O trecho e a fala indicam a origem. O impacto é a interpretação de Flora. |
| `coverage` | Situação por dimensão após o planejamento. `insufficient` indica lacuna necessária, `minimum` indica aprofundamento disponível, `sufficient` indica cobertura suficiente e `exempt` indica dispensa justificada. |
| `remaining`, `agenda` | Caminhos ainda elegíveis e próxima intervenção. A ordem da Flora orienta a seleção. O MadHive completa omissões do plano e distribui a atenção entre as dimensões. |
| `check` e `check.followUp` | Conferência geral e eventual conferência da decisão reaberta. Cada registro guarda a última fala lida em `turn` e o caminho reaberto em `reopened`. O caminho nulo indica que a conferência preservou a decisão. |
| `minimum`, `offered`, `selected` | Após atender as decisões necessárias, a pessoa pode detalhar tudo, escolher temas, concluir ou pausar. Uma decisão adiada permanece pendente. |
| `result` | O balanço conserva os achados suficientes, os valores observados, as dispensas e as pendências. `proposal` guarda separadamente a proposta da síntese para conferência. Comparar os dois antes de sugerir alterações nos cartões. |

Quando restam apenas detalhes por canal ou a entrevista está pronta para a oferta ou síntese, o MadHive pede à Flora que confira a função principal. Ela pode reabrir um tópico global obrigatório se uma ambiguidade mudar a primeira entrega. A reabertura exige lacuna e impacto e conserva os achados e as fontes anteriores.

Se a decisão reaberta voltar a ser considerada suficiente com evidência de uma fala posterior, o MadHive permite **uma única conferência adicional**, restrita a ela. A [reprodução da coleta](suficiencia-flora.md) mostra como distinguir uma pergunta respondida de uma decisão completa. As duas conferências usam `plan-briefing-round` com `signal` igual a `check`. A primeira usa `focus` nulo e a segunda indica o caminho. Uma conferência interna não consome pergunta do cliente. As perguntas decorrentes contam normalmente. Respeitar pedidos de pausa ou conclusão e decisões adiadas.

Quando não há progresso na rodada, o MadHive pausa antes de repeti-la. Também pode pausar a pedido do cliente ou por resposta ambígua à oferta. Conferir `pauseReason` antes de retomar. Uma resposta adiada sai das perguntas elegíveis até aparecer nova evidência. Se só restarem dúvidas obrigatórias adiadas, a síntese é parcial. `minimum` indica a avaliação da entrevista, sem aprovar nem gravar um artefato.

Para testar o mesmo cliente, usar `php tools/knowledge-lab/run.php repetir <id>` com um ensaio `livre`, `progressivo` ou `iterativo` encerrado e avaliado por Melvin. O novo ID começa no passo 1 com a fala inicial idêntica. A semente e a ficha acumulada continuam privadas de Melvin. Flora refaz a investigação sem acesso às perguntas ou conclusões antigas. O simulador pode completar detalhes que nunca haviam sido perguntados, portanto não há garantia de reprodução literal das respostas seguintes.

Para testar se a pergunta basta para obter uma decisão, usar `php tools/knowledge-lab/run.php continuidade retomada vigente restrito` ou trocar `vigente` por `candidata`. Essa opção só se aplica à [expedição](expedicao.md). Cada `avancar <id> <passo>` executa uma chamada. No turno do cliente, Melvin usa `simulate-client` com uma ficha fixa e responde apenas ao que foi perguntado. A ficha e os identificadores de fatos informados por ele ficam na sessão privada. Confira as falas antes de prosseguir. A validação dos identificadores não garante que o texto respeitou o alcance da pergunta.

Para comparar uma alteração de instrução em casos fixos, use [os ensaios de replanejamento](replanejamento.md#como-repetir). O comando `replanejar` prepara um único ponto da entrevista. A variante candidata aplica a orientação experimental no primeiro planejamento após a resposta fixa e, no ensaio de encerramento, na síntese. O catálogo, as instruções publicadas e as outras entrevistas permanecem intactos.

Para testar uma hipótese contra todos os compromissos da Flora e registrar a decisão de cada repetição, usar o [protocolo de evolução dos especialistas](evolucao-dos-especialistas.md). A suíte cobre [a pergunta entregue ao cliente](prioridade-da-operacao.md) e [a coerência da síntese](decisoes-parciais.md). Entre objetivos, usar `php tools/knowledge-lab/training.php revalidar candidata` ou `revalidar vigente` e avançar as repetições reservadas.

### Entrevistas pareadas

Para observar o efeito acumulado de uma orientação, criar uma abertura com Melvin, extrair os primeiros fatos e separar duas cópias antes do primeiro planejamento.

```sh
php tools/knowledge-lab/run.php iniciar iterativo
php tools/knowledge-lab/run.php avancar <abertura> 0
php tools/knowledge-lab/run.php avancar <abertura> 1
php tools/knowledge-lab/run.php parear <abertura>
php tools/knowledge-lab/run.php avancar <vigente> 2
php tools/knowledge-lab/run.php avancar <candidata> 2
```

A abertura original permanece no passo 2. Repetir `avancar` em cada cópia com o passo retornado, conferindo pausas e a próxima ação. As duas partem da mesma fala, memória privada do cliente, extração e preferências. A candidata recebe a hipótese em todos os planejamentos com sinal `plan`. Ao consolidar, recebe também a orientação para compatibilizar o estado de cobertura com a proposta, inclusive em uma sessão retomada. A conferência, as perguntas e o cliente usam as instruções habituais. As falas posteriores podem divergir. Avaliar cada proposta com as próprias evidências, sem exigir que ambas especifiquem o mesmo produto.

### Seleção progressiva

O [ensaio da recepção de um centro cultural](recepcao-progressiva.md) mostra a sequência das falas, os cartões selecionados e a revisão da síntese com a Hexa.

Nos modos `progressivo` e `iterativo`, depois de cada fala de Melvin há uma execução adicional de Flora para [extrair evidências](../../specialists/sdd/mh-flora-sdd-discovery-briefing/input-schema.extract-briefing-evidence.json). O MadHive [recalcula cada canal](../../tools/knowledge-lab/ChannelSelection.php) antes da próxima intervenção. Os ramos atuais são acesso humano, texto dirigido a pessoas e comunicação entre sistemas. Um script pode entregar um relatório em português sem permitir acesso direto de pessoas.

Depois da primeira fala, `opening` contextualiza a entrega para evitar que uma referência à rotina atual abra um ramo de investigação indevido. Nas perguntas de canal, `focus` identifica o caminho que motivou a pergunta. Uma resposta sobre o painel que já existe pode explicar como conferir um resultado. Para abrir outro canal é preciso identificar o que se pretende criar ou mudar nele. O MadHive segue exigindo que a evidência literal de cada alteração esteja na fala atual.

Para comparar custo e condução com a abertura só de tópicos globais, usar `iniciar livre` ou `rodada 5 livre`. Esse modo mantém a retomada por texto e dispensa a chamada de extração. Ensaios salvos continuam no modo de origem.

| Campo do relatório | Como interpretar |
| --- | --- |
| `timeline[].turn` e `delta` | Número da fala pública e mudanças atribuídas a ela, com um trecho literal por canal. O silêncio conserva as decisões anteriores. |
| `selection` | Resultado do [percurso](../repertorios/investigacao.md#percurso-executável-de-estoque) por canal. Uma pergunta candidata só deve ser feita se a resposta alterar a entrega. |
| `sent` e `removed` | Caminhos a enviar ou retirar na próxima intervenção. Abertura inclui também os objetivos globais. Um canal removido perde suas decisões ativas. O histórico continua disponível. |
| `clarify` e `conflicts` | Condições ainda desconhecidas e incompatibilidades a esclarecer. Por exemplo, vários idiomas na estreia e suporte multilíngue dispensado. |
| `result.rawProposal` | Decisões produzidas pela Flora na síntese por rodadas, antes da conciliação. Reservadas à inspeção do laboratório. |
| `result.proposal`, `result.partials` | Proposta conciliada com a cobertura e partes documentadas das decisões ainda abertas ou adiadas. [Como interpretar uma decisão parcial](decisoes-parciais.md). |
| `result.observed`, `changes` e `pending` | Respostas aproveitadas sem repetir uma pergunta, proposta da entrevista e destinos ativos ainda sem resposta. Ramo dispensado ou aguardando aplicabilidade fica fora das pendências. |

> [!IMPORTANT]
> O trecho literal permite conferir a origem da interpretação. O significado ainda exige revisão. Se a leitura atribuir algo que o cliente não disse, interromper o ensaio antes da próxima pergunta e registrar a falha. A seleção e os valores observados ficam na simulação e não constituem aprovação de um Briefing.

## Como acompanhar pelo terminal

Usar a raiz do repositório, com a [aplicação PHP configurada](../../aplicacao/docs/index.md), chave do Laravel, banco de preferências acessível e Codex CLI autenticado. A execução usa o [ponto único do MadHive](../execucao-de-especialistas.md) em modo de leitura e as preferências de conversa do início da rodada.

```powershell
php tools/knowledge-lab/run.php iniciar
```

Para preparar de duas a cinco entrevistas independentes, usar `php tools/knowledge-lab/run.php rodada 5`. O comando distribui as sugestões sem repetir opções de um eixo enquanto houver alternativas e equilibra pessoas físicas e representantes de organizações. Ele devolve um ID por letra, sem chamar o modelo. Conferir cada fala antes de avançar a entrevista correspondente.

Para inspecionar apenas a [seleção de cartões em um ERP](../repertorios/investigacao.md#percurso-executável-de-estoque), usar `php tools/knowledge-lab/run.php investigar estoque`. Essa operação dispensa o modelo.

Guardar o `id` retornado e consultar o novo `step` antes de cada operação. Para uma sessão curta, usar `iniciar progressivo 4`. Apenas os modos históricos `progressivo` e `livre` aceitam um teto global de 1 a 10 intervenções de Flora, incluindo a síntese. O padrão desses modos é 10.

| Estado `next` | Comando após conferir o resultado | Efeito |
| --- | --- | --- |
| `client` ou `discovery` | `php tools/knowledge-lab/run.php avancar <id> <step>` | Uma fala de quem estiver na vez. |
| `evidence` | `php tools/knowledge-lab/run.php avancar <id> <step>` | Leitura da última resposta. Conferir o novo registro em `timeline` antes de avançar. |
| `plan` | `php tools/knowledge-lab/run.php avancar <id> <step>` | Reavaliar a suficiência, verificar a próxima rodada e selecionar a intervenção. |
| `check` | `php tools/knowledge-lab/run.php avancar <id> <step>` | Conferir a função principal ou, após reabertura e nova evidência, a decisão em foco. |
| `pause` | `php tools/knowledge-lab/run.php retomar <id> <step>` | Liberar a agenda para a próxima intervenção, sem consumir uma chamada. |
| `assessment` | `php tools/knowledge-lab/run.php avaliar <id> <step>` | Um parecer do simulador. |
| `review` | `php tools/knowledge-lab/run.php parecer <id> <step>` | Uma consulta independente à Hexa. |
| Qualquer estado | `php tools/knowledge-lab/run.php mostrar <id>` | Consulta local do relatório, inclusive depois de encerrado. |
| Qualquer estado ativo | `php tools/knowledge-lab/run.php encerrar <id> <step>` | Interrompe a entrevista. Após a primeira intervenção do Discovery em modo livre ainda é possível avaliar o trecho. Usar novamente para dispensar a avaliação. |

> [!WARNING]
> `avancar`, `avaliar`, `parecer` e `comparar` usam o Codex real e podem consumir tokens, inclusive com o transporte web simulado. O script não repete uma chamada automaticamente. Se houver uma falha de transporte, conferir a última pausa antes de decidir repetir. Uma chamada interrompida pode já ter sido processada pelo provedor.

### Comparação de duas a cinco entrevistas

Depois de conferir os pareceres de Melvin em entrevistas com a mesma abertura global, usar `php tools/knowledge-lab/run.php comparar <id1> <id2> [<id3> <id4> <id5>]`. A ordem dos IDs define as letras A a E e cada fala é contada desde 1. A [comparação](../../tools/knowledge-lab/BatchReview.php) envia à Hexa os critérios comuns uma vez, as falas públicas, decisões propostas, pendências, limites e avaliações. Cada caso progressivo acrescenta seu histórico de seleção e as fichas dos canais ainda ativos. Ficam de fora as notas privadas, as chaves de variação e as sessões.

É uma consulta independente com as preferências vigentes, sem exigir parecer individual da Hexa. O comando exibe o resultado sem modificar os ensaios. Se for executado novamente, fará outra chamada.

O estado local fica cifrado pela chave da aplicação em `aplicacao/storage/app/private/knowledge-lab/`, fora do Git e de `Work/`. O bloqueio por ensaio e a conferência do passo impedem avanços simultâneos ou repetidos sobre uma pausa concluída. Nenhuma operação grava um projeto, publica cartões ou altera o Briefing de origem. O cliente e a Hexa usam chamadas separadas da sessão do Discovery.

### Comparar versões de um cartão

O [ensaio de Qualidade](qualidade.md) isola uma decisão do Briefing. Escolha um dos [casos sintéticos](../../tools/knowledge-lab/fixtures/quality/cases.json) e abra duas sessões independentes. Guarde o ID e o passo de cada uma.

```powershell
php tools/knowledge-lab/run.php cartao coleta vigente
php tools/knowledge-lab/run.php cartao coleta revisada
```

O primeiro comando usa a definição corporativa. O segundo seleciona a segunda hipótese da [Hexa](../../tools/knowledge-lab/fixtures/quality/candidate.json). Use `candidata` para repetir a primeira. O [laboratório](../../tools/knowledge-lab/CandidateCatalog.php) confere a definição original, aplica a mudança em uma cópia temporária e valida o módulo e o catálogo. Depois de capturar a abertura, descarta a cópia. Se o original mudou, reavalie a hipótese com a Hexa antes de atualizar a referência.

1. Use `avancar <id> <step>` nas duas sessões, seguindo a tabela acima. Cada passo executa no máximo uma chamada. Melvin recebe a ficha do caso e reproduz a abertura. Flora recebe as falas públicas e o cartão. O ensaio dispensa a seleção de outros ramos e limita a investigação a três perguntas, com até duas por rodada.
2. Use `mostrar <id>` para consultar o passo. Em uma pausa, examine o motivo antes de usar `retomar <id> <step>`. É possível interromper com `encerrar <id> <step>`. Uma interrupção sem resultado fica fora da comparação.
3. Quando ambas tiverem resultado em `ended`, use `php tools/knowledge-lab/run.php confrontar <id-vigente> <id-candidata>`. A comparação local exige o mesmo caso, ficha, preferências e limite. Ela mostra as conferências, critérios, falas, decisões e pendências, sem nova chamada ao modelo. Se o limite interromper a entrevista, consulte em `progress` o que foi esclarecido, a lacuna e o impacto. Os identificadores de revisão incluem a abertura do ensaio.

> [!IMPORTANT]
> Confira a proposta contra as falas e a ficha de teste. Atingir `minimum` em um cartão isolado indica que Flora considerou a evidência suficiente naquele recorte. A comparação não atribui nota, aprova ou publica mudanças.

## Como interpretar o parecer

1. Conferir as falas indicadas, numeradas a partir de 1, incluindo ambas as partes. O código verifica se elas existem e se os números se repetem em um apontamento. Cabe ao operador verificar se o trecho sustenta a crítica e se a resposta é coerente.
2. Separar perguntas repetidas sem ganho, indução ou falta de clareza, pistas ignoradas, eficiência e acertos. Um pedido de confirmação pode ser necessário. A avaliação pode terminar sem apontamentos.
3. Antes de chamar a Hexa, conferir se o parecer se limita à conversa. O script separa os campos privados, mas um texto gerado pode repetir parte deles. Usar somente material sintético. A Hexa recebe uma consulta sem autorização para alteração ou publicação.
4. Conservar como teste de regressão os problemas que valer a pena repetir. Avaliar com variações e contraprovas antes de sugerir mudanças na [base corporativa](cobertura-da-entrevista.md).

## Regressões dirigidas

`iniciar calculadora-idiomas` e `iniciar erp-acessos` reproduzem [cenários fixos](../../tools/knowledge-lab/cases/) sobre exemplos de Briefing. Testam, respectivamente, a preservação do terminal ao rever idiomas da janela e a preservação da API ao rever a autenticação da leitura direta.

O trabalho `simulate-client` recebe a abertura e os fatos roteirizados. O gabarito permanece no controlador. O script valida a proposta pelo serviço de revisão, aplica as diferenças em memória, confere valores e tipos e sinaliza qualquer alteração extra. Nesses casos, `passed` indica o resultado da comparação e a etapa seguinte pode ser a consulta à Hexa. O gabarito não avalia o mérito da condução, que continua sujeito à revisão do operador.
