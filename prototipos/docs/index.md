# MadHive · Protótipos da IDE de projeto

Abra [a área de trabalho](../index.html) no navegador. A sessão começa no Briefing da calculadora. O logotipo e a abelha vêm da pasta [IDVisual](../../etc/IDVisual/). Mantenha a estrutura do repositório para usar a demonstração localmente.

> [!NOTE]
> O protótipo é estático e pode ser aberto diretamente pelo arquivo HTML. A porta 8787 pertence à [aplicação local do MadHive](../../aplicacao/docs/index.md).

## Área de trabalho

1. Na barra superior fixa, escolha **Calculadora de descontos** ou **MadHive**. Compare a seção **Plataformas** da calculadora, com **Desktop** e **Terminal Linux**, à seção **Operações** do MadHive, com **Coordenação** e **Interface web**. Os destinos reúnem os cartões daquele assunto.
2. Use **Gestão** para abrir **Visão geral** ou **Pendências**. Em **Equipe → Especialistas**, escolha com quem iniciar uma conversa. No desktop, escolher um destino recolhe o menu. O botão inferior volta a mostrar os nomes.
3. Volte ao **Discovery Briefing** pelo ícone na barra de tarefas ou por **Artefatos**. O **X** do cabeçalho fecha a janela ativa. Para experimentar um diálogo local, clique em **Revisar**, consulte outra janela pela barra de tarefas e retorne ao Briefing. A escolha da conversa continua aberta.
4. Use **Conversas** na barra superior para escolher uma conversa. `Ctrl` + `J` abre ou fecha o chat atual. No cabeçalho do chat, use o ícone ao lado do **X** para mudar de lado. Arraste a borda interna ou dê um duplo clique para restaurar a largura inicial. Com a divisória em foco, use `←` e `→`, com `Shift` para passos maiores, ou `Home` e `End` para os limites.
5. Deixe uma mensagem por enviar, troque de projeto e volte. Confira se a janela ativa, a busca e o rascunho pertencem ao projeto retomado.

Até 800 px de largura, experimente a barra inferior. **Menu** abre as seções pela esquerda, **Janelas** permite selecionar ou fechar janelas e **Conversas** abre o chat pela direita. Toque no título da conversa para trocar de histórico. A árvore pode ser expandida acima dos cartões quando o espaço de leitura diminui.

> [!NOTE]
> A [IDE de projeto](../../docs/ide-de-projeto.md) simula os especialistas no navegador. Os 15 cartões da calculadora e os 12 do MadHive são exemplos de leitura. Cada aba mantém sua própria sessão em memória durante a troca de projeto e reinicia ao recarregar a página. As mensagens não alteram os documentos.

## Anatomia das mensagens

Os exemplos ficam em **Calculadora de descontos → Conversas → Exemplos de mensagens**. Cada cena abre uma simulação independente. As duas primeiras comparam a mesma pergunta de **Desktop → Espaçamento** nos formatos verificados com o [executor do BigHeads](../../docs/conversas/executor.md).

