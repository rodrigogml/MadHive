# Git no MadHive

Abra **Git** abaixo de **Arquivos do projeto** no painel lateral. No celular, use **Ferramentas → Git**. A ferramenta lê os repositórios da pasta cadastrada no servidor. Funciona sem conta de hospedagem, inclusive em um repositório puramente local.

Clique no nome de um arquivo alterado para comparar as versões em **uma aba do MadEditor**. A remoção aparece acima da adição. O botão de olho abre o arquivo atual em sua própria aba, quando disponível. Fixe o painel para manter a lista ao lado do editor. Se preferir mais espaço, deixe-o sobreposto e ele se recolherá ao abrir a comparação.

![Painel Git fixado e seleção de duas linhas para preparo no MadEditor, com dados de exemplo](mad-editor.png)

No [celular](mad-editor-celular.png), a mesma aba ocupa a área disponível. Ampliar, reduzir ou girar a tela conserva a comparação e o trecho selecionado. A função [comparar dois arquivos ou revisões](../documentos/mad-editor.md#comparar-dois-arquivos-ou-revisões) é compartilhada com Arquivos do projeto.

> [!NOTE]
> **Atualizar estado local** relê o repositório do servidor. Criar um commit ou uma tag é uma operação local. Para consultar um destino, integrar mudanças ou publicar, abra [Remotos](#remotos-e-sincronização).

## Trabalho paralelo

| Onde abrir | Para que serve |
| --- | --- |
| [Repositórios do projeto](repositorios.md), no cabeçalho | Localizar a raiz de cada mudança, acompanhar submódulos e aplicar perfis, buscar ou publicar em lote. |
| [Referências → Tarefas e pilhas](tarefas.md) | Separar trechos do mesmo arquivo em commits diferentes e atualizar uma branch a partir da mãe. |
| [Referências → Cópias de trabalho](copias.md) | Abrir branches em pastas independentes, reservar uma cópia, selecionar diretórios ou ampliar um clone. |
| [Referências → Arquivos grandes e SVN](arquivos-grandes.md) | Conferir objetos e ponteiros Git LFS, gerenciar transferências e travas e consultar um espelho Git SVN autorizado. |

## Alterações

A ferramenta procura repositórios na pasta do projeto e nas subpastas imediatas. Se houver mais de um, use o seletor. Para uma pasta mais profunda, escolha **Informar caminho do repositório** e digite, por exemplo, `servicos/loja`. A seleção fica guardada por projeto neste navegador.

Na ausência de um repositório, escolha **Inicializar repositório**. Confira a pasta existente e a branch inicial, sugerida como `main`. A inicialização preserva os arquivos e deixa o preparo e o primeiro commit a seu cargo. Criar, mover ou renomear em **Arquivos do projeto** atualiza a lista de alterações.

Filtre por caminho ou alterne entre lista e árvore. Use o menu do arquivo para consultar o histórico, copiar o caminho ou escolher outra comparação disponível.

| Grupo | Base | Outra versão |
| --- | --- | --- |
| Preparados | Último commit, ou vazio antes do primeiro | Índice que alimenta o próximo commit normal |
| No disco | Índice | Arquivo salvo no servidor |
| Não rastreados e ignorados | Sem arquivo | Conteúdo existente no disco. Os ignorados são opcionais |
| Rascunhos | Disco no momento da consulta | Texto ainda não salvo do MadEditor |
| Conflitos | Nosso lado | Outro lado. No menu é possível consultar a base comum quando disponível |

Um arquivo parcialmente preparado aparece em dois grupos e conta uma vez no indicador Git. O ponto vermelho sinaliza a edição ainda não salva. Um rascunho isolado não aumenta a contagem do Git. Nenhum rascunho é enviado ao servidor para calcular a diferença.

## Preparar e revisar

Use **+** para preparar e **−** para retirar do índice. O botão junto ao grupo considera os arquivos filtrados. Na árvore também é possível agir sobre uma pasta. Use **Selecionar alterações** para escolher vários caminhos, ou arraste arquivos entre as áreas de preparo. Ao substituir uma versão parcialmente preparada, confira o aviso sobre o que pode ser perdido no índice.

1. Abra um arquivo em **No disco**. A base é o índice. No MadEditor, navegue pelas alterações e use **Preparar trecho**, ou marque linhas na margem. Para substituir uma linha, marque a remoção e a adição. Marcar apenas uma delas prepara só essa parte.
2. Em **Ajustar preparo**, confira ou edite o conteúdo integral que ficará no índice. O arquivo no disco e o rascunho do editor permanecem como estavam.
3. Reabra o arquivo em **Preparados** para verificar o resultado contra o último commit. Retire o trecho ou a seleção se necessário. Uma ação no diff atualiza a comparação na própria aba. Se o repositório mudar externamente, atualize o painel e abra o par novamente.

No exemplo da imagem, as duas linhas marcadas trocam o limite de 100 para 150. A mudança da taxa de 10 para 12 fica no disco e pode entrar em outro commit.

> [!WARNING]
> **Restaurar** substitui conteúdo no disco após confirmação. Na comparação com o índice é possível restaurar só algumas linhas. O menu do arquivo também permite recuperar o arquivo inteiro do índice ou de uma revisão do histórico. Antes de alterar uma aba com rascunho, o MadEditor oferece salvar, descartar ou cancelar. Confira novamente a operação após resolver as edições pendentes.

Use **Regras do .gitignore** no cabeçalho para acrescentar regras próprias ou dos modelos Node.js, PHP, Java e IDE. Confira a prévia antes de gravar. O menu de cada arquivo distingue três situações.

| Ação | Efeito |
| --- | --- |
| Ignorar arquivo | Acrescenta uma regra para um arquivo novo. Os arquivos já versionados continuam rastreados. |
| Parar de rastrear | Prepara a remoção do controle de versão e mantém o arquivo no disco. |
| Excluir do disco | Remove definitivamente o arquivo não rastreado indicado. Use **Baixar cópia de segurança** antes de confirmar. |

## Commit local

Em **Alterações → Commit local**, escreva a mensagem livremente, escolha um modelo ou uma mensagem recente, ou use a composição guiada com tipo, escopo, descrição, corpo, rodapés e emoji opcional. A mensagem fica na sessão do navegador por projeto, raiz e branch. A correção do último commit tem rascunho próprio. Uma falha conserva a mensagem para nova tentativa.

Em **Autoria e identidade**, informe nome e e-mail do responsável e, se desejar, salve a identidade nesse repositório. Também é possível definir outro autor, incluir coautores e acrescentar `Signed-off-by`. A assinatura criptográfica é uma opção separada, disponível para commits com `user.signingkey` local e OpenPGP configurado no servidor.

Use [**Revisar commit**](commit-celular.png) para conferir a mensagem, a identidade, os arquivos preparados e o que ficou de fora. Clique em cada caminho para consultar a diferença. Os avisos incluem rascunhos pendentes, espaços, TODOs e possíveis segredos. Essas verificações são indicativas. Revise o conteúdo antes de escolher **Confirmar commit**.

**Corrigir último commit** substitui o commit atual e mostra o resultado em relação ao primeiro pai. Se uma referência remota conhecida já contém esse commit, o painel avisa sobre a reescrita do histórico. O remoto permanece intacto.

> [!CAUTION]
> Hooks executam código com as permissões do servidor e podem alterar o índice, a mensagem e a cópia de trabalho. A execução exige habilitar `MH_GIT_HOOKS=true` em ambiente confiável e autorizar os hooks naquele commit. Por padrão, os hooks estão desativados. Confira o aviso antes de prosseguir sem executá-los.

## Histórico e referências

O [guia de investigação](investigacao.md) explica como partir do arquivo, da linha ativa ou de uma seleção, seguir renomeações, navegar pelos pais e filhos e consultar a atividade por autor e período.

- **Histórico** apresenta commits em páginas de 50. Filtre por mensagem, autor ou caminho. Selecione o commit para consultar os arquivos alterados ou navegar pela árvore completa daquela revisão. Em commits de merge, escolha o pai que servirá de base. O primeiro commit é comparado com o vazio.
- **↑ A enviar** mostra commits locais ausentes da referência de envio conhecida. **↓ A receber** mostra commits da referência acompanhada ausentes do histórico local. Em um fork, as duas referências podem ser diferentes. Se o painel não puder calcular uma direção, não infere zero.
- **Referências** reúne branches e tags. Em **Comparar versões**, escolha a base e o destino, incluindo o disco, um commit, uma branch ou uma tag. Clique em **Listar diferenças** e selecione o caminho para abrir o MadEditor. A comparação entre pontas mostra a diferença final. Um arquivo alterado e depois revertido pode aparecer nos commits e desaparecer dessa lista.

> [!IMPORTANT]
> A referência remota usada na comparação é a última cópia conhecida no servidor. Use **Remotos → Buscar** para atualizá-la. O rodapé indica a última busca registrada pelo MadHive para o destino selecionado quando essa informação está disponível.

### Revisar um intervalo

1. Em **Referências → Comparar versões**, selecione **De** e **Para**. Use as pontas diretamente para ver a diferença líquida. Para revisar o que uma branch acrescentou desde a divergência, escolha a branch de destino em **De**, a proposta em **Para** e marque **Usar ancestral comum**. Se não houver [uma base comum única](https://git-scm.com/docs/git-merge-base), escolha manualmente o commit que servirá de base.
2. Selecione **Listar diferenças**. Confira os totais e alterne entre lista e árvore. O clique no arquivo abre a comparação no MadEditor. Navegue com as setas ou com o mapa à direita. Os controles de [comparação de arquivos](../documentos/mad-editor.md#comparar-dois-arquivos-ou-revisões) afetam apenas a apresentação.
3. Entre duas revisões fixas, marque a caixa de cada arquivo já revisado e use **Só pendentes** para ocultá-lo. **Fixar revisão** guarda os dois hashes efetivamente comparados, inclusive a base calculada. **Retomar revisão fixada** volta a esse par mesmo quando as branches avançam. Use **Continuar em** para reabrir o último caminho no trecho e na página em que parou.

![Revisão lado a lado, palavras destacadas e arquivos já verificados no painel Git](revisao.png)

O navegador guarda uma comparação fixada por projeto e raiz e separa o progresso pela ordem dos hashes. Salva caminhos, marcações, modo da lista e posição, sem copiar o conteúdo dos arquivos. O disco pode mudar entre consultas, por isso só há marcações persistentes entre commits. Uma revisão que deixou de estar acessível no histórico precisa ser [recuperada](recuperacao.md) antes de voltar a ser consultada.

**Localizar outras pastas de trabalho** acrescenta aos seletores até 32 [worktrees](https://git-scm.com/docs/git-worktree) do mesmo repositório que estejam dentro do projeto. Compare uma delas com um commit ou compare dois discos sem trocar a branch ativa. Ao comparar dois discos, o levantamento examina até 500 caminhos rastreados candidatos e interrompe a leitura após atingir 32 MiB de arquivos. A tela indica quando a lista é parcial. Um ponto de interrogação indica conteúdo que não pôde ser conferido integralmente.

### Branches, checkout e tags

Em **Referências**, crie uma branch ou tag na revisão atual ou use o menu de uma referência como ponto de partida. Os detalhes de um commit em **Histórico** oferecem as mesmas opções de criação.

- **Nova branch** permite entrar na nova branch imediatamente. Para levar alterações locais, crie a branch na revisão atual. O menu das branches locais permite trocar, renomear e excluir uma branch já integrada e fora de uso.
- **Checkout destacado** abre uma revisão sem selecionar uma branch local. Para continuar o trabalho em uma branch, escolha **Criar branch a partir daqui**. A troca para outra revisão exige resolver rascunhos e guardar ou fazer commit das alterações locais. Arquivos ignorados que seriam sobrescritos impedem a troca.
- **Nova tag** aceita uma tag leve, anotada ou assinada. Para anotar ou assinar, configure a identidade local e informe uma mensagem. A assinatura requer uma chave OpenPGP disponível no servidor. O menu da tag permite verificar a assinatura ou excluir a referência local.

### Stash

Em [**Referências → Stash**](stash-celular.png), informe uma mensagem opcional, escolha se deseja incluir arquivos não rastreados e selecione **Guardar alterações**. O stash exige pelo menos um commit e uma lista completa de alterações. Arquivos ignorados permanecem no disco.

Abra uma entrada e clique nos arquivos para comparar a base, o preparo, o disco e os novos arquivos no MadEditor. Escolha **Aplicar e manter**, **Aplicar e remover** ou **Excluir stash**. A opção **Restaurar também a preparação** recupera a separação entre o índice e o disco. Em caso de conflito, a entrada fica guardada. Consulte **Alterações** antes de tentar novamente.

**Criar branch do stash** inicia uma branch na base original da entrada. Para separar parte de uma mudança, guardar uma lista de trabalho, criar um instantâneo ou importar, aplicar e reverter patches, consulte [Prateleiras e patches](prateleiras.md). A linha do tempo local dos instantâneos fica separada do histórico Git.

### Operações e recuperação

Em **Referências → Operações e recuperação** ou nos detalhes de um commit, abra a prévia da operação. O [guia de recuperação](recuperacao.md) explica como recuperar referências pelo reflog, desfazer uma operação compatível, usar reset, reverter ou selecionar commits, reorganizar a sequência, procurar regressões e trabalhar com Gitflow.

## Remotos e sincronização

Abra [**Remotos**](remotos.png) no painel Git. Se a pasta ainda não tem repositório, **Clonar repositório** também aparece na tela inicial. Escolha uma pasta existente e vazia dentro do projeto. O clone cria o remoto `origin`. Se o destino estiver em uma subpasta, informe o caminho relativo ao projeto.

Para [reduzir a transferência inicial](copias.md#reduzir-a-transferência-inicial), limite a profundidade do histórico ou solicite um clone parcial. Você pode ampliar a cópia depois em **Referências → Cópias de trabalho → Diagnóstico**.

Use **+** para cadastrar um remoto e a engrenagem para editar seu nome, definir uma URL de envio diferente ou remover o vínculo. A remoção também apaga as referências locais de acompanhamento desse remoto. **Testar acesso e listar referências** consulta branches e tags no servidor de destino. O teste de leitura não garante permissão de escrita.

| Ação | Resultado |
| --- | --- |
| Buscar | Atualiza as referências do remoto escolhido. Marque a opção de tags se quiser trazê-las também. O índice e os arquivos da branch atual permanecem intactos. |
| Buscar de todos | Percorre os remotos separadamente. Um erro em um deles não desfaz buscas já concluídas. |
| Acompanhar branch remota | Depois da busca, vincula uma branch local ao destino escolhido. Também pode criar a branch local a partir da remota. Use Referências para entrar nela. |
| Revisar referências obsoletas | Consulta novamente o remoto. Mostra as cópias locais de branches que desapareceram. A limpeza exige a confirmação da lista e preserva as branches locais. |
| Integrar | Usa uma revisão já disponível localmente. Consulte a estratégia, os commits exclusivos, os caminhos e os riscos de conflito antes de confirmar. |
| Enviar | Revisa a publicação ou a exclusão de uma branch ou tag. Na primeira publicação, é possível definir o acompanhamento se leitura e envio tiverem o mesmo endereço. |
| Sincronizar | Busca, confere a branch de destino, apresenta a integração e depois o envio. Se os dois lados estiverem iguais, encerra a operação. |

**Busca automática** começa desativada. Escolha um intervalo de 5, 15, 30 ou 60 minutos para o remoto selecionado. O agendamento vale para esta sessão, com a lista de remotos visível e o repositório livre. Trocar de remoto cancela a agenda. A busca automática nunca integra ou envia alterações.

### Integração e envio

Para atualizar a branch atual, escolha **Buscar** e depois **Integrar**. A [prévia de integração](integracao-celular.png) compara a base comum com a revisão de entrada. Um caminho alterado pelos dois lados representa risco de conflito. Clique nele para conferir a diferença no MadEditor. Faça commit ou guarde as alterações locais em stash antes de integrar.

- **Avanço direto** avança a branch sem criar um commit quando o histórico permite. Se houver divergência, a operação para.
- **Merge** preserva as duas linhas de histórico e cria um commit de integração.
- **Rebase** reaplica os commits locais sobre a revisão escolhida. Confira a reescrita antes de confirmar. No editor de conflitos, os lados aparecem como **Destino do rebase** e **Commit reaplicado**.

Em **Enviar**, escolha a origem e o nome de destino. A prévia mostra as revisões, até 100 commits e até 3.000 caminhos. Quando a branch ainda não existe no remoto, a lista corresponde aos arquivos da revisão publicada. Se faltar a base remota para comparação, faça uma busca antes de revisar novamente.

> [!WARNING]
> Para excluir ou reescrever uma referência, digite o destino completo, por exemplo `origin/experimento`. O [serviço de publicação](../../app/Project/Git/Service/GitPublication.php) vincula a confirmação à revisão apresentada e usa [uma condição explícita sobre o valor remoto](https://git-scm.com/docs/git-push#Documentation/git-push.txt---force-with-leaseltrefnamegtltexpectgt). Se o destino mudar, atualize e revise novamente. As proteções do servidor continuam valendo.

**Commit e enviar** grava primeiro o commit local. A publicação tem confirmação própria. Se o envio falhar, o commit continua na branch. Verifique o destino e tente apenas **Enviar**. Após perda de conexão, consulte o remoto para confirmar se a atualização chegou antes de repetir.

### Resolver conflitos

Se a integração parar, abra **Alterações**. Na **Central de conflitos**, selecione o arquivo para abrir a resolução em uma aba do MadEditor. No [celular](conflito-celular.png), alterne os lados na parte superior. No desktop, eles aparecem lado a lado.

![Resolução em três versões e edição do resultado no MadEditor](conflito.png)

1. Compare as versões atual, base comum e entrada. Use as setas para navegar pelos trechos ou alterne para arquivos inteiros.
2. Escolha um lado, ambos os trechos ou linhas selecionadas e edite **Resultado**. Desfazer e refazer atuam nesse texto. **Salvar como** permite guardar uma cópia independente sem concluir a resolução.
3. Escolha **Marcar resolução**, confira a versão final, o modo quando aplicável e confirme. Um resultado textual com marcadores pendentes precisa ser revisto. O resultado confirmado é preparado no índice.
4. Resolva os demais caminhos. **Continuar** retoma a operação. Em rebase, cherry-pick e revert, **Pular commit** descarta o passo atual. **Abortar** tenta voltar ao estado anterior e pode perder as resoluções feitas durante a operação.

Em arquivos binários ou sem edição textual, escolha um lado inteiro ou a exclusão. Se ambos os lados criaram o arquivo, a base pode estar ausente. Em renomeações divergentes, confira cada caminho que o Git apresentar. Em submódulos, a escolha atualiza o ponteiro do projeto pai e preserva os arquivos do filho.

> [!IMPORTANT]
> O MadHive só retoma sequências de rebase que iniciou e cujo estado ainda reconhece. Se o cache for apagado ou o roteiro mudar externamente, conclua ou cancele a sequência no Git de origem.

### Acesso aos destinos

O [transporte Git](../../app/Project/Git/Service/GitTransport.php) aceita outro repositório autorizado dentro do projeto, uma URL HTTPS sem credenciais ou SSH, inclusive `git@host:grupo/projeto.git`. Caminhos da interface são relativos à raiz cadastrada. Use um remoto confiável. Para verificar assinaturas, use os detalhes do commit em **Histórico** ou o menu da tag em **Referências**.

| Configuração do servidor | Uso |
| --- | --- |
| `MH_GIT_HOSTS` | Lista de hosts separados por vírgulas. O padrão inclui `github.com`, `gitlab.com` e `bitbucket.org`. Autorize portas fora do padrão explicitamente como `host:porta`. |
| `MH_GIT_PROFILES` | Pasta absoluta e privada, fora dos projetos e da raiz pública. Cada perfil ocupa `<pasta>/<id da conta>/<host>/`. Se a porta for personalizada, use `<host>_<porta>`. |
| `https.json` | Arquivo do perfil com os campos `username` e `token`. HTTPS permite leitura pública sem esse arquivo. A verificação do certificado permanece ativa. |
| `id_ed25519` e `known_hosts` | Arquivos do perfil SSH. A chave deve funcionar sem interação. Confira a identidade do host antes de cadastrá-la. Não há aceite automático de novas chaves. |

Proteja os arquivos privados com acesso exclusivo à conta de serviço, por exemplo `0600` em sistemas Unix. Mantenha os segredos fora das URLs, do repositório e dos registros. Os perfis de transporte são independentes das chaves OpenPGP de assinatura. Configurações locais que redirecionem o transporte ou executem programas externos podem impedir a conexão.

## Escopo técnico

O comparador externo é opcional e vem desativado. Para habilitá-lo, configure `MH_GIT_DIFF` no servidor com o caminho absoluto de um executável confiável compatível com `diff -u`, fora das pastas dos projetos. **Comparador externo autorizado** atua somente sobre duas versões de texto que o servidor consegue ler. O [adaptador](../../app/Project/Git/Service/GitExternalDiff.php) entrega cópias temporárias com nomes fixos, remove-as ao terminar e apresenta a saída como texto no MadEditor. O limite é de oito segundos e 4 MiB de saída. Não são enviados rascunhos do navegador.

A [API de leitura](../../app/Http/Controllers/ProjectGitController.php) usa a sessão autenticada e a raiz cadastrada. A seleção é sempre relativa ao projeto. A descoberta considera até 1.024 entradas no primeiro nível, sem procurar um repositório pai. O histórico de um repositório bare pode ser consultado sem área de trabalho.

O [serviço Git](../../app/Project/Git/Service/GitReader.php) usa o executável do servidor e requer suporte a `--no-lazy-fetch`. Restringe operações, argumentos, protocolos e configurações com dependências externas. Configurações incompatíveis, metadados redirecionados ou pastas externas ao projeto podem impedir a consulta. Cadastre apenas repositórios de procedência confiável.

A [API de operações](../../app/Http/Controllers/ProjectGitLocalController.php) separa as rotas `git/local` e `git/remote`. Aceita ações predefinidas, serializa as alterações com Arquivos e com as demais cópias de trabalho do repositório e revalida o estado antes de gravar. Uma versão desatualizada retorna 409. A exclusão e a restauração integral também conferem o conteúdo do destino desde a abertura da confirmação. O preparo parcial valida os dois textos de origem. O commit confere a prévia do índice. Repositórios bare permitem consultas e podem servir de destino para outras cópias.

O estado e as listas de arquivos são limitados a 3.000 entradas por consulta e indicam truncamento. Em submódulos, a consulta do projeto pai detecta mudanças da revisão apontada. Selecione o repositório filho para inspecionar seus arquivos. A [leitura das versões](../../app/Project/Git/Service/GitComparison.php) respeita o bloqueio de nomes sensíveis e aceita texto UTF-8 integral até o menor limite entre 2 MiB e a configuração de texto da aplicação. Binários, links, submódulos, arquivos grandes ou outras codificações recebem um aviso em vez de uma comparação textual parcial.

[Pesquisa de interfaces](pesquisa.md) · [Decisões e roteiro de evolução](plano.md)
