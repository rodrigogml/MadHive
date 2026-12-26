# Calculadora de descontos

> [!NOTE]
> Exemplo fictício de Briefing completo para a primeira entrega.

## Objetivo e público

Três vendedores de uma loja calculam descontos à mão e às vezes informam preços incorretos. A calculadora deve permitir que eles obtenham o preço final a partir do preço em reais e do percentual de desconto. A dona da loja decide o escopo e aprova a entrega.

## O que precisa estar na primeira entrega

As duas versões chegam juntas. Tanto na janela do Windows 11 quanto no terminal Linux, os vendedores poderão digitar os valores, calcular, corrigir uma entrada e repetir a operação sem reiniciar o programa. As duas interfaces usarão a mesma regra de cálculo percentual.

Os vendedores poderão usar qualquer versão em turnos. A calculadora abrirá sem contas, senha ou verificação da identidade pela sessão do sistema operacional. Funcionará localmente, sem internet, histórico de cálculos ou troca de dados com outros sistemas.

Os textos serão em português do Brasil e os preços usarão vírgula decimal. Esta entrega dispensa suporte a traduções e à escrita da direita para a esquerda.

## Janela do Windows 11

O formulário terá campos para preço e desconto, ícones nas ações e nenhum logotipo. Se for necessário reduzir o escopo, os ícones poderão ficar para depois. A entrega das duas interfaces tem prioridade.

- **Tema.** A janela abrirá no tema claro no primeiro uso e permitirá alternar entre claro e escuro.
- **Texto.** A janela seguirá o tamanho de texto do sistema operacional, sem seletor próprio.
- **Espaçamento.** A opção inicial será compacta por causa dos monitores pequenos do balcão. A pessoa poderá mudar para a opção confortável.

## Terminal Linux

O vendedor usará menus com o título “Descontos” em texto simples. A primeira entrega dispensa desenhos com caracteres e execução do cálculo por argumentos de linha de comando.

- As setas movem a seleção, `>` indica a opção ativa e Enter confirma.
- Esc volta ao menu anterior. No menu principal, Esc pede confirmação de saída. Cancelar mantém a opção selecionada.
- O terminal usará UTF-8 para os acentos. A palavra `ERRO` identificará falhas mesmo sem cores. O foco permanecerá no campo inválido.

## Como conferir o resultado

Executar a mesma sequência nas duas versões.

| Ação | Resultado esperado |
| --- | --- |
| Informar R$ 100,00 e desconto de 10% | Mostrar R$ 90,00. |
| Substituir o percentual por `abc` | Retirar o resultado anterior e preservar R$ 100,00 para que o vendedor corrija apenas o percentual. |
| Corrigir o desconto para 20% | Mostrar R$ 80,00 sem reiniciar a calculadora. |

## Planejamento e evolução

O produto começa do zero. A tecnologia de implementação será escolhida no planejamento. Não há prazo, orçamento ou equipe fixados. A especificação detalhará os limites de entrada e o arredondamento.

A loja poderá avaliar o desconto em valor fixo nos próximos seis meses. A primeira entrega calcula apenas descontos percentuais.
