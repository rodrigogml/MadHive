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

## Cartão 28 — Responsabilidades e limites entre partes do produto

O [cartão 28](../../definitions/cards/technology.architectural-boundaries.json) pertence à Constituição em [Contexto Técnico](../../definitions/navigation/technical-context.json). Depende do escopo funcional (8), das restrições técnicas (11) e dos princípios fundamentais (27). Os canais (3) e as integrações (13) ajudam a reconhecer necessidades de separação e reutilização.

Avalie o cartão quando definir quem controla uma informação ou decisão compartilhada afetar o funcionamento do produto, ou quando houver indícios de que uma capacidade precise funcionar, ser reutilizada, substituída ou evoluir de forma independente. Qualquer uma dessas condições torna o cartão obrigatório. Se a análise confirmar que a organização pode ficar inteiramente a cargo do Planejamento, registre `hasBoundaries: false` e omita a lista. Uma dúvida em aberto continua pendente.

| Decisão na calculadora financeira | Onde registrar |
| --- | --- |
| Com as mesmas entradas e critérios, os resultados devem coincidir em todas as interfaces. | Princípios fundamentais (27). |
| O processamento em lote deve calcular sem instalar ou abrir a interface gráfica. | Responsabilidades e limites (28). |
| Empacotar o cálculo como uma biblioteca compartilhada. | Planejamento, quando a escolha da solução estiver em aberto. |

O exemplo de modularidade do Sapient ajuda a identificar quem pode alterar um saldo ou confirmar uma operação. O de bibliotecas independentes orienta a investigação sobre reutilização. A existência de vários canais por si só deixa a organização interna em aberto. Evitar abstrações prematuras é uma orientação de desenvolvimento da software house.

## Cartão 29 — Garantias de diagnóstico das operações críticas

O [cartão 29](../../definitions/cards/operation.diagnostic-guarantees.json) pertence à Constituição em [Qualidade e Padrões](../../definitions/navigation/quality-standards.json). Depende do escopo (8), dos limites de privacidade (15) e das necessidades de acompanhamento (19), quando aplicáveis. É obrigatório se um resultado incerto comprometer uma decisão ou a retomada de uma operação, ou se o diagnóstico exigir que o produto distinga ou relacione ocorrências.

| Conhecimento sobre uma cobrança | Onde registrar |
| --- | --- |
| Comprovar quem solicitou a cobrança e quando. | [Auditoria (17)](../../definitions/cards/audit.operations.json). |
| O atendente precisa saber, durante o atendimento, que o pagamento está pendente. | [Observabilidade (19)](../../definitions/cards/operation.observability.json). |
| Uma tentativa sem resposta precisa ser distinguida de uma recusa. Uma confirmação tardia precisa ser associada à tentativa correta, preservando o sigilo dos dados. | Garantias de diagnóstico (29). |
| Escolher como registrar e correlacionar as tentativas. | Planejamento, respeitando as exigências já estabelecidas. |

> [!IMPORTANT]
> A dispensa de alertas ou de acompanhamento específico pelo cliente não dispensa a análise de um resultado incerto. Use `hasSpecificGuarantees: false` sem lista apenas quando tiver sido confirmado que os padrões gerais atendem ao produto. Uma dúvida pendente permanece em aberto.

