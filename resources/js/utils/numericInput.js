/**
 * Prevent invalid keys (-, +, e, E, extra decimal dots, letters) in positive numeric inputs.
 */
export function blockInvalidNumericKey(event, { allowDecimal = true } = {}) {
    const allowedControlKeys = [
        'Backspace',
        'Delete',
        'Tab',
        'Escape',
        'Enter',
        'ArrowLeft',
        'ArrowRight',
        'ArrowUp',
        'ArrowDown',
        'Home',
        'End',
    ];

    if (
        allowedControlKeys.includes(event.key) ||
        ((event.ctrlKey || event.metaKey) && ['a', 'c', 'v', 'x'].includes(event.key.toLowerCase()))
    ) {
        return;
    }

    if (event.key === '.') {
        const current = String(event.target?.value ?? '');
        if (!allowDecimal || current.includes('.')) {
            event.preventDefault();
        }
        return;
    }

    if (!/^\d$/.test(event.key)) {
        event.preventDefault();
    }
}

/**
 * Sanitize pasted or typed numeric text to a non-negative integer or decimal string.
 */
export function sanitizeNumericValue(raw, { allowDecimal = true, maxDecimals = 4 } = {}) {
    const str = String(raw ?? '').replace(/[^0-9.]/g, '');
    if (!allowDecimal) {
        return str.replace(/\./g, '');
    }

    const firstDot = str.indexOf('.');
    if (firstDot === -1) {
        return str;
    }

    const intPart = str.slice(0, firstDot);
    const decPart = str.slice(firstDot + 1).replace(/\./g, '').slice(0, maxDecimals);
    return `${intPart}.${decPart}`;
}
