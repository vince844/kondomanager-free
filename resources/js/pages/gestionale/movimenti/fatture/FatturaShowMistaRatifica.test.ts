// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Rilievo B3 dello scettico delle correzioni (1.13.0-beta.3): nel riquadro della ratifica di una fattura mista la cifra da ratificare è la spesa urgente
 * fuori preventivo (€ 300,00), e non «oltre il preventivo della voce». La fattura è di € 520,00: € 300,00 urgenti «Fuori preventivo», € 220,00 su una voce
 * con € 120,00 oltre il preventivo, che si approvano con il rendiconto.
 */

import { describe, expect, test, vi } from 'vitest';
import { shallowMount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: { visit: vi.fn(), post: vi.fn(), delete: vi.fn() },
    usePage: () => ({
        url: '/admin/gestionale/1/fatture/5',
        props: { flash: {}, errors: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } },
    }),
}));

(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const FatturaShow = (await import('./FatturaShow.vue')).default;
const BadgeOltreIlPreventivo = (await import('@/components/gestionale/movimenti/fatture/BadgeOltreIlPreventivo.vue')).default;

const PulsanteDaPortareInAssemblea = (await import('@/components/assemblee/PulsanteDaPortareInAssemblea.vue')).default;

function monta(overrideBudget: Record<string, unknown>, fattura: Record<string, unknown> = {}, propsInPiu: Record<string, unknown> = {}) {
    return shallowMount(FatturaShow, {
        props: {
            condominio: { id: 1, nome: 'Condominio Test' },
            condomini: [],
            esercizio: { id: 1, nome: 'Esercizio 2026' },
            fattura: {
                id: 5, numero_documento: 'F-1', data_documento: '2026-10-20', data_scadenza: '2026-11-20', stato_pagamento: 'aperta', stato_approvazione: 'sforo_motivato',
                totale_documento: 52000, fornitore: { ragione_sociale: 'Idraulica Srl' }, righe: [], note_collegate: [], coperture: [], documenti: [],
                dati_extra: { override_budget: overrideBudget }, ...fattura,
            },
            ratifica: { stato: 'da_ratificare', in_sforo: true, sforo: { oltre: 30000, voce: null, motivazione: 'Colonna rotta' }, sbloccata: null, delibera: null, in_assemblea: null, di_prima: null },
            utenteRatifica: null,
            motivoBloccoModifica: null,
            ...propsInPiu,
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (nome: string) => `/${nome}` } },
    });
}

const testo = (w: ReturnType<typeof monta>) => w.find('[data-testid="ratifica-dell-assemblea"]').text().replace(/[\s ]+/g, ' ');

describe('il riquadro della ratifica di una fattura mista', () => {
    test('dice € 300,00 di spesa urgente fuori preventivo, non «oltre il preventivo della voce»', () => {
        const w = monta({ importo_sforo: 30000, parte_con_il_rendiconto: { importo: 12000, nota: '', budget_residuo_al_momento: -12000 } });

        expect(testo(w)).toContain('€ 300,00 di spesa urgente fuori preventivo');
        expect(testo(w)).not.toContain('oltre il preventivo della voce');
    });

    test('una fattura con lo sforo di una voce dice come prima «oltre il preventivo della voce»', () => {
        const w = monta({ importo_sforo: 30000 });

        expect(testo(w)).toContain('€ 300,00 oltre il preventivo della voce');
        expect(testo(w)).not.toContain('di spesa urgente fuori preventivo');
    });
});

