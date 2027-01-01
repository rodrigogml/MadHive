# Fatos e templates de entrevista

**Fast Interview** é o nome informal de uma forma de conduzir a própria entrevista do Discovery. Ao reconhecer nas respostas um tipo de sistema, uma necessidade ou uma combinação recorrente de funcionalidades, o especialista pode consultar **coleções de cartões pré-preenchidos**. Ele preserva as escolhas já feitas e reúne as sugestões que fazem sentido em uma proposta curta. A conversa continua livre, sem uma etapa extra.

> [!IMPORTANT]
> Este piloto descreve as coleções consultadas pelo especialista. A simples consulta ou apresentação de uma sugestão não responde um cartão. O [modelo escolhido pelo usuário ao criar o projeto](../discovery/rascunhos-de-respostas.md#modelo-escolhido-na-criação-do-projeto) terá outro uso, com cópia das respostas antes da entrevista.

## Como preparar uma coleção

Em [definitions/templates/](../../definitions/templates/), cada arquivo traz um título, uma indicação de contexto em linguagem natural e respostas de exemplo por ID de cartão. O contexto ajuda o especialista a reconhecer uma oportunidade. A árvore e o repertório já cuidam da aplicabilidade.

- [Aparência personalizável](../../definitions/templates/gui-appearance.json) reúne quatro respostas sobre os temas, o primeiro uso, o texto e o espaçamento.
- [Menu de terminal pelo teclado](../../definitions/templates/terminal-menu.json) reúne exemplos de navegação e apresentação de mensagens em português.
- [Traduções futuras no desktop](../../definitions/templates/desktop-language.json) reúne idioma inicial, suporte a traduções e um exemplo de decisão em aberto sobre RTL.

Os dois primeiros exemplos são ilustrativos. O terceiro já participa do [piloto de revisão](../discovery/revisao.md). O [repertório](../../definitions/repertoires/discovery-briefing.json) seleciona essa coleção em `suggestions` quando o desktop tem apenas `pt-BR` na entrega. Esse filtro reduz os exemplos enviados ao agente. Ele não altera as decisões disponíveis, a cobertura ou as respostas permitidas.

## Conversa da calculadora

**Usuário** — Quero que a pessoa personalize a aparência no desktop. A calculadora deve abrir no tema claro.

**Discovery** — A janela vai abrir no claro. Podemos oferecer troca para o escuro, texto em 100%, 125% ou 150% da escala do sistema e espaçamento confortável ou compacto? Sugiro começar em 100% e no modo confortável.

**Usuário** — Pode alternar entre claro e escuro. Para o texto, use só o tamanho do sistema. Quero os dois espaçamentos, mas ainda não sei qual deve vir primeiro.

O especialista preservou o tema inicial já informado e apresentou os outros três detalhes juntos. O [ensaio interno](exemplos/calculadora.entrevista.json) mostra as falas, os cartões e a interpretação das respostas. O [trecho do Briefing da calculadora](exemplos/calculadora.briefing.md) registra as escolhas do produto e a única dúvida restante. Ele segue a [diretriz de autonomia documental](../artefatos.md).

### Como aproveitar respostas livres

| O que o usuário diz | Como conduzir |
| --- | --- |
| “Pode ser exatamente como você sugeriu.” | Registrar em cada cartão os detalhes efetivamente apresentados. Deixar de fora o que ficou apenas no template. |
| “Quero uma escala contínua de 90% a 180%, começando em 110%.” | Registrar os valores específicos do projeto. A sugestão inicial não limita as alternativas. |
| “Gostei dos temas.” | Aproveitar a escolha de temas. Verificar o que falta sobre texto e espaçamento sem presumir concordância. |
| “Só tema escuro.” | Como já havia pedido abertura no claro, perguntar se deseja substituir a escolha anterior ou manter os dois temas. Preservar a divergência até esclarecê-la. |
| “Prefiro descrever do meu jeito.” | Seguir a conversa livremente e aproveitar cada decisão que ficar clara. |

Se o usuário pedir só menus no console Linux, o Discovery pode aproveitar o exemplo de terminal. Se ele já definiu a navegação, pode sugerir apenas como apresentar mensagens. O especialista pode dispensar as coleções quando já tem as respostas ou quando nenhuma solução conhecida se encaixa.

## De onde vêm os fatos

O [catálogo de fatos](../../definitions/facts/human-interaction.json) dá significado às condições da [árvore corporativa](arvore-corporativa.md). Cada entrada declara um ID, o escopo, o responsável pelo domínio e a origem do valor. O projeto fornece as evidências.

| Fonte | Uso no ensaio |
| --- | --- |
| `path` | Ler `direct-use` de `humanAccess.applies` e `human-text` de `humanText.applies` no contexto do documento. |
| `normalized` e `includesAny` | Classificar os canais confirmados de `operation.channels`. A presença de `desktop-gui` estabelece `gui` e `desktop`. A ausência de um canal só permite descartá-lo com inventário completo. |
| `answer` e `in` | Usar a resposta explícita de `appearance.personalization` para identificar se a pessoa terá controles de aparência. |
| `clarify` | Aproveitar a evidência disponível e perguntar só se houver dúvida. A fala sobre alternar entre temas já esclarece `theme-switch`, quaisquer que sejam os nomes dos temas. |

Verdadeiro abre um ramo. Falso dispensa o caminho com motivo. Desconhecido (`null`) mantém a questão em aberto. “Quero a calculadora no Linux” deixa em aberto se haverá uma janela ou terminal. O especialista só precisa esclarecer essa diferença uma vez.

O Discovery pode apresentar sugestões como texto ou opções interativas na [conversa do projeto](../ide-de-projeto.md). As opções se adaptam à largura do chat e o usuário pode responder livremente. O especialista esclarece incoerências e lacunas antes de documentar as decisões no projeto. Uma eventual escolha de [biblioteca ou componente](../produtos-internos.md) pertence ao planejamento.

> [!NOTE]
> O [schema de fatos](../../definitions/schemas/facts.schema.json) descreve o catálogo. Os cartões seguem o [contrato de repertórios](../../definitions/schemas/repertoire.schema.json). O ramo de aparência e o registro são ilustrações separadas do Briefing vigente. As coleções são material de entrevista, sem schema próprio ou registro de adoção.
