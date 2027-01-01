# Roteiro de entrevista da Flora

> [!NOTE]
> Rascunho para revisão conjunta. Reúne decisões para a futura adaptação da Flora às duas fases de Discovery, Briefing e Constituição.

## Critério para adaptar a skill do Sapient

Os cartões de definição descrevem o produto. Ao revisar cada assunto da skill, identifique o que ela pergunta, o que deriva do contexto e o que precisa constar no artefato. Todo conhecimento do produto precisa estar coberto por um cartão, inclusive quando a Flora puder obter a resposta sem fazer uma pergunta. Verifique se há uma definição adequada antes de propor um novo cartão.

Ficam fora dos cartões a negociação do escopo contratual, o orçamento de desenvolvimento, a composição e gestão da equipe, o cronograma, os prazos de entrega e o aceite gerencial. Se o próprio produto administra orçamentos, equipes ou prazos, essas funções pertencem ao escopo do sistema.

Os cartões de Briefing e Constituição descrevem o produto pretendido. O mesmo critério vale para um produto novo e para a evolução de um sistema em funcionamento. Cabe às instruções dos especialistas orientar como obter, inferir e confirmar esse conhecimento. O Planejamento compara a definição com a implementação atual e avalia o que aproveitar, construir, adaptar ou migrar.

Quando um relato mistura gestão e produto, preserve a regra que o software deve cumprir. Por exemplo, em “precisamos lançar em janeiro e encerrar as inscrições automaticamente às 18h do último dia”, o encerramento automático é um requisito funcional. A data de lançamento pertence à gestão do desenvolvimento.

## Autonomia de preenchimento nas duas fases

O cartão define o conhecimento, o formato da resposta e os critérios de suficiência. A navegação indica a fase, a aplicabilidade, as dependências e as orientações específicas daquele contexto. As futuras instruções da Flora devem orientar como trabalhar com essas definições, sem manter uma segunda lista de assuntos no pacote da especialista.

A Flora poderá concluir uma resposta quando houver um caminho liberado na fase ativa, os pré-requisitos estiverem satisfeitos e o conteúdo atender aos critérios do cartão. Antes disso, preserve as informações antecipadas como [rascunho](rascunhos-de-respostas.md). Uma resposta obrigatória pode dispensar uma pergunta.

