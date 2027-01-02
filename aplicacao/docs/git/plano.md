# Git no MadHive · plano de implementação

[Guia da ferramenta](index.md) · [Pesquisa e inspeção de 24 ferramentas](pesquisa.md)

> [!NOTE]
> **Ciclo da ferramenta Git encerrado.** As fases 1 a 5 cobrem o escopo aprovado para o trabalho local e remoto. A revisão colaborativa e a automação da antiga fase 6 ficam para um planejamento futuro de integrações externas da IDE.

**Decisão aprovada para a primeira fase** — Uma única ferramenta **Git** logo abaixo de **Arquivos do projeto** acompanha o projeto ativo. Funciona com um repositório exclusivamente local no servidor e com remotos de qualquer provedor. Contas dos serviços de hospedagem serão necessárias apenas para os recursos específicos de cada plataforma.

> [!IMPORTANT]
> A inspeção real da fase 1 substitui o [estudo visual original](painel.html). A lista, o histórico e a escolha das revisões ficam no painel. Toda diferença entre dois arquivos ou versões abre em uma aba do MadEditor, tanto no desktop quanto no celular. Desde a fase 2, comparações locais compatíveis também permitem preparar alterações. Mudar o tamanho da janela preserva a mesma comparação, sem transferir conteúdo entre contêineres.

