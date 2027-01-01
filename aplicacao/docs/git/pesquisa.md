# Git no MadHive · pesquisa de ferramentas e interfaces

**Consulta em 1 de janeiro de 2027.** [Plano de entrega](plano.md) · [Estudo inicial do painel](painel.html) · [Guia da ferramenta implementada](index.md)

> [!NOTE]
> A revisão visual posterior à pesquisa manteve a navegação no painel Git e transferiu a comparação para o MadEditor em todas as larguras. As observações abaixo registram as alternativas estudadas.

A questão de projeto é como responder no espaço de **Arquivos do projeto** a quatro perguntas. O que mudou no disco? O que entraria no próximo commit? O que já entrou em um commit? O que a referência de destino ainda não contém?

**Recomendação.** Usar a organização compacta do Visual Studio e do VS Code, separar as versões como no IntelliJ e no Sourcetree e navegar pelo histórico como no Git Graph. No MadHive existe ainda uma versão anterior ao salvamento, o rascunho do MadEditor. Mostrar esse conteúdo como uma camada separada evita preparar uma versão antiga por engano.

## Como ler o levantamento

Foram examinadas **24 ferramentas**, com documentação e inspeção visual de material publicado pelos fabricantes ou mantenedores. São quatro integrações de IDE, treze extensões e sete clientes especializados. Cada linha liga a fonte funcional e pelo menos uma tela observada. Os links de mídia abrem os originais, inclusive demonstrações animadas. As imagens do MadHive neste estudo mostram propostas próprias.

A amostra dá prioridade a soluções com preparação parcial, histórico, sincronização, revisão e uso local. Inclui extensões com nota alta, concorrentes de grande alcance e integrações de hospedagem para não confundir a avaliação de um nicho com a cobertura do ciclo todo. É uma amostra intencional, sem classificação mundial. Os fluxos dos concorrentes foram estudados por documentação e imagens. Não houve teste de instalação ou de desempenho comparativo. Capturas antigas, especialmente as do EGit, Git Extensions e GitKraken, ilustram a organização publicada e podem divergir da versão instalada hoje. Disponibilidade e preços variam por produto, plano e plataforma.

## Extensões e qualidade da evidência

Na loja do VS Code, a nota é a exibida sobre cinco, a contagem é a indicada junto às estrelas e as instalações únicas excluem atualizações. Os volumes abaixo são aproximados. Os nomes abrem as fichas que fornecem os dados. Um resultado de 5,0 em dez avaliações tem menos evidência que 4,9 em 682.

