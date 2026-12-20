// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La segnalazione del bonifico da «La mia posizione», con la finestra vera.
 *
 * Qui niente è sostituito tranne il telaio, Chart.js (che nel documento di prova non disegna) e il router di Inertia: la
 * pagina, le righe delle rate e la finestra della rata
 * (`EventDetailsDialog.vue`, con il suo `Dialog` della libreria, che scrive nel documento) sono quelli veri. È la prova che
 * dalla riga di una rata si arriva alla stessa finestra del riquadro «Prossime scadenze in agenda», con gli stessi passi, e
 * che la segnalazione parte per la stessa rotta con l'id del promemoria:
 *
 *   router.post(route('user.eventi.report_payment', <id del promemoria>), {}, …)
 *   router.post(route('user.eventi.report_payment', <id del promemoria>), { intent_usa_credito: true, credito_richiesto: <centesimi> }, …)
 *
 * Le ultime prove sono guardie sui dati di prova (ogni promemoria si apre nella finestra di oggi): sono verdi anche prima
 * del codice del compito, e devono restarlo.
 *
 * Cosa resta scoperto: l'aspetto (i due temi, 1280 e 390 px), che si guarda a video; ciò che il server risponde, che ha i
 * suoi test (`tests/Feature/Eventi/AgendaEPagamentoRataTest.php`).
 *
 * Compito 1 del portale: la pagina sta nel telaio del portale, e dalla riga si apre la finestra con
 * `[data-azione="ho-fatto-il-bonifico"]` (dove il bonifico si può segnalare) o `[data-azione="dettaglio"]` (altrove).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { paginaDelCaso, tuttiIPromemoriaDiProva } from '@/lib/portale/casiDiProva';

const post = vi.fn();
const get = vi.fn();
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['utente'], permissions: [] } } } }),
    router: { post, get },
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({ default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' } }));
vi.mock('vue-chartjs', async () => {
    const { defineComponent, h } = await import('vue');
    const finto = defineComponent({ props: ['data', 'options'], setup: () => () => h('canvas') });

    return { Bar: finto, Line: finto };
});
// La rotta con il suo parametro: `/user.eventi.report_payment/990204`.
const rotta = (nome?: string, parametro?: unknown) =>
    nome === undefined ? { has: () => true, current: () => false } : parametro === undefined || typeof parametro === 'object' ? `/${nome}` : `/${nome}/${parametro}`;
(globalThis as Record<string, unknown>).route = rotta;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };

const Posizione = (await import('./Posizione.vue')).default;
const EventDetailsDialog = (await import('@/components/eventi/EventDetailsDialog.vue')).default;

let montato: VueWrapper | null = null;

const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 40));
    await flushPromises();
};
async function monta(caso: string) {
    montato = mount(Posizione, { props: paginaDelCaso(caso) as never, global: { mocks: { route: rotta } }, attachTo: document.body });
    await aspetta();

    return montato;
}
async function apri(rata: string) {
    const pulsante = document.body.querySelector(`[data-rata="${rata}"] [data-azione="ho-fatto-il-bonifico"], [data-rata="${rata}"] [data-azione="dettaglio"]`) as HTMLButtonElement | null;
    expect(pulsante, `la riga ${rata} non ha il pulsante che apre il promemoria`).not.toBeNull();
    pulsante!.click();
    await aspetta();
}

const SPAZIO_FISSO = String.fromCharCode(160);
const normalizza = (t: string | null | undefined) => (t ?? '').split(SPAZIO_FISSO).join(' ').replace(/\s+/g, ' ').trim();
const testo = () => normalizza(document.body.textContent);
const pulsanti = () => [...document.body.querySelectorAll('button')] as HTMLButtonElement[];
const pulsante = (frammento: string) => pulsanti().find((b) => normalizza(b.textContent).includes(frammento));
const pulsantiDiInvio = () => pulsanti().filter((b) => /Ho pagato|portale\.rate\.invia_di_nuovo|Sì, salda/.test(normalizza(b.textContent)));
const ultimaChiamata = () => post.mock.calls.at(-1) as [string, Record<string, unknown>, { onSuccess: () => void; onError: (errori: Record<string, string>) => void }];

beforeEach(() => {
    post.mockClear();
    get.mockClear();
});

