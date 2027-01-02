# Cobertura da entrevista e curadoria assíncrona

> [!NOTE]
> Proposta para registrar observações e aperfeiçoar a cobertura da [Base de Conhecimento](../repertorios/README.md) durante a entrevista e em ensaios isolados.

## Responsabilidades

**MadHive** designa o software. Na descrição de uma ação de IA, usar o nome do especialista ou sua função enquanto ele não tiver nome. O MadHive consulta, agrupa, registra e executa os controles. O Discovery interpreta a conversa e cuida do Briefing. A [Hexa](../hexa.md) avalia a cobertura da base corporativa e formula propostas de curadoria.

O Discovery consulta o serviço de conhecimento do MadHive. Ele não chama a Hexa e não aguarda resposta dela. Se a entrevista encontrar uma possível lacuna, o Discovery trata a necessidade do produto com o usuário. O conteúdo e a fonte permanecem no projeto. Se faltar um destino adequado, a pendência continua visível. Uma questão indispensável ao projeto pode impedir a conclusão do Briefing, independentemente do andamento da curadoria.

## Disparo independente da curadoria no TLF

> [!IMPORTANT]
> **Decisão para a integração futura.** Quando o MadHive aceitar uma observação da Flora, deverá solicitar automaticamente uma instância própria do workflow de curadoria no The Last Fool (TLF). A entrevista continua sem esperar o disparo ou o parecer. Não há `join` nem retorno de controle à Flora.

O gatilho é uma ocorrência válida em `outputs.coverageNote`. O mesmo `outcome` de planejamento com nota nula segue a entrevista sem disparar curadoria. A escolha da próxima pergunta continua independente da existência da nota.

1. **Registrar a intenção de disparo.** Na mesma transação MySQL que salva o planejamento, o MadHive grava a ocorrência e o envio pendente. Mantém na origem a ligação com a entrevista, a chamada, a fala e a evidência, sob as permissões do projeto. Nenhum metadado de curadoria entra em `mh-docs/`.
2. **Iniciar uma execução separada.** Após a confirmação da transação, o MadHive processa o envio em segundo plano. A central recebe somente a descrição generalizada autorizada e usa uma chave estável da instância de origem e da ocorrência para associá-la à instância de curadoria no TLF. O TLF já separa criação (`init`), execução (`run`) e consulta (`status`). O disparo a partir da observação e a correlação entre os sistemas ainda precisam ser implementados.
3. **Acompanhar na interface central do MadHive.** Exibir envios pendentes, execução, bloqueios, parecer da Hexa e eventual proposta. Uma solicitação de intervenção na curadoria pertence a essa instância. Sua resolução, recuperação ou conclusão preserva o estado da entrevista, inclusive se o Briefing já tiver sido encerrado. Aprovar e publicar uma alteração continuam sendo decisões separadas.

**Critério de verificação.** Com o TLF indisponível, a Flora deve conseguir fazer a próxima pergunta. Ao restabelecer o serviço, o MadHive reenvia a mesma ocorrência. Se a confirmação da criação se perder, consulta a instância associada à chave antes de repetir o disparo. Deve existir uma única instância de curadoria para aquela ocorrência, mesmo que a entrevista já tenha terminado.

## Contribuições de projetos e instâncias

A proposta é permitir que qualquer instância participante publique uma observação de cobertura por uma ferramenta do MadHive. Uma observação registra uma suspeita. A confirmação e a escolha da solução ocorrem depois, em outra execução.

1. **Registrar localmente.** Dar à ocorrência um identificador estável para reenvio. Identificar o trabalho, a revisão da base, o escopo afetado, a decisão necessária, os candidatos avaliados e a consequência observada.
2. **Enviar de forma assíncrona.** Se a central estiver indisponível, manter o envio pendente e permitir que a entrevista prossiga. Compartilhar apenas uma descrição generalizada autorizada. Conversa original, dados do cliente, segredos, caminhos e artefatos permanecem na origem.
3. **Agrupar na central.** Deduplicar reenvios pela identidade da ocorrência. Agrupar observações semelhantes preservando exemplos que tenham condições diferentes. Distinguir relatos reais de simulações. Mil variações geradas de um único caso contam como uma família de ensaios.
4. **Determinar a causa.** Separar falhas de recuperação, vínculo ou condição, interpretação do especialista e falta de cobertura. O MadHive pode preparar as evidências. Quando houver questão de curadoria, a Hexa analisa o conjunto em sua própria atividade. A análise pode concluir que o catálogo atual basta.
5. **Devolver o conhecimento pelo catálogo.** Uma definição aprovada e publicada torna-se disponível pelas revisões da base. O envio do relato não gera uma resposta síncrona, uma dependência do projeto ou uma atualização automática de artefatos passados.

Exemplo de uma observação sintética, sem estabelecer um contrato de transporte.

> Na calculadora, o cliente quer recuperar o último tema escolhido ao reabrir a janela. É necessário verificar se há alguma definição de persistência dessa preferência entre sessões.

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

Reservar variantes inéditas fora do material usado para propor as alterações. Repetir falas com vocabulário e ordem diferentes. A [pesquisa híbrida](../repertorios/busca-hibrida.md) precisa ser avaliada com a mesma revisão da base antes de concluir que faltou um cartão.

### Quando avançar ou parar

- Medir decisões indispensáveis cobertas com fonte suficiente, omissões, dispensas incorretas, perguntas desnecessárias, repetições, duração e custo. Uma lacuna apontada pode ser falha de busca mesmo quando o entrevistador parece tê-la ignorado.
- Aceitar uma candidata para avaliação quando corrigir a falha identificada, preservar os controles e funcionar além da frase que motivou a proposta. Um caso raro com impacto independente pode justificar um cartão. Perguntas que apenas esclarecem a mesma decisão permanecem como sondagens.
- Interromper a rodada ao atingir o limite de custo ou turnos combinado, repetir a mesma lacuna sem novas evidências, causar regressão ou não produzir ganho verificável. Manter a opção de encerrar sem mudanças.
- Aumentar a autonomia primeiro na reprodução de casos aprovados. Só então avaliar a redução das pausas. Nenhum avanço concede publicação automática.
