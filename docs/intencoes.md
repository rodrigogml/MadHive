# Da intenção do usuário à entrega

> [!NOTE]
> **Revisar** prepara uma referência ao cartão. O usuário expressa a intenção na mensagem que envia ao curador. O critério para acompanhar uma intenção e abrir demandas é uma proposta para o piloto.

## O que merece acompanhamento

Uma **intenção** expressa o que a pessoa quer entender, obter ou reconsiderar. Uma **demanda** reúne o trabalho necessário para entregar um resultado e conferir seu aceite. Uma intenção pode se resolver na conversa, alterar o rumo de um trabalho em andamento ou dar origem a entregas distintas.

O usuário pode escrever diretamente no chat ou [partir de um cartão](ide-de-projeto.md#revisar-um-cartão) encontrado durante a leitura do documento. A referência identifica o assunto. A mensagem pode pedir uma explicação, explorar uma hipótese ou propor uma mudança. Se houver dúvida sobre o objetivo, o especialista pergunta antes de avançar.

Proponho aproveitar o histórico da conversa. Uma explicação concluída ali dispensa cadastro adicional. Se restar uma pergunta, uma proposta ou uma consulta em andamento, o usuário deve poder retomar o assunto junto ao cartão ou à mensagem de origem. Respostas e correções continuam ligadas ao mesmo pedido, inclusive após uma troca de interlocutor.

| Para retomar o assunto | Informação que o MadHive preserva |
| --- | --- |
| O que foi pedido? | Mensagem original e eventuais respostas às opções apresentadas na conversa. A interpretação do especialista aparece separadamente. |
| A que se refere? | Projeto e, quando houver, referência ao cartão, documento, revisão e contexto consultados. |
| Quem está cuidando disso? | Responsável pela conversa de origem, contribuições atribuídas e próxima pergunta ou decisão. |
| O que ficou combinado? | Conclusão, alcance da decisão e vínculos com as revisões e demandas que surgirem. |

Essas informações podem ser recuperadas pelos vínculos com a conversa e o projeto. O usuário não precisa preencher outro formulário. A [documentação do produto](artefatos.md) registra as decisões resultantes com seus motivos e permanece independente do MadHive.

## Quando abrir uma demanda

**Há uma entrega que precisa ser acompanhada até o aceite e que ainda não cabe no trabalho em curso?**

- Se a conversa resolveu a dúvida, registrar a conclusão ali.
- Se a decisão cabe na entrevista ou em uma demanda aberta, atualizar a proposta correspondente. Verificar o que mudou no escopo e respeitar as aprovações aplicáveis.
- Se há uma nova entrega, propor uma demanda com o resultado esperado e a forma de conferi-lo. Consultar especialistas diferentes pode fazer parte da mesma demanda.
- Se outro produto assumir uma entrega com versão e aceite próprios, vincular as duas demandas. Uma oportunidade de [reúso](produtos-internos.md) ainda em estudo pode ficar registrada como possibilidade.

O [Favo](favo.md) participa quando há coordenação a decidir. O especialista responsável mantém o diálogo sobre o conteúdo. O aceite de uma revisão documental vale para aquela revisão. A autorização de execução segue o [processo da entrega](analise-inicial.md).

## Ensaio com a calculadora

O [Briefing fictício](repertorios/exemplos/calculadora.briefing-completo.md) prevê desconto percentual na janela e no terminal. O valor fixo ficou para uma avaliação futura. Os cenários abaixo partem dessa mesma definição em estágios diferentes.

Na leitura do Briefing, a responsável pela loja clica em **Revisar** no cartão *Regra de cálculo*. Escolhe a conversa da entrevista e envia a mensagem com a referência anexada.

**Responsável pela loja** — O que mudaria se o vendedor pudesse dar um desconto em reais? Quero entender antes de decidir.

**Discovery** — Em uma venda de R$ 80,00, 10% deixam o preço em R$ 72,00. Um desconto de R$ 10,00 deixa R$ 70,00. O vendedor precisaria indicar qual unidade está usando. Quer encerrar a consulta por aqui ou preparar uma proposta para a janela, o terminal ou ambos?

O Discovery pode oferecer respostas rápidas na própria conversa. A responsável também pode escrever livremente.

| Resposta e contexto | Consequência |
| --- | --- |
| “Era só para entender.” | Encerrar com a explicação. Manter a entrega percentual e a possibilidade futura de desconto fixo. |
| “Nos dois, desde a estreia.” Entrevista aberta. | O Discovery propõe ajustar prioridades, evolução e exemplo de aceite no mesmo rascunho. A especificação detalhará os limites do desconto. |
| “Nos dois, na próxima versão.” Produto em uso. | Verificar se já existe uma demanda para essa evolução. Se for nova, propor uma entrega com a mesma regra e evidências nas duas interfaces. |
| “Só na janela por enquanto.” | Explicitar a diferença entre as interfaces. Confirmar se o terminal continua aceitando apenas percentuais. Preservar a regra percentual comum. |

### Uma consulta que se ramifica

Para a versão em uso, o Discovery pode consultar Design sobre como distinguir `%` de `R$`. Design pode perguntar a Engenharia se o campo utilizado aceita as duas unidades. Se o campo for compartilhado, a equipe da biblioteca pode esclarecer quais versões já atendem ao caso. Cada consulta leva a questão específica e o contexto necessário.

Se o controle existente atender, a análise termina nessa ramificação. Se faltar suporte, o planejamento compara uma solução local com a evolução da biblioteca. Só há uma segunda entrega quando a equipe da biblioteca assume um resultado próprio. A atualização da calculadora ainda precisa ser verificada na loja.

### Como conferir a experiência

1. Anexar a referência ao cartão e perguntar sobre desconto em reais. Conferir se o especialista explica a diferença e preserva a decisão anterior.
2. Pedir uma proposta para os dois canais. Durante uma consulta, mudar de interlocutor e voltar ao cartão. Conferir se as respostas e a pergunta em aberto continuam disponíveis.
3. Restringir o pedido à janela. Identificar a proposta anterior como superada e manter no histórico o motivo da mudança. Se o Briefing tiver avançado desde o envio, comparar com a versão vigente.
4. Conferir que retirar uma proposta deixa as decisões vigentes intactas e que aceitar uma revisão do Briefing, por si só, não dispara implementação.
