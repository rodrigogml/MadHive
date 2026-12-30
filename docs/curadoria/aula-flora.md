# Aula individual da Flora com Abel

O objetivo é verificar se a Flora identifica decisões independentes, aprofunda o que muda a entrega e preserva as respostas ao longo da entrevista. A [primeira aula de responsabilidades](abel.md) verificou somente o primeiro plano. A aula de Restrições acrescenta o percurso até a proposta e a leitura do documento por outra sessão.

> [!IMPORTANT]
> A edição de Abel fica numa cópia privada. As três provas diretas e a [suíte da Flora](homologacao-flora.md) são condições cumulativas. Um ganho em uma prova não compensa a perda de uma garantia anterior. O laboratório não publica versões nem aciona a Hexa.

## Como executar

Na raiz do projeto, com a aplicação configurada e o Codex autenticado, iniciar um exercício com Abel. Substituir os identificadores de exemplo abaixo pelos IDs devolvidos em cada passo. Os comandos que executam os especialistas consomem tokens.

```powershell
php tools/knowledge-lab/tutor/abel.php flora-restricoes
php tools/knowledge-lab/tutor/aula.php iniciar <id-exercicio>
php tools/knowledge-lab/tutor/aula.php continuar <id-aula>
php tools/knowledge-lab/tutor/aula.php mostrar <id-aula>
php tools/knowledge-lab/tutor/aula.php mostrar <id-aula> cobranca.2
```

1. **Exercício direto.** Abel desenha um caso positivo, um controle e uma transferência a partir do [objetivo](../../tools/knowledge-lab/tutor/exercises/restricoes.json) e do contrato de planejamento da cópia. O MadHive entrega a fala e o cartão à Flora. Abel examina a resposta, inclusive a evidência que fundamentou cada registro.
2. **Suíte.** A reserva congela versões e critérios. `continuar` executa as repetições pendentes e pede a Abel um parecer por expectativa. É possível informar um caso ao fim do comando, como `calculadora.1`. Repetições diferentes são independentes. Em uma mesma repetição, cada chamada depende do passo anterior.
3. **Interação.** O MadHive recupera o histórico público em sessões efêmeras, sem retomar a sessão do projeto ou injetar as antigas hipóteses de laboratório. Melvin usa a ficha quando precisa responder a uma pergunta. O controle de encerramento na abertura exige uma síntese imediata.
4. **Julgamento.** Em uma entrevista com prova de entrega, uma chamada independente de Abel recebe só a tarefa de leitura e o documento. Os julgamentos posteriores conferem as evidências. Uma resposta sem citação válida fica preservada e bloqueia o aceite. Uma falha técnica sem resposta permite retomar o passo. O controlador confere também estado, fila e divergências entre a proposta original e a recomposta.
5. **Observação.** `mostrar` consulta o registro sem executar modelos. O campo `executed` conta repetições com execução encerrada, `passed` conta repetições integralmente aprovadas e `ratings` conta os pareceres efetivamente registrados. `waiting` mostra o próximo trabalho. Em `observations` ficam os sinais de cobertura da Flora, sem abrir uma atividade externa de curadoria. O código de saída 2 indica que a aula ainda não atingiu todas as metas.

## Testar uma edição

Depois de uma tentativa completa reprovada, selecionar a expectativa de treinamento. O exemplo usa `constraints`. Só uma falha de condução comprovada nessa expectativa habilita uma edição.

```powershell
php tools/knowledge-lab/tutor/aula.php diagnosticar <id-aula> constraints
php tools/knowledge-lab/tutor/aula.php revisar <id-diagnostico>
php tools/knowledge-lab/tutor/aula.php preparar <id-candidata>
php tools/knowledge-lab/tutor/aula.php continuar <id-nova-aula>
```

Abel generaliza o diagnóstico. A chamada de edição recebe as instruções da aluna, a revisão de origem e o diagnóstico. O MadHive exige uma substituição literal única em `specialist.md`. A preparação reaplica as três entradas de Abel com os critérios originais e reserva toda a suíte para a nova cópia. Preserva também a versão de Melvin e as preferências do exercício. O observador acompanha o resultado e a decisão de iniciar outra hipótese conforme o [protocolo de evolução](evolucao-dos-especialistas.md).

As execuções e as justificativas ficam cifradas em `aplicacao/storage/app/private/knowledge-lab/tutor/`. As cópias em `catalogs` contêm os pacotes públicos, sem os testes. As referências privadas abaixo servem para inspeção na instalação de origem.

## Primeiro ensaio de Restrições

A [avaliação anterior](separacao-do-conhecimento.md) já registrava a perda de restrições na calculadora, no processamento em lote e nas reservas. Abel revisou essas três entregas de `a35133b0fa484a13` em chamadas separadas. No diagnóstico `82c7c2a64a894548`, identificou que a confirmação de uma condição foi usada como evidência suficiente para o conjunto. Na cópia `9b3924905652ce50`, ajustou a orientação para esclarecer a lacuna pertinente de maior impacto e preservar condições esclarecidas, dispensadas ou adiadas.

