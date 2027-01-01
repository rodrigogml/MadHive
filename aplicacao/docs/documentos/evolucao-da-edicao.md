# MadEditor · evolução da edição de texto

As duas primeiras fases estão disponíveis no [guia de edição do MadEditor](mad-editor.md#atalhos-de-edição-no-windows). A terceira fase continua planejada.

> [!NOTE]
> A comparação considera o Windows, o Eclipse IDE com o editor Java do JDT, o VS Code e o Notepad++ sem extensões adicionais. Os atalhos da última coluna usam o perfil Clássico. O suporte a sintaxe depende da linguagem.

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
| Buscar e substituir, com opções de caixa, palavra inteira e expressão regular | Sim | Sim | Sim | Ctrl+H, também na seleção |
| Editar várias seleções e adicionar ocorrências | Sim | Sim | Sim | Ctrl+D e Alt+clique |
| Selecionar em coluna | Seleção em bloco | Seleção em coluna | Modo coluna | Alt+Shift+arrastar ou menu |
| Converter para maiúsculas e minúsculas | Sim | Sim | Sim | Menu de edição |

As teclas de linha e comentário seguem as referências de [linhas do Eclipse](https://help.eclipse.org/latest/topic/org.eclipse.platform.doc.user/tips/platform_tips.html), [exclusão no editor de texto](https://github.com/eclipse-platform/eclipse.platform.ui/blob/master/bundles/org.eclipse.ui.workbench.texteditor/plugin.xml#L600-L604), [JDT](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/reference/ref-keybindings.htm), [VS Code](https://code.visualstudio.com/docs/reference/default-keybindings), [edição do Notepad++](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/editing.md) e [teclas do menu do Notepad++](https://github.com/notepad-plus-plus/notepad-plus-plus/blob/master/PowerEditor/src/Parameters.cpp#L171-L196).

Para navegação e operações em lote, consulte as referências de cada editor.

- **Eclipse** reúne [pares de delimitadores](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/tips/jdt_tips.html), [blocos](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/reference/preferences/java/editor/ref-preferences-folding.htm), [seleções múltiplas](https://eclipse.dev/eclipse/news/4.22/platform.html), [próxima ocorrência](https://eclipse.dev/eclipse/news/4.24/platform.html) e [substituição](https://eclipse.dev/eclipse/news/4.33/platform.html).
- **VS Code** documenta [seleção em coluna, múltiplos cursores, busca e recuo](https://code.visualstudio.com/docs/editing/codebasics) e [conversão de caixa](https://code.visualstudio.com/updates/v1_8).
- **Notepad++** descreve [busca, substituição e seleção entre delimitadores](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/searching.md) e [recolhimento de blocos](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/views.md).

## Seleção direta de escopo

O [Eclipse](https://help.eclipse.org/latest/topic/org.eclipse.jdt.doc.user/reference/ref-menu-edit.htm) amplia a seleção até o elemento sintático envolvente e permite restaurá-la. O [VS Code](https://code.visualstudio.com/docs/reference/default-keybindings) amplia e reduz com Alt+Shift+→/←. O [Notepad++](https://github.com/notepad-plus-plus/npp-usermanual/blob/master/content/docs/searching.md) permite selecionar um par de delimitadores a partir de uma extremidade. O MadEditor seleciona diretamente o ramo que contém o cursor.

```java
void enviar(Pedido pedido) {
    if (pedido.valido()) {
        fila.adicionar(pedido);
    } else {
        registrarErro(pedido);
    }
}
```

Partindo do argumento `pedido` em `fila.adicionar(pedido)`, o comando **Ampliar escopo** segue esta ordem.

1. Selecionar o ramo de `if` desde o cabeçalho até a chave que antecede `else`. Ignorar o argumento, os parênteses e a chamada. Dentro do `else`, começar pelo próprio `else`.
2. Selecionar o conjunto `if/else`. Se houver só um ramo, pular a seleção repetida.
3. Subir ao método `enviar` e, se houver, à classe. No limite, manter a seleção.
4. **Reduzir escopo** percorre a sequência inversa até a seleção ou o cursor original, sem desfazer texto nem marcar o arquivo como alterado.

O [comando de escopo](../../resources/js/documents/editorScopes.ts) usa a árvore sintática do rascunho e compartilha a [delimitação de ramos](../../resources/js/documents/analysis/codeBodies.ts) com o leitor. Assim a seleção funciona mesmo antes de o painel Estrutura atualizar. Em Java e PHP, chaves em comentários e literais não criam blocos. Em Python, a seleção segue o corpo indentado, inclusive em `elif`. O comando mantém a seleção quando a análise não identifica outro escopo confiável. Ctrl+I continua disponível para expressões menores.

## Ordem de entrega

### 1. Linhas, recuo e escopo · implementada

O [cadastro de comandos](../../resources/js/documents/editorCommands.ts) alimenta o menu e os atalhos. Os perfis trocam as combinações de seleção e duplicação e têm precedência sobre o mapa do CodeMirror. Ao atingir o limite da seleção, o atalho é consumido para impedir que uma segunda ação duplique o código. O perfil é uma preferência do navegador. O [recuo](../../resources/js/documents/editorIndentation.ts) pertence à aba e pode ser aplicado explicitamente ao arquivo.

Os [comandos de linha](../../resources/js/documents/editorLines.ts) mantêm os terminadores em suas posições ao mover blocos. Duplicar copia as quebras internas e cada operação pode ser desfeita em um passo. A [restauração das quebras](../../resources/js/documents/editorLineEndings.ts) conserva também a sequência anterior de um arquivo misto quando a operação inversa poderia inferir outro terminador.

> [!IMPORTANT]
> Mover a primeira linha de `A\r\nB\nC` para baixo e desfazer deve retirar o indicador de alterações e restaurar os bytes originais. Se uma nova linha vazia aproximar CR isolado de LF isolado, o segundo passa a CRLF para que a reabertura preserve as duas quebras. Os [testes de linhas](../../tests/Unit/editorLines.test.mjs) e de [navegador](../../tests/Browser/editorCommands.mjs) cobrem esses limites.

Uma extensão possível é selecionar elementos HTML/XML e seções de Markdown pela hierarquia do documento.

### 2. Alterações em lote · implementada

A [barra de busca](../../resources/js/documents/EditorFind.vue) mantém os intervalos da seleção original separados da ocorrência ativa. A [consulta](../../resources/js/documents/editorSearch.ts) usa o texto original da aba, devolve posições normalizadas do CodeMirror e preserva as quebras de cada captura. Um worker isolado permite cancelar expressões demoradas e descartar respostas de buscas anteriores. A busca de leitura continua disponível em arquivos paginados.

As [substituições](../../resources/js/documents/editorReplacements.ts) e as [transformações de texto](../../resources/js/documents/editorBatch.ts) isolam o histórico de cada operação. Os [comandos de seleção](../../resources/js/documents/editorSelections.ts) preservam a seleção principal. Os comandos de linha agrupam blocos sobrepostos para evitar repetir a mesma ação. Consulte o [guia de uso](mad-editor.md#buscar-e-substituir) e os [testes de navegador](../../tests/Browser/editorBatch.mjs).

### 3. Apoio à escrita e revisão

- Oferecer fechamento de pares e aspas, envolver seleção, modelos de código e sugestões locais de palavras por linguagem.
- Permitir marcar linhas, voltar à última edição, dividir a visualização e comparar o rascunho com a versão carregada antes de salvar. No conflito externo, identificar a versão do disco separadamente.
- Avaliar a formatação explícita de um trecho com prévia. Manter o modo **Formatado** da leitura independente da gravação.

**Aceite** — revisar o que mudou sem escrever no arquivo, preservar o cursor ao mudar de aba e exigir gravação explícita. As duas vistas de um arquivo devem compartilhar rascunho e histórico.
