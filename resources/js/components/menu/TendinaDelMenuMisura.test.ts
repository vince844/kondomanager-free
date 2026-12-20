// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le misure della tendina del menu in alto, con il carattere della pagina (Instrument Sans, `resources/js/test/larghezzaDelCarattere.ts`):
 *
 * - **la frase di ogni voce sta su una riga** (decisione 1471): in ognuna delle quattro lingue la frase, a 12 pixel (`text-xs`), sta nella colonna della
 *   tendina; la colonna si calcola dalle classi del pannello e della voce. Se una frase nuova non ci sta, si accorcia la frase, non la scritta;
 * - **la barra dello studio sta nei 1.280 pixel con le due frecce** (decisione 1472): le voci di un amministratore, con l'icona, `px-2`, la freccia di
 *   «Condomini» e «Rubrica» a 4 pixel dal nome e i numeri di «Allegati» e «Commenti» a due cifre, più il logo e le icone a destra.
 *
 * Che cosa non copre: il disegno del browser (è il modello delle classi; il giro lo fotografa); il cassetto del telefono, che non ha frasi né frecce.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from 'vitest';
import { instrumentSans, radiceDelProgetto } from '@/test/larghezzaDelCarattere';

const tendina = readFileSync(join(__dirname, 'TendinaDelMenu.vue'), 'utf8').replace(/\s+/g, ' ');
const intestazione = readFileSync(join(__dirname, '../AppHeader.vue'), 'utf8');
const parole = (lingua: string) => readFileSync(join(radiceDelProgetto, `lang/${lingua}/appHeader.php`), 'utf8');
const voce = (testo: string, chiave: string) => testo.match(new RegExp(`'${chiave}'\\s*=>\\s*"([^"]+)"`))?.[1] ?? '';
const normale = instrumentSans(400);
const media = instrumentSans(500);
const grassetto = instrumentSans(700);

describe('la frase di ogni voce sta su una riga (decisione 1471)', () => {
    // Il pannello: 256 pixel per colonna più 16, il bordo (1 + 1) e `p-2`; fra le colonne `gap-x-1`. La voce: `px-2.5`, l'icona da 16 con `gap-3`.
    test('le classi da cui si calcola la colonna sono quelle della tendina', () => {
        expect(tendina).toContain('colonne.value * 256 + 16');
        expect(tendina).toContain('rounded-xl border border-border bg-popover p-2');
        expect(tendina).toContain('<ul class="grid gap-x-1"');
        expect(tendina).toContain('class="flex items-start gap-3 rounded-lg px-2.5 py-2');
        expect(tendina).toContain('class="mt-0.5 size-4 shrink-0 text-muted-foreground"');
        expect(tendina).toContain('class="block whitespace-nowrap text-xs leading-snug text-muted-foreground" data-frase-tendina');
    });

    const colonna = (2 * 256 + 16 - 2 - 2 * 8 - 4) / 2;
    const perIlTesto = colonna - 2 * 10 - 16 - 12;

    test('le due frasi nuove: «Da un altro programma» e «Ditte e professionisti»; le altre restano', () => {
        const it = parole('it');
        expect(voce(it, 'importaDatiFrase')).toBe('Da un altro programma');
        expect(voce(it, 'fornitoriFrase')).toBe('Ditte e professionisti');
        expect(voce(it, 'elencoCondominiFrase')).toBe('Tutti i condomini dello studio');
        expect(voce(it, 'anagraficheFrase')).toBe('Persone, condòmini e collaboratori');
    });

    test.each(['it', 'en', 'es', 'pt'])('in «%s» ogni frase e ogni nome stanno nella colonna, su una riga', (lingua) => {
        const testo = parole(lingua);
        const troppo: string[] = [];
        for (const chiave of ['elencoCondomini', 'importaDati', 'anagrafiche', 'fornitori']) {
            const [nome, frase] = [voce(testo, chiave), voce(testo, `${chiave}Frase`)];
            expect(nome, chiave).not.toBe('');
            expect(frase, `${chiave}Frase`).not.toBe('');
            if (normale(frase, 12) > perIlTesto) troppo.push(`${frase}: ${normale(frase, 12).toFixed(1)} pixel`);
            if (media(nome, 13) > perIlTesto) troppo.push(`${nome}: ${media(nome, 13).toFixed(1)} pixel`);
        }
        expect(troppo, `la colonna ha ${perIlTesto} pixel per il testo`).toEqual([]);
    });
});

