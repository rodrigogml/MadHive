# Primeira especificação do Discovery da MadHive

> [!NOTE]
> O [registro do MadHive](../../mh-docs/discovery/madhive.json) é um rascunho de entrevista. O [JSON Schema 0.1](descoberta.schema.json) é uma proposta para experimentar a cobertura de decisões. O [script agendado](../../mh-docs/discovery/exemplo-script.json) é um caso fictício de comparação. Estes arquivos não representam um briefing aprovado nem um pacote já instalado no BigHeads.

## Onde começar

[Flora, Entrevistadora de Requisitos](revisao.md), conduz a abertura no [laboratório](../curadoria/laboratorio.md) e revisões sobre a calculadora no piloto. A criação de um documento vazio na aplicação, a aprovação de revisões e o encaminhamento para a Constituição são etapas futuras.

Para um projeto novo, o primeiro trabalho do SDD é `discovery-briefing`. O especialista do MadHive é `mh-flora-sdd-discovery-briefing`. A [proposta de abertura](abertura.md) compara as oito dimensões da skill original com o repertório local. O roteiro recomenda seguir com a constituição do projeto, a especificação das funcionalidades, a resolução de ambiguidades e o planejamento. O desenho de interface entra quando pertinente. A adoção de um sistema existente tem uma entrada própria, descrita na [análise inicial](../analise-inicial.md).

O especialista de referência `tlf-sdd-1-discovery-briefing`, no catálogo do BigHeads, conduz uma entrevista adaptável em oito dimensões. Ele lê as fontes, aproveita respostas conhecidas, faz uma pergunta por vez e aceita respostas livres. O guia menciona internacionalização entre as opções de qualidade e pergunta pelos atores. Não exige decisões individuais sobre idiomas, RTL, quantidade de usuários ou autenticação. O schema de saída TLF verifica o caminho do Markdown e contagens. A presença de uma dimensão no resumo não comprova que cada assunto pertinente foi tratado.

**O que padronizar é a decisão a documentar.** O especialista tem liberdade para escolher a pergunta e aproveitar uma resposta que resolva vários assuntos. O conjunto de tópicos permite identificar o que ainda precisa de atenção após a conversa.

O [piloto do navegador de artefatos](../artefatos.md) relaciona o [repertório de perguntas](repertorio-piloto.json) aos dois exemplos de descoberta. Cada cartão tem um ID estável e um destino (`target`) que aponta para a decisão inteira. O destinatário recebe a resposta, a fonte e a situação mesmo quando o especialista formulou a pergunta de outra maneira.

O [contrato reutilizável de repertórios](../repertorios/cartoes.md) separa os cartões desse piloto em módulos, vínculos por trabalho e uma extensão local. O arquivo `repertorio-piloto.json` fica como referência da primeira experiência visual. Para avaliar a proposta 0.2, use o [repertório do Briefing](../../definitions/repertoires/discovery-briefing.json).

Nos grupos condicionais, `{context}` identifica o contexto em análise e `appliesAt` aponta para a aplicabilidade registrada no próprio artefato. O cartão `operation.authority` ilustra uma extensão local do MadHive (`projectExtension`). O vínculo `reviewOnChange` indica quais decisões devem ser revistas quando a resposta de origem mudar. O vínculo não dita as novas respostas.

## Responsabilidades na primeira migração

- **Favo, Diretor de Operações**, encaminha a demanda quando acionado. A [conversa do projeto](../ide-de-projeto.md) permite iniciar e continuar a entrevista diretamente com o Discovery. O [limite de atuação do Favo](../favo.md) também vale aqui.
- **Flora, Entrevistadora de Requisitos**, identifica o contexto, esclarece lacunas e propõe decisões ao responsável pelo produto. O [pacote local](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) usa `mh-flora-sdd-discovery-briefing` e conserva o trabalho `discovery-briefing`.
- **Validador** verifica a estrutura e as regras de cobertura. A revisão do conteúdo, das fontes e de possíveis contradições cabe aos especialistas responsáveis. Se a descrição disser que existe uma interface e o registro negar texto para pessoas, a divergência precisa ser esclarecida.
- **Responsável pelo produto** confirma as inferências, resolve decisões de negócio e aprova a versão apresentada. Uma entrevista registrada pode continuar parcial.

