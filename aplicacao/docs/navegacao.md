# Área de trabalho do MadHive

Na tela inicial (`/`), a área central fica livre até a abertura de uma ferramenta. A barra escura contém o logo, **Aparência**, **Sair** e o seletor de projeto. O círculo à direita exibe `?` sem seleção, a imagem do projeto quando disponível ou suas iniciais.

## Menu

- **Sistema → Conhecimento** abre o megamenu **Base de Conhecimento** no desktop e expande as mesmas opções na gaveta do celular e do tablet. Cada opção abre uma janela de consulta ao acervo da empresa, disponível mesmo sem projeto selecionado.
  - **Especificação de software → [Cartões de definição](../../docs/repertorios/navegador-corporativo.md)** reúne a árvore e o catálogo de perguntas, condições e critérios usados pelos especialistas.
  - **Padrões de interface → [Iconografia](iconografia.md)** reúne os ícones do MadHive, seus significados e exemplos de uso.
- **Configurações** fica por último na seção **Sistema**. Em **Geral**, oferece [Executor e Projetos](configuracoes.md), nessa ordem, mesmo sem projeto selecionado. **Executor** permite configurar pelo navegador o Codex CLI instalado no servidor. **Projetos** permite cadastrar, editar e remover projetos do catálogo do servidor.
- **Projeto** assume o nome do projeto aberto. Em **Artefatos → Especificações → Discovery Briefing**, consulte as decisões registradas para esse produto. Use **Fechar projeto** para encerrar a leitura e desfazer a seleção.

![Menu Conhecimento no celular, tablet e desktop](conhecimento/menu.png)

Cada seção pode ser recolhida. A largura da área visível do navegador define como abrir o menu e alternar entre janelas.

| Largura | Menu | Janelas |
| --- | --- | --- |
| Celular, abaixo de 640 px | Toque no logo ou segure a margem esquerda e arraste para a direita. | A janela ocupa a área disponível sem moldura. O botão esquerdo da barra inferior abre a lista de janelas. |
| Tablet, de 640 a 1023 px | A mesma gaveta do celular. | Sem moldura. A barra de tarefas fica abaixo da janela. |
| Desktop, a partir de 1024 px | Barra lateral recolhível. O mega menu ocupa toda a largura entre a barra e a borda direita, mesmo com uma única seção. | A janela mantém a margem e a moldura. A barra de tarefas fica abaixo dela. |

No desktop, clique em uma área vazia da barra lateral ou use o controle inferior para alternar entre a barra expandida e a compacta. A preferência fica no navegador. Abrir um documento ou uma janela do sistema compacta a barra temporariamente.

O mega menu cobre as janelas e a barra de ferramentas até a borda direita. A área das janelas (`.stage`) isola suas camadas internas para que abas e cabeçalhos fixos continuem visíveis durante a rolagem sem interceptar cliques no menu.

As setas verticais controlam as seções nas duas larguras. A seta para cima recolhe a seção e a seta para baixo a expande. Alterar a largura da barra preserva as seções recolhidas. O mega menu usa linhas compactas com o mouse e mantém alvos maiores para o toque.

![Seções e mega menu com a barra expandida e compacta](configuracoes/detalhe-menu.png)

No celular, mantenha o dedo nos primeiros 40 px da margem esquerda por 300 ms. Quando a lateral do menu aparecer, arraste cerca de 72 px para a direita e solte. Soltar antes, rolar na vertical ou encostar um segundo dedo cancela o gesto. Se o Android capturar a borda extrema, comece um pouco mais para dentro da tela.

![Abertura do menu sobre a ficha de Canais](conhecimento/gesto-menu.png)

