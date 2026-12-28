// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Due dati che la pagina della fattura mostrava in un modo e registrava in un altro (Code 1307 e 1308), nella registrazione e nella modifica.
 *
 * - **L'aliquota con la virgola.** Riga da € 100,00, nella casella «10,5»: la pagina mostrava € 100,00 e la fattura si registrava al 22 %, € 122,00. Ora la
 *   riga mostra € 110,50 e parte 10,5. Ciò che non è un numero parte com'è scritto, e il server lo rifiuta (`FatturaAliquotaNonNumeroTest`).
 * - **L'IBAN del fornitore di prima.** Da «Pulizie Aurora», che ha un IBAN, a «Giardini Bianchi», che non ce l'ha: il campo si svuota. Un IBAN che non viene
 *   dall'anagrafica (scritto a mano, letto dal file) resta.
 *
 * Le pagine sono quelle vere, con `useForm` vero; l'invio si cattura dalla funzione che il modulo passa a `transform()`.
 */
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils';

enableAutoUnmount(afterEach);

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));

const catturato = vi.hoisted(() => ({ trasforma: null as ((d: unknown) => any) | null }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const originale = await importOriginal<typeof import('@inertiajs/vue3')>();

    return {
        ...originale,
        Head: { template: '<span />' },
        usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
        useForm: ((...args: unknown[]) => {
            const form = (originale.useForm as (...a: unknown[]) => Record<string, unknown>)(...args);
            form.transform = (cb: (d: unknown) => unknown) => { catturato.trasforma = cb; return form; };
            form.post = () => undefined;

            return form;
        }) as unknown as typeof originale.useForm,
    };
});

import FatturaRegisterEdit from './FatturaRegisterEdit.vue';
import FatturaRegisterNew from './FatturaRegisterNew.vue';

(globalThis as any).route = (n: string) => `/${n}`;
(Element.prototype as any).scrollIntoView = () => undefined;
beforeEach(() => { catturato.trasforma = null; });

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalImportaXml: true, ModalOverrideBudget: true, ModalSpesaImprevista: true,
    Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], emits: ['update:modelValue'], template: '<input :value="modelValue" />' },
};

const IBAN_AURORA = 'IT60X0542811101000000123456';
const A_MANO = 'IT43X0100003245100000000001';
const base = { soggetto_ritenuta: false, regime_forfetario: false, giorni_scadenza: 30 };
const AURORA = { ...base, id: 10, ragione_sociale: 'Pulizie Aurora', iban_principale: IBAN_AURORA };
const BIANCHI = { ...base, id: 11, ragione_sociale: 'Giardini Bianchi', iban_principale: null };
const VERDI = { ...base, id: 12, ragione_sociale: 'Edil Verdi', iban_principale: 'IT02L1234512345123456789012' };
const VOCE = { id: 55, nome: 'Manutenzioni', tipo: 'spesa', gestione_id: 35, residuo_budget: 1_000_000, is_capiente: true };

