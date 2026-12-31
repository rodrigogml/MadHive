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

Consulte o [inventário de extensões](documentos/plano-de-visualizacao.md) e as [três fases previstas para os visualizadores](documentos/plano-de-visualizacao.md#cronograma-proposto).

**Markdown** começa em **Visualização**. Use **Raw** para conferir a origem sem fazer outro pedido. A interpretação inclui tabelas, listas de tarefas, trechos de código, citações e os cinco alertas do GitHub. As caixas de tarefa são apenas indicadores. O HTML escrito no arquivo aparece como texto.

O leitor resolve referências a partir da pasta do documento. Um vínculo como `[Formatos](#formatos)` leva à seção desta janela. `[Arquivos](navegacao.md#arquivos-do-projeto)` abre o guia na seção indicada, reutilizando a janela se ela já existir. Imagens como `![Menu](conhecimento/menu.png)` são solicitadas quando se aproximam da área de leitura. A imagem indisponível deixa visível a descrição alternativa. Imagens externas e links para a internet ficam como texto.

**Texto e Raw** preservam a indentação e permitem selecionar e copiar. Use **Números de linha** e **Quebrar linhas** para ajustar a leitura. A continuação visual de uma linha conserva o número da linha original.

**PDF** começa ajustado à largura da janela. Role pelas páginas, use **Anterior** e **Próxima** ou informe o número da página e pressione Enter. Acima de 10 mil páginas, o PDF.js exibe uma página de cada vez. Os controles de zoom permitem ampliar e reduzir. A seleção de texto depende do conteúdo e das permissões do PDF. A janela não executa scripts, edita anotações ou preenche formulários. PDFs que exigem senha podem ser baixados para consulta em outro leitor.

No [tema claro](documentos/desktop-pdf.png), o fundo atrás das páginas é mais claro que a área de trabalho. A sombra curta das folhas mantém visível o limite inferior da janela junto à barra de rolagem.

## Contrato de leitura

A aplicação envia `POST /api/projects/{project}/files/preview` com a sessão, o token CSRF e JSON. Para ler este guia com o monorepo como projeto, envie `{"path":"aplicacao/docs","name":"documentos.md"}`. Use `path` vazio para a raiz. A resposta é privada e não deve ser armazenada em cache.

| Arquivo | Resposta | Limite padrão | Configuração em bytes |
| --- | --- | ---: | --- |
| `.txt` | JSON com `kind: "text"` e `text` | 2 MiB | `MH_PREVIEW_TEXT_BYTES` |
| `.md`, `.markdown` | JSON com `kind: "markdown"`, `text` e `html` | 1 MiB | `MH_PREVIEW_MARKDOWN_BYTES` |
| `.pdf` | Bytes `application/pdf` | 50 MiB | `MH_PREVIEW_PDF_BYTES` |
| PNG, JPEG, GIF e WebP referenciados no Markdown | Bytes da imagem com o tipo verificado | 5 MiB por imagem | `MH_PREVIEW_IMAGE_BYTES` |

O [serviço de leitura](../app/Project/Service/ProjectFilePreview.php) verifica a pasta e o arquivo regular pelo mesmo acesso usado para compartilhamento. Os textos precisam ser UTF-8 sem bytes nulos. A API rejeita caminhos inválidos (422), arquivos indisponíveis (404), excesso de tamanho (413) e tipos incompatíveis (415). Os limites de leitura são independentes de download e anexos do Chat.

O [conversor GFM](../app/Project/Service/ProjectMarkdownRenderer.php) entrega referências locais sem carregar URLs. O navegador aceita apenas destinos suportados dentro do projeto e consulta cada recurso pela API autenticada. O PDF.js e seu worker são distribuídos com a aplicação e carregados ao abrir um PDF. O leitor desenha as páginas sob demanda e limita o número de páginas em memória.

Para adicionar um formato, mantenha o [registro de formatos](../resources/js/documents/documentFormats.ts), o contrato do servidor e a [janela de leitura](../resources/js/documents/DocumentWindow.vue) alinhados. O identificador de janela é independente do caminho e do formato.

O nome do arquivo determina o [ícone da lista e da janela](iconografia.md#tipos-de-arquivo), inclusive na barra de tarefas. Por exemplo, `requirements.txt` e `notas.txt` usam o mesmo leitor e conservam os símbolos de dependências e de texto simples, respectivamente.

## Capturas de validação

O cenário de teste usa um guia e um manual de exemplo. Em `aplicacao/`, após `npm run build`, execute `node --test --test-name-pattern="^Documentos" tests/Browser/workspace.test.mjs` com a variável de ambiente `MH_CAPTURE_DOCUMENTS=1` para renovar as capturas.

| Leitura | Celular · 390 × 844 | Tablet · 768 × 1024 | Desktop · 1440 × 900 |
| --- | --- | --- | --- |
| Markdown claro | [Celular](documentos/celular-light.png) | [Tablet](documentos/tablet-light.png) | [Desktop](documentos/desktop-light.png) |
| Markdown escuro | [Celular](documentos/celular-dark.png) | [Tablet](documentos/tablet-dark.png) | [Desktop](documentos/desktop-dark.png) |
| Raw com números | [Celular](documentos/celular-raw.png) | [Tablet](documentos/tablet-raw.png) | [Desktop](documentos/desktop-raw.png) |
| PDF | [Celular](documentos/celular-pdf.png) | [Tablet](documentos/tablet-pdf.png) | [Desktop](documentos/desktop-pdf.png) |