| Visual Studio Marketplace | Nota | Avaliações | Instalações | Papel na pesquisa |
| --- | ---: | ---: | ---: | --- |
| [Git Tree Compare](https://marketplace.visualstudio.com/items?itemName=letmaik.git-tree-compare) | 5,0 | 62 | 267 mil | Comparar uma árvore com uma base |
| [edamagit](https://marketplace.visualstudio.com/items?itemName=kahole.magit) | 5,0 | 33 | 98 mil | Operar por teclado e seções |
| [Commit Message Editor](https://marketplace.visualstudio.com/items?itemName=adam-bender.commit-message-editor) | 5,0 | 10 | 360 mil | Editar a mensagem como texto ou formulário |
| [Git Graph](https://marketplace.visualstudio.com/items?itemName=mhutchie.git-graph) | 4,9 | 682 | 15,99 milhões | Grafo e revisão de intervalos |
| [Conventional Commits](https://marketplace.visualstudio.com/items?itemName=vivaxy.vscode-conventional-commits) | 4,9 | 40 | 756 mil | Assistir a composição da mensagem |
| [Git History Diff](https://marketplace.visualstudio.com/items?itemName=huizhou.githd) | 4,7 | 62 | 976 mil | Histórico de linha, arquivo e pasta |
| [Git History](https://marketplace.visualstudio.com/items?itemName=donjayamanne.githistory) | 4,4 | 179 | 17,72 milhões | Busca e inspeção de revisões |
| [GitHub Pull Requests](https://marketplace.visualstudio.com/items?itemName=GitHub.vscode-pull-request-github) | 3,9 | 149 | 38,14 milhões | Trabalho por papel na revisão |
| [GitLens](https://marketplace.visualstudio.com/items?itemName=eamodio.gitlens) | 3,4 | 951 | 54,67 milhões | Autoria, atividade e relações |
| [GitLab for VS Code](https://marketplace.visualstudio.com/items?itemName=GitLab.gitlab-workflow) | 3,3 | 93 | 3,62 milhões | Merge requests e integração contínua |
| [Atlassian para VS Code](https://marketplace.visualstudio.com/items?itemName=atlassian.atlascode) | 2,5 | 240 | 3,48 milhões | Bitbucket e Jira |

**Git Graph** é a referência mais forte para o grafo pela combinação de nota, volume de avaliações e fluxo de revisão. GitLens amplia o alcance do estudo. A nota mede a extensão como um todo e não explica a satisfação com uma tela específica.

A JetBrains usa [ponderação própria](https://plugins.jetbrains.com/docs/marketplace/plugins-rating.html). Downloads não equivalem a instalações únicas. Os números destas lojas não foram combinados em uma média.

| JetBrains Marketplace | Nota | Votos | Downloads aproximados | Aplicação |
| --- | ---: | ---: | ---: | --- |
| [Git Machete](https://plugins.jetbrains.com/plugin/14221-git-machete/versions/stable/954546) | 4,8 | [13](https://plugins.jetbrains.com/api/plugins/14221/rating) | [115 mil](https://plugins.jetbrains.com/api/plugins/14221) | Dependências entre branches. Amostra pequena. |
| [GitToolBox](https://plugins.jetbrains.com/plugin/7499-gittoolbox/versions) | 4,6 | [146](https://plugins.jetbrains.com/api/plugins/7499/rating) | [11,01 milhões](https://plugins.jetbrains.com/api/plugins/7499) | Sinais discretos de estado e autoria |

## Inspeção visual

### IDEs

| Produto e documentação | O que se vê nas capturas | Decisão de interface para o MadHive |
| --- | --- | --- |
| [VS Code](https://code.visualstudio.com/docs/sourcecontrol/overview) | O [painel](https://code.visualstudio.com/assets/docs/sourcecontrol/overview/overview.png) traz branch, contadores, mensagem, commit e dois grupos recolhíveis. O “+” prepara. O [grafo](https://code.visualstudio.com/assets/docs/sourcecontrol/staging-commits/source-control-graph.png) abre os arquivos recebidos na própria lista. | Atalho na barra, totais nos cabeçalhos, arquivos expansíveis nos commits, preparação por linha. Distinguir histórico Git dos salvamentos locais da [linha do tempo](https://code.visualstudio.com/docs/sourcecontrol/history). |
| [Visual Studio](https://learn.microsoft.com/en-us/visualstudio/version-control/git-make-commit?view=visualstudio) | [Git Changes](https://learn.microsoft.com/en-us/visualstudio/version-control/media/visualstudio/git-changes-window.png?view=visualstudio) cabe em cerca de 350 px, com envio, menu, mensagem, alterações e stashes. O [histórico](https://learn.microsoft.com/en-us/visualstudio/version-control/media/vs-2022/git-repository-browse-ui.png?view=visualstudio) separa entradas, saídas e commits locais. O [resumo](https://learn.microsoft.com/en-us/visualstudio/version-control/media/visualstudio/multi-file-summary-diff-collapsed-2.png?view=visualstudio) agrupa diffs por arquivo. | Destinos claros para ↑ e ↓. Manter visíveis a operação e o número de [conflitos](https://learn.microsoft.com/en-us/visualstudio/version-control/media/vs-2022/git-conflicts-status-ui.png?view=vs-2022). Prever [preparo pela margem](https://learn.microsoft.com/en-us/visualstudio/version-control/git-line-staging?view=visualstudio) e [múltiplos repositórios](https://learn.microsoft.com/en-us/visualstudio/version-control/git-multi-repository-support?view=vs-2022). |
| [IntelliJ IDEA](https://www.jetbrains.com/help/idea/commit-and-push-changes.html) | [Commit](https://resources.jetbrains.com/help/img/idea/2026.3/git_staging_area.png) separa as listas e deixa a mensagem embaixo. [Três colunas](https://resources.jetbrains.com/help/img/idea/2026.3/git_stage_interactively.png) comparam revisão, índice e disco. O [Log](https://resources.jetbrains.com/help/img/idea/2026.3/Git_log_tab_legend.png) liga referências, grafo, arquivos e autor. | Converter colunas em alternância de camadas no painel estreito. Distinguir [listas de trabalho e índice real](https://support.jetbrains.com/hc/en-us/articles/40155568341010-How-to-use-the-Git-version-control-UI-to-stage-unstage-or-add-files-to-index). Preparar trechos, validar antes do commit, separar commit de envio. |
| [Eclipse EGit](https://help.eclipse.org/latest/topic/org.eclipse.egit.doc/help/EGit/User_Guide/Reference.html#Git_Staging_View) | A [área de preparação](https://help.eclipse.org/latest/topic/org.eclipse.egit.doc/help/EGit/User_Guide/images/Egit-3.1-StagingView.png) usa duas árvores, filtro, autor e responsável pelo commit. O [histórico](https://help.eclipse.org/latest/topic/org.eclipse.egit.doc/help/EGit/User_Guide/images/Egit-0.9-history-view.png) separa grafo e detalhes. O [menu de reset](https://help.eclipse.org/latest/topic/org.eclipse.egit.doc/help/EGit/User_Guide/images/Egit-3.1-HistoryViewMain.png) explica o alcance de cada modo. | Manter filtro comum e alternativa ao arraste. Explicar em linguagem direta se a ação afeta branch, índice ou disco. Incorporar as [tarefas](https://help.eclipse.org/latest/topic/org.eclipse.egit.doc/help/EGit/User_Guide/Tasks.html) de patches, submódulos, Gitflow e Gerrit. |

### Extensões

| Produto | Evidência visual | O que aproveitar |
| --- | --- | --- |
| Git Graph | [Demonstração, em torno de 6 s](https://raw.githubusercontent.com/mhutchie/vscode-git-graph/master/resources/demo.gif). Trilhos coloridos e detalhes expandidos entre as linhas do grafo. | Comparar dois commits, pesquisar referências, saltar para HEAD, acompanhar arquivos revisados e conservar o ponto de leitura. |
| Git History | [Demonstração, em torno de 12 s](https://raw.githubusercontent.com/DonJayamanne/gitHistoryVSCode/main/images/gitLogv3.gif). Mensagem e autor em duas linhas, etiquetas laterais e barras de volume. | Hospedar a versão compacta no dock, com filtros de autor e branch. Permitir recuperar uma versão. |
| GitLens | [Grafo](https://raw.githubusercontent.com/gitkraken/vscode-gitlens/main/images/docs/commit-graph-preview.png) com idade da última consulta ao remoto, pesquisa e alterações locais. [Histórico visual](https://raw.githubusercontent.com/gitkraken/vscode-gitlens/main/images/docs/visual-history-preview.png) por autor e período. | Informar a atualidade dos dados, fixar comparações e oferecer autoria e mapa de atividade sob demanda. |
| Git Tree Compare | A [árvore](https://github.com/letmaik/vscode-git-tree-compare/raw/HEAD/screenshots/main.png) começa na referência de comparação e combina letra e cor no arquivo. | Alternar árvore/lista, escolher referência, modo direto ou ancestral comum, worktree e intervalo contíguo de commits. |
| Git History Diff | [Menu da pasta](https://raw.githubusercontent.com/huizhougit/githd/master/resources/folder_history.png) leva ao histórico ou comparação no mesmo contexto do explorador. | Incluir comandos em Arquivos e no MadEditor para pasta, arquivo e seleção. |
| edamagit | [Demonstração](https://github.com/kahole/edamagit/raw/5ebf38107c6130cc16a23f18d84aeecc21f09fe8/magit_commit_demo.gif) mostra HEAD, fonte de integração, destino de envio, alterações e diffs intercalados no texto. | Alternativa de teclado com comandos por contexto, ajuda e navegação entre trechos. |
| Conventional Commits | [Demonstração](https://github.com/vivaxy/vscode-conventional-commits/raw/HEAD/assets/docs/demo.gif) termina no campo normal de mensagem. | Assistente opcional de tipo, escopo e descrição com resultado livremente editável. |
| Commit Message Editor | [Editor](https://github.com/bendera/vscode-commit-message-editor/raw/HEAD/preview1.gif) alterna texto e formulário e oferece modelo e mensagens recentes. | Compositor compacto, expansível por escolha, que conserva o rascunho. |
| [GitToolBox](https://www.gittoolbox.com/docs/git-status-display/) | [Árvore](https://www.gittoolbox.com/images/manual/status-project-view.png) e [rodapé](https://www.gittoolbox.com/images/manual/status-status-bar.png) usam setas por raiz. [Autoria](https://plugins.jetbrains.com/files/7499/screenshot_4356f9b0-4925-459b-aa13-f3ed85fd6b1f) só na linha ativa. | Nomear a referência comparada. Oferecer atualização agendada, validação da mensagem e autoria discreta. |
| [Git Machete](https://github.com/VirtusLab/git-machete-intellij-plugin) | [Tema claro](https://plugins.jetbrains.com/files/14221/screenshot_96f2214c-eb96-4db5-ad6d-614728152641) e [escuro](https://plugins.jetbrains.com/files/14221/screenshot_48126900-9001-4424-b6ff-40a6fe1db0b5) mostram uma árvore de dependências, branch ativa sublinhada e divergência textual. | Atualizar uma pilha a partir da branch mãe. Distinguir desvincular da árvore de excluir a branch. |
| [GitHub Pull Requests](https://code.visualstudio.com/docs/sourcecontrol/github) | A [fila](https://code.visualstudio.com/assets/docs/sourcecontrol/github/pull-request-view.png) agrupa por responsabilidade. Na [criação](https://code.visualstudio.com/assets/docs/sourcecontrol/github/create-pull-request-view.png) aparecem base, origem e rascunho. A [revisão](https://code.visualstudio.com/assets/docs/sourcecontrol/github/changes-view.png) associa comentários aos arquivos. | Mostrar o que aguarda minha ação, a direção da entrega e o progresso da revisão. |
| [GitLab for VS Code](https://docs.gitlab.com/editor_extensions/visual_studio_code/) | [MR](https://docs.gitlab.com/editor_extensions/visual_studio_code/img/vscode_view_changed_file_v17_6.png) com caminho secundário, letra e conversa por arquivo. [CI](https://docs.gitlab.com/editor_extensions/visual_studio_code/img/view_job_output_v17_6.png) em árvore de etapas e tarefas. | Integrar discussões e diagnóstico do pipeline mantendo arquivo, estado e log relacionados. |
| Atlassian para VS Code | [Bitbucket](https://raw.githubusercontent.com/atlassian/atlascode/main/.readme/image-6.png) mostra fila à esquerda, decisões no topo, revisores, tarefas e builds à direita. [Assistência](https://raw.githubusercontent.com/atlassian/atlascode/main/.readme/image-5.png) apresenta mudanças para revisão. | Conectar Jira e verificações ao pedido de revisão. Mudanças assistidas passam pela mesma comparação que edições humanas. |

### Clientes gráficos especializados

| Cliente | Composição observada | Recursos a incorporar |
| --- | --- | --- |
| [GitHub Desktop](https://docs.github.com/en/desktop/overview/creating-your-first-repository-using-github-desktop) | [Alterações](https://docs.github.com/assets/cb-25546/images/help/desktop/viewing-changes.png) e [histórico](https://docs.github.com/assets/cb-119758/images/help/desktop/branch-history-file.png) ocupam o mesmo espaço. O [estado limpo](https://docs.github.com/assets/cb-54160/images/help/desktop/explore-github-desktop.png) ainda oferece próximos passos. | Topo estável, inclusão por linha, controle de espaços, coautoria, [PR e verificações](https://docs.github.com/en/desktop/working-with-your-remote-repository-on-github-or-github-enterprise/viewing-a-pull-request-in-github-desktop). |
| [Sourcetree](https://www.sourcetreeapp.com/) | A [preparação parcial](https://dam-cdn.atl.orangelogic.com/AssetLink/l04a04f5d1kxk4a7u726c02j22b7b572.png) mostra o mesmo CSS nas duas listas. O [diff](https://dam-cdn.atl.orangelogic.com/AssetLink/4e4f0nlf7147jd7j16sou8355h5yfrwt.png) separa ações por bloco. O [grafo](https://dam-cdn.atl.orangelogic.com/AssetLink/226jx63icarkk4gf3ii57x052210k405.png) preserva o contexto. | Contar caminhos únicos, permitir ação parcial e incluir busca, Gitflow, LFS, submódulos e Bitbucket. |
| [Fork](https://git-fork.com/) | [Histórico](https://git-fork.com/images/carousel/carousel_mainWin.jpg) com favoritos, autor, pais e árvore. [Alterações](https://git-fork.com/images/carousel/carousel_commitviewWin1.jpg) com ação no trecho. [Lado a lado](https://git-fork.com/images/carousel/carousel_commitviewWin2.jpg) marca palavras e posições na rolagem. | Comparar imagens, navegar pelos pais, consultar arquivos antigos e reflog, editar rebase visual, inspecionar stashes no grafo. |
| [GitKraken Desktop](https://help.gitkraken.com/gitkraken-desktop/interface/) | Nas [imagens publicadas pelo fabricante](https://snapcraft.io/gitkraken), o [grafo](https://dashboard.snapcraft.io/site_media/appmedia/2022/03/Screen_Shot_2022-03-16_at_7.49.24_AM_2.png) separa árvore, trilhos e detalhes. [Conflito](https://dashboard.snapcraft.io/site_media/appmedia/2022/03/Screen_Shot_2022-03-16_at_7.45.25_AM_2.png) nomeia A e B e mostra o resultado. [PR](https://dashboard.snapcraft.io/site_media/appmedia/2022/03/Screen_Shot_2022-03-16_at_7.49.46_AM_2.png) evidencia a direção. | Relações e filtros, previsão de conflitos, desfazer condicionado, ações LFS contextuais e [worktrees isoladas para agentes](https://www.gitkraken.com/git-client). |
| [Git Extensions](https://gitextensions.github.io/) | O [log](https://gitextensions.github.io/images/commitlog205.png) separa filtro do grafo de busca de referências e oferece abas de detalhes, árvore, console e build. O [blame](https://gitextensions.github.io/images/Blame205.png) alinha autoria e fonte. | Saltar de uma linha aos pais e filhos, seguir renomeações, inspecionar builds e ter diagnóstico de execução. |
| [Tower](https://www.git-tower.com/help/guides/working-copy/overview/windows) | [Cópia de trabalho](https://www.git-tower.com/_astro/01-overview.q4UIx1VP_1enoj5.avif) com navegação, arquivos e comparação. A alternância preparada/pendente fica junto ao diff. | [Ações rápidas, recuperação, perfis, instantâneos, stash parcial, patches, ferramentas externas, serviços próprios e Git SVN](https://www.git-tower.com/features/all-features/). |
| [GitButler](https://docs.gitbutler.com/overview) | Na [área de trabalho](https://d2m1ukvwmu7gz4.cloudfront.net/vbranches-overview.png), arquivos sem destino à esquerda, colunas por trabalho e cartões por branch. | Separar assuntos simultâneos, montar pilhas e tratar conflitos por commit. Usar worktrees e listas como isolamento explícito antes de considerar qualquer fluxo virtual. |

## Síntese para aprovação

| Tensão | Escolha proposta | Como avaliar |
| --- | --- | --- |
| Selecionar um item ou prepará-lo | Clique navega. O botão **Preparar** atua explicitamente no índice a partir da fase 2. | Navegar pela lista inteira não pode alterar o próximo commit. |
| Visualização compacta ou grafo denso | Histórico em duas linhas por entrada com trilhos, referências curtas e inspeção progressiva. | Encontrar um commit e seus arquivos a 240 px, sem rolagem horizontal da página. |
| Atualizar ou sincronizar | Atualizar relê o estado local. Buscar do remoto, integrar e enviar têm nomes e efeitos separados. | Ver ↑2 ou ↓1 e abrir a lista correspondente sem disparar rede ou alteração. |
| Várias telas ou uma ferramenta | Um painel com voltar, estado por repositório e retorno à mesma posição. | Comparar uma mudança e voltar à mesma linha com filtros preservados. |
| Conflito, mudança local ou perda de edição | Triângulo e texto para conflito, letra para estado Git e ponto vermelho exclusivo para rascunho. | Compreender os três estados em escala de cinza, pelo teclado e por toque. |
| Trabalho simultâneo e revisão assistida | Mostrar a origem e isolar tarefas em áreas de trabalho próprias quando solicitado. | Saber quais alterações são do usuário ou de uma execução registrada e quais serão publicadas. |

O [plano por fases](plano.md) transforma essas decisões em operações, limites e critérios de aceite. As referências são funcionais. Ícones e telas da proposta seguem o sistema visual do MadHive.
