# Roadmap do MadHive · Conversas e Discovery

> [!NOTE]
> Proposta para discussão a partir da base `e23b32d`. A ordem, o limite da primeira versão e a forma de guardar revisões ainda precisam de decisão do fundador. O [Briefing do MadHive](../mh-docs/discovery/madhive.json) continua com suas pendências originais.

## Resultado que queremos demonstrar

Abrir um projeto recém-cadastrado, conversar com o Favo ou diretamente com o Discovery, publicar o primeiro Briefing e revisá-lo por cartão. Após reiniciar o MadHive, o usuário deve reencontrar a conversa, a versão vigente, suas pendências e o motivo de cada mudança. Quem receber a pasta do produto deve entender as decisões sem instalar o MadHive.

## De onde partimos

| Já disponível | O que falta conectar |
| --- | --- |
| [Área de trabalho](../aplicacao/docs/navegacao.md) web autenticada, projetos no MySQL, pasta do servidor, janelas, temas e configuração do Codex. | A conversa precisa acompanhar o projeto aberto, inclusive quando ainda não há documentos. |
| [Leitor de Briefing](../aplicacao/resources/js/workspace/ProjectBriefing.vue) com árvore, busca e cartões do projeto. | Na área principal, ligar **Revisar** ao curador e oferecer **Iniciar Discovery** quando o arquivo estiver ausente. |
| [Piloto da calculadora](piloto-briefing.md) com painel de conversa ajustável, fila, recibos, continuação de pergunta e comparação de proposta. | Remover a dependência da calculadora e de uma revisão prévia para conversar. O piloto permanece como teste de regressão. |
| [Especialista de Discovery](discovery/revisao.md), executor PHP do BigHeads e Codex CLI. | Centralizar execução e retomada no [serviço do MadHive](execucao-de-especialistas.md). O trabalho atual revisa decisões existentes. Criar um documento exige um contrato próprio. |
| [Protótipo de conversa](conversas.md) com vários participantes e [definição do Favo](favo.md). | Implementar o pacote do coordenador, os limites de acesso e o encaminhamento na conversa real. |

## Duas árvores para duas perguntas

| Consulta | O que mostra | Onde fica a informação |
| --- | --- | --- |
| **O que este projeto decidiu?** | No Briefing, assunto ou canal → grupo → decisões, fontes e pendências. **Revisar** prepara uma conversa com o curador. | Artefato autônomo em `mh-docs/discovery/` na pasta cadastrada. |
| **O que o Discovery precisa descobrir?** | No [navegador de repertórios](repertorios/cartoes.md), trabalho → módulos → cartões com perguntas, condições, critérios de suficiência e sugestões. | Definições da empresa em [definitions/](../definitions/), compostas com as extensões aplicáveis pelo MadHive. |

Um cartão visual pode reunir várias decisões. **Web → Idiomas e escrita**, por exemplo, reúne idiomas de estreia, preparação para outras línguas e RTL. O repertório associa uma pergunta a cada decisão. A ligação entre as árvores pertence ao MadHive. Consultar, buscar ou navegar entre elas não consome uma chamada ao modelo.

