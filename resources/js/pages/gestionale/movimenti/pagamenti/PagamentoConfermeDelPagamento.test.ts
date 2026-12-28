// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1328: una conferma, con il suo motivo, vale per il pagamento che l'amministratore aveva davanti.
 *
 * - «Registra un altro pagamento» riparte dal modulo vuoto. Prima teneva le conferme e i motivi del pagamento appena registrato: dopo uno scoperto
 *   accettato per € 122,00, la fattura da € 590,00 di un altro fornitore si registrava senza chiedere niente, con il motivo del primo.
 * - Se dopo una conferma cambiano i documenti, gli importi, la commissione, il conto o la data, la finestra torna a chiedere. Prima uno scoperto
 *   accettato per € 73,20 valeva anche dopo aver aggiunto una fattura da € 244,00.
 * - Più conferme di fila sullo stesso pagamento (scoperto, IBAN, duplicato) si sommano come prima.
 *
 * Il modulo è quello vero di Inertia: dopo un salvataggio riuscito i dati inviati diventano quelli a cui «reset» torna, ed è da lì che nasceva il
 * primo caso. Sono finte la partenza della richiesta (si guarda che cosa partirebbe e si risponde a mano) e la lettura dei documenti del fornitore.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { router } from '@inertiajs/vue3';

const stato = vi.hoisted(() => ({ documenti: {} as Record<number, unknown[]>, richieste: [] as number[] }));

