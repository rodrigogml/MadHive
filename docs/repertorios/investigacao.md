# A árvore corporativa e a investigação do especialista

> [!NOTE]
> Pareceres da Hexa em duas consultas de desenho na etapa 9, discutidos a partir de [Tecnologia e arquitetura](../curadoria/tecnologia-e-arquitetura.md). O ensaio com o repertório atual está separado das propostas de evolução. Nenhuma mudança no catálogo foi aprovada.

## Uma base, vários percursos

A árvore responde **onde encontro esta definição?** O repertório responde **o que este trabalho precisa resolver?** O percurso responde **diante das evidências deste produto, o que ainda vale perguntar agora?**

| Camada | O que mantém | O que pode mudar sem afetar as outras |
| --- | --- | --- |
| [Base corporativa](arvore-corporativa.md) | A Hexa cuida do significado, da suficiência, dos fatos e das posições dos cartões em dimensões e grupos. | Renomear ou reordenar grupos, preservando escopo e significado. |
| [Repertório do trabalho](cartoes.md) | Seleção de módulos e versões, fontes, condições, escopos, prioridades e destinos. Na evolução proposta, distinguir decisões que o trabalho obtém das que consulta. | A especificação pode consumir um compromisso do Briefing e obter um critério de aceitação próprio. |
| Investigação do caso | Decisões aplicáveis, evidências, dúvidas e dependências do trabalho no projeto. | Uma resposta espontânea muda a próxima pergunta. Outra conversa pode chegar às mesmas decisões em ordem diferente. |

A recomendação da Hexa é derivar a lista de decisões do caso a partir do repertório. Uma árvore pode apresentar essa lista ao usuário. Manter um segundo roteiro fixo por especialista faria uma decisão compartilhada ser repetida em diversos ramos. A ordem local só interessa quando uma resposta realmente depende de outra.

O [ensaio de descoberta progressiva](descoberta-progressiva.md) examina o que precisa entrar no prompt de cada turno e quanto custa repetir as instruções em chamadas separadas.

## Profundidade do conhecimento e momento de investigar

> [!IMPORTANT]
> A profundidade da base pode crescer sem um limite fixo. Cada trabalho recebe apenas as decisões pertinentes à sua etapa e ao escopo em questão. Antes de perguntar, o especialista identifica qual decisão seria diferente em função da resposta. Se a resposta só mudar uma etapa posterior, preserva a evidência fornecida e indica quando retomá-la.

Uma mesma capacidade funcional, como receber materiais, pode ocorrer em vários setores. Organizar uma definição como transversal, de capacidade funcional ou de domínio ajuda a encontrá-la. Uma particularidade exclusiva do cliente permanece no projeto. Os vínculos do repertório determinam quais decisões cabem a cada especialista. Um termo encontrado pela busca é uma pista. Para abrir um ramo, ainda é preciso verificar etapa, escopo, condição e evidência disponível.

### Exemplo de investigação de estoque em um ERP

| Momento e condição | Decisão pertinente | O que permite parar |
| --- | --- | --- |
| Briefing, se o produto opera com materiais | A primeira entrega precisa controlar o estoque ou só consultar um saldo mantido em outro sistema? | Se for só consulta, dispensar as operações próprias de recebimento. |
| Briefing, se a entrada de materiais for essencial | A operação precisa receber um pedido em partes desde a estreia? | Se uma resposta anterior já estabeleceu esse compromisso, aproveitar a fala. |
| Especificação funcional, ao definir o recebimento parcial | Em que momento uma quantidade recebida passa a integrar o saldo disponível? | Se recebimento e conferência forem simultâneos, a separação em duas etapas perde sentido. |
| Especificação funcional, quando houver conferência posterior | Quem resolve divergências e em quais condições o material pode ser liberado? | Investigar lote, tamanho ou cor apenas quando alterarem a decisão desse produto. |
| Planejamento e testes, após a regra ser definida | Como preservar a regra em atualizações concorrentes e demonstrar que uma caixa pendente fica fora do saldo? | Reutilizar os critérios de aceitação, sem pedir novamente a definição de negócio. |

O percurso muda se o próprio cliente adiantar um requisito. Uma proibição de liberar material sem conferência pode determinar a viabilidade da primeira entrega. Nesse caso o Briefing registra a restrição de imediato. O detalhamento de transições, exceções e telas continua com a especificação funcional. Se a restrição for um princípio duradouro que governa todo o produto, a Constituição também poderá consumi-la.

### Percurso executável de estoque