const comuni = {
    condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
    esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' },
    esercizi: [{ id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' }],
    gestioni: [{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }],
    fornitori: [AURORA, BIANCHI, VERDI], conti: [VOCE], banche: [], immobili: [], debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [],
    capienza_rata_zero: 0, incassato_rata_zero: 0,
};
const global = { stubs, mocks: { route: (n: string) => `/${n}` } };

function registrazione() {
    return mount(FatturaRegisterNew as any, { props: comuni, global });
}

/** La fattura salvata da Pulizie Aurora: € 100,00, con l'IBAN dato. */
function modifica(iban: string | null) {
    const fattura = {
        id: 91, fornitore_id: AURORA.id, fornitore: AURORA, esercizio_id: 41, gestione_id: 35, tipo_documento: 'fattura', is_pregresso: false,
        numero_documento: 'FT-1', numero_protocollo: 'FTP-2026-00001', data_documento: '2026-07-10', data_scadenza: '2026-08-09', conto_corrente_id: null,
        modalita_pagamento: 'bonifico', iban_fornitore: iban, stato_approvazione: 'approvata', importo_imponibile: 10_000, importo_iva: 0, importo_ritenuta: 0,
        totale_documento: 10_000, netto_a_pagare: 10_000, dati_extra: { fiscal: {}, competenza: null, override_budget: null },
        righe: [{ id: 300, descrizione: 'Pulizie', conto_id: 55, immobile_id: null, importo_imponibile: 10_000, importo_iva: 0, aliquota_iva: '0.00', concorre_base_ritenuta: true }],
        documenti: [], coperture: [],
    };

    return mount(FatturaRegisterEdit as any, { props: { ...comuni, fattura, nota_storno_originale: null }, global });
}

const testo = (w: VueWrapper) => w.text().replace(/\s+/g, ' ');
const casellaIva = (w: VueWrapper) => w.find('input[min="0"][max="100"]');
const casellaIban = (w: VueWrapper) => w.find('input[placeholder="IT00 0000..."]').element as HTMLInputElement;

async function compila(w: VueWrapper, campi: Record<string, unknown> = {}) {
    const form = (w.vm as any).form;
    Object.assign(form, { fornitore_id: AURORA.id, data_documento: '2026-03-10', numero_documento: 'FT-1', ...campi });
    await flushPromises();
    if (!form.is_pregresso) {
        Object.assign(form.righe[0], { descrizione: 'Pulizie', conto_id: 55, importo_imponibile: 100 });
    }
    await flushPromises();
}

function invia(w: VueWrapper) {
    (w.vm as any).handleSubmit();
    expect(catturato.trasforma, 'l\'invio deve essere partito').toBeTruthy();

    return catturato.trasforma!((w.vm as any).form.data());
}

async function cambia(w: VueWrapper, fornitoreId: number | null) {
    (w.vm as any).form.fornitore_id = fornitoreId;
    await flushPromises();
}

describe('l\'aliquota scritta con la virgola (Coda 1307)', () => {
    test('nella registrazione «10,5» su € 100,00 mostra € 110,50 e parte 10,5', async () => {
        const w = registrazione();
        await compila(w);
        await casellaIva(w).setValue('10,5');

        expect((w.vm as any).totali.totale_documento_cents).toBe(11050);
        expect(testo(w)).toContain('110,50');
        expect(invia(w).righe[0].aliquota_iva).toBe(10.5);
    });

    test('«10,00», il caso più comune, parte 10', async () => {
        const w = registrazione();
        await compila(w);
        await casellaIva(w).setValue('10,00');

        expect((w.vm as any).totali.totale_documento_cents).toBe(11000);
        expect(invia(w).righe[0].aliquota_iva).toBe(10);
    });

    test('nella modifica lo stesso', async () => {
        const w = modifica(null);
        await flushPromises();
        await casellaIva(w).setValue('10,5');

        expect((w.vm as any).totali.totale_documento_cents).toBe(11050);
        expect(invia(w).righe[0].aliquota_iva).toBe(10.5);
    });

    test('ciò che non è un numero parte com\'è scritto, mai 22, in tutte e due le pagine', async () => {
        const nuova = registrazione();
        await compila(nuova);
        await casellaIva(nuova).setValue('dieci');
        expect(invia(nuova).righe[0].aliquota_iva).toBe('dieci');

        const salvata = modifica(null);
        await flushPromises();
        await casellaIva(salvata).setValue('dieci');
        expect(invia(salvata).righe[0].aliquota_iva).toBe('dieci');
    });

    test('lo zero resta zero, e il 22 di serie resta 22', async () => {
        const w = registrazione();
        await compila(w);
        expect(invia(w).righe[0].aliquota_iva).toBe(22);
        await casellaIva(w).setValue('0');
        expect(invia(w).righe[0].aliquota_iva).toBe(0);
    });

    test('la fattura pregressa: «10,5» mostra € 110,50 e parte 10,5; vuota resta vuota, perché il server la chieda', async () => {
        const w = registrazione();
        await compila(w);
        Object.assign((w.vm as any).form, { is_pregresso: true, imponibile_pregresso: 100 });
        await flushPromises();
        await casellaIva(w).setValue('10,5');

        expect(testo(w.find('[data-test="totale-pregressa"]') as any)).toContain('110,50');
        (w.vm as any).doSubmit();
        expect(catturato.trasforma!((w.vm as any).form.data()).aliquota_iva_pregressa).toBe(10.5);

        await casellaIva(w).setValue('');
        expect(catturato.trasforma!((w.vm as any).form.data()).aliquota_iva_pregressa).toBe('');
    });
});

describe('l\'IBAN quando cambia il fornitore (Coda 1308)', () => {
    test('nella registrazione: da Pulizie Aurora a Giardini Bianchi, senza IBAN, il campo si svuota', async () => {
        const w = registrazione();
        await compila(w);
        expect(casellaIban(w).value).toBe(IBAN_AURORA);

        await cambia(w, BIANCHI.id);
        expect(casellaIban(w).value).toBe('');
        expect(invia(w).iban_fornitore).toBe('');
    });

    test('anche passando dal menu svuotato, e un fornitore con il suo IBAN mette il suo', async () => {
        const w = registrazione();
        await compila(w);
        await cambia(w, null);
        await cambia(w, BIANCHI.id);
        expect(casellaIban(w).value).toBe('');

        await cambia(w, VERDI.id);
        expect(casellaIban(w).value).toBe(VERDI.iban_principale);
    });

    test('un IBAN scritto a mano resta', async () => {
        const w = registrazione();
        await compila(w);
        await w.find('input[placeholder="IT00 0000..."]').setValue(A_MANO);

        await cambia(w, BIANCHI.id);
        expect(casellaIban(w).value).toBe(A_MANO);
    });

    test('nella modifica: l\'IBAN dell\'anagrafica di prima si svuota, quello che veniva dal file resta, e all\'apertura non cambia niente', async () => {
        const w = modifica(IBAN_AURORA);
        await flushPromises();
        expect(casellaIban(w).value).toBe(IBAN_AURORA);
        await cambia(w, BIANCHI.id);
        expect(casellaIban(w).value).toBe('');

        const dalFile = modifica(A_MANO);
        await flushPromises();
        await cambia(dalFile, BIANCHI.id);
        expect(casellaIban(dalFile).value).toBe(A_MANO);
    });
});
