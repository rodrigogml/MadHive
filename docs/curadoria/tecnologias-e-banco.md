# Tecnologias da aplicação e Banco de dados no SDD

> [!NOTE]
> Parecer da [Hexa](../hexa.md) na etapa 9. A conversa **Tecnologias da aplicação e Banco de dados no SDD do MadHive** está no Chat corporativo. A proposta sobre **Contexto técnico** aguarda decisão do fundador. A extensão com dois cartões foi testada apenas em uma cópia do catálogo.

## O que já está definido

O [rascunho do Briefing](../../mh-docs/discovery/madhive.json) contém três decisões técnicas confirmadas. Cada uma tem fonte própria. O [schema v0.1](../discovery/descoberta.schema.json) exige `technicalContext` e aceita os outros dois tópicos como decisões de texto adicionais.

| Tópico do Briefing | Informação já disponível | Vínculo atual ao conhecimento |
| --- | --- | --- |
| Contexto técnico | Papéis do BigHeads, MadHive e TLF, migração dos especialistas e interoperabilidade. | [`engineering.context`](../../definitions/cards/engineering.json) → `/topics/technicalContext` |
| Tecnologias da aplicação | PHP 8.5, Laravel 13, Vue 3 e demais tecnologias aprovadas, API JSON, executor PHP do BigHeads e fila inicial em MySQL. | `/topics/applicationStack` sem cartão vinculado |
| Banco de dados | MySQL 9 para persistência. Na instalação local, schema próprio e contas específicas. | `/topics/database` sem cartão vinculado |

A escolha do banco de persistência tem confirmação própria. O uso do MySQL para a fila, por si só, não permitiria deduzi-la. A menção à instalação local descreve o ambiente do banco. O acesso ao MadHive continua remoto.

**Recomendação da Hexa.** Reutilizar as decisões confirmadas e esclarecer apenas lacunas ou mudanças. Considerar as perguntas específicas na extensão quando houver necessidade de orientar essas decisões separadamente. Para incluí-las no repertório da empresa, verificar se outros produtos compartilham a intenção, o tipo de resposta e as condições de aplicação.

## Como distribuir o trabalho

| Etapa | Pergunta que orienta o especialista | Exemplo no MadHive |
| --- | --- | --- |
| Briefing | O que já existe, foi decidido, é obrigatório ou permanece como preferência? | Preservar a adoção de Laravel e MySQL com as fontes e o alcance de cada decisão. |
| Constituição | Qual compromisso duradouro o projeto adotou e como será verificado? | A compatibilidade com os contratos do BigHeads e o isolamento de acesso aos dados são candidatos. Para cada princípio, definir alcance, força e verificação antes de adotá-lo. |
| Especificação e esclarecimentos | Que comportamento o produto precisa garantir? Qual ambiguidade mudaria esse comportamento? | Por exemplo, esclarecer quais conversas devem reaparecer ao reabrir o projeto e quem pode consultá-las. |
| Planejamento | Que implementação satisfaz o comportamento dentro das restrições aceitas? | Modelar tabelas, índices, migrações e filas. Se houver liberdade de escolha em outro projeto, comparar as alternativas de armazenamento. |
| Registro de decisão de arquitetura (ADR) | Qual escolha pontual merece ter suas razões e consequências preservadas? | Registrar a comparação entre Laravel e Symfony se for útil. Para MySQL, recuperar a justificativa efetiva antes de alegar que outras opções foram avaliadas. |

Uma versão aprovada para este projeto não se torna padrão para todos os produtos. Uma preferência por reúso pode orientar o planejamento. Uma tecnologia encontrada em um legado demanda confirmação de que precisa ser preservada antes de entrar como restrição.

A divisão segue o [fluxo de referência do SDD](../discovery/README.md) e as [instruções de curadoria](../../specialists/knowledge/mh-hexa-knowledge-curator/references/curate-knowledge.md). Constituição, especificação, esclarecimentos e planejamento seguem os trabalhos de referência do BigHeads em `catalog/TLF/`. A consulta não executou esses especialistas.

## Quando perguntar sobre banco

A entrevista aproveita o que o usuário já disse. Se faltar contexto, uma sondagem útil é “Que informações precisam continuar disponíveis quando o produto for usado de novo?”. A resposta identifica uma necessidade funcional. Só cabe aprofundar o banco no Briefing se houver uma decisão ou restrição a esclarecer.