A divisão inicial separa a condução da conversa da validação automática. Um eventual especialista de revisão independente só precisa ser criado se houver uma responsabilidade adicional de avaliação.

## Como conduzir a conversa

1. Ler as decisões existentes e identificar o produto, a entrega e os contextos de uso. Em um projeto com portal público e console administrativo, registrar os dois contextos se as respostas divergirem.
2. Cobrir visão, atores, canais, prioridades, restrições, contexto técnico, qualidade e evolução. Acrescentar a possibilidade de reúso e registrar tópicos específicos do domínio que surgirem durante a entrevista.
3. Determinar a aplicabilidade de cada grupo com evidência. Se a condição for desconhecida, esclarecer primeiro o contexto. Se for falsa, justificar a dispensa sem perguntar os detalhes ao usuário.
4. Priorizar decisões que alteram os próximos tópicos. Quando as respostas revelarem um padrão conhecido, aproveitar [templates de entrevista](../repertorios/fatos-e-templates.md) para apresentar em uma única pergunta funcionalidades que façam sentido juntas. Registrar separadamente o que o usuário definiu e esclarecer apenas o que permanecer ambíguo.
5. Aproveitar respostas espontâneas. Uma hipótese permanece pendente até confirmação. Se terminar a rodada, preservar as perguntas abertas para a retomada. O roteiro atual trabalha com até sete perguntas na entrevista adaptada e dez na completa.
6. Validar o registro, apresentar uma síntese legível e solicitar o aceite da versão. Se uma decisão mudar, reabrir as dependentes e sinalizar as especificações e planos afetados.

## Assuntos condicionais do piloto

| Sinal no contexto | Decisões que precisam constar | Exemplo de cuidado |
| --- | --- | --- |
| Há texto para pessoas | Idiomas da entrega, suporte a múltiplos idiomas e direção da direita para a esquerda (RTL). | Uma primeira versão apenas em português pode exigir estrutura para tradução futura. Texto misto e espelhamento da interface serão detalhados no design. |
| Há acesso humano | Uso individual ou por múltiplos usuários e exigência de autenticação própria ou delegada. | Um único usuário pode precisar de autenticação. Perfis e permissões são decisões posteriores quando pertinentes. |
| Há acesso entre sistemas | Exigência de autenticação técnica para cada integração pertinente. | Uma automação sem usuários pode consumir um serviço autenticado. |
| Há possibilidade de uso em outros projetos | Necessidade comum, consumidor de origem e encaminhamento ao planejamento. | Uma necessidade de RTL pode levar à evolução de uma biblioteca interna. O Discovery não escolhe sua implementação. |

O tipo do produto ajuda a iniciar a entrevista. As características efetivas determinam as perguntas. Um script agendado sem saída humana dispensa os tópicos de interface. Se começar a enviar relatórios por e-mail, idiomas e direção de escrita voltam a ser pertinentes mesmo sem login humano.

## Registro verificável

O [schema](descoberta.schema.json) trata o projeto e o escopo como contexto da resposta. Em `topics`, os identificadores mínimos são obrigatórios. Um tópico adicional pode capturar uma sutileza surgida na conversa, como a autonomia do Favo. Em `contexts`, cada contexto nomeado contém os grupos de texto humano, acesso humano e acesso entre sistemas.

| Registro | Significado | Evidência exigida |
| --- | --- | --- |
| `confirmed` | Decisão explícita, inclusive uma resposta negativa. | Valor tipado e fonte. |
| `pending` | Falta decisão ou confirmação. | Pergunta aberta. Se houver hipótese, registrar também a fonte. |
| `not_applicable` | O assunto está fora daquele contexto. | Motivo da dispensa. |

