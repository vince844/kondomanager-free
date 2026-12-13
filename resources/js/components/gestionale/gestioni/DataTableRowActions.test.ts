// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Aggancia al 2027» nel menu di una gestione (decisione 1161): dall'elenco delle gestioni di un esercizio che non è in corso, per le gestioni che l'in
 * corso non ha. La conferma dice che cosa farà, e il clic chiama la rotta dell'aggancio.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';

const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/vue3', () => ({ Link: { props: ['href'], template: '<a :href="href"><slot /></a>' }, router: { post, delete: vi.fn() } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
const route = (nome: string, p: Record<string, number>) => `/${nome}/${p.condominio}/${p.esercizio}/${p.gestione}`;
// Il componente chiama `route()` dallo script, come nell'app (Ziggy globale).
vi.stubGlobal('route', route);

const Azioni = (await import('./DataTableRowActions.vue')).default;

const slot = { template: '<div><slot /></div>' };
const voce = { emits: ['click'], template: '<div v-bind="$attrs" @click="$emit(\'click\')"><slot /></div>' };
const conferma = { props: ['modelValue', 'title', 'description', 'confirmText', 'loading'], emits: ['confirm', 'update:modelValue'],
    template: '<div v-if="modelValue" data-testid="conferma"><h2>{{ title }}</h2><p>{{ description }}</p><button data-testid="conferma-si" @click="$emit(\'confirm\')">{{ confirmText }}</button></div>' };
const aggancio = { esercizio_id: 12, nome: 'Esercizio 2027', al: 'al 2027', nel: 'nel 2027', inizio: '2027-01-01', fine: '2027-12-31', gia: [1] };

function monta(gestione: { id: number; nome: string; tipo?: string; data_fine?: string; data_inizio?: string }, conAggancio: typeof aggancio | null = aggancio, stato = 'terminato') {
    return mount(Azioni, {
        props: { gestione: gestione as any, esercizio: { id: 7, nome: 'Esercizio 2026', stato } as any, condominio: { id: 3 } as any, aggancio: conAggancio },
        global: { mocks: { route }, stubs: { DropdownMenu: slot, DropdownMenuTrigger: slot, DropdownMenuContent: slot, DropdownMenuItem: voce, DropdownMenuLabel: slot,
            ConfirmDialog: conferma } },
    });
}

afterEach(() => {
    post.mockReset();
    vi.useRealTimers();
});

describe('«Aggancia al 2027» nel menu di una gestione (1161)', () => {
    test('c\'è per una gestione che il 2027 non ha; la conferma dice che cosa farà, e il clic chiama la rotta dell\'aggancio', async () => {
        vi.useFakeTimers();
        const w = monta({ id: 2, nome: 'Rifacimento facciata' });
        expect(w.get('[data-test="aggancia"]').text()).toBe('Aggancia al 2027');

        await w.get('[data-test="aggancia"]').trigger('click');
        vi.runAllTimers();
        await nextTick();
        expect(w.get('[data-testid="conferma"] h2').text()).toBe('Agganciare «Rifacimento facciata» al 2027?');
        expect(w.get('[data-testid="conferma"] p').text()).toBe('La gestione entra anche nel 2027, in corso, e lì si crea il suo piano rate. '
            + 'Qui nome e date non cambiano.');
        expect(w.get('[data-testid="conferma-si"]').text()).toBe('Aggancia al 2027');

        await w.get('[data-testid="conferma-si"]').trigger('click');
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/gestionale.esercizi.gestioni.aggancio/3/7/2');
        // La pagina si rimonta (B1): il filtro e la pagina del 2026 non restano nel 2027.
        expect(post.mock.calls[0][2]).toMatchObject({ preserveState: false });
        w.unmount();
    });

    test('non c\'è per una gestione che il 2027 ha già, né dalla pagina dell\'in corso (senza `aggancio`)', () => {
        const gia = monta({ id: 1, nome: 'Ordinaria' });
        expect(gia.find('[data-test="aggancia"]').exists()).toBe(false);
        gia.unmount();
        const inCorso = monta({ id: 2, nome: 'Rifacimento facciata' }, null);
        expect(inCorso.find('[data-test="aggancia"]').exists()).toBe(false);
        expect(inCorso.text()).toContain('Modifica');
        inCorso.unmount();
    });
});

describe('«Aggancia al 2027» di una straordinaria già finita (Coda 968)', () => {
    const apri = async (gestione: { id: number; nome: string; tipo: string; data_fine: string; data_inizio?: string }) => {
        vi.useFakeTimers();
        const w = monta(gestione);
        await w.get('[data-test="aggancia"]').trigger('click');
        vi.runAllTimers();
        await nextTick();

        return w;
    };

    test('la conferma dice, prima del clic, che non ha un periodo nel 2027 e quando è finita', async () => {
        const w = await apri({ id: 2, nome: 'Sostituzione ascensore', tipo: 'straordinaria', data_fine: '2026-06-30T00:00:00.000000Z' });
        expect(w.get('[data-testid="conferma"] p').text()).toBe('La gestione entra anche nel 2027, in corso, senza un periodo: è finita il 30/06/2026. '
            + 'Il suo piano rate del 2027 si crea da «Piani rate». Qui nome e date non cambiano.');
        w.unmount();
    });

    test('una straordinaria che comincia dopo la fine del 2027 dice «comincia il …», come il messaggio del server (B5)', async () => {
        const w = await apri({ id: 2, nome: 'Cantiere 2028', tipo: 'straordinaria', data_inizio: '2028-03-01', data_fine: '2028-12-31' } as never);
        expect(w.get('[data-testid="conferma"] p').text()).toBe('La gestione entra anche nel 2027, in corso, senza un periodo: comincia il 01/03/2028. '
            + 'Il suo piano rate del 2027 si crea da «Piani rate». Qui nome e date non cambiano.');
        w.unmount();
    });

    test('una straordinaria che finisce dentro il 2027, e un\'ordinaria, hanno la frase di sempre', async () => {
        const dentro = await apri({ id: 2, nome: 'Rifacimento facciata', tipo: 'straordinaria', data_fine: '2027-06-30' });
        expect(dentro.get('[data-testid="conferma"] p').text()).toBe('La gestione entra anche nel 2027, in corso, e lì si crea il suo piano rate. Qui nome e date non cambiano.');
        dentro.unmount();
        // Un'ordinaria entra con la frase di sempre, qualunque sia la sua fine: il periodo lo dice il messaggio dopo il clic.
        const ordinaria = await apri({ id: 3, nome: 'Riscaldamento', tipo: 'ordinaria', data_fine: '2026-12-31' });
        expect(ordinaria.get('[data-testid="conferma"] p').text()).toContain('e lì si crea il suo piano rate');
        ordinaria.unmount();
    });
});