vi.mock('axios', () => ({
    default: {
        get: (_indirizzo: string, { params }: { params: { fornitore_id: number } }) => {
            stato.richieste.push(params.fornitore_id);

            return Promise.resolve({ data: { pendenze: stato.documenti[params.fornitore_id] ?? [], has_netting: false, totale_nc: 0, totale_ft: 0 } });
        },
    },
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { flash: {}, errors: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('vue-select', () => ({
    default: {
        name: 'v-select', props: ['modelValue', 'options', 'reduce', 'label'], emits: ['update:modelValue'],
        template: `<div data-finto="menu" :data-valore="String(modelValue)">
            <button v-for="o in options" :key="o.id" type="button" data-finta="voce" @click="$emit('update:modelValue', reduce ? reduce(o) : o)">{{ o[label] ?? o.nome ?? o.ragione_sociale }}</button></div>`,
    },
}));
vi.mock('vue-select/dist/vue-select.css', () => ({}));

import PagamentoEdit from './PagamentoEdit.vue';
import PagamentoNew from './PagamentoNew.vue';

type Errori = Record<string, string>;
type Invio = { corpo: Record<string, any>; opzioni: { onSuccess: (p: unknown) => Promise<unknown>; onError: (e: Errori) => void; onFinish: (v: unknown) => void } };
const invii: Invio[] = [];
const ultimo = () => invii[invii.length - 1];

const rotta = (nome: string, p: Record<string, unknown> = {}) => `/${nome}/${Object.values(p).join('/')}`;
(globalThis as Record<string, unknown>).route = rotta;
const passa = { template: '<div><slot /></div>' };
const stubs = {
    GestionaleLayout: passa, PageHeaderGuide: passa, PagamentoFornitoreGuide: true, RifiutoEsercizioDaAprire: true, PagaPerLUrgenza: true, RatificaDellaSpesa: true,
    TooltipProvider: passa, Tooltip: passa, TooltipTrigger: passa, TooltipContent: true,
    MoneyInput: { props: ['modelValue', 'id'], emits: ['update:modelValue'], template: '<input :id="id" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
};

const IBAN = 'IT60X0542811101000000123456';
const ROSSI = { id: 3, ragione_sociale: 'Idraulica Rossi', iban_principale: IBAN };
const NERI = { id: 4, ragione_sociale: 'Edil Neri', iban_principale: 'IT28W8000000292100645211151' };
const BANCHE = [{ id: 11, cassa_id: 2, nome: 'Banca Intesa', tipo: 'banca', saldo_attuale: -1_000 }, { id: 12, cassa_id: 3, nome: 'Banca Etica', tipo: 'banca', saldo_attuale: -2_000 }];
const fattura = (id: number, residuo: number) => ({
    id, tipo_documento: 'fattura', numero_documento: `DOC-${id}`, data_documento: '01/12/2026', data_scadenza: '2026-12-31', data_scadenza_fmt: '31/12/2026', importo_lordo: residuo,
    netto_a_pagare: residuo, residuo, stato_pagamento: 'da_pagare', is_scaduta: false, is_nota_credito: false, gestione_id: 10, descrizione_righe: null, stato_approvazione: 'approvata',
    importo_ritenuta: 0, is_pregresso: false, bonifico_parlante_frase: null,
});

let w: VueWrapper | null = null;
const letto = (el: Element) => (el.textContent ?? '').replace(/\s+/g, ' ').trim();
/** I pulsanti per la scritta, senza guardare le maiuscole. */
const pulsante = (scritta: string) => {
    const trovati = [...document.body.querySelectorAll<HTMLButtonElement>('button')].filter((b) => !b.dataset.finta && letto(b).toLowerCase() === scritta.toLowerCase());
    if (trovati.length !== 1) throw new Error(`«${scritta}»: ${trovati.length} pulsanti`);

    return trovati[0];
};
const premi = async (scritta: string) => { pulsante(scritta).click(); await flushPromises(); };
const registra = () => premi('Registra pagamento');
const menu = (voce: string) => [...document.body.querySelectorAll<HTMLElement>('[data-finto="menu"]')].find((m) => letto(m).includes(voce))!;
const scegli = async (voce: string) => { [...menu(voce).querySelectorAll('button')].find((b) => letto(b).startsWith(voce))!.click(); await flushPromises(); };
const scrivi = async (campo: HTMLInputElement | HTMLTextAreaElement, testo: string) => { campo.value = testo; campo.dispatchEvent(new Event('input', { bubbles: true })); await flushPromises(); };
const casella = (id: string) => document.getElementById(id) as HTMLInputElement;
const data = () => document.body.querySelector<HTMLInputElement>('input[type="date"]')!;
const caselle = () => [...document.body.querySelectorAll('[id^="alloc_"]')].map((c) => c.id);

/** Il server risponde all'ultimo invio, come fa la libreria: riuscito, o con gli errori. */
const rispondi = async (errori: Errori | null) => {
    const { opzioni } = ultimo();
    if (errori) opzioni.onError(errori); else await opzioni.onSuccess({ props: {} });
    opzioni.onFinish({});
    await flushPromises();
};
const SALDO = { insufficient_funds: 'Saldo insufficiente.', insufficient_funds_data: JSON.stringify({ saldo_cents: -1_000, necessario_cents: 7_320, scopertura_cents: 8_320 }) };
const IBAN_DIVERSO = { iban_discrepanza: 'Non è quello dell\'anagrafica.' };
const DUPLICATO = { possibile_duplicato: 'C\'è già un pagamento uguale.' };
const MOTIVO = 'Rate in arrivo lunedì';
/** Risponde che il saldo non basta e accetta lo scoperto con il motivo. */
const accettaLoScoperto = async (motivo = MOTIVO) => {
    await rispondi(SALDO);
    await scrivi(document.body.querySelector('textarea[placeholder^="Es: Incasso rate"]') as HTMLTextAreaElement, motivo);
    await premi('Procedo — assumo responsabilità');
};

async function apriNuovo(sovrascrivi: Record<string, unknown> = {}) {
    w = mount(PagamentoNew as never, {
        attachTo: document.body, global: { stubs, mocks: { route: rotta } },
        props: {
            condominio: { id: 28, nome: 'Condominio Aurora' }, condomini: [], esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'aperto' }, esercizi: [], gestioni: [], fornitori: [ROSSI, NERI],
            banche: BANCHE, preselected_fornitore_id: null, preselected_fattura_id: null, voci_commissione: [{ id: 5, label: 'Spese bancarie', gestione_id: 10, gestione_nome: 'Ordinaria', gestione_tipo: 'ordinaria', esercizi: [41] }],
            voce_commissione_proposta: [{ gestione_id: 10, voce_id: 5 }], ...sovrascrivi,
        } as never,
    });
    await flushPromises();
}
/** Idraulica Rossi, la fattura 101 da € 73,20 scelta, Banca Intesa: pronto da registrare. */
async function pronto() {
    await apriNuovo();
    await scegli('Idraulica Rossi');
    await scegli('Banca Intesa');
    await scrivi(casella('alloc_101'), '73.20');
}

beforeEach(() => {
    invii.length = 0;
    stato.richieste.length = 0;
    stato.documenti = { 3: [fattura(101, 7_320), fattura(102, 24_400)], 4: [fattura(201, 59_000)] };
    const parte = (_u: unknown, corpo: unknown, opzioni: unknown) => { invii.push({ corpo: JSON.parse(JSON.stringify(corpo)), opzioni } as Invio); };
    vi.spyOn(router, 'post').mockImplementation(parte as never);
    vi.spyOn(router, 'put').mockImplementation(parte as never);
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
    vi.restoreAllMocks();
});

describe('«Registra un altro pagamento»', () => {
    test('riparte dal modulo vuoto: nessun fornitore, nessun conto, la data di oggi, nessun documento, «Registra pagamento» spento', async () => {
        await pronto();
        const oggi = data().value;
        await scrivi(data(), '2026-12-02');
        await scrivi(casella('commissioni'), '1.50');
        await premi('Assegno');
        await registra();
        expect(ultimo().corpo).toMatchObject({ fornitore_id: 3, conto_corrente_id: 11, data_pagamento: '2026-12-02', metodo_pagamento: 'assegno', importo_commissioni_cents: 150 });
        await rispondi(null);
        await premi('Registra un altro pagamento');

        expect(menu('Idraulica Rossi').dataset.valore).toBe('null');
        expect(menu('Banca Intesa').dataset.valore).toBe('null');
        expect(data().value).toBe(oggi);
        expect(Number(casella('commissioni').value)).toBe(0);
        expect(caselle()).toEqual([]);
        expect(letto(document.body)).toContain('Seleziona un fornitore per visualizzare i documenti.');
        expect(letto(document.body)).not.toContain('Tutte le fatture di questo fornitore sono state saldate');
        expect(pulsante('Registra pagamento').disabled).toBe(true);
    });

    test('le conferme e i motivi del pagamento di prima non passano a quello dopo', async () => {
        await pronto();
        await registra();
        await accettaLoScoperto();
        await rispondi(IBAN_DIVERSO);
        await premi('Confermo l\'IBAN');
        await rispondi(DUPLICATO);
        await premi('Procedi comunque');
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: true, iban_confermato_manualmente: true, conferma_duplicato_verificato: true, nota_override: MOTIVO });
        await rispondi(null);
        await premi('Registra un altro pagamento');

        await scegli('Edil Neri');
        await scegli('Banca Intesa');
        await scrivi(casella('alloc_201'), '590');
        await registra();
        expect(ultimo().corpo).toMatchObject({
            fornitore_id: 4, metodo_pagamento: 'bonifico', iban_beneficiario: NERI.iban_principale, allow_overdraft: false, allow_overpayment: false, iban_confermato_manualmente: false,
            conferma_duplicato_verificato: false, nota_override: null, motivo_contanti: null, motivo_nota_senza_ritenuta: null,
            allocazioni: [{ fattura_id: 201, tipo: 'pagamento', importo_allocato_cents: 59_000 }],
        });
    });

    test('con lo stesso fornitore i suoi documenti si chiedono di nuovo, e la fattura da cui si è arrivati non si sceglie da sola', async () => {
        await apriNuovo({ preselected_fornitore_id: 3, preselected_fattura_id: 101 });
        await scegli('Banca Intesa');
        await scrivi(casella('alloc_101'), '50');
        await registra();
        expect(ultimo().corpo.allocazioni).toEqual([{ fattura_id: 101, tipo: 'pagamento', importo_allocato_cents: 5_000 }]);
        await rispondi(null);
        stato.documenti[3] = [fattura(101, 2_320), fattura(102, 24_400)];
        await premi('Registra un altro pagamento');
        expect(caselle()).toEqual([]);

        await scegli('Idraulica Rossi');
        expect(stato.richieste).toEqual([3, 3]);
        expect(caselle()).toEqual(['alloc_101', 'alloc_102']);
        expect(caselle().map((id) => Number(casella(id).value))).toEqual([0, 0]);
        expect(pulsante('Registra pagamento').disabled).toBe(true);
    });
});

/** I cambi che rendono vecchia una conferma, dai gesti della pagina. */
const CAMBI: Array<[string, () => Promise<void>]> = [
    ['aggiunta una fattura', () => scrivi(casella('alloc_102'), '244')],
    ['cambiato l\'importo', () => scrivi(casella('alloc_101'), '60')],
    ['cambiata la commissione', () => scrivi(casella('commissioni'), '2.50')],
    ['cambiato il conto', () => scegli('Banca Etica')],
    ['cambiata la data', () => scrivi(data(), '2026-12-02')],
];

describe('nel nuovo pagamento, una conferma vale finché il pagamento resta quello', () => {
    test.each(CAMBI)('scoperto accettato, «Annulla» sull\'IBAN, %s: lo scoperto si chiede di nuovo', async (_nome, cambia) => {
        await pronto();
        await registra();
        await accettaLoScoperto();
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: true, nota_override: MOTIVO });
        await rispondi(IBAN_DIVERSO);
        await premi('Annulla');
        await cambia();
        await registra();
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: false, nota_override: null });
    });

    test.each(CAMBI)('l\'eccedenza, il duplicato e i motivi delle altre due finestre: %s, e si chiedono di nuovo', async (_nome, cambia) => {
        await pronto();
        Object.assign((w!.vm as any).form, {
            allow_overpayment: true, conferma_duplicato_verificato: true, nota_override: 'Accordo', motivo_contanti: 'Banca chiusa', motivo_nota_senza_ritenuta: 'Vecchia nota',
        });
        await flushPromises();
        await cambia();
        await registra();
        expect(ultimo().corpo).toMatchObject({ allow_overpayment: false, conferma_duplicato_verificato: false, nota_override: null, motivo_contanti: null, motivo_nota_senza_ritenuta: null });
    });

    test('senza cambiare niente le conferme si sommano: scoperto, IBAN, duplicato', async () => {
        await pronto();
        await registra();
        await accettaLoScoperto();
        await rispondi(IBAN_DIVERSO);
        await premi('Annulla');
        await registra();
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: true, nota_override: MOTIVO });
        await rispondi(IBAN_DIVERSO);
        await premi('Confermo l\'IBAN');
        await rispondi(DUPLICATO);
        await premi('Procedi comunque');
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: true, nota_override: MOTIVO, iban_confermato_manualmente: true, conferma_duplicato_verificato: true });
    });

    test('la conferma dell\'IBAN vale per l\'IBAN: resta se cambia un importo', async () => {
        await pronto();
        await registra();
        await rispondi(IBAN_DIVERSO);
        await premi('Confermo l\'IBAN');
        await rispondi(DUPLICATO);
        await premi('Annulla');
        await scrivi(casella('alloc_102'), '244');
        await registra();
        expect(ultimo().corpo.iban_confermato_manualmente).toBe(true);
    });
});

