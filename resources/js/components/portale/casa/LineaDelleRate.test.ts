// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La linea del tempo delle rate in «La tua situazione» (compito 9, fase 3; decisione 724, bozza della Casa rivista, scene 2 e 4):
 * `components/portale/casa/LineaDelleRate.vue`, al posto del grafico a barre. Props `rate` (`RataNelGrafico[]`) e `oggi`
 * (`AAAA-MM-GG`).
 * - Due disegni degli stessi dati: `[data-linea="orizzontale"]` quando nella scheda ci stanno le date e gli importi (Coda 1212, le soglie sono di
 *   `lib/portale/lineaDelleRate.ts`; una colonna per rata con
 *   `grid-template-columns: repeat(<n>, minmax(0, 1fr))`) e `[data-linea="verticale"]` altrimenti, e sempre al telefono.
 * - In ciascuno una `[data-rata]` per rata, nell'ordine, con `data-stato`: il pallino `[data-punto]` (`classiDelPuntoDellaRata`),
 *   il giorno della scadenza, la cifra (`ImportoEuro`) e la riga di `testoSottoLaRata`.
 * - «oggi» (`[data-oggi]`, `portale.casa.linea.oggi` con il giorno corto) sta dentro la rata di indice `indiceDiOggi(rate)`,
 *   prima di lei; se le rate sono tutte passate, dentro l'ultima, dopo di lei. Nessun calcolo di posizione in percentuale.
 * - Senza rate la linea non c'è.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
}));

const { casaDelPalazzo } = await import('@/lib/portale/casiDiProva');
const { classiDelPuntoDellaRata, testoSottoLaRata } = await import('@/lib/portale/casa');
const Linea = (await import('./LineaDelleRate.vue')).default;

const piano = (t: string) => t.split(String.fromCharCode(160)).join(' ');
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).filter(Boolean).every((c) => e.classes().includes(c));

