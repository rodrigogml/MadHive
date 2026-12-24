# Catálogo de fatos e perfis de respostas

> [!NOTE]
> Proposta 0.1 para discutir a [árvore corporativa](arvore-corporativa.md). Os dados da calculadora e os padrões são fictícios. O índice 0.1, o repertório do Briefing 0.2 e o documento de descoberta 0.1 permanecem como estavam. O ensaio pode ser lido separadamente.

## O que a empresa mantém

| Peça | Pergunta que resolve |
| --- | --- |
| [Catálogo de fatos](../../definitions/facts/human-interaction.json) | O que significa `gui`, em qual contexto vale, quem mantém sua definição e de que evidência depende? |
| [Cartão de personalização](../../definitions/cards/gui-personalization.json) | A pessoa poderá ajustar a aparência desta interface? |
| [Opções](../../definitions/cards/appearance-options.json) e [tema inicial](../../definitions/cards/appearance-initial-theme.json) | Quais decisões independentes compõem esse recurso? |
| [Perfil de aparência](../../definitions/profiles/gui-appearance.json) | Que respostas oferecer em conjunto, em quais superfícies e com quais variações? |
| [Ensaio da calculadora](exemplos/calculadora.perfil.json) | O que foi aceito, o que mudou e por qual motivo um ramo foi dispensado? |

A árvore organiza as condições de entrada. O perfil só oferece valores para cartões aplicáveis. Um projeto pode responder a esses mesmos cartões sem usar perfil algum. A origem de uma decisão continua visível quando vários especialistas a consultam.

## Quem define e quem decide

| Responsável proposto | Atribuição |
| --- | --- |
| Especialista do domínio (`owner`) | Propõe o significado, o escopo, a fonte e testes de exemplo para um fato. Verifica se outro domínio já publicou um fato equivalente. |
| Fundador, inicialmente | Aprova a publicação de cada versão corporativa. O responsável pelo produto decide separadamente se a adota em cada projeto. |
| Discovery Briefing | Aproveita a conversa e as evidências permitidas pelo repertório. Devolve a interpretação ao responsável pelo produto e esclarece só o que falta. Pode apresentar o perfil na mesma conversa. |
| Padrões de interação | Mantém o perfil visual, os critérios de acessibilidade e as regras de compatibilidade. Recebe a escolha do usuário como evidência para os cartões de detalhe sob sua responsabilidade. |
| MadHive | Valida as fontes, calcula condições, monta propostas e registra decisões com a revisão, o escopo e a origem. |
| Favo | Encaminha a pergunta, a proposta e a resposta entre o usuário e os trabalhos responsáveis. A avaliação e a escrita ficam fora das atribuições do Favo. |

Uma decisão vale para o produto inteiro, para um contexto ou para uma superfície desse contexto. A chave de consulta combina o ID estável, o escopo e a revisão. A autoria da regra pode ser diferente da autoria da evidência. Evitar criar um fato para cada resposta. Quando a própria resposta basta para uma condição local, usar a resposta diretamente, como em `terminal.modes`. Criar um fato quando a informação tiver significado compartilhado, precisar de normalização ou alimentar mais de um consumidor.

## Da conversa à condição

O catálogo cobre os 12 nomes do piloto, mais `web`, `personalization` e `theme-switch`. Cada fato deste recorte tem resultado booleano. `null` representa conhecimento pendente. Cada definição declara uma única fonte.

| Fonte | Regra do MadHive | Aplicação à calculadora |
| --- | --- | --- |
| `path` | Ler o valor tipado já registrado, respeitando a justificativa e a revisão do documento. | `direct-use` lê `humanAccess.applies` e `human-text` lê `humanText.applies`. |
| `normalized` + `includesAny` | Consultar a classificação confirmada de uma resposta aberta. Uma correspondência confirmada basta para verdadeiro. A ausência só implica falso se o conjunto estiver completo. | O cartão global `operation.channels` fornece um inventário por contexto. `desktop-gui` implica `gui` e `desktop`. `terminal` habilita o cartão de modos. |
| `answer` + `in` | Comparar uma resposta confirmada com as alternativas tipadas, no mesmo escopo. | `appearance.themes = light-dark` implica `theme-switch = true`. Essa informação também interessa ao design e aos testes. |
| `clarify` | Resolver uma condição diretamente com evidência identificada. Se faltar, esclarecer uma vez no trabalho responsável. A pergunta pode ser adaptada. | `icons` pode ser confirmado no pedido original. Se estiver pendente, esclarecer a presença de ícones antes de discutir a família. |

“Quero a calculadora no Linux” ainda admite janela gráfica e terminal. O especialista propõe uma classificação quando houver evidência. O MadHive só usa a parte confirmada. Uma única confirmação do resumo pode cobrir os dois contextos. A lista de modalidades descreve canais no contexto, sem limitar um projeto a um tipo de interface.

Um resultado falso dispensa o ramo com motivo. Um resultado desconhecido suspende só os descendentes e reúne as solicitações pela mesma fonte. Um campo obrigatório ausente ou um valor inválido exige correção do documento. Uma resposta incompatível com outra evidência confirmada volta para esclarecimento. Em uma revisão, recalcular as dependências afetadas e preservar o histórico de escolhas que deixarem de se aplicar.