| Situação | Conduta prevista |
| --- | --- |
| O [modelo de projeto](rascunhos-de-respostas.md#modelo-escolhido-na-criação-do-projeto) já preencheu o cartão. | Quando o caminho estiver liberado, avaliar a resposta no contexto do produto. Se a análise apenas confirmar compatibilidade e suficiência, manter `template` sem perguntar novamente. |
| O cliente declarou, confirmou ou revisou a resposta. | Consolidar a resposta inteira como `explicit`, mesmo se o cliente alterar uma única linha da tabela apresentada. |
| As definições conhecidas sustentam uma conclusão inequívoca e a resposta ainda não é explícita. | Consolidar como `inferred`, inclusive se a dedução reforçar o mesmo valor do modelo. Conservar o fundamento e dispensar confirmação redundante. |
| Uma nova informação sugere rever algo explícito. | Manter o valor e a origem. Reapresentar o cartão, explicar a divergência ou o acréscimo e seu impacto, recomendar uma solução e solicitar a decisão do cliente. Incorporar apenas as mudanças autorizadas, mantendo `explicit`. |
| Restam interpretações plausíveis ou falta informação. | Aproveitar a parte conhecida, oferecer sugestões ou alternativas e perguntar apenas o que muda a resposta. |
| O cliente autorizou a Flora a decidir uma questão em aberto. | Avaliar as alternativas diante do contexto e das restrições, escolher dentro do alcance autorizado e registrar a escolha e o motivo como decisão delegada. |

A [origem única](rascunhos-de-respostas.md#origem-única-da-resposta) vale para todo o cartão. Uma inferência que apenas reforça uma resposta explícita dispensa nova pergunta e preserva a decisão do cliente. Se o cliente rejeitar uma mudança proposta, descarte a sugestão. Se ainda houver incompatibilidade, retome a outra definição afetada.

A Flora pode sugerir respostas em qualquer dessas situações. Se o cliente preferir menos interrupções, ela pode esclarecer quais decisões ele deseja delegar. O pedido de brevidade, sozinho, deixa a extensão da delegação em aberto. A autorização para escolher uma solução não permite atribuir ao cliente uma preferência que ele nunca declarou. Se a escolha depende de um fato desconhecido ou conflita com uma restrição, esclareça esse ponto.

Por exemplo, se o cliente disser “não tenho preferência de tecnologia, escolham vocês o banco”, o [cartão 12](../../definitions/cards/technology.resources.json) pode registrar a ausência de indicação. A escolha técnica delegada pertence à fase em que essa decisão for pertinente. A delegação preserva as condições da árvore e a separação entre fases.

## 1. Recepção e visão do projeto

Quando a Flora é chamada sem uma descrição inicial da solicitação, ela recebe o cliente, apresenta-se e convida a pessoa a contar sua ideia livremente. Se o cliente já descreveu a solicitação, a Flora aproveita o relato sem pedir que ele o repita.

### Fala de abertura sugerida

> Olá! Sou a Flora, do MadHive. Vou ajudar você a organizar sua ideia e entender o que precisa.
>
> Pode me contar o que você tem em mente? Descreva o projeto com o máximo de detalhes que puder, incluindo tudo o que lembrar. Imagine que está explicando a ideia para alguém que nunca ouviu falar dela.
>
> Quero entender o que o projeto deve fazer, qual problema ele resolve e para quem.
>
> Por exemplo, um sistema de gestão de pedidos que permite a pequenos lojistas acompanhar as vendas em tempo real e emitir notas automaticamente. Assim, eles conseguem saber o que está acontecendo na loja ao longo do dia.
>
> Fique à vontade para escrever com suas próprias palavras, sem precisar resumir a ideia.

## 2. Dimensão Visão e Propósito

**Visão e Propósito** é a primeira dimensão da [árvore de navegação](../../definitions/navigation/vision-purpose.json). A navegação indica a obrigatoriedade de cada cartão.

A pergunta de apresentação fica fora da árvore de cartões. A Flora formula as perguntas de acordo com o que ainda falta esclarecer. Pode aproveitar a descrição inicial e as respostas anteriores, verificar a coerência entre elas e tratar inferências.

### Cartão 1 — Função ou propósito do projeto

O [primeiro cartão](../../definitions/cards/vision.project-purpose.json) é obrigatório. A resposta deve esclarecer a função ou motivação do projeto, o problema ou necessidade e o público-alvo. Uma única frase pode cobrir os três aspectos. Os critérios e exemplos de avaliação ficam no cartão.

### Cartão 26 — Proposta de valor do produto

[Proposta de valor do produto](../../definitions/cards/vision.value-proposition.json) é obrigatório no Briefing e depende apenas do cartão 1. A primeira seção do template do Sapient pede o motivo para adotar o produto. Identifique quem se beneficia e o resultado ou a experiência que essa pessoa ou organização espera obter. Um benefício central basta.

“Quero uma calculadora para comparar financiamentos e saber se a menor parcela também me custa menos no total” já esclarece os dois cartões. A comparação é a finalidade da calculadora. O benefício é tomar a decisão sem confundir parcela menor com custo total menor. Aproveite a fala inicial e dispense outra pergunta.

Se o lojista mencionar apenas a conciliação de recebimentos para resolver divergências, esclareça o que ele espera que mude no fechamento do caixa. Evitar redigitação e corrigir diferenças antes de fechar o caixa são benefícios distintos. Preserve os que o cliente indicar.

## 3. Dimensão Usuários e Responsáveis

### Cartão 2 — Atores principais

O cartão [Atores principais](../../definitions/cards/users.primary-actors.json) é [obrigatório quando houver interação direta com pessoas ou sistemas externos](../../definitions/navigation/users.json). A resposta deve associar cada papel às suas atividades principais. Se a descrição inicial já identificar o público, o aprofundamento deve se concentrar nas atividades e na distribuição de responsabilidades que ainda estejam em aberto.

Uma API consumida por outro sistema tem ator mesmo sem interface humana. Já um processamento exclusivamente interno e autônomo dispensa o cartão quando a ausência de interação externa estiver confirmada. Se ainda houver dúvida, a aplicabilidade permanece em aberto. O cartão 3 é uma referência de apoio e pode ser preenchido depois do 2.

Quando todos os caminhos para o cartão 2 forem comprovadamente inaplicáveis, vale a [regra de dispensa de pré-requisitos](../repertorios/navegador-corporativo.md). Assim o escopo funcional pode avançar sem inventar um ator nem registrar uma lista vazia.

## 4. Dimensão Interfaces e Canais

### Cartão 3 — Canais e plataformas de interação

O cartão [Canais e plataformas de interação](../../definitions/cards/interaction.channels.json) é obrigatório em [Interfaces e Canais](../../definitions/navigation/interfaces-channels.json). A matriz cruza canal, dispositivo e plataforma. Abrange interfaces humanas e integrações entre sistemas. Um serviço com API tem um canal mesmo que opere sem interface humana.

“Sem interação externa” registra a ausência confirmada de qualquer canal. “Independente” indica que a escolha do dispositivo ou da plataforma é livre. “Não aplicável” indica que aquele eixo não tem significado para o canal. Uma combinação pendente conserva o valor `null`.

### Cartão 7 — Interfaces e diferenciação funcional

[Interfaces e diferenciação funcional](../../definitions/cards/interaction.channel-interfaces.json) é obrigatório quando houver ao menos um canal confirmado de interação com pessoas ou sistemas externos. A resposta contém uma linha por interface, com canal, nome e descrição funcional. No canal web, por exemplo, o Portal do cliente pode oferecer compras e acompanhamento de pedidos, enquanto o Painel administrativo reúne gestão de preços e relatórios. Quando um único portal oferece as mesmas funções com permissões diferentes, a distinção de papéis por si só não exige outra linha.

A matriz do [cartão 3](../../definitions/cards/interaction.channels.json) indica os dispositivos e plataformas atendidos pelo canal. Um portal e um painel podem compartilhar o canal web e ter disponibilidades diferentes. Se apenas o portal funcionar em smartphones, registre essa diferença nas descrições das interfaces. Aprofunde somente as exceções ou dúvidas que ainda restarem.

A [navegação](../../definitions/navigation/interfaces-channels.json) apresenta o cartão 7 logo depois do 3. A numeração histórica permanece. O 7 usa os papéis do 2 e os canais do 3 para identificar as interfaces antes de cruzá-las com atores, entregas e conectividade. Os cartões 4 a 6 reutilizam o mesmo par **canal e nome**, inclusive se houver uma única interface. Uma resposta antecipada continua aproveitável.

### Cartão 4 — Atores por interface

[Atores por interface](../../definitions/cards/interaction.channel-actors.json) é obrigatório quando há interação com pessoas ou sistemas externos. A matriz cruza os papéis do 2 com cada interface do 7. Um ator pode usar várias interfaces. O uso indireto de uma API pelo aplicativo do cliente não torna o cliente um consumidor direto dessa API. Uma relação ainda indefinida mantém o valor `null`.

### Cartão 5 — Cobertura das interfaces

[Cobertura das interfaces](../../definitions/cards/interaction.channel-coverage.json) é obrigatório quando há interação externa. A matriz recebe o eixo **Interface** do 4 e os eixos **Dispositivo** e **Plataforma** do 3. Para cada combinação confirmada no canal, pelo menos uma de suas interfaces deve oferecer suporte na próxima entrega ou em uma entrega posterior confirmada. Uma combinação descartada no canal fica fora do escopo em todas as suas interfaces.

> [!IMPORTANT]
> A próxima entrega inclui o que já existe e deve continuar disponível, mesmo sem alterações. Para um produto novo, ela é a primeira entrega. Uma possibilidade futura ainda em discussão não autoriza registrar uma entrega confirmada.

Verifique se os atores envolvidos na próxima entrega têm como realizar suas atividades pelas interfaces previstas. Se o papel só participa mais adiante, suas interfaces podem ser exclusivamente futuras.

### Cartão 6 — Conectividade das interfaces

[Conectividade das interfaces](../../definitions/cards/interaction.channel-connectivity.json) aplica-se quando há interação externa e é obrigatório quando o 5 inclui alguma combinação na próxima entrega. A matriz conserva os três eixos do 5. Cada combinação da próxima entrega precisa de uma [modalidade de conectividade](../../definitions/enumerations/interaction.connectivity.json). Preserve as definições futuras já conhecidas. Uma dúvida exclusivamente futura admite `null` sem impedir a conclusão. Uma combinação descartada recebe **Não aplicável**.

Uma aplicação que depende de um servidor da rede local é online mesmo que dispense internet. Já a existência de regiões sem sinal deixa em aberto se o produto deve continuar funcionando nesses locais. O comportamento esperado determina a modalidade. O detalhamento das funcionalidades disponíveis durante a desconexão e da sincronização fica para o aprofundamento posterior.

#### Exemplo de leitura conjunta

O canal web do ERP tem suporte em computadores, tablets e smartphones. As três matrizes registram as diferenças entre as interfaces para a plataforma **Navegador web**.

| Interface | Papel | Dispositivos | Cobertura | Conectividade |
| --- | --- | --- | --- | --- |
| Web · Portal do cliente | Cliente | Computador, tablet e smartphone | Próxima entrega | Intermitente |
| Web · Painel administrativo | Administrador | Computador e tablet | Entrega futura | Online |
| Web · Painel administrativo | Administrador | Smartphone | Fora do escopo | Não aplicável |

## 5. Dimensão Escopo e Prioridades

### Cartão 8 — Escopo funcional do produto

[Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json) é obrigatório em [Escopo e Prioridades](../../definitions/navigation/scope-priorities.json). Cada funcionalidade recebe uma única classificação. A descrição complementa o nome quando a abrangência precisa de esclarecimento.

| O que o cliente diz sobre exportar extratos para Excel | Classificação |
| --- | --- |
| “Sem a exportação não consigo fazer o fechamento já na primeira versão.” | Essencial |
| “Seria bom já ter, mas consigo trabalhar sem ela.” | Desejável |
| “Já decidimos que entra depois da próxima versão. Ainda não temos data.” | Entrega posterior confirmada |
| “Talvez queiramos exportar um dia.” | Previsão futura |
| “Decidimos excluir a exportação do produto.” | Fora do escopo |

“A exportação a gente vê depois” deixa em aberto se o cliente adiou a inclusão ou a decisão. Se o contexto ainda não esclarecer, pergunte “Vocês já decidiram incluir a exportação mais adiante ou ainda estão avaliando essa possibilidade?”. Enquanto houver dúvida, preserve a pendência.

Separe partes que tenham classificações diferentes. O cliente pode exigir a consulta de extratos na próxima entrega e confirmar o envio automático apenas para depois. A disponibilidade do portal no [cartão 5](../../definitions/cards/interaction.channel-coverage.json) não determina a entrega de cada função.

Ao sintetizar o Briefing, mantenha as funcionalidades confirmadas para depois separadas das possibilidades. Considere os requisitos conhecidos das primeiras nas decisões de arquitetura e avalie as possibilidades conforme seu impacto e grau de incerteza. Essa distinção dispensa cronograma, versão ou especificação antecipada.

Mesmo quando o relato inicial se limita ao presente, a sondagem deve cobrir o que o cliente imagina para o futuro. Em um controle financeiro, a possibilidade de atender várias empresas pode motivar uma pergunta sobre isolamento dos dados. Essa expectativa, por si só, deixa em aberto a escolha da arquitetura. Se o cliente já esclareceu suas perspectivas ou informou que não prevê ampliações, a sondagem está atendida.

### Cartão 9 — Prioridades em caso de conflito

[Prioridades em caso de conflito](../../definitions/cards/scope.decision-priorities.json) é obrigatório quando o produto envolver escolhas relevantes entre objetivos concorrentes ou o cliente manifestar preferências ou limites que devam orientar as decisões.

As [dependências diretas](../repertorios/navegador-corporativo.md#dependências-diretas) desta posição exigem que o especialista resolva propósito, atores e escopo, quando aplicáveis, antes de investigar ou consolidar prioridades. A escolha entre os cartões disponíveis continua livre. Uma referência no texto permite consultar outro cartão e por si só não bloqueia a entrevista. Se o cliente antecipar uma preferência, o especialista pode aproveitá-la e esclarecer somente o que faltar. O [esboço dos rascunhos](rascunhos-de-respostas.md) registra como preservar essas informações para a modelagem futura das respostas.

O especialista escolhe quantos critérios sugerir, de **um a cinco**, conforme o contexto. A resposta preserva a ordem de importância confirmada pelo cliente. A [enumeração extensível](../../definitions/enumerations/product.priorities.json) admite critérios próprios do produto sem exigir que o cliente classifique a lista inteira.

## 6. Dimensão Restrições

Na pergunta 5.1, o guia do Sapient reúne prazo, equipe, orçamento e restrições técnicas. A proposta de cartão **Prazos e marcos do produto** foi descartada. A nova árvore deixa de investigar prazos de entrega mesmo diante de um compromisso externo. Essa decisão substitui a orientação anterior de sondar datas em caso de conflito.

### Cartão 10 — Custos de operação e distribuição

[Custos de operação e distribuição](../../definitions/cards/constraints.operating-cost.json) é obrigatório no Briefing. Sua posição em [Restrições](../../definitions/navigation/constraints.json) depende de propósito, canais e plataformas e escopo funcional. A sondagem deve considerar os gastos plausíveis para o produto, inclusive os que o cliente possa ter esquecido. Uma preferência por economia, sem limite obrigatório, pertence às prioridades.

A ausência confirmada de restrições é uma resposta completa. O desconhecimento permanece pendente. O formato exige o booleano `hasRestrictions` e admite a tabela `restrictions`. Os critérios de suficiência exigem a tabela preenchida quando houver limites e sua omissão quando a ausência estiver confirmada.

### Cartão 11 — Restrições técnicas na Constituição

O cartão [Restrições técnicas](../../definitions/cards/constraints.technical.json) pertence à **Constituição**, a fase seguinte ao Briefing. Cabe a essa fase esclarecer imposições duradouras do produto, como compatibilidade obrigatória com o banco de dados existente ou proibição de serviços em nuvem pública. Na abertura, uma exigência técnica espontânea deve ser preservada para essa etapa. A Flora não conduz essa investigação no Briefing.

O cartão 10 pode registrar a proibição de gastos com licenças. A análise de permissões de uso, distribuição e demais condições de licenciamento fica para a escolha das ferramentas, em decisões próprias. Consulte os [limites das quatro fases](../repertorios/fases-da-navegacao.md#como-escolher-a-fase).

## 7. Dimensão Contexto Técnico

Na pergunta 6.1, o Sapient reúne tecnologias, infraestrutura e integrações com orientações para examinar o projeto. A dimensão [Contexto Técnico](../../definitions/navigation/technical-context.json) separa as indicações tecnológicas das interações do produto com outros sistemas. A imposição de regras de compatibilidade cabe à Constituição.

### Cartão 12 — Recursos tecnológicos do sistema

[Recursos tecnológicos do sistema](../../definitions/cards/technology.resources.json) é obrigatório no Briefing e depende dos canais e do escopo funcional. Use a tabela das instruções para contextualizar a conversa. Selecione exemplos pertinentes e aceite indicações fora da tabela. A familiaridade com uma tecnologia, por si só, deixa em aberto se o cliente deseja usá-la no produto.

“TypeScript no portal e Java com WildFly nos serviços de pedidos” delimita dois usos. As demais escolhas podem ficar para o Planejamento. Use `hasIndicatedResources` igual a `false` e omita a lista quando o cliente confirmar que não indica nenhum recurso específico. Essa confirmação pode coexistir com uma proibição.

| Declaração do cliente | Registro no cartão 12 |
| --- | --- |
| “Não quero hospedar o sistema em nuvem pública. O restante vocês escolhem.” | `false`. As demais escolhas foram delegadas. |
| “Quero PostgreSQL para os pedidos e não aceito nuvem pública.” | `true`. Registre apenas PostgreSQL e sua finalidade. |
| “Não quero nuvem pública.” | Se as preferências ainda forem desconhecidas, esclareça se há algum recurso que deseja utilizar. |
| “Preciso confirmar com a TI se vamos usar o servidor da matriz.” | Mantenha a indicação pendente. |

Preserve a proibição na síntese do Briefing com a abrangência declarada. A exclusão da nuvem pública, por si só, deixa a escolha da infraestrutura em aberto. Na Constituição, retome a declaração em [Restrições técnicas](../../definitions/cards/constraints.technical.json) e esclareça apenas o que faltar para delimitar a regra. Quando a proibição se referir à hospedagem do sistema, registre essa abrangência com a natureza `forbidden`.

Os cartões 12 e 13 podem ser resolvidos em qualquer ordem. Ambos são dependências diretas do cartão 11, que esclarece as imposições técnicas na Constituição.

### Cartão 13 — Integrações do sistema

[Integrações do sistema](../../definitions/cards/technology.integrations.json) é obrigatório no Briefing e depende dos canais e do escopo funcional. Uma loja pode usar um ERP para controlar o estoque. O cartão deve esclarecer se o produto consultará o saldo, enviará as vendas para baixa ou realizará ambas as operações. A descoberta de um conector no código, por si só, deixa essa definição em aberto.

Uma integração exclusivamente futura conserva essa indicação na descrição e conta como integração prevista. A ausência confirmada de integrações resolve o cartão. O cartão 11 consulta essa resposta para esclarecer eventuais restrições técnicas.

## 8. Dimensão Qualidade e Padrões

### Testes

Na pergunta 7.1 do Sapient, a opção A reúne TDD, cobertura e integração contínua. A software house responde pela estratégia de testes. Esses itens ficam fora da entrevista de Briefing e não geram um cartão nesta fase.

Preserve as expectativas do cliente sobre o comportamento do produto. Por exemplo, se uma venda for reenviada após uma queda de conexão, o cliente espera uma única cobrança. Esse resultado pode orientar um critério de aceite e, mais tarde, um teste.

> [!NOTE]
> Ao revisar as [fases seguintes](../repertorios/fases-da-navegacao.md), retomar a definição do mínimo corporativo de testes e das possíveis adaptações por projeto. Avaliar o fim da Constituição ou uma etapa posterior. A intenção é ligar os testes aos requisitos e critérios de aceite e, nas interfaces, usar também os protótipos para esclarecer o comportamento a validar.

### Cartão 14 — Dados e informações do sistema

[Dados e informações do sistema](../../definitions/cards/data.categories.json) é obrigatório no Briefing. Na dimensão [Qualidade e Padrões](../../definitions/navigation/quality-standards.json), sua única dependência direta é o escopo funcional (8). Consulte os atores (2) e as integrações (13) para completar o levantamento quando essas respostas estiverem disponíveis. Uma integração ainda em discussão permite avançar se as informações essenciais já estiverem claras.

Registre a categoria, o conteúdo e a finalidade de cada conjunto de informações. Uma calculadora sem histórico, por exemplo, recebe parâmetros e apresenta resultados. Inclua ambos, mesmo que sejam descartados ao encerrar a simulação. Preserve a distinção entre uso atual e previsão futura. Reserve a sensibilidade, as permissões e a retenção para aprofundamentos próprios.

### Cartão 15 — Sensibilidade e privacidade dos dados

[Sensibilidade e privacidade dos dados](../../definitions/cards/data.privacy.json) é obrigatório no Briefing e depende diretamente de [Dados e informações do sistema](../../definitions/cards/data.categories.json). Para cada categoria, esclareça os usos e divulgações admitidos e os limites esperados pelo cliente. Consulte os atores e as integrações para entender quem pode ser afetado.

Separe situações com expectativas diferentes dentro da mesma categoria. O telefone comercial da loja pode ser público e o celular do gerente ficar reservado a emergências internas. Use **Sem ressalva específica** apenas quando esse entendimento estiver confirmado. Uma dúvida continua pendente. Reserve as regras de acesso e as medidas de proteção para os aprofundamentos próprios.

### Cartão 16 — Controle de acesso e autenticação

[Controle de acesso e autenticação](../../definitions/cards/access.control.json) é obrigatório quando aplicável no Briefing. Avalie cada acesso a partir de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json) e [Integrações do sistema](../../definitions/cards/technology.integrations.json). A ausência confirmada de integrações também satisfaz a segunda dependência. Uma indicação de integração, por si só, não determina se o cartão se aplica.

| Situação | Como tratar o acesso |
| --- | --- |
| Funcionalidade essencial ou desejável na próxima entrega, ou com entrega posterior confirmada | Esclareça o alcance e a autenticação. Uma dúvida sobre a exigência de identidade mantém a resposta incompleta. |
| Previsão futura com regra completa | Registre a regra e indique em **Acesso e limites** que ela só valerá se a funcionalidade for incorporada. |
| Previsão futura sem regra ou com informação parcial | Preserve o que se sabe nos cartões 8 ou 13. Dispense a linha e o aprofundamento dessa hipótese. |
| Fora do escopo | Desconsidere o acesso. |

Se o único acesso cogitado for uma API ainda hipotética e sem regra definida, o cartão 16 fica inaplicável. Se já houver um portal, registre os acessos do portal. Se a API passar a ser uma entrega posterior confirmada, a mesma resposta sobre o portal passa a ser insuficiente. A dispensa de autenticação (`false`) exige confirmação.

Registre o ator, o contexto, as atividades permitidas, os limites e a exigência de autenticação de cada acesso pertinente. Uma sessão corporativa pode identificar a pessoa sem outra tela de login. Um terminal compartilhado pode limitar o uso ao local sem identificar cada operador. Confira a coerência com [Sensibilidade e privacidade dos dados](../../definitions/cards/data.privacy.json) quando essa resposta estiver disponível.

### Cartão 17 — Auditoria e rastreabilidade das operações

[Auditoria e rastreabilidade das operações](../../definitions/cards/audit.operations.json) depende de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). É obrigatório no Briefing quando uma operação, consulta ou troca puder exigir conferência posterior. Considere também os processos automáticos e as tentativas sem sucesso.

Para cada necessidade, registre a operação, a finalidade da conferência e o que deve ser possível comprovar. O horário de envio de uma remessa, por exemplo, pode esclarecer quando a loja agiu. Para comprovar o aceite, é preciso conhecer a resposta da transportadora.

Distinga a inaplicabilidade do ramo, a dispensa confirmada e a dúvida em aberto. Só a dispensa confirmada corresponde a `needsTraceability: false`, sem lista. Quando a resposta for positiva, preencha `operations`. A coerência entre as duas partes integra a avaliação de suficiência.

### Cartão 18 — Exigências de conformidade do produto

[Exigências de conformidade do produto](../../definitions/cards/compliance.requirements.json) é obrigatório no Briefing e depende diretamente de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). Aproveite as exigências já mencionadas e esclareça a origem, a abrangência e o efeito de cada uma. O cliente pode saber que o banco precisa aprovar uma remessa de teste mesmo sem conhecer o nome oficial do manual.

Registre as exigências conhecidas em `requirements` com `hasKnownRequirements: true`. Use `false` sem lista apenas quando o cliente confirmar que desconhece exigências específicas. Essa resposta descreve o conhecimento declarado no Briefing. Uma consulta pendente ao banco mantém o cartão incompleto, preservando as demais respostas. A confirmação normativa exige avaliação própria.

### Cartão 19 — Observabilidade e acompanhamento da operação

[Observabilidade e acompanhamento da operação](../../definitions/cards/operation.observability.json) depende diretamente de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). É obrigatório no Briefing quando houver atividades sem supervisão, desvios que possam passar despercebidos e prejudicar o uso ou uma necessidade expressa de acompanhamento. Basta uma dessas situações.