| Cena | O que experimentar |
| --- | --- |
| [Espaçamento · Texto](../index.html#mensagem-executor) | Responda à pergunta do pacote atual com suas palavras. |
| [Espaçamento · Blocos](../index.html#mensagem-blocos) | Selecione uma opção e envie um comentário junto. Essa apresentação é experimental. |
| [Entrevista](../index.html#mensagem-entrevista) | Abra a referência do Briefing, selecione idiomas e um formato numérico e envie um comentário junto com as opções. Experimente responder apenas em texto. |
| [Consulta](../index.html#mensagem-consulta) | Expanda **Discovery → Design** para ler o pedido. O parecer aparece no histórico e o Discovery oferece **Ver proposta**. |
| [Proposta](../index.html#mensagem-proposta) | Compare o valor atual com o sugerido. **Solicitar ajustes** prepara uma resposta vinculada. **Aceitar proposta** e **Recusar** atuam diretamente na simulação. |
| [Ficha do especialista](../index.html#mensagem-perfil) | Abra as atribuições e experimente selecionar o destinatário. O nome ou o avatar em uma mensagem também abre a ficha. |

> [!IMPORTANT]
> A opção de combinar perguntas com ações próprias de um bloco está em avaliação. Aceitar ou recusar a proposta altera apenas o estado da mensagem nessa aba. Recarregar a página reinicia os exemplos.

**Responder** preserva o vínculo com o autor. **Marcar** cria um atalho no cabeçalho da conversa. No menu **⋯**, **Citar no prompt** mantém o destinatário selecionado e **Encaminhar para…** permite escolher outro. Ambos aguardam o envio. **Ramificar conversa** abre uma cópia do histórico até a mensagem escolhida. Também é possível copiar o conteúdo e consultar os detalhes. Em mensagens anteriores, passe o ponteiro sobre a fala para revelar as ações rápidas ou use a navegação pelo teclado.

## Conversar com vários especialistas

Abra [uma nova conversa com o Favo](../index.html#conversas) ou escolha **Conversas → Nova conversa** na área de trabalho. O botão **+** no cabeçalho também inicia uma conversa livre com o Favo. O título abre os históricos do projeto.

1. Escolha **Iniciar o Briefing** e envie. A sugestão apenas preenche a mensagem. O Favo transfere a entrevista ao Discovery. Confira o novo destinatário no botão **Para**.
2. Escolha **Consultar Design sobre RTL** e envie. Expanda **Discovery → Design** para ler a pergunta que o Discovery fez a Design. O Discovery continua conduzindo a entrevista.
3. Marque um idioma e um formato numérico. Acrescente uma observação. Escolha **Pausar resposta** ou use o **X** ao lado da citação.
4. Escolha **Design** pelo botão **Para** ou digite `@De` e confirme a sugestão com `Enter`. Envie “Como ficam as setas em RTL?”. Prepare outra mensagem para Design e deixe-a em rascunho.
5. Clique no indicador de perguntas pendentes e em **Retomar resposta**. Confira as escolhas e a observação antes de enviar ao Discovery. Ao concluir, o rascunho para Design volta ao campo de mensagem. Na mensagem enviada, clique na citação para localizar a pergunta original.

O seletor aceita `↑`, `↓`, `Enter` e `Esc`. Um `@` seleciona um destinatário por vez e preserva o restante do texto. A seta de resposta em uma fala anterior permite responder diretamente ao autor. O cadeado ao lado do nome indica o vínculo com uma resposta ou revisão.

> [!TIP]
> A [comparação com o Onmyōji](../../docs/conversas.md) explica os papéis dos participantes. O [simulador](../conversa-simulada.js) usa respostas predefinidas para exercitar esses fluxos. Não interpreta pedidos arbitrários nem chama serviços externos.

## Revisar na conversa

1. Na calculadora, abra **Conteúdo do Briefing → Desktop → Idiomas e escrita**. A árvore permite recolher grupos e navegar entre cartões. Busque “idiomas” ou “RTL” para comparar as correspondências na janela e no terminal. A busca funciona sem acentos.
2. No cartão do desktop, escolha **Revisar**. Selecione **Nova conversa** ou uma conversa existente, como **Experiência no balcão**.
3. Confira o anexo no campo de mensagem. O título indica o contexto e o destinatário é o Discovery. Você pode remover a referência sem perder o texto digitado.
4. Escreva “Quero preparar a janela para RTL” e use **Enviar** ou `Enter`. O Discovery simulado combina explicação, múltipla seleção de idiomas e escolha única de formato numérico. Envie as escolhas juntas, acrescente um comentário ou responda só em texto. Para perguntas simples, as sugestões rápidas preenchem o campo de mensagem.
5. Use a referência na mensagem enviada para voltar ao cartão. Em telas estreitas o chat ocupa a área de leitura enquanto estiver aberto. Fechá-lo preserva a busca e o rascunho da conversa.

`Ctrl K` leva à busca. `Shift Enter` insere uma quebra de linha. `Esc` fecha a escolha de conversa ou o chat.

### Testes das conversas

Com Node.js, o módulo `playwright` e o Chrome disponíveis, execute `node --test prototipos/tests/conversas.test.cjs prototipos/tests/anatomia.test.cjs` a partir da raiz do MadHive. Os [testes do chat](../tests/conversas.test.cjs) e os [testes dos exemplos](../tests/anatomia.test.cjs) abrem o arquivo local e verificam destinatários, respostas, consultas e decisões simuladas.

## Modelos anteriores

> [!NOTE]
> Os cinco modelos abaixo preservam a exploração anterior de edição no próprio cartão. Seus endereços e atalhos continuam disponíveis para comparação. A sessão desses modelos é independente da leitura.

| Modelo | Trabalho em primeiro plano | O que observar |
| --- | --- | --- |
| [01 · Bancada](../index.html#bancada) | Edição do briefing | A árvore, a conversa e o registro de atividade ajudam a revisar sem sair do editor? |
| [02 · Entrevista](../index.html#entrevista) | Conversa com os especialistas | É fácil retomar a pergunta anterior depois de consultar outro assunto? |
| [03 · Mapa](../index.html#mapa) | Relações entre decisões | Dá para distinguir os idiomas do desktop dos idiomas do terminal? Arraste blocos e use o controle de enquadramento. |
| [04 · Matriz](../index.html#matriz) | Cobertura dos tópicos | Filtre pendências e dispensas. Confira a justificativa de uma dispensa no painel de edição. |
| [05 · Revisão](../index.html#revisao) | Comparação e impactos | Veja a intenção lado a lado com a revisão vigente ou em linha. Verifique o que fica fora do pedido. |

Na **Bancada**, arraste as divisórias para dar mais espaço à conversa, à árvore ou ao registro de atividade. Em telas estreitas, os painéis laterais abrem sobre a área central. As preferências de exibição permitem ajustar a densidade e testar os dois temas.

### Ensaio nos modelos anteriores

A [entrevista da calculadora](../../docs/repertorios/exemplos/calculadora.simulacao.md) inspirou este recorte. O exemplo começa depois da passagem da conversa do Favo ao Discovery, com a pergunta sobre espaçamento em aberto. A revisão 04 e os horários são fictícios. A cobertura conta os **tópicos visíveis** do protótipo, excluindo a dispensa de autenticação técnica. Esses números não medem o JSON de descoberta.

1. Em **Idiomas e escrita** do desktop, confira o rascunho sobre traduções e escrita da direita para a esquerda. Clique em **Comparar** e volte à Bancada.
2. No rodapé da conversa, troque o destinatário das mensagens livres para **Design**. Clique em **Analisar** no editor. O Discovery recebe as escolhas e o comentário e consulta Design. A revisão original permanece visível.
3. Use **Responder** na pergunta de Discovery e observe o vínculo. Retire o pedido e confira a definição vigente. Na **Entrevista**, retome o espaçamento. O rascunho de idiomas fica disponível.
4. Para experimentar uma [consulta sobre preço](../../docs/intencoes.md#ensaio-com-a-calculadora), abra **Produto → Regra de cálculo**. Marque **Sim** para desconto por valor fixo, clique em **Analisar** e responda à pergunta vinculada com “Era só para entender”.

> [!IMPORTANT]
> As ações de edição e análise desse ensaio pertencem aos modelos anteriores. O [Briefing do MadHive](../../mh-docs/discovery/madhive.json) registra a escolha atual de iniciar a revisão no chat.

### Atalhos dos modelos anteriores

| Ação | Teclas |
| --- | --- |
| Trocar de modelo | `Alt` + `1` a `5` |
| Buscar tópico ou comando | `Ctrl` + `K` |
| Alternar o explorador | `Ctrl` + `B` |
| Acessar a conversa | `Ctrl` + `J` |
| Focar no editor da Bancada | `F8` |
| Enviar mensagem ou inserir quebra de linha | `Enter` ou `Shift` + `Enter` |
| Fechar o painel sobreposto ou sair do foco | `Esc` |

As fontes [Inter](../assets/inter-LICENSE.txt) e [JetBrains Mono](../assets/jetbrains-mono-LICENSE.txt) e o subconjunto de ícones [Lucide](../assets/lucide-LICENSE.txt) têm suas licenças em [assets](../assets/).
