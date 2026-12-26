const { JSDOM } = require('jsdom');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { setTimeout: wait } = require('node:timers/promises');

async function check() {
    const html = fs.readFileSync(process.argv[2], 'utf8');
    const { window } = new JSDOM('<form><input id="password"><input id="staff"></form>' + html,
        { runScripts: 'outside-only' });
    const doc = window.document;
    const [status, staffStatus] = doc.querySelectorAll('[role=status]');
    const errors = [];
    window.addEventListener('error', event => errors.push(event.message));
    for (const name of ['zxcvbn', 'meter']) {
        window.eval(fs.readFileSync(__dirname + '/../public/' + name + '.js', 'utf8'));
    }
    const [first, second] = doc.querySelectorAll('svg[role="meter"]');
    function level(bar) {
        const score = Number(bar.getAttribute('aria-valuenow'));
        assert.equal(bar.lastElementChild.getAttribute('width'), score * 20 + '%');
        return score;
    }
    function enter(id, value) {
        const field = doc.getElementById(id);
        field.value = value;
        field.dispatchEvent(new window.Event('input', { bubbles: true }));
    }
    enter('password', 'password');
    enter('staff', 'bY7!Ms4-KxG5yxL8aq');
    await wait(350);
    assert.equal(level(first), 1);
    assert.match(status.textContent, /Very weak.*15/);
    assert.equal(level(second), 5);
    assert.equal(staffStatus.textContent, 'Strong');
    enter('password', 'x'.repeat(129));
    assert.match(status.textContent, /Too long/);
    enter('password', 'new password');
    doc.querySelector('form').reset();
    await wait(300);
    assert.deepEqual([level(first), level(second)], [0, 0]);
    // jsdom reports a hidden page, as Safari can when its window is in the background.
    const field = doc.getElementById('password');
    field.focus();
    field.value = 'bY7!Ms4-KxG5yxL8aq';
    await wait(650);
    assert.equal(level(first), 5);
    field.value = '';
    await wait(550);
    assert.equal(level(first), 0);
    assert.equal(doc.activeElement, field);
    assert.deepEqual(errors, []);
    window.close();
    console.log('Meter DOM tests passed');
}

check().catch(error => { console.error(error); process.exitCode = 1; });
