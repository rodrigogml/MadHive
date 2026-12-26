# Calculadora de descontos · Árvore de interação humana

> [!NOTE]
> Ensaio da dimensão [Interação humana](dimensoes.md) para duas versões do mesmo produto. Os 20 cartões estão referenciados no [piloto da árvore corporativa](arvore-corporativa.md). O [repertório do Briefing](../../definitions/repertoires/discovery-briefing.json) e o [schema do artefato](../discovery/descoberta.schema.json) continuam nas versões 0.2 e 0.1.

## Caso de trabalho

Na [simulação completa do Briefing](exemplos/calculadora.simulacao.md), acompanhe as dez perguntas, os fatos que abrem e dispensam ramos e o uso dos templates de aparência e terminal. O [documento do produto](exemplos/calculadora.briefing-completo.md) apresenta o resultado da conversa.

Uma pessoa informa preço e percentual de desconto e recebe o preço final. O cálculo é local, sem histórico ou integração. Comparamos uma janela desktop com um console Linux. No exemplo principal, o desktop usa ícones de ação e dispensa logotipo. O console usa menus e um cabeçalho textual simples. Essas escolhas são hipóteses do exercício.

Há uma única especificação do cálculo. A árvore de interação aponta para as regras de preço, percentual, arredondamento e resultado dessa especificação. Cada canal registra quais operações oferece e como a pessoa as realiza. A cobertura pode divergir entre os canais.

## Leitura da árvore

Cada grupo organiza decisões de um assunto. Cada cartão tem um trabalho responsável pela decisão. O navegador reúne as contribuições de vários trabalhos. Para entrevistar, o especialista recebe apenas as decisões do seu trabalho que estejam aplicáveis e ainda precisem de esclarecimento.

```text
Interação humana
├── Canais do produto
├── Acesso humano                         por contexto com operação direta
├── Texto e idiomas                       por contexto com texto para pessoas
├── Operação da calculadora               por interação coberta
├── Interface gráfica
│   └── Desktop                           se houver GUI desktop
└── Terminal                              se houver console
    ├── Menus interativos (TUI)           se houver navegação por menus
    └── Comandos e argumentos (CLI)       se houver execução por comandos
```

O cartão `operation.channels` identifica as superfícies solicitadas. Se o pedido já indicar as modalidades e a cobertura, o especialista aproveita a informação. “Linux” identifica uma plataforma. “Console” identifica um canal. Nenhum dos dois, por si só, determina a existência de menus.

> **Pergunta que separa os ramos**  
> No terminal, a pessoa deve navegar por menus, passar preço e desconto em um comando ou poder fazer as duas coisas?

Os seis primeiros cartões reutilizam os módulos de [operação](../../definitions/cards/operation.json), [acesso humano](../../definitions/cards/human-access.json) e [texto para pessoas](../../definitions/cards/human-text.json). Os demais são candidatos para os repertórios dos respectivos trabalhos. As condições de aplicabilidade antecedem a pergunta. Por exemplo, a necessidade de logotipo é esclarecida antes de solicitar seus arquivos.

### Canais do produto

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `operation.channels` | Briefing | Produto | Identificar os canais da entrega e separar os contextos cujas respostas possam divergir. |

### Acesso humano

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `access.multiple-users` | Briefing | Operação direta | Distinguir uso individual de várias pessoas autorizadas, inclusive em horários diferentes. |
| `access.authentication` | Briefing | Operação direta | Determinar se o acesso depende de identidade verificada, inclusive pelo ambiente. |

### Texto e idiomas

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `language.locales` | Briefing | Texto para pessoas | Identificar os idiomas oferecidos nesta entrega. |
| `language.multilingual` | Briefing | Texto para pessoas | Determinar se o canal precisa suportar outras línguas, mesmo com um único idioma inicial. |
| `language.rtl` | Briefing | Texto para pessoas | Registrar a necessidade de leitura da direita para a esquerda. Se houver restrição do terminal, sinalizar a incompatibilidade. |

### Operação da calculadora

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `ui.coverage` | Especificação | Superfície identificada | Dizer se a pessoa pode calcular, corrigir e repetir a operação nessa superfície. Indicar exclusões e adiamentos. |
| `ui.number-format` | Padrões de interação | Entrada ou saída numérica para pessoas | Definir como digitar e exibir preço e percentual por idioma. Preservar o arredondamento aprovado na especificação. |
| `ui.recovery` | Especificação | Entrada manual | Determinar o que preservar e quando impedir o uso de um resultado anterior após uma entrada inválida. |

### Desktop gráfico

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `desktop.platforms` | Briefing | GUI desktop | Identificar os sistemas operacionais exigidos pelo produto. |
| `gui.iconography` | Padrões de interação | GUI com ícones previstos | Definir a família e a função dos ícones de ação, incluindo os rótulos acessíveis. |
| `gui.logo` | Padrões de interação | GUI com marca gráfica prevista | Identificar os ativos, formatos e restrições de uso da marca. |
| `desktop.form` | Design de interface | GUI desktop | Definir campos, ordem de foco, comando de cálculo, posição do resultado e recuperação de erro na janela. |

### Terminal Linux

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `terminal.modes` | Briefing | Terminal | Identificar menus interativos, comandos com argumentos ou as duas modalidades. |
| `terminal.characters` | Padrões de interação | Terminal com texto para pessoas | Definir o repertório de caracteres e o comportamento sem cores. Verificar compatibilidade com os idiomas. |

