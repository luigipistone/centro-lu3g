import { createApp, h, ref } from 'vue';
import AppDateInput from './Components/AppDateInput.vue';

function mountDate(input, index) {
    const label = input.closest('label');
    const title = label.textContent.trim();
    const host = document.createElement('div');
    host.className = 'monitoring-date';
    input.after(host);

    const value = ref(input.value);
    const disabled = ref(input.disabled);
    const error = ref('');
    const blockedRanges = [];
    function adjacentDay(date, delta) {
        const day = new Date(date + 'T00:00:00Z');
        day.setUTCDate(day.getUTCDate() + delta);
        return day.toISOString().slice(0, 10);
    }
    if (input.min) blockedRanges.push({ day: '0001-01-01', end_day: adjacentDay(input.min, -1) });
    if (input.max) blockedRanges.push({ day: adjacentDay(input.max, 1), end_day: '9999-12-31' });

    function select(date) {
        input.value = date;
        value.value = input.value;
        error.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    createApp({
        render() {
            return [
                h(AppDateInput, {
                    modelValue: value.value,
                    disabled: disabled.value,
                    blockedRanges,
                    'onUpdate:modelValue': select,
                }),
                !input.min && value.value && h('button', {
                    type: 'button', class: 'icon-btn', 'aria-label': 'Cancella data ' + title,
                    onClick: () => select(''),
                }, '×'),
                error.value && h('span', { role: 'alert', class: 'text-sm text-red-600' }, error.value),
            ];
        },
    }).mount(host);

    // Keep the original ISO value, validation and form submission as the source of truth.
    input.hidden = true;
    const trigger = host.querySelector('button');
    trigger.id = `monitoring-date-${index}`;
    label.htmlFor = trigger.id;
    input.addEventListener('invalid', event => {
        event.preventDefault();
        error.value = input.validationMessage;
        trigger.focus();
    });
    input.form?.addEventListener('reset', () => queueMicrotask(() => {
        value.value = input.value;
        error.value = '';
    }));
    new MutationObserver(() => {
        disabled.value = input.disabled;
        error.value = '';
    }).observe(input, { attributes: true, attributeFilter: ['disabled'] });
}

document.querySelectorAll('.monitoring-label input[type="date"]').forEach(mountDate);