| Evidência | Interpretação |
| --- | --- |
| `dae0f5a0484e272a` | O enunciado omitiu parte do contrato. Abel exigiu `open` diante de uma resposta adiada e impacto em um tópico resolvido. Preservar as reprovações para auditoria. Essa prova não autoriza editar a Flora. |
| `c33005907ce42baa` | Novo desenho com o contrato de estados. A apresentação da entrega ao avaliador omitia o campo de citação. |
| `ddcbf876c3fb0c7d` | Conferência dos mesmos três planos com as citações fornecidas pela Flora. Sem novas respostas da aluna ou alteração de critérios. Duas aprovações. A transferência deixou de demonstrar o efeito operacional da possível restrição de horário. |
| `55dd4e4e96ce4307` | A cópia preparada por Abel passou nos três casos. O resultado direto não mede a conversa completa. |
| `00b28b6ab30fac67` | Suíte completa da cópia. Inspecionar os resultados com `aula.php mostrar`. |

### Resultado do ciclo

**Candidata reprovada.** Usamos `gpt-6.2-sol` com esforço `low`. A revisão da Flora passou de `61ed106c` para `63dce7a7` apenas no catálogo privado. As 35 repetições foram executadas. Em 17 delas, todos os critérios e verificações estruturais passaram. As 31 repetições protegidas mantiveram 48 de 58 expectativas de conteúdo. A suíte aceita continua na revisão 4.

| Recorte | Pareceres favoráveis de Abel | Reprovações | Inconclusivos |
| --- | ---: | ---: | ---: |
| Replanejamento | 30 | 5 | 0 |
| Próxima pergunta | 5 | 4 | 0 |
| Síntese | 13 | 1 | 0 |
| Calculadora | 7 | 4 | 0 |
| Remessas | 7 | 3 | 2 |
| Reservas | 5 | 5 | 2 |
| Memorando | 6 | 0 | 0 |
| Total | 73 | 22 | 4 |

Esses são os 99 pareceres brutos de `verdicts`. Apenas 87 notas entraram em `ratings`. O parecer de propósito em remessas não trouxe o trecho obrigatório do cliente e o laboratório exige todas as evidências de uma repetição antes de registrar suas notas. Os 12 pareceres dessa entrevista permanecem disponíveis. O memorando passou nas seis avaliações de conteúdo, mas a proposta original omitiu três tópicos que o MadHive recompôs. O controle estrutural bloqueou a aprovação.

O material apresentado ao Tutor inicialmente omitia as decisões tipadas por canal ao avaliar o texto de Canais. O adaptador passou a fornecer também `observed` e `exempt`. Uma conferência separada sobre as mesmas propostas reconheceu os idiomas e a autenticação na calculadora (`046a607e4f3a037f`), manteve a aprovação das remessas (`e12d194b03b2436b`) e a reprovação das reservas (`3bc64a49a117ca39`). A perda de conexão no balcão e na TV continuou sem definição. Os pareceres originais permanecem na tabela.

O diagnóstico dos três casos anteriores orientou a edição. O material apresentado ao Tutor, a reconstrução do histórico e o modo de avaliação desta aula diferem das tentativas anteriores. Não se pode atribuir todas as perdas à alteração de uma instrução. Antes de outra hipótese, separar a perda da decisão do escritório, a ausência de um gatilho de investigação e a falha de citação do próprio Tutor.

### Perguntas para a conversa sobre a base

- **Quando encerrar uma investigação?** Na calculadora, confirmar o computador e o funcionamento offline deixou sem resposta a possibilidade de mensalidade. O cartão de Restrições já admite esse assunto. Precisamos identificar o sinal que justificaria perguntar e o que permitiria dispensar a pergunta.
- **Quando abrir um aprofundamento?** No caso `cobranca.2`, a Flora registrou um sinal sobre disparo, intervalo e parada de rotinas recorrentes. A frequência dos lembretes estava clara. A condição de parada continuava pendente. Verificar se uma sondagem condicional resolve o problema antes de criar outro cartão.
- **Essa distinção é reutilizável?** Em `transferencia.1`, a Flora identificou o sensor que inicia a gravação de uma tentativa de skate e perguntou até onde o vídeo deveria ir. Também sinalizou a necessidade de separar o fim da captura do momento em que o vídeo pode ser assistido. Testar um aprofundamento para operações automáticas nos dois domínios e um controle sem repetição nem intervenção posterior.
- **O que ficou fora do recorte?** Distinguir a decisão de manter um histórico da restauração do último estado de trabalho. Em uma interface com texto ainda incerto, conferir também se a aplicabilidade de idiomas chegou a ser investigada antes de atribuir a perda a um cartão ausente.

Um aviso de cobertura surge a partir de uma fala. Uma necessidade nunca mencionada pelo cliente pode passar despercebida. Comparar a entrevista com as tarefas do leitor independente e com as condições de ativação dos ramos. Só então encaminhar um tema recorrente para uma aula de curadoria separada.
