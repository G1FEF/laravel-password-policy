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
                if (new URL(url).pathname === '/vendor/password-policy/' + name
                    && /^\?v=[a-f0-9]{32}$/.test(new URL(url).search)) {
                    return route.fulfill({ path: path.join(__dirname, '../public', name) });
                }
            }
            unexpected.push(url);
            return route.abort();
        });
        await page.goto('http://localhost/');
        const widths = () => page.locator('svg[role="meter"]').evaluateAll(bars =>
            bars.map(bar => Math.round(100 * bar.lastElementChild.getBoundingClientRect().width
                / bar.firstElementChild.getBoundingClientRect().width)));
        await page.fill('#password', 'password');
        await page.getByText(/Very weak.*15/).waitFor();
        assert.deepEqual(await widths(), [20, 0]);
        // A password manager can set a field without a bubbling input event.
        await page.locator('#staff').evaluate(field => {
            field.value = 'bY7!Ms4-KxG5yxL8aq';
            field.dispatchEvent(new Event('change'));
        });
        await page.getByText('Strong', { exact: true }).waitFor();
        assert.deepEqual(await widths(), [20, 100]);
        // Same-length replacements exercise event handling independently of the length check.
        await page.locator('#staff').evaluate(field => {
            field.value = 'x'.repeat(field.value.length);
            field.dispatchEvent(new Event('change'));
        });
        await page.getByText(/Aim for Strong/).waitFor();
        await page.locator('#staff').evaluate(field => {
            field.dispatchEvent(new Event('paste'));
            field.value = 'bY7!Ms4-KxG5yxL8aq';
        });
        await page.getByText('Strong', { exact: true }).waitFor();
        await page.locator('#staff').evaluate(field => { field.value = ''; });
        await page.getByText('16–128 characters').waitFor();
        await page.locator('#staff').evaluate(field => { field.value = 'bY7!Ms4-KxG5yxL8aq'; });
        await page.getByText('Strong', { exact: true }).waitFor();
        await page.fill('#password', '');
        await page.locator('#password').pressSequentially('password', { delay: 65 });
        assert.equal(await page.locator('#password').evaluate(field => document.activeElement === field), true);
        assert.match(await page.locator('[data-password-meter="password"] [role=status]').innerText(), /Use at least 15/);
        await page.getByText(/Very weak.*15/).waitFor();
        await page.fill('#password', 'x'.repeat(129));
        await page.getByText(/Too long/).waitFor();
        await page.click('button');
        await page.getByText('16–128 characters').waitFor();
        assert.deepEqual(await widths(), [0, 0]);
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
