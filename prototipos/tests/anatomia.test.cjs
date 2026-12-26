'use strict'

const {test,before,after}=require('node:test')
const assert=require('node:assert/strict')
const {pathToFileURL}=require('node:url')
const {readFileSync}=require('node:fs')
const path=require('node:path')
const {chromium}=require('playwright')

let browser
before(async()=>{browser=await chromium.launch({channel:'chrome',headless:true})})
after(async()=>browser?.close())

async function openExample(t,example,options={},prepare) {
  const page=await browser.newPage(options)
  const errors=[]
  page.setDefaultTimeout(4000)
  page.on('pageerror',error=>errors.push(error.message))
  t.after(async()=>{
    await page.close()
    assert.deepEqual(errors,[])
  })
  const url=pathToFileURL(path.resolve(__dirname,'../index.html'))
  url.hash='mensagem-'+example
  if (prepare) await prepare(page)
  await page.goto(url.href)
  await page.locator('#readText').waitFor()
  return page
}

test('No celular, idiomas, formato e comentário seguem em uma única mensagem',async t=>{
  const page=await openExample(t,'entrevista',{viewport:{width:390,height:844},isMobile:true,hasTouch:true})
  const messages=page.locator('.chat-mine')
  const before=await messages.count()
  await page.getByRole('checkbox',{name:'Português (Brasil)'}).check()
  await page.getByRole('checkbox',{name:'Árabe'}).check()
  await page.getByRole('radio',{name:'Manter o formato brasileiro'}).check()
  await page.locator('#readText').fill('Preservar o terminal.')
  assert.equal(await messages.count(),before)
  await page.locator('#readComposer button[type=submit]').tap()
  assert.equal(await messages.count(),before+1)
  const answer=await messages.last().innerText()
  for (const text of ['Português (Brasil)','Árabe','Manter o formato brasileiro','Preservar o terminal.']) {
    assert.ok(answer.includes(text),text)
  }
})

test('O Discovery atual aceita uma resposta textual sobre o espaçamento sem alterar o Briefing',async t=>{
  const page=await openExample(t,'executor')
  const briefing=page.locator('#readResults')
  const before=await briefing.textContent()
  const chat=page.locator('#readMessages')
  assert.equal(await briefing.locator('#card-spacing.selected-card').count(),1)
  assert.ok(await chat.getByText('Simulação · Pacote atual').isVisible())
  assert.match(await chat.innerText(),/compacto ou confortável/i)
  assert.equal(await chat.locator('input').count(),0)
  await page.locator('#readText').fill('Começar no compacto para os monitores do balcão.')
  await page.locator('#readComposer button[type=submit]').click()
  assert.match(await chat.locator('.chat-mine').innerText(),/Começar no compacto/)
  assert.equal(await chat.locator('.chat-resolved').count(),1)
  assert.match(await chat.locator('.read-message').last().innerText(),/Recebi sua resposta sobre o espaçamento/)
  assert.equal(await briefing.textContent(),before)
})

test('O exemplo experimental preserva o valor de opção e exibe o rótulo junto ao comentário',async t=>{
  const page=await openExample(t,'blocos',{viewport:{width:390,height:844},isMobile:true,hasTouch:true})
  const briefing=page.locator('#readResults')
  const before=await briefing.textContent()
  const chat=page.locator('#readMessages')
  assert.ok(await chat.getByText('Simulação · Blocos experimentais').isVisible())
  assert.equal(await chat.locator('[data-action=locate][data-id=spacing]').count(),1)
  const option=chat.getByRole('radio',{name:'Confortável'})
  assert.equal(await option.inputValue(),'confortavel')
  await option.check()
  await page.locator('#readText').fill('Manter a opção de trocar depois.')
  assert.equal(await chat.locator('.chat-mine').count(),0)
  await page.locator('#readComposer button[type=submit]').tap()
  const answer=await chat.locator('.chat-mine').innerText()
  assert.match(answer,/Confortável/)
  assert.doesNotMatch(answer,/confortavel|\[object Object\]/)
  assert.match(answer,/Manter a opção de trocar depois\./)
  assert.equal(await chat.locator('.chat-resolved').count(),1)
  assert.match(await chat.locator('.read-message').last().innerText(),/Recebi sua resposta sobre o espaçamento/)
  assert.equal(await briefing.textContent(),before)
})

