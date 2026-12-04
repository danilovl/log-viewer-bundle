// node shoot.cjs <baseUrl> <readmeDir> [only]
// Pages are shot on a 2560px wide screen into <readmeDir>/origin/, then downscaled to 1000px into <readmeDir>/.
// Started by readme/demo/run.sh, see README.md next to this file.
const { chromium } = require('playwright')
const fs = require('fs')

const BASE = process.argv[2]
const OUT = process.argv[3]
const ONLY = process.argv[4] || ''
const WIDTH = 2560 // screen width, same as readme/origin/
const README_WIDTH = 1000
const FEATURE_WIDTH = 1440 // the features collage is laid out narrower so the cut-outs stay readable
const ORIGIN = OUT + '/origin'
const APP = BASE + '/danilovl/log-viewer'
const PARTS = '/tmp/parts' // pieces of the features collage, not written to the README folder

const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

async function newPage(browser, { theme = 'light', storage = {}, width = WIDTH, height = 1300, dpr = 1 } = {}) {
  const context = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: dpr, timezoneId: 'Europe/Prague' })
  await context.addInitScript(([theme, storage]) => {
    if (sessionStorage.getItem('__seeded')) return
    sessionStorage.setItem('__seeded', '1')
    localStorage.setItem('danilovl.log_viewer.theme', theme)
    localStorage.setItem('danilovl.log_viewer.locale', 'en')
    for (const [k, v] of Object.entries(storage)) localStorage.setItem(k, v)
  }, [theme, storage])
  const page = await context.newPage()
  page.on('pageerror', (e) => console.log('pageerror:', e.message))
  return page
}

async function settle(page, ms = 1200) {
  await page.waitForLoadState('networkidle').catch(() => {})
  await sleep(ms)
}

async function shot(page, name) {
  // grow the viewport to the content height so the sidebar spans the whole image
  const h = await page.evaluate(() => Math.max(document.documentElement.scrollHeight, document.body.scrollHeight))
  await page.setViewportSize({ width: WIDTH, height: Math.ceil(h) })
  await sleep(800)
  await page.screenshot({ path: `${ORIGIN}/${name}.png`, animations: 'disabled' })
  await downscale(name)
}

let scaler = null
// origin/<name>.png -> <name>.png, README_WIDTH wide, halving steps keep text crisp
async function downscale(name) {
  const b64 = fs.readFileSync(`${ORIGIN}/${name}.png`).toString('base64')
  const out = await scaler.evaluate(async ([b64, width]) => {
    const img = new Image()
    img.src = 'data:image/png;base64,' + b64
    await img.decode()
    const resize = (src, w, h) => {
      const c = document.createElement('canvas')
      c.width = w
      c.height = h
      const ctx = c.getContext('2d')
      ctx.imageSmoothingEnabled = true
      ctx.imageSmoothingQuality = 'high'
      ctx.drawImage(src, 0, 0, w, h)
      return c
    }
    let c = resize(img, img.naturalWidth, img.naturalHeight)
    while (c.width / 2 >= width) c = resize(c, Math.round(c.width / 2), Math.round(c.height / 2))
    c = resize(c, width, Math.round((c.height * width) / c.width))
    return c.toDataURL('image/png').split(',')[1]
  }, [b64, README_WIDTH])
  fs.writeFileSync(`${OUT}/${name}.png`, Buffer.from(out, 'base64'))
  console.log('saved', name)
}

async function structure() {
  const res = await fetch(APP + '/api/structure')
  const tree = await res.json()
  const files = []
  const walk = (nodes) => nodes.forEach((n) => { (n.files || []).forEach((f) => files.push(f)); walk(n.folders || []) })
  walk(tree)
  return files
}

const want = (n) => !ONLY || ONLY.split(',').includes(n)

