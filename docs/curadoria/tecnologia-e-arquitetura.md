# Tecnologia e arquitetura no SDD

> [!NOTE]
> Estudo da etapa 9. O parecer da [Hexa](../hexa.md) foi obtido no Chat corporativo, na conversa sobre Tecnologias da aplicação e Banco de dados. A consulta usou cenários descritos em texto e terminou em `completed / no_change`. A distribuição abaixo traduz o parecer em um desenho para discussão. A dimensão, os cartões candidatos e as condições novas ainda não foram publicados.

## O que fazer com Contexto técnico

Na [revisão anterior](tecnologias-e-banco.md), a Hexa propôs mudar a redação de **Contexto técnico**. No parecer seguinte recomendou conservar a pergunta atual. A segunda consulta tinha outro alcance e não incluía uma nova revisão do cartão. A primeira proposta continua pendente.

A [pergunta vigente](../../definitions/cards/engineering.json) menciona apenas obrigações. Já o critério de suficiência pede distinguir o que existe, o que é obrigatório e o que se prefere. Recomenda-se preservar o cartão e testar a redação com um ERP antes de decidir a publicação. O teste passa se a resposta registrar que o ERP usa MySQL hoje, que a migração é permitida e que a equipe prefere mantê-lo, sem obrigar o projeto a permanecer nele. A versão, a parte do produto e a origem da informação podem ser sondagens da mesma resposta.

## Onde termina um cartão

A Hexa deve conseguir mostrar **duas respostas plausíveis** em que uma decisão muda e a outra continua válida. Deve também identificar quem usará a diferença. Sem consequência para a entrevista, para o produto ou para outra etapa, cabe aprofundar a resposta existente. A [referência de curadoria](../../specialists/knowledge/mh-hexa-knowledge-curator/references/curate-knowledge.md) descreve o critério.

| Objeto | Exemplo de uso |
| --- | --- |
| Dimensão ou grupo | Tecnologia e arquitetura permite encontrar decisões técnicas. Backend, interface e integrações podem organizar a busca quando houver conteúdo suficiente. |
| Cartão | Compatibilidade durante a migração pode impor entregas mesmo com liberdade de trocar o banco. |
| Aprofundamento | “Até quando?” completa essa obrigação. Se versões tiverem compromissos independentes de suporte e testes, a compatibilidade por versão pode merecer cartão próprio. |
| Fato | A preferência de tema deve sobreviver ao encerramento neste dispositivo. A resposta fundamenta a continuidade local. O uso de banco segue em aberto. |
| Posição ou vínculo | A mesma ficha pode ser encontrada em outra dimensão ou consumida em outra etapa. Preserve a identidade da decisão e seu escopo. |

## Quais cartões usar

As linhas com IDs apontam para fichas existentes. As demais são candidatas para casos em que a decisão tiver vida própria. Uma posição nesta dimensão pode apontar para as decisões de [Dados e continuidade, Integrações ou Operação e qualidade](../repertorios/dimensoes.md). A propriedade da resposta permanece com a etapa que a obteve.

