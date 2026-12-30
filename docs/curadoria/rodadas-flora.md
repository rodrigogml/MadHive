# Flora e Melvin · Entrevista por rodadas

> [!NOTE]
> Ensaio exploratório com o Codex CLI no laboratório do MadHive. As conversas abaixo são sintéticas. Foram usadas as mesmas primeiras falas e fichas privadas acumuladas de Melvin dos casos anteriores. Flora recebeu apenas as falas públicas do novo ensaio. O simulador pode elaborar novos detalhes. As diferenças não isolam o efeito de cada mudança da implementação.

Os limites são de duas perguntas por dimensão por rodada. A oferta de aprofundamento e a síntese não entram nessa contagem. A contagem das entrevistas vem do registro do MadHive. A conferência de suficiência é uma leitura interna de Flora.

## Recepção do centro cultural

A [entrevista progressiva original](recepcao-progressiva.md) terminou após duas perguntas. A repetição chegou a onze em duas rodadas. O primeiro parecer de Melvin e a leitura independente das duas sínteses apontaram que faltava distinguir a vigência do aviso da conclusão de uma tarefa. A Hexa também identificou essa lacuna.

Repetimos o fechamento em uma cópia do estado anterior à síntese, com uma conferência adicional de Flora. Ela recebeu a conversa e as decisões até a pergunta 11, sem o parecer do cliente, a leitura independente ou o parecer da Hexa. O pedido de conferência foi genérico. Flora reabriu a primeira entrega. A pergunta 12 e a síntese abaixo pertencem a essa retomada.

| Rodada | Escopo | Canais | Atores | Contexto técnico | Total |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1 | 1 | 2 | 2 | 2 | 7 |
| 2 | 1 | 2 | 1 | 1 | 5 |

A pessoa responsável pode transferir manualmente os dados ativos. A regra de hospedagem permanece adiada e o mínimo integral continua pendente. É possível especificar o cenário da placa sem presumir que a mudança de sala perde a validade quando alguém termina a tarefa. Ainda falta definir quem encerra um aviso, quando ele sai da lista e o que distingue uma mudança nova para cada turno. A expressão “antes de o público chegar” na síntese expressa uma interpretação do episódio inicial. Confirmar antes de convertê-la em requisito de prazo.

A avaliação final de Hexa apontou que as respostas de idiomas estavam na leitura tipada por canal, ausentes da lista de alterações da síntese. Comparar os valores em `observed` com as definições globais, pendências e proposta. A proposta sozinha é uma lista de diferenças. As citações de uma fala também podem sustentar só parte de uma definição acumulada.

**Relato inicial de Melvin**

> Eu coordeno a recepção de um centro cultural. Hoje a gente usa uma planilha pra passar os avisos de um turno pro outro. Outro dia, uma oficina mudou de sala e o pessoal da noite só descobriu quando o público chegou. Quero trocar essa planilha por um sistema em que quem chega pro turno consiga ver logo o que mudou e o que ainda precisa resolver.

<details>
<summary>Entrevista completa · 12 perguntas</summary>

