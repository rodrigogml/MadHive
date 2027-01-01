# Iconografia

Em **Sistema → Conhecimento → Padrões de interface → Iconografia**, consulte os ícones adotados pelo MadHive. A janela está disponível sem selecionar um projeto. Cada ficha explica a finalidade do ícone, apresenta exemplos, descreve quando evitar o uso e identifica o SVG correspondente.

![Catálogo de ícones no celular, tablet e desktop](conhecimento/iconografia.png)

## Escolher o significado

- **Uso geral** agrupa os significados reutilizáveis pela função que exercem. Em **Janelas e painéis** ficam alternar, minimizar, fechar e fixar painéis nas laterais. Um ícone criado no MadHive pode ser de uso geral, como o de alternância entre janelas.
- **Módulos do MadHive** reúne primeiro as identidades dos módulos e serviços. A seguir, cada seção agrupa os conceitos e comandos próprios de um módulo. O filtro por módulo reúne sua identificação e seus usos internos, mesmo quando existe somente a identificação.

![Identidades e significados próprios do MadHive](conhecimento/iconografia-modulos.png)

O significado determina a seção. A biblioteca que forneceu o desenho e o lugar da tela onde ele aparece são informações independentes.

| SVG | Significados distintos | Como escolher |
| --- | --- | --- |
| `Terminal` | `platform-terminal` e `executor` | O primeiro indica a plataforma de uso da aplicação. O segundo identifica o módulo que configura a execução dos especialistas. |
| `Monitor` | `platform-desktop` e `system` | Desktop no Briefing ou preferência automática de tema. |

### Identidades e ações

![Cartão com célula de colmeia, avião de papel e pasta com seta](conhecimento/icones-aplicados.png)

