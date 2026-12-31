# Plano de visualização dos arquivos do projeto

**Inventário de 31/12/2026 • base do levantamento `b8bac1b`**

O [cronograma em três fases](#cronograma-proposto) começa pela leitura de texto com ¶, acrescenta a formatação e a navegação por estrutura e termina com os demais formatos. A edição e as preferências de formatação ficam para depois da cobertura de leitura.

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

Hoje a IDE oferece abertura direta para TXT, MD, Markdown e PDF. Pelo nome, são 26.531 itens. **26.365** passaram na triagem local dos limites padrão, codificação ou cabeçalho. O número inclui vazios aceitos como texto e 308 PDFs com cabeçalho. Essa estimativa não comprova abertura pela API, decodificação de todos os PDFs ou acesso de uma conta a todos os projetos.

### Meta mensurável de texto

O denominador é fixo em 535.544 textos prováveis, excluídos os vazios. A projeção considera inicialmente UTF-8 até 2 MiB e mantém o limite de 1 MiB do Markdown interpretado. As colunas indicam o potencial técnico antes de validar permissões, nomes sensíveis e a abertura real. Não se deve contabilizar um documento duas vezes por ter modos Raw e Visualização.

| Marco | Adicionais | Acumulado | Parcela dos textos |
| --- | ---: | ---: | ---: |
| TXT e Markdown atuais, não vazios e compatíveis com a triagem de texto | 24.007 | 24.007 | 4,48% |
| Semana 2, Python, JavaScript e PHP | 347.384 | 371.391 | 69,35% |
| Semana 3, outros sete formatos da tabela | 99.576 | 470.967 | 87,94% |
| Semanas 4–5, demais extensões marcadas como texto | 32.216 | 503.183 | 93,96% |
| Semanas 4–5, teto adicional se todos os candidatos à inspeção forem aceitos | 28.206 | 531.389 | 99,22% |

Há **534.702** candidatos UTF-8 até 2 MiB ao todo. A diferença de 3.313 para o último marco inclui formatos que exigem outra decisão, como chaves, mídia com conteúdo divergente e arquivos acima do limite específico de Markdown. Entre os textos, 479 excedem 2 MiB, 103 sugerem UTF-16 ou UTF-32 e 266 sugerem codificação legada. Seis arquivos grandes também pertencem aos grupos de codificação especial.

## Cronograma proposto

A meta das **três fases de leitura** é oferecer ao menos um modo de consultar o conteúdo de cada formato elegível do inventário. A janela de documento, os atalhos de abertura e a retomada da leitura serão compartilhados. O usuário poderá abrir um texto assim que a leitura bruta estiver disponível, mesmo que a formatação da linguagem ainda esteja em desenvolvimento.

| Fase | Prazo estimado | Entrega verificável |
| --- | --- | --- |
| **1. Leitura de texto** | Semanas 1–6 | Abrir código, configurações, textos e logs em Raw. Buscar, ir à linha, copiar e inspecionar caracteres ocultos com **¶**. |
| **2. Formatação e navegação** | Semanas 7–12 | Alternar entre fonte original, fonte formatada e prévia quando aplicável. Percorrer a estrutura e recolher blocos sem perder a referência ao original. |
| **3. Demais formatos e cobertura** | Semanas 13–18 | Abrir imagens, mídia, documentos e dados binários. Verificar o resultado das 418 extensões e das duas categorias sem sufixo utilizável. |

Estimativa para uma pessoa desenvolvedora em dedicação integral, incluindo testes e documentação. As semanas da coluna **Etapa proposta** do inventário indicam a primeira abordagem de cada tipo. A fase 2 melhora leitores já disponíveis. Rever o prazo ao final de cada fase, principalmente conforme os custos dos formatadores e do isolamento de conteúdo ativo.

### Fase 1 — Leitura de texto

Começar pelo registro comum de formatos e pelos [dez formatos prioritários](#dois-critérios-para-ordenar-o-trabalho). Estender o mesmo leitor a scripts, SQL, Vue, Blade, Markdown alternativo, CSV, HTML, XML, esquemas, SVG e nomes especiais. Para conteúdo desconhecido, oferecer **Abrir como texto** sob demanda e validar os bytes antes da exibição.

Manter a abertura pela lista, busca, Enter, duplo clique ou toque e menu de contexto. Incluir leitura por trechos, acesso ao fim de logs, detecção de BOM e escolha explícita de codificação em casos duvidosos. Tratar fronteiras entre caracteres multibyte e informar arquivos vazios, inacessíveis ou incompatíveis.

**¶ Mostrar caracteres ocultos** ficará ao lado de **Números de linha** e **Quebrar linhas**, inicialmente desativado. Terá nome acessível, estado pressionado e acionamento por teclado ou toque. A escolha será preservada ao minimizar e restaurar a janela.

| Sinal | O que o leitor mostra |
| --- | --- |
| `·` | Cada espaço, inclusive no fim da linha. |
| `→` | Uma tabulação, mantendo a largura do recuo. |
| `¶` | Um fim de linha gravado no arquivo. Identificar LF, CRLF ou CR, inclusive quando misturados. CRLF recebe uma única marca. |
| `NBSP` e `ZWSP` | Espaço não separável e espaço de largura zero, com indicação discreta do tipo. |

As marcas são uma camada visual. Não entram na seleção, na busca, na cópia ou no download. **Quebrar linhas** apenas ajusta o texto à largura da janela. A continuação conserva o número da linha e não recebe marca de fim de linha. Se o arquivo terminar sem quebra, a última linha fica sem `¶`.

**Aceite.** Alternar ¶ e a quebra visual em um arquivo com tabulações, espaços finais e fins de linha misturados. Conferir a seleção parcial, o texto copiado e a última linha com e sem terminador. Preservar os leitores de Markdown e PDF e comparar a leitura de arquivos autorizados com a [cobertura projetada](#meta-mensurável-de-texto).

### Fase 2 — Formatação e navegação

A barra de leitura mostrará apenas os modos que fizerem sentido para o documento. Um único padrão do MadHive por linguagem será aplicado em memória, sem configuração inicial pelo usuário.

| Modo | Uso |
| --- | --- |
| **Raw** | Conferir a fonte original, inclusive recuos e quebras. É a abertura padrão de texto simples e logs. |
| **Formatado** | Ler a fonte com realce, recuos e quebras organizados pelo MadHive. É a abertura preferencial para código, JSON, HTML, XML e esquemas com formatador disponível. |
| **Visualização** | Ler o resultado interpretado. Markdown mantém a abertura nesse modo. HTML oferece uma página estática isolada e CSV pode oferecer uma tabela. |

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

O padrão reúne expressões curtas, divide condições longas em pontos válidos e recua blocos aninhados. A largura do painel controla apenas a quebra visual. Redimensionar a janela não deve refazer a formatação. O botão ¶ permanece disponível nos modos de fonte. Em **Formatado**, distinguir os recuos gerados e usar `↵` nas quebras criadas pelo formatador. **Raw** permite conferir todas as marcas originais. A prévia interpretada oculta esse controle.

- **Código.** Priorizar JS/TS, Java, PHP e Python. Usar a sintaxe de cada linguagem para realçar e recolher classes, funções, condições e ramos `if/else`. Preservar comentários, literais e quebras significativas, inclusive a indentação de Python.
- **Marcação e esquemas.** Indentar elementos, agrupar atributos e navegar por tags, tipos e propriedades em HTML, XML, XSD e JSON Schema. Preservar texto misto, CDATA, `xml:space="preserve"` e blocos como `pre`. A fonte HTML formatada mostra as tags. A prévia estática mostra a página.
- **Dados e Markdown.** Permitir recolher objetos e listas JSON, percorrer registros JSONL e navegar por títulos Markdown no Raw e na prévia. Preservar a ordem dos campos, os valores literais e as âncoras de títulos repetidos.

O painel **Estrutura** usa uma árvore recolhível. Selecionar um nó expande seus ancestrais, leva o foco ao trecho e destaca o destino. Ao trocar de modo, manter o mesmo elemento ou o bloco de origem mais próximo. Em telas estreitas, a árvore abre sob demanda. A cópia usa o texto do modo selecionado, sem marcas visuais. Formatar nunca grava o arquivo nem altera o download.

**Aceite.** Testar código minificado e multilinha, chaves dentro de strings, XML com texto intercalado, esquemas aninhados e HTML com conteúdo ativo. Conferir o destino do mesmo símbolo nos diferentes modos. Se a análise for insegura, exceder os limites ou falhar, manter o Raw legível e explicar a indisponibilidade da formatação.

### Fase 3 — Demais formatos e cobertura

- **Imagens, mídia e fontes.** Começar por PNG, JPEG, GIF e WebP. Há 22.739 candidatos pela extensão, assinatura e limite de 5 MiB. Acrescentar zoom, dimensões, SVG isolado, amostra de fonte e reprodução local quando suportada.
- **Pacotes, planilhas e documentos.** Listar ZIP, JAR e pacotes afins sem extrair no projeto. Priorizar as 282 planilhas XLSX/XLSM, com abas e valores armazenados, sem executar macros ou fórmulas. Manter o PDF atual.
- **Bancos e binários.** Avaliar catálogos SQLite em cópia somente leitura. Para formatos sem leitor específico, oferecer inspeção hexadecimal paginada, com posições e limite de bytes quando permitido. Isso inclui a avaliação dos 56.780 `.pyc`, 9.272 `.xsb` e 9.173 `.class`, sem executar os artefatos.

**Aceite.** Aplicar os [critérios de encerramento](#como-validar-e-encerrar-a-meta) às 420 linhas do inventário. Separar a cobertura por leitor específico, texto bruto e inspeção binária. Se um item elegível continuar apenas com metadados ou download, registrar a lacuna de leitura.

### Depois dos visualizadores

As preferências de formatação automática poderão incluir largura de linha, recuo e disposição de condições e chaves. Validar primeiro o padrão do MadHive com exemplos reais. A personalização não é necessária para concluir as três fases.

A primeira edição de texto continua prevista para um ciclo posterior, estimado em quatro semanas. Começar por UTF-8 pequeno e Markdown com rascunho, detecção de conflitos e salvamento seguro. A formatação de leitura só poderá virar alteração do arquivo por uma ação explícita de edição.

## Decisões para a implementação

1. **Resolver ao abrir.** Compartilhar uma descrição declarativa entre [cliente](../../resources/js/documents/documentFormats.ts) e [servidor](../../app/Project/Service/ProjectFilePreview.php). Resolver nome exato, padrão composto e extensão simples, nessa ordem. O [ícone](../iconografia.md) identifica o item. O servidor decide o que pode entregar. Não ler o conteúdo de milhares de itens para montar uma pasta.
2. **Conservar o limite do projeto.** Reutilizar o POST autenticado de prévia, sessão, origem, CSRF, acesso ao arquivo regular, resposta privada e limites por leitor. A inspeção de um desconhecido exige ação explícita. Recusar saídas da raiz, junções e mudanças de arquivo durante a leitura. Proteger nomes como `.env*`, chaves privadas e cofres antes da regra genérica. Não registrar conteúdo, buscar recursos externos ou enviar dados a especialistas.
3. **Preservar o Raw.** O [leitor atual](../../resources/js/documents/TextViewer.vue) normaliza CRLF e CR para LF e mede um único nó de texto para numerar linhas. Guardar a fonte imutável e identificar os terminadores antes dessa normalização. Desenhar as marcas em camada separada, fora do texto selecionável e da leitura por tecnologia assistiva. Em textos grandes, limitar memória, cancelar pedidos antigos e detectar rotação do log.
4. **Mapear posições por versão.** Na [janela de leitura](../../resources/js/documents/DocumentWindow.vue), representar o modo ativo explicitamente. Cada nó da estrutura terá identificador, tipo, rótulo, intervalo de origem e filhos. Associar os trechos formatados e interpretados à origem para sincronizar rolagem, busca e navegação mesmo quando várias linhas virarem uma. Numerar as linhas da fonte exibida e permitir localizar o trecho correspondente no Raw. Invalidar os mapas após uma atualização bem-sucedida.
5. **Isolar conteúdo ativo.** Para as 2.994 entradas HTML/HTM, gerar uma representação estática por lista de elementos e atributos permitidos. Retirar scripts, manipuladores, formulários, frames, redirecionamentos e carregamentos CSS ou externos. Renderizar sem privilégios, com política de conteúdo restritiva. Resolver referências locais exclusivamente pela API do projeto. XML sem DTD, entidades externas ou XSLT executável. SVG inicialmente como texto e, na prévia, rasterizado ou isolado. Vue, Blade, PHP e notebooks nunca são executados.
6. **Conter formatos complexos.** Limitar tempo, memória, pixels decodificados, quantidade de entradas, expansão e profundidade. Impedir travessia de caminhos, links e descompressão automática recursiva. Não carregar módulos, desserializar objetos executáveis nem abrir bases operacionais em modo de escrita. Separar confirmação de formato, prévia de conteúdo, inspeção técnica e simples download.
7. **Separar o salvamento.** Na fase posterior, usar ação de gravação própria com permissão no servidor, revisão opaca ligada à raiz, ao caminho e aos bytes, bloqueio e substituição atômica. Em conflito, preservar o rascunho para comparar ou recarregar. Proteger saída, troca de projeto e atualização com alterações pendentes. Edição genérica não substitui os fluxos de publicação do MadHive.

## Como validar e encerrar a meta

- Para cada família, testar arquivos de exemplo sem dados reais de clientes. Cobrir vazio, acentos, BOM, CRLF, UTF-8 inválido, NUL, conteúdo divergente, nome composto, ausência de extensão, limite exato e um byte acima. Confirmar os resultados 404, 413, 415 e 422 quando aplicáveis.
- Exercitar [contrato PHP](../../tests/Feature/ProjectFilePreviewTest.php), [seleção de formato](../../tests/Unit/documentFormats.test.mjs), [janelas](../../tests/Browser/documents.mjs) e [explorador](../../tests/Browser/workspace.test.mjs). Atualizar os testes que hoje recusam explicitamente código ou imagem apenas quando o leitor correspondente estiver pronto. Preservar compartilhamento e anexos como operações independentes.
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
