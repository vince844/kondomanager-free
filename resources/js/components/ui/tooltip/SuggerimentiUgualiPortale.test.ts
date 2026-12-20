// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I suggerimenti del portale dei condòmini sono quelli dello studio (decisione 1034 (5), 05/12/2026).
 *
 * - Il suggerimento (`ui/tooltip`) è nero con la scritta bianca in tutti e due i temi: lo stile sta in `lib/suggerimento.ts`, lo stesso dello studio.
 * - Le pagine del portale non lo colorano e non lo misurano: su `TooltipContent` passano al più `w-80`, `space-y-*`, `z-*` e `pointer-events-none`.
 * - L'icona «i» che apre un suggerimento è grigia, nera al passaggio, 14 pixel.
 * - Nessun riquadro bianco a comparsa (`HoverCard`) per spiegare un campo: la spiegazione è la «i» di `SuggerimentoDellaI`, che si apre anche al tocco.
 *
 * Il portale qui è: le pagine in una cartella `user/`, `pages/portale/`, `components/portale/` e `layouts/PortaleLayout.vue`. Le pagine dello studio
 * le guarda `SuggerimentiUguali.test.ts` del ramo dello studio.
 */
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, sep } from 'node:path';
import { describe, expect, test } from 'vitest';
import { STILE_DEL_SUGGERIMENTO } from '@/lib/suggerimento';

const RADICE = join(__dirname, '..', '..', '..');

function tutti(cartella = RADICE): string[] {
    return readdirSync(cartella).flatMap((nome) => {
        const percorso = join(cartella, nome);
        if (statSync(percorso).isDirectory()) return nome === 'node_modules' ? [] : tutti(percorso);
        return /\.(vue|ts)$/.test(nome) && !nome.endsWith('.test.ts') && !nome.endsWith('.d.ts') ? [relative(RADICE, percorso)] : [];
    });
}

const delPortale = (rel: string) =>
    rel.split(sep).includes('user')
    || rel.startsWith(join('pages', 'portale') + sep)
    || rel.startsWith(join('components', 'portale') + sep)
    || rel === join('layouts', 'PortaleLayout.vue');

const FILE = tutti().filter(delPortale);
const testo = (rel: string) => readFileSync(join(RADICE, rel), 'utf8');

const AMMESSE = /^(w-80|space-y-[\d.]+|z-\d+|z-\[\d+\]|pointer-events-none)$/;
const COLORE = /^(?:dark:|hover:|group-hover:)*(?:text|bg|border)-(?:slate|gray|zinc|neutral|stone|red|rose|orange|amber|yellow|emerald|green|teal|sky|blue|indigo|violet|purple|primary)\b/;

describe('i suggerimenti del portale', () => {
    test('le pagine del portale ci sono (la guardia non gira a vuoto)', () => {
        expect(FILE.length).toBeGreaterThan(20);
        expect(FILE).toContain(join('pages', 'segnalazioni', 'user', 'SegnalazioniEdit.vue'));
        expect(FILE).toContain(join('layouts', 'PortaleLayout.vue'));
    });

    test('lo stile comune è quello dello studio: nero con la scritta bianca anche nel tema scuro', () => {
        expect(STILE_DEL_SUGGERIMENTO).toContain('bg-neutral-950');
        expect(STILE_DEL_SUGGERIMENTO).toContain('text-white');
        expect(STILE_DEL_SUGGERIMENTO).not.toMatch(/foreground|background/);
        const componente = testo(join('components', 'ui', 'tooltip', 'TooltipContent.vue'));
        expect(componente).toContain('STILE_DEL_SUGGERIMENTO');
        expect(componente).toMatch(/collisionPadding: 8\b/);
    });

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

    test('nessun riquadro bianco a comparsa per spiegare un campo', () => {
        expect(FILE.filter((rel) => /<HoverCard\b|h\(HoverCard\b/.test(testo(rel)))).toEqual([]);
    });

    test('nei trigger dei suggerimenti la «i» è di 14 pixel e nessuno la colora', () => {
        const fuori: string[] = [];
        for (const rel of FILE.filter((f) => f.endsWith('.vue'))) {
            for (const b of testo(rel).matchAll(/<TooltipTrigger\b[^>]*>([\s\S]*?)<\/TooltipTrigger>/g)) {
                if (!/<(Info|HelpCircle|CircleHelp)\b/.test(b[1])) continue;
                for (const t of b[1].matchAll(/<(\w+)\b([^>]*)>/g)) {
                    const classe = t[2].match(/(?<![:\w-])class="([^"]*)"/)?.[1] ?? '';
                    const colori = classe.split(/\s+/).filter((c) => COLORE.test(c));
                    if (colori.length) fuori.push(`${rel}: <${t[1]}> ${colori.join(' ')}`);
                    if (/^(Info|HelpCircle|CircleHelp)$/.test(t[1]) && !/\bh-3\.5\b/.test(classe)) fuori.push(`${rel}: <${t[1]}> non è di 14 pixel`);
                }
            }
        }
        expect(fuori).toEqual([]);
    });

    test('i moduli del portale spiegano i campi con la «i» comune', () => {
        const moduli = ['comunicazioni', 'segnalazioni', 'documenti', 'eventi'].flatMap((m) => {
            const nome = m[0].toUpperCase() + m.slice(1);
            return [join('pages', m, 'user', `${nome}New.vue`), join('pages', m, 'user', `${nome}Edit.vue`)];
        }).filter((rel) => rel !== join('pages', 'segnalazioni', 'user', 'SegnalazioniNew.vue'));
        // Dal 19/12/2026 (decisione 1547 (3)) una pagina può montare il suo modulo da `components/portale/moduli/` (l'evento, nuovo e
        // modifica): si legge la pagina insieme ai moduli che importa da lì.
        const conIlModulo = (rel: string) => [
            testo(rel),
            ...[...testo(rel).matchAll(/from '@\/(components\/portale\/moduli\/\w+\.vue)'/g)].map((m) => testo(join(...m[1].split('/')))),
        ].join('\n');
        for (const rel of moduli) expect(conIlModulo(rel), rel).toContain('<SuggerimentoDellaI');
    });
});
