// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Riportare il piano in bozza chiede una conferma, che scrive il numero del verbale e la nota che si cancellano. Prima bastava un clic sull'interruttore.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const put = vi.fn();
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    router: { delete: vi.fn(), put: (...a: unknown[]) => put(...a), post: vi.fn(), get: vi.fn(), reload: vi.fn((o?: { onFinish?: () => void }) => o?.onFinish?.()) },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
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

const interruttore = () => document.body.querySelector('button[role="switch"]') as HTMLButtonElement;
const conferma = () => document.body.querySelector('[data-testid="conferma-bozza"]');
const pulsante = (azione: string) => document.body.querySelector(`[data-azione="${azione}"]`) as HTMLButtonElement;
const premi = async (b: HTMLButtonElement) => { b.click(); await flushPromises(); };

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    put.mockClear();
    document.body.innerHTML = '';
});

describe('riportare il piano in bozza', () => {
    test('la conferma scrive il verbale e la nota che si cancellano e la data che resta; «Riporta in bozza» lo manda', async () => {
        await monta({ numero_verbale: '3/2026', nota_approvazione: 'Seconda convocazione', data_delibera_assemblea: '2026-01-02' });
        await premi(interruttore());

        expect(put).not.toHaveBeenCalled();
        expect(document.body.textContent).toContain('Riportare il piano in bozza?');
        expect(conferma()!.textContent).toContain('Si tolgono dal piano, e restano nel registro delle modifiche:');
        expect(conferma()!.textContent).toContain('il numero del verbale: 3/2026');
        expect(conferma()!.textContent).toContain('la nota dell\'approvazione: Seconda convocazione');
        expect(conferma()!.textContent).toMatch(/La data della delibera, 02\/01\/2026, resta registrata/);

        await premi(pulsante('conferma'));
        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][1]).toEqual({ approvato: false });
    });

    test('«Annulla» non manda niente e il piano resta approvato', async () => {
        await monta({ numero_verbale: '3/2026' });
        await premi(interruttore());
        await premi(pulsante('annulla-conferma'));

        expect(put).not.toHaveBeenCalled();
        expect(interruttore().getAttribute('aria-checked')).toBe('true');
    });

    test('senza verbale né nota non dice che si cancella qualcosa', async () => {
        await monta({ numero_verbale: null, nota_approvazione: '' });
        await premi(interruttore());

        expect(conferma()!.textContent).not.toContain('Si tolgono dal piano');
        expect(conferma()!.textContent).toContain('I compiti «Emettere rata»');
        expect(conferma()!.textContent).not.toContain('La data della delibera');
    });

    test('con una rata emessa l\'interruttore è fermo; dalla bozza si apre l\'approvazione, senza questa conferma', async () => {
        await monta({ numero_verbale: '3/2026' }, true);
        expect(interruttore().disabled).toBe(true);
        pagina!.unmount();
        document.body.innerHTML = '';

        await monta({ stato: 'bozza' });
        await premi(interruttore());
        expect(conferma()).toBeNull();
        expect(document.body.textContent).toContain('Approvazione piano rate');
    });
});
