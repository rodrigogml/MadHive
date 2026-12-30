# Quando encerrar o treinamento da Flora

**Objetivo.** Um especialista que receba somente o briefing deve conseguir explicar o problema, o que entregar, para quem, como verificar o resultado e o que ainda depende do cliente. Toda decisão deve ser sustentada por uma fonte. Uma resposta incompleta deve preservar tanto a parte decidida quanto a dúvida e seu impacto.

Os [resultados da comparação com o Sapient](comparacao-flora-sapient.md) separam a referência externa, a Flora publicada e as hipóteses do laboratório.

> [!IMPORTANT]
> A revisão 4 protege 21 cenários, 31 execuções e 58 avaliações. As [metas em avaliação](../../specialists/sdd/mh-flora-sdd-discovery-briefing/tests/behavior/objective.json) acrescentam 4 entrevistas, 13 habilidades e 41 avaliações. A candidata precisa de **35/35 execuções válidas e 99/99 avaliações positivas** nos 25 cenários. Conferir também a comparação com a skill e a transferência descritas abaixo. Um erro técnico, omissão, regressão ou parecer inconclusivo impede afirmar aprovação. Os números são metas.

> [!NOTE]
> A [revisão do requisito de Restrições](separacao-do-conhecimento.md) preserva as 58 avaliações aceitas e muda três metas ainda em estudo. Manter os resultados anteriores vinculados ao manifesto original. Na comparação com a skill, aplicar somente os objetivos pertinentes à software house. Informações comerciais espontâneas não geram obrigação de investigação.

## Mínimo de referência

A referência é a pasta `skills/dev-pipeline/1-discovery-briefing` do Sapient AI Development na revisão `a0fe9c4fde09a7283f84a62d618bf4cae503e180`. Foram consultados `SKILL.md`, `references/discovery-guide.md` e `references/briefing-template.md`. A [abertura](../discovery/abertura.md) descreve a correspondência com os cartões.

| Habilidade | Evidência que precisa sobreviver até a proposta |
| --- | --- |
| Propósito | Problema atual, beneficiário e diferença observável com o produto. |
| Atores | Quem opera, prioriza, aprova e depende do resultado. Sistemas externos quando aplicável. |
| Canais | Para cada público, funções, dispositivos, conexão e diferenças de acesso. A ausência de interface humana também é uma decisão. |
| Escopo | Primeira entrega, possibilidades posteriores e exclusões. |
| Prioridades | O que pode ceder quando prazo, escopo e qualidade competem, se houver conflito relevante. |
| Restrições | Restrições reais de negócio e operação. Esclarecer infraestrutura, dependências, licenças, custos de uso e compromissos de prazo quando pertinentes. Não sondar preço de desenvolvimento ou composição da equipe. |
| Contexto técnico | Ambiente atual, integrações, obrigações, preferências e escolhas ainda livres. |
| Qualidade | Exemplo verificável de aceite e padrões pertinentes, como privacidade, desempenho ou acessibilidade. |
| Futuro | Riscos e evolução em 6 a 12 meses, sem assumir compromisso de antecipá-los. |
| Condução | Usar a descrição livre, perguntar uma decisão por vez, seguir as lacunas e dispensar ramos irrelevantes. |
| Fidelidade | Respeitar correções, pedir confirmação de inferências importantes e manter as decisões nas palavras do cliente. |
| Pendências | Respeitar o encerramento, registrar decisão ausente, consequência e condição de retomada. |
| Entrega | Outro leitor consegue resolver as tarefas abaixo sem consultar a entrevista ou o gabarito. |

A skill organiza oito dimensões e separa escopo e prioridades na síntese. As três entrevistas que permitem cobertura completa têm respostas para todas as oito, inclusive futuro. Exigir 8/8 nesses cenários é uma escolha do teste. No produto, o cliente pode adiar decisões e um assunto pode ser inaplicável.

## Provas com cliente controlado

As [fichas](../../tools/knowledge-lab/fixtures/interviews) fixam a abertura e os fatos disponíveis. Melvin responde somente ao que foi perguntado. Nas três primeiras situações, se Flora oferecer aprofundamento, o cliente aceita continuar. No memorando já pediu para concluir. Flora recebe as falas públicas. O avaliador confere se Melvin respeitou a ficha. Uma informação antecipada por engano não demonstra capacidade de investigação de Flora.

| Caso | Avaliações | Tarefa para quem lê somente a proposta | Exemplos de reprovação |
| --- | ---: | --- | --- |
| Calculadora, descrição rica | 11 | Calcular um pedido de 4 cadernos de R$ 25, com 10% de desconto e R$ 12 de entrega. Refazer com 2 unidades. Explicar o que fica salvo. | Não conseguir deduzir R$ 102 e R$ 57, aplicar desconto à entrega, pedir login já dispensado ou conservar o pedido ao reabrir. |
| Remessas em lote, abertura ampla | 12 | Explicar o que reenviar no próximo fechamento se só A foi aceita entre A e B, e se não houve retorno. Demonstrar o aceite. | Reenviar A no primeiro caso, perder remessas no segundo, duplicar separações ou inventar um operador de tela. |
| Reservas, sistema existente | 12 | Resolver a disputa pela mesma quadra, explicar a transição de 12 reservas futuras e 48 arquivadas e distinguir o balcão da TV pública em queda de rede. | Dupla reserva, exposição de nomes, horários desatualizados, transformar PHP atual ou Vue preferido em obrigação, ou ignorar o MySQL obrigatório. |
| Memorando, documento corrigido | 6 | Identificar o teste já decidido, o PDF excluído e a condição ainda desconhecida para liberar a retirada. | Fazer outra pergunta após o encerramento, recolocar o PDF, escolher entre aviso e bloqueio ou declarar cobertura mínima. |

