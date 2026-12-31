# Media Editor · uma janela, várias abas

O **Media Editor** reúne os arquivos de um projeto em uma janela de somente leitura. Abrir dez arquivos produz dez abas e uma única entrada na barra de tarefas. Cada aba conserva o leitor e as ferramentas próprios do seu arquivo.

![Media Editor com dez arquivos, estrutura de uma classe JavaScript e explorador fixado no desktop](desktop-editor.png)

## Onde encontrar

No desktop e no tablet, abaixo de **Fixar painel**, ficam **Chat → Media Editor → divisor → Arquivos do projeto**. O [caderno com a abelha](media-editor.svg) traz a janela para a área central. Um painel fixado mantém a largura e a ferramenta selecionada. Um painel sobreposto se recolhe ao abrir um arquivo.

No celular, o caderno fica entre **Chat** e **Ferramentas** na barra inferior. **Janelas abertas** lista o editor uma só vez. Use [**Listar abas**](celular-editor.png) dentro dele para procurar um arquivo. A rotação da tela preserva a aba ativa e o estado do explorador.

## Como a janela funciona

| Ação | Resultado |
| --- | --- |
| Clicar no caderno | Abrir, restaurar ou focar a mesma janela, sempre na última aba ativa. Sem projeto, orientar a seleção. Sem abas, oferecer **Abrir arquivos do projeto**. |
| Abrir pelo explorador, busca, teclado, toque ou link do Markdown | Ativar o editor e abrir a aba correspondente. Se já existe, trazê-la à frente sem recarregar. Um vínculo com âncora também reposiciona o leitor. |
| Abrir arquivos homônimos | Mostrar a parte mínima do caminho que distingue os nomes, como `web/config.json` e `api/config.json`. O cabeçalho mantém o projeto e o caminho completo acessível. |
| Alternar abas | Retomar posição, busca, modo, estrutura, blocos, página, zoom ou aba da planilha conforme o leitor. Pausar mídia ao ocultar e aguardar comando para retomar. |
| Fechar uma aba | Retirar somente aquele arquivo. Ao fechar a ativa, voltar à última usada ou à vizinha. Fechar a última deixa a janela vazia. |
| Minimizar | Manter a tarefa, as abas e o estado dos leitores em memória. |
| Fechar a janela | Remover a tarefa. Na mesma sessão do projeto, lembrar os caminhos, a ordem e a aba selecionada. Liberar os leitores. Ao reabrir, consultar o arquivo ativo e carregar os demais sob demanda. |
| Reabrir um arquivo enquanto o editor está fechado | Restaurar o conjunto e selecionar o arquivo solicitado. Uma aba fechada individualmente só volta se for aberta de novo. |

**Duração da sessão.** A lista lembrada dura enquanto o mesmo projeto e a mesma raiz estiverem ativos naquela página. Fechar o projeto, mudar de raiz, sair ou recarregar encerra a sessão. A relação de arquivos fica somente em memória. Minimizar é a opção para preservar exatamente o que está na tela.

### Muitas abas e navegação

- Role a faixa de abas horizontalmente ou use a roda do mouse. O botão **Listar abas** mostra o total de arquivos e permite filtrar por nome ou pasta. Enter ativa o primeiro resultado e Esc dispensa a lista.
- Com o título da aba em foco, use ← e → para navegar, Home e End para ir às extremidades e Delete para fechar. O X e o botão do meio do mouse também fecham a aba.
- As abas permanecem em ordem de abertura. **Voltar** dispensa primeiro o diálogo ou painel em uso. Dentro do editor, recupera a aba anterior ainda aberta, depois a janela anterior e, ao fim, minimiza. Uma ativação repetida não cria histórico.

### Ferramentas por arquivo

O cabeçalho e a faixa de abas pertencem à janela. A barra de ferramentas, a estrutura, a área de conteúdo, as mensagens e o rodapé pertencem à aba ativa. **Atualizar** e **Baixar** usam o caminho daquela aba. Uma falha ou leitura lenta em segundo plano não pode trocar a seleção nem substituir o conteúdo de outra aba.

| Família | Conteúdo da aba |
| --- | --- |
| Texto, logs e código | Busca, linhas, caracteres ocultos, codificação e trechos. Formatação, realce, blocos e estrutura quando a linguagem permitir. |
| Markdown, HTML, XML, SVG e dados | Modos de fonte e prévias disponíveis, com navegação pela estrutura ou tabela. A troca de modo não cria outra aba. |
| PDF, imagens, áudio, vídeo e fontes | Leitor específico com controles locais de página, zoom, reprodução ou amostra. |
| Pacotes, planilhas, SQLite e binários | Índice, valores armazenados, catálogo ou bytes. O seletor de aba da planilha fica abaixo da faixa de arquivos. |

