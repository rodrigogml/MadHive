# Flora e a investigação de um cenário de uso

O [modo iterativo do laboratório](laboratorio.md#entrevista-iterativa) usa uma situação relatada pelo cliente para avaliar a profundidade do Briefing. Se duas equipes puderem ler a mesma definição e entregar resultados diferentes ao cliente, vale perguntar pelo momento em que os resultados divergem.

## Como a pergunta é escolhida

Flora reconstitui o episódio principal ao [planejar a rodada](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md). O relato pode revelar o que dispara o trabalho, quem participa, as ações, o resultado e alguma exceção. Só entram os trechos úteis para entender a situação. O cliente pode esclarecer vários desses pontos de uma vez.

1. O MadHive verifica se cada citação existe literalmente na fala do cliente indicada. As perguntas da entrevistadora ficam fora das evidências. Uma nova leitura pode substituir o episódio, inclusive para retirar fatos corrigidos.
2. Flora pode sugerir uma pergunta e indicar qual decisão de escopo ou de aceite depende dela. A sugestão precisa apontar para um tópico global obrigatório em aberto. O episódio por si só não confirma decisões.
3. O [planejador](../../tools/knowledge-lab/RoundSchedule.php) distribui as perguntas entre dimensões. Uma sugestão só acompanha o turno quando o tópico correspondente é escolhido. Permanecem o limite de duas perguntas por dimensão a cada rodada e a preferência por dimensões que ainda não tiveram vez. Uma ambiguidade que impeça avançar pode justificar a segunda pergunta imediata.
4. Na conferência de suficiência, Flora pode reabrir uma decisão global já considerada resolvida. A síntese deve preservar a diferença entre a rotina de hoje, o resultado esperado e o que ainda depende de confirmação.

> [!IMPORTANT]
> Ter uma citação verificável garante a origem do trecho. A interpretação ainda precisa ser conferida. Por exemplo, “descobrimos quando o público chegou” relata o problema observado. Converter isso em um prazo de entrega exigiria confirmação.

## Ensaio com o Codex CLI

Usamos dois recortes independentes das [entrevistas por rodadas](rodadas-flora.md). Em cada abertura, repetimos a fala original e acompanhamos as três primeiras perguntas. Em cada fechamento, retomamos uma cópia do histórico anterior até a última resposta do cliente, com as decisões acumuladas. Refizemos o planejamento dessa fala, a conferência e as intervenções seguintes em uma nova sessão de Flora. A síntese e os pareceres anteriores ficaram de fora.

| Caso | Três primeiras perguntas da nova abertura | O que ficou mais claro |
| --- | --- | --- |
| Recepção | Ação ao encontrar uma pendência, responsável pelo registro, acesso no balcão | A equipe pode marcar a troca da placa como resolvida enquanto o aviso da sala nova continua visível. |
| Acervo | Resultado da busca, identificação do arquivo, acesso durante o atendimento | Mesmo sem imagem confirmada, a ficha precisa aparecer. O número da foto, o nome do arquivo e as anotações podem ajudar no vínculo. Uma descrição isolada pode deixar dúvida. |

Nas duas aberturas, a terceira pergunta investigou o canal de acesso. Havia outras perguntas possíveis sobre o episódio, mas a dimensão de canais ainda não tinha sido abordada. Os dois ensaios permanecem disponíveis para continuação.

### Fechamento da recepção

Depois das 12 perguntas originais, Flora perguntou o que permite retirar o aviso da tela. Melvin distinguiu uma oficina de um dia de uma mudança de sala sem prazo definido. A conferência revelou outra dúvida que afeta o comportamento observável. Quem precisa fazer o aviso sair?

- Se a hora de término for conhecida e informada no registro, o aviso pode sair sozinho naquele horário.
- Sem prazo, o aviso continua visível até alguém da recepção receber a confirmação da produção e registrar o fim da mudança.

A conclusão da tarefa de trocar a placa continua independente dessas duas regras.

### Fechamento do acervo

As 21 perguntas anteriores já haviam esclarecido que os dois programas poderiam coexistir. Faltava distinguir a consulta de registros antigos do cadastro de fichas novas durante a troca. Melvin confirmou que pode continuar cadastrando no programa antigo, desde que as novas fichas sejam transferidas depois e possam ser encontradas na mesma busca. Isso permite delimitar a primeira entrega sem presumir como a transferência será implementada.

### Conferência das sínteses

Melvin e Hexa apontaram que a primeira síntese do acervo deixou implícitos dois requisitos. A proposta já continha a abertura de todas as imagens confirmadas desde a estreia e a conversa já definia o acesso pelo atalho sem login próprio. Acrescentamos às instruções de Flora uma conferência entre o texto que o cliente ouve, as decisões vigentes e a proposta. Repetimos a síntese em novas sessões com as mesmas respostas, sem enviar os pareceres. O novo texto explicitou as duas condições e conservou as dúvidas sobre a exportação. A síntese da recepção manteve as duas formas de retirar um aviso.

| Histórico retomado | Perguntas por rodada após a retomada | Pendência que impede declarar o mínimo |
| --- | --- | --- |
| Recepção | 7, 6 e 1, total de 14 | A coordenação precisa conferir as regras de hospedagem com a informática. |
| Acervo | 7, 8, 6 e 1, total de 22 | Faltam evidências sobre a exportação dos registros e a decisão sobre suporte a traduções ficou adiada. |

Na comparação final, Hexa confirmou que as sínteses preservaram os dois fluxos e o limite de duas perguntas por dimensão foi respeitado. O tópico de evolução permaneceu preferencial. Os dois fechamentos conservam `minimum=false`. Para avaliar a proposta, ler também `result.observed`, que guarda os valores de canal já extraídos, e `result.pending`, que inclui tanto as pendências obrigatórias quanto as preferenciais.

Hexa observou que, nos históricos anteriores, perguntas sobre traduções e direção da escrita vieram antes de decisões importantes sobre o uso. Vale testar a ordem com dois casos comparáveis, um inteiramente monolíngue e outro com textos que exigem leitura da direita para a esquerda. No acervo, o seletor de canais ainda indicava que faltava a informação sobre traduções. O plano registrou `deferred` na fala 39 e manteve o assunto fora das próximas perguntas.

Uma próxima entrevista pode testar se o cliente sabe o que fazer quando um aviso termina com uma tarefa ainda aberta, ou como reconhece que a busca por época aproximada funcionou. Essas questões servem para testar a condução em situações pertinentes. Não constituem perguntas fixas para os demais projetos.

> [!NOTE]
> São testes com um cliente simulado. Melvin conservou sua ficha privada anterior e pôde elaborar respostas novas. As aberturas e os fechamentos pertencem a execuções distintas. Esses resultados mostram decisões que as perguntas ajudaram a revelar. Não permitem estimar a duração de uma entrevista nova nem atribuir todo o ganho à versão de Flora.
