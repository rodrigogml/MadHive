# Repertórios de especialistas

> [!NOTE]
> Referência histórica da proposta 0.1 para o Discovery Briefing. A [proposta 0.2](cartoes.md) organiza as definições no MadHive, detalha os critérios de suficiência e descreve o navegador de consulta. Os pacotes atuais do BigHeads e os workflows do TLF continuam como estão.

Um **cartão** identifica uma decisão que deve ficar documentada. O especialista pode aproveitar uma fonte, adaptar a pergunta ou esclarecer uma resposta ambígua. Uma fala pode resolver vários cartões. A entrevista pode terminar com decisões pendentes.

## Como montar um repertório

| Peça | Responsabilidade | Exemplo |
| --- | --- | --- |
| [Catálogo](catalogo.json) | Agrupa cartões reutilizáveis em módulos versionados. | `human-access` reúne público e autenticação humana. |
| [Repertório do trabalho](discovery-briefing.json) | Seleciona módulos, define onde se aplicam, onde registrar as decisões e quando pedir revisão. | `discovery-briefing` usa `human-access` uma vez por contexto. |
| [Extensão do projeto](madhive.extensao.json) | Acrescenta decisões locais a uma versão exata de um trabalho. | `operation.authority` trata da autonomia do Favo apenas quando o projeto habilitar essa extensão. |
| [Artefato do projeto](../discovery/madhive.json) | Guarda a resposta, a fonte ou a pendência conforme o [schema de descoberta](../discovery/descoberta.schema.json). | Em `web-local`, existe acesso humano e a autenticação foi dispensada pelo fundador. |

O [JSON Schema de repertórios](repertorio.schema.json) valida as três primeiras peças. O schema de cada artefato define os tipos de valores, os campos obrigatórios e as regras de domínio. A interface consulta as duas fontes para mostrar uma decisão e seu cartão de origem. O HTML pode ser regenerado.

O responsável por cada trabalho do BigHeads selecionaria o repertório nas instruções desse trabalho. Um mesmo especialista pode criar e revisar uma especificação com critérios distintos. O MadHive selecionaria as extensões habilitadas no projeto. O [Favo](../favo.md) encaminharia perguntas e respostas. Os workflows continuariam no TLF.

## Anatomia de um cartão

| Campo | Função |
| --- | --- |
| `id` | Identifica a decisão enquanto o significado se mantiver. |
| `title` | Nome curto para consulta e revisão. |
| `intent` | Explica ao especialista qual lacuna precisa resolver. |
| `question` | Sugere uma pergunta inicial que pode ser adaptada à conversa. |
| `probes` | Sugere aprofundamentos opcionais. Uma nova decisão com valor ou impacto próprio merece outro cartão. |

No cartão `access.authentication`, a intenção é identificar se é exigida uma identidade verificada. Se alguém disser “não há tela de login”, vale perguntar se uma sessão corporativa já identifica a pessoa. A resposta sobre a tela, sozinha, deixa a decisão pendente. Uma sessão corporativa obrigatória permite confirmar `true`.

### Três níveis de conversa

1. **Contexto.** Se a aplicabilidade estiver em aberto, use `clarify` para esclarecer a condição do módulo. Faça uma pergunta para o grupo inteiro.
2. **Decisão.** Para cada cartão aplicável, aproveite a evidência disponível. Pergunte sobre lacunas. Preserve hipóteses como pendentes até confirmação.
3. **Aprofundamento.** Use `probes` ou perguntas próprias se restar ambiguidade. Um aprofundamento que só esclarece a mesma decisão dispensa um novo registro.

A ordem dos módulos orienta a consulta. O especialista pode começar pela questão que esclarece mais contextos. No Briefing atual faz uma pergunta por vez, com até dez na entrevista completa e sete na focada ou adaptada. Essas regras pertencem ao trabalho. O limite de perguntas e a aprovação do resumo são independentes da cobertura.

## Exemplo completo do Briefing

O repertório combina seis módulos com nove cartões globais e seis por contexto. A extensão do MadHive acrescenta um cartão global. Para um produto com portal e console, cada ambiente tem suas próprias decisões de acesso, idiomas e integrações.

No vínculo de `human-access`, `forEach` aponta para `/contexts`. Para a chave `web-local`, o MadHive consulta `/contexts/web-local/humanAccess/applies`. O destino do cartão `access.authentication` é `/contexts/web-local/humanAccess/decisions/authenticationRequired`.