test('Uma pergunta sem texto livre mantém o rascunho separado da seleção',async t=>{
  const page=await openExample(t,'blocos',{},async page=>{
    const sample=readFileSync(path.resolve(__dirname,'../discovery-exemplos.js'),'utf8')
    await page.route('**/discovery-exemplos.js',route=>route.fulfill({
      contentType:'text/javascript',
      body:sample+"\nexemplosDiscovery.blocos.find(b=>b.type==='choice').freeText=false"
    }))
  })
  const input=page.locator('#readText')
  await input.fill('Outra ideia para o terminal.')
  await page.getByRole('radio',{name:'Compacto'}).check()
  assert.equal(await input.isEditable(),false)
  assert.equal(await input.inputValue(),'')
  await page.locator('#readComposer button[type=submit]').click()
  const answer=await page.locator('#readMessages .chat-mine').innerText()
  assert.match(answer,/Compacto/)
  assert.doesNotMatch(answer,/Outra ideia/)
  assert.equal(await input.isEditable(),true)
  assert.equal(await input.inputValue(),'Outra ideia para o terminal.')
})

test('Expandir e recolher a consulta mantém o destinatário Discovery',async t=>{
  const page=await openExample(t,'consulta')
  const details=page.locator('details.chat-consult')
  const initial=await details.evaluate(node=>node.open)
  for (const expected of [!initial,initial]) {
    await details.locator('summary').click()
    assert.equal(await details.evaluate(node=>node.open),expected)
    assert.match(await page.locator('#readTo').innerText(),/Discovery/)
  }
})

test('A ficha troca o destinatário sem apagar o rascunho ou criar outra conversa',async t=>{
  const page=await openExample(t,'consulta')
  const input=page.locator('#readText')
  await input.fill('Quero rever a ordem de foco.')
  await page.getByRole('button',{name:'Ver perfil de Design',exact:true}).click()
  await page.getByText('Ver atribuições').click()
  assert.ok(await page.locator('.msg-profile ul').isVisible())
  await page.getByRole('button',{name:'Conversar com Design'}).click()
  assert.match(await page.locator('#readTo').innerText(),/Design/)
  assert.equal(await input.inputValue(),'Quero rever a ordem de foco.')
  assert.match(await page.locator('#switchChat').innerText(),/Consulta sobre RTL/)
})

test('As três colunas da proposta continuam legíveis em painéis estreitos',async t=>{
  const page=await openExample(t,'proposta')
  for (const width of [320,390,510,1200]) {
    await page.setViewportSize({width,height:844})
    const table=page.locator('.chat-proposal table')
    await table.waitFor()
    const fits=await table.evaluate(node=>{
      const bounds=node.parentElement.getBoundingClientRect()
      return [...node.querySelectorAll('th,td')].every(cell=>{
        const rect=cell.getBoundingClientRect()
        return rect.width>50 && rect.right<=bounds.right && cell.scrollWidth<=cell.clientWidth+1
      })
    })
    assert.ok(fits,'Largura da janela em pixels '+width)
  }
})

for (const [action,result] of [['Aceitar proposta','Proposta aceita'],['Recusar','Proposta recusada']]) {
  test(action+' registra a decisão uma vez e preserva o Briefing',async t=>{
    const page=await openExample(t,'proposta')
    const briefing=page.locator('#readResults')
    const before=await briefing.textContent()
    const proposal=page.locator('.chat-proposal')
    await proposal.getByRole('button',{name:action}).click()
    assert.ok((await page.locator('#readMessages').innerText()).includes(result))
    assert.equal(await proposal.getByRole('button',{name:/Aceitar proposta|Solicitar ajustes|Recusar/}).count(),0)
    assert.equal(await briefing.textContent(),before)
  })
}

test('Solicitar ajustes prepara o rascunho e aguarda o envio ao Discovery',async t=>{
  const page=await openExample(t,'proposta')
  const messages=page.locator('.chat-mine')
  const before=await messages.count()
  await page.locator('.chat-proposal').getByRole('button',{name:'Solicitar ajustes'}).click()
  assert.ok(await page.locator('#readText:focus').isVisible())
  assert.match(await page.locator('#readTo').innerText(),/Discovery/)
  await page.locator('#readText').fill('Rever apenas a direção de escrita.')
  assert.equal(await messages.count(),before)
  await page.locator('#readComposer button[type=submit]').click()
  assert.equal(await messages.count(),before+1)
  assert.match(await messages.last().innerText(),/Rever apenas a direção de escrita/)
})
