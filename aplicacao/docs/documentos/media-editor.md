# Media Editor · uma janela, várias abas

**Proposta para o MadHive.** Abrir dez arquivos deve produzir dez abas e **uma única entrada** do Media Editor na barra de tarefas. A janela segue o padrão visual das demais janelas da IDE. Cada aba conserva o leitor e as ferramentas próprios do seu arquivo.

[Experimentar o protótipo local](media-editor.html) · [Ver o ícone em SVG](media-editor.svg) · [Consultar os leitores atuais](../documentos.md)

![Media Editor com dez abas, um arquivo JavaScript ativo e uma única tarefa do editor](media-editor.png)

> [!NOTE]
> Abra o HTML no navegador a partir do repositório. Ele usa exemplos fictícios e os recursos visuais locais. Experimente alternar entre `Catalogo.js` e `README.md`, procurar `config.json` na lista de abas, minimizar, fechar e retomar pelo caderno na lateral. Os conteúdos e controles ilustram a navegação. O protótipo não lê nem grava arquivos do projeto.

## Onde encontrar

No desktop e no tablet, manter o controle de fixação no topo. A ordem logo abaixo será **Chat → Media Editor → divisor → Arquivos do projeto**. Chat e Arquivos continuam abrindo no painel lateral. O caderno traz o editor para a área central, mesmo se o painel estiver recolhido. Um painel fixado mantém a largura e a ferramenta selecionada. Um painel sobreposto se recolhe ao abrir um arquivo.

No celular, colocar o caderno entre **Chat** e **Ferramentas** na barra inferior. **Janelas abertas** lista o editor uma só vez. A lista de arquivos abertos fica dentro dele. A rotação da tela preserva a aba ativa e o estado do explorador.

O [ícone proposto](media-editor.svg) combina três argolas de caderno com uma abelha de asas abertas e abdome listrado, inspirada na [marca do MadHive](../../public/madhive.svg). A silhueta simplificada dispensa o hexágono externo. Usar o mesmo símbolo no atalho de 18 px, na tarefa de 22 px e no cabeçalho de 24 px. Reservar os ícones dos tipos de arquivo às abas e à lista interna. A cor acompanha o tema e o destaque da janela ativa.

## Como a janela funciona

| Ação | Resultado proposto |
| --- | --- |
| Clicar no caderno | Abrir, restaurar ou focar a mesma janela, sempre na última aba ativa. Sem projeto, orientar a seleção. Sem abas, oferecer **Abrir arquivos do projeto**. |
| Abrir pelo explorador, busca, teclado, toque ou link do Markdown | Ativar o editor e abrir a aba correspondente. Se já existe, trazê-la à frente sem recarregar. Um vínculo com âncora também reposiciona o leitor. |
| Abrir arquivos homônimos | Mostrar a parte mínima do caminho que distingue os nomes, como `web/config.json` e `api/config.json`. O cabeçalho mantém o projeto e o caminho completo acessível. |
| Alternar abas | Retomar posição, busca, modo, estrutura, blocos, página, zoom ou aba da planilha conforme o leitor. Pausar mídia ao ocultar e aguardar comando para retomar. |
| Fechar uma aba | Retirar somente aquele arquivo. Ao fechar a ativa, voltar à última usada ou à vizinha. Fechar a última deixa a janela vazia. |
| Minimizar | Manter a tarefa, as abas e o estado dos leitores em memória. |
| Fechar a janela | Remover a tarefa. Na mesma sessão do projeto, lembrar os caminhos, a ordem e a aba selecionada. Liberar os leitores. Ao reabrir, consultar o arquivo ativo e carregar os demais sob demanda. |
| Reabrir um arquivo enquanto o editor está fechado | Restaurar o conjunto e selecionar o arquivo solicitado. Uma aba fechada individualmente só volta se for aberta de novo. |

**Proposta de retenção.** A lista lembrada dura enquanto o mesmo projeto e a mesma raiz estiverem ativos naquela página. Fechar o projeto, mudar de raiz, sair ou recarregar encerra a sessão. O primeiro ciclo dispensa gravar nomes, conteúdo ou rascunhos no armazenamento persistente do navegador. Minimizar é a opção para preservar exatamente o que está na tela.

### Muitas abas e navegação

- Manter uma linha com ícone de arquivo, nome e botão de fechar. Aplicar reticências aos nomes longos. Permitir rolagem horizontal, manter a aba selecionada visível e deixar um botão fixo com o total de abas e busca por nome ou pasta.
- Preservar a ordem de abertura. Tratar o histórico de ativação separadamente. **Voltar** dispensa primeiro o diálogo ou painel em uso. Dentro do editor, recupera a aba anterior ainda aberta, depois a janela anterior e, ao fim, minimiza. Uma ativação repetida não cria histórico.
- Usar setas, Home e End quando a faixa de abas estiver em foco. Ao fechar uma aba, devolver o foco à próxima ativa ou ao comando de abertura. Incluir o caminho no nome acessível e indicar a seleção também por uma marca visível. No celular, manter o gesto lateral do menu e oferecer a lista como alternativa à rolagem.

### Ferramentas por arquivo

O cabeçalho e a faixa de abas pertencem à janela. A barra de ferramentas, a estrutura, a área de conteúdo, as mensagens e o rodapé pertencem à aba ativa. **Atualizar** e **Baixar** usam o caminho daquela aba. Uma falha ou leitura lenta em segundo plano não pode trocar a seleção nem substituir o conteúdo de outra aba.

