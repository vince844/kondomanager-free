// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Un solo aspetto per tutti i suggerimenti dello studio (decisione del 05/12/2026).
 *
 * - Il suggerimento (`ui/tooltip`) è nero con la scritta bianca nel tema chiaro e nel tema scuro, 12 pixel, largo al massimo 320; nel tema scuro ha un
 *   bordo grigio sottile. Lo stile sta in `lib/suggerimento.ts` e solo lì.
 * - Le pagine non lo colorano e non lo misurano: su `TooltipContent` passano al più `w-80` (un dettaglio a righe), `space-y-*`, `z-*` e
 *   `pointer-events-none`.
 * - L'icona «i» che apre un suggerimento è grigia, nera al passaggio (bianca nel tema scuro), 14 pixel: nessun colore suo (indaco, ambra, rosso…).
 * - I riquadri bianchi a comparsa (`HoverCard`) non spiegano più niente nelle pagine dello studio: restano solo i due menu della barra in alto. Le
 *   pagine del portale (`pages/**\/user/`) sono del ramo del portale e qui non si guardano.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import SuggerimentoDellaI from '@/components/assemblee/convocazione/SuggerimentoDellaI.vue';
import { CLASSE_DELLA_I, STILE_DEL_SUGGERIMENTO } from '@/lib/suggerimento';
import { ancoraVecchio } from '@/lib/cartelleAncoraVecchie';

const RADICE = join(__dirname, '..', '..', '..');

function fileDelloStudio(cartella = RADICE): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        const rel = relative(RADICE, percorso);
        if (statSync(percorso).isDirectory()) {
            if (rel === join('components', 'ui') || nome === 'user') return [];
            return fileDelloStudio(percorso);
        }
        return /\.(vue|ts)$/.test(nome) && !nome.endsWith('.test.ts') && !nome.endsWith('.d.ts') ? [rel] : [];
    });
}

// Le cartelle ancora nella grafica di prima restano fuori fino alla loro tappa della beta.5 (`lib/cartelleAncoraVecchie.ts`).
const FILE = fileDelloStudio().filter((rel) => !ancoraVecchio(rel));
const testo = (rel: string) => readFileSync(join(RADICE, rel), 'utf8');

/** Le classi che una pagina può passare a `TooltipContent`: niente colori, misure, bordi, ombre, margini interni. */
const AMMESSE = /^(w-80|space-y-[\d.]+|z-\d+|z-\[\d+\]|pointer-events-none)$/;

/** Un colore sull'icona «i» o su chi la contiene: solo il grigio e il nero del tema vanno bene. */
const COLORE = /^(?:dark:|hover:|group-hover:)*(?:text|bg|border)-(?:slate|gray|zinc|neutral|stone|red|rose|orange|amber|yellow|emerald|green|teal|sky|blue|indigo|violet|purple|primary)\b/;

