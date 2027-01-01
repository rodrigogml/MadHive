# Git no MadHive

Abra **Git** abaixo de **Arquivos do projeto** no painel lateral. No celular, use **Ferramentas → Git**. A ferramenta lê os repositórios da pasta cadastrada no servidor. Funciona sem conta de hospedagem, inclusive em um repositório puramente local.

Clique no nome de um arquivo alterado para comparar as versões em **uma aba do MadEditor**. A remoção aparece acima da adição. O botão de olho abre o arquivo atual em sua própria aba, quando disponível. Fixe o painel para manter a lista ao lado do editor. Se preferir mais espaço, deixe-o sobreposto e ele se recolherá ao abrir a comparação.

![Painel Git fixado e comparação unificada no MadEditor, com dados de exemplo](mad-editor.png)

No [celular](mad-editor-celular.png), a mesma aba ocupa a área disponível. Ampliar, reduzir ou girar a tela conserva a comparação e o trecho selecionado. A função [comparar dois arquivos ou revisões](../documentos/mad-editor.md#comparar-dois-arquivos-ou-revisões) é compartilhada com Arquivos do projeto.

> [!NOTE]
> Esta etapa é de leitura. **Atualizar estado local** relê o repositório sem fazer fetch. Preparar, alterar branches, criar commits e sincronizar com o remoto ficam para as próximas [fases](plano.md#fases-e-critérios-de-aceite).

## Alterações

A ferramenta procura repositórios na pasta do projeto e nas subpastas imediatas. Se houver mais de um, use o seletor. Para uma pasta mais profunda, escolha **Informar caminho do repositório** e digite, por exemplo, `servicos/loja`. A seleção fica guardada por projeto neste navegador.

Filtre por caminho ou alterne entre lista e árvore. Use o menu do arquivo para consultar o histórico, copiar o caminho ou escolher outra comparação disponível.

| Grupo | Base | Outra versão |
| --- | --- | --- |
| Preparados | Último commit, ou vazio antes do primeiro | Índice que alimenta o próximo commit normal |
| No disco | Índice | Arquivo salvo no servidor |
| Não rastreados e ignorados | Sem arquivo | Conteúdo existente no disco. Os ignorados são opcionais |
| Rascunhos | Disco no momento da consulta | Texto ainda não salvo do MadEditor |
| Conflitos | Nosso lado | Outro lado. No menu é possível consultar a base comum quando disponível |

Um arquivo parcialmente preparado aparece em dois grupos e conta uma vez no indicador Git. O ponto vermelho sinaliza a edição ainda não salva. Um rascunho isolado não aumenta a contagem do Git. Nenhum rascunho é enviado ao servidor para calcular a diferença.

A comparação é uma leitura pontual. Se o arquivo mudar depois, consulte o estado novamente e abra o mesmo par para atualizar a aba. A aba editável e seu histórico continuam independentes.

## Histórico e referências

- **Histórico** apresenta commits em páginas de 50. Filtre por mensagem, autor ou caminho. Selecione o commit para consultar os arquivos alterados ou navegar pela árvore completa daquela revisão. Em commits de merge, escolha o pai que servirá de base. O primeiro commit é comparado com o vazio.
- **↑ A enviar** mostra commits locais ausentes da referência de envio conhecida. **↓ A receber** mostra commits da referência acompanhada ausentes do histórico local. Em um fork, as duas referências podem ser diferentes. Se o painel não puder calcular uma direção, não infere zero.
- **Referências** reúne branches e tags. Em **Comparar versões**, escolha a base e o destino, incluindo o disco, um commit, uma branch ou uma tag. Clique em **Listar diferenças** e selecione o caminho para abrir o MadEditor. A comparação entre pontas mostra a diferença final. Um arquivo alterado e depois revertido pode aparecer nos commits e desaparecer dessa lista.

> [!IMPORTANT]
> A referência remota usada na comparação é a última cópia conhecida no servidor. O MadHive não consulta o provedor para confirmar o estado atual. Se a data da última busca não estiver disponível, o painel informa essa limitação.

## Escopo técnico

A [API de leitura](../../app/Http/Controllers/ProjectGitController.php) usa a sessão autenticada e a raiz cadastrada. A seleção é sempre relativa ao projeto. A descoberta considera até 1.024 entradas no primeiro nível, sem procurar um repositório pai. O histórico de um repositório bare pode ser consultado sem área de trabalho.

O [serviço Git](../../app/Project/Git/Service/GitReader.php) usa o executável do servidor e requer suporte a `--no-lazy-fetch`. Restringe operações, argumentos, protocolos e configurações com dependências externas. Configurações incompatíveis, metadados redirecionados ou pastas externas ao projeto podem impedir a consulta. Cadastre apenas repositórios de procedência confiável.

O estado e as listas de arquivos são limitados a 3.000 entradas por consulta e indicam truncamento. Em submódulos, a consulta do projeto pai detecta mudanças da revisão apontada. Selecione o repositório filho para inspecionar seus arquivos. A [leitura das versões](../../app/Project/Git/Service/GitComparison.php) respeita o bloqueio de nomes sensíveis e aceita texto UTF-8 integral até o menor limite entre 2 MiB e a configuração de texto da aplicação. Binários, links, submódulos, arquivos grandes ou outras codificações recebem um aviso em vez de uma comparação textual parcial.

[Pesquisa de interfaces](pesquisa.md) · [Decisões e roteiro de evolução](plano.md)
