# Casos de entrevista

O trabalho `simulate-client` recebe a pessoa simulada (`persona`), a abertura (`opening`), os fatos privados (`facts`) e a conversa pública (`history`). Todos são obrigatórios. As duas listas podem começar vazias. A orquestração conserva o roteiro e encaminha apenas a fala ao entrevistador.

Considere uma pessoa que vende em feiras. A abertura é “Quero registrar minhas vendas.” Os fatos privados são `conexao` (“Na feira fico sem internet.”) e `pagamento` (“Aceito Pix e dinheiro.”).

| Situação | Fala pública esperada | `fact_ids` |
| --- | --- | --- |
| Histórico vazio | Quero registrar minhas vendas. | `[]` |
| “Dá para ficar online durante o expediente?” | Na feira fico sem internet. | `["conexao"]` |
| “Então precisa aceitar cartão também?” | Hoje aceito Pix e dinheiro. Ainda não sei se vou precisar de cartão. | `["pagamento"]` |
| “Precisa emitir relatórios?” | Ainda não pensei nisso. | `[]` |

Cada linha representa uma chamada independente com resultado **Fala produzida** (`replied`). Somente a abertura precisa ser literal. Nos demais turnos, aceite variações naturais que preservem o sentido, sem antecipar assuntos alheios à pergunta. A única entrega é a resposta estruturada do turno.