describe('lo stile del suggerimento', () => {
    test('nero con la scritta bianca in tutti e due i temi, bordo grigio nel tema scuro, 12 pixel, al massimo 320', () => {
        expect(STILE_DEL_SUGGERIMENTO).toContain('bg-neutral-950');
        expect(STILE_DEL_SUGGERIMENTO).toContain('text-white');
        expect(STILE_DEL_SUGGERIMENTO).toContain('dark:border-neutral-700');
        expect(STILE_DEL_SUGGERIMENTO).toContain('text-xs');
        expect(STILE_DEL_SUGGERIMENTO).toContain('max-w-80');
        // Non segue più il tema: niente `bg-foreground`, che nel tema scuro lo faceva bianco.
        expect(STILE_DEL_SUGGERIMENTO).not.toMatch(/foreground|background/);
    });

    test('`TooltipContent` usa lo stile comune, la freccetta è nera come lui, e sta a 8 pixel dal bordo dello schermo', () => {
        const s = testo('components/ui/tooltip/TooltipContent.vue');
        expect(s).toContain('STILE_DEL_SUGGERIMENTO');
        expect(s).toMatch(/collisionPadding: 8\b/);
        expect(s).toMatch(/<TooltipArrow class="bg-neutral-950 fill-neutral-950/);
        expect(s).not.toContain('bg-foreground');
    });
});

describe('le pagine non colorano e non misurano il suggerimento', () => {
    test('su `<TooltipContent>` solo larghezza fissa, spazio fra i paragrafi, strato', () => {
        const fuori: string[] = [];
        for (const rel of FILE.filter((f) => f.endsWith('.vue'))) {
            for (const m of testo(rel).matchAll(/<TooltipContent\b([^>]*)>/g)) {
                const classe = m[1].match(/(?<![:\w-])class="([^"]*)"/)?.[1] ?? '';
                const vietate = classe.split(/\s+/).filter((c) => c && !AMMESSE.test(c));
                if (vietate.length) fuori.push(`${rel}: ${vietate.join(' ')}`);
                if (/:class=/.test(m[1])) fuori.push(`${rel}: :class su TooltipContent`);
            }
        }
        expect(fuori).toEqual([]);
    });

    test('nei `h(TooltipContent, …)` delle colonne, lo stesso', () => {
        const fuori: string[] = [];
        for (const rel of FILE.filter((f) => f.endsWith('.ts'))) {
            for (const m of testo(rel).matchAll(/h\(TooltipContent,\s*\{([^}]*)\}/g)) {
                const classe = m[1].match(/class:\s*'([^']*)'/)?.[1] ?? '';
                const vietate = classe.split(/\s+/).filter((c) => c && !AMMESSE.test(c));
                if (vietate.length) fuori.push(`${rel}: ${vietate.join(' ')}`);
            }
        }
        expect(fuori).toEqual([]);
    });

    // Dalla tappa 9 della beta.5 i raggruppamenti del menu in alto dello studio usano la tendina comune (`components/menu/TendinaDelMenu.vue`, decisione
    // 1444): resta il menu del gestionale, che la prende con la sua tappa.
    test('nessun riquadro bianco a comparsa per spiegare: resta il menu della barra in alto del gestionale', () => {
        const conHoverCard = FILE.filter((rel) => /<HoverCard\b|h\(HoverCard\b/.test(testo(rel)));
        expect(conHoverCard.map(rel => rel.replaceAll('\\', '/')).sort()).toEqual(['components/GestionaleHeader.vue']);
    });
});

describe('la «i»', () => {
    test('nei trigger dei suggerimenti l\'icona è di 14 pixel e nessuno la colora', () => {
        const fuori: string[] = [];
        for (const rel of FILE.filter((f) => f.endsWith('.vue'))) {
            for (const b of testo(rel).matchAll(/<TooltipTrigger\b[^>]*>([\s\S]*?)<\/TooltipTrigger>/g)) {
                if (!/<(Info|HelpCircle|CircleHelp)\b/.test(b[1])) continue;
                for (const t of b[1].matchAll(/<(\w+)\b([^>]*)>/g)) {
                    const classe = t[2].match(/(?<![:\w-])class="([^"]*)"/)?.[1] ?? '';
                    const colori = classe.split(/\s+/).filter((c) => COLORE.test(c) && !/^focus/.test(c));
                    if (colori.length) fuori.push(`${rel}: <${t[1]}> ${colori.join(' ')}`);
                    if (/^(Info|HelpCircle|CircleHelp)$/.test(t[1]) && !/\bh-3\.5\b/.test(classe)) fuori.push(`${rel}: <${t[1]}> non è di 14 pixel`);
                }
            }
        }
        expect(fuori).toEqual([]);
    });

    test('`SuggerimentoDellaI`: grigia, nera al passaggio, e il titolo in grassetto sopra il testo', async () => {
        expect(CLASSE_DELLA_I).toBe('text-muted-foreground transition-colors hover:text-foreground');
        const w = mount(SuggerimentoDellaI, { props: { testo: 'Si propone da solo nei pagamenti con bonifico.', titolo: 'Banca' } });
        const bottone = w.get('button');
        expect(bottone.classes()).toEqual(expect.arrayContaining(['text-muted-foreground', 'hover:text-foreground']));
        expect(bottone.attributes('aria-label')).toBe('Banca. Si propone da solo nei pagamenti con bonifico.');
        expect(bottone.html()).not.toMatch(/indigo/);
    });
});
