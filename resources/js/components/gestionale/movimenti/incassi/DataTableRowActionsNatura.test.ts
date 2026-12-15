// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La conferma dello storno di un incasso chiede la natura (1.12.0-beta.3, decisione 217, D1), senza una risposta già scelta: «il versamento
 * non c'è mai stato» o «c'era ed è tornato indietro», con accanto da quale data vale ognuna. Senza la scelta non si conferma; la scelta non
 * si ricorda alla riapertura. Se l'esercizio della data del versamento è chiuso lo dice prima. Una risposta dell'anteprima arrivata dopo che
 * la finestra è stata chiusa e riaperta non riscrive quella nuova.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const axiosGet = vi.fn();
const routerPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a) } }));
vi.mock('@inertiajs/vue3', () => ({ router: { post: (...a: unknown[]) => routerPost(...a), visit: vi.fn() } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as any).route = (nome: string) => `/${nome}`;

const DataTableRowActions = (await import('./DataTableRowActions.vue')).default;

const stubs = {
    DropdownMenu: { template: '<div><slot /></div>' },
    DropdownMenuTrigger: { template: '<div><slot /></div>' },
    DropdownMenuContent: { template: '<div><slot /></div>' },
    DropdownMenuItem: { template: '<div><slot /></div>' },
    DropdownMenuLabel: { template: '<div><slot /></div>' },
    DropdownMenuSeparator: { template: '<hr />' },
    RicevutaDialog: true,
    RifiutoEsercizioDaAprire: { name: 'RifiutoEsercizioDaAprire', props: ['errore', 'condominioId'], template: '<div v-if="errore" data-rifiuto-da-aprire>{{ errore }}</div>' },
    ConfirmDialog: {
        props: ['modelValue', 'disabled', 'loading'],
        emits: ['confirm'],
        template: '<div v-if="modelValue" data-conferma><slot /><button data-conferma-ok :disabled="disabled || loading" @click="$emit(\'confirm\')">Sì</button></div>',
    },
};

const DATE = { errore_registrazione: { vale_dal: '2026-12-10', esercizio_chiuso: false }, versamento_tornato: { vale_dal: '2027-01-15' } };
const risposta = (natura = DATE) => ({ data: { voci: [], frase: null, ricevuta: null, natura } });

function monta(importo = 30000) {
    return mount(DataTableRowActions, {
        props: { incasso: { id: 7, numero_protocollo: 'INC-2026-00007', stato: 'registrata', importo_totale_cents: importo }, condominioId: 3 },
        global: { stubs },
    });
}

async function apri(w: any) {
    (w.vm as any).handleStorno();
    await flushPromises();
}

const conferma = (w: any) => w.find('[data-conferma-ok]');
const scelta = (w: any, valore: string) => w.find(`input[type="radio"][value="${valore}"]`);

beforeEach(() => {
    axiosGet.mockReset();
    routerPost.mockReset();
});
afterEach(() => vi.useRealTimers());

describe('la natura dello storno', () => {
    test('la finestra dello storno: il titolo e il pulsante in italiano, con la maiuscola solo a inizio frase (Coda 511)', async () => {
        axiosGet.mockResolvedValue(risposta());
        const w = monta();
        await apri(w);
        const finestra = w.get('[data-conferma]');
        expect(finestra.attributes('title')).toBe('Storno del movimento');
        expect(finestra.attributes('confirmtext')).toBe('Sì, annulla l\'incasso');
    });

    test('nessuna già scelta: non si conferma; accanto a ognuna da quando vale', async () => {
        axiosGet.mockResolvedValue(risposta());
        const w = monta();
        await apri(w);

        expect(scelta(w, 'errore_registrazione').element.checked).toBe(false);
        expect(scelta(w, 'versamento_tornato').element.checked).toBe(false);
        expect(conferma(w).attributes('disabled')).toBeDefined();
        const voci = w.findAll('[role="radiogroup"] label').map((l: any) => l.findAll(':scope > span > span').map((s: any) => s.text()));
        expect(voci).toEqual([
            ['Registrazione sbagliata: il versamento non c\'è mai stato, o va registrato di nuovo in un altro modo. Lo storno vale dal giorno del versamento.', 'Vale dal 10/12/2026.'],
            ['Il versamento c\'era ed è tornato indietro (assegno insoluto, addebito respinto, bonifico richiamato). Lo storno vale da oggi.', 'Vale dal 15/01/2027.'],
        ]);
    });

    test('un incasso fatto solo di credito: le parole della compensazione, con le stesse date', async () => {
        axiosGet.mockResolvedValue(risposta());
        const w = monta(0);
        await apri(w);

        const voci = w.findAll('[role="radiogroup"] label').map((l: any) => l.findAll(':scope > span > span').map((s: any) => s.text()));
        expect(voci).toEqual([
            ['La compensazione è sbagliata: si toglie dal giorno in cui è stata fatta.', 'Vale dal 10/12/2026.'],
            ['La compensazione era giusta e si annulla da oggi.', 'Vale dal 15/01/2027.'],
        ]);
        expect(w.find('[data-conferma]').text()).not.toContain('versamento');
    });

    test('l\'anteprima fallita: la conferma dice che la data non si è potuta sapere', async () => {
        axiosGet.mockRejectedValue(new Error('rete'));
        const w = monta();
        await apri(w);

        expect(w.find('[data-conferma]').text()).toContain('Non si è potuto sapere da quale data vale lo storno');
    });

    test('scelta la natura si conferma, e la richiesta la porta', async () => {
        axiosGet.mockResolvedValue(risposta());
        const w = monta();
        await apri(w);

        await scelta(w, 'errore_registrazione').setValue(true);
        expect(conferma(w).attributes('disabled')).toBeUndefined();
        await conferma(w).trigger('click');

        expect(routerPost).toHaveBeenCalledTimes(1);
        expect(routerPost.mock.calls[0][1]).toEqual({ natura_storno: 'errore_registrazione' });
    });

    test('riaprendo la finestra la scelta di prima non c\'è più', async () => {
        axiosGet.mockResolvedValue(risposta());
        const w = monta();
        await apri(w);
        await scelta(w, 'versamento_tornato').setValue(true);

        await apri(w);

        expect(scelta(w, 'versamento_tornato').element.checked).toBe(false);
        expect(conferma(w).attributes('disabled')).toBeDefined();
    });

    test('l\'esercizio della data chiuso: la conferma lo dice prima', async () => {
        // 1.13.0-beta.2: l'errore in un anno approvato o bloccato va nell'in corso dal suo primo giorno (1096).
        axiosGet.mockResolvedValue(risposta({ errore_registrazione: { vale_dal: '2027-01-01', esercizio_chiuso: true }, versamento_tornato: { vale_dal: '2027-01-15' } }));
        const w = monta();
        await apri(w);

        expect(w.find('[data-conferma]').text()).toContain('L\'esercizio che contiene la data del versamento è approvato o bloccato, o non c\'è: se è una registrazione sbagliata, lo storno vale dal 01/01/2027.');
    });

    test('una risposta arrivata dopo la riapertura non riscrive le date della finestra nuova', async () => {
        let rispondiVecchia: (v: unknown) => void = () => {};
        axiosGet.mockImplementationOnce(() => new Promise((r) => { rispondiVecchia = r; }));
        axiosGet.mockResolvedValueOnce(risposta());
        const w = monta();
        await apri(w);
        await apri(w);

        rispondiVecchia(risposta({ errore_registrazione: { vale_dal: '2020-01-01', esercizio_chiuso: true }, versamento_tornato: { vale_dal: '2020-01-01' } }));
        await flushPromises();

        const testo = w.find('[data-conferma]').text();
        expect(testo).toContain('Vale dal 10/12/2026.');
        expect(testo).not.toContain('2020');
    });

    test('il rifiuto del server si legge nella finestra', async () => {
        axiosGet.mockResolvedValue(risposta());
        routerPost.mockImplementation((_u: string, _d: unknown, opzioni: any) => { opzioni.onError({ natura_storno: 'Scegli perché storni questo incasso.' }); opzioni.onFinish?.(); });
        const w = monta();
        await apri(w);
        await scelta(w, 'versamento_tornato').setValue(true);
        await conferma(w).trigger('click');
        await flushPromises();

        expect(w.find('[data-conferma]').text()).toContain('Scegli perché storni questo incasso.');
    });

    test('il rifiuto «apri il 2027» (decisione 1125): nella finestra il riquadro comune con il pulsante, non la riga rossa', async () => {
        const frase = 'Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.';
        axiosGet.mockResolvedValue(risposta());
        routerPost.mockImplementation((_u: string, _d: unknown, opzioni: any) => { opzioni.onError({ esercizio_da_aprire: frase }); opzioni.onFinish?.(); });
        const w = monta();
        await apri(w);
        await scelta(w, 'versamento_tornato').setValue(true);
        await conferma(w).trigger('click');
        await flushPromises();

        const riquadro = w.findComponent({ name: 'RifiutoEsercizioDaAprire' });
        expect(riquadro.props('errore')).toBe(frase);
        expect(riquadro.props('condominioId')).toBe(3);
        expect(w.find('[data-conferma]').text().split(frase).length - 1).toBe(1);
    });
});

describe('l\'acconto già scalato da una rata (decisione 1311)', () => {
    const FRASE = 'L\'acconto di Bianchi è già scalato dalla rata 1 del 20/04/2027: con lo storno lo scalo si toglie e la rata torna da pagare per € 200,00.';
    const conScalo = (scalo: { frase: string | null; blocca: boolean }) => ({ data: { voci: [], frase: null, ricevuta: null, natura: DATE, scalo } });

    test('la conferma dice prima del clic la rata, la data e la cifra, in un avviso giallo', async () => {
        axiosGet.mockResolvedValue(conScalo({ frase: FRASE, blocca: false }));
        const w = monta();
        await apri(w);

        const avviso = w.get('[data-avviso-scalo]');
        expect(avviso.text()).toBe(FRASE);
        expect(avviso.classes()).toContain('bg-amber-50');
        expect(avviso.classes()).toContain('dark:bg-amber-950/30');
        await scelta(w, 'versamento_tornato').setValue(true);
        expect(conferma(w).attributes('disabled')).toBeUndefined();
    });

    test('senza scalo la conferma non dice niente', async () => {
        axiosGet.mockResolvedValue(conScalo({ frase: null, blocca: false }));
        const w = monta();
        await apri(w);

        expect(w.find('[data-avviso-scalo]').exists()).toBe(false);
    });

    test('la quota portata da una chiusura: la frase del rifiuto e il pulsante resta spento anche con la natura scelta', async () => {
        const rifiuto = 'L\'acconto è già scalato dalla rata 1 del 20/04/2027, e la chiusura dell\'esercizio l\'ha portata nel nuovo: per stornare l\'acconto si annulla prima l\'approvazione dell\'esercizio.';
        axiosGet.mockResolvedValue(conScalo({ frase: rifiuto, blocca: true }));
        const w = monta();
        await apri(w);
        await scelta(w, 'versamento_tornato').setValue(true);

        expect(w.get('[data-avviso-scalo]').text()).toBe(rifiuto);
        expect(conferma(w).attributes('disabled')).toBeDefined();
    });
});

describe('Coda 1092: «Rimetti in ordine anche i versamenti dopo»', () => {
    const ordine = {
        persona: { id: 4, nome: 'Rossi Mario' }, nuovo: null, gestioni: [], rate: [], impronta: 'b'.repeat(64),
        spostati: [{ scrittura_id: 31, protocollo: 'INC-2027-0031', data: '2027-01-25', importo: 30000, parte_in_piu_prima: 0, parte_in_piu_dopo: 0, gestioni_prima: [], gestioni_dopo: [], cambia_gestione: false,
            prima: [{ rata_id: 11, numero: 11, descrizione: 'Rata n.11', scadenza: '2027-01-31', gestione_id: 1, gestione: 'Ordinaria', importo: 30000 }],
            dopo: [{ rata_id: 10, numero: 10, descrizione: 'Rata n.10', scadenza: '2026-11-30', gestione_id: 1, gestione: 'Ordinaria', importo: 30000 }] }],
        restano: [],
    };
    const conOrdine = () => ({ data: { voci: [], frase: null, ricevuta: null, natura: DATE, ordine } });

    test('la casella c\'è, spuntata, con il versamento che cambia rata (bozza, sezione 5); la richiesta porta la scelta e l\'impronta', async () => {
        axiosGet.mockResolvedValue(conOrdine());
        const w = monta();
        await apri(w);

        const riquadro = w.get('[data-testid="storno-rimetti-in-ordine"]');
        expect(riquadro.text()).toContain('Rimetti in ordine anche i versamenti dopo');
        expect(riquadro.text()).toContain('25/01/2027 · INC-2027-0031 · Rata 11 → Rata 10');
        expect((w.get('[data-testid="casella-rimetti-in-ordine"]').element as HTMLInputElement).checked).toBe(true);

        await scelta(w, 'versamento_tornato').setValue(true);
        await conferma(w).trigger('click');
        expect(routerPost.mock.calls[0][1]).toEqual({ natura_storno: 'versamento_tornato', rimetti_in_ordine: true, impronta_ordine: 'b'.repeat(64) });
    });

    test('tolta la spunta, lo storno lascia i versamenti dopo dove sono', async () => {
        axiosGet.mockResolvedValue(conOrdine());
        const w = monta();
        await apri(w);
        await w.get('[data-testid="casella-rimetti-in-ordine"]').setValue(false);
        await scelta(w, 'errore_registrazione').setValue(true);
        await conferma(w).trigger('click');

        expect(routerPost.mock.calls[0][1]).toEqual({ natura_storno: 'errore_registrazione', rimetti_in_ordine: false, impronta_ordine: null });
    });

    test('senza versamenti dopo da rimettere in ordine la casella non c\'è', async () => {
        axiosGet.mockResolvedValue(risposta());
        const w = monta();
        await apri(w);

        expect(w.find('[data-testid="storno-rimetti-in-ordine"]').exists()).toBe(false);
    });
});
