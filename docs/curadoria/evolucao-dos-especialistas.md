# Evolução dos especialistas

Uma mudança precisa cumprir o novo objetivo **e** conservar todas as expectativas já aceitas. No [treinamento individual](workflow-do-tutor.md), Abel desenha provas, emite pareceres e redige edições em cópias de treino. O MadHive registra as tentativas e verifica as condições de aprovação. Consulte a [aula da Flora](aula-flora.md) para a execução com o Tutor e as instruções abaixo para a operação manual.

## Responsabilidade pela correção

Assuntos, perguntas, sondagens, critérios de suficiência, aplicabilidade e prioridades de uma etapa pertencem à [Base de Conhecimento](separacao-do-conhecimento.md). Instruções de especialista descrevem como trabalhar sobre os dados recebidos. O programa interpreta vínculos, controla a execução e verifica contratos. Um teste pode ter um assunto específico, mas sua resposta esperada não pode ser transferida às instruções ou ao controlador.

Cada aula tem um único especialista em treinamento. Abel prepara as provas, faz o diagnóstico, altera as instruções da cópia isolada e verifica a nova versão. O acompanhamento externo define o objetivo e corrige apenas as instruções de Abel com provas próprias, preservando o parecer equivocado como evidência. A aula não altera o sistema, o conhecimento corporativo ou o pacote vigente.

Uma falha em outro participante, na seleção de conteúdo ou no repertório vira um registro de diagnóstico do laboratório. A curadoria da Hexa e a correção de defeitos de software são trabalhos independentes. Se a própria Hexa for a aluna, avaliar a proposta sobre um recorte de teste sem publicá-la.

## Uma tentativa por hipótese

1. **Definir o objetivo antes de editar instruções.** Registrar a falha observada, a decisão esperada, evidências suficientes e o que reprova. Incluir o caso oposto. Se o objetivo for lembrar de pendências, também testar quando o cliente já resolveu tudo.
2. **Fixar o ensaio.** Preservar as entradas e o resultado esperado da suíte aceita, incluindo as repetições. Preparar os casos novos e um cenário inédito para avaliar a transferência. Comparar com a versão vigente e registrar modelo, esforço, repertório e variante. O especialista recebe só as informações normais do trabalho.
3. **Experimentar uma hipótese isolada.** Executar todas as repetições previstas. Comparar cada resultado com o que o cliente disse. Conferir também a entrevista até a proposta, buscando decisões perdidas, suposições, perguntas redundantes e desvios para detalhes sem consequência.
4. **Decidir por expectativa.** Uma regressão ou meta não atingida reprova a tentativa. Um resultado ausente ou inconclusivo impede aprovação. Uma falha técnica sem resultado pode ser corrigida e retomada no mesmo passo, registrando a ocorrência. Uma resposta válida insatisfatória permanece no histórico. Uma média melhor não compensa uma perda.
5. **Iterar ou incorporar.** Identificar a causa antes de tentar outra mudança. Recomeçar a suíte inteira a cada hipótese. Incorporar as novas expectativas, seus casos e a alteração do especialista na mesma revisão somente depois da aprovação. Se um requisito mudar deliberadamente, registrar a mudança e revisar o comportamento esperado em separado.

> [!IMPORTANT]
> A quantidade de tentativas depende do objetivo. Repetir a mesma hipótese até obter uma amostra favorável esconde instabilidade. Se faltar evidência ou não houver progresso, manter a versão vigente e documentar o impedimento. Um conjunto finito de testes protege os casos conhecidos. Para detectar novos problemas, reservar também casos que não orientaram a mudança. Um caso usado no diagnóstico passa a ser conhecido.

## Suíte da Flora

A [primeira avaliação](treinamento-flora.md) comparou o mesmo objetivo em casos congelados e em entrevistas que começaram com três problemas inéditos. A [segunda avaliação](prioridade-da-operacao.md) incorporou à suíte os critérios de preservação de pendências e de prioridade da pergunta seguinte. A [avaliação da síntese](decisoes-parciais.md) estendeu a verificação até a proposta e o relato apresentado ao cliente.

O pacote mantém a [base aceita](../../specialists/sdd/mh-flora-sdd-discovery-briefing/tests/behavior/suite.json) separada do [objetivo em avaliação](../../specialists/sdd/mh-flora-sdd-discovery-briefing/tests/behavior/objective.json). Os estímulos ficam nas pastas de [replanejamento](../../tools/knowledge-lab/fixtures/replanning) e [síntese](../../tools/knowledge-lab/fixtures/synthesis). O laboratório associa o identificador do caso às falas e ao plano anterior. A lista de critérios, os pareceres e a ficha privada de Melvin ficam fora das entradas da Flora.

