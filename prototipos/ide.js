'use strict'
const app = $('#app')
const modal = $('#dialog')
const route = () => layouts.find(([key])=>key===location.hash.slice(1))?.[0] || 'bancada'
const state = {
  layout:route(), id:'languages', person:'Discovery', tab:'editor',
  dock:'atividade', dockClosed:false, folds:{}, focusMode:false, hidden:{},
  drafts:scenarioDraft(), requests:{}, messages:initialMessages(), events:initialEvents(),
  composer:'', reply:null, link:null, drawer:null,
  filter:'Todos', scope:'', unified:false, themes:{}, density:'normal'
}
const theme = () => state.themes[state.layout] || (['entrevista','matriz'].includes(state.layout)?'light':'dark')
const usesChat = () => ['bancada','entrevista'].includes(state.layout)
const narrow = () => window.innerWidth<830
const canShowLeft = () => innerWidth>=1120
const leftVisible = () => canShowLeft() && !state.focusMode && !state.hidden['left'+state.layout]
const rightVisible = () => !narrow() && !state.focusMode && !state.hidden['right'+state.layout]
// Os registros da entrevista terminam às 14h25 na linha do tempo simulada.
const start = Date.now()
const clockText = () => new Date(Date.UTC(2000,0,1,14,25,9)+Date.now()-start).toISOString().slice(11,19)
const now = () => clockText().slice(0,5)
const scrollPositions = new Map()
function rememberScroll(){
  for(const node of $$('[data-scroll]')) scrollPositions.set(node.dataset.scroll,node.scrollTop)
}
function render({latest=false,focusChat=false}={}){
  rememberScroll()
  window.unmountMap?.()
  document.documentElement.dataset.theme=theme()
  document.documentElement.dataset.density=state.density
  app.className=state.layout
  document.title=`MadHive · ${layouts.find(([key])=>key===state.layout)[1]} · Calculadora de descontos`
  const content = {bancada,entrevista:interview,mapa,matriz:matrix,revisao:review}[state.layout]
  app.innerHTML=`${header()}
    <div class="work">${state.layout==='entrevista'?'':rail()}${content()}</div>${footer()}
    ${state.drawer?`<div class="backdrop" ${act('close')}></div><aside class="drawer ${state.drawer}">
      ${state.drawer==='tree'?explorer(true):state.drawer==='chat'?conversation(false,true):state.drawer==='impact'?impactPanel(true):inspector('Cartão da entrevista',true)}
    </aside>`:''}`
  if(state.layout==='mapa')window.mountMap()
  for(const node of $$('[data-scroll]')){
    const key=node.dataset.scroll
    const end=key==='conversa' && (latest||!scrollPositions.has(key))
    node.scrollTop = end?node.scrollHeight:(scrollPositions.get(key)||0)
  }
  if(focusChat) $('[data-message]')?.focus()
}
let toastTimer
function notice(message){
  const toast=$('#notice')
  toast.textContent=message
  toast.classList.add('show')
  clearTimeout(toastTimer)
  toastTimer=setTimeout(()=>toast.classList.remove('show'),2800)
}
function switchLayout(id){
  if(!layouts.some(([key])=>key===id))return
  closeDialog()
  state.drawer=null
  state.focusMode=false
  const switched=state.layout!==id
  state.layout=id
  if(location.hash!==`#${id}`) location.hash=id
  if(id==='matriz'&&!matchFilter(state.id)){state.filter='Todos';state.scope=''}
  render({latest:switched})
  if(id==='matriz')$('.data-row.active')?.scrollIntoView({block:'nearest'})
}
function selectTopic(id, forceEditor=false){
  if(!topics[id])return
  closeDialog()
  state.drawer=null
  state.id=id
  state.tab='editor'
  state.folds.brief=false
  state.folds[groups.indexOf(groupOf(id))]=false
  if(forceEditor)return switchLayout('bancada')
  if(!['bancada','revisao'].includes(state.layout)){
    state.hidden['right'+state.layout]=false
    if(narrow())state.drawer='inspector'
  }
  if(state.layout==='matriz'&&!matchFilter(id)){state.scope='';state.filter='Todos'}
  render()
  $('.leaf.selected, .stage.selected, .data-row.active')?.scrollIntoView({block:'nearest'})
}
function toggleLeft(){
  if(canShowLeft()&&usesChat()){
    const hidden=leftVisible()
    state.focusMode=false
    state.hidden['left'+state.layout]=hidden
  }else state.drawer=state.drawer==='tree'?null:'tree'
  render()
}
function toggleRight(){
  if(narrow()){
    state.drawer=state.layout==='bancada'?'chat':state.layout==='revisao'?'impact':'inspector'
  }else{
    const hidden=rightVisible()
    state.focusMode=false
    state.hidden['right'+state.layout]=hidden
  }
  render()
}
function showChat(focusChat=false){
  if(state.layout==='entrevista'||state.layout==='bancada'&&!narrow()){
    state.drawer=null
    if(state.layout==='bancada'){
      state.focusMode=false
      state.hidden.rightbancada=false
    }
  }else state.drawer='chat'
  render({latest:true,focusChat})
}
function logEvent(id,what,who='Você',glyph='pencil',color='accent'){
  state.events.unshift([clockText(),glyph,color,who,what,id])
}
function recordDraft(field,value){
  const id=state.id
  if(state.requests[id])return
  const next = draft(id)
  if(field==='comment')next.comment=value
  else next.values[field]=value
  state.drafts[id]=next
  if(state.events[0]?.[5]!==id || state.events[0]?.[4]!=='Rascunho atualizado') logEvent(id,'Rascunho atualizado')
}
function resetDraft(id){
  delete state.drafts[id]
  logEvent(id,'Rascunho descartado','Você','rotate-ccw','muted')
  closeDialog()
  render()
  notice('Definição vigente restaurada no editor.')
}
function analyze(id){
  if(!edited(id)||state.requests[id])return
  const {values,comment}=draft(id)
  const t=topics[id]
  const changes=t.fields.map(({label},i)=>`${label} — ${formatted(values[i])}`)
  const text=[...changes,comment.trim()].filter(Boolean).join('\n')
  state.requests[id]={text,firstMessage:state.messages.length}
  const add = (who,body,params={})=>state.messages.push({who,body,link:id,at:now(),...params})
  add('Você',text,{to:'Discovery'})
  const lang=id==='languages'||id==='terminalText'
  if(id==='quality'&&values[1]==='Sim'){
    add('Discovery','Em uma venda de R$ 80,00, um desconto de 10% resulta em R$ 72,00. Descontar R$ 10,00 resulta em R$ 70,00. O vendedor precisaria escolher a unidade. Você quer só o esclarecimento ou uma proposta para a janela, o terminal ou ambos?',{question:true,topic:id})
  }else if(lang && (changed(id,1)||changed(id,2))){
    add('Discovery',`Vou consultar Design sobre o impacto ${id==='languages'?'na janela':'no terminal'}. A revisão 04 continua vigente.`)
    add('Design',impact(id)[1][1],{to:'Discovery'})
    add('Discovery',`A entrega deve incluir apenas ${formatted(values[0])}, deixando outras traduções para depois?`,{question:true,topic:id})
  }else{
    add('Discovery',`Recebi a intenção para “${t.name}”. ${id==='spacing'?'Em quais monitores devemos validar a opção inicial?':'Quais limites devemos preservar na revisão deste tópico?'}`,{question:true,topic:id})
  }
  logEvent(id,'Intenção em análise','Discovery','sparkles','purple')
  showChat()
  notice('Intenção enviada ao Discovery · Simulação local')
}
function withdraw(id){
  delete state.requests[id]
  for(const msg of state.messages){
    if(msg.question&&msg.link===id)msg.closed=true
  }
  if(state.messages[state.reply]?.topic===id)state.reply=null
  state.messages.push({who:'Você',to:'Discovery',link:id,at:now(),body:'Retirei o pedido de análise. Vamos manter a revisão vigente.'})
  logEvent(id,'Pedido retirado','Você','undo-2','muted')
  render({latest:true})
  notice('Pedido retirado. O rascunho continua disponível.')
}
function send(){
  const body=state.composer.trim()
  if(!body){$('[data-message]')?.focus();return}
  const reply=state.messages[state.reply]
  const to=reply?.who||state.person
  const id=reply?.topic||state.link
  state.messages.push({who:'Você',at:now(),body,to,link:id})
  if(reply?.topic==='spacing'&&!reply.link){
    const match=body.toLowerCase().match(/\bcompacto\b|confortável/g)
    if(match?.length===1)state.drafts.spacing={values:[match[0]==='compacto'?'Compacto':'Confortável'],comment:body}
    else state.drafts.spacing={values:draft('spacing').values,comment:body}
    state.messages.push({who:'Discovery',at:now(),body:'Deixei sua resposta no rascunho de espaçamento para você conferir.',topic:'spacing'})
    logEvent('spacing','Resposta vinculada','Discovery','reply','purple')
  }else if(reply?.topic && state.requests[id]){
    if(id==='quality'&&/só|encerrar|apenas entender/i.test(body)&&!/janela|terminal|desktop/i.test(body)){
      reply.closed=true
      delete state.requests[id]
      state.messages.push({who:'Discovery',at:now(),link:id,body:'Consulta encerrada. A primeira entrega continua com o desconto percentual. A opção em reais fica para avaliação futura.'})
      logEvent(id,'Consulta encerrada','Discovery','circle-check','green')
    }else{
      state.messages.push({who:'Discovery',at:now(),link:id,body:'Vinculei sua resposta à análise. A definição vigente continua intacta.'})
    }
  }else{
    const responses={
      Favo:'Posso coordenar o próximo passo. Para retomar o briefing, selecione o Discovery na conversa.',
      Discovery:'O briefing continua aberto. A próxima decisão é o espaçamento inicial da janela.',
      Design:'Para a janela do balcão, sugiro conferir a legibilidade dos preços e a ordem de foco nos campos.',
      Engenharia:'A janela e o terminal devem usar a mesma regra de desconto. Posso verificar quais componentes precisam de revisão.',
      Testes:'Podemos comparar o resultado de R$ 100,00 com 10% de desconto nas duas versões e repetir a conta com uma entrada inválida.'
    }
    state.messages.push({who:to,at:now(),body:responses[to],topic:id||(to==='Discovery'?'spacing':undefined)})
  }
  state.composer=''
  state.reply=null
  state.link=null
  showChat(true)
}
function closeDialog(){if(modal.open)modal.close()}
function dialog(titleText,body,wide=false){
  modal.className=wide?'wide':''
  modal.innerHTML=`<div class="modal-head"><h2>${titleText}</h2><div class="grow"></div>${btn('close','x','Fechar')}</div><div class="modal-body scroll">${body}</div>`
  modal.setAttribute('aria-label',titleText)
  if(!modal.open)modal.showModal()
}
function options(i){
  const {label,options:items}=topics[state.id].fields[i]
  const chosen=draft(state.id).values[i]
  dialog(label,`<div class="option-list">${items.map(v=>`<label><input type="checkbox" value="${esc(v)}" ${chosen.includes(v)?'checked':''}>${esc(v)}</label>`).join('')}</div>
    <div class="actions">${rowButton('close','','Cancelar')}<div class="grow"></div>${rowButton('applyOptions','check','Aplicar',i,'primary')}</div>`)
}
function searchList(query=''){
  const normalize = s=>s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'')
  const result=[
    ...layouts.map(([id,n,g])=>['layout',id,g,n,'Protótipo']),
    ...ids.map(id=>['topic',id,topics[id].icon,topics[id].name,groupOf(id).name]),
    ['dialog','equipe','users','Especialistas','Equipe'],['theme','','sun','Alternar tema','Preferências']
  ].filter(([,id,g,n,context])=>normalize(`${context} ${n} ${topics[id]?.question||''}`).includes(normalize(query)))
  return result.map(([a,id,g,n,context])=>`<button class="result" ${act(a,id)}>${icon(g,16)}${n}<span class="grow"></span><small>${context}</small></button>`).join('')||'<p>Nenhum resultado.</p>'
}
function openDialog(id){
  switch(id){
    case 'busca':
      dialog('Busca rápida',`<input type="search" aria-label="Buscar" placeholder="Buscar tópicos, protótipos e comandos…" id="search"><div class="results">${searchList()}</div>`)
      $('#search').focus()
      break
    case 'equipe':
      dialog('Especialistas',`<p>Escolha quem recebe suas próximas mensagens livres. As respostas vinculadas voltam a quem fez a pergunta.</p>
        ${Object.entries(people).slice(0,-1).map(([p,[,role]])=>`<button class="person" ${act('person',p)}>${avatar(p)}<div><b>${p}</b><small>${role}</small></div><span class="grow"></span>${state.person===p?icon('check',17):icon('message-square',16)}</button>`).join('')}`)
      break
    case 'preferencias':
      dialog('Exibição',`<p>O tema pode ser escolhido separadamente para cada protótipo.</p>
        <div class="setting">Tema<div class="choices">${['dark','light'].map((v,i)=>`<button ${act('theme',v)} class="${theme()===v?'chosen':''}">${['Escuro','Claro'][i]}</button>`).join('')}</div></div>
        <div class="setting">Densidade<div class="choices">${['normal','compact'].map((v,i)=>`<button ${act('density',v)} class="${state.density===v?'chosen':''}">${['Padrão','Compacta'][i]}</button>`).join('')}</div></div>
        <div class="setting">${rowButton('resetSizes','rotate-ccw','Restaurar painéis','','neutral')}${rowButton('dialog','keyboard','Atalhos','atalhos')}</div>`)
      break
    case 'guia':
      dialog('Cinco protótipos de IDE',`<p>Compare os modelos com o mesmo rascunho da calculadora. Arraste as divisórias para ajustar os painéis.</p>
        ${layouts.map(([key,n,g,desc],i)=>`<button class="person" ${act('layout',key)}>${icon(g,20)}<div><b>0${i+1} · ${n}</b><small>${desc}</small></div></button>`).join('')}
        <p>Simulação local com respostas de exemplo. Recarregar a página reinicia a entrevista e os rascunhos. Nenhum arquivo ou serviço é alterado.</p>`,true)
      break
    case 'atalhos':
      dialog('Atalhos do teclado', [['Alt + 1 a 5','Alternar protótipo'],['Ctrl + K','Buscar'],['Ctrl + B','Explorador'],['Ctrl + J','Conversa'],['F8','Foco na Bancada'],['Enter','Enviar mensagem'],['Shift + Enter','Nova linha na conversa'],['Esc','Fechar painel ou sair do foco']].map(([k,l])=>`<div class="setting">${l}<kbd>${k}</kbd></div>`).join(''))
      break
    case 'projeto':
      dialog('Calculadora de descontos',`<p>${topics.purpose.fields[0].value}</p><div class="setting">${icon('monitor')} Windows 11 <span class="grow"></span>${icon('terminal')} Terminal Linux</div>
        <p>Briefing · revisão 04 em entrevista com Discovery. A pergunta sobre espaçamento continua aberta.</p>${coverageBar()}
        <div class="actions">${rowButton('dialog','users','Especialistas','equipe','neutral')}<div class="grow"></div>${rowButton('resume','play','Retomar entrevista','','primary')}</div>`)
      break
  }
}
function handle(action,id,el){
  switch(action){
    case 'layout':return switchLayout(id)
    case 'left':return toggleLeft()
    case 'right':return toggleRight()
    case 'chat':if(state.layout==='entrevista')return toggleRight()
      if(state.layout==='bancada'&&rightVisible())return toggleRight()
      return showChat(true)
    case 'drawer':state.drawer=id;break
    case 'close':if(modal.open)return closeDialog()
      state.drawer=null;break
    case 'dialog':return openDialog(id)
    case 'theme':{
      state.themes[state.layout]=id||(theme()==='dark'?'light':'dark')
      if(modal.open&&!id)closeDialog()
      if(modal.open)openDialog('preferencias')
      break
    }
    case 'density':state.density=id;openDialog('preferencias');break
    case 'resetSizes':
      for(const side of ['left','right','bottom'])app.style.removeProperty('--'+side+'-size')
      state.hidden={};state.focusMode=false;state.dockClosed=false;closeDialog();break
    case 'focusMode':state.focusMode=!state.focusMode;break
    case 'tab':state.tab=id;break
    case 'fold':state.folds[id]=!state.folds[id];break
    case 'foldAll':{
      const collapse=groups.some((_,i)=>!state.folds[i])
      state.folds={};groups.forEach((_,i)=>state.folds[i]=collapse)
      break
    }
    case 'topic':return selectTopic(id)
    case 'openEditor':return selectTopic(id,true)
    case 'position':return selectTopic(ids[(ids.indexOf(state.id)+Number(id)+ids.length)%ids.length])
    case 'choose':recordDraft(Number(id),el.dataset.value);break
    case 'options':return options(Number(id))
    case 'applyOptions':{
      const values=$$('input:checked',modal).map(x=>x.value)
      if(!values.length){$('input',modal).focus();return}
      recordDraft(Number(id),values);closeDialog();break
    }
    case 'discard':return dialog('Descartar rascunho?',`<p>${contextName(id)} voltará à definição da revisão 04. Os demais tópicos serão preservados.</p>
      <div class="actions">${rowButton('close','','Cancelar')}<div class="grow"></div>${rowButton('confirmDiscard','rotate-ccw','Descartar',id,'primary')}</div>`)
    case 'confirmDiscard':return resetDraft(id)
    case 'analyze':return analyze(id)
    case 'withdraw':return withdraw(id)
    case 'requestChat':{
      showChat()
      const first=state.requests[id].firstMessage
      const target=$(`[data-msg="${first}"]`)
      target?.scrollIntoView({block:'start'})
      target?.classList.add('highlight')
      return
    }
    case 'dock':state.dockClosed=state.dock===id&&!state.dockClosed;state.dock=id;break
    case 'minDock':state.dockClosed=!state.dockClosed;break
    case 'person':state.person=id;closeDialog();return showChat(true)
    case 'resume':
      closeDialog()
      state.reply=state.messages.findIndex(m=>m.question&&m.topic==='spacing')
      state.link=null
      switchLayout('entrevista');selectTopic('spacing')
      if(narrow())state.drawer=null
      return showChat(true)
    case 'reply':state.reply=Number(id);state.link=null;return showChat(true)
    case 'attach':state.reply=null;state.link=state.id;return showChat(true)
    case 'unlink':state.reply=null;state.link=null;return showChat(true)
    case 'send':return send()
    case 'filter':state.filter=id;break
    case 'resetFilter':state.filter='Todos';state.scope='';break
    case 'diff':state.unified=id==='inline';break
    default:return
  }
  render()
}
document.addEventListener('click',e=>{
  if(e.target===modal){
    const {left,right,top,bottom}=modal.getBoundingClientRect()
    if(e.clientY<top||e.clientY>bottom||e.clientX<left||e.clientX>right)closeDialog()
    return
  }
  const el=e.target.closest('[data-action]')
  if(el)handle(el.dataset.action,el.dataset.id,el)
})
document.addEventListener('input',e=>{
  const el=e.target
  if(el.id==='search')$('.results').innerHTML=searchList(el.value)
  if(el.matches('[data-message]'))state.composer=el.value
  if(el.matches('[data-scope]')){state.scope=el.value;render()}
  if(el.matches('[data-comment],[data-field]')){
    recordDraft(el.matches('[data-comment]')?'comment':+el.dataset.field,el.value)
    const active=edited(state.id)
    for(const b of $$('[data-action="analyze"],[data-action="discard"]'))b.disabled=!active
    $('.draft-note').innerHTML=active?'<i class="unsaved"></i>Rascunho':''
    updateDraftIndicators()
  }
  if(el.matches('.option-list input'))$('[data-action="applyOptions"]').disabled=!$('input:checked',modal)
})
// Manter o campo e os alvos de clique estáveis enquanto o usuário escreve.
function updateDraftIndicators(){
  $('.draft-counter').textContent=draftCount()
  for(const item of $$('.leaf.selected, .stage.selected, .tab[data-id="editor"]')){
    const dot=$('.unsaved',item)
    if(edited(state.id)&&!dot){
      const mark='<i class="unsaved"></i>'
      if(item.matches('.leaf'))$('.status-symbol',item).insertAdjacentHTML('beforebegin',mark)
      else item.insertAdjacentHTML('beforeend',mark)
    }
    if(!edited(state.id))dot?.remove()
  }
  const selectedCell=$('.data-row.active td:nth-child(4)')
  if(selectedCell)selectedCell.innerHTML=proposedSummary(state.id)
  const counter=$('.filters [data-id="Rascunho"] span')
  if(counter)counter.textContent=draftIds().length
  const marks=$('.map-node[aria-pressed="true"] .map-marks')
  if(marks){
    const pencil=$('.map-draft',marks)
    if(edited(state.id)&&!pencil)marks.insertAdjacentHTML('afterbegin',`<span class="map-mark map-draft">${icon('pencil',13)}</span>`)
    if(!edited(state.id))pencil?.remove()
  }
}
document.addEventListener('keydown',e=>{
  if(e.isComposing)return
  if(modal.open){
    if(e.target.id==='search'&&e.key==='Enter')$('.result')?.click()
    return
  }
  let handled=true
  if(e.altKey&&/^[1-5]$/.test(e.key))switchLayout(layouts[Number(e.key)-1][0])
  else if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k')openDialog('busca')
  else if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='b')toggleLeft()
  else if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='j'){
    if(state.drawer==='chat'){state.drawer=null;render()}
    else if(state.layout==='bancada'&&rightVisible())toggleRight()
    else showChat(true)
  }else if(e.key==='Escape'){state.drawer=null;state.focusMode=false;render()}
  else if(e.key==='F8'&&state.layout==='bancada')handle('focusMode')
  else if(e.target.matches('[data-message]')&&e.key==='Enter'&&!e.shiftKey)send()
  else handled=false
  if(handled)e.preventDefault()
})
document.addEventListener('pointerdown',e=>{
  const side=e.target.dataset.grip
  if(!side||e.button!==0)return
  const grip=e.target
  const horizontal=side!=='bottom'
  const start=horizontal?e.clientX:e.clientY
  const size=horizontal?grip.parentElement.offsetWidth:grip.parentElement.offsetHeight
  grip.setPointerCapture(e.pointerId)
  document.body.classList.add('dragging')
  grip.onpointermove=ev=>{
    const delta=((horizontal?ev.clientX:ev.clientY)-start)*(side==='left'?1:-1)
    const min={left:210,right:300,bottom:88}[side]
    const max={left:375,right:570,bottom:Math.max(130,innerHeight*.48)}[side]
    app.style.setProperty('--'+side+'-size',Math.min(max,Math.max(min,size+delta))+'px')
  }
  grip.onlostpointercapture=()=>{
    grip.onpointermove=null
    document.body.classList.remove('dragging')
  }
})
window.addEventListener('hashchange',()=>{if(state.layout!==route())switchLayout(route())})
for(const threshold of [830,1120])matchMedia(`(min-width: ${threshold}px)`).addEventListener('change',()=>{
  state.drawer=null
  render()
})
render()