| Rodada | Dimensão | Flora | Melvin |
| --- | --- | --- | --- |
| 1 | Escopo | Pensando no dia em que a oficina mudou de sala, o que a equipe precisa conseguir fazer no sistema já na primeira entrega para deixar de usar a planilha na passagem de turno? | Naquele dia, quem recebeu a mudança precisava conseguir deixar um aviso com a sala nova da oficina. Quando o pessoal da noite abrisse o sistema, já tinha que ver esse aviso e saber se ainda tinha alguma coisa pra fazer. Se faltasse trocar a placa na porta, por exemplo, isso ficava como pendência até alguém trocar a placa e marcar que resolveu. |
| 1 | Canais | Por onde a equipe precisa acessar o sistema para registrar e consultar avisos como o da troca de sala? | Pelo computador do balcão mesmo. Os dois turnos usam o mesmo computador, então dá pra deixar um atalho no navegador. Quem recebe a mudança registra ali, e quem chega pro próximo turno abre no mesmo lugar pra ver os avisos e o que ficou pendente. |
| 1 | Atores | Quando uma pendência como trocar a placa fica para o próximo turno, como vocês definem quem vai cuidar dela? | Eu deixo o pessoal do próximo turno combinar isso na hora. No caso da placa, quem puder sair do balcão vai lá, troca e marca que resolveu. O importante é que, quando eles cheguem, dê pra ver que a placa ainda precisa ser trocada. |
| 1 | Contexto técnico | Quais informações da planilha atual, se houver, a equipe precisa encontrar no sistema já no primeiro turno de uso? | Quando o primeiro turno abrir o sistema, eu preciso que já estejam lá os avisos que ainda valem e as pendências que ficaram em aberto. O que já foi resolvido pode ficar na planilha antiga, pra consultar se precisar. Eu mesma posso passar o que estiver em aberto antes da troca. |
| 1 | Contexto técnico | Para a passagem de turno funcionar, o novo sistema precisa trocar informações com algum outro sistema do centro cultural? | Não precisa. Quando muda a sala de uma oficina, por exemplo, a produção avisa a gente pelo WhatsApp. Quem estiver no balcão recebe a mensagem e coloca o aviso no sistema pro próximo turno ver. |
| 1 | Atores | Se for preciso mudar a forma como a recepção registra avisos como o da troca de sala, quem decide como os dois turnos vão trabalhar? | Eu decido isso pela recepção. Antes de mudar o jeito de registrar os avisos, eu converso com o pessoal dos dois turnos pra ver o que funciona na rotina do balcão. Aí eu passo o mesmo combinado pros dois. |
| 1 | Canais | Quando a equipe abrir o sistema no balcão, em que idioma ou idiomas as telas e mensagens precisam aparecer na primeira entrega? | Só em português do Brasil já atende. É o que a gente usa no balcão nos dois turnos. |
| 2 | Atores | Para usar o sistema no computador compartilhado do balcão, é preciso verificar a identidade de cada pessoa, seja pelo próprio sistema ou por outro serviço? | Não precisa. Quem só vai olhar os avisos pode abrir direto. Se alguém alterar um aviso ou marcar uma pendência como resolvida, basta escrever o próprio nome, sem senha, pra quem chegar no próximo turno saber com quem tirar dúvida. |
| 2 | Contexto técnico | Além de funcionar no navegador do balcão, o sistema precisa atender a alguma exigência técnica do centro cultural para entrar em uso? | Tem que abrir no navegador que já está no balcão, sem precisar instalar nada. Quem libera instalação naquele computador é o pessoal da informática. Se o centro tiver alguma regra sobre onde o sistema pode ficar hospedado, eu teria que confirmar com eles. |
| 2 | Canais | Com a primeira entrega em português do Brasil, o sistema já precisa estar preparado para oferecer telas e mensagens em outros idiomas no futuro? | Por enquanto, não precisa. É o pessoal do balcão que vai usar o sistema, e os dois turnos trabalham em português. Se um dia a equipe precisar de outro idioma, a gente vê isso naquela hora. |
| 2 | Canais | Na primeira entrega, alguma tela ou mensagem do sistema precisa ser exibida da direita para a esquerda? | Não. Pode deixar tudo da esquerda pra direita, como a gente já lê na planilha. |
| 2 | Escopo | Se a troca da placa já tiver sido marcada como resolvida, mas a oficina ainda estiver na sala nova, o que deve acontecer com o aviso da mudança quando o próximo turno abrir o sistema? | O aviso com a sala nova tem que continuar aparecendo. A placa já foi trocada, então essa pendência pode ficar como resolvida. Quem chega pro próximo turno ainda precisa saber pra onde mandar o público. |

</details>

**Síntese da Flora**

