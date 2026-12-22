// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Registra incasso» quando chi paga ha già segnalato il bonifico dal portale (1.13.0-beta.6, Coda 1244, decisione 1719). Il 10/10/2026 Sala segnala
 * € 427,25 per la rata 2; lo studio apre il modulo dalla pagina degli incassi. La pagina chiede «è questo?»: con la stessa cifra «Sì» è già scelto, e
 * l'incasso chiude il compito.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: { rate: [] } })), post: vi.fn(async () => ({ data: {} })) } }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import IncassoRateNew from './IncassoRateNew.vue';
import { bonificoProposto, type VersamentoDaRegistrare } from '@/lib/gestionale/incassi/bonificiSegnalati';

(globalThis as any).route = (name: string) => `/${name}`;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' }, Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' },
    'v-select': true, MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};
const SALA = 5;
const MORO = 6;
const BANCA = 2;
const CONTANTI = 3;
const DEL_10 = { compito: 77, importo: 42725, giorno: '2026-10-10', non_prima_del: '2026-09-26', rate: 'la rata 2 di «Preventivo 2026»', gestione: 0, gia_arrivato: null };
const DEL_12 = { compito: 78, importo: 15000, giorno: '2026-10-12', non_prima_del: '2026-09-28', rate: '', gestione: 0, gia_arrivato: null };

