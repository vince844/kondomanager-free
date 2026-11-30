// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La modifica di una fattura tiene la natura delle righe della ritenuta (Coda 134).
 *
 * Il servizio ricrea le righe da zero e scrive la natura che riceve: la pagina di modifica non la portava, e ogni salvataggio la azzerava. Oggi nessun
 * calcolo la rilegge, ma la Certificazione Unica la leggerà. Ora la pagina la ricarica e la rimanda come è salvata; una riga aggiunta parte senza.
 *
 * Cosa resta scoperto: il server (`NaturaRigaRitenutaInModificaTest.php`).
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })) }));
vi.mock('axios', () => ({ default: axios }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const FatturaRegisterEdit = (await import('@/pages/gestionale/movimenti/fatture/FatturaRegisterEdit.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const SPESA = { id: 55, nome: 'Pulizie', tipo: 'spesa', residuo_budget: 100000, is_capiente: true, parent_nome: null };
const ENTRATA = { id: 56, nome: 'Affitto antenna', tipo: 'entrata', residuo_budget: 24000, is_capiente: true, parent_nome: null };
const SENZA_TIPO = { id: 57, nome: 'Giardinaggio', residuo_budget: 50000, is_capiente: true, parent_nome: null };

const fattura = (contoId: number, immobileId: number | null = null) => ({
    id: 91, fornitore_id: 10, fornitore: { id: 10, ragione_sociale: 'Mario Rossi Impianti', soggetto_ritenuta: false, regime_forfetario: false },
    esercizio_id: 41, gestione_id: 35, tipo_documento: 'fattura', is_pregresso: false, numero_documento: 'FT-2026-0044', numero_protocollo: 'FTP-2026-00009',
    data_documento: '2026-07-10', data_scadenza: '2026-08-09', conto_corrente_id: null, modalita_pagamento: 'bonifico', iban_fornitore: null, stato_approvazione: 'approvata',
    importo_imponibile: 30000, importo_iva: 0, importo_ritenuta: 0, totale_documento: 30000, netto_a_pagare: 30000,
    dati_extra: { fiscal: {}, competenza: null, override_budget: null },
    righe: [
        { id: 300, descrizione: 'Prestazione', conto_id: contoId, immobile_id: immobileId, importo_imponibile: 28500, importo_iva: 0, aliquota_iva: '0.00', concorre_base_ritenuta: true, natura_riga_ritenuta: 'imponibile' },
        { id: 301, descrizione: 'Contributo cassa 4 %', conto_id: contoId, immobile_id: immobileId, importo_imponibile: 1500, importo_iva: 0, aliquota_iva: '0.00', concorre_base_ritenuta: false, natura_riga_ritenuta: 'cassa_professionale' },
    ],
    documenti: [], coperture: [],
});

let pagina: VueWrapper | null = null;

async function monta(contoId: number, conti: Record<string, unknown>[] = [SPESA, ENTRATA], immobili: Record<string, unknown>[] = []) {
    const f = fattura(contoId);
    pagina = mount(FatturaRegisterEdit, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Condominio Demo KM' }, condomini: [{ id: 28, nome: 'Condominio Demo KM' }], esercizio: { id: 41, nome: '2026', stato: 'aperto' },
            esercizi: [{ id: 41, nome: '2026', stato: 'aperto' }], gestioni: [{ id: 35, nome: 'Gestione ordinaria 2026', esercizi: [{ id: 41 }] }] as never, fornitori: [f.fornitore],
            conti: conti as never, banche: [], immobili: immobili as never, debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [],
            capienza_rata_zero: 0, incassato_rata_zero: 0, nota_storno_originale: null, fattura: f,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
}

const form = () => (pagina!.vm as any).form;

/** Sostituisce l'invio del modulo con un finto e restituisce chi legge i dati che sarebbero partiti (dopo la trasformazione del modulo). */
function catturaInvio() {
    const f = form();
    let trasforma: ((dati: any) => any) | null = null;
    f.transform = (cb: (dati: any) => any) => { trasforma = cb; return f; };
    f.post = vi.fn();
    return () => ({ invii: f.post.mock.calls.length, dati: trasforma ? trasforma(f.data()) : null });
}

const salva = async () => {
    const pulsante = [...document.body.querySelectorAll('button')].find((b) => b.textContent?.includes('Salva Modifiche')) as HTMLButtonElement;
    pulsante.click();
    await flushPromises();
};
afterEach(() => { pagina?.unmount(); pagina = null; });

describe('la natura della riga della ritenuta in modifica (Coda 134)', () => {
    test('salvando, la natura di ogni riga parte com\'è salvata', async () => {
        await monta(SPESA.id);
        const letto = catturaInvio();
        await salva();

        expect(letto().dati.righe.map((r: any) => r.natura_riga_ritenuta)).toEqual(['imponibile', 'cassa_professionale']);
    });

    test('una riga aggiunta parte senza natura', async () => {
        await monta(SPESA.id);
        (pagina!.vm as any).addRiga();
        const letto = catturaInvio();
        await salva();

        expect(letto().dati.righe[2].natura_riga_ritenuta ?? null).toBeNull();
    });
});