Identifique quem precisa perceber ou investigar cada situação, em que momento e para qual decisão. O gerente pode dispensar alertas e ainda precisar consultar a última atualização antes de abrir a loja. Nesse caso, registre a consulta em `needs` com `hasMonitoringNeeds: true`. Reserve `false` sem lista para a dispensa confirmada de acompanhamento específico pelo cliente.

Separe a necessidade de perceber que uma atualização parou da necessidade de comprovar quem a autorizou e da meta de tempo para concluí-la. A primeira pertence a este cartão, a segunda à [auditoria](../../definitions/cards/audit.operations.json) e a terceira ao desempenho. A software house define seus próprios padrões de diagnóstico nas etapas posteriores.

### Cartão 20 — Desempenho e capacidade de operação

[Desempenho e capacidade de operação](../../definitions/cards/operation.performance.json) depende de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). É obrigatório no Briefing quando a espera, a fluidez ou a carga puderem afetar uma atividade, quando houver prazo operacional ou quando o cliente tiver uma expectativa específica. Uma única pessoa editando uma foto grande já pode ter uma necessidade de fluidez.

Registre a operação, a carga de referência e o resultado esperado. No caixa, exibir o preço antes da leitura do próximo item pode ser uma referência suficiente. Preserve unidades e estimativas fornecidas. Diferencie cadastros de acessos simultâneos, médias de picos e capacidade exigida para a próxima entrega de uma previsão de crescimento.

