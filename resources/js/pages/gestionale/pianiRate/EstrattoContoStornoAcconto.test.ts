// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1078 (1.13.0-beta.3): lo storno dello spostamento e del rimborso di un acconto dalla riga dell'estratto conto.
 *
 * Il pulsante della riga diceva «Storna il rimborso» anche sullo spostamento, e la conferma parlava del credito che torna sulla quota anche per
 * l'acconto, che una quota non ce l'ha. Ora il server dice nella riga che cosa si storna (`storno_di`) e la gestione come la dice una frase
 * (`gestione_detta`); la conferma dello spostamento legge dall'anteprima dello storno che cosa fa, o perché si rifiuta, e fino ad allora
 * «Storna» resta spento.
 *
 * Che cosa NON copre: lo storno vero (lo coprono i test PHP `Beta3_113AccontoSenzaQuoteTest`), il modo scuro e il telefono.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { router } from '@inertiajs/vue3';
import { flushPromises, shallowMount } from '@vue/test-utils';
import ConfirmDialog from '@/components/ConfirmDialog.vue';

const get = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => get(...a) } }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const EstrattoContoAnagrafica = (await import('./EstrattoContoAnagrafica.vue')).default;

const riga = (storno_di: 'spostamento' | 'rimborso_acconto' | 'rimborso', protocollo: string) => ({
    id: 1, data: '13/12/2026', data_registrazione: null, protocollo, descrizione: 'Movimento', gestione: 'Facciata 2025', dettagli: [], note: null,
    tipo_icona: 'coins', dare: 15000, avere: 0, saldo: 0, breakdown: null, scrittura_id: 41,
    tipo_movimento: storno_di === 'spostamento' ? 'spostamento_acconto' : 'rimborso_condomino',
    stato_scrittura: 'registrata', stornabile: true, storna_annullata: false, storno_di, gestione_detta: 'gestione Facciata 2025',
});

function monta(timeline: unknown[]) {
    return shallowMount(EstrattoContoAnagrafica, {
        props: {
            condominio: { id: 302, nome: 'Condominio' } as never,
            esercizio: { id: 5, nome: 'Esercizio 2026' } as never,
            anagrafica: { id: 7, nome: 'Anna Bianchi', codice_fiscale: null, immobili: [] } as never,
            timeline,
            stats: {
                totale_addebiti: '€ 0,00', totale_versamenti: '€ 0,00', saldo_finale: '€ 0,00', saldo_raw: 0,
                saldo_iniziale: '€ 0,00', saldo_iniziale_raw: 0, credito_disponibile: '€ 0,00', credito_disponibile_raw: 0, credito_per_gestione: [],
                compensabile: '€ 0,00', compensabile_raw: 0, compensabile_frase: '', compensabile_rata_id: null,
            },
            rimborso: { quote: [], casse: [], credito_in_saldi: 0 },
        },
        global: { renderStubDefaultSlot: true, mocks: { route: (name: string) => `/${name}` } },
    });
}

function conferma(w: ReturnType<typeof monta>) {
    return w.findAllComponents(ConfirmDialog).find((c) => String(c.props('title')).startsWith('Stornare'))!;
}

async function clicStorna(w: ReturnType<typeof monta>) {
    const pulsante = w.findAll('button').find((b) => b.text().startsWith('Storna'))!;
    await pulsante.trigger('click');
    return pulsante.text();
}

beforeEach(() => get.mockReset());