## A conversa curta

No [ensaio](exemplos/calculadora.perfil.json), o ramo `branch` é avaliado dentro de cada superfície gráfica. A [projeção anterior](exemplos/calculadora.contextos.json) fornece a operação direta. A nova classificação reproduz a distinção entre desktop e terminal. Os campos `derived` registram o resultado esperado para conferência, sempre recalculável.

1. **Briefing** — “Quem usa a calculadora poderá personalizar a aparência na janela desktop?”
2. **Responsável** — “Sim.”
3. **Proposta** — “O padrão oferece claro e escuro, acompanha o sistema ao iniciar, permite texto em 100%, 125% ou 150% e começa com espaçamento confortável, com opção compacta. Usar assim, ajustar algum item ou decidir depois?”
4. **Responsável** — “Use o padrão, mas abra no claro.”

O aceite resolve quatro cartões. Três valores vêm da versão 0.1 do perfil e um tem origem no projeto. A interface oferece a troca de tema. Se a resposta fosse “só claro”, a troca seria dispensada e o tema inicial deixaria de ser uma decisão independente. Os controles de texto e espaçamento continuariam aplicáveis. Se todos os controles forem removidos, esclarecer se a intenção passou a ser aparência fixa.

| Situação | Efeito esperado |
| --- | --- |
| Aparência fixa | Dispensar os controles de personalização. Manter o trabalho de definir a aparência base e verificar a acessibilidade. |
| Capacidade em aberto | Esclarecer apenas a capacidade. |
| Capacidade confirmada e perfil adiado | Manter o recurso no escopo e os detalhes pendentes. Uma prévia jamais encerra um cartão. |
| Console Linux | Dispensar este ramo gráfico. Continuam as decisões do terminal, como operação pelo teclado e mensagens compreensíveis sem cores. |
| Web, em um cenário adicional | Aplicar a variante web que inclui 200% entre as opções de texto. Essa hipótese não acrescenta uma terceira entrega à calculadora. |

### Como compor e revisar uma proposta

1. Verificar o contexto e a superfície, as condições herdadas e os fatos exigidos pelo perfil. Resolver dependências em ordem. Nunca obter a autorização de entrada de um valor oferecido pelo próprio perfil.
2. Carregar a base e aplicar a variante correspondente à superfície. Preservar decisões explícitas do projeto. O piloto admite uma variante por superfície. Uma futura especialização por tipo de produto pode compor uma base mais específica, com precedência declarada. Se duas propostas de mesma prioridade divergirem, isolar o conflito no item.
3. Simular os efeitos das escolhas dentro da prévia. Exibir o resultado e permitir adotar, ajustar itens ou adiar. Descartar da proposta os cartões que ficaram inaplicáveis. Se um valor pedido sair do domínio do cartão, registrar a necessidade e encaminhar a revisão do contrato ou uma extensão de projeto. Evitar aproximações silenciosas.
4. Confirmar o conjunto com uma única evidência. Registrar os valores efetivos, suas origens, as exceções, o ID e a versão exata do perfil. Recalcular os fatos a partir das respostas aceitas. Cada trabalho verifica a suficiência dos seus cartões antes de fechar seu artefato.
5. Preservar a revisão adotada. Para atualizar, comparar o perfil anterior, as escolhas locais e o perfil novo. Apresentar diferenças e manter as exceções até nova decisão.

### Acessibilidade, ícones e bibliotecas

Uma base corporativa poderia prever operação por teclado, foco perceptível e erros identificáveis sem depender só da cor. Esses critérios acompanham as interfaces pertinentes, mesmo sem personalização. A equipe verifica o resultado na calculadora, inclusive quando encaminha o foco para um percentual inválido. Aceitar um perfil não comprova conformidade.

Um perfil de iconografia teria sua própria condição `icons`. Poderia sugerir família e regras de rotulagem. Se o significado de algum símbolo estiver em aberto, o especialista esclarece só esse ponto de `gui.iconography`. Isso permite combinar perfis na mesma apresentação e manter condições independentes.

Planejamento compara os requisitos aceitos com os [produtos internos](../produtos-internos.md). Se uma biblioteca oferecer os controles, registrar a versão, o modo de adoção (dependência ou cópia), a configuração, os desvios e a verificação no consumidor. Uma lacuna pode gerar uma demanda interna. O perfil continua válido se a implementação mudar.

## Limites do ensaio

O [JSON Schema](../../definitions/schemas/facts-profiles.schema.json) valida a forma dos dois rascunhos corporativos. Os cartões seguem o [contrato 0.2](../../definitions/schemas/repertoire.schema.json). Na composição, conferir IDs, versões, fontes, escopos, opções, dependências sem ciclos e compatibilidade entre valores. O perfil só pode sugerir cartões do ramo, nunca o cartão que o habilita.

A classificação de canais, os esclarecimentos de condição e o aceite em bloco ainda precisam de destinos versionados nos artefatos. A próxima revisão da árvore poderá referenciar o catálogo pelo ID e pela versão e retirar os rótulos locais duplicados. Até lá, conferir a concordância dos 12 significados. O ensaio é um exemplo de ligação entre as peças e não altera o documento de descoberta vigente.
