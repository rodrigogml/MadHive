# Cobertura da entrevista e curadoria assíncrona

> [!NOTE]
> A [Flora v5](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) já pode registrar uma suspeita no [laboratório de entrevistas](laboratorio.md). A Hexa pode examiná-la em outra execução. O Chat de projeto, o envio entre instâncias e uma caixa corporativa na aplicação ainda estão em planejamento. Veja o [ensaio de continuidade](continuidade.md).

## Responsabilidades

**MadHive** designa o software. Na descrição de uma ação de IA, usar o nome do especialista ou sua função enquanto ele não tiver nome. O MadHive consulta, agrupa, registra e executa os controles. O Discovery interpreta a conversa e cuida do Briefing. A [Hexa](../hexa.md) avalia a cobertura da base corporativa e formula propostas de curadoria.

O Discovery consulta o serviço de conhecimento do MadHive. Ele não chama a Hexa e não aguarda resposta dela. Se a entrevista encontrar uma possível lacuna, o Discovery trata a necessidade do produto com o usuário. O conteúdo e a fonte permanecem no projeto. Se faltar um destino adequado, a pendência continua visível. Uma questão indispensável ao projeto pode impedir a conclusão do Briefing, independentemente do andamento da curadoria.

## Caixa local do laboratório

Uma pergunta pendente é uma dúvida sobre o produto. Uma observação é uma dúvida sobre a capacidade do repertório de orientar a entrevista. O cliente pode ter dado a resposta inteira e ainda assim ter mostrado uma distinção que faria falta no próximo projeto.

| Momento | Comportamento |
| --- | --- |
| Planejamento da Flora | Em `plan-briefing-round`, a saída continua `completed / round_planned`. O [contrato](../../specialists/sdd/mh-flora-sdd-discovery-briefing/output-schema.json) exige `outputs.coverageNote`. Normalmente o valor é `null`. Uma nota traz decisão, motivo, impacto, trecho da última fala e até três caminhos ativos examinados. |
| Validação pelo MadHive | [CoverageNote](../../tools/knowledge-lab/CoverageNote.php) exige uma fala do cliente, trecho literal e caminhos distintos no recorte. Uma referência inconsistente gera `coverageWarnings` e fica fora da caixa. O plano válido segue. Uma saída que viole o schema continua sujeita à rejeição pelo BigHeads. |
| Registro local | [RunStore](../../tools/knowledge-lab/RunStore.php) grava o plano e a ocorrência no mesmo estado cifrado em `aplicacao/storage/app/private/knowledge-lab/`. A chave é o par ensaio e número da fala. Contam-se as falas públicas a partir de 1, inclusive as perguntas. O número do passo de execução é outro campo. |
| Triagem sob comando | [CoverageTriage](../../tools/knowledge-lab/CoverageTriage.php) usa `curate-knowledge` da Hexa em uma consulta nova, sem autorização de mudança formal. O parecer concluído fica cifrado em separado. A leitura da ocorrência funciona inclusive durante uma pausa da Flora ou após o encerramento. |

O registro conserva a revisão da abertura, uma assinatura dos critérios efetivamente selecionados e as fichas dos candidatos como estavam no planejamento. A Hexa recebe a descrição geral da dúvida, os IDs de cartões ativos e os critérios desses candidatos. O operador pode indicar até três cartões corporativos para comparação, inclusive de outro repertório. O MadHive resolve a versão vigente desses cartões na hora da consulta.

> [!IMPORTANT]
> Este piloto é exclusivo de simulações. O envio exclui a citação original, as falas, os caminhos de contexto, a ficha de Melvin e a sessão. O texto que a Flora redige ainda precisa de revisão antes de qualquer uso com dados reais. O parecer integral de uma entrevista sintética (`parecer`) é uma operação diferente, com acesso às falas públicas.

Na raiz do MadHive, substitua os valores entre sinais de menor e maior pelos dados do ensaio.

```text
php tools/knowledge-lab/run.php observacoes
php tools/knowledge-lab/run.php observacoes <id>
php tools/knowledge-lab/run.php mostrar <id>
php tools/knowledge-lab/run.php triar <id> <fala> appearance.initial-theme appearance.themes
```

Use `observacoes` para listar o que está pendente (`pending`) ou já tem parecer (`reviewed`). Confira a fonte em `mostrar`. Somente `triar` pode consumir uma chamada à Hexa. Uma nova consulta com o mesmo recorte, ou sem informar cartões, recupera o parecer existente. O operador precisa de outro ensaio para mudar a comparação já concluída. Falhas e respostas inconclusas deixam a ocorrência pendente para nova tentativa. A triagem tem trava própria e conserva a posição e a pausa da entrevista. Nem a conferência interna sem nova fala nem o teste isolado de um único cartão geram ocorrências.

