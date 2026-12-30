# Cartões e navegador de repertórios

O [contrato de cartão individual](cartao-individual.md) vale para novos cartões. A descrição dos módulos abaixo documenta o piloto anterior.

> [!NOTE]
> A anatomia dos cartões, os critérios de suficiência e o navegador somente de leitura foram aceitos como base do piloto de `discovery-briefing`. As [definições 0.2](../../definitions/) continuam experimentais. A [proposta 0.1](README.md) permanece como referência histórica e o [artefato de descoberta](../discovery/descoberta.schema.json) continua na versão 0.1.

O [estudo de dimensões](dimensoes.md) explora como selecionar os ramos pertinentes da entrevista a partir de uma calculadora desktop e de uma versão para terminal.

## Onde fica cada responsabilidade

A [Hexa](../hexa.md) responde pela curadoria das definições e de seus vínculos em todas as etapas do SDD. Especialistas que trabalham nos produtos consomem as definições e podem encaminhar sugestões. As propostas de mudança do conhecimento corporativo dependem de aprovação do fundador.

| Local no MadHive | Conteúdo |
| --- | --- |
| [definitions/knowledge.json](../../definitions/knowledge.json) | Índice das dimensões e versões de módulos do [piloto da árvore corporativa](arvore-corporativa.md). |
| [definitions/dimensions/](../../definitions/dimensions/) | Hierarquia dos grupos, fatos de contexto, condições e referências aos cartões por ID. |
| [definitions/cards/](../../definitions/cards/) | Um arquivo por módulo. Um cartão tem uma identidade e pode servir a vários trabalhos. |
| [definitions/templates/](../../definitions/templates/) | [Coleções de cartões pré-preenchidos](fatos-e-templates.md) que o Discovery pode adaptar à conversa. |
| [definitions/repertoires/](../../definitions/repertoires/) | Um repertório por par de especialista e trabalho. Seleciona e ordena módulos, fixa versões, define condições e destinos. |
| [definitions/extensions/](../../definitions/extensions/) | Acréscimos específicos habilitados pelo projeto. O [MadHive como cliente](../../definitions/extensions/madhive/discovery-briefing.json) acrescenta a decisão sobre a autonomia do Favo. |
| [definitions/schemas/](../../definitions/schemas/) | [JSON Schema](../../definitions/schemas/repertoire.schema.json) dos módulos, repertórios e extensões. |
| [specialists/](../../specialists/) | Catálogo local com os pacotes de conhecimento e SDD. Cada pacote contém instruções, manifesto, referências próprias, perfil e contratos de chamada. |
| `docs/` | Documentação geral do sistema, decisões de desenho e exemplos históricos. |
| [mh-docs/](../../mh-docs/) | Artefatos do projeto organizados por assunto, como os Briefings em `mh-docs/discovery/`. |

O [navegador de artefatos](../artefatos.md) usa os vínculos internos do repertório para localizar cada decisão. O documento do produto permanece autônomo. A [documentação da descoberta](../discovery/) explica o contrato dos [Briefings do piloto](../../mh-docs/discovery/).

## Anatomia de uma decisão

O cartão deve continuar reconhecível se mudar a formulação da pergunta, o trabalho que a utiliza ou o caminho de gravação da resposta. A identidade de uma decisão preenchida também inclui o artefato, sua revisão e a chave de contexto quando houver repetição.

