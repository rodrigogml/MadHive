# Git no MadHive

Abra **Git** abaixo de **Arquivos do projeto** no painel lateral. No celular, use **Ferramentas → Git**. A ferramenta lê os repositórios da pasta cadastrada no servidor. Funciona sem conta de hospedagem, inclusive em um repositório puramente local.

Clique no nome de um arquivo alterado para comparar as versões em **uma aba do MadEditor**. A remoção aparece acima da adição. O botão de olho abre o arquivo atual em sua própria aba, quando disponível. Fixe o painel para manter a lista ao lado do editor. Se preferir mais espaço, deixe-o sobreposto e ele se recolherá ao abrir a comparação.

![Painel Git fixado e seleção de duas linhas para preparo no MadEditor, com dados de exemplo](mad-editor.png)

No [celular](mad-editor-celular.png), a mesma aba ocupa a área disponível. Ampliar, reduzir ou girar a tela conserva a comparação e o trecho selecionado. A função [comparar dois arquivos ou revisões](../documentos/mad-editor.md#comparar-dois-arquivos-ou-revisões) é compartilhada com Arquivos do projeto.

> [!NOTE]
> As operações são locais ao repositório do servidor. **Atualizar estado local** relê o repositório. Criar um commit ou uma tag não envia nada ao provedor. Fetch, pull, push e integração de conflitos estão previstos na [fase 3](plano.md#fases-e-critérios-de-aceite).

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

- **Histórico** apresenta commits em páginas de 50. Filtre por mensagem, autor ou caminho. Selecione o commit para consultar os arquivos alterados ou navegar pela árvore completa daquela revisão. Em commits de merge, escolha o pai que servirá de base. O primeiro commit é comparado com o vazio.
- **↑ A enviar** mostra commits locais ausentes da referência de envio conhecida. **↓ A receber** mostra commits da referência acompanhada ausentes do histórico local. Em um fork, as duas referências podem ser diferentes. Se o painel não puder calcular uma direção, não infere zero.
- **Referências** reúne branches e tags. Em **Comparar versões**, escolha a base e o destino, incluindo o disco, um commit, uma branch ou uma tag. Clique em **Listar diferenças** e selecione o caminho para abrir o MadEditor. A comparação entre pontas mostra a diferença final. Um arquivo alterado e depois revertido pode aparecer nos commits e desaparecer dessa lista.

> [!IMPORTANT]
> A referência remota usada na comparação é a última cópia conhecida no servidor. O MadHive não consulta o provedor para confirmar o estado atual. Se a data da última busca não estiver disponível, o painel informa essa limitação.

### Branches, checkout e tags

Em **Referências**, crie uma branch ou tag na revisão atual ou use o menu de uma referência como ponto de partida. Os detalhes de um commit em **Histórico** oferecem as mesmas opções de criação.

- **Nova branch** permite entrar na nova branch imediatamente. Para levar alterações locais, crie a branch na revisão atual. O menu das branches locais permite trocar, renomear e excluir uma branch já integrada e fora de uso.
- **Checkout destacado** abre uma revisão sem selecionar uma branch local. Para continuar o trabalho em uma branch, escolha **Criar branch a partir daqui**. A troca para outra revisão exige resolver rascunhos e guardar ou fazer commit das alterações locais. Arquivos ignorados que seriam sobrescritos impedem a troca.
- **Nova tag** aceita uma tag leve, anotada ou assinada. Para anotar ou assinar, configure a identidade local e informe uma mensagem. A assinatura requer uma chave OpenPGP disponível no servidor. O menu da tag permite verificar a assinatura ou excluir a referência local.

### Stash

Em [**Referências → Stash**](stash-celular.png), informe uma mensagem opcional, escolha se deseja incluir arquivos não rastreados e selecione **Guardar alterações**. O stash exige pelo menos um commit e uma lista completa de alterações. Arquivos ignorados permanecem no disco.

Abra uma entrada e clique nos arquivos para comparar a base, o preparo, o disco e os novos arquivos no MadEditor. Escolha **Aplicar e manter**, **Aplicar e remover** ou **Excluir stash**. A opção **Restaurar também a preparação** recupera a separação entre o índice e o disco. Em caso de conflito, a entrada fica guardada. Consulte **Alterações** antes de tentar novamente.

## Escopo técnico

A [API de leitura](../../app/Http/Controllers/ProjectGitController.php) usa a sessão autenticada e a raiz cadastrada. A seleção é sempre relativa ao projeto. A descoberta considera até 1.024 entradas no primeiro nível, sem procurar um repositório pai. O histórico de um repositório bare pode ser consultado sem área de trabalho.

O [serviço Git](../../app/Project/Git/Service/GitReader.php) usa o executável do servidor e requer suporte a `--no-lazy-fetch`. Restringe operações, argumentos, protocolos e configurações com dependências externas. Configurações incompatíveis, metadados redirecionados ou pastas externas ao projeto podem impedir a consulta. Cadastre apenas repositórios de procedência confiável.

A [API de operações locais](../../app/Http/Controllers/ProjectGitLocalController.php) aceita ações predefinidas, serializa as alterações com Arquivos e com as demais cópias de trabalho do repositório e revalida o estado antes de gravar. Uma versão desatualizada retorna 409. A exclusão e a restauração integral também conferem o conteúdo do destino desde a abertura da confirmação. O preparo parcial valida os dois textos de origem. O commit confere a prévia do índice. Repositórios bare permitem apenas consultas.

O estado e as listas de arquivos são limitados a 3.000 entradas por consulta e indicam truncamento. Em submódulos, a consulta do projeto pai detecta mudanças da revisão apontada. Selecione o repositório filho para inspecionar seus arquivos. A [leitura das versões](../../app/Project/Git/Service/GitComparison.php) respeita o bloqueio de nomes sensíveis e aceita texto UTF-8 integral até o menor limite entre 2 MiB e a configuração de texto da aplicação. Binários, links, submódulos, arquivos grandes ou outras codificações recebem um aviso em vez de uma comparação textual parcial.

[Pesquisa de interfaces](pesquisa.md) · [Decisões e roteiro de evolução](plano.md)