O [contrato de investigação](../../definitions/schemas/investigation.schema.json) associa cartões a etapas, grupos condicionais e responsabilidades. O [exemplo de estoque](../../tools/knowledge-lab/fixtures/investigation/route.json) usa um módulo isolado. Para reproduzir os [14 casos](../../tools/knowledge-lab/fixtures/investigation/cases.json), executar `php tools/knowledge-lab/run.php investigar estoque` na raiz. Os cartões de estoque continuam fora do catálogo publicado.

| Papel na etapa | Sem decisão suficiente | Com decisão suficiente e ramo aplicável |
| --- | --- | --- |
| `decide` | `ask` indica um candidato a investigar se fizer diferença agora. | `use` aproveita a decisão. |
| `observe` | `observe` aceita informação espontânea sem solicitar uma resposta. | `use` aproveita a decisão. |
| `consume` | `wait` preserva a lacuna para o trabalho responsável. | `use` reaproveita a decisão já tomada. |

O MadHive avalia um escopo de cada vez. Uma condição falsa dispensa o ramo inteiro (`skip`). Uma condição desconhecida adia o ramo (`wait`). Uma resposta negativa vale como decisão. Uma condição pode depender de um fato, de uma decisão recebida de outra etapa ou de um cartão anterior na mesma etapa. O roteiro rejeita referências ao próprio cartão ou a um descendente ainda por investigar.

