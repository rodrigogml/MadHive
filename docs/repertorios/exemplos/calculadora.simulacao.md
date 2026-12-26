# Simulação do Discovery Briefing · Calculadora de descontos

> [!NOTE]
> Entrevista encenada desde um projeto vazio, com falas fictícias. O cenário retoma as escolhas do [exemplo parcial](calculadora.briefing.md) e ensaia uma resposta para sua pendência. Não houve aprovação real nem execução de um especialista instalado.

O Favo pode apresentar o Discovery ou a responsável pode escolhê-lo diretamente. A partir daí, o Discovery conduz a entrevista na mesma conversa, com uma pergunta por vez. As notas após as respostas explicam a navegação interna.

O [repertório do Briefing](../../../definitions/repertoires/discovery-briefing.json) cobre o produto, acesso humano, idiomas, integrações e contexto técnico. A [árvore](../../../definitions/dimensions/human-interaction.json) reúne cartões de vários trabalhos. Aqui também se ensaia o uso de `desktop.platforms`, `terminal.modes`, do [ramo de aparência](calculadora.entrevista.json) e de dois [templates](../fatos-e-templates.md). Esses detalhes complementares ainda não têm vínculos próprios no repertório 0.2.

## 1. Produto e canais

**Discovery** — O que a primeira entrega precisa resolver para vocês?

**Responsável pela loja** — Na minha loja, os vendedores calculam descontos à mão e às vezes passam o preço errado. Quero uma calculadora em duas versões, janela desktop e console Linux. Nas duas, a pessoa digita o preço em reais e o percentual, vê o preço final, corrige e calcula de novo sem fechar. Preciso das duas já na estreia.

**Produto → Canais → Desktop e console Linux**

Nos dois canais, há operação humana, entrada manual e valores numéricos. A janela é gráfica. O console é um terminal. Abro dois contextos para o mesmo cálculo. Ainda não sei como se opera o terminal nem em qual sistema roda a janela.

- `direct-use = true` · `manual-entry = true` · `numeric-io = true`
- Desktop · `gui = true` · `desktop = true` · `terminal = false`
- Console Linux · `gui = false` · `terminal = true`
- `product.purpose` · `product.priorities` · `operation.channels`
- Esclarecer o modo do console antes de detalhar a interação.

## 2. Modo do console

**Discovery** — No Linux, o vendedor vai navegar por menus, passar os valores em um comando ou usar os dois modos?

**Responsável pela loja** — Só menus. Quero um cabeçalho escrito “Descontos”, sem desenhos com caracteres. Ninguém vai chamar a calculadora por comandos.

**Console Linux → Terminal → Menus → Cabeçalho**

A resposta “só menus” abre a interface textual interativa (TUI). O título confirma que há texto e cabeçalho, sem marca em caracteres. Dispenso comandos (CLI), argumentos, códigos de saída e marca ASCII. O ramo gráfico fica restrito ao desktop.

- `terminal.modes = menus` · `header = true` · `text-mark = false`
- `terminal.modes` · `tui.header` · `tui.ascii-mark`
- Verificar os usuários e o acesso, ainda desconhecidos nos dois canais.

## 3. Operadores e acesso

**Discovery** — Quem poderá usar cada versão e como a calculadora deve identificar essas pessoas?

**Responsável pela loja** — Os mesmos três vendedores usam as duas, em turnos. Qualquer um pode abrir a calculadora. Sem contas, senha ou verificação da sessão do sistema. Eu sou a dona da loja e aprovo o que entra no produto.

**Ambos → Acesso humano → Público e autenticação**

Há vários usuários autorizados, mesmo trabalhando em horários diferentes. As duas versões dispensam identificação própria e delegada. Uma fala resolve duas decisões em cada contexto. Registro a responsável pelo produto. A ausência de login é uma escolha explícita.

- `multipleUsers = true` · `authenticationRequired = false`
- `product.actors` · `access.multiple-users` · `access.authentication`
- Descobrir se algum outro sistema participa do fluxo.

## 4. Limites da entrega

**Discovery** — Que condições as duas versões precisam atender para funcionar na loja?

**Responsável pela loja** — As duas devem funcionar sem internet, sem gravar histórico e sem trocar dados com outros sistemas. Vamos começar do zero, sem tecnologia imposta. Não fixei prazo, orçamento nem equipe. Se precisar enxugar, corto os ícones antes de abrir mão de uma das versões.