afterEach(() => {
    montato?.unmount();
    montato = null;
    document.body.innerHTML = '';
});

describe('dalla riga di una rata alla finestra di oggi', () => {
    test('si apre la finestra della rata, con il titolo, la cifra e il pulsante di sempre', async () => {
        await monta('scaduto');
        expect(testo()).not.toContain('Scadenza rata 4 - Preventivo 2026/2027');

        await apri('4-21');

        expect(testo()).toContain('Scadenza rata 4 - Preventivo 2026/2027');
        expect(testo()).toMatch(/Totale da versare\s*€ 300,00/);
        expect(pulsante("Ho pagato l'intera rata tramite bonifico")!.disabled).toBe(false);
    });

    test('il pulsante della finestra manda la segnalazione alla rotta di oggi, con l\'id del promemoria', async () => {
        await monta('scaduto');
        await apri('4-21');

        pulsante("Ho pagato l'intera rata tramite bonifico")!.click();
        await flushPromises();

        expect(post).toHaveBeenCalledTimes(1);
        expect(ultimaChiamata()[0]).toBe('/user.eventi.report_payment/990204');
        expect(ultimaChiamata()[1]).toEqual({});
    });

    test('lo stesso da «Da pagare adesso» (tappa 14): la stessa finestra, la stessa rotta, lo stesso id', async () => {
        await monta('scaduto');
        const dalRiquadro = document.body.querySelector('[data-riquadro="da-pagare-adesso"] [data-da-pagare="rata-4"] [data-azione="ho-fatto-il-bonifico"]') as HTMLButtonElement | null;
        expect(dalRiquadro).not.toBeNull();

        dalRiquadro!.click();
        await aspetta();
        expect(testo()).toContain('Scadenza rata 4 - Preventivo 2026/2027');

        pulsante("Ho pagato l'intera rata tramite bonifico")!.click();
        await flushPromises();

        expect(post).toHaveBeenCalledTimes(1);
        expect(ultimaChiamata()[0]).toBe('/user.eventi.report_payment/990204');
    });

    test('riuscita la segnalazione, la finestra si chiude', async () => {
        await monta('scaduto');
        await apri('4-21');
        pulsante("Ho pagato l'intera rata tramite bonifico")!.click();
        await flushPromises();

        ultimaChiamata()[2].onSuccess();
        await aspetta();

        expect(pulsante("Ho pagato l'intera rata tramite bonifico")).toBeUndefined();
        expect(testo()).not.toContain('Totale da versare');
    });

    test('se il server rifiuta, il rifiuto si legge nella finestra, che resta aperta', async () => {
        const rifiuto = 'Su questa rata non resta niente da versare. Non devi fare altro.';
        await monta('scaduto');
        await apri('4-21');
        pulsante("Ho pagato l'intera rata tramite bonifico")!.click();
        await flushPromises();

        ultimaChiamata()[2].onError({ evento: rifiuto });
        await aspetta();

        expect(testo()).toContain(rifiuto);
        expect(pulsante("Ho pagato l'intera rata tramite bonifico")!.disabled).toBe(true);
    });

    test('con un credito a inizio gestione la finestra offre di usarlo, e manda quanto credito si chiede', async () => {
        await monta('in_regola');
        await apri('4-11');

        expect(testo()).toContain('Il tuo Salvadanaio');
        expect(testo()).toMatch(/Totale da versare\s*€ 245,00/);
        pulsante('Ho pagato la differenza')!.click();
        await flushPromises();

        expect(ultimaChiamata()[0]).toBe('/user.eventi.report_payment/990104');
        expect(ultimaChiamata()[1]).toEqual({ intent_usa_credito: true, credito_richiesto: 6000 });
    });

    test('la rata comune apre una sola finestra con il totale e il dettaglio per unità', async () => {
        await monta('in_regola');
        expect(document.body.querySelector('[data-rata="4-12"]')).toBeNull();
        await apri('4-11');

        expect(testo()).toContain('Int. 8 (Appartamento 8)');
        expect(testo()).toContain('Int. 12 (Box 12)');
        expect(testo()).toMatch(/Totale da versare\s*€ 245,00/);
    });
});

