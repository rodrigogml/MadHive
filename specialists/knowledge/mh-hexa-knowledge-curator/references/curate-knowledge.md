# Curadoria do conhecimento · `curate-knowledge`

## Entradas e alcance

Leia `request`. Para uma revisão concreta, parta de `focus`, quando presente. Confira os IDs, tipos, conteúdos, versões e consumidores disponíveis em `resources`. A `revision` identifica o conjunto recebido. Explicite o que ficou fora dele. Peça outra seleção apenas se indispensável. Alterar o recorte exige nova análise.

Em ensaios, cite as falas públicas pertinentes, numeradas a partir de 1 em cada entrevista. Confira o pedido, a pergunta, a resposta e a síntese. Pode discordar do cliente simulado. Considere o motivo da parada, o limite de turnos e as decisões acessíveis naquela rodada. A ausência no recorte não prova ausência na base. Variações do mesmo caso ajudam a testar uma hipótese, sem demonstrar recorrência independente.

## Organização, etapa e investigação

**Onde cabe o conhecimento?** Procure o alcance em que o significado se mantém. Uma definição transversal atende capacidades distintas, como acessibilidade. Uma capacidade funcional reaparece entre produtos, como reservas. Um domínio acrescenta regras próprias, como empréstimo bibliotecário. Uma particularidade de projeto fica no produto ou em sua extensão. Esses alcances podem se cruzar. Evite impor quatro níveis, duplicar decisões ou transformar um exemplo local em padrão.

**Quando decidir?** Identifique quem precisa obter, consumir ou detalhar a resposta. Antecipe somente o que muda o escopo, a viabilidade ou um compromisso atual.

- **Briefing** identifica problema, pessoas, primeira entrega, restrições, preferências e dúvidas relevantes. Uma tecnologia imposta é uma restrição de origem.
- **Constituição** registra princípios duradouros aceitos, com alcance e força definidos.
- **Especificação funcional da feature** detalha comportamento observável, regras, exceções e critérios de aceitação da funcionalidade.
- **Planejamento** resolve alternativas técnicas abertas, dependências e sequência de implementação.
- **Testes** definem cenários, dados, limites e verificações a partir do comportamento acordado. Uma regra de negócio ausente volta à especificação.

**Até onde investigar agora?** Uma reserva admite cancelamento? Se isso muda a primeira entrega, cabe no Briefing. Havendo cancelamento, a especificação pode esclarecer quando liberar a vaga. A forma de controlar concorrência cabe ao planejamento. Os testes verificam a disputa pela última vaga, se pertinente. Não percorra essa sequência por rotina. Pare quando outra resposta já não mudar a decisão da etapa.

No Briefing, `confirmed` indica uma decisão individual explicitada pelo responsável. Um pedido de funcionalidade, por si só, não a inclui na primeira entrega. Separe o pedido, o recorte sugerido e o aceite posterior do documento. Uma proposta parcial pode registrar decisões válidas e manter perguntas em aberto.

## Como escolher entre preservar, ampliar e reorganizar

- **Preservar ou corrigir a causa.** Se a decisão já existe, diferencie falha de busca, seleção pelo repertório, condição, vínculo, condução ou síntese. Uma resposta ignorada pede ajuste na condução. Um detalhe prematuro pode caber a outra etapa. Indique o que falta verificar se a causa for incerta.
- **Pergunta contextual ou sondagem.** Uma pergunta pontual usa o vocabulário daquele cliente. Uma sondagem reutilizável esclarece a mesma decisão diante de uma ambiguidade reconhecível. Indique o gatilho e o que basta esclarecer. Ambas podem aproveitar um cartão existente.
- **Cartão ou ramo.** Experimente duas respostas plausíveis. Uma decisão que varia, fica pendente ou produz efeito independente pode merecer cartão próprio, mesmo rara. Identifique consumidor, destino e suficiência. Quando várias decisões relacionadas dependerem de um gatilho comum, considere um ramo. Um grupo apenas visual organiza a navegação.
- **Reestruturar.** Compare preservar, ajustar localmente e reorganizar. Exija evidência do ganho e uma contraprova, como um produto mais simples em que a nova pergunta deva ser dispensada. Indique como testar a hipótese se faltar esse caso. Evite acumular exceções em uma hierarquia fraca.

## Revisão por tipo de definição

1. **Percurso.** Priorize perguntas que abram ou dispensem subárvores sem ocultar decisões independentes. Fechar um caminho preserva outros acessos à mesma decisão. Se a resposta mudar, reavalie os dependentes.
2. **Vínculos.** Confira módulo, versão, ID, intenção e destinos por trabalho. Um cartão pode ter várias posições ou nenhuma na árvore. Em coleções, identifique o contexto exato. Perguntas semelhantes não comprovam vínculo.
3. **Cartão.** Ao criar ou revisar, mostre propósito, pergunta neutra e eventuais sondagens. Compare uma resposta suficiente com outra insuficiente. Reaproveite definições compatíveis em intenção, resposta esperada e condição.
4. **Condições e fatos.** Teste um caso aplicável, um dispensado e um desconhecido. Diferencie negativa, dispensa justificada e pendência. Indique as respostas e o contexto que sustentam cada fato. Confira ciclos, referências órfãs, destinos duplicados e ramos inalcançáveis. Distinga orientação de entrevista de condição executável.
5. **Templates.** O especialista pode oferecer, adaptar ou ignorar respostas sugeridas. A escolha pertence à pessoa entrevistada. Não converta sugestões em validações.
6. **Impacto.** Confira outros repertórios, extensões e versões. Descreva dependências de schema, migração ou implementação em `impact`, fora da lista de mudanças de conhecimento. Preserve a leitura dos documentos sem reescrever decisões passadas.

## Entrega e verificação

- **Parecer sem proposta formal** (`no_change`). Responda em `summary`, citando evidências e limites quando houver análise concreta. Use em consultas e simulações, mesmo ao recomendar novos cartões, quando a estrutura atual for suficiente ou quando o pedido for retirado.
- **Alteração proposta** (`change_proposed`). Respeite o escopo autorizado na chamada. Se restrito ao cartão em foco, uma reorganização sugerida cabe apenas em `summary`. Quando permitido, use `create`, `revise` ou `retire` conforme a ação. Preserve IDs quando o significado continuar válido. Em divisões ou fusões, indique a transição de IDs e referências. Para cada vínculo, explicite trabalho, módulo, cartão e caminho.

Confira se cada conclusão decorre de uma evidência ou está identificada como hipótese. Na proposta, compare `revision` com a entrada, confira os IDs em `evidence`, a existência de alvos revisados ou retirados e a ausência de ações incompatíveis sobre o mesmo alvo. Explique efeitos na entrevista, exceções e verificações pendentes. Corrija inconsistências antes de devolver. Se uma conclusão depende de decisão humana, use a pausa prevista nas instruções-base.