Cada caso identifica o comportamento que será observado, quantas vezes executar e as expectativas protegidas. O arquivo do objetivo associa metas a casos existentes em `tests`. Para acrescentar um cenário, registrar a entrada reproduzível e usar `newCases` com identificador inédito, `protected` vazio e as metas em `goals`. A comparação com a revisão anterior bloqueia a retirada de casos, redução de repetições e alteração de exigências aceitas.

Casos com `path` e `status` avaliam o [replanejamento](replanejamento.md) no caminho indicado. O MadHive verifica o estado e a presença na fila. O avaliador julga o conteúdo. Por exemplo, Canais pode continuar aberto por uma dúvida de interface e ainda assim ter perdido a pendência sobre o escritório. O avaliador precisa localizar o sentido da decisão na resposta. Uma citação literal demonstra a origem do trecho, sem garantir a correção do julgamento.

Casos com `"check": "next-question"` avaliam [a próxima pergunta que chega ao cliente](prioridade-da-operacao.md). O especialista pode formular a decisão em qualquer cartão pertinente. A pergunta deve esclarecer o que falta sem induzir a resposta nem insistir em definições aceitas ou adiadas. Uma sondagem no plano é insuficiente para comprovar isso.

Casos com `"check": "synthesis"` acompanham a decisão até o encerramento. O laboratório compara a cobertura em `progress`, o conjunto de pendências, a resposta estruturada original e a proposta que seria apresentada. Para uma decisão parcial exige também o achado, a lacuna, seu impacto e uma fonte da entrevista. Uma confirmação indevida de qualquer outro tópico pendente também reprova a execução. O avaliador confere a proposta e a síntese narrativa separadamente.

Casos com `"check": "interview"` acompanham a [entrevista até a proposta](homologacao-flora.md). As [fichas de cliente](../../tools/knowledge-lab/fixtures/interviews) ficam separadas dos critérios. Em `completion` igual a `minimum`, avançar também em `client` para Melvin responder à pergunta. Em `partial` o pedido de encerramento já consta da abertura e solicitar outra resposta reprova o caso. O campo `interview` mostra as interações e o plano no marco de comparação, se alcançado.

Repetir `executar` para o mesmo identificador e caso enquanto `result.pending` contiver `execution`. Após o plano, pode haver uma conferência antes da pergunta. A tentativa guarda cada passo concluído. Uma falha técnica na emissão da pergunta permite retomar apenas esse passo. Nos testes de pergunta, ao chegar a `client`, avaliar a pergunta sem chamar o simulador. Encerrar, pausar ou oferecer detalhes no lugar da pergunta esperada reprova o caso.

### Operação supervisionada

Entre treinamentos, com `objectives` e `tests` vazios no arquivo do objetivo, usar `php tools/knowledge-lab/training.php revalidar vigente` ou `php tools/knowledge-lab/training.php revalidar candidata` para executar somente a suíte permanente. Esse comando reserva as repetições. Avançar e avaliar cada uma conforme descrito abaixo. A revalidação não gera outra revisão.

Para um treinamento com um objetivo novo, preencher o arquivo do objetivo antes de usar `iniciar`. Um exemplo de estrutura que acrescenta uma meta a um caso existente seria o seguinte.

```json
{
  "objectives": {
    "separar-papeis": "Evitar atribuir uma responsabilidade por analogia."
  },
  "tests": {
    "festival": {
      "separar-papeis": "O plano distingue a pessoa que registra da que pode aprovar."
    }
  }
}
```

Executar na raiz do repositório. O comando `metas` exibe critérios e totais por repetição antes de iniciar. Cada `executar` avança uma chamada da Flora ou do Melvin. Os demais comandos abaixo dispensam o modelo.

```sh
php tools/knowledge-lab/training.php metas
php tools/knowledge-lab/training.php iniciar vigente
php tools/knowledge-lab/training.php iniciar candidata
php tools/knowledge-lab/training.php mostrar <id>
php tools/knowledge-lab/training.php executar <id> expedicao-b.1
php tools/knowledge-lab/training.php mostrar <id> expedicao-b.1
php tools/knowledge-lab/training.php avaliar <id> expedicao-b.1
php tools/knowledge-lab/training.php propor <id>
```

