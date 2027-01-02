# Roadmap do MadHive · Da demanda à entrega de software

O objetivo é operar uma [software house com especialistas de IA](analise-inicial.md) em uma [IDE web por projeto](ide-de-projeto.md). O fundador acompanha conversas, decisões, artefatos, código, versões, testes e entregas. Cada demanda conserva seu responsável, o que foi autorizado e as evidências de aceite, inclusive quando um workflow termina com trabalho pendente. O próprio [MadHive](../mh-docs/discovery/madhive.json) é um dos primeiros produtos atendidos.

O MadHive é o software que controla acesso, contexto, chamadas e registros. O [Favo](favo.md), Diretor de Operações, coordenará os encaminhamentos. Os especialistas produzem ou revisam as entregas. O BigHeads fornece os contratos, o executor e o catálogo de origem. O The Last Fool (TLF) orquestrará os processos com várias atividades. A empresa adapta os pacotes em [specialists/](../specialists/) à medida que precisar de cada competência.

> [!IMPORTANT]
> **Prioridade atual · Etapa 9.** A partir do [contrato das respostas por cartão](discovery/rascunhos-de-respostas.md), definir o registro da navegação, a montagem da árvore do projeto e a síntese. Conferir a cobertura com as auditorias do [Briefing](discovery/auditoria-cobertura-briefing.md) e da [Constituição](discovery/auditoria-cobertura-constituicao.md). Adaptar a Flora a esse modelo, validar a cobertura de Discovery e só então retirar a estrutura anterior. O [treinamento com Abel](curadoria/aula-flora.md) permanece como referência para a evolução posterior dos especialistas.

## Situação atual

Em **Sistema → Conhecimento**, abra o menu **Base de Conhecimento**. Em **Especificação de software**, [Cartões de definição](repertorios/navegador-corporativo.md) permite percorrer a árvore corporativa sem depender de um projeto. O mesmo menu dá acesso à [Iconografia](../aplicacao/docs/iconografia.md) em **Padrões de interface**. As decisões de cada projeto ficam em **Projeto → Artefatos → Especificações → Discovery Briefing**.

As etapas 1 a 8 entregaram os dois navegadores e o [Chat corporativo](../aplicacao/docs/chat.md). Em **Interação humana → Canais → Revisar**, peça à Hexa uma redação final para a pergunta. É possível comparar, aprovar e publicar essa redação. O [envio no Chat](../aplicacao/app/Conversation/Service/ChatService.php) ainda é corporativo e dirigido à Hexa. O [Briefing na área de trabalho](../aplicacao/resources/js/workspace/ProjectBriefing.vue) abre em leitura.

## Primeira entrega completa de Discovery

Abrir um projeto recém-cadastrado, conversar com o Favo ou diretamente com a Flora, publicar o primeiro Briefing e revisá-lo por cartão. Após reiniciar o MadHive, o usuário deve reencontrar a conversa, a versão vigente, suas pendências e o motivo de cada mudança. Quem receber a pasta do produto deve entender as decisões sem instalar o MadHive.

## De onde partimos