O [artefato do produto](artefatos.md#autonomia-da-documentação-do-produto) registra a decisão por extenso, seu contexto, origem e justificativa conhecida. Distingue uma resposta negativa de uma pendência ou de uma dispensa justificada. Identificadores de cartões corporativos, templates e instruções de especialistas ficam nos registros internos de produção.

## Sequência recomendada

### 1. Conversar sobre uma decisão real

Começar em **MadHive → Artefatos → Especificações → Discovery Briefing → Prioridades → Revisar**. A pergunta em aberto é “Até qual entrega a primeira versão precisa acompanhar um novo projeto para ser utilizável?”. O próprio roadmap fornece material para a conversa.

1. **Vincular a conversa ao projeto.** Manter o ID do projeto em cada conversa e trabalho da fila. Separar o destinatário da próxima mensagem, o autor de cada resposta e o especialista que aguarda uma resposta. O histórico deve funcionar também sem cartão anexado.
2. **Unificar as chamadas.** Fazer execução e retomada passarem pelo mesmo serviço do MadHive, usando a biblioteca PHP do BigHeads. Preservar os resultados `needs_creator`, `continue`, `completed` e `failed`. Começar com texto e pergunta na saída ao criador. Uma resposta retoma a execução da pergunta original com suas preferências e seu contexto.
3. **Trazer o painel para o projeto.** Abrir o histórico por **Conversas**. Permitir escolher o lado e ajustar a largura no desktop. Em telas estreitas, alternar entre o documento e o chat mantendo a posição de leitura e o rascunho.
4. **Ligar o cartão ao chat.** Escolher conversa nova ou existente. Anexar projeto, documento, revisão e referência do tópico ou grupo. Exibir o Discovery como destinatário. Permitir retirar o anexo e restaurar o destino anterior. Só **Enviar** aciona o especialista.
5. **Mostrar o resultado.** Aceitar uma pergunta complementar, uma explicação sem mudança ou uma comparação entre o texto vigente e a proposta. Permitir voltar da mensagem ao cartão. Nesta entrega o arquivo fica intacto.

**Demonstração.** Enviar uma sugestão para Prioridades, trocar de projeto durante a execução, reiniciar, voltar ao MadHive e responder à pergunta pendente uma única vez. A conversa e a proposta devem permanecer no projeto de origem. A versão do arquivo deve continuar igual.

### 2. Colocar o Favo na mesma conversa

Preparar o pacote `mh-favo` em paralelo à primeira entrega, com o trabalho `coordinate-request`. Habilitar primeiro um único encaminhamento real, para o Discovery. O Favo é o destino padrão de novas conversas livres. A escolha explícita de especialista, a revisão de um cartão e a resposta a uma pergunta já têm destino conhecido.

O Favo recebe a intenção, o contexto fornecido pela aplicação e as opções de encaminhamento autorizadas. O MadHive controla as permissões e executa o encaminhamento. O coordenador fica sem ferramentas para ler ou alterar arquivos, programar, testar, avaliar ou aprovar entregas. Até decidir sua autonomia, a proposta é demonstrar a transferência com um pedido explícito do fundador.

**Demonstração.** Pedir ao Favo “Passe ao Discovery a discussão das prioridades da primeira versão”. O Discovery assume na mesma conversa. As próximas respostas seguem diretamente a ele. Uma consulta pontual a outro especialista preserva o condutor da entrevista. Uma pergunta anterior continua ligada ao autor e ao bloco de origem.

### 3. Publicar uma revisão com segurança

Antes de disponibilizar **Revisar** em toda a árvore, conferir os vínculos do [repertório](../definitions/repertoires/discovery-briefing.json). Na base analisada, o Briefing do MadHive tem 18 decisões, 12 confirmadas e 6 pendentes. O [serviço de seleção de cartões](../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php) alcança 15. Faltam os vínculos para a tecnologia da aplicação e o banco de dados, além da composição da [extensão de autonomia do Favo](../definitions/extensions/madhive/discovery-briefing.json). Preservar decisões fora do escopo de cada proposta.

As seis pendências do próprio MadHive dão uma pauta para usar o sistema em seu desenvolvimento. Começar pelo alcance da primeira versão e pela autonomia do Favo. Em seguida, discutir idiomas de lançamento, suporte multilíngue e RTL como um único grupo. A sexta pergunta trata da identidade usada nas chamadas entre sistemas. O acesso humano por e-mail e senha já está definido.

No chat, apresentar **Aceitar**, **Pedir ajustes** e **Recusar**. O Discovery prepara o conteúdo. Ao aceitar, o MadHive verifica o projeto, a pasta, a revisão de origem e o contrato do documento. Grava a nova versão de forma atômica, registra a autoria e atualiza o leitor. Uma confirmação repetida deve produzir uma única revisão.

**Proposta de armazenamento.** Manter o JSON vigente em `mh-docs/discovery/briefing.json`, preservando `madhive.json` no próprio MadHive. Guardar versões anteriores em `mh-docs/discovery/historico/` e os vínculos internos entre revisão, mensagem, proposta e aceite no MySQL. A publicação de um documento pode ser independente de commit e push no Git.

**Demonstração.** Executar o [ensaio de idiomas da calculadora](piloto-briefing.md#critério-de-demonstração-da-futura-revisão-de-artefatos). Alterar apenas o desktop. Se o arquivo mudou fora do MadHive, preservar a versão encontrada e pedir ao curador uma nova comparação. Repetir o teste com mudança da pasta cadastrada durante a conversa.

### 4. Criar o primeiro Briefing de um projeto vazio

Com a pasta acessível e o arquivo ausente, **Iniciar Discovery** abre a entrevista diretamente com o especialista. Um arquivo inválido ou uma pasta inacessível precisa de um diagnóstico distinto para evitar sobrescrita. A mesma entrevista poderá começar por encaminhamento do Favo.

O Discovery registra os fatos já conhecidos, resolve as condições e escolhe a próxima lacuna relevante. Uma fala pode cobrir várias perguntas. O usuário pode mudar de assunto e voltar. [Templates](repertorios/fatos-e-templates.md) oferecem coleções de respostas que podem ser aceitas, ajustadas ou ignoradas. Uma sugestão só vira decisão com base no que foi acordado.

Manter a entrevista em andamento no projeto. O [contrato atual](discovery/descoberta.schema.json) exige nove tópicos e pelo menos um contexto. Quando houver informação suficiente, gerar uma primeira proposta válida com cobertura parcial e pendências explícitas. Reutilizar o aceite da etapa anterior, verificando que o arquivo continua ausente. O documento pode evoluir enquanto a entrevista prossegue.

**Demonstração.** Criar uma calculadora com desktop e terminal, retomar a entrevista após uma interrupção e publicar o primeiro Briefing. Conferir os canais separadamente. Repetir com um script sem interação humana para verificar a dispensa justificada das perguntas de interface.

### 5. Consultar o repertório e ampliar a equipe

Entregar a consulta corporativa em **Sistema → Repertórios**, com filtro pelo trabalho do especialista e, opcionalmente, pelo contexto do projeto. Usar a mesma avaliação de condições da entrevista. Mostrar por que uma pergunta se aplica, foi dispensada ou depende de esclarecimento. Permitir ir da pergunta à definição registrada e voltar. O navegador é de consulta.

Depois, ampliar os blocos interativos conforme a demanda e priorizar componentes reutilizáveis. Introduzir a Constituição quando o Discovery já produzir uma revisão de referência. Adaptar os especialistas `tlf-` para `mh-` por demanda. O TLF entra quando existir um processo com etapas e transições a orquestrar.

## Decisões para discutir

| Decisão | Recomendação inicial |
| --- | --- |
| Quando a primeira versão é útil? | Ao fim da etapa 4, quando cria, reabre e revisa um Briefing sem depender da calculadora de demonstração. |
| Qual a primeira conversa? | Revisar **Prioridades** no MadHive com o Discovery. Em seguida, repetir o encaminhamento a partir do Favo. |
| Quanto o Favo pode fazer sozinho? | Transferir a conversa quando o pedido for explícito. Decidir separadamente disparos automáticos de especialistas e workflows. |
| Quando publicar? | Com aceite explícito de uma proposta identificada, inclusive para um Briefing parcial. |
| Quando abrir o repertório corporativo? | Desde a etapa 1, usar o vínculo entre decisão e pergunta. Entregar a janela de consulta completa após validar a criação do documento. |