| Responsável | Campos | Finalidade |
| --- | --- | --- |
| [Módulo](../../definitions/cards/human-access.json) | `id`, `title`, `intent` | Identificar o significado da decisão e a lacuna a esclarecer. |
| Cartão | `question`, `probes` | Sugerir a pergunta e os aprofundamentos opcionais. O especialista adapta a conversa, aceita texto livre e aproveita fontes já disponíveis. |
| Cartão | `choices`, `recommendation` | Oferecer rótulos para valores e uma orientação ao especialista. A orientação nunca preenche a resposta. |
| Cartão | `sufficiency.sufficient`, `sufficiency.insufficient` | Explicitar o que basta e dar um contraexemplo. A interpretação da evidência cabe ao especialista. |
| [Trabalho](../../definitions/repertoires/discovery-briefing.json) | `defaults` e `targets` | Fixar cobertura, exigência de investigação, prioridade e fontes aceitas. Uma regra explícita do cartão naquele trabalho substitui o campo correspondente do padrão. |
| Vínculo do módulo | `forEach`, `when`, `clarify` | Determinar as instâncias e esclarecer a condição uma vez por grupo. |
| Vínculo do cartão | `path`, `reviewIf` | Localizar a decisão inteira no artefato e registrar situações para revisão pelo especialista. |
| Trabalho | `reviewOnChange` | Ligar cartões cujas decisões precisam de nova conferência quando a origem mudar. |
| Schema do artefato | Tipo e restrições de `value` | Validar os valores. O navegador pode exibir o tipo esperado sem duplicá-lo no cartão. |

### Investigação por rodadas

Cada destino do Briefing identifica em `dimension` um dos oito objetivos da [entrevista da Flora](../discovery/abertura.md). O MadHive contabiliza a pergunta na dimensão que a motivou. Os cartões de idiomas no desktop e no console pertencem a `operation.channels` e compartilham o limite daquela dimensão. As respostas continuam separadas por canal.

| Campo do trabalho | Decisão orientada pelo campo |
| --- | --- |
| `coverage` | Define se deve existir um registro. Uma pendência pode cumprir essa obrigação. |
| `requirement` | Define como tratar uma lacuna aplicável durante a investigação. |
| `priority` | Ajuda a escolher qual assunto abordar primeiro. |

Por padrão, `requirement: required` exige evidência suficiente para considerar a decisão resolvida. Em `product.outlook`, `preferred` permite oferecer aprofundamento quando o mínimo estiver atendido. Uma expansão futura que já condicione a entrega exige esclarecimento no caso concreto. Em `engineering.reuse`, `observe` aproveita informações espontâneas sem motivar uma pergunta. O vínculo pertence ao trabalho e preserva o cartão corporativo para outras etapas.

### Exemplo de suficiência

O fundador confirmou que a primeira versão do MadHive exige e-mail e senha para o único usuário. Assim, `access.authentication` está confirmado com valor `true` e `access.multiple-users` com `false`. Três situações próximas têm resultados diferentes.

| Informação | Conduta do especialista |
| --- | --- |
| “Não temos tela de login.” | Esclarecer se o acesso depende de uma sessão anterior. A ausência de tela é insuficiente. |
| “O portal exige que a pessoa já esteja identificada pelo provedor corporativo.” | Registrar `true` com a fonte, mesmo que a tela seja externa. |
| “O agendador é o único chamador.” | Se não houver acesso humano, dispensar o módulo com justificativa. Conferir a autenticação técnica separadamente. |

Quando uma resposta livre resolve várias decisões, cada uma recebe o valor apropriado e a fonte. Uma sondagem que apenas esclarece a mesma decisão fica em `probes`. Se surgir outra decisão com valor, evidência ou impacto próprio, o especialista propõe um cartão distinto. Uma pendência ou hipótese pode ser preservada no rascunho sem alterar o catálogo.

### Aplicação, suficiência e revisão