| Base existente | O que falta entregar |
| --- | --- |
| [Área de trabalho](../aplicacao/docs/navegacao.md) web autenticada, projetos no MySQL, pasta do servidor, janelas, temas e configuração do Codex. | Manter conversas da empresa e de projetos no mesmo sistema, cada qual com contexto e histórico próprios. |
| [Hexa](../specialists/knowledge/mh-hexa-knowledge-curator/specialist.md) revisa um cartão por vez. O Chat compara a pergunta, prepara ajustes e permite publicar a redação aprovada. | Avaliar a pergunta de Contexto técnico e, separadamente, a utilidade de dois cartões na extensão do MadHive. |
| [Navegador corporativo](../aplicacao/resources/js/knowledge/KnowledgeBrowser.vue) com árvore, busca, catálogo completo e condições do caminho. | Validar a navegação e a leitura das fichas com o fundador. |
| [Navegador de Briefing](../aplicacao/docs/navegacao.md#decisões-e-cartões-de-definição) com árvore, busca, filtros por decisão e consulta do cartão vinculado. | Validar a leitura. Integrar **Revisar** e **Iniciar Discovery** à conversa nas etapas seguintes. |
| [Piloto da calculadora](piloto-briefing.md) com painel de conversa ajustável, fila, recibos, continuação de pergunta e comparação de proposta. | Preservar os ensaios de regressão ao integrar o Discovery ao Chat do projeto. |
| [Flora](discovery/revisao.md) revisa decisões pelo [serviço de execução](execucao-de-especialistas.md). O [laboratório](curadoria/laboratorio.md) exercita também extração, planejamento por rodadas e entrevista com Melvin. | Trazer a entrevista ao Chat de projeto e definir o contrato para criar o primeiro documento. |
| [Protótipo de conversa](conversas.md) com vários participantes e [definição do Favo](favo.md). | Implementar o pacote do coordenador, os limites de acesso e o encaminhamento na conversa real. |

## Duas árvores para duas perguntas

| Consulta | O que mostra | Onde fica a informação |
| --- | --- | --- |
| **O que este projeto decidiu?** | No Briefing, assunto ou canal → grupo → decisões, fontes e pendências. **Ver cartão** abre a definição vinculada à decisão. | Artefato autônomo em `mh-docs/discovery/` na pasta cadastrada. |
| **Que conhecimento a empresa possui?** | No [navegador corporativo](repertorios/navegador-corporativo.md), dimensão → grupos → cartões com perguntas, condições e critérios. Os repertórios mostram em quais trabalhos cada definição é usada. | Arquivos corporativos em [definitions/](../definitions/), independentes do projeto aberto. |

Um cartão visual pode reunir várias decisões. **Web → Idiomas e escrita**, por exemplo, reúne idiomas de estreia, preparação para outras línguas e RTL. O repertório associa uma pergunta a cada decisão. A ligação entre as árvores pertence ao MadHive. Consultar, buscar ou navegar entre elas não consome uma chamada ao modelo.

O [artefato do produto](artefatos.md#autonomia-da-documentação-do-produto) registra a decisão por extenso, seu contexto, origem e justificativa conhecida. Distingue uma resposta negativa de uma pendência ou de uma dispensa justificada. Identificadores de cartões corporativos, templates e instruções de especialistas ficam nos registros internos de produção.

## Sequência de implementação

### 1. Navegar pelo conhecimento da empresa

O [navegador corporativo](repertorios/navegador-corporativo.md) está implementado. Para validar, abra **Operação direta → Terminal → Modo de uso do terminal**. Confira os dois ramos de uso, depois procure **Correção após erro** no catálogo e alterne entre os três caminhos. A navegação é de leitura, sem executar especialistas.

### 2. Navegar pelo Briefing do projeto selecionado

A janela está implementada. Para validar, selecione **MadHive → Artefatos → Especificações → Discovery Briefing**. Filtre por **Pendentes**, abra **Web → Idiomas e escrita** e confira os cartões de definição de cada decisão. Em **Autonomia do Favo**, confira a extensão exclusiva do projeto. **Tecnologias da aplicação** e **Banco de dados** ainda não têm destinos no repertório. O vínculo atual é de consulta. A rastreabilidade histórica depende do registro de produção de cada revisão.

### 3. Criar a Curadora de Conhecimento

O trabalho `mh-hexa-knowledge-curator / curate-knowledge` cobre todos os níveis do conhecimento usado no SDD. A [Hexa](hexa.md) responde consultas, pede esclarecimentos e formula propostas com base em evidências e na revisão recebida. O [ensaio de contrato](../aplicacao/tests/Unit/HexaContractTest.php) usa o catálogo local do MadHive e o executor PHP do BigHeads. A especialista ainda não realiza gravações.

### 4. Estruturar as conversas

O servidor conserva o proprietário, o contexto de origem, a autoria, o destinatário e o recibo de cada turno. A consulta corporativa funciona sem projeto. O envio vinculado a um projeto será integrado ao Discovery na etapa 10.

### 5. Integrar o Chat às ferramentas

O [Chat](conversas.md#chat-no-painel-de-ferramentas) abre pela primeira aba das ferramentas ou pelo botão central no celular. A lista, o histórico, a destinatária e o rascunho compartilham o painel. Os testes de navegador cobrem a troca de ferramentas, projeto e tamanho de tela.

### 6. Integrar a Hexa ao executor

O [serviço de execução](execucao-de-especialistas.md) concentra as chamadas e retomadas da Hexa e do Discovery. A Hexa trabalha em leitura. Os ensaios controlados validaram uma consulta, uma pausa e a retomada em outro processo. A revisão de Canais validou o percurso da fila até o Codex CLI e o retorno ao histórico.

### 7. Revisar conhecimento pelo chat

Em **Cartões de definição**, [Revisar](../aplicacao/docs/chat.md#revisar-um-cartão) prepara uma conversa nova ou existente com a Hexa e anexa a referência do cartão. O envio explícito registra as evidências da revisão. O Chat apresenta a proposta e seu impacto sem alterar os arquivos. A [revisão real de Canais](hexa.md#revisão-real-de-canais) confirmou as quatro evidências e o destino da resposta no Briefing. Grupos, dimensões e repertórios podem dar contexto à revisão. A seleção direta desses objetos fica para uma extensão futura.

### 8. Avaliar e publicar propostas de curadoria

[Comparar](../aplicacao/docs/chat.md#comparar-e-decidir) mostra a definição original, a proposta e os consumidores da revisão. **Solicitar ajustes** prepara o rascunho no Chat. A decisão sobre a [redação exata](hexa.md#redação-exata-de-uma-pergunta) registra autoria, data, revisão e conteúdo. Recomendações em texto livre continuam disponíveis para comparação e recusa.

A [publicação](../aplicacao/docs/chat.md#publicar-a-pergunta-aprovada) está implementada para uma pergunta por vez. O MadHive exige uma confirmação após a aprovação, confere a revisão e os vínculos, valida o arquivo resultante e registra a nova revisão. Os artefatos dos produtos permanecem intactos.

### 9. Validar a entrevista e a curadoria dos cartões

No [laboratório de entrevistas](curadoria/laboratorio.md), Melvin simula o cliente. Flora extrai evidências, planeja as rodadas e conduz a entrevista, uma pergunta por vez. O MadHive seleciona os cartões pertinentes e usa os resultados de cada trabalho para decidir a próxima ação. Um mesmo `outcome` de planejamento pode levar a perguntas diferentes pelos valores de `outputs`. O operador acompanha as chamadas fora do Chat e do TLF.

A [evolução dos especialistas](curadoria/evolucao-dos-especialistas.md) exige testes por objetivo e proteção dos resultados anteriores. Abel já desenha provas e avalia a resposta direta de uma cópia da Flora. A edição de candidatas deve preservar a [fronteira entre cartões e instruções](curadoria/separacao-do-conhecimento.md). Preservar o roteiro da Flora com Melvin somente nas entrevistas que precisem de respostas dinâmicas. Treinar a Hexa com entradas controladas de curadoria e avaliar suas saídas sem publicar cartões.

A suíte da Flora acompanha o [planejamento e a pergunta enviada ao cliente](curadoria/prioridade-da-operacao.md) e as [decisões parciais até a proposta](curadoria/decisoes-parciais.md). A [comparação com a skill original](curadoria/comparacao-flora-sapient.md) mostrou lacunas na investigação de dimensões e no tratamento de decisões adiadas. A [homologação da entrevista](curadoria/homologacao-flora.md) exige resolver essas lacunas, manter as garantias anteriores e confirmar a transferência em outro domínio antes de encerrar o ciclo.

**Validação da entrevista e da curadoria no produto.** Os passos abaixo descrevem o fluxo funcional a validar em separado. Durante uma aula, os sinais de cobertura permanecem no laboratório e não disparam atividades externas.

1. **Validar a profundidade.** Conferir se a síntese conserva decisões e fontes, se as lacunas importantes continuam abertas e se a entrevista poupa perguntas já respondidas. A [coleta de peças](curadoria/suficiencia-flora.md) mostrou que é possível melhorar a avaliação da Flora mantendo o cartão de Qualidade.
2. **Registrar a suspeita.** Exercitar o [registro local assíncrono](curadoria/cobertura-da-entrevista.md) de observações da Flora. O projeto conserva sua decisão ou pendência, mesmo quando faltar um cartão. Na [integração futura com o TLF](curadoria/cobertura-da-entrevista.md#disparo-independente-da-curadoria-no-tlf), cada ocorrência válida disparará uma instância independente de curadoria, acompanhada na interface central do MadHive. A entrevista segue sem aguardar a Hexa ou um `join`.
3. **Triar sob comando do operador.** A Hexa avalia a evidência separadamente. Distinguir problema de condução, seleção, condição ou vínculo de uma lacuna na base. Uma sugestão pode resultar em manter a definição, ajustar uma sondagem, criar um cartão ou reorganizar um ramo.
4. **Conferir o resultado.** Repetir o caso com a mudança candidata em cópia isolada e um controle que deve permanecer simples. Comparar as decisões recuperadas, omissões e perguntas dispensáveis. A aprovação e a publicação continuam separadas.

**Demonstração para avançar.** O [ensaio de continuidade](curadoria/continuidade.md) recuperou as observações após interromper o processo e obteve três pareceres da Hexa em separado. A Flora prosseguiu sem depender da triagem. A [expedição](curadoria/expedicao.md) localizou a perda de uma decisão ao replanejar. Uma [orientação experimental](curadoria/replanejamento.md) preservou mais pendências na transição avaliada. O [primeiro treinamento cumulativo](curadoria/treinamento-flora.md) preservou os comportamentos avaliados nos nove casos fixos. Nas entrevistas abertas, surgiu a necessidade de distinguir uma escolha ainda não feita de uma escolha explicitamente adiada e verificar se o estado das pendências chega à proposta. Validar essas transições antes de promover a candidata. Levar o fluxo validado à etapa 10 sem esperar que todo o catálogo esteja pronto.

#### Demanda em aberto de Tecnologia e arquitetura

A [consulta à Hexa](curadoria/tecnologias-e-banco.md) confirmou que as escolhas já registradas pertencem ao Briefing. A especialista propôs distinguir o ambiente existente das obrigações na pergunta de **Contexto técnico**. A mudança de redação e a hipótese de acrescentar dois cartões à extensão foram verificadas separadamente nos dois navegadores. Só a extensão de teste forneceu fichas próprias para os dois tópicos. A proposta está disponível em **Comparar** no Chat corporativo e aguarda decisão do fundador.

O [segundo parecer sobre Tecnologia e arquitetura](curadoria/tecnologia-e-arquitetura.md) distribui as decisões entre as etapas do SDD e identifica onde uma pergunta pode dispensar ramos inteiros. Comparar a cobertura de Contexto técnico e de Continuidade dos dados com e sem restrição de armazenamento, incluindo o caso em aberto. Verificar se Java continua registrado quando a calculadora dispensa armazenamento e se o ERP mantém uma obrigação de banco quando a continuidade ainda está em análise.

### 10. Conversar sobre uma decisão do projeto com a Flora

Começar em **MadHive → Artefatos → Especificações → Discovery Briefing → Prioridades → Revisar**. A pergunta em aberto é “Até qual entrega a primeira versão precisa acompanhar um novo projeto para ser utilizável?”. O próprio roadmap fornece material para a conversa.

1. **Usar o contexto de projeto.** Levar a estrutura de conversa da etapa 4 ao projeto selecionado, inclusive sem cartão anexado. Verificar o isolamento de históricos na troca entre projetos.
2. **Conectar a Flora.** Reutilizar o serviço de execução e retomada da etapa 6 com o trabalho de revisão do Briefing. Manter as preferências e a revisão inicial durante uma pausa.
3. **Reutilizar o Chat.** Abrir o histórico do projeto no **Chat**. Em telas estreitas, alternar entre o documento e a conversa mantendo a posição de leitura e o rascunho.
4. **Ligar o cartão ao chat.** Escolher conversa nova ou existente. Anexar projeto, documento, revisão e referência do tópico ou grupo. Exibir a Flora como destinatária. Permitir retirar o anexo e restaurar o destino anterior. Só **Enviar** aciona a especialista.
5. **Mostrar o resultado.** Aceitar uma pergunta complementar, uma explicação sem mudança ou uma comparação entre o texto vigente e a proposta. Permitir voltar da mensagem ao cartão. Nesta entrega o arquivo fica intacto.

**Demonstração.** Enviar uma sugestão para Prioridades, trocar de projeto durante a execução, reiniciar, voltar ao MadHive e responder à pergunta pendente uma única vez. A conversa e a proposta devem permanecer no projeto de origem. A versão do arquivo deve continuar igual.

### 11. Colocar o Favo na mesma conversa

Preparar o pacote `mh-favo-operations-director` durante a integração do chat, com o trabalho `coordinate-request`. Habilitar primeiro um único encaminhamento real, para a Flora. O Favo será o destino padrão de novas conversas livres. A escolha explícita de especialista, a revisão de um cartão e a resposta a uma pergunta já têm destino conhecido.

O Favo recebe a intenção, o contexto fornecido pela aplicação e as opções de encaminhamento autorizadas. O MadHive controla as permissões e executa o encaminhamento. O coordenador fica sem ferramentas para ler ou alterar arquivos, programar, testar, avaliar ou aprovar entregas. Até decidir sua autonomia, a proposta é demonstrar a transferência com um pedido explícito do fundador.

**Demonstração.** Pedir ao Favo “Passe à Flora a discussão das prioridades da primeira versão”. A Flora assume na mesma conversa. As próximas respostas seguem diretamente a ela. Uma consulta pontual a outro especialista preserva quem conduz a entrevista. Uma pergunta anterior continua ligada ao autor e ao bloco de origem.

### 12. Publicar uma revisão do Briefing com segurança

Antes de disponibilizar **Revisar** em toda a árvore, conferir os vínculos do [repertório](../definitions/repertoires/discovery-briefing.json). Na base analisada, o Briefing do MadHive tem 18 decisões, 12 confirmadas e 6 pendentes. O [serviço de seleção de cartões](../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php) alcança 15. Faltam os vínculos para a tecnologia da aplicação e o banco de dados. A [extensão de autonomia do Favo](../definitions/extensions/madhive/discovery-briefing.json) já funciona no leitor e ainda precisa ser considerada na revisão. Preservar decisões fora do escopo de cada proposta.

As seis pendências do próprio MadHive dão uma pauta para usar o sistema em seu desenvolvimento. Começar pelo alcance da primeira versão e pela autonomia do Favo. Em seguida, discutir idiomas de lançamento, suporte multilíngue e RTL como um único grupo. A sexta pergunta trata da identidade usada nas chamadas entre sistemas. O acesso humano por e-mail e senha já está definido.

No chat, apresentar **Aceitar**, **Pedir ajustes** e **Recusar**. A Flora prepara o conteúdo. Ao aceitar, o MadHive verifica o projeto, a pasta, a revisão de origem e o contrato do documento. Grava a nova versão de forma atômica, registra a autoria e atualiza o leitor. Uma confirmação repetida deve produzir uma única revisão.

**Proposta de armazenamento.** Manter o JSON vigente em `mh-docs/discovery/briefing.json`, preservando `madhive.json` no próprio MadHive. Guardar versões anteriores em `mh-docs/discovery/historico/` e os vínculos internos entre revisão, mensagem, proposta e aceite no MySQL. A publicação de um documento pode ser independente de commit e push no Git.

**Demonstração.** Executar o [ensaio de idiomas da calculadora](piloto-briefing.md#critério-de-demonstração-da-futura-revisão-de-artefatos). Alterar apenas o desktop. Se o arquivo mudou fora do MadHive, preservar a versão encontrada e pedir ao curador uma nova comparação. Repetir o teste com mudança da pasta cadastrada durante a conversa.

### 13. Criar o primeiro Briefing de um projeto vazio

Com a pasta acessível e o arquivo ausente, **Iniciar Discovery** abre a entrevista diretamente com a Flora. Um arquivo inválido ou uma pasta inacessível precisa de um diagnóstico distinto para evitar sobrescrita. A mesma entrevista poderá começar por encaminhamento do Favo.

A Flora identifica os fatos já conhecidos e escolhe a próxima lacuna relevante entre as definições aplicáveis que o MadHive selecionou. Uma fala pode cobrir várias perguntas. O usuário pode mudar de assunto e voltar. [Templates](repertorios/fatos-e-templates.md) oferecem coleções de respostas que podem ser aceitas, ajustadas ou ignoradas. Uma sugestão só vira decisão com base no que foi acordado.

Manter a entrevista em andamento no projeto. O [contrato atual](discovery/descoberta.schema.json) exige nove tópicos e pelo menos um contexto. Quando houver informação suficiente, gerar uma primeira proposta válida com cobertura parcial e pendências explícitas. Reutilizar o aceite da etapa anterior, verificando que o arquivo continua ausente. O documento pode evoluir enquanto a entrevista prossegue.

**Demonstração.** Criar uma calculadora com desktop e terminal, retomar a entrevista após uma interrupção e publicar o primeiro Briefing. Conferir os canais separadamente. Repetir com um script sem interação humana para verificar a dispensa justificada das perguntas de interface.

### 14. Ampliar os recursos de conversa e a equipe

**Chat compartilhado.** Ampliar a [conversa com vários especialistas](conversas.md) com seleção por `@`, autoria, consultas e transferências. Uma mensagem pode reunir texto e vários [blocos interativos](blocos-de-conversa.md). Priorizar o catálogo corporativo e admitir formulários sob demanda com lógica local isolada nos canais que os suportarem. Demonstrar que escolhas e comentários chegam juntos ao especialista correto e que o formulário preserva o artefato até o aceite.

**Equipe por demanda.** Para cada etapa, adaptar o especialista de origem ao padrão [`mh-<nome>-<função>`](execucao-de-especialistas.md#identidade-dos-especialistas), revisar suas permissões e decidir se convém separar trabalhos. Entregar junto o repertório, a conversa e o leitor do artefato correspondente. O quadro abaixo organiza as funções do catálogo de origem por etapa do desenvolvimento orientado por especificações (SDD). A numeração SDD é independente das etapas deste roadmap.

| Funções a incorporar | Entrega a demonstrar |
| --- | --- |
| SDD 1 e 2 · Briefing e Constituição | A Flora conduzirá as duas fases de Discovery. A partir do Briefing aceito, esclarecerá os princípios e as restrições do produto na Constituição. Cada fase terá seu recorte de cartões, critérios de conclusão e artefato. |
| SDD 3 e 4 · Especificação e esclarecimento | Detalhar uma funcionalidade com critérios de aceite e resolver ambiguidades com o responsável. |
| SDD 5 a 7 · Plano, desenho de interface e checklist | Relacionar decisões técnicas, fluxos de uso e verificações aos requisitos. Aplicar também os padrões de interface e acessibilidade à própria IDE. |
| SDD 8 e 9 · Criação e análise de tarefas | Obter um backlog revisado e conferir dependências, requisitos sem tarefa e tarefas sem justificativa. |
| SDD 10 a 12 · Execução, revisão e correção | Implementar uma tarefa autorizada, executar testes e conferir a entrega com revisão independente quando exigida. Para defeitos, reproduzir a falha e demonstrar a correção com um teste de regressão. |

## Operação da software house

- **Projetos novos e sistemas assumidos.** Para um sistema de gestão, aplicativo, site, API ou automação, montar a equipe conforme a demanda e a tecnologia. Usar a [adoção de projetos existentes](analise-inicial.md#duas-entradas-para-o-mesmo-processo-de-entrega) para confrontar fontes, documentação e testes antes de mudar comportamento. Acionar especialistas de padrões de interação e documentação de APIs conforme o produto.
- **Capacidades ausentes.** Se o catálogo ainda não cobrir uma demanda, o Favo poderá [encaminhar a criação de um especialista](favo.md#2-organizar-o-primeiro-serviço). Distinguir a auditoria do pacote, a instalação e a autorização para atuar em cada projeto.
- **Workflows e entrega.** Integrar o TLF quando houver um processo com transições reais. Um primeiro candidato é a revisão de backlog, com autorização humana, execução e retorno à revisão. Demonstrar também um bloqueio. Na IDE, acompanhar a [demanda](intencoes.md), as versões do código, testes, aceite, implantação e manutenção. As responsabilidades de implantação e operação ainda precisam de definição.
- **Produtos internos.** Quando uma demanda revelar um componente, biblioteca ou ferramenta reutilizável, avaliar sua evolução como [produto interno](produtos-internos.md). Demonstrar sua adoção em outro projeto e registrar versões, consumidores e impacto das alterações.

## Academia de Especialistas · Adiada

O [ensaio de um Tutor externo](curadoria/ensaio-tutor.md) fica como referência. Retomar a interface da [Academia](curadoria/academia-de-especialistas.md) depois de demonstrar o fluxo autônomo no laboratório. A integração futura com o TLF preservará os contratos dos participantes.

## Decisões para discutir

| Decisão | Recomendação inicial |
| --- | --- |
| Quando a primeira versão é útil? | Usar o ciclo de criação e revisão do Briefing na etapa 13 como candidato a marco de produto. O escopo da primeira versão continua em aberto. |
| Quanto o Favo pode fazer sozinho? | Transferir a conversa quando o pedido for explícito. Decidir separadamente disparos automáticos de especialistas e workflows. |
| Quando publicar? | Com aceite explícito de uma proposta identificada, inclusive para um Briefing parcial. |
