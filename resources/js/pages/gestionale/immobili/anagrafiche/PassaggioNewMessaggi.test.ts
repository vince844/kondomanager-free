// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1248 — «Registra passaggio», quello che la pagina dice:
 * - la casella «Togli … dal condominio» già spuntata dice perché lo è e che cosa comporta;
 * - la spunta della copia autentica senza la sua data non fa sparire il pannello: ferma solo la registrazione, e lo dice;
 * - un dato che non passa il calcolo si dice «da correggere», non «rifiutata», e svuotata la data l'avviso se ne va;
 * - accanto al pulsante si legge che cosa manca davvero: la spunta, la nota, e quanti caratteri.
 */

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, shallowMount } from '@vue/test-utils';
import { nextTick } from 'vue';
import axios from 'axios';
import FormErrorSummary from '@/components/FormErrorSummary.vue';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('axios', () => ({ default: { post: vi.fn() } }));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const PassaggioNew = (await import('./PassaggioNew.vue')).default;
const post = vi.mocked(axios.post);

const pannello = (cancello: Record<string, unknown> = {}, resta: string[] = []) => ({
    nudi: null, riferimento: { uscente_fino_al: null, entrante_dal: '', frase: '' }, anagrafica: { frasi: [], pertinenze: [] },
    rate: { stato: 'senza_rate', emesse: [], piani_distinti: 0, totale_emesso: 0, totale_emesso_formattato: '€ 0,00', altre: { quote: 0, intestatari: [] }, morosita: null,
        conguaglio: null, piano_da_ricalcolare: null, frasi: [], frasi_del_conguaglio: [], scelta_del_conguaglio: false, fermata_coinquilino: [] },
    obbligati: { frasi: [], copia_autentica_mancante: false }, invarianti: { frasi: [] },
    cancello: { richiesto: false, motivi: [], informazioni: [], avvisi: ['Un avviso del pannello.'], ...cancello },
    ordinaria: { applicabile: false, scelta: null, usufruttuario: null, nudo: null, voci: [], frasi: [], frasi_bloccate: [], frasi_altri_usufrutti: [], impronta: null, ereditata: null },
    esce_dal_condominio: [{ id: 1, nome: 'Bice Viola', resta }],
});

beforeEach(() => { vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] }); post.mockReset(); post.mockImplementation(() => Promise.resolve({ data: pannello() })); });
afterEach(() => { vi.useRealTimers(); });

function monta() {
    return shallowMount(PassaggioNew, {
        props: { condominio: { id: 1, nome: 'Condominio Demo' } as never, immobile: { id: 7, nome: 'Interno 1' } as never, tipo: 'vendita' as never, rigaPreselezionata: 10,
            titolari: [{ id: 10, anagrafica: { id: 1, nome: 'Bice Viola', codice_fiscale: null }, tipologia: 'proprietario', quota: 100, data_inizio: '2020-01-01', data_fine: null }] as never,
            anagrafiche: [{ id: 4, nome: 'Elsa', codice_fiscale: null, indirizzo: 'Via Roma 1' }] as never, pertinenze: [], rateEmesseCount: 0 },
        global: { renderStubDefaultSlot: true, mocks: { route: (name: string) => `/${name}` } },
    });
}
type Vm = { form: Record<string, any>; puoConfermare: boolean };
const vm = (w: ReturnType<typeof monta>) => w.vm as unknown as Vm;
const testo = (w: ReturnType<typeof monta>) => w.text().replace(/\s+/g, ' ');
const calcola = async () => { await nextTick(); for (let i = 0; i < 2; i++) { await vi.advanceTimersByTimeAsync(400); await flushPromises(); } };

async function compila(w: ReturnType<typeof monta>, il = '2026-07-01') {
    vm(w).form.anagrafica_entrante_id = 4;
    vm(w).form.decorrenza = il;
    await calcola();
}