## Disparo independente da curadoria no TLF

> [!IMPORTANT]
> **Decisão para a integração futura.** Quando o MadHive aceitar uma observação da Flora, deverá solicitar automaticamente uma instância própria do workflow de curadoria no The Last Fool (TLF). A entrevista continua sem esperar o disparo ou o parecer. Não há `join` nem retorno de controle à Flora. Hoje o laboratório usa a triagem manual por `triar`.

O gatilho é uma ocorrência válida em `outputs.coverageNote`. O mesmo `outcome` de planejamento com nota nula segue a entrevista sem disparar curadoria. A escolha da próxima pergunta continua independente da existência da nota.

1. **Registrar a intenção de disparo.** Na mesma transação MySQL que salva o planejamento, o MadHive grava a ocorrência e o envio pendente. Mantém na origem a ligação com a entrevista, a chamada, a fala e a evidência, sob as permissões do projeto. Nenhum metadado de curadoria entra em `mh-docs/`.
2. **Iniciar uma execução separada.** Após a confirmação da transação, o MadHive processa o envio em segundo plano. A central recebe somente a descrição generalizada autorizada e usa uma chave estável da instância de origem e da ocorrência para associá-la à instância de curadoria no TLF. O TLF já separa criação (`init`), execução (`run`) e consulta (`status`). O disparo a partir da observação e a correlação entre os sistemas ainda precisam ser implementados.
3. **Acompanhar na interface central do MadHive.** Exibir envios pendentes, execução, bloqueios, parecer da Hexa e eventual proposta. Uma solicitação de intervenção na curadoria pertence a essa instância. Sua resolução, recuperação ou conclusão preserva o estado da entrevista, inclusive se o Briefing já tiver sido encerrado. Aprovar e publicar uma alteração continuam sendo decisões separadas.

**Critério de verificação.** Com o TLF indisponível, a Flora deve conseguir fazer a próxima pergunta. Ao restabelecer o serviço, o MadHive reenvia a mesma ocorrência. Se a confirmação da criação se perder, consulta a instância associada à chave antes de repetir o disparo. Deve existir uma única instância de curadoria para aquela ocorrência, mesmo que a entrevista já tenha terminado.

## Contribuições de projetos e instâncias

A proposta é permitir que qualquer instância participante publique uma observação de cobertura por uma ferramenta do MadHive. Uma observação registra uma suspeita. A confirmação e a escolha da solução ocorrem depois, em outra execução.

1. **Registrar localmente.** Dar à ocorrência um identificador estável para reenvio. Identificar o trabalho, a revisão do repertório, o escopo afetado, a decisão necessária, os candidatos avaliados e a consequência observada.
2. **Enviar de forma assíncrona.** Se a central estiver indisponível, manter o envio pendente e permitir que a entrevista prossiga. Compartilhar apenas uma descrição generalizada autorizada. Conversa original, dados do cliente, segredos, caminhos e artefatos permanecem na origem.
3. **Agrupar na central.** Deduplicar reenvios pela identidade da ocorrência. Agrupar observações semelhantes preservando exemplos que tenham condições diferentes. Distinguir relatos reais de simulações. Mil variações geradas de um único caso contam como uma família de ensaios.
4. **Determinar a causa.** Separar falhas de recuperação, vínculo ou condição, interpretação do especialista e falta de cobertura. O MadHive pode preparar as evidências. Quando houver questão de curadoria, a Hexa analisa o conjunto em sua própria atividade. A análise pode concluir que o catálogo atual basta.
5. **Devolver o conhecimento pelo catálogo.** Uma definição aprovada e publicada torna-se disponível pelas revisões da base. O envio do relato não gera uma resposta síncrona, uma dependência do projeto ou uma atualização automática de artefatos passados.

Exemplo de uma observação sintética, sem estabelecer um contrato de transporte.

> O usuário dispensou o histórico de cálculos nos dois canais. Somente a janela precisa recuperar o último tema escolhido. Os cartões sobre tema inicial e opções de aparência cobrem a primeira abertura e as opções disponíveis. Falta esclarecer onde registrar a recuperação da preferência entre sessões.

## Ensaio supervisionado de expansão

