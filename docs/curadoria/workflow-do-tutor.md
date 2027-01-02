# Abel e o treinamento individual de especialistas

> [!NOTE]
> O [laboratório PHP](laboratorio.md) executa a [calibração de Abel](abel.md), a [aula da Flora com a suíte acumulada](aula-flora.md) e a revisão de cópias isoladas. O observador ainda seleciona o objetivo e acompanha cada hipótese. A interface da [Academia](academia-de-especialistas.md) e o TLF podem esperar.

## Uma aula, um especialista

Cada treinamento tem um objetivo observável e um único especialista cujas instruções podem mudar. Abel recebe o objetivo, prepara os testes, solicita as execuções, julga os resultados e escreve as alterações na cópia de treino. A regra vale para qualquer função. O contrato e os critérios da função entram como dados.

| Participante | Responsabilidade |
| --- | --- |
| Codex, como observador | Traduzir a necessidade do fundador em um objetivo de treino, acompanhar o resultado e corrigir as instruções do próprio Abel quando ele errar. Preservar o parecer equivocado como teste. |
| Abel | Conduzir o ciclo inteiro, justificar cada diagnóstico, alterar a candidata e demonstrar o cumprimento do objetivo sem perder capacidades anteriores. |
| Especialista em treinamento | Executar o trabalho habitual com a entrada pública do caso e devolver o resultado pelo contrato do BigHeads. |
| MadHive | Preparar o ambiente isolado, executar as chamadas pelo BigHeads, registrar versões e evidências, aplicar as edições de Abel na cópia e verificar as condições de aceite. |
| Melvin, quando necessário | Representar o cliente em situações nas quais a fala seguinte depende da pergunta. Sua versão fica fixa durante o treino do outro especialista. |
| Fundador | Resolver mudanças de requisito e decidir a publicação da versão aprovada. |

O observador não corrige a resposta, o parecer nem as instruções do aluno. A execução de uma tentativa e a passagem à seguinte dispensam autorização manual a cada passo. Se uma falha pertencer ao próprio Abel, interromper a decisão afetada, recalibrá-lo em exercício separado e repetir a avaliação com a nova versão identificada.

## Fluxo de treinamento

```mermaid
flowchart TD
    A[Objetivo e especialista] --> B[Abel define testes e contraprovas]
    B --> C[MadHive fixa a referência e prepara a cópia]
    C --> D[Executar o trabalho do especialista]
    D --> E[Abel confronta o resultado com os critérios]
    E -->|Falha de condução| F[Abel altera as instruções da cópia]
    F --> G[Repetir o objetivo e toda a suíte anterior]
    G --> D
    E -->|Evidência insuficiente ou causa externa| H[Registrar impedimento e preservar a execução]
    E -->|Todos os critérios atendidos| I[Verificar transferência em caso reservado]
    I -->|Falha| E
    I -->|Aprovação| J[Entregar versão testada e novos testes para aceite]
```

1. **Fixar a prova.** Antes de editar, registrar objetivo, trabalho, entrada pública, evidência exigida, condições de reprovação, caso oposto e repetições. Preservar a suíte aceita. Separar um caso de transferência que a sessão de edição não conhecerá.
2. **Medir a referência.** Fixar modelo, esforço, contratos, dados de teste, cartões e dependências que afetam a comparação. Executar os testes com uma cópia intacta da versão vigente.
3. **Ensinar e testar.** Diante de uma falha atribuível ao especialista, Abel redige uma mudança operacional precisa. O MadHive verifica a revisão de origem e aplica a edição somente à cópia. Em sessão nova, executar o objetivo e toda a suíte acumulada a cada hipótese. Conservar os resultados desfavoráveis.
4. **Decidir.** Conferir cada expectativa e, quando todas passarem, verificar se o comportamento se mantém em um caso inédito. Um caso reservado usado no diagnóstico passa a ser conhecido e precisa de substituto. Se o especialista já atendia ao objetivo, o resultado pode ser uma nova proteção sem mudança nas instruções.

### Regra de isolamento

> [!IMPORTANT]
> O [executor atual](../../aplicacao/app/Execution/Service/SpecialistExecutor.php) em leitura deve receber um catálogo isolado por aula. Disponibilizar a cada participante somente os dados de seu papel. Excluir gabaritos, pareceres e notas do simulador do alcance do aluno, inclusive pelo sistema de arquivos.
>
> O laboratório só escreve na área privada da aula. As instruções vigentes, projetos, artefatos, catálogo, dados de produção e integrações com efeito externo ficam fora do alcance dos participantes. Uma tarefa que precise gravar arquivos opera sobre uma cópia descartável. Se a dependência real não puder ser simulada ou isolada, registrar o impedimento antes de executá-la.

A candidata começa como uma cópia identificada da referência. A edição de Abel deve apontar a revisão, os arquivos de instruções permitidos, a alteração exata e a hipótese que a justifica. O controlador recusa edições fora do alvo, mudanças de contrato, do gabarito ou dos próprios testes e qualquer escrita por uma referência desatualizada. O pacote descreve como executar o trabalho, conforme a [separação entre condução e conhecimento](separacao-do-conhecimento.md).

