// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * In testa agli elenchi di condomini, anagrafiche e fornitori, sotto i 640 pixel (decisione 1482):
 * - l'ordine è il pulsante principale («Nuovo …», `max-sm:order-1`), gli altri pulsanti corti («Categorie», `order-2`), «Esporta» (`order-3`),
 *   «Guida» (`order-4`); i pulsanti lunghi («Apri gli esercizi», il condominio di esempio) vanno sotto, a tutta larghezza (`order-5`);
 * - «Esporta» e «Guida» sono pulsanti da 30 pixel con la sola icona: il nome resta in un testo `sr-only` per il lettore di schermo, e nel
 *   suggerimento (`SuggerimentoDellIconaSola`), che si apre solo sotto i 640 pixel;
 * - dal computer non cambia niente: le classi nuove hanno tutte `max-sm:`, e le altre sono quelle di prima.
 *
 * Il CSS non si misura in jsdom: le classi si leggono dal sorgente della riga e dal pulsante di «Esporta» montato. La misura vera è nel giro a video.
 */

import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const JS = join(__dirname, '..', '..');
const sorgente = (rel: string) => readFileSync(join(JS, rel), 'utf8');

/** La riga dei pulsanti in testa all'elenco: da «RIGA 1» a «RIGA 2». */
function rigaInTesta(rel: string): string {
    const s = sorgente(rel);
    const inizio = s.indexOf('<!-- RIGA 1');
    const fine = s.indexOf('<!-- RIGA 2');
    expect(inizio, rel).toBeGreaterThan(-1);
    expect(fine, rel).toBeGreaterThan(inizio);

    return s.slice(inizio, fine);
}

