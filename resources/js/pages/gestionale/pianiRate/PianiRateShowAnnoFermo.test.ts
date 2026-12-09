// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il piano di un anno che non è in corso (decisione 1117) nella sua pagina: le schede in testa non suggeriscono «Ricalcola» e l'approvazione, e
 * l'interruttore dello stato è fermo e dice perché con la frase dell'anno (la (l) e la (n) della prova insieme della 1.13.0-beta.2).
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
const PageHeaderGuide = (await import('@/components/PageHeaderGuide.vue')).default;

let pagina: VueWrapper | null = null;

const FRASE = 'Il piano è dell\'esercizio «Esercizio 2025», terminato: si incassa e si emette, ma non si cambia.';

async function monta(annoFermo: string | null) {
    const capitolo = { id: 7, nome: 'Spese generali', importo: 120000, importo_originale: 120000, is_parent: false, tipo: 'spesa' };
    pagina = mount(PianiRateShow, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never, esercizio: { id: 1, nome: 'Esercizio 2025' } as never,
            pianoRate: { id: 5, nome: 'Rate ordinarie 2025', stato: 'approvato', tipo: 'ordinario', numero_rate: 12, totale_spese: 120000, totale_entrate: 0, totale_da_ripartire: 120000,
                budget_movements: [], capitoli: [{ is_frazionato: false, note: null, figli_names: '', ...capitolo }] },
            quotePerAnagrafica: [], quotePerImmobile: [], ratePure: [], needsMigration: false, sources: [], destinations: [], copertura: null,
            fermo_del_piano: annoFermo ? { ragioni: [annoFermo.slice('Il piano '.length, -1)], passaggi: [], rimedi: [] } : null,
            cambio_esercizio: null, piano_dell_anno_fermo: annoFermo,
        },
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, VueDatePicker: true, PianoRateSpaccatoSheet: true, ModalSpostaSpesa: true, BudgetHistoryPopover: true, DestinatariWarning: true, DestinatariWarningDefunto: true, ScopertoWarning: true, Head: { template: '<span />' }, Link: { template: '<a><slot /></a>' } },
            mocks: { route: (n: string, p?: Record<string, unknown>) => `/${n}?${JSON.stringify(p ?? {})}` } },
    });
    await flushPromises();
}

const schede = () => (pagina!.findComponent(PageHeaderGuide).props('guides') as Array<{ title: string; description: string }>);
const interruttore = () => document.body.querySelector('button[role="switch"]') as HTMLButtonElement;

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

describe('il piano di un anno terminato nella sua pagina', () => {
    test('le schede dicono l\'anno e che cosa resta, senza «Ricalcola» né l\'approvazione da fare; l\'interruttore è fermo', async () => {
        await monta(FRASE);
        expect(schede().map((g) => g.title)).toEqual(['Il suo anno', 'Che cosa resta', 'Stato Incassi']);
        expect(schede()[0].description).toBe(FRASE);
        expect(schede()[1].description).toContain('Gli incassi, le emissioni delle rate, i solleciti e gli accordi di rientro');
        expect(schede().map((g) => g.description).join(' ')).not.toContain('usa la funzione');
        expect(interruttore().disabled).toBe(true);
    });

    test('controprova: nell\'anno in corso le schede di sempre e l\'interruttore che si usa', async () => {
        await monta(null);
        expect(schede().map((g) => g.title)).toEqual(['Verifica Dati', 'Approvazione', 'Stato Incassi']);
        expect(interruttore().disabled).toBe(false);
    });
});
