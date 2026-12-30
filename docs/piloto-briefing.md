# Primeiro piloto funcional do MadHive

> [!NOTE]
> O [Discovery do MadHive](discovery/revisao.md) já entrega uma proposta estruturada em modo de leitura. A área de trabalho já identifica o projeto e sua pasta. A integração da conversa e a publicação de artefatos estão no [roadmap para discussão](roadmap.md).

## O que já podemos experimentar

Após entrar no MadHive, confira as [configurações do Codex](../aplicacao/docs/index.md#codex-e-discovery) e abra `/discovery` para iniciar uma entrevista. Em **Desktop → Idiomas e escrita**, o especialista ofereceu incluir RTL, manter a dispensa ou decidir depois. A resposta pediu suporte imediato. A [proposta](../aplicacao/docs/discovery-proposta.png) mostra a mudança de duas decisões e mantém a estreia em `pt-BR`. O arquivo original e a cópia conservaram a mesma revisão após os dois turnos.

A [área de trabalho](../aplicacao/docs/navegacao.md) começa sem projeto aberto. O [piloto da calculadora](../aplicacao/docs/index.md#experimentar) em `/piloto` permite buscar cartões e anexar uma referência ao chat. Só o envio cria a conversa. Na configuração padrão, o executor PHP usa o Discovery do BigHeads, valida uma pergunta de espaçamento simulada e restaura a pausa para receber a resposta. A conversa sobrevive ao reinício. A simulação sempre faz a mesma pergunta, independentemente da referência. O Briefing continua somente para leitura.

O [protótipo local](../prototipos/index.html) permite alternar entre [calculadora](../prototipos/cenario.js) e [MadHive](../prototipos/projeto-madhive.js), com janelas, árvore, busca, referências e conversas próprias. O [guia do protótipo](../prototipos/docs/index.md) descreve o ensaio de revisão com vários blocos. Os cartões ilustram a apresentação, sem correspondência obrigatória de um cartão para cada decisão estruturada. Os especialistas são simulados e a sessão termina ao recarregar a página.

O [contrato de descoberta](discovery/descoberta.schema.json), o [repertório](../definitions/repertoires/discovery-briefing.json) e o [exemplo estruturado da calculadora](../mh-docs/discovery/exemplo-calculadora.json) orientam a revisão. A aplicação usa o executor PHP.

O [ensaio em Python](conversas/executor.md) permanece disponível como referência do protótipo.

## Passagem do piloto para o projeto

O [cadastro de projetos](../aplicacao/docs/configuracoes.md#projetos) mantém o catálogo no MySQL. A área de trabalho permite abrir o MadHive e ler seu Briefing. As rotas de conversa do piloto continuam usando o identificador `calculadora` e uma cópia de trabalho própria. A abertura do projeto na área principal ainda não conecta o chat ao documento.

O [roadmap](roadmap.md) prioriza os navegadores da empresa e do projeto. Ao retomar as conversas, a proposta é testar uma revisão em leitura no projeto real e reaproveitar a calculadora como cenário de regressão. A escolha do formato de histórico e do momento de publicação continua aberta.

## Critério de demonstração da futura revisão de artefatos

Abrir um projeto de teste com o Briefing da calculadora em sua pasta de artefatos e `rtl` igual a `false` nos contextos `desktop` e `console-linux`. Escolher **Desktop → Idiomas e escrita → Revisar**. Enviar ao Discovery “Prepare o desktop para traduções e RTL. A estreia continua só em português. Preserve o terminal”.

| Situação | Evidência esperada |
| --- | --- |
| Revisar e desistir antes de enviar | Nenhuma chamada ao agente e nenhuma gravação no Briefing. |
| Pedir apenas uma explicação ou recusar a proposta | A conversa permanece disponível. O arquivo e sua revisão permanecem iguais. |
| Aceitar a revisão | `multilingual` e `rtl` passam a `true` no desktop. A entrega continua em `pt-BR` e o terminal permanece intacto. |
| Reabrir após reiniciar o serviço | Reencontrar a decisão, a mensagem que a motivou e a revisão anterior. |
| Receber uma proposta baseada em revisão antiga | Preservar a versão atual e esclarecer o conflito antes de aplicar outra revisão. |

Verificar também a primeira entrega em um projeto vazio. Se o arquivo tiver sido criado por outra pessoa durante a entrevista, preservar seu conteúdo e apresentar o conflito antes da gravação.