> A primeira entrega substitui a planilha de passagem de turno da recepção para que a equipe veja, ao assumir o balcão, os avisos vigentes e o que ainda precisa resolver. Se uma oficina mudar de sala, o próximo turno deve ver a sala nova antes de o público chegar e saber se ainda precisa trocar a placa. A troca fica pendente até ser concluída e marcada como resolvida. O aviso continua visível enquanto a oficina estiver na nova sala.
>
> A produção comunica mudanças pelo WhatsApp, e quem está no balcão registra os avisos manualmente. A coordenadora define a rotina após consultar os dois turnos, e a equipe combina na hora quem resolve cada pendência. Os dois turnos usam o navegador do mesmo computador, sem instalação ou integração com outros sistemas. A consulta é direta, sem autenticação. Quem altera um aviso ou resolve uma pendência informa o próprio nome para facilitar dúvidas no turno seguinte. O canal segue em português do Brasil, com leitura da esquerda para a direita e sem suporte a traduções nesta entrega.
>
> Os avisos vigentes e as pendências em aberto da planilha precisam estar no sistema no primeiro turno de uso. A coordenadora pode transferi-los antes da troca, e os registros já resolvidos podem ficar na planilha para consulta. Antes de definir a hospedagem no planejamento, a coordenadora precisa consultar a informática sobre eventuais regras do centro que condicionem a entrada em uso. Outros idiomas só voltam à pauta se a equipe precisar deles. Outras mudanças na rotina seguem em aberto e devem voltar ao planejamento se surgir uma previsão concreta que afete a entrega.

**Avaliação de Melvin**

> O exemplo da oficina ajudou a definir o que a equipe precisa ver e fazer ao assumir o balcão, e a síntese preservou esse objetivo. As perguntas sobre idiomas futuros e direção de leitura interromperam o aprofundamento do fluxo principal. Ficou em aberto como retirar da lista um aviso que perdeu a validade.

## Acervo da associação de moradores

A [primeira entrevista do acervo](rodada-diversidade.md) teve sete perguntas. A nova investigação revelou que a consulta e a abertura de fotos precisam funcionar durante quedas do Wi-Fi. Duas pessoas atendem no computador. A responsável testa o produto e a diretoria dá o aval. A voluntária pode identificar uma foto, mas cabe à responsável conferir e registrar o vínculo. Essa diferença de atribuição ainda não define uma restrição de permissão no software.

A conferência reabriu o escopo da transição. O primeiro atendimento deve permitir procurar todas as fichas de fotos anteriores, inclusive as que ainda não têm imagem confirmada. As imagens confirmadas precisam abrir diretamente. Cadastros posteriores no programa antigo podem ficar ali até a transferência. O sistema precisa lidar com dois meios de localizar arquivos já identificados, pelo número da ficha e por uma anotação com pasta e nome do arquivo.

A descrição de algumas fichas contém rua ou época. O teste de poucas linhas não comprova a cobertura da coleção, a existência de campos separados ou a exportação das observações. Antes de assumir uma importação automática, conferir amostras representativas e o formato real de exportação. Essa incerteza ficou registrada e a entrevista seguiu sem insistir na mesma dúvida.

| Rodada | Escopo | Canais | Atores | Contexto técnico | Total |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1 | 1 | 2 | 2 | 2 | 7 |
| 2 | 2 | 2 | 2 | 2 | 8 |
| 3 | 2 | 2 | 1 | 1 | 6 |

O mínimo global permaneceu pendente. Além da verificação da exportação, a equipe quis deixar a preparação para traduções para quando surgir demanda. O idioma da entrega e a direção de leitura foram esclarecidos. A decisão de autenticação no aplicativo é independente da conta compartilhada no computador.

A Hexa recomendou testar a busca com um pedido real por época aproximada e fichas de exemplo. Também observou que a proposta não repete todos os detalhes da síntese em Qualidade e que ainda falta saber se há acesso entre sistemas. A consulta manual ao programa antigo durante a transição, por si só, não caracteriza integração automática.

**Relato inicial de Melvin**

