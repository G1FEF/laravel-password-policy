(() => {
    'use strict';
    const labels = ['Very weak', 'Weak', 'Fair', 'Good', 'Strong'];
    const timers = new WeakMap();

    function refresh(box) {
        clearTimeout(timers.get(box));
        const input = document.getElementById(box.dataset.passwordMeter);
        if (!input) return;

        const min = Number(box.dataset.min);
        const max = Number(box.dataset.max);
        const meter = box.querySelector('meter');
        const status = box.querySelector('[role="status"]');
        meter.value = 0;
        status.textContent = min + '–' + max + ' characters';
        if (!input.value || typeof window.zxcvbn !== 'function') return;
        if (input.value.length > 2 * max || Array.from(input.value).length > max) {
            status.textContent = 'Too long. Maximum ' + max + ' characters.';
            return;
        }

        timers.set(box, setTimeout(() => {
            const length = Array.from(input.value).length;
            const score = window.zxcvbn(input.value).score;
            meter.value = score + 1;
            let hint = '';
            if (length < min) hint = 'Use at least ' + min + ' characters.';
            else if (score < Number(box.dataset.score)) hint = 'Aim for ' + labels[box.dataset.score] + ' or better.';
            status.textContent = [labels[score], hint].filter(Boolean).join(' · ');
        }, 180));
    }

    function update(input) {
        document.querySelectorAll('[data-password-meter]').forEach(box => {
            if (!input || box.dataset.passwordMeter === input.id) refresh(box);
        });
    }

    document.addEventListener('input', event => update(event.target));
    document.addEventListener('reset', () => setTimeout(() => update(), 0));
    window.addEventListener('pageshow', () => update());
    update();
})();
