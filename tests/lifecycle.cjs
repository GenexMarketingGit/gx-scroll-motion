// Run with a local Playwright installation: node tests/lifecycle.cjs
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../assets/js/gx-scroll-motion.js'), 'utf8');
(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.GX_QA_CHROME ? { executablePath: process.env.GX_QA_CHROME } : {}) });
    try {
        const page = await browser.newPage();
        await page.route('**/*', (route) => route.abort());
        await page.setContent('<html><body><div id="fixture"></div></body></html>');
        await page.evaluate(() => {
            const request = window.requestAnimationFrame.bind(window);
            const cancel = window.cancelAnimationFrame.bind(window);
            const frames = new Set();
            window.requestAnimationFrame = (callback) => {
                const id = request((time) => { frames.delete(id); callback(time); });
                frames.add(id);
                return id;
            };
            window.cancelAnimationFrame = (id) => { frames.delete(id); cancel(id); };
            window.pendingFrames = () => frames.size;
            window.GXScrollMotionConfig = { enableNative: true, enableGSAP: false };
        });
        // A 60-second delayed entrance used to retain nodes and frames even after destroy.
        for (let i = 0; i < 12; i++) {
            await page.evaluate(() => {
                const fixture = document.querySelector('#fixture');
                for (let j = 0; j < 48; j++) {
                    const block = document.createElement('div');
                    block.className = 'sm-animate';
                    block.dataset.smEffect = 'fade-up';
                    block.dataset.smOnLoad = '1';
                    block.dataset.smOnLoadDelay = '60000';
                    const video = document.createElement('video');
                    video.dataset.smScrollVideo = '';
                    block.append(video);
                    fixture.append(block);
                }
            });
            await page.evaluate((script) => window.eval(script), source);
            await page.evaluate((i) => {
                // Test explicit teardown and removal without destroying the runtime.
                if (i % 2 === 0) window.GXScrollMotionDestroy();
                document.querySelector('#fixture').replaceChildren();
            }, i);
            await page.waitForTimeout(50);
            assert.equal(await page.evaluate(() => pendingFrames()), 0);
            await page.evaluate(() => window.GXScrollMotionDestroy?.());
        }
        await page.evaluate(() => {
            document.querySelector('#fixture').innerHTML = '<div id="animation" data-sm-effect="fade-up" data-sm-on-load="1" data-sm-on-load-duration="100">Test</div>';
        });
        await page.evaluate((script) => window.eval(script), source);
        await page.waitForTimeout(250);
        assert.equal(await page.locator('#animation').evaluate((el) => Number(el.style.opacity)), 1);
        assert.equal(await page.evaluate(() => pendingFrames()), 0);
        await page.evaluate(() => window.GXScrollMotionDestroy());
        assert.equal(await page.locator('#animation').evaluate((el) => el.style.opacity), '');
        console.log('Motion lifecycle: 12 × 48 blocks/videos, delayed RAF cleanup, detached removal and normal entrance verified.');
    } finally { await browser.close(); }
})().catch((error) => { console.error(error); process.exit(1); });