> Eu cuido do acervo da associação de moradores. A gente está precisando trocar o programa onde cadastramos as fotos e os documentos do bairro. Hoje, quando alguém vem atrás de uma foto antiga, às vezes eu acho a ficha, mas levo um tempão pra achar a foto. Queria um sistema que facilitasse essa busca e aproveitasse o que a gente já cadastrou ao longo dos anos.

<details>
<summary>Entrevista completa · 21 perguntas</summary>

| Rodada | Dimensão | Flora | Melvin |
| --- | --- | --- | --- |
| 1 | Escopo | Você contou que às vezes encontra a ficha de uma foto antiga, mas ainda leva um tempão para achar a foto. O que precisa funcionar logo na primeira entrega para você já conseguir usar o novo sistema no dia a dia do acervo? | Pra começar, eu queria buscar nas fichas de fotos que já temos pelo que o morador lembra, como o nome da rua ou mais ou menos o ano. Quando eu souber qual é a foto da ficha, queria poder abrir a imagem ali mesmo e mostrar pra ele. Se eu ainda não tiver identificado a foto, a ficha tem que aparecer na busca mesmo assim. Os documentos podem ficar no programa antigo por enquanto. |
| 1 | Contexto técnico | Hoje, quando você tem a ficha e já sabe qual é a foto, como encontra o arquivo da imagem? | Quando a ficha tem o número que está escrito no verso da foto, eu procuro o arquivo com esse mesmo número no nome. Alguns arquivos mais antigos têm nome genérico. Aí eu vou abrindo as imagens e comparando com a descrição da ficha. Às vezes eu ainda fico na dúvida se é aquela foto mesmo. |
| 1 | Canais | Quando um morador pede uma foto antiga, como você pretende acessar o novo sistema para fazer a consulta? | Vou usar o computador da associação, na sala do acervo. Quando o morador vier, eu faço a busca com ele ali do lado e mostro na tela o que a gente encontrar. A ideia de consultar de casa fica pra mais adiante. |
| 1 | Atores | Na associação, quem vai decidir se o novo sistema está pronto para ser usado no atendimento aos moradores? | Eu vou testar aqui na sala, com alguns pedidos de fotos que os moradores já fizeram. Assim eu consigo ver se acho as fichas e abro as fotos sem fazer a pessoa ficar esperando. Quando eu achar que já dá pra atender com o sistema, levo pra diretoria da associação dar o aval. |
| 1 | Contexto técnico | Que informações das fichas de fotos, como rua e ano, você consegue obter do programa atual para usar na nova busca? | Eu exportei umas poucas fichas pra uma planilha e vi que vieram o número e a descrição. Nas que eu olhei, quando a gente sabia a rua ou mais ou menos a época da foto, isso estava escrito na descrição. Ainda não reparei se a planilha traz esses dados em colunas separadas e não cheguei a exportar o acervo todo. |
| 1 | Canais | A consulta no computador da sala do acervo precisa funcionar mesmo sem internet? | Precisa, sim. O Wi-Fi às vezes cai lá na sala. Se eu estiver atendendo um morador nessa hora, tenho que conseguir continuar procurando nas fichas e abrir as fotos que já estiverem ligadas a elas. |
| 1 | Atores | Além de você, quem poderá usar o novo sistema para atender os moradores na sala do acervo? | A Marta também. Ela é voluntária aqui na associação e me cobre quando eu falto. Eu começo usando no atendimento e depois mostro pra ela como procurar as fichas e abrir as fotos quando estiver no meu lugar. |
| 2 | Contexto técnico | Onde ficam guardados hoje os arquivos das fotos que você já conseguiu associar a uma ficha? | Ficam numa pasta no próprio computador da sala do acervo, o mesmo que eu uso pra escanear. Dentro dela eu guardo as fotos em pastas menores, conforme vou digitalizando cada lote. |
| 2 | Canais | Como você e a Marta precisam abrir a consulta no computador da sala do acervo quando forem atender um morador? | Pra mim e pra Marta, o mais fácil seria ter um ícone na área de trabalho. A gente dá dois cliques e já pode digitar o que o morador lembra. |
| 2 | Atores | Nesta primeira etapa, quando vocês identificarem a foto de uma ficha, quem ficará responsável por registrar essa ligação? | Eu mesma fico responsável por isso. Se a Marta identificar uma foto durante o plantão, ela pode anotar qual é a ficha e me avisar. Aí eu confiro e registro a ligação. |
| 2 | Escopo | Se a Marta identificar uma foto durante o plantão, você precisa conseguir ligar essa foto à ficha no próprio sistema já na primeira entrega? | Sim. Quando a Marta me passar a anotação, eu confiro se é a foto certa e, se for, ligo ela à ficha no sistema novo. Já queria poder fazer isso na primeira entrega, pra conseguir abrir a foto pela ficha na próxima consulta. |
| 2 | Contexto técnico | Hoje, quando você confirma qual arquivo de foto corresponde a uma ficha, como guarda essa informação para a próxima consulta? | Se o arquivo tem o número da foto no nome, eu uso o número que já está na ficha pra achar de novo. Quando o arquivo tem um nome genérico e eu confirmo que é a foto certa, anoto o nome da pasta e o do arquivo nas observações da ficha. Na próxima consulta, eu leio a anotação e vou até a pasta pra abrir a foto. |
| 2 | Escopo | Das fotos que você já identificou, quais precisam abrir pela própria ficha desde o primeiro atendimento com o novo sistema? | Quero abrir pela ficha todas as fotos que eu já confirmei, tanto as que têm o número no nome do arquivo quanto as de nome genérico em que eu anotei a pasta e o arquivo. Onde eu ainda tiver dúvida, pode aparecer só a ficha até eu conferir. |
| 2 | Atores | Quando você ou a Marta estiverem atendendo um pedido de foto no novo sistema, em que situação, se houver, ainda precisariam abrir o programa antigo? | Só se alguém pedir uma foto cuja ficha eu cadastrei no programa antigo e que ainda não passou pro novo. Durante a troca, isso pode acontecer. Fora isso, eu e a Marta queremos achar a ficha no sistema novo e abrir a foto por ali mesmo, quando ela já estiver confirmada. |
| 2 | Canais | Na primeira entrega, em quais idiomas precisam aparecer os textos da tela que você e a Marta usam para consultar o acervo? | Só em português mesmo. É o que eu e a Marta usamos no atendimento. |
| 3 | Escopo | Quando vocês começarem a atender com o novo sistema, uma ficha de foto que você já confirmou ainda pode ficar só no programa antigo? | As fichas das fotos que eu já tiver confirmado quando a gente começar a usar o sistema novo precisam estar lá, com a foto abrindo pela própria ficha. Se eu cadastrar alguma ficha no programa antigo depois disso, durante a troca, posso consultar por lá até ela passar pro novo. |
| 3 | Contexto técnico | A exportação do programa antigo inclui as observações em que você anotou a pasta e o nome do arquivo das fotos com nome genérico? | Ainda não sei. Na planilha que eu exportei, só reparei no número e na descrição. Vou testar com uma ficha em que eu anotei a pasta e o nome do arquivo pra ver se essa anotação vem junto. |
| 3 | Atores | Para acessar a consulta na sala do acervo, você e a Marta precisam se identificar ao entrar no computador ou ao abrir o sistema? | Eu e a Marta usamos a mesma conta no computador da sala. Pra consultar o acervo, queria que fosse só dar dois cliques no ícone e já poder buscar, sem precisar entrar com usuário e senha no sistema. |
| 3 | Canais | A tela de consulta começa em português. Você precisa que o sistema já venha preparado para acrescentar traduções dessa tela mais adiante? | Por enquanto, só em português está bom. Se um dia a gente precisar de outro idioma na tela, a gente conversa sobre isso nessa hora. |
| 3 | Escopo | Todas as fichas já cadastradas que ainda estão sem foto confirmada precisam aparecer na busca desde o primeiro atendimento com o novo sistema? | Sim. Desde o primeiro atendimento, eu quero conseguir encontrar todas as fichas de fotos que a gente já cadastrou, mesmo quando eu ainda não souber qual é a foto. Assim eu posso consultar o que está anotado na ficha e ligar a imagem depois, quando tiver certeza. |
| 3 | Canais | Na primeira entrega, a tela de consulta precisa mostrar algum texto para leitura da direita para a esquerda, inclusive nas anotações das fichas? | Não precisa. As anotações que eu costumo consultar nas fichas também estão em português. |