| Decisão e pergunta de entrada | Quem obtém e quando | Aprofundamento e uso posterior |
| --- | --- | --- |
| **Contexto técnico** · `engineering.context` · O que já existe e o que precisa permanecer? | Adoção levanta o ambiente. Briefing confirma obrigações e preferências relevantes. | Identificar papel, alcance e fonte. Planejamento consulta antes de comparar alternativas. |
| **Tecnologias da aplicação** · Há escolhas confirmadas distintas por parte do produto? | Briefing, quando uma escolha tiver destino ou revisão independente. | Uma escolha conjunta basta para a aplicação inteira. Usar escopos se serviço e interface puderem divergir. Planejamento resolve apenas o que estiver livre. |
| **Compatibilidade e transição** · O que precisa continuar funcionando durante a troca? | Adoção e Briefing, quando houver continuidade exigida. | Componentes, prazo e obrigação. Especificação descreve o efeito no uso. Planejamento propõe a transição e auditoria confere os resultados. |
| **Contratos de integração** · Com quem precisamos interoperar e o que preservar? | Briefing identifica compromissos externos. Especificação detalha comportamentos. | Reutilizar `machine.authentication` para autenticação técnica. Alterar a interface pode deixar intactos os contratos do BigHeads. |
| **Continuidade dos dados** · O que deve reaparecer ao reabrir e para quem? | Briefing aproveita necessidades manifestadas. Especificação obtém o comportamento ausente. | Dados, perfil, prazo e recuperação. Uma decisão de descarte independente justifica separar retenção. |
| **Sincronização** · O que precisa aparecer em outro dispositivo? | Especificação, se houver compartilhamento entre dispositivos. | Se houver edições concorrentes, esclarecer conflitos. Planejamento decide protocolo e topologia. |
| **Restrição de armazenamento** · Existe meio ou banco já exigido para estes dados? | Briefing, diante de indício de obrigação ou escolha já tomada. | Identificar escopo e fonte. Reaproveitar Contexto técnico se ele bastar. Uma versão pode ser sondagem. |
| **Meio de armazenamento** e, se independente, **Banco de dados** · Qual opção atende às necessidades em aberto? | Planejamento, por conjunto de dados que precise de solução. | A escolha de banco ganha autonomia quando o meio já está decidido e a escolha do produto ainda altera o plano. Com arquivo suficiente, dispensá-la. |
| **Princípio de arquitetura** · Que compromisso valerá entre entregas e como conferi-lo? | Constituição, somente com adoção explícita. | Delimitar alcance, exceções e forma de verificação. A versão de uma biblioteca instalada não cria uma regra duradoura. |
| **Qualidade** · `engineering.quality` · Que resultado precisa ser demonstrado? | Briefing identifica a exigência. Especificação torna o resultado verificável. | Precisão pode ganhar cartão próprio se mudar critérios de aceite independentemente do provedor ou da infraestrutura. |

Reaproveitar `operation.channels` para identificar os ambientes, `operation.constraints` para limites operacionais e `engineering.reuse` para necessidades compartilháveis. O [módulo de engenharia](../../definitions/cards/engineering.json) reúne decisões com propósitos diferentes. Sua presença no catálogo não obriga o entrevistador a perguntar sobre todas de uma vez.

### Passagem entre etapas

- **Adoção de legado** entrega o inventário e a fonte do que precisa ser preservado. Em produto novo, dispense o inventário de legado.
- **Briefing** aproveita essa evidência, registra escolhas, limitações, preferências e dúvidas. Um projeto com decisões registradas pode avançar sem perguntas sobre a stack.
- **Constituição** consulta compromissos de origem e registra princípios aprovados. A simples existência de MySQL 9 no MadHive não decide a política de dados da empresa.
- **Especificação e esclarecimentos** definem comportamentos e exemplos de aceite. Reabrem somente lacunas que afetem o resultado.
- **Planejamento** compara as alternativas permitidas. Registra em ADR as razões e consequências de escolhas relevantes. Design de interface detalha apenas canais presentes.
- **Análise, tarefas, implementação e verificação** usam critérios e decisões anteriores, apontam contradições e produzem evidência. Se houver divergência, encaminham a questão à etapa responsável.

## Como encurtar a entrevista

Antes de perguntar, verificar se a resposta cobre a mesma decisão, escopo e fonte ainda válida. Escolher a pergunta que mais reduz a incerteza do caso. A ordem dos grupos na tela serve à localização. A conversa pode começar em qualquer ponto já sinalizado pelo usuário.

O [ensaio de investigação com a Hexa](../repertorios/investigacao.md) acompanha uma resposta tardia na calculadora e no ERP. Também verifica o que acontece com a entrada do Briefing ao reorganizar a árvore corporativa.