**Produto → Restrições → Integrações nos dois canais**

Operação local e sem integrações nos dois canais. Os ícones são secundários se houver corte de escopo. Dispenso as duas perguntas sobre autenticação entre sistemas. Trabalhar sem internet, por si só, ainda permitiria integrações locais.

- `machineAccess.applies = false` · `autenticação técnica não aplicável`
- `operation.constraints` · `engineering.context` · `product.priorities` · `machine.authentication`
- As mensagens serão lidas por pessoas. Verificar idioma e direção da escrita.

## 5. Idiomas e direção

**Discovery** — Para os textos da janela e dos menus, basta português do Brasil ou já devemos prever traduções ou leitura da direita para a esquerda?

**Responsável pela loja** — Na janela e no terminal, só português do Brasil. Não precisamos preparar outras línguas nem leitura da direita para a esquerda. Para os preços, use vírgula nos centavos.

**Ambos → Texto e idiomas → Formato numérico**

Os dois canais exibem texto para pessoas. O idioma da entrega, o suporte a outros idiomas e a direção de escrita foram decididos explicitamente. A mesma resposta cobre seis registros. Padrões de Interação recebe a preferência pela vírgula nos preços.

- `human-text = true` · `pt-BR` · `multilingual = false` · `rtl = false`
- `language.locales` · `language.multilingual` · `language.rtl` · `ui.number-format`
- Investigar o que é específico da janela.

## 6. Janela e aparência

**Discovery** — Como você imagina a janela nos computadores da loja?

**Responsável pela loja** — Windows 11, com um formulário para preço e desconto. Quero ícones nas ações, sem logotipo. A pessoa deve poder personalizar a aparência, mas no primeiro uso quero o tema claro.

**Desktop → Interface gráfica → Formulário e aparência**

O formulário e os ícones estão previstos. A janela permite personalização. Já conheço o tema inicial, mas ainda não sei se haverá troca de tema. Dispenso as perguntas sobre logotipo. Guardo a preferência pelo claro antes de consultar a coleção de aparência. A família de ícones fica para Padrões de Interação.

- `form = true` · `icons = true` · `graphic-logo = false` · `personalization = true`
- `desktop.platforms` · `desktop.form` · `gui.iconography` · `appearance.personalization` · `appearance.initial-theme`
- Oferecer em conjunto apenas os detalhes de aparência que faltam.

## 7. Aparência em bloco

**Discovery** — A janela vai abrir no claro. Podemos oferecer troca para o escuro, texto em 100%, 125% ou 150% da escala do sistema e espaçamento confortável ou compacto? Sugiro começar em 100% e no modo confortável.

**Responsável pela loja** — Pode alternar entre claro e escuro. Para o texto, use só o tamanho do sistema. Quero os dois espaçamentos, mas ainda não sei qual deve vir primeiro.

**Desktop → Aparência → Temas, texto e espaçamento**

A troca de tema está confirmada. O texto seguirá o sistema, sem seletor próprio. Os dois espaçamentos foram aceitos. A escolha inicial ficou em aberto. Retomo o espaçamento depois. Assim, a dúvida sobre a janela não interrompe a descoberta do terminal.

**[Aparência personalizável](../../../definitions/templates/gui-appearance.json)** — O template sugere iniciar com o tema do sistema. Preservo o início no claro e proponho os outros três itens juntos. Uma escolha é aceita, uma é substituída e uma é parcial.

- `theme-switch = true` · `espaçamento inicial pendente`
- `appearance.themes` · `appearance.initial-theme` · `appearance.text-size` · `appearance.spacing`
- Usar o exemplo de navegação por menus em português.

## 8. Menu em bloco

**Discovery** — Nos menus, sugiro setas para navegar, Enter para confirmar e Esc para voltar ou sair no menu principal. Em caso de erro, o foco fica no campo. Podemos usar UTF-8 para os acentos, marcar a opção com “>” e escrever “ERRO” mesmo sem cores?

**Responsável pela loja** — Sim, com uma mudança. No menu principal, Esc deve pedir confirmação antes de sair. Se cancelar, volto à opção em que estava. E, nas duas versões, se eu errar o percentual, quero corrigir só ele sem perder o preço nem continuar vendo o resultado antigo.

