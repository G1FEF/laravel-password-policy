(() => {
    'use strict';
    const labels = ['Very weak', 'Weak', 'Fair', 'Good', 'Strong'];
    const states = new WeakMap();
    const selector = '[data-password-meter]';

    // Safari can leave the native meter unpainted even after its value changes.
    // Enhance existing Blade markup so cached views also get the new bar.
    function draw(box, level) {
        let bar = box.querySelector('svg[role="meter"]');
        if (!bar) {
            const native = box.querySelector('meter');
            const ns = 'http://www.w3.org/2000/svg';
            bar = document.createElementNS(ns, 'svg');
            bar.setAttribute('width', '100');
            bar.setAttribute('height', '12');
            bar.setAttribute('role', 'meter');
            bar.setAttribute('aria-label', native.getAttribute('aria-label') || 'Password strength');
            bar.setAttribute('aria-valuemin', '0');
            bar.setAttribute('aria-valuemax', '5');
            const track = document.createElementNS(ns, 'rect');
            track.setAttribute('width', '100%');
            track.setAttribute('height', '100%');
            track.setAttribute('rx', '6');
            track.setAttribute('fill', '#e5e7eb');
            bar.append(track, track.cloneNode());
            native.replaceWith(bar);
        }

        bar.setAttribute('aria-valuenow', level);
        bar.setAttribute('aria-valuetext', level ? labels[level - 1] : 'Not scored');
        const fill = bar.lastElementChild;
        fill.setAttribute('width', (level * 20) + '%');
        fill.setAttribute('fill', level < 3 ? '#c93132' : level === 3 ? '#b96a00' : '#14804a');
    }

    function render(box, input) {
        const min = Number(box.dataset.min);
        const max = Number(box.dataset.max);
        const status = box.querySelector('[role="status"]');
        const value = input.value;
        if (!value || typeof window.zxcvbn !== 'function') {
            draw(box, 0);
            status.textContent = min + '–' + max + ' characters';
            return;
        }

        const length = value.length > 2 * max ? value.length : Array.from(value).length;
        if (length > max) {
            draw(box, 0);
            status.textContent = 'Too long. Maximum ' + max + ' characters.';
            return;
        }

        const score = window.zxcvbn(value).score;
        draw(box, score + 1);
        let hint = '';
        if (length < min) hint = 'Use at least ' + min + ' characters.';
        else if (score < Number(box.dataset.score)) hint = 'Aim for ' + labels[box.dataset.score] + ' or better.';
        status.textContent = [labels[score], hint].filter(Boolean).join(' · ');
    }

    function refresh(box, input, force) {
        let state = states.get(box);
        if (!state) {
            state = {};
            states.set(box, state);
        }

        // Detect silent fills and clears without keeping a copy of the password.
        const length = input.value.length;
        const ready = typeof window.zxcvbn === 'function';
        if (!force && state.input === input && state.length === length && state.ready === ready) return;
        Object.assign(state, { input, length, ready });

        if (!length || length > Number(box.dataset.max)) {
            clearTimeout(state.timer);
            state.timer = null;
            render(box, input);
        } else if (!state.timer) {
            // Read the latest value on a fixed cadence, even during continuous typing.
            state.timer = setTimeout(() => {
                state.timer = null;
                if (box.isConnected && state.input.isConnected) render(box, state.input);
            }, 100);
        }
    }

    function update(target, force = true) {
        document.querySelectorAll(selector).forEach(box => {
            const id = box.dataset.passwordMeter;
            if (target && target.id !== id) return;
            const input = document.getElementById(id);
            if (input) refresh(box, input, force);
        });
    }

    for (const type of ['input', 'change', 'compositionend', 'focus', 'blur', 'keyup']) {
        document.addEventListener(type, event => update(event.target), true);
    }
    document.addEventListener('paste', event => {
        const field = event.target;
        setTimeout(() => update(field), 0);
    }, true);
    document.addEventListener('reset', () => setTimeout(() => update(), 0));
    window.addEventListener('pageshow', () => update());
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) update();
    });
    // Safari and password managers can fill a field after pageshow without an event.
    setInterval(() => {
        if (!document.hidden) update(null, false);
        else if (document.activeElement?.id) update(document.activeElement, false);
    }, 400);
    update();
})();
