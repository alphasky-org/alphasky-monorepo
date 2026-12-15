// Run after generating the two private HTML fixtures with DesignStudioTest.php.
const { chromium }=require('playwright-core')
const assert=require('node:assert/strict')
const path=require('node:path')
const [host,dir]=process.argv.slice(2)
;(async()=>{
  const browser=await chromium.launch({executablePath:process.env.CHROME})
  try{
    for(const lang of ['ar','en']){
      const width=lang==='ar'?390:1350
      const page=await browser.newPage({viewport:{width,height:870}})
      page.setDefaultTimeout(4500)
      const errors=[]
      page.on('pageerror',err=>errors.push(err.message))
      await page.addInitScript(()=>{
        window.SpeechRecognition=class{
          start(){
            this.onresult({results:[[{transcript:'كبّر الخط'}]]})
            this.onresult({results:[[{transcript:'كبّر الخط'}],[{transcript:'وخليه أزرق'}]]})
            this.onend()
          }
        }
      })
      let draft=null
      await page.route('**/*',r=>{
        const request=r.request()
        if(request.method()==='POST'){
          const body=request.postDataJSON()
          if(body.action==='save')draft={document:body.document,token:'test',base:0}
          return r.fulfill({json:{head:0,history:[{revision:0,document:{version:1,order:[],elements:[]}}],draft}})
        }
        const url=new URL(request.url())
        if(url.pathname==='/editor')return r.fulfill({path:path.join(dir,lang+'editor.html')})
        if(url.pathname.endsWith('css'))return r.fulfill({path:path.join(host,'public/vendor/core/core/base/css/core'+(lang==='ar'?'.rtl':'')+'.css')})
        if(url.pathname==='/')return r.fulfill({contentType:'text/html',body:'<!doctype html><html dir="'+(lang==='ar'?'rtl':'ltr')+'"><body><main><section><h2>First</h2><p>Intro</p></section><section><h2>Second</h2><p>Details</p></section></main><script>document.body.remove()</script></body></html>'})
        return r.abort()
      })
      await page.goto('https://cms.test/editor')
      const el=id=>page.locator('[data-id="'+id+'"]')
      const canvas=page.frameLocator('[data-id=draft]')
      await canvas.locator('h2').first().click()
      await el('voice').click()
      assert.equal(await el('command').inputValue(),'كبّر الخط وخليه أزرق')
      await el('apply').click()
      await page.waitForTimeout(520)
      assert.equal(Object.values(draft.document.elements)[0].color,'#2055ba')
      await el('compare').click()
      for(const size of [390,768,1366]){
        await el('device').selectOption(String(size))
        await page.waitForTimeout(100)
        const bounds=await el('draft').evaluate(e=>[e.getBoundingClientRect().width,e.parentElement.clientWidth,e.contentWindow.innerWidth])
        assert.ok(Math.abs(bounds[0]-Math.min(bounds[1],size))<2)
        assert.equal(bounds[2],size)
      }
      await el('device').selectOption('390')
      await page.waitForTimeout(280)
      assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth),width)
      assert.deepEqual(errors,[])
      await page.screenshot({path:path.join(dir,lang+'verified.png')})
      console.log(lang,'comparison, sandbox, sizes and simulated dictation OK')
    }
  }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1})
