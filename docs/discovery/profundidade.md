# Profundidade da entrevista e prontidão do Briefing

> [!IMPORTANT]
> Este diagnóstico avalia os modos históricos `livre` e `progressivo`. Motivou o modo [iterativo](../curadoria/laboratorio.md#entrevista-iterativa) do laboratório. As contagens a seguir preservam a referência anterior à mudança.

## Onde se perdeu profundidade

A skill de origem é `skills/dev-pipeline/1-discovery-briefing` do repositório `skillSapientAIDevelopment`. Comparei `SKILL.md`, `references/discovery-guide.md` e `references/briefing-template.md` com `catalog/TLF/tlf-sdd-1-discovery-briefing` do BigHeads e com o pacote local de Flora. O guia de oito dimensões é idêntico na skill e no TLF. O TLF preserva a triagem, a síntese e a aprovação. Sua conclusão `briefing_saved` ainda informa a cobertura e as pendências depois de conferir o documento.

| Aspecto | Skill de origem | MadHive no ensaio |
| --- | --- | --- |
| Entrada | Lê fontes, distingue fatos e inferências, escolhe entrevista completa, focada ou adaptada. | Melvin inventa um pedido. Flora recebe falas e cartões. O MadHive ainda precisa fornecer fontes autorizadas quando houver um projeto existente. |
| Condução | Identifica lacunas nas oito dimensões. Uma fala pode cobrir várias delas. | O [pacote de Flora](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) e o [laboratório](../../tools/knowledge-lab/Exploration.php) priorizam o mínimo que muda escopo ou viabilidade imediatos. |
| Duração | Roteiro com uma ou duas perguntas por dimensão. Até dez perguntas no total na entrevista completa e sete na adaptada ou focada. | O limite inclui a síntese. Dez intervenções permitem nove perguntas. A extração de evidências usa uma chamada adicional por fala, sem ocupar uma pergunta. |
| Resultado | Escopo essencial, posterior e excluído, prioridades, restrições, fontes, inferências e pendências com impacto. A versão é submetida ao usuário. | O trabalho de abertura reutiliza o contrato de revisão. Entrega diferenças por caminho e um resumo. Após a proposta, a rodada segue para avaliação de Melvin. |
| Conferência | Confere as dimensões e dá oportunidade de corrigir ou complementar a síntese. | O [parecer da Hexa](../../tools/knowledge-lab/Interview.php) avalia a condução dentro do recorte da rodada. O material inclui critérios de suficiência, mas omite as sondagens, a prioridade e a obrigatoriedade dos cartões. |

A [intenção documentada](abertura.md#oito-referências-fixas) é mais abrangente que as instruções executadas. Na chamada estruturada, o executor PHP instalado usa os dados da solicitação, as instruções do chamador, o texto do especialista e a descrição do trabalho. O guia e o modelo de documento da skill não entram automaticamente no prompt. Flora trabalha apenas com o que recebe.

Há um efeito de combinação entre os dois papéis. [Melvin](../../specialists/testing/mh-melvin-client-simulator/specialist.md) guarda detalhes para quando for perguntado. Flora procura evidência que já indique uma mudança de escopo para aprofundar. Assim, uma restrição ainda desconhecida pode ficar invisível para ambos. O [seletor progressivo](../../tools/knowledge-lab/ChannelSelection.php) acompanha acesso humano, texto para pessoas e comunicação entre sistemas. Ele ainda não acompanha, dentro das dimensões gerais, o que foi investigado, dispensado ou deixado em aberto.

## Evidências dos ensaios

Amostra de dez entrevistas sintéticas do modo `livre`, todas concluídas com limite de dez intervenções, nas [rodadas de abertura](../curadoria/melvin-aberturas.md) e [de diversidade](../curadoria/rodada-diversidade.md). Foram 31 perguntas, de uma a sete por entrevista. Nenhuma atingiu o teto. A [recepção](../curadoria/recepcao-progressiva.md), em modo progressivo, é um caso adicional com duas perguntas das quatro disponíveis. As amostras não permitem comparar estatisticamente os modos ou medir o desempenho da skill original.

| Destino entre as oito dimensões | Propostas com valor marcado como `confirmed` nas dez entrevistas livres |
| --- | ---: |
| Propósito, atores, canais, primeira entrega e qualidade | 10 de 10 em cada um |
| Restrições | 9 de 10 |
| Contexto técnico | 4 de 10 |
| Evolução | 1 de 10 |

Contagem sobre `result.changes` dos registros locais, excluindo o reúso opcional. Isso mede presença de valores propostos. Não houve aprovação do cliente. Uma dimensão pode ser dispensável em determinado produto. A ausência de valor, sozinha, não prova que faltou uma pergunta.

- **Atores.** As dez propostas descrevem operadores. Nenhum dos dez valores de `actors` identifica explicitamente quem dá o aceite da entrega. Em uso pessoal pode ser a própria pessoa. Em uma organização, coordenar a rotina e aprovar o produto são responsabilidades distintas.
- **Acervo do bairro.** Oito dimensões receberam valores. A viabilidade da busca por rua, evento e época ainda depende de saber se as fichas exportadas contêm essas pistas. A presença de um texto sobre a exportação não resolve essa dúvida.
- **Recepção.** Seis dimensões receberam valores. Uso por várias pessoas e ausência de autenticação foram observados corretamente. O computador do balcão identifica um dispositivo. A superfície de uso, a conectividade necessária e a transição da planilha continuam abertas. A decisão sobre identificação foi suficiente para retirar o tópico inteiro de restrições da lista de pendências.

### Verificação do encerramento

Em memória, com o executor PHP e o transporte simulado, a entrada foi “Preciso de um sistema de pedidos. O vendedor lança os pedidos.” O teste devolveu uma proposta contendo somente `/topics/actors`, com o texto “O vendedor lança os pedidos.” e uma fonte. A chamada continha os nove cartões iniciais, inclusive o [critério de atores](../../definitions/cards/product.json) que pede operador, decisor e sistemas envolvidos.

O MadHive aceitou o valor, retirou atores de `pending` e passou a `assessment`. O teste verifica o caminho do programa, sem atribuir a fala simulada a Flora. Em [Exploration::finish](../../tools/knowledge-lab/Exploration.php), a lista de pendências é a diferença entre os caminhos ativos e os que receberam confirmação ou observação. Não há conferência das lacunas internas de um texto. A [proposta de esquema do artefato](descoberta.schema.json) também distingue cobertura estrutural de aprovação. A simulação não chegou a gerar esse artefato.

## O que a próxima etapa precisa saber

Na recepção, a pergunta de maior consequência é **“Quando uma pessoa assume o balcão, o que ela precisa reconhecer como novidade e o que precisa continuar visível de turnos anteriores?”**

| Resposta possível, ainda hipotética | Consequência para o escopo |
| --- | --- |
| Basta ver o que vale agora e as tarefas abertas. | Um quadro compartilhado pode bastar. |
| É preciso identificar o que mudou desde a última passagem de turno. | Será preciso definir o marco da passagem e preservar as mudanças relevantes. |
| Cada pessoa precisa reconhecer o que ainda não viu. | Surge uma necessidade de acompanhamento individual. Reexaminar a consulta livre sem pressupor que uma senha seja obrigatória. |

O próximo esclarecimento depende da resposta. Verificar se o primeiro turno precisará receber pendências da planilha é uma decisão sobre a estreia. A escolha de um importador é posterior. Este exemplo permite investigar a necessidade com os cartões de [produto](../../definitions/cards/product.json) e [operação](../../definitions/cards/operation.json) atuais.

O Briefing deve permitir nomear as funcionalidades candidatas, o público, o resultado observável, os canais, as restrições e os limites da entrega. A Constituição pode então extrair princípios duradouros. A Especificação detalha cenários, dados, exceções e critérios de aceite. Segundo a skill `3-specification-specify`, web, desktop, mobile e terminal são escolhas de escopo que não devem ser presumidas. A tecnologia de implementação fica para planejamento quando for uma escolha livre.

## Recomendação para o próximo ensaio

O [roteiro por rodadas](abertura.md#entrevista-por-rodadas) detalha como distribuir as perguntas entre as dimensões e quando oferecer aprofundamento ao cliente.

1. Conservar a abertura curta. Antes de sair da entrevista, revisar as oito dimensões com as evidências disponíveis. Aproveitar o que a pessoa já disse e separar inferências, dispensas justificadas e dúvidas reais.
2. Registrar as lacunas dentro das decisões. Em atores, por exemplo, preservar a operação conhecida e a dúvida sobre o decisor. Em primeira entrega, separar o indispensável, o que pode esperar e as exclusões expressas. Silêncio não equivale a exclusão.
3. Priorizar a pergunta que distingue alternativas de produto com consequências diferentes. Se a resposta só alterar implementação, encaminhá-la. Ao atingir o limite ou receber um pedido de encerramento, guardar a pendência, o impacto e o momento de retomada.
4. Entregar apenas o Briefing a quem vai especificar. Pedir que identifique uma funcionalidade, os atores, o resultado, as informações envolvidas, as superfícies, as restrições e as suposições necessárias. Uma dúvida que muda a entrega deve estar resolvida ou assinalada antes de recomendar a especificação daquela funcionalidade.
5. Comparar os resultados com o mesmo cliente e os mesmos cartões. Medir primeiro quantas decisões de escopo precisariam ser inventadas, quais lacunas relevantes ficaram invisíveis e quantas perguntas repetiram uma resposta. Medir à parte a duração e o custo. Só depois encaminhar à Hexa necessidades recorrentes sem cobertura adequada.

> [!TIP]
> Uma funcionalidade suficientemente delimitada pode avançar enquanto outras continuam em investigação. Evitar tanto o fechamento da entrevista por simples preenchimento de campos quanto a exigência de solucionar todos os detalhes antes de avançar.