describe('la linea del tempo', () => {
    test('con lo spazio nella scheda una colonna per rata; senza, e al telefono, una sotto l\'altra', () => {
        const rate = casaDelPalazzo(1).rate_grafico;
        const w = mount(Linea, { props: { rate, oggi: '2026-11-22' } });
        const oriz = w.find('[data-linea="orizzontale"]');
        const vert = w.find('[data-linea="verticale"]');

        // Cinque rate da € 245,00 vogliono 270 px.
        expect(w.element.classList.contains('@container')).toBe(true);
        expect(conLeClassi(oriz, 'hidden sm:@min-[300px]:grid')).toBe(true);
        expect(oriz.attributes('style')).toMatch(/grid-template-columns:\s*repeat\(5,\s*minmax\(0(px)?,\s*1fr\)\)/);
        expect(conLeClassi(vert, 'sm:@min-[300px]:hidden')).toBe(true);
        for (const linea of [oriz, vert]) {
            expect(linea.findAll('[data-rata]').map((r) => r.attributes('data-stato'))).toEqual(['pagata', 'pagata', 'pagata', 'da_pagare', 'non_emessa']);
        }
    });

    test('ogni rata: il pallino del suo stato, il giorno e la cifra; lo stato in parole solo per chi non vede lo schermo', () => {
        const rate = casaDelPalazzo(1).rate_grafico;
        const prime = mount(Linea, { props: { rate, oggi: '2026-11-22' } }).find('[data-linea="orizzontale"]').findAll('[data-rata]');

        rate.forEach((r, i) => {
            expect(conLeClassi(prime[i].find('[data-punto]'), classiDelPuntoDellaRata(r.stato))).toBe(true);
            expect(prime[i].text()).toContain(r.etichetta);
            expect(piano(prime[i].text())).toContain('€ 245,00');
            expect(prime[i].text()).toContain(testoSottoLaRata(r));
        });
        expect(prime[0].text()).toContain('portale.casa.linea.pagata_il {"giorno":"12/08"}');
        expect(prime[4].text()).toContain('portale.casa.linea.stati.non_emessa');

        // Sotto la rata a video solo il giorno e l'importo: lo stato lo dicono il cerchio e la legenda (Vincenzo, 18/12, decisione 1531).
        const w = mount(Linea, { props: { rate, oggi: '2026-11-22' } });
        for (const linea of ['orizzontale', 'verticale']) {
            const stati = w.find(`[data-linea="${linea}"]`).findAll('[data-campo="stato"]');
            expect(stati, linea).toHaveLength(rate.length);
            for (const stato of stati) {
                expect(stato.classes(), linea).toEqual(['sr-only']);
            }
        }
    });

    test('«oggi» con il giorno, prima della prima rata non passata, in tutti e due i disegni', () => {
        const w = mount(Linea, { props: { rate: casaDelPalazzo(1).rate_grafico, oggi: '2026-11-22' } });

        for (const linea of ['orizzontale', 'verticale']) {
            const oggi = w.findAll(`[data-linea="${linea}"] [data-oggi]`);
            expect(oggi, linea).toHaveLength(1);
            expect(oggi[0].text()).toBe('portale.casa.linea.oggi {"giorno":"22/11"}');
            const rata = oggi[0].element.closest('[data-rata]')!;
            expect(rata.getAttribute('data-stato'), linea).toBe('da_pagare');
            expect(oggi[0].attributes('data-oggi'), linea).toBe('prima');
        }
    });

    test('con le rate tutte passate «oggi» sta dopo l\'ultima; con nessuna passata, prima della prima', () => {
        const passate = casaDelPalazzo(1).rate_grafico.slice(0, 3);
        const dopo = mount(Linea, { props: { rate: passate, oggi: '2026-11-22' } }).find('[data-linea="orizzontale"] [data-oggi]');
        expect(dopo.attributes('data-oggi')).toBe('dopo');
        expect(dopo.element.closest('[data-rata]')!.getAttribute('data-stato')).toBe('pagata');

        const nessuna = mount(Linea, { props: { rate: casaDelPalazzo(5).rate_grafico, oggi: '2026-11-22' } }).find('[data-linea="orizzontale"]');
        expect(nessuna.findAll('[data-rata]')[0].find('[data-oggi]').attributes('data-oggi')).toBe('prima');
    });

    test('decisione 1533 (5): un punto con le sue rate è un pulsante che apre il cassetto, in tutti e due i disegni; senza resta fermo', async () => {
        const parte = { id: 'rata-1', titolo: 'Rata 1', unita: null, piano: 'Gestione ordinaria', importo: 12000, versato: 0, residuo: 12000, stato: 'scaduta' as const, pagata_il: null, giorni_ritardo: 4 };
        const rate = [
            { etichetta: '05/10', importo: 12000, stato: 'scaduta' as const, versato: 0, pagata_il: null, passata: true, giorno: '2026-10-05', parti: [parte] },
            { etichetta: '05/11', importo: 12000, stato: 'da_pagare' as const, versato: 0, pagata_il: null, passata: false },
        ];
        const w = mount(Linea, { props: { rate, oggi: '2026-10-09' }, global: { stubs: { CassettoDelGiorno: { name: 'CassettoDelGiorno', props: ['indice', 'punti'], template: '<i data-cassetto-finto :data-indice="indice" />' } } } });

        for (const disegno of ['orizzontale', 'verticale']) {
            const pulsanti = w.find(`[data-linea="${disegno}"]`).findAll('[data-azione="apri-giorno"]');
            expect(pulsanti).toHaveLength(1);
            expect(pulsanti[0].element.tagName).toBe('BUTTON');
            expect(pulsanti[0].attributes('aria-haspopup')).toBe('dialog');
        }
        expect(w.find('[data-linea="orizzontale"]').findAll('[data-rata]')[1].element.tagName).toBe('DIV');
        expect(w.find('[data-cassetto-finto]').attributes('data-indice')).toBeUndefined();

        await w.find('[data-linea="orizzontale"] [data-azione="apri-giorno"]').trigger('click');
        expect(w.find('[data-cassetto-finto]').attributes('data-indice')).toBe('0');
    });

    test('senza rate la linea non c\'è; nessun calcolo in percentuale nel componente', async () => {
        const w = mount(Linea, { props: { rate: [], oggi: '2026-11-22' } });
        expect(w.find('[data-linea]').exists()).toBe(false);

        const { readFileSync } = await import('node:fs');
        const sorgente = readFileSync(`${process.cwd()}/resources/js/components/portale/casa/LineaDelleRate.vue`, 'utf8');
        expect(sorgente).not.toMatch(/\*\s*100|\/\s*100|%`/);
    });
});