Na [entrevista progressiva](../curadoria/laboratorio.md#seleção-progressiva), Flora extrai as mudanças na fala e o [seletor](../../tools/knowledge-lab/Investigation.php) recalcula os ramos de cada canal. O ensaio de estoque continua separado, com respostas de teste. A passagem automática entre artefatos ainda está em estudo.

### Três condições que precisam continuar distintas

1. **Posição.** A condição de um ramo explica por qual caminho uma ficha é pertinente. Fechar esse caminho preserva outras posições e consumidores. O navegador corporativo permite inspecionar inclusive os caminhos dispensados em um produto.
2. **Aplicabilidade.** A pergunta faz sentido neste escopo? Por exemplo, o fato de um canal apresentar texto para pessoas pode orientar tanto a posição na árvore quanto o vínculo do módulo de idiomas. Usar a mesma evidência. Hoje a dimensão declara um nome lógico e o vínculo lê um caminho do documento. Uma divergência entre ambos pede revisão da composição.
3. **Cobertura.** Cabe ao trabalho obter esta decisão, consultar uma decisão já tomada ou encaminhar uma lacuna? O repertório deve incluir também decisões sem posição na dimensão consultada. A ausência de vínculo no Briefing pode ser correta para um cartão de outro trabalho.

Mudar um título ou a ordem dos grupos é uma operação de organização. Mover uma definição para outro escopo ou alterar uma condição herdada pode mudar seu significado. A Hexa deve comparar os consumidores e as condições antes de classificar a mudança como visual.

## Como decidir a próxima pergunta

Começar pelas responsabilidades do trabalho e pelas informações já recebidas. Para uma base muito grande, selecionar os módulos pertinentes e suas dependências por revisão. Recuperar os detalhes dos ramos à medida que forem necessários. A validação da cobertura precisa enxergar também as decisões obrigatórias ainda sem resposta.

- **MadHive** reúne as evidências por artefato, revisão, cartão e escopo, avalia condições estruturadas e apresenta lacunas e dependências. A mesma decisão, no mesmo escopo, conta uma vez. Um cartão em dois canais pode levar a dois registros alimentados pela mesma frase.
- **Especialista** interpreta a fala, avalia se a fonte e a resposta bastam e escolhe uma pergunta concreta. Primeiro esclarece o que pode mudar uma entrega ou resolver vários ramos. Pode aproveitar uma resposta dada fora de ordem ou oferecer um [template](fatos-e-templates.md) pertinente.
- **Hexa** avalia as lacunas recorrentes ou de impacto relevante na base e nos repertórios. Participa quando houver uma questão de curadoria. A entrevista cotidiana fica com o especialista do produto.

Uma negativa confirmada registra uma decisão. Uma dispensa identifica a dependência que perdeu sentido e guarda o motivo. Uma condição desconhecida pede um esclarecimento na origem, uma única vez. Se duas fontes discordarem, conferir primeiro o escopo e a vigência. Se a incompatibilidade persistir, manter as fontes e solicitar a resolução. Ao rever uma resposta, sinalizar para conferência só as decisões, dispensas e verificações dependentes.

> [!IMPORTANT]
> Se faltar cartão para algo essencial, manter o conteúdo e sua fonte no destino compatível mais próximo. Se o contrato ainda não permitir registrar a decisão, conservar a evidência e a pendência na conversa, indicar o trabalho afetado e prever o [registro assíncrono da observação](../curadoria/cobertura-da-entrevista.md). Uma exigência indispensável sem destino impede declarar o assunto resolvido. Os [artefatos do produto](../artefatos.md) continuam autônomos.

## Ensaio de mesa com a Hexa

As falas seguintes são hipóteses. A calculadora deste exercício tem uma restrição de Java e uma preferência de aparência que não estão no exemplo de Briefing usado nos testes do leitor.

| Momento | Calculadora desktop e console | ERP herdado |
| --- | --- | --- |
| Relato inicial | “Usaremos Java nos dois canais. Nenhum guarda histórico.” | “Usamos MySQL. Podemos migrar. Um cliente antigo precisa continuar funcionando.” |
| Pergunta que mais esclarece | “Quando você reabrir a janela ou o console, alguma configuração deve voltar?” | “Por quais interfaces esse cliente acessa o ERP hoje?” |
| Evidência adicional | “Só a janela lembra o tema, em arquivo.” | “Conhecemos a API.” Mais tarde, “Ele também precisa ler algumas tabelas diretamente por 90 dias.” |
| Próxima lacuna | “Usar arquivo é obrigatório ou é sua preferência?” Se já estiver confirmado, avançar. | “Quais tabelas e campos o cliente lê?” Em seguida, “A partir de qual evento contam os 90 dias?” |
| O que muda | A recuperação do tema no desktop ganha critério de aceite. Com arquivo obrigatório e suficiente, dispensar a seleção de banco para essa preferência. | Entra outra dependência do cliente. Conferir a compatibilidade das leituras e a estratégia de migração no período. |
| O que permanece | Java, canais, ausência de histórico e escopo do console. | MySQL como situação de origem, permissão de migrar e continuidade da API. |

A adoção de legado levanta os consumidores reais. O Briefing registra obrigações e preferências. A especificação detalha o comportamento observável. O planejamento escolhe a solução entre as alternativas permitidas. A verificação demonstra a recuperação do tema ou a compatibilidade das consultas no prazo. A Constituição só recebe princípios duradouros adotados explicitamente.

No ERP, o prazo pode começar na implantação ou no primeiro uso pelo cliente. Uma resposta que já confirme o marco elimina essa pergunta. O caráter temporário da leitura direta permite revisar a obrigação ao fim do período. A autorização de migração continua independente da estratégia técnica escolhida.

## Verificação com a implementação atual

O [catálogo](../../aplicacao/app/Knowledge/Service/KnowledgeCatalog.php) e o [leitor do Briefing](../../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php) foram exercitados com cópias isoladas. A [dimensão Interação humana](../../definitions/dimensions/human-interaction.json) contém 24 posições e 20 cartões distintos. Seis deles fazem parte do [repertório base](../../definitions/repertoires/discovery-briefing.json). Os demais cartões do Briefing estão nas [outras dimensões corporativas](arvore-corporativa.md). Por exemplo, `engineering.context` está no Briefing e em Tecnologia e arquitetura. `ui.coverage` ocupa três posições e está fora do Briefing.

| Experimento | Resultado observado |
| --- | --- |
| [Calculadora de exemplo](../../mh-docs/discovery/exemplo-calculadora.json) em revisão geral | 19 decisões aplicáveis já confirmadas. O total expressa registros entregues ao especialista. Não há 19 perguntas pendentes. |
| Colocar em aberto a existência de texto humano só no desktop | 16 decisões permanecem no recorte geral. As três de idioma do desktop aguardam a condição. As do console continuam disponíveis. |
| ERP simulado com uma API e uma nova leitura direta representadas por contextos distintos | Atualizar canais e adicionar o contexto de leitura acrescenta uma decisão de autenticação técnica. O registro da API é preservado. |
| Inverter os ramos de interface gráfica e terminal e incluir uma segunda dimensão com Contexto técnico e Autenticação técnica, sem mudar o repertório | O catálogo leu as duas dimensões sem avisos. As entradas da revisão foram idênticas antes e depois, com 19 decisões na calculadora original e 11 no ERP simulado com os dois acessos. |

Os dois exemplos de entrada foram validados contra o [schema do Briefing](../discovery/descoberta.schema.json). A aplicação atual avalia condições por vínculo de módulo. O ensaio introduziu os contextos explicitamente. A detecção automática da leitura direta em texto livre, o encaminhamento entre etapas e a reavaliação seletiva ainda são propostas.

**Próximo ensaio sugerido.** Entregar as mesmas evidências em ordens diferentes. Primeiro, revelar o prazo com a leitura direta. Depois, informar o prazo e seu marco já na primeira fala. Comparar os destinos e as perguntas restantes. A cobertura final deve coincidir e cada informação já suficiente deve poupar a pergunta correspondente.