describe('nella modifica, lo scoperto accettato vale per la commissione, il conto e la data che c\'erano', () => {
    /** I documenti e gli importi qui non si cambiano; dopo lo scoperto accettato il salvataggio non riesce, e si resta sulla pagina. */
    async function scopertoAccettatoENonSalvato(note: string | null) {
        w = mount(PagamentoEdit as never, {
            attachTo: document.body, global: { stubs, mocks: { route: rotta } },
            props: {
                condominio: { id: 28, nome: 'Condominio Aurora' }, condomini: [], esercizio: { id: 41, nome: 'Esercizio 2026', stato: 'aperto' }, fornitori: [ROSSI], banche: BANCHE,
                voci_commissione: [{ id: 5, label: 'Spese bancarie', gestione_id: 10, gestione_nome: 'Ordinaria', gestione_tipo: 'ordinaria', esercizi: [41] }],
                commissione: { voce_id: 5, gestione_id: 10, esercizio_id: 41, puo_restare_senza_voce: false, esercizio_chiuso: false },
                pagamento: {
                    id: 7, fornitore: ROSSI, conto_corrente: { id: 11, nome: 'Banca Intesa' }, data_pagamento: '2026-12-10', metodo_pagamento: 'bonifico', iban_beneficiario: IBAN,
                    importo_commissione: 100, importo_lordo: 7_320, importo_ritenuta: 0, importo_netto: 7_320, bonifico_parlante: false, note_override: note,
                },
            } as never,
        });
        await flushPromises();
        await scrivi(casella('commissioni'), '2');
        await premi('Salva modifiche');
        await accettaLoScoperto();
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: true, note_override: [note, MOTIVO].filter(Boolean).join('\n') });
        await rispondi({ error: 'Non salvato.' });
        await premi('Chiudi');
    }

    test.each<[string, () => Promise<void>]>([
        ['la commissione', () => scrivi(casella('commissioni'), '30')],
        ['il conto', () => scegli('Banca Etica')],
        ['la data', () => scrivi(data(), '2026-12-02')],
    ])('cambiato %s: si chiede di nuovo, e il motivo esce dalle note', async (_nome, cambia) => {
        await scopertoAccettatoENonSalvato('Pagata con urgenza');
        await cambia();
        await premi('Salva modifiche');
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: false, note_override: 'Pagata con urgenza' });
    });

    test('senza cambiare niente la conferma resta; le note scritte a mano dopo non si toccano', async () => {
        await scopertoAccettatoENonSalvato(null);
        await premi('Salva modifiche');
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: true, note_override: MOTIVO });
        await rispondi({ error: 'Non salvato.' });
        await premi('Chiudi');
        await scrivi(document.body.querySelector('textarea[placeholder^="Note interne"]') as HTMLTextAreaElement, 'Scritta a mano');
        await scegli('Banca Etica');
        await premi('Salva modifiche');
        expect(ultimo().corpo).toMatchObject({ allow_overdraft: false, note_override: 'Scritta a mano' });
    });
});
