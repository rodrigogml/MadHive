# MadEditor · evolução da edição de texto

As três fases estão disponíveis no [guia de edição do MadEditor](mad-editor.md#atalhos-de-edição-no-windows).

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

### 3. Apoio à escrita e revisão · implementada

#### 3.1. Assistência à escrita

O [provedor de sugestões](../../resources/js/documents/editorWriting.ts) combina símbolos da árvore sintática próxima, palavras em memória e o [catálogo por linguagem](../../resources/js/documents/editorWritingCatalog.ts). A busca considera até 256 sugestões e reconhece símbolos até 16.384 posições de cada lado do cursor. A consulta a outras abas em edição exige ativação. Apenas as [preferências](../../resources/js/documents/editorWritingPreferences.ts) vão para o armazenamento do navegador. As [regras de pares](../../resources/js/documents/editorWritingPairs.ts) identificam fechamentos gerados pela própria vista.

#### 3.2. Navegação

Os [marcadores e a última edição](../../resources/js/documents/editorNavigation.ts) acompanham o documento. Cada vista mantém até 100 posições em cada sentido do seu histórico de navegação. O deslocamento de uma linha por comando carrega o marcador com ela. O histórico de texto recebe os efeitos necessários para desfazer a mudança.

#### 3.3. Divisão da edição

O [editor](../../resources/js/documents/SourceEditor.vue) cria a segunda vista sob demanda. A [sincronização](../../resources/js/documents/editorSplit.ts) repassa mudanças, terminadores e posições compartilhadas sem reaplicar filtros de digitação. Só a primeira vista mantém o histórico de texto e comunica as mudanças ao rascunho. Trocar a orientação mantém as duas instâncias. Fechar a divisão mantém a seleção da vista ativa.

#### 3.4. Revisão e formatação

A [comparação](../../resources/js/documents/editorDiff.ts) distingue inclusive linhas com o mesmo texto e terminadores diferentes. Um worker compara as linhas com prazo de seis segundos. Trechos muito grandes podem ser agrupados. A janela mostra até 16 trechos juntos quando somam até 100 linhas modificadas. Acima desse limite, exibe um trecho por vez em páginas de até 100 linhas por lado.

A [prévia de formatação](../../resources/js/documents/editorFormatting.ts) aproveita a análise de todo o arquivo. Aplica só as trocas de espaços e quebras contidas nas faixas escolhidas. Preserva cada quebra existente reaproveitada e segue o terminador local ao inserir linhas. A prévia é descartada quando o rascunho muda.

> [!IMPORTANT]
> Um conflito de versão não atualiza a base automaticamente. A [sessão de edição](../../resources/js/documents/TextEditing.vue) consulta o disco sob demanda e mantém o rascunho se a sessão expirar. Somente **Adotar disco como base** aceita a versão consultada para a próxima gravação. O servidor volta a validá-la ao salvar.

Consulte os [cenários de navegador](../../tests/Browser/editorAssistance.mjs) e o [guia de revisão](mad-editor.md#revisar-alterações).
