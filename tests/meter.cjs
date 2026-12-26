const assert = require('node:assert/strict');
const { chromium, webkit } = require('playwright');
const path = require('node:path');

async function run(engine) {
    const browser = await engine.launch(engine === chromium && process.env.CHROME_CHANNEL
        ? { channel: process.env.CHROME_CHANNEL } : {});
    try {
        const page = await browser.newPage();
        page.setDefaultTimeout(5000);
        const unexpected = [];
        page.on('pageerror', error => unexpected.push(error.message));
        await page.route('**/*', route => {
            const url = route.request().url();
            if (url === 'http://localhost/') {
                return route.fulfill({ contentType: 'text/html', body: '<meta charset="utf-8"><form><input type="password" id="password"><input type="password" id="staff"><button type="reset">Reset</button></form>' + require('node:fs').readFileSync(process.argv[2], 'utf8') });
            }
            for (const name of ['meter.js', 'zxcvbn.js']) {
                if (url.endsWith('/vendor/password-policy/' + name)) {
                    return route.fulfill({ path: path.join(__dirname, '../public', name) });
                }
            }
            unexpected.push(url);
            return route.abort();
        });
        await page.goto('http://localhost/');
        await page.fill('#password', 'password');
        await page.getByText(/Very weak.*15/).waitFor();
        await page.fill('#staff', 'bY7!Ms4-KxG5yxL8aq');
        await page.getByText('Strong', { exact: true }).waitFor();
        await page.fill('#password', 'x'.repeat(129));
        await page.getByText(/Too long/).waitFor();
        await page.click('button');
        await page.getByText('16–128 characters').waitFor();
        assert.deepEqual(await page.locator('meter').evaluateAll(nodes => nodes.map(n => n.value)), [0, 0]);
        assert.deepEqual(unexpected, []);
        console.log(engine.name() + ' passed');
    } finally {
        await browser.close();
    }
}

Promise.allSettled([run(chromium), run(webkit)]).then(results => {
    for (const result of results) {
        if (result.status === 'rejected') {
            console.error(result.reason);
            process.exitCode = 1;
        }
    }
});
