# Busca de cartões e acesso dos especialistas

> [!NOTE]
> Proposta de [descoberta progressiva](descoberta-progressiva.md). A busca vetorial ainda não está integrada ao MadHive.

## Quem faz o quê

| Componente | Responsabilidade |
| --- | --- |
| MadHive, aplicação PHP | Lê o catálogo, monta índices, resolve referências e contextos, oferece consultas, confere cobertura e publica alterações aprovadas. |
| Discovery Briefing | Especialista do MadHive que conduz a entrevista e cuida do conteúdo do Briefing do projeto. Interpreta a fala, verifica a suficiência e propõe decisões. |
| Hexa | Especialista do MadHive que faz a curadoria da base corporativa. Examina definições, dependências e lacunas. Sua participação é pontual. |
| BigHeads | Define o contrato de execução e fornece a biblioteca utilizada pelo [executor do MadHive](../execucao-de-especialistas.md). Os pacotes de especialistas residem em `specialists/` no próprio MadHive. |

### Duas formas de leitura

**Antes da chamada**, o PHP prepara os dados pertinentes ao pedido. A seleção automática de lotes continua em estudo.

**Durante a execução**, a proposta é dar aos especialistas acesso direto a uma ferramenta de leitura do catálogo. Uma busca recebe intenção e escopo, devolve candidatos curtos e permite obter as fichas e os vínculos pelos IDs. O servidor resolve a revisão, as permissões e o escopo. O Discovery pode ler a base sem convocar a Hexa. A Hexa pode usar a mesma ferramenta para investigar sobreposições e consumidores.

Oferecer a leitura durante a execução exige registrar uma [ferramenta de consulta](../curadoria/validacao-da-base.md#integração-proposta-para-a-hexa) no ambiente do executor e permitir seu uso nos pacotes. A consulta interna é separada da resposta final e dos blocos de interação com o criador.

## Organização e recuperação

A árvore e os vínculos explícitos preservam a organização editorial. A fase e as condições de navegação determinam a cobertura de cada trabalho. A busca sugere material adicional para interpretar a fala ou localizar usos semelhantes. A Hexa pode consultar cartões semanticamente próximos antes de propor outro. Similitude não basta para fundir decisões, conceder acesso ou escolher um destino de escrita.

1. **Indexar por programa.** Após uma publicação confirmada, enfileirar no Laravel a atualização da definição afetada. Permitir reconstrução para importações por Git, exclusões e recuperação de falhas. Ler o [catálogo validado](../../aplicacao/app/Knowledge/Service/NavigationCatalog.php).
2. **Separar texto de metadados.** Manter um registro por definição. Identificar o vetor pelo conteúdo semântico, modelo e versão de preparação. Recalcular o vetor quando o texto mudar. Atualizar apenas os metadados ao reordenar uma seção sem alterar o texto.
3. **Preservar a recuperação exata.** Resolver IDs, vínculos obrigatórios e destinos por referência. Aplicar escopo e revisão antes de selecionar resultados. Na busca livre, combinar texto e significado. Enviar ao especialista o conjunto relevante uma única vez por destino. Uma consulta que já chega com referência inequívoca pode dispensar embeddings.
4. **Manter a cobertura independente.** Acompanhar as obrigações de cada caminho. Uma falha ou atraso do índice vetorial conserva a resolução exata e a busca textual. Descartar resultados de revisões obsoletas.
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

O ensaio não inclui leitura do banco, geração do vetor da consulta, classificação textual, fusão ou concorrência. A decisão deve ser revista com a latência de ponta a ponta, a memória por processo, a concorrência e a cobertura em consultas reais. Se a varredura linear se tornar um gargalo, comparar um índice auxiliar como o Qdrant, que oferece [filtragem por metadados](https://qdrant.tech/documentation/search/filtering/) e [consultas híbridas](https://qdrant.tech/documentation/search/hybrid-queries/).

## Como diagnosticar antes de mudar instruções

- O cartão existe e faltou no lote. Verificar escopo, atualização do índice, texto, busca e classificação.
- O cartão chegou, mas seu critério de suficiência não cobre a necessidade. Examinar a definição com a Hexa.
- O cartão adequado chegou com evidência suficiente e a IA interpretou mal. Revisar a orientação do especialista e testar a conversa novamente.
- O assunto ainda não tem definição. Preservar o conteúdo do projeto e encaminhar a questão de curadoria.

O próximo teste deve usar falas independentes, incluir casos sem correspondência e avaliar se a seleção levou à pergunta certa antes de ativá-la nas conversas reais.
