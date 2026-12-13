// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le guide delle due pagine nuove della Coda 1016 (scettico 2b, B8): la guida delle tabelle dice «Con alcune unità», quella delle quote dice «Riporta a 1000».
 * Ogni voce porta la riga di codice che la prova (`prova: file:riga «testo»`): la prova controlla che la riga citata contenga ancora il testo, così una
 * riga spostata si vede qui e non in una guida che mente.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import TabelleGuide from './TabelleGuide.vue';
import { euro, ripartisciInCentesimi } from '@/lib/gestionale/tabelle/tabellaConAlcuneUnita';
import QuoteMillesimiGuide from './QuoteMillesimiGuide.vue';

afterEach(() => { document.body.innerHTML = ''; });

const radice = process.cwd();
const citazioni = (guida: string) => [...readFileSync(resolve(radice, guida), 'utf8').matchAll(/prova: (\S+?):(\d+) «(.*?)» -->/g)].map((m) => ({ file: m[1], riga: Number(m[2]), testo: m[3] }));

describe('le guide delle due pagine nuove', () => {
    test('la guida delle tabelle dice «Con alcune unità», a schema', async () => {
        mount(TabelleGuide, { props: { open: true, scheda: 'crearne' }, attachTo: document.body });
        await nextTick();
        const voce = document.body.querySelector('[data-testid="guida-con-alcune-unita"]');

        expect(voce).not.toBeNull();
        const testo = voce!.textContent!.replace(/\s+/g, ' ');
        expect(testo).toContain('Con alcune unità');
        expect(document.body.querySelector('[data-testid="guida-riporta-a-1000"]')!.textContent).toContain('Riporta a 1000');
        expect(voce!.querySelectorAll('li').length).toBeGreaterThanOrEqual(4);
    });

    test('dall\'elenco si apre sulle tre strade, con «Duplica» e «Con alcune unità» e il menu della riga', async () => {
        mount(TabelleGuide, { props: { open: true }, attachTo: document.body });
        await nextTick();
        const strade = document.body.querySelector('[data-testid="guida-quale-strada"]')!;

        expect([...strade.querySelectorAll('h4')].map((t) => t.textContent!.trim())).toEqual(['Nuova tabella', 'Duplica', 'Con alcune unità']);
        expect(document.body.querySelectorAll('[data-testid="guida-menu-della-riga"] li')).toHaveLength(5);
        expect(document.body.querySelector('[data-testid="guida-duplica"]')).toBeNull();
    });

    test('«Duplica» dice che cosa copia e che cosa resta fuori; il caso dei box ha le cifre del riparto', async () => {
        mount(TabelleGuide, { props: { open: true, scheda: 'crearne' }, attachTo: document.body });
        await nextTick();
        const duplica = document.body.querySelector('[data-testid="guida-duplica"]')!.textContent!.replace(/\s+/g, ' ');

        expect(duplica).toContain('le unità e il valore di ognuna');
        expect(duplica).toContain('nessuna usa la copia finché non la scegli');
        const cifre = [...document.body.querySelectorAll('[data-testid="guida-caso-dei-box"] tbody tr')].map((r) => [...r.querySelectorAll('td')].slice(1).map((c) => c.textContent));
        const inEuro = (pesi: string[]) => ripartisciInCentesimi(60000, pesi).map((c) => euro(c).replace(/\u00a0/g, ' '));
        expect(cifre).toEqual([inEuro(['25', '35']), inEuro(['1', '1'])]);
    });

    test('«Nuova tabella» la apre su «Tipi e misure», e la tabella di un gruppo ha la sua scheda', async () => {
        const w = mount(TabelleGuide, { props: { open: true, scheda: 'tipi' }, attachTo: document.body });
        await nextTick();
        expect(document.body.textContent).toContain('Ascensore e Scale (Art. 1124)');
        w.unmount();
        mount(TabelleGuide, { props: { open: true, scheda: 'assemblee' }, attachTo: document.body });
        await nextTick();
        expect(document.body.querySelector('[data-testid="guida-tabella-di-un-gruppo"]')).not.toBeNull();
    });

    test('la guida delle quote dice «Riporta a 1000», a schema', async () => {
        mount(QuoteMillesimiGuide, { props: { open: true }, attachTo: document.body });
        await nextTick();
        const voce = document.body.querySelector('[data-guida="riporta-a-1000"]');

        expect(voce).not.toBeNull();
        const testo = voce!.textContent!.replace(/\s+/g, ' ');
        expect(testo).toContain('Salva quote');
        expect(testo).toContain('decimali');
        expect(voce!.querySelectorAll('li').length).toBeGreaterThanOrEqual(4);
    });

    test.each([
        'resources/js/components/guides/TabelleGuide.vue',
        'resources/js/components/guides/QuoteMillesimiGuide.vue',
    ])('le citazioni di %s risolvono: la riga citata contiene il testo', (guida) => {
        // La guida delle tabelle è tutta della beta.3: si controllano tutte. Quella delle quote cita anche righe più vecchie, controllate altrove.
        const nuove = citazioni(guida).filter((c) => guida.includes('TabelleGuide') || /TabellaConAlcuneUnita|DataTableToolbar|QuoteList\.vue|tabellaConAlcuneUnita/.test(c.file));
        expect(nuove.length).toBeGreaterThan(0);
        for (const c of nuove) {
            const righe = readFileSync(resolve(radice, c.file), 'utf8').split('\n');
            expect(righe[c.riga - 1], `${c.file}:${c.riga}`).toContain(c.testo);
        }
    });
});
