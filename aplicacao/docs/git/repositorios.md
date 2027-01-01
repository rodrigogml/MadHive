# Repositórios do projeto

Abra **Git → Repositórios do projeto**, ao lado da pasta no cabeçalho. A lista mostra a raiz ativa, as raízes descobertas na pasta do projeto e nas subpastas imediatas, os favoritos e os submódulos identificados durante a leitura. Use **Incluir raiz** com o caminho de uma cópia mais profunda. Clique no nome para trabalhar nessa cópia nas guias habituais do Git.

![Repositório com dependência, revisões e ações do submódulo no tema escuro](repositorios.png)

O painel lê até duas raízes simultaneamente, em grupos de 24. **Ler mais raízes** avança a consulta. Uma falha permite tentar de novo apenas naquela raiz. A busca inclui caminho da raiz, branch, revisão, nome de autoria local e os primeiros 50 caminhos alterados exibidos nos detalhes. A contagem de alterações acompanha o limite de 3.000 caminhos da guia Alterações. O sinal `+` indica um resultado parcial.

As setas mostram quantos commits há para enviar e integrar segundo as referências disponíveis localmente. A lista não consulta a rede. Use uma busca no remoto para atualizar os números.

## Favoritos e identidade

A estrela coloca uma raiz no início da lista. A estrela junto ao filtro mostra somente favoritos. Em **Perfis de autoria**, salve o nome e o e-mail para uso posterior. A aplicação guarda até 100 favoritos e 20 perfis cifrados por conta e projeto. Um conflito com alterações de outra sessão exige recarregar as preferências.

Para usar o perfil, marque uma ou mais raízes e selecione **Lote → Aplicar perfil de autoria**. Confira os valores atuais antes de confirmar. A operação define `user.name` e `user.email` na configuração local do repositório, compartilhada com as pastas de trabalho vinculadas. Os commits anteriores permanecem intactos. As credenciais dos remotos são administradas separadamente.

## Lotes e retomada

1. Marque explicitamente as cópias de trabalho desejadas. O filtro mantém a seleção, inclusive nas raízes ocultas. A tela do lote lista todos os destinos.
2. Escolha a operação. **Buscar dos remotos** atualiza referências sem integrar mudanças. **Publicar branches ativas** envia cada branch ao destino de mesmo nome, sem excluir referências ou reescrever histórico. Confira o remoto de cada raiz.
3. Use **Revisar lote**. A publicação consulta os destinos e apresenta revisões, dependências, até 100 commits recentes e os caminhos da diferença. Uma raiz já publicada aparece como concluída. Se faltar uma referência ou houver divergência, corrija a situação pela guia **Remotos**.
4. Use **Confirmar lote**. O servidor confere a versão de cada cópia na hora de gravar. Uma falha bloqueia os pais dependentes e mantém as demais raízes independentes em execução.

> [!IMPORTANT]
> Cada operação vale para uma raiz. O sistema mantém os envios bem-sucedidos mesmo diante de uma falha posterior. **Retomar pendentes** refaz a prévia das pendências. Confira novamente as revisões e confirme o lote.

![Falha no filho e bloqueio do pai até a retomada do lote no celular](lote-celular.png)

Ao voltar ao painel na mesma aba do navegador, **Retomar lote** recupera a última operação pendente, os caminhos e os nomes dos remotos. A retomada não armazena credenciais, identidade, prévias nem autorizações. Se o armazenamento de sessão estiver bloqueado, a retomada fica disponível enquanto o painel permanecer aberto. **Esquecer lote** descarta o lembrete, preservando o que já foi executado.

## Submódulos

Expanda a raiz pai para ver a URL autorizada e comparar a revisão gravada no commit, a preparada no índice e a aberta na cópia filha. Um gitlink é a referência à revisão do filho que acompanha o commit do pai.

- **Inicializar submódulo** usa a declaração versionada em `.gitmodules`. Confira a URL e a revisão antes de confirmar. A cópia usa uma pasta vazia do projeto e abre a revisão em HEAD destacado. Se a pasta final faltar, a pasta superior precisa existir. Uma falha após o clone preserva o conteúdo obtido para inspeção.
- **Abrir submódulo** seleciona a raiz filha no Git. **Abrir revisão gravada** troca uma cópia limpa para o commit exigido pelo pai, sem forçar checkout. O MadEditor protege rascunhos antes de operações que alteram arquivos.
- **Preparar revisão atual** atualiza apenas o gitlink no índice do pai. Faça commit das alterações no filho primeiro. Em seguida, confira a preparação e faça o commit no pai.

No lote de publicação, um filho selecionado precede o pai. O sistema nunca inclui uma raiz adicional na seleção. Antes de enviar o pai, o servidor exige que o endereço declarado corresponda a um remoto autorizado da cópia filha e comprova que a revisão está em uma branch anunciada por esse remoto. Caso o servidor anuncie uma ponta desconhecida, busque as referências do filho e repita a conferência. A verificação também vale para dependências fora do lote.

> [!NOTE]
> URLs relativas usam a origem do pai para inicialização e o destino de envio para publicação, inclusive em um fork. O transporte segue as [regras de remotos do painel](index.md). A gestão conjunta admite até 100 submódulos diretos por raiz. A prévia não libera um envio se o servidor não conseguir ler toda a lista de dependências.