O primeiro modo é unificado, com as linhas removidas acima das adicionadas. A [resolução de conflitos](index.md#resolver-conflitos) usa três versões e um resultado editável. Os modos de comparação ampliada ficam na fase 4. A [revisão do rascunho](../documentos/mad-editor.md#revisar-alterações) mantém os controles próprios da edição.

## Como ocupar o painel

Seguir o [contrato de navegação](../navegacao.md#painel-de-ferramentas) e as [regras da interface](../regras-da-interface.md). No desktop e tablet, manter fixação, sobreposição, atalhos e redimensionamento. A largura inicial inclui a barra lateral e corresponde a 30% da tela, com mínimo de 240 px. No celular, entrar por **Ferramentas → Git** e voltar à janela anterior. O painel Git não cria uma janela nem uma tarefa.

| Posição | Controle e significado |
| --- | --- |
| Barra direita | Fixar, Chat, MadEditor, divisor, Arquivos, **Git**. Usar o símbolo de ramificação. Badge numérico de caminhos distintos alterados na raiz selecionada. O ponto vermelho continua reservado a edições sem salvar. |
| Cabeçalho | Repositório e pasta de trabalho ativos, seletor se houver mais de um, branch atual ou revisão destacada. Nomes longos em uma linha com reticências e nome completo ao acionar. |
| Faixa de estado | **↑** abre os commits a enviar e **↓** os a receber. Exibir referência e idade da informação. A seta circular **Atualizar** relê o estado local. **Buscar do remoto** tem rótulo e ação próprios. |
| Alterações | Grupos recolhíveis, busca, lista ou árvore. Ícone do tipo, nome, caminho secundário e letra de estado. Conflitos e operações em curso têm prioridade. Abrir a linha mostra a comparação. Ações de escrita têm botões separados. |
| Comparação | No MadEditor, identificar as duas versões e mostrar os trechos e totais com sinais + e −. A seleção no painel permanece disponível ao retornar. |
| Histórico | Busca, filtros, trilhos, referências e assunto. Autor, tempo e hash curto na segunda linha. Expandir para arquivos, mudanças e pais. Diferenciar **Arquivos alterados** e **Árvore nesta revisão**. |
| Referências | Branches locais e remotas, tags, favoritos e, quando disponíveis, stashes e worktrees. Mostrar a ativa por símbolo e texto, além da cor. Separar inspecionar, comparar e trocar. |
| Ações posteriores | **+ Preparar**, **− Retirar do preparo**, menu de contexto e comandos de teclado equivalentes. Área de mensagem expansível só em Alterações. Expor o efeito de cada operação destrutiva antes de confirmar. |

Usar o catálogo de [iconografia](../iconografia.md), nomes acessíveis, foco visível, teclas de navegação e ajuda por contexto. Em controles só com ícone, manter tooltip por foco, passagem do mouse e toque prolongado sem executar ao soltar. Usar palavras e sinais junto às cores. Ao trocar de projeto ou raiz, remover o conteúdo anterior imediatamente e exibir somente o carregamento. Uma resposta antiga nunca repõe o projeto anterior.

## Fases e critérios de aceite

A sequência depende dos riscos de cada operação. Cada fase entrega um fluxo verificável e uma revisão visual antes da próxima. Os recursos encontrados na [pesquisa](pesquisa.md#inspeção-visual) estão agrupados por finalidade. Recursos equivalentes de produtos diferentes compartilham o mesmo fluxo.

| Fase | Resultado que o usuário consegue verificar | Principais referências visuais |
| --- | --- | --- |
| 1 | Descobrir o que mudou e o que falta enviar, em leitura | VS Code, Visual Studio, IntelliJ, Sourcetree, Git Graph |
| 2 | Selecionar alterações, fazer commit, trocar de branch e criar tags locais | EGit, GitHub Desktop, edamagit, Conventional Commits, Commit Message Editor |
| 3 | Configurar remotos, publicar, integrar e resolver conflitos | Visual Studio, GitKraken, GitToolBox, Tower |
| 4 | Investigar a história, revisar intervalos e recuperar trabalho | GitLens, Git History, Git History Diff, Git Tree Compare, Fork, Git Extensions |
| 5 | Coordenar repositórios, tarefas paralelas e projetos grandes | Git Machete, GitButler, Tower, GitKraken |

### 1 · Inspeção local e histórico

**Ordem da primeira entrega**

1. Registrar Git no painel. Identificar raízes autorizadas do projeto e suas pastas de trabalho. Selecionar uma por vez, lembrando a seleção por projeto. Explicar quando faltar Git, projeto, repositório, permissão ou uma cópia de trabalho. Em repositório bare, oferecer o histórico disponível.
2. Ler alterações do índice e do disco, arquivos novos, conflitos, excluídos, renomeados, copiados, alterações de tipo, modo, links e submódulos. Permitir consultar ignorados separadamente. Contar cada caminho lógico uma vez no ícone, inclusive renomeações. Sinalizar totais incompletos em vez de apresentar uma amostra como total.
3. Abrir diferenças em uma aba unificada do MadEditor, navegar entre mudanças e oferecer o arquivo atual em uma aba independente quando suportado. Mostrar estado, tamanho e limitação para arquivos binários, grandes, ausentes ou inacessíveis. Distinguir remoção de conteúdo vazio. Preservar os espaços e quebras de linha.
4. Listar referências e histórico paginado com grafo básico, filtros por branch, caminho, autor e texto. Selecionar um commit mostra metadados, pais, arquivos alterados e árvore completa sob demanda. Permitir copiar hashes, nomes e caminhos e abrir a versão atual do arquivo. Comparar o primeiro commit com uma árvore vazia. Em merges, identificar o pai escolhido e permitir alternar.
5. Mostrar listas a enviar e a receber quando houver referências conhecidas. Exibir caminhos em cada commit e, separadamente, a diferença líquida entre as pontas. Abrir um arquivo histórico em leitura não substitui o arquivo em edição.

| Pergunta | Versões a comparar | Comportamento |
| --- | --- | --- |
| O que entra no próximo commit normal? | Último commit (HEAD) → índice | **Preparados**. Antes do primeiro commit, partir do vazio. |
| O que salvei depois de preparar? | Índice → disco | **No disco**. O mesmo caminho pode estar nos dois grupos. |
| O que ainda está só no editor? | Versão salva → rascunho | Indicação própria do MadEditor. Se o disco mudou externamente, informar a divergência e identificar a base salva antes da edição. |
| Qual é a mudança local total? | HEAD → disco | Comparação acumulada dos rastreados. Exibir novos sem base à parte. |
| O que alterou determinado commit? | Pai selecionado → commit | Conservar caminho anterior e novo. Navegar pelo estado completo em ação separada. |
| O que ainda precisa chegar ao destino? | Commits alcançáveis da origem e ausentes do destino | Expandir por commit. Um arquivo pode aparecer em vários commits, ter voltado ao estado inicial ou já ter novas mudanças locais. |

Essas separações seguem o [estado das duas camadas](https://git-scm.com/docs/git-status), as [bases de comparação](https://git-scm.com/docs/git-diff) e o [conteúdo do commit](https://git-scm.com/docs/git-commit). A [revisão do MadEditor](../documentos/mad-editor.md#revisar-alterações) continua ligada à edição em memória.

**Contadores honestos** — Resolver a referência de destino de envio e a origem de integração de forma independente. Elas podem ser diferentes em projetos com fork, como explica a [documentação das referências de envio e acompanhamento](https://git-scm.com/docs/gitrevisions). Se ambas correspondem à mesma referência, a [contagem dos lados exclusivos](https://git-scm.com/docs/git-rev-list) de `HEAD...@{upstream}` informa primeiro os commits locais e depois os da outra ponta. Quando diferem, calcular ↑ por `@{push}..HEAD` e ↓ por `HEAD..@{upstream}`, identificando os dois destinos. Um destino ambíguo requer seleção. Não inferir divergência a partir de dois contadores de referências distintas.

- **Sem remoto**, **sem branch de acompanhamento**, **destino de envio indefinido**, **branch remota ausente**, **sem primeiro commit** e **HEAD destacado** precisam de mensagens próprias. Ocultar apenas a direção indisponível. Zero requer comparação concluída.
- Os dados são das referências locais. Mostrar a última busca conhecida por remoto ou **atualidade desconhecida**. Uma [busca remota](https://git-scm.com/docs/git-fetch) atualiza as referências. Abrir o painel e atualizar a tela não fazem essa busca. Tratar histórico raso ou incompleto como limitação explícita.

**Aceite** — Em um projeto local sem rede, identificar e comparar uma modificação parcial, uma exclusão e um arquivo novo. Em outro com divergência, encontrar os arquivos de dois commits a enviar e um a receber. Confirmar o caso de um caminho alterado e revertido entre commits. Inspecionar conflito, mudança externa, branch sem acompanhamento e destino diferente da origem. Nenhuma consulta modifica índice, arquivos, referências ou rascunhos.

### 2 · Trabalho local, branches e tags

**Implementada.** O [guia de operações locais](index.md#preparar-e-revisar) descreve o preparo pela margem do MadEditor, os comandos do painel, as confirmações e os requisitos de assinatura e hooks. O diff permanece na mesma aba em todas as larguras. Comparações de histórico continuam em leitura.

- Inicializar repositório na raiz selecionada, definir branch inicial e identidade por repositório. Criar e revisar regras de ignore a partir de modelos. Diferenciar parar de rastrear, excluir do disco e ignorar. Integrar criar, mover e renomear com Arquivos.
- Preparar ou retirar do preparo um arquivo, pasta, grupo, seleção, trecho ou linha. Permitir montar uma versão intermediária no índice e agir pela margem do MadEditor. Arraste opcional com alternativa por botão e teclado. Restaurar trechos ou arquivos com origem e destino visíveis. A limpeza de arquivos não rastreados exige listar os alvos e oferecer cópia de segurança antes da exclusão.
- Compor mensagem livre ou guiada, com tipo, escopo, descrição, corpo, rodapés, modelos, mensagens recentes e Gitmoji opcional. Conservar rascunho por raiz e branch. Editar autor, responsável, coautores e sign-off. Oferecer assinatura quando configurada. Validar mensagem, arquivos esquecidos, espaços, TODOs, segredos e verificações do projeto quando autorizadas. Mostrar resultado de hooks e preservar o trabalho após falha.
- Prévia exata do índice e **Commit** local. Oferecer **Corrigir último commit** com alerta se já publicado. Separar a decisão de enviar. Criar, escolher, renomear, comparar e excluir branches locais. Distinguir checkout de commit ou tag em modo destacado, criação de branch a partir da revisão e restauração de arquivo.
- Criar tags leves, anotadas e assinadas, verificar e remover tags locais. Antes de trocar de branch, detectar rascunhos e mudanças que seriam afetados. Oferecer salvar e rever, guardar em stash, criar outra branch ou cancelar. Mostrar conteúdo antes de aplicar, reaplicar e remover um stash.

**Aceite** — Preparar só um trecho, alterar o restante, conferir o índice, fazer commit e provar que disco e rascunho preservaram o conteúdo restante. Repetir com falha de validação. Criar branch a partir de uma tag, trocar com mudanças pendentes, recuperar o trabalho e confirmar que nenhuma referência remota foi alterada.

### 3 · Remotos, sincronização e conflitos

**Implementada.** [Remotos e sincronização](index.md#remotos-e-sincronização) separa a busca, a integração e o envio. A agenda opcional fica ativa durante a sessão com a lista visível. As credenciais são administradas no servidor por conta e destino. O editor de conflitos preserva a mesma aba ao redimensionar.

Os testes usam repositórios temporários, duas cópias e um remoto local. Cobrem o primeiro envio, a recusa de reescrita, a concorrência, a perda do destino e a proteção dos perfis. A interface utiliza respostas controladas para reproduzir falhas sem publicar dados. A inspeção abrange os temas claro e escuro e larguras de 320, 390, 768 e 1440 px.

- Clonar para destino autorizado, adicionar, renomear, editar e remover remotos. Separar URLs de envio e leitura, testar acesso e definir acompanhamento. Suportar HTTPS, SSH e remotos em pastas autorizadas. Usar credenciais e chaves vinculadas à conta no servidor. Verificar identidade do host e assinaturas. Proteger dados dos perfis.
- Buscar de um ou vários remotos, consultar tags, limpar referências obsoletas com prévia e oferecer agenda opcional. Mostrar progresso, idade e falhas por destino. Permitir publicar branch, configurar upstream, criar uma branch local a partir da remota, enviar ou remover tags e excluir uma branch remota com confirmação.
- Antes de integrar, mostrar diferenças e riscos de conflito. Oferecer avanço direto, merge ou rebase com estratégia explícita. Antes de enviar, mostrar origem, destino, commits e caminhos. **Commit e enviar** e **Sincronizar** apresentam as etapas separadas, incluindo falha parcial. Respeitar proteções e rejeições do servidor. Uma reescrita autorizada exige conferência da referência remota esperada e confirmação específica.
- Central de conflitos no painel. Mostrar operação, arquivos pendentes, base, lados identificados pelas revisões e resultado editável. Tratar linha, renomeação, exclusão, ambos adicionados, modo, binário e submódulo. Oferecer comparação ampla no MadEditor. Navegar por conflitos, marcar resolução, continuar, pular quando aplicável ou abortar com impacto explicado.

**Aceite** — Usar duas cópias e um remoto de teste. Simular primeiro envio, divergência, falha de credenciais, perda de conexão, envio rejeitado e atualização concorrente. Resolver um conflito e abortar outro, inclusive em rebase. Se um envio falhar depois do commit, informar que ele existe localmente e permitir tentar só o envio.

### 4 · Investigação, revisão e recuperação

**Implementada.** Os guias de [investigação](investigacao.md), [revisão de intervalos](index.md#revisar-um-intervalo), [prateleiras](prateleiras.md) e [recuperação](recuperacao.md) apresentam os fluxos e os limites. A investigação parte do histórico, de Arquivos ou do MadEditor. O painel conserva a lista e a marcação de revisados enquanto o MadEditor exibe a diferença.

Os testes exercitam repositórios descartáveis, inclusive pastas vinculadas, revisão com ancestral comum, autoria após renomeação, aplicação e reversão de patches e os três modos de reset. A inspeção inclui os dois temas, a largura inicial, o painel estreito em tablet e o celular. O teste de retomada recarrega a aplicação, recupera a seleção pela revisão fixada e confirma que outro par começa sem marcações.

- Grafo navegável com pais, filhos, busca por hash, referência, assunto, autor, data, caminho e texto alterado. Filtros salvos com padrões de nomes, favoritos, salto para HEAD e stashes no grafo. Ao selecionar um nó, indicar em quais branches e tags o commit está contido. Permitir escolher colunas e ações visíveis. Autoria por linha ativa ou arquivo, histórico de seleção, pasta e arquivo seguindo renomeações, atalhos a partir de Arquivos e MadEditor. Atividade por autor e período, volume e mapa de mudanças. Separar a linha do tempo local dos commits.
- Comparar duas revisões, branches, tags, worktrees ou um intervalo. Escolher base direta ou ancestral comum. Fixar a comparação, abrir resumo de vários arquivos, alternar lista e árvore, marcar arquivos revisados por par de revisões, retomar a posição. Diferenças unificadas, lado a lado, por palavra, imagem, espaços e finais de linha, com mapa de rolagem e opção de ferramenta externa autorizada.
- Organizar listas locais de trabalho e prateleiras independentes do índice. Guardar só parte da alteração, manter instantâneos recuperáveis, criar branch de um stash e resolver conflitos na reaplicação. Importar, conferir, aplicar e exportar patches. Recuperar uma versão anterior em novo arquivo ou restaurá-la após revisar o impacto.
- Reverter, selecionar commits com cherry-pick, reordenar e editar em rebase interativo, juntar, corrigir, descartar ou dividir commits, automatizar fixup e oferecer stash temporário. Mostrar o efeito de reset suave, misto ou rígido em branch, índice e disco. Oferecer reflog, recuperação de referências, desfazer condicionado ao estado atual e busca de regressão por bisect. Incluir fluxos Gitflow para funcionalidades, versões e correções.

**Aceite** — Rastrear uma linha renomeada até sua origem, comparar um intervalo e retomar uma revisão. Aplicar e reverter um patch, recuperar uma referência movida e demonstrar a diferença entre modos de reset em cópias descartáveis. Desfazer só fica disponível quando as precondições ainda valem.

### 5 · Escala e trabalho paralelo

**Implementada.** Os guias de [repositórios e submódulos](repositorios.md), [cópias de trabalho e clones](copias.md), [tarefas e pilhas](tarefas.md) e [arquivos grandes e SVN](arquivos-grandes.md) descrevem o uso e os limites. As telas são carregadas sob demanda. A reserva para agentes prepara uma pasta com índice próprio e permite copiar o caminho para a execução. A ponte SVN utiliza um espelho autorizado pelo administrador.

O aceite cobre a montagem reversível de duas tarefas no mesmo arquivo, rebase com conflito, retirada de um vínculo sem excluir a branch, interrupção e retomada de publicação por dependência, objeto LFS ausente e seleção esparsa por cópia. A inspeção visual inclui painel largo, tablet e celular.

- Visão conjunta de várias raízes com indicadores por repositório, busca, favoritos, troca rápida, perfis de identidade e seleção explícita em lote. Gerenciar submódulos e destacar dependências, URLs e revisões. Ordenar publicação dos filhos antes do repositório pai. Mostrar êxito ou erro por raiz e permitir retomar a partir da falha.
- Criar, listar, bloquear e remover worktrees. Suportar clones rasos ou parciais, checkout esparso, arquivos grandes, Git LFS, ponteiros, transferências e travas. Oferecer ponte Git SVN quando instalada e autorizada. Diagnóstico de capacidades, comandos com dados sensíveis ocultos e ferramentas externas configuráveis por ambiente.
- Oferecer uma visão por tarefa com trechos ainda sem destino e grupos independentes. Organizar branches empilhadas em árvore, mostrar dependências e divergências, atualizar a partir da mãe e resolver conflitos por commit. Diferenciar tirar da pilha de excluir. Usar worktrees para isolar tarefas e execuções de agentes. Permitir uma organização virtual por assunto com prévia do índice real e reconstrução reversível.

**Aceite** — Trabalhar em duas tarefas independentes, localizar a raiz de cada mudança e impedir a mistura dos commits. Atualizar uma pilha, retirar uma branch sem excluí-la, simular falha em um submódulo e testar um arquivo LFS indisponível. O painel continua utilizável durante a consulta de grandes históricos.

## Integrações futuras da IDE

A integração com um serviço externo começa na **conta do usuário**. Depois de conectar a conta, o usuário escolhe em qual projeto do MadHive deseja usá-la e vincula o recurso correspondente, por exemplo, um repositório do GitHub. Cadastrar um remoto Git por HTTPS ou SSH continua independente desse vínculo.

As possibilidades abaixo preservam a pesquisa da antiga fase 6 para avaliação futura. O escopo e a organização dessas ferramentas na IDE continuam em aberto.

- Adaptadores independentes para GitHub, GitLab, Bitbucket e instalações próprias. Incluir Gerrit, fluxos de revisão empilhada como Graphite e modelos de links para outros provedores de revisão. Expor recursos segundo capacidades e permissões negociadas. Manter o fluxo Git puro mesmo quando nenhuma API estiver disponível.
- Fila de PRs e MRs por responsabilidade, origem e destino explícitos, publicação de pilhas, rascunho, revisores, etiquetas, tarefas e vínculos com issues e Jira. Abrir a branch de revisão em área isolada. Revisar por arquivo e linha, sugerir alterações, responder, resolver conversas, aprovar, pedir mudanças ou integrar conforme as regras da origem.
- Acompanhar verificações, builds e pipelines por estágio, tarefa e log. Relacionar falhas ao commit e ao arquivo. Permitir disparar, repetir ou cancelar somente ações autorizadas no provedor. Abrir a revisão ou copiar link permanente para uma linha, arquivo ou commit.
- Assistência opcional para mensagem, resumo de mudanças, análise de riscos, sugestões e resolução de conflitos. Identificar origem e escopo, mostrar o que sairia do ambiente e solicitar autorização antes de compartilhar conteúdo. Revisar o resultado como qualquer alteração. Separar geração, aplicação, commit e publicação.

**Cenários para avaliação futura** — Abrir uma revisão de teste, comentar, acompanhar falha e recuperação do pipeline e conferir o destino antes da integração. Validar permissões insuficientes, provedor indisponível e troca de conta. Desligar provedores e assistência sem perder histórico local, comparação ou commit.

## Integração e proteção do trabalho

- **Interface** — Integrar pelo [registro de ferramentas](../../resources/js/workspace/workspaceTools.ts) e pelo [painel existente](../../resources/js/workspace/WorkspaceTools.vue). Compartilhar o contexto do projeto com [Arquivos](../../resources/js/workspace/ProjectFiles.vue). Usar a [sessão de documentos](../../resources/js/documents/useDocumentWindows.ts) para reconhecer rascunhos e aproveitar a [revisão do editor](../../resources/js/documents/EditorReview.vue) para diferenças textuais. A origem do dado e os comandos disponíveis dependem da comparação.
- **Servidor** — Separar consultas, mutações e integrações externas. A API recebe operações tipadas, identificadores validados e caminhos relativos. O servidor escolhe o executável e os argumentos sem shell, dentro de raízes permitidas à conta e ao projeto. Validar também metadados externos de worktrees, links, submódulos e limites de subpastas. Não expor histórico ou conteúdo de uma raiz superior sem autorização. Manter as mesmas regras de sessão, permissões e proteção contra requisições forjadas da aplicação.
- **Leitura previsível** — Em repositório confiável, verificar capacidades antes de usar `git --no-optional-locks --no-lazy-fetch status --porcelain=v2 -z --branch`. Interpretar registros delimitados por NUL, inclusive nomes especiais e renomeações. Para o índice, usar a base de `git diff --cached`. Para o disco, `git diff`. Desabilitar comparadores externos e conversores de texto. Aplicar as restrições de rede e escrita a todas as consultas, inclusive subcomandos e leitura de objetos. Se não for possível garantir os limites, indicar a indisponibilidade da consulta.
- **Confiança** — [A documentação do Git](https://git-scm.com/docs/git#_security) alerta que configurações e hooks podem executar comandos. Tratar uma pasta Git recebida de terceiros como não confiável até verificar sua procedência. Não contornar verificações de propriedade. Restringir ambiente, filtros, protocolos, rede, credenciais e execução de terceiros no servidor. Renderizar nomes, mensagens, patches e logs como dados inertes.
- **Concorrência** — Antes de escrever, revalidar raiz, referências, índice, disco e abas afetadas. Serializar operações que compartilham o mesmo repositório e tratar concorrência externa. Se a base mudar, pedir nova revisão. Ao terminar, atualizar Arquivos, Git e abas limpas. Conservar rascunhos e sinalizar conflitos de versão. Registrar resultado e caminhos envolvidos sem gravar segredos.
- **Escala e testes** — Paginar o histórico, limitar tempo, bytes e linhas, cancelar buscas obsoletas e carregar conteúdo pesado sob demanda. Testar repositórios temporários com Unicode, espaços, quebras de linha no nome onde suportado, renomeações, binários, repositórios aninhados e operações simultâneas. Incluir falhas por versão incompatível e falta de objetos. Verificar isolamento entre projetos.

A cada fase, comparar capturas em ambos os temas, painel mínimo, largura inicial, tablet e celular. Validar teclado, toque e retorno ao ponto de leitura. Registrar o que foi aprovado, o que mudou e os cenários de regressão junto à entrega. A primeira decisão visual é a organização de **Alterações**, **Histórico** e **Referências** demonstrada acima.
