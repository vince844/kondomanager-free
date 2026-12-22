// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Chi ha avuto questa unità» — le note scritte registrando il passaggio: la nota e il «perché lo registri così» del cancello. Sono testo di un utente:
 * si leggono come testo, mai come pagina. Senza note, nessuna riga.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import TitolaritaSheet from './TitolaritaSheet.vue';

(globalThis as any).route = (n: string) => `/${n}`;

function passaggio(extra: Record<string, unknown> = {}): any {
    return {
        id: 7, tipo_passaggio: 'vendita', sottotipo: null, decorrenza: '2026-05-01', decorrenza_a_parole: 'dal 1 maggio 2026', registrato_il: '2 maggio 2026',
        uscente: 'Ugo', entrante: 'Elsa', estremi_titolo: null, copia_autentica_il: null, copia_autentica_a_parole: null, copia_autentica_attesa: false,
        documento_url: null, pertinenze: [], conguaglio: { stato: 'nessuno', importo: 0, importo_formattato: '€ 0,00', applicato: false, nota: null, nota_annullamento: null, annullato_il: null },
        obbligati: [], ordinaria: null, nota: null, nota_cancello: null, annullato: false, annullato_il: null, annullato_da: null, nota_annullamento: null,
        annullabile: { si: false, motivo: null, avvisi: [], effetti: [] }, fermate: [], insieme: null, ...extra,
    };
}

function monta(p: any) {
    return mount(TitolaritaSheet, {
        props: { open: true, unita: 'Interno 3', condominioId: 3, immobileId: 5, storico: { passaggi: 1, periodi_chiusi: 1, righe: [], gruppi: [], subentri: [p] } },
        global: {
            stubs: {
                Sheet: { template: '<div><slot /></div>' }, SheetContent: { template: '<div><slot /></div>' }, SheetHeader: { template: '<div><slot /></div>' },
                SheetTitle: { template: '<div><slot /></div>' }, SheetDescription: { template: '<div><slot /></div>' },
                Accordion: { template: '<div><slot /></div>' }, AccordionItem: { template: '<div><slot /></div>' },
                AccordionTrigger: { template: '<div><slot /></div>' }, AccordionContent: { template: '<div><slot /></div>' },
                BadgeRuolo: true, Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
            mocks: { route: (n: string) => `/${n}` },
        },
    });
}

describe('TitolaritaSheet — le note del passaggio', () => {
    test('mostra la nota e il perché del cancello, come testo', () => {
        const w = monta(passaggio({ nota: 'rogito del notaio Bianchi, rep. 1234', nota_cancello: '<b>date</b> controllate con il notaio' }));

        expect(w.get('[data-testid="nota-passaggio"]').text()).toBe('Nota: «rogito del notaio Bianchi, rep. 1234»');
        expect(w.get('[data-testid="nota-cancello"]').text()).toBe('Perché è stato registrato così: «<b>date</b> controllate con il notaio»');
        expect(w.find('[data-testid="nota-cancello"] b').exists()).toBe(false);
    });

    test('senza note, nessuna riga', () => {
        const w = monta(passaggio());

        expect(w.find('[data-testid="nota-passaggio"]').exists()).toBe(false);
        expect(w.find('[data-testid="nota-cancello"]').exists()).toBe(false);
    });

    test('restano anche sul passaggio annullato', () => {
        const w = monta(passaggio({ nota: 'rogito rep. 1234', annullato: true, annullato_il: '3 maggio 2026', nota_annullamento: 'data sbagliata nel rogito' }));

        expect(w.get('[data-testid="nota-passaggio"]').text()).toBe('Nota: «rogito rep. 1234»');
    });
});