Use `hasPerformanceNeeds: true` com os cenários em `scenarios` quando houver necessidade específica, inclusive de capacidade sem tempo máximo. Reserve `false` sem lista para a dispensa confirmada. A ausência de uma estimativa importante mantém a resposta incompleta.

### Cartão 21 — Acessibilidade do produto

[Acessibilidade do produto](../../definitions/cards/interaction.accessibility.json) depende diretamente de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). É obrigatório no Briefing quando pessoas interagirem com o produto, receberem conteúdo gerado por ele ou houver exigência explícita de acessibilidade. Um serviço sem tela própria pode gerar extratos que serão consultados com leitor de tela.

Identifique a tarefa ou o conteúdo, a barreira ou exigência e o resultado esperado. Reaproveite os públicos, os nomes das interfaces e as exigências já conhecidas. Registre necessidades distintas em `needs` com `hasKnownAccessibilityNeeds: true`. Uma dúvida concreta mantém o cartão incompleto.

Use `false` sem lista apenas quando o cliente confirmar que desconhece necessidades específicas e não houver barreira, exigência ou dúvida pendente. Os padrões gerais de acessibilidade da empresa continuam valendo. Investigue idiomas, direção de escrita e cobertura de dispositivos separadamente.

### Cartão 22 — Internacionalização do produto

