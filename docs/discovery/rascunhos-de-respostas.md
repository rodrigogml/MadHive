# Rascunhos de respostas no Discovery

> [!NOTE]
> Esboço conceitual para retomar após a revisão dos cartões da skill de Discovery. Os estados e o JSON abaixo são hipóteses para o futuro contrato de respostas. A persistência e o formato definitivo ainda serão definidos.

## Aproveitar o que o cliente já disse

Desde a apresentação inicial, uma fala pode antecipar informações de vários cartões, inclusive em ramos de aplicabilidade incerta ou com pré-requisitos pendentes. Cada projeto mantém **uma única resposta por ID de cartão**, compartilhada por todos os caminhos. A primeira informação pertinente já permite criar o rascunho. Cartões sem informação antecipada podem aguardar o início da investigação.

O especialista distingue em cada observação o que o cliente declarou (`explicit`) e o que ele próprio inferiu (`inferred`). Fragmentos podem ser úteis antes de existir um valor válido para `answer`.

Por exemplo, na abertura o cliente diz “A segurança vem primeiro. Talvez eu ofereça o sistema a outras empresas no futuro”. Isso permite antecipar parte de [Prioridades em caso de conflito](../../definitions/cards/scope.decision-priorities.json).

```json
{
  "card": "scope.decision-priorities",
  "status": "draft",
  "observations": [
    {
      "origin": "explicit",
      "content": "A segurança é a primeira prioridade."
    },
    {
      "origin": "inferred",
      "content": "A possível expansão para outras empresas pode tornar a escalabilidade uma prioridade."
    }
  ]
}
```

## Investigar e consolidar

Cada ocorrência na [navegação](../repertorios/navegador-corporativo.md) tem sua própria aplicabilidade e seus pré-requisitos. Basta um caminho aplicável com as dependências satisfeitas para iniciar a investigação dirigida. Um rascunho, por si só, não confirma condições nem satisfaz dependências.

| Estado proposto | Significado para a resposta compartilhada |
| --- | --- |
| `draft` | Há informações antecipadas aguardando avaliação de suficiência. |
| `incomplete` | A avaliação identificou lacunas ou contradições. |
| `complete` | A resposta atende ao formato e aos critérios de suficiência do cartão. |
| `ignored` | A investigação de um assunto aplicável foi dispensada quando permitido. |

No exemplo, depois de esclarecer propósito, atores e escopo, o especialista pode aproveitar a preferência explícita por segurança. A venda futura a outras empresas, por si só, deixa em aberto a prioridade da escalabilidade. A Flora pode sugeri-la. Se houver delegação para priorizar, registre a escolha da Flora como tal. Quando o conteúdo já é suficiente, a resposta pode passar diretamente de `draft` para `complete`, sem repetir perguntas.

Ao retomar o contrato, distinguir uma declaração, uma conclusão sustentada pelas definições, uma hipótese ainda em aberto e uma escolha delegada, conforme o [roteiro de autonomia](roteiro-flora.md#autonomia-de-preenchimento-nas-duas-fases). A forma de registrar essas diferenças continua em discussão.

## Descartar com segurança

Ao excluir o terminal do produto, o especialista revê as observações específicas de ASCII. Se a identidade visual também aparecer no ramo gráfico, as informações comuns continuam úteis. A avaliação de inaplicabilidade e sua justificativa pertencem ao caminho descartado.

> [!IMPORTANT]
> Preserve o rascunho enquanto houver ao menos um caminho aplicável ou indeterminado, inclusive quando faltar resolver uma dependência. Só elimine o rascunho inteiro quando todos os caminhos tiverem sido confirmados como inaplicáveis.

Uma falha ao carregar um ramo mantém a situação em aberto. Quando uma decisão posterior contradisser uma resposta consolidada, preserve a decisão anterior para revisão explícita. O descarte automático proposto se limita aos rascunhos.
