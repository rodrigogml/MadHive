# Backend do MadHive em PHP

> [!NOTE]
> O [Briefing](../mh-docs/discovery/madhive.json) registra a escolha de PHP 8.5, Laravel 13, MySQL 9 e Vue 3 com TypeScript. A [aplicação web](../aplicacao/docs/index.md) e o protótipo estático funcionam de forma independente.

## Acesso remoto

> [!IMPORTANT]
> O MadHive é uma aplicação online. A mesma conta autenticada tem as mesmas permissões de qualquer rede. Essa regra vale para todas as telas e APIs, inclusive a instalação e configuração do Executor, o piloto da calculadora e as entrevistas com Codex.

O navegador apresenta os comandos de acordo com as permissões da conta. O servidor valida a sessão e as operações solicitadas. Nenhuma camada deve usar o IP do cliente, o nome do host, a proximidade com o servidor ou o transporte escolhido para conceder ou negar uma função. O [contexto da área de trabalho](../aplicacao/app/Http/Middleware/WorkspaceContext.php) resolve o transporte. Os envios da API usam JSON e proteção CSRF. Nas operações de escrita com Codex, o servidor verifica o formato JSON e compara `Origin`, quando informado, à origem da aplicação acessada.

O Codex CLI e os arquivos dos projetos ficam no servidor. Ao instalar uma versão pelo celular, o usuário altera o executor do servidor. Trocar de dispositivo preserva o ambiente de execução. Veja o [guia de acesso e operação](../aplicacao/docs/index.md#acesso-pela-rede).

## Uma aplicação com dois pontos de entrada

O piloto reúne leitura do Briefing, conversas e execução de especialistas na mesma aplicação PHP. A dependência Composer `bigheads/executor` permite dispensar Python na instalação e na operação do MadHive. O transporte padrão é simulado. A configuração do Codex CLI fica no servidor.

A [decisão para a busca híbrida](repertorios/busca-hibrida.md#decisão-de-persistência-e-comparação-no-piloto) mantém o MySQL Community como único banco e atribui ao PHP a comparação vetorial exata dos cartões. O índice ainda será implementado.

A aplicação web recebe a mensagem, registra o pedido e devolve um recibo. Um processo PHP CLI do mesmo projeto executa um turno de cada vez. Os dois usam o mesmo código de aplicação e o schema `madhive` no MySQL 9. Isso permite continuar lendo o Briefing, trocar de conversa ou fechar a aba enquanto o especialista trabalha.

```mermaid
flowchart LR
    U["Navegador"] <-->|HTTPS ou HTTP de desenvolvimento| A["MadHive · PHP web"]
    A <-->|Mensagens e recibos| D[("MySQL 9 · madhive")]
    W["MadHive · PHP CLI"] <-->|Entregas, pausas e resultados| D
    W --> B["BigHeads · biblioteca PHP"]
    B --> C["Catálogos habilitados"]
    B --> T["Transporte simulado ou Codex CLI"]
```

Enquanto há trabalho na conversa aberta, a tela consulta o histórico periodicamente. Uma pausa para o criador libera o processo para atender outra conversa. O servidor web e o processo CLI podem reiniciar separadamente.

## Escolha dos frameworks

Escolhemos **Laravel 13** para aproveitar a experiência do RinosOne com Laravel 12.69.2 em recibos, processamento em segundo plano e testes de concorrência. O [contêiner do Laravel](https://laravel.com/docs/13.x/container) permite manter a separação entre HTTP, comandos e serviços que motivou a primeira proposta com Symfony.

| Camada | Escolha | Aplicação no primeiro fluxo |
| --- | --- | --- |
| Backend | PHP 8.5, Laravel 13 e Composer | O controlador HTTP e o processo CLI usam serviços de aplicação em PHP. O adaptador do BigHeads recebe a configuração por injeção de dependências. |
| Persistência | MySQL 9, InnoDB, `utf8mb4`, [transações](https://laravel.com/docs/13.x/database#database-transactions) e migrações do Laravel | Gravar o recibo, o vínculo da resposta e a entrega pendente na mesma transação. Usar o Query Builder nas reservas que exigem controle explícito de concorrência. |
| Trabalho assíncrono | [Fila do Laravel em banco](https://laravel.com/docs/13.x/queues) e um processo `queue:work` | Enfileirar apenas o identificador da entrega usando a mesma conexão MySQL, dentro da transação. Verificar em teste que um rollback também desfaz o enfileiramento. |
| Interface | [Vue 3, TypeScript e Vite](https://vuejs.org/guide/typescript/overview.html), Pinia e Vue I18n | A área de trabalho agrupa leitor de cartões e painel de conversa. O Pinia preserva rascunhos por conversa na aba aberta. |
| Comunicação | API JSON na mesma origem | O piloto recupera o histórico completo enquanto o trabalho está em curso. Quando o histórico crescer, consultar por posição para recuperar apenas as mensagens novas. |

No fluxo inicial, o navegador envia o `clientMessageId` e a referência à mensagem respondida. O servidor devolve um recibo com `202 Accepted` após a confirmação da transação. O processo CLI é o único ponto que invoca o executor. O piloto começa com um especialista textual e uma pergunta pendente, sem depender do cadastro de toda a equipe.

### O que muda com Symfony 7.4 LTS

| Critério | Laravel 13 | Symfony 7.4 LTS |
| --- | --- | --- |
| Entrega ao especialista | Um job recebe o identificador e chama o serviço. É o formato já usado no RinosOne. | O [Messenger](https://symfony.com/doc/7.4/messenger.html) separa a mensagem do serviço que a trata e pode armazená-la no MySQL via Doctrine. Exige adaptar a configuração e os testes de integração. |
| Persistência | Eloquent facilita cadastros. Manter os modelos do banco dentro dos repositórios evita que as regras de conversa dependam deles. | Doctrine DBAL permite controlar o SQL e as transações sem exigir o ORM. A equipe passa a manter outra forma de integrar a aplicação ao banco. |
| Manutenção | A [política do Laravel](https://laravel.com/docs/13.x/releases#support-policy) prevê correções de segurança até 17/03/2028 para a versão 13 e 24/02/2027 para a 12. Uma biblioteca específica de Laravel compartilhada com o RinosOne precisaria de testes nas duas versões. | O [ciclo LTS](https://symfony.com/releases/7.4) prevê correções de erros até novembro de 2028 e de segurança até novembro de 2029. É a principal vantagem se a prioridade for espaçar atualizações de versão principal. |

### Fronteiras de reúso com o RinosOne

- **Adaptar os comportamentos e os testes.** No RinosOne, `RhWorkScheduleCompositionService` associa uma chave ao conteúdo de um pedido e recupera o recibo de um reenvio. `RhWorkScheduleCompositionConcurrencyTest` exercita duas requisições simultâneas. Para o chat, verificar também a disputa entre duas respostas diferentes à mesma pergunta. A reserva de trabalho em `ProcessWorkspaceTransfer` serve de referência para impedir que dois processos iniciem a mesma entrega.
- **Compartilhar componentes da interface conforme a necessidade.** O `WorkspaceStage.vue` mantém as janelas montadas ao alternar entre elas, útil para preservar rascunhos. Atalhos, painéis e diálogos podem evoluir para componentes Vue independentes do backend. O `WorkspaceShell.vue` depende de instâncias, permissões e serviços do RinosOne. No MadHive, o projeto ativo determina os menus e o conteúdo.
- **Preservar a portabilidade do executor.** O pacote Composer `bigheads/executor` já é independente dos dois frameworks. As regras de retomada e a escolha do destinatário ficam em serviços PHP do MadHive. Os pontos de integração com HTTP, banco e fila podem mudar sem alterar os especialistas.

> [!IMPORTANT]
> O PHP local no Windows está sem `pcntl`, extensão exigida pelo [timeout dos jobs do Laravel](https://laravel.com/docs/13.x/queues#timeout). Configurar `timeoutSeconds` no transporte do BigHeads e prever uma margem adicional no `retry_after` da fila. Se uma chamada ficar sem resultado confirmado, conferir a entrega antes de tentar novamente.

## Quem mantém cada parte

| Responsável | Atribuição |
| --- | --- |
| BigHeads | Manter a [biblioteca PHP](https://github.com/rodrigogml/BigHeads/blob/main/docs/executor-php.md), ler os pacotes, preparar e validar chamadas, selecionar os blocos aceitos, executar o transporte e reconstruir uma sessão. |
| MadHive | Resolver o projeto e o destinatário, autorizar a operação, escolher o catálogo e o transporte, guardar a conversa e a pausa, apresentar os blocos e encaminhar respostas. Manter os especialistas adaptados da empresa. |
| [Favo](favo.md) | Decidir o encaminhamento quando solicitado. O serviço entrega contexto selecionado e recebe uma decisão de coordenação. O Favo continua sem terminal, ferramentas de leitura ou escrita e acesso direto ao projeto. |
| The Last Fool | Conduzir workflows e controlar as transições de cada instância. A fila local atende às entregas do chat. |

Uma entrevista direta com o Discovery pode começar sem convocar o Favo. Um trabalho que já pertence a um workflow deve ser retomado através do responsável pela instância. A biblioteca precisa aceitar catálogos locais para que o MadHive possa trocar o Discovery original pela futura versão MH por configuração.

## Fluxo previsto para a calculadora com vários especialistas

O ensaio atual cobre a pergunta, a pausa, o reenvio e a retomada textual com o Discovery. A troca para Design e a aprovação de revisões são etapas futuras.

1. O Discovery pergunta qual espaçamento usar na primeira abertura. O processo publica a pergunta e grava a continuação privada na mesma transação. A interface mostra o cartão **Desktop → Espaçamento**.
2. O usuário passa para Design, reinicia o MadHive e, depois, responde **Compacto** na pergunta do Discovery. O serviço recupera o destinatário e a pausa pelo vínculo da mensagem original. O rascunho para Design permanece disponível.
3. O serviço verifica o projeto, a conversa, a revisão e o grupo respondido. Em uma única transação, registra a resposta e o recibo, reserva a pausa para aquela entrega e inclui a entrega na fila. Um reenvio idêntico com o mesmo `clientMessageId` recupera o recibo. Uma segunda resposta concorrente não gera outra execução.
4. O processo PHP CLI reserva a entrega, encerra a transação e chama a biblioteca. A chamada ao modelo ocorre fora da transação. O retorno validado determina se haverá outra pergunta, uma continuação técnica, uma conclusão ou uma falha do trabalho.
5. O MadHive registra o resultado e a próxima pausa, se houver, antes de publicar o novo estado. A resposta sobre espaçamento mantém o Briefing vigente até a aprovação de uma revisão.

O histórico público conserva a autoria e o que o usuário efetivamente viu. O registro privado conserva o projeto, a conversa, a execução, o turno, a versão do especialista e a continuação integral. O navegador envia uma referência à pergunta e os valores escolhidos. Somente o serviço resolve caminhos, sessão, ferramentas e permissões. Os [vínculos e conflitos do chat](conversas/contrato.md#situações-a-conferir-no-serviço) continuam valendo.

> [!IMPORTANT]
> Uma entrega aceita pode ainda aguardar o especialista. Se o processo parar depois de acionar o transporte e antes de registrar o resultado, o estado fica incerto. Conservar o recibo e verificar a execução antes de um novo disparo. A unicidade da mensagem no banco, sozinha, não garante execução única fora dele.

## O que já foi conferido

No Windows local, o PHP CLI 8.5.11 com a configuração normal carregou `pdo_mysql`. O serviço `mysql9` usa `127.0.0.1:3307` para conexões clássicas. A porta `3306` corresponde ao MySQL 8 e `33061` ao protocolo X da instância 9. O [preparo local](mysql-local.md) confere a versão e a porta antes de criar o schema e as contas.

O [piloto funcional](../aplicacao/servidor.ps1) escuta em `0.0.0.0:8787`. A aplicação exige [autenticação por sessão](../aplicacao/docs/index.md#conta-e-login) para o Briefing, as conversas, as configurações e suas APIs. O [protótipo estático](../prototipos/index.html) continua disponível em arquivo separado.

No MySQL 9, o [teste de concorrência](../aplicacao/tests/Integration/mysql-concurrency.php) confirmou um único recibo para dois envios iguais e uma única resposta aceita para duas respostas concorrentes à mesma pergunta.

## Primeiro marco funcional

O [piloto do Briefing](piloto-briefing.md) preserva as pausas cifradas. A retomada foi verificada com o transporte simulado e com o Codex CLI real em leitura. A simulação e as perguntas antigas do TLF preservam o contrato textual do catálogo BigHeads. Novas entrevistas reais usam o [pacote do MadHive](discovery/revisao.md). O contrato MH permite `completed` ao entregar a proposta. As perguntas e comparações ficam em `turns.presentation`, separadas da continuação privada e da documentação do projeto.

### Execução do Discovery com Codex

A rota `/discovery` usa o Codex. A rota `/piloto` segue `MH_TRANSPORT`. Cada conversa pertence a um projeto e a um transporte. A listagem, a leitura, os envios e a reserva do trabalho respeitam essa separação. Na migração, uma conversa com qualquer turno real fica integralmente no histórico do Codex. O piloto tem uma única conta. Separar dados por usuário será necessário se houver mais contas no futuro.

Os [padrões globais das conversas](../aplicacao/docs/configuracoes.md#padrões-de-conversa-com-especialistas) ficam no MySQL em `codex_preferences`, sob a chave `*`. A migração preserva as preferências anteriores do Discovery. A primeira mensagem registra as seis escolhas da conversa, o limite de tempo e a origem do executável. A seleção automática acompanha o `PATH` do processo. Uma instalação compartilhada pode ser fixada pelo caminho absoluto e uma cópia do MadHive é identificada pelo diretório original. A retomada preserva as escolhas do primeiro turno e usa a versão vigente nessa origem. As credenciais de autenticação pertencem ao Codex.

O [Executor](../aplicacao/docs/configuracoes.md#executor) separa a consulta de versões, a atualização da instalação ativa e a criação de uma cópia própria. No Windows, o MadHive reconhece o Codex independente em `<raiz>\packages\standalone\current\bin\codex.exe`. O atualizador precisa da raiz dos pacotes e da pasta de entrada original, que pode ser uma junção do Windows. O processo filho recebe `CODEX_HOME=<raiz>`, `CODEX_INSTALL_DIR` com a pasta do executável identificado pelo `PATH` ou pela configuração do servidor e `CODEX_RELEASE` com a versão confirmada. Essas variáveis valem apenas para a atualização. Se a entrada já não apontar para o mesmo executável, o MadHive interrompe a operação antes de chamar o atualizador.

O diagnóstico usa `account/read` e `model/list` do App Server pelo canal privado do processo. Instalações antigas podem recorrer a `login status` e `debug models`. A [autorização por código](../aplicacao/docs/index.md#codex-e-discovery) utiliza uma fila independente. A aplicação entrega os turnos ao executor PHP do BigHeads pela fila de conversas.
