'use strict'

// O histórico é local a uma conversa. Os identificadores permanecem estáveis ao trocar de janela.
function montarConversas(root,project,shell,{reference,caption,normalize}) {
  const $=(selector,base=root)=>base.querySelector(selector)
  const $$=(selector,base=root)=>[...base.querySelectorAll(selector)]
  const specialists=Object.keys(people).filter(name=>name!=='Você')
  const clock=()=>new Date().toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'})
  const summary=m=>m.body || m.blocks?.find(b=>b.kind==='text')?.text || m.reply?.answers[0]?.label || m.refs?.[0]?.titulo || ''
  function thread(name, person, history=[]) {
    const messages=history.map((m,id)=>({...m,id,refs:m.topic?[reference(m.topic)]:m.refs}))
    return {name,person,history:messages,text:'',refs:[],reply:null}
  }
  const main=$('.read-main'), browserArea=$('.read-browser'), pane=$('#chatPane')
  const conversations = project.chats.map(item=>({...thread(item.title,item.person,item.messages),sample:item.sample}))
  let current, returnTo
  const localPicker = $('#reviewDialog')
  const chatPicker = $('#conversationDialog')
  $('#chatPane').innerHTML = `
        <div id="dockHandle" role="separator" tabindex="0" aria-label="Largura da conversa" aria-orientation="vertical" aria-controls="chatPane" title="Arraste para redimensionar. Duplo clique restaura a largura."></div>
        <header>
          <button id="switchChat" aria-label="Escolher conversa"></button>
          <div class="grow"></div>
          ${btn('newChat','plus','Nova conversa com o Favo')}
          <button type="button" class="ib" id="dockSide"></button>
          ${btn('closeChat','x','Fechar conversa e voltar à leitura')}
        </header>
        <div id="chatPeople"></div>
        <div id="readMessages" class="scroll" role="log" aria-label="Mensagens"></div>
        <form id="readComposer">
          <div id="chatTargets" class="scroll" role="listbox" aria-label="Destinatário da mensagem" hidden></div>
          <div id="readRefs"></div>
          <textarea id="readText" rows="2" aria-label="Mensagem" aria-controls="chatTargets" aria-autocomplete="list"></textarea>
          <div class="read-tools">
            <button type="button" id="readTo" aria-haspopup="listbox" aria-controls="chatTargets" aria-expanded="false"></button>
            <button class="btn primary" type="submit">Enviar ${icon('send-horizontal',15)}</button>
          </div>
        </form>
  `
  const input=$('#readText'), sendButton=$('#readComposer button[type="submit"]')
  const messages=$('#readMessages'), toButton=$('#readTo'), targets=$('#chatTargets')

  function chooseConversation(id, opener) {
    closeTargets()
    const picker = id ? localPicker : chatPicker
    picker.cardId=id
    // O diálogo local pode continuar aberto enquanto outra janela cria conversas.
    picker.offered=conversations.slice()
    const toAttach = id ? reference(id) : null
    if (pane.hidden) returnTo = opener
    const labelId = picker.id+'Title'
    picker.setAttribute('aria-labelledby',labelId)
    picker.innerHTML = `
      <div class="modal-head">
        <h2 id="${labelId}">${toAttach?'Revisar com o '+esc(toAttach.curador):'Conversas do projeto'}</h2>
        <span class="grow"></span>${btn('cancelPicker','x','Cancelar')}
      </div>
      <div class="modal-body scroll">
        ${toAttach?`<p>${esc(caption(toAttach))}</p>`:''}
        <button class="person" ${act('pick','new')}>${icon('plus',18)}<b>Nova conversa</b></button>
        <div class="read-label">Conversas existentes</div>
        ${picker.offered.map((item,i)=>`${item.sample && !picker.offered[i-1]?.sample?'<div class="read-label">Exemplos de mensagens</div>':''}<button class="person" ${act('pick',i)}>
          ${avatar(destination(item),true)}<span>${esc(item.name)}<small>${item.text||item.reply?.text?'Rascunho · ':''}${item.history.length ? esc(summary(item.history.at(-1))) : 'Sem mensagens'}</small></span>
        </button>`).join('')}
      </div>`
    if (id) {
      browserArea.inert=true
      picker.parentElement.hidden=false
      picker.show()
    } else picker.showModal()
  }

  function openConversation(index,picker) {
    const toAttach = picker.cardId ? reference(picker.cardId) : null
    if (index === 'new') {
      current = thread(toAttach ? caption(toAttach) : 'Nova conversa',toAttach?.curador || 'Favo')
      conversations.unshift(current)
    } else current = picker.offered[index]
    if (toAttach && !current.refs.some(ref => ref.id===toAttach.id)) current.refs.push(toAttach)
    dismissPicker(picker)
    shell.showChat()
    showConversation()
    input.focus()
  }
  function dismissPicker(picker=localPicker) {
    if (picker === localPicker) browserArea.inert=false
    picker.offered=[]
    picker.close()
    picker.replaceChildren()
    if (picker === localPicker) picker.parentElement.hidden=true
  }
  function closeChat() {
    closeTargets()
    shell.hideChat()
    if (!returnTo?.isConnected || !main.contains(returnTo) || !returnTo.getClientRects().length) {
      returnTo = document.querySelector(shell.mobile()?'[data-action=mobileChat]':'#chats')
    }
    returnTo.focus({preventScroll:true})
  }

  // Uma revisão tem o curador como destino. Uma resposta tem o autor da pergunta.
  // Os dois preservam a seleção de mensagens livres até o envio ou cancelamento.
  const destination=t=>t.refs[0]?.curador || t.reply?.who || t.person
  const draft=()=>current.refs.length?current:current.reply||current
  const pending=m=>m.question&&!m.answered
  const onlyChoices=m=>m?.blocks?.some(block=>block.freeText===false)
  const bound=()=>current.refs.length>0 || !!current.reply
  function selected(m) {
    if (!pending(m)) return []
    return (m.blocks||[]).filter(b=>b.selected?.length).map(block=>{
      const choices=opcoesDoBloco(block).filter(option=>block.selected.includes(option.value))
      return {id:block.id,label:block.label,values:choices.map(o=>o.value),labels:choices.map(o=>o.label)}
    })
  }
  function updateSend() {
    const hasSelection=current.reply && selected(current.reply).length
    sendButton.disabled=!input.value.trim() && !current.refs.length && !hasSelection
  }

  function showComposer() {
    const person=destination(current)
    closeTargets()
    input.readOnly=!!onlyChoices(draft())
    input.value=input.readOnly?'':draft().text||''
    input.placeholder=input.readOnly?'Escolha uma das opções acima.':current.refs.length?'O que você gostaria de rever?':current.reply?.adjusting?'O que deve mudar na proposta?':current.reply?`Responder a ${person}…`:'Mensagem ou @ para escolher alguém…'
    toButton.disabled=bound()
    toButton.title=current.refs.length?'Revisão com o curador':current.reply?'Resposta ao autor da mensagem':'Escolher destinatário da conversa'
    toButton.innerHTML=`${avatar(person,true)}<span>Para ${esc(person)}</span>${icon(bound()?'lock-keyhole':'chevron-down',14)}`
    $('#readRefs').innerHTML=current.refs.length?current.refs.map(ref=>`<div class="read-ref">
      ${icon('paperclip',15)}<span>Briefing · ${esc(caption(ref))}</span>
      <button type="button" class="ib" ${act('forget',ref.id)} ${title('Remover referência de '+caption(ref))}>${icon('x')}</button>
    </div>`).join(''):current.reply||current.citation?`<div class="chat-answer">
      ${quote(current.reply||current.citation)}
      <button type="button" class="ib" ${act('unreply')} ${title('Voltar ao rascunho para '+current.person)}>${icon('x')}</button>
    </div>`:''
    updateSend()
  }
  function quote(origin) {
    return `<button type="button" class="chat-quote" ${act('jump',origin.id)} ${title('Ver mensagem de '+origin.who)}>
      ${icon('reply',14)}<b>${esc(origin.who)}</b><span>${esc(summary(origin))}</span></button>`
  }
  function responseBlock(block,message) {
    if (block.kind==='text') return `<p>${esc(block.text)}</p>`
    if (block.kind==='reference') return referenciaNaMensagem(reference(block.topic))
    if (message.answered || !['one','several'].includes(block.kind)) return ''
    const type=block.kind==='several'?'checkbox':'radio'
    // Cada formulário isola os botões de opção das demais perguntas no histórico.
    return `<form><fieldset class="read-block" ${current.refs.length?'disabled':''}>
      <legend>${esc(block.label)}</legend>
      ${opcoesDoBloco(block).map(({value,label})=>`<label>
        <input type="${type}" name="${esc(block.id)}" value="${esc(value)}" ${block.selected?.includes(value)?'checked':''}>
        ${esc(label)}</label>`).join('')}
    </fieldset></form>`
  }
  function showPeople() {
    const members=new Set(current.history.flatMap(m=>[m.who,m.to,m.consultedBy]))
    members.add(destination(current))
    const names=specialists.filter(s=>members.has(s))
    const count=current.history.filter(pending).length
    $('#chatPeople').innerHTML=`<div class="chat-members" ${title(names.join(', '))}>
      ${names.map(s=>avatar(s,true)).join('')}<span>${names.length} ${names.length===1?'especialista':'especialistas'}</span>
      </div><span class="grow"></span>
      ${current.history.some(m=>m.marked)?`<button ${act('bookmarks')} ${title('Mensagens marcadas')}>${icon('bookmark',15)}</button>`:''}
      ${count?`<button ${act('pendingQuestion')} ${title('Localizar pergunta em aberto')}>${icon('circle-dashed',14)}${count} ${count===1?'pendente':'pendentes'}</button>`:''}`
  }
  function options(list) {
    return `<div class="read-options">${list.map(text=>`<button ${act('answer',text)}>${esc(text)}</button>`).join('')}</div>`
  }
  function intro() {
    const person=destination(current)
    return `<div class="chat-intro">
      ${avatar(person)}<b>${person}</b><span>${people[person][1]}</span>
      ${current.refs.length?'<p>Escreva o que deseja rever no cartão anexado.</p>':
        person==='Favo'?`<p>Por onde vamos começar?</p>${options(['Iniciar o Briefing','Chamar Design'])}`:
        '<p>Envie uma mensagem para iniciar a conversa.</p>'}
    </div>`
  }
  function replyControl(m) {
    if (m===current.reply && !current.refs.length) return icon('pause',14)+' Pausar resposta'
    return icon('reply',14)+(m.text || selected(m).length?' Retomar resposta':' Responder')
  }
  function viewMessage(m) {
    const user=m.who==='Você', answered=m.answered
    const reply=current.history[m.reply?.message??m.citation]
    const active=!current.refs.length && current.reply===m
    const suggest=m.options && !current.refs.length && !answered &&
      (active || (!current.reply && m===current.history.at(-1) && m.who===current.person))
    return `<article class="read-message ${user?'chat-mine':''}" data-message="${m.id}" tabindex="-1">
      ${autorDaMensagem(m)}
      <div class="chat-body">
        ${m.simulation?`<div class="chat-transfer">${icon('flask-conical',15)} Simulação · ${esc(m.simulation)}</div>`:''}
        ${reply?quote(reply):''}
        ${m.consultedBy?consultaNaMensagem(m):''}
        ${m.body?`<p>${esc(m.body)}</p>`:''}
        ${(m.refs||[]).map(referenciaNaMensagem).join('')}
        ${(m.blocks||[]).map(block=>responseBlock(block,m)).join('')}
        ${(m.reply?.answers||[]).map(answer=>`<p><b>${esc(answer.label)}</b> · ${esc(answer.labels.join(', '))}</p>`).join('')}
        ${suggest?options(m.options):''}
        ${m.offerProposal?rowButton('showProposal','git-compare','Ver proposta',m.id,'neutral msg-preview'):''}
        ${m.proposal?propostaNaMensagem(m,current.refs.length):''}
        ${m.transfer?`<div class="chat-transfer">${icon('route',15)} Transferência · ${m.who} ${icon('arrow-right',14)} ${m.transfer}</div>`:''}
        ${user?'':`<footer class="msg-tools">
          ${answered?`<span class="chat-resolved">${icon('check-check',14)} Respondida</span>`:
            `<button class="${m.question?'chat-respond':'msg-reply'}" ${act('replyMessage',m.id)} ${current.refs.length?'disabled':''}>${replyControl(m)}</button>`}
          <button ${act('copyMessage',m.id)} title="Copiar mensagem">${icon('copy',14)} Copiar</button>
          <button ${act('markMessage',m.id)} title="Marcar mensagem" aria-pressed="${!!m.marked}">${icon('bookmark',14)} ${m.marked?'Marcada':'Marcar'}</button>
        </footer>`}
      </div></article>`
  }
  function showConversation(keepScroll=false) {
    const top=messages.scrollTop
    $('#switchChat').innerHTML=`${icon('messages-square',17)}<b>${esc(current.name)}</b>${icon('chevron-down',16)}`
    showPeople()
    messages.innerHTML=current.history.map(viewMessage).join('') || intro()
    showComposer()
    messages.scrollTop=keepScroll?top:messages.scrollHeight
  }
  messages.addEventListener('toggle',event=>{
    if (event.target.matches('details.chat-consult')) {
      current.history[event.target.closest('article').dataset.message].expanded=event.target.open
    }
  },true)

  // Seletor e @ atuam no mesmo rascunho. A escolha não produz um turno.
  let mention=null, cursor=0, choices=[]
  function closeTargets() {
    targets.hidden=true
    mention=null
    toButton.setAttribute('aria-expanded','false')
    input.removeAttribute('aria-activedescendant')
  }
  function highlight(index) {
    cursor=(index+choices.length)%choices.length
    const buttons=$$('button',targets)
    buttons.forEach((node,i)=>node.setAttribute('aria-selected',i===cursor))
    buttons[cursor].scrollIntoView({block:'nearest'})
    input.setAttribute('aria-activedescendant',buttons[cursor].id)
  }
  function openTargets(token=null) {
    if (bound()) return closeTargets()
    mention=token
    const query=normalize(token?.query||'')
    const matches=specialists.filter(name=>normalize(name).startsWith(query))
    choices=matches.length?matches:specialists.filter(name=>normalize(people[name][1]).includes(query))
    if (!choices.length) return closeTargets()
    targets.innerHTML=`<div>Enviar para</div>`+choices.map((name,i)=>`<button type="button" role="option" tabindex="-1"
      id="chatTarget-${i}" ${act('direct',name)}>
      ${avatar(name)}<span><b>${name}</b><small>${people[name][1]}</small></span>${current.person===name?icon('check',17):''}
    </button>`).join('')
    targets.hidden=false
    toButton.setAttribute('aria-expanded','true')
    input.focus({preventScroll:true})
    highlight(token?0:Math.max(0,choices.indexOf(current.person)))
  }
  function direct(person) {
    if (bound()) return
    let caret=input.selectionStart
    if (mention) {
      const {start,end}=mention
      current.text=input.value.slice(0,start)+input.value.slice(end)
      caret=start
    }
    current.person=person
    showConversation(true)
    input.focus()
    input.setSelectionRange(caret,caret)
  }
  function findMention() {
    if (bound()||input.selectionStart!==input.selectionEnd) return closeTargets()
    const pos=input.selectionStart
    const prefix=input.value.slice(0,pos)
    if (prefix.split('\x60').length%2===0) return closeTargets()
    const match=/(?:^|\s)@([\p{L}\p{M}_-]*)$/u.exec(prefix)
    if (!match) return closeTargets()
    openTargets({query:match[1],start:pos-1-match[1].length,end:pos+/^[\p{L}\p{M}_-]*/u.exec(input.value.slice(pos))[0].length})
  }
  input.addEventListener('input',event=>{
    draft().text=input.value
    updateSend()
    if (event.isComposing) return
    if (!bound()) {
      const prefix=/^@(\S+)\s+/u.exec(input.value)
      const exact=prefix && specialists.find(name=>normalize(name)===normalize(prefix[1]))
      if (exact) {
        mention={start:0,end:prefix[0].length}
        direct(exact)
        input.setSelectionRange(input.value.length,input.value.length)
        return
      }
    }
    findMention()
  })
  input.addEventListener('keydown',event=>{
    if (event.isComposing) return
    if (!targets.hidden) {
      if (event.key==='ArrowDown'||event.key==='ArrowUp') highlight(cursor+(event.key==='ArrowDown'?1:-1))
      else if (event.key==='Enter'||event.key==='Tab') direct(choices[cursor])
      else if (event.key==='Escape') closeTargets()
      else {
        if (!mention || ['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) closeTargets()
        return
      }
      event.stopPropagation()
      event.preventDefault()
    } else if (event.key==='Enter' && !event.shiftKey) {
      event.preventDefault()
      if (!sendButton.disabled) $('#readComposer').requestSubmit()
    }
  })
  toButton.onclick=()=>targets.hidden?openTargets():closeTargets()
  targets.onpointerdown=event=>{if (event.pointerType==='mouse') event.preventDefault()}
  document.addEventListener('pointerdown',event=>{
    if (!targets.hidden && !targets.contains(event.target) && !toButton.contains(event.target)) closeTargets()
  })
  input.addEventListener('blur',event=>{
    if (!targets.contains(event.relatedTarget) && event.relatedTarget!==toButton) closeTargets()
  })

  let lastQuestion
  function jump(id) {
    const item=$('[data-message="'+id+'"]',messages)
    if (!item) return
    item.scrollIntoView({block:'center'})
    item.focus({preventScroll:true})
    lastQuestion=current.history[id]
  }
  function nextPending() {
    const list=current.history.filter(pending)
    jump(list[(list.indexOf(lastQuestion)+1)%list.length].id)
  }
  function bindReply(m) {
    if (current.refs.length) return
    if (current.reply && current.reply!==m) {
      current.reply.paused=true
      current.reply.adjusting=false
    }
    current.citation=null
    current.reply=m
    showConversation(true)
    input.focus()
  }
  function panel(heading,body) {
    closeTargets()
    chatPicker.setAttribute('aria-labelledby','messagePanelHeading')
    chatPicker.innerHTML=`<div class="modal-head"><h2 id="messagePanelHeading">${esc(heading)}</h2>
      <div class="grow"></div>${btn('cancelPicker','x','Fechar')}</div>
      <div class="modal-body scroll">${body}</div>`
    if (!chatPicker.open) chatPicker.showModal()
  }
  function messageActions(m) {
    const item=(action,glyph,label)=>`<button class="person" ${act(action,m.id)}>${icon(glyph,18)} ${label}</button>`
    panel('Ações da mensagem',`<div class="msg-menu">
      ${!bound()?item('citeMessage','quote','Citar no prompt')+item('forwardMessage','send','Encaminhar para…'):''}
      ${item('copyMessage','copy','Copiar mensagem')}
      ${item('markMessage','bookmark',m.marked?'Remover marcação':'Marcar mensagem')}
      ${item('branchMessage','git-fork','Ramificar conversa')}
      ${item('messageDetails','badge-info','Ver detalhes')}
    </div>`)
  }
  function details(m) {
    const items=[
      ['Projeto',project.briefing.projeto],['Conversa',current.name],
      ['Autor',m.who],['Destinatário',m.to||m.consultedBy||'Você'],
      ['Horário',m.at],['Origem',m.consultedBy?'Consulta de '+m.consultedBy:'Simulação local'],
      ['Referência',m.refs?.[0] && caption(m.refs[0])],['Decisão',m.proposal?.status]
    ]
    panel('Detalhes da mensagem',`<dl class="msg-info">${items.filter(([,v])=>v).map(([key,v])=>
      `<dt>${esc(key)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>`)
  }
  function branch(m) {
    const copy=structuredClone(current.history.slice(0,m.id+1))
    for (const item of copy) {
      if (item.answeredBy>m.id) {
        item.answered=false
        delete item.answeredBy
      }
      item.text=''
      item.adjusting=false
      item.marked=false
      for (const block of item.blocks||[]) delete block.selected
    }
    current=thread('Ramo · '+current.name,m.transfer||m.consultedBy||m.to||m.who,copy)
    conversations.unshift(current)
    resume()
  }
  let noticeTimer
  function notifyChat(text) {
    const notice=document.querySelector('#notice')
    notice.textContent=text
    notice.classList.add('show')
    clearTimeout(noticeTimer)
    noticeTimer=setTimeout(()=>notice.classList.remove('show'),2200)
  }
  async function copyMessage(m) {
    const value=textoDaMensagem(m)
    try {
      if (!navigator.clipboard) throw new Error()
      await navigator.clipboard.writeText(value)
    } catch {
      // Alguns navegadores não oferecem a API da área de transferência por HTTP na LAN.
      const field=document.createElement('textarea')
      field.value=value
      field.style.position='fixed'
      field.style.opacity='0'
      document.body.append(field)
      field.select()
      let copied=false
      try {copied=document.execCommand('copy')} finally {field.remove()}
      if (!copied) {
        panel('Copiar mensagem',`<textarea readonly aria-label="Texto da mensagem" rows="7">${esc(value)}</textarea>`)
        $('textarea',chatPicker).select()
        return
      }
    }
    notifyChat('Mensagem copiada')
  }
  function decide(m,result) {
    if (!m.proposal || m.proposal.status) return
    m.proposal.status=result
    if (current.reply===m) current.reply=null
    showConversation(true)
    notifyChat(result+' na simulação. O Briefing permanece intacto.')
  }
  messages.addEventListener('change',event=>{
    const field=event.target
    if (!field.matches('.read-block input')) return
    const m=current.history[field.closest('article').dataset.message]
    const block=m.blocks.find(b=>b.id===field.name)
    block.selected=$$('input:checked',field.closest('fieldset')).map(el=>el.value)
    if (m!==current.reply) {
      const atEnd=messages.scrollHeight-messages.clientHeight-messages.scrollTop<3
      // O usuário pode escrever antes de marcar opções da última pergunta.
      if (!current.reply && !m.text && !onlyChoices(m) && m===current.history.at(-1) && current.person===m.who) {
        m.text=current.text
        current.text=''
      }
      if (current.reply) current.reply.paused=true
      current.reply=m
      for (const button of $$('.chat-respond',messages)) {
        const origin=current.history[button.dataset.id]
        button.innerHTML=replyControl(origin)
      }
      for (const options of $$('.read-options',messages)) options.hidden=true
      showPeople()
      showComposer()
      if (atEnd) messages.scrollTop=messages.scrollHeight
    } else updateSend()
  })

  $('#readComposer').addEventListener('submit',event=>{
    event.preventDefault()
    if (sendButton.disabled || !targets.hidden) return
    const {history,refs}=current
    const last=history.at(-1)
    // Uma nova mensagem livre não confirma escolhas que o usuário deixou em espera.
    const implicit=last?.blocks && !onlyChoices(last) && !last.paused && !current.citation && last.who===current.person
    const source=refs.length?null:current.reply || (implicit?last:null)
    const reply=source?{message:source.id,author:source.who,answers:selected(source)}:null
    const outgoing={who:'Você',to:destination(current),body:input.value.trim(),refs,reply,citation:refs.length?null:current.citation?.id}
    const add=m=>history.push({...m,id:history.length,at:clock()})
    if (current.name==='Nova conversa' && !history.length) current.name=outgoing.body.slice(0,54)||refs[0]?.titulo||current.name
    add(outgoing)
    if (source?.question) {
      source.answered=true
      source.answeredBy=history.length-1
    }
    draft().text=''
    if (refs.length) current.person=outgoing.to
    current.reply=null
    current.refs=[]
    current.citation=null
    if (source?.adjusting) {
      source.adjusting=false
      source.proposal.status='Ajustes solicitados'
      add({who:source.who,body:'Recebi o pedido de ajustes. A proposta fica em aberto para revisão e o Briefing continua na versão vigente.'})
    } else for (const turn of simularTurno(project,outgoing,source)) {
      add(turn)
      if (turn.transfer) current.person=turn.transfer
    }
    showConversation()
    input.focus()
  })
  $('#switchChat').onclick = event=>chooseConversation(null,event.currentTarget)
  localPicker.addEventListener('cancel',event=>{event.preventDefault();dismissPicker()})
  chatPicker.addEventListener('close',()=>{ if (!chatPicker.open) chatPicker.replaceChildren() })
  root.addEventListener('click',event=>{
    const button=event.target.closest('[data-action]')
    if (!button) return
    const {action,id} = button.dataset
    const m=current?.history[id]
    switch (action) {
      case 'profile': panel('Especialista',fichaDoEspecialista(id,bound()));break
      case 'talkHere': dismissPicker(chatPicker);direct(id);break
      case 'moreMessage': messageActions(m);break
      case 'messageDetails': details(m);break
      case 'citeMessage':
      case 'forwardMessage':
        dismissPicker(chatPicker)
        current.citation=m
        showComposer()
        input.focus()
        if (action==='forwardMessage') openTargets()
        break
      case 'branchMessage': dismissPicker(chatPicker);branch(m);break
      case 'copyMessage':
        if (chatPicker.open) dismissPicker(chatPicker)
        copyMessage(m)
        break
      case 'markMessage':
        if (chatPicker.open) dismissPicker(chatPicker)
        m.marked=!m.marked
        showConversation(true)
        break
      case 'bookmarks':
        panel('Mensagens marcadas',current.history.filter(item=>item.marked).map(item=>
          `<button class="person" ${act('markedMessage',item.id)}>${avatar(item.who,true)}<span>${esc(item.who)}<small>${esc(summary(item))}</small></span></button>`).join(''))
        break
      case 'markedMessage': dismissPicker(chatPicker);jump(+id);break
      case 'showProposal':
        m.offerProposal=false
        current.history.push({...propostaDeIdiomas(),id:current.history.length,at:clock(),refs:[reference('languages')]})
        showConversation()
        break
      case 'acceptExample': decide(m,'Proposta aceita');break
      case 'declineExample': decide(m,'Proposta recusada');break
      case 'adjustExample':
        m.adjusting=true
        bindReply(m)
        break
      case 'direct': direct(id);break
      case 'jump': jump(+id);break
      case 'pendingQuestion': nextPending();break
      case 'replyMessage': {
        const source=current.history[id]
        bindReply(source===current.reply?null:source)
        break
      }
      case 'unreply': bindReply(null);break
      case 'newChat': startWith('Favo','Nova conversa');break
      case 'pick': openConversation(id,button.closest("dialog"));break
      case 'cancelPicker': dismissPicker(button.closest('dialog'));break
      case 'closeChat': closeChat();break
      case 'forget':
        current.refs = current.refs.filter(ref=>ref.id!==id)
        showConversation(true)
        input.focus()
        break
      case 'answer':
        input.value = input.value + (input.value && !input.value.endsWith(' ') ? ' ' : '') + id
        input.dispatchEvent(new Event('input'))
        input.focus()
        break
      case 'locate':
        if (shell.mobile()) closeChat()
        shell.goToCard(id)
        break
    }
  })
  function resume() {
    if (!current) current=conversations[0]
    shell.showChat()
    showConversation()
    input.focus()
  }
  function startWith(person,name=person) {
    current=thread(name,person)
    conversations.unshift(current)
    resume()
  }
  return {
    closeChat,dismissPicker,resume,startWith,
    openSample(key) {
      if (chatPicker.open) dismissPicker(chatPicker)
      if (localPicker.open) dismissPicker()
      current=conversations.find(item=>item.sample===(key==='perfil'?'consulta':key))
      resume()
      // Mostra o pedido que motivou o exemplo mesmo quando a janela é baixa.
      messages.scrollTop=0
      if (key==='perfil') panel('Especialista',fichaDoEspecialista('Discovery',bound()))
    },
    choose:trigger=>chooseConversation(null,trigger),
    review:chooseConversation
  }
}
