# MadEditor · evolução da edição de texto

**Recomendação** — priorizar o fluxo de selecionar um bloco, movê-lo ou duplicá-lo, ajustar o recuo e desfazer com segurança. O MadEditor já resolve boa parte desse fluxo pelo teclado. O maior ganho imediato é tornar esses comandos fáceis de descobrir e selecionar o bloco certo em um único gesto.

> [!NOTE]
> Esta é uma proposta de produto. O [guia de atalhos atuais](mad-editor.md#atalhos-de-edição-no-windows) descreve o que já pode ser usado. A comparação considera o Windows, o Eclipse IDE com o editor Java do JDT, o VS Code e o Notepad++ sem extensões adicionais. O suporte a sintaxe depende da linguagem.

## O que os três oferecem

A mesma operação pode ter atalhos e regras diferentes. Os exemplos abaixo usam os comandos nativos de cada editor.

| Operação | Eclipse | VS Code | Notepad++ | MadEditor hoje |
| --- | --- | --- | --- | --- |
| Mover linhas | Alt+↑/↓ | Alt+↑/↓ | Ctrl+Shift+↑/↓ | Alt+↑/↓ |
| Duplicar | Ctrl+Alt+↑/↓ | Alt+Shift+↑/↓ | Ctrl+D duplica a seleção ou a linha | Alt+Shift+↑/↓ duplica linhas |
| Excluir linha | Ctrl+D | Ctrl+Shift+K | Ctrl+Shift+L | Ctrl+Shift+K |
| Ajustar recuo | Tab e Shift+Tab em linhas selecionadas | Indentar e recuar | Aumentar e diminuir recuo | Tab e Shift+Tab na linha ou seleção |
| Alternar comentário | Ctrl+/ | Ctrl+/ | Ctrl+Q | Ctrl+/ com gramática compatível |
| Navegar até o delimitador correspondente | Sim | Sim | Sim | Realce e comando de salto |
| Recolher e expandir blocos | Sim | Sim | Sim | Disponível nas linguagens compatíveis |
| Buscar e substituir, com opções de caixa, palavra inteira e expressão regular | Sim | Sim | Sim | Busca literal sem distinguir caixa, sem substituição |
| Editar várias seleções e adicionar ocorrências | Sim | Sim | Sim | Realça ocorrências, edita uma seleção |
| Selecionar em coluna | Seleção em bloco | Seleção em coluna | Modo coluna | Pendente |
| Converter para maiúsculas e minúsculas | Sim | Sim | Sim | Pendente |

As teclas de linha e comentário seguem as referências de [linhas do Eclipse](https://help.eclipse.org/latest/topic/org.eclipse.platform.doc.user/tips/platform_tips.html), [exclusão no editor de texto](https://github.com/eclipse-platform/eclipse.platform.ui/blob/master/bundles/org.eclipse.ui.workbench.texteditor/plugin.xml#L600-L604), [JDT](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/reference/ref-keybindings.htm), [VS Code](https://code.visualstudio.com/docs/reference/default-keybindings), [edição do Notepad++](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/editing.md) e [teclas do menu do Notepad++](https://github.com/notepad-plus-plus/notepad-plus-plus/blob/master/PowerEditor/src/Parameters.cpp#L171-L196).

Para navegação e operações em lote, consulte as referências de cada editor.

- **Eclipse** reúne [pares de delimitadores](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/tips/jdt_tips.html), [blocos](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/reference/preferences/java/editor/ref-preferences-folding.htm), [seleções múltiplas](https://eclipse.dev/eclipse/news/4.22/platform.html), [próxima ocorrência](https://eclipse.dev/eclipse/news/4.24/platform.html) e [substituição](https://eclipse.dev/eclipse/news/4.33/platform.html).
- **VS Code** documenta [seleção em coluna, múltiplos cursores, busca e recuo](https://code.visualstudio.com/docs/editing/codebasics) e [conversão de caixa](https://code.visualstudio.com/updates/v1_8).
- **Notepad++** descreve [busca, substituição e seleção entre delimitadores](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/searching.md) e [recolhimento de blocos](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/views.md).

## Seleção direta de escopo

O [Eclipse](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/reference/ref-menu-edit.htm) amplia a seleção até o elemento sintático envolvente e permite restaurá-la. O [VS Code](https://code.visualstudio.com/docs/reference/default-keybindings) amplia e reduz com Alt+Shift+→/←. O [Notepad++](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/searching.md) permite selecionar um par de delimitadores a partir de uma extremidade. A seleção direta do ramo que contém o cursor é uma proposta específica do MadEditor.

```java
void enviar(Pedido pedido) {
    if (pedido.valido()) {
        fila.adicionar(pedido);
    } else {
        registrarErro(pedido);
    }
}
```

Partindo do argumento `pedido` em `fila.adicionar(pedido)`, o comando **Ampliar escopo** seguiria esta ordem.

1. Selecionar o ramo de `if` desde o cabeçalho até a chave que antecede `else`. Ignorar o argumento, os parênteses e a chamada. Dentro do `else`, começar pelo próprio `else`.
2. Selecionar o conjunto `if/else`. Se houver só um ramo, pular a seleção repetida.
3. Subir ao método `enviar` e, se houver, à classe. No limite, manter a seleção.
4. **Reduzir escopo** percorre a sequência inversa até a seleção ou o cursor original, sem desfazer texto nem marcar o arquivo como alterado.

Usar a árvore sintática do rascunho atual no [editor](../../resources/js/documents/SourceEditor.vue). Reaproveitar os critérios de [delimitação de ramos](../../resources/js/documents/analysis/code.ts) sem aguardar a atualização do painel Estrutura. Em Java e PHP, ignorar chaves de comentários e literais. Em Python, seguir o corpo indentado de `if`, `elif`, `else`, laços, funções e classes. Linhas vazias e argumentos quebrados em várias linhas não criam escopos. Em seguida, estender a regra a elementos HTML/XML e seções de Markdown.

Manter o histórico de seleção por aba. Uma edição ou reposicionamento manual inicia outra sequência. Quando a análise local não identificar um bloco confiável, conservar a seleção. O comando atual **Ctrl+I** continua útil para selecionar expressões menores.

### Resolver o conflito de atalhos

| Comando | Mapa atual | Perfil de blocos proposto |
| --- | --- | --- |
| Selecionar linha | Alt+L | Alt+L |
| Mover linhas | Alt+↑/↓ | Alt+↑/↓ |
| Duplicar linhas | Alt+Shift+↑/↓ | Ctrl+Alt+↑/↓ |
| Ampliar e reduzir escopo direto | Pendente | Alt+Shift+↑/↓ |
| Ampliar por expressão | Ctrl+I | Ctrl+I |

Manter o mapa atual para quem já usa o editor e oferecer o perfil de blocos nas preferências. No novo perfil, reservar Ctrl+Alt+↑/↓ para duplicação e oferecer Alt+clique para adicionar cursores quando houver edição múltipla. O mapa da biblioteca já associa Ctrl+Alt+↑/↓ a cursores adicionais. Substituir esse vínculo explicitamente e testar conflitos com o sistema. Evitar Ctrl+D como padrão, pois no Eclipse ele apaga, no VS Code adiciona a próxima ocorrência e no Notepad++ duplica.

Em ambos os perfis, disponibilizar **Comandos de edição** por um único botão na barra esquerda e no menu de contexto. Permitir pesquisar por ação, ver o atalho ativo e executar pelo teclado ou toque. A dica do botão e a lista devem usar o mesmo cadastro de comandos. Manter os atalhos locais à área de edição, sem interferir na busca, no Chat, nos diálogos ou na navegação por Tab.

## Ordem de entrega proposta

### 1. Linhas, recuo e escopo

> [!WARNING]
> **Corrigir primeiro a restauração das quebras de linha.** Na versão `0ae6ad4`, em Chromium com gravação simulada, abrir `A\r\nB\nC`, colocar o cursor no primeiro caractere, mover a linha para baixo e desfazer deixa o indicador vermelho. Ao salvar, o texto enviado é `A\nB\nC`. A aparência das três linhas é igual, mas uma quebra mudou. Incluir esse caso nos [testes de histórico](../../tests/Unit/editorLineEndings.test.mjs) e na [edição pelo navegador](../../tests/Browser/editDocuments.mjs).

- Consolidar os comandos de linha já existentes. Incluir inserir linha acima, juntar linhas e duplicar só o trecho selecionado como ação distinta de duplicar linhas.
- Entregar a lista de comandos, os dois mapas de teclado e a seleção de escopo primeiro em Java, PHP e Python. No rodapé, exibir linha, coluna, tamanho da seleção, recuo e tipo de quebra, inclusive **Misto**.
- Oferecer **Automático**, **Espaços** e **Tabulações**, com largura ajustável por arquivo. Manter a [detecção existente](../../resources/js/documents/editorLanguage.ts) em Automático. No modo Espaços, Tab avança até a próxima parada e Shift+Tab remove um nível do recuo inicial sem apagar texto. Com várias linhas selecionadas, mudar o recuo do conjunto preservando a diferença entre linhas. Enter acompanha a linguagem. Converter recuos antigos somente por comando explícito.
- Preservar Ctrl+M para sair do editor com Tab. No celular, disponibilizar recuo, seleção de bloco e movimentação pelo mesmo menu de comandos.

**Aceite** — mover ou duplicar um bloco deve manter o trecho ativo e permitir desfazer em um passo. Conferir primeira e última linhas, seleção terminando na coluna inicial da linha seguinte, arquivos sem quebra final, LF, CRLF, CR e combinações. Desfazer deve restaurar os bytes originais e o estado de gravação. Testar escopos aninhados, comentários com chaves, código incompleto, Python com continuação de linha e troca de abas.

### 2. Alterações em lote

- Ampliar a [busca atual](../../resources/js/documents/textNavigation.ts) com substituir uma ocorrência ou todas, na seleção ou no arquivo. Incluir diferenciar maiúsculas, palavra inteira, expressões regulares e grupos de captura. Mostrar o total afetado antes de substituir tudo.
- Adicionar próxima ocorrência, pular uma, selecionar todas, cursores independentes e seleção retangular. Esc volta ao cursor principal. Revisar cópia, recorte e colagem, que hoje dependem da seleção principal.
- Incluir conversão de caixa, ordenação de linhas, remoção de duplicatas e limpeza de espaços finais sob comando. Preservar quebras intencionais de Markdown.

**Aceite** — selecionar um `if`, substituir um nome só naquele ramo e desfazer em um passo. Conferir texto acentuado, expressão inválida, correspondência vazia, colagem de várias linhas e restauração das quebras originais. Restringir alterações ao rascunho editável da aba ativa.

### 3. Apoio à escrita e revisão

- Oferecer fechamento de pares e aspas, envolver seleção, modelos de código e sugestões locais de palavras por linguagem.
- Permitir marcar linhas, voltar à última edição, dividir a visualização e comparar o rascunho com a versão carregada antes de salvar. No conflito externo, identificar a versão do disco separadamente.
- Avaliar a formatação explícita de um trecho com prévia. Manter o modo **Formatado** da leitura independente da gravação.

**Aceite** — revisar o que mudou sem escrever no arquivo, preservar o cursor ao mudar de aba e exigir gravação explícita. As duas vistas de um arquivo devem compartilhar rascunho e histórico.
