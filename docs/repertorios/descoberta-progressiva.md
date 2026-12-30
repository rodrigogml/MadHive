# Descoberta progressiva dos cartões

> [!NOTE]
> Estudo da etapa 9 com a Hexa. A [investigação do especialista](investigacao.md) separa o catálogo, as responsabilidades do trabalho e o percurso de uma conversa. O [laboratório](../curadoria/laboratorio.md#seleção-progressiva) já compõe recortes por canal a partir dos vínculos do Briefing. A busca automática em toda a base continua em estudo.

## O que a Flora recebe no laboratório

O trabalho de extração lê a fala atual, a pergunta anterior, o estado dos canais e os identificadores dos cartões de cada ramo com a pergunta que determina sua aplicabilidade. Ele entrega mudanças acompanhadas da evidência literal. O MadHive confere o trecho, a unicidade dos destinos e os tipos de resposta. Apenas módulos com pelo menos um canal ativo são carregados para detalhar os cartões. O vínculo vem do [repertório](../../definitions/repertoires/discovery-briefing.json).

Na entrevista, a primeira chamada recebe os objetivos globais e os cartões dos ramos ativos. A cada resposta, o MadHive envia as fichas novas ou alteradas e os caminhos a retirar na mesma sessão. Se o console passar a ser uma integração sem texto para pessoas, os cartões de idiomas daquele console saem do recorte. Os do desktop continuam válidos, inclusive uma negativa sobre RTL. A reabertura de um ramo exige conferir novamente suas respostas.

O encerramento da abertura permite uma síntese parcial. Idiomas da primeira entrega, traduções futuras e RTL permanecem decisões do Briefing nos canais com texto para pessoas. O planejamento técnico define como implementá-las.

## Quem precisa conhecer a base

O MadHive conserva o catálogo e acompanha a cobertura fora do prompt. O especialista recebe as decisões pertinentes ao assunto, interpreta a fala, verifica a suficiência da evidência e escolhe a próxima pergunta. Suspeitas de lacuna seguem a proposta de [curadoria assíncrona](../curadoria/cobertura-da-entrevista.md). A entrevista prossegue sem consultar a Hexa.

| Informação | Onde fica | Quando entra na conversa |
| --- | --- | --- |
| Índice dos cartões por revisão | MadHive. Derivado de ID, título, intenção, pergunta, critérios de suficiência, posições e vínculos. | Consultar no servidor. Carregar o texto das definições escolhidas. |
| Cobertura do trabalho | Repertório, extensões pertinentes, condições e destinos resolvidos por escopo. | Enviar pendências e esclarecimentos que afetem o assunto. Guardar os demais para conferência. |
| Estado do projeto | Decisões, fontes, contexto e revisão do artefato. | Recuperar os valores que sustentam ou contradizem a fala. Conservar o histórico acessível para verificar a fonte. |
| Entrevista | Fala atual, pergunta anterior quando necessária, opções e sugestões aplicáveis. | Entregar em conjunto com as fichas necessárias. Uma resposta espontânea pode cobrir várias decisões. |

O índice pode ser reconstruído por código quando a definição ou o vínculo mudar. A proposta é comparar busca textual, vetorial e híbrida desde o primeiro piloto. O [ensaio de busca e acesso dos especialistas](busca-hibrida.md) mostra o resultado local e distingue indexação, consulta e curadoria. A cobertura obrigatória deve continuar verificável mesmo com a busca indisponível.

## Seleção antes de uma chamada

1. **Delimitar o pedido.** Identificar trabalho, projeto, artefato, revisão e contextos. Em uma revisão iniciada pelo navegador, resolver primeiro a referência selecionada. Em uma conversa livre, partir do objetivo do trabalho e dos fatos já disponíveis.
2. **Garantir a entrada no assunto.** Localizar pelo repertório as decisões necessárias e as condições em aberto que podem liberar vários ramos. A pessoa pode desconhecer o termo técnico ou nunca mencionar uma exigência. A pergunta de entrada vem da responsabilidade do trabalho.
3. **Procurar pistas na fala.** Buscar candidatos no índice por intenção e termos da conversa. Examinar os vínculos, o contexto e os consumidores. Uma definição próxima pode explicar a fala e ainda assim pertencer a outro trabalho. A posição na lista de resultados nunca autoriza gravar uma decisão.
4. **Montar um lote coerente.** Incluir definições completas, valores, fontes e dependências diretamente relevantes. Reunir cada destino uma vez. Usar a revisão e o caminho expandido dentro do artefato para distinguir decisões repetidas. Quando o assunto exceder o espaço disponível, priorizar o esclarecimento que resolve mais dependências e manter as demais lacunas para o próximo recorte.
5. **Interpretar e conferir.** O especialista pode descartar um candidato pelo significado, esclarecer ambiguidade ou aproveitar a evidência. Uma informação nova pede a revisão dos destinos afetados. Antes de encerrar o trabalho, o MadHive confere as obrigações por destino, independentemente do que a busca encontrou.

A busca do turno pode parar assim que houver base para propor uma decisão ou fazer a próxima pergunta útil. A conclusão do trabalho exige que as pendências indispensáveis estejam resolvidas. Uma decisão confirmada como negativa, uma dispensa fundamentada e uma condição desconhecida têm efeitos diferentes. O silêncio deixa a dúvida em aberto.

### Duas conversas de exemplo

| Momento | Seleção pertinente | O que esclarece ou evita |
| --- | --- | --- |
| Calculadora em Java, janela e console, sem histórico | Canais, contexto técnico e a evidência sobre histórico. A continuidade de outras preferências ainda está em aberto. | “Quando você reabrir a janela ou o console, alguma configuração precisa voltar?” Evita detalhar o armazenamento de cálculos. |
| “Só a janela deve lembrar o tema em arquivo.” | Recuperação da preferência no desktop e eventual restrição de armazenamento. Preservar a negativa sobre o histórico nos dois canais. | “Usar arquivo é obrigatório ou é uma preferência?” Perguntar apenas se a força da escolha ainda importar. |
| ERP em MySQL com migração permitida e cliente via API | Ambiente encontrado, permissão de migração e compromisso de continuidade. | “Além da API, como esse cliente obtém os pedidos?” Registrar uma interface conhecida não prova que a lista esteja completa. |
| “Uma planilha puxa os pedidos por fora.” | Fala original, consumidor e interfaces conhecidas. | “Como os pedidos chegam à planilha hoje?” Adiar perguntas sobre tabelas. |
| “Alguém exporta um CSV e abre na planilha.” | Contrato da exportação para esse consumidor. | Preservar a API. A resposta não exige abrir uma conexão direta ao banco. |
| “Ela lê tabelas diretamente por 90 dias.” | Dependência adicional, continuidade temporária e autenticação técnica desse acesso quando existir destino. | Perguntar pelas tabelas e campos. Se faltar o marco inicial dos 90 dias, esclarecê-lo depois. Preservar a permissão de migrar. |

Esses assuntos atravessam etapas. O Briefing registra restrições e escolhas de origem. A adoção de legado confirma os consumidores. A especificação obtém o comportamento observável. O planejamento continua responsável pelas opções livres. Se faltar uma definição adequada, conservar a evidência no destino compatível ou como pendência na conversa, identificar quem precisa dela e registrar separadamente a suspeita de lacuna. O artefato continua [autônomo](../artefatos.md).

### O que acontece quando a busca erra

Em um ensaio local de palavras inteiras sobre título, intenção, pergunta e suficiência, “tema” recuperou [Tema inicial](../../definitions/cards/appearance-initial-theme.json) e [Controle da aparência](../../definitions/cards/gui-personalization.json). “Arquivo” recuperou a ficha de logotipo gráfico. A recuperação da última escolha após encerrar a aplicação continua sem ficha específica nesses resultados. “Planilha” e “CSV” não encontraram correspondências. O critério de suficiência permite rejeitar um resultado próximo. A ausência de resultados mantém a necessidade em investigação.

No ERP, retiramos deliberadamente o acesso direto dos candidatos, mantendo a API. O ID `machine.authentication` continuou presente. Ao confrontar os caminhos com o repertório aplicado ao documento, apareceu a omissão de `/contexts/leitura/machineAccess/decisions/authenticationRequired`. A consulta a `contexts.leitura.machineAccess` recuperou uma decisão pendente. O caminho de `api` estava confirmado. A conferência depende de a leitura já ter sido identificada como contexto. A descoberta de um acesso ainda desconhecido exige investigar a fala e as fontes disponíveis.

## Ensaio de tamanho do prompt

Usamos o [leitor do Briefing](../../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php) e o [serviço de execução](../../aplicacao/app/Execution/Service/SpecialistExecutor.php) com o executor PHP instalado. Um transporte simulado capturou as chamadas preparadas e devolveu `no_change`. Medimos os bytes UTF-8 de `prompt` e `developerInstructions` antes da inferência. As instruções ocuparam 7.788 bytes por chamada nesse ambiente.

| Caso e pedido | Amplo, uma chamada | Uma chamada por referência | Lote manual, uma chamada |
| --- | ---: | ---: | ---: |
| Calculadora, canais e contexto técnico | 26.344 | 18.279 em 2 chamadas | 10.076 |
| ERP, 2 contextos | 15.940 | 35.784 em 4 chamadas | 11.377 |
| ERP, 10 contextos | 23.046 | 35.784 em 4 chamadas | 11.377 |
| ERP, 100 contextos | 103.148 | 35.784 em 4 chamadas | 11.377 |

- **Calculadora.** Usamos o [exemplo existente](../../mh-docs/discovery/exemplo-calculadora.json) e o pedido “As duas versões devem usar Java. Rever canais e tecnologias.” O lote manteve `topics.channels` e `topics.technicalContext`. A revisão ampla incluiu as 19 decisões e uma sugestão de idiomas.
- **ERP.** O caso sintético tinha os nove tópicos globais, a API com autenticação confirmada e a leitura direta com autenticação pendente. Acrescentamos outros contextos técnicos independentes para variar o volume. O pedido foi “Rever canais, contexto técnico e autenticação da API e da leitura de tabelas.” O lote acrescentou às duas referências globais `contexts.api.machineAccess` e `contexts.leitura.machineAccess`. A revisão geral cresceu de 11 para 109 decisões.
- **Composição experimental.** Para preparar o lote, filtramos em memória os caminhos da entrada ampla pelas referências escolhidas, mantivemos os registros integrais e removemos sugestões sem relação com o pedido. Conferimos a igualdade de cada registro com o recorte individual. O executor aceitou a entrada estruturada. O serviço atual ainda não oferece esse seletor.
- **Controle de fragmentação.** Com o pedido “Rever.”, o conjunto completo de 19 decisões da calculadora ocupou 26.289 bytes em uma preparação geral e 123.829 na soma das 13 referências disponíveis. Ambas continham os mesmos destinos e valores. A repetição do contexto e das instruções elevou o volume em cerca de 4,7 vezes.

> [!IMPORTANT]
> Os números medem texto preparado. Não representam tokens faturados, preço, histórico da sessão, schema de saída, capacidade de busca ou qualidade das respostas. Os documentos sintéticos foram validados contra o schema. Os contextos foram declarados explicitamente. A escala do catálogo corporativo e a latência de seleção continuam por medir.

## Limite do piloto e próximo passo

Hoje o [Discovery](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) revisa um documento existente. O [serviço de revisão](../../aplicacao/app/Discovery/Service/BriefingReviewService.php) recebe uma referência ou prepara uma revisão geral. Em `needs_creator`, a retomada conserva a entrada original. O [comparador](../../aplicacao/app/Briefing/Service/BriefingProposal.php) limita propostas aos destinos recebidos. Uma nova necessidade fora do recorte exige concluir a interação em curso e preparar outra execução com as evidências pertinentes. Uma solicitação interna de busca pelo especialista dependeria de evolução do contrato.

O próximo ensaio recomendado é executar a seleção automática em paralelo à vigente e comparar com lotes esperados por caso antes de usá-la nas chamadas. Medir omissões de decisões obrigatórias, inclusão de assuntos indevidos, repetição de perguntas, chamadas, volume total e tempo de preparação. Repetir com alterações na ordem das falas e com termos leigos. Só ampliar a recuperação quando os erros observados justificarem.