No celular e no tablet, a área livre da gaveta preserva o menu aberto. Para fechar a gaveta, toque fora dela, use **Voltar**, pressione Esc ou use o X. Arrastar a partir do logo continua acionando o [gesto de recarga](index.md#recarregar-pelo-toque).

## Voltar e retomar a aplicação

O botão e o gesto **Voltar** tratam uma etapa por vez em celulares, tablets, dispositivos de toque e na aplicação instalada.

1. Um diálogo, a gaveta ou uma lista aberta recebem o pedido primeiro. As regras de cancelamento da operação continuam valendo.
2. A ferramenta em uso recebe **Voltar**. Em **Arquivos do projeto**, o comando sobe um nível até a raiz. Uma ferramenta sem navegação interna consome o comando. Em **Cartões de definição**, seguir um vínculo permite retornar à ficha anterior. No celular, o próximo passo leva à árvore ou à busca. No [MadEditor](documentos/mad-editor.md), **Voltar** recupera a última aba visitada ainda aberta. No **Briefing**, Voltar recolhe o índice aberto, recupera a leitura anterior à busca e permite refazer o caminho entre cartões.
3. A janela anterior reaparece quando disponível. No fim da sequência, **Voltar** fecha o Briefing e mantém o projeto selecionado. Nas demais janelas, minimiza a janela ativa e preserva as edições pendentes.
4. Na área de trabalho, o MadHive consome o pedido em silêncio. **Sair** na barra superior continua sendo o comando de logout.

O [controle de navegação](../resources/js/workspace/useWorkspaceBack.ts) combina [pedidos nativos de fechamento](https://developer.mozilla.org/en-US/docs/Web/API/CloseWatcher) e o histórico da aba. Só o marcador de navegação é gravado no histórico. As janelas, buscas e edições ficam na memória do documento.

> [!NOTE]
> Alternar entre aplicativos mantém a tela enquanto o sistema conserva o documento. Se o navegador restaurar a página pelo histórico, o MadHive verifica a sessão com `GET /api/session` e o token da página. A mesma sessão recebe HTTP 204. Uma sessão encerrada ou substituída (401 ou 419) exige recarregar. Uma falha de rede isolada preserva a tela. Recarregar manualmente ou encerrar o processo pode descartar dados ainda não salvos.

## Alternar entre janelas

No tablet e no desktop, cada janela aberta tem um ícone na barra de tarefas. A janela ativa ganha uma pequena ampliação e uma pílula amarela sob o ícone. O fundo permanece transparente. Ao passar o ponteiro, o ícone se eleva e o título aparece. A marca permanece no lugar. A levitação respeita a preferência do sistema por movimento reduzido. A barra desaparece ao fechar a última janela.

O ponto vermelho no canto superior direito do ícone indica **alterações não salvas**. Ele pode aparecer também em uma janela minimizada. A dica sobre o ícone identifica a pendência. O ponto desaparece ao salvar ou descartar as edições.

No celular, toque no ícone de janelas da barra inferior. O [painel inferior](configuracoes/celular-janelas.png) mostra o ícone de cada janela à esquerda do nome, sem moldura. A janela ativa aparece primeiro, com uma marca de seleção à direita. Escolha outra janela ou feche a lista pelo X, pelo fundo ou por Esc. Minimizar mantém a janela na lista.

O botão e o título do painel compartilham o [SVG Troca direta](../resources/js/workspace/WindowSwitcherIcon.vue), opção 5 das [seis propostas](configuracoes/icones-janelas.svg). As duas janelas e as setas representam a troca de contexto. O SVG herda a cor do texto em cada superfície.

![Troca de janelas no celular, tablet e desktop](configuracoes/janelas.png)

Para ajustar o tema e as escalas da interface, use **[Aparência](aparencia.md)** na barra superior.

## Painel de ferramentas

No desktop e no tablet, abaixo de **Fixar painel**, ficam **Chat**, **MadEditor**, o divisor, **Arquivos do projeto** e [**Git**](git/index.md). As setas para cima e para baixo alternam as ferramentas do painel. O caderno do [MadEditor](documentos/mad-editor.md) abre uma janela central e mantém a ferramenta fixada.

- Ao escolher uma aba, o painel se abre sobre as janelas. Clique fora, mova o foco para outro controle ou pressione Esc para recolhê-lo.
- Use o primeiro ícone para manter o painel aberto e reservar sua largura no layout. Ao desafixar, o painel volta a sobrepor as janelas e se recolhe quando perde o foco.
- No [desktop](ferramentas/desktop-largura-painel.png) e no [tablet](ferramentas/tablet-largura-painel.png), o painel ocupa inicialmente **30% da largura visível**, incluindo a barra de ícones, com mínimo de 240 px. A proporção acompanha a janela até o primeiro ajuste manual. No [celular](ferramentas/celular-largura-painel.png), a ferramenta ocupa toda a largura.
- Arraste a borda esquerda para ajustar a largura. Com a borda em foco, use as setas esquerda e direita. Home e End ajustam para o mínimo e o máximo. O limite é de 50% da largura visível quando fixado e 80% quando sobreposto.

No celular, a barra inferior fica disponível [desde a abertura](ferramentas/celular-abertura.png), mesmo sem projeto ou janela aberta. As quatro áreas de toque são **Janelas abertas**, **Chat**, **MadEditor** e **Ferramentas**. A chave de boca abre a [lista de ferramentas](ferramentas/celular-lista-ferramentas.png). Cada ferramenta ocupa a área da janela. Use **X** para retornar à janela anterior com o foco no botão correspondente.

Na [abertura e retomada da aplicação](ferramentas/abertura.png), a área de trabalho do celular respeita a altura visível informada pelo navegador. Isso mantém a barra ao alcance quando parte da página fica encoberta. Durante o zoom por gesto, o navegador controla a ampliação.

![Acesso ao Chat no celular, tablet e desktop](ferramentas/acesso-chat.png)

> [!NOTE]
> O [Chat corporativo](chat.md) permite conversar com a Hexa com ou sem projeto selecionado. [Revisar um cartão](chat.md#revisar-um-cartão) abre o mesmo painel e mantém a posição na árvore. O projeto aberto e os arquivos visíveis na tela ficam fora da consulta.

### Arquivos do projeto

Selecione um projeto na barra superior para listar a pasta cadastrada. Um toque ou clique seleciona uma pasta ou um arquivo. Para entrar em uma pasta, toque ou clique duas vezes na linha, ou acione a seta à direita. Use **Voltar**, **Subir um nível** ou um nome no caminho para navegar aos níveis anteriores. Na raiz, **Voltar** mantém a ferramenta aberta na mesma pasta. As pastas aparecem antes dos arquivos. O primeiro lote traz até 2.000 itens e **Carregar mais** acrescenta o próximo lote quando houver itens restantes.

O caminho ocupa uma única linha. Quando faltar espaço, clique ou toque no [caminho abreviado ou nas reticências](ferramentas/caminho-abreviado.png) para abrir a hierarquia. Cada pasta ocupa uma linha, com recuo por nível e destaque na pasta atual. Escolha um nível anterior para navegar até ele ou use **Esc** ou **Voltar** para fechar a lista sem mudar de pasta. Veja como fica no [celular](ferramentas/celular-caminho.png), no [tablet](ferramentas/tablet-caminho.png) e no [desktop](ferramentas/desktop-caminho.png).

Ao entrar em uma pasta ou voltar a um nível anterior, a lista desaparece imediatamente. A área de conteúdo mostra apenas **Carregando arquivos…** até a resposta. **Carregar mais** mantém os itens já exibidos enquanto busca o próximo lote.

O ícone à esquerda do nome identifica o [tipo de arquivo](iconografia.md#tipos-de-arquivo). O ponto de interrogação indica um nome ou extensão sem correspondência no catálogo. O olho à direita oferece abertura direta no leitor.

O [explorador](../resources/js/workspace/ProjectFiles.vue) usa a raiz do projeto cadastrado no servidor. A navegação omite links simbólicos e junções. O navegador recebe caminhos relativos à raiz.

#### Abrir um documento

Para [ler textos, código, documentos, imagens, mídia, fontes, pacotes, planilhas e binários](documentos.md), use o olho à direita do arquivo, **Abrir** no menu de contexto, Enter ou dois cliques ou toques na linha. A abertura funciona também nos resultados da busca. Em seleção múltipla, a linha continua marcando e desmarcando itens.

Em arquivos sem extensão ou com sufixos como `.bak`, `.sav` e `.dat`, o duplo clique usa a [detecção pelo conteúdo](documentos.md#formatos) quando não há leitor próprio. Para escolher o modo manualmente, clique com o botão direito ou mantenha o toque e use **Abrir como texto** ou **Abrir em hexadecimal**. O servidor verifica o conteúdo e mantém os bloqueios de nomes sensíveis, como `.env`. Binários reconhecidos sem prévia própria abrem diretamente em hexadecimal.

Quando disponível, abra [**Estrutura**](documentos.md#modos-e-estrutura) e escolha uma função, tag, propriedade, seção ou registro. Alterne entre **Formatado**, **Raw** e **Visualização** para consultar o mesmo trecho nos modos oferecidos pelo arquivo.

Nos modos de fonte, use **¶ Mostrar caracteres ocultos** para ver espaços, tabulações e fins de linha. Use **Buscar no texto** (`Ctrl+F` ou `⌘F`) ou **Ir para linha** (`Ctrl+G` ou `⌘G`). Informe o número do modo atual a partir de 1 e pressione Enter. Para usar um número da fonte original, escolha **Raw**.

Os arquivos ocupam abas da mesma janela do [MadEditor](documentos/mad-editor.md). **Listar abas** permite procurar por nome ou pasta. Abrir de novo o mesmo caminho recupera a leitura. Para consultar as alterações do servidor, use **Atualizar** na aba.

Para texto, código e Markdown compatíveis, use [**Editar**](documentos/mad-editor.md#editar-e-salvar). Na faixa de abas, [**Salvar todos**](documentos/mad-editor.md#salvar-todos) grava as alterações pendentes e mantém as abas abertas. **Salvar e fechar** retorna à leitura na mesma aba. Minimizar mantém os leitores e as edições. Fechar a janela pede confirmação para alterações pendentes e guarda a lista de abas somente durante a sessão atual do projeto.

#### Buscar, ordenar e consultar detalhes

Acione a lupa ao lado do caminho, digite parte do nome e pressione Enter ou **Buscar**. **Nesta pasta** considera os nomes do nível atual. **No projeto inteiro** parte da raiz e percorre as subpastas acessíveis. A busca ignora diferenças entre maiúsculas e minúsculas e considera os caracteres digitados literalmente. Os resultados do projeto mostram a pasta de origem para distinguir nomes iguais. **Limpar busca** volta à lista da pasta. Entrar em uma pasta encontrada encerra a pesquisa.

Use **Ordenar por** para escolher nome, tamanho ou data de modificação em cada direção. A ordenação vale para todos os resultados antes da divisão em lotes. As pastas continuam primeiro. O tamanho se refere aos arquivos individuais. **Exibir detalhes** acrescenta o tamanho e a data local às linhas. No menu de contexto, **Detalhes** mostra também o caminho, o tipo e a contagem exata de bytes do arquivo.

#### Criar, renomear e transferir

- **Novo arquivo** abre o [seletor de nome e pasta](documentos/mad-editor.md#criar-um-arquivo-ou-salvar-como). Use a barra para criar na pasta atual ou na única pasta selecionada. O menu de contexto de uma pasta também oferece esse comando. Ao confirmar, o arquivo vazio abre em edição no MadEditor e a lista mantém a busca e a seleção.
- **Criar pasta** cria uma subpasta no local indicado na barra de navegação. Informe apenas o nome.
- **Renomear** atua sobre o único item selecionado ou o item do menu de contexto. Para arquivos, o campo seleciona inicialmente o nome sem a extensão.
- **Enviar arquivos** permite escolher um ou vários arquivos no dispositivo. Confira a pasta de destino e confirme o envio. Cada arquivo segue em um pedido separado, sujeito aos limites de upload do servidor. O resultado identifica eventuais falhas por arquivo.
- **Baixar** entrega o arquivo original para um item avulso. Uma pasta ou vários itens geram um ZIP temporário no servidor, removido após o envio. O ZIP inclui as subpastas vazias. Se a seleção reunir origens diferentes, os caminhos são relativos à raiz do projeto.

> [!NOTE]
> Criar, renomear e enviar preservam os itens já existentes. Se um nome estiver em uso, escolha outro. O envio e a renomeação no diretório público do próprio MadHive recusam scripts PHP e arquivos de configuração do servidor.

#### Selecionar e operar em vários itens

Quando a seleção contém exatamente dois arquivos de texto, o botão **Comparar** mostra os nomes na ordem de leitura. A primeira seleção serve de base. Abra a [comparação no MadEditor](documentos/mad-editor.md#comparar-dois-arquivos-ou-revisões) para ver as diferenças entre os conteúdos salvos. Se a ordem importar, selecione os dois arquivos individualmente.

Use Ctrl ou ⌘ com clique para alternar itens e Shift com clique para marcar um intervalo. Mantenha um item pressionado ou use **Selecionar itens** para ativar a seleção múltipla. A segunda linha oferece **Selecionar todos** e **Limpar seleção**. Ao limpar a seleção, o foco volta a **Selecionar todos** e o painel continua aberto. O rodapé mostra os totais da pasta ou da pesquisa e, quando há seleção, acrescenta sua contagem.

> [!IMPORTANT]
> **Selecionar todos** inclui todos os itens da pasta atual ou todos os resultados da busca, inclusive os que estão além do lote exibido. É possível desmarcar itens individualmente. Alterar o termo, o escopo ou a pasta limpa a seleção. Reordenar preserva as escolhas. Ao copiar, mover, baixar ou excluir uma pasta e seus descendentes, a pasta já inclui todo o conteúdo e conta como um único item no processamento.

Com a seleção múltipla ativa, mantenha um item pressionado para abrir seu menu de contexto. O menu atua no item pressionado. Use a barra superior para agir sobre toda a seleção. No teclado, abra o menu com Shift+F10 ou a tecla de menu de contexto.

- **Copiar** e **Mover** pedem uma pasta de destino dentro do projeto. Se houver conflitos, escolha pular os itens em conflito, usar nomes novos ou substituir os itens que já estão no destino. Para nomes repetidos entre origens diferentes, escolha pular ou usar nomes novos.
- **Excluir** pede confirmação com os nomes selecionados. A exclusão é permanente e inclui o conteúdo das pastas.
- **Compartilhar** aparece na PWA instalada em contexto seguro quando a [Web Share API](https://developer.mozilla.org/en-US/docs/Web/API/Navigator/share) aceita arquivos. Depois que a PWA prepara a seleção, use **Compartilhar arquivos** para escolher um aplicativo no seletor do sistema operacional.
- **Enviar para o Chat** abre o seletor de conversas e anexa os arquivos escolhidos ao rascunho. Confira a seleção antes de enviar a mensagem à Hexa. O [Chat](chat.md#anexar-arquivos-do-projeto) informa os formatos e limites dos anexos.

> [!TIP]
> Alguns dispositivos só verificam a extensão ao abrir o seletor. O [Chromium no Android](https://github.com/chromium/chromium/blob/main/components/browser_ui/webshare/android/java/src/org/chromium/components/browser_ui/webshare/ShareServiceImpl.java#L67-L73) aceita TXT e pode recusar Markdown. Nesse caso, **Compartilhar como TXT** envia uma cópia de cada Markdown em UTF-8, como `conversas.md.txt`. O conteúdo e os demais arquivos da seleção permanecem iguais. O MadHive aguarda um novo toque antes de enviar a cópia. Para manter os nomes originais ou se o sistema também recusar o TXT, use **Baixar** e compartilhe pelo dispositivo.

O diálogo acompanha o progresso do lote por item. Ao terminar, o explorador atualiza a lista e identifica os itens ignorados, com falha ou sem confirmação. Se a conexão cair durante uma operação, confira o conteúdo da pasta antes de tentar novamente. Árvores com links ou junções ficam fora das operações recursivas.

> [!WARNING]
> A exclusão é permanente e pode ficar incompleta em caso de falha de permissão. A ferramenta não guarda cópias para recuperação. O histórico e a restauração ficam a cargo do versionador.

## Seleção e leitura

Escolha **MadHive** no círculo da barra superior. A seleção fica no endereço da aba. Abra **Artefatos → Especificações → Discovery Briefing** para ler o [documento real](../../mh-docs/discovery/madhive.json). Minimizar preserva a busca, o filtro e a posição de leitura. O X fecha só a janela. Trocar ou remover o projeto encerra inclusive a janela minimizada do Briefing anterior.

![Briefing do MadHive no celular, tablet e desktop](conhecimento/briefing.png)

### Decisões e cartões de definição

Use **Conteúdo do Briefing** para ir a uma seção e **Ctrl+K** ou **⌘K** para buscar. O filtro mostra decisões definidas, pendentes ou dispensadas. A contagem considera cada decisão do documento. Por exemplo, **Web → Idiomas e escrita** agrupa três decisões em um só cartão visual. Em telas estreitas, escolha a situação na lista ao lado da busca.

![Consulta de pendências](conhecimento/briefing-pendencias.png)

Em **Produto → Canais**, use **Ver cartão** para abrir a pergunta do especialista, seus critérios e seus vínculos. No celular o botão exibe o símbolo do cartão. Nos grupos, cada linha tem um botão próprio. Em **Idiomas e escrita**, o botão ao lado de RTL abre [Direção de escrita](conhecimento/briefing-rtl.png). O diálogo reutiliza a ficha de **Cartões de definição**. É possível seguir outros vínculos e voltar dentro da ficha. Esc, o X e o gesto **Voltar** fecham o diálogo e preservam a consulta.

![Cartão corporativo aberto sobre o Briefing](conhecimento/briefing-cartao.png)

> [!IMPORTANT]
> **Fonte** descreve a origem registrada da resposta. **Ver cartão** consulta o repertório vigente na primeira abertura do diálogo. O vínculo indica a pergunta que corresponde à decisão hoje. Para afirmar qual revisão da pergunta foi usada na entrevista, será necessário um registro interno de produção. O artefato do produto permanece autônomo.

### Consulta por projeto

| Pedido autenticado | Resultado |
| --- | --- |
| `GET /api/projects` | Identificador, nome e endereço do logo para o catálogo e o seletor da barra superior. |
| `GET /api/projects/{project}` | Dados do cadastro com o caminho da pasta para edição. |
| `POST /api/projects` e `PUT /api/projects/{project}` | Criação ou alteração com `name`, `path` e `logo`. Envie o endereço do logo atual para mantê-lo, uma imagem em data URL para substituí-lo ou `null` para removê-lo. |
| `DELETE /api/projects/{project}` | Remove o registro do banco e retorna HTTP 204. Envie um objeto JSON vazio. |
| `POST /api/project-folders/browse` | Lista as raízes com `path: null` ou até 80 subpastas do caminho informado por página no seletor. Use `nextOffset` como `offset` na página seguinte. |
| `POST /api/project-folders/check` | Confirma o acesso ao diretório indicado em `path` e retorna o caminho normalizado. |
| `GET /api/projects/{project}/logo` | Imagem armazenada no cadastro. |
| `GET /api/projects/{project}/files` | Até 2.000 entradas e totais da consulta em `totals.directories` e `totals.files`. Informe `path` relativo à raiz ou vazio para o primeiro nível. Use `nextOffset` como `offset` no próximo lote. Envie `all=1` para selecionar todos os resultados. |
| `GET /api/projects/{project}/files?q=guia&scope=project&sort=modifiedAt&direction=desc` | Busca por nome em `folder` ou `project`. Aceita `sort` igual a `name`, `size` ou `modifiedAt` e `direction` igual a `asc` ou `desc`. Com esses parâmetros, a resposta inclui a pasta em `path`, o tamanho em bytes ou `null` para pastas e a data Unix em segundos. Sem termo, a lista cobre apenas a pasta atual. |
| `POST /api/projects/{project}/files/folder` e `POST /api/projects/{project}/files/rename` | Recebem `path` e `name`. Renomear recebe também `newName`. HTTP 409 indica conflito. |
| `POST /api/projects/{project}/files/upload` | Formulário `multipart/form-data` com `path` e um `file`. Exige a mesma origem e o token CSRF da sessão. HTTP 201 indica criação e 409 indica conflito. |
| `POST /api/projects/{project}/files/download` | Recebe a seleção em JSON e devolve os bytes do arquivo ou um ZIP. Para uma pasta de origem, envie `path` e uma lista de nomes em `items`. Para várias origens, envie uma lista de pares `{path, name}` em `entries`. |
| `POST /api/projects/{project}/files/share-content` | Recebe a pasta relativa em `path` e o nome do arquivo em `name`. Retorna o conteúdo do arquivo na sessão autenticada para a PWA encaminhá-lo ao seletor do sistema operacional. |
| `POST /api/projects/{project}/files/save` | [Salva o texto integral](documentos/mad-editor.md#contrato-de-gravação) com a versão de edição recebida na prévia. A resposta traz o conteúdo atualizado e o novo `X-Edit-Version`. |
| `POST /api/projects/{project}/files/preview` | Recebe a pasta relativa em `path` e o nome em `name`. Para texto e Markdown, o leitor envia `paged: true`. **Abrir como texto** acrescenta `asText: true`. Veja o [contrato de leitura](documentos.md#contrato-de-leitura) para os detalhes de paginação e os demais modos de leitura. |
| `POST /api/projects/{project}/files` | Executa `copy`, `move` ou `delete` com a mesma seleção usada no download. Copiar e mover aceitam `destination`, vazio na raiz. HTTP 409 com `conflicts` pede nova submissão com `conflict` igual a `rename`, `skip` ou `replace`. Com `progress: true`, o sucesso usa `application/x-ndjson`, uma linha por item com `path`, `name` e `status` igual a `done`, `skipped` ou `failed`. Em um movimento concluído com `conflict: "rename"`, `destinationName` informa o nome atribuído pelo servidor para a IDE atualizar as abas. A validação e os conflitos continuam em JSON antes da primeira alteração. |
| `GET /api/projects/{project}/briefing` | Documento após validação do [schema de descoberta](../../docs/discovery/descoberta.schema.json). Retorna 404 para documento ausente, 403 para caminho inacessível e 422 para documento inválido. |
| `GET /api/projects/{project}/briefing/knowledge` | Catálogo corporativo com as extensões aplicáveis ao projeto. Uma falha nesta consulta mantém a leitura do Briefing disponível. |

A [migração do catálogo](../database/migrations/2026_12_26_000007_create_projects.php) preserva o identificador `madhive`. Projetos novos recebem um UUID. O [leitor](../app/Project/Entity/Project.php) procura `mh-docs/discovery/briefing.json` na pasta cadastrada. Na pasta do próprio MadHive, mantém o nome histórico `madhive.json`. Uma pasta sem Briefing pode ser cadastrada normalmente. Nesse caso, a consulta do documento retorna HTTP 404.

Na primeira consulta de cartão, a janela carrega o [catálogo](../app/Knowledge/Service/KnowledgeCatalog.php) e conserva os dados até seu fechamento. A [resolução](../resources/js/briefing/definitionLinks.ts) compara o caminho exato da decisão aos destinos do [repertório do Discovery](../../definitions/repertoires/discovery-briefing.json), respeitando o contexto e as versões do esquema e do módulo. Assim, a autenticação de pessoas e a de sistemas podem usar o mesmo nome de campo e abrir cartões distintos. Na ausência de correspondência, o diálogo informa a lacuna. A consulta não altera o documento e não aciona especialistas.

A pasta canônica do próprio MadHive habilita a [extensão de coordenação](../../definitions/extensions/madhive/discovery-briefing.json), que associa **Autonomia do Favo** a `operation.authority`. Uma extensão incompatível gera um aviso e preserva o catálogo base. O índice corporativo e projetos com o mesmo nome em outras pastas permanecem independentes.

> [!IMPORTANT]
> O Briefing real é somente para leitura. A revisão por conversa, o painel redimensionável e a troca de lado continuam disponíveis no [piloto separado da calculadora](index.md#experimentar). O [protótipo](../../prototipos/docs/index.md#área-de-trabalho) apresenta o estudo de outras janelas.

## Capturas do navegador

Consulte as [capturas atuais das configurações](configuracoes.md) no celular, tablet e desktop.

### Histórico da primeira versão do menu

> [!NOTE]
> As imagens abaixo registram a primeira versão, quando o tablet ainda usava a barra lateral, o menu oferecia um atalho para o seletor de projetos e o submenu de configurações incluía a aparência.

As imagens usam o tema claro na escala padrão. Os tamanhos representam a área útil do navegador, em pixels. Para comparar alterações futuras, registre os três formatos com o mesmo estado de navegação.

![Menu lateral e seleção de projetos](navegacao/comparacao.png)

| Estado | Celular · 390 × 844 | Tablet · 768 × 1024 | Desktop · 1440 × 900 |
| --- | --- | --- | --- |
| Inicial | [Logo](navegacao/celular.png) · [Menu aberto](navegacao/celular-menu.png) | [Menu lateral](navegacao/tablet.png) | [Menu lateral](navegacao/desktop.png) |
| Configurações | [Celular](navegacao/celular-configuracoes.png) | [Tablet](navegacao/tablet-configuracoes.png) | [Desktop](navegacao/desktop-configuracoes.png) |
| Seletor | [Celular](navegacao/celular-seletor.png) | [Tablet](navegacao/tablet-seletor.png) | [Desktop](navegacao/desktop-seletor.png) |
| MadHive selecionado | [Menu do projeto](navegacao/celular-projeto.png) | [Menu compacto](navegacao/tablet-compacto.png) · [Artefatos](navegacao/tablet-projeto.png) | [Projeto](navegacao/desktop-selecionado.png) · [Artefatos](navegacao/desktop-projeto.png) |
| Briefing aberto | [Celular](navegacao/celular-leitura.png) | [Tablet](navegacao/tablet-leitura.png) | [Desktop](navegacao/desktop-leitura.png) |
