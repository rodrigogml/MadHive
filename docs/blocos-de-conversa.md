# Interfaces dos especialistas na conversa

O especialista escolhe como apresentar uma pergunta. O MadHive exibe os controles, preserva o rascunho e entrega a resposta ao autor da pergunta. Esse acordo vale tanto para um componente corporativo quanto para uma interface criada para uma única conversa.

> [!NOTE]
> O fundador definiu a prioridade do catálogo e a possibilidade de formulários HTML sob demanda com cálculos e prévias interativas. A estrutura, o mecanismo de execução, os limites e o tratamento do envio abaixo são propostas para o piloto. O [protótipo atual](../prototipos/docs/index.md#anatomia-das-mensagens) simula interações com componentes conhecidos.

Os trechos desta página ilustram o conteúdo dos componentes. Os blocos pertencem à apresentação de um pedido ao criador. O [contrato do trabalho BigHeads](conversas/bigheads.md) rege a execução e a retomada. O [contrato experimental de mensagens](conversas/contrato.md) descreve os registros internos do MadHive.

## Como o especialista escolhe a interface

1. **Consultar por finalidade.** O Discovery procura, por exemplo, “escolher uma entre duas opções”. Se os nomes bastam, usa uma escolha simples. Se precisa de uma justificativa, acrescenta um comentário ao mesmo envio.
2. **Combinar o que já existe.** Pode apresentar a referência do cartão, uma tabela de preços e uma escolha, na mesma mensagem. O especialista passa os dados. O chat adapta apresentação, foco e espaçamento à largura disponível.
3. **Descrever uma composição inédita.** Se a posição dos valores muda a decisão, o Discovery pode transformar cada prévia do resultado da calculadora em uma opção selecionável. Um bloco HTML resolve esse caso enquanto o catálogo ainda não oferece essa composição.

Uma regra simples para as instruções dos especialistas é usar a menor interface que ajude o usuário a decidir. Se a pergunta se resolve em uma frase, basta texto. Se há várias decisões independentes, separar por assunto. Reservar o HTML para casos em que ver ou manipular o exemplo mude a compreensão da pergunta.

O [cartão](repertorios/cartoes.md) descreve a decisão a investigar. O [template de entrevista](repertorios/fatos-e-templates.md) sugere respostas. O bloco apresenta a pergunta naquela conversa. O mesmo cartão pode ser discutido por texto, escolha simples ou comparação visual. Só a definição de produto acordada com o usuário segue para o artefato, em linguagem autônoma.

## Catálogo inicial

Proponho uma seção de **interações de conversa** no catálogo de [produtos internos](produtos-internos.md). Um componente de um sistema de cliente só entra nessa seção quando possuir uma versão própria para o espaço e as permissões do chat.

- **Índice de consulta** em `definitions/chat/catalog.json`, gerado das fichas publicadas. Cada entrada expõe identificador, versão, finalidade, termos de busca e localização da ficha. O especialista recebe os resultados pertinentes e carrega só as fichas necessárias.
- **Ficha mantida junto ao componente** pela equipe do produto interno. Define quando usar, parâmetros aceitos, formato da resposta, exemplo, apresentação em espaço estreito, acessibilidade e alternativa em texto. A equipe testa a implementação e publica versões. O cliente conhece os componentes instalados. O modelo não escolhe um caminho de arquivo ou endereço para carregar código.

Exemplo do que o Discovery receberia em uma consulta ao índice, antes de pedir a ficha da versão escolhida.

```json
{
  "id": "choice",
  "version": 1,
  "purpose": "Escolher uma opção entre alternativas curtas e exclusivas.",
  "keywords": ["seleção única", "preferência", "alternativas"],
  "manifest": "chat/choice/v1"
}
```

O primeiro conjunto pode acompanhar as situações que o [ensaio visual](conversas.md#anatomia-em-avaliação) já cobre.

| Finalidade | Exemplos | O que pode voltar pela conversa |
| --- | --- | --- |
| Apresentar contexto | Texto, referência a cartão, tabela, HTML de leitura | Nenhuma resposta obrigatória |
| Coletar informação | Escolha única, múltipla, campos curtos, formulário HTML | Valores identificados e comentário opcional |
| Experimentar | Cálculos, controles deslizantes, prévias de apresentação | Apenas as escolhas indicadas no resumo da resposta, se houver envio |
| Decidir sobre proposta registrada | Aceitar, recusar, solicitar ajustes | Ação específica da proposta, disponibilizada pelo MadHive conforme o estado e as permissões |

Se a comparação de prévias se repetir, o especialista sinaliza o exemplo à equipe da biblioteca. A equipe pode publicar uma escolha com prévias, testar o comportamento em telas estreitas e disponibilizá-la para os demais especialistas. A ocorrência original continua legível com o conteúdo que o usuário viu. Esse reaproveitamento dispensa cadastrar um componente a cada pergunta nova.

## Uma pergunta por dois caminhos

Para a calculadora, o Discovery pergunta **Como destacar o desconto no resultado?**. A pergunta em texto acompanha o bloco e basta para responder se a parte visual falhar.

### Escolha do catálogo

```json
{
  "id": "b1",
  "type": "choice",
  "version": 1,
  "groupId": "g1",
  "prompt": "Como destacar o desconto no resultado?",
  "name": "formato",
  "options": [
    { "value": "detalhado", "label": "Detalhar preço, desconto e total" },
    { "value": "compacto", "label": "Riscar o preço original ao lado do total" }
  ]
}
```

### Formulário sob demanda

Aqui o especialista envia o conteúdo de um bloco `html-form`. O MadHive oferece um pequeno vocabulário de apresentação, como `data-layout="comparison"`, e resolve as colunas, o tema e o contraste. O HTML sem formulário pode usar um bloco de leitura.

```html
<form>
  <fieldset data-layout="comparison">
    <legend>Como destacar o desconto no resultado?</legend>
    <label>
      <input type="radio" name="formato" value="detalhado">
      <strong>Detalhado</strong>
      <span>Preço R$ 200,00</span>
      <span>Desconto R$ 30,00</span>
      <strong>Total R$ 170,00</strong>
    </label>
    <label>
      <input type="radio" name="formato" value="compacto">
      <strong>Compacto</strong>
      <del>R$ 200,00</del>
      <strong>R$ 170,00</strong>
    </label>
  </fieldset>
  <button type="submit">Enviar</button>
</form>
```

Os nomes e as opções dos campos já descrevem os valores esperados. No contrato 0.1, o bloco HTML usa o mesmo `id`, `groupId` e `prompt` da alternativa do catálogo, acrescenta uma descrição em `fallback` e declara `behavior.answerFields` como `["formato"]`. O MadHive extrai os tipos e opções ao aceitar o bloco e guarda a representação aprovada com a pergunta. Assim o especialista evita escrever em paralelo um segundo esquema de campos. Opções de rádio com o mesmo nome produzem um único valor. Uma seleção múltipla produz uma lista. Campos ambíguos ou com valores repetidos na mesma escolha exigem outra apresentação.

## Lógica local do bloco

O Discovery pergunta **Qual tamanho de texto e espaçamento deixam o resultado mais legível?** A calculadora de descontos serve de amostra. O usuário testa preços e percentuais, observa o total e ajusta dois controles deslizantes. Cada mudança atualiza a prévia no próprio bloco, sem chamar um especialista, consumir tokens ou gerar uma mensagem. O tamanho do texto da conversa permanece igual.

O mesmo formulário pode ter uma seção opcional de comportamento. Os controles declaram nomes, tipos, intervalos e passos. O especialista escreve pequenas expressões que leem esses campos e produzem valores para saídas conhecidas. O MadHive controla os eventos, a formatação, os limites e o envio. Um componente do catálogo pode oferecer esse comportamento pronto.

Exemplo ilustrativo dos vínculos de uma prévia, com preço em centavos e percentual inteiro de 0 a 100. A função de arredondamento do exemplo trata meio centavo de desconto para cima. Trata-se de uma convenção da simulação.

```json
{
  "behavior": {
    "script": {
      "totalCentavos": "precoCentavos - round(precoCentavos * descontoPct / 100)",
      "preview.fontSizePx": "fontePx",
      "preview.rowGapPx": "espacamentoPx"
    },
    "answerFields": ["fontePx", "espacamentoPx"]
  }
}
```

Os nomes à esquerda identificam saídas publicadas pelo componente. A prévia aceita apenas propriedades locais, como tamanho da fonte de 14 a 22 px e distância entre linhas de 4 a 24 px. O MadHive vincula cada valor ao destino previsto, sem interpretar seletores ou caminhos arbitrários. Uma regra condicional também poderia exibir um exemplo de escrita da direita para a esquerda ao selecionar árabe.

### O que o especialista recebe

O resumo visível informa quais valores vão entrar na resposta. No exemplo, testar R$ 200,00 com 15% de desconto mostra R$ 170,00. Ao enviar, o bloco contribui com `{"fontePx":16,"espacamentoPx":12}`. O preço, o desconto, o total e a sequência de movimentos ficam fora da conversa. Se a pergunta for sobre o cálculo, o especialista pode pedir os valores de entrada no lugar das preferências visuais. Uma ferramenta apenas para experimentar pode omitir o envio.

O rascunho conserva os testes ao pausar ou redimensionar. Depois do envio, o histórico mostra as escolhas confirmadas. Reabrir a mensagem não executa novamente a lógica para reconstruir a resposta.

### Como limitar a execução

- **Expressões do especialista.** Começar com operações aritméticas, comparações, condicionais e funções conhecidas. Validar nomes, tipos e custo antes de exibir. Avaliar somente os campos do próprio bloco, sem laços, referências circulares, acesso à rede, armazenamento, documentos, outros blocos ou ações da conversa. A [Common Expression Language](https://cel.dev/overview/cel-overview) é uma referência a avaliar. A sintaxe do exemplo é ilustrativa.
- **Implementação do MadHive.** O código revisado dos componentes aplica o resultado. Manter o código gerado fora do JavaScript da página e evitar `eval` e manipuladores embutidos, conforme as [orientações da OWASP sobre o DOM](https://cheatsheetseries.owasp.org/cheatsheets/DOM_based_XSS_Prevention_Cheat_Sheet.html). Se uma interação recorrente exigir lógica além das expressões, a equipe pode publicar um componente próprio.
- **Falhas.** Com valor incompleto, divisão por zero ou resultado inválido, suspender a saída afetada e indicar o motivo. Para uma regra incompatível ou acima do limite, manter a pergunta e a resposta por texto. Preservar os demais campos e o rascunho. Nenhuma expressão pode acionar o envio.
- **Conferência.** O serviço valida os campos de resposta pela definição registrada, inclusive intervalo e passo. Quando o resultado for relevante para uma decisão, recalculá-lo a partir das entradas validadas antes de usá-lo.

No piloto, testar os extremos de desconto, os dois controles pelo teclado, a maior fonte com o maior espaçamento em um painel de 300 px e dois blocos com os mesmos nomes de campo. Confirmar que uma centena de mudanças locais seguida de um envio gera uma única resposta e preserva o rascunho do outro bloco.

## Um único caminho de resposta

1. **Publicar.** O serviço registra conversa, autor, mensagem, revisão, blocos e quais blocos se respondem juntos. A identificação da origem fica fora do HTML. A interface mostra o destinatário antes do envio.
2. **Preencher.** A escolha e o comentário ficam no rascunho vinculado à pergunta. Mudar um campo, redimensionar o painel ou pausar uma resposta não chama o modelo.
3. **Enviar.** O MadHive cria o controle de envio e trata o [evento de formulário](https://developer.mozilla.org/en-US/docs/Web/API/HTMLFormElement/submit_event) com `preventDefault()`. Se o formulário estiver sozinho, o botão indica **Enviar ao Discovery**. Se vários blocos compõem uma resposta, o chat os reúne sob um único envio explícito. Não há formulários aninhados nem envio parcial ao pressionar Enter em um campo do grupo.
4. **Conferir.** O serviço recupera a origem registrada e verifica acesso à conversa do projeto, revisão vigente, grupo em aberto, campos, tipos, limites e opções aceitas. Uma repetição do mesmo envio recupera o recibo original. Uma pergunta substituída oferece a versão atual e conserva o texto digitado para revisão.
5. **Entregar.** A conversa registra uma mensagem legível do usuário com os valores respondidos. Para retomar um `needs_creator`, o serviço reúne as escolhas e o comentário conforme o [contrato de retomada](conversas/bigheads.md#retomada-da-calculadora) da versão do pacote. Se o usuário estava escrevendo para Design, recupera esse rascunho e destinatário. O Favo só participa se houver motivo de coordenação.

Exemplo de um envio do cliente ao serviço. O bloco `b1` pode ter vindo de qualquer uma das duas apresentações anteriores.

```json
{
  "contractVersion": "0.1",
  "kind": "reply",
  "clientMessageId": "envio-83",
  "replyTo": {
    "conversationId": "c12",
    "messageId": "m47",
    "revision": 1,
    "groupId": "g1"
  },
  "answers": [
    { "blockId": "b1", "values": { "formato": "compacto" } }
  ],
  "comment": "No console, prefiro manter o detalhamento."
}
```

O serviço resolve o destinatário com os dados da mensagem. O envio dispensa reenviar o HTML e pode conter apenas texto. Nesse caso, o especialista interpreta a resposta, confirma o que ficou definido e retoma eventuais lacunas. Responder registra uma [intenção](intencoes.md). A revisão do artefato segue o processo do curador.

## Até onde vai o HTML

> [!IMPORTANT]
> O serviço trata a saída do modelo como conteúdo não confiável. O formulário só coleta uma resposta. Autorizações, aprovações, operações em arquivos e disparos de workflow ficam em ações próprias do MadHive. Um campo chamado `aprovar` ou um texto parecido com um botão do sistema não concede permissão.

- **Ao receber.** Limitar o tamanho antes de interpretar o bloco. Usar um analisador de HTML sem execução nem acesso à rede e um sanitizador mantido. Validar elementos, atributos, relações e nomes por uma lista permitida. Converter o resultado em dados de apresentação. O cliente cria elementos conhecidos a partir desses dados e insere textos como texto. O HTML original nunca entra diretamente no documento da aplicação. Esse desenho segue as orientações da [OWASP para prevenção de XSS](https://cheatsheetseries.owasp.org/cheatsheets/Cross_Site_Scripting_Prevention_Cheat_Sheet.html).
- **Ao exibir.** Permitir texto semântico, grupos, rótulos, campos simples, controles deslizantes, saídas de cálculo, listas, seleções e envio. Reservar identidade do especialista, ações e moldura ao chat. A [lógica local](#lógica-local-do-bloco) é declarada separadamente. Recusar `<script>` no HTML, eventos embutidos, CSS arbitrário, endereços externos, navegação, `action`, `formaction`, `method`, `target`, identificadores globais, conteúdo incorporado e campos ocultos, de senha ou de arquivo. Gerar identificadores locais e isolar grupos com nomes iguais. Exigir rótulos visíveis e navegação por teclado.
- **Ao responder.** Aplicar [validação no servidor](https://cheatsheetseries.owasp.org/cheatsheets/Input_Validation_Cheat_Sheet.html) com o contrato registrado, inclusive se alguém alterar a página no navegador. Tratar os valores como dados do usuário. A validação técnica preserva a liberdade de discordar das opções e responder por escrito.

### Limites a testar no piloto

| Situação | Comportamento proposto |
| --- | --- |
| Painel de 300 px, celular ou texto ampliado | Medir o espaço útil do bloco. Empilhar as opções, quebrar textos longos e preservar o foco, as escolhas e o comentário. |
| Conteúdo válido, porém longo | Oferecer **Ampliar** em uma janela do MadHive com o mesmo rascunho. Evitar ocupar toda a conversa ou criar rolagem horizontal na página. |
| Mais de um formulário no mesmo bloco, mais de 12 campos, mais de 6 níveis ou mais de 12 KiB de HTML | Oferecer a pergunta por texto. Limitar também a soma dos tamanhos e do número de controles da mensagem. Ajustar os limites após observar entrevistas reais. |
| Conteúdo proibido, ambíguo ou incompatível | Isolar a falha naquele bloco, exibir a pergunta em texto e manter a resposta vinculada. Preservar as demais escolhas. Informar o motivo técnico ao especialista na próxima interação, sem repetir chamadas automaticamente. |

O teste decisivo é enviar a mesma escolha das duas maneiras, com uma conversa livre em andamento com outro especialista. Conferir que chegam os mesmos dados ao Discovery uma única vez, que o rascunho livre sobrevive e que o Briefing permanece intacto. Repetir com uma tentativa de envio externo, dois grupos independentes, um clique duplicado e uma pergunta que já foi substituída.
