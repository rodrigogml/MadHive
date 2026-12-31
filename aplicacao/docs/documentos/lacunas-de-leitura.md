# O que ainda falta abrir no MadEditor

> [!NOTE]
> **Após a auditoria**, 398 dos 414 sufixos públicos passaram a aceitar duplo clique. São 243 com leitor definido pelo nome, 77 com [detecção pelo conteúdo](../documentos.md#formatos) e 78 com abertura direta em hexadecimal. Os arquivos sem extensão também usam o detector quando não têm leitor próprio. Permanecem 11 sufixos bloqueados e cinco com abertura manual (`.journal`, `.hit`, `.uncertain`, `.out` e `.worktree`).

A [lista de lacunas por extensão](lacunas-de-leitura.csv) e as tabelas abaixo preservam os resultados da auditoria de 31/12/2026 sobre o [inventário original](inventario-extensoes.csv) de `C:\x`. Na coluna **Diagnóstico**, os 57 sufixos marcados como **Manual · texto provável** agora abrem como texto. O detector cobre os sete marcados como **Manual · texto e hexadecimal estimados** e os 70 marcados como **Manual · só hexadecimal estimado**. Consulte o [registro compartilhado](../../resources/document-formats.json) para conferir a abertura atual.

## Abertura dos 418 sufixos na auditoria

Todos os 403 sufixos públicos permitidos tinham alguma opção de consulta. Em 139 deles era preciso usar o menu do arquivo. Em outros 78, o duplo clique abria somente o hexadecimal, com posições, bytes e caracteres ASCII.

| Abertura pelo nome | Sufixos | Arquivos na base original | Alcance |
| --- | ---: | ---: | --- |
| Leitor direto | 186 | 554.964 | 150 de texto, 3 de Markdown, 1 de PDF, 6 de imagem, 4 de fonte, 6 de áudio ou vídeo, 11 de pacotes, 2 de planilhas e 3 de SQLite |
| Hexadecimal direto | 78 | 90.048 | Inspeção de bytes e ASCII, incluindo `.pyc`, `.xsb`, `.class`, `.gz`, `.psd` e `.vsd` |
| Menu do arquivo | 139 | 5.032 | **Abrir como texto** ou **Abrir em hexadecimal**. Alguns nomes convencionais têm precedência sobre o sufixo. |
| Bloqueio por sufixo | 11 | 2.328 | O sistema recusa os três modos de abertura. |
| Sufixo privado | 4 | 8 | A [auditoria anterior](cobertura.md) confirmou hexadecimal manual. Os rótulos públicos preservam o anonimato. |

Os outros dois grupos são os **395.350 arquivos sem extensão**, cuja abertura depende do nome, e os **212 nomes terminados em ponto**, incompatíveis com o explorador no Windows. Os totais da tabela classificam nomes. O registro também pode vetar um arquivo pelo nome completo, prefixo ou uma extensão intermediária.

Dos 139 sufixos manuais, a [triagem da fase 3](cobertura-extensoes.csv) encontrou 57 com indícios de texto, 70 só com previsão de hexadecimal e 7 mistos (`.dat`, `.model`, `.body`, `.cache`, `.pth`, `.nib` e `.tmp`). Restaram quatro com arquivos vazios e um omitido por precaução. Pacotes mostram o índice, planilhas mostram valores armazenados e SQLite mostra o catálogo. Nenhuma dessas consultas garante a leitura integral do conteúdo interno.

## O que ficou sem leitura

- **Bloqueios intencionais.** Na base original havia 1.311 `.pem`, 808 `.enc`, 77 `.kdbx`, 60 `.keystream`, 44 `.secret`, 11 `.jks`, 9 `.crt`, 5 `.cer` e uma ocorrência de cada um dos sufixos `.env`, `.keystore` e `.pub`. Na nova coleta, 1.189 arquivos tinham um desses sufixos e outros 499 foram bloqueados pelas demais regras de nome.
- **Acesso e nomes.** Na nova coleta, 196 nomes terminavam em ponto. Cinco arquivos sem extensão falharam na leitura física, todos dentro das pastas filtradas. Cinco pastas não puderam ser enumeradas e 16 links ou junções foram ignorados. O conteúdo dessas pastas não entra nas contagens.
- **Sem confirmação de conteúdo.** A auditoria omitiu por precaução 1.448 arquivos, incluindo a única ocorrência de `.worktree`, uma configuração do Git. Isso não implica recusa pelo MadEditor. Havia ainda 7.319 arquivos vazios. Na fase 3, `.db-journal`, `.journal`, `.hit`, `.uncertain` e `.out` só tinham exemplos vazios.

## Resultados nos arquivos de trabalho

O recorte **fora dos filtros** exclui histórico, dependências e pastas geradas ou de ambiente, conforme os [critérios do censo](../../tools/cobertura/censo.py). Entre os arquivos permitidos e não vazios desse recorte, foram testados os de abertura manual e os que a triagem estimou exigir hexadecimal. Cada caso aparece uma vez no total abaixo.

| Resultado dos leitores | Arquivos |
| --- | ---: |
| Texto sem troca de codificação | 260 |
| Texto após selecionar Windows-1252 | 224 |
| Hexadecimal direto | 2.784 |
| Hexadecimal após recusa do leitor inicial | 823 |
| Sem resposta utilizável, inclusive em hexadecimal | 0 |
| **Total selecionado** | **4.091** |

Das 823 recusas, 15 foram por tamanho e 808 por incompatibilidade ou codificação. Em 38 destas, a codificação permaneceu inconclusiva. A leitura automática de texto falhou em 187 arquivos `.java` selecionados. Todos os 187 retornaram texto com Windows-1252. A conversão foi conferida contra os bytes do arquivo, sem garantir que a escolha reproduza todos os caracteres pretendidos pelo autor.

### Prioridades por impacto

1. **Identificar os dados por assinatura.** Dos 3.607 casos que terminaram em hexadecimal, 2.492 eram `.xsb` e 669 eram `.dat` (87,6% juntos). Os primeiros compartilhavam o prefixo `DA 7A BA BE`. A detecção já atende os sete sufixos mistos, incluindo `.dat` e `.model`. A interpretação específica de `.xsb` continua pendente.
2. **Duplo clique em texto implementado.** Os 57 sufixos correspondem a 687 arquivos do inventário original. No recorte, a leitura manual já funcionava para 27 arquivos `.in`, 22 `.component`, 12 `.mf` e 8 `.nlp`.
3. **Separar limites dos formatos sem visualizador.** Os 15 `.webp` recusados tinham assinatura WebP e excediam 5 MiB. Entre os formatos com apenas hexadecimal estavam 56 `.eot`, 36 `.swf`, 16 `.psd`, 13 `.gz`, 13 `.f4v`, 9 `.icns`, 8 `.vsd`, 4 `.psb` e 4 `.rar`. Já três `.png` recusados tinham conteúdo incompatível com a extensão, dois com indícios de texto e um com assinatura JPEG.

Em uma verificação adicional **dentro dos filtros**, os dois `.ear` excederam o limite de 128 MiB, um `.opus` tinha indícios de texto e 14 `.frag` ficaram sem texto confirmado. Dos cinco `.s`, dois retornaram texto com Windows-1252. Os outros três só foram lidos em hexadecimal. Esses 22 casos ficam fora da tabela acima.

## Como interpretar a lista

> [!IMPORTANT]
> A base original tinha 1.047.942 arquivos. O censo entre 17h30 e 17h31, horário de Brasília, enumerou 495.283, dos quais 61.741 fora dos filtros. A árvore estava em uso. Não havia exemplar de 79 dos 414 sufixos públicos nesse censo. Ausência na coleta não indica perda de suporte nem demonstra exclusão de arquivos.

- **Abertura por sufixo** compara [interface](../../resources/js/documents/documentFormats.ts) e [servidor](../../app/Project/Service/ProjectFilePreview.php) com um nome neutro em cada modo. Os 414 sufixos públicos coincidiram nos três modos. **Diagnóstico** usa a fase 3 para os perfis manuais e vazios, preservando os sufixos ausentes hoje.
- **Censo atual** usa os nomes, tamanhos e até 4.096 bytes iniciais por arquivo autorizado. A linha adicional `(agregado)` reúne dois itens sem associação pública individual. As colunas de hexadecimal estimado são projeções da [triagem](../../tools/cobertura/auditar.py).
- **Amostra inicial** registra uma [sondagem do serviço PHP](../../tools/cobertura/amostras.php) por grupo disponível entre 17h27 e 17h29. A seleção priorizou exemplos não vazios, fora dos filtros e próximos de 8 KiB. Foram 325 respostas, quatro delas de arquivos vazios. Em 35 casos o teste passou diretamente de 413 ou 415 para hexadecimal. **Nova tentativa por sufixo** registra outra seleção com o mesmo critério em 30 desses grupos. Cinco já não tinham exemplo. O serviço aceitou Windows-1252 em amostras de `.properties`, `.flf`, `.htm` e `.bas`.
- **Casos testados fora** reúne a seleção independente das 17h35–17h37. Foram verificados os caminhos por pasta com `ProjectFileAccess` e a primeira resposta dos leitores da aplicação. Para texto ambíguo, a verificação tentou Windows-1252 e ISO-8859-1 antes do hexadecimal. Havia dois candidatos sem extensão a mais que no censo das 17h30. Uma célula de teste em branco indica ausência de medição. As seleções podem se sobrepor e não devem ser somadas.

Os testes locais não garantem acesso pela conta web, renderização integral ou compatibilidade de codecs no navegador. O relatório omite caminhos individuais e conteúdo dos arquivos.