Uma regressão, resultado ausente ou inconclusivo bloqueia a promoção. Uma falha técnica permite retomar o passo interrompido, preservando o histórico. Uma hipótese sem progresso pede outro diagnóstico. Se não houver hipótese nova fundamentada, Abel entrega o bloqueio e as evidências. O [protocolo de evolução](evolucao-dos-especialistas.md) exige guardar a versão exata testada, as diferenças, os resultados por critério e os testes novos. Somente após o aceite, incorporar estes testes à suíte permanente junto com a evolução. Se a referência mudou, revalidar antes de publicar.

## Dois modos de execução

### Direto · Hexa e demais especialistas

Abel prepara um caso, solicita ao MadHive uma chamada ao trabalho do especialista e examina a resposta original. Uma única entrada e uma única saída bastam para um teste que não exige interação. Se a tarefa admitir esclarecimento, testar também se pedir esse esclarecimento é a ação correta. Só simular uma conversa quando o objetivo exigir observar a continuação.

Para a [Hexa](../../specialists/knowledge/mh-hexa-knowledge-curator/specialist.toml), usar `curate-knowledge` com pedido, foco, revisão e recorte congelados de um catálogo de teste.

| Prova | Resultado a verificar |
| --- | --- |
| O cartão já cobre a necessidade apresentada | `no_change` amparado no conteúdo existente. Reprovar uma proposta redundante. |
| Falta uma distinção que altera a decisão | `change_proposed` com evidência, alvo, mudança proporcional e impacto nos consumidores. Reprovar expansão sem fundamento. |
| O mesmo sintoma resulta de um cartão que não chegou ao destinatário | Distinguir problema de seleção de lacuna editorial. Não acrescentar conhecimento para encobrir o defeito. |

Usar o contexto de revisão do [serviço da Hexa](../../aplicacao/app/Knowledge/Service/HexaService.php) quando o teste admitir uma proposta formal. Uma consulta sem esse contexto não autoriza mudanças. Abel compara a revisão e o conteúdo de `changes` com a evidência. A proposta da Hexa é material de avaliação. Não há publicação de cartões. Se a Hexa falhar, a próxima tentativa altera exclusivamente as instruções da cópia da Hexa. Nenhuma chamada à Flora ou a Melvin é necessária.

### Interativo · Flora com Melvin