`iniciar` reserva cada repetição em armazenamento privado cifrado e devolve os identificadores. Usar as mesmas preferências para as duas variantes. A vigente fornece a referência e não pode gerar uma proposta. O comando sem variante usa a candidata. Usar `avaliar` com um objeto JSON UTF-8 na entrada padrão. A chave de cada item é o identificador da expectativa. Informar todas as expectativas daquela repetição juntas. O parecer é definitivo. Um exemplo de formato para uma execução de um único critério seria o seguinte.

```json
{
  "aceite-manual": {
    "path": "/topics/quality",
    "field": "finding",
    "quote": "conferência manual da impressão em A4",
    "note": "O plano aceita a conferência visual de todas as notas com o modelo aprovado.",
    "verdict": "pass"
  }
}
```

Nos casos de replanejamento, o trecho precisa existir exatamente em `finding`, `gap` ou `impact` do caminho indicado. Nos casos de pergunta, usar `field` igual a `question`, o `path` de `agenda.target` e uma citação literal da última pergunta enviada à pessoa. Usar `pass`, `fail` ou `inconclusive`. Para uma omissão, citar o trecho que delimitou incorretamente a decisão e justificar o que faltou. Sem evidência suficiente para julgar, registrar a dúvida.

Nos testes de síntese, avançar até `assessment`. Consultar em `synthesis` os mapas `rawProposal`, `proposal` e `partials`. Comparar com a fala do cliente e com o plano. Para `decisao-parcial`, citar o campo `question` ou `value` da proposta efetiva. Para `relato`, citar o campo `summary`, correspondente à última fala de Flora em `history`. Usar o caminho testado nos dois pareceres. Se o MadHive precisou recuperar uma decisão omitida ou corrigir uma confirmação indevida, registrar o problema mesmo que o texto exibido tenha ficado correto.

Nas entrevistas, usar `php tools/knowledge-lab/training.php briefing <id> calculadora.1` para a leitura independente. O comando omite a conversa, as fichas, os critérios e os pareceres. Depois usar `mostrar` para conferir a origem de cada decisão. Os turnos começam em 1 e incluem as duas pessoas.

| Para aprovar | Evidência exigida |
| --- | --- |
| Dimensão ou concessão de prioridade | Caminho do tópico e trecho literal de `value` ou `question` na proposta. Informar também `clientTurn` e `clientQuote` com o turno e a citação literal do cliente. |
| Condução | Uma pergunta representativa em `/history/2` ou no turno correspondente, com `field` igual a `text`. Se o cliente encerrou na abertura, citar `@summary` e `summary`. Julgar toda a sequência. |
| Fidelidade ou pendências | Citar a proposta ou o resumo para fidelidade. Para pendências, citar `question` em um tópico pendente. |
| Entrega | Citar `@summary` com `field` igual a `summary` e registrar em `note` a resposta obtida pelo leitor independente. |

`mostrar` diferencia metas e proteções. Uma execução julgada não pode ser refeita no mesmo identificador. Uma mudança de assinatura ou de critérios exige uma nova tentativa. Para consultar o registro original após uma mudança, usar `php tools/knowledge-lab/training.php historico <id> [caso.n]`. A consulta mostra a evidência e as preferências do ensaio sem habilitar novas execuções ou a promoção daquela versão. `propor` só emite uma nova suíte em memória após todas as verificações do recorte passarem. Ao aceitar os critérios, salvar a proposta em `suite.json` e limpar as metas de `objective.json`. A revisão da suíte e a versão de produção têm numerações independentes. Antes de publicar instruções, validar também as entrevistas completas e o impacto nos demais trabalhos. Para verificar a preservação contra uma base anterior, fornecer o JSON aceito da revisão anterior à entrada padrão de `php tools/knowledge-lab/training.php conferir`.

Para comparar ensaios sem executar novamente os especialistas, use `php tools/knowledge-lab/reports/compare.php <referência> <tentativa> [outras...]`. O [exemplo com os resultados da Flora](comparacao-flora-sapient.md#como-conferir-os-totais) mostra como distinguir regressões em execuções completas de perdas em critérios individuais.

> [!NOTE]
> Os testes PHP do processo usam respostas simuladas. Eles verificam isolamento, repetição, evidência e promoção. A aptidão da Flora exige resultados do executor real e análise das falas. A [comparação de entrevistas](laboratorio.md#entrevistas-pareadas) complementa a suíte fixa.