/** Le classi dell'elemento con quell'attributo, dentro la riga. */
function classiDi(riga: string, attributo: string): string[] {
    const da = riga.indexOf(attributo);
    expect(da, attributo).toBeGreaterThan(-1);
    const dopo = riga.slice(da);
    const m = dopo.match(/(?:^|\s):?class="([^"]*)"/);
    expect(m, attributo).not.toBeNull();

    return m![1].replace(/[[\]',]/g, (c) => (c === ',' ? ' ' : c)).split(/\s+/).filter(Boolean);
}

const ordine = (classi: string[]) => Number(classi.find((c) => c.startsWith('max-sm:order-'))?.replace('max-sm:order-', '') ?? NaN);

// Le classi dei pulsanti dal computer, come erano prima della decisione 1482: non devono cambiare.
const GUIDA_DAL_COMPUTER =
    'inline-flex h-[30px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

const ELENCHI = [
    { rel: 'pages/buildings/BuildingsList.vue', nuovo: 'data-azione="nuovo-condominio"', corti: [] as string[] },
    { rel: 'pages/anagrafiche/AnagraficheList.vue', nuovo: 'data-azione="nuova-anagrafica"', corti: [] as string[] },
    { rel: 'pages/fornitori/FornitoriList.vue', nuovo: 'data-azione="nuovo-fornitore"', corti: ['data-azione="categorie"'] },
];

describe('la riga in testa agli elenchi sotto i 640 pixel (decisione 1482)', () => {
    test.each(ELENCHI)('$rel: il principale, i corti, «Esporta», «Guida» con la sola icona', ({ rel, nuovo, corti }) => {
        const riga = rigaInTesta(rel);

        expect(ordine(classiDi(riga, nuovo))).toBe(1);
        for (const corto of corti) {
            expect(ordine(classiDi(riga, corto))).toBe(2);
        }
        // «Esporta» è il componente comune: il suo ordine (3) lo prova la prova di sotto.
        expect(riga).toContain('<MenuEsporta');

        const guida = classiDi(riga, 'data-azione="guida"');
        expect(ordine(guida)).toBe(4);
        expect(guida).toEqual(expect.arrayContaining(['max-sm:w-[30px]', 'max-sm:px-0', 'max-sm:gap-0', 'h-[30px]']));
        expect(guida.filter((c) => !c.startsWith('max-sm:')).join(' ')).toBe(GUIDA_DAL_COMPUTER);
        expect(riga).toMatch(/<SuggerimentoDellIconaSola testo="Guida">\s*<button[^>]*data-azione="guida"/);
        expect(riga).toMatch(/<span class="max-sm:sr-only">Guida<\/span>/);
    });

    test('i condomini: «Apri gli esercizi» e il condominio di esempio vanno sotto, a tutta larghezza', () => {
        const riga = rigaInTesta('pages/buildings/BuildingsList.vue');

        expect(riga).toMatch(/:class="\[PULSANTE_NERO, 'w-full sm:w-auto max-sm:order-5'\]"\s*data-testid="apri-gli-esercizi"/);
        // Il pulsante del condominio di esempio è in un componente suo: l'ordine e la larghezza li dà la riga.
        expect(riga).toContain('max-sm:[&>[data-azione=condominio-demo]]:order-5');
        expect(riga).toContain('max-sm:[&>[data-azione=condominio-demo]]:basis-full');
        // «Nuovo condominio» non è più largo quanto la riga: divide la riga con le due icone.
        const nuovo = classiDi(riga, 'data-azione="nuovo-condominio"');
        expect(nuovo).toContain('max-sm:flex-1');
        expect(nuovo).not.toContain('w-full');
        expect(nuovo).toContain('sm:w-auto');
    });

    test('dal computer le classi nuove sono solo `max-sm:`', () => {
        for (const { rel } of ELENCHI) {
            const nuove = rigaInTesta(rel).match(/\bmax-sm:[^\s"']+/g) ?? [];
            expect(nuove.length, rel).toBeGreaterThan(0);
        }
    });
});

describe('«Esporta» al telefono', () => {
    const STUB = {
        DropdownMenu: { template: '<div data-menu><slot /></div>' },
        DropdownMenuTrigger: { template: '<div><slot /></div>' },
        DropdownMenuContent: { template: '<div><slot /></div>' },
        DropdownMenuItem: { template: '<div><slot /></div>' },
        Drawer: { props: ['open'], template: '<div v-if="open" data-cassetto><slot /></div>' },
        DrawerContent: { template: '<div><slot /></div>' },
        DrawerHeader: { template: '<div><slot /></div>' },
        DrawerTitle: { template: '<p><slot /></p>' },
        DrawerDescription: { template: '<p><slot /></p>' },
    };

    function schermo(larghezza: number) {
        vi.stubGlobal('matchMedia', (query: string) => {
            const max = Number(query.match(/max-width:\s*(\d+)px/)?.[1] ?? 0);

            return { matches: larghezza <= max, media: query, addEventListener: () => {}, removeEventListener: () => {}, addListener: () => {}, removeListener: () => {} };
        });
    }

    async function monta() {
        const MenuEsporta = (await import('./MenuEsporta.vue')).default;

        return mount(MenuEsporta, {
            props: { conteggio: '53 fornitori', urlExcel: '/x.xlsx', urlCsv: '/x.csv', rigaExcel: 'Le partite IVA restano come sono' },
            global: { stubs: STUB },
        });
    }

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    test('sotto i 640 pixel: 30 pixel, terzo nella riga, il nome per il lettore di schermo e nel suggerimento', async () => {
        schermo(390);
        const w = await monta();
        const pulsante = w.get('button[data-azione="esporta"]');

        expect(pulsante.classes()).toEqual(expect.arrayContaining(['h-[30px]', 'max-sm:w-[30px]', 'max-sm:px-0', 'max-sm:gap-0', 'max-sm:order-3']));
        expect(pulsante.get('span').text()).toBe('Esporta');
        expect(pulsante.get('span').classes()).toContain('max-sm:sr-only');
        expect(pulsante.findAll('svg').at(-1)!.classes()).toContain('max-sm:hidden');
        expect(w.findComponent({ name: 'TooltipRoot' }).props('disabled')).toBe(false);
    });

    test('dal computer il menu di prima, senza suggerimento', async () => {
        schermo(1440);
        const w = await monta();
        const pulsante = w.get('button[data-azione="esporta"]');

        expect(w.find('[data-menu]').exists()).toBe(true);
        expect(pulsante.classes().some((c) => c.startsWith('max-sm:'))).toBe(false);
        expect(w.findComponent({ name: 'TooltipRoot' }).exists()).toBe(false);
    });

    test('fra 640 e 767 pixel il cassetto dal basso, con il nome scritto e il suggerimento spento', async () => {
        schermo(700);
        const w = await monta();

        expect(w.find('[data-menu]').exists()).toBe(false);
        expect(w.findComponent({ name: 'TooltipRoot' }).props('disabled')).toBe(true);
    });
});
