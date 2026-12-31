# Leitura de documentos do projeto

> [!NOTE]
> O [MadEditor](documentos/mad-editor.md) reúne os leitores em abas de uma única janela. Os arquivos abrem em **leitura**. Para escrever em texto, código-fonte ou Markdown UTF-8, escolha [**Editar**](documentos/mad-editor.md#editar-e-salvar). Use [**Novo arquivo** e **Salvar como**](documentos/mad-editor.md#criar-um-arquivo-ou-salvar-como) para começar um texto ou gravar uma cópia no projeto. O caderno com a abelha abre a janela ou recupera a aba ativa.

Em [Arquivos do projeto](navegacao.md#arquivos-do-projeto), dê dois cliques ou toques no arquivo, pressione Enter com a linha em foco ou use o botão **Abrir** à direita. Um clique simples continua selecionando o item. O menu de contexto abre somente o arquivo indicado, inclusive com vários itens selecionados.

![Markdown com o painel de arquivos fixado no desktop](documentos/desktop-light.png)

## Retomar a leitura

O painel fixado permanece ao lado do documento. O painel sobreposto se recolhe. No celular, abra de novo **Ferramentas → Arquivos do projeto** para retomar a pasta, a busca e a seleção.

Cada caminho abre uma única aba. Por exemplo, `README.md` e `docs/README.md` podem ficar abertos ao mesmo tempo. Use a faixa de abas ou **Listar abas** para buscar por arquivo ou pasta. Alternar ou minimizar preserva a leitura. **Voltar** recupera a aba anterior ainda aberta antes de mudar de janela.

> [!IMPORTANT]
> **Atualizar** consulta novamente o arquivo ativo. Se a atualização falhar, a aba avisa e conserva o conteúdo anterior. **Baixar** solicita o arquivo que está no servidor naquele momento. Ao mover ou renomear pelo explorador da IDE, as abas acompanham o novo caminho. Em caso de exclusão, conflito ou formato incompatível, a aba sinaliza o problema e bloqueia novas leituras. Feche essa aba e use o explorador para abrir o arquivo desejado.

O X de uma aba encerra aquela leitura. O editor pede confirmação para os arquivos com alterações pendentes. O X da janela libera os leitores e guarda na memória os caminhos, a ordem e a seleção. Reabrir carrega a aba ativa e as demais sob demanda. Fechar, remover ou trocar de projeto, alterar a pasta cadastrada ou recarregar a aplicação descarta essa lista. A edição usa a fonte original e exige gravação explícita. Abrir o arquivo não o anexa ao Chat.

## Formatos

O [registro compartilhado](../resources/document-formats.json) combina extensões, nomes convencionais e padrões como `Dockerfile.dev` e `app.log.1`. Consulte o [inventário e o andamento das três fases](documentos/plano-de-visualizacao.md#fases-de-leitura).

**Texto** abre diretamente código, configurações, dados e logs. Experimente `app.ts`, `composer.json`, `.gitignore`, `Dockerfile` ou um arquivo Java, Python, PHP, SQL ou CSV. A janela oferece [modos de leitura e estrutura](#modos-e-estrutura) conforme a linguagem e o tamanho. Nenhum arquivo é executado.

Os [57 sufixos de texto identificados na auditoria](documentos/lacunas-de-leitura.md) também abrem com duplo clique, inclusive em maiúsculas. Por exemplo, `modelo.in`, `painel.COMPONENT`, `servico.example` e `comando.1` abrem em modo de leitura. O servidor continua validando o conteúdo e bloqueando nomes sensíveis como `.env.example`.

**Detecção pelo conteúdo** atende aos arquivos sem extensão e a [77 sufixos do inventário](documentos/lacunas-de-leitura.md). São os sete de conteúdo misto (`.dat`, `.model`, `.body`, `.cache`, `.pth`, `.nib` e `.tmp`) e os 70 com indícios de conteúdo binário, como `.sav`, `.bak` e `.uniqueid46`. Nomes convencionais como `README` e `.gitignore` mantêm o leitor de texto. Um ponto inicial em `.avulso` não impede a detecção.

Dê dois cliques em `relatorio` ou `copia.bak` para abrir o leitor identificado pelos bytes. O MadEditor reconhece texto, PDF, imagens, mídia e fontes compatíveis, o catálogo de SQLite e o índice de pacotes ZIP. Arquivos vazios abrem no leitor de texto. **Atualizar** repete a detecção na mesma aba.

Se a validação falhar ou o formato for desconhecido, a aba mostra os bytes em hexadecimal. Um aviso indica quando o formato identificado excedeu os limites de leitura. Para escolher outra codificação de texto, abra o menu do arquivo e use **Abrir como texto**. O menu também oferece **Abrir em hexadecimal** e **Abrir** para retomar a detecção.

Para uma extensão desconhecida, clique com o botão direito ou mantenha o toque e escolha **Abrir como texto**. O servidor verifica o conteúdo. A opção fica indisponível para binários conhecidos e nomes reservados, como `.env`, chaves privadas e cofres. Essa triagem por nome não detecta segredos dentro de arquivos comuns.

**Markdown** (`.md`, `.markdown` e `.mdown`) começa em **Visualização** quando cabe no limite de interpretação. Use **Raw** para conferir a origem sem fazer outro pedido. A interpretação inclui tabelas, listas de tarefas, trechos de código, citações e os cinco alertas do GitHub. As caixas de tarefa são apenas indicadores. O HTML escrito no arquivo aparece como texto.

O leitor resolve referências a partir da pasta do documento. Um vínculo como `[Formatos](#formatos)` leva à seção desta aba. `[Arquivos](navegacao.md#arquivos-do-projeto)` abre o guia na seção indicada, reutilizando a aba se ela já existir. Imagens como `![Menu](conhecimento/menu.png)` são solicitadas quando se aproximam da área de leitura. A imagem indisponível deixa visível a descrição alternativa. Imagens externas e links para a internet ficam como texto.

**PDF** começa ajustado à largura da janela. Role pelas páginas, use **Anterior** e **Próxima** ou informe o número da página e pressione Enter. Acima de 10 mil páginas, o PDF.js exibe uma página de cada vez. Os controles de zoom permitem ampliar e reduzir. A seleção de texto depende do conteúdo e das permissões do PDF. A janela não executa scripts, edita anotações ou preenche formulários. PDFs que exigem senha podem ser baixados para consulta em outro leitor.

No [tema claro](documentos/desktop-pdf.png), o fundo atrás das páginas é mais claro que a área de trabalho. A sombra curta das folhas mantém visível o limite inferior da janela junto à barra de rolagem.

## Imagens, mídia, pacotes e binários

| Leitor | O que é possível consultar |
| --- | --- |
| PNG, JPG, JPEG, GIF, WebP, BMP e ICO | Dimensões, zoom, tamanho original e ajuste à área disponível. O navegador escolhe a representação do ícone. |
| SVG | Além de **Raw** e **Formatado**, use **Visualização** para ver o desenho isolado como imagem. A [reconstrução estática](../resources/js/documents/staticSvg.ts) admite formas, texto, atributos de desenho e gradientes locais. Scripts, animação, folhas de estilo, referências externas e `use` ficam de fora. O resultado pode diferir do original. |
| TTF, OTF, WOFF e WOFF2 | Digite uma amostra e ajuste o tamanho da fonte. A amostra é local e descartada ao fechar. |
| WAV, OGG, Opus, MP3, WebM e MP4 | Use os controles do navegador. O arquivo precisa de um codec compatível. A reprodução exige ação do usuário e pausa ao ocultar a aba. |
| ZIP, JAR, WAR, APK, DOCX, PPTX, ODT e outros contêineres ZIP | Consulte o índice, pastas, entradas protegidas e tamanhos. O leitor não extrai os itens. Em documentos empacotados, a prévia mostra as partes do pacote, sem compor o documento. |
| XLSX e XLSM | Selecione a aba para ver os valores salvos, endereços de colunas e números das linhas. Datas podem aparecer como números. Fórmulas sem valor armazenado ficam sem resultado. O leitor ignora estilos e macros. |
| SQLite, SQLite3, DB e DB3 | Expanda uma tabela, índice, visão ou gatilho para consultar a definição SQL. O leitor consulta o catálogo de uma cópia temporária, sem acessar registros das tabelas. |
| Outros binários reconhecidos, incluindo PYC, XSB e CLASS | A [inspeção hexadecimal](documentos/desktop-hexadecimal.png) mostra posições, bytes e caracteres ASCII. Um ponto médio representa um byte sem símbolo imprimível. Informe uma posição a partir de zero, como `65` ou `0x41`, e pressione Enter. |

Nos pacotes, planilhas e catálogos, **Filtrar nesta página** busca apenas nos registros carregados. Para consultar outra página ou aba, use os controles acima dos dados. **Atualizar** reinicia a paginação.

> [!TIP]
> Use **Hexadecimal** na barra dos leitores binários, inclusive quando o formato divergir ou exceder o limite. Para arquivos desconhecidos, textos e PDFs, escolha **Abrir em hexadecimal** no menu do arquivo. Para voltar ao leitor original, use **Abrir** ou **Abrir como texto**. A aba do mesmo caminho é reutilizada. As restrições a nomes sensíveis valem em todos os modos.

Consulte as [lacunas de leitura do MadEditor](documentos/lacunas-de-leitura.md) para identificar formatos com abertura manual, bloqueios e limites por extensão. O [relatório da fase 3](documentos/cobertura.md) preserva a comparação com o inventário original.

## Modos e estrutura

**Raw** mostra a fonte original. **Formatado** organiza recuos, espaços e quebras em memória. **Visualização** apresenta o documento interpretado. A barra oferece apenas os modos disponíveis. Alterne entre eles para acompanhar o mesmo elemento ou o trecho de origem mais próximo, sem reler o arquivo.

| Arquivo | Abertura e recursos |
| --- | --- |
| Texto simples, logs e demais formatos sem análise | **Raw**. Use a busca e a numeração para percorrer a fonte. |
| JavaScript, TypeScript, JSX, TSX, Java, PHP, Python, C, C++ e Rust | **Formatado**. Navegue por classes, funções, métodos e ramos de condições. Python conserva a indentação e as quebras significativas. |
| CSS, XML, XSD e SVG | **Formatado**. Consulte regras, tags, tipos e propriedades. XML preserva texto misto, CDATA e `xml:space="preserve"`. Em SVG válido, **Visualização** mostra a imagem estática. |
| HTML e HTM | **Formatado** com as tags. **Visualização** mostra uma página estática isolada, com os links em texto e a descrição das imagens. |
| JSON, JSON Schema, JSONL e NDJSON | **Formatado**. Percorra objetos, listas, propriedades e registros. A ordem dos campos e a escrita dos valores são preservadas. Notebooks `.ipynb` abrem como JSON. |
| Markdown | **Visualização**. Navegue pelos títulos também em **Raw**, inclusive quando há títulos repetidos. |
| CSV, TSV e PSV | **Visualização** em tabela com linhas numeradas. Com apenas uma coluna, a janela começa em **Raw**. O leitor trata fórmulas como texto. Use **Raw** para conferir delimitadores, aspas e quebras internas. |
| YAML, TOML, INI, CFG, Properties, Vue e Blade | **Raw** com realce. YAML permite navegar por chaves. Nos arquivos de configuração, a árvore lista as seções identificadas entre colchetes. |

Quando houver destinos, abra **Estrutura**. Clique em um item ou use as setas e Enter para destacar o trecho. As setas esquerda e direita recolhem e expandem ramos da árvore. Acima de 12 itens, **Filtrar estrutura** mantém visíveis os resultados e seus ancestrais. Em janelas estreitas, o painel se fecha ao escolher o destino.

Nos modos de fonte, use a seta na margem para recolher um bloco. Se vários blocos começam na mesma linha, use o seletor **⋯** para escolher um deles. Clique nas reticências dentro do texto para reabrir o trecho. **Recolher blocos** e **Expandir blocos** afetam a fonte inteira. A busca e a navegação abrem os blocos necessários para mostrar o destino.

![Código formatado e painel Estrutura no desktop](documentos/desktop-estrutura.png)

## Texto e Raw

Os controles de texto também ficam disponíveis em **Formatado**. A busca e a numeração seguem a fonte exibida. Para conferir um número de linha informado por outra ferramenta, escolha **Raw**.

![Busca com numeração e caracteres ocultos no tema escuro](documentos/desktop-texto.png)

| Controle | Como usar |
| --- | --- |
| **Buscar no texto** · Ctrl+F ou ⌘F | Digite um trecho literal. A busca ignora maiúsculas e minúsculas. Enter avança e Shift+Enter volta. Em arquivos grandes, o contador é do trecho visível e as setas pesquisam além dele. |
| **Ir para linha** · Ctrl+G ou ⌘G | Digite o número da linha no modo atual, a partir de 1, e pressione Enter. A linha fica destacada. Esc fecha a barra de navegação. |
| **Números de linha** e **Quebrar linhas** | A numeração aparece na margem. A quebra visual ajusta a largura sem renumerar as linhas. |
| **¶ Mostrar caracteres ocultos** | Exibe espaços (`·`), tabulações (`→`), fins de linha (`¶LF`, `¶CRLF`, `¶CR`), espaços não separáveis (`°`) e de largura zero (`┆`). Em **Formatado**, destaca recuos gerados e marca quebras acrescentadas com `↵`. Começa desativado, mantém a escolha ao minimizar e fica oculto na prévia. |

Selecione parte do texto ou, com a área de leitura em foco, use Ctrl+A ou ⌘A para selecionar o trecho inteiro. A cópia inclui os blocos recolhidos dentro da seleção. Em **Raw**, mantém espaços finais, tabulações e os fins de linha originais. Em **Formatado**, inclui a formatação exibida. Os números e sinais ficam fora da seleção, da busca e do download. Uma quebra visual não recebe ¶.

### Arquivos grandes e codificação

Acima do limite de leitura integral, a janela exibe o intervalo atual e os comandos **Início do arquivo**, **Trecho anterior**, **Próximo trecho** e **Fim do arquivo**. Um Markdown grande abre em texto, sem interpretar seções incompletas. Para conferir um log, vá direto ao fim. Nesse acesso direto, **Linhas do trecho** indica numeração local. **Ir para linha** sempre conta desde o início do arquivo. A busca e o salto podem percorrer vários trechos. Use **Cancelar leitura** para manter o trecho que estava aberto.

A janela reconhece UTF-8 e a marca de ordem de bytes (BOM) de UTF-8, UTF-16 e UTF-32. O BOM prevalece. Para textos ambíguos, selecione a codificação no aviso ou no rodapé. A escolha entre UTF-8, Windows-1252, ISO-8859-1, UTF-16LE e UTF-16BE reabre o arquivo desde o início sem convertê-lo no disco.

## Contrato de leitura

A aplicação envia `POST /api/projects/{project}/files/preview` com a sessão, o token CSRF e JSON. Para ler este guia com o monorepo como projeto, envie `{"path":"aplicacao/docs","name":"documentos.md"}`. Use `path` vazio para a raiz. A resposta é privada e não deve ser armazenada em cache.

| Arquivo | Resposta | Limite padrão | Configuração em bytes |
| --- | --- | ---: | --- |
| Texto, inclusive abertura manual | JSON com `kind: "text"` e `text` | 2 MiB | `MH_PREVIEW_TEXT_BYTES` |
| `.md`, `.markdown`, `.mdown` | JSON com `kind: "markdown"`, `text` e `html` | 1 MiB | `MH_PREVIEW_MARKDOWN_BYTES` |
| `.pdf` | Bytes `application/pdf` | 50 MiB | `MH_PREVIEW_PDF_BYTES` |
| Imagem, inclusive referências Markdown permitidas | Bytes da imagem com o tipo verificado | 5 MiB | `MH_PREVIEW_IMAGE_BYTES` |
| Fonte | Bytes da fonte | 5 MiB | `MH_PREVIEW_FONT_BYTES` |
| Áudio ou vídeo | Bytes da mídia | 50 MiB | `MH_PREVIEW_MEDIA_BYTES` |
| Pacote ou planilha | JSON com `kind` igual a `archive` ou `spreadsheet` | 128 MiB, 100 registros por página | Limite interno |
| Catálogo | JSON com `kind: "sqlite"` e `entries` | 128 MiB, 50 objetos por página | Limite interno |
| Hexadecimal | JSON com `kind: "binary"`, `offset`, `size`, `limit` e `bytes` em hexadecimal | 4 KiB por página | Limite interno |

O [serviço de leitura](../app/Project/Service/ProjectFilePreview.php) verifica a pasta e o arquivo regular pelo mesmo acesso usado para compartilhamento. A API rejeita caminhos ou posições inválidas (422), arquivos indisponíveis (404), excesso de tamanho sem paginação (413) e tipos incompatíveis (415). O código `encoding` em uma resposta 415 permite repetir a leitura enviando `encoding` em minúsculas. Os limites de leitura são independentes de download e anexos do Chat.

Para os sufixos do grupo `auto` e os nomes sem extensão que não tenham leitor próprio, a primeira requisição usa `paged: true` sem forçar texto ou bytes. Após validar acesso, bloqueios e nomes convencionais, o servidor examina até 16 bytes iniciais e delega a validação ao leitor correspondente. A mesma resposta identifica o leitor por `Content-Type` ou pelo campo JSON `kind`. Pacotes ZIP sem uma extensão de planilha abrem no índice. Na abertura automática, uma recusa por conteúdo (415) ou por limite com paginação habilitada (413) pode retornar a primeira página hexadecimal com o código original em `X-Preview-Fallback`. Essa alternativa não se aplica a nomes bloqueados, pedidos explícitos, erros de acesso ou continuações de leitura.

Uma página seguinte de bytes usa `asHex: true` e a versão recebida. A edição do texto integral detectado exige a mesma revisão das demais leituras editáveis. O cliente envia `asText: true` ao salvar ou criar um texto com sufixo misto.

Para texto e Markdown a interface acrescenta `paged: true` e recebe a codificação efetiva em `encoding`. **Abrir como texto** envia também `asText: true`. O [leitor de trechos](../app/Project/Service/ProjectTextPreview.php) verifica os bytes e devolve texto em UTF-8. Acima do limite integral, devolve `kind: "text"` com `page` contendo `start`, `end` exclusivo, `size` em bytes do original e `version`. O trecho padrão tem até 256 KiB, com ajuste para preservar caracteres e pares CRLF.

Para avançar, envie `offset` igual a `end`. Para voltar, envie `before` igual a `start`. Para o fim, use `before` igual a `size`. Repita `version` nas leituras seguintes. Mudanças detectadas geram 409 e a janela preserva o trecho até **Atualizar**. A versão combina metadados com amostras do início, meio e fim. Uma reescrita fora das amostras que preserve os metadados pode passar despercebida.

O [conversor GFM](../app/Project/Service/ProjectMarkdownRenderer.php) entrega referências locais sem carregar URLs. O navegador aceita apenas destinos suportados dentro do projeto e consulta cada recurso pela API autenticada. O PDF.js e seu worker são distribuídos com a aplicação e carregados ao abrir um PDF. O leitor desenha as páginas sob demanda e limita o número de páginas em memória.

### Limites e paginação dos binários

Para pacotes, planilhas, catálogos e bytes, a primeira requisição envia `paged: true`. Nas demais, repita o valor de `X-Preview-Version` no campo `version`. O [controle de versão](../app/Project/Service/ProjectBinaryPreview.php) verifica a identidade por amostragem antes e depois da leitura. A posição `offset` conta registros ou bytes desde zero. A primeira aba é `sheet: 0`. Para pedir diretamente os bytes, use `asHex: true` sem opções de texto ou de aba.

- O [leitor de mídia](../app/Project/Service/ProjectMediaPreview.php) verifica a assinatura e impõe limites de 24 milhões de pixels e 16.384 por eixo nas imagens, 128 representações no ICO e 20 MiB de expansão declarada nas fontes web. A decodificação final depende do navegador.
- O [índice ZIP](../app/Project/Service/ProjectPackagePreview.php) admite até 25 mil entradas e 8 MiB de diretório central em volume único, sem ZIP64. Nomes de entrada são texto. A prévia não segue links.
- O [leitor de planilha](../app/Project/Service/ProjectSpreadsheetPreview.php) verifica o XML em fluxo e rejeita DTD e entidades personalizadas. Admite até 256 abas, 256 colunas ocupadas por página, 100 mil strings compartilhadas e 1 MiB de valores por página. Limita o XML a 40 MiB por aba, 12 MiB por outra parte e 48 MiB por requisição, com orçamento de quatro segundos por pacote.
- O [catálogo SQLite](../app/Project/Service/ProjectSqlitePreview.php) rejeita bancos com WAL ou journal não vazio. A cópia abre em somente leitura e é removida ao final. A definição mostra até 4.096 caracteres por objeto. O esquema pode conter literais e valores padrão.

### Limites da análise

Os limites de leitura do servidor são medidos em bytes. Depois da leitura integral, a [análise no navegador](../resources/js/documents/analysis/readAnalysis.ts) usa um Web Worker com prazo de 6 segundos para fontes de até 524.288 unidades de código UTF-16. O [seletor de linguagem](../resources/js/documents/analysis/language.ts) determina qual análise aplicar.

- A [análise](../resources/js/documents/analysis/analyze.ts) admite até 4.000 itens de estrutura, 60.000 intervalos de realce e 60.000 ajustes de espaços e quebras. Os formatadores limitam a profundidade a 100 e o [texto formatado](../resources/js/documents/analysis/layout.ts) a 2.097.152 unidades UTF-16.
- A [prévia de tabela](../resources/js/documents/analysis/data.ts) admite até 4.000 registros, 256 colunas e 20.000 células. O CSV usa vírgula ou ponto e vírgula conforme a primeira linha.
- A [prévia HTML](../resources/js/documents/HtmlPreview.vue) usa um quadro isolado com política de conteúdo restrita. A [lista de elementos permitidos](../resources/js/documents/analysis/staticHtml.ts) exclui scripts, estilos da página, formulários, frames e redirecionamentos. A prévia não busca recursos locais nem externos. XML com DTD ou entidades personalizadas permanece em **Raw**.

Arquivos paginados ficam em **Raw**. Se a análise falhar ou exceder um limite, a janela preserva o original e informa a limitação. A visualização de Markdown e seus títulos vêm do servidor e independem do realce local. Acima de 4.000 títulos, o Markdown fica sem árvore.

### Adicionar formatos

Para adicionar uma extensão de texto, atualize o [registro compartilhado](../resources/document-formats.json) e os exemplos de teste. Se a extensão usar uma linguagem já analisada, inclua-a no seletor. Novos tipos de resposta exigem atualizar o [cliente](../resources/js/documents/documentFormats.ts), o contrato do servidor e o [conteúdo da aba](../resources/js/documents/DocumentWindow.vue). O identificador de cada aba permanece estável ao trocar o formato ou renomear o arquivo.

O nome do arquivo determina o [ícone do explorador, da aba e da lista de abas](iconografia.md#tipos-de-arquivo). O cabeçalho e a barra de tarefas usam o caderno do MadEditor. Por exemplo, `requirements.txt` e `notas.txt` usam o mesmo leitor e conservam os símbolos de dependências e de texto simples, respectivamente.

## Capturas de validação

Os cenários usam documentos e código de exemplo. Em `aplicacao/`, após `npm run build`, execute `node --test --test-name-pattern="^Documentos|^Texto original|^Estrutura|^Inspeção|^Banco SQLite" tests/Browser/workspace.test.mjs` com a variável de ambiente `MH_CAPTURE_DOCUMENTS=1` para renovar as capturas.

| Leitura | Celular · 390 × 844 | Tablet · 768 × 1024 | Desktop · 1440 × 900 |
| --- | --- | --- | --- |
| Markdown claro | [Celular](documentos/celular-light.png) | [Tablet](documentos/tablet-light.png) | [Desktop](documentos/desktop-light.png) |
| Markdown escuro | [Celular](documentos/celular-dark.png) | [Tablet](documentos/tablet-dark.png) | [Desktop](documentos/desktop-dark.png) |
| Raw com números | [Celular](documentos/celular-raw.png) | [Tablet](documentos/tablet-raw.png) | [Desktop](documentos/desktop-raw.png) |
| Código com busca e ¶ | [Celular](documentos/celular-texto.png) | [Tablet](documentos/tablet-texto.png) | [Desktop](documentos/desktop-texto.png) |
| Código formatado e Estrutura | [Celular](documentos/celular-estrutura.png) | — | [Desktop](documentos/desktop-estrutura.png) |
| PDF | [Celular](documentos/celular-pdf.png) | [Tablet](documentos/tablet-pdf.png) | [Desktop](documentos/desktop-pdf.png) |
| Hexadecimal | — | — | [Desktop](documentos/desktop-hexadecimal.png) |
| Catálogo SQLite | [Celular](documentos/mobile-sqlite.png) | — | — |