| Situação | Conduta na entrevista |
| --- | --- |
| Calculadora sem histórico nem preferências persistentes | Pular a pergunta de banco. Se a cobertura exigir registro, indicar a dispensa e o motivo. |
| Preferências salvas em arquivo | Reconhecer a persistência em arquivo. Se isso cobre todo o escopo, registrar a dispensa de banco próprio. |
| Histórico obrigatório, armazenamento livre | Especificar quais dados recuperar. Deixar a escolha do meio ao planejamento. Se ainda houver dúvida sobre uma restrição, registrar a pergunta pendente. |
| Sistema herdado com um banco instalado | Distinguir “usamos esse banco” de “temos de preservá-lo”. Esclarecer a exigência e seu alcance quando relevante. |
| MadHive com decisões confirmadas | Aproveitar a fonte já registrada. Evitar repetir a entrevista ou transformar a escolha em uma regra corporativa. |

A [cobertura do repertório](../repertorios/cartoes.md#aplicação-suficiência-e-revisão) distingue uma pergunta dispensada, uma decisão já atendida e uma pendência. No Briefing, `confirmed` requer valor e fonte, `not_applicable` requer motivo e `pending` requer uma pergunta específica.

## A proposta recebida no Chat

A consulta real usou o cartão corporativo **Contexto técnico**, os metadados do módulo e o trecho do repertório que o consome. A mensagem acrescentou os dados dos tópicos e a conferência dos vínculos. A Hexa respondeu com `completed / change_proposed` e uma única proposta estruturada para `engineering.context`.

| Redação | Pergunta |
| --- | --- |
| Vigente na consulta | Quais tecnologias, integrações ou padrões já são obrigatórios? |
| Proposta da Hexa | Que tecnologias, integrações ou padrões já são usados no ambiente do projeto, e quais precisam ser mantidos ou adotados por decisão confirmada? |

[Comparação da resposta real no celular, tablet e desktop](contexto-tecnico.png). A captura usou o histórico em ambiente de teste com consultas somente de leitura.

## O que muda nos dois navegadores

O [ensaio anterior](ensaio-tecnologias.json) sugeriu um módulo específico do MadHive. A resposta atual condiciona essa ampliação à necessidade de cobertura. As duas perguntas abaixo são sugestões textuais da Hexa. O comando **Aprovar** da conversa se refere exclusivamente à nova redação de **Contexto técnico**.

| Pergunta sugerida para uma eventual extensão | Quando a resposta basta |
| --- | --- |
| Quais tecnologias da aplicação já foram definidas para este projeto? | Identifica as tecnologias, seu uso e a fonte da decisão. “Talvez Laravel” ainda pede distinção entre preferência e escolha. |
| Qual banco a aplicação precisa usar por uma decisão já confirmada ou por uma restrição do ambiente? | Identifica o banco, as condições de uso e a fonte. “Precisamos salvar dados” por si só mantém o meio de armazenamento em aberto. |

Foram exercitados três cenários em Chromium com a interface do MadHive e cópias isoladas das definições. O [leitor do catálogo](../../aplicacao/app/Knowledge/Service/KnowledgeCatalog.php) validou cada composição. O cartão de Autonomia do Favo permaneceu acessível em todas.

| Cenário | Cartões de definição da empresa | Ver cartão no Briefing do MadHive |
| --- | --- | --- |
| Vigente | 34 cartões. Contexto técnico está em **Todos os cartões**, fora da árvore de Interação humana. | Contexto técnico tem ficha. Os dois tópicos adicionais mostram **Sem cartão vinculado**. |
| Somente a redação da Hexa | Mesmos 34 cartões, com a nova pergunta na ficha de Contexto técnico. | A nova pergunta aparece em Contexto técnico. Os outros dois destinos continuam sem ficha. |
| Extensão experimental | Mesmos 34 cartões, sem incluir definições específicas do projeto. | Tecnologias da aplicação abre `madhive.application-stack`. Banco de dados abre `madhive.database`. |

O teste da extensão usou uma entrada de `bindings` para o módulo `madhive.technology`, com dois destinos em `targets`. O [contrato](../../definitions/schemas/repertoire.schema.json) aplica `when` ao vínculo do módulo. Condicionar esse módulo inteiro à persistência ocultaria também as tecnologias da aplicação. Se for preciso automatizar a dispensa, isolar a condição de banco e distinguir necessidade de persistência de obrigação de usar um banco. A simulação verificou a navegação, sem automatizar essa decisão.

> [!IMPORTANT]
> Um vínculo criado hoje indica qual ficha explica a decisão atual. A fonte preservada no Briefing continua sendo a evidência da resposta histórica. A [publicação de uma pergunta](../../aplicacao/docs/chat.md#publicar-a-pergunta-aprovada) não cria cartões, módulos ou vínculos.
