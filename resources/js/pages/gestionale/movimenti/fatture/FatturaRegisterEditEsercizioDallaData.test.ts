// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'esercizio della fattura dalla data (decisione 1097) nella pagina di modifica, con lo spostamento: `UpdateFatturaRequest` riceve
 * `esercizio_id` e `aggiornaFattura` rifà la scrittura nell'esercizio scelto. La pagina propone e sposta come la registrazione, ma non all'apertura: la
 * fattura del 20/10/2026 messa nel 2026/2027 resta lì finché non si tocca il pulsante della riga, o si cambia la data. Una fattura con pagamenti o in un
 * piano rate non si sposta (`spostamento.possibile` falso): la riga dice perché, senza pulsante.
 *
 * Cosa resta scoperto: le scritture del giornale prima e dopo lo spostamento, che prova il server (`Beta2_113FatturaCambiaEsercizioTest`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils';

enableAutoUnmount(afterEach);

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })) }));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import FatturaRegisterEdit from './FatturaRegisterEdit.vue';

(globalThis as any).route = (n: string) => `/${n}`;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const TERMINATO = { id: 51, nome: 'Esercizio 2025/2026', stato: 'terminato', data_inizio: '2025-11-01T00:00:00.000000Z', data_fine: '2026-10-31T00:00:00.000000Z' };
const IN_CORSO = { id: 52, nome: 'Esercizio 2026/2027', stato: 'aperto', data_inizio: '2026-11-01T00:00:00.000000Z', data_fine: '2027-10-31T00:00:00.000000Z' };
// L'ordinaria portata dall'apertura: legata ai due esercizi, come dopo il clic di «Apri il nuovo esercizio».
const ORDINARIA = { id: 36, nome: 'Ordinaria', tipo: 'ordinaria', esercizio_ids: [51, 52] };
const NEL_PIANO = 'La fattura è nel piano rate «Pulizie straordinarie»: toglila dal piano, poi spostala.';

function fattura(dataDocumento: string) {
    return {
        id: 91, fornitore_id: 10, fornitore: { id: 10, ragione_sociale: 'Pulizie Srl', soggetto_ritenuta: false, regime_forfetario: false },
        esercizio_id: 52, gestione_id: 36, tipo_documento: 'fattura', is_pregresso: false, numero_documento: 'FT-1', numero_protocollo: 'FTP-2026-00001',
        data_documento: dataDocumento, data_scadenza: '2026-12-20', conto_corrente_id: null, modalita_pagamento: 'bonifico', iban_fornitore: null,
        stato_approvazione: 'approvata', importo_imponibile: 10_000, importo_iva: 0, importo_ritenuta: 0, totale_documento: 10_000, netto_a_pagare: 10_000,
        dati_extra: { fiscal: {}, override_budget: null },
        righe: [{ id: 300, descrizione: 'Pulizie', conto_id: null, immobile_id: null, importo_imponibile: 10_000, importo_iva: 0, aliquota_iva: '0.00',
            concorre_base_ritenuta: true, is_sopravvenienza: false }],
        documenti: [], coperture: [],
    };
}

function monta(dataDocumento: string, esercizi: Record<string, unknown>[] = [TERMINATO, IN_CORSO], spostamento = { possibile: true, motivo: null as string | null }) {
    const f = fattura(dataDocumento);

    return mount(FatturaRegisterEdit, {
        props: {
            condominio: { id: 206, nome: 'Via Roma' }, condomini: [{ id: 206, nome: 'Via Roma' }],
            esercizio: IN_CORSO, esercizi, gestioni: [ORDINARIA], fornitori: [f.fornitore], conti: [], banche: [], immobili: [],
            debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0, fattura: f, nota_storno_originale: null, spostamento,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
}

const riga = (w: VueWrapper) => w.find('[data-testid="esercizio-della-fattura"]');

describe('la modifica sposta la fattura fra l\'in corso e il terminato (1097)', () => {
    test('all\'apertura non sposta: la riga dice dove va la fattura e offre il terminato, che contiene la data', async () => {
        const w = monta('2026-10-20');

        expect((w.vm as any).form.esercizio_id).toBe(52);
        expect(riga(w).text().replace(/\s+/g, ' '))
            .toContain('La data è dell\'«Esercizio 2025/2026», terminato; la fattura va nell\'«Esercizio 2026/2027», in corso. Mettila nell\'«Esercizio 2025/2026»');

        await riga(w).find('button').trigger('click');

        expect((w.vm as any).form.esercizio_id).toBe(51);
        // La gestione portata vale per tutti e due: resta quella.
        expect((w.vm as any).form.gestione_id).toBe(36);
        expect(riga(w).text().replace(/\s+/g, ' ')).toContain('La data è dell\'«Esercizio 2025/2026», terminato: la fattura va lì.');
    });

    test('cambiando la data nel terminato il modulo propone il terminato; scelto a mano, la data non lo cambia più', async () => {
        const w = monta('2026-11-05');
        expect((w.vm as any).form.esercizio_id).toBe(52);

        (w.vm as any).form.data_documento = '2026-10-20';
        await flushPromises();
        expect((w.vm as any).form.esercizio_id).toBe(51);

        await riga(w).find('button').trigger('click');
        expect((w.vm as any).form.esercizio_id).toBe(52);
        (w.vm as any).form.data_documento = '2026-10-21';
        await flushPromises();
        expect((w.vm as any).form.esercizio_id).toBe(52);
    });

    test('una fattura in un piano rate non si sposta: la riga dice perché, senza pulsante, e la data non sposta il modulo', async () => {
        const w = monta('2026-10-20', [TERMINATO, IN_CORSO], { possibile: false, motivo: NEL_PIANO });

        expect(riga(w).text().replace(/\s+/g, ' '))
            .toContain(`La data è dell'«Esercizio 2025/2026», terminato; la fattura resta nell'«Esercizio 2026/2027», in corso. ${NEL_PIANO}`);
        expect(riga(w).find('button').exists()).toBe(false);

        (w.vm as any).form.data_documento = '2026-10-21';
        await flushPromises();
        expect((w.vm as any).form.esercizio_id).toBe(52);
    });

    test('il rifiuto del server sullo spostamento si legge sotto la riga', async () => {
        const w = monta('2026-10-20');
        (w.vm as any).form.setError('esercizio_id', 'La fattura ha già pagamenti: stornali, poi spostala.');
        await flushPromises();

        expect(w.find('[data-testid="errore-esercizio"]').text()).toBe('La fattura ha già pagamenti: stornali, poi spostala.');
    });
});