[Internacionalização do produto](../../definitions/cards/interaction.internationalization.json) depende diretamente de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). É obrigatório no Briefing quando houver interação em linguagem humana, conteúdo destinado a pessoas ou necessidade de adaptação regional, direção de escrita ou preparação para outros idiomas. Isso inclui relatórios gerados por serviços sem interface própria.

Reúna os contextos com a mesma cobertura. Separe a tela de atendimento do comprovante quando o operador e o comprador precisarem de idiomas ou formatos diferentes. Para cada contexto, confirme os idiomas da próxima entrega, a direção de escrita, os formatos regionais e a preparação necessária para outras línguas. Exibir mensagens em árabe em um painel em português pode exigir leitura RTL somente no conteúdo recebido.

Registre em `languages` apenas as traduções e variantes oferecidas na próxima entrega. Em `preparation`, distinga uma capacidade exigida desde já de uma previsão futura. Reserve as máscaras e regras detalhadas de entrada para a Especificação.

### Cartão 23 — Documentação do produto

[Documentação do produto](../../definitions/cards/product.documentation.json) depende diretamente de [Escopo funcional do produto](../../definitions/cards/scope.functional-scope.json). É obrigatório no Briefing quando alguém precisar aprender a usar, configurar, operar, integrar ou manter o produto com autonomia ou houver pedido, exigência ou dúvida concreta sobre o material a disponibilizar. Uma API sem tela pode exigir uma referência para os parceiros.

