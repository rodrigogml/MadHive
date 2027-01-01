# Abertura do Discovery Briefing

> [!NOTE]
> O [laboratório de entrevistas](../curadoria/laboratorio.md) exercita a abertura em memória com os cartões de entrada do [repertório](../../definitions/repertoires/discovery-briefing.json). A triagem de um projeto novo ainda precisa ser integrada à aplicação. O [piloto na interface](revisao.md) revisa decisões de um Briefing existente.

## Origem e alcance da comparação

Foram consultados a skill `skills/dev-pipeline/1-discovery-briefing/` do repositório `skillSapientAIDevelopment`, o pacote `catalog/TLF/tlf-sdd-1-discovery-briefing/` do BigHeads e o [especialista local](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) do MadHive.

O guia de entrevista original e o de referência TLF têm conteúdo idêntico. Os modelos de Briefing diferem apenas na indicação do próximo passo. Os dois guias cobrem oito dimensões. O modelo de documento separa escopo e prioridades em seções distintas. O roteiro já previa consulta sob demanda e uma única pergunta por vez.

O MadHive preserva as oito dimensões no repertório e acrescenta o reúso e as decisões condicionais de acesso humano, texto para pessoas e autenticação técnica. A [especificação de Discovery](README.md) descreve a abertura e o aceite. Na aplicação, Flora revisa um Briefing existente. No laboratório, ela conduz a abertura e entrega uma proposta que pode ser parcial. O [diagnóstico de profundidade](profundidade.md) mostra o que falta entre a abertura e a especificação.

## Roteiro proposto

