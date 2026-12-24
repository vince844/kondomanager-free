// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'esito del server nell'estratto conto della persona. Prima «Registra il rimborso» chiudeva la finestra e basta: la frase con il numero della scrittura e
 * la cassa arrivava alla pagina, che non la leggeva. Vale anche per lo storno e per l'acconto spostato o rimborsato.
 */
import { beforeEach, describe, expect, test, vi } from 'vitest';
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { flushPromises, shallowMount } from '@vue/test-utils';
import Alert from '@/components/Alert.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';

const pagina = reactive({ url: '/admin/gestionale/28/anagrafiche/7/estratto-conto', props: { flash: {} as Record<string, unknown>, auth: { user: { roles: ['amministratore'], permissions: [] } } } });

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => pagina,
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));

(globalThis as unknown as { route: unknown }).route = (name: string) => `/${name}`;

const EstrattoContoAnagrafica = (await import('./EstrattoContoAnagrafica.vue')).default;

const RIMBORSO = 'Rimborso registrato (RIM-2026-00004): € 150,00 a Anna Bianchi dalla cassa «Banca». Il credito della quota si è chiuso per quell\'importo.';
const STORNO = 'Storno completato e scadenziario utenti aggiornato.';

function monta() {
    return shallowMount(EstrattoContoAnagrafica, {
        props: {
            condominio: { id: 302, nome: 'Condominio' } as never,
            esercizio: { id: 5, nome: 'Esercizio 2026' } as never,
            anagrafica: { id: 7, nome: 'Anna Bianchi', codice_fiscale: null, immobili: [] } as never,
            timeline: [{
                id: 1, data: '13/12/2026', data_registrazione: null, protocollo: 'RIM-2026-00004', descrizione: 'Movimento', gestione: 'Ordinaria', dettagli: [], note: null,
                tipo_icona: 'coins', dare: 15000, avere: 0, saldo: 0, breakdown: null, scrittura_id: 41, tipo_movimento: 'rimborso_condomino',
                stato_scrittura: 'registrata', stornabile: true, storna_annullata: false, storno_di: 'rimborso', gestione_detta: 'gestione Ordinaria',
            }],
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

/** La risposta del server: un messaggio nuovo a ogni richiesta, come lo rende Inertia. */
async function arriva(type: string, message: string) {
    pagina.props.flash = { message: { type, message } };
    await nextTick();
}

beforeEach(() => { pagina.props.flash = {}; });

describe('l\'esito nell\'estratto conto', () => {
    test('il rimborso registrato si legge in testa alla pagina, e resta a video scorrendo', async () => {
        const w = monta();
        expect(w.findComponent(Alert).exists()).toBe(false);

        await arriva('success', RIMBORSO);
        expect(w.findComponent(Alert).props()).toEqual({ message: RIMBORSO, type: 'success' });
        expect(w.findComponent(Alert).attributes('class')).toContain('sticky');
    });

    test('due storni di fila hanno la stessa frase: l\'avviso si rifà', async () => {
        const w = monta();
        await arriva('success', STORNO);
        const primo = w.findComponent(Alert).vm;
        await arriva('success', STORNO);

        expect(w.findComponent(Alert).props('message')).toBe(STORNO);
        expect(w.findComponent(Alert).vm).not.toBe(primo);
    });

    test('il rifiuto dello storno sta nella conferma riaperta, e non si ripete in testa; un altro errore sì', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
        const w = monta();
        await w.findAll('button').find((b) => b.text().startsWith('Storna'))!.trigger('click');
        const conferma = w.findAllComponents(ConfirmDialog).find((c) => String(c.props('title')).startsWith('Stornare'))!;
        conferma.vm.$emit('confirm');
        await flushPromises();
        const richiesta = post.mock.calls[0][2] as any;
        post.mockRestore();

        await arriva('error', 'L\'incasso è già stornato il 13/12/2026.');
        richiesta.onSuccess({ props: { flash: pagina.props.flash } });
        await flushPromises();
        expect(w.get('[data-testid="motivo-storno-rifiutato"]').text()).toBe('L\'incasso è già stornato il 13/12/2026.');
        expect(w.findComponent(Alert).exists()).toBe(false);

        await arriva('error', 'La lettera non si può leggere.');
        expect(w.findComponent(Alert).props()).toEqual({ message: 'La lettera non si può leggere.', type: 'error' });
    });
});