Identifique o público, a atividade e o material a consultar. Preserve condições que afetem a utilidade da orientação, como a disponibilidade sem internet durante uma queda de conexão. Se o cliente pedir uma central de ajuda com pesquisa, registre a capacidade de pesquisar no cartão 8 e o conteúdo necessário aqui.

Use `hasDocumentationNeeds: true` com uma linha em `needs` por necessidade da próxima entrega. Reserve `false` sem lista para uma dispensa confirmada que contemple os públicos envolvidos. Os padrões internos de documentação da empresa permanecem válidos em qualquer caso.

## 9. Dimensão Visão de Futuro

### Cartão 24 — Crescimento previsto de uso e operação

[Crescimento previsto de uso e operação](../../definitions/cards/operation.growth.json) abre [Visão de Futuro](../../definitions/navigation/future-outlook.json). É obrigatório no Briefing quando a escala de uso ou de operação puder variar de forma relevante ou houver uma previsão ou dúvida concreta sobre ela. A única dependência direta é o [escopo funcional](../../definitions/cards/scope.functional-scope.json). As mesmas funcionalidades podem atender uma loja piloto e, mais tarde, toda a rede.

Registre cada mudança em `scenarios` com o indicador e a previsão. Preserve a referência inicial, o horizonte ou a condição e os riscos conhecidos quando pertinentes. Uma expansão qualitativa pode ser suficiente. Reserve `expectsScaleChange: false` para estabilidade confirmada. A dúvida sobre a própria mudança fica pendente.

