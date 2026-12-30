# Janelas de configuração

Na [área de trabalho](navegacao.md), abra **Sistema → Configurações → Geral**. As duas janelas estão disponíveis mesmo sem um projeto aberto. No celular e no tablet, toque no logo para abrir o menu.

Para [alternar entre janelas](navegacao.md#alternar-entre-janelas), use a barra de tarefas no tablet e no desktop ou o botão de janelas no celular. Minimizar libera a área central e mantém os formulários. Para retomar um Briefing aberto, selecione a janela dele. Um ponto no ícone da barra de tarefas ou um aviso na lista do celular indica alterações pendentes. Ao fechar uma janela com alterações, confirme se deseja descartá-las.

## Projetos

Escolha um projeto no catálogo ou use [**Novo projeto**](configuracoes/novo.png). Em telas estreitas, o seletor substitui a lista lateral. **Salvar** grava o cadastro no MySQL e atualiza o seletor da barra superior. Abrir o projeto continua sendo uma escolha separada.

![Projetos no celular, tablet e desktop](configuracoes/projetos.png)

- **Nome do projeto** aceita até 160 caracteres. O identificador do projeto é estável mesmo após renomear.
- **Escolher imagem** aceita PNG, JPEG ou WebP de até 1 MiB e 4096 pixels por lado. Com um logo escolhido, o botão vermelho **Remover imagem** volta a exibir as iniciais. Salve para confirmar a mudança.
- **Pasta do projeto** aceita o caminho absoluto de uma pasta existente no servidor. Cada pasta pode pertencer a um único cadastro.

### Escolher uma pasta do servidor

Use o botão de pasta com lupa integrado à extremidade direita do campo de caminho. A janela abre no caminho informado ou nas raízes disponíveis. Entre nas subpastas, use **Subir um nível** ou **Raízes** e confirme com **Escolher esta pasta**. [**Verificar pasta**](configuracoes/pasta-verificada.png) confere a existência e o acesso de leitura. **Salvar** repete a verificação mesmo quando o caminho foi digitado ou já conferido.

![Navegação pelas pastas do servidor](configuracoes/pastas.png)

A navegação usa as permissões do processo do servidor e lista apenas diretórios. No Windows, o seletor consulta as unidades locais com PowerShell e ignora compartilhamentos de rede, unidades mapeadas e pontos de redirecionamento. No Linux, parte da raiz `/`. A seleção e a verificação preservam o conteúdo da pasta.

### Descartar edições ou remover um projeto

Em um cadastro existente, [**Recarregar**](configuracoes/recarregar-projeto.png) lê novamente os dados do servidor. Quando há edições pendentes, confirme o descarte antes de recarregar ou trocar de cadastro. Uma falha ao salvar mantém as edições no formulário.

> [!IMPORTANT]
> [**Remover projeto**](configuracoes/remover.png) pede confirmação e exclui o cadastro e o logo armazenados no banco. A pasta e os arquivos permanecem intactos. Se o projeto estava aberto, o MadHive encerra a seleção.

## Executor

> [!IMPORTANT]
> Os comandos atuam no servidor. Atualizar o Codex do sistema pode interromper trabalhos em andamento e afeta os outros aplicativos que usam essa instalação.

Na [abertura do Executor](configuracoes/executor-carregando.png), o indicador ocupa a área de conteúdo inteira. A janela segue a [política de acesso remoto](../../docs/backend-php.md#acesso-remoto) de toda a aplicação.

O [diagnóstico](../app/Codex/Service/CodexDiagnostics.php) identifica a versão, a conta e os modelos da instalação selecionada. **Pronto para usar** exige uma versão reconhecida, sessão ativa e preferências compatíveis com o catálogo do CLI. A consulta não envia uma mensagem a um modelo.

![Executor no celular, tablet e desktop](configuracoes/executor.png)

### Instalação e conta

- **Recarregar** lê novamente a instalação, a sessão e as preferências. O [indicador](configuracoes/executor-diagnostico.png) cobre o painel e o [aviso de conclusão](configuracoes/executor-conclusao.png) aparece no topo.
- **Versão disponível** consulta a versão estável ao abrir, recarregar ou trocar a instalação. Use a seta circular para repetir a consulta e receber um [aviso de sucesso](configuracoes/executor-atualizado.png) ou de [nova versão disponível](configuracoes/executor-aviso.png).
- **Atualizar versão** permanece disponível. Ao clicar, o servidor consulta a versão publicada. Se a instalação estiver [em dia](configuracoes/executor-em-dia.png), o diálogo explica o resultado. Havendo uma versão nova, confira o [destino](configuracoes/executor-atualizar.png), confirme e acompanhe [o andamento](configuracoes/executor-progresso.png) e [o resultado](configuracoes/executor-resultado.png). A atualização preserva a origem e o caminho da instalação ativa.
- **Autenticação** mostra o e-mail informado pelo Codex. Em sessões sem e-mail, a interface explica a ausência desse dado. Para entrar, abra o [diálogo de autorização](configuracoes/executor-login.png), copie o código e use **Autorizar acesso**. A página de autorização pode ser aberta em outro dispositivo. O MadHive acompanha a confirmação e atualiza a conta. Se necessário, habilite a autorização por dispositivo na conta do provedor.
- **Executável** identifica o CLI ativo. **Workspace** mostra a pasta de trabalho padrão do servidor. Para ler caminhos longos, posicione o ponteiro sobre o valor, use Tab ou mantenha o dedo pressionado. Toque fora ou pressione Esc para fechar a dica.

> [!WARNING]
> Ao confirmar [Sair do Codex CLI](configuracoes/executor-sair.png), a sessão do CLI é encerrada no servidor. Isso pode afetar outros aplicativos que compartilham esse perfil. A sessão web do MadHive continua ativa.

### Gerenciar instalações

O [gerenciador](configuracoes/executor-gerenciar.png) abre imediatamente com o [carregamento no próprio diálogo](configuracoes/executor-gerenciar-carregando.png). O [campo pesquisável](configuracoes/executor-combo.png) aceita um caminho da lista ou outro caminho do servidor. **Usar executável** valida e ativa a seleção. Confirmar novamente o mesmo caminho já configurado apenas fecha o diálogo. A seleção automática acompanha o `PATH` do servidor.

Sem cópia própria, use **Instalar cópia do MadHive** e [confirme em Instalar e usar](configuracoes/executor-instalar.png). Quando já existe uma cópia, o gerenciador mostra **Em uso** ou oferece [Usar esta cópia e Excluir cópia](configuracoes/executor-copia.png). A [exclusão pede confirmação](configuracoes/executor-excluir.png). O servidor preserva cópias selecionadas ou necessárias para conversas em andamento. Uma instalação compartilhada nunca é removida por esse fluxo.

### Consumo e franquia do Codex

O segundo painel consulta a conta da instalação ativa ao abrir o Executor, recarregar, trocar de instalação ou concluir uma operação de conta. O carregamento fica no próprio painel. Caso a consulta falhe, use **Tentar novamente** para repetir apenas a leitura da franquia.

Para cada limite informado pelo Codex, o painel mostra o plano, o percentual usado por janela e a próxima renovação no fuso horário do navegador. Quando disponíveis, mostra também créditos adicionais e o motivo de bloqueios de uso. A quantidade e a duração das janelas dependem da conta. Dados ausentes continuam identificados como desconhecidos.

Os [cupons disponíveis](configuracoes/executor-cupom.png) aparecem por ordem de vencimento. **Usar** abre a confirmação para o primeiro cupom elegível ou explica por que o resgate está indisponível.

> [!IMPORTANT]
> [Confirmar resgate](configuracoes/executor-confirmar-cupom.png) consome um cupom de forma irreversível. O servidor confere de novo a instalação, a conta, a janela esgotada e o cupom. Se o resultado for inconclusivo, o painel consulta os limites sem repetir o resgate.

### Padrões de conversa com especialistas

**Salvar alterações** aplica os padrões a novas conversas com especialistas. O turno inicial guarda as escolhas para que a entrevista possa ser retomada com as mesmas opções. Alterações de conta e instalação preservam o [rascunho em edição](configuracoes/executor-editar.png).

| Campo | Efeito |
| --- | --- |
| Modelo | Usa o padrão indicado pelo Codex ou um modelo do catálogo. |
| Esforço de raciocínio | Oferece os níveis do modelo selecionado, inclusive quando ele é o padrão. |
| Velocidade | Oferece os níveis de serviço disponíveis para o modelo. Mudar de modelo restaura esforço e velocidade aos padrões. |
| Comentários | Exibe as mensagens intermediárias do especialista, quando disponíveis. |
| Resumo do raciocínio | Permite desativar ou solicitar um resumo automático, conciso ou detalhado. Só aparece na conversa quando o CLI fornece um resumo público. |
| Execução | Exibe os tipos de operações realizadas, sem mostrar comandos, argumentos ou saídas de ferramentas. |
| Tempo limite de execução (s) | Define o limite entre 15 e 120 segundos. Fica ao final do [painel de padrões](configuracoes/executor-padroes.png). |

Comentários, resumo e execução aparecem em **Atividade do especialista** ao receber a resposta, quando houver conteúdo para exibir. Veja o [contrato da API](index.md#codex-e-discovery), as [regras da interface](regras-da-interface.md) e a [integração com o BigHeads](../../docs/execucao-de-especialistas.md).

## Capturas para validação

As capturas foram feitas no Chromium com a escala padrão e uma sessão de teste. O e-mail, o código de autorização, os dados de consumo e os cenários de cupom, exclusão e atualização são ilustrativos.

Compare os [títulos das duas janelas](aparencia.md#títulos-de-janela) e o Executor em tela completa nos temas [claro](configuracoes/executor.png) e [escuro](configuracoes/executor-escuro.png).

![Menu no celular, tablet e desktop](configuracoes/menu.png)

![Barras inferiores com as duas janelas abertas](configuracoes/alternar.png)

![Barras inferiores no tema escuro](configuracoes/projetos-escuro.png)

![Ícones em repouso, em foco sob o ponteiro e com a janela ativa](configuracoes/detalhe-taskbar.png)

Compare os [ícones da lista de janelas](configuracoes/lista-janelas.png) ou veja a tela completa do celular nos temas [claro](configuracoes/celular-janelas.png) e [escuro](configuracoes/celular-janelas-escuro.png).

| Estado | Celular · 390 × 844 | Tablet · 768 × 1024 | Desktop · 1440 × 900 |
| --- | --- | --- | --- |
| Menu Geral | [Celular](configuracoes/celular-menu.png) | [Tablet](configuracoes/tablet-menu.png) | [Desktop](configuracoes/desktop-menu.png) |
| Duas janelas abertas | [Celular](configuracoes/celular-alternar.png) | [Tablet](configuracoes/tablet-alternar.png) | [Desktop](configuracoes/desktop-alternar.png) |
| Configurar projeto | [Celular](configuracoes/celular-projetos.png) | [Tablet](configuracoes/tablet-projetos.png) | [Desktop](configuracoes/desktop-projetos.png) |
| Novo projeto | [Celular](configuracoes/celular-novo.png) | [Tablet](configuracoes/tablet-novo.png) | [Desktop](configuracoes/desktop-novo.png) |
| Pastas do servidor | [Celular](configuracoes/celular-pastas.png) | [Tablet](configuracoes/tablet-pastas.png) | [Desktop](configuracoes/desktop-pastas.png) |
| Verificar pasta | [Celular](configuracoes/celular-pasta-verificada.png) | [Tablet](configuracoes/tablet-pasta-verificada.png) | [Desktop](configuracoes/desktop-pasta-verificada.png) |
| Recarregar projeto | [Celular](configuracoes/celular-recarregar-projeto.png) | [Tablet](configuracoes/tablet-recarregar-projeto.png) | [Desktop](configuracoes/desktop-recarregar-projeto.png) |
| Confirmar remoção | [Celular](configuracoes/celular-remover.png) | [Tablet](configuracoes/tablet-remover.png) | [Desktop](configuracoes/desktop-remover.png) |
| Executor | [Celular](configuracoes/celular-executor.png) | [Tablet](configuracoes/tablet-executor.png) | [Desktop](configuracoes/desktop-executor.png) |
| Projetos no tema escuro | [Celular](configuracoes/celular-projetos-escuro.png) | [Tablet](configuracoes/tablet-projetos-escuro.png) | [Desktop](configuracoes/desktop-projetos-escuro.png) |
| Executor no tema escuro | [Celular](configuracoes/celular-executor-escuro.png) | [Tablet](configuracoes/tablet-executor-escuro.png) | [Desktop](configuracoes/desktop-executor-escuro.png) |