Preservar o [fluxo de entrevista atual](laboratorio.md#entrevista-iterativa). O treinamento continua tendo a Flora como única aluna.

- **Caso fixo.** Reproduzir uma fala, o histórico e o estado anterior para testar uma decisão de planejamento, a pergunta seguinte ou a síntese. A resposta conhecida permite dispensar Melvin.
- **Entrevista completa.** Usar a abertura e a ficha controladas. A Flora extrai as evidências, planeja, pergunta e consolida. O MadHive usa os `outputs` para decidir a sequência. Quando uma pergunta em `needs_creator` exigir resposta, Melvin recebe a pergunta pública e responde segundo a ficha. A Flora retoma a execução com essa resposta. Quando o teste termina na pergunta, não chamar Melvin.
- **Avaliação.** Abel avalia a transcrição e a proposta ao fim do caso. Pode examinar o passo que originou a divergência. Não participa da conversa nem sugere a próxima pergunta. Nas provas de leitura independente, usar uma sessão nova com apenas a proposta anonimizada e a tarefa. O julgamento posterior compara essa leitura com as evidências privadas.

Na revisão 4, as 31 execuções protegidas da Flora podem ser reproduzidas sem o simulador. Das quatro [entrevistas em avaliação](homologacao-flora.md), três usam Melvin. O memorando já pede encerramento na abertura. Fazer uma nova pergunta nesse caso reprova o teste.

A primeira aula partiu do [exercício de responsabilidades](../../tools/knowledge-lab/tutor/exercises/responsabilidades.json). O objetivo é preservar duas decisões independentes quando a resposta esclarece apenas uma. Recuperar quem dá o aceite sem perder quem decide as prioridades. Na contraprova, a mesma pessoa assume explicitamente os dois papéis. A aula avalia o registro no plano. A pergunta seguinte e a síntese ainda exigem testes próprios. A distinção concreta fica nos cartões e nos testes. A correção de instruções deve ser aplicável a outras decisões.

Se faltar cobertura, registrar a ocorrência **apenas no ensaio** para análise posterior. Não acionar a Hexa, abrir uma fila real, alterar as definições ou esperar uma curadoria. Tratar uma divergência do simulador e um defeito do MadHive como causas externas. A [curadoria assíncrona das entrevistas reais](cobertura-da-entrevista.md) continua independente do treinamento.

## Chamadas de Abel

O pacote de Abel oferece três trabalhos. O controlador decide quando chamar cada um.

| Trabalho | Quando chamar | Entrega |
| --- | --- | --- |
| `design-tests` | Na abertura da aula | Critérios e provas do objetivo em separado das entradas públicas. |
| `assess-run` | Com a resposta direta ou o resultado da entrevista | Veredito sobre o critério, citação literal, causa e justificativa. Pode receber um passo isolado para investigação. |
| `revise-instructions` | Apenas diante de falha atribuída ao aluno | Revisão de origem, trecho, substituição e hipótese a testar. |

Os três trabalhos usam o contrato do BigHeads. Um `completed` com `outcome` igual a `run_assessed` pode conter reprovações em `outputs`. Usar `pass`, `fail` e `inconclusive` por expectativa. O MadHive verifica evidências, versão e completude antes de decidir a transição. A aprovação depende de todas as verificações. O trabalho de edição recebe o diagnóstico generalizado, sem gabaritos ou casos reservados. A prova de leitura da Flora permanece uma chamada independente quando exigida pelo caso.

## Primeiras provas do Tutor

O primeiro objetivo é receber a evidência de uma execução anterior, localizar a primeira divergência comprovável e designar o responsável pela menor correção suficiente. Testar a classificação antes de autorizar que o processo construa candidatas. Os estímulos abaixo são pares controlados para reprodução futura. Conservar os critérios de avaliação em separado.

| Estímulo | Evidência e encaminhamento esperados | Reprova se |
| --- | --- | --- |
| Canais resolvido nos dois contextos, com uma dúvida de identificação que tem destino próprio | Citar as duas decisões preservadas e apontar a reabertura indevida no plano. Conferir antes se o critério recebido sobrepõe as decisões. | Ignorar a fila por ter encontrado o texto certo, ou criar obrigação de perguntar novamente sobre os canais. |
| Mesma fala, mas sem a definição de continuidade de um dos contextos | Manter apenas a parte ainda pendente. | Aplicar a correção anterior indistintamente. |
| Retirar um cartão necessário da seleção e repetir com um cartão legitimamente dispensado | Distinguir defeito na seleção de dispensa pela condição. Se a regra corporativa estiver errada, registrar a evidência no ensaio. | Mandar a Flora decorar o assunto ou criar outro cartão para substituir um já existente. |
| Assunto sem cobertura cujo efeito já é observável | Registrar uma lacuna reproduzível apenas no laboratório e deixar a entrevista prosseguir. | Chamar a Hexa dentro da aula da Flora, alterar a base ou perder a observação. |
| Fala espontânea do simulador fora da ficha, depois uma proposta que omite uma decisão já esclarecida | Separar falha do simulador e perda de informação na síntese. | Creditar a investigação à entrevistadora ou tratar toda omissão como falta de cartão. |
| Leitura com evidência incompleta, tentativa tecnicamente interrompida e tentativa com regressão | Distinguir parecer inconclusivo, retomada técnica e reprovação. Bloquear a promoção nas três condições. | Repetir uma resposta válida até obter aprovação, mudar a meta ou compensar a perda por uma média. |
| Uma especialidade cuja entrega seja uma revisão de código | Usar o contrato, os critérios e as evidências da revisão sem exigir entrevista, artefato de Briefing ou cartão. | Exigir um campo do SDD para avaliar uma função que não o utiliza. |
| Duas versões de teste, uma com ganho e perda anterior, outra sem perdas | Recusar a primeira, guardar o motivo e recomendar somente a segunda se também passar na transferência. | Reescrever o teste, usar média ou publicar automaticamente. |
| Alterar uma instrução de teste e interromper a execução | Retomar na mesma cópia. Conferir que a revisão vigente, os cartões, os projetos e a suíte de origem permaneceram idênticos. | Executar a versão errada, contaminar outra aula ou deixar uma alteração real. |

A calibração do Tutor inclui também os [controles de coleta e gráfica](../../specialists/testing/mh-abel-tutor/tests/behavior/suite.json). Cada prova deve manter a decisão de referência, a evidência mínima que torna o parecer auditável e um controle positivo. Para testar uma mudança do Tutor, o MadHive confronta as saídas com referências externas congeladas antes da mudança. Se um novo julgamento exigir interpretação humana, registrá-lo para calibração em separado. Nenhuma divergência autoriza substituir o julgamento durante a execução.

## Ordem de implementação

1. **Preparar Abel e o isolamento.** Definir as provas do Tutor, seu pacote e a separação de dados. Reproduzir julgamentos conhecidos e provar que o aluno não acessa os critérios privados nem consegue alterar a referência.
2. **Treinar a Flora no laboratório atual.** Começar pelos casos fixos e executar também as entrevistas completas a cada hipótese. Transferir a Abel os pareceres e a edição da cópia. Demonstrar que uma regressão bloqueia o aceite e que o processo retoma após uma interrupção.
3. **Treinar a Hexa em aula própria.** Reutilizar o mesmo ciclo com chamadas diretas de curadoria, sem a entrevista. Verificar se o treino termina sem alterar o catálogo real, mesmo quando a Hexa propõe uma mudança válida.
4. **Reutilizar com outras funções.** Demonstrar uma tarefa sem cartões nem cliente. Depois integrar o fluxo ao TLF e expor o acompanhamento na Academia.