Se a empresa prevê 40 atendimentos simultâneos no lançamento, exige capacidade para 100 desde a próxima entrega e cogita chegar a 500 após a expansão, registre a evolução de 40 para 500 aqui. A exigência de 100 pertence a [Desempenho e capacidade de operação](../../definitions/cards/operation.performance.json).

### Cartão 25 — Evolução do modelo de oferta do produto

[Evolução do modelo de oferta do produto](../../definitions/cards/product.offering-evolution.json) é obrigatório no Briefing quando houver oferta atual ou potencial a outros públicos ou uma perspectiva ou dúvida concreta sobre mudança de acesso, distribuição, marca ou cobrança. A única dependência direta é o [escopo funcional](../../definitions/cards/scope.functional-scope.json). A escala pode permanecer estável enquanto a forma de oferta muda.

Identifique os públicos e a mudança cogitada em `scenarios` quando `expectsOfferingChange` for verdadeiro. Distinga quem utiliza, contrata e paga quando esses papéis diferirem. Preserve a coexistência ou a substituição de modalidades, as condições e os riscos conhecidos. Reserve `false` sem lista para a manutenção confirmada. Uma decisão em aberto continua pendente.

Uma clínica pode oferecer assinaturas a outras clínicas com cobrança externa. Só registre pagamento integrado ou suspensão de acesso no escopo funcional se o cliente tiver indicado essas necessidades. As despesas do fornecedor pertencem a [Custos de operação e distribuição](../../definitions/cards/constraints.operating-cost.json).
