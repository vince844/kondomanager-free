// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, Coda 1177 (decisione 1578): nei testi delle pagine non c'è più «Wallet». Dove si parla della pagina in cui i saldi si scrivono si dice il
 * suo nome, «Saldi iniziali», fra virgolette, e non «la pagina dei saldi»; dove si parla di un saldo che nessun piano ha ancora preso, «fra i saldi
 * liberi». E il nome della pagina ha una lettera sola: «Saldi iniziali», non «Saldi Iniziali».
 *
 * Legge i `.vue`, i `.ts` e i `.js` di `resources/js` (non le prove), senza i commenti. «Wallet» resta dove è un nome nel codice: un'icona importata da
 * lucide (le graffe dell'import dicono quali), usata come tag (`<Wallet …/>`), in un attributo legato (`:icona="Wallet"`) o nel codice fuori dalle
 * stringhe (`icon: Wallet`, `h(Wallet, …)`); i nomi composti che la contengono (`fuoriDalWallet`, `nel_wallet`, `WalletCards`); la proprietà `wallet`.
 * Un «Wallet» scritto in un testo, anche nel file che importa l'icona, si trova. I testi dei file PHP e dei Blade li guarda la prova del server
 * (`tests/Unit/Support/Beta6_113NienteWalletTest.php`).
 */
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { describe, expect, test } from 'vitest';

/** I commenti diventano spazi, tenendo gli a capo: i numeri delle righe restano quelli del file. */
const bianco = (m: string) => m.replace(/[^\n]/g, ' ');
const senzaCommenti = (s: string) =>
    s.replace(/<!--[\s\S]*?-->/g, bianco).replace(/\/\*[\s\S]*?\*\//g, bianco).replace(/(^|[^:'"`\\])\/\/.*$/gm, '$1 ');

/** I nomi importati da lucide con le graffe, con il nome locale di un «as». */
function nomiDiLucide(s: string): string[] {
    return [...s.matchAll(/import\s+(?:type\s+)?\{([^}]*)\}\s*from\s*['"]lucide-vue-next['"]/g)].flatMap((m) =>
        m[1].split(',').map((parte) => parte.trim().split(/\s+as\s+/).pop()?.trim() ?? '').filter((nome) => nome !== ''),
    );
}

/** Nel codice, fuori dalle stringhe, i nomi dati diventano spazi: una stringa è testo, e il suo «Wallet» resta. */
function codiceSenza(codice: string, nomi: string[]): string {
    if (nomi.length === 0) return codice;
    const nome = new RegExp(`\\b(?:${nomi.join('|')})\\b`, 'g');
    return codice
        .split(/('(?:\\.|[^'\\\n])*'|"(?:\\.|[^"\\\n])*"|`(?:\\.|[^`\\])*`)/)
        .map((pezzo, i) => (i % 2 === 1 ? pezzo : pezzo.replace(nome, bianco)))
        .join('');
}

/** Il sorgente senza i nomi nel codice che contengono «Wallet»: quello che resta è testo. */
function senzaNomi(s: string): string {
    const icone = nomiDiLucide(s).filter((nome) => /wallet/i.test(nome));
    const tag = icone.length === 0 ? null : new RegExp(`</?(?:${icone.join('|')})\\b`, 'g');
    let r = s
        // Gli import con le graffe, anche su più righe.
        .replace(/import\s+(?:type\s+)?\{[^}]*\}\s*from\s*['"][^'"]+['"]/g, bianco);
    if (tag !== null) {
        r = r
            // L'icona come tag: <Wallet …/>, </Wallet>.
            .replace(tag, bianco)
            // L'icona in un attributo legato: il valore è codice (:icona="Wallet", v-bind:is="Wallet").
            .replace(/(\s(?::|v-bind:|v-[\w-]+=?)[\w.:-]*=")([^"]*)"/g, (m, prima: string, valore: string) => prima + codiceSenza(valore, icone) + '"')
            // Il codice: un file .ts o .js tutto, i blocchi <script> di un .vue.
            .replace(/(<script[^>]*>)([\s\S]*?)(<\/script>)/g, (m, a: string, codice: string, c: string) => a + codiceSenza(codice, icone) + c);
        if (!/<template[\s>]/.test(r)) r = codiceSenza(r, icone);
    }

    return r
        // La proprietà `wallet` (wallet?: boolean, { wallet: true }).
        .replace(/(^\s*|[{,]\s*)wallet\??:/gm, (m, prima: string) => prima + bianco(m.slice(prima.length)))
        // Le parole composte che contengono «wallet»: fuoriDalWallet, nel_wallet, WalletCards. «Wallet» e «Wallets» da soli restano.
        .replace(/[A-Za-z0-9_]+/g, (parola) => (/wallet/i.test(parola) && !/^wallets?$/i.test(parola) ? bianco(parola) : parola));
}

/** I file che la prova legge: i sorgenti, non le prove né le dichiarazioni dei tipi. */
const daLeggere = (nome: string) => /\.(vue|ts|js)$/.test(nome) && !/\.(test|spec)\.(ts|js)$/.test(nome) && !/\.d\.ts$/.test(nome);

function file(cartella: string): string[] {
    const dove = resolve(process.cwd(), cartella);
    return readdirSync(dove).flatMap((nome) => {
        const percorso = join(dove, nome);
        if (statSync(percorso).isDirectory()) return file(join(cartella, nome));
        return daLeggere(nome) ? [join(cartella, nome)] : [];
    });
}

/** Le righe dei sorgenti in cui il modello trova del testo, con file e riga. */
function righe(modello: RegExp, pulisci: (s: string) => string): string[] {
    return file('resources/js').flatMap((f) =>
        pulisci(senzaCommenti(readFileSync(resolve(process.cwd(), f), 'utf8')))
            .split('\n')
            .flatMap((riga, i) => (modello.test(riga) ? [`${f}:${i + 1} ${riga.trim().slice(0, 140)}`] : [])),
    );
}

describe('«Wallet» non si legge nelle pagine', () => {
    test('nessun testo di resources/js dice «Wallet»: si dice «Saldi iniziali» o «fra i saldi liberi»', () => {
        expect(righe(/wallet/i, senzaNomi)).toEqual([]);
    });

    test('il nome della pagina è «Saldi iniziali», con la minuscola', () => {
        expect(righe(/Saldi Iniziali/, (s) => s)).toEqual([]);
    });

    test('la pagina si chiama con il suo nome, «Saldi iniziali», non «la pagina dei saldi»', () => {
        expect(righe(/pagina dei saldi/i, (s) => s)).toEqual([]);
    });

    test('controprova — l\'icona e i nomi passano, i commenti non contano, una frase sì', () => {
        const conIcona = (corpo: string) => `<script setup lang="ts">\nimport { Info, Wallet, Lock } from 'lucide-vue-next';\n</script>\n<template>\n${corpo}\n</template>`;
        const nomi = [
            "import { Info, Wallet, Lock } from 'lucide-vue-next';",
            "import {\n    AlertTriangle,\n    Wallet,\n} from 'lucide-vue-next';",
            conIcona('<Wallet class="h-4 w-4" />'),
            conIcona('<RigaDellaGuida :icona="Wallet" />'),
            conIcona('<component v-bind:is="Wallet" />'),
            "import { Wallet } from 'lucide-vue-next';\nconst voci = [{ title: 'Saldi iniziali', icon: Wallet, href: '/' }];",
            "import { Wallet } from 'lucide-vue-next';\nconst posizione = { posizione: Wallet,\n};",
            "import { Wallet } from 'lucide-vue-next';\nconst a = h(Wallet, { class: 'w-2.5 h-2.5' });",
            "import { Wallet } from 'lucide-vue-next';\nvoce('saldi', 'Saldi di apertura', 3, Wallet, {});",
            "import { Wallet as IconaDelSaldo } from 'lucide-vue-next';\nconst a = h(IconaDelSaldo);",
            '<WalletCards class="w-4 h-4" />',
            '    wallet?: boolean;',
            'const nelWallet = (r) => r.legata.nel_wallet;',
            '/* il credito nel Wallet */ const a = 1; // resta nel Wallet',
            '<!-- la strada del Wallet -->',
        ];
        for (const n of nomi) expect(senzaNomi(senzaCommenti(n)), n).not.toMatch(/wallet/i);

        const frasi = [
            '<th class="px-4 py-2">Nel Wallet</th>',
            "if (!confirm('Rimuovere questo saldo dal wallet?')) return;",
            'page-subtitle="Configura il Wallet finanziario di partenza per ogni unità immobiliare."',
            '<span>Wallet</span>',
            "const t = `resta nel Wallet: ${x}`;",
            // Le regole di prima toglievano un «Wallet» dopo «(», «,» o «chiave:», anche dentro un testo.
            '<p>Il saldo va nel conto (Wallet).</p>',
            "const t = 'Strada: Wallet, sulla stessa gestione';",
            "const t = 'i saldi, Wallet, e le rate';",
            // Il file che importa l'icona: il suo «Wallet» in un testo o in una stringa si trova lo stesso.
            conIcona('<span>Il Wallet</span>'),
            conIcona('<Dato :titolo="\'Nel Wallet\'" />'),
            "import { Wallet } from 'lucide-vue-next';\nconst voci = [{ title: 'Il Wallet', icon: Wallet }];",
            // «Wallets», che la regola dei nomi composti toglieva.
            '<span>Due Wallets</span>',
            // Un «Wallet» che lucide non ha importato non è l'icona.
            "const voci = [{ icon: Wallet }];",
        ];
        for (const f of frasi) expect(senzaNomi(senzaCommenti(f)), f).toMatch(/wallet/i);

        // I file .js si leggono; le prove e le dichiarazioni dei tipi no.
        expect(['pagina.vue', 'calcolo.ts', 'operaio.js', 'calcolo.test.ts', 'calcolo.test.js', 'tipi.d.ts'].filter(daLeggere)).toEqual(['pagina.vue', 'calcolo.ts', 'operaio.js']);
        // «la pagina dei saldi» si trova anche in un testo lungo, con la maiuscola.
        expect(/pagina dei saldi/i.test(senzaCommenti('<span>Correggi dalla Pagina dei saldi.</span>'))).toBe(true);
    });
});