| Família | Conteúdo da aba |
| --- | --- |
| Texto, logs e código | Busca, linhas, caracteres ocultos, codificação e trechos. Formatação, realce, blocos e estrutura quando a linguagem permitir. |
| Markdown, HTML, XML, SVG e dados | Modos de fonte e prévias disponíveis, com navegação pela estrutura ou tabela. A troca de modo não cria outra aba. |
| PDF, imagens, áudio, vídeo e fontes | Leitor específico com controles locais de página, zoom, reprodução ou amostra. |
| Pacotes, planilhas, SQLite e binários | Índice, valores armazenados, catálogo ou bytes. O seletor de aba da planilha fica abaixo da faixa de arquivos. |

A escolha explícita de texto ou hexadecimal muda o leitor do mesmo caminho. Os [limites e as restrições atuais](../documentos.md#contrato-de-leitura) permanecem válidos. Se o arquivo for movido ou renomeado pela IDE, atualizar os caminhos afetados após confirmação da operação, inclusive os de uma pasta movida. Se o destino já tiver aba ou o arquivo desaparecer, sinalizar a situação e preservar a leitura disponível até uma decisão do usuário.

## Ordem de implementação

### 1. Janela única e abas de leitura

- Em [SettingsWindows](../../resources/js/settings/SettingsWindows.vue), substituir as tarefas por documento por uma janela de identificador estável `media-editor`. Manter o [seletor de janelas](../../resources/js/workspace/WorkspaceWindowSwitcher.vue) responsável apenas pelas janelas. A identidade do editor independe da aba ativa.
- Em [WorkspaceTools](../../resources/js/workspace/WorkspaceTools.vue), criar um botão de abertura de janela independente das abas do painel. Ele precisa funcionar mesmo com Arquivos fixado. Registrar a identidade do módulo segundo a [convenção de iconografia](../iconografia.md#usar-e-ampliar-o-catálogo).
- Adaptar [useDocumentWindows](../../resources/js/documents/useDocumentWindows.ts) para controlar a coleção de abas por projeto, revisão da raiz e caminho relativo. Manter um identificador estável por aba e uma entrada comum para todas as origens de abertura. Reutilizar [DocumentWindow](../../resources/js/documents/DocumentWindow.vue) como conteúdo interno da aba.

**Aceite.** Abrir dez arquivos mistos, entre eles dois homônimos e dois do mesmo formato. Conferir uma tarefa, dez abas e as ferramentas certas. Repetir a abertura pelo ícone, por um link e pelo explorador, sem duplicação. Conferir a convivência com Chat, Arquivos e uma janela do sistema.

### 2. Retomada, navegação e fechamento

- Manter os leitores montados ao alternar abas. Sinalizar como ativo somente o conteúdo visível. Ao remover um leitor, cancelar pedidos e liberar áudio, vídeo, fontes, URLs temporárias e recursos do PDF. Medir memória e tempo de retomada com documentos grandes antes de introduzir descarte automático.
- Separar a lista lembrada dos componentes abertos. Vincular ambas ao ciclo do projeto em [Workspace](../../resources/js/Workspace.vue). Limpar também o histórico ao invalidar a raiz. Implementar os fluxos de fechamento, atualização de caminhos e falhas descritos acima.
- Migrar os [testes de documentos](../../tests/Browser/documents.mjs) que esperam uma tarefa por arquivo. Preservar os testes dos leitores, vínculos, seleção de formato e [cobertura das extensões](cobertura.md).

**Aceite.** Alternar um PDF ampliado, um arquivo com blocos recolhidos e uma planilha em outra folha. Testar Voltar, minimizar, fechar, restaurar e trocar de projeto. Simular uma resposta atrasada após o fechamento, um arquivo removido e a rotação do celular. Verificar teclado e toque, em tema claro e escuro.

### 3. Edição segura, em uma entrega posterior

Começar por texto UTF-8 pequeno e Markdown. Editar o original, mantendo a formatação automática como recurso de leitura. Cada tipo de arquivo passa a declarar se permite edição, como validar e como salvar. Mostrar uma marca em cada aba alterada e um único indicador agregado na tarefa.

| Situação | Proteção do trabalho |
| --- | --- |
| Fechar aba alterada | Oferecer **Salvar**, **Descartar** e **Cancelar**. |
| Fechar a janela com várias alterações | Listar os arquivos pendentes com os caminhos. Permitir salvar todos ou decidir por arquivo. Cancelar mantém a sessão aberta. |
| Falha de gravação, falta de permissão ou conflito de versão | Manter o rascunho e a aba abertos, apontar o arquivo afetado e impedir o fechamento automático. Não sobrescrever silenciosamente. |
| Trocar projeto, alterar a raiz, remover, atualizar ou substituir um arquivo alterado | Resolver pendências antes de invalidar os caminhos ou substituir o conteúdo. Minimizar e alternar abas nunca pedem salvamento. |

A escrita exigirá permissão no servidor, verificação da versão original completa e substituição segura. Recarregar ou fechar a página requer proteção própria para rascunhos. O diálogo interno de salvamento cobre somente operações controladas pela IDE.

**Aceite.** Alterar dois arquivos, simular conflito no segundo e verificar que o primeiro continua salvo e o segundo continua editável. Repetir com cancelamento e descarte explícito. A integração futura com edição de imagens e documentos de escritório será avaliada por formato, considerando compatibilidade, privacidade e licenças. A janela e o modelo de abas permanecem os mesmos.
