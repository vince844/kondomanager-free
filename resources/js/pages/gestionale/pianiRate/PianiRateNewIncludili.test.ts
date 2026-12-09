// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La riga «includili» nella creazione del piano (decisione 1106; 1.13.0-beta.2), nel caso della decisione: piano 2027 (id 27), la coppia
 * Ugo −€ 100,00 / Elsa +€ 100,00 del 2026 terminato (id 26), Rossi € 50,00 del 2027.
 *
 * - Scelta la gestione, la riga del 2026 c'è, con la frase del server, già spuntata: la card conta i tre saldi e il piano manda [26].
 * - Tolta la spunta, la card conta solo Rossi e il piano manda una scelta vuota: i saldi del 2026 restano liberi. Rimessa, tornano.
 * - Senza saldi di altri esercizi la riga non c'è, e il piano non manda il campo.
 *
 * Che cosa non copre: che cosa il server fa con la scelta (`tests/Feature/Gestionale/Beta2_113SaldiDellAnnoPrimaTest.php`) e l'esercizio di ogni saldo
 * nell'elenco del server (`tests/Feature/Gestionale/Beta2_113IncludiliNellaPaginaTest.php`).
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

const SALDI = [
    { id: 1, anagrafica_id: 11, tipo: 'nominale', soggetto_nome: 'Ugo', immobile_nome: 'Interno 4', ruolo: 'Proprietario', importo: -10000, is_debito: false, immobile_id: 4, esercizio_id: 26, riparto_previsto: null },
    { id: 2, anagrafica_id: 12, tipo: 'nominale', soggetto_nome: 'Elsa', immobile_nome: 'Interno 4', ruolo: 'Proprietario', importo: 10000, is_debito: true, immobile_id: 4, esercizio_id: 26, riparto_previsto: null },
    { id: 3, anagrafica_id: 13, tipo: 'nominale', soggetto_nome: 'Rossi', immobile_nome: 'Interno 5', ruolo: 'Proprietario', importo: 5000, is_debito: true, immobile_id: 5, esercizio_id: 27, riparto_previsto: null },
];
const DEL_2026 = { esercizio_id: 26, nome: 'Esercizio 2026', stato: 'terminato', debito: 10000, credito: 10000, righe: 2,
    frase: '€ 100,00 a debito e € 100,00 a credito di saldi dell\'«Esercizio 2026», terminato: includili nel piano' };

const axios = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('axios', () => ({ default: axios }));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: (_u: string, _d: unknown, o: any) => o?.onSuccess?.({ props: { saldoInfo: { applicabile: true } } }), post: vi.fn(), reload: vi.fn(), flushAll: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const PianiRateNew = (await import('@/pages/gestionale/pianiRate/PianiRateNew.vue')).default;

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div><slot /></div>' }, PianoRateGuide: true, ScopertoWarning: true,
    DestinatariWarning: true, MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' }, Head: { template: '<span />' },
};
const ORDINARIA = { id: 52, nome: 'Ordinaria', tipo: 'ordinaria', data_inizio: '2027-01-01' };

let pagina: VueWrapper | null = null;

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

async function apri(altri: unknown[]) {
    axios.get.mockImplementation(async (url: string) => ({ data: url.includes('fetch-saldi-analitici') ? SALDI.map((s) => ({ ...s })) : [] }));
    pagina = mount(PianiRateNew, {
        attachTo: document.body,
        props: {
            condominio: { id: 28, nome: 'Via dei Tigli 4' } as never, esercizio: { id: 27, nome: 'Esercizio 2027', stato: 'aperto' } as never, gestioni: [ORDINARIA] as never,
            saldoInfo: { saldo: 5000, applicabile: true, motivo: '', has_movimenti: true, altri_esercizi: altri as never }, anagraficheDisponibili: [], hasPianoEsistente: false,
        },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    (pagina.vm as any).form.gestione_id = 52;
    await flushPromises();
}

/** Che cosa il piano manderebbe in `esercizi_dei_saldi`: la funzione di `transform` applicata, senza inviare. */
function campoMandato(): unknown {
    const vm = pagina!.vm as any;
    let trasforma: ((d: Record<string, unknown>) => Record<string, unknown>) | null = null;
    vm.form.transform = (f: typeof trasforma) => { trasforma = f; return { post: vi.fn() }; };
    vm.submit();
    const dati = trasforma!({});

    return 'esercizi_dei_saldi' in dati ? dati.esercizi_dei_saldi : 'assente';
}

const idDellaCard = () => ((pagina!.vm as any).saldiDettaglio as { id: number }[]).map((s) => s.id);

describe('la riga «includili»', () => {
    test('scelta la gestione: la riga del 2026, con la frase del server, spuntata; la card conta i tre saldi e il piano manda il 2026', async () => {
        await apri([DEL_2026]);
        const riga = document.body.querySelector('[data-testid="includili-26"]')!;

        expect(riga.textContent!.replace(/\s+/g, ' ').trim()).toBe(DEL_2026.frase);
        expect(riga.querySelector('[role="checkbox"]')!.getAttribute('aria-checked')).toBe('true');
        expect(idDellaCard()).toEqual([1, 2, 3]);
        expect(campoMandato()).toEqual([26]);
    });

    test('tolta la spunta: la card conta solo Rossi e il piano manda una scelta vuota; rimessa, i saldi tornano', async () => {
        await apri([DEL_2026]);
        (document.body.querySelector('[data-testid="includili-26"] [role="checkbox"]') as HTMLElement).click();
        await flushPromises();

        expect(document.body.querySelector('[data-testid="includili-26"] [role="checkbox"]')!.getAttribute('aria-checked')).toBe('false');
        expect(idDellaCard()).toEqual([3]);
        expect(campoMandato()).toEqual([]);

        (document.body.querySelector('[data-testid="includili-26"] [role="checkbox"]') as HTMLElement).click();
        await flushPromises();
        expect(idDellaCard()).toEqual([1, 2, 3]);
    });

    test('senza saldi di altri esercizi la riga non c\'è, e il campo non si manda', async () => {
        await apri([]);

        expect(document.body.querySelector('[data-testid="saldi-altri-esercizi"]')).toBeNull();
        expect(campoMandato()).toBeNull();
    });
});
