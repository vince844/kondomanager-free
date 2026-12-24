// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il badge della scheda di una voce di spesa scritta con il meno, fra le voci non coperte del cruscotto.
 *
 * La voce non è uno sforo: è un importo scritto con il meno da una versione vecchia, che il calcolo delle quote addebita in positivo e che la creazione
 * del piano non propone. La scheda porta il badge «Importo negativo», lo stesso nome del badge del selettore della creazione.
 *
 * E il badge delle altre: «Sforo aperto» solo se la spesa ha superato il preventivo. Una voce che nessun piano rate chiede ancora («Assicurazione», € 900,00 a
 * gennaio, senza una spesa) è «Senza piano rate», con «Crea il piano rate»; se un piano ne chiede una parte, «In parte senza piano rate».
 *
 * La pagina riceve la voce fra le voci scoperte con `spesa_negativa: true` e `nota`: qui sono scritti a mano, e `Beta53SpesaNegativaCopertureTest`
 * (T297.10-bis) e `Beta53SpesaNegativaCasiInPiuTest` (T297.22) provano che il server li manda così.
 *
 * Si monta la pagina vera, come in `DashboardSpesaNegativa.test.ts` (cornice, guida, widget e suggerimenti sostituiti); la finestra si apre con
 * «Analizza voci».
 *
 * Cosa NON copre: la nota e il collegamento a «Gestisci sforo» (`DashboardSpesaNegativa.test.ts`); il colore del badge; i badge delle strategie
 * «Fondo riserva», «A consuntivo» e «Rata integrativa», che vengono prima nella catena e non cambiano; la larghezza a 375 px.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    InfiniteScroll: { template: '<div><slot /></div>' },
    router: { post: vi.fn(), get: vi.fn(), patch: vi.fn(), reload: vi.fn(), on: () => () => undefined },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;