Nos grupos condicionais, `applies` exige uma justificativa em `basis`. Quando vale `true`, as decisões devem estar confirmadas ou pendentes. Quando vale `false`, todas precisam estar explicitamente dispensadas. Com `null`, a aplicabilidade está em aberto e os itens permanecem pendentes.

> [!IMPORTANT]
> `coverage: complete` impede pendências, inclusive em novos tópicos ou em um segundo contexto. Essa marca descreve a cobertura do registro. O aceite do fundador, a correção do conteúdo e a compatibilidade da implementação são verificações distintas.

O piloto usa JSON Schema Draft 2020-12 para o conteúdo do artefato. O contrato de chamada do BigHeads continua separado. A proposta é manter os dados estruturados como fonte das decisões e gerar a parte correspondente do briefing legível a partir deles. A narrativa pode explicar o contexto e preservar nuances da entrevista.

## Continuidade entre especialistas

| Responsável | Registro específico | Exemplo de passagem |
| --- | --- | --- |
| Descoberta | Necessidade, aplicabilidade, resposta e fonte por contexto. | A interface precisa de RTL? |
| Constituição | Princípios compartilhados e exceções aceitas. | Preferir uma biblioteca mantida pela empresa quando atender ao contrato. |
| Especificação funcional | Comportamento observável e cenários de aceite. | A troca de idioma preserva a edição em curso? |
| Planejamento | Produto interno selecionado, versão, lacunas, dependências e alternativas. | A versão disponível atende ao comportamento ou exige [evolução compartilhada](../produtos-internos.md)? |
| Interface e padrões | Composição com controles reais, direção de leitura e exceções por canal. | Quais elementos espelham e quais preservam a direção original? |
| Implementação e auditoria | Evidências ligadas ao requisito, à versão e ao cenário. | O componente e a tela integrada foram verificados nas direções previstas? |

Cada especialista documenta o conteúdo que lhe cabe e pode referenciar decisões anteriores por identificadores e revisões do próprio produto. Os vínculos com o repertório ficam no MadHive, conforme a [diretriz de autonomia documental](../artefatos.md). O piloto cobre apenas a descoberta.

## Como conferir o piloto

Na raiz do MadHive, com Python e o pacote `jsonschema` instalado, execute em PowerShell.

```powershell
@'
from pathlib import Path
import json
from jsonschema import Draft202012Validator

base = Path("mh-docs/discovery")
schema = json.loads(Path("docs/discovery/descoberta.schema.json").read_text(encoding="utf-8"))
Draft202012Validator.check_schema(schema)
validator = Draft202012Validator(schema)
for name in ("madhive.json", "exemplo-calculadora.json", "exemplo-script.json"):
    validator.validate(json.loads((base / name).read_text(encoding="utf-8")))
    print(name, "OK")
'@ | python -B -
```

Para testar as regras em memória, remova o tópico RTL de uma interface, troque um valor booleano por texto ou marque como completa uma entrevista com pendências. Cada caso deve falhar. Um sistema com login dispensado deve aceitar `false` como decisão confirmada e recusar a dispensa do tópico quando há acesso humano.

## Origem do pacote

No BigHeads, consultar `catalog/TLF/tlf-sdd-1-discovery-briefing/`, em especial `references/discovery-guide.md`, `references/discovery-briefing.md`, `references/briefing-template.md` e `output-schema.json`. O especialista de padrões de interação já usa catálogo versionado e conferência de cobertura em `catalog/TLF/tlf-sdd-interaction-standards/catalog/` e `scripts/standards.py` do mesmo pacote.

O pacote TLF conclui a entrega ao salvar Markdown em `docs-tlf/discovery/`. O curador MH conclui a entrevista com uma proposta ou uma explicação. O registro estruturado do produto preserva o motivo de uma dispensa, mesmo quando a síntese omite o assunto.
