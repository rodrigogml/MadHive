# Cobertura de leitura por extensão

Consulte também a [revisão das lacunas do MadEditor](lacunas-de-leitura.md), que separa bloqueios, abertura manual, consulta hexadecimal e limitações dos leitores.

Em 31/12/2026, entre 15h07min23s e 15h14min58s (Brasília), o censo de `C:\x` encontrou **1.049.137 arquivos regulares**. Foram 1.195 arquivos a mais que os 1.047.942 itens da base. A árvore estava em uso durante as duas coletas.

> [!IMPORTANT]
> A [tabela por extensão](cobertura-extensoes.csv) separa a triagem física dos testes de abertura. O serviço PHP confirmou **501 de 501 amostras** (100%), incluindo 213 de 213 no recorte fora dos filtros. Em 42 casos, a confirmação veio pelo hexadecimal após uma recusa inicial. Essa taxa vale apenas para os exemplos escolhidos. Ainda falta medir a abertura por conta nas raízes cadastradas.

## Resultados do censo

| Resultado previsto | Todos os arquivos | Fora dos filtros |
| --- | ---: | ---: |
| Específico | 56.454 | 18.874 |
| Texto | 511.758 | 44.836 |
| Parcial | 475 | 34 |
| Hexadecimal | 460.420 | 4.863 |
| Vazio | 14.992 | 3.062 |
| Restrito | 3.015 | 849 |
| Precaução | 1.806 | 17 |
| Nome inválido | 212 | 188 |
| Erro | 5 | 0 |
| **Total** | **1.049.137** | **72.723** |

Para estimar a cobertura de conteúdo, descontamos os arquivos vazios e as 5.033 exclusões por restrição, precaução ou nome inválido (0,48% do total). Mantivemos os erros no denominador. Dos **1.029.112 arquivos potencialmente elegíveis**, 1.029.107 apresentaram pelo menos uma via de leitura estimada (99,9995%). A parcela com leitor específico foi de 5,49%. Fora dos filtros, as mesmas proporções foram de 100% e 27,51% sobre 68.607 itens.

A varredura percorreu 367.509 pastas. Ignorou 16 links ou junções e registrou 5 erros de enumeração de pasta. O total exclui conteúdo inacessível à enumeração. De 79.467.997.321 bytes lógicos, a triagem leu 2.499.774.255. Em 431.588 arquivos, a leitura foi parcial.

## Aberturas verificadas

A verificação cobriu 407 das 420 linhas originais e um sufixo novo, registrado à parte sem revelar seu nome. Das 501 amostras, 155 usaram comando manual e 40 verificaram o estado vazio.

| Resposta final do serviço | Amostras | Fora dos filtros |
| --- | ---: | ---: |
| Texto | 244 | 108 |
| Hexadecimal | 207 | 73 |
| Parcial | 14 | 6 |
| Pacote | 10 | 7 |
| Imagem | 7 | 7 |
| Mídia | 5 | 3 |
| Markdown | 4 | 1 |
| Fonte | 4 | 3 |
| SQLite | 3 | 2 |
| Planilha | 2 | 2 |
| PDF | 1 | 1 |
| **Total** | **501** | **213** |

## Decisões e lacunas

- **407 linhas da base tiveram resposta do serviço.** Em 402 houve exemplos não vazios. Nas linhas `.db-journal`, `.journal`, `.hit`, `.uncertain` e `.out`, os 348 arquivos encontrados estavam vazios. A coleta verificou o estado vazio. A inspeção de conteúdo nesses cinco sufixos foi exercitada à parte com bytes artificiais.
- **13 linhas da base ficaram sem amostra física de conteúdo.** Onze correspondem a sufixos bloqueados pelo registro. O grupo de nomes terminados em ponto é incompatível com o Windows. A única ocorrência de `.worktree` era uma configuração privada do Git. Sua exclusão foi uma precaução do auditor.
- **Quatro sufixos locais e um novo.** Os quatro rótulos privados do inventário original tiveram exemplos de inspeção hexadecimal. O sufixo adicional teve um único arquivo com assinatura JPEG, confirmado pelo leitor de imagens.
- **42 recusas iniciais em 38 linhas.** Cinco respostas 413 e 37 respostas 415 deram lugar à inspeção de bytes pelo comando explícito. Os menores exemplos de GIF e WAV com assinatura reconhecível não passaram na validação do serviço. Um HTM que parecia texto no início também foi rejeitado. Outros exemplares de GIF, WAV e HTM abriram no leitor previsto. As duas respostas de cada par continuam na tabela.
- **Limites da evidência.** Os cinco erros de leitura física ocorreram em arquivos sem extensão dentro dos filtros. Eles representam cerca de 0,0005% do total. O ensaio não encontrou caso limitado a metadados ou download entre as amostras abertas. O hexadecimal permite inspecionar bytes, sem interpretar a aplicação que gravou o arquivo. Os resultados das três leituras de catálogos SQLite foram reconfirmados após a mudança para cópia temporária isolada, sem dupla contagem.

Os [testes complementares da API](../../tests/Feature/ProjectFilePreviewTest.php) verificam a resposta hexadecimal `00ff41` para cada um dos cinco sufixos encontrados apenas em arquivos vazios. Para `exemplo.worktree`, verificam as opções explícitas de texto e hexadecimal sem ler a configuração real do Git. Esses seis exemplos fictícios ficam fora das 501 amostras reais.

A separação dos 4.821 arquivos omitidos por segurança usou uma segunda enumeração de nomes, sem leitura de conteúdo. Os 3.015 casos do registro foram conferidos por linha e recorte contra as exclusões da coleta inicial. Os 1.806 restantes correspondem às precauções adicionais do auditor. Os dados refletem essas passagens sucessivas por uma árvore ativa.