/** Prova a video del 09/12/2026: una spesa ordinaria oltre il preventivo aveva il badge verde «Approvata», senza la cifra e senza la nota scritta nella finestra. */
describe('la spesa ordinaria oltre il preventivo nella pagina della fattura', () => {
    const pagina = (fattura: Record<string, unknown>) => {
        const w = monta({ strada: 'rendiconto', importo_sforo: 18680, motivazione: 'aumento ISTAT' }, { stato_approvazione: 'approvata', ...fattura });

        return { w };
    };

    test('dice la cifra e la nota, con il colore dell\'elenco', () => {
        const { w } = pagina({});
        const badge = w.findComponent(BadgeOltreIlPreventivo);

        expect(badge.props()).toMatchObject({ importo: 18680, conSpesaUrgente: false });
        expect(badge.attributes('data-testid')).toBe('stato-approvazione');
        expect(w.findAllComponents(BadgeOltreIlPreventivo)).toHaveLength(1);
        expect(w.find('[data-testid="nota-con-il-rendiconto"]').text()).toContain('«aumento ISTAT»');
        // Decisione 1335 (1): la cifra sta sotto il badge, in minuscolo, con la frase.
        expect(w.find('[data-testid="frase-oltre-il-preventivo"]').text().replace(/[\s ]+/g, ' ')).toBe('€ 186,80 oltre il preventivo: si approvano con il rendiconto');
    });

    // Decisione 1274: dopo «Approva il …» la frase non è più al futuro; senza data non c'è il «il …»; «Annulla l'approvazione» la rimette com'era (il server manda null).
    test('dopo l\'approvazione del rendiconto: badge «Approvata con il rendiconto» e la frase al passato, con il giorno e la nota', () => {
        const w = monta({ strada: 'rendiconto', importo_sforo: 18680, motivazione: 'aumento ISTAT' }, { stato_approvazione: 'approvata' }, { approvazione_del_rendiconto: { il: '10/02/2027' } });

        expect(w.findComponent(BadgeOltreIlPreventivo).props()).toMatchObject({ approvata: true, approvataIl: '10/02/2027' });
        expect(w.find('[data-testid="frase-oltre-il-preventivo"]').text().replace(/[\s ]+/g, ' '))
            .toBe('€ 186,80 oltre il preventivo, approvati con il rendiconto il 10/02/2027. Nota: «aumento ISTAT».');
        expect(w.find('[data-testid="nota-con-il-rendiconto"]').exists()).toBe(false);
    });

    test('approvato senza il giorno: «approvati con il rendiconto.», senza «il …»; senza nota, niente nota', () => {
        const w = monta({ strada: 'rendiconto', importo_sforo: 18680, motivazione: '' }, { stato_approvazione: 'approvata' }, { approvazione_del_rendiconto: { il: null } });

        expect(w.find('[data-testid="frase-oltre-il-preventivo"]').text().replace(/[\s ]+/g, ' ')).toBe('€ 186,80 oltre il preventivo, approvati con il rendiconto.');
    });

    test('la fattura mista approvata: la parte con il rendiconto segue la regola, la ratifica dell\'urgente resta com\'è', () => {
        const w = monta({ importo_sforo: 30000, parte_con_il_rendiconto: { importo: 12000, nota: 'aumento ISTAT', budget_residuo_al_momento: -12000 } }, { stato_approvazione: 'sforo_motivato' },
            { approvazione_del_rendiconto: { il: '10/02/2027' } });

        expect(w.findComponent(BadgeOltreIlPreventivo).props()).toMatchObject({ approvata: true, conSpesaUrgente: true });
        expect(w.find('[data-testid="frase-oltre-il-preventivo"]').text().replace(/[\s ]+/g, ' ')).toBe('€ 120,00 oltre il preventivo, approvati con il rendiconto il 10/02/2027. Nota: «aumento ISTAT».');
        expect(testo(w)).toContain('€ 300,00 di spesa urgente fuori preventivo');
    });

    test('«Da portare in assemblea» sta nel menu «Azioni» dell\'intestazione, non come pulsante a sé', () => {
        const { w } = pagina({ tipo_documento: 'fattura' });

        expect(w.findAllComponents(PulsanteDaPortareInAssemblea).filter((c) => c.props('forma') !== 'riga')).toHaveLength(0);
    });

    test('stornata non lo dice più', () => {
        const { w } = pagina({ stato_pagamento: 'stornata' });

        expect(w.findComponent(BadgeOltreIlPreventivo).exists()).toBe(false);
        expect(w.find('span[data-testid="stato-approvazione"]').exists()).toBe(true);
        expect(w.find('[data-testid="nota-con-il-rendiconto"]').exists()).toBe(false);
    });

    test('nella fattura mista il badge della parte ordinaria sta accanto allo stato, e sa della spesa urgente', () => {
        const w = monta({ motivazione: 'tubo rotto', parte_con_il_rendiconto: { importo: 14640 } }, { stato_approvazione: 'approvata' });
        const badge = w.findComponent(BadgeOltreIlPreventivo);

        expect(badge.props()).toMatchObject({ importo: 14640, conSpesaUrgente: true });
        expect(badge.attributes('data-testid')).toBe('parte-con-il-rendiconto');
        expect(w.find('span[data-testid="stato-approvazione"]').exists()).toBe(true);
    });
});
