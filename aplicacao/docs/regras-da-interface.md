# Regras da interface

## 1. Prefira botões habilitados e explique o resultado

Mantenha o botão disponível quando fizer sentido tentar a ação. Ao acioná-lo, valide o estado atual. Se a operação não puder prosseguir, explique o motivo em linguagem direta e indique como resolver, quando houver algo a fazer. Use um diálogo ou um [aviso flutuante](aparencia.md#carregamento-avisos-e-ações), preservando a disposição do painel.

| Situação | Resposta esperada | Exemplo no [Executor](configuracoes.md#executor) |
| --- | --- | --- |
| A operação precisa de uma verificação | Consulte ao clicar e explique o resultado. | **Atualizar versão** informa em um diálogo que a instalação já está em dia. |
| Falta uma informação | Diga o que falta e permita corrigir. | **Usar executável** pede a seleção ou o caminho quando o campo está vazio. |
| A escolha já está aplicada | Conclua sem repetir a operação e sem exigir nova confirmação. | **Usar executável** fecha o diálogo se o mesmo caminho já está selecionado. |
| A ação perdeu a finalidade | Oculte a ação até que volte a fazer sentido. | **Instalar cópia do MadHive** desaparece enquanto existir uma cópia. |
| A operação já começou | Evite envios duplicados enquanto durar o processamento e mostre o andamento. | Durante a instalação, o próprio diálogo indica a etapa atual. |

> [!IMPORTANT]
> A aparência de um botão e a disponibilidade de uma ação são decisões da interface. O servidor revalida as condições antes de executar a operação, inclusive quando a confirmação chega depois de uma mudança de estado.

## 2. Reserve a barra de ações para os comandos

Mantenha os campos e seus rótulos no painel a que pertencem. No Executor, o tempo limite fica no fim dos padrões de conversa. O rodapé reúne apenas as ações da janela, alinhadas à direita.

Ícones de ações equivalentes usam o mesmo token de cor. Na linha **Versão disponível**, consultar e atualizar a instalação seguem o mesmo tratamento visual em ambos os temas.

## 3. Aproveite a largura da janela

O conteúdo de uma janela de configuração acompanha toda a largura disponível, mantendo os espaçamentos do tema. Evite limitar a página a uma coluna de largura fixa em monitores grandes. [Projetos em 4K](configuracoes/projetos-4k.png) mostra o catálogo lateral e o editor ocupando o espaço restante. Diálogos continuam dimensionados para a tarefa.

## 4. Identifique versões com um v minúsculo

Exiba o prefixo junto ao número em fichas, avisos, dicas e diálogos. Por exemplo, **Repertório v0.2** e **Esquema v0.1**. Preserve os valores originais nos arquivos, nos trechos de JSON exibidos em **Origem**, nas chamadas à API e na comparação de versões. Nomes de modelos e identificadores mantêm a grafia original.
