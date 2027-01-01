# MadEditor · uma janela, várias abas

O **MadEditor** reúne os arquivos de um projeto em uma janela. Os arquivos abrem em leitura. Use **Editar** para [alterar e salvar textos, Markdown e código](#editar-e-salvar). Abrir dez arquivos produz dez abas e uma única entrada na barra de tarefas. Cada aba conserva o leitor e as ferramentas próprios do seu arquivo.

![MadEditor com dez arquivos, estrutura de uma classe JavaScript e explorador fixado no desktop](desktop-editor.png)

## Onde encontrar

No desktop e no tablet, abaixo de **Fixar painel**, ficam **Chat → MadEditor → divisor → Arquivos do projeto → Git**. O [caderno com a abelha](mad-editor.svg) traz a janela para a área central. Um painel fixado mantém a largura e a ferramenta selecionada. Um painel sobreposto se recolhe ao abrir um arquivo.

No celular, o caderno fica entre **Chat** e **Ferramentas** na barra inferior. **Janelas abertas** lista o editor uma só vez. Use [**Listar abas**](celular-editor.png) dentro dele para procurar um arquivo. A rotação da tela preserva a aba ativa e o estado do explorador.

## Como a janela funciona

| Ação | Resultado |
| --- | --- |
| Clicar no caderno | Abrir, restaurar ou focar a mesma janela, sempre na última aba ativa. Sem projeto, orientar a seleção. Sem abas, oferecer **Novo arquivo** e **Abrir arquivos do projeto**. |
| Abrir pelo explorador, busca, teclado, toque ou link do Markdown | Ativar o editor e abrir a aba correspondente. Se já existe, trazê-la à frente sem recarregar. Na leitura, um vínculo com âncora também reposiciona o leitor. Um rascunho aberto tem prioridade sobre o vínculo. |
| Abrir arquivos homônimos | Mostrar a parte mínima do caminho que distingue os nomes, como `web/config.json` e `api/config.json`. O cabeçalho mantém o projeto e o caminho completo acessível. |
| Alternar abas | Retomar posição, busca, modo, estrutura, blocos, página, zoom ou aba da planilha conforme o leitor. Pausar mídia ao ocultar e aguardar comando para retomar. |
| Fechar uma aba | Resolver as alterações pendentes daquela aba e retirar somente aquele arquivo. Ao fechar a ativa, voltar à última usada ou à vizinha. Fechar a última deixa a janela vazia. |
| Minimizar | Manter a tarefa, as abas e o estado dos leitores em memória. |
| Fechar a janela | Confirmar as alterações de todas as abas e remover a tarefa. Na mesma sessão do projeto, lembrar os caminhos, a ordem e a aba selecionada. Liberar os leitores. Ao reabrir, consultar o arquivo ativo e carregar os demais sob demanda. |
| Reabrir um arquivo enquanto o editor está fechado | Restaurar o conjunto e selecionar o arquivo solicitado. Uma aba fechada individualmente só volta se for aberta de novo. |

**Duração da sessão.** A lista lembrada dura enquanto o mesmo projeto e a mesma raiz estiverem ativos naquela página. Fechar o projeto, mudar de raiz, sair ou recarregar encerra a sessão. A relação de arquivos fica somente em memória. Minimizar é a opção para preservar exatamente o que está na tela.

### Muitas abas e navegação

- Role a faixa de abas horizontalmente ou use a roda do mouse. O botão **Listar abas** mostra o total de arquivos e permite filtrar por nome ou pasta. Enter ativa o primeiro resultado e Esc dispensa a lista.
- Com o título da aba em foco, use ← e → para navegar, Home e End para ir às extremidades e Delete para fechar. O X e o botão do meio do mouse também fecham a aba.
- As abas permanecem em ordem de abertura. **Voltar** dispensa primeiro o diálogo ou painel em uso. Dentro do editor, recupera a aba anterior ainda aberta, depois a janela anterior e, ao fim, minimiza. Uma ativação repetida não cria histórico.

### Ferramentas por arquivo

O cabeçalho e a faixa de abas pertencem à janela. A barra de ferramentas, a estrutura, a área de conteúdo, as mensagens e o rodapé pertencem à aba ativa. **Atualizar** e **Baixar** usam o caminho daquela aba. Uma falha ou leitura lenta em segundo plano não pode trocar a seleção nem substituir o conteúdo de outra aba.

À esquerda, os comandos acompanham o modo atual. Durante a leitura ficam disponíveis os [modos de visualização](../iconografia.md#modos-de-leitura), a atualização, o download e, para os textos compatíveis, a edição e a gravação de uma cópia. Em edição, os comandos de gravação ficam junto de **Cancelar edição**, **Desfazer** e **Refazer**.

À direita ficam **Estrutura**, os números de linha, a quebra de linhas, os caracteres ocultos, a busca e o salto para uma linha, conforme o conteúdo. O ícone de árvore de **Estrutura** fica destacado enquanto o painel está aberto. Em telas estreitas, esse grupo pode ocupar uma segunda linha.

> [!TIP]
> Para consultar o nome e o atalho de um comando, passe o mouse sobre o ícone ou use Tab para chegar até ele. Esc dispensa a dica. No celular, [mantenha o dedo sobre o botão](celular-dica-edicao.png) por meio segundo. Quando a dica aparecer, solte para dispensá-la. Um novo toque curto executa a ação.

| Família | Conteúdo da aba |
| --- | --- |
| Texto, logs e código | Busca, linhas, caracteres ocultos, codificação e trechos. Formatação, realce, blocos e estrutura quando a linguagem permitir. |
| Markdown, HTML, XML, SVG e dados | Modos de fonte e prévias disponíveis, com navegação pela estrutura ou tabela. A troca de modo não cria outra aba. |
| PDF, imagens, áudio, vídeo e fontes | Leitor específico com controles locais de página, zoom, reprodução ou amostra. |
| Pacotes, planilhas, SQLite e binários | Índice, valores armazenados, catálogo ou bytes. O seletor de aba da planilha fica abaixo da faixa de arquivos. |

A escolha explícita de texto ou hexadecimal muda o leitor do mesmo caminho. Os [limites e as restrições atuais](../documentos.md#contrato-de-leitura) permanecem válidos. O nome do arquivo define o [ícone da aba](../iconografia.md#tipos-de-arquivo).

> [!IMPORTANT]
> Se você mover ou renomear um arquivo ou pasta no explorador da IDE, as abas acompanham a mudança confirmada. Em caso de exclusão, substituição incerta, conflito entre abas ou mudança de leitor, o aviso preserva a leitura disponível e bloqueia novas consultas ao caminho. Feche a aba afetada e abra o arquivo desejado pelo explorador. Alterações externas à IDE só são percebidas em uma nova consulta.

## Criar um arquivo ou salvar como

Com um projeto aberto, escolha onde começar o texto.

- **No MadEditor**, use **Novo arquivo** na tela inicial ou a folha com o sinal de mais na faixa de abas. A aba **Sem título** permite escrever antes de escolher o nome. Ao salvar pela primeira vez, a IDE sugere a pasta da aba anterior ou a raiz do projeto. É possível salvar um arquivo vazio.
- **Em Arquivos do projeto**, use [**Novo arquivo**](celular-novo-arquivo.png) na barra ou no menu de uma pasta. A IDE sugere a pasta selecionada se ela for o único item marcado. Nos demais casos, sugere a pasta atual. Confira o caminho e o nome e escolha **Criar arquivo**. O arquivo vazio já existe no disco quando a aba abre para digitação. Cancelar a edição mantém o arquivo.

![Diálogo Salvar como com a pasta docs selecionada e o nome Início.md](salvar-como.png)

**Salvar como** funciona na leitura e na edição de texto integral em UTF-8. Abra uma pasta na lista ou use o caminho para subir de nível. Selecionar um arquivo preenche o nome. Para transformar um rascunho em Markdown, por exemplo, escolha `Início.md`. A mesma aba assume o novo caminho e as ferramentas da extensão. O próximo **Salvar** grava nesse destino. O arquivo de origem permanece intacto, e a cópia contém o texto atual, inclusive alterações pendentes, sem a formatação gerada para leitura.

> [!IMPORTANT]
> **Criar arquivo** exige um nome livre. **Salvar como** pede confirmação para substituir um texto editável. Use **Alterar nome** para escolher outro destino. A IDE recusa o próprio caminho de origem e caminhos abertos em outras abas. Se o destino mudar depois do aviso, confira a nova versão antes de tentar outra vez.

## Editar e salvar

Quando o servidor autoriza a edição, **Editar** aparece à esquerda dos modos de leitura. A área de escrita sempre começa com a fonte original, inclusive se o documento estava em **Formatado** ou **Visualização**. A indentação e as quebras geradas pelo leitor ficam restritas à leitura.

![Código em edição com painel Estrutura e indicadores de alteração na aba, no caderno e na tarefa](desktop-edicao.png)

| Comando | Efeito |
| --- | --- |
| **Salvar** ou Ctrl+S / ⌘S | Grava o texto, mantém o editor aberto e atualiza a versão usada na próxima gravação. |
| [**Salvar todos**](#salvar-todos) ou Ctrl+Alt+S / ⌘⌥S | Grava as alterações pendentes do projeto na ordem das abas, sem fechar nenhuma. |
| **Salvar como** ou Ctrl+Shift+S / ⌘⇧S | Escolhe a pasta e o nome dentro do projeto e mantém a aba no modo atual. |
| **Salvar e fechar** | O disquete com X em círculo grava e encerra a edição. Volta à leitura na mesma aba e atualiza a prévia, inclusive a de Markdown. |
| **Cancelar edição** | O X em círculo encerra a edição. Quando há mudanças, oferece salvar, descartar ou continuar editando. O X da aba fecha o arquivo. |
| **Desfazer** e **Refazer** | Percorrem o histórico da edição atual. Ao retornar ao último conteúdo salvo, o indicador desaparece. |
| [**Comparar alterações**](#revisar-alterações) | Mostra as mudanças desde a abertura ou o último salvamento e permite restaurar um trecho no rascunho. |
| [**Dividir**](#dividir-a-área-de-edição) e [**Assistência à escrita**](#assistência-à-escrita) | Os ícones de colunas, linhas e engrenagem ficam à direita na edição. |
| **Estrutura**, números, quebra de linhas, ¶, busca e salto | Ficam à direita. A árvore acompanha o rascunho após uma pausa na digitação, conforme a linguagem e os limites de análise. |

O [ponto vermelho](../iconografia.md) no canto superior direito marca o arquivo na faixa e na lista de abas. A tarefa e o caderno permanecem marcados enquanto houver ao menos um arquivo alterado. No [celular](celular-edicao.png), a marca também aparece no seletor de janelas. Minimizar ou mudar de aba mantém texto, cursor e histórico em memória.

### Atalhos de edição no Windows

Com o cursor no texto, pressione **F1**, clique no teclado da barra esquerda ou use o botão direito sobre o código. Em **Comandos de edição**, busque pelo nome ou atalho, use ↑ e ↓ para escolher e Enter para executar. Esc volta ao texto. Shift com o botão direito preserva o menu do navegador. [No celular](celular-comandos.png), toque no teclado da barra e depois na ação.

![Comandos de edição no perfil Blocos](comandos.png)

Em **Perfil de atalhos**, escolha **Blocos** para selecionar escopos como no Eclipse. O perfil vale para todas as abas e fica salvo no navegador quando o armazenamento local está disponível. **Clássico** é o padrão.

| Ação | Clássico | Blocos |
| --- | --- | --- |
| Ampliar ou reduzir escopo | Ctrl+Alt+↑/↓ | Alt+Shift+↑/↓ |
| Duplicar linhas acima ou abaixo | Alt+Shift+↑/↓ | Ctrl+Alt+↑/↓ |

Em Java, PHP e Python, **Ampliar escopo** seleciona primeiro o ramo onde está o cursor, incluindo seu cabeçalho. Repetir amplia para o conjunto de ramos, o método e a classe, quando existirem. O comando ignora os parênteses de chamadas. **Reduzir escopo** volta até o cursor ou a seleção original. Cada aba guarda a sequência até uma edição ou mudança manual de seleção. Veja [um exemplo de seleção por escopo](evolucao-da-edicao.md#seleção-direta-de-escopo).

Os demais atalhos funcionam nos dois perfis. Com um trecho marcado, os comandos de linha atuam nas linhas que ele ocupa. Terminar a seleção no início da linha seguinte a deixa de fora.

| Ação | Atalho atual |
| --- | --- |
| Selecionar a linha inteira | Alt+L |
| Mover linhas para cima ou para baixo | Alt+↑ / Alt+↓ |
| Duplicar apenas a seleção | Alt+Shift+D |
| Apagar linhas | Ctrl+Shift+K |
| Inserir uma linha acima ou abaixo | Ctrl+Shift+Enter / Ctrl+Enter |
| Juntar linhas com um espaço | Alt+J |
| Aumentar ou diminuir o recuo | Tab / Shift+Tab |
| Alternar entre recuar e navegar pelos controles com Tab | Ctrl+M |
| Comentar ou descomentar, conforme a linguagem | Ctrl+/ |
| Ampliar a seleção pela sintaxe, inclusive expressões e parênteses | Ctrl+I |
| Buscar ou ir para uma linha | Ctrl+F / Ctrl+G |
| [Buscar e substituir](#buscar-e-substituir) | Ctrl+H |
| [Mostrar sugestões](#assistência-à-escrita) | Ctrl+Espaço |
| [Alternar marcador de linha](#marcadores-e-navegação) | Ctrl+F2 |
| Próximo marcador ou anterior | F2 / Shift+F2 |
| Voltar à última edição | Ctrl+Q |
| Voltar ou avançar na navegação | Alt+← / Alt+→ |
| [Formatar documento](#formatar-o-documento-ou-a-seleção) | Alt+Shift+F |
| Formatar seleção | Ctrl+K e depois Ctrl+F |

### Assistência à escrita

Digite três caracteres ou pressione **Ctrl+Espaço** para consultar sugestões locais. Use ↑ e ↓ para escolher, Enter ou Tab para aceitar e Esc para fechar. Também é possível tocar na opção. Os resultados incluem palavras, símbolos próximos, palavras da linguagem e modelos. A lista usa o texto disponível no navegador, sem enviar o rascunho a um serviço de IA ou consultar dependências do projeto.

![Sugestões de nomes no arquivo Java](sugestoes.png)

Em Java, digite `for` e aceite a opção **Modelo**. Substitua o índice selecionado por `indice` para atualizar as três referências. Tab avança para o limite e depois para o corpo, Shift+Tab volta e Esc encerra o modelo. Para uma abreviação curta como `if`, pressione Ctrl+Espaço. Sem sugestão ou modelo ativo, Tab mantém a função de recuo.

| Contexto | Exemplos de modelos e ações |
| --- | --- |
| Java | `for`, `foreach`, `method`, `main`, `sout`, `tryf` |
| JavaScript, TypeScript, PHP, C, C++, Python e Rust | Modelos conforme a linguagem, como `if`, `for`, `def` em Python e `fn` em Rust |
| HTML, XML e variantes | `tag` ou **Envolver com tag** sobre a seleção. Substitua os dois nomes em conjunto. |
| CSS e SQL | `regra` em CSS e `select`, `update`, `join` em SQL |
| Markdown | `tabela`, `codigo`, `link`, `imagem`, `alerta`. Em F1, procure **Envolver com** para negrito, itálico, código, tachado ou link. |

Ao abrir parênteses, colchetes, chaves ou aspas em contexto compatível, o cursor fica dentro do par. Digitar o fechamento gerado avança sobre ele. Backspace entre os dois remove o par vazio. Com texto selecionado, o delimitador envolve o trecho. O recuo de Enter em blocos depende da gramática.

Na [engrenagem da barra direita](celular-assistencia.png), ajuste os pares, o recuo de novos blocos, as fontes e o início das sugestões automáticas entre 1 e 8 caracteres. **Palavras de outras abas em edição** começa desativada. **Aplicar** atualiza as abas e guarda as preferências neste navegador. Desligar as sugestões automáticas mantém a consulta manual às fontes habilitadas.

### Marcadores e navegação

Clique na margem junto à linha ou use **Ctrl+F2**. A seção **Marcadores** no painel **Estrutura** permite saltar para a linha mesmo em texto simples. F2 e Shift+F2 percorrem as marcas. Para limpá-las, use F1 e **Remover todos os marcadores**. As marcas duram enquanto a edição está aberta e não alteram o arquivo.

Após consultar outro trecho, **Ctrl+Q** volta à última edição. **Alt+←** e **Alt+→** percorrem as posições visitadas na vista ativa. Se o navegador ou o sistema interceptar algum atalho, use o comando em F1.

### Dividir a área de edição

Use **Dividir verticalmente** para abrir duas colunas ou **Dividir horizontalmente** para empilhar as vistas. Arraste a divisória ou use as setas com ela em foco. Enter ou duplo clique centraliza. Acione o ícone ativo novamente ou use **Fechar divisão** em F1.

![Mesmo arquivo com dois cursores independentes e marcadores compartilhados](divisao-editor.png)

Cada vista mantém cursor, seleção, dobras e rolagem independentes. Os comandos da barra atuam na última vista usada. O texto, os marcadores, Desfazer, Refazer e a gravação pertencem à aba. Ao trocar de aba, as duas vistas permanecem montadas.

### Comparar dois arquivos ou revisões

Em **Arquivos do projeto**, selecione primeiro a base e depois o segundo texto. Use Ctrl ou ⌘ com clique, ou **Selecionar itens** por toque. **Comparar** lê os dois arquivos salvos no disco. A comparação requer os textos completos e respeita as restrições de abertura. Não usa a prévia renderizada do Markdown nem inclui alterações em memória.

Em [**Git**](../git/index.md), selecione um caminho em uma lista de mudanças. O cabeçalho identifica as duas versões e seus caminhos. A ausência de um arquivo é diferente de um arquivo vazio. A aba de comparação é independente da aba editável.

Em comparações locais compatíveis, **Preparo Git** permite [marcar linhas ou preparar um trecho](../git/index.md#preparar-e-revisar), ajustar a versão do índice ou retirar alterações preparadas. **Restaurar** altera o disco após confirmação. Comparações históricas, rascunhos e pares selecionados em Arquivos continuam em leitura.

Ao abrir um arquivo pela [Central de conflitos](../git/index.md#resolver-conflitos), compare a base e os dois lados acima do resultado editável. A aba preserva o trabalho pendente ao alternar de arquivo. **Salvar como** guarda uma cópia. **Marcar resolução** confirma o conteúdo e prepara o resultado para o Git.

Em **Unificada**, as linhas removidas aparecem acima das adicionadas. **Lado a lado** alinha as duas versões. Use **Destacar palavras inteiras** para conferir nomes e identificadores ou **Mostrar espaços, tabulações e finais de linha** para distinguir recuos, LF, CRLF e CR. O texto usado nas operações de preparo continua intacto.

Use as setas para percorrer as alterações. Quando há mais de uma, o mapa na margem direita permite clicar, arrastar ou navegar pelo teclado com ↑, ↓, Home e End. A mesma aba e o trecho selecionado permanecem ao redimensionar a janela ou girar o celular. Abrir o mesmo par novamente atualiza o conteúdo nessa aba. Fechar o MadEditor libera essas comparações. [Revisões Git entre commits](../git/index.md#revisar-um-intervalo) conservam a posição por arquivo.

Nas comparações do Git, imagens PNG, JPEG, GIF, WebP e BMP reconhecidas pelo conteúdo admitem **Lado a lado** ou **Sobrepor imagens**. Arraste o divisor para revelar uma das versões. A leitura respeita o limite de bytes da comparação e até 16 milhões de pixels por imagem. Um SVG permanece no modo texto.

Na barra de leitura ou edição de texto, **Histórico e autoria no Git** abre a [investigação](../git/investigacao.md) do arquivo, da linha ou da seleção em `HEAD`. Confira os números indicados quando houver mudanças locais. O rascunho não é transmitido com essa consulta.

Para integrar outra origem, entregue a `openComparison` da [sessão](../../resources/js/documents/useDocumentWindows.ts) um par identificado por projeto e chave estável. Cada lado informa caminho, rótulo e texto integral. Use `null` para ausência e inclua um aviso quando a leitura for limitada. O [componente de revisão](../../resources/js/documents/EditorReview.vue) recebe o par completo e começa com a diferença unificada em qualquer largura.

### Revisar alterações

Clique em **Comparar alterações** na barra esquerda. A versão original corresponde à abertura da edição ou ao último salvamento. A comparação exibe totais de linhas adicionadas e removidas, destaca os caracteres alterados e identifica diferenças de fim de linha. Alterne entre **Lado a lado** e **Unificada**. Selecione uma mudança com as setas ou clique em uma linha alterada.

![Comparação entre o último texto salvo e o rascunho](revisao-editor.png)

**Restaurar trecho do original** modifica apenas o rascunho. Em um trecho paginado, a restauração abrange todas as páginas daquele trecho. Use **Voltar à edição** ou Esc. Ctrl+Z desfaz a restauração.

#### Conflito com o disco

1. Se o arquivo mudar fora do MadEditor, a gravação é recusada. Use **Comparar com disco** para consultar a versão atual.
2. Escolha **Original × Disco** para identificar mudanças externas, **Original × Rascunho** para revisar as suas ou **Disco × Rascunho** para comparar as duas versões atuais.
3. Use **Usar trecho do disco** nos trechos que deseja recuperar. Volte à edição para combinar manualmente mudanças no mesmo trecho. **Salvar como** permite guardar uma cópia separada.
4. Quando concluir a revisão, **Adotar disco como base** mantém seu texto e usa a versão consultada como referência. Se houver diferenças, confira-as e use **Salvar** explicitamente.

> [!WARNING]
> O próximo salvamento substitui o conteúdo da versão aceita, inclusive os trechos do disco que você decidiu deixar de fora. Uma nova alteração externa gera outro conflito. A comparação e a adoção da base, por si sós, não escrevem no arquivo.

### Formatar o documento ou a seleção

Use **Alt+Shift+F** no documento ou **Ctrl+K**, **Ctrl+F** com um ou mais trechos selecionados. A prévia mostra exatamente as mudanças propostas. **Cancelar** mantém o conteúdo. **Aplicar formatação** altera o rascunho em uma única operação que pode ser desfeita. O modo **Formatado** da leitura continua independente e salvar mantém o texto do rascunho.

Há prévia para Java, JavaScript, TypeScript, JSX, TSX, Python, PHP, C, C++, Rust, JSON, CSS, HTML, XML, XSD e SVG, conforme a sintaxe e os [limites de análise](../documentos.md#contrato-de-leitura). O limite de entrada é 524.288 unidades UTF-16. JSONL e NDJSON ficam de fora porque uma quebra de linha separa registros nesses formatos.

### Buscar e substituir

Em **Editar**, pressione **Ctrl+H** ou abra a busca com **Ctrl+F** e expanda a seta ao lado do campo. Os botões permitem diferenciar maiúsculas, procurar palavras inteiras e usar expressões regulares. Enter na busca avança e Shift+Enter volta. Enter em **Substituir por** troca a ocorrência atual. **Substituir tudo** mostra o total antes de alterar o rascunho da aba. Ctrl+Z desfaz o lote de uma vez.

![Busca de duas ocorrências no ramo de um if sem alterar o else](substituir.png)

Para limitar a operação a um bloco, selecione-o antes de abrir **Buscar e substituir**. **Na seleção** já fica ativo para seleções em várias linhas ou em vários trechos. Para um trecho de uma linha, ative o botão manualmente. A opção conserva os limites originais enquanto você navega pelos resultados e acompanha o comprimento do texto substituído. Desative-a para voltar ao arquivo inteiro.

Em **Expressão regular**, busque `item-(\d+)` e substitua por `pedido-$1` para transformar `item-42` em `pedido-42`. Use `$<nome>` para grupos nomeados, `$&` para a ocorrência inteira, `$$` para um cifrão, `\n` para uma quebra, `\t` para tabulação e `\\` para uma barra invertida. A busca literal mantém esses caracteres como digitados.

> [!IMPORTANT]
> A busca é local e exclusiva da aba. Expressões regulares têm até dois segundos por consulta. Acima de 50.000 ocorrências ou 4 MiB de texto a inserir, o editor recusa o lote inteiro. Refine a busca ou reduza a seleção. Os [limites de gravação](#contrato-de-gravação) continuam valendo.

### Vários cursores e seleção em coluna

| Gesto em edição | Resultado |
| --- | --- |
| Ctrl+D | Selecionar a palavra sob o cursor ou acrescentar a próxima ocorrência literal do trecho selecionado. |
| Ctrl+K e depois Ctrl+D | Pular a ocorrência ativa, mantendo as demais. |
| Ctrl+Shift+L | Selecionar todas as ocorrências literais, diferenciando maiúsculas. |
| Alt+clique | Adicionar um cursor independente. |
| Ctrl+Alt+Shift+↑/↓ | Acrescentar um cursor acima ou abaixo. |
| Alt+Shift+arrastar | Selecionar um retângulo de texto. |
| Esc | Manter apenas a seleção principal. |

Na [barra de busca do celular](celular-substituir.png) ou do computador, use **Selecionar todas as ocorrências** para trabalhar com os resultados filtrados, inclusive por expressão regular. Os comandos de seleção em massa aceitam até 1.000 cursores. Para mais ocorrências, use **Substituir tudo**. O rodapé soma os caracteres selecionados e mostra o número de cursores.

Para criar uma coluna sem arrastar, marque um trecho entre dois cantos opostos e escolha **Selecionar em coluna** em **Comandos de edição**. Linhas curtas terminam no último caractere disponível.

Copiar e recortar reúnem os trechos na ordem do documento. Ao colar uma linha para cada cursor, cada um recebe sua linha. Outras quantidades repetem o conteúdo em cada posição. Se a repetição exceder 4 MiB, o editor recusa a colagem inteira.

### Transformar texto em lote

Em **F1** ou no teclado da barra esquerda, procure **Converter para maiúsculas**, **Converter para minúsculas**, **Ordenar linhas**, **Remover linhas duplicadas** ou **Remover espaços finais**. Sem texto selecionado, os comandos atuam no arquivo inteiro. Com seleção, a conversão de caixa afeta só os caracteres marcados. Os comandos de linha abrangem as linhas tocadas e tratam blocos separados de forma independente.

A ordenação considera números e português do Brasil. A remoção de duplicatas mantém a primeira linha idêntica. A limpeza de Markdown preserva dois espaços antes da quebra intencional. As alterações ficam no rascunho até salvar.

### Recuo e posição

O rodapé mostra a linha e a coluna do cursor, a quantidade de caracteres selecionados, o recuo, o tipo de quebra e a codificação. A coluna considera a largura das tabulações. Cada quebra conta uma posição na seleção. **Misto** indica que o arquivo combina tipos de quebra.

Clique no recuo do rodapé para abrir as preferências da aba. **Automático** segue a primeira indentação reconhecida no início do arquivo. Sem referência, usa quatro espaços em Java, PHP, Python e Rust e dois nos demais casos. Para definir o recuo manualmente, escolha **Espaços** ou **Tabulações** e uma largura de 1 a 8. Essa escolha dura enquanto a aba estiver aberta.

Sem seleção, Tab avança até a próxima parada e Shift+Tab retira um nível do início da linha. Com seleção, as teclas ajustam o recuo das linhas em conjunto. Ctrl+M libera Tab para navegar pelos controles e permite voltar ao comportamento de edição.

> [!TIP]
> Mudar o recuo nas preferências mantém o texto intacto. Para aplicar a escolha ao conteúdo existente, execute **Converter recuos do arquivo**. O comando mantém o alinhamento visual e pode ser desfeito antes de salvar.

### Salvar todos

Na faixa de abas do MadEditor, ao lado de **Novo arquivo**, clique no ícone dos dois disquetes para **Salvar todos**. O botão fica disponível quando há alterações pendentes, inclusive se a aba ativa estiver em leitura.

O editor percorre as abas com alterações da esquerda para a direita. Para cada rascunho sem título, escolha a pasta e o nome em **Salvar como**. A aba ativa, o modo de cada arquivo e o histórico de edição ficam preservados.

Se ocorrer um erro ou você cancelar a escolha de um destino, a sequência para naquele arquivo. As gravações já concluídas permanecem no disco. As abas ainda pendentes mantêm o ponto vermelho. Se o erro ocorrer em outra aba, clique em **Ver arquivo** no aviso para consultá-la. Ao acionar **Salvar todos** novamente, o editor só tenta gravar o que ainda está pendente.

### Fechar sem perder trabalho

O X de uma aba oferece **Salvar**, **Descartar** e **Cancelar** quando há uma alteração pendente. Ao fechar a janela, confira os caminhos no [diálogo de alterações não salvas](salvar-abas.png). Use **Salvar todos**, **Descartar todos** ou marque **Descartar** nos arquivos específicos e confirme as escolhas. Cada rascunho sem título que você salvar pede um destino. Cancelar essa escolha também cancela o fechamento. Rascunhos sem título vazios ou descartados saem da lista de abas.

As gravações ocorrem uma por vez. Se houver um conflito, as anteriores permanecem salvas, as demais edições continuam abertas e nenhum descarte pendente é aplicado. Cancele o fechamento e [compare as versões](#conflito-com-o-disco) no arquivo indicado.

> [!IMPORTANT]
> Os rascunhos ficam na memória da página. A IDE pede confirmação antes de trocar ou fechar o projeto, sair, mudar a pasta cadastrada ou invalidar uma edição pelo explorador. Ao fechar ou recarregar a página, o navegador pode exibir seu próprio aviso. Esse aviso depende do navegador e não oferece salvamento automático. O encerramento forçado do aplicativo pode perder rascunhos.

### Contrato de gravação

- A [prévia](../documentos.md#contrato-de-leitura) sinaliza a edição por `X-Edit-Version`. O arquivo precisa ser um texto integral em UTF-8 gravável. Os limites, incluindo o BOM, são **2 MiB** para texto e código e **1 MiB** para Markdown. Texto paginado, leitura convertida, nomes protegidos e formatos binários permanecem em leitura.
- O [editor de texto](../../resources/js/documents/SourceEditor.vue) carrega o CodeMirror e a gramática sob demanda. Ele preserva as quebras LF, CRLF e CR do original, inclusive quando misturadas. O cliente separa a marca UTF-8 inicial do conteúdo editável e o servidor a repõe na gravação quando presente no original.
- O [diálogo de destino](../../resources/js/documents/DocumentDestination.vue) consulta a mesma listagem paginada do explorador. A [escolha do destino](../../resources/js/documents/useDocumentDestination.ts) usa `POST /api/projects/{project}/files/create` com `path`, `name` e `text`. Nomes sem extensão ou desconhecidos permitidos usam `asText: true`. A criação exclusiva recebe o texto completo, incluindo o BOM da origem quando houver. HTTP 201 devolve a prévia e a versão da nova aba.
- Se o nome estiver ocupado, a criação retorna HTTP 409. Apenas um destino editável fornece `X-Edit-Version` e `bom` para uma possível substituição, sem enviar seu conteúdo. A confirmação de **Salvar como** usa a versão daquele destino.
- O cliente envia `POST /api/projects/{project}/files/save` com `path`, `name`, `version`, `text` e, na abertura manual como texto, `asText`. O texto inclui espaços e quebras literais e pode ser vazio. O cliente omite o BOM e o servidor preserva a marca do destino. A resposta contém a prévia gravada e outra versão no cabeçalho.
- O [serviço de gravação](../../app/Project/Service/ProjectTextEditor.php) revalida o acesso e compara projeto, raiz, caminho e todos os bytes originais. Ele prepara a resposta e um arquivo temporário na mesma pasta antes de substituir o original. Uma versão obsoleta ou bloqueio gera HTTP 409. A gravação não cria arquivos ausentes. Após uma movimentação, a próxima edição exige nova leitura pelo caminho confirmado.

## Integração e verificação

O [protótipo de navegação](mad-editor.html) e sua [captura](mad-editor.png) mostram o fluxo original de abas em leitura. A [janela central](../../resources/js/settings/SettingsWindows.vue) registra uma única tarefa `mad-editor`. O [atalho](../../resources/js/workspace/WorkspaceTools.vue) é independente das abas do painel. Cabe ao [MadEditor](../../resources/js/documents/MadEditor.vue) organizar os [leitores](../../resources/js/documents/DocumentWindow.vue) dentro de cada aba.

A [sessão](../../resources/js/documents/useDocumentWindows.ts) separa ordem de abertura, seleção e histórico. Ela pertence à raiz atual do projeto e sobrevive ao fechamento da janela. A [atualização dos caminhos](../../resources/js/documents/documentChanges.ts) considera o resultado de cada operação do explorador. Para um movimento com escolha automática de nome, o servidor devolve o nome definitivo em `destinationName`.

As abas visitadas mantêm os leitores montados enquanto a janela existe. O consumo de memória cresce com a quantidade e o tamanho dos arquivos abertos. Fechar a aba ou a janela libera os leitores correspondentes. A janela reaberta monta apenas os leitores selecionados a partir daquele momento.

Após `npm run build` em `aplicacao/`, rode `npm run test:workspace`. Os testes usam arquivos de exemplo e cobrem [dez abas e retomada](../../tests/Browser/madEditor.mjs), [mudanças no explorador](../../tests/Browser/editorChanges.mjs) e [leitores, vínculos e arquivos homônimos](../../tests/Browser/documents.mjs). Defina `MH_CAPTURE_EDITOR=1` para renovar as capturas desta página. A [cobertura das extensões](cobertura.md) continua vinculada ao registro dos leitores.

Os cenários de [criação e Salvar como](../../tests/Browser/fileCreation.mjs), [edição e conflitos](../../tests/Browser/editDocuments.mjs), [indicadores](../../tests/Browser/editIndicators.mjs) e [gravação no servidor](../../tests/Feature/ProjectFileSaveTest.php) usam exemplos isolados. Defina `MH_CAPTURE_CREATE=1` ou `MH_CAPTURE_EDIT=1` ao executar os testes de navegador para renovar as capturas de criação ou edição.

Os [testes dos comandos](../../tests/Browser/editorCommands.mjs) usam o editor real e uma gravação simulada. Verificam atalhos, perfis, seleção por escopo, recuos, quebras mistas e toque. Use `MH_CAPTURE_COMMANDS=1` para atualizar as capturas da lista de comandos.

Os [cenários de edição em lote](../../tests/Browser/editorBatch.mjs) cobrem busca no escopo, expressões, colunas, área de transferência, histórico e ações no celular. Use `MH_CAPTURE_BATCH=1` para atualizar as capturas da busca.

Os [testes de assistência e revisão](../../tests/Browser/editorAssistance.mjs) cobrem modelos, marcadores, vistas sincronizadas, comparação, conflitos e prévia da formatação. Use `MH_CAPTURE_STAGE3=1` para atualizar as imagens dessas funções.
