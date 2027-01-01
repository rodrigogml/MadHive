# Minimização de dados por funcionalidade

> [!NOTE]
> Proposta adiada para a fase 3, Especificação. O rascunho `data.minimization` fica fora da árvore ativa e não ocupa o número 36. Retomar ao analisar os dados e as entidades em `3-specification-specify` do Sapient.

## Decisão de escopo

O Briefing identifica as categorias de informação e suas finalidades no produto. A Constituição preserva compromissos transversais já conhecidos. A investigação detalhada começa quando há uma funcionalidade concreta, com atores, operações e informações identificados. Pedir uma política uniforme durante o Discovery esconderia diferenças entre operações do mesmo sistema.

Para cada informação solicitada por um formulário, integração ou importação, identifique qual atividade, resultado ou obrigação confirmada justifica a coleta. Se uma informação menos detalhada bastar, registre esse limite. Se faltar finalidade, esclareça por que o dado seria necessário antes de incluí-lo na especificação. Um registro obrigatório pode ter finalidade documental mesmo quando nenhuma rotina utiliza seu conteúdo em cálculos ou decisões. Preserve a fonte da obrigação ou a dúvida a esclarecer, sem presumir exigências ou prazos.

| Funcionalidade no mesmo ERP | Informação | Exemplo de decisão do produto |
| --- | --- | --- |
| Importar o inventário | Planilha original | Descartar após a importação. Os resultados da contagem podem permanecer. |
| Conciliar movimentações bancárias | Extrato original | Conservar por 30 dias para conferência. Esclarecer o início do prazo e o destino ao final. |
| Cadastrar um funcionário | Informação exigida exclusivamente para registro | Identificar a obrigação aplicável e quais dados ela exige antes de incluí-los no cadastro. |

Os 30 dias são um exemplo específico da conciliação. O prazo do arquivo original não determina o das movimentações importadas.

## Pontos para retomar

- Relacionar cada informação à funcionalidade e à finalidade em que é usada. Uma informação pode ter usos distintos. Distinguir o original, os dados extraídos, os resultados e os comprovantes.
- Avaliar separadamente a necessidade de coleta, a conservação e o descarte, as condições de armazenamento, a segurança e o acesso. Vincular os cartões próprios desses assuntos à informação correspondente. O rascunho reunia coleta e conservação e será revisto antes de qualquer inclusão.
- Reaproveitar as definições sobre [dados](../../definitions/cards/data.categories.json), [privacidade](../../definitions/cards/data.privacy.json), [acesso](../../definitions/cards/access.control.json), [auditoria](../../definitions/cards/audit.operations.json) e [conformidade](../../definitions/cards/compliance.requirements.json). Confirmar a compatibilidade com as garantias de diagnóstico e segurança.
- Ao desenhar as [instâncias de resposta](../discovery/rascunhos-de-respostas.md), verificar como distinguir os contextos de várias funcionalidades sem misturar suas regras nem duplicar a resposta por caminho. Manter essa questão aberta até a revisão da fase.

## Material preservado

Os dois fragmentos registram o ponto de partida da discussão, com a fase de destino indicada. O formato de resposta, as condições e as dependências continuam provisórios.

<details>
<summary>Definição, critérios, seis exemplos de avaliação e formato da resposta</summary>

