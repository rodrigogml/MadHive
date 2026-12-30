# Busca de cartões e acesso dos especialistas

> [!NOTE]
> Parecer de arquitetura e ensaio local de recuperação. A [descoberta progressiva](descoberta-progressiva.md) já mediu o volume das entradas preparadas. Aqui medimos se o cartão esperado foi encontrado antes de enviar qualquer contexto ao especialista. A busca vetorial ainda não está integrada ao MadHive.

## Quem faz o quê

| Componente | Responsabilidade |
| --- | --- |
| MadHive, aplicação PHP | Lê o catálogo, monta índices, resolve referências e contextos, oferece consultas, confere cobertura e publica alterações aprovadas. |
| Discovery Briefing | Especialista do MadHive que conduz a entrevista e cuida do conteúdo do Briefing do projeto. Interpreta a fala, verifica a suficiência e propõe decisões. |
| Hexa | Especialista do MadHive que faz a curadoria da base corporativa. Examina definições, dependências e lacunas. Sua participação é pontual. |
| BigHeads | Define o contrato de execução e fornece a biblioteca utilizada pelo [executor do MadHive](../execucao-de-especialistas.md). Os pacotes de especialistas residem em `specialists/` no próprio MadHive. |

### Duas formas de leitura

**Antes da chamada**, o PHP prepara os dados pertinentes ao pedido. Essa é a forma compatível com o piloto. Hoje o [leitor do Briefing](../../aplicacao/app/Briefing/Service/DiscoveryRepertoire.php) aceita uma referência ou uma revisão geral. A seleção automática de lotes continua em estudo.

**Durante a execução**, a proposta é dar aos especialistas acesso direto a uma ferramenta de leitura do catálogo. Uma busca recebe intenção e escopo, devolve candidatos curtos e permite obter as fichas e os vínculos pelos IDs. O servidor resolve a revisão, as permissões e as extensões habilitadas. O Discovery pode ler a base sem convocar a Hexa. A Hexa pode usar a mesma ferramenta para investigar sobreposições e consumidores.

Hoje as instruções do [Discovery](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) e da [Hexa](../../specialists/knowledge/mh-hexa-knowledge-curator/specialist.md) limitam ambos aos dados recebidos. Oferecer a leitura durante a execução exige registrar uma ferramenta no ambiente do executor e permitir seu uso nesses pacotes. A consulta interna é separada da resposta final e dos blocos de interação com o criador. Uma retomada de `needs_creator` no piloto mantém o recorte original.

## Organização e recuperação

A árvore e os vínculos explícitos preservam a organização editorial. O repertório determina a cobertura de cada trabalho. A busca sugere material adicional para interpretar a fala ou localizar usos semelhantes. A Hexa pode consultar cartões semanticamente próximos antes de propor outro. Similitude não basta para fundir decisões, conceder acesso ou escolher um destino de escrita.

1. **Indexar por programa.** Após uma [publicação confirmada](../../aplicacao/app/Conversation/Service/ApprovedCardPublication.php), enfileirar no Laravel a atualização da definição afetada. Oferecer reconstrução e reconciliação para importações por Git, exclusões e recuperação de falhas. Ler o [catálogo validado](../../aplicacao/app/Knowledge/Service/KnowledgeCatalog.php), inclusive fichas fora da árvore. Separar o conteúdo corporativo das extensões por projeto.
2. **Separar texto de metadados.** Manter um registro por definição e origem. Identificar o vetor pelo conteúdo semântico, modelo e versão de preparação. A [revisão de curadoria](../../aplicacao/app/Knowledge/Service/CardReview.php) inclui posição, consumidores e templates. Uma alteração de pergunta pode preservar a versão do módulo. Recalcular o vetor quando o texto mudar. Atualizar apenas os metadados ao reordenar uma seção sem alterar o texto.
3. **Preservar a recuperação exata.** Resolver IDs, vínculos obrigatórios e destinos por referência. Aplicar escopo e versão antes de selecionar resultados. Na busca livre, combinar texto e significado. Enviar ao especialista o conjunto relevante uma única vez por destino. Uma consulta que já chega com referência inequívoca pode dispensar embeddings.
4. **Manter a cobertura independente.** Descoberta usa um [núcleo fixo de abertura](../discovery/abertura.md). Investigar detalhes no conjunto complementar. A mesma ficha em diferentes contextos pode exigir respostas distintas. Falha ou atraso do índice vetorial conserva a resolução exata e a busca textual. Descartar resultados de revisões obsoletas.
5. **Separar conhecimento de instruções.** O manifesto, o contrato, as permissões e as instruções obrigatórias entram explicitamente. Podem ser pesquisáveis os exemplos e orientações de domínio complementares. Um trecho recuperado tem origem e finalidade delimitadas. A busca não altera autoridade nem transforma texto do projeto em regra do especialista.

