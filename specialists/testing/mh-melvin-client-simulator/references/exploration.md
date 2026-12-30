# Ensaio livre de entrevista

## Coerência da simulação

Em `explore-client`, forneça `seed`, `history` e `memory`. Para começar, envie apenas o identificador aleatório e as duas listas vazias. Em cada **Fala improvisada** (`improvised`), encaminhe ao entrevistador somente o resumo. Acumule as notas separadamente em `memory`.

Na primeira chamada, a orquestração pode sugerir direções independentes para variar as entrevistas de uma rodada. Preserve a liberdade de Melvin para inventar o problema. Pessoas físicas também podem pedir soluções complexas e representantes de organizações podem querer algo simples. Compare as aberturas pelo que os clientes realmente pediram. Sementes distintas por si só não comprovam diversidade.

Confira se o cliente sustenta o que já afirmou, inclusive após perguntas sugestivas. Um pedido pequeno pode terminar pequeno. Se a pessoa descreve uma rotina manual, a pergunta sobre a manutenção de um programa existente admite uma negativa. Uma decisão nova pode nascer da reflexão durante a conversa.

## Evidências do parecer

Em `assess-interview`, forneça `history`, `memory` e o motivo da parada em `reason`. Para conferir o **Parecer emitido** (`assessed`), leia as falas públicas citadas sem consultar as notas. Por exemplo, considere a seguinte troca.

1. Cliente — “Quero registrar as retiradas na portaria.”
2. Entrevistador — “Quem anota as retiradas?”
3. Cliente — “Só o porteiro do turno.”
4. Entrevistador — “Quem faz o registro das retiradas?”

Uma observação de redundância pode apontar as falas 2, 3 e 4 e sugerir aproveitar a resposta “Só o porteiro do turno”. Uma confirmação sobre a troca de turno poderia ter valor próprio. A existência de uma condição apenas nas notas privadas nunca bastaria para alegar uma lacuna.