```json
{
  "id": "data.minimization",
  "version": 1,
  "title": "Limites de coleta e conservação de dados",
  "intent": "Estabelecer quais informações são necessárias para cada finalidade do produto, quais podem ser dispensadas e o que deve permanecer após o uso imediato, por qual motivo, até quando e com qual destino ao final desse período.",
  "sufficiency": {
    "sufficient": "A resposta deve identificar, por finalidade, o conteúdo mínimo necessário e esclarecer se alguma informação deve permanecer após o uso imediato. Quando houver conservação, deve indicar o conteúdo conservado, a finalidade que a justifica, o prazo ou evento que encerra a necessidade e o destino posterior. Deve distinguir originais, resultados e comprovantes quando tiverem destinos diferentes. Uma regra comum pode abranger várias categorias. A dispensa de conservação após o uso é suficiente quando inequívoca.",
    "insufficient": "A resposta deve ser considerada insuficiente quando apenas listar dados, repetir que será coletado o mínimo necessário, justificar uma coleta por uma possibilidade futura, deixar indefinidos os dados a conservar ou seu limite, ou contrariar necessidades confirmadas de privacidade, auditoria ou conformidade.",
    "examples": [
      {
        "answer": [
          {
            "category": "Parâmetros da simulação e resultado da simulação",
            "purpose": "Calcular e apresentar as parcelas e o custo do financiamento.",
            "minimum": "Valor financiado, taxa, prazo, valor da parcela e total de juros. Dispensa nome e documento do operador.",
            "retainAfterUse": false
          }
        ],
        "evaluation": "sufficient",
        "reason": "A simulação termina sem histórico. O cálculo dispensa identificação."
      },
      {
        "answer": [
          {
            "category": "Planilha de inventário",
            "purpose": "Conferir a contagem e atualizar o estoque.",
            "minimum": "Código do item, depósito e quantidade. Descartar a planilha ao concluir ou cancelar a importação.",
            "retainAfterUse": false
          },
          {
            "category": "Comprovante da importação",
            "purpose": "Permitir a conferência de divergências.",
            "minimum": "Identificador da importação, responsável, momento, item, depósito e quantidade aplicada.",
            "retainAfterUse": true,
            "retention": "Conservar o comprovante com esses dados até o encerramento da conferência do inventário para reconstituir as alterações. Depois excluir o comprovante."
          }
        ],
        "evaluation": "sufficient",
        "reason": "O comprovante resolve a conferência sem guardar o arquivo original. O saldo de estoque tem finalidade própria."
      },
      {
        "answer": [
          {
            "category": "Endereço de entrega",
            "purpose": "Calcular o frete na simulação.",
            "minimum": "Somente o CEP, sem nome, rua ou número.",
            "retainAfterUse": false
          },
          {
            "category": "Endereço de entrega",
            "purpose": "Entregar o pedido confirmado.",
            "minimum": "Logradouro, número, complemento quando necessário, cidade, estado e CEP.",
            "retainAfterUse": true,
            "retention": "Manter o endereço na ordem de entrega até a conclusão ou cancelamento do transporte para orientar a entrega. Depois removê-lo dessa ordem."
          }
        ],
        "evaluation": "sufficient",
        "reason": "A finalidade determina o nível de detalhe e o tempo de uso. A regra limita-se à ordem de entrega."
      },
      {
        "answer": [
          {
            "category": "Clientes",
            "purpose": "Atender aos clientes.",
            "minimum": "Somente os dados necessários.",
            "retainAfterUse": true,
            "retention": "Guardar pelo tempo necessário."
          }
        ],
        "evaluation": "insufficient",
        "reason": "Faltam informações concretas e um limite reconhecível."
      },
      {
        "answer": [
          {
            "category": "Documentos enviados",
            "purpose": "Comprovar que a importação ocorreu.",
            "minimum": "Documento integral.",
            "retainAfterUse": true,
            "retention": "Guardar para sempre, caso surja uma funcionalidade futura."
          }
        ],
        "evaluation": "insufficient",
        "reason": "A hipótese futura não justifica guardar o original integral."
      },
      {
        "answer": [
          {
            "category": "Aprovações de pagamento",
            "purpose": "Efetivar o pagamento.",
            "minimum": "Identificador do pagamento e do aprovador.",
            "retainAfterUse": false
          }
        ],
        "evaluation": "insufficient",
        "reason": "O produto precisa provar posteriormente quem aprovou o pagamento. A resposta elimina a única evidência prevista."
      }
    ]
  },
  "answer": {
    "type": "array",
    "title": "Limites por finalidade",
    "minItems": 1,
    "uniqueItems": true,
    "items": {
      "type": "object",
      "additionalProperties": false,
      "required": [
        "category",
        "purpose",
        "minimum",
        "retainAfterUse"
      ],
      "properties": {
        "category": {
          "type": "string",
          "title": "Categoria de informação",
          "pattern": "\\S"
        },
        "purpose": {
          "type": "string",
          "title": "Finalidade",
          "pattern": "\\S"
        },
        "minimum": {
          "type": "string",
          "title": "Informações necessárias",
          "pattern": "\\S",
          "description": "Delimite os dados necessários e as exclusões relevantes."
        },
        "retainAfterUse": {
          "type": "boolean",
          "title": "Conservar após o uso imediato?"
        },
        "retention": {
          "type": "string",
          "title": "Conservação e destino",
          "pattern": "\\S",
          "description": "Quando houver conservação, indique o que fica, o motivo, o prazo ou evento de encerramento e o destino posterior."
        }
      }
    }
  }
}
```

</details>

<details>
<summary>Referência de navegação para revisão na Especificação</summary>

```json
{
  "card": {
    "id": "data.minimization",
    "stage": "specification",
    "dependsOn": [
      "data.categories",
      "data.privacy",
      "audit.operations",
      "compliance.requirements"
    ],
    "conditions": {
      "applicableWhen": [
        "O produto receber, consultar ou produzir informações de {{card:data.categories}} para as quais seja necessário delimitar a coleta ou a conservação, inclusive em uso temporário.",
        "Uma exigência de {{card:data.privacy}}, {{card:audit.operations}} ou {{card:compliance.requirements}} determinar quais informações devem ou não ser conservadas."
      ],
      "requiredWhen": true
    },
    "instructions": [
      "Parta das categorias e finalidades de {{card:data.categories}}. Reutilize os nomes já definidos. Agrupe regras idênticas e separe finalidades com necessidades diferentes.",
      "Investigue se uma informação menos detalhada atende à finalidade. Distinga os dados necessários para executar a atividade daqueles que precisam permanecer depois dela.",
      "Considere os limites de {{card:data.privacy}}, as evidências de {{card:audit.operations}} e as exigências de {{card:compliance.requirements}}. Consulte {{card:operation.diagnostic-guarantees}} e {{card:security.product-guarantees}} quando pertinentes.",
      "Diferencie originais, cópias recebidas, resultados e comprovantes. Se houver conservação, registre seu motivo e o que deve ocorrer quando a necessidade terminar. Aceite um evento verificável em lugar de um prazo fixo.",
      "Preserve o caráter das previsões futuras. Evite inventar prazos legais, impor tecnologias ou solicitar dados reais. Respeite decisões explícitas e apresente eventuais conflitos ao cliente.",
      "Use `false` sem `retention` quando nenhum dado do conjunto deve permanecer após a atividade. Use `true` e preencha `retention` quando houver conservação. Preserve dúvidas como pendências.",
      "Ao especificar a funcionalidade, justifique cada informação solicitada. Considere também obrigações de registro ou conservação confirmadas. Reserve o modelo físico, os meios de armazenamento e as rotinas de descarte para o Planejamento."
    ]
  }
}
```

</details>
