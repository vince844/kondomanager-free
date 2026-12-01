// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La nota di credito di un fornitore con la ritenuta nasce con la ritenuta accesa (decisione 784).
 *
 * L'idraulico con la ritenuta del 4 %: fattura € 1.000,00 + IVA, ritenuta € 40,00; nota € 200,00 + IVA. Con la nota senza ritenuta, compensandola, il
 * fornitore riceveva € 936,00 invece di € 944,00 e € 8,27 restavano sui debiti verso l'Erario. Ora la casella parte accesa anche sulla nota, il modulo la
 * manda esplicita, e per spegnerla serve il motivo, come per la fattura. Per un fornitore senza ritenuta la casella non c'è e la chiave non parte (un
 * booleano esplicito farebbe scattare la regola del motivo sul server).
 *
 * Anche per il fornitore su cui nessuno si era pronunciato (Coda 902): rispondendo «È soggetto a ritenuta» la casella compare, accesa, e il modulo manda
 * la scelta; rispondendo «Non è soggetto» non c'è e la chiave non parte. Prima restava nascosta, la chiave non partiva e sulla nota il server non applicava niente.
 *
 * Con un file che dichiara la ritenuta e la nota senza, il riquadro del confronto dice il vero (Coda 900): di serie la casella è accesa, quindi se è
 * spenta lo dice.
 *
 * La pagina è quella vera, con `useForm` vero; l'invio si cattura dalla funzione che il modulo passa a `transform()`.
 *
 * Cosa resta scoperto: il server (il motivo obbligatorio con la casella spenta è in `RitenutaSezione8Test`; la registrazione con la risposta al volo in
 * `PosizioneRitenutaMaiDecisaTest`); l'avviso alla compensazione, che è del pagamento.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils';

enableAutoUnmount(afterEach);

const axios = vi.hoisted(() => ({ get: vi.fn(async () => ({ data: [] })), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));

const catturato = vi.hoisted(() => ({ trasforma: null as ((d: unknown) => any) | null, invii: 0 }));

vi.mock('@inertiajs/vue3', async (importOriginal) => {
    const originale = await importOriginal<typeof import('@inertiajs/vue3')>();

    return {
        ...originale,
        Head: { template: '<span />' },
        usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
        useForm: ((...args: unknown[]) => {
            const form = (originale.useForm as (...a: unknown[]) => Record<string, unknown>)(...args);
            form.transform = (cb: (d: unknown) => unknown) => { catturato.trasforma = cb; return form; };
            form.post = () => { catturato.invii++; };

            return form;
        }) as unknown as typeof originale.useForm,
    };
});

import FatturaRegisterNew from './FatturaRegisterNew.vue';

(globalThis as any).route = (n: string) => `/${n}`;
(Element.prototype as any).scrollIntoView = () => undefined;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div><slot /></div>' },
    FatturaRegistrazioneGuide: true, WidgetDoubleLock: true, ModalImportaXml: true, ModalOverrideBudget: true, ModalSpesaImprevista: true,
    Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' },
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], emits: ['update:modelValue'], template: '<input :value="modelValue" />' },
};

const IDRAULICO = { id: 10, ragione_sociale: 'Idraulica Srl', soggetto_ritenuta: true, regime_forfetario: false, tipo_ritenuta: 'appalto_4', perc_ritenuta: 4,
    natura_percipiente: 'impresa', giorni_scadenza: 30 };
const PULIZIE = { id: 11, ragione_sociale: 'Pulizie Srl', soggetto_ritenuta: false, regime_forfetario: false, giorni_scadenza: 30 };
// Un fornitore sul quale nessuno si è ancora pronunciato: la domanda «è soggetto a ritenuta?» sta nel modulo.
const NUOVO = { id: 12, ragione_sociale: 'Serramenti Srl', soggetto_ritenuta: false, regime_forfetario: false, posizione_ritenuta_mai_decisa: true, giorni_scadenza: 30 };

