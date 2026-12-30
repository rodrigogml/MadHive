# IDE de projeto — leitura dos artefatos e conversa

> [!IMPORTANT]
> Cada tipo de artefato pode ter sua própria tela. No Briefing, uma árvore de assuntos e a busca conduzem aos cartões de leitura. Cada cartão oferece **Revisar**. A conversa e as perguntas interativas permanecem no chat compartilhado do projeto.

O MadHive associa o tipo do artefato à apresentação e ao especialista curador. Uma especificação poderá organizar requisitos por funcionalidade, por exemplo. A referência enviada, a conversa e a autoria das respostas seguem a mesma lógica. O [piloto](piloto-briefing.md) começa pelo Briefing.

## Ordem de construção

Cada etapa do desenvolvimento acrescenta o especialista necessário, a forma de conversar com ele e a leitura do artefato que produz. A primeira é o Discovery Briefing. As configurações do Codex atendem à execução desse trabalho. A próxima etapa parte das decisões registradas e das lacunas encontradas no próprio piloto.

Quando o fluxo chegar aos especialistas de layout, UI e acessibilidade, eles revisarão a própria plataforma com exemplos em uso. A revisão inclui a barra superior, os diálogos de configuração, a árvore do Briefing e o painel de conversa em diferentes larguras. A [base visual do piloto](../aplicacao/docs/aparencia.md) já separa os tokens de marca, as cores de cada tema e as escalas de tamanho seguindo o modelo do RinosOne. A revisão orientará a evolução dessa base e dos componentes reutilizáveis.

## Área de trabalho por projeto

O projeto ocupa o lugar da instância no modelo de navegação do RinosOne. A [área inicial](../aplicacao/docs/navegacao.md) fica vazia até a abertura de uma ferramenta. A barra superior contém o logo, a aparência, a saída e o seletor circular de projetos. O menu à esquerda reúne duas seções recolhíveis, uma de sistema e outra do projeto escolhido. A árvore do Briefing pertence à janela do documento e acompanha seu conteúdo.

