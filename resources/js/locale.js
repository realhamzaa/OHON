const catalog = document.getElementById('ohon-locale-dictionary');
const english = catalog ? JSON.parse(catalog.textContent) : {};

const phrase = /[\u0600-\u06ff](?:[\u0600-\u06ff \t،؛؟.!…:()/+–·\d-]*[\u0600-\u06ff])?[؟.!…]?/gu;

export function localize(text) {
    return document.documentElement.lang === 'en'
        ? text.replace(phrase, part => english[part] ?? part)
        : text;
}
