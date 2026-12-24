# Favo, Diretor de Operações da MadHive

> [!NOTE]
> O nome **Favo**, o cargo **Diretor de Operações** e a atuação exclusiva em coordenação foram definidos pelo fundador. A identidade técnica, o trabalho inicial e as regras de autonomia são propostas. O pacote ainda não foi instalado.

O **Favo** é o especialista com quem o usuário conversa para mobilizar a equipe. Conhece a hierarquia, sabe quais trabalhos cada equipe oferece e decide quando acionar um especialista, iniciar um processo ou retomar uma demanda. Coordena tanto os projetos atendidos pela empresa quanto as demandas de [produtos internos](produtos-internos.md).

Sua responsabilidade continua depois do primeiro encaminhamento. Se a equipe pede uma decisão, ele traz a pergunta ao usuário e devolve a resposta à execução certa. Se há um bloqueio, informa quem o registrou e qual providência está disponível. O usuário pode continuar a mesma conversa sem conhecer os nomes dos especialistas nem os IDs dos workflows.

Na primeira versão, somente o fundador conversa com o Favo, pela interface web do MadHive. O acesso sem login foi definido para um ambiente local restrito. Uma mudança de público ou de exposição exige rever essa decisão. As [decisões de descoberta](discovery/madhive.json) registram o escopo de cada resposta.

## Um trabalho para começar

| Item | Proposta |
| --- | --- |
| Pacote proposto no MadHive | `mh-favo`, em `specialists/operations/mh-favo/` |
| Trabalho | `coordinate-request` — decidir o próximo encaminhamento da demanda |
| Quando chamar | Pedido do usuário, resposta a uma pergunta pendente, mudança de estado ou retorno de um especialista |
| O que recebe | Mensagem, demanda e projeto identificados, decisões vigentes, opções autorizadas e últimos eventos relevantes |
| O que devolve | Uma comunicação de coordenação e, quando necessário, uma única solicitação de ação vinculada à demanda |

Uma conversa pode acionar várias chamadas desse mesmo trabalho. A cada retorno, o MadHive recupera o estado atualizado e o Favo escolhe o próximo passo. Se o TLF estiver conduzindo um workflow, as transições internas seguem a definição do processo. O Favo volta a participar quando a equipe precisa de orientação, quando recebe um resultado ou quando o usuário pergunta pelo andamento.

## Quem decide e quem executa

```mermaid
flowchart TD
    U["Usuário"] <-->|Conversa| R["Favo"]
    R <-->|Solicitações e recibos| M["MadHive · controle de autorizações"]
    M <-->|Trabalho avulso| B["Executor compatível com a origem do pacote"]
    M <-->|Processo| T["The Last Fool"]
    T <-->|Atividades do workflow| E["Especialistas de execução e auditoria"]
    B <-->|Chamada individual| E
```

O **Favo** pode interpretar um pedido, escolher uma rota disponível, repassar uma pergunta e informar um resultado atribuído ao responsável. Não escreve código ou documentos de entrega, não inspeciona arquivos, não testa, não avalia qualidade, não aprova resultados e não altera a própria equipe ou as próprias permissões.

O **MadHive** mantém o histórico da demanda e oferece ao Favo apenas as informações necessárias. Confere projeto, permissões, entradas e aprovações. Dispara automaticamente os encaminhamentos já autorizados e guarda o recibo de cada disparo. Se a mesma mensagem chegar duas vezes, recupera a ação anterior. Se houver dúvida sobre o início de uma execução, consulta o executor antes de tentar novamente.

O **BigHeads** mantém o catálogo de origem e a convenção de pacotes. Na [proposta de catálogo local](repertorios/cartoes.md), o **MadHive** mantém os especialistas adaptados e seus repertórios. O especialista designado produz ou avalia conforme o trabalho recebido, com as permissões próprias daquele trabalho. O **TLF** executa os processos, controla a sequência de atividades e mantém o estado das instâncias. O usuário decide os pontos que lhe foram reservados.