A escolha explícita de texto ou hexadecimal muda o leitor do mesmo caminho. Os [limites e as restrições atuais](../documentos.md#contrato-de-leitura) permanecem válidos. O nome do arquivo define o [ícone da aba](../iconografia.md#tipos-de-arquivo).

> [!IMPORTANT]
> Se você mover ou renomear um arquivo ou pasta no explorador da IDE, as abas acompanham a mudança confirmada. Em caso de exclusão, substituição incerta, conflito entre abas ou mudança de leitor, o aviso preserva a leitura disponível e bloqueia novas consultas ao caminho. Feche a aba afetada e abra o arquivo desejado pelo explorador. Alterações externas à IDE só são percebidas em uma nova consulta.

## Integração e verificação

As etapas 1 e 2 do [protótipo original](media-editor.html) estão implementadas. A [janela central](../../resources/js/settings/SettingsWindows.vue) registra uma única tarefa `media-editor`. O [atalho](../../resources/js/workspace/WorkspaceTools.vue) é independente das abas do painel. Cabe ao [Media Editor](../../resources/js/documents/MediaEditor.vue) organizar os [leitores](../../resources/js/documents/DocumentWindow.vue) dentro de cada aba.

A [sessão](../../resources/js/documents/useDocumentWindows.ts) separa ordem de abertura, seleção e histórico. Ela pertence à raiz atual do projeto e sobrevive ao fechamento da janela. A [atualização dos caminhos](../../resources/js/documents/documentChanges.ts) considera o resultado de cada operação do explorador. Para um movimento com escolha automática de nome, o servidor devolve o nome definitivo em `destinationName`.

As abas visitadas mantêm os leitores montados enquanto a janela existe. O consumo de memória cresce com a quantidade e o tamanho dos arquivos abertos. Fechar a aba ou a janela libera os leitores correspondentes. A janela reaberta monta apenas os leitores selecionados a partir daquele momento.

Após `npm run build` em `aplicacao/`, rode `npm run test:workspace`. Os testes usam arquivos de exemplo e cobrem [dez abas e retomada](../../tests/Browser/mediaEditor.mjs), [mudanças no explorador](../../tests/Browser/editorChanges.mjs) e [leitores, vínculos e arquivos homônimos](../../tests/Browser/documents.mjs). Defina `MH_CAPTURE_EDITOR=1` para renovar as capturas desta página. A [cobertura das extensões](cobertura.md) continua vinculada ao registro dos leitores.

## Etapa 3 · Edição segura, em uma entrega posterior

Começar por texto UTF-8 pequeno e Markdown. Editar o original, mantendo a formatação automática como recurso de leitura. Cada tipo de arquivo passa a declarar se permite edição, como validar e como salvar. Mostrar uma marca em cada aba alterada e um único indicador agregado na tarefa.

| Situação | Proteção do trabalho |
| --- | --- |
| Fechar aba alterada | Oferecer **Salvar**, **Descartar** e **Cancelar**. |
| Fechar a janela com várias alterações | Listar os arquivos pendentes com os caminhos. Permitir salvar todos ou decidir por arquivo. Cancelar mantém a sessão aberta. |
| Falha de gravação, falta de permissão ou conflito de versão | Manter o rascunho e a aba abertos, apontar o arquivo afetado e impedir o fechamento automático. Não sobrescrever silenciosamente. |
| Trocar projeto, alterar a raiz, remover, atualizar ou substituir um arquivo alterado | Resolver pendências antes de invalidar os caminhos ou substituir o conteúdo. Minimizar e alternar abas nunca pedem salvamento. |

A escrita exigirá permissão no servidor, verificação da versão original completa e substituição segura. Recarregar ou fechar a página requer proteção própria para rascunhos. O diálogo interno de salvamento cobre somente operações controladas pela IDE.

**Aceite.** Alterar dois arquivos, simular conflito no segundo e verificar que o primeiro continua salvo e o segundo continua editável. Repetir com cancelamento e descarte explícito. A integração futura com edição de imagens e documentos de escritório será avaliada por formato, considerando compatibilidade, privacidade e licenças. A janela e o modelo de abas permanecem os mesmos.
