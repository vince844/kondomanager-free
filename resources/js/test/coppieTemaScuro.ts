// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Per le prove del tema scuro (Code 552, 655, 284): trova in un sorgente le classi chiare senza la coppia scura. Non è un test: lo importano le prove.
 *
 * Una «stringa di classi» è il valore di un attributo `class` del template, oppure una stringa fra virgolette in un `:class`, nello script o in un
 * file `.ts`. La coppia deve stare nella stessa stringa: una classe che arriva da una condizione porta con sé la sua versione scura.
 *
 * Chiare sono: gli sfondi bianchi e quelli a 50 o 100, il testo grigio da 400 in su e quello colorato da 600 in su, i bordi, le righe di divisione e gli
 * anelli da 50 a 300. La coppia è la stessa proprietà con `dark:` e le stesse altre varianti (`hover:bg-slate-50` chiede `dark:hover:bg-…`).
 */

const GRIGI = 'slate|gray|zinc|neutral|stone';
const COLORI = 'red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose';
const TINTA = `(?:${GRIGI}|${COLORI})-\\d{2,3}|white|black|transparent|current|primary(?:-foreground)?|foreground|muted(?:-foreground)?|background|card|border|input|ring`;

const CHIARE: Array<{ proprieta: (u: string) => string | null }> = [
    { proprieta: (u) => (new RegExp(`^bg-(white|(${GRIGI}|${COLORI})-(50|100))(/\\d+)?$`).test(u) ? 'bg' : null) },
    { proprieta: (u) => (new RegExp(`^text-((${GRIGI})-([4-9]00|950)|(${COLORI})-([6-9]00|950))(/\\d+)?$`).test(u) ? 'text' : null) },
    {
        proprieta: (u) => {
            const m = u.match(new RegExp(`^(border(?:-[trblxyse])?|divide(?:-[xy])?|ring)-(white|(${GRIGI}|${COLORI})-(50|100|200|300))(/\\d+)?$`));

            return m ? m[1] : null;
        },
    },
];

/** La proprietà di una classe scura, per riconoscere la coppia: `dark:text-[11px]` è una misura, non un colore. */
function proprietaScura(utilita: string): string | null {
    const m = utilita.match(new RegExp(`^(bg|text|border(?:-[trblxyse])?|divide(?:-[xy])?|ring)-(${TINTA}|\\[[^\\]]*(#|rgb|hsl|var)[^\\]]*\\])(/\\d+)?$`));

    return m ? m[1] : null;
}

/** Le varianti di una classe (`dark:hover:bg-x` → `['dark', 'hover']`) e ciò che resta. Le parentesi quadre non si spezzano. */
function spezza(classe: string): { varianti: string[]; utilita: string } {
    const pezzi: string[] = [];
    let corrente = '';
    let dentro = 0;
    for (const c of classe) {
        if (c === '[') dentro++;
        if (c === ']') dentro--;
        if (c === ':' && dentro === 0) { pezzi.push(corrente); corrente = ''; continue; }
        corrente += c;
    }

    return { varianti: pezzi, utilita: corrente.replace(/^!|!$/g, '') };
}

const chiave = (varianti: string[]) => [...varianti].sort().join(':');

/** Le classi chiare di una stringa che non hanno la coppia scura nella stessa stringa. */
export function chiareSenzaCoppia(stringa: string): string[] {
    const classi = stringa.split(/\s+/).filter(Boolean).map((c) => ({ classe: c, ...spezza(c) }));
    const scure = classi
        .filter((c) => c.varianti.includes('dark'))
        .map((c) => `${chiave(c.varianti.filter((v) => v !== 'dark'))}|${proprietaScura(c.utilita)}`);

    return classi
        .filter((c) => !c.varianti.includes('dark'))
        .filter((c) => {
            const proprieta = CHIARE.map((r) => r.proprieta(c.utilita)).find(Boolean);

            return !!proprieta && !scure.includes(`${chiave(c.varianti)}|${proprieta}`);
        })
        .map((c) => c.classe);
}

interface Stringa { testo: string; riga: number }

/** Le stringhe fra virgolette di un pezzo di JavaScript, senza i commenti. */
function stringheDelCodice(codice: string, rigaIniziale: number): Stringa[] {
    const trovate: Stringa[] = [];
    let riga = rigaIniziale;
    let i = 0;
    while (i < codice.length) {
        const c = codice[i];
        if (c === '\n') { riga++; i++; continue; }
        if (c === '/' && codice[i + 1] === '/') { while (i < codice.length && codice[i] !== '\n') i++; continue; }
        if (c === '/' && codice[i + 1] === '*') {
            const fine = codice.indexOf('*/', i + 2);
            const commento = codice.slice(i, fine < 0 ? codice.length : fine + 2);
            riga += commento.split('\n').length - 1;
            i += commento.length;
            continue;
        }
        if (c === "'" || c === '"' || c === '`') {
            const inizio = riga;
            let testo = '';
            i++;
            while (i < codice.length && codice[i] !== c) {
                if (codice[i] === '\\') { testo += codice[i + 1] ?? ''; i += 2; continue; }
                if (codice[i] === '\n') { riga++; if (c !== '`') break; }
                testo += codice[i];
                i++;
            }
            i++;
            trovate.push({ testo, riga: inizio });
            continue;
        }
        i++;
    }

    return trovate;
}

const rigaDi = (sorgente: string, indice: number) => sorgente.slice(0, indice).split('\n').length;

/** Tutte le stringhe di classi di un sorgente `.vue` o `.ts`. */
function stringheDiClassi(sorgente: string, vue: boolean): Stringa[] {
    if (!vue) return stringheDelCodice(sorgente, 1);

    const trovate: Stringa[] = [];
    const senzaCommenti = sorgente.replace(/<!--[\s\S]*?-->/g, (c) => c.replace(/[^\n]/g, ' '));
    for (const blocco of senzaCommenti.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/g)) {
        trovate.push(...stringheDelCodice(blocco[1], rigaDi(senzaCommenti, blocco.index! + blocco[0].indexOf('>') + 1)));
    }
    const template = senzaCommenti.replace(/<(script|style)[^>]*>[\s\S]*?<\/\1>/g, (c) => c.replace(/[^\n]/g, ' '));
    for (const attributo of template.matchAll(/(?<=\s)(:|v-bind:)?([\w-]*[cC]lass)="([^"]*)"/g)) {
        const riga = rigaDi(template, attributo.index!);
        if (attributo[1]) trovate.push(...stringheDelCodice(attributo[3], riga));
        else trovate.push({ testo: attributo[3], riga });
    }

    return trovate;
}

/** Le righe di un sorgente con classi chiare senza coppia, scritte «riga: classi». `solo` limita il controllo alle stringhe che contengono quel testo. */
export function righeSenzaCoppiaScura(sorgente: string, { vue = true, solo }: { vue?: boolean; solo?: RegExp } = {}): string[] {
    return stringheDiClassi(sorgente, vue)
        .filter((s) => !solo || solo.test(s.testo))
        .map((s) => ({ riga: s.riga, mancano: chiareSenzaCoppia(s.testo) }))
        .filter((s) => s.mancano.length > 0)
        .sort((a, b) => a.riga - b.riga)
        .map((s) => `${s.riga}: ${s.mancano.join(' ')}`);
}
