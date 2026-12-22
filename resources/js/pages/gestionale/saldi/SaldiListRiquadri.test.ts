// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I due riquadri in testa alla pagina dei saldi iniziali.
 *
 * Quello ambra, «Rendi incassabili questi saldi», conta anche i saldi di altri esercizi della gestione, perché la generazione li prende, e li dice a parte.
 * Quello grigio nomina i saldi col lucchetto che nessun piano rate tiene, con le unità da cui riaprirli: l'unità si sceglie col suo nome. Le cifre
 * vengono dal server (`PianoDiSoliSaldiTest`), le parole dalla bozza.
 *
 * Cosa resta scoperto: il server, il tema scuro, la prova a video.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { post: vi.fn(), put: vi.fn(), delete: vi.fn(), reload: vi.fn(), patch: vi.fn(), get: vi.fn() },
    usePage: () => ({ props: { flash: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({ generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasPermission: () => true, hasRole: () => true }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

(globalThis as unknown as { ResizeObserver: unknown }).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const SaldiList = (await import('@/pages/gestionale/saldi/SaldiList.vue')).default;

const IMMOBILI = [
    { id: 5, nome: 'Scala A – Int. 1', interno: '1', saldi: [], anagrafiche: [] },
    { id: 6, nome: 'Scala A – Int. 2', interno: '2', saldi: [], anagrafiche: [] },
];
const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' }, StrutturaLayout: { template: '<div><slot /></div>' }, PageHeaderGuide: { template: '<div />' },
    SaldiGuide: true, DichiaraOrigineDialog: true, Head: { template: '<span />' },
    SaldiDetailPanel: { name: 'SaldiDetailPanel', props: ['immobile'], template: '<div data-testid="pannello">{{ immobile.nome }}</div>' },
};

let pagina: VueWrapper | null = null;

afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

async function monta(extra: Record<string, unknown>) {
    pagina = mount(SaldiList, {
        attachTo: document.body,
        props: { condominio: { id: 28, nome: 'Via dei Tigli 4' } as never, condomini: [], esercizio: { id: 41, nome: '2026' }, immobili: IMMOBILI as never, gestioni: [], saldi_incassabili: [], ...extra },
        global: { stubs, mocks: { route: (n: string) => `/${n}` } },
    });
    await flushPromises();
}

const normalizza = (t: string | null | undefined) => (t ?? '').replace(/ /g, ' ').replace(/\s+/g, ' ').trim();
const uno = (testid: string) => document.body.querySelector(`[data-testid="${testid}"]`) as HTMLElement | null;

describe('il riquadro dei saldi da incassare e gli altri esercizi', () => {
    const incassabili = [{ gestione_id: 52, gestione: 'Gestione ordinaria 2026', numero: 3, totale: 126000,
        altri_esercizi: [{ esercizio: 'Esercizio 2027', numero: 1, totale: 5000 }] }];

    test('dice quanto dei saldi non è dell\'esercizio della pagina', async () => {
        await monta({ saldi_incassabili: incassabili });

        const t = normalizza(uno('saldi-incassabili')!.textContent);
        expect(t).toContain('3 saldi non sono ancora in un piano rate: € 1.260,00 da incassare. Un saldo si incassa solo dentro una rata.');
        expect(t).toContain('di cui 1 saldo, € 50,00, dell\'esercizio 2027: nella creazione del piano è a parte, e il piano lo prende se resta spuntato.');
    });

    test('al plurale, un esercizio per riga', async () => {
        await monta({ saldi_incassabili: [{ ...incassabili[0], altri_esercizi: [
            { esercizio: 'Esercizio 2025', numero: 2, totale: 7550 },
            { esercizio: 'Gestione 2027', numero: 1, totale: -1200 },
        ] }] });

        const righe = [...document.body.querySelectorAll('[data-testid="saldi-di-altri-esercizi"]')].map((r) => normalizza(r.textContent));
        expect(righe).toEqual([
            'di cui 2 saldi, € 75,50, dell\'esercizio 2025: nella creazione del piano sono a parte, e il piano li prende se restano spuntati.',
            'di cui 1 saldo, € 12,00 a credito, dell\'esercizio Gestione 2027: nella creazione del piano è a parte, e il piano lo prende se resta spuntato.',
        ]);
    });

    test('controprova — senza saldi di altri esercizi la riga non c\'è', async () => {
        await monta({ saldi_incassabili: [{ gestione_id: 52, gestione: 'Gestione ordinaria 2026', numero: 3, totale: 126000 }] });

        expect(uno('saldi-di-altri-esercizi')).toBeNull();
    });
});

describe('i saldi fuori da un piano: debiti e crediti separati (Coda 1045)', () => {
    const libero = { gestione_id: 52, gestione: 'Gestione ordinaria 2027', numero: 10, totale: 163000 };

    test('debiti e crediti: i debiti da incassare, i crediti li scala la prima rata, con il pulsante', async () => {
        await monta({ saldi_incassabili: [libero], saldi_incassabili_per_segno: [{ gestione_id: 52, numero_debiti: 8, totale_debiti: 194000, numero_crediti: 2, totale_crediti: 31000 }] });
        const t = normalizza(uno('saldi-incassabili')!.textContent);
        expect(t).toContain('8 saldi non sono ancora in un piano rate: € 1.940,00 da incassare. Altri 2 sono a credito, € 310,00: li scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti. Un saldo si incassa solo dentro una rata.');
        expect(t).toContain('Rendi incassabili questi saldi');
    });

    test('solo crediti: niente «da incassare», niente pulsante, mai un meno', async () => {
        await monta({ saldi_incassabili: [{ ...libero, numero: 2, totale: -31000 }], saldi_incassabili_per_segno: [{ gestione_id: 52, numero_debiti: 0, totale_debiti: 0, numero_crediti: 2, totale_crediti: 31000 }] });
        const t = normalizza(uno('saldi-incassabili')!.textContent);
        expect(t).toContain('2 saldi a credito non sono ancora in un piano rate: € 310,00. Li scala il piano della gestione che applica i saldi, quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti.');
        // Coda 1177: il credito lo mette dove dice la scelta del piano che lo prende, non sempre nella prima rata.
        expect(t).not.toContain('prima rata');
        expect(t).not.toContain('da incassare');
        expect(t).not.toContain('Rendi incassabili');
        expect(t).not.toContain('-');
    });
});

describe('i saldi col lucchetto che nessun piano rate tiene', () => {
    const chiuso = [{ gestione_id: 52, gestione: 'Gestione ordinaria 2026', numero: 1, totale: 3451, unita: [{ immobile_id: 5, nome: 'Scala A – Int. 1' }] }];

    test('il riquadro li nomina con le parole della bozza', async () => {
        await monta({ saldi_col_lucchetto_senza_piano: chiuso });

        const t = normalizza(uno('saldi-col-lucchetto')!.textContent);
        expect(t).toContain('Saldi iniziali · Gestione ordinaria 2026: 1 saldo col lucchetto, € 34,51, che nessun piano rate tiene');
        expect(t).toContain('Nessuna rata lo chiede. Si riapre dall\'unità, dal lucchetto: Scala A – Int. 1');
    });

    test('il clic sul nome dell\'unità apre il suo pannello', async () => {
        await monta({ saldi_col_lucchetto_senza_piano: chiuso });
        expect(uno('pannello')).toBeNull();

        (uno('saldi-col-lucchetto')!.querySelector('button') as HTMLButtonElement).click();
        await flushPromises();

        expect(normalizza(uno('pannello')!.textContent)).toBe('Scala A – Int. 1');
    });

    test('più saldi su due unità, al plurale; un credito si dice a credito e non si «chiede»', async () => {
        // Con due gestioni le righe stanno nel cassetto (Coda 1104): le frasi di ogni gestione sono le stesse.
        await monta({ saldi_col_lucchetto_senza_piano: [
            { gestione_id: 52, gestione: 'Gestione ordinaria 2026', numero: 2, totale: 5000, unita: [{ immobile_id: 5, nome: 'Scala A – Int. 1' }, { immobile_id: 6, nome: 'Scala A – Int. 2' }] },
            { gestione_id: 53, gestione: 'Straordinaria tetto', numero: 1, totale: -1200, unita: [{ immobile_id: 6, nome: 'Scala A – Int. 2' }] },
        ] });
        (uno('apri-cassetto-saldi') as HTMLButtonElement).click();
        await flushPromises();

        const riquadri = [...document.body.querySelectorAll('[data-testid="cassetto-gestione-col-lucchetto"]')].map((r) => normalizza(r.textContent));
        expect(riquadri[0]).toContain('2 saldi col lucchetto, € 50,00, che nessun piano rate tiene');
        expect(riquadri[0]).toContain('Nessuna rata li chiede. Si riaprono dalle unità, dal lucchetto: Scala A – Int. 1, Scala A – Int. 2');
        expect(riquadri[1]).toContain('1 saldo col lucchetto, € 12,00 a credito, che nessun piano rate tiene');
        expect(riquadri[1]).toContain('Nessuna rata lo scala. Si riapre dall\'unità, dal lucchetto: Scala A – Int. 2');
    });

    test('controprova — senza saldi col lucchetto il riquadro non c\'è', async () => {
        await monta({ saldi_col_lucchetto_senza_piano: [] });

        expect(uno('saldi-col-lucchetto')).toBeNull();
    });
});

describe('la guida dei saldi', () => {
    async function guida() {
        const SaldiGuide = (await import('@/components/guides/SaldiGuide.vue')).default;
        const conSlot = { template: '<div><slot /></div>' };
        pagina = mount(SaldiGuide, { attachTo: document.body, props: { open: true },
            global: { stubs: { Sheet: conSlot, SheetContent: conSlot, SheetHeader: conSlot, SheetTitle: conSlot, SheetDescription: conSlot } } });
        await flushPromises();

        return normalizza(document.body.textContent);
    }

    test('dice che la pagina conta i lucchetti senza piano, e quali sono', async () => {
        expect(await guida()).toContain('La pagina li conta sopra l\'elenco delle unità e dice quali sono.');
    });

    test('Coda 1104: dice che con più gestioni c\'è un riquadro solo e il cassetto', async () => {
        expect(await guida()).toContain('Con più gestioni: da due in su la pagina mostra un riquadro solo, che somma. Il suo pulsante apre il cassetto: una riga per gestione, con il suo «Rendi incassabili questi saldi» se ha un debito; i saldi col lucchetto a parte, in fondo.');
        expect(await guida()).toContain('Come si riaprono: il nome dell\'unità nel riquadro la apre, o nel cassetto con più gestioni; poi il lucchetto della riga.');
    });

    test('Coda 1177: dice dove va un credito fra i saldi liberi, con le due scelte, e non promette la prima rata', async () => {
        const t = await guida();
        expect(t).toContain('quelli a debito, da incassare, e quelli a credito. Il pulsante «Rendi incassabili questi saldi» c\'è solo se c\'è almeno un debito.');
        expect(normalizza(document.body.querySelector('[data-testid="guida-saldi-crediti"]')!.textContent)).toBe('I crediti: li scala il piano della gestione che applica i saldi, '
            + 'quando lo crei o al prossimo «Ricalcola», nelle rate che sceglie per i crediti (il menu «Crediti pregressi» nel nuovo piano rate, il «Metodo di distribuzione» in quello di «Rendi incassabili questi saldi»).');
        expect(t).not.toContain('che scala la prima rata');
    });

    test('dice che il totale conta anche gli altri esercizi della gestione', async () => {
        expect(await guida()).toContain('Altri esercizi: il totale conta anche i saldi di altri esercizi della gestione: la riga sotto li dice, o, con più gestioni, la riga nel cassetto. Nella creazione del piano sono a parte, e il piano li prende se restano spuntati.');
    });
});