/** Il testo senza i blocchi `children: [ … ]` (le voci delle tendine), con le parentesi contate. */
function senzaSottomenu(testo: string): string {
    let fuori = '';
    let i = 0;
    while (i < testo.length) {
        const inizio = testo.indexOf('children: [', i);
        if (inizio === -1) return fuori + testo.slice(i);
        fuori += testo.slice(i, inizio);
        let livello = 0;
        let j = inizio + 'children: '.length;
        for (; j < testo.length; j++) {
            if (testo[j] === '[') livello++;
            if (testo[j] === ']' && --livello === 0) break;
        }
        i = j + 1;
    }
    return fuori;
}

describe('la barra dello studio sta nei 1.280 pixel con le due frecce (decisione 1472)', () => {
    const blocco = intestazione.slice(intestazione.indexOf('const mainNavItems'), intestazione.indexOf('\n]);', intestazione.indexOf('const mainNavItems')));
    const it = parole('it');
    const voci = [...senzaSottomenu(blocco).matchAll(/type: '(link|parent)'(?: as const)?,\s*title: trans\('appHeader\.(\w+)'\)/g)].map((m) => ({
        tendina: m[1] === 'parent',
        chiave: m[2],
        titolo: voce(it, m[2]),
    }));

    test('le classi da cui si calcola la riga sono quelle della barra', () => {
        const piatto = intestazione.replace(/\s+/g, ' ');
        expect(piatto).toContain('<nav class="ml-6 flex items-center gap-1 h-full">');
        expect(piatto).toContain('class="h-9 px-2 flex items-center text-sm font-medium rounded-md"');
        expect(piatto).toContain('<component v-if="item.icon" :is="item.icon" class="mr-2 h-4 w-4" />');
        expect(piatto).toContain('data-badge-menu-alto class="ml-1.5 inline-flex h-[18px] min-w-[18px]');
        expect(piatto).toContain('<Button variant="ghost" size="icon" class="relative rounded-full p-1" aria-label="Il tuo profilo">');
        expect(tendina).toContain("'group h-9 px-2 flex items-center text-sm font-medium cursor-pointer");
        expect(tendina).toContain(":class=\"aspetto === 'studio' ? '-ml-1' : ''\"");
        expect(voci.map((v) => v.chiave)).toEqual(['dashboard', 'condomini', 'rubrica', 'bacheca', 'segnalazioni', 'documenti', 'allegati', 'commenti', 'agenda']);
        expect(voci.filter((v) => v.tendina).map((v) => v.titolo)).toEqual(['Condomini', 'Rubrica']);
    });

    /**
     * La riga: il logo (32), `ml-6`, ogni voce, `gap-1` fra le voci, e a destra le due icone (36 l'una, 4 fra loro), 8 di spazio e il pulsante del profilo
     * (`size="icon"`, 36): a destra 120 pixel, quanti ne misura il browser.
     */
    function riga(cifre: string): number {
        // La voce: `px-2` (8 + 8), l'icona da 16 e 8 di spazio, il nome a 14 pixel; la tendina ha la freccia da 14 a 4 pixel dal nome (8 di `gap-2`
        // meno 4 di `-ml-1`); «Allegati» e «Commenti» hanno il numero (`ml-1.5`, 6 di imbottitura per lato, 11 pixel in grassetto, almeno 18).
        const numero = 6 + Math.max(18, 12 + grassetto(cifre, 11));
        const perVoce = (v: (typeof voci)[number]) =>
            16 + 16 + 8 + media(v.titolo, 14) + (v.tendina ? 4 + 14 : 0) + (['allegati', 'commenti'].includes(v.chiave) ? numero : 0);

        return 32 + 24 + voci.reduce((somma, v) => somma + perVoce(v), 0) + 4 * (voci.length - 1) + 2 * 36 + 4 + 8 + 36;
    }

    test('con i numeri a due cifre la riga sta nei 1.248 pixel della barra (1.280 meno `px-4`); con una cifra anche con la barra di scorrimento', () => {
        console.info(`La barra dello studio con le frecce: ${riga('1').toFixed(1)} pixel con i numeri a una cifra, ${riga('12').toFixed(1)} a due.`);
        expect(riga('12')).toBeLessThanOrEqual(1280 - 32);
        expect(riga('1')).toBeLessThanOrEqual(1280 - 32 - 15);
    });
});