(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Dashboard = (await import('@/pages/gestionale/dashboard/Dashboard.vue')).default;

const NOTA = 'La voce di spesa «Rimborso vecchio» ha un importo negativo (meno € 300,00) ed è nel piano «Ordinario 2026», che la addebita in positivo: la pagina del piano dice che cosa fare.';

// Le voci scoperte come le manda il cruscotto (T297.22): la spesa negativa in un piano, scoperta per € 60,00, e una voce scoperta di sempre.
const orfani = [
    { id: 1, nome: 'Spese generali', importo: 120000, gestione: 'Gestione ordinaria', gestione_id: 2, is_sforo: false, strategia: 'nessuna', spesa_negativa: false },
    { id: 3, nome: 'Rimborso vecchio', importo: 6000, gestione: 'Gestione ordinaria', gestione_id: 2, is_sforo: false, strategia: 'nessuna', spesa_negativa: true, nota: NOTA },
    { id: 4, nome: 'Assicurazione', importo: 40000, gestione: 'Gestione ordinaria', gestione_id: 2, is_sforo: false, in_parte: true, strategia: 'nessuna', spesa_negativa: false },
    { id: 5, nome: 'Ascensore', importo: 17000, gestione: 'Gestione ordinaria', gestione_id: 2, is_sforo: true, in_parte: true, strategia: 'nessuna', spesa_negativa: false },
];

let pagina: VueWrapper | null = null;

const normalizza = (t: string | null | undefined) => (t ?? '').replace(/ /g, ' ').replace(/\s+/g, ' ').trim();

async function monta() {
    pagina = mount(Dashboard, {
        attachTo: document.body,
        props: {
            condominio: { id: 1, nome: 'Condominio Demo' } as never, condomini: [], esercizio: { id: 1, nome: '2026' } as never, esercizi: [],
            copertura: { spese: 150000, entrate: 24000, da_ripartire: 126000, pianificato: 0, virtuale: 0, addebiti_personali: 0, uscite_totali: 0, delta: 126000, scoperto: 126000,
                percentuale: 0, is_completo: false, has_sforo: false, orfani, scoperto_count: 2 } as never,
            pianiDisallineati: [], fattureScoperte: [], inboxTasks: { total: 0, data: [] }, widgets: {},
        },
        global: {
            stubs: {
                GestionaleLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: true, TreasuryGuardianWidget: true, ControlliPostImportWidget: true, CreditiDaCompensareWidget: true,
                TooltipProvider: { template: '<div><slot /></div>' }, Tooltip: { template: '<div><slot /></div>' }, TooltipTrigger: { template: '<div><slot /></div>' }, TooltipContent: { template: '<div><slot /></div>' },
                Head: { template: '<span />' }, Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
            },
            mocks: { route: (n: string) => `/${n}` },
        },
    });
    await flushPromises();
    const analizza = [...document.body.querySelectorAll('button')].find((b) => normalizza(b.textContent).startsWith('Analizza voci')) as HTMLButtonElement | undefined;
    expect(analizza, 'il pulsante «Analizza voci» non c\'è').toBeDefined();
    analizza!.click();
    await flushPromises();
}

/** I badge della scheda di una voce: i testi delle etichette accanto al nome della gestione. */
function badge(nome: string): string[] {
    const titolo = [...document.body.querySelectorAll('div.text-sm.font-bold')].find((d) => normalizza(d.textContent) === nome) as HTMLElement | undefined;
    expect(titolo, `la scheda di «${nome}» non c'è`).toBeDefined();
    const riga = titolo!.nextElementSibling as HTMLElement;

    return [...riga.querySelectorAll('span.rounded')].map((s) => normalizza(s.textContent));
}

/** La scheda di una voce, per il testo e il collegamento. */
function scheda(nome: string): HTMLElement {
    return [...document.body.querySelectorAll('div.text-sm.font-bold')].find((d) => normalizza(d.textContent) === nome)!.closest('div.rounded-xl') as HTMLElement;
}

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

describe('il badge della voce di spesa negativa fra le voci non coperte', () => {
    test('la scheda della spesa negativa ha il badge «Importo negativo», non «Sforo aperto»', async () => {
        await monta();

        expect(badge('Rimborso vecchio')).toEqual(['Importo negativo']);
    });

    test('una voce che nessun piano rate chiede è «Senza piano rate», non «Sforo aperto», e porta a «Crea il piano rate»', async () => {
        await monta();

        expect(badge('Spese generali')).toEqual(['Senza piano rate']);
        const s = scheda('Spese generali');
        expect(normalizza(s.textContent)).toContain('Nessun piano rate chiede questa voce del preventivo.');
        expect(normalizza(s.textContent)).not.toContain('sforo');
        const link = s.querySelector('a')!;
        expect(normalizza(link.textContent)).toBe('Crea il piano rate');
        // Senza `origine=dashboard`: con quello la creazione direbbe «la voce sforata» e «Rata integrativa».
        expect(link.getAttribute('href')).toContain('piani-rate/create?tipo=ordinario&gestione_id=2&conto_id=1');
    });

    test('se un piano rate ne chiede una parte lo dice', async () => {
        await monta();

        expect(badge('Assicurazione')).toEqual(['In parte senza piano rate']);
        expect(normalizza(scheda('Assicurazione').textContent)).toContain("I piani rate chiedono solo una parte di questa voce del preventivo: qui c'è la cifra che manca.");
    });

    test('controprova — la spesa oltre il preventivo resta «Sforo aperto», con «Gestisci sforo»', async () => {
        await monta();

        expect(badge('Ascensore')).toEqual(['Sforo aperto']);
        const link = scheda('Ascensore').querySelector('a')!;
        expect(normalizza(link.textContent)).toBe('Gestisci sforo');
        expect(link.getAttribute('href')).toContain('piani-rate/create?tipo=ordinario&origine=dashboard&gestione_id=2&conto_id=5');
    });
});