</details>

**Síntese da Flora**

> A troca do programa começa pela consulta de fotos antigas, para reduzir a demora entre achar a ficha e mostrar a imagem ao morador. Desde o primeiro atendimento, todas as fichas já cadastradas devem estar na busca por pistas como rua ou ano aproximado. As anotações ficam acessíveis mesmo quando a identificação da foto estiver pendente. As fotos já confirmadas devem abrir pela ficha, e você poderá registrar novos vínculos depois de conferir a imagem.
>
> Você e Marta farão o atendimento no computador da sala do acervo. A busca e a abertura de fotos vinculadas precisam continuar se o Wi-Fi cair. A tela será em português, com leitura da esquerda para a direita e acesso direto pelo ícone, sem login no sistema. Marta cobre suas ausências e avisa quando identifica uma foto. Você confere, registra a ligação e testa a consulta com pedidos anteriores. A diretoria dá o aval. Os documentos ficam no programa antigo, onde também poderão ser consultadas as fichas cadastradas após a estreia, até a transferência. A consulta de casa fica para depois, e as traduções serão discutidas se surgir demanda por outro idioma.
>
> As fotos estão em pastas por lote no computador da sala. A amostra exportada trouxe número e descrição, com rua ou época no texto quando conhecidas. No planejamento da transferência, o teste com uma ficha anotada deve esclarecer se a exportação inclui a pasta e o nome do arquivo. A cobertura da exportação completa e a forma de reconhecer as ligações já confirmadas ainda precisam ser verificadas, pois delas depende a disponibilidade de todas as fichas e fotos confirmadas na estreia.