describe('la rata di Mario, con il promemoria salvato da una versione precedente', () => {
    test('dalla riga si apre la finestra di oggi, e la segnalazione parte con l\'id del promemoria', async () => {
        await monta('con_assemblea');
        await apri('o4-61');

        expect(testo()).toContain('Scadenza rata 4 - Preventivo 2026');
        expect(testo()).toMatch(/Totale da versare\s*€ 312,00/);
        pulsante("Ho pagato l'intera rata tramite bonifico")!.click();
        await flushPromises();

        expect(ultimaChiamata()[0]).toBe('/user.eventi.report_payment/990604');
        expect(ultimaChiamata()[1]).toEqual({});
    });

    test('una rata del tetto non ancora richiesta apre il suo dettaglio, senza un pulsante di invio', async () => {
        await monta('con_assemblea');
        await apri('t2-61');

        expect(testo()).toContain('Rata in attesa di emissione');
        expect(pulsantiDiInvio()).toHaveLength(0);
    });
});

describe('le rate che non si possono segnalare', () => {
    test('una rata non ancora richiesta: la finestra lo dice e non offre la segnalazione', async () => {
        await monta('scaduto');
        await apri('5-21');

        expect(testo()).toContain('Rata in attesa di emissione');
        expect(testo()).toContain('Pagamento non ancora attivo');
        expect(pulsantiDiInvio()).toHaveLength(0);
    });

    test('un bonifico già segnalato: la finestra dice che è in verifica, senza un pulsante di invio', async () => {
        await monta('scaduto');
        await apri('2-21');

        expect(testo()).toContain('Pagamento in verifica');
        expect(pulsantiDiInvio()).toHaveLength(0);
    });

    test('una segnalazione non accolta: la finestra dice il motivo e lascia segnalare di nuovo', async () => {
        await monta('scaduto');
        await apri('3-21');

        expect(testo()).toContain('portale.rate.segnalazione_da_rivedere');
        expect(testo()).toContain("Il bonifico non risulta sul conto del condominio: controlla l'IBAN e la data.");
        pulsante('portale.rate.invia_di_nuovo')!.click();
        await flushPromises();

        expect(ultimaChiamata()[0]).toBe('/user.eventi.report_payment/990203');
    });

    test('una rata pagata: la finestra dice che è saldata', async () => {
        await monta('scaduto');
        await apri('1-21');

        expect(testo()).toContain('Rata Saldata');
        expect(pulsantiDiInvio()).toHaveLength(0);
    });

    test('un credito a inizio gestione: la finestra dice il credito, e non chiede un pagamento', async () => {
        await monta('in_regola');
        await apri('0-11');

        expect(testo()).toContain('Credito a tuo favore');
        expect(pulsantiDiInvio()).toHaveLength(0);
    });
});

describe('i promemoria di prova hanno la forma che la finestra di oggi legge', () => {
    test('ogni promemoria di prova si apre nella finestra, con il suo titolo', async () => {
        const promemoria = tuttiIPromemoriaDiProva();
        expect(promemoria.length).toBeGreaterThanOrEqual(13);

        for (const evento of promemoria) {
            const finestra = mount(EventDetailsDialog, { props: { isOpen: true, evento }, attachTo: document.body });
            await aspetta();

            expect(testo(), `il promemoria ${evento.id}`).toContain(evento.title);
            expect(testo(), `il promemoria ${evento.id}`).toContain(evento.meta.condominio_nome);

            finestra.unmount();
            document.body.innerHTML = '';
        }
    });

    test('solo i promemoria che il server dice segnalabili offrono un pulsante di invio', async () => {
        const pagine = [paginaDelCaso('in_regola'), paginaDelCaso('scaduto'), paginaDelCaso('senza_conto'), paginaDelCaso('con_assemblea'), paginaDelCaso('niente_da_fare')];
        const rate = pagine.flatMap((pagina) => pagina.posizione!.unita.flatMap((unita) => unita.rate)).filter((rata) => rata.promemoria !== null);
        expect(rate.length).toBeGreaterThanOrEqual(27);

        for (const rata of rate) {
            const finestra = mount(EventDetailsDialog, { props: { isOpen: true, evento: rata.promemoria }, attachTo: document.body });
            await aspetta();

            expect(pulsantiDiInvio().length > 0, `la riga ${rata.id}`).toBe(rata.segnalabile);

            finestra.unmount();
            document.body.innerHTML = '';
        }
    });
});
