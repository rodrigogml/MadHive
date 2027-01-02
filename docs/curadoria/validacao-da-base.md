# Validação da Base de Conhecimento

## Disponível no MadHive

O [catálogo da navegação](../../aplicacao/app/Knowledge/Service/NavigationCatalog.php) verifica as dimensões, os cartões apontados por elas, as enumerações usadas nas respostas e as [dependências diretas](../repertorios/navegador-corporativo.md#dependências-diretas). A leitura é local ao servidor e independe de projeto aberto ou chamada de IA. Arquivos sem vínculo na árvore ficam fora dessa verificação.

A consulta do navegador mostra os problemas encontrados e conserva o conteúdo legível. Para verificar as edições da base pelo terminal, execute na pasta `aplicacao` uma das formas abaixo.

```sh
php artisan knowledge:validate
php artisan knowledge:validate --json
```

O relatório em JSON contém `valid`, contagens de `dimensions` e `cards` únicos e a lista `issues`. Cada item informa `severity`, `code` e `message`. O comando retorna 1 se encontrar erros e 0 se a base estiver válida, inclusive quando houver apenas avisos.

| Diagnóstico | Interpretação |
| --- | --- |
| `definition.invalid` | A navegação está ausente ou falhou a leitura ou validação de uma definição referenciada. |
| `group.duplicate` | Duas dimensões ou grupos internos usam o mesmo ID. Confira os dois locais indicados, inclusive se um dos grupos estiver vazio. |
| `link.duplicate` | O mesmo cartão aparece diretamente mais de uma vez no mesmo grupo. Consolide as referências ou separe os contextos em grupos distintos. |
| `stage.missing` | A posição do cartão precisa declarar uma fase ou herdá-la de um grupo ou dimensão. |
| `dependency.future` | A posição requer um cartão que só fica disponível em fase posterior. Confira o caminho e as fases indicadas. |
| `dependency.missing` | O pré-requisito precisa de uma posição na árvore e de um cartão válido. |
| `dependency.self` | A posição exige a própria resposta como pré-requisito. |
| `dependency.cycle` | O encadeamento indicado não tem saída estrutural. Corrija ao menos um dos vínculos envolvidos e valide novamente. |
| `dependency.alternative` | Há uma rota alternativa na base. Confira se ela também é viável no projeto. Esse caso gera aviso. |

Os diagnósticos de [identidade dos vínculos](../repertorios/navegador-corporativo.md#identidade-de-grupos-e-vínculos) indicam o arquivo e a posição de cada ocorrência. Em `navigation/users.json#/children/0/card`, o índice `0` localiza o primeiro filho na edição atual. A chave do vínculo usa os IDs do grupo imediato e do cartão e continua válida se a ordem mudar.

Em `A → B → A`, uma segunda posição de A sem pré-requisitos permite começar por ela. Se um ancestral dessa segunda posição declarar `applicableWhen: false`, a alternativa está excluída. Se todas as posições de B estiverem explicitamente excluídas, B fica dispensado. O [validador](../../aplicacao/app/Knowledge/Service/NavigationDependencies.php) considera as condições textuais em aberto. Referências em frases como `{{card:id}}` permanecem atalhos de consulta. Só os IDs de `dependsOn` participam da análise de ciclos.

> [!IMPORTANT]
> A validação estrutural não comprova a suficiência das perguntas, a compatibilidade semântica de duas posições nem que uma alternativa condicional será aplicável a um projeto. Se todas as saídas forem descartadas durante a entrevista, o especialista deverá registrar o impedimento para curadoria.

O validador percorre as [quatro fases](../repertorios/fases-da-navegacao.md) na ordem de preenchimento. Cada fase pode consumir respostas alcançáveis nas anteriores e resolver seus próprios cartões em qualquer ordem permitida pelas dependências. Se a única saída de um ciclo no Briefing depender de uma posição no Planejamento, o relatório registra o bloqueio de fase mesmo havendo uma alternativa na árvore completa. A API também valida o catálogo inteiro antes de retornar um recorte por fase.

## Integração proposta para a Hexa

> [!NOTE]
> Direção definida para depois da revisão dos cartões da skill. A [Hexa](../hexa.md) atual trabalha em leitura e suas instruções vedam ferramentas. O publicador existente trata a [pergunta de um cartão do modelo anterior](../../aplicacao/app/Knowledge/Service/CardQuestionPublication.php). Os blocos, as consultas MCP e a publicação dos cartões individuais ainda dependem de implementação.

### A proposta pertence à conversa

A Hexa apresenta a alteração em uma mensagem estruturada do Chat. O MadHive guarda a proposta junto à mensagem, calcula a comparação, recolhe a decisão do usuário e publica a alteração aprovada. A conversa continua sendo o ponto de retorno, mesmo quando a comparação exigir um diálogo ou uma janela maior.

| Bloco proposto | Conteúdo enviado pelo especialista | Apresentação pelo MadHive |
| --- | --- | --- |
| `mh_knowledge_card` | ID do cartão e, quando necessário, a posição consultada. | Ficha de leitura com a definição e os vínculos da revisão consultada. Pode ser reutilizada por outros especialistas autorizados. |
| `mh_knowledge_proposal` | Revisão de origem, justificativa e alterações estruturadas sobre alvos identificados. | Resumo da proposta, comparação, impactos, resultado da validação e ações do usuário. Emissão reservada à curadoria autorizada da Hexa. |

Os nomes e campos são preliminares. O MadHive resolve o conteúdo original pelos IDs e pela revisão vinculada à conversa. Assim, a Hexa pode citar um cartão sem repetir o JSON completo. Para a proposta, o MadHive precisa dos valores novos exatos. Uma sugestão em texto livre pode gerar discussão, mas não autoriza publicação. Os botões, as permissões e o estado da decisão pertencem ao MadHive.

**Exemplo de interação.** O usuário pede um ajuste no objetivo de *Prioridades em caso de conflito*. A Hexa devolve a proposta no Chat. O usuário abre **Comparar**, vê o objetivo atual e o proposto, confere os impactos e pode **Solicitar ajustes**, **Recusar** ou **Aprovar**. O diálogo utiliza a mesma mensagem como origem. **Publicar** efetiva a comparação aprovada e deixa o resultado no histórico, seguindo a [separação já usada pelo Chat](../../aplicacao/docs/chat.md#comparar-e-decidir). Abrir, comparar, aprovar ou publicar dispensa uma chamada ao modelo.

### Contrato do BigHeads

- Quando a Hexa precisa de uma resposta para prosseguir, usa `result.status = needs_creator` e apresenta a ficha ou a proposta em `result.message_to_creator.blocks`. O Chat preserva a continuação. A resposta do usuário retoma o trabalho com a mensagem original. O texto de uma retomada nunca efetiva alterações.
- Quando a Hexa conclui a elaboração em `completed / change_proposed`, o MadHive pode apresentar `outputs` com o mesmo componente visual de proposta. Esse resultado termina o trabalho do especialista. A comparação e a decisão continuam disponíveis no Chat. Um pedido de ajustes inicia outro trabalho com a proposta anterior como contexto.
- Uma proposta tem uma única origem e um único registro. Preservar a revisão exibida e a identidade da mensagem ao reabrir a conversa. Uma nova redação exige outra comparação. Repetir uma confirmação deve recuperar o resultado já registrado.

O BigHeads `604ddbe` permite registrar schemas expandidos via `customBlockSchemas` e filtrar os tipos com `supportedBlockTypes` e `allowedBlockTypes`. A extensão alcança o canal de interação de `needs_creator`. O contrato de `completed` continua definido pelo especialista. Manter os schemas das mensagens pendentes disponíveis para reconstrução, mesmo que a nova saída seja restrita a texto.

O [executor fixado no MadHive](../../aplicacao/composer.lock) na análise era `7416a98`, anterior a essa extensão. Ao retomar, conferir e atualizar a dependência, adaptar o [executor central](../../aplicacao/app/Execution/Service/SpecialistExecutor.php), a seleção de tipos em [HexaService](../../aplicacao/app/Knowledge/Service/HexaService.php), a [leitura dos blocos](../../aplicacao/app/Execution/Service/CreatorQuestion.php) e a apresentação no Chat. O contrato da Hexa atual limita as mensagens a dois blocos. A validação das propostas e o publicador também precisam cobrir os campos dos cartões individuais.

**Ensaio de contrato.** Com o executor PHP `604ddbe`, o pacote atual da Hexa e um transporte simulado em memória, uma mensagem com os dois blocos passou na validação e permitiu reconstrução com saída limitada a texto. O executor recusou o bloco de proposta quando desabilitado e, com o schema fechado do ensaio, rejeitou um campo extra `approved`. O ensaio verificou a composição do contrato, sem executar IA, interface ou gravação.

### MCP de leitura compartilhado

O MCP pode atender uma consulta durante o próprio turno. Manter as propostas no Chat preserva a autoria e o histórico e permite compartilhar as consultas com outros especialistas. A ferramenta `knowledge_propose` do desenho anterior fica descartada. Nenhuma ferramenta MCP recebe a função de registrar propostas, aprovar ou publicar.

A biblioteca PHP do BigHeads usada pelo MadHive recebe `ExecutorConfig::mcpServers`. O construtor de comandos `CodexCommand::build` monta opções `-c mcp_servers.<servidor>.<chave>=<valor>` para a execução, inclusive na retomada. A montagem foi conferida em memória. O [ponto único de execução](../../aplicacao/app/Execution/Service/SpecialistExecutor.php) ainda não fornece a configuração de um servidor de curadoria.

Para a primeira integração, usar um [servidor MCP por STDIO](https://developers.openai.com/codex/mcp/) iniciado pelo Codex na máquina do servidor MadHive. O navegador do usuário continua remoto. O MadHive fornece o executável PHP e os argumentos por [configuração da chamada](https://developers.openai.com/codex/cli/reference/), com a [lista de ferramentas habilitadas](https://developers.openai.com/codex/config-reference/) específica do trabalho. Esse modelo dispensa uma porta adicional e configuração permanente no perfil do usuário. Um serviço central compartilhado entre instâncias pode justificar o transporte HTTP mais tarde.

O servidor MCP deve ser um adaptador pequeno para os mesmos serviços PHP que atendem a interface e o terminal. O MadHive libera operações por especialista e trabalho.

| Ferramenta proposta | Limite de atuação |
| --- | --- |
| `knowledge_list` | Listar ou pesquisar dimensões, grupos e cartões em recortes pequenos. |
| `knowledge_read` | Consultar por ID, obter recortes, posições, dependências, dependentes e revisão da base. |
| `knowledge_validate` | Simular alterações em memória e devolver diagnósticos, sem persistir propostas nem modificar a base. |

O MadHive deve resolver os arquivos pelos IDs. Uma operação como adicionar um cartão e vinculá-lo a uma dimensão deve ser validada como um lote sobre a base completa. A ferramenta não deve aceitar caminhos livres, comandos, autorização de publicação ou alterações de schema. A identidade, o trabalho permitido e o escopo vêm da execução autenticada. O serviço deve conferir essas permissões em cada operação, limitar o volume e rejeitar o uso fora da chamada ou após a expiração.

### Quando validar

1. **Durante a elaboração**, a Hexa pode pedir diagnósticos e ajustar o lote quantas vezes precisar.
2. **Ao receber a mensagem**, o MadHive valida automaticamente o estado resultante, mesmo sem MCP. O Chat exibe as alterações e os impactos. Erros impedem o avanço para aprovação e podem acompanhar um pedido de ajustes.
3. **Ao publicar**, após aprovação humana da comparação exata, o MadHive obtém exclusividade, compara a revisão de origem e revalida todo o lote. Uma revisão diferente exige nova comparação e aprovação. A publicação deve trocar o conjunto por inteiro, preservar a versão anterior em caso de falha e registrar autor, aprovação e resultado.
4. **Após edições fora do fluxo**, o mesmo comando pode integrar a verificação do repositório. O navegador continua diagnosticando problemas independentemente de como os arquivos chegaram ao servidor.

### Sequência de implementação futura

Começar pelo Chat em uma cópia isolada, usando o recorte já entregue ao revisar um cartão. Validar a exibição, a comparação e a decisão manual antes de habilitar publicação. Acrescentar o MCP de consulta quando a navegação autônoma for necessária. Restringir as ferramentas de ambiente, proteger a base contra gravação direta e reservar a escrita ao serviço publicador. Seguir o [protocolo de evolução](evolucao-dos-especialistas.md) antes de mudar as instruções da Hexa. O treinamento continua sem acesso ao servidor de produção.

Os testes de integração devem comprovar que uma consulta comum não habilita o bloco de proposta, que uma retomada conserva os limites, que uma proposta obsoleta exige nova revisão e que um erro no último arquivo preserva a base inteira. Testar também o envio de um ciclo diretamente pelo Chat, sem simulação, e a repetição da confirmação após falha de rede.