**Avaliação de Melvin**

> A entrevista esclareceu o que precisa funcionar no primeiro atendimento e fechou com uma síntese fiel às prioridades da cliente. As perguntas sobre idioma consumiram tempo que poderia ter sido usado para validar a busca por época aproximada com um pedido real e esclarecer como as novas fichas passarão ao sistema durante a transição.

## Limites e próximos testes

- **Suficiência.** Os dois clientes deixaram uma dependência externa em aberto. O indicador global do mínimo se manteve falso. A regra separa a suficiência do fluxo de uso das decisões que dependem de terceiros. A decisão sobre o momento de encaminhar uma funcionalidade ainda exige revisão.
- **Economia de perguntas.** Depois de observar a sequência de perguntas sobre idiomas, incluímos nas instruções a possibilidade de confirmar traduções e direção de leitura em conjunto quando o contexto permitir. Em dois testes isolados com o Codex, a confirmação completa registrou as duas negativas. A resposta que adiava a direção registrou somente a negativa sobre traduções. A escolha de agrupar continua com Flora. Ainda falta medir quantas perguntas poupa em novas entrevistas.
- **Oferta.** O teste de integração com transporte simulado cobre uma abertura que já resolve o mínimo, a oferta de Evolução, a escolha de aprofundar e a conclusão. Os testes unitários também verificam seleção parcial, encerramento e retomada. Convém testar essa escolha com um cliente sintético que possa decidir por conta própria todas as questões obrigatórias.
- **Comparação.** O fluxo e as instruções evoluíram durante os ensaios. A comparação é qualitativa. O guia da skill foi a referência da condução. Não houve uma execução da skill original em paralelo. Nenhum documento de projeto ou cartão foi publicado.