O registro estruturado citado pelo Sapient exemplifica um mecanismo possível. A [estratégia de testes](roteiro-flora.md#testes), incluindo desenvolvimento orientado por testes e integração com sistemas reais, continua sob responsabilidade da software house. Retomar os padrões mínimos e as adaptações por projeto ao fim da Constituição ou na etapa posterior apropriada.

## Cartão 30 — Funcionamento essencial com recursos de interação indisponíveis

Nos exemplos de experiência de uso do Sapient, a composição por componentes reutilizáveis orienta a produção da software house. Uma necessidade específica de independência pode ser registrada no [cartão 28](../../definitions/cards/technology.architectural-boundaries.json). O [cartão 21](../../definitions/cards/interaction.accessibility.json) já preserva as barreiras, resultados e padrões de acessibilidade conhecidos. O padrão mínimo corporativo ainda será definido separadamente.

O [cartão 30](../../definitions/cards/interaction.essential-capabilities.json) aplica a ideia de melhoria progressiva à Constituição em [Interfaces e Canais](../../definitions/navigation/interfaces-channels.json). É obrigatório quando uma limitação relevante puder comprometer uma atividade em ambiente contemplado pelo produto ou houver exigência específica de continuidade ou interrupção. A existência de uma interface web, por si só, deixa em aberto a necessidade de uso sem JavaScript.

Reutilize o canal e o nome da interface do cartão 7. Considere o escopo (8), as restrições técnicas (11) e as necessidades de acessibilidade (21) quando aplicáveis. Cada linha descreve o resultado mínimo em uma condição de uso. O [cartão 6](../../definitions/cards/interaction.channel-connectivity.json) mantém a classificação de conectividade.

| Condição | Compromisso do produto |
| --- | --- |
| Coletor sem câmera | Identificar o item e registrar a contagem. A leitura automática pode ficar indisponível. |
| Expedição sem impressora de etiquetas | Preservar a conferência e indicar a pendência. A liberação dos volumes permanece bloqueada. |

Uma parada obrigatória também resolve a definição quando estiver claro até onde se pode avançar e o que deve ser preservado. A Especificação detalha o fluxo e o Planejamento escolhe o mecanismo.

## Cartão 31 — Consistência de conceitos e regras entre interfaces

O [cartão 31](../../definitions/cards/interaction.cross-interface-consistency.json) pertence à Constituição em [Interfaces e Canais](../../definitions/navigation/interfaces-channels.json). Depende das interfaces (7), do escopo funcional (8) e dos princípios fundamentais (27). É obrigatório quando duas ou mais interfaces compartilham um conceito, informação, estado ou operação cujo significado ou efeito precisa permanecer coerente. Dois portais web podem atender a essa condição.

Registre uma única regra por conceito, com as condições de comparação e uma lista das interfaces envolvidas. Reutilize o canal e o nome do cartão 7. Detalhe as representações específicas e as variações admitidas quando relevantes. O formato exige ao menos duas entradas e rejeita duplicatas integrais. O critério de suficiência exige pares distintos de canal e nome, inclusive quando os textos de apresentação diferem.

Por exemplo, uma cobrança pode aparecer como “Em análise” no portal e “Aguardando confirmação” no painel financeiro. Ambos precisam distinguir pendência, recusa e pagamento. A consulta ao provedor pode continuar restrita ao painel. A regra comum preserva o significado e as diferenças de permissão.

## Cartão 32 — Interação adaptativa por interface

O [cartão 32](../../definitions/cards/interaction.adaptive-interaction.json) pertence à Constituição em [Interfaces e Canais](../../definitions/navigation/interfaces-channels.json). Depende da identificação das interfaces (7), da cobertura (5) e do escopo funcional (8). É obrigatório quando houver uso direto por pessoas, inclusive em uma única configuração fixa ou apenas para exibir informações ao público. Interfaces exclusivas de automação e ambientes fora do escopo ficam de fora.

Registre uma linha por contexto de uso com comportamento distinto. Um tablet pode ser usado por toque, com teclado ou em tela dividida. Esclareça quais atividades precisam ser possíveis em cada configuração e o que deve permanecer ao mudar de uma para outra. Uma tela fixa pode dispensar o campo de continuidade. A indisponibilidade de um recurso pertence ao cartão 30 e a equivalência de significado entre interfaces ao 31.

A [enumeração de métodos de entrada](../../definitions/enumerations/interaction.input-methods.json) é extensível e compartilhada. Para reutilizá-la em uma lista, declare `"items": { "type": "string", "openEnum": "interaction.input-methods" }`. Uma bancada que combine leitor e pedal pode registrar `["scanner", {"other": "Pedal industrial"}]`. A descrição do comportamento deve esclarecer a função de cada método. O projeto deve continuar compreensível sem consultar o catálogo da empresa.

**Sem entrada do usuário** (`inputs: ["none"]`) significa que aquela interface, naquele contexto, apenas apresenta informações. Por exemplo, o painel de chamadas mantém o canal `web` e preserva a senha e o histórico ao girar a tela. O atendente usa teclado e mouse no painel de atendimento. Os comandos ficam registrados na linha dessa segunda interface. No cartão 3, o valor `none` no eixo de canais tem outro significado, a ausência de interação externa do produto.

O campo `inputs` exige uma lista preenchida. Quando falta saber se o público poderá usar a tela por toque, mantenha a definição pendente. O critério de suficiência exige que `none` apareça sozinho na linha, inclusive quando os demais métodos forem personalizados.

## Cartão 33 — Identidade visual da marca

O exemplo do Sapient sobre padrões de interface motivou o [cartão 33](../../definitions/cards/interaction.visual-identity.json) no **Briefing**, em [Interfaces e Canais](../../definitions/navigation/interfaces-channels.json). Ele depende dos canais (3) e do escopo funcional (8). Aplica-se a interfaces gráficas, a materiais visuais produzidos pelo sistema e a pedidos explícitos de uso da marca. Um serviço que só emite documentos com o logotipo da empresa também pode precisar desse levantamento.

A sondagem é preliminar. Informe ao cliente que pode seguir sem enviar documentos ou definir a marca. Se o manual existir e estiver com o marketing, registre o manual e o envio posterior. Se ainda não houver identidade visual, registre a possibilidade de criação. Se o cliente preferir adiar a conversa inteira, preserve essa decisão nas observações. A falta de um arquivo, por si só, nada diz sobre a existência da marca.

Na criação ou adaptação da identidade visual, retome o levantamento com o cliente e solicite apenas o material que ainda faltar. Na validação visual do produto, apresente a aplicação da marca para conferência e ajustes. O cartão orienta essa conversa. A retomada automática e o [recebimento dos originais](../artefatos.md#originais-fornecidos-pelo-cliente) ficam para a implementação dos artefatos e do fluxo de trabalho.

Componentes, espaçamentos, dimensões, iconografia e navegação partem dos padrões da software house. A especificação visual tratará da aplicação da marca e das adaptações necessárias. As convenções de terminal também ficam para a especialização da interface correspondente.

## Cartão 34 — Garantias de segurança do produto

O [cartão 34](../../definitions/cards/security.product-guarantees.json) pertence à Constituição em [Qualidade e Padrões](../../definitions/navigation/quality-standards.json). Depende do escopo funcional (8), da privacidade (15), do controle de acesso (16) e da conformidade (18), quando aplicáveis. Investigue a reutilização de decisões que podem ter perdido a validade, os efeitos indevidos entre contextos e as exigências específicas de segurança.

Por exemplo, o gerente pode editar um pagamento pelo [cartão 16](../../definitions/cards/access.control.json). Se o produto exigir que a troca do favorecido invalide a aprovação, essa garantia cabe ao 34. O cartão 17 esclarece o que deve ser possível comprovar depois da edição. O 29 esclarece o que deve ser possível diagnosticar se a operação for interrompida.

Registre o alcance, o efeito a impedir e a garantia verificável. Preserve as referências exigidas e as exceções justificadas. O Sapient usa o OWASP Top 10 como exemplo. Sua menção na fonte, por si só, não cria uma exigência do produto. A ausência confirmada de garantias adicionais mantém os padrões gerais de segurança. Uma dúvida em aberto continua pendente.

## Cartão 35 — Política padrão de autorização

O [cartão 35](../../definitions/cards/access.default-policy.json) pertence à Constituição em [Qualidade e Padrões](../../definitions/navigation/quality-standards.json). Depende do [controle de acesso (16)](../../definitions/cards/access.control.json) e das [exigências de conformidade (18)](../../definitions/cards/compliance.requirements.json). O 16 descreve quem pode realizar quais atividades, em que contexto e com qual exigência de identificação. O 35 estabelece a decisão a aplicar **quando a avaliação das regras termina e nenhuma delas cobre a solicitação**.

As opções são negar por padrão (*deny by default*) e permitir por padrão (*allow by default*). Se o produto adotar políticas distintas por área, delimite cada alcance. Uma permissão pública expressa já resolve o acesso que ela cobre. A ausência de login, isoladamente, não determina a política nem a aplicabilidade. Um site inteiramente público sem decisões de autorização pode dispensar o cartão.

Sem uma definição suficiente, explique as consequências ao usuário em termos do produto e apresente uma recomendação fundamentada para ele decidir. A [orientação da OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html#deny-by-default) favorece negar por padrão, pois uma nova operação não contemplada permanece bloqueada. A recomendação não preenche o cartão. Se o [modelo escolhido](rascunhos-de-respostas.md#modelo-escolhido-na-criação-do-projeto) trouxer uma política aplicável, suficiente e compatível com as demais decisões, preserve-a sem repetir a pergunta, seja qual for a opção.

Uma dúvida na entrevista permanece pendente. Uma falha técnica ao avaliar permissões e um conflito entre regras são situações distintas da ausência de regra aplicável. O cartão documenta uma decisão do produto, sem alterar as permissões do MadHive.

## Minimização de dados — adiada para a Especificação

O último exemplo de segurança do Sapient (`SKILL.md`, linha 197) orienta limitar a coleta e a persistência ao necessário. A finalidade e o destino do mesmo tipo de arquivo podem variar entre funcionalidades. O [rascunho para a fase 3](../especificacao/minimizacao-de-dados.md) conserva os critérios, os exemplos e o formato proposto para revisão. A Flora pode aproveitar restrições já informadas durante o Discovery, sem abrir uma investigação geral sobre cada dado.

## Princípios de processo — fora da entrevista

Os dois últimos exemplos da skill (`SKILL.md`, linhas 199–202) tratam de como a equipe produz e revisa código. Ambos ficam fora dos cartões do Discovery.

| Exemplo | Encaminhamento |
| --- | --- |
| Código legível e comentários que expliquem decisões | Orientação para quem desenvolve e revisa. O [cartão 23](../../definitions/cards/product.documentation.json) já registra a documentação a entregar quando houver um destinatário e uma finalidade, inclusive para manutenção pelo cliente. |
| Alterações pequenas e focadas para facilitar a revisão | Prática do fluxo de desenvolvimento. Se o sistema em construção oferecer revisão de alterações como funcionalidade, seu comportamento entra na Especificação dessa funcionalidade. |

## Governança da Constituição — análise de cobertura

A seção de governança do Sapient (`SKILL.md`, §3.1) pede regras de alteração, versionamento e tratamento de exceções. O modelo (`templates/constitution.md`, linhas 33–37) reserva um texto para essas regras e um rodapé para versão, adoção e última alteração. A recomendação é manter a exceção junto à regra que ela modifica e reservar o procedimento de revisão para a gestão do artefato. Um cartão geral repetiria decisões já disponíveis.

| Cartão | O que a resposta já permite estabelecer |
| --- | --- |
| [11 — Restrições técnicas](../../definitions/cards/constraints.technical.json) | A abrangência e a aplicação delimitam onde vale a exigência ou proibição. A exceção identifica quando se admite um tratamento diferente dentro desse alcance. |
| [27 — Princípios fundamentais](../../definitions/cards/vision.product-principles.json) | A força do princípio distingue obrigação de recomendação. A exceção descreve o caso particular e o tratamento admitido. A justificativa do princípio explica o compromisso geral. |
| [28 — Responsabilidades e limites](../../definitions/cards/technology.architectural-boundaries.json) | Uma exceção pode transferir apenas parte de uma responsabilidade. A administração pode registrar pagamentos manuais autorizados, enquanto a confirmação continua exclusiva da área de Pagamentos. |
| [34 — Garantias de segurança](../../definitions/cards/security.product-guarantees.json) | O risco e a garantia identificam o efeito a impedir. O critério de suficiência pede a circunstância da exceção, a justificativa e a proteção que precisa permanecer. |

Nos quatro cartões, `exceptions` é um texto opcional por regra. O formato rejeita texto vazio, mas aceita “em casos especiais”. A resposta só é suficiente quando permite decidir **quando a exceção se aplica, o que permite e quais limites permanecem válidos**. Inclua a justificativa quando for necessária para interpretar a exceção. No cartão 34, toda exceção exige justificativa e deve preservar uma proteção explícita.

Se o campo estiver ausente, siga a regra com a força e o alcance definidos. Evite exigir uma negativa do cliente para cada item. Se uma ressalva conhecida ainda puder mudar a interpretação, mantenha a questão pendente.

### Aplicar uma regra ou propor uma mudança

- **Caso previsto.** No exemplo do cartão 27, uma renegociação formalizada permite alterar o preço contratado, preservando o histórico. A situação já está contemplada na Constituição.
- **Limite de aplicação.** A instalação inicial fica fora da regra sobre atualizações do cartão 11. Durante uma atualização, só a troca do driver da impressora pode exigir privilégios de administrador. Essa etapa é uma exceção.
- **Alteração combinada.** No cartão 34, a edição de um pagamento aprovado exige nova aprovação. Corrigir apenas a observação interna preserva a aprovação. Mudar também o valor ou o favorecido faz valer a regra geral.
- **Mudança proposta.** Permitir a troca do favorecido sem nova aprovação contraria a garantia do exemplo do cartão 34. Preserve a decisão vigente, exponha a divergência e o impacto, recomende uma alternativa e aguarde a decisão do usuário antes de alterar uma [resposta explícita](rascunhos-de-respostas.md#origem-única-da-resposta). A síntese deve apontar os artefatos afetados.
- **Funcionalidade do produto.** Se o software permitir que um gerente solicite, aprove e acompanhe dispensas, o [escopo funcional](../../definitions/cards/scope.functional-scope.json) identifica essa capacidade. A Especificação detalha as operações, os acessos e as evidências necessárias.

O futuro fluxo de revisão deve tratar aprovação de emendas, histórico, versão, datas e análise de impacto (`SKILL.md`, §§2.3, 4 e 5). A numeração do artefato é independente da versão dos cartões. A atualização do documento não exige transformar esses metadados em perguntas ao cliente.

## Resultado da auditoria

A [auditoria de cobertura da Constituição](auditoria-cobertura-constituicao.md) mapeia os nove cartões da fase, os exemplos da skill e os campos do modelo de saída. As revisões dos cartões 28 e 32 foram concluídas. O próximo passo é definir como as respostas e os caminhos de navegação do projeto sustentam a síntese das duas fases, inclusive quando uma nova informação reabre uma decisão.
