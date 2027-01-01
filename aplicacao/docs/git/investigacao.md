# Investigar a história de uma alteração

Abra [**Git**](index.md) e selecione **Histórico**. O grafo parte de `HEAD` e mostra 50 commits por página. **Mais commits** continua a lista. Consultar o histórico não altera arquivos, índice ou referências e não inicia uma busca no remoto.

## Do arquivo à origem de uma linha

Em **Arquivos do projeto**, abra o menu de uma pasta ou arquivo e escolha **Histórico no Git**. No MadEditor, **Histórico e autoria no Git** oferece **Histórico do arquivo** e **Autoria do arquivo**. Quando a área de edição fornece a posição do cursor ou uma seleção, use **Autoria neste trecho** ou **Histórico da seleção**. Esses atalhos abrem o mesmo painel e localizam a raiz Git do caminho.

Também é possível começar pelo próprio painel de histórico.

1. Em **Autoria e histórico de linhas**, informe o caminho relativo ao repositório, por exemplo `src/frete.php`. Use **Ver autoria** para consultar o arquivo inteiro, com 100 linhas por página. Para investigar uma linha, preencha **Início**. Para um trecho, preencha também **Fim**.
2. Cada linha indica autor, data, commit, nome do arquivo e número da linha na origem. Clique no texto para abrir esse commit. Se o nome mudou, **Comparar origem** utiliza o caminho de cada revisão e abre a diferença no MadEditor.
3. **Histórico da seleção** acompanha alterações no intervalo desde a revisão escolhida. **Histórico da linha** faz o mesmo para uma das linhas exibidas. **Voltar à investigação anterior** permite retomar a consulta depois de seguir uma origem.

> [!IMPORTANT]
> A numeração começa em 1 e usa o texto versionado. Edições no disco e rascunhos do MadEditor podem deslocar as linhas. Confira o texto mostrado antes de atribuir uma alteração. A leitura segue os limites de tamanho e tipo do comparador. Um arquivo vazio ou binário não oferece autoria por linha.

## Encontrar commits

Em **Filtrar histórico**, escolha uma branch, uma tag ou a revisão atual. O campo **Hash** localiza um commit alcançável, inclusive por um prefixo inequívoco de pelo menos quatro caracteres. O hash substitui a referência selecionada na consulta local.

| Critério | Exemplo e efeito |
| --- | --- |
| Mensagem e autor | Combine trechos literais para localizar uma alteração. |
| Texto alterado | `calcularFrete` encontra mudanças na quantidade de ocorrências do texto em um arquivo. Mover uma expressão dentro do mesmo arquivo pode manter a contagem. |
| Arquivo ou pasta | `src/logistica` mostra alterações da pasta. Para um arquivo específico, marque **Seguir renomeações**. O reconhecimento de renomeações depende da semelhança entre as versões. |
| Padrão de nomes | `*.php` procura em qualquer pasta. `src/**/*.php` limita a busca à pasta indicada. O padrão ignora maiúsculas e minúsculas. Use esse campo ou o caminho exato. |
| Período | As datas inicial e final incluem os dias escolhidos em UTC e consideram a data do commit. O grafo exibe a data de autoria no horário local. |

Depois de executar a busca, abra **Favoritos e buscas salvas**. Nomeie a consulta e escolha **Salvar busca atual**. Salvar com o mesmo nome substitui a consulta anterior. A referência selecionada explicitamente conserva o hash da revisão. Uma consulta iniciada em `HEAD` acompanha a ponta atual. Para guardar um commit independente dos filtros, marque a estrela nos detalhes.

Os filtros nomeados, os favoritos e a exibição ficam no navegador por projeto e raiz. Se o armazenamento não estiver disponível, as preferências duram somente nesta sessão do painel.

## Navegar no grafo

Abra um nó para conferir os pais, os filhos e as branches e tags que contêm o commit. **Pai** e **Filho** também alcançam revisões fora da lista visível. A lista indica quando há mais de 100 filhos ou referências. Em uma cópia rasa, a história disponível pode estar incompleta.

- Com o foco em um nó, use **↑** e **↓** para percorrer a lista, **Home** e **End** para visitar os extremos carregados e **→** e **←** para abrir e recolher detalhes. **Ir para HEAD** limpa os filtros e abre a ponta atual.
- **Exibição do histórico** controla colunas e ações. Ative **Stashes no histórico local sem filtros** para consultar até 50 entradas recentes. Cada entrada se liga à sua base quando ela aparece na lista. Abra um arquivo do stash para conferir a camada correspondente no MadEditor.
- Os instantâneos da linha do tempo local ficam em **Referências → Prateleiras e patches**, separados dos commits.

## Atividade por autor e período

**Atividade** aplica os filtros a até 500 commits sem merge e indica quando o resultado é parcial. A distribuição diária usa UTC. Os autores são agrupados pelo nome registrado. Clique em um dia, autor ou caminho para consultar os commits relacionados.

O mapa ordena até 50 caminhos pela frequência de alteração. As barras representam a quantidade de commits que tocaram o arquivo. Os sinais **+** e **−** indicam linhas inseridas e removidas. Alterações binárias têm contagem própria. Uma renomeação reconhecida sem mudança de conteúdo conta como alteração de caminho sem aumentar o total de linhas.

![Distribuição diária, autores e arquivos mais alterados com dados de exemplo](investigacao.png)
