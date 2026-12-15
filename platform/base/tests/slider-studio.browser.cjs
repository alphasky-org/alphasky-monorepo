// Render the Blade fixture produced by SliderStudioTest.php with the installed CMS stylesheet.
const { chromium } = require('playwright')
const fs = require('node:fs')
const assert = require('node:assert/strict')
const [host, dir] = process.argv.slice(2)
;(async () => {
  const browser = await chromium.launch()
  try {
    for (const lang of ['ar','en']) {
      const rtl = lang === 'ar'
      const page = await browser.newPage({viewport:rtl?{width:390,height:844}:{width:1440,height:920}})
      const errors = []
      page.on('pageerror',error=>errors.push(error.message))
      await page.route('**/*', route => {
        if (route.request().resourceType() === 'image') return route.fulfill({contentType:'image/svg+xml',
          body:'<svg xmlns="http://www.w3.org/2000/svg" width="720" height="420"><rect width="720" height="420" fill="#155e75"/></svg>'})
        return route.abort()
      })
      const html = fs.readFileSync(dir+'/'+lang+'.html','utf8')
      await page.setContent('<!doctype html><html lang="'+lang+'" dir="'+(rtl?'rtl':'ltr')+'"><main class="container-xl py-3">'+html+'</main></html>')
      await page.addStyleTag({path:host+'/public/vendor/core/core/base/css/core'+(rtl?'.rtl':'')+'.css'})
      await page.selectOption('select',rtl?'ar_JO':'en_US')
      const frame = page.frameLocator('[data-template="wowy-hero"]:not([hidden]) iframe')
      await frame.locator('article').first().waitFor()
      assert.equal(await frame.locator('article').count(),3)
      await frame.locator('button[data-step="1"]').click({timeout:3500})
      await frame.locator('.as-photo-hero__dots a:nth-child(2)[aria-current=true]').waitFor({timeout:3000})
      await page.waitForTimeout(500)
      await page.locator('[data-choice="classic"]').click()
      assert.equal(await page.locator('form').isVisible(),false)
      await page.locator('[data-choice="wowy-hero"]').click()
      assert.equal(await page.locator('form').isVisible(),true)
      for (const [width,height] of (rtl?[[390,844],[844,390],[390,844]]:[[1440,920]])) {
        await page.setViewportSize({width,height})
        await page.waitForTimeout(450)
        const offset = await frame.locator('article').nth(1).evaluate(el=>Math.abs(el.getBoundingClientRect().left - el.parentElement.getBoundingClientRect().left))
        assert.ok(offset < 2, 'Active slide offset '+offset+' at '+width)
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth), 'Page overflow')
        assert.ok(await frame.locator('body').evaluate(el=>el.scrollWidth <= el.clientWidth+1), 'Frame overflow')
      }
      await frame.locator('.as-photo-hero__track').press('Home')
      await page.waitForTimeout(600)
      const visible = await frame.locator('article').first().evaluate(el=>Math.abs(el.getBoundingClientRect().left - el.parentElement.getBoundingClientRect().left)<2)
      assert.ok(visible, 'Slide did not align after rotation')
      await page.screenshot({path:dir+'/'+lang+'.png', fullPage:true})
      assert.deepEqual(errors,[])
      console.log('PASS',lang,'comparison, navigation and responsive layout')
      await page.close()
    }
  } finally { await browser.close() }
})().catch(error=>{console.error(error);process.exitCode=1})