| Situação conhecida | Próxima pergunta útil, se faltar a resposta | Ramo dispensado ou preservado |
| --- | --- | --- |
| Calculadora em Java sem histórico | Além dos cálculos, algo precisa reaparecer ao reabrir? | Se nada sobreviver, dispensar armazenamento de estado. Conservar a escolha de Java. |
| Só preferências em arquivo local | Quais preferências voltam para cada perfil? | Com arquivo suficiente e uso local, dispensar banco e sincronização. |
| ERP com migração permitida | Quais dados e integrações devem permanecer acessíveis durante a troca? | Manter continuidade e compatibilidade. Comparar bancos somente se a escolha permanecer aberta. |
| IDE com sincronização | O que acontece se dois dispositivos editarem o mesmo item offline? | Perguntar sobre conflitos apenas se houver edição concorrente. |
| Uso exclusivo de modelo externo | Quais dados podem sair e qual contrato precisa ser respeitado? | Dispensar treinamento próprio. Preservar a avaliação do resultado. |
| Treinamento próprio | Quais artefatos precisam ser reproduzidos e de que ponto é preciso retomar? | Abrir dados de treino, retomada e capacidade. Para cálculos críticos, definir resultado de referência e tolerância independentemente do modelo. |
| Estratégia de IA em aberto | Que limites de dados, custo, precisão ou reprodução condicionam a escolha? | Adiar detalhes exclusivos de cada alternativa. Se as duas coexistirem, tratar cada tarefa em seu escopo. |

> [!IMPORTANT]
> “Sem histórico” responde sobre cálculos. Preferências podem estar pendentes. Uma dispensa exige motivo e só alcança o ramo dependente. Se amanhã for preciso sincronizar o tema, revisar a antiga dispensa de sincronização e a suficiência do arquivo. Preservar a decisão sobre Java, os dados históricos e as decisões de outros escopos.

## Quando reorganizar a base

**Conservar** se o caso simples ficar bem coberto. **Ajustar localmente** se faltar uma posição, uma sondagem, uma condição ou um vínculo. **Reorganizar** se uma única hierarquia causar omissões ou obrigar o catálogo a repetir exceções. Um exemplo concreto já pode justificar a mudança.

Colocar continuidade sob Banco de dados esconde preferências em arquivo e antecipa uma escolha técnica na IDE. Começar pelo comportamento e consultar separadamente as restrições de origem atende aos dois casos. A prova de regressão é um ERP com banco obrigatório, que deve continuar registrando a obrigação mesmo antes de detalhar os dados.

Antes de mover ou dividir, conferir consumidores, vínculos, caminhos alternativos, ciclos, destinos duplicados e ramos inacessíveis. Preservar o ID ao mover a mesma decisão. Se o significado mudar, explicar a transição e manter a leitura das respostas anteriores. Comparar os percursos pelo número de intervenções realmente necessárias, pelas perguntas indevidas e pelas decisões relevantes perdidas. Uma entrevista mais curta que omite dados não satisfaz o teste.

### Limites da aplicação e próximo ensaio

Hoje o [repertório do Briefing](../../definitions/repertoires/discovery-briefing.json) aplica `when` ao vínculo de um módulo. A [implementação](../../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php) ainda não recebe um fato de persistência. Condicionar stack e banco juntos à necessidade de guardar dados ocultaria a stack da calculadora. Para experimentar o desenho, isolar os vínculos independentes e testar os três casos de aplicabilidade com dados tipados por escopo antes de automatizar a dispensa.

A hipótese de crescimento em mil a dez mil vezes orienta o desenho. A capacidade de operar nessa escala ainda precisa ser medida. Para a Hexa conseguir examinar um ramo sem carregar a base inteira, a evolução recomendada é localizar decisões por intenção, sinônimos e escopo, recuperar vizinhos e consumidores relevantes por revisão e ampliar a consulta quando faltarem evidências. Uma amostra permite apontar uma possível duplicidade. A confirmação exige examinar os demais usos. O produto continua com [documentação autônoma](../artefatos.md).