**Decisão de desenho.** Usar rodadas curtas, reproduzíveis e supervisionadas. O objetivo é aumentar a cobertura útil sem alongar a entrevista. A quantidade de novos cartões não é uma meta.

| Passo | Atividade | Ponto de controle inicial |
| --- | --- | --- |
| Preparar | Na exploração livre Melvin inventa a situação. Para regressão, o responsável fixa o caso, as decisões esperadas e os controles. | Conferir a plausibilidade da abertura e o limite da rodada. |
| Entrevistar | O simulador desenvolve a necessidade conforme as perguntas. O Discovery recebe apenas as falas públicas e o recorte da entrevista. | O MadHive pausa após **cada resposta de agente**, inclusive a pergunta do Discovery. O responsável pelo ensaio decide continuar ou encerrar. |
| Avaliar | Na exploração, o simulador emite um parecer com referências às falas. Na regressão, o MadHive compara as decisões com o gabarito. | Conferir a evidência citada, as omissões, as perguntas repetidas e as dispensas indevidas. |
| Curar | A Hexa recebe um lote de observações com causa provável e os trechos corporativos pertinentes. Pode preservar, aprofundar, mudar um vínculo, criar, dividir ou reorganizar cartões. | Pausar a cada parecer e proposta. Registrar o ganho esperado e um caso que poderia piorar. |
| Repetir | Reexecutar o caso em uma cópia da base com a mudança candidata. Repetir também casos antigos e um caso reservado, desconhecido na elaboração da proposta. | Comparar antes e depois. Aprovação e publicação são decisões separadas do fundador. |

Manter o roteiro privado do cliente separado da entrevista e dos exemplos usados pela Hexa. O entrevistador não recebe o gabarito. A Hexa não avalia sozinha o sucesso da própria mudança. O responsável pode corrigir um gabarito incorreto. Conservar revisões, entradas e decisões de cada rodada para conseguir reproduzir uma regressão.

### Famílias candidatas para ensaios de regressão

| Família | Variação que deve mudar o percurso | Controle que deve continuar simples |
| --- | --- | --- |
| Calculadora | Só a janela lembra o tema em arquivo. Investigar continuidade por superfície e distinguir exigência de preferência. | Sem histórico e sem preferências persistentes, dispensar armazenamento do estado da calculadora. |
| ERP herdado | Uma planilha lê tabelas por 90 dias. Identificar o acesso adicional, as consultas e o marco inicial do prazo. | Se a planilha recebe um CSV exportado manualmente, dispensar a investigação de uma conexão própria ao banco. |
| Coleta de inventário | Dois operadores alteram o mesmo item sem conexão. Investigar conciliação após sincronização. | Um terminal de consulta somente leitura não exige resolução de edições concorrentes. |

Reservar variantes inéditas fora do material usado para propor as alterações. Repetir falas com vocabulário e ordem diferentes. A [pesquisa híbrida](../repertorios/busca-hibrida.md) precisa ser avaliada com a mesma revisão do repertório antes de concluir que faltou um cartão.

### Quando avançar ou parar

- Medir decisões indispensáveis cobertas com fonte suficiente, omissões, dispensas incorretas, perguntas desnecessárias, repetições, duração e custo. Uma lacuna apontada pode ser falha de busca mesmo quando o entrevistador parece tê-la ignorado.
- Aceitar uma candidata para avaliação quando corrigir a falha identificada, preservar os controles e funcionar além da frase que motivou a proposta. Um caso raro com impacto independente pode justificar um cartão. Perguntas que apenas esclarecem a mesma decisão permanecem como sondagens.
- Interromper a rodada ao atingir o limite de custo ou turnos combinado, repetir a mesma lacuna sem novas evidências, causar regressão ou não produzir ganho verificável. Manter a opção de encerrar sem mudanças.
- Aumentar a autonomia primeiro na reprodução de casos aprovados. Só então avaliar a redução das pausas. Nenhum avanço concede publicação automática.

## Dependências do piloto

Na aplicação, o [Discovery](../discovery/revisao.md) revisa um Briefing existente e a [publicação](../../aplicacao/docs/chat.md#publicar-a-pergunta-aprovada) trata a redação de uma pergunta existente. O laboratório exercita a [abertura do Briefing](../discovery/abertura.md) com seleção por canal e já permite [testar sondagens de Qualidade em cópia isolada](qualidade.md). Faltam a coleta em projetos reais, a comparação de mudanças estruturais e o acompanhamento de propostas ligadas a cada observação. A mensageria entre instalações pode vir depois da validação local.
