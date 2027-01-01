# MadHive · Aplicação web

A aplicação abre a [área de trabalho](navegacao.md) sem projeto selecionado. O [Chat corporativo](chat.md) permite consultar a Hexa diretamente. O seletor oferece os projetos configurados no servidor. O [piloto da calculadora](#experimentar) e o [protótipo estático](../../prototipos/docs/index.md) permanecem disponíveis separadamente.

> [!IMPORTANT]
> O MadHive é um sistema online. A sessão e as permissões da conta determinam o acesso a todas as funções, inclusive Executor e Discovery. A interface e a API devem oferecer as mesmas operações independentemente do dispositivo, do IP do cliente, do nome do servidor e da rede de origem. Consulte a [decisão de arquitetura](../../docs/backend-php.md#acesso-remoto).

## Executar no Windows

No PowerShell, a partir de `aplicacao/`, use `.\servidor.ps1 iniciar` e abra o [endereço do servidor](#acesso-pela-rede) no navegador. O script inicia o servidor web e dois processos em segundo plano. **Discovery** atende conversas e **CodexAuth** aguarda a autorização por dispositivo na fila `codex-auth`. Use `.\servidor.ps1 status` para conferir os processos e `.\servidor.ps1 parar` para encerrá-los. Depois de alterações no código PHP ou na configuração, reinicie os dois consumidores. Depois de alterações em Vue, execute `npm run build`.

### Conta e login

Acesse `/login` no endereço do MadHive e entre com e-mail e senha. Após o login, a aplicação volta à página solicitada. Para encerrar a sessão, use **Sair** na barra superior. Consulte a tela no [desktop](login.png) e no [celular](login-celular.png).

**Manter-me conectado** começa desmarcado. Nesse caso o cookie da sessão é temporário. Quando a opção é marcada, o Laravel emite um cookie adicional que permite retomar a conta por até 30 dias no mesmo navegador. Use a opção em dispositivos pessoais. O comando **Sair** encerra a sessão atual e renova o token da conta, invalidando os cookies de retomada emitidos anteriormente. Isso não encerra sessões que já estejam ativas em outros navegadores.

O [formulário de entrada](../resources/views/auth/login.blade.php) identifica o e-mail como `username` e a senha como `current-password` no envio nativo. A [oferta de salvar ou preencher credenciais](https://web.dev/articles/sign-in-form-best-practices#support_password_managers) depende do navegador e das preferências do usuário, independentemente da opção de permanência.

Se a autenticação falhar, o formulário mantém o e-mail e a escolha de permanência. O campo de senha volta vazio, com os caracteres ocultos e o foco pronto para outra tentativa. A resposta não inclui a senha. O [aviso de erro](login-erro.png) vem acompanhado de uma breve oscilação horizontal, desativada quando o sistema solicita movimento reduzido.

A primeira versão atende uma única pessoa. A migração cria a tabela `users` vazia. A instalação atual já tem a conta inicial. Em uma instalação nova, grave a conta diretamente no banco usando a [entidade User](../app/Access/Entity/User.php) em um processo local com entrada oculta para a senha. A entidade recebe `name`, `email` e `password`, normaliza o e-mail e armazena o hash. Mantenha os dados pessoais fora das migrações e do repositório. O piloto não oferece rotas de cadastro, gerenciamento ou recuperação de senha.

O [controlador de sessão](../app/Http/Controllers/SessionController.php) usa [autenticação do Laravel](https://laravel.com/docs/13.x/authentication). A sessão web fica em arquivo nesta instalação. O controle de tentativas de login aplica o mesmo limite a qualquer rede. Após cinco falhas em um minuto, novas tentativas do mesmo IP ficam temporariamente limitadas. Uma requisição de página sem sessão válida leva ao login. As APIs respondem com `401` para visitantes. A proteção CSRF pode responder com `419` a um envio com token ausente ou expirado. O navegador recarrega a página sem repetir a operação. A verificação do servidor usa `/up` e dispensa ler o projeto.

### Menu e projetos

Em **Sistema → Conhecimento**, escolha **Especificação de software → [Cartões de definição](../../docs/repertorios/navegador-corporativo.md)** para consultar a árvore corporativa ou **Padrões de interface → [Iconografia](iconografia.md)** para consultar os usos de cada ícone. As duas janelas funcionam sem projeto selecionado e sem executar especialistas.

Para abrir um projeto, use o círculo à direita de **Sair** na barra superior. Selecione **MadHive** e abra **Artefatos → Especificações → Discovery Briefing** para consultar as definições reais deste repositório. No celular e no tablet, toque no logo para abrir o menu lateral. O [guia de navegação](navegacao.md) explica a troca de janelas e a leitura do catálogo.

Em **Arquivos do projeto**, abra [textos, código, PDF, imagens, mídia, fontes, pacotes, planilhas, catálogos SQLite e binários](documentos.md) em abas do [MadEditor](documentos/mad-editor.md). Eles abrem em leitura. Para alterar texto UTF-8, código ou Markdown, use [**Editar** e **Salvar**](documentos/mad-editor.md#editar-e-salvar). Para começar em branco ou gravar uma cópia no projeto, use [**Novo arquivo** ou **Salvar como**](documentos/mad-editor.md#criar-um-arquivo-ou-salvar-como). Todos os arquivos compartilham uma única tarefa. Para experimentar, abra `aplicacao/docs/index.md` no próprio MadHive e siga o [guia de abertura de arquivos](navegacao.md#abrir-um-documento). Escolha um título em [**Estrutura**](documentos.md#modos-e-estrutura) e alterne para **Raw** para consultar o Markdown original.

Em **Sistema → Configurações → Geral**, abra as [janelas de Projetos e Executor](configuracoes.md). **Projetos** gerencia o catálogo no MySQL e permite escolher e verificar pastas do servidor. O seletor da barra superior acompanha as alterações salvas. **Executor** permite gerenciar pelo navegador as [configurações do Codex CLI](#codex-e-discovery) do servidor.

Em [Git](git/index.md), consulte o histórico, prepare alterações, faça commits locais e gerencie branches, tags e stash. A comparação no MadEditor permite preparar trechos ou linhas. Também é possível [comparar dois textos salvos](documentos/mad-editor.md#comparar-dois-arquivos-ou-revisões) em Arquivos do projeto, inclusive sem Git.

Use [Remotos](git/index.md#remotos-e-sincronização) para clonar, buscar, integrar e publicar. A [Central de conflitos](git/index.md#resolver-conflitos) abre o resultado editável no MadEditor.

Para trabalhar em paralelo, consulte [repositórios e submódulos](git/repositorios.md), separe [tarefas e pilhas](git/tarefas.md) ou abra [cópias de trabalho](git/copias.md) com índices independentes. [Arquivos grandes e SVN](git/arquivos-grandes.md) reúne os recursos de Git LFS e da ponte com Subversion.

Para acompanhar uma mudança, [investigue o histórico e a autoria](git/investigacao.md), [fixe uma revisão entre commits](git/index.md#revisar-um-intervalo) ou [separe trechos em prateleiras](git/prateleiras.md). Consulte [Operações e recuperação](git/recuperacao.md) para recuperar uma referência, corrigir a sequência de commits ou localizar uma regressão.

### Aparência

Após entrar, use o botão de sol e lua na barra superior. Escolha **Sistema**, **Claro** ou **Escuro** e ajuste separadamente a fonte, o espaçamento e o tamanho dos ícones e controles. **Restaurar padrão** volta a acompanhar o sistema operacional e repõe as três escalas no nível intermediário.

Consulte as capturas do [tema claro](aparencia-clara.png), do [tema escuro](aparencia-escura.png) e do [painel no celular](aparencia-celular.png). O [guia de aparência](aparencia.md) explica a persistência das escolhas e o uso dos tokens em novas telas. As [Regras da interface](regras-da-interface.md) orientam a disponibilidade dos botões e a resposta às ações do usuário.

### Instalar como aplicativo (PWA)

Abra o MadHive por HTTPS com um certificado confiável no Edge ou Chrome e use a opção **Instalar** na barra de endereço ou no menu do navegador.

O [manifesto](../public/manifest.webmanifest) define a abertura em janela própria, a abelha como ícone e o fundo escuro para a abertura do Android. A variante adaptável do ícone tem margem para preservar as asas e antenas no recorte do sistema. Até o Vue montar a interface, o selo “made at MadHive” acompanha o [indicador de carregamento](aparencia.md#carregamento-avisos-e-ações).

O [service worker](../public/service-worker.js) guarda a página **Sem conexão** e os arquivos públicos de aparência. Login, conversas e APIs continuam a depender do servidor. Se o servidor ficar indisponível, a PWA instalada pode abrir essa página nas visitas seguintes.

#### Recarregar pelo toque

Na PWA ou no navegador, arraste um dedo para baixo a partir da barra superior escura. Solte quando aparecer [**Solte para recarregar**](recarregar.png). Para cancelar, volte o dedo em direção à barra antes de soltar. Se houver rascunhos de conversa, referências por enviar ou alterações pendentes nas janelas de configuração, a aplicação pede confirmação antes de descartá-los.

O [gesto](../resources/js/workspace/usePullToRefresh.ts) recarrega a rota atual ao soltar depois de um deslocamento vertical de pelo menos 80 px. Começar o movimento no Briefing ou no chat preserva a rolagem de cada painel.

### Acesso pela rede

O servidor de desenvolvimento escuta em `0.0.0.0:8787`. Execute `.\servidor.ps1 status` para consultar os endereços atuais. Abra no navegador a URL publicada do MadHive. Os caminhos deste guia, como `/piloto` e `/discovery`, são relativos a essa URL. A interface utiliza a API da mesma origem.

> [!WARNING]
> O servidor de desenvolvimento usa HTTP. Configure [HTTPS antes de transmitir credenciais pela rede](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html#transmit-passwords-only-over-tls-or-other-strong-transport). Mantenha `APP_KEY` privada e estável para restaurar as pausas cifradas.

### Instalação inicial

Prepare o [MySQL 9 local e as contas](../../docs/mysql-local.md). Use PHP 8.5 com `pdo_mysql`, `gd` para validar logos, `zip` para downloads e pacotes, `xmlreader` para planilhas, `sqlite3` para o catálogo de bancos e `pdo_sqlite` para a suíte de testes, Composer 2, Node.js 24 e npm. Mantenha um checkout do BigHeads com o executor PHP e o catálogo em `../../bigheads`, ao lado do repositório MadHive. O Composer copia o pacote para `vendor`. Os comandos de instalação inicial são executados em `aplicacao/`.

```powershell
php "$env:LOCALAPPDATA\Composer\composer.phar" install
if (!(Test-Path -LiteralPath .env)) {
    Copy-Item -LiteralPath .env.example -Destination .env
    php artisan key:generate
}
php artisan migrate
npm ci
npm run build
.\servidor.ps1 iniciar
```

Use o caminho local do Composer ou o comando `composer` se disponível. Gere a chave somente com `APP_KEY` vazia. O conector carrega a conta `madhive_migrate` ao executar `php artisan migrate`. Web, fila, testes de concorrência e `php artisan migrate:status` usam `madhive_app`. As credenciais ficam em `%LOCALAPPDATA%\MadHive\mysql` e não entram no `.env`. Os testes PHPUnit rodam em SQLite em memória.

## Experimentar

Abra `/piloto` para experimentar o [Briefing da calculadora](../../mh-docs/discovery/exemplo-calculadora.json). Com a configuração padrão, essa rota usa o histórico da simulação. O PHP atende o navegador e outro processo PHP executa os turnos pelo pacote Composer `bigheads/executor`.

1. Busque **Idiomas** com Ctrl+K. Em **Desktop**, clique em **Revisar** e escolha uma conversa. A referência aparece no campo de mensagem. Fechar o diálogo ou remover a referência antes de enviar deixa o Briefing e o histórico intactos.
2. Para o ensaio de espaçamento, use **Revisar espaçamento** no chat vazio ou escreva uma mensagem. Envie pela seta ou com Enter. Shift+Enter insere uma quebra de linha.
3. Aguarde a pergunta, recarregue a página e escolha **Compacto** ou **Confortável**. A escolha apenas preenche o campo. Edite o texto se desejar e envie. A conversa pode ser reaberta pelo seletor do chat. Rascunhos são temporários.
4. No desktop, arraste a divisória ou use as setas com a divisória em foco. Mude o lado do painel pelo cabeçalho. No celular, use o botão de conversa na janela do Briefing e o botão de fechar do chat.

Com `MH_TRANSPORT=simulated` o executor prepara e valida o trabalho `discovery-briefing` de `tlf-sdd-1-discovery-briefing`. O transporte reproduz a pergunta de espaçamento em qualquer cartão. O primeiro resultado é `needs_creator`. A resposta do usuário retoma a mesma execução e produz `continue`. O ensaio para nesse ponto. Um novo pedido abre outra execução, preservando o histórico. Nenhum arquivo de origem é atualizado.

## Codex e Discovery

Na área de trabalho, abra **Sistema → Configurações → Geral → Executor**. **Recarregar** consulta o caminho do executável, a versão, o estado de autenticação e o catálogo de modelos do Codex CLI. A linha **Versão disponível** mostra a versão estável publicada. Use a seta circular para consultar novamente e receber um aviso no alto da tela.

1. Confira a origem em **Instalação**. Para atualizar a instalação ativa, use o botão de download na linha **Versão disponível** e confirme. Acompanhe o progresso e o resultado no diálogo. Para instalar uma cópia separada ou trocar de executável, abra [Gerenciar instalações](configuracoes.md#executor).
2. Na linha **Autenticação**, use **Entrar no Codex CLI**, copie o código e abra **Autorizar acesso**. A autorização acontece pelo navegador, de qualquer dispositivo. Volte ao MadHive para conferir o e-mail da conta. O comando **Sair do Codex CLI** encerra a sessão desse perfil no servidor.
3. Escolha os [padrões de conversa com especialistas](configuracoes.md#padrões-de-conversa-com-especialistas) e salve. Novas conversas usam essas preferências. A retomada mantém as escolhas do turno inicial.
4. Para ensaiar o fluxo com a calculadora, abra `/discovery`. Nos pilotos, a janela de configuração também oferece **Abrir Discovery com Codex**. Use **Revisar idiomas do desktop** ou anexe um cartão pela ação **Revisar**. Confira o texto antes de enviar. O envio executa o especialista pela fila e pode consumir tokens.

Veja a [janela atual do Executor](configuracoes.md) e a [decisão sobre a integração com o BigHeads](../../docs/execucao-de-especialistas.md).

> [!IMPORTANT]
> A sessão do MadHive dá acesso à janela de configuração e à entrevista. Para executar uma entrevista, o Codex CLI precisa estar autenticado no servidor. O navegador não precisa de uma instalação do Codex.

O Codex usa a pasta do projeto quando ela existe. Na ausência de uma pasta definida, o diretório padrão fica em [Work](../../Work/) na raiz do MadHive, inclusive para operações sem projeto e chamadas internas. O Git preserva apenas o arquivo `.gitignore` dessa pasta. A calculadora mantém a pasta própria do piloto em `aplicacao/storage/app/private/calculadora`.

A autorização usa o [App Server do Codex](https://developers.openai.com/codex/app-server/) por entrada e saída padrão no servidor. O processo dedicado permite atender as consultas do navegador enquanto aguarda o provedor. Os processos web e de fila devem compartilhar o perfil do CLI, a chave da aplicação e o cache. O desafio é temporário, cifrado no cache e vinculado ao usuário que o iniciou. A fila recebe somente o identificador da operação.

O servidor consulta a versão estável de `@openai/codex` no registro oficial do npm. Antes de atualizar, confere novamente a instalação e a versão oferecida. O sucesso depende de um novo diagnóstico que confirme a versão solicitada na mesma origem e no mesmo caminho.

- **Seleção automática** usa o primeiro executável do `PATH` do servidor.
- **Executável compartilhado** fixa o caminho absoluto de `codex` ou `codex.exe` no servidor. O MadHive aceita executáveis do `PATH` ou de `MH_CODEX_EXECUTABLES`. Nessa variável, separe os caminhos completos por `PATH_SEPARATOR` (`;` no Windows e `:` no Linux). No Windows, também é possível indicar outro `codex.exe` local com assinatura válida da OpenAI.
- **Cópia do MadHive** usa Node.js e npm para obter o pacote nativo no Windows. O instalador valida assinatura, recursos e versão, substitui o pacote na pasta da cópia selecionada e restaura o anterior se a publicação falhar. A pasta em `%LOCALAPPDATA%\MadHive\codex\versions` é identificada pela versão inicial. O campo `managedVersion` continua sendo essa chave, enquanto `version` informa a versão em uso.

Na seleção automática ou por caminho, o MadHive chama [`codex update`](https://developers.openai.com/codex/cli/reference/#codex-update) no executável ativo. Em caso de falha, a origem é preservada. Veja [como o servidor identifica a instalação no Windows](../../docs/backend-php.md#execução-do-discovery-com-codex).

Uma entrevista em pausa preserva a origem e as preferências do turno inicial. Se essa instalação for atualizada, a retomada utilizará o executável atualizado. Downloads podem ocupar o servidor de desenvolvimento durante a operação.

### Revisar o cartão de idiomas

1. Em `/discovery`, escolha **Nova conversa → Revisar idiomas do desktop**. O atalho anexa o cartão e sugere um pedido que separa traduções futuras, idiomas da entrega e RTL. O texto fica disponível para edição.
2. Envie o pedido. Se o especialista apresentar alternativas, selecione uma opção e acrescente os detalhes que desejar. Apenas o envio da resposta retoma a sessão. Consulte a [pergunta do ensaio](discovery-pergunta.png).
3. Confira a proposta e abra **Fonte** para consultar a origem de cada valor. Clique na referência da primeira mensagem para localizar o cartão original no leitor. Veja o resultado no [desktop](discovery-proposta.png) e no [celular](discovery-celular.png).

> [!IMPORTANT]
> O [curador MH](../../docs/discovery/revisao.md) atua em modo de leitura. A comparação fica na conversa, sem gravar o documento ou sua cópia em `storage/app/private/calculadora`. Após a conclusão, uma nova mensagem inicia outra entrevista. Para rever um assunto específico, anexe novamente o cartão.

Com `MH_TRANSPORT=simulated`, a rota `/piloto` mantém a demonstração. Com `MH_TRANSPORT=codex`, o piloto usa o executor real. A escolha do transporte preserva as mesmas regras de acesso. A rota `/` abre a área de trabalho em ambos os casos. Uma pergunta em andamento continua com o especialista de origem, inclusive no [ensaio textual anterior](codex-entrevista.png).

## Contrato do piloto

Para acesso HTTPS por um túnel nesta máquina, preserve o cabeçalho `Host` da aplicação e encaminhe o protocolo em [`X-Forwarded-Proto`](https://developers.cloudflare.com/fundamentals/reference/http-headers/#x-forwarded-proto). O [Laravel](https://laravel.com/docs/13.x/requests#configuring-trusted-proxies) considera esse cabeçalho quando a conexão vem do proxy em `127.0.0.1` ou `::1`. A regra de acesso do usuário continua a mesma em qualquer rede.

Todas as chamadas da área de trabalho exigem uma sessão válida. Envie as alterações da API como JSON, com o token CSRF da sessão, a partir da própria origem da aplicação. A exceção é o [envio de arquivos do dispositivo](navegacao.md#criar-renomear-e-transferir), que exige `multipart/form-data` e respeita `upload_max_filesize` e `post_max_size` do PHP. Nos envios com Codex, na gestão dos projetos e nas consultas de pastas, o servidor responde com `415` para formato incompatível e `403` se o cabeçalho `Origin` informado divergir do esquema, host ou porta da aplicação acessada.

| Operação | Comportamento |
| --- | --- |
| `GET /api/workspace` | Briefing, revisão do arquivo, transporte e lista de conversas do projeto. |
| `POST /api/conversations/{uuid}/messages` | Recebe `clientMessageId`, `text`, `revision` e, quando aplicável, `reference` e `replyTo`. Devolve `202` com `receiptId` após confirmar a transação. |
| `GET /api/conversations/{uuid}` | Histórico visível ao usuário e estado do último turno. A continuação privada fica no servidor. |

As rotas acima usam o transporte configurado em `MH_TRANSPORT`. A tela `/discovery` sempre usa o Codex e acessa as mesmas operações em `/api/discovery/workspace`, `/api/discovery/conversations/{uuid}/messages` e `/api/discovery/conversations/{uuid}`. O servidor separa os históricos por projeto e transporte.

| Operação do Executor | Efeito no servidor |
| --- | --- |
| `GET /api/codex` | Consulta o diagnóstico e as preferências. |
| `POST /api/codex` | Salva os padrões globais de conversa. Envie `model` e `effort` ou use `null` para os padrões. Os campos opcionais `serviceTier`, `showComments`, `reasoningSummary`, `showExecution` e `timeout` preservam os valores salvos quando omitidos. |
| `POST /api/codex/login` | Recebe `installationId` e devolve `202` com identificador e estado da autorização. |
| `GET /api/codex/login/{id}` | Acompanha a autorização. Durante `waiting`, inclui `url` e `code`. Após `success`, consulte o diagnóstico de novo. |
| `POST /api/codex/login/{id}/cancel` | Cancela o desafio pendente do usuário. |
| `POST /api/codex/logout` | Recebe `installationId`, encerra a sessão do CLI e devolve o diagnóstico atualizado. |
| `GET /api/codex/usage` | Envie `X-Codex-Installation` com o identificador do diagnóstico. Retorna a [franquia da conta ativa](configuracoes.md#consumo-e-franquia-do-codex), com janelas, créditos e eventuais cupons. |
| `POST /api/codex/usage/redeem` | Após a confirmação explícita, envie `installationId` e a referência temporária `selection`. Se a condição de resgate mudou ou expirou, a API responde com 409. Consulte a franquia novamente após a operação. |
| `GET /api/codex/release` | Consulta a versão estável. Para comparar com a instalação em uso, envie o `installationId` no cabeçalho `X-Codex-Installation`. A resposta 409 indica que a seleção ou versão mudou. |
| `POST /api/codex/update` | Atualiza a instalação ativa. Recebe `version` e o `installationId` do diagnóstico. Responde com 409 se a confirmação estiver desatualizada. |
| `GET /api/codex/installations` | Informa a disponibilidade da seleção automática (`system`), os caminhos compartilhados (`shared`) e as cópias gerenciadas (`managed`). |
| `POST /api/codex/install` | Instala e seleciona uma cópia gerenciada da versão estável confirmada. |
| `POST /api/codex/managed` | Seleciona uma cópia existente pelo `id` e pela `version` apresentados na lista. |
| `POST /api/codex/managed/remove` | Exclui a cópia inativa identificada por `id` e `version`. Retorna a lista atualizada ou `409` se ela mudou ou continua em uso. |
| `POST /api/codex/system` | Com `executable`, seleciona o caminho absoluto compartilhado. Sem esse campo, volta à seleção automática pelo `PATH`. |

A [consulta de franquia](../app/Codex/Service/CodexUsage.php) lê `account/read` e `account/rateLimits/read` no mesmo App Server. A aplicação não envia os identificadores privados da conta ou dos cupons ao navegador. A referência de resgate vale por dez minutos, pertence ao usuário e é consumida uma única vez. A falta de confirmação do CLI gera 502 e exige nova leitura, sem repetição automática.

Os comandos `POST /api/codex/install` e `POST /api/codex/update` aceitam `Accept: application/x-ndjson` para acompanhamento. O cliente lê um objeto JSON por linha. Eventos de `step` descrevem as etapas à medida que o servidor executa a operação. O último evento contém `result` com o estado da instalação ou `error` com uma mensagem. Se a conexão terminar sem esse evento, consulte a instalação antes de tentar de novo. Clientes que solicitam `application/json` continuam recebendo uma única resposta.

Nas entrevistas com Codex, a mensagem do Discovery mantém `text` e pode incluir `blocks`, `proposal` e a atividade pública opcional em `activity`. O servidor entrega apenas os dados de apresentação, preservados no histórico. Uma pergunta aceita texto livre e seleção única ou múltipla. A seleção prepara o texto que será enviado com `replyTo`. A comparação inclui a revisão e as listas `changes` e `preserved`. Os cartões do repertório e os templates permanecem privados.

Cada envio idêntico com a mesma chave recupera o recibo. O serviço rejeita chaves reutilizadas com conteúdo divergente, revisão antiga, troca de referência durante uma pergunta do MH e respostas fora de ordem com `409`. Dados inválidos resultam em `422`.

- `invalid` indica que a resposta recebida do curador MH falhou na validação. O histórico contém um aviso do sistema sem reproduzir a saída rejeitada. É possível iniciar outra entrevista.
- `uncertain` bloqueia novos envios nessa conversa. Confira o recibo e o resultado do transporte antes de considerar outra execução. O worker usa uma tentativa, até 120 segundos no transporte e prazo de 180 segundos para a fila reentregar um trabalho abandonado.

## Verificar a instalação

```powershell
php artisan migrate:status
php vendor/bin/phpunit
php tests/Integration/mysql-concurrency.php
node --test tests/Unit/*.test.mjs
npm run build
```

Após compilar a interface, rode `npm run test:workspace`. Para preparar o navegador pela primeira vez, use `npx playwright install chromium` após `npm ci`. Os [testes de navegação](../tests/Browser/workspace.test.mjs) verificam a largura do mega menu, as faixas de tela, a barra de tarefas, o painel móvel e os rascunhos. Os [testes do MadEditor](../tests/Browser/madEditor.mjs) verificam a tarefa única, a retomada das abas e a navegação no celular. Os [testes de documentos](../tests/Browser/documents.mjs) exercitam a busca no texto, a navegação por linha, os caracteres ocultos, o conversor Markdown do servidor, o PDF.js e a retomada da leitura. Os [testes de Conhecimento](../tests/Browser/knowledge.test.mjs) usam o PHP para carregar as definições reais. Os testes de navegador usam a aplicação compilada e dispensam servidor e conta de usuário.

O [teste de concorrência](../tests/Integration/mysql-concurrency.php) usa o MySQL 9 local, uma fila exclusiva e processos PHP independentes. Cria e remove apenas sua conversa de ensaio. O teste exige transporte simulado. Veja a [arquitetura](../../docs/backend-php.md) e as [etapas seguintes](../../docs/piloto-briefing.md).