**Projeto novo.** Antes de acionar a Flora, o MadHive oferece a escolha de um [modelo de aplicação](rascunhos-de-respostas.md#modelo-escolhido-na-criação-do-projeto). As respostas copiadas do modelo já fazem parte do projeto e conservam sua origem.

**Triagem pelo material disponível.** O sistema reúne fontes autorizadas, identifica o que já existe e fornece trechos relevantes com procedência. O Discovery distingue o que foi declarado, o que foi inferido e o que falta confirmar. Encontrar uma dependência de MySQL em um manifesto demonstra uso, sem estabelecer a obrigação de preservá-la. Se houver Briefing anterior, esclarecer se o trabalho é revisão ou nova versão quando o pedido for ambíguo.

| Situação | Condução |
| --- | --- |
| Produto novo, sem contexto | Uma pergunta ampla e cobertura das lacunas em todas as dimensões. |
| Descrição inicial rica | Aproveitar todas as respostas já dadas e perguntar apenas pelo que falta. |
| Documento de referência | Extrair as evidências disponíveis e confirmar as inferências com impacto na entrega. |
| Sistema existente | A adoção levanta o estado atual. O Briefing aproveita o inventário, identifica dependências e confirma os limites da mudança. |

**Abertura para produto novo**

> Conte com suas palavras o que você gostaria de conseguir fazer com o sistema. Se preferir, descreva uma situação de hoje que gostaria de resolver.

**Abertura para produto existente**

> O que funciona hoje, quem depende disso e o que precisa continuar funcionando durante a mudança?

### Oito referências fixas

O [percurso de abertura](../../definitions/investigations/discovery-briefing.json) fornece ao especialista os oito objetivos de cobertura mesmo que o usuário não empregue os termos do catálogo. Cada resposta pode resolver várias dimensões. As sondagens abaixo ilustram lacunas possíveis e só entram quando pertinentes.

| Dimensão original | Cartão disponível | O que conferir se ainda faltar |
| --- | --- | --- |
| Visão e Propósito | [Função ou propósito do projeto](../../definitions/cards/vision.project-purpose.json) e `product.purpose` | Função ou motivação do projeto, problema ou necessidade e público-alvo. O cartão anterior conserva os critérios de problema, beneficiário e resultado. |
| Usuários e partes interessadas | `product.actors` | Quem opera, quem decide prioridades e quem aceita a entrega. |
| Interfaces e canais | `operation.channels` | Por canal, públicos, dispositivos, conexão, versão de estreia e diferenças funcionais. |
| Escopo e prioridades | `product.priorities` | Essencial agora, posterior, explicitamente excluído e, em caso de conflito, o que pode ceder. |
| Restrições | `operation.constraints` | Limites de negócio e operação, infraestrutura e custos de uso pertinentes. Na [revisão para a nova árvore](roteiro-flora.md#critério-para-adaptar-a-skill-do-sapient), prazos de entrega, verba de desenvolvimento e gestão da equipe ficam fora dos cartões. |
| Contexto técnico | `engineering.context` | Ambiente em uso, infraestrutura, integrações, escolhas obrigatórias e preferências. |
| Qualidade e padrões | `engineering.quality` | Como demonstrar qualidade, incluindo desempenho, acessibilidade, testes, segurança, conformidade e observabilidade quando pertinentes. |
| Visão de futuro | `product.outlook` | Próximos seis a doze meses, riscos e mudanças que afetem decisões de hoje. |

Na abertura, `vision.project-purpose` é obrigatório. A mesma fala pode resolver os dois cartões da dimensão. Cada resposta tem destino próprio, `/topics/projectPurpose` para a função ou propósito e `/topics/purpose` para o cartão anterior. A revisão de um Briefing antigo preserva os tópicos existentes no documento.

O cartão `engineering.reuse` continua na cobertura do trabalho. Pode aproveitar uma necessidade compartilhada já identificada, como a mesma regra de cálculo para janela e console. O papel `observe` dispensa perguntas de reúso e conserva a evidência espontânea. Manter [idiomas, RTL e autenticação](README.md#assuntos-condicionais-do-piloto) dependentes do contexto.

## Entrevista por rodadas

> [!NOTE]
> O modo `iterativo` está disponível no [laboratório](../curadoria/laboratorio.md#entrevista-iterativa). A skill original prevê uma ou duas perguntas por dimensão e limita a entrevista inteira a dez perguntas na completa ou sete na focada ou adaptada. O guia apresenta nove perguntas, com a segunda de escopo condicionada à complexidade do projeto. O MadHive preserva o limite por dimensão a cada rodada.

### Planejar e conduzir

1. **Ouvir o relato inicial.** Aproveitar a descrição recebida em todas as dimensões pertinentes. No laboratório, Melvin já abre com esse relato espontâneo, sem consumir uma pergunta de Flora.
2. **Planejar por decisão.** Para cada dimensão, identificar evidências, contradições, dispensas justificadas e o que falta para cumprir os critérios dos cartões aplicáveis ao Briefing. Escolher a lacuna de maior consequência em cada dimensão. O plano pode mudar após cada fala.
3. **Distribuir a atenção.** Fazer uma pergunta por vez. Tratar primeiro as decisões que afetam a primeira entrega e depois as de prioridade baixa. Dentro de cada grupo dar a cada dimensão elegível uma oportunidade antes de repetir. Admitir uma segunda pergunta imediata na mesma dimensão se a resposta desbloquear outros assuntos ou resolver uma ambiguidade que comprometa as próximas perguntas. Contar por dimensão principal, inclusive quando houver vários canais ou módulos.
4. **Reavaliar.** A cada resposta, cancelar perguntas já atendidas, ativar ramos pertinentes e reabrir apenas decisões afetadas. No fim da rodada, conferir as oito dimensões e os ramos ativos. Repetir apenas onde houver uma pergunta capaz de reduzir uma incerteza relevante. Não há limite global fixo no modo iterativo.
5. **Respeitar a pausa.** Se o cliente disser que não sabe ou preferir adiar, registrar a dúvida, o impacto e o que permitiria retomá-la. Evitar repetir a pergunta sem nova evidência. Se a rodada não produzir avanço, apresentar os impedimentos e combinar a retomada. O cliente pode interromper a qualquer momento.

### Prioridade por impacto

O [repertório da Flora](../../definitions/repertoires/discovery-briefing.json) indica a prioridade inicial. A cada fala, Flora ordena as questões pelo impacto esperado. O MadHive reserva para o fim da rodada os detalhes de prioridade baixa enquanto as demais dimensões ainda puderem avançar. Um detalhe obrigatório continua contando para o mínimo. Por exemplo, suporte a traduções e direção da escrita têm prioridade baixa no Briefing. Isso não altera a definição corporativa dos cartões.

Quando uma fala indicar que um detalhe condiciona a primeira entrega, Flora pode antecipar uma decisão. No [ensaio com anúncios em árabe](../curadoria/prioridade-flora.md), a própria comparação dos originais dependia da direção de leitura. A justificativa vale para o canal citado e para aquele plano. A resposta pode esclarecer a necessidade, alterar a prioridade ou deixar uma pendência. O limite de duas perguntas por dimensão permanece em vigor.

### Mínimo e aprofundamento

Flora avalia a decisão inteira após cada fala. Se duas soluções compatíveis com o relato levarem a ações diferentes ou a critérios de aceite incompatíveis na primeira entrega, ainda há uma decisão a esclarecer. A [coleta de peças](../curadoria/suficiencia-flora.md) exemplifica o caso. Entender quando uma operação pode ser repetida deixa em aberto o que permite reconhecer que ela deu certo. Se uma resposta já esclarecer ambas as situações, o especialista aproveita a evidência sem repetir a pergunta.

O [repertório](../../definitions/repertoires/discovery-briefing.json) classifica o cartão no vínculo com o trabalho e o contexto. Uma decisão pode ser obrigatória na Especificação e estar fora do Briefing. O campo `coverage: required` exige registro e `priority` orienta a ordem. Os dois campos permitem, por exemplo, uma pendência registrada em um cartão de baixa prioridade. Para decidir se já há informação suficiente, Flora examina o conteúdo e a fonte. O MadHive aplica a exigência definida por `requirement`.

| Tratamento | Critério para avançar |
| --- | --- |
| Obrigatório | Resolver as decisões aplicáveis com evidência suficiente ou justificar a inaplicabilidade. Uma hipótese ou resposta parcial mantém visível a lacuna e o que ela impede especificar. |
| Preferencial | Explicar que precisão adicional a resposta traria. Oferecer o aprofundamento quando o mínimo estiver satisfeito. Se surgir uma dependência que mude a entrega, explicitar o motivo e tratar a decisão afetada como necessária. |
| Observacional | Aproveitar a informação espontânea. A ausência dessa informação dispensa perguntas e não retém a entrevista. |

Uma pendência bloqueia somente o escopo que depende dela. O cliente pode encerrar com uma versão parcial. A suficiência para iniciar a especificação de uma funcionalidade, a [cobertura completa do registro](README.md) e a aprovação do cliente são verificações distintas.

Para conferir a função principal, Flora acompanha um [cenário de uso](../curadoria/cenarios-de-uso.md) desde a situação que dispara a necessidade até o resultado que o cliente espera observar. Se entender uma passagem do episódio mudar a primeira entrega ou o aceite, Flora pode investigar essa lacuna em uma das perguntas da dimensão correspondente. Um episódio já suficientemente claro dispensa perguntas adicionais.

**Exemplo hipotético a partir do [caso da recepção](../curadoria/recepcao-progressiva.md).** Na primeira rodada, investigar como quem chega distingue mudanças recentes das pendências antigas. Se for preciso acompanhar o que cada pessoa viu, retomar a identificação individual e verificar a compatibilidade com a consulta livre. Se basta enxergar pendências atuais, dispensar o ramo de leitura individual. A fonte da informação e a passagem da planilha para o primeiro dia de uso ainda merecem revisão em suas próprias dimensões.

### Consolidação

- Aproveitar as respostas do modelo escolhido na criação quando forem aplicáveis, suficientes e coerentes. Usar coleções apenas consultadas durante a entrevista para sugerir respostas.
- Apresentar a síntese na linguagem do usuário, com as fontes, as inferências a confirmar, o impacto das pendências e o que ficou fora da entrega. Distinguir a revisão pontual da aprovação de uma versão do documento.
- Manter no MadHive o vínculo com os cartões. A [documentação do produto](../artefatos.md) continua autônoma em `mh-docs/`. Os caminhos de saída das referências históricas pertencem a outros projetos.

## Exemplos de encaminhamento

**Calculadora.** “Será em Java, com janela e console, sem histórico.” Aproveitar canais e restrição se confirmada. Perguntar pela paridade entre eles se estiver em aberto. A dispensa do histórico dos cálculos preserva a dúvida sobre preferências entre sessões. Um cartão de tema inicial trata do primeiro uso. A recuperação do último tema é outra questão.

**ERP.** “Podemos trocar o MySQL, mas uma planilha puxa pedidos por fora.” Esclarecer como os pedidos chegam à planilha. CSV manual e consulta direta implicam dependências diferentes. O cartão de autenticação técnica da API não resolve a autenticação de uma conexão adicional.

A [busca híbrida](../repertorios/busca-hibrida.md) auxilia nos aprofundamentos e na localização de sugestões. O sistema resolve os oito objetivos iniciais diretamente pelo repertório.
