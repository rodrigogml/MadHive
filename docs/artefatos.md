# Da pergunta à revisão do Briefing

> [!NOTE]
> Proposta de piloto para ligar o navegador de repertórios ao navegador de artefatos. A simulação parte do [rascunho do MadHive](../mh-docs/discovery/madhive.json), em que o próprio MadHive é o produto em desenvolvimento.

## Autonomia da documentação do produto

A pasta `docs/` reúne a documentação geral do sistema. Os artefatos padrão do MadHive e os documentos produzidos pelos especialistas ficam exclusivamente em subpastas de `mh-docs/`, na raiz de cada projeto. Os Briefings deste piloto ficam em [mh-docs/discovery/](../mh-docs/discovery/).

Cada projeto reúne as respostas em `mh-docs/cards/`. O [identificador do cartão](discovery/rascunhos-de-respostas.md#identificação-da-resposta) aparece no nome do arquivo e dentro do JSON para identificar a resposta mesmo quando ela circula isoladamente.

> [!IMPORTANT]
> A documentação pertence ao projeto consumidor. Quem receber somente o projeto deve conseguir entender o que foi decidido, por quê e o que ainda está em aberto, sem conhecer o MadHive ou consultar seus recursos internos.

O MadHive usa o ID do cartão para localizar a definição corporativa durante a produção. Na síntese do Briefing, da Constituição e dos demais documentos do produto, registrar as definições por extenso, com o contexto, os motivos conhecidos e as pendências. Usar referências entre documentos do próprio projeto quando úteis. Manter os IDs dos cartões fora dessas sínteses, assim como os templates, repertórios, instruções de especialistas e caminhos internos da empresa.

O [ensaio interno da entrevista](repertorios/exemplos/calculadora.entrevista.json) mostra como as respostas foram interpretadas. O [trecho de documentação da calculadora](repertorios/exemplos/calculadora.briefing.md) pode ser lido isoladamente. Se a sugestão original mudar ou desaparecer, as escolhas da calculadora continuam documentadas.

## Originais fornecidos pelo cliente

> [!NOTE]
> Proposta para a próxima definição das instâncias de resposta. O armazenamento de anexos e a solicitação posterior de arquivos ainda serão implementados.

Reserve `mh-docs/attachments/<fase>/<assunto>/` para os originais enviados pelo cliente. Organize cada arquivo pela fase do recebimento. Uma marca mencionada no Briefing e enviada na Especificação, por exemplo, pode ficar em `mh-docs/attachments/specification/visual-identity/marca.svg`. Crie as pastas conforme a necessidade.

O MadHive deverá preservar o conteúdo e o formato originais, manter os envios anteriores e guardar versões editadas ou convertidas separadamente. Vários cartões poderão apontar para o mesmo original por um caminho relativo a `mh-docs/`. Documentos prometidos ficam registrados nas observações até o recebimento, sem referências a arquivos inexistentes.

## O que o usuário poderá acompanhar

O Briefing oferece leitura e busca. Cada cartão apresenta a definição documentada e a ação **Revisar**. O fundador pode consultar o que ficou decidido, o motivo e as pendências. As perguntas e opções de resposta ficam na conversa com o curador.

| Etapa | Responsabilidade |
| --- | --- |
| Cartão | O [repertório piloto](discovery/repertorio-piloto.json) associa um identificador estável (`id`) ao destino da decisão (`target`). O especialista pode adaptar a pergunta à conversa. |
| Registro | O especialista de descoberta registra a situação da decisão, o valor e a fonte ou o motivo da pendência ou dispensa, conforme o [contrato de descoberta](discovery/descoberta.schema.json). |
| Apresentação | O navegador interno usa o destino declarado no repertório para voltar da decisão ao cartão. O documento do projeto pode ser lido sem o navegador. |

No contexto `web`, o cartão `access.multiple-users` aponta para `/contexts/web/humanAccess/decisions/multipleUsers`. O valor `false` é uma resposta confirmada. Uma pergunta ainda sem resposta aparece como pendente.

## Simulação de mudança de público

O fundador localiza o cartão sobre o público da primeira versão e clica em [**Revisar**](ide-de-projeto.md#revisar-um-cartão). Ele escolhe uma conversa nova ou existente do projeto. A referência do cartão aparece no campo de mensagem e pode ser removida. Até aqui, nenhum especialista foi acionado e o Briefing continua intacto.

Com a referência anexada, o fundador escreve e envia ao Discovery uma mensagem como esta.

> Quero que outras pessoas da equipe também possam conversar com o Favo.

O Discovery identifica a decisão no contexto `web` e conversa diretamente com o fundador. Se a mudança de público for confirmada, o especialista prepara uma proposta em que `multipleUsers` passa de `false` para `true` e esclarece as consequências.

| Decisão | Efeito esperado |
| --- | --- |
| Atores (`actors`) | Reabrir para identificar quem terá acesso e o que poderá solicitar. |
| Restrições (`constraints`) | Rever as permissões da equipe e preservar os limites de atuação do Favo. |
| Autenticação humana | Perguntar como a equipe acessará a interface. A mudança de público não determina se haverá login. |
| Autenticação entre sistemas | Manter a pendência técnica existente. O pedido não altera as integrações. |

## Revisões e continuidade

O MadHive associa internamente a revisão do documento às versões do repertório e do contrato utilizadas. Rejeita vínculos com destinos inexistentes e valida o documento com JSON Schema. Pendências impedem marcar a cobertura como completa. A validação estrutural, a cobertura dos tópicos e o aceite do fundador são verificações independentes.

Ao usar o Briefing, o especialista de Constituição registra a revisão consultada e as decisões que fundamentam cada princípio. Se uma delas mudar, o navegador sinaliza o vínculo para revisão. Cabe ao especialista verificar se é necessária uma emenda. A Constituição permanece intacta até essa decisão e as aprovações aplicáveis.

## Sequência e critérios de aceite

1. **Ligar os dois navegadores.** Abrir o registro pelo cartão e voltar à mesma pergunta. Identificar o contexto, a fonte e a situação da decisão.
2. **Simular a revisão.** Testar uma conversa nova e uma existente. Remover a referência sem enviar, depois anexá-la de novo e enviar uma pergunta. Conferir se o curador identifica o cartão e o contexto corretos e se a consulta preserva a definição vigente.
3. **Conferir a passagem para Constituição.** Localizar a revisão consultada e sinalizar apenas os vínculos afetados. Antes da integração real, compatibilizar a saída do Briefing e a leitura pela Constituição, que hoje usam Markdown em `docs-tlf/discovery/`.
