# Primeiro piloto funcional do MadHive

> [!NOTE]
> O [Discovery do MadHive](discovery/revisao.md) já entrega uma proposta estruturada em modo de leitura. Antes de aprovar ou versionar um artefato, precisamos criar ou abrir o projeto e identificar sua pasta de artefatos.

## O que já podemos experimentar

Após entrar no MadHive, confira as [configurações do Codex](../aplicacao/docs/index.md#codex-e-discovery) e abra `/discovery` para iniciar uma entrevista. Em **Desktop → Idiomas e escrita**, o especialista ofereceu incluir RTL, manter a dispensa ou decidir depois. A resposta pediu suporte imediato. A [proposta](../aplicacao/docs/discovery-proposta.png) mostra a mudança de duas decisões e mantém a estreia em `pt-BR`. O arquivo original e a cópia conservaram a mesma revisão após os dois turnos.

A [área de trabalho](../aplicacao/docs/navegacao.md) começa sem projeto aberto. O [piloto da calculadora](../aplicacao/docs/index.md#experimentar) em `/piloto` permite buscar cartões e anexar uma referência ao chat. Só o envio cria a conversa. Na configuração padrão, o executor PHP usa o Discovery do BigHeads, valida uma pergunta de espaçamento simulada e restaura a pausa para receber a resposta. A conversa sobrevive ao reinício. A simulação sempre faz a mesma pergunta, independentemente da referência. O Briefing continua somente para leitura.

O [protótipo local](../prototipos/index.html) permite alternar entre [calculadora](../prototipos/cenario.js) e [MadHive](../prototipos/projeto-madhive.js), com janelas, árvore, busca, referências e conversas próprias. O [guia do protótipo](../prototipos/docs/index.md) descreve o ensaio de revisão com vários blocos. Os cartões ilustram a apresentação, sem correspondência obrigatória de um cartão para cada decisão estruturada. Os especialistas são simulados e a sessão termina ao recarregar a página.

O [contrato de descoberta](discovery/descoberta.schema.json), o [repertório](../definitions/repertoires/discovery-briefing.json) e o [exemplo estruturado da calculadora](../mh-docs/discovery/exemplo-calculadora.json) orientam a revisão. A aplicação usa o executor PHP.

O [ensaio em Python](conversas/executor.md) permanece disponível como referência do protótipo.

## Próxima entrega proposta — criar e abrir projetos

O [cadastro de projetos](../aplicacao/docs/configuracoes.md#projetos) mantém o catálogo no MySQL. É possível selecionar e fechar o MadHive e ler seu Briefing. O piloto de conversa continua usando o identificador `calculadora` e uma cópia de trabalho própria. O histórico de versões do documento ainda está pendente.

1. **Sem projeto aberto**, oferecer **Novo projeto** e **Abrir projeto existente**. Manter as configurações gerais da empresa disponíveis.
2. **Ao cadastrar**, identificar o projeto por nome e raiz, localizar a [pasta de artefatos](artefatos.md#autonomia-da-documentação-do-produto) em `mh-docs/` e conferir se ela está dentro da raiz. Ao abrir uma pasta existente, preservar seu conteúdo.
3. **Ao abrir ou trocar de projeto**, atualizar a barra superior, as ferramentas, os artefatos e as conversas. Cada trabalho na fila mantém o projeto de origem mesmo que o usuário mude de projeto durante a execução.
4. **Ao abrir o Briefing**, ler o documento do projeto selecionado. Se ainda não existir, oferecer o início do Discovery. Se a pasta estiver inacessível, explicar o problema.

**Critério de conclusão.** Abrir um projeto com Briefing e outro vazio, alternar entre eles e reabrir ambos depois de reiniciar a aplicação. Cada um deve conservar seus caminhos e conversas. O projeto vazio deve continuar sem Briefing até que seu primeiro documento seja criado. A calculadora de demonstração só aparece quando selecionada.

## Etapas seguintes

1. **Iniciar o primeiro Briefing.** Em um projeto vazio, usar o [repertório](repertorios/cartoes.md) para orientar a entrevista, retomar uma pergunta e preparar a primeira proposta de documento.
2. **Aprovar a primeira entrega e as revisões.** Definir a forma de versionamento. Permitir aceitar ou recusar no chat do projeto. Na aceitação, conferir o destino e a revisão de origem, validar a estrutura, registrar a versão na pasta do projeto e atualizar a leitura. Se o arquivo mudou durante a conversa, apresentar a diferença ao curador para reconsideração.
3. **Ampliar a conversa.** Acrescentar novos tipos de bloco e a troca de especialistas. O primeiro encaminhamento do [Favo](favo.md) pode ser oferecer a entrevista ao Discovery. O botão **Revisar** já tem destinatário e segue diretamente ao curador.

O MySQL 9 foi escolhido para conversas, recibos, entregas e pausas do piloto. A forma de armazenar revisões dos artefatos continua aberta. O primeiro teste pode ser feito sem cadastrar toda a equipe, construir telas para outros artefatos ou configurar workflows do TLF. A integração com processos entra quando houver uma demanda que precise dessa coordenação.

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
