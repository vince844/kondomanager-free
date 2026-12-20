// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La legenda della linea del tempo delle rate (tappa 14, scelta D8): `resources/js/components/portale/casa/LegendaDelleRate.vue`, la stessa della
 * Casa, sotto «Le scadenze dell'anno» di «La mia posizione». Voci `[data-voce]`: pagata, parziale (solo con un giorno pagato in parte), scaduta,
 * da pagare, non richiesta, con le parole della Casa (`portale.casa.situazione.legenda_*`) e i cerchi di `classiDelCerchioLegenda()`.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { casaDelPalazzo } from '@/lib/portale/casiDiProva';
import type { RataNelGrafico } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));

const LegendaDelleRate = (await import('./LegendaDelleRate.vue')).default;
const { classiDelCerchioLegenda } = await import('@/lib/portale/casa');

const monta = (rate: RataNelGrafico[]) => mount(LegendaDelleRate, { props: { rate } });
const voci = (w: ReturnType<typeof monta>) => w.findAll('[data-voce]').map((v) => v.attributes('data-voce'));
const conLeClassi = (classi: string[], attese: string) => attese.split(/\s+/).filter(Boolean).every((c) => classi.includes(c));

describe('LegendaDelleRate', () => {
    test('senza rate non c\'è', () => {
        expect(monta([]).find('[data-legenda]').exists()).toBe(false);
    });

    test('le voci della Casa, nell\'ordine, con le sue parole', () => {
        const w = monta(casaDelPalazzo(6).rate_grafico);

        expect(voci(w)).toEqual(['pagata', 'scaduta', 'da_pagare', 'non_emessa']);
        expect(w.text()).toContain('portale.casa.situazione.legenda_pagata');
        expect(w.text()).toContain('portale.casa.situazione.legenda_non_richiesta');
    });

    test('la voce «versata in parte» solo con un giorno pagato in parte, rossa se è scaduto', () => {
        const rate = [
            { etichetta: '05/01', importo: 16203, stato: 'scaduta', pagata_il: null, passata: true, versato: 16094 },
            { etichetta: '05/02', importo: 16203, stato: 'non_emessa', pagata_il: null, passata: false },
        ] as RataNelGrafico[];
        const w = monta(rate);
        const cerchio = w.find('[data-voce="parziale"] > span');

        expect(voci(w)).toEqual(['pagata', 'parziale', 'scaduta', 'da_pagare', 'non_emessa']);
        expect(conLeClassi(cerchio.classes(), classiDelCerchioLegenda('scaduta'))).toBe(true);
        expect(w.find('[data-voce="parziale"]').text()).toBe('portale.casa.situazione.legenda_parziale');
    });

    test('i cerchi hanno i colori della linea, senza viola', () => {
        const w = monta(casaDelPalazzo(6).rate_grafico);

        for (const stato of ['pagata', 'scaduta', 'da_pagare', 'non_emessa'] as const) {
            expect(conLeClassi(w.find(`[data-voce="${stato}"] > span`).classes(), classiDelCerchioLegenda(stato)), stato).toBe(true);
        }
        expect(w.html()).not.toMatch(/\b(?:[a-z0-9]+:)*(?:bg|text|border|ring)-(?:violet|indigo|purple|fuchsia)-\d/);
    });
});
