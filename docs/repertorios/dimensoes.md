# Dimensões do Discovery Briefing

> [!NOTE]
> Estudo de categorização para a próxima revisão do [repertório](cartoes.md). Os cenários são fictícios. O contrato 0.2 e os registros dos projetos permanecem inalterados.

## Começar pelo que muda

O [ensaio da calculadora](calculadora.md) detalha os grupos, cartões, condições e especialistas de interação humana nas versões desktop e console.

Uma calculadora de descontos recebe um preço e um percentual e exibe o preço final. Na primeira versão, funciona localmente, sem histórico e sem integrações. Vamos manter essa descrição e variar uma decisão de cada vez.

| Variação | O que muda na entrevista | O que permanece |
| --- | --- | --- |
| Janela desktop → terminal Linux com menus | Saem janelas, ícones e marca gráfica. Entram teclado, menus, cabeçalhos e caracteres suportados. | Operação, dados de entrada, regra de cálculo, precisão, usuários e idiomas. |
| Sem histórico → recuperar os últimos cálculos | Abrem-se perguntas sobre o que guardar, por quanto tempo e quem poderá consultar. | A forma de interação escolhida. |
| Interface ainda indefinida | Perguntar como a pessoa vai operar a calculadora. Adiar os detalhes da interface. | A investigação das regras do cálculo e do histórico pode prosseguir. |

**Critério de separação.** Se uma característica pode mudar sozinha, deve ter uma condição própria. Se duas partes do produto podem responder de forma diferente, registrar a decisão no contexto de cada parte. Se a mesma decisão serve a vários ramos, referenciar seu cartão pelo ID e registrar uma vez por escopo.

## Cinco dimensões iniciais

| Dimensão | Pergunta de entrada | Desdobramentos |
| --- | --- | --- |
| Produto e escopo | Qual resultado precisa ser entregue e para quem? | Atores, operações, regras do domínio, limites da primeira entrega e evolução. |
| Interação humana | Como as pessoas operam o produto ou recebem informação? | Acesso direto, modalidades de interface, saídas para pessoas, idiomas e direção de escrita. |
| Integrações | Com quais outros sistemas há troca de dados? | Oferecer API, consumir API, trocar arquivos ou eventos, autenticação técnica por integração. |
| Dados e continuidade | O que precisa sobreviver ao fim da execução ou estar disponível em outro lugar? | Retenção local ou compartilhada, recuperação, sincronização e descarte. |
| Operação e qualidade | Onde e em que condições o produto precisa funcionar? | Execução manual ou agendada, conectividade, restrições técnicas, qualidade e oportunidades de reúso. |

Essas dimensões organizam a navegação. Um perfil como “site estático” pode orientar a primeira pergunta. Cada decisão de aplicabilidade exige evidência no escopo correto. A resposta pode vir da descrição inicial, de uma fonte aceita ou da entrevista.

## Primeiro ramo a detalhar

Para cada superfície identificada, separar a operação direta da apresentação de informações. Uma superfície pode oferecer mais de uma forma de interação.

```text
Interação humana
├── Há operação direta por uma pessoa?
│   ├── Acesso humano · público e autenticação
│   └── Interface de usuário (UI)
│       ├── Gráfica (GUI)
│       │   ├── Web · navegadores e dispositivos
│       │   ├── Desktop · sistemas e janelas
│       │   └── Aplicativo móvel · Android, iOS e formas de entrada
│       └── Terminal
│           ├── Linha de comando (CLI) · argumentos, entrada e saída
│           └── Interface textual (TUI) · menus, foco e teclado
└── Há conteúdo destinado a pessoas?
    ├── Texto · idiomas, traduções e RTL
    └── Outras saídas · relatórios, mensagens e notificações
```

Um site usado no celular pode exigir web responsiva sem aplicativo nativo. Um executável pode aceitar comandos e oferecer menus interativos. Um processo agendado que envia relatórios pode precisar de tradução sem ter usuários interativos.

O Discovery identifica necessidades e restrições já estabelecidas. Se houver identidade visual obrigatória, registra a exigência. O especialista de interface detalha o uso de ícones e logotipos ou a apresentação textual, incluindo ASCII quando pertinente. O planejamento decide como organizar camadas e implementar a persistência. Uma arquitetura já imposta entra no Briefing como restrição.

## O que o especialista recebe

O navegador de repertórios pode mostrar a estrutura inteira. Para conduzir a entrevista, o MadHive deve resolver as condições antes de oferecer as próximas perguntas ao especialista.

- **Verdadeira.** Abrir o ramo e procurar as decisões que ainda precisam de evidência.
- **Falsa.** Registrar a justificativa e retirar os descendentes daquele ramo da fila. Preservar cartões compartilhados que continuem aplicáveis por outro caminho.
- **Desconhecida.** Apresentar apenas a pergunta que esclarece a condição. Manter os demais ramos independentes disponíveis.

Uma mudança de resposta reavalia apenas os vínculos atingidos, preservando o histórico. Uma decisão retirada da fila não deve ser apagada nem voltar a valer automaticamente se o ramo reabrir.

## Cenários para conferir os limites

| Cenário | Comportamento esperado |
| --- | --- |
| Site institucional com páginas estáticas | Investigar web e conteúdo. Sem formulários, preferências salvas ou integrações, dispensar retenção e APIs da aplicação. |
| Mesmo site com preferência de idioma salva e formulário externo | Abrir armazenamento local e consumo de API. Não pressupor banco de dados ou API próprios. |
| Jogo móvel offline com progresso salvo | Investigar interação por toque, plataforma e retomada local. Recursos online dependem de outra decisão. |
| Importador agendado com relatórios por e-mail | Investigar integrações e idiomas das mensagens. Dispensar acesso interativo ao importador. |
| ERP com portal web, sincronizador desktop e notificações | Separar as superfícies. O sincronizador pode rodar em segundo plano sem GUI. Associar a cada integração seus participantes e investigar recuperação e conflitos. |

## Encaixe com o piloto

O [repertório 0.2](../../definitions/repertoires/discovery-briefing.json) já vincula módulos por contexto com `forEach`, `when` e `clarify`. O [schema do artefato 0.1](../discovery/descoberta.schema.json) tem três grupos condicionais, referentes a acesso humano, texto para pessoas e acesso entre sistemas. Os canais continuam em texto livre.

O próximo ensaio pode começar com os fatos de GUI e terminal por contexto e a necessidade de recuperar dados. Usar os mesmos IDs dos cartões existentes. Registrar o vínculo entre dimensões e módulos separadamente da identidade de cada cartão. Acrescentar condições de API na comparação dos sites e testar os escopos com o ERP antes de detalhar outras árvores.