O [protótipo da área de trabalho](../prototipos/docs/index.md#área-de-trabalho) adapta o comportamento de `WorkspaceShell` e `WorkspaceStage` do RinosOne. Uma janela ocupa o centro por vez. A barra de tarefas permite retomar as demais. Um diálogo local, como a escolha de conversa ao revisar um cartão, acompanha sua janela mesmo quando o usuário consulta outra. Um diálogo global, como a troca de projeto, abrange a aplicação.

O [Chat](conversas.md#chat-no-painel-de-ferramentas) é a primeira ferramenta na barra direita do desktop e do tablet. No celular, tem acesso direto pelo centro da barra inferior. A área de ferramentas controla a posição, a fixação e a largura. A lista e as mensagens das conversas corporativas e de projeto compartilham o mesmo painel e devem preservar seus respectivos contextos ao alternar janelas.

> [!NOTE]
> No celular e no tablet, um toque no logo abre o menu pela esquerda. A barra lateral recolhível e o mega menu de largura total ficam no desktop. O tablet compartilha a barra de tarefas do desktop. No celular, o ícone de janelas na barra inferior abre a lista de janelas. A cada alteração de layout, registrar [capturas de celular, tablet e desktop](../aplicacao/docs/configuracoes.md#capturas-para-validação) para acompanhamento do fundador.

## Ler e localizar uma definição

A árvore reflete a estrutura do documento do projeto. Ao escolher **Desktop → Idiomas e escrita**, a leitura abre o grupo Desktop e destaca o cartão. A busca por “idiomas” filtra a árvore e os cartões, distinguindo a janela do terminal. Um item pendente mostra o que falta decidir. Uma dispensa indica o motivo. Em espaços estreitos, o índice pode ser recolhido.

O leitor mostra as respostas do projeto. O [navegador de repertórios](repertorios/cartoes.md) apresenta as perguntas e orientações da empresa. Os dois permitem consulta sem chamar especialistas. O protótipo usa o [Briefing da calculadora](../prototipos/index.html) durante a entrevista, com a decisão de espaçamento ainda em aberto.

## Revisar um cartão

1. No cartão do documento, escolher **Revisar**. O MadHive ativa o **Chat** e oferece uma nova conversa ou uma das conversas existentes do projeto.
2. Ao escolher a conversa, o MadHive anexa a referência do cartão ao campo de mensagem. O título e o contexto identificam o assunto. A configuração do MadHive indica o curador do documento, o Discovery no caso do Briefing. Seu nome fica visível antes do envio.
3. O usuário pode escrever livremente, retirar a referência ou desistir. O texto que já estava em preparação permanece disponível.
4. **Enviar** entrega a mensagem e a referência ao curador. Até esse momento, a navegação e a preparação do pedido são locais. O documento permanece intacto.

O vínculo interno identifica projeto, documento, revisão consultada, contexto e cartão. O título permite reconhecer o anexo mesmo quando a pergunta original foi formulada de outra maneira. A referência continua apontando para o assunto selecionado se o usuário navegar por outros cartões. Os identificadores internos ficam fora da [documentação do produto](artefatos.md).

Se a decisão tiver mudado desde a leitura, o curador distingue o que o usuário viu da versão atual e esclarece o que ainda precisa ser revisto. Uma mensagem pode encerrar uma dúvida ou levar a uma proposta. O envio por si só não aprova uma revisão nem autoriza implementação. O [ensaio com desconto em reais](intencoes.md#ensaio-com-a-calculadora) detalha essas possibilidades.

## Conversar com o especialista

Ao criar o projeto, o usuário pode falar com o [Favo](favo.md) ou escolher outro especialista. A conversa guarda quem perguntou e quem respondeu.

| Situação | Quem recebe |
| --- | --- |
| Mensagem livre | O destinatário escolhido no chat. O Favo é a opção inicial. |
| Mensagem com referência de revisão | O curador do documento, mesmo em uma conversa iniciada com outro participante. |
| Resposta a uma pergunta do especialista | O autor da pergunta, com o assunto original. |
| Consulta a um colega | O convidado recebe a questão específica. O curador continua conduzindo a revisão. |
| Transferência da conversa | O especialista apresentado assume a condução. |

O MadHive encaminha diretamente os pedidos com destino conhecido. O Favo participa quando acionado ou quando há uma decisão de coordenação. O [estudo do chat do Onmyōji](conversas.md) descreve como adaptar a troca de participantes, a autoria das mensagens e os vínculos com perguntas anteriores.

### Uma mensagem com vários blocos

Uma resposta pode combinar uma explicação, uma referência navegável e perguntas de seleção única ou múltipla. O especialista escolhe o conteúdo e a ordem dos blocos. A interface apresenta os controles conforme o espaço do chat. O texto livre continua disponível.

O [protótipo de conversa](../prototipos/docs/index.md#conversar-com-vários-especialistas) reúne as escolhas de vários blocos e o comentário em um envio. Cada escolha aponta para a mensagem e a pergunta correspondentes. No piloto, o especialista interpretará o conjunto. Registrar o resultado no artefato segue o processo de revisão do curador.

### Exemplo com o desktop da calculadora

**Referência anexada** — Briefing · Desktop · Idiomas e escrita

**Usuário** — Quero preparar a janela para traduções e RTL. O terminal continua como está.

**Discovery** — Podemos preparar esse suporte mesmo com a estreia só em português. Quais idiomas entram nesta entrega? Como devem aparecer os preços e percentuais?

A pessoa marca um ou mais idiomas, escolhe um formato numérico e acrescenta “Quero incluir árabe depois”. O comentário contextualiza as opções. O leitor continua mostrando a versão vigente.

Durante o Discovery, o curador registra o que foi esclarecido e retoma o próximo assunto pertinente. A pessoa pode reler outras definições sem perder a pergunta pendente. Se já houver especificações, o curador verifica os documentos afetados. Se a janela estiver implementada, pode consultar Design, Engenharia e Testes sobre leitura, foco, ícones, valores numéricos e regressões. Cada responsável cuida das revisões de sua competência.

## O que experimentar no protótipo

Buscar “idiomas”, escolher **Revisar** no desktop e abrir uma conversa existente. Conferir a referência e o destinatário antes de enviar. Retirar o anexo e verificar se o texto continua disponível. Repetir em nova conversa com o cartão do terminal. Testar resposta por texto e por opção em uma janela estreita. Voltar à leitura e conferir que os dois cartões mantêm suas definições.
