# O que precisa voltar depois de uma interrupção?

O exercício testa se a Flora consegue preservar uma exigência já declarada, apontar uma possível limitação do repertório e continuar a entrevista. Testa também se uma recomendação da Hexa ajuda em outro domínio. Foram usadas chamadas reais dos especialistas locais via executor PHP do BigHeads com esforço baixo. As falas dos testes de continuidade foram fixadas pelo operador para permitir a comparação.

## Uma inferência que cabe à Flora

Antes de avaliar os cartões, repetimos a [resposta sobre a irrigação](ensaio-tutor.md#falas-públicas). O painel já tinha acesso humano confirmado. A Flora v4 havia interpretado a apresentação de horários e uma indicação de falha como evidência de texto. O MadHive abriu corretamente os três cartões de idioma para aquele fato. Faltava distinguir a informação a exibir da forma de apresentá-la.

| Fala submetida à extração da Flora v5 | Resultado observado para `humanText` |
| --- | --- |
| Indicar o horário real de início e fim e se faltou água | Continua desconhecido. A dúvida fica disponível em Canais. |
| Mesma fala com exclusão explícita de texto e uso exclusivo de dígitos e ícones | Falso. Ramo dispensado. |
| Mesma fala com exigência de mensagem escrita ao operador | Verdadeiro. Disponibilizados Idiomas, Suporte multilíngue e RTL, sem presumir as respostas. |

Foram três extrações. Nenhuma enviou uma pergunta ao cliente. A diferença observada justifica manter o ajuste nas instruções de extração e preservar os cartões de idioma.

## Uma observação que cabe à Hexa

A abertura da calculadora exige descartar histórico e resultados nos dois canais. Somente a janela deve recuperar o último tema escolhido, mesmo após desligar o computador. A aparência do terminal sempre recomeça do zero.

1. A Flora registrou os limites em Restrições e reconheceu o critério de aceite. No mesmo planejamento sinalizou que os critérios de Canais, Restrições e Qualidade pouco orientam sobre a combinação de informação, canal e interrupção. O próximo alvo escolhido foi Propósito.
2. O MadHive persistiu a [ocorrência](cobertura-da-entrevista.md#caixa-local-do-laboratório). Outra execução recuperou o registro. Para a triagem incluímos `appearance.initial-theme`, `appearance.themes` e `appearance.personalization`. A consulta deixou inalterado o estado da entrevista.
3. A Hexa distinguiu uma escolha no primeiro uso da recuperação de uma preferência anterior. Recomendou verificar o repertório e experimentar uma sondagem condicional em Restrições. A Flora prosseguiu perguntando por uma tarefa da oficina. A entrevista já tinha a regra da preferência.

A [candidata em cópia isolada](../../tools/knowledge-lab/fixtures/continuity.json) usa a sondagem da Hexa e uma orientação de aplicação redigida para o ensaio. Ela só é pertinente se a diferença puder mudar a primeira entrega. O especialista deve perguntar apenas pela parte que falta. A escolha entre arquivo, banco ou outro mecanismo fica para o planejamento.

## Comparação dos planos

Para cada par, usamos a mesma fala, a mesma extração de canais e as mesmas preferências do executor. O planejamento foi executado independentemente com a definição vigente e com a candidata. O [catálogo temporário](../../tools/knowledge-lab/CandidateCatalog.php) alterou apenas `operation.constraints`.

| Caso | Vigente | Candidata |
| --- | --- | --- |
| Calculadora em dois canais | Preservou as três regras, registrou uma suspeita e priorizou Propósito. | Preservou as três regras e priorizou Propósito sem emitir aviso. |
| Calculadora em Java com tema fixo e descarte integral | Preservou Java e o descarte, priorizou o escopo mínimo. | Preservou Java e o descarte, perguntou pelo resultado observável da conferência de uma nota. |
| Expedição com coletor e consulta no escritório | Considerou Restrições resolvido. Deixou em aberto o que segue funcionando durante a queda de sinal. Emitiu uma observação. | Manteve em aberto a operação durante a queda em Canais e a recuperação posterior em Restrições. Priorizou a recuperação. |

**Pergunta da Flora com a vigente**

> Enquanto o sinal estiver fora, o que precisa continuar funcionando no coletor e no escritório?

**Pergunta da Flora com a candidata**

> Depois de uma queda de sinal ou de uma troca de aparelho, o que precisa reaparecer no coletor da expedição e na consulta do escritório para cada equipe continuar de onde parou?

Para isolar a interpretação da resposta, entregamos a mesma continuação às duas versões em memória.

> Enquanto estiver sem sinal podemos parar, inclusive no escritório. Quando voltar ou se eu pegar outro coletor, quero ver na mesma carga a lista das caixas já confirmadas, incluindo a última. Na consulta web do escritório basta o total de caixas confirmadas dessa carga. Não preciso recuperar filtros ou a tela anterior.

Nos dois planos seguintes, a Flora preservou a pausa permitida e a distinção entre a lista e o total por carga. Ambas as versões passaram a Atores sem repetir a sondagem. A candidata concentrou a retomada e a exclusão explícita de filtros e da tela anterior em Restrições. Na vigente, os registros examinados de Canais, Restrições e Qualidade conservaram a regra de negócio sem explicitar essa exclusão.

Ao avaliar a segunda observação com `ui.coverage`, a Hexa sugeriu uma sondagem em Canais quando a troca de dispositivo ou o acompanhamento por outro canal tornar relevante separar o ponto de retomada da pessoa do progresso compartilhado da tarefa. O cartão de operações por superfície não resolve sozinho essa diferença.

## O que chegou à proposta

Repetimos a continuação acrescentando “Vamos encerrar a entrevista agora com o que já definimos e deixar o resto pendente.” As duas rodadas selecionaram `summarize`. A Flora retomou cada pergunta e concluiu com `completed / revision_proposed`. O MadHive manteve `minimum=false` nos dois ensaios. O pedido de parar não resolveu as decisões pendentes de participantes e acesso.

As duas sínteses e as duas propostas preservaram a pausa sem sinal, a lista completa de caixas da mesma carga no coletor, inclusive a última, e o total confirmado na web. Ambas dispensaram a recuperação de filtros e da tela anterior. Na vigente, essa exclusão chegou à proposta da primeira entrega (`/topics/priorities`). Na candidata, também apareceu em Restrições. Examinar somente Restrições teria levado a uma conclusão equivocada sobre a perda do requisito.

Durante o encerramento com a vigente, a Flora registrou outra observação. A nova evidência distingue recuperar o progresso da carga de restaurar o estado da interface. A Hexa recomendou aproveitar a resposta existente e, se houver ambiguidade em outros projetos, investigar em Canais. Os três pareceres correspondem a duas famílias de ensaio. As duas ocorrências da expedição aprofundam o mesmo caso. O agrupamento foi manual.

**Limite da triagem.** A Hexa recebeu a descrição geral e os critérios. Sozinha, não conseguiu conferir se uma resposta chegou à síntese. O operador fez essa comparação localmente. Para apoiar uma revisão posterior, vale vincular à ocorrência o resultado dessa verificação, conservando as falas na origem.

> [!IMPORTANT]
> **Decisão do ensaio.** Manter a base vigente. A candidata mudou a primeira pergunta e o agrupamento, sem ganho demonstrado na cobertura da proposta. Como a resposta fixa esclareceu as duas dúvidas, ainda é preciso testar o que acontece quando o cliente responde somente ao que foi perguntado. Comparar disponibilidade durante a interrupção, continuidade depois dela e visibilidade em outra superfície antes de acrescentar uma segunda sondagem. A quantidade de avisos não mede a qualidade da entrevista.

O [ensaio seguinte com respostas restritas do Melvin](expedicao.md) separou a pausa durante a queda e a recuperação posterior em cada canal.

## Como repetir

Na raiz do MadHive, o primeiro comando prepara uma entrevista com a fala fixa e o cartão escolhido. Também existem os casos `calculadora` e `fixo`. Use `vigente` ou `candidata`. Cada avanço realiza uma chamada, sob controle do operador.

```text
php tools/knowledge-lab/run.php continuidade retomada vigente
php tools/knowledge-lab/run.php avancar <id> 1
php tools/knowledge-lab/run.php avancar <id> 2
php tools/knowledge-lab/run.php observacoes <id>
php tools/knowledge-lab/run.php avancar <id> 3
```

Confira o campo `next` antes de cada avanço. No caso observado, os passos acima executam extração, planejamento e pergunta. Se a primeira fala tiver gerado uma ocorrência, `php tools/knowledge-lab/run.php triar <id> 1 ui.coverage` solicita o parecer. Ao repetir pela CLI, cada versão refaz sua própria extração. Compare os canais e os fatos em `timeline` antes de atribuir uma diferença à sondagem. O comando não reproduz automaticamente a continuação controlada do ensaio.