1. **Compor.** Identificar o par `specialist` e `work` e fixar a revisão das definições. Carregar as versões exatas dos módulos. Incluir somente extensões habilitadas para o mesmo par e `extendsVersion`. Rejeitar duplicidade de IDs ou destinos, referências ausentes e tentativas de substituir decisões da base.
2. **Localizar.** Sem `forEach` a decisão vale para o artefato inteiro. Com `forEach`, substituir `{context}` pela chave estável de cada item na coleção. Os destinos e fatos da condição devem permanecer no contexto correto. Um caminho de condição ausente ou de tipo inesperado indica incompatibilidade.
3. **Determinar a condição.** Sem `when`, incluir o módulo. Uma folha lê um fato booleano ou nulo em `at`. Em `all`, um falso resolve o grupo como falso. Em `any`, um verdadeiro resolve o grupo como verdadeiro. Nos demais casos com algum fato desconhecido, a condição permanece desconhecida. `not` inverte verdadeiro e falso e preserva o desconhecido. Combinações dispensam scripts nas definições.
4. **Conduzir.** Com condição verdadeira, aproveitar evidências ou perguntar. Com falsa, registrar dispensa justificada. Com desconhecida, usar `clarify` e manter as decisões pendentes. A ordem de prioridade só orienta a conversa. Uma decisão indispensável de baixa prioridade continua exigindo cobertura.
5. **Conferir.** `coverage: required` exige registro, mesmo quando dispensado. `coverage: optional` permite omissão somente se o schema do artefato permitir. Na abertura, o reúso pode ser omitido do recorte. Uma opção em `choices` deve ter valor único e compatível com o destino. “Não sei” mantém a decisão pendente.
6. **Revisar.** Alterar o público sinaliza atores, restrições e autenticação humana do mesmo contexto. A exposição do ambiente está descrita em texto. Por isso, o vínculo de autenticação usa `reviewIf` para orientar a conferência humana dessa mudança. A regra não dispara uma análise automática de texto. Os impactos sinalizados preservam os valores anteriores até a revisão.

As fontes propostas são responsável pelo produto (`owner`), documento aprovado (`approved-document`) e comportamento observado (`observation`). O Briefing restringe as fontes por padrão às duas primeiras. A prioridade de entrega e a autonomia do Favo exigem manifestação do responsável. Uma observação pode embasar uma hipótese. O registro 0.1 guarda a origem em texto livre, portanto a classificação e a suficiência ainda requerem conferência pelo especialista.

## Navegador de consulta

O [navegador corporativo](navegador-corporativo.md) organiza a árvore por dimensão e grupo. A visão por trabalho descrita a seguir é uma proposta complementar. Na janela atual, os trabalhos relacionados aparecem nos vínculos da ficha.

- **Árvore.** Trabalho → módulos → cartões. Mostrar a extensão local identificada quando incluída. A ordem de exibição vem dos vínculos e da lista de cartões.
- **Ficha.** Abrir intenção, pergunta, alternativas, aprofundamentos, critério de suficiência e orientação. Permitir localizar um cartão pelo ID, título ou pergunta.
- **Regras e vínculos.** Mostrar a condição herdada, a pergunta de esclarecimento, o escopo, a política efetiva e o destino. Derivar os vínculos de entrada e saída do mesmo mapa de revisão. Permitir saltar para a ficha relacionada e voltar.
- **Origem.** Consultar os trechos JSON do módulo e do repertório com seus caminhos e versões. O modo de consulta não oferece criação, edição, aprovação de respostas nem execução de tarefas.

O nível de navegação é independente da profundidade da conversa. Um módulo pode ser dispensado inteiro em um projeto e continuar disponível na árvore de definições.

## Pacotes locais e transição

O [Discovery Briefing](../../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md) é o primeiro pacote adaptado no MadHive. A cada conversão, revisar a responsabilidade e as permissões do trabalho, preservando o formato de pacote do BigHeads. O destino previsto para o Favo é `specialists/operations/mh-favo-operations-director/`. O coordenador receberá as rotas disponíveis e continuará sem acesso a arquivos.

A [revisão no Discovery](../discovery/revisao.md) já utiliza o repertório na chamada pelo executor PHP. A consulta dos cartões independe do executor e da configuração dos catálogos do TLF ou do BigHeads.

Antes de retirar um ID antigo, conferir workflows, instâncias em andamento e demais consumidores. Nenhuma conversão, remoção ou configuração do TLF é necessária para consultar as definições deste piloto.
