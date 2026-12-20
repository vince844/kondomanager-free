// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

const TAG_CONSENTITI = new Set(['p', 'h2', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'br']);
const TAG_DA_SCARTARE = new Set(['script', 'style', 'iframe', 'object', 'embed', 'svg', 'noscript']);

/** Verifica se la stringa contiene tag HTML di formattazione. */
export function contieneHtmlFormattato(testo?: string | null): boolean {
    if (!testo) {
        return false;
    }

    return /<(?:p|h2|strong|b|em|i|u|ul|ol|li|br)\b/i.test(testo);
}

/** Estrae il testo puro da HTML o testo semplice (utile per conteggi lunghezza). */
export function testoPuroDaHtml(testo?: string | null): string {
    if (!testo) {
        return '';
    }

    return testo
        .replace(/<[^>]*>/g, ' ')
        .replace(/&nbsp;/gi, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function escapeHtml(testo: string): string {
    return testo
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function serializzaNodo(nodo: Node): string {
    if (nodo.nodeType === 3) {
        return escapeHtml(nodo.textContent ?? '');
    }

    if (nodo.nodeType !== 1) {
        return '';
    }

    const elemento = nodo as Element;
    const tag = elemento.tagName.toLowerCase();

    if (TAG_DA_SCARTARE.has(tag)) {
        return '';
    }

    if (tag === 'br') {
        return '<br>';
    }

    const interno = Array.from(elemento.childNodes).map(serializzaNodo).join('');

    if (TAG_CONSENTITI.has(tag)) {
        const normalizzato = tag === 'b' ? 'strong' : tag === 'i' ? 'em' : tag;
        return `<${normalizzato}>${interno}</${normalizzato}>`;
    }

    return interno;
}

/** Sanifica HTML lato client lasciando solo gli 8 tag dell'editor, senza attributi. */
export function sanificaHtmlTesto(html?: string | null): string {
    if (!html || html.trim() === '') {
        return '';
    }

    if (typeof DOMParser === 'undefined') {
        return escapeHtml(testoPuroDaHtml(html));
    }

    const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html');
    const radice = doc.body.firstElementChild;
    if (!radice) {
        return '';
    }

    return Array.from(radice.childNodes).map(serializzaNodo).join('').trim();
}

/** Converte testo semplice o HTML sanificato nel contenuto iniziale per l'editor Tiptap. */
export function preparaContenutoPerEditor(valore?: string | null): string {
    const trimmed = (valore ?? '').trim();
    if (!trimmed) {
        return '';
    }

    if (contieneHtmlFormattato(trimmed)) {
        return sanificaHtmlTesto(trimmed);
    }

    return trimmed
        .split(/\n{2,}/)
        .filter((p) => p.trim() !== '')
        .map((p) => `<p>${escapeHtml(p).replace(/\n/g, '<br>')}</p>`)
        .join('');
}
