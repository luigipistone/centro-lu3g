export function suggestPrefix(name) {
    const words = name.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().match(/[a-z0-9]+/g) || [];
    const prefix = words.length > 1 ? words.map(word => word[0]).join('') : nameSlug(words);
    return /^\d/.test(prefix) ? 'p' + prefix : prefix;
}

function nameSlug(words) {
    return (words[0] || '').slice(0, 4);
}

export function compilePrompt(template, fields) {
    const missing = new Set();
    const text = template.replace(/\{\[([^\]\n]+)\]\}/g, (original, name) => {
        const value = Object.hasOwn(fields, name) && typeof fields[name] === 'string' ? fields[name].trim() : '';
        if (value) return value;
        missing.add(name);
        return original;
    });
    return { text, missing: [...missing] };
}
