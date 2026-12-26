# Árvore de conhecimento corporativo

> [!NOTE]
> Proposta 0.1 do MadHive. A primeira dimensão é [Interação humana](../../definitions/dimensions/human-interaction.json). O ensaio usa a [calculadora de descontos](calculadora.md) para conferir a hierarquia. As definições corporativas podem ser usadas em outros produtos.

## Comece pelo índice

| Arquivo | Quem consulta e para quê |
| --- | --- |
| [definitions/knowledge.json](../../definitions/knowledge.json) | O MadHive identifica as dimensões em ordem de apresentação e as versões dos módulos disponíveis nessa revisão. |
| [definitions/dimensions/human-interaction.json](../../definitions/dimensions/human-interaction.json) | O navegador monta os grupos e localiza cada referência a cartão. O MadHive avalia as condições por contexto. |
| [definitions/cards/](../../definitions/cards/) | O responsável pelo conhecimento mantém o significado, a pergunta sugerida e os critérios de suficiência de cada cartão. |
| [definitions/schemas/knowledge.schema.json](../../definitions/schemas/knowledge.schema.json) | Valida o índice e os arquivos de dimensão, um documento de cada vez. O [schema dos repertórios](../../definitions/schemas/repertoire.schema.json) continua validando os módulos. |
| [definitions/repertoires/discovery-briefing.json](../../definitions/repertoires/discovery-briefing.json) | O trabalho seleciona o que lhe cabe, a política de entrevista e o destino de cada decisão. |
| [exemplos/calculadora.contextos.json](exemplos/calculadora.contextos.json) | Dados fictícios projetados para a consulta da árvore. Não constituem um Briefing nem alteram o schema do artefato. |

O índice fixa as versões da dimensão e dos módulos separadamente. Um módulo com versão de conteúdo `0.1` pode seguir o contrato de repertório `0.2`. Para consultas históricas, o MadHive conserva internamente o índice e os arquivos da revisão utilizada. O índice sozinho não recupera arquivos sobrescritos.

### Como encontrar um cartão

1. Resolver cada dimensão em `definitions/dimensions/<id>.json` e cada módulo em `definitions/cards/<id>.json`. Conferir o tipo, o ID e a versão exata indicados pelo índice.
2. Percorrer os cartões dos módulos selecionados e criar uma tabela de consulta por ID. Cada ID deve identificar uma única definição. Nomes de arquivo e posição na árvore não servem de identidade do cartão.
3. Resolver cada folha pela chave `card`. Por exemplo, `terminal.modes` está no [módulo terminal-modes](../../definitions/cards/terminal-modes.json). A referência a `operation.channels` inclui somente esse cartão do [módulo operation](../../definitions/cards/operation.json). As restrições do produto continuam disponíveis para outra dimensão.

O piloto contém **20 definições de cartões referenciadas em 24 posições**. Os cartões de [cobertura funcional](../../definitions/cards/ui-coverage.json) e [recuperação de erros](../../definitions/cards/input-recovery.json) aparecem nas três superfícies. Mudar o texto da pergunta exige uma alteração no módulo. Mudar a organização visual exige uma alteração na dimensão.

## Como ler os nós

| Elemento | Semântica |
| --- | --- |
| `children` | Lista ordenada. A posição organiza a consulta. O especialista pode escolher a próxima pergunta conforme as informações já disponíveis. |
| `group` e `title` | Identificador estável do grupo na dimensão e título de apresentação. O aninhamento define o pai. |
| `card` | ID de uma definição existente. A folha não contém cópia da pergunta, do responsável ou da resposta. |
| `scope: product` | Cartão da raiz avaliado uma vez por produto. O inventário de canais é um exemplo. |
| `surface` | Identificador estável da superfície aberta pelo grupo. Dentro dela, as respostas têm escopo próprio. Fora dela, o escopo padrão é o contexto. |
| `when` | Condição adicional do grupo ou cartão. Sem condição local, valem apenas as condições dos ancestrais. |

Na consulta interna, o MadHive localiza uma decisão pela revisão do artefato, ID do cartão, contexto e superfície, omitindo os níveis que não se aplicam. Essa chave fica fora da [documentação do produto](../artefatos.md). Alterar uma condição ou mover a folha para outro escopo exige revisão de impacto.

### Condições de entrada

Uma condição pode ler um **fato do contexto** (`fact`) ou uma **resposta confirmada** (`answer` e `in`). Os nomes de fatos são declarados em `facts` na dimensão. Os valores pertencem ao contexto do projeto. Uma resposta usada como condição deve ser um valor previsto pelas alternativas do cartão de origem.

No piloto, a resposta usada por um ramo vem de uma folha anterior, irmã, sem condição local, no mesmo escopo. Assim, o cartão que resolve a dúvida está disponível antes do ramo que depende dele. É o caso de `terminal.modes`. O cartão pertence ao grupo Terminal, acima da separação entre comandos e menus.

