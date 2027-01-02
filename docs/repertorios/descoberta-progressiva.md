# Descoberta progressiva dos cartões

> [!NOTE]
> Proposta para a integração da entrevista. O objetivo é selecionar as definições necessárias a cada fala sem carregar a base inteira no contexto do especialista.

O MadHive conserva o catálogo e acompanha a cobertura fora do prompt. A Flora recebe as decisões pertinentes ao assunto, interpreta a fala, verifica a suficiência da evidência e escolhe a próxima pergunta. Suspeitas de lacuna seguem a proposta de [curadoria assíncrona](../curadoria/cobertura-da-entrevista.md). A entrevista prossegue sem consultar a Hexa.

## Seleção antes de uma chamada

1. Resolver a [fase](fases-da-navegacao.md), as avaliações dos grupos e as dependências conhecidas. Consultar a definição por ID quando a referência já for inequívoca.
2. Identificar a informação nova e recuperar as respostas que a sustentam ou contradizem. Usar a [busca híbrida](busca-hibrida.md) para localizar candidatos adicionais.
3. Enviar a intenção, os critérios e o formato de cada cartão selecionado com as orientações dos caminhos pertinentes. Reunir as ocorrências do mesmo cartão sem duplicar a resposta do projeto.
4. Manter as pendências de cobertura no [mapa de preenchimento](../discovery/registro-de-navegacao.md). Um resultado ausente na busca ou uma condição ainda sem avaliação não dispensam a investigação.
5. Preservar informações antecipadas como [rascunhos](../discovery/rascunhos-de-respostas.md) até que os pré-requisitos permitam consolidá-las.

## Duas conversas de exemplo

**Calculadora.** O cliente menciona uma versão gráfica e um terminal Linux. O MadHive recupera [Canais e plataformas](../../definitions/cards/interaction.channels.json). A Flora pode identificar as duas combinações na mesma fala e esclarecer somente as diferenças funcionais ainda desconhecidas.

**ERP.** O cliente pede um painel para o cliente e outro para a administração. Ambos podem usar a web. A Flora distingue os acessos em [Interfaces e diferenciação funcional](../../definitions/cards/interaction.channel-interfaces.json). Uma integração com o estoque mencionada no mesmo relato também interessa ao cartão de [Integrações do sistema](../../definitions/cards/technology.integrations.json). A posição de cada assunto na árvore independe da ordem em que surgiu na conversa.
