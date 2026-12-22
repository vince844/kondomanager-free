// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La segnalazione del bonifico da «La mia posizione», con le finestre vere.
 *
 * Qui niente è sostituito tranne il telaio, Chart.js (che nel documento di prova non disegna) e il router di Inertia: la
 * pagina, le righe delle rate, la finestra della rata (`EventDetailsDialog.vue`) e la finestra del bonifico
 * (`FinestraDelBonifico.vue`), con il loro `Dialog` della libreria che scrive nel documento, sono quelli veri.
 *
 * Dalla cifra unica (1.13.0-beta.6, Coda 1054, decisione 1611) il bonifico si segnala da una finestra sola, con una rotta
 * sola, le rate scelte e la cifra che la pagina somma (il server rifà il conto):
 *
 *   router.post(route('user.posizione.bonifico'), { condominio, promemoria: [<id dei promemoria>], importo: <centesimi> }, …)
 *
 * La finestra della rata non manda più niente: ha il collegamento «Ho fatto il bonifico» a «La mia posizione» con la rata
 * già spuntata (`?bonifico=<id del promemoria>`), e non offre più il credito, che il server toglie dalle rate della sua
 * gestione. Con i dati di prima, senza `bonifici`, dalla riga si apre la finestra della rata.
 *
 * Le ultime prove sono guardie sui dati di prova (ogni promemoria si apre nella finestra della rata): devono restare verdi.
 *
 * Cosa resta scoperto: l'aspetto (i due temi, 1280 e 390 px), che si guarda a video; ciò che il server risponde, che ha i
 * suoi test (`tests/Feature/PortalePosizione/PortaleBonificoTest.php`, `tests/Feature/Portale/Beta6_113CifraUnicaCorrezioniTest.php`).
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { paginaDelCaso, tuttiIPromemoriaDiProva } from '@/lib/portale/casiDiProva';
import { bonificoDiRossi, conIBonifici, daPagareAdessoDiRossi, rataDelBonifico } from '@/lib/portale/bonificoDiProva';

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
async function montaPagina(pagina: ReturnType<typeof paginaDelCaso>) {
    montato = mount(Posizione, { props: pagina as never, global: { mocks: { route: rotta } }, attachTo: document.body });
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

describe('dalla riga di una rata alla finestra di oggi (i dati di prima, senza `bonifici`)', () => {
    test('si apre la finestra della rata, con il titolo, la cifra e il collegamento «Ho fatto il bonifico» a «La mia posizione», non più il pulsante di invio', async () => {
        await monta('scaduto');
        expect(testo()).not.toContain('Scadenza rata 4 - Preventivo 2026/2027');

        await apri('4-21');

        expect(testo()).toContain('Scadenza rata 4 - Preventivo 2026/2027');
        expect(testo()).toMatch(/Totale da versare\s*€ 300,00/);
        expect(pulsante("Ho pagato l'intera rata tramite bonifico")).toBeUndefined();
        const collegamento = document.body.querySelector('a[data-azione="ho-fatto-il-bonifico"]');
        expect(collegamento?.textContent?.trim()).toBe('portale.rate.segnala');
        expect(collegamento?.getAttribute('href')).toBe('/user.posizione');
    });

    test('la finestra della rata non manda niente al server', async () => {
        await monta('scaduto');
        await apri('4-21');
        await aspetta();

        expect(post).not.toHaveBeenCalled();
    });

    test('con un credito a inizio gestione la finestra non offre più di usarlo: lo toglie il server dalle rate della gestione', async () => {
        await monta('in_regola');
        await apri('4-11');

        expect(testo()).not.toContain('Il tuo Salvadanaio');
        expect(testo()).toMatch(/Totale da versare\s*€ 245,00/);
        expect(pulsante('Ho pagato la differenza')).toBeUndefined();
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

describe('dalla cifra e dalla riga alla finestra del bonifico, quella vera', () => {
    const rata4 = rataDelBonifico({ chiave: 990204, rata_id: 4, titolo: 'Rata 4 · Preventivo 2026/2027', nome: 'Rata 4', gestione: 'Preventivo 2026/2027', residuo: 30000, da_versare: 30000, scaduta: true, unita: [{ nome: 'Int. 8', residuo: 30000 }], interni: ['8'], sigla: '4' });
    const rata5 = rataDelBonifico({ chiave: 990205, rata_id: 5, titolo: 'Rata 5 · Preventivo 2026/2027', nome: 'Rata 5', gestione: 'Preventivo 2026/2027', scadenza: '2027-03-31', residuo: 10000, da_versare: 10000, unita: [{ nome: 'Int. 8', residuo: 10000 }], interni: ['8'], sigla: '5', nella_finestra: false, di_serie: false });
    const pagina = () => {
        const p = paginaDelCaso('scaduto');
        p.posizione!.da_pagare_adesso = daPagareAdessoDiRossi();

        return conIBonifici(p, [bonificoDiRossi({
            cifra: 30000, numero_rate: 1, entro: null,
            causale: { nome: 'Anna Bianchi', interni: ['8'], sigle_di_serie: ['4'], testo: 'Anna Bianchi, int. 8, rata 4' },
            rate: [rata4, rata5],
        })]);
    };
    const invia = () => document.body.querySelector('[data-azione="invia"]') as HTMLButtonElement;

    test('dalla cifra: la finestra ha la rata di serie spuntata, e «Ho fatto il bonifico» manda `promemoria` e `importo` alla rotta nuova', async () => {
        await montaPagina(pagina());
        (document.body.querySelector('[data-riquadro="da-pagare-adesso"] [data-campo="cifra"] [data-azione="ho-fatto-il-bonifico"]') as HTMLButtonElement).click();
        await aspetta();

        expect(testo()).toContain('Rata 4 · Preventivo 2026/2027');
        invia().click();
        await flushPromises();

        expect(post).toHaveBeenCalledTimes(1);
        expect(ultimaChiamata()[0]).toBe('/user.posizione.bonifico');
        expect(ultimaChiamata()[1]).toEqual({ condominio: pagina().scelto, promemoria: [990204], importo: 30000 });
    });

    test('dalla riga della rata 5: la finestra ha quella rata sola, e parte quella sola', async () => {
        const p = pagina();
        p.posizione!.unita[0].rate.find((r) => r.id === '5-21')!.promemoria = { ...p.posizione!.unita[0].rate.find((r) => r.id === '4-21')!.promemoria!, id: 990205 } as never;
        p.posizione!.unita[0].rate.find((r) => r.id === '5-21')!.segnalabile = true;
        await montaPagina(p);
        (document.body.querySelector('[data-riga="rate"] [data-rata="5-21"] [data-azione="ho-fatto-il-bonifico"]') as HTMLButtonElement).click();
        await aspetta();
        invia().click();
        await flushPromises();

        expect(ultimaChiamata()[1]).toEqual({ condominio: p.scelto, promemoria: [990205], importo: 10000 });
    });

    test('riuscita la segnalazione, la finestra si chiude; se il server rifiuta, il rifiuto si legge e la finestra resta aperta', async () => {
        await montaPagina(pagina());
        (document.body.querySelector('[data-riquadro="da-pagare-adesso"] [data-campo="cifra"] [data-azione="ho-fatto-il-bonifico"]') as HTMLButtonElement).click();
        await aspetta();
        invia().click();
        await flushPromises();

        ultimaChiamata()[2].onError({ bonifico: 'Su questa rata non resta niente da versare.' });
        await aspetta();
        expect(testo()).toContain('Su questa rata non resta niente da versare.');
        expect(invia()).not.toBeNull();

        invia().click();
        await flushPromises();
        ultimaChiamata()[2].onSuccess();
        await aspetta();
        expect(document.body.querySelector('[data-azione="invia"]')).toBeNull();
    });
});

describe('la rata di Mario, con il promemoria salvato da una versione precedente', () => {
    test('dalla riga si apre la finestra di oggi, con il collegamento a «La mia posizione»', async () => {
        await monta('con_assemblea');
        await apri('o4-61');

        expect(testo()).toContain('Scadenza rata 4 - Preventivo 2026');
        expect(testo()).toMatch(/Totale da versare\s*€ 312,00/);
        expect(document.body.querySelector('a[data-azione="ho-fatto-il-bonifico"]')?.getAttribute('href')).toBe('/user.posizione');
        expect(post).not.toHaveBeenCalled();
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

    test('una segnalazione non accolta: la finestra dice il motivo e porta a segnalare di nuovo', async () => {
        await monta('scaduto');
        await apri('3-21');

        expect(testo()).toContain('portale.rate.segnalazione_da_rivedere');
        expect(testo()).toContain("Il bonifico non risulta sul conto del condominio: controlla l'IBAN e la data.");
        expect(document.body.querySelector('a[data-azione="ho-fatto-il-bonifico"]')?.textContent?.trim()).toBe('portale.rate.invia_di_nuovo');
        expect(post).not.toHaveBeenCalled();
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