;(async () => {
  const files = await structure()
  const byName = (n) => files.find((f) => f.name === n)
  const prod = byName('prod.log')
  const allIds = JSON.stringify(files.map((f) => f.id))
  const browser = await chromium.launch()
  fs.mkdirSync(ORIGIN, { recursive: true })
  scaler = await (await browser.newContext()).newPage()

  if (want('dashboard')) {
    const page = await newPage(browser)
    await page.goto(APP + '/dashboard')
    await settle(page, 2500)
    await shot(page, 'dashboard')
    await page.context().close()
  }

  if (want('logs')) {
    const page = await newPage(browser)
    await page.goto(`${APP}/logs/${prod.id}`)
    await settle(page, 1500)
    await shot(page, 'logs')
    await page.context().close()
  }

  if (want('logs-dark-mode')) {
    const page = await newPage(browser, { theme: 'dark' })
    await page.goto(`${APP}/logs/${byName('payment.log').id}`)
    await settle(page, 1500)
    await shot(page, 'logs-dark-mode')
    await page.context().close()
  }

  if (want('bookmarks')) {
    const page = await newPage(browser)
    await page.goto(`${APP}/logs/${prod.id}`)
    await settle(page)
    const stars = page.locator('tr .btn-bookmark')
    for (const i of [0, 2, 3, 6]) await stars.nth(i).click()
    await page.goto(`${APP}/logs/${byName('payment.log').id}`)
    await settle(page)
    for (const i of [1, 4]) await page.locator('tr .btn-bookmark').nth(i).click()
    await page.goto(APP + '/bookmarks')
    await settle(page)
    await shot(page, 'bookmarks')
    await page.context().close()
  }

  if (want('global-search')) {
    const page = await newPage(browser, { storage: { 'danilovl.log_viewer.global_selected_sources': allIds } })
    await page.goto(APP + '/global-search')
    await settle(page)
    const input = page.locator('.search-input-wrapper input').first()
    await input.fill('order')
    await input.press('Enter')
    await settle(page, 2000)
    await shot(page, 'global-search')
    await page.context().close()
  }

  if (want('live')) {
    const page = await newPage(browser, { storage: { 'danilovl.log_viewer.live_selected_sources': allIds } })
    await page.goto(APP + '/live')
    await settle(page, 3000) // first poll stores the watcher positions
    fs.writeFileSync(`/demo/live.trigger`, String(Date.now()))
    await sleep(9000)
    await page.evaluate(() => window.scrollTo(0, 0))
    await shot(page, 'live-logs-stream')
    await page.context().close()
  }

  if (want('features')) {
    fs.mkdirSync(PARTS, { recursive: true })
    const parts = []
    const page = await newPage(browser, { width: FEATURE_WIDTH, height: 1000, dpr: 2 })
    await page.goto(`${APP}/logs/${prod.id}`)
    await settle(page)

    // 1. Ask AI menu
    const aiBtn = page.locator('.ask-ai-btn').first()
    await aiBtn.evaluate((el) => el.scrollIntoView({ block: 'center' }))
    await sleep(300)
    await aiBtn.click()
    await sleep(400)
    const msgCell = await page.locator('td', { has: page.locator('.ask-ai-container.is-open') }).boundingBox()
    const bb = await aiBtn.boundingBox()
    const mb = await page.locator('.ai-menu').boundingBox()
    const top = Math.min(bb.y, mb.y) - 70
    const bottom = Math.max(bb.y + bb.height, mb.y + mb.height) + 16
    const left = msgCell.x - 8
    await page.screenshot({ path: `${PARTS}/f-ai-menu.png`, clip: { x: left, y: top, width: Math.min(560, msgCell.width + 16), height: bottom - top } })
    parts.push('f-ai-menu.png')

    // 2. AI prompt editor
    await page.locator('.ai-menu-item').first().click()
    await sleep(500)
    await page.locator('.ai-modal').screenshot({ path: `${PARTS}/f-ai-prompt.png` })
    parts.push('f-ai-prompt.png')
    await page.locator('.ai-modal-close').click()
    await sleep(300)

    // 3. Confirm dialog (Clear file)
    await page.evaluate(() => window.scrollTo(0, 0))
    await page.locator('.log-stats-actions .btn-clear').click()
    await sleep(500)
    await page.locator('.confirm-modal').screenshot({ path: `${PARTS}/f-confirm.png` })
    parts.push('f-confirm.png')
    await page.keyboard.press('Escape')
    await sleep(300)

    // 4. File action menu in the sidebar tree
    const fileRow = page.locator('.tree-file', { hasText: 'payment.log' }).first()
    await fileRow.hover()
    await fileRow.locator('.tree-file-settings').click()
    await sleep(300)
    const tb = await page.locator('.sidebar').boundingBox()
    const fb = await fileRow.boundingBox()
    await page.screenshot({ path: `${PARTS}/f-tree.png`, clip: { x: tb.x, y: fb.y - 2 * (fb.height + 4) - 2, width: tb.width, height: 5 * (fb.height + 4) + 4 } })
    parts.push('f-tree.png')
    await page.mouse.click(FEATURE_WIDTH - 20, 880)

    // 5. Settings
    await page.locator('.header-btn[title="Settings"]').click()
    await sleep(500)
    await page.locator('.modal-content').last().screenshot({ path: `${PARTS}/f-settings.png` })
    parts.push('f-settings.png')
    await page.context().close()

    // compose collage
    const collage = await newPage(browser, { width: FEATURE_WIDTH, height: 800, dpr: WIDTH / FEATURE_WIDTH })
    const img = (p) => 'data:image/png;base64,' + fs.readFileSync(`${PARTS}/${p}`).toString('base64')
    await collage.setContent(`<!doctype html><html><head><style>
      body{margin:0;background:#eef1f5;font-family:Inter,system-ui,sans-serif}
      .wrap{width:${FEATURE_WIDTH - 48}px;padding:24px;display:grid;grid-template-columns:1fr 1fr;gap:24px;align-items:start}
      figure{margin:0;background:#fff;border:1px solid #dde2e8;border-radius:10px;padding:14px;box-shadow:0 6px 16px -8px rgba(0,0,0,.15)}
      figcaption{font-size:15px;font-weight:600;color:#1f2328;margin:0 0 10px}
      img{display:block;max-width:100%;border-radius:6px}
      .wide{grid-column:1 / span 2}
      .col{display:grid;gap:24px}
    </style></head><body><div class="wrap">
      <div class="col">
        <figure><figcaption>Ask AI from any error entry</figcaption><img src="${img('f-ai-menu.png')}"></figure>
        <figure><figcaption>Safe clear / delete with confirmation</figcaption><img src="${img('f-confirm.png')}"></figure>
        <figure><figcaption>File actions in the sidebar</figcaption><img src="${img('f-tree.png')}"></figure>
      </div>
      <div class="col">
        <figure><figcaption>Edit the prompt before sending</figcaption><img src="${img('f-ai-prompt.png')}"></figure>
        <figure><figcaption>Per-user settings</figcaption><img src="${img('f-settings.png')}"></figure>
      </div>
    </div></body></html>`)
    await collage.evaluate(() => Promise.all([...document.images].map((i) => i.decode().then(() => { i.style.width = i.naturalWidth / 2 + 'px' }))))
    await sleep(500)
    await collage.locator('.wrap').screenshot({ path: `${ORIGIN}/features.png` })
    await downscale('features')
    await collage.context().close()
  }

  await browser.close()
})().catch((e) => { console.error(e); process.exit(1) })