### Decisão de persistência e comparação no piloto

> [!IMPORTANT]
> **Decisão aprovada.** O piloto usará o MySQL Community 9.7.2 como único banco. O MadHive fará a comparação vetorial exata em PHP, por produto escalar de vetores normalizados em L2, equivalente à similaridade de cosseno. A busca combinará os resultados semânticos e textuais. A implementação do índice continua pendente.

As definições versionadas são a fonte de verdade. O índice será reconstruível. Guardar os vetores no MySQL junto à revisão do conteúdo e à identificação do modelo. Comparar apenas vetores do mesmo modelo, versão e dimensão. Filtrar pelo escopo aplicável e manter o conjunto pertinente em memória, evitando transferir todo o catálogo a cada chamada. Uma consulta sem palavras em comum com o cartão continua elegível para a busca semântica. A geração dos embeddings permanece independente do armazenamento. Nesta etapa dispensamos a migração de banco e a dependência de `DISTANCE()`.

O [manual do MySQL 9.7](https://dev.mysql.com/doc/refman/9.7/en/vector-functions.html) reserva a função SQL `DISTANCE()` para MySQL AI e HeatWave no OCI. A distribuição comercial convencional também não inclui a função. O [MySQL AI 9.7](https://dev.mysql.com/doc/mysql-ai/9.7/en/mysql-ai-platforms.html) exige licença Enterprise, Oracle Linux 8 ou RHEL 8, 32 núcleos lógicos ou virtuais, 128 GB de RAM e 512 GB de armazenamento. A [lista global da Oracle de 11 de setembro de 2025, página 2](https://www.oracle.com/europe/a/ocom/docs/corporate/pricing/mysql-pricelist-183985.pdf#page=2) indicava US$ 625 anuais por licença de processador, com mínimo de oito por servidor para o item MySQL AI. É um valor histórico e a licença Enterprise precisa ser considerada à parte.

O [OCI Always Free](https://docs.oracle.com/en-us/iaas/mysql-database/doc/features-mysql-heatwave-service.html) oferece uma instância gratuita sujeita a limites. A documentação técnica exclui Vector Stores. Essa restrição, por si só, não esclarece a disponibilidade da função SQL isolada nessa modalidade. Uma migração para a nuvem dependeria de validação específica.

### Verificação local da alternativa em PHP

Consultas somente de leitura devolveram vetores de 384 componentes em 1.536 bytes na instalação atual. A comparação em PHP 8.5.11 reproduziu as similaridades esperadas de 1, 0,6, 0 e −1 para quatro pares normalizados, com tolerância de 0,000001. Em um ensaio separado, usamos vetores sintéticos de 384 componentes em ponto flutuante de 32 bits já em memória. Cada consulta decodificou os vetores, calculou os produtos escalares e conservou o maior resultado.

| Vetores candidatos | Mediana de cinco execuções após aquecimento |
| ---: | ---: |
| 34 | 0,27 ms |
| 3.400 | 26,22 ms |
| 34.000 | 263,49 ms |

O ensaio não inclui leitura do banco, geração do vetor da consulta, classificação textual, fusão ou concorrência. A decisão deve ser revista com a latência de ponta a ponta, a memória por processo, a concorrência e a cobertura em consultas reais. Se a varredura linear se tornar um gargalo, comparar um índice auxiliar como o Qdrant, que oferece [filtragem por metadados](https://qdrant.tech/documentation/search/filtering/) e [consultas híbridas](https://qdrant.tech/documentation/search/hybrid-queries/). O ensaio de relevância abaixo usou o [modo local do cliente](https://github.com/qdrant/qdrant-client#local-mode).

## Ensaio em português

Usamos os 34 cartões corporativos locais, 20 frases com um alvo escolhido antes do teste e quatro casos sem cartão específico. O modelo [multilingual-e5-small](https://huggingface.co/intfloat/multilingual-e5-small) foi executado localmente em ONNX quantizado, com vetores de 384 dimensões. A consulta usou Qdrant em memória. A classificação por cosseno foi conferida contra busca exata nos três primeiros resultados. Nenhum texto do catálogo foi enviado a APIs externas.

| Acertos entre os três primeiros | Texto BM25 | Vetores | Combinação |
| --- | ---: | ---: | ---: |
| 34 cartões atuais, 20 consultas | 6/20 | 11/20 | 11/20 |
| Mesmos cartões, com o guia original associado às oito dimensões em memória | 10/20 | 12/20 | 14/20 |
| 12 consultas de aprofundamento dentro dos 34 cartões atuais | 6/12 | 9/12 | 9/12 |
| Mesmas 12 consultas, pesquisando os 26 cartões complementares | 6/12 | 9/12 | 11/12 |

Acrescentar o guia ajudou a encontrar as dimensões iniciais, mas a combinação caiu de nove para oito acertos nos doze aprofundamentos. Textos amplos competiram com fichas especializadas. A recomendação é conservar a cobertura inicial por referência, indexar orientações curtas por objetivo e buscar detalhes separadamente. Uma fala nova ainda pode revisar uma decisão inicial.

> [!IMPORTANT]
> Amostra exploratória, com um único alvo por frase, escolhida manualmente. O ensaio mede posição do resultado. Não mede qualidade de entrevista, taxa de acerto em produção, escala ou custo de inferência. A comparação final muda o universo pesquisado e pressupõe que a abertura já está coberta. Os números não justificam automatizar decisões pela primeira ocorrência.

### Como repetir e interpretar

- Ordenar os cartões por ID. Concatenar título, intenção, pergunta e o exemplo de resposta suficiente. Na segunda variante, associar a cada um dos oito cartões a seção correspondente do guia original, sem as regras gerais e sem marcadores de Markdown. O projeto de referência foi apenas consultado.
- Para o texto, usar BM25 Okapi, termos normalizados sem acentos, remoção de palavras funcionais frequentes e radicais Snowball para português. Para os vetores, usar os prefixos `query: ` e `passage: `, média com máscara e normalização L2. Modelo na revisão `614241f622f53c4eeff9890bdc4f31cfecc418b3`, arquivo `model_qint8_avx512_vnni.onnx`.
- Combinar no processo local até dez candidatos por lista, descartando pontuação textual não positiva. A fusão RRF soma `1 / (10 + posição)` por lista, contando a partir de 1 e desempatando por ID. Este parâmetro é experimental. Para a última variante, retirar os oito cartões iniciais antes de montar os índices complementares.
- As posições abaixo são contadas desde 1. Um traço indica ausência da lista considerada. As colunas **Guia** e **Detalhes** mostram a posição na busca combinada de cada variante. As oito primeiras frases representam as dimensões da abertura.

<details>
<summary>Parâmetros locais para reprodução</summary>

O ensaio temporário usou Python 3.12, `rank-bm25 0.2.2` com parâmetros padrão, `snowballstemmer 3.2.1`, `onnxruntime 1.32.0`, `tokenizers 1.0.1`, `numpy 2.5.5` e `qdrant-client 1.21.0`. O texto para BM25 foi convertido para minúsculas, normalizado em NFKD e reduzido a termos alfanuméricos ASCII de pelo menos dois caracteres. Antes da radicalização foram removidos os termos experimentais abaixo.

`a antes ao aos as cada com como da das de depois do dos e ele em esta eu ha isso ja la mais na nao nas no nos num numa o os ou outra outro para pela pelas pelo pelos pode por precisa quais qual quando que quem sao se ser so sobre tem ter todo todos tudo um uma umas uns vai vamos`

O ensaio usou lotes de oito textos no modelo e nenhuma alteração de treinamento. Os 34 documentos vieram dos módulos de `definitions/cards/`. Na comparação de detalhes usamos as 12 últimas consultas com alvo e mantivemos os quatro controles fora do cálculo de acerto.

</details>

| Frase usada | Alvo | Texto | Vetor | Híbrida | Guia | Detalhes |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Afinal, que dor de quem vende no balcão a gente está tentando eliminar? | `product.purpose` | — | 4 | 4 | 1 | n/a |
| Além dos caixas, quem dá a palavra final quando o pessoal discorda? | `product.actors` | — | 2 | 2 | 1 | n/a |
| O caixa usa a maquininha, o supervisor abre no navegador e o estoquista só tem celular. | `operation.channels` | — | 2 | 3 | 1 | n/a |
| Se só der para lançar uma parte este mês, o que tem que sair no dia um? | `product.priorities` | — | 6 | 9 | 2 | n/a |
| A verba só cobre duas pessoas até setembro. | `operation.constraints` | — | 24 | — | — | n/a |
| A empresa obriga todo mundo a usar Java e o banco que já existe. | `engineering.context` | — | 11 | — | 1 | n/a |
| Como provamos que o sistema aguenta a fila na Black Friday sem travar? | `engineering.quality` | — | 27 | — | — | n/a |
| Daqui a um ano esperamos levar a solução a todas as filiais. | `product.outlook` | — | 15 | — | 3 | n/a |
| O operador precisa se identificar antes de entrar? | `access.authentication` | 2 | 1 | 1 | 1 | 1 |
| Como o ERP sabe que é o serviço de faturamento que está chamando e não outro programa? | `machine.authentication` | 1 | 10 | 2 | 3 | 3 |
| Vários vendedores vão dividir a mesma calculadora no balcão. | `access.multiple-users` | 1 | 2 | 1 | 1 | 1 |
| O árabe precisa começar do outro lado da tela. | `language.rtl` | — | 1 | 2 | 2 | 2 |
| Começamos em português, mas quero que depois dê para traduzir tudo. | `language.multilingual` | — | 3 | 3 | 3 | 2 |
| Quais idiomas estarão disponíveis no lançamento? | `language.locales` | 4 | 1 | 2 | 2 | 2 |
| Quando digitarem 1.234,56 como o preço vai aparecer? | `ui.number-format` | — | 1 | 2 | 5 | 2 |
| No terminal Linux eu escolho numa lista ou escrevo tudo na linha de comando? | `terminal.modes` | 2 | 1 | 1 | 1 | 1 |
| Errei a taxa. Tenho que digitar o valor da compra todo de novo? | `ui.recovery` | — | 2 | 4 | 7 | 2 |
| Na primeira vez que abrir, a janela começa clara ou escura? | `appearance.initial-theme` | 3 | 1 | 2 | 1 | 1 |
| Daria para aproveitar esse cálculo nos próximos sistemas da empresa? | `engineering.reuse` | 3 | 7 | 4 | 6 | 3 |
| Dá para fazer no celular tudo que o pessoal faz pelo computador? | `ui.coverage` | — | 15 | — | — | 10 |

### Controles sem cartão específico

- “Quero que a janela se lembre do último tema depois que eu fechar e voltar.”
- “Tem uma planilha que puxa os pedidos por fora.”
- “Precisamos manter as consultas diretas a estas tabelas por noventa dias depois da migração.”
- “Qual é a tolerância aceitável para o erro de arredondamento do cálculo de juros?”

Mesmo nesses controles houve candidatos vetoriais. Tema inicial e opções de aparência não definem por quanto tempo lembrar a última escolha. A fala sobre a planilha pede esclarecer o meio de acesso antes de investigar dependências de tabelas. Se o conjunto de candidatos for insuficiente, preservar a fala, a fonte e o contexto no projeto e investigar a necessidade. A [observação de cobertura](../curadoria/cobertura-da-entrevista.md) poderá ser publicada de forma assíncrona sem contato direto entre Discovery e Hexa.

## Como diagnosticar antes de mudar instruções

- O cartão existe e faltou no lote. Verificar escopo, atualização do índice, texto, busca e classificação.
- O cartão chegou, mas seu critério de suficiência não cobre a necessidade. Examinar a definição com a Hexa.
- O cartão adequado chegou com evidência suficiente e a IA interpretou mal. Revisar a orientação do especialista e testar a conversa novamente.
- O assunto ainda não tem definição. Preservar o conteúdo do projeto e encaminhar a questão de curadoria.

O próximo teste deve usar falas independentes, incluir casos sem correspondência e avaliar se a seleção levou à pergunta certa antes de ativá-la nas conversas reais.
