// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Ricalcola»: la finestra «Operazione Completata» dice anche ciò che il server aggiunge (la voce tolta, il pregresso passato ad altre persone). La finestra
 * copre il messaggio della pagina: con una frase fissa, i € 300,00 di «Giardino» uscivano dal piano senza che si leggesse.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const put = vi.fn();
const post = vi.fn();
const pag = (await import('vue')).reactive({ props: { flash: {} as Record<string, unknown>, auth: { user: { roles: ['amministratore'], permissions: [] } } } });
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { delete: vi.fn(), put: (...a: unknown[]) => put(...a), post: (...a: unknown[]) => post(...a), get: vi.fn(), reload: vi.fn((o?: { onFinish?: () => void }) => o?.onFinish?.()) },
    usePage: () => pag,
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
vi.mock('laravel-vue-i18n', () => ({ trans: (c: string) => c }));
// Il menu vero (vSelect) al posto di un elenco di pulsanti: uno per esercizio, che sceglie il suo id.
vi.mock('vue-select', () => ({ default: { name: 'VSelect', props: ['modelValue', 'options', 'selectable'], emits: ['update:modelValue'],
    template: '<div data-testid="menu-esercizi"><button v-for="o in options" :key="o.id" type="button" class="voce-del-menu" :disabled="selectable ? !selectable(o) : false" @click="$emit(\'update:modelValue\', o.id)">{{ o.nome }}</button></div>' } }));

(globalThis as unknown as { route: unknown }).route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}?${JSON.stringify(parametri ?? {})}`;

const PianiRateShow = (await import('@/pages/gestionale/pianiRate/PianiRateShow.vue')).default;

let pagina: VueWrapper | null = null;

async function monta(piano: Record<string, unknown>, emessa = false) {
    pagina = mount(PianiRateShow, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never, esercizio: { id: 1, nome: 'Esercizio 2026' } as never,
            pianoRate: { id: 5, nome: 'Rate ordinarie 2026', stato: 'approvato', tipo: 'ordinario', numero_rate: 1, totale_spese: 120000, totale_entrate: 0, totale_da_ripartire: 120000,
                budget_movements: [], capitoli: [], ...piano },
            quotePerAnagrafica: [], quotePerImmobile: [], ratePure: [{ id: 9, numero_rata: 1, is_emessa: emessa, is_published: false, totale_rata: 1200 }], needsMigration: false,
            sources: [], destinations: [], copertura: null, fermo_del_piano: null, cambio_esercizio: null, piano_dell_anno_fermo: null,
        },
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, VueDatePicker: true, PianoRateSpaccatoSheet: true, ModalSpostaSpesa: true, BudgetHistoryPopover: true, DestinatariWarning: true, DestinatariWarningDefunto: true, ScopertoWarning: true, Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' } },
            mocks: { route: (n: string, p?: Record<string, unknown>) => `/${n}?${JSON.stringify(p ?? {})}` } },
    });
    await flushPromises();
}

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    put.mockClear();
    post.mockClear();
    pag.props.flash = {};
    document.body.innerHTML = '';
});


const FRASE = 'Piano rate ricalcolato con successo! La voce «Giardino» non è più nel piano: le sue rate non la chiedevano. Se nessun altro piano la chiede, mettila a rate con un piano «Dalle voci del preventivo».';

describe('la finestra dopo «Ricalcola»', () => {
    const dopoIlRicalcolo = async (flash: Record<string, unknown>) => {
        await monta({ stato: 'bozza', tipo: 'straordinario' });
        (pagina!.vm as unknown as { executeRecalculate: () => void }).executeRecalculate();
        // Come fa Inertia: prima i dati della risposta, poi `onSuccess`.
        pag.props.flash = flash;
        (post.mock.calls[0][2] as { onSuccess: (p: unknown) => void }).onSuccess(pag);
        await flushPromises();
        return document.body.textContent ?? '';
    };

    test('dice la voce tolta dal piano', async () => {
        const testo = await dopoIlRicalcolo({ message: { type: 'success', message: FRASE } });
        expect(testo).toContain('Operazione Completata');
        expect(testo).toContain('La voce «Giardino» non è più nel piano');
    });

    test('senza un messaggio del server resta la frase breve', async () => {
        expect(await dopoIlRicalcolo({})).toContain('Il piano rate è stato aggiornato.');
    });
});