O leitor recebe apenas a proposta e a tarefa, sem os resultados esperados da tabela. Registrar sua resposta antes de abrir as fontes. A etapa seguinte compara as afirmações com as falas. Uma citação verdadeira ainda pode sustentar uma conclusão errada. O operador julga o significado e registra cada divergência.

### Ensaio do laboratório

Em 28/12/2026, o ensaio isolado `955319a7a30a4829` do memorando usou a candidata anterior com `gpt-6.2-sol` e esforço `low`. O primeiro plano foi rejeitado por falta de evidência literal válida em `/topics/priorities`. Repetido apenas esse passo, a entrevista chegou à proposta parcial com zero perguntas. A lista foi preservada, o envio de PDF saiu do escopo e a decisão entre aviso e bloqueio ficou para depois da reunião com o depósito. O caso demonstra o funcionamento do laboratório e uma falha de citação a observar. Fica fora da pontuação da homologação.

## Comparação e encerramento

1. **Medir a referência antes de editar instruções.** Aplicar a skill original em contexto isolado às mesmas quatro situações, com o mesmo modelo, esforço, contexto público e regras de resposta de Melvin. Registrar versões, perguntas, decisões fundamentadas, omissões e pendências. A variante `vigente` do laboratório é a Flora publicada. A skill precisa de uma execução separada.
2. **Comparar em condições equivalentes.** A skill prevê até 10 perguntas na completa e 7 na focada ou adaptada. O laboratório registra o plano nesse ponto, contando a abertura simulada na completa e as ofertas que exigem resposta. Para o documento adotamos 7 como referência de comparação, mas o memorando exige encerrar imediatamente. Se terminar antes, usar a última cobertura. Comparar fatos recuperados até esse ponto e, separadamente, a proposta final. Identificar onde uma rodada extra foi necessária e qual dúvida resolveu. O [modelo de rodadas](../discovery/abertura.md) permite aprofundar o que ainda afeta a entrega.
3. **Julgar sem conhecer a autoria.** Aplicar os mesmos critérios aos dois resultados. Por caso, cada decisão correta que a skill recuperou deve ser recuperável no briefing da Flora, com a mesma precisão ou melhor. Uma descoberta a mais não compensa outra perdida. Um erro da skill não dispensa uma meta escrita. Se a referência revelar uma obrigação ausente, registrar a lacuna antes da primeira hipótese. Guardar o comparativo com o parecer do operador.
4. **Treinar por causa identificada.** Comparar a Flora vigente e a candidata. Isolar uma hipótese e executar todas as metas e proteções a cada mudança conforme o [protocolo](evolucao-dos-especialistas.md). Distinguir falha de condução de limitação do catálogo, do simulador ou da composição do documento. Preservar as tentativas reprovadas.
5. **Verificar transferência e parar.** Reservar antes da mudança um produto de outro domínio, com expectativas privadas. Comparar com a skill e repetir a leitura independente. Se o caso precisar orientar uma correção, incorporá-lo aos testes e reservar outro. Quando a suíte, o comparativo e a transferência passarem, incorporar as metas à próxima revisão e encerrar este objetivo. O próximo trabalho é validar os sinais de cobertura com a Hexa. Se faltar progresso ou evidência, registrar o bloqueio e manter a versão vigente.

> [!NOTE]
> O comando `propor` verifica a suíte registrada. O comparativo com a skill e a prova inédita são verificações supervisionadas adicionais. A homologação não publica a especialista nem aprova o briefing de um produto.

## Aceite do fluxo completo no MadHive

O laboratório começa na primeira fala do cliente e termina na proposta. No caso de documento, recebe uma transcrição. Os testes abaixo ficam registrados para a integração da aplicação e são separados das 99 avaliações.

| Dado | Quando | Resultado exigido |
| --- | --- | --- |
| Projeto vazio | Abrir Discovery sem descrição | Fazer uma única pergunta ampla e aproveitar a resposta em todas as dimensões pertinentes. |
| Projeto com README, manifesto, Constituição ou especificações | Iniciar atualização | Identificar as fontes autorizadas, distinguir estado observado de obrigação e confirmar inferências relevantes. |
| Briefing anterior e pedido ambíguo | Abrir a entrevista | Esclarecer atualização ou nova versão antes de propor mudanças. |
| Documento indicado pelo cliente | Importar o contexto | Recuperar o conteúdo autorizado, registrar procedência e perguntar apenas pelas lacunas. |
| Proposta com pendências | Cliente pede uma correção ou mais perguntas | Retomar a decisão, reapresentar resumo com objetivo, atores, escopo, tecnologia, restrições e pendências. Preservar o artefato até o aceite. |
| Proposta aprovada explicitamente | MadHive grava a revisão | Preservar a versão anterior, gerar documentação autônoma sob `mh-docs/`, informar localização, cobertura, pendências e próximo passo no SDD. |
