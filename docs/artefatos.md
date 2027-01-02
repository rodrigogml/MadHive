# Da pergunta à revisão do Briefing

> [!NOTE]
> As definições a seguir orientam a implementação dos artefatos e o [fluxo de revisão pelo Chat](ide-de-projeto.md#revisar-um-cartão).

## Autonomia da documentação do produto

A pasta `docs/` reúne a documentação geral do sistema. Os artefatos padrão do MadHive e os documentos produzidos pelos especialistas ficam exclusivamente em subpastas de `mh-docs/`, na raiz de cada projeto.

Cada projeto reúne as respostas em `mh-docs/cards/`. O [identificador do cartão](discovery/rascunhos-de-respostas.md#identificação-da-resposta) aparece no nome do arquivo e dentro do JSON para identificar a resposta mesmo quando ela circula isoladamente.

As decisões de navegação ficam em `mh-docs/navigation/`, com [um arquivo por grupo](discovery/registro-de-navegacao.md#arquivo-por-grupo) que tenha avaliações a registrar.

> [!IMPORTANT]
> A documentação pertence ao projeto consumidor. Quem receber somente o projeto deve conseguir entender o que foi decidido, por quê e o que ainda está em aberto, sem conhecer o MadHive ou consultar seus recursos internos.

O MadHive usa o ID do cartão para localizar a definição corporativa durante a produção. Na síntese do Briefing, da Constituição e dos demais documentos do produto, registrar as definições por extenso, com o contexto, os motivos conhecidos e as pendências. Usar referências entre documentos do próprio projeto quando úteis. Manter os IDs dos cartões fora dessas sínteses, assim como os templates, as instruções de especialistas e os caminhos internos da empresa.

## Originais fornecidos pelo cliente

> [!NOTE]
> Proposta para a próxima definição das instâncias de resposta. O armazenamento de anexos e a solicitação posterior de arquivos ainda serão implementados.

Reserve `mh-docs/attachments/<fase>/<assunto>/` para os originais enviados pelo cliente. Organize cada arquivo pela fase do recebimento. Uma marca mencionada no Briefing e enviada na Especificação, por exemplo, pode ficar em `mh-docs/attachments/specification/visual-identity/marca.svg`. Crie as pastas conforme a necessidade.

O MadHive deverá preservar o conteúdo e o formato originais, manter os envios anteriores e guardar versões editadas ou convertidas separadamente. Vários cartões poderão apontar para o mesmo original por um caminho relativo a `mh-docs/`. Documentos prometidos ficam registrados nas observações até o recebimento, sem referências a arquivos inexistentes.

## O que o usuário poderá acompanhar

O Briefing oferece leitura e busca. Cada cartão apresenta a definição documentada e a ação **Revisar**. O fundador pode consultar o que ficou decidido, o motivo e as pendências. As perguntas e opções de resposta ficam na conversa com o curador.

| Etapa | Responsabilidade |
| --- | --- |
| Cartão | A [definição](repertorios/cartao-individual.md) identifica o conhecimento esperado. O especialista adapta a pergunta à conversa. |
| Registro | Cada resposta preserva o valor consolidado, seu estado e sua origem. As avaliações que afetam um caminho ficam no [registro de navegação](discovery/registro-de-navegacao.md). |
| Apresentação | O navegador interno usa o ID da resposta para abrir a ficha de definição. O documento do projeto pode ser lido sem o navegador. |

## Simulação de mudança de público

O fundador localiza o cartão sobre o público da primeira versão e clica em [**Revisar**](ide-de-projeto.md#revisar-um-cartão). Ele escolhe uma conversa nova ou existente do projeto. A referência do cartão aparece no campo de mensagem e pode ser removida. Até aqui, nenhum especialista foi acionado e o Briefing continua intacto.

Com a referência anexada, o fundador escreve e envia ao Discovery uma mensagem como esta.

> Quero que outras pessoas da equipe também possam conversar com o Favo.

A Flora identifica a decisão e conversa diretamente com o fundador. Se a mudança de público for confirmada, a especialista prepara uma proposta de revisão de [Atores principais](../definitions/cards/users.primary-actors.json) e esclarece as consequências.

| Decisão | Efeito esperado |
| --- | --- |
| Atores | Identificar quem terá acesso e o que poderá solicitar. |
| Restrições | Rever as permissões da equipe e preservar os limites de atuação do Favo. |
| Autenticação humana | Perguntar como a equipe acessará a interface. A mudança de público não determina se haverá login. |
| Autenticação entre sistemas | Manter a pendência técnica existente. O pedido não altera as integrações. |

## Revisões e continuidade

O MadHive deverá validar os arquivos com JSON Schema e conferir os vínculos e as [revisões de coerência](discovery/registro-de-navegacao.md#revisão-de-coerência). Uma pendência obrigatória impede marcar a cobertura como completa. Validação estrutural, cobertura da fase e aceite do fundador são verificações independentes.

Na Constituição, a Flora deverá registrar a revisão consultada e as decisões que fundamentam cada princípio. Se uma delas mudar, o navegador sinalizará o vínculo para revisão. A Constituição permanecerá intacta até a decisão de emenda e as aprovações aplicáveis.

## Sequência e critérios de aceite

1. **Ligar os dois navegadores.** Abrir o registro pelo cartão e voltar à mesma pergunta. Identificar o contexto, a fonte e a situação da decisão.
2. **Simular a revisão.** Testar uma conversa nova e uma existente. Remover a referência sem enviar, depois anexá-la de novo e enviar uma pergunta. Conferir se o curador identifica o cartão e o contexto corretos e se a consulta preserva a definição vigente.
3. **Conferir a passagem para Constituição.** Localizar a revisão consultada e sinalizar apenas os vínculos afetados.