## Como interpretar a tabela

O [CSV de cobertura](cobertura-extensoes.csv) mantém os rótulos e a ordem do [inventário inicial](inventario-extensoes.csv). **Base** reproduz a contagem de arquivos daquela coleta. Uma linha adicional agrega um novo sufixo sem revelar seu valor. **Atual** conta os caminhos regulares observados na nova varredura. As colunas terminadas em **fora** aplicam a mesma classificação ao [recorte sem histórico, dependências e gerados](plano-de-visualizacao.md#método-e-limites-do-inventário). Ele é parte do total.

O [censo](../../tools/cobertura/censo.py) enumera inclusive pastas ocultas, ignora links e junções e não extrai arquivos de pacotes. Cada caminho entra uma vez. Quando a leitura é permitida, coleta no máximo 4.096 bytes iniciais. Cada arquivo recebe um único [resultado estimado](../../tools/cobertura/auditar.py).

| Resultado | Evidência e alcance |
| --- | --- |
| Específico | Markdown com amostra textual ou assinatura compatível com o leitor de PDF, imagem, mídia, fonte, pacote, planilha ou catálogo SQLite. Considera o limite padrão de tamanho. Um pacote conta pela leitura do diretório de entradas. |
| Texto | Amostra UTF-8 sem os controles rejeitados pela triagem. Inclui nomes desconhecidos com abertura manual. Código, HTML, XML e tabelas de texto entram aqui porque a análise da interface depende do conteúdo integral. |
| Parcial | Texto acima de 2 MiB ou Markdown acima de 1 MiB, aptos à leitura por trechos. |
| Hexadecimal | Inspeção de bytes prevista para os demais arquivos permitidos, inclusive quando a extensão diverge da assinatura. A triagem é conservadora com textos em outras codificações. |
| Vazio | Arquivo acessível de zero bytes. O estado vazio é medido em separado. |
| Restrito | O nome, prefixo ou uma das extensões consta das [regras de bloqueio do leitor](../../resources/document-formats.json). A API não oferece leitura do conteúdo. |
| Precaução | O auditor omite por prudência nomes com sinais de credenciais, pastas sensíveis, configurações privadas do Git e itens que exigiriam recuperação remota. É uma exclusão adicional da coleta. |
| Nome inválido | Nome terminado em ponto, incompatível com o [explorador no Windows](../../app/Project/Service/ProjectDirectory.php). |
| Erro | Arquivo enumerado, mas sem leitura confirmada durante a coleta. |

O levantamento usa os limites de [leitura da aplicação](../documentos.md#contrato-de-leitura). Uma assinatura compatível ainda pode corresponder a um arquivo danificado, protegido, complexo demais ou dependente de um codec. Os números da triagem não confirmam decodificação, formatação, renderização ou acesso pela conta web.

## Verificação com o serviço PHP

O auditor escolhe uma amostra para cada combinação presente de linha do inventário e resultado elegível. Dá preferência aos arquivos fora dos filtros, depois aos gerados, às dependências e ao histórico. Dentro do grupo, prioriza arquivos menores. Se um exemplo de texto ou de leitor específico exigir a alternativa hexadecimal, o auditor também testa outra amostra disponível, conservando ambos os resultados. Cada exemplo representa somente o caminho testado. A amostra é dirigida e não permite extrapolar uma taxa de sucesso do serviço para o disco inteiro.

A [sondagem em PHP](../../tools/cobertura/amostras.php) inicializa a aplicação pela linha de comando. Usa a pasta de primeiro nível como projeto temporário em memória e chama [ProjectFilePreview::read](../../app/Project/Service/ProjectFilePreview.php), incluindo as verificações de pasta, nome e permissão. Dispensa cadastro de projeto, requisições de rede e gravação nos arquivos de origem.

- Texto e Markdown passam por comparação com os bytes lidos ou com a conversão da primeira página. No hexadecimal, o teste compara os bytes devolvidos com os primeiros 4 KiB do arquivo.
- Para PDF, mídia, fontes e imagens, verifica a resposta binária e a leitura inicial. Para pacotes, planilhas e SQLite, verifica a estrutura da primeira resposta com as entradas, linhas ou catálogo.
- **Resultado PHP** mostra a categoria prevista, o recorte e a resposta observada. **Manual** identifica a escolha explícita de texto ou hexadecimal. Se o leitor inicial recusar o arquivo por tamanho ou formato, o teste registra o código 413 ou 415 e solicita a alternativa hexadecimal no mesmo caminho. Essa segunda tentativa não cria uma nova amostra.

## Reprodução e privacidade

O inventário público mantém os quatro sufixos locais anonimizados. A reprodução integral exige o CSV original sob guarda local. O auditor confere a ordem e todas as demais colunas antes de associar os quatro rótulos. Caminhos de amostras permanecem em memória e chegam ao PHP por um canal privado. O relatório contém apenas agregados, nomes de leitores e resultados. Não publique a correspondência privada nem o CSV original.

Com Python 3.12 ou posterior, PHP e as dependências da aplicação disponíveis, execute em `aplicacao/` apenas para uma raiz autorizada. O segundo comando substitui a tabela de cobertura. Revise as diferenças e atualize os resultados desta nota após a execução.

```powershell
python -B -X utf8 tools/cobertura/test_auditoria.py
python -B -X utf8 tools/cobertura/auditar.py C:\x $env:INVENTARIO_LOCAL --workers 7
```
