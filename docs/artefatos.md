# Da pergunta à revisão do Briefing

> [!NOTE]
> Proposta de piloto para ligar o navegador de repertórios ao navegador de artefatos. A simulação parte do [rascunho do MadHive](discovery/madhive.json) e preserva seu conteúdo. A documentação do projeto continua em `docs/`. O destino proposto para os futuros artefatos estruturados da aplicação é `mh-docs/` no projeto consumidor.

## O que o usuário poderá acompanhar

Ao consultar o Briefing, o fundador poderá descobrir por que uma pergunta foi feita, qual resposta está registrada e quais decisões precisam de revisão se essa resposta mudar.

| Etapa | Responsabilidade |
| --- | --- |
| Cartão | O [repertório piloto](discovery/repertorio-piloto.json) associa um identificador estável (`id`) ao destino da decisão (`target`). O especialista pode adaptar a pergunta à conversa. |
| Registro | O especialista de descoberta registra a situação da decisão, o valor e a fonte ou o motivo da pendência ou dispensa, conforme o [contrato de descoberta](discovery/descoberta.schema.json). |
| Apresentação | O navegador de artefatos mostra a decisão no contexto do projeto e permite voltar ao cartão de origem. A apresentação em HTML é gerada a partir do registro. |

No contexto `web-local`, o cartão `access.multiple-users` aponta para `/contexts/web-local/humanAccess/decisions/multipleUsers`. O valor `false` é uma resposta confirmada. Uma pergunta ainda sem resposta aparece como pendente.

## Simulação de mudança de público

> Quero que outras pessoas da equipe também possam conversar com o Favo.

O [Favo](favo.md) encaminha o pedido ao especialista de descoberta e traz ao fundador as perguntas que exigem decisão. O MadHive controla as autorizações. Favo não edita o artefato, não avalia o conteúdo e não aprova a revisão.

O especialista prepara uma proposta de revisão em que `multipleUsers` passa de `false` para `true`. A comparação deve destacar o que precisa de nova confirmação.

| Decisão | Efeito esperado |
| --- | --- |
| Atores (`actors`) | Reabrir para identificar quem terá acesso e o que poderá solicitar. |
| Restrições (`constraints`) | Rever o alcance do ambiente local restrito. Preservar os limites de atuação do Favo. |
| Autenticação humana | Perguntar como a equipe acessará a interface. A mudança de público não determina se haverá login. |
| Autenticação entre sistemas | Manter a pendência técnica existente. O pedido não altera as integrações. |

## Revisões e continuidade

Cada revisão proposta identifica a revisão de origem e as versões do repertório e do contrato utilizadas. O MadHive verifica se os destinos dos cartões existem e valida o documento com JSON Schema. A validação estrutural, a cobertura dos tópicos e o aceite do fundador são verificações independentes.

Ao usar o Briefing, o especialista de Constituição registra a revisão consultada e as decisões que fundamentam cada princípio. Se uma delas mudar, o navegador sinaliza o vínculo para revisão. Cabe ao especialista verificar se é necessária uma emenda. A Constituição permanece intacta até essa decisão e as aprovações aplicáveis.

## Sequência e critérios de aceite

1. **Ligar os dois navegadores.** Abrir o registro pelo cartão e voltar à mesma pergunta. Identificar o contexto, a fonte e a situação da decisão.
2. **Simular a revisão.** Comparar os valores, explicar cada pendência e cancelar sem efeitos. Rejeitar destinos inexistentes e impedir cobertura completa com pendências.
3. **Conferir a passagem para Constituição.** Localizar a revisão consultada e sinalizar apenas os vínculos afetados. Antes da integração real, compatibilizar a saída do Briefing e a leitura pela Constituição, que hoje usam Markdown em `docs-tlf/discovery/`.
