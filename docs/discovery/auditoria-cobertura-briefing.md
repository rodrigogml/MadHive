# Auditoria de cobertura do Briefing

> [!IMPORTANT]
> As oito dimensões da entrevista têm correspondência na árvore. O cartão 26 cobre a **proposta de valor** exigida na primeira seção do template do Sapient. A equivalência da síntese ainda depende de preservar o que o cliente declarou, as inferências e as pendências junto às respostas.

> [!NOTE]
> **Item 1.1 concluído.** A [navegação de Atores principais](../../definitions/navigation/users.json) agora exige o cartão 2 quando há interação direta com pessoas ou sistemas externos. O [roteiro](roteiro-flora.md#cartão-2--atores-principais) detalha os casos. Com essa mudança, nove cartões do Briefing são sempre obrigatórios e quinze têm condições.
>
> **Item 1.2 concluído.** A [árvore de Interfaces e Canais](../../definitions/navigation/interfaces-channels.json) identifica as interfaces no cartão 7 antes de cruzá-las com os papéis, a cobertura e a conectividade nos cartões 4, 5 e 6. O [exemplo dos dois portais](roteiro-flora.md#exemplo-de-leitura-conjunta) mostra a distinção no mesmo navegador.
>
> **Item 1.3 concluído.** O [cartão 8](../../definitions/cards/scope.functional-scope.json) distingue **Entrega posterior confirmada** de **Previsão futura**. O [roteiro](roteiro-flora.md#cartão-8--escopo-funcional-do-produto) exemplifica as cinco classificações e o caso em que o cliente adiou a decisão.
>
> **Item 1.4 concluído.** O [cartão 12](../../definitions/cards/technology.resources.json) admite a ausência confirmada de recursos indicados mesmo quando há uma proibição. O [roteiro](roteiro-flora.md#cartão-12--recursos-tecnológicos-do-sistema) explica como preservar a restrição na síntese para o [cartão 11](../../definitions/cards/constraints.technical.json) na Constituição.
>
> **Item 1.5 concluído.** A [navegação do cartão 16](../../definitions/navigation/quality-standards.json) distingue acessos das entregas previstas de hipóteses sem regra definida. O [roteiro](roteiro-flora.md#cartão-16--controle-de-acesso-e-autenticação) mostra quando preservar uma regra condicional e quando manter uma decisão pendente.
>
> **Item 2 concluído.** O [cartão 26](../../definitions/cards/vision.value-proposition.json) completa a cobertura da seção 1 do template. Depende apenas do cartão 1. O [roteiro](roteiro-flora.md#cartão-26--proposta-de-valor-do-produto) mostra como uma única fala pode esclarecer ambos. As diferenças por interface e as entregas posteriores confirmadas foram tratadas nos itens 1.2 e 1.3.
>
> O catálogo passou a ter 26 cartões v1, com 25 no Briefing e um na Constituição. No Briefing, dez são sempre obrigatórios e quinze têm condições de aplicabilidade. Antes do item 3 da [ordem de revisão](#ordem-sugerida-de-revisão), vamos [examinar a segunda skill de Discovery](analise-constituicao.md). O contrato de respostas e de síntese deverá contemplar ambas as fases.
>
> A análise abaixo preserva o retrato anterior às correções.

## Recorte e método

- **MadHive** no commit `18720432f6b80cf3163705e494f34032a025250b`. A análise cruzou fases, condições, dependências e instruções da [navegação](../../definitions/navigation) com o objetivo, a suficiência, o formato de resposta e os exemplos dos [25 cartões v1](../../definitions/cards/). A numeração segue o [roteiro da Flora](roteiro-flora.md) e serve para localizar os cartões. Ela não impõe ordem à entrevista.
- **Sapient** no commit `a0fe9c4fde09a7283f84a62d618bf4cae503e180`, diretório `skills/dev-pipeline/1-discovery-briefing/`. A comparação usa `SKILL.md` para comportamento e síntese, `references/discovery-guide.md` para a entrevista e `references/briefing-template.md` para o documento esperado. As linhas abaixo referem-se a essa revisão.
- **Critério de cobertura** — Para cada informação pedida, verifiquei se o cartão exige o conhecimento, se uma resposta fiel cabe no formato e se a navegação permite chegar a ela. Depois fiz o caminho inverso, de cada campo do documento até sua fonte. Um texto livre capaz de acomodar uma informação não garante que ela será investigada.
- **Limite da análise** — Esta auditoria compara definições, exemplos e código. Não houve entrevista com um modelo, mudança das instruções da Flora nem geração de artefato de projeto. As recomendações abaixo aguardam decisão.

### O que a validação comprovou

A partir de `aplicacao/`, `php artisan knowledge:validate --json` validou a árvore. O recorte do [catálogo](../../aplicacao/app/Knowledge/Service/NavigationCatalog.php) por fase retornou **24 cartões de Briefing em oito dimensões e um de Constituição**. O cartão 11 pertence à segunda fase.

| No Briefing | Cartões | Como ler |
| --- | --- | --- |
| Obrigatórios sem condição de aplicabilidade | 1, 2, 3, 8, 10, 12, 13, 14, 15, 18 | Podem ter pré-requisitos. Uma resposta anterior suficiente dispensa nova pergunta. |
| Obrigatórios quando aplicáveis | 4, 5, 7, 9, 16, 17, 19, 20, 21, 22, 23, 24, 25 | A pertinência depende do produto e das decisões já obtidas. |
| Obrigatoriedade também condicional | 6 | Havendo interação externa, a conectividade é exigida se o cartão 5 incluir alguma combinação na próxima entrega. |

Para cada exemplo do catálogo, o valor de `answer` foi validado com Opis e o esquema de [CardAnswerSchema::forValue](../../aplicacao/app/Knowledge/Service/CardAnswerSchema.php). Os **249 exemplos** respeitam o formato, inclusive os que ilustram respostas insuficientes. No Briefing são 143 suficientes e 101 insuficientes. Na Constituição são três e dois, respectivamente.

O cartão 25 mostra por que essa distinção importa. O valor `{"expectsOfferingChange":false}` é suficiente se o cliente confirmou que a assinatura por empresa continua igual e insuficiente se ainda não sabe se abrirá o produto a parceiros. Perde-se a distinção ao descartar o relato do cliente. A avaliação precisa considerar a evidência e a resposta juntas.

## Entrevista e documento, cartão por cartão

O guia tem **oito dimensões e nove perguntas numeradas**. A dimensão 4 separa escopo e prioridades em duas perguntas. O template também os apresenta em seções distintas, totalizando **nove seções**, além do cabeçalho e dos itens a definir. A coluna da esquerda identifica a pergunta no guia e a seção no template.

| Guia → saída | Cartão | Conhecimento recuperável e limite da correspondência |
| --- | --- | --- |
| Q1.1 → §1 | [1 · Função ou propósito](../../definitions/cards/vision.project-purpose.json) | O que faz ou por que existe, qual problema resolve e para quem. Cobre os três pontos da pergunta. O benefício que justifica a adoção pode ficar ausente. |
| Q2.1 → §2 | [2 · Atores principais](../../definitions/cards/users.primary-actors.json) | Papéis humanos e de sistemas externos, cada qual com suas atividades. Um papel pode identificar o ator sem inventar uma pessoa ou persona. Há um limite no caso sem interação externa. |
| Q3.1 → §3 | [3 · Canais e plataformas](../../definitions/cards/interaction.channels.json) | Canal × dispositivo × plataforma. Inclui integrações e processamento autônomo. |
| Q3.1 → §3 | [4 · Atores por canal](../../definitions/cards/interaction.channel-actors.json) | Associa os papéis aos canais. Acesso ao canal web, por si só, não dá acesso a todos os portais. |
| Q3.1 → §3 | [5 · Cobertura dos canais](../../definitions/cards/interaction.channel-coverage.json) | Distingue próxima entrega, entrega futura prevista e combinação descartada. Inclui o que deve continuar funcionando. |
| Q3.1 → §3 | [6 · Conectividade](../../definitions/cards/interaction.channel-connectivity.json) | Conexão necessária, intermitência e operação sem rede nas combinações da próxima entrega. Preservar o que já se souber sobre as futuras sem exigir uma decisão antecipada. |
| Q3.1 → §3 | [7 · Interfaces e diferenciação](../../definitions/cards/interaction.channel-interfaces.json) | Identifica as interfaces de um canal, atividades exclusivas, paridade e diferenças por dispositivo. Reutilizar os nomes nas demais seções. |
| Q4.1 e Q8.1 → §4 e §9 | [8 · Escopo funcional](../../definitions/cards/scope.functional-scope.json) | Capacidades indispensáveis, desejáveis no escopo atual, possibilidades futuras e exclusões expressas. Alimenta também a evolução funcional. A tradução literal de desejável para pós-MVP mudaria o sentido. |
| Q4.2 → §5 | [9 · Prioridades em caso de conflito](../../definitions/cards/scope.decision-priorities.json) | Uma a cinco prioridades ordenadas. A [enumeração](../../definitions/enumerations/product.priorities.json) inclui os quatro critérios do guia. A descrição comporta concessões e exceções. Uma ordem de preferência não prova que o cliente aceitou cortar uma funcionalidade. |
| Q5.1 → §6 | [10 · Custos de operação e distribuição](../../definitions/cards/constraints.operating-cost.json) | Limites financeiros relevantes para manter e distribuir o produto. O cartão cobre a exigência de usar apenas serviços gratuitos citada no guia. |
| Q3.1, Q5.1 e Q6.1 → §3, §6 e §7 | [11 · Restrições técnicas](../../definitions/cards/constraints.technical.json) | Obrigações, proibições, alcance e exceções. **Constituição**. Preservar as restrições já declaradas no Briefing para que sejam confirmadas na fase correta. |
| Q6.1 → §7 | [12 · Recursos tecnológicos](../../definitions/cards/technology.resources.json) | Linguagem, servidor, tecnologia por interface, persistência, infraestrutura, implantação e outros recursos indicados com sua finalidade. Preservar o motivo informado. O Planejamento resolve escolhas livres. |
| Q6.1 → §7 | [13 · Integrações](../../definitions/cards/technology.integrations.json) | Participante externo, finalidade e troca. Pode conter possibilidades futuras. A síntese precisa conservar essa ressalva. |
| Q7.1 B → §8 | [14 · Dados e informações](../../definitions/cards/data.categories.json) | Identifica o conteúdo e seu uso, mesmo temporário. Permite contextualizar a segurança. |
| Q7.1 B → §8 | [15 · Sensibilidade e privacidade](../../definitions/cards/data.privacy.json) | Identifica a preocupação, os afetados e os limites de uso e divulgação. |
| Q7.1 B → §8 | [16 · Controle de acesso](../../definitions/cards/access.control.json) | Quem pode fazer o quê, em qual contexto, com ou sem identificação. Uma dúvida sobre autenticação não autoriza acesso anônimo. |
| Q7.1 B → §8 | [17 · Auditoria de operações](../../definitions/cards/audit.operations.json) | Distingue as operações que devem poder ser reconstituídas e o que se precisa comprovar. |
| Q7.1 B → §8 | [18 · Conformidade](../../definitions/cards/compliance.requirements.json) | Exigências conhecidas, origem, alcance e efeito no produto. Desconhecer exigências específicas não equivale a concluir que nenhuma se aplica. |
| Q7.1 C → §8 | [19 · Observabilidade](../../definitions/cards/operation.observability.json) | Situações a perceber ou investigar, destinatário, momento e decisão. Preservar exigências expressas de registros, métricas, alertas ou rastreamento. |
| Q7.1 D → §8 | [20 · Desempenho](../../definitions/cards/operation.performance.json) | Operação, carga e resultado necessário na próxima entrega. Uma expectativa futura de crescimento não vira automaticamente requisito imediato. |
| Q7.1 E → §8 | [21 · Acessibilidade](../../definitions/cards/interaction.accessibility.json) | Barreiras, tarefas e resultado esperado. Manter padrões expressos pelo cliente. Os dispositivos já são tratados em 3 a 7. |
| Q7.1 E → §8 | [22 · Internacionalização](../../definitions/cards/interaction.internationalization.json) | Idiomas, variantes, direção de leitura, formatos regionais e preparação requerida em cada contexto. |
| Q7.1 F → §8 | [23 · Documentação](../../definitions/cards/product.documentation.json) | Material que o público precisa para usar, configurar, operar, integrar ou manter o produto. A documentação interna da equipe tem tratamento próprio. |
| Q8.1 → §9 | [24 · Crescimento de uso e operação](../../definitions/cards/operation.growth.json) | Mudança de escala, indicador, referência, previsão e, quando conhecidos, horizonte, condições e riscos. |
| Q8.1 → §9 | [25 · Evolução da oferta](../../definitions/cards/product.offering-evolution.json) | Mudança de público, distribuição, acesso, marca, contratação ou cobrança. Distingue usuário, contratante e pagador. Uma assinatura pode ser cobrada externamente. |

**Localização na fonte.** No guia, as dimensões ocupam as linhas 5–24, 26–44, 46–66, 68–107, 109–126, 128–149, 151–172 e 174–191. No template, as seções 1 a 9 ocupam as linhas 9–15, 17–24, 25–31, 33–49, 50–56, 57–65, 66–75, 76–83 e 84–92.

## Lacunas e casos de fronteira

### 1. Proposta de valor, exigida apenas na saída

O [cartão 1](../../definitions/cards/vision.project-purpose.json) permite concluir que um sistema concilia recebimentos de pequenas lojas e resolve divergências de caixa. Ainda falta saber por que vale adotá-lo. O lojista pode querer **evitar redigitação** ou **descobrir diferenças antes de fechar o caixa**. O mesmo propósito admite os dois benefícios e cada um pode mudar o escopo.

A **proposta de valor** aparece na linha 15 do template. A pergunta 1.1 trata da descrição, do problema e do público. O [roteiro](roteiro-flora.md) já reservou o assunto para um cartão próprio. Recomendo retomá-lo como candidato a cartão 26 em Visão e Propósito. Bastaria identificar o benefício relevante para quem usa ou adota o produto. Aproveitar o benefício já declarado evita uma nova pergunta. A ordem de prioridades do 9 e a monetização do 25 não respondem por ele.

### 2. Três casos que podem impedir o encerramento

| Caso de prova | Resultado encontrado | Ajuste a discutir |
| --- | --- | --- |
| Um processamento interno executa sozinho, sem interface, comando externo ou participante direto. | O terceiro exemplo do 3 admite `none`. O [2 é obrigatório](../../definitions/navigation/users.json) e seu esquema rejeita `[]`. O [8 depende do 2 e do 7](../../definitions/navigation/scope-priorities.json). O 7 já tem condição de aplicabilidade. O 2 exige ao menos um ator mesmo aqui. | Admitir a ausência confirmada de ator direto ou condicionar a posição do 2. Aplicar ao 8 a [regra de dispensa já definida](../repertorios/navegador-corporativo.md) quando todas as posições de um pré-requisito forem comprovadamente inaplicáveis. Uma API consumida por outro sistema continua tendo ator. |
| “Só proíbo nuvem pública. Podem escolher todo o resto.” | O [12](../../definitions/navigation/technical-context.json) reserva `false` para liberdade total. Não há recurso positivo a listar e a proibição impede afirmar liberdade total. O [11](../../definitions/navigation/constraints.json), que formaliza a proibição, depende do 12. | Fazer a negativa do 12 representar ausência confirmada de indicações positivas. Preservar a proibição para o 11 e destacá-la no resumo do Briefing. Não inventar uma preferência por servidor próprio. |
| O único acesso identificável é uma API que talvez seja integrada no futuro. Nenhuma regra de identidade foi discutida. | O [13](../../definitions/navigation/technical-context.json) inclui integrações exclusivamente futuras. A [aplicabilidade do 16](../../definitions/navigation/quality-standards.json) pode alcançá-las, mas a instrução preserva somente regras futuras já conhecidas. O 16 exige uma linha e rejeita `authenticationRequired: null`. | Distinguir acesso já exigido de hipótese futura sem regra. A hipótese sozinha não deveria obrigar uma decisão de autenticação. Uma dúvida sobre o acesso atual continua pendente. |

Os testes confirmaram que a matriz `none` do 3 é aceita e que o 2 rejeita a lista vazia. No 12, `hasIndicatedResources: false` é estruturalmente válido mesmo quando a conversa contém uma proibição. No 16, `true` e `false` passam e `null` falha para o mesmo acesso. A interpretação cruzada das condições é uma análise das instruções. O validador estrutural não executa a conversa nem decide se o produto pertence a um ramo. Em especial, o terceiro caso é um risco de interpretação, não uma execução observada da Flora.

### 3. Informação que uma conversão automática pode distorcer

- **Dois portais na mesma plataforma.** Um cliente usa agora um portal web com consulta sem rede. A administração terá depois um painel web apenas online, no mesmo navegador e dispositivo. Na [navegação de canais](../../definitions/navigation/interfaces-channels.json), o 4 relaciona ator e canal. O 5 e o 6 têm uma célula por canal, dispositivo e plataforma. O 7 admite duas interfaces, mas o nome da interface não é eixo das outras respostas. Preservar as exceções por nome e sintetizar linhas separadas quando houver evidência. Evitar atribuir aos dois portais a mesma cobertura, conectividade ou permissão. Antes de ampliar matrizes, testar se o 7 e as observações de resposta bastam.
- **Uma funcionalidade já decidida para depois.** O Sapient agrupa desejáveis em pós-MVP. No 8, `desirable` pertence ao escopo atual e `future` é uma possibilidade sem compromisso. “A exportação é certa, mas só depois da próxima versão” não cabe com precisão nos quatro valores. O formato aceita `future` e rejeita uma quinta categoria como `committed-later`. Preservar a afirmação original e avaliar uma distinção de escopo se o caso ocorrer. O 5 já diferencia uma entrega futura prevista de uma hipótese de suporte.
- **Horizonte e risco da evolução funcional.** “Talvez emitamos notas em doze meses, se o fornecedor liberar a integração” pode não mudar escala nem oferta. O 24 e o 25 têm campos de horizonte e risco. Os cartões 8 e 13 comportam o contexto em texto. A síntese precisa recuperar a condição ali também. Usar os marcos de seis e doze meses do template quando houver base, conservando outro horizonte ou ausência de previsão. Uma condição de evolução não vira prazo de desenvolvimento.
- **Justificativa e obrigação.** Finalidade e motivo de escolha são distintos. “MySQL para guardar pedidos” não explica por que a empresa o escolheu. Preservar uma justificativa declarada, uma proibição ou um padrão de segurança transversal mesmo se não houver campo dedicado. Uma exigência expressa como “seguir OWASP” deve chegar à Constituição com o alcance ainda por confirmar. A presença de um pacote no repositório não demonstra preferência do cliente.

## Diferenças intencionais em relação ao Sapient

| Origem | Tratamento no MadHive |
| --- | --- |
| Q2.1, dimensão 2 e seção 2 do template | A autoridade para priorizar o desenvolvimento ou aprovar entregas pertence à gestão autenticada do MadHive. Quem aprova pagamentos **no produto** continua sendo ator do 2. |
| Q5.1, Q8.1 e seção 6 | Prazo do projeto, equipe, contratação de desenvolvedores e orçamento do desenvolvimento ficaram fora. Restrições de operação ficam no 10. Um horário limite que o produto precisa impor continua no escopo. |
| Q3.1, Q5.1 e Q6.1 | A confirmação de regras técnicas duradouras pertence à Constituição. As escolhas livres de tecnologia e a comparação entre o produto desejado e o existente cabem ao Planejamento. |
| Q7.1 A e F | Estratégia de testes, cobertura, integração contínua e padrões internos de documentação foram reservados para a definição de qualidade da empresa e etapas posteriores. Se documentação técnica ou evidência de testes for uma entrega exigida pelo cliente, preservar a exigência conforme seu alcance. |
| Pergunta inicial e extensão da entrevista | A apresentação fica fora dos cartões. O cliente pode descrever livremente tudo o que lembrar. O MadHive prioriza profundidade em rodadas e cobertura das obrigações aplicáveis. Os limites numéricos da skill são referência para comparar o esforço. |

Essas escolhas seguem o [roteiro](roteiro-flora.md) e a [separação das fases](../repertorios/fases-da-navegacao.md). Não há motivo para reintroduzir perguntas gerenciais para reproduzir os rótulos do template.

## O que a entrevista e a síntese ainda precisam garantir

### Da entrada até a última pergunta

| Regra do Sapient | Aplicação ao MadHive e ponto de verificação |
| --- | --- |
| Contexto e revisão, `SKILL.md` 18–25 e 54–77 | Identificar se o pedido trata do produto, de um módulo ou de uma evolução. Consultar orientações do projeto, README, briefings, Constituição, especificações, documentos fornecidos e manifestos disponíveis. Se já houver Briefing, localizar lacunas e confirmar se a intenção é revisar ou criar outro. Uma observação sobre o sistema atual não vira automaticamente objetivo do novo trabalho. |
| Triagem, linhas 79–104 | Projeto vazio sem descrição pede abertura ampla. Projeto existente sem relato pede investigação das lacunas. Com descrição, extrair antes de perguntar. Com documento, ler e complementar. Os quatro modos mudam a condução. Os cartões continuam iguais. |
| Limites, linhas 98–132 e guia 193–202 | A referência prevê uma ou duas perguntas por dimensão, até dez no total e até sete nas entrevistas focadas ou adaptadas. No MadHive, revisar a cobertura das dimensões em rodadas, retomando as lacunas relevantes. O número de cartões preenchidos não mede o número de perguntas nem autoriza concluir automaticamente. |
| Condução, guia 193–202 | Uma pergunta por vez, acolhimento breve, linguagem neutra, resposta livre e aproveitamento de informação sobre outras dimensões. Aprofundar só o que mudar a definição. Confirmar inferências sem perguntar de novo o que já ficou claro. Ao ouvir “não sei”, registrar a decisão em aberto e seguir. Ao ouvir “chega”, parar e expor o que ficou pendente. |
| Informação antecipada | No [esboço de respostas](rascunhos-de-respostas.md), uma fala pode alimentar rascunhos antes da liberação de uma dependência. Uma resposta por ID evita dupla contagem. Descartar um caminho não apaga dados válidos em outro. Evidência antecipada ainda não comprova conclusão. |

### As cinco regras de síntese

A etapa 4 de `SKILL.md`, linhas 134–157, estabelece cinco regras. O exemplo abaixo ilustra como verificá-las.

> “Talvez a gente venda para outras clínicas. A secretária vai usar o portal. Ainda não sei se o médico precisa entrar.”

| Regra | Resultado esperado |
| --- | --- |
| Preservar as palavras do cliente | Manter “secretária”, “portal” e “talvez”. O documento deve poder ser entendido sem os termos internos da árvore. |
| Marcar inferências | A venda para clínicas é uma **possibilidade expressamente relatada**. Uma assinatura mensal seria uma hipótese do especialista. Se útil, marcá-la como inferência a confirmar, separada da fala original. |
| Reunir pendências | A participação do médico ainda está em aberto. Registrar uma vez a dúvida e os efeitos sobre atores e acesso. Se a entrevista parar, incluir também as obrigações relevantes ainda sem resposta, distinguindo as que nem chegaram a ser perguntadas. |
| Omitir seções inteiramente inaplicáveis | Eliminar apenas seções sem pertinência confirmada. Uma negativa relevante, como “o produto continuará gratuito”, é informação. Falta de resposta não demonstra inaplicabilidade. |
| Não inventar | A venda possível não confirma cobrança mensal, processamento de pagamento, isolamento por clínica, novo portal ou data de lançamento. |

### Do template à aprovação

| Parte da entrega | Fonte e critério de aceite proposto |
| --- | --- |
| Cabeçalho do template, linhas 1–5 | Nome do projeto ou da iniciativa, data, estado de rascunho e versão do documento vêm do projeto e da revisão. A versão v1 da definição de um cartão não determina a do Briefing. |
| Seções 1 a 9 | Usar o mapa por cartão acima, resolver diferenças de vocabulário e manter o mesmo identificador de interface. Reunir o que está disperso sem perder público, exceções, condições ou grau de certeza. Não publicar dependências da base corporativa no documento autônomo do projeto. |
| Itens a definir, linhas 96–104 | Consolidar item, dimensão e impacto alto, médio ou baixo, indicando por que a decisão importa. Uma dúvida comum a vários cartões deve ser contada uma vez. Preservar a incerteza se faltar base para graduar o impacto. Uma escolha delegada ao Planejamento por decisão explícita está resolvida para o Briefing. |
| Resumo anterior à gravação, `SKILL.md` 159–184 | Exibir projeto, síntese em uma ou duas frases, número de papéis distintos do 2, número de capacidades essenciais do 8, contexto tecnológico, restrições críticas e total de pendências. Um papel em três canais conta uma vez. Um grupo funcional delimitado não deve ser multiplicado pela quantidade de operações citadas. |
| Revisão e confirmação | Aceitar correções, rever apenas as decisões afetadas e reapresentar o resumo. Se houver pedido de aprofundamento, retomar a entrevista. Uma proposta gerada não equivale à aprovação do cliente. Encerrar a conversa ou aceitar um registro parcial não conclui uma fase com obrigações abertas. |
| Histórico e destino, `SKILL.md` 27–52 e 185–212 | A referência usa `docs/briefing/YYYYMMDD-briefing.md`. No MadHive, manter os artefatos em `mh-docs/` do projeto, preservando revisões anteriores. Tratar substituição ou mesclagem como decisão explícita. O caminho interno definitivo e o contrato das instâncias ficam para a etapa de artefatos. |
| Retorno ao usuário | Informar o caminho real salvo, a cobertura por dimensão e a quantidade de pendências. O Sapient usa `N/8`. Discriminar dimensões cobertas, parciais, pendentes de avaliação e inaplicáveis. Fechar com base nas [obrigações da fase](../repertorios/fases-da-navegacao.md). Recomendar Constituição quando o Briefing estiver completo. |

### O que já funciona e o que falta demonstrar

O filtro `?stage=briefing` e a validação da nova árvore permitem selecionar as definições. O [piloto de revisão](../../aplicacao/app/Discovery/Service/BriefingReviewService.php) usa um exemplo de calculadora e o [repertório anterior](../../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php). A [Flora](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) já separa decisões sustentadas e lacunas ao propor uma revisão. O [laboratório de síntese](../../tools/knowledge-lab/BriefingSynthesis.php) trata achados parciais por caminho.

Há uma diferença prática entre o piloto e uma entrevista completa. Na revisão, silêncio sobre uma decisão existente preserva seu valor. Na criação, uma obrigação que ainda não foi investigada precisa aparecer na conferência de cobertura. A lista de alterações do piloto, sozinha, não identifica essas omissões. Ainda falta demonstrar o percurso da nova navegação às respostas por cartão, à síntese autônoma, à aprovação e ao histórico.

## Ordem sugerida de revisão

1. **Destravar respostas legítimas.** Resolver as combinações 2–3–8, 12–11 e 13–16. Usar os três casos de prova acima e seus contrapontos com ator externo, tecnologia indicada e integração atual.
2. **Fechar o conhecimento faltante.** Avaliar o cartão de proposta de valor. Decidir como conservar as exceções por interface e a distinção entre uma possibilidade e uma evolução já decidida. Evitar ampliar a estrutura antes de verificar exemplos reais.
3. **Fechar o contrato de respostas e de síntese.** Retomar o esboço de rascunhos. Testar a diferença entre declaração, inferência, negativa confirmada, dúvida, ausência de pergunta e inaplicabilidade. Verificar se um requisito que atravessa fases chega ao destino sem exigir a conclusão antecipada do cartão 11.
4. **Demonstrar o resultado de ponta a ponta.** Exercitar os quatro modos de entrada. Em cada caso, comparar o resumo e o documento com os fatos, as exceções e as pendências esperadas. Incluir interrupção, correção e retomada. A aprovação só será sustentada se nenhuma decisão for inventada, omitida, duplicada ou promovida indevidamente de hipótese a compromisso.