| Aplicabilidade | Procedimento no Briefing |
| --- | --- |
| `true` | Consultar a evidência ou perguntar. Aceitar `confirmed` com fonte, inclusive com valor `false`, ou `pending` com pergunta aberta. |
| `false` | Dispensar as perguntas do módulo. Registrar `not_applicable` com motivo em cada decisão. |
| `null` | Manter as decisões pendentes. Esclarecer a condição antes de perguntar pelos detalhes. |
| Caminho inexistente | Sinalizar incompatibilidade entre repertório e documento. Um registro ausente não comprova dispensa. |

Sem `appliesAt`, o módulo sempre entra na cobertura. O schema de domínio pode permitir dispensas justificadas de cartões individuais, como evolução de um importador temporário. Quando apenas parte do módulo depender de uma condição própria, proponha um módulo menor. A versão 0.1 admite uma condição por vínculo.

> [!IMPORTANT]
> Idiomas, preparação para traduções e RTL são três decisões independentes. No [script agendado](../discovery/exemplo-script.json), a ausência de texto humano dispensa as três. Se o script passar a enviar relatórios a pessoas, reavalie `humanText` e as três decisões. A existência de relatórios por si só não estabelece acesso humano ao script.

## O que reutilizar entre trabalhos

O [exemplo de adoção](exemplos/adocao.repertorio.json) reutiliza exatamente a versão 0.1 de `human-access`. O trabalho `adopt-sdd` procura evidências do comportamento atual em cada superfície existente. O [console fictício](exemplos/adocao.registro.json) tem um único operador e exige sessão corporativa. No Briefing do MadHive, também há um único usuário e o acesso local dispensa login. Os dois trabalhos usam os mesmos cartões com fontes, caminhos e respostas independentes. O exemplo cobre só esse módulo e não propõe o contrato completo de adoção.

Se a pergunta de negócio mudar, crie outro cartão. A Constituição pode consultar a revisão do Briefing e perguntar que princípio deve regular a autenticação e suas exceções. Essa decisão tem outro significado. Registre a referência à decisão de origem e a revisão consultada conforme a [proposta de revisão de artefatos](../artefatos.md).

## Conferências ao compor e revisar

O MadHive precisará conferir as relações entre documentos além da validação de cada JSON.

1. **Versões.** Resolver cada par `module` e `moduleVersion` exatamente uma vez. Fixar na revisão do projeto as versões do contrato, trabalho, módulos, extensões e schema do artefato. Uma alteração de texto conserva o ID e gera nova versão do módulo. Uma mudança de significado exige novo ID.
2. **Composição.** Habilitar extensões explicitamente por trabalho e `extendsVersion`. Adicionar seus vínculos e unir as listas de impacto. Rejeitar substituição de cartões, exclusão de regras ou colisões de destinos. Cada vínculo deve mapear todos e somente os IDs do módulo em `targets`.
3. **Instâncias.** Sem `forEach`, avaliar uma vez por artefato. Com `forEach`, exigir uma coleção de chaves estáveis e substituir `{context}` em cada destino e condição. O caminho deve estar sob a respectiva chave. No piloto as chaves usam letras minúsculas, números e hífens. Conferir destinos e tipos no documento. Cada par de cartão e contexto tem uma única decisão.
4. **Impacto.** Resolver as referências de `reviewOnChange`. Destinos globais são únicos. Destinos da mesma coleção usam a chave da origem. Rejeitar seleções ambíguas entre coleções ou de um cartão global para várias instâncias. A versão 0.1 exige tratar esses casos explicitamente em revisão pelo especialista.
5. **Revisão.** Mudanças de aplicabilidade reabrem a conferência do módulo naquela instância. Mudanças de valor ou situação sinalizam os dependentes diretos para revisão. Uma sinalização mantém o valor anterior visível e aguarda o responsável. Apenas uma mudança efetiva propaga novo impacto. Tratar uma vez cada par de cartão e contexto por evento.
6. **Cobertura.** Verificar cada instância esperada, inclusive extensões e respectivos motivos de dispensa. No Briefing, pendências ou revisões em aberto impedem declarar a nova proposta completa. Uma aprovação se refere à versão apresentada. Uma execução encerrada ou um JSON válido, isoladamente, não comprovam o aceite.

### Casos de aceite do piloto

| Cenário | Resultado esperado |
| --- | --- |
| MadHive com extensão | 16 decisões, das quais 10 confirmadas e 6 pendentes. |
| Script sem extensão | 15 decisões, das quais 9 confirmadas e 6 dispensadas. A autenticação entre sistemas continua aplicável. |
| MadHive com dois contextos e extensão | 22 decisões. Uma mudança do público de `web-local` sinaliza atores, restrições e autenticação humana desse contexto. Preservar o segundo canal. |
| Autonomia do Favo ausente com extensão habilitada | Rejeitar cobertura mesmo quando o schema do artefato aceitar a ausência. |
| Adoção do console fictício | Dois cartões confirmados. Usuário único e autenticação obrigatória. |