- **[Cartões de definição](conhecimento/inicio.png)** usa o cartão com uma célula de colmeia ([opção 06](conhecimento/opcoes-cartoes.svg)). O menu, o título e os seletores de janelas usam `definition-cards`. Cada cartão na árvore, na lista e nos resultados de busca usa `definition-entry` com o mesmo desenho. As dimensões mantêm o ícone `FolderTree` e os grupos usam pastas.
- **[Entrar na pasta](conhecimento/entrar-pasta.png)** usa `enter-folder`, uma pasta com seta interna. O ícone à esquerda do nome indica que a linha abre a subpasta. A confirmação do destino continua no botão **Escolher esta pasta**.
- **[Enviar mensagem](conhecimento/enviar-mensagem.png)** usa o avião de papel `send` no botão de envio da conversa. O atalho **Enter** mantém a mesma ação.
- **[MadEditor](documentos/mad-editor.svg)** usa o caderno com a abelha `mad-editor` no atalho lateral, na barra inferior, no cabeçalho e em **Janelas abertas**. O símbolo acompanha a janela ao alternar arquivos. Cada aba mantém o ícone de seu próprio tipo.
- No [leitor de texto](navegacao.md#abrir-um-documento), **¶ Mostrar caracteres ocultos** (`whitespace`) revela espaços, tabulações e fins de linha. **Ir para linha** (`go-to-line`) leva a uma linha específica. **Números de linha** (`line-numbers`) controla a numeração na margem.

### Modos de leitura

Cada modo tem uma ficha em **Uso geral → Arquivos e pastas**. O MadEditor apresenta as opções disponíveis para o conteúdo aberto.

| Modo | Identificador | Significado |
| --- | --- | --- |
| Visualização | `document-preview` | O olho mostra o resultado visual, como uma imagem SVG. No explorador, o mesmo desenho representa **Abrir documento** (`open-document`). |
| Formatado | `document-formatted` | A seta com linhas indica recuos e quebras gerados para leitura. O arquivo permanece intacto. |
| Raw | `document-raw` | Os sinais `</>` identificam o texto original, com seus espaços, tabulações e fins de linha. |
| Hexadecimal | `document-hex` | Os dígitos indicam a consulta dos bytes. Para identificar um arquivo binário na lista, use `binary-file`. |

### Edição e alterações não salvas

**Novo arquivo** (`new-document`) usa uma folha com o sinal de adição. Na barra de organização e no menu de uma pasta, o comando inicia um arquivo no destino escolhido. **Salvar como** (`save-document-as`) usa o disquete com o sinal de adição para gravar o conteúdo atual em outro arquivo.

Na faixa de abas do MadEditor, os disquetes sobrepostos de [**Salvar todos**](documentos/mad-editor.md#salvar-todos) (`save-all-documents`) ficam ao lado de **Novo arquivo**. O comando grava as alterações de todas as abas do projeto e mantém a edição aberta.

O [ponto vermelho](../resources/js/iconography/IconWithChanges.vue) no canto superior direito do ícone identifica alterações não salvas. Cada aba e cada item da lista de abas indica a situação do próprio arquivo. O atalho e a tarefa do MadEditor mantêm um único ponto enquanto houver alguma aba alterada.

Em **Janelas abertas**, o mesmo sinal identifica qualquer janela com alterações, inclusive Projetos e Executor. No celular, o botão da lista também indica se há alguma pendência. O nome acessível do botão ou da aba permanece estável. A descrição e a dica de tela informam **Alterações não salvas**.

Use `edit-document` para **Editar** e `cancel-edit` para **Cancelar edição**. **Desfazer** (`undo`) e **Refazer** (`redo`) percorrem o histórico da edição. **Salvar** (`save-document`) mantém a edição aberta.

O teclado de [**Comandos de edição**](documentos/mad-editor.md#atalhos-de-edição-no-windows) (`editor-commands`) abre a lista de ações, atalhos e preferências de recuo. Fica junto de **Refazer** na barra esquerda durante a edição.

[**Salvar e fechar**](../resources/js/iconography/SaveAndCloseIcon.vue) (`save-and-close`) reúne o disquete de **Salvar** e o X em círculo de **Cancelar edição**. O comando grava o conteúdo e volta à leitura na mesma aba. O espaço entre os dois desenhos é transparente para preservar o fundo do botão nos dois temas. Reserve `save`, a marca de verificação, para confirmar a gravação concluída.

### Plataforma e aparência

![Web e Ícones e controles no catálogo](conhecimento/icones-web-escala.png)

- **[Web](conhecimento/briefing-web.png)** usa o globo ([W1](conhecimento/opcoes-web.svg)) para identificar a plataforma de acesso pelo navegador. A árvore do Briefing utiliza `platform-web`.
- **[Ícones e controles](conhecimento/aparencia-escala.png)** usa os quadrados em duas escalas ([C1](conhecimento/opcoes-controles.svg)). Em Aparência, `interface` representa o ajuste conjunto do tamanho dos controles e dos ícones que os acompanham.

## Tipos de arquivo

Em **Uso geral → Tipos de arquivo**, consulte os 64 símbolos adotados na [opção B](conhecimento/opcoes-arquivos.png). Cada ficha mostra os nomes e as extensões associados, um exemplo e a origem do desenho.

O mesmo símbolo acompanha o arquivo na pasta, na busca, nas listas de confirmação, nos anexos do Chat, nas abas e na lista de arquivos abertos do MadEditor. O desenho identifica o tipo. A cor é herdada do elemento que exibe o ícone, conforme o tema e o estado de seleção.

![Os 64 tipos de arquivo no catálogo e a ficha de um componente Vue](conhecimento/tipos-de-arquivo.png)

Pesquise uma extensão com ponto para consultar o padrão exato. Por exemplo, `.ts` encontra TypeScript e `.tsv` encontra dados delimitados. Também é possível buscar nomes especiais, como `Dockerfile` ou `package-lock.json`. O [comparativo original](conhecimento/opcoes-arquivos.html) permite rever as três alternativas em diferentes escalas.

Para apresentar um arquivo, use `fileIconFor(nome)` com o nome sem a pasta. O [classificador](../resources/js/iconography/fileTypes.ts) consulta primeiro nomes completos, depois máscaras com um asterisco e por fim sufixos, do mais específico ao mais curto. Assim, `package.json` indica dependências, `ChatTest.php` indica teste automatizado e `login.blade.php` identifica um modelo Blade. Arquivos sem correspondência usam `unknown-file`. Pastas conservam o ícone `folder`.

> [!IMPORTANT]
> O catálogo identifica o arquivo pelo nome. O [registro de formatos](../resources/document-formats.json) define as opções de [leitura](documentos.md#contrato-de-leitura) de forma independente. Por exemplo, `package.json` conserva o ícone de dependências e abre como texto. Um SVG abre como código-fonte.

## Encontrar um ícone

Use **Ctrl+K** ou **⌘K** para buscar por ação, identificador, nome do componente, função, módulo ou exemplo. A busca ignora acentos e aceita termos em qualquer ordem. O texto de **Quando evitar** fica fora do índice para que os alertas de uso não gerem sugestões equivocadas.

Pesquise **terminal** e alterne entre as duas seções para comparar as fichas. O número na outra seção informa quantos resultados ela contém. Ao trocar, a busca é preservada e o filtro por função ou módulo é limpo. A pesquisa **remover imagem** em **Uso geral** leva a **Excluir**, associado a `delete` e ao SVG `Trash2`.

Em janelas estreitas, selecionar um ícone abre a [ficha](conhecimento/celular-ficha-icone.png) no espaço da galeria. **Voltar aos ícones** ou o gesto Voltar recupera a lista e os filtros. Em janelas largas a ficha acompanha a seleção à direita. Minimizar e alternar janelas preserva a consulta.

![Ficha do SVG próprio de procura de pasta em tema escuro](conhecimento/iconografia-escuro.png)

## Usar e ampliar o catálogo

O [catálogo corporativo](../../definitions/iconography/icons.json) associa cada intenção a um identificador estável. A representação gráfica pode mudar sem exigir que as telas adotem outro nome para a ação. Os [símbolos registrados](../resources/js/iconography/symbols.ts) incluem os componentes da Lucide usados no MadHive e os SVGs próprios da aplicação.

Para usar uma definição, resolva seu identificador no componente Vue. Por exemplo, em [Projetos](../resources/js/settings/ProjectsSettings.vue) o mesmo desenho atende à remoção de imagem e à de projeto.

```ts
import { iconFor } from '../iconography/symbols'

const DeleteIcon = iconFor('delete')
```

- Procure uma ação com o mesmo sentido antes de criar uma definição. Se o desenho já existir mas representar outro conceito, use uma definição separada. Conserve o nome acessível do comando no botão.
- Escolha um `id` único em inglês e preencha `title`, `use`, `avoid` e `examples`. Reserve `tone: "danger"` para ações de perigo.
- Para **Tipos de arquivo**, inclua o nome de exemplo em `examples` e os padrões em `patterns`. Cada padrão deve pertencer a uma única ficha. Use `currentColor` nos traços e omita `tone`. Registre desenhos próprios em [fileMarks.ts](../resources/js/iconography/fileMarks.ts).
- Em `scope: "general"`, informe a função em `category` e dê exemplos aplicáveis a outros produtos. Em `scope: "madhive"`, use o nome do módulo em `category`. Marque apenas a entrada que identifica o módulo com `identity: true`. Os comandos internos compartilham a categoria, cada um com seu próprio significado.
- Registre o componente em `symbols.ts` e informe seu nome em `symbol`. As categorias e os ícones aparecem na ordem da primeira ocorrência no arquivo. A origem dos SVGs locais é identificada pelo registro `local`.
- Execute `npm run build`, `node --test tests/Unit/iconography.test.mjs` e `npm run test:workspace` em `aplicacao/`. Confira a ficha nos dois temas.

> [!NOTE]
> A primeira versão é uma consulta aos SVGs do MadHive. O catálogo é incorporado à aplicação durante a compilação. Alterações no JSON exigem uma nova compilação. A janela não grava arquivos no projeto selecionado nem executa especialistas.