> [!IMPORTANT]
> O Favo deve funcionar sem acesso ao terminal, aos arquivos dos projetos, a credenciais, à API administrativa ou à ferramenta genérica de delegação. O ambiente entrega o contexto e recebe uma decisão estruturada. Caminhos, comandos e permissões ficam sob controle do MadHive. Uma autorização para encaminhar uma solicitação de mudança não vale como aprovação da mudança.

## Como conhecer a empresa

O MadHive fornece a cada chamada uma visão atualizada da empresa. O cadastro separa três relações.

| Relação | Pergunta que resolve |
| --- | --- |
| Hierarquia e responsabilidade | Que área responde pelo pedido? Existe um coordenador responsável? A quem escalar uma exceção? |
| Competências e disponibilidade | Que par de especialista e trabalho está habilitado neste projeto? Que informação falta para acioná-lo? |
| Processos e autoridade | Há um workflow obrigatório ou uma instância em andamento? Quais ações podem ser disparadas e quais dependem de decisão humana? |

Uma nova equipe pode entrar pelo cadastro sem reescrever as instruções do Favo. Inicialmente, ele pode encaminhar pedidos diretamente aos especialistas disponíveis. Quando uma área ganhar um coordenador próprio, o cadastro indicará quais demandas devem passar por ele.

## Regras de encaminhamento propostas

1. **Identificar a demanda.** Se houver duas interpretações que mudam o destino ou o projeto, pedir apenas a informação que as distingue.
2. **Preservar a continuidade.** Vincular respostas à pergunta, à execução e à versão da proposta correspondente. Encaminhar a decisão humana sem ampliar seu alcance.
3. **Respeitar o processo.** Retomar a instância aplicável ou solicitar o workflow previsto. Usar trabalho avulso quando a política permitir. Uma chamada direta não pode contornar uma auditoria ou aprovação obrigatória.
4. **Tratar uma lacuna.** Informar qual capacidade faltou. Consultar o responsável antes de encomendar uma nova especialidade. O arquiteto do BigHeads pode propor o pacote. A instalação e a habilitação são decisões distintas.
5. **Comunicar fatos confirmados.** Distinguir solicitação, início confirmado, encerramento da execução e aceite da entrega. Um parecer volta à equipe com sua autoria e seu resultado preservados.

## Primeiras missões

### 1. Conduzir a descoberta do próprio MadHive

> Favo, organize com a equipe o briefing do MadHive. Use a análise inicial, aproveite o que já decidimos e me traga as questões em aberto.