describe('le gestioni di un esercizio fermo (1235 (1), 1240)', () => {
    test('dal 2026 bloccato o approvato «Modifica» ed «Elimina» non ci sono e «Aggancia al 2027» resta; dal terminato ci sono', () => {
        for (const stato of ['bloccato', 'approvato']) {
            const w = monta({ id: 2, nome: 'Rifacimento facciata' }, aggancio, stato);
            expect(w.find('[data-test="modifica"]').exists()).toBe(false);
            expect(w.find('[data-test="elimina"]').exists()).toBe(false);
            expect(w.find('[data-test="aggancia"]').exists()).toBe(true);
            w.unmount();
        }
        const terminato = monta({ id: 2, nome: 'Rifacimento facciata' });
        expect(terminato.find('[data-test="modifica"]').exists()).toBe(true);
        expect(terminato.find('[data-test="elimina"]').exists()).toBe(true);
        terminato.unmount();
    });

    test('dal 2026 bloccato una gestione che il 2027 ha già non ha azioni, e il menu non compare', () => {
        const w = monta({ id: 1, nome: 'Ordinaria' }, aggancio, 'bloccato');
        expect(w.find('[aria-label="Apri menu azioni"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Azioni');
        w.unmount();
        const terminato = monta({ id: 1, nome: 'Ordinaria' });
        expect(terminato.find('[aria-label="Apri menu azioni"]').exists()).toBe(true);
        terminato.unmount();
    });
});

describe('«Chiudi i lavori» e «Riapri i lavori» nel menu di una straordinaria (Coda 1037)', () => {
    const finestre = { FinestraChiudiILavori: { props: ['gestioneId', 'nome'], template: '<div data-testid="finestra-chiudi">{{ nome }}</div>' },
        FinestraRiapriILavori: { props: ['gestioneId', 'nome'], template: '<div data-testid="finestra-riapri">{{ nome }}</div>' } };
    const montaConLavori = (lavori: { in_corso: boolean; fine: string | null; si_riapre: boolean } | null, stato = 'in_corso') => mount(Azioni, {
        props: { gestione: { id: 2, nome: 'Facciata', tipo: 'straordinaria', lavori } as any, esercizio: { id: 7, nome: 'Esercizio 2026', stato } as any, condominio: { id: 3 } as any, aggancio: null },
        global: { mocks: { route }, stubs: { DropdownMenu: slot, DropdownMenuTrigger: slot, DropdownMenuContent: slot, DropdownMenuItem: voce, DropdownMenuLabel: slot,
            ConfirmDialog: conferma, ...finestre } },
    });

    test('in corso: «Chiudi i lavori», che apre la sua finestra; chiusi e riapribili: «Riapri i lavori»', async () => {
        vi.useFakeTimers();
        const w = montaConLavori({ in_corso: true, fine: null, si_riapre: false });
        expect(w.get('[data-test="chiudi-lavori"]').text()).toBe('Chiudi i lavori');
        expect(w.find('[data-test="riapri-lavori"]').exists()).toBe(false);
        expect(w.find('[data-testid="finestra-chiudi"]').exists()).toBe(false);
        await w.get('[data-test="chiudi-lavori"]').trigger('click');
        vi.runAllTimers();
        await nextTick();
        expect(w.get('[data-testid="finestra-chiudi"]').text()).toBe('Facciata');
        w.unmount();

        const chiusi = montaConLavori({ in_corso: false, fine: '2027-02-15', si_riapre: true });
        expect(chiusi.get('[data-test="riapri-lavori"]').text()).toBe('Riapri i lavori');
        expect(chiusi.find('[data-test="chiudi-lavori"]').exists()).toBe(false);
        await chiusi.get('[data-test="riapri-lavori"]').trigger('click');
        vi.runAllTimers();
        await nextTick();
        expect(chiusi.find('[data-testid="finestra-riapri"]').exists()).toBe(true);
        chiusi.unmount();
    });

    test('niente gesto per i lavori chiusi in un anno approvato, per un\'ordinaria, né dalla pagina di un esercizio fermo', () => {
        const fermi = montaConLavori({ in_corso: false, fine: '2026-11-30', si_riapre: false });
        expect(fermi.find('[data-test="riapri-lavori"]').exists()).toBe(false);
        fermi.unmount();
        const ordinaria = montaConLavori(null);
        expect(ordinaria.find('[data-test="chiudi-lavori"]').exists()).toBe(false);
        ordinaria.unmount();
        const approvato = montaConLavori({ in_corso: true, fine: null, si_riapre: false }, 'approvato');
        expect(approvato.find('[data-test="chiudi-lavori"]').exists()).toBe(false);
        approvato.unmount();
    });
});
