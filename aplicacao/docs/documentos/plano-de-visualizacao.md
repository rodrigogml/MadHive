# Plano de visualização dos arquivos do projeto

**Inventário de 31/12/2026 • base do levantamento `b8bac1b`**

As [três fases de leitura](#fases-de-leitura) estão implementadas. O [relatório da Fase 3](cobertura.md) reúne o novo censo, as amostras abertas e as exclusões. A edição e as preferências de formatação continuam previstas para um ciclo posterior.

- [Inventário por extensão, em ordem de frequência](inventario-extensoes.csv) — 418 sufixos e duas categorias sem sufixo utilizável.
- [Nomes convencionais e extensões compostas](inventario-padroes.csv) — 55 recortes, já incluídos no primeiro arquivo.
- [Leitores em produção e contrato de leitura](../documentos.md) — referência para distinguir o comportamento atual das propostas deste plano.

## O que o levantamento encontrou

Em `C:\x`, 35 pastas de primeiro nível continham **1.047.942 arquivos regulares** acessíveis à enumeração, com 73,99 GiB lógicos. A área inclui repositórios que podem não estar cadastrados na IDE. O inventário serve para priorizar formatos. O acesso na aplicação continua limitado à raiz autorizada de cada projeto.

| Perfil observado | Arquivos | Tratamento proposto |
| --- | ---: | --- |
| Texto provável | 535.544 | Começar pela leitura bruta. Interpretar somente formatos reconhecidos. |
| Binário provável | 496.449 | Validar assinatura e estrutura antes de selecionar o leitor. |
| Vazio | 15.003 | Mostrar estado vazio. Um PDF sem bytes, por exemplo, continua inválido. |
| Inconclusivo | 941 | Reavaliar codificação e controles. Manter a opção de baixar quando autorizada. |
| Enumerado sem permissão de leitura | 5 | Informar indisponibilidade. |
| **Total** | **1.047.942** | **Uma entrada por arquivo.** |

Há 211 extensões com indícios de texto e sem binário observado, 30 com os dois perfis, 171 com binário e sem texto, cinco apenas com vazios e uma inconclusiva. Das 418, **108 aparecem uma única vez**. Por isso, o leitor genérico deve conseguir examinar arquivos desconhecidos sob demanda.

**Sem extensão** reúne 395.350 itens, dos quais 342.887 são objetos internos do Git e 22.168 parecem texto. Entre os nomes convencionais estão 1.586 `.gitignore`, 28 `Dockerfile` e 10 `Makefile`. Outros 212 nomes terminam em ponto. A lista de padrões também destaca 17.127 `*.d.ts`, 4.500 `*.js.map` e 250 `*.blade.php`, já contabilizados em `.ts`, `.map` e `.php`.

> [!WARNING]
> A extensão é uma pista. Dos 2.821 `.log`, 1.137 parecem texto, 1.583 parecem binários, 100 estão vazios e um ficou inconclusivo. Há 98 `.txt` com indícios binários e 50 dos 358 `.pdf` sem o cabeçalho esperado. Um arquivo textual pode ser uma chave, um ponteiro ou um modelo. Exibir seus bytes como texto não equivale a interpretar seu formato.

### Dois critérios para ordenar o trabalho

| Recorte pelo nome das pastas | Arquivos | Texto provável |
| --- | ---: | ---: |
| Fora dos três filtros | 72.379 | 48.893 |
| Histórico de versões | 350.984 | 7.426 |
| Dependências e ambientes de pacotes | 260.361 | 195.929 |
| Saídas, caches e ambientes de desenvolvimento | 364.218 | 283.296 |

A frequência total define os primeiros lotes de leitura. Para realce e navegação, priorizar também o recorte fora dos filtros. Por exemplo, `.java` tem 4.843 textos nesse recorte e `.py` tem 2.370. Esse recorte aproxima o material de trabalho, sem atribuir autoria ou medir frequência de uso.

| Primeiros formatos adicionais | Arquivos | Texto provável | UTF-8 até 2 MiB | Texto fora dos filtros |
| --- | ---: | ---: | ---: | ---: |
| `.py` | 155.289 | 153.455 | 153.452 | 2.370 |
| `.js` | 126.353 | 125.598 | 125.265 | 18.217 |
| `.php` | 68.667 | 68.667 | 68.667 | 3.104 |
| `.json` | 23.576 | 23.571 | 23.548 | 4.666 |
| `.ts` | 20.497 | 20.481 | 20.476 | 1.317 |
| `.h` | 19.874 | 19.874 | 19.872 | 1 |
| `.css` | 15.092 | 15.087 | 15.085 | 3.347 |
| `.map` | 9.416 | 9.416 | 9.404 | 0 |
| `.toml` | 6.647 | 6.518 | 6.518 | 99 |
| `.java` | 4.860 | 4.860 | 4.673 | 4.843 |

Antes da fase 1, a IDE oferecia abertura direta para TXT, MD, Markdown e PDF. Pelo nome, eram 26.531 itens. **26.365** passaram na triagem local dos limites padrão, codificação ou cabeçalho. O número inclui vazios aceitos como texto e 308 PDFs com cabeçalho. Essa estimativa não comprova abertura pela API, decodificação de todos os PDFs ou acesso de uma conta a todos os projetos.

### Meta mensurável de texto

O denominador é fixo em 535.544 textos prováveis, excluídos os vazios. A projeção considera inicialmente UTF-8 até 2 MiB e mantém o limite de 1 MiB do Markdown interpretado. As colunas indicam o potencial técnico antes de validar permissões, nomes sensíveis e a abertura real. Não se deve contabilizar um documento duas vezes por ter modos Raw e Visualização.

| Marco | Adicionais | Acumulado | Parcela dos textos |
| --- | ---: | ---: | ---: |
| TXT e Markdown na base inicial, não vazios e compatíveis com a triagem de texto | 24.007 | 24.007 | 4,48% |
| Python, JavaScript e PHP | 347.384 | 371.391 | 69,35% |
| Outros sete formatos da tabela | 99.576 | 470.967 | 87,94% |
| Demais extensões marcadas como texto | 32.216 | 503.183 | 93,96% |
| Teto adicional se todos os candidatos à inspeção forem aceitos | 28.206 | 531.389 | 99,22% |

Há **534.702** candidatos UTF-8 até 2 MiB ao todo. A diferença de 3.313 para o último marco inclui formatos que exigem outra decisão, como chaves, mídia com conteúdo divergente e arquivos acima do limite específico de Markdown. Entre os textos, 479 excedem 2 MiB, 103 sugerem UTF-16 ou UTF-32 e 266 sugerem codificação legada. Seis arquivos grandes também pertencem aos grupos de codificação especial.

## Fases de leitura

A meta é oferecer ao menos um modo de consultar o conteúdo de cada formato elegível do inventário. Cada fase avança conforme os critérios de aceite. Os códigos de semana na coluna **Etapa proposta** dos CSVs registram a ordem do levantamento inicial.

| Fase | Estado | Entrega verificável |
| --- | --- | --- |
| **1. Leitura de texto** | Concluída | Abrir código, configurações, textos e logs originais. Buscar, ir à linha, copiar e inspecionar caracteres ocultos com **¶**. |
| **2. Formatação e navegação** | Concluída | Alternar entre fonte original, fonte formatada e prévia quando aplicável. Percorrer a estrutura e recolher blocos sem perder a referência ao original. |
| **3. Demais formatos e cobertura** | Concluída | Consultar imagens, mídia, fontes, pacotes, planilhas, catálogos SQLite e bytes. Confira a [verificação das 420 linhas originais](cobertura-extensoes.csv). |

### Fase 1 — Leitura de texto

O [leitor de texto e Raw](../documentos.md#texto-e-raw) está disponível na pasta e na busca. O [registro de formatos](../../resources/document-formats.json) cobre os 136 sufixos das etapas S2, S3 e S4–5 marcados como texto, incluindo os dez prioritários. A opção **Abrir como texto** permite consultar nomes desconhecidos após a validação do servidor. Os [controles de trechos e codificação](../documentos.md#arquivos-grandes-e-codificação) permitem consultar arquivos grandes e ir direto ao fim de logs.

| Verificação de cobertura da fase 1 | Resultado |
| --- | --- |
| Cruzamento com os sufixos do inventário | 143 sufixos de texto ou Markdown com abertura direta. Abrangem 506.216 textos prováveis, inclusive os que precisam de paginação ou de outra codificação. |
| Recorte comparável da projeção inicial | 505.435 candidatos UTF-8 de até 2 MiB por extensão e outros 5.196 por nome convencional sem extensão. |
| Leitura local no MadHive durante a implementação | Entre os caminhos versionados na base `b373021`, os serviços de classificação e leitura devolveram conteúdo idêntico ao original para todos os 551 textos e 95 Markdown selecionados. |
| Paginação em arquivos reais | Com limite de 256 KiB, um arquivo de dependências e um SVG foram reconstruídos nos dois sentidos, em 20 respostas, sem diferenças de bytes. |

> [!NOTE]
> Os dois primeiros resultados estimam alcance pelo nome antes de verificar restrições, bytes e permissões. O ensaio local usou os serviços PHP diretamente e arquivos do MadHive. Esses números medem a leitura de texto da fase 1. Para medir a cobertura de formatação e a taxa de abertura efetiva, ainda é preciso verificar os arquivos nas raízes autorizadas.

O [aceite no navegador](../../tests/Browser/documents.mjs) cobre marcas, espaços finais, tabulações, quebras mistas, seleção parcial, cópia, busca, numeração, retomada e os leitores de PDF e Markdown. Os [cenários por trechos](../../tests/Browser/documentSections.mjs) exercitam busca entre páginas, salto por linha, cancelamento, mudança de versão e escolha de codificação.

### Fase 2 — Formatação e navegação

A barra de leitura oferece os [modos disponíveis para cada documento](../documentos.md#modos-e-estrutura). O MadHive aplica um padrão por linguagem em memória. A análise acontece ao abrir ou atualizar o arquivo. Os modos compartilham a mesma leitura.

| Modo | Uso |
| --- | --- |
| **Raw** | Conferir a fonte original, inclusive recuos e quebras. É a abertura padrão de texto simples e logs. |
| **Formatado** | Ler a fonte com realce, recuos e quebras organizados pelo MadHive. É a abertura preferencial para código, JSON, HTML, XML e esquemas com formatador disponível. |
| **Visualização** | Ler o resultado interpretado. Markdown abre nesse modo, assim como as tabelas CSV, TSV e PSV com várias colunas. HTML oferece uma página estática isolada como alternativa à fonte formatada. |

Por exemplo, uma condição JavaScript curta pode ocupar várias linhas no arquivo e ter o corpo todo na mesma linha.

```js
if (
  ativo &&
  autorizado
) { abrir() } else { avisar() }
```

Em **Formatado**, o mesmo trecho aparece com a condição contínua e os blocos separados.

```js
if (ativo && autorizado) {
  abrir()
} else {
  avisar()
}
```

O padrão reúne expressões curtas, divide condições longas em pontos válidos e recua blocos aninhados. Redimensionar a janela muda apenas a quebra visual. Em **Formatado**, o botão ¶ destaca os recuos gerados e usa `↵` nas quebras acrescentadas. **Raw** permite conferir as marcas originais. A prévia interpretada oculta esse controle.

- **Código.** O [formatador](../../resources/js/documents/analysis/code.ts) cobre JS/TS, JSX/TSX, Java, PHP, Python, C/C++ e Rust. A estrutura identifica classes, funções, condições e ramos `if/else`. O formatador preserva comentários, literais e quebras significativas, inclusive a indentação de Python. Depois dos ajustes, confere novamente a árvore sintática.
- **Marcação e esquemas.** A [análise de marcação](../../resources/js/documents/analysis/markup.ts) indenta elementos e agrupa atributos de HTML, XML, XSD e SVG. Preserva texto misto, CDATA, `xml:space="preserve"` e blocos como `pre`. A estrutura permite localizar tags, tipos e propriedades. A fonte HTML formatada mostra as tags. A prévia estática mostra o conteúdo permitido.
- **Dados e Markdown.** A [análise de dados](../../resources/js/documents/analysis/data.ts) permite recolher objetos e listas, percorrer propriedades de JSON Schema e localizar registros JSONL. Preserva a ordem dos campos e os valores literais. O [mapa de títulos Markdown](../../resources/js/documents/analysis/markdownStructure.ts) mantém a mesma âncora em Raw e na prévia, inclusive em títulos repetidos.
- **Estilos e configurações.** O [leitor de estilos e configurações](../../resources/js/documents/analysis/style.ts) organiza regras CSS e identifica chaves YAML e seções de configuração na fonte original.

O painel **Estrutura** usa uma árvore recolhível. Selecionar um nó expande seus ancestrais, leva o foco ao trecho e destaca o destino. A troca de modo recupera o mesmo elemento ou o bloco de origem mais próximo. Compare a árvore no [desktop](desktop-estrutura.png) e no [celular](celular-estrutura.png), onde ela abre sob demanda. A cópia usa o texto do modo selecionado, sem marcas visuais. Formatar nunca grava o arquivo nem altera o download.

**Aceite.** Testar código minificado e multilinha, chaves dentro de strings, XML com texto intercalado, esquemas aninhados e HTML com conteúdo ativo. Conferir o destino do mesmo símbolo nos diferentes modos. Se a análise for insegura, exceder os limites ou falhar, manter o Raw legível e explicar a indisponibilidade da formatação.

Os testes unitários de [código](../../tests/Unit/codeAnalysis.test.mjs) e [marcação](../../tests/Unit/markupAnalysis.test.mjs) verificam o tratamento da sintaxe e dos casos inseguros. No navegador, os cenários de [estrutura](../../tests/Browser/structure.mjs), [marcação](../../tests/Browser/markup.mjs) e [Markdown](../../tests/Browser/documents.mjs) exercitam navegação, atualização, isolamento e retorno ao Raw. Consulte os [limites da análise](../documentos.md#limites-da-análise) ao interpretar um aviso de formatação.

#### Ensaio de formatação

Em 31/12/2026, o ensaio local considerou os caminhos versionados na base `3bff352` do MadHive e o conteúdo da árvore de trabalho durante a implementação. Foram selecionados 542 arquivos não vazios do leitor de texto com linguagem reconhecida, até 524.288 unidades UTF-16 e sem caracteres nulos. Markdown tem validação própria, com o conversor do servidor.

| Resultado | Arquivos | Verificação |
| --- | ---: | --- |
| Formatado | 452 | A sequência de caracteres fora dos espaços e quebras permaneceu igual. As posições de início dos nós voltaram à origem ao inverter o mapa. |
| Realce ou tabela | 75 | Formatos com análise sem reescrita de espaços, incluindo Vue, configurações e CSV. |
| Retorno ao Raw | 15 | A análise recusou a formatação em 14 fontes por sintaxe e uma por complexidade. O realce permanece disponível quando a gramática produz intervalos. |

O ensaio exercitou os analisadores diretamente. Os [testes de dados](../../tests/Unit/dataAnalysis.test.mjs) e [de posições](../../tests/Unit/documentLayout.test.mjs) conferem também espaços significativos, limites e casos de erro. A amostra é específica do MadHive e não mede a cobertura geral de `C:\x`.

### Fase 3 — Demais formatos e cobertura

O [guia dos leitores](../documentos.md#imagens-mídia-pacotes-e-binários) descreve a operação e os limites. Imagens têm ajuste, zoom e dimensões. O SVG mantém a fonte e oferece uma prévia estática isolada. Fontes usam uma amostra local e a reprodução de áudio e vídeo depende do navegador.

O leitor ZIP percorre o índice, inclusive em JAR e pacotes de documentos. Para XLSX e XLSM, a interface mostra abas e valores armazenados, sem executar fórmulas ou macros. Em um ensaio complementar de leitura pelo serviço PHP, foram abertas as primeiras páginas das **692 abas de 282 planilhas** (256 XLSX e 26 XLSM) e a última página das quatro abas paginadas. As páginas intermediárias ficaram fora do ensaio. A leitura em fluxo permitiu consultar uma aba de 31,4 MB de XML.

O leitor SQLite inspeciona o esquema de uma cópia temporária. A inspeção hexadecimal lê até 4 KiB por página e permite saltar por posição em artefatos como `.pyc`, `.xsb` e `.class`. Nomes sensíveis permanecem bloqueados. Formatos desconhecidos exigem escolha explícita.

**Aceite.** O [censo e a verificação por amostra](cobertura.md) distinguem o que foi aberto pelo serviço, o que teve apenas a assinatura ou o início inspecionado e o que ficou fora da medição. O [teste de conciliação](../../tests/Unit/documentFormats.test.mjs) verifica a correspondência entre a base, o relatório e as opções oferecidas na interface.

### Depois dos visualizadores

As preferências de formatação automática poderão incluir largura de linha, recuo e disposição de condições e chaves. Validar primeiro o padrão do MadHive com exemplos reais. A personalização não é necessária para concluir as três fases.

A primeira edição de texto continua prevista para um ciclo posterior. Começar por UTF-8 pequeno e Markdown com rascunho, detecção de conflitos e salvamento seguro. A formatação de leitura só poderá virar alteração do arquivo por uma ação explícita de edição.

## Decisões para a implementação

1. **Resolver ao abrir.** Compartilhar uma descrição declarativa entre [cliente](../../resources/js/documents/documentFormats.ts) e [servidor](../../app/Project/Service/ProjectFilePreview.php). Resolver nome exato, padrão composto e extensão simples, nessa ordem. O [ícone](../iconografia.md) identifica o item. O servidor decide o que pode entregar. Não ler o conteúdo de milhares de itens para montar uma pasta.
2. **Conservar o limite do projeto.** Reutilizar o POST autenticado de prévia, sessão, origem, CSRF, acesso ao arquivo regular, resposta privada e limites por leitor. A inspeção de um desconhecido exige ação explícita. Recusar saídas da raiz, junções e mudanças de arquivo durante a leitura. Proteger nomes como `.env*`, chaves privadas e cofres antes da regra genérica. Não registrar conteúdo, buscar recursos externos ou enviar dados a especialistas.
3. **Preservar o Raw.** O [leitor](../../resources/js/documents/TextViewer.vue) guarda o texto original e mapeia as posições do texto exibido com fins de linha normalizados. Os números e as marcas visíveis ficam em uma camada separada, fora da seleção e da leitura por tecnologia assistiva. Em textos grandes, limitar memória, cancelar pedidos antigos e detectar rotação do log.
4. **Mapear posições por versão.** A [janela de leitura](../../resources/js/documents/DocumentWindow.vue) associa cada destino da estrutura ao intervalo da fonte original. O [mapa de posições](../../resources/js/documents/analysis/layout.ts) relaciona os modos, mesmo quando várias linhas viram uma. A numeração acompanha a fonte exibida. A atualização bem-sucedida substitui os mapas e descarta os recolhimentos antigos.
5. **Isolar conteúdo ativo.** O inventário identificou 2.994 entradas HTML/HTM. A [prévia estática](../../resources/js/documents/HtmlPreview.vue) reconstrói a página com elementos permitidos e política de conteúdo restritiva. Descarta scripts, manipuladores, formulários, frames, redirecionamentos, estilos e referências a recursos. Markdown resolve referências locais pela API do projeto. XML com DTD ou entidades externas fica em Raw. XSLT, Vue, Blade, PHP e notebooks nunca são executados. SVG abre como fonte e oferece uma prévia reconstruída com elementos permitidos, carregada como imagem isolada.
6. **Conter formatos complexos.** Limitar tempo, memória, pixels decodificados, quantidade de entradas, expansão e profundidade. Impedir travessia de caminhos, links e descompressão automática recursiva. Não carregar módulos, desserializar objetos executáveis nem abrir bases operacionais em modo de escrita. Separar confirmação de formato, prévia de conteúdo, inspeção técnica e simples download.
7. **Separar o salvamento.** Na fase posterior, usar ação de gravação própria com permissão no servidor, revisão opaca ligada à raiz, ao caminho e aos bytes, bloqueio e substituição atômica. Em conflito, preservar o rascunho para comparar ou recarregar. Proteger saída, troca de projeto e atualização com alterações pendentes. Edição genérica não substitui os fluxos de publicação do MadHive.

## Como validar e encerrar a meta

- Para cada família, testar arquivos de exemplo sem dados reais de clientes. Cobrir vazio, acentos, BOM, CRLF, UTF-8 inválido, NUL, conteúdo divergente, nome composto, ausência de extensão, limite exato e um byte acima. Confirmar os resultados 404, 413, 415 e 422 quando aplicáveis.
- Exercitar [contrato PHP](../../tests/Feature/ProjectFilePreviewTest.php), [seleção de formato](../../tests/Unit/documentFormats.test.mjs), [janelas](../../tests/Browser/documents.mjs) e [explorador](../../tests/Browser/workspace.test.mjs). Preservar compartilhamento e anexos como operações independentes.
- No navegador, verificar teclado, toque, busca, voltar, posição ao minimizar, troca de modo, arquivos homônimos, temas e três tamanhos de tela. Confirmar que prévias não fazem requisições externas nem alteram o projeto. Testar logs longos, código minificado, HTML malformado, XML com entidades, pacotes expansivos e documentos protegidos.
- Em cada marco, medir por **arquivo e extensão** o melhor resultado obtido em cada item. Separar leitura específica do formato, texto bruto, inspeção hexadecimal, prévia parcial, apenas metadados, indisponível por política e erro. Contar cada arquivo uma vez e medir também o recorte fora dos filtros. Download e metadados isolados não contam como abertura de conteúdo.
- A meta mínima é **um leitor funcional para cada tipo elegível**. Encerrar quando todas as 420 linhas tiverem destino documentado, cada formato elegível tiver exemplos de abertura aprovados e cada falha restante tiver motivo e decisão. Repetir o censo nas raízes autorizadas antes de declarar cobertura. Publicar a taxa de abertura sobre arquivos elegíveis, a parcela com leitor específico e as exclusões e falhas sobre o total.

## Método e limites do inventário

A coleta final ocorreu entre 12h37 e 12h39 de 31/12/2026, horário de Brasília. Duas enumerações e duas leituras de classificação coincidiram nas quantidades por sufixo. A árvore estava em uso e os tamanhos variaram entre passagens. O volume publicado vem da última leitura.

- Percorrer recursivamente, inclusive ocultos e ignorados pelo Git. Contar uma vez por caminho regular, sem deduplicar cópias nem abrir contêineres. Normalizar a caixa do último sufixo. Um ponto inicial isolado, como em `.gitignore`, integra o nome. Um ponto final forma um grupo separado.
- Foram enumerados 367.374 diretórios, incluindo a raiz. Cinco pastas em áreas temporárias negaram enumeração. Outras cinco entradas de arquivo puderam ser contadas, mas não lidas. Não foram seguidos 16 links ou junções de diretório, 15 com destino dentro da raiz e um fora. A contagem não inclui conteúdo inacessível.
- Verificar os primeiros 64 KiB, assinaturas conhecidas, bytes nulos, controles e codificação. Completar a leitura dos candidatos a texto até 2 MiB. Nos maiores, a classificação é amostral. Ao todo, 24.311 itens tiveram leitura parcial ou indisponível, incluindo binários reconhecidos pelo início. UTF-16/32 usa BOM ou indícios de UTF-16. O grupo legado reúne sequências sem UTF-8 válido, predominantemente ASCII e compatíveis com Windows-1252. Confirmar a codificação com o usuário antes de editar.
- Para reproduzir os recortes, aplicar a precedência **histórico → dependências → gerados → demais** aos componentes do caminho, sem diferenciar maiúsculas. Histórico inclui `.git`, `.svn`, `.hg`, `.bzr`. Dependências incluem `vendor`, `node_modules`, `bower_components`, `site-packages`, `.venv`, `venv`, `pods`, `third_party`, `third-party`, `.gradle`, `.m2`, `.nuget`, `packages-cache`. Gerados incluem `bin`, `obj`, `dist`, `build`, `target`, `out`, `coverage`, `__pycache__`, `.next`, `.nuxt`, `.cache`, `.tox`, `.angular`, `.sass-cache`, `.parcel-cache`, `.pytest_cache`, `.turbo`, `generated`, `temp`, `tmp`, `cache`, `.idea`, `.vs`, `release` e `debug`. Verificar exceções, pois alguns projetos usam esses nomes para fontes.
- Os CSVs usam UTF-8 e vírgulas. Em cada linha, texto provável, binários, vazios, inconclusivos e sem leitura somam o total. As demais contagens são recortes. A família e a etapa são hipóteses de planejamento. A cópia versionada substitui quatro sufixos específicos do ambiente por rótulos distintos, mantendo suas contagens. As grafias completas ficam no relatório local. Nenhum caminho individual, conteúdo ou credencial integra as tabelas.