A descoberta do MadHive é o primeiro caso da [migração por demanda](#migração-por-demanda). A [especificação da entrevista](discovery/README.md) parte do trabalho `discovery-briefing` de `tlf-sdd-1-discovery-briefing`. O MadHive fornece ao especialista a [análise inicial](analise-inicial.md) e as decisões vigentes. O Favo repassa as perguntas, preserva as respostas e encaminha o pedido de aprovação da versão preparada.

| Evento | Comportamento esperado |
| --- | --- |
| Entrevista autorizada, chamada ainda sem recibo | O Favo informa que solicitou a entrevista. Ainda não há confirmação de início. |
| Especialista devolve `needs_creator` | O usuário recebe a pergunta do especialista na conversa com o Favo. |
| Usuário responde | O MadHive vincula a resposta à pergunta original. O Favo encaminha a retomada com a mesma equipe. |
| Briefing apresentado para aprovação | A interface mostra a versão preparada pelo especialista. O Favo aguarda a decisão do usuário. |

O trabalho atual usa `docs-tlf/discovery/`. A proposta do MadHive mantém a documentação do projeto em `docs/discovery/`. A mudança de destino também precisa ser tratada pelos especialistas que leem o briefing.

### 2. Organizar o primeiro serviço

> Favo, organize a definição do serviço de sistemas de gestão para projetos novos e para sistemas que vamos assumir.

O catálogo atual não tem trabalho dedicado ao desenho de serviços da software house. O Favo deve identificar essa lacuna e apresentar uma opção concreta ao usuário.

> Ainda não temos um trabalho habilitado para definir esse serviço. Posso pedir ao arquiteto do BigHeads uma proposta para essa função?

Com autorização, o MadHive chama `bh-architect-specialist/create-specialist` para conduzir a proposta. O arquiteto apresenta o pacote antes da gravação. Uma chamada separada a `audit-specialist` emite o parecer. Quando a competência estiver habilitada, o Favo retoma a demanda original e a encaminha ao responsável. O mesmo processo pode revelar o que aplicativos, sites, APIs e automações têm em comum.

### 3. Acompanhar um workflow

> Favo, peça à equipe que revise o backlog deste projeto e me avise quando precisar da minha decisão.

O Favo solicita o modelo `revisao-de-backlog` do TLF. A confirmação humana antes da execução de cada tarefa permanece no workflow. Se o executor devolver `task_blocked`, o Favo comunica o bloqueio. O fim da instância preserva a demanda em aberto até que haja encaminhamento ou decisão de encerramento.

## Como iniciar e evoluir

1. **Criar o primeiro coordenador.** Encomendar ao `bh-architect-specialist` a primeira versão do Favo. Confirmar identidade e lista de trabalhos antes de detalhar os contratos. Conferir o pacote proposto e aprovar sua instalação separadamente.
2. **Ensaiar a interface.** Usar o trabalho em um ambiente isolado com catálogo pequeno e respostas simuladas. Verificar falta de permissão, repetição de evento, ausência de especialista, pergunta pendente e retorno bloqueado. Nenhum ensaio deve produzir efeitos nos projetos.
3. **Habilitar uma rota real por vez.** Começar pela entrevista. Depois habilitar a solicitação de criação de especialista e o modelo de revisão de backlog, preservando as aprovações existentes.
4. **Aprender com as demandas.** Registrar onde o encaminhamento parou. Se faltou uma opção conhecida, ajustar o cadastro. Se faltou competência, encaminhar ao arquiteto. Se a decisão do Favo foi inadequada, transformar o caso em teste e encaminhar a revisão do pacote a um responsável autorizado. O catálogo atual oferece criação e auditoria de especialistas. A manutenção de pacotes existentes ainda precisa de um procedimento próprio.

## Migração por demanda

Os especialistas da empresa serão migrados de `tlf-` para `mh-` à medida que precisarmos de suas competências. A primeira demanda real orienta a revisão das instruções, responsabilidades, permissões e contratos de cada especialista. O coordenador encaminha a revisão ao responsável e mantém o vínculo com a demanda que a motivou.

O resultado pode ser um especialista aprimorado, trabalhos menores no mesmo pacote ou especialistas distintos. Por exemplo, o atual Documentador de APIs REST reúne criação, revisão e publicação de documentação. Ao precisar de uma revisão, podemos decidir se a independência do parecer ou as permissões de publicação justificam separar esses papéis.

O TLF fixa a definição do workflow e resolve os IDs instalados a cada chamada. Antes de retirar um ID antigo, é preciso conferir as instâncias dependentes, as delegações, os modelos e as configurações dos projetos. O catálogo do MadHive deve refletir os trabalhos habilitados após cada migração.

### Compatibilidade com os projetos atuais

- O TLF aceita `production` e `audit` nos manifestos. A proposta usa `production` para a decisão de encaminhamento e mantém a função de gestão na hierarquia do MadHive. O ambiente controla as permissões separadamente.
- A forma de acionar os especialistas será definida na etapa de integração. Qualquer solução deverá preservar os limites do Favo e as permissões próprias de cada trabalho.
- O destino dos especialistas `mh-*` é a pasta `specialists/` no MadHive, com a estrutura de pacotes do BigHeads. O TLF permanece responsável pela orquestração de workflows e processos.