describe('PassaggioNew — Coda 1248', () => {
    test('«Togli … dal condominio» già spuntata dice perché, che cosa comporta e come tenere la persona', async () => {
        const w = monta();
        await compila(w);
        const riquadro = w.find('[data-testid="esce-dal-condominio"]').text().replace(/\s+/g, ' ');
        expect(riquadro).toContain('Dopo il passaggio non ha più unità qui, perciò la casella parte già spuntata');
        expect(riquadro).toContain('non compare più fra le persone del condominio e non si può scegliere in un altro passaggio');
        expect(riquadro).toContain('Togli la spunta se deve restare.');
        expect(riquadro).not.toMatch(/gli resta|togliendolo/i);
    });

    test('con un\'altra unità dice quale ha ancora', async () => {
        post.mockImplementation(() => Promise.resolve({ data: pannello({}, ['Interno 2']) }));
        const w = monta();
        await compila(w);
        expect(testo(w)).toContain('Dopo il passaggio ha ancora Interno 2: di solito resta fra le persone del condominio.');
    });

    test('la copia autentica spuntata senza data: il pannello resta, si ferma solo la registrazione', async () => {
        const w = monta();
        await compila(w);
        expect(vm(w).puoConfermare).toBe(true);
        vm(w).form.copia_autentica = true;
        await calcola();

        expect(testo(w)).toContain('Da sapere');
        expect(vm(w).puoConfermare).toBe(false);
        expect(testo(w)).toContain('Scrivi il giorno in cui hai ricevuto la copia autentica, oppure togli la spunta.');
        expect((post.mock.calls.at(-1)![1] as Record<string, unknown>).copia_autentica).toBe(false);

        vm(w).form.copia_autentica_il = '2026-07-10';
        await calcola();
        expect(vm(w).puoConfermare).toBe(true);
        expect(post.mock.calls.at(-1)![1]).toMatchObject({ copia_autentica: true, copia_autentica_il: '2026-07-10' });
    });

    test('una data che non passa il calcolo è da correggere, non una registrazione rifiutata; svuotata, l\'avviso se ne va', async () => {
        const w = monta();
        post.mockImplementation(() => Promise.reject({ response: { status: 422, data: { errors: { decorrenza: ['La data è prima dell\'inizio.'] } } } }));
        await compila(w, '2020-01-01');
        const riassunto = () => w.findComponent(FormErrorSummary).props() as { errors: Record<string, string>; titolo: string };
        expect(riassunto().titolo).toBe('Da correggere prima di registrare');
        expect(riassunto().errors).toEqual({ decorrenza: 'La data è prima dell\'inizio.' });

        vm(w).form.decorrenza = null;
        await calcola();
        expect(riassunto().errors).toEqual({});
    });

    test('«Da sapere»: il server manda pezzi di frase, la pagina li scrive con la maiuscola e il punto; una frase già intera resta com\'è', async () => {
        post.mockImplementation(() => Promise.resolve({ data: pannello({ avvisi: ['se le parti si sono accordate, il piano si ricalcola comunque', 'La data dell\'atto deve ancora arrivare.'] }) }));
        const w = monta();
        await compila(w);
        const scritti = w.findAllComponents({ name: 'FraseConImporti' }).map((f) => (f.props() as { testo: string }).testo);
        expect(scritti).toContain('Se le parti si sono accordate, il piano si ricalcola comunque.');
        expect(scritti).toContain('La data dell\'atto deve ancora arrivare.');
    });

    test('ogni data che si digita seleziona il testo entrando nel campo: scrivendo si sostituisce, non si accoda', () => {
        for (const file of ['immobili/anagrafiche/PassaggioNew.vue', 'struttura/RegoleRecupero.vue']) {
            const campi = readFileSync(resolve(process.cwd(), 'resources/js/pages/gestionale', file), 'utf8').match(/<VueDatePicker[^]*?\/>/g) ?? [];
            const digitati = campi.filter((c) => /\btext-input\b/.test(c));
            expect(digitati.length).toBeGreaterThan(0);
            for (const c of digitati) expect(c).toContain('@focus="selezionaLaData"');
        }
    });

    test('un rifiuto della registrazione resta «rifiutata»', async () => {
        const w = monta();
        await compila(w);
        w.findComponent(FormErrorSummary);
        (w.vm as unknown as { form: { setError: (k: string, v: string) => void } }).form.setError('quota', 'La quota non torna.');
        await nextTick();
        expect((w.findComponent(FormErrorSummary).props() as { titolo: string }).titolo).toBe('La registrazione è stata rifiutata');
    });

    test('accanto al pulsante si legge che cosa manca: la spunta, la nota, i caratteri', async () => {
        post.mockImplementation(() => Promise.resolve({ data: pannello({ richiesto: true, motivi: ['una rata già emessa'] }) }));
        const w = monta();
        await compila(w);
        expect(testo(w)).toContain('Spunta «Ho letto cosa cambierà» e scrivi la nota per attivare la registrazione.');

        vm(w).form.ho_letto = true;
        vm(w).form.nota_cancello = 'Rogito';
        await calcola();
        expect(testo(w)).not.toContain('Spunta «Ho letto cosa cambierà» e scrivi');
        expect(testo(w)).toContain('La nota è troppo corta: mancano 4 caratteri per attivare la registrazione.');
        expect(w.find('[data-testid="conta-nota"]').text()).toBe('Mancano 4 caratteri');
        vm(w).form.nota_cancello = 'Rogito 30';
        await calcola();
        expect(w.find('[data-testid="conta-nota"]').text()).toBe('Manca un carattere');

        vm(w).form.nota_cancello = 'Rogito del 30 giugno';
        await calcola();
        expect(w.find('[data-testid="conta-nota"]').exists()).toBe(false);
        expect(vm(w).puoConfermare).toBe(true);

        vm(w).form.ho_letto = false;
        await calcola();
        expect(testo(w)).toContain('Spunta «Ho letto cosa cambierà» per attivare la registrazione.');
    });

    test('la casella e la finestra della persona nuova: «la copia autentica», «Indirizzo» obbligatorio', async () => {
        const w = monta();
        await compila(w);
        expect(testo(w)).toContain('Ho ricevuto la copia autentica del titolo');
        expect(testo(w)).toContain('Indirizzo (obbligatorio)');
    });
});