function monta() {
    return mount(FatturaRegisterNew, {
        props: {
            condominio: { id: 28, nome: 'Condominio' }, condomini: [{ id: 28, nome: 'Condominio' }],
            esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' },
            esercizi: [{ id: 41, nome: 'Esercizio 2026', stato: 'aperto', data_inizio: '2026-01-01' }],
            gestioni: [{ id: 35, nome: 'Gestione ordinaria', tipo: 'ordinaria', esercizio_ids: [41] }],
            fornitori: [IDRAULICO, PULIZIE, NUOVO], conti: [{ id: 55, nome: 'Manutenzioni', tipo: 'spesa', gestione_id: 35, residuo_budget: 1_000_000, is_capiente: true }], banche: [], immobili: [],
            debiti_patrimoniali: [], fatture_pregresse_registrate: [], fondi_riserva: [], capienza_rata_zero: 0, incassato_rata_zero: 0,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
}

/** Una nota di credito di € 200,00 + IVA dal fornitore dato, compilata come la scrive l'amministratore. */
async function nota(w: VueWrapper, fornitoreId: number) {
    const vm = w.vm as any;
    vm.form.tipo_documento = 'nota_credito';
    vm.form.fornitore_id = fornitoreId; await flushPromises();
    vm.form.data_documento = '2026-03-10';
    vm.form.numero_documento = 'NC-R';
    vm.form.righe[0].descrizione = 'Reso materiale';
    vm.form.righe[0].conto_id = 55;
    vm.form.righe[0].importo_imponibile = 200;
    await flushPromises();

    return vm;
}

function invia(vm: any) {
    catturato.trasforma = null;
    vm.handleSubmit();
    expect(catturato.trasforma, 'l\'invio deve essere partito').toBeTruthy();

    return catturato.trasforma!(vm.form.data());
}

const casella = (w: VueWrapper) => w.findAll('input[type="checkbox"]').find(c => c.element.closest('label')?.textContent?.includes('Applica ritenuta d\'acconto'));

describe('la nota di credito di un fornitore con la ritenuta (Coda 674, decisione 784)', () => {
    test('la casella parte accesa, e il modulo manda la ritenuta esplicita', async () => {
        const w = monta();
        const vm = await nota(w, IDRAULICO.id);

        expect((casella(w)!.element as HTMLInputElement).checked).toBe(true);
        expect(invia(vm).applica_ritenuta).toBe(true);
    });

    test('spenta, manda false: il server chiede il motivo come per la fattura', async () => {
        const w = monta();
        const vm = await nota(w, IDRAULICO.id);
        await casella(w)!.setValue(false);

        expect(invia(vm).applica_ritenuta).toBe(false);
    });

    test('anche la fattura dello stesso fornitore manda la ritenuta esplicita, accesa', async () => {
        const w = monta();
        const vm = await nota(w, IDRAULICO.id);
        vm.form.tipo_documento = 'fattura'; await flushPromises();

        expect(invia(vm).applica_ritenuta).toBe(true);
    });

    test('controprova: un fornitore senza ritenuta non ha la casella e non manda la chiave', async () => {
        const w = monta();
        const vm = await nota(w, PULIZIE.id);

        expect(casella(w)).toBeUndefined();
        expect(invia(vm).applica_ritenuta ?? null).toBeNull();
    });
});

/** La risposta alla domanda «è soggetto a ritenuta?», data dal radio della pagina. */
async function risponde(w: VueWrapper, testoDellaScelta: 'È soggetto a ritenuta' | 'Non è soggetto a ritenuta') {
    const radio = w.findAll('input[type="radio"]').find(r => r.element.closest('label')?.textContent?.trim() === testoDellaScelta);
    expect(radio, `il radio «${testoDellaScelta}» deve esserci`).toBeTruthy();
    await radio!.trigger('change');
    await flushPromises();
}

describe('la nota di credito di un fornitore su cui nessuno si era pronunciato (Coda 902, decisione 784)', () => {
    test('rispondendo «È soggetto a ritenuta» la casella compare accesa con la sua aliquota, la ritenuta si applica e parte esplicita', async () => {
        const w = monta();
        const vm = await nota(w, NUOVO.id);
        await risponde(w, 'Non è soggetto a ritenuta');
        expect(casella(w)).toBeUndefined();

        await risponde(w, 'È soggetto a ritenuta');

        expect((casella(w)!.element as HTMLInputElement).checked).toBe(true);
        expect(casella(w)!.element.closest('label')!.textContent!.replace(/\s+/g, ' ')).toContain("Applica ritenuta d'acconto 4%");
        // La ritenuta del 4% sull'imponibile di € 200,00: € 8,00.
        expect(vm.totali.ritenuta_cents).toBe(800);
        const payload = invia(vm);
        expect(payload.applica_ritenuta).toBe(true);
        expect(payload.posizione_ritenuta).toEqual({ soggetto: true, tipo: 'appalto_4' });
    });

    test('spenta dopo la risposta manda false, e il motivo parte con lei', async () => {
        const w = monta();
        const vm = await nota(w, NUOVO.id);
        await risponde(w, 'È soggetto a ritenuta');
        await casella(w)!.setValue(false);
        vm.form.dati_extra.fiscal.motivo_esclusione_ritenuta = 'override_manuale';
        vm.form.dati_extra.fiscal.motivo_esclusione_ritenuta_note = 'Reso senza ritenuta';

        expect(vm.totali.ritenuta_cents).toBe(0);
        const payload = invia(vm);
        expect(payload.applica_ritenuta).toBe(false);
        expect(payload.dati_extra.fiscal.motivo_esclusione_ritenuta).toBe('override_manuale');
    });

    test('controprova: rispondendo «Non è soggetto» non c\'è la casella e la chiave non parte', async () => {
        const w = monta();
        const vm = await nota(w, NUOVO.id);
        await risponde(w, 'È soggetto a ritenuta');
        await risponde(w, 'Non è soggetto a ritenuta');

        expect(casella(w)).toBeUndefined();
        expect(invia(vm).applica_ritenuta ?? null).toBeNull();
    });
});

/** Come dopo l'importazione di un file che dichiara una ritenuta di € 8,00. */
async function ilFileDichiara(vm: any) {
    vm.provenienzaXml = 'NC-R.xml';
    vm.ritenutaLettaDaXml = { tipo: 'RT02', importo: 8, aliquota: 4, causale_pagamento: 'W' };
    await flushPromises();
}

const testo = (w: VueWrapper) => w.text().replace(/\s+/g, ' ');

describe('la nota di credito senza ritenuta quando il file la dichiara (Coda 900)', () => {
    test('casella spenta: dice che di serie è accesa e di riaccenderla, non che la nota non la prende', async () => {
        const w = monta();
        const vm = await nota(w, IDRAULICO.id);
        await ilFileDichiara(vm);
        await casella(w)!.setValue(false);

        expect(testo(w)).toContain('Su questa nota di credito la ritenuta è spenta. Di serie è accesa, come sulla fattura: se è dovuta, riaccendi «Applica ritenuta d\'acconto»; se resta spenta, indica il motivo.');
        expect(testo(w)).not.toContain('salvo spunta esplicita');
    });

    test('posizione del fornitore indicata adesso: la ritenuta è accesa, quindi il file e il modulo coincidono', async () => {
        const w = monta();
        const vm = await nota(w, NUOVO.id);
        await risponde(w, 'È soggetto a ritenuta');
        await ilFileDichiara(vm);

        expect((casella(w)!.element as HTMLInputElement).checked).toBe(true);
        expect(vm.confronto.stato).toBe('coincidono');
        expect(testo(w)).not.toContain('Su questa nota di credito');
        expect(testo(w)).not.toContain('la casella per applicarla qui non c\'è');
    });
});