async function apri(bonifici: Record<number, any[]>, query = '', altro: Record<string, any> = {}) {
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo${query}`);
    const w = mount(IncassoRateNew, {
        props: {
            condominio: { id: 28, nome: 'Via Roma 12' },
            risorse: [{ id: BANCA, nome: 'Intesa Sanpaolo', tipo: 'banca' }, { id: CONTANTI, nome: 'Cassa', tipo: 'contanti' }],
            condomini: [{ id: SALA, nome: 'Sala Anna' }, { id: MORO, nome: 'Moro Ugo' }],
            immobili: [], gestioni: [], bonifici_segnalati: bonifici, ...altro,
        },
        global: { stubs, mocks: { route: (name: string) => `/${name}` } },
    });
    await flushPromises();

    return w;
}

async function scrivi(w: any, campi: Record<string, any>) {
    Object.assign((w.vm as any).form, { data_pagamento: '2026-10-10', cassa_id: BANCA, ...campi });
    await flushPromises();
}

/** Lo spazio dopo «€» è unificatore. */
const testo = (n: any) => n.text().replace(/\u00a0/g, ' ');
const domanda = (w: any) => w.find('[data-testid="bonifico-segnalato"]');
const scelta = (w: any) => domanda(w).findAll('[role="radio"]').filter((b: any) => b.attributes('aria-checked') === 'true').map((b: any) => testo(b));
/** Ciò che parte al server con «Conferma incasso». */
function mandato(w: any) {
    const c = (w.vm as any).corpoDellIncasso((w.vm as any).form.data(), false);

    return { related_task_id: c.related_task_id, altro_versamento_di: c.altro_versamento_di };
}
/** Il compito da cui si è aperta la pagina, quando la persona non è più chi ha segnalato. */
const dalCompito = (w: any) => (w.vm as any).corpoDellIncasso((w.vm as any).form.data(), false).dal_compito_id;

beforeEach(() => { document.body.innerHTML = ''; });

describe('1244 — «Sala ha segnalato un bonifico: è questo?»', () => {
    test('con la stessa cifra «Sì» è già scelto, e l\'incasso chiude il compito', async () => {
        const w = await apri({ [SALA]: [DEL_10] });
        expect(domanda(w).exists()).toBe(false);
        await scrivi(w, { pagante_id: SALA, importo_totale: 427.25 });

        expect(testo(domanda(w))).toContain('Sala Anna ha segnalato un bonifico di € 427,25 il 10/10/2026, per la rata 2 di «Preventivo 2026»: è questo?');
        expect(scelta(w)).toEqual(['Sì, è questo']);
        expect(mandato(w)).toEqual({ related_task_id: 77, altro_versamento_di: [] });
    });

    test('«No» si sceglie con un clic: il compito resta aperto e il server sa che è un altro versamento', async () => {
        const w = await apri({ [SALA]: [DEL_10] });
        await scrivi(w, { pagante_id: SALA, importo_totale: 427.25 });
        await w.find('[data-testid="bonifico-segnalato-altro"]').trigger('click');

        expect(scelta(w)).toEqual(['No, è un altro versamento']);
        expect(testo(domanda(w))).toContain('resta da registrare');
        expect(mandato(w)).toEqual({ related_task_id: null, altro_versamento_di: [77] });
        // Cambiare la cifra non cambia la risposta di chi registra; cambiare persona sì.
        await scrivi(w, { importo_totale: 427.24 });
        expect(scelta(w)).toEqual(['No, è un altro versamento']);
        await scrivi(w, { pagante_id: MORO });
        expect(domanda(w).exists()).toBe(false);
        await scrivi(w, { pagante_id: SALA, importo_totale: 427.25 });
        expect(scelta(w)).toEqual(['Sì, è questo']);
    });

    test.each([
        ['un\'altra cifra', { importo_totale: 100 }],
        ['in contanti', { importo_totale: 427.25, cassa_id: CONTANTI }],
        ['con una data troppo vecchia', { importo_totale: 427.25, data_pagamento: '2026-09-25' }],
        ['«Versato da» un\'altra persona', { importo_totale: 427.25, versato_da_id: MORO }],
    ])('%s: niente è già scelto, e senza risposta parte come prima', async (_, campi) => {
        const w = await apri({ [SALA]: [DEL_10] });
        await scrivi(w, { pagante_id: SALA, ...campi });

        expect(domanda(w).exists()).toBe(true);
        expect(scelta(w)).toEqual([]);
        expect(mandato(w)).toEqual({ related_task_id: null, altro_versamento_di: [] });
        await w.find('[data-testid="bonifico-segnalato-77"]').trigger('click');
        expect(mandato(w)).toEqual({ related_task_id: 77, altro_versamento_di: [] });
    });

    test('due bonifici: si sceglie quale, o nessuno dei due', async () => {
        const w = await apri({ [SALA]: [DEL_10, DEL_12] });
        await scrivi(w, { pagante_id: SALA, importo_totale: 150 });

        expect(testo(domanda(w))).toContain('Sala Anna ha segnalato 2 bonifici: è uno di questi?');
        expect(scelta(w)).toEqual(['€ 150,00 del 12/10/2026']);
        expect(mandato(w).related_task_id).toBe(78);
        await w.find('[data-testid="bonifico-segnalato-altro"]').trigger('click');
        expect(scelta(w)).toEqual(['Nessuno di questi']);
        expect(mandato(w)).toEqual({ related_task_id: null, altro_versamento_di: [77, 78] });
    });

    test('dal compito della segnalazione la domanda non compare: il compito è già quello', async () => {
        const w = await apri({ [SALA]: [DEL_10] }, `?prefill_anagrafica_id=${SALA}&related_task_id=77&prefill_importo=427.25`);

        expect(domanda(w).exists()).toBe(false);
        expect(mandato(w).related_task_id).toBe(77);
    });

    test('dal compito di Sala, cambiando la persona in Moro il compito di Sala non parte, e la domanda è sul bonifico di Moro; tornando a Sala riparte', async () => {
        const w = await apri({ [SALA]: [DEL_10], [MORO]: [DEL_12] }, `?prefill_anagrafica_id=${SALA}&related_task_id=77&prefill_importo=427.25`);
        await scrivi(w, { pagante_id: MORO, importo_totale: 150 });

        expect(scelta(w)).toEqual(['Sì, è questo']);
        expect(mandato(w)).toEqual({ related_task_id: 78, altro_versamento_di: [] });
        // Il server sa lo stesso da dove viene: lo studio legge che il compito di Sala resta in «Da fare».
        expect(dalCompito(w)).toBe(77);
        await w.find('[data-testid="bonifico-segnalato-altro"]').trigger('click');
        expect(mandato(w)).toEqual({ related_task_id: null, altro_versamento_di: [78] });
        expect(dalCompito(w)).toBe(77);

        await scrivi(w, { pagante_id: SALA, importo_totale: 427.25 });
        expect(domanda(w).exists()).toBe(false);
        expect(mandato(w).related_task_id).toBe(77);
        expect(dalCompito(w)).toBeNull();

        // A nome di Moro, ma «Versato da» Sala: il bonifico è quello di Sala, e il suo compito si chiude.
        await scrivi(w, { pagante_id: MORO, importo_totale: 427.25 });
        await scrivi(w, { versato_da_id: SALA });
        expect(domanda(w).exists()).toBe(false);
        expect(mandato(w)).toEqual({ related_task_id: 77, altro_versamento_di: undefined });
    });

    test('chi non ha segnalato niente non vede la domanda', async () => {
        const w = await apri({ [SALA]: [DEL_10] });
        await scrivi(w, { pagante_id: MORO, importo_totale: 427.25 });

        expect(domanda(w).exists()).toBe(false);
        expect(mandato(w).related_task_id).toBeNull();
    });

    test('il bonifico già arrivato lo dice, e «Sì» è quello che manca', async () => {
        const w = await apri({ [SALA]: [{ ...DEL_10, gia_arrivato: '2026-10-10' }] });
        await scrivi(w, { pagante_id: SALA, importo_totale: 427.25 });
        expect(testo(domanda(w))).toContain('Un incasso con la stessa cifra c\'è già, del 10/10/2026: può essere quello.');
        expect(scelta(w)).toEqual([]);

        const due = await apri({ [SALA]: [{ ...DEL_10, gia_arrivato: '2026-10-10' }, { ...DEL_10, compito: 79, giorno: '2026-10-20' }] });
        await scrivi(due, { pagante_id: SALA, importo_totale: 427.25, data_pagamento: '2026-10-20' });
        expect(scelta(due)).toEqual(['€ 427,25 del 20/10/2026']);
        expect(mandato(due).related_task_id).toBe(79);
    });

    test('l\'acconto manda la risposta con la sua gestione: il bonifico del palazzo non è un versamento per i lavori, che si pagano a parte', async () => {
        const LAVORI = 9;
        const w = await apri({ [SALA]: [DEL_10, { ...DEL_10, compito: 79, gestione: LAVORI, rate: 'la rata 1 di «Facciata 2026»' }] }, '',
            { gestioni: [{ id: LAVORI, nome: 'Lavori', tipo: 'straordinaria' }], gestioni_a_parte: [LAVORI] });
        await scrivi(w, { pagante_id: SALA, importo_totale: 427.25, gestione_id: LAVORI });

        expect((w.vm as any).accontoDellaPersona.gestione.id).toBe(LAVORI);
        expect(mandato(w).related_task_id).toBe(79);
    });
});

describe('1244 — la risposta già scelta', () => {
    const LAVORI = 9;
    const versamento = (cambia: Partial<VersamentoDaRegistrare> = {}): VersamentoDaRegistrare => ({ centesimi: 42725, risorsa: 'banca', giorno: '2026-10-10', gestioni: [1], versatoDaAltri: false, ...cambia });
    const deiLavori = { ...DEL_10, compito: 79, gestione: LAVORI };

    test.each([
        ['una rata dell\'ordinaria: il bonifico del palazzo', { gestioni: [1] }, 77],
        ['una rata dei lavori, che si pagano a parte: il loro', { gestioni: [LAVORI] }, 79],
        ['tutte e due le gestioni: lo dice chi registra', { gestioni: [1, LAVORI] }, null],
        ['ancora senza distribuzione, con due bonifici uguali: lo dice chi registra', { gestioni: [] }, null],
    ])('%s', (_, cambia, atteso) => {
        expect(bonificoProposto([DEL_10, deiLavori], versamento(cambia), [LAVORI])).toBe(atteso);
    });

    test('due bonifici uguali del palazzo: niente è già scelto; se uno è già arrivato, è l\'altro', () => {
        const secondo = { ...DEL_10, compito: 80 };
        expect(bonificoProposto([DEL_10, secondo], versamento(), [])).toBeNull();
        expect(bonificoProposto([{ ...DEL_10, gia_arrivato: '2026-10-10' }, secondo], versamento(), [])).toBe(80);
    });
});
