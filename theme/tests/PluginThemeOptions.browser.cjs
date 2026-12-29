// node PluginThemeOptions.browser.cjs HOST FIXTURE_DIR, after PluginThemeOptions.php
const assert = require('node:assert/strict')
const path = require('node:path')
const fs = require('node:fs')
const [host, fixtures] = process.argv.slice(2)
const puppeteer = require(path.join(host, 'node_modules/puppeteer'))
const base = path.resolve(__dirname, '../../platform/base/public')
;(async () => {
    const browser = await puppeteer.launch({headless: true})
    try {
        for (const lang of ['ar', 'en']) {
            const page = await browser.newPage()
            await page.setViewport({width: lang === 'ar' ? 375 : 1280, height: 800})
            const errors = []
            page.on('pageerror', err => errors.push(err.message))
            await page.setOfflineMode(true)
            await page.setContent(fs.readFileSync(path.join(fixtures, 'options-' + lang + '.html'), 'utf8'))
            await page.addStyleTag({path: path.join(base, 'css', lang === 'ar' ? 'core.rtl.css' : 'core.css')})
            await page.addScriptTag({path: path.join(base, 'libraries/jquery.min.js')})
            await page.addScriptTag({path: path.resolve(__dirname, '../public/js/theme-options.js')})
            await page.waitForFunction(() => document.readyState === 'complete')
            await page.keyboard.press('Tab')
            assert.equal(await page.evaluate(() => document.activeElement.name), 'sample_toggle')
            await page.keyboard.press('Space')
            await page.waitForSelector('[data-option-when][hidden]', {timeout: 2500})
            assert.equal(await page.evaluate(() => document.querySelector('#sample_title').offsetHeight), 0)
            await page.keyboard.press('Space')
            await page.waitForSelector('[data-option-when]:not([hidden])', {timeout: 2500})
            await page.keyboard.press('Tab')
            assert.equal(await page.evaluate(() => document.activeElement.name), 'sample_title')
            assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth))
            assert.deepEqual(errors, [])
            await page.evaluate(() => Promise.all(document.getAnimations().map(animation => animation.finished)))
            await page.screenshot({path:path.join(fixtures, 'options-' + lang + '.png'),clip:{x:0,y:0,width:lang === 'ar'?375:650,height:183}})
            console.log('PASS', lang, 'keyboard, visibility, focus and width')
            await page.close()
        }
    } finally {
        await browser.close()
    }
})().catch(err => {console.error(err);process.exitCode = 1})
