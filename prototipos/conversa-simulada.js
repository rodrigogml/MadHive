'use strict'

// Exemplos locais de turnos públicos. Uma consulta não transfere a conversa.
function simularTurno(project, message, origin) {
  const {to:who,refs,body}=message
  const {topics}=project
  const calc=!!topics.languages
  const plain=body.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase()
  const say=(body,options)=>({who,body,options})
  const rtl=/\brtl\b|direita para a esquerda/.test(plain)
  const design=/\bdesign\b/.test(plain)
  const screen=calc?'a janela':'a interface web'

  if (who==='Favo') {
    const next=/briefing|discovery|entrevista|descoberta/.test(plain)?'Discovery':
      design?'Design':/engenharia/.test(plain)?'Engenharia':/testes/.test(plain)?'Testes':null
    if (!next) return [say('Posso encaminhar a entrevista ao Discovery ou chamar outro especialista. Com quem você quer falar?', ['Iniciar o Briefing','Chamar Design'])]
    return [{who,transfer:next,body:next==='Discovery'?'O Discovery vai conduzir a entrevista aqui mesmo.':`Vou passar a conversa para ${next}.`},
      abertura(next)]
  }

  function abertura(person) {
    switch (person) {
      case 'Discovery':
        return {who:person,body:calc?'A calculadora terá uma janela e um terminal Linux. Vamos decidir se a janela deve aceitar traduções e escrita da direita para a esquerda (RTL)?':
          'O MadHive terá uma interface web. Quais idiomas e direções de escrita devemos prever para a primeira entrega?',
          options:['Consultar Design sobre RTL','Só português por enquanto']}
      case 'Design':
        return {who:person,body:calc?'Para os monitores menores, podemos reduzir o espaço entre os campos e manter os números legíveis. Que parte da janela você quer discutir?':
          'Podemos trabalhar na leitura dos cartões ou no espaço do chat. Qual deles você quer avaliar?'}
      case 'Engenharia':
        return {who:person,body:calc?'O cálculo pode ser compartilhado entre desktop e terminal. Que comportamento precisa ser igual nas duas versões?':
          'Para retomar uma conversa, precisamos ligar mensagens e referências ao projeto correto. Quer começar pela retomada do histórico?'}
      case 'Testes':
        return {who:person,body:calc?'Podemos comparar o mesmo desconto na janela e no terminal. Como devemos tratar o arredondamento?':
          'Eu começaria alternando dois projetos com rascunhos distintos e conferindo o destinatário ao voltar. Qual outro fluxo devemos cobrir?'}
    }
  }

  if (who!=='Discovery') {
    if (rtl) return [say({
      Design:'Em RTL, invertemos a ordem de leitura e as setas de navegação. Os números e os símbolos de moeda precisam de exemplos próprios.',
      Engenharia:'Podemos separar textos e formatos regionais do código e definir a direção por idioma. Qual idioma vamos usar para validar o RTL?',
      Testes:'Eu testaria a ordem de foco pelo teclado e a leitura de números entre palavras em árabe, com e sem símbolos de moeda.'
    }[who])]
    return [abertura(who)]
  }
  if (refs.length>1) return [say('Você quer rever os cartões em conjunto ou tratar cada assunto separadamente?', ['Em conjunto','Um por vez'])]
  const id=refs[0]?.id
  const consultation=design && /consult|pergunt|ou[cç]a|cham|opini|parecer/.test(plain)
  if (consultation) {
    const terminal=id==='terminalText'
    const request=rtl?`O que muda se ${terminal?'o terminal':screen} oferecer RTL?`:body
    const result=rtl?(terminal?'No terminal, confira a direção do texto, os alinhamentos e a posição do cursor nos menus.':
      'Em RTL, espelhe a navegação e as setas direcionais. Preserve a leitura dos números e teste a ordem do foco.') :
      'Podemos comparar um modo compacto e outro confortável, mantendo as duas opções acessíveis pelo teclado.'
    const answer={who:'Design',consultedBy:who,request,body:result}
    return [answer,rtl?languages(terminal):say('Podemos detalhar a sugestão de Design. Qual opção faz mais sentido para quem vai usar o sistema?')]
  }
  if (origin?.topic==='spacing') return [say('Recebi sua resposta sobre o espaçamento inicial. A troca entre os dois modos continua prevista no Briefing.')]
  if (message.reply?.answers.length || origin?.blocks) return [say('Recebi sua resposta. A definição vigente continua disponível no Briefing.')]
  if (rtl && (!id || ['languages','terminalText','mhRtl','mhLanguages'].includes(id))) return [languages(id==='terminalText')]
  if (id==='languages'||id==='terminalText') {
    const target=id==='languages'?'A janela':'O terminal Linux'
    if (/tradu|idioma/.test(plain)) return [say(`${target} usa português do Brasil. Você quer manter só o português na estreia e preparar o suporte para depois ou já incluir outro idioma nesta entrega?`,
      ['Manter só português','Incluir outro idioma'])]
    return [say(`${target} está em português do Brasil. Quer preparar traduções futuras, incluir algum idioma ou rever a escrita da direita para a esquerda?`,
      ['Preparar traduções','Incluir idioma','Consultar Design sobre RTL'])]
  }
  if (id==='quality') return [say('Numa venda de R$ 80,00, um desconto de 10% resulta em R$ 72,00. Descontar R$ 10,00 resulta em R$ 70,00. Você quer avaliar essa opção para quais versões?', ['Só a janela','Janela e terminal','Era só uma dúvida'])]
  if (id==='spacing') return [{...say('O modo compacto deixa mais espaço nos monitores pequenos. O confortável dá mais distância entre os campos. Qual deles deve vir selecionado no primeiro uso?', topics[id].fields[0].options),topic:id,question:true}]
  if (id) return [say(body ? `Vamos rever “${topics[id].name}” em ${refs[0].contexto}. ${topics[id].question}` : 'O que gostaria de rever nessa definição?')]
  if (/so portugues|manter so|incluir outro idioma/.test(plain)) return [say('Quer preparar a interface para traduções futuras já na primeira entrega?')]
  if (origin) return [say('Recebi sua resposta. A definição vigente continua disponível no Briefing.')]
  return [abertura(who)]

  function languages(terminal) {
    const detail=terminal?'o alinhamento dos menus e das mensagens do terminal':`a disposição dos campos, o foco e os ícones d${screen}`
    return {who,question:true,blocks:[
      {kind:'text',text:consultation?'Podemos preparar o suporte agora e escolher o que entra na estreia.':
        `Para oferecer RTL, precisamos conferir ${detail}. Podemos preparar esse suporte mesmo que a estreia seja só em português.`},
      {kind:'several',id:'languages',label:'Idiomas desta entrega',options:['Português (Brasil)','Inglês','Árabe']},
      {kind:'one',id:'numbers',label:calc?'Preços e percentuais':'Datas e números',options:['Manter o formato brasileiro','Usar o formato de cada idioma']},
      {kind:'text',text:'Você também pode responder com suas palavras.'}
    ]}
  }
}