| Resultado | O que fazer na entrevista |
| --- | --- |
| Verdadeiro | Entrar no ramo. Conferir se há evidência suficiente antes de perguntar. |
| Falso | Registrar o motivo da dispensa e interromper a descida nesse caminho. Manter os vínculos aplicáveis em outros contextos. |
| Desconhecido (`null`) | Esclarecer só o fato ou cartão de origem. Deduplicar a solicitação quando vários ramos esperarem pela mesma resposta. |

O valor `null` representa informação em aberto na projeção do exemplo. Não é uma opção do cartão. Um fato ausente em uma condição alcançada, um ID desconhecido ou uma referência a uma opção inexistente em `when.answer` indica erro de composição. A fala do usuário é livre. O especialista preserva os detalhes e esclarece interpretações ambíguas antes de usá-las nas condições. Fatos de ramos fechados podem ser omitidos. Os valores de fatos são booleanos ou nulos.

As expressões `all`, `any` e `not` permitem combinar condições. Em `all`, um falso é suficiente para dispensar. Em `any`, um verdadeiro é suficiente para ativar. Se não houver resultado decisivo e restar um valor desconhecido, a expressão fica em aberto. A negação preserva o desconhecido. O vocabulário é declarativo e fechado.

> [!IMPORTANT]
> O navegador corporativo pode mostrar o ramo inteiro. A fila de um trabalho considera somente a interseção dos cartões aplicáveis com o repertório daquele trabalho e as lacunas do artefato. A seleção por trabalho acontece após a resolução das condições. Um designer pode depender de uma decisão produzida pelo Briefing sem assumir a autoria dela.

## Ensaio da calculadora

O contexto `desktop` possui GUI, formulário e ícones de ação, sem logotipo. O contexto `console-linux` possui terminal com texto para pessoas. O idioma, a direção de escrita e o acesso continuam sendo avaliados separadamente. O exemplo inclui cabeçalho simples quando há menus.

Para testar a árvore, varie apenas `contexts.console-linux.answers["terminal.modes"]` na projeção do exemplo.

| Resposta | Cartões aplicáveis no console | Resultado esperado |
| --- | ---: | --- |
| `null` | 8 | Esclarecer a modalidade uma vez. Nenhum detalhe de TUI ou CLI entra na fila. |
| `"menus"` | 12 | Abrir navegação e cabeçalho. Dispensar marca ASCII e comandos. |
| `"commands"` | 12 | Abrir argumentos, resultado e diagnóstico. Dispensar menus. |
| `"both"` | 16 | Abrir ambas as superfícies. Definir caracteres uma vez para o terminal e recuperação de erros em cada superfície. |

As contagens incluem os cartões aplicáveis já respondidos e os de vários trabalhos. Os 11 cartões do desktop e o cartão global de canais são contados separadamente. O número de perguntas efetivamente feitas pode ser menor.

Com `"both"`, consultar o [cartão de recuperação](../../definitions/cards/input-recovery.json) produz três decisões distintas.

| Contexto | Superfície | Exemplo de comportamento a confirmar |
| --- | --- | --- |
| `desktop` | `desktop` | Devolver o foco ao desconto sem apagar o preço. |
| `console-linux` | `tui` | Permitir a correção apenas do percentual. |
| `console-linux` | `cli` | Encerrar a chamada inválida sem emitir um preço como resultado. |

## Compatibilidade e evolução

O [ensaio de fatos e templates](fatos-e-templates.md) propõe fontes para os 12 fatos desta dimensão e mostra como o Discovery pode aproveitar respostas conhecidas para agrupar perguntas. O exemplo usa um ramo separado para preservar esta revisão do piloto.

O repertório atual do Briefing cobre seis dos 20 IDs do piloto. Os 14 cartões novos estão definidos para consulta. A vinculação aos trabalhos e a persistência dos novos fatos serão tratadas nas próximas revisões. A árvore não concede responsabilidades ou permissões.

Os fatos `direct-use` e `human-text` correspondem, respectivamente, a `humanAccess.applies` e `humanText.applies` do [artefato de descoberta 0.1](../discovery/descoberta.schema.json). Esses valores devem vir do próprio registro. A condição de conhecimento usa nomes lógicos. Os vínculos existentes do repertório 0.2 usam caminhos do documento. As duas leituras devem concordar. Uma divergência deve ser resolvida antes de publicar o conjunto. Os demais fatos do ensaio ainda não possuem campos próprios no artefato.

Para adicionar uma dimensão, criar um arquivo de dimensão, referenciar cartões existentes por ID e incluir no índice a versão da nova dimensão e dos módulos adicionais. Para alterar uma pergunta mantendo seu significado, preservar o ID e atualizar a versão do módulo e do índice. Para mudar o significado, criar uma nova identidade e revisar os consumidores.

Além do JSON Schema, conferir IDs duplicados, referências quebradas, versões divergentes, fatos inexistentes e dependências circulares. No piloto, cada grupo e cada superfície têm ID único na dimensão. Uma superfície não pode conter outra. Uma folha pode reaparecer em outro escopo, nunca duas vezes com a mesma chave de decisão.
