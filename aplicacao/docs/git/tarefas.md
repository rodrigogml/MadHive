# Tarefas e pilhas

[Git no MadHive](index.md) · [Planejamento](plano.md) · [Prateleiras e patches](prateleiras.md)

Em **Git → Referências → Tarefas e pilhas**, use **Tarefas** para separar mudanças antes dos commits e **Pilhas** para indicar de qual branch cada trabalho depende. As duas visões consideram a raiz escolhida no painel.

## Fazer dois commits no mesmo arquivo

1. Na branch de trabalho, crie uma tarefa para cada assunto, por exemplo **Prazo de entrega** e **Taxa de frete**. Os trechos vêm da diferença entre HEAD e o disco, inclusive arquivos novos. Salve os rascunhos do MadEditor para que apareçam aqui.
2. Em **Sem tarefa**, compare pelo ícone ao lado de cada trecho. O MadEditor mostra as linhas e o contexto desse trecho. Marque a seleção, escolha o destino e use **Mover trechos**. Cada trecho pertence a uma única tarefa. Para liberar a seleção, escolha **Sem tarefa** como destino.
3. Na primeira tarefa, abra **Prévia do índice**. Confira os caminhos já preparados e os que entrarão no próximo commit. Verifique cada diferença pelo ícone do trecho.
4. Confirme **Preparar só esta tarefa**. Os arquivos no disco mantêm os dois trabalhos. **Revisar e criar commit** abre **Alterações**, onde é possível conferir o índice real e escrever a mensagem. Depois do commit, volte a **Tarefas** e prepare o segundo assunto.
5. Para desfazer a montagem antes do commit, escolha **Desfazer preparo → Restaurar índice**. A cópia anterior só pode ser restaurada na mesma pasta, com a mesma branch, HEAD e índice resultante. Uma edição posterior no disco continua intacta.

![Dois trechos de cálculo em tarefas independentes e um trecho de documentação livre](tarefas.png)

> [!IMPORTANT]
> A tarefa guarda os vínculos com os trechos atuais. Alterar o conteúdo ou o contexto de um trecho pode devolvê-lo a **Sem tarefa**. Para conservar o texto em si, guarde uma [prateleira](prateleiras.md). Excluir uma tarefa libera seus trechos e preserva os arquivos e o índice.

O ícone de pasta de uma tarefa abre a criação de uma worktree com o nome da tarefa como motivo da reserva. A nova pasta parte da revisão escolhida. Mudanças ainda sem commit continuam na pasta de origem.

## Atualizar uma pilha

1. Em **Pilhas**, escolha uma filha local, selecione sua mãe e use **Vincular branches**. Para expandir a árvore, use **Adicionar dependência**. Cada filha tem uma mãe. O painel impede ciclos e indica quantos commits existem apenas na filha (↑) e apenas na mãe (↓).
2. Atualize a partir da raiz. Para a sequência `main → frete → frete/total`, abra primeiro `frete`. **Comparar** põe a mãe e a filha em Referências. **Revisar atualização** lista os commits da filha a reaplicar, os caminhos recebidos da mãe e os alterados nos dois lados. Selecione um arquivo para compará-lo no MadEditor.
3. Confira se algum commit a reescrever já consta nas referências remotas locais. Digite o nome da filha e confirme **Atualizar a partir da mãe**. O rebase afeta a filha aberta. Em caso de conflito, resolva o commit atual em **Alterações** e continue ou aborte a operação.
4. Após concluir, abra `frete/total` e repita a revisão. O MadHive registra a base do vínculo para evitar reaplicar os commits da mãe depois que ela mesma passou por rebase. Cada atualização exige confirmação própria.
5. **Retirar da pilha** remove somente a dependência da branch com sua mãe. Seus commits, sua referência e os vínculos com suas próprias filhas permanecem.

![Árvore com uma filha atual, uma mãe e a raiz no celular](pilha-celular.png)

> [!WARNING]
> Uma atualização por rebase pode reescrever commits já compartilhados. O aviso de publicação usa apenas referências remotas conhecidas. Atualize as referências e coordene com a equipe antes de reescrever uma branch compartilhada. A operação sobre a pilha é local.

## Contrato de segurança e limites

- A organização é privada por conta e projeto. As tarefas pertencem à branch de uma pasta, a árvore pertence ao repositório comum e a cópia do índice pertence à pasta de trabalho. Os registros ficam cifrados no armazenamento privado do MadHive.
- Uma tarefa exige branch com commit e sem operação em curso. O painel aceita até 50 tarefas por branch e considera até 50 caminhos por consulta, textos UTF-8 de até 2 MiB no disco, 32 MiB de leitura e um patch de até 1 MiB ou 2.000 trechos. Se a consulta parcial ocultar trechos da tarefa, a montagem fica bloqueada até você reduzir o conjunto. Confira binários, renomeações, modos especiais e caminhos protegidos em **Alterações**.
- A prévia testa o patch sobre HEAD em índice temporário. A confirmação reconstrói a seleção no servidor, confere sua versão sob o bloqueio do Git e guarda uma cópia exata do índice anterior antes da troca. O índice precisa ser completo e de até 8 MiB. Se houver uma versão preparada diferente do disco, preserve-a antes de montar a tarefa. Arquivos LFS exigem o preparo próprio do ponteiro.
- A árvore admite até 30 vínculos por repositório. A atualização exige pasta limpa, base comum única e uma sequência linear de até 100 commits a reaplicar. É possível desfazer um vínculo com uma branch que saiu do repositório.