describe('lo storno dello spostamento di un acconto dall\'estratto conto', () => {
    test('il pulsante dice «Storna lo spostamento», e la conferma dice che cosa fa con la frase dell\'anteprima', async () => {
        let rispondi: (v: unknown) => void = () => {};
        get.mockReturnValue(new Promise((r) => { rispondi = r; }));
        const w = monta([riga('spostamento', 'SPA-2026-00001')]);

        expect(await clicStorna(w)).toBe('Storna lo spostamento');
        expect(get).toHaveBeenCalledWith('/gestionale.movimenti-rate.storno.anteprima');
        // Finché l'anteprima non risponde, «Storna» resta spento.
        expect(conferma(w).props('title')).toBe('Stornare lo spostamento?');
        expect(conferma(w).props('disabled')).toBe(true);

        rispondi({ data: { scalo: { frase: 'Con lo storno l\'acconto torna nella gestione Facciata 2025 e le rate 1, 2 tornano da pagare.', blocca: false } } });
        await flushPromises();
        expect(conferma(w).props('disabled')).toBe(false);
        expect(w.get('[data-testid="conferma-storno-spostamento"]').text()).toContain('Lo spostamento SPA-2026-00001 viene annullato con una scrittura di rettifica.');
        expect(w.get('[data-testid="conferma-storno-spostamento"]').text()).toContain('le rate 1, 2 tornano da pagare.');
        expect(w.text()).not.toContain('il credito torna disponibile sulla quota');
    });

    test('se lo storno si rifiuta la conferma dice solo perché, e «Storna» resta spento', async () => {
        const frase = 'L\'acconto di Anna Bianchi spostato nella gestione Cortile non c\'è più per intero: è stato scalato da una rata, rimborsato o spostato di nuovo. Annulla prima quel movimento, poi lo spostamento.';
        get.mockResolvedValue({ data: { scalo: { frase, blocca: true } } });
        const w = monta([riga('spostamento', 'SPA-2026-00002')]);
        await clicStorna(w);
        await flushPromises();

        expect(w.get('[data-testid="conferma-storno-spostamento"]').text()).toBe(frase);
        expect(conferma(w).props('disabled')).toBe(true);
    });

    test('il rimborso dell\'acconto dice che l\'acconto torna nella sua gestione, senza chiedere l\'anteprima', async () => {
        const w = monta([riga('rimborso_acconto', 'RIM-2026-00003')]);

        expect(await clicStorna(w)).toBe('Storna il rimborso');
        expect(get).not.toHaveBeenCalled();
        expect(conferma(w).props('title')).toBe('Stornare il rimborso?');
        expect(conferma(w).props('disabled')).toBe(false);
        expect(w.get('[data-testid="conferma-storno-rimborso-acconto"]').text()).toContain('il denaro torna in cassa e l\'acconto torna nella gestione Facciata 2025.');
    });

    test('controllo: il rimborso del credito resta com\'era', async () => {
        const w = monta([riga('rimborso', 'RIM-2026-00004')]);

        expect(await clicStorna(w)).toBe('Storna il rimborso');
        expect(conferma(w).text()).toContain('il credito torna disponibile sulla quota');
    });
});

describe('lo storno rifiutato dall\'estratto conto', () => {
    /** Conferma lo storno del rimborso come fa la finestra vera: il clic la chiude, poi arriva `confirm`. */
    async function confermaLoStorno() {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const w = monta([riga('rimborso', 'RIM-2026-00004')]);
        await clicStorna(w);
        conferma(w).vm.$emit('update:modelValue', false);
        conferma(w).vm.$emit('confirm');
        await flushPromises();
        expect(post).toHaveBeenCalledTimes(1);
        expect(conferma(w).props('modelValue')).toBe(false);
        const richiesta = post.mock.calls[0][2] as any;
        post.mockRestore();

        return { w, richiesta };
    }

    test.each([
        ['un errore', (r: any, frase: string) => r.onError({ esercizio_in_corso_mancante: frase })],
        ['un messaggio', (r: any, frase: string) => r.onSuccess({ props: { flash: { message: { type: 'error', message: frase } } } })],
    ])('il motivo arrivato come %s riapre la conferma, con lo stesso movimento', async (_come, rispondi) => {
        const { w, richiesta } = await confermaLoStorno();
        const frase = 'Il condominio non ha un esercizio in corso: non c\'è un esercizio dove registrare.';
        rispondi(richiesta, frase);
        richiesta.onFinish();
        await flushPromises();

        expect(conferma(w).props('modelValue')).toBe(true);
        expect(w.get('[data-testid="motivo-storno-rifiutato"]').text()).toBe(frase);
        expect(conferma(w).text()).toContain('RIM-2026-00004');
    });

    test('lo storno riuscito lascia la conferma chiusa', async () => {
        const { w, richiesta } = await confermaLoStorno();
        richiesta.onSuccess({ props: { flash: { message: { type: 'success', message: 'Storno completato.' } } } });
        richiesta.onFinish();
        await flushPromises();

        expect(conferma(w).props('modelValue')).toBe(false);
        expect(w.find('[data-testid="motivo-storno-rifiutato"]').exists()).toBe(false);
    });
});