### Menus interativos (TUI)

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `tui.navigation` | Design de interface | TUI | Especificar seleção, foco, correção, retorno e saída pelo teclado. |
| `tui.header` | Design de interface | TUI com cabeçalho | Definir o título e o que permanece visível quando a largura diminui. |
| `tui.ascii-mark` | Padrões de interação | Cabeçalho com marca textual prevista | Definir a marca em caracteres e sua alternativa curta. Um título simples dispensa arte ASCII. |

### Comandos e argumentos (CLI)

| Cartão | Responsável | Condição | Decisão suficiente |
| --- | --- | --- | --- |
| `cli.arguments` | Design de interface | CLI | Definir como fornecer preço e desconto em uma chamada e tratar argumentos ausentes ou inválidos. |
| `cli.output` | Design de interface | CLI | Separar resultado, diagnóstico e código de saída. Se houver consumo por software, referenciar o contrato de integração. |

## Como avaliar as condições

1. Aplicar o escopo do produto, contexto ou superfície antes de avaliar as condições. Um cartão comum pode ter valores diferentes no desktop e no console. Uma declaração explícita de que ambos usam os mesmos idiomas pode fundamentar as duas decisões sem repetir a pergunta.
2. Combinar as condições dos ancestrais com a condição local. Para este exemplo, `tui.ascii-mark` depende de terminal, menus, cabeçalho e marca textual. A regra de ícones depende de GUI e uso previsto de ícones. O uso de logotipo é independente.
3. Quando faltar evidência, esclarecer a primeira condição em aberto e aguardar para percorrer seus descendentes. Quando a condição for falsa, justificar a dispensa no escopo correto. Quando for verdadeira, verificar o que já foi respondido. Aplicabilidade e confirmação são informações diferentes.
4. Tratar CLI e TUI como escolhas independentes. Se ambas existirem, manter uma decisão de caracteres por contexto de terminal quando compartilhada. Detalhar a cobertura funcional e o comportamento próprio de cada superfície separadamente.
5. Reavaliar apenas os ramos afetados por uma mudança. Conservar as revisões anteriores. Adicionar comandos não invalida a navegação por menus. Retirar a GUI não elimina os textos do console.

O [contrato de repertórios](cartoes.md) permite condicionar módulos. Antes de publicar novos cartões, separar em módulos os subconjuntos com condições distintas e definir no artefato os fatos que os ativam. O artefato atual aceita acesso humano, texto para pessoas e acesso entre sistemas. Seu campo de canais é textual. Os fatos de GUI, TUI, CLI e uso de marca ainda não estão estruturados nele.

## Um exemplo que atravessa os especialistas

Suponha que o responsável pelo produto confirme que um percentual inválido deve preservar o preço informado na edição interativa e impedir que um resultado antigo pareça válido. Na janela ou no menu, calcular um desconto de 10% sobre 100,00 produz 90,00. Se a pessoa substituir o percentual por `abc`, o preço 100,00 continua disponível para correção e 90,00 deixa de valer como resultado atual. Em uma chamada independente pela CLI, não há formulário para preservar. O comando inválido deve falhar sem emitir um preço como se tivesse calculado com sucesso.

| Trabalho | Contribuição para o mesmo caso |
| --- | --- |
| Discovery Briefing | Confirma os canais, as restrições do terminal e a necessidade de corrigir entradas. |
| Discovery Constitution | Registra um princípio transversal somente se aprovado, como exigir operação completa por teclado. |
| Specification Specify | Define as entradas válidas, o resultado e o comportamento de recuperação por superfície. |
| Specification Clarify | Resolve uma lacuna relevante, por exemplo, se o percentual pode ser fracionário. |
| Planning Plan | Escolhe a representação numérica compatível com a regra funcional, identifica as superfícies e avalia componentes reutilizáveis. |
| Interaction Standards | Estabelece convenções de números, mensagens e indicação de erro que funcionem sem depender apenas de cor. |
| Interface Design | Na janela, associa o erro ao campo e devolve o foco. Na TUI, conserva o preço e repete a entrada do percentual. Na CLI, informa a falha e termina sem emitir um preço válido. |
| Implementação e revisão | Implementam e verificam o mesmo exemplo de aceite em cada superfície. A auditoria de padrões confere as evidências por canal. |

O Discovery conversa diretamente com o responsável pelo produto, que confirma as decisões de negócio. O MadHive resolve a aplicabilidade e guarda a origem das decisões. O Favo participa quando há uma demanda de coordenação.

## Casos de conferência

| Alteração de cenário | Resultado esperado |
| --- | --- |
| Desktop com ícones, sem logo | Investigar iconografia e dispensar ativos da marca. |
| Console sem modalidade conhecida | Esclarecer `terminal.modes` antes de investigar menus ou argumentos. Manter texto e acesso humano disponíveis. |
| Console com menus e título simples | Investigar navegação e cabeçalho. Dispensar comandos, marca ASCII e ativos gráficos. |
| Console com comandos e menus | Preservar a TUI, abrir a CLI e evitar repetição das decisões do mesmo contexto. |
| Terminal restrito a ASCII e idioma que exige outros caracteres | Encaminhar a incompatibilidade para decisão. Não descartar o idioma nem presumir suporte. |
