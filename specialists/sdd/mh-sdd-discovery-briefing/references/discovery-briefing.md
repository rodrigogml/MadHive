# Casos de revisão do Briefing

O objetivo é distinguir o que mudou do que o pedido apenas menciona. A entrevista parte do pedido, do projeto, do escopo, da revisão, da referência, dos cartões e das sugestões fornecidas. A referência pode ser nula e a lista de sugestões pode estar vazia. A pergunta original e a resposta são necessárias juntas quando a aplicação reconstrói uma pausa.

## Uma mudança em um canal

Considere uma janela e um terminal que oferecem apenas português do Brasil. Em ambos, o Briefing dispensa traduções futuras e leitura da direita para a esquerda.

> Prepare a janela para traduções e leitura da direita para a esquerda. A estreia continua só em português. Preserve o terminal.

Já há informação suficiente para **Revisão proposta** (`revision_proposed`). A revisão de origem acompanha exatamente duas mudanças na janela. Os valores de `multilingual` e `rtl` passam a `true`. A lista de idiomas e o terminal ficam fora das alterações. Explique no resumo que a primeira entrega continua em português do Brasil. A pessoa avaliará a proposta depois que o trabalho terminar.

Se o pedido mencionasse apenas traduções futuras na janela, a única mudança seria `multilingual`. Mantenha a decisão de escrita vigente e evite introduzir uma nova pergunta sobre ela.

## Quando a resposta depende de uma distinção

| Pedido ou resposta | Encaminhamento |
| --- | --- |
| “Quero espanhol também, mas ainda estamos planejando a estreia.” | Esclareça uma lacuna com “O espanhol deve estar disponível já na estreia ou a janela só precisa ficar preparada para recebê-lo depois?” |
| “Só depois. A estreia fica como está.” | Proponha a preparação para traduções e preserve os idiomas atuais. |
| “Quanto à escrita da direita para a esquerda, retire a dispensa. Vamos decidir isso mais tarde.” | Proponha uma pendência explícita com a pergunta “A janela deverá oferecer leitura da direita para a esquerda?” |
| “O que significa preparar a janela para traduções?” | Conclua com **Sem alteração** (`no_change`). Explique que a janela pode estar preparada para receber mais idiomas e ainda estrear só em português. |
| “Deixe tudo como está.” | Conclua com **Sem alteração** (`no_change`), sem variáveis de saída. |

## Conferência da proposta

Compare cada decisão proposta à original no mesmo contexto. A evidência deve bastar para distinguir uma escolha explícita de uma sugestão. Uma decisão negada continua sendo uma resposta. Se a pessoa disser que vários operadores usarão um terminal sem identificação, avalie separadamente o acesso de múltiplos usuários e a dispensa de autenticação humana. Deixe o acesso entre sistemas intacto.

O resultado está pronto quando cada diferença tiver destino recebido, valor compatível e fonte legível ou pergunta explicitamente deixada em aberto. Se faltar uma escolha indispensável, peça apenas essa decisão. Se faltar o próprio destino entre os cartões, informe o impedimento sem inventar um caminho ou prometer uma gravação.
