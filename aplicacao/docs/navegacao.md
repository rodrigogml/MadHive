# Área de trabalho do MadHive

Na tela inicial (`/`), a área central fica livre até a abertura de uma ferramenta. A barra escura contém o logo, **Aparência**, **Sair** e o seletor de projeto. O círculo à direita exibe `?` sem seleção, a imagem do projeto quando disponível ou suas iniciais.

## Menu

- **Sistema → Configurações → Geral** oferece [Executor e Projetos](configuracoes.md), nessa ordem, mesmo sem projeto selecionado. **Executor** permite configurar pelo navegador o Codex CLI instalado no servidor. **Projetos** permite cadastrar, editar e remover projetos do catálogo do servidor.
- **Projeto** assume o nome do projeto aberto e dá acesso a seus artefatos. Use **Fechar projeto** para encerrar a leitura e desfazer a seleção.

Cada seção pode ser recolhida. A largura da área visível do navegador define como abrir o menu e alternar entre janelas.

| Largura | Menu | Janelas |
| --- | --- | --- |
| Celular, abaixo de 640 px | Toque no logo para abrir a gaveta esquerda. | A janela ocupa a área disponível sem moldura. O botão da barra inferior abre a lista de janelas. |
| Tablet, de 640 a 1023 px | A mesma gaveta do celular. | Sem moldura. A barra de tarefas fica abaixo da janela. |
| Desktop, a partir de 1024 px | Barra lateral recolhível. O mega menu ocupa toda a largura entre a barra e a borda direita, mesmo com uma única seção. | A janela mantém a margem e a moldura. A barra de tarefas fica abaixo dela. |

No desktop, clique em uma área vazia da barra lateral ou use o controle inferior para alternar entre a barra expandida e a compacta. A preferência fica no navegador. Abrir um documento ou uma janela de configuração compacta a barra temporariamente.

As setas verticais controlam as seções nas duas larguras. A seta para cima recolhe a seção e a seta para baixo a expande. Alterar a largura da barra preserva as seções recolhidas. O mega menu usa linhas compactas com o mouse e mantém alvos maiores para o toque.

![Seções e mega menu com a barra expandida e compacta](configuracoes/detalhe-menu.png)

No celular e no tablet, a área livre da gaveta preserva o menu aberto. Para fechar a gaveta, toque fora dela, pressione Esc ou use o X. Arrastar a partir do logo continua acionando o [gesto de recarga](index.md#recarregar-pelo-toque).

## Alternar entre janelas

No tablet e no desktop, cada janela aberta tem um ícone na barra de tarefas. A janela ativa ganha uma pequena ampliação e uma pílula amarela sob o ícone. O fundo permanece transparente. Ao passar o ponteiro, o ícone se eleva e o título aparece. A marca permanece no lugar. A levitação respeita a preferência do sistema por movimento reduzido. A barra desaparece ao fechar a última janela.

O ponto acima do ícone indica **alterações não salvas**. Ele pode aparecer também em uma janela minimizada. A dica sobre o ícone identifica a pendência. O ponto desaparece ao salvar ou descartar as edições.

No celular, toque no ícone de janelas da barra inferior. O [painel inferior](configuracoes/celular-janelas.png) mostra o ícone de cada janela à esquerda do nome, sem moldura. A janela ativa aparece primeiro, com uma marca de seleção à direita. Escolha outra janela ou feche a lista pelo X, pelo fundo ou por Esc. Minimizar mantém a janela na lista.

O botão e o título do painel compartilham o [SVG Troca direta](../resources/js/workspace/WindowSwitcherIcon.vue), opção 5 das [seis propostas](configuracoes/icones-janelas.svg). As duas janelas e as setas representam a troca de contexto. O SVG herda a cor do texto em cada superfície.

![Troca de janelas no celular, tablet e desktop](configuracoes/janelas.png)

Para ajustar o tema e as escalas da interface, use **[Aparência](aparencia.md)** na barra superior.

## Seleção e leitura

Escolha **MadHive** no círculo da barra superior. A seleção fica no endereço da aba. Abra **Artefatos → Especificações → Discovery Briefing** para ler o [documento real](../../mh-docs/discovery/madhive.json). A busca e a árvore de cartões ficam na janela. O X fecha só a janela e mantém o projeto escolhido.

| Pedido autenticado | Resultado |
| --- | --- |
| `GET /api/projects` | Identificador, nome e endereço do logo para o catálogo e o seletor da barra superior. |
| `GET /api/projects/{project}` | Dados do cadastro com o caminho da pasta para edição. |
| `POST /api/projects` e `PUT /api/projects/{project}` | Criação ou alteração com `name`, `path` e `logo`. Envie o endereço do logo atual para mantê-lo, uma imagem em data URL para substituí-lo ou `null` para removê-lo. |
| `DELETE /api/projects/{project}` | Remove o registro do banco e retorna HTTP 204. Envie um objeto JSON vazio. |
| `POST /api/project-folders/browse` | Lista as raízes com `path: null` ou as subpastas do caminho informado. Use `nextOffset` como `offset` na página seguinte. |
| `POST /api/project-folders/check` | Confirma o acesso ao diretório indicado em `path` e retorna o caminho normalizado. |
| `GET /api/projects/{project}/logo` | Imagem armazenada no cadastro. |
| `GET /api/projects/{project}/briefing` | Documento após validação do [schema de descoberta](../../docs/discovery/descoberta.schema.json). |

A [migração do catálogo](../database/migrations/2026_12_26_000007_create_projects.php) preserva o identificador `madhive`. Projetos novos recebem um UUID. O [leitor](../app/Project/Entity/Project.php) procura `mh-docs/discovery/briefing.json` na pasta cadastrada. Na pasta do próprio MadHive, mantém o nome histórico `madhive.json`. Uma pasta sem Briefing pode ser cadastrada normalmente. Nesse caso, a consulta do documento retorna HTTP 404.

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