**Console Linux → Menus → Navegação e texto**

O menu usa teclado, marcador textual e mensagens legíveis sem cor. Esc terá confirmação de saída. A regra de correção do percentual vale também na janela. Volto ao desktop apenas para registrar a correção comum. A Especificação recebe a recuperação de erros. Design recebe as teclas e o foco. Padrões recebe os caracteres e mensagens.

**[Menu de terminal pelo teclado](../../../definitions/templates/terminal-menu.json)** — As respostas sobre menus e português tornam a coleção útil. Aproveito os dois cartões. A confirmação antes de sair substitui a saída imediata sugerida.

- `menus + texto em português` · `recuperação nos dois canais`
- `tui.navigation` · `terminal.characters` · `ui.recovery`
- Obter um exemplo verificável de qualidade para as duas versões.

## 9. Qualidade e evolução

**Discovery** — Que exemplo você usaria para verificar se o cálculo e a correção funcionam nas duas versões?

**Responsável pela loja** — Com R$ 100,00 e 10%, ambas devem mostrar R$ 90,00. Se eu trocar o percentual por “abc”, o resultado some e o preço fica. Corrijo para 20% e vejo R$ 80,00. Quero a mesma regra de cálculo nas duas. Nos próximos seis meses talvez entre desconto em valor fixo. Por enquanto, só percentual.

**Produto → Qualidade → Reúso e evolução**

Há uma sequência observável para testar as duas interfaces. O cálculo percentual é compartilhado. Desconto fixo é uma possibilidade futura. Registro a necessidade de reúso sem escolher biblioteca. A Especificação detalhará limites e arredondamento. O planejamento decidirá como compartilhar a regra.

- `mesmo resultado nas duas interfaces` · `valor fixo fora da estreia`
- `engineering.quality` · `engineering.reuse` · `product.outlook` · `product.priorities`
- Resta apenas a escolha inicial dos espaçamentos.

## 10. Retomada da lacuna

**Discovery** — Na primeira abertura da janela, qual espaçamento deve vir selecionado, confortável ou compacto?

**Responsável pela loja** — Compacto. Os monitores do balcão são pequenos. Quem preferir pode mudar para confortável.

**Desktop → Aparência → Espaçamento inicial**

A escolha inicial é compacto. A pessoa pode mudar para confortável. O tamanho dos monitores explica a decisão. Fecho apenas a lacuna da pergunta 7. O compacto substitui a sugestão inicial de confortável. Temas, texto e console permanecem como estavam.

- `espaçamento inicial = compacto` · `nenhuma lacuna do Briefing`
- `appearance.spacing`
- Consolidar as decisões e apresentar a síntese à responsável pelo produto.

## Síntese e conferência

**Síntese apresentada pelo Discovery** — A primeira entrega atende aos três vendedores, sem login nem integração. O cálculo percentual e a correção funcionam nas duas versões. A janela do Windows 11 começa no claro e compacto, com texto do sistema. O terminal Linux usa menus e confirma a saída. O desconto em valor fixo fica para depois. Essa síntese representa o que combinamos?

**Responsável pela loja, na simulação** — Sim. Mantenha explícito que, ao errar o percentual, o vendedor não precisa digitar o preço outra vez.

O [Briefing autônomo](calculadora.briefing-completo.md) inclui a correção no exemplo de uso. A conferência da síntese sucede às dez perguntas. A aprovação do documento real cabe ao responsável pelo produto.

## Cobertura e próximos trabalhos

O [registro estruturado do piloto](../../../mh-docs/discovery/exemplo-calculadora.json) tem nove decisões globais e seis por contexto. São 19 confirmações e duas dispensas justificadas. A responsável confirmou que os vendedores podem abrir a calculadora sem identificação. A exigência de autenticação humana tem resposta `false`. A autenticação entre sistemas é `not_applicable` porque não existe essa comunicação. As notas sobre a interface complementam o Briefing em Markdown e ficam fora dessa contagem.

A Especificação recebe cálculo e recuperação de erros e detalha limites e arredondamento. Design recebe formulário, menus e foco. Padrões de Interação recebe formato numérico, aparência, ícones e mensagens. Planejamento avalia a implementação da regra compartilhada. As decisões já registradas só voltam à entrevista se surgir uma lacuna ou divergência.
