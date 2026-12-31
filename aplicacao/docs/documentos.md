# Leitura de documentos do projeto

Em [Arquivos do projeto](navegacao.md#arquivos-do-projeto), dê dois cliques ou toques no arquivo, pressione Enter com a linha em foco ou use o botão **Abrir** à direita. Um clique simples continua selecionando o item. O menu de contexto abre somente o arquivo indicado, inclusive com vários itens selecionados.

![Markdown com o painel de arquivos fixado no desktop](documentos/desktop-light.png)

## Retomar a leitura

O painel fixado permanece ao lado do documento. O painel sobreposto se recolhe. No celular, abra de novo **Ferramentas → Arquivos do projeto** para retomar a pasta, a busca e a seleção.

Cada caminho abre uma única janela. Por exemplo, `README.md` e `docs/README.md` podem ficar abertos ao mesmo tempo. Use a barra de tarefas ou **Janelas abertas** para alternar entre eles. Minimizar preserva a posição, o modo de leitura e o zoom. **Voltar** segue o histórico de janelas da área de trabalho.

> [!IMPORTANT]
> A leitura fica na memória da aba. **Atualizar** consulta novamente o mesmo caminho. Se a atualização falhar, a janela avisa e conserva o conteúdo anterior. Se o arquivo mudar de nome ou de pasta, abra o novo caminho no explorador. **Baixar** solicita o arquivo que está no servidor naquele momento.

O X encerra só aquela leitura. Fechar, remover ou trocar o projeto, ou alterar sua pasta cadastrada, encerra também as leituras minimizadas desse projeto. Recarregar a aplicação descarta as janelas. O leitor não modifica arquivos nem anexa documentos ao Chat.

## Formatos

O [registro compartilhado](../resources/document-formats.json) reconhece 235 extensões de texto, 54 nomes convencionais e padrões como `Dockerfile.dev` e `app.log.1`. Consulte o [inventário e o andamento das três fases](documentos/plano-de-visualizacao.md#fases-de-leitura).

**Texto** abre diretamente código, configurações, dados e logs. Experimente `app.ts`, `composer.json`, `.gitignore`, `Dockerfile` ou um arquivo Java, Python, PHP, SQL ou CSV. HTML, XML, XSD, SVG e modelos de página aparecem como fonte literal. A janela não executa o arquivo nem busca seus recursos.

Para um nome desconhecido, inclusive sem extensão, clique com o botão direito ou mantenha o toque e escolha **Abrir como texto**. O servidor verifica o conteúdo. A opção fica indisponível para binários conhecidos e nomes reservados, como `.env`, chaves privadas e cofres. Essa triagem por nome não detecta segredos dentro de arquivos comuns.

**Markdown** (`.md`, `.markdown` e `.mdown`) começa em **Visualização** quando cabe no limite de interpretação. Use **Raw** para conferir a origem sem fazer outro pedido. A interpretação inclui tabelas, listas de tarefas, trechos de código, citações e os cinco alertas do GitHub. As caixas de tarefa são apenas indicadores. O HTML escrito no arquivo aparece como texto.

O leitor resolve referências a partir da pasta do documento. Um vínculo como `[Formatos](#formatos)` leva à seção desta janela. `[Arquivos](navegacao.md#arquivos-do-projeto)` abre o guia na seção indicada, reutilizando a janela se ela já existir. Imagens como `![Menu](conhecimento/menu.png)` são solicitadas quando se aproximam da área de leitura. A imagem indisponível deixa visível a descrição alternativa. Imagens externas e links para a internet ficam como texto.

**PDF** começa ajustado à largura da janela. Role pelas páginas, use **Anterior** e **Próxima** ou informe o número da página e pressione Enter. Acima de 10 mil páginas, o PDF.js exibe uma página de cada vez. Os controles de zoom permitem ampliar e reduzir. A seleção de texto depende do conteúdo e das permissões do PDF. A janela não executa scripts, edita anotações ou preenche formulários. PDFs que exigem senha podem ser baixados para consulta em outro leitor.

No [tema claro](documentos/desktop-pdf.png), o fundo atrás das páginas é mais claro que a área de trabalho. A sombra curta das folhas mantém visível o limite inferior da janela junto à barra de rolagem.

## Texto e Raw

![Busca com numeração e caracteres ocultos no tema escuro](documentos/desktop-texto.png)

| Controle | Como usar |
| --- | --- |
| **Buscar no texto** · Ctrl+F ou ⌘F | Digite um trecho literal. A busca ignora maiúsculas e minúsculas. Enter avança e Shift+Enter volta. Em arquivos grandes, o contador é do trecho visível e as setas pesquisam além dele. |
| **Ir para linha** · Ctrl+G ou ⌘G | Digite o número a partir de 1 e pressione Enter. A linha fica destacada. Esc fecha a barra de navegação. |
| **Números de linha** e **Quebrar linhas** | A quebra visual ajusta a largura. Continuações mantêm a numeração da origem. |
| **¶ Mostrar caracteres ocultos** | Exibe espaços (`·`), tabulações (`→`), fins de linha (`¶LF`, `¶CRLF`, `¶CR`), espaços não separáveis (`°`) e de largura zero (`┆`). Começa desativado e mantém a escolha ao minimizar. |

Selecione parte do texto ou, com a área de leitura em foco, use Ctrl+A ou ⌘A para selecionar o trecho inteiro. A cópia mantém espaços finais, tabulações e os fins de linha originais. Os números e sinais ficam em uma camada visual, fora da seleção, da busca e do download. Uma quebra visual não recebe ¶.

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
| PNG, JPEG, GIF e WebP referenciados no Markdown | Bytes da imagem com o tipo verificado | 5 MiB por imagem | `MH_PREVIEW_IMAGE_BYTES` |

O [serviço de leitura](../app/Project/Service/ProjectFilePreview.php) verifica a pasta e o arquivo regular pelo mesmo acesso usado para compartilhamento. A API rejeita caminhos ou posições inválidas (422), arquivos indisponíveis (404), excesso de tamanho sem paginação (413) e tipos incompatíveis (415). O código `encoding` em uma resposta 415 permite repetir a leitura enviando `encoding` em minúsculas. Os limites de leitura são independentes de download e anexos do Chat.

Para texto e Markdown a interface acrescenta `paged: true` e recebe a codificação efetiva em `encoding`. **Abrir como texto** envia também `asText: true`. O [leitor de trechos](../app/Project/Service/ProjectTextPreview.php) verifica os bytes e devolve texto em UTF-8. Acima do limite integral, devolve `kind: "text"` com `page` contendo `start`, `end` exclusivo, `size` em bytes do original e `version`. O trecho padrão tem até 256 KiB, com ajuste para preservar caracteres e pares CRLF.

Para avançar, envie `offset` igual a `end`. Para voltar, envie `before` igual a `start`. Para o fim, use `before` igual a `size`. Repita `version` nas leituras seguintes. Mudanças detectadas geram 409 e a janela preserva o trecho até **Atualizar**. A versão combina metadados com amostras do início, meio e fim. Uma reescrita fora das amostras que preserve os metadados pode passar despercebida.

O [conversor GFM](../app/Project/Service/ProjectMarkdownRenderer.php) entrega referências locais sem carregar URLs. O navegador aceita apenas destinos suportados dentro do projeto e consulta cada recurso pela API autenticada. O PDF.js e seu worker são distribuídos com a aplicação e carregados ao abrir um PDF. O leitor desenha as páginas sob demanda e limita o número de páginas em memória.

Para adicionar uma extensão de texto, atualize o [registro compartilhado](../resources/document-formats.json) e os exemplos de teste. Um leitor especializado requer também atualizar o [cliente](../resources/js/documents/documentFormats.ts), o contrato do servidor e a [janela de leitura](../resources/js/documents/DocumentWindow.vue). O identificador de janela é independente do caminho e do formato.

O nome do arquivo determina o [ícone da lista e da janela](iconografia.md#tipos-de-arquivo), inclusive na barra de tarefas. Por exemplo, `requirements.txt` e `notas.txt` usam o mesmo leitor e conservam os símbolos de dependências e de texto simples, respectivamente.

## Capturas de validação

Os cenários usam um guia, um manual e um script de exemplo. Em `aplicacao/`, após `npm run build`, execute `node --test --test-name-pattern="^Documentos|^Texto original" tests/Browser/workspace.test.mjs` com a variável de ambiente `MH_CAPTURE_DOCUMENTS=1` para renovar as capturas.

| Leitura | Celular · 390 × 844 | Tablet · 768 × 1024 | Desktop · 1440 × 900 |
| --- | --- | --- | --- |
| Markdown claro | [Celular](documentos/celular-light.png) | [Tablet](documentos/tablet-light.png) | [Desktop](documentos/desktop-light.png) |
| Markdown escuro | [Celular](documentos/celular-dark.png) | [Tablet](documentos/tablet-dark.png) | [Desktop](documentos/desktop-dark.png) |
| Raw com números | [Celular](documentos/celular-raw.png) | [Tablet](documentos/tablet-raw.png) | [Desktop](documentos/desktop-raw.png) |
| Código com busca e ¶ | [Celular](documentos/celular-texto.png) | [Tablet](documentos/tablet-texto.png) | [Desktop](documentos/desktop-texto.png) |
| PDF | [Celular](documentos/celular-pdf.png) | [Tablet](documentos/tablet-pdf.png) | [Desktop](documentos/desktop-pdf.png) |
