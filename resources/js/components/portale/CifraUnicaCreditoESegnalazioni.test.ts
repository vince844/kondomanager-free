// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il credito e le segnalazioni nella cifra unica (1.13.0-beta.6, decisioni 1614 e 1615, rilievi U1 e U4 della tappa 5): la finestra «Ho fatto il
 * bonifico», «Da pagare adesso» e la scheda di una gestione a parte.
 *
 * - **Il credito paga tutto** (la rata 1 di Rossi, € 120,00, tutta dal credito di adesso): niente bonifico da € 0,00. La pagina dice «Non devi versare
 *   niente: il tuo credito paga la rata 1.» e il pulsante è «Chiedi allo studio di usare il credito»; la finestra non mostra IBAN, importo e causale.
 * - **Le segnalazioni spente:** cifre, IBAN e causale restano; nessun pulsante, e con il credito che paga tutto la frase dice che non c'è niente da
 *   versare adesso, senza chiedere niente.
 * - **Il credito spento:** il credito si dice a parte, gestione per gestione.
 * - **U4:** l'importo si copia dalla finestra e dalla scheda a parte, ed è la cifra della scelta.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { RATA_1, bonificoDeiLavoriAParte, bonificoDiRossi, daPagareAdessoDiRossi, rataDaPagareAdesso, rataDelBonifico } from '@/lib/portale/bonificoDiProva';
import type { Bonifico } from '@/types/portale';

const post = vi.hoisted(() => vi.fn());
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { post },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
const appunti = vi.fn<(testo: string) => Promise<void>>(async () => undefined);
Object.defineProperty(navigator, 'clipboard', { value: { writeText: appunti }, configurable: true });

const Finestra = (await import('./FinestraDelBonifico.vue')).default;
const DaPagareAdesso = (await import('./DaPagareAdesso.vue')).default;
const GestioneAParte = (await import('./GestioneAParte.vue')).default;

let w: VueWrapper | null = null;
const aspetta = async () => {
    await flushPromises();
    await new Promise((r) => setTimeout(r, 30));
    await flushPromises();
};
const q = (s: string) => document.body.querySelector(s) as HTMLElement | null;
const pulito = (t: string | null | undefined) => (t ?? '').split(String.fromCharCode(160)).join(' ').replace(/\s+/g, ' ').trim();

// Rossi: la rata 1 (€ 120,00) è tutta pagata dal credito di adesso; la F2 dei lavori (€ 250,00) no. Il server manda le sigle in `paga_il_credito`.
const RATA_1_DAL_CREDITO = rataDelBonifico({ ...RATA_1, dal_credito_ora: 12000, da_versare: 0 });
const F2 = bonificoDiRossi().rate[2];
const bonificoPagatoDalCredito = (): Bonifico =>
    bonificoDiRossi({ cifra: 0, numero_rate: 1, rate: [{ ...RATA_1_DAL_CREDITO }, { ...F2 }], paga_il_credito: ['1'],
        causale: { nome: 'Mario Rossi', interni: ['8', '12'], sigle_di_serie: ['1'], testo: 'Mario Rossi, int. 8 e 12, rata 1' } });

async function apri(bonifico: Bonifico, segnalazioni?: boolean) {
    w = mount(Finestra, { props: { open: true, bonifico, condominio: 7, promemoria: null, ...(segnalazioni === undefined ? {} : { segnalazioni }) }, attachTo: document.body });
    await aspetta();
}

beforeEach(() => {
    post.mockReset();
    appunti.mockReset();
    appunti.mockResolvedValue(undefined);
});
afterEach(() => {
    w?.unmount();
    w = null;
    document.body.innerHTML = '';
});

describe('la finestra, con il credito che paga tutte le rate scelte', () => {
    test('niente bonifico: la frase del credito, niente IBAN, importo e causale, e «Chiedi allo studio di usare il credito» manda importo 0', async () => {
        await apri(bonificoPagatoDalCredito());

        expect(pulito(q('h2')?.textContent)).toBe('portale.bonifico.titolo_credito');
        expect(pulito(q('[data-campo="paga-il-credito"]')?.textContent)).toBe('portale.bonifico.credito_paga#1 {"rate":"1"}');
        expect(q('[data-campo="totale"]')).toBeNull();
        expect(q('[data-gruppo="dati"]')).toBeNull();
        expect(q('[data-azione="copia-iban"]')).toBeNull();
        expect(q('[data-azione="copia-importo"]')).toBeNull();
        expect(q('[data-azione="copia-causale"]')).toBeNull();
        expect(q('[data-azione="invia"]')).toBeNull();

        const chiedi = q('[data-azione="chiedi-il-credito"]') as HTMLButtonElement;
        expect(pulito(chiedi.textContent)).toBe('portale.bonifico.chiedi_il_credito');
        chiedi.click();
        await aspetta();
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/user.posizione.bonifico');
        expect(post.mock.calls[0][1]).toEqual({ condominio: 7, promemoria: [1001], importo: 0 });
    });

    test('aggiunta una rata che il credito non paga, torna la finestra del bonifico: € 250,00, i dati da copiare e «Invia»', async () => {
        await apri(bonificoPagatoDalCredito());

        (q('[data-rata-del-bonifico="1003"] input') as HTMLInputElement).click();
        await aspetta();

        expect(q('[data-campo="paga-il-credito"]')).toBeNull();
        expect(pulito(q('h2')?.textContent)).toBe('portale.bonifico.titolo');
        expect(q('[data-gruppo="dati"]')).not.toBeNull();
        expect(q('[data-azione="chiedi-il-credito"]')).toBeNull();
        expect(pulito(q('[data-azione="invia"]')?.textContent)).toContain('250,00');
    });

    test('una rata con la cifra a zero senza credito (già tutta versata in un modo che il server non conta) non è «paga il credito»: resta «Invia»', async () => {
        await apri(bonificoDiRossi({ cifra: 0, numero_rate: 1, rate: [rataDelBonifico({ ...RATA_1, dal_credito_ora: 0, da_versare: 0 })] }));

        expect(q('[data-campo="paga-il-credito"]')).toBeNull();
        expect(q('[data-azione="chiedi-il-credito"]')).toBeNull();
    });
});

describe('la finestra, con le segnalazioni spente', () => {
    test('i dati da copiare restano, nessun pulsante d\'invio, e nessuna richiesta parte', async () => {
        await apri(bonificoDiRossi(), false);

        expect(q('[data-gruppo="dati"]')).not.toBeNull();
        expect(q('[data-azione="copia-iban"]')).not.toBeNull();
        expect(q('[data-azione="invia"]')).toBeNull();
        expect(q('[data-azione="chiedi-il-credito"]')).toBeNull();
        expect(post).not.toHaveBeenCalled();
    });

    test('senza la scelta della pagina vale accesa: «Invia» c\'è', async () => {
        await apri(bonificoDiRossi());

        expect(q('[data-azione="invia"]')).not.toBeNull();
    });
});

describe('U4: l\'importo si copia, ed è la cifra della scelta', () => {
    test('nella finestra: «200,00» con le rate di serie, «450,00» con la F2, senza «€»; il testo dice «Importo copiato»', async () => {
        await apri(bonificoDiRossi());

        expect(pulito(q('[data-campo="importo"]')?.textContent)).toContain('200,00');
        (q('[data-azione="copia-importo"]') as HTMLButtonElement).click();
        await aspetta();
        expect(appunti).toHaveBeenLastCalledWith('200,00');
        expect(pulito(q('[data-esito="copiata"]')?.textContent)).toBe('portale.bonifico.importo_copiato');

        (q('[data-rata-del-bonifico="1003"] input') as HTMLInputElement).click();
        await aspetta();
        (q('[data-azione="copia-importo"]') as HTMLButtonElement).click();
        await aspetta();
        expect(appunti).toHaveBeenLastCalledWith('450,00');
    });

    test('nella finestra la causale copiata dice «Causale copiata», l\'IBAN «IBAN copiato»', async () => {
        await apri(bonificoDiRossi());

        (q('[data-azione="copia-causale"]') as HTMLButtonElement).click();
        await aspetta();
        expect(pulito(q('[data-esito="copiata"]')?.textContent)).toBe('portale.bonifico.causale_copiata');
        (q('[data-azione="copia-iban"]') as HTMLButtonElement).click();
        await aspetta();
        expect(pulito(q('[data-esito="copiata"]')?.textContent)).toBe('portale.come_pagare.copiato');
    });

    test('nella scheda a parte: «250,00» e «Importo copiato»', async () => {
        const scheda = mount(GestioneAParte, { props: { bonifico: bonificoDeiLavoriAParte() } });

        await scheda.find('[data-azione="copia-importo"]').trigger('click');
        await aspetta();
        expect(appunti).toHaveBeenLastCalledWith('250,00');
        expect(pulito(scheda.find('[data-esito="copiata"]').text())).toBe('portale.bonifico.importo_copiato');
        scheda.unmount();
    });
});

describe('«Da pagare adesso»', () => {
    const conIlCredito = () =>
        daPagareAdessoDiRossi({ rate: [rataDaPagareAdesso(RATA_1_DAL_CREDITO)], totale: 12000, cifra: 0, numero_rate: 1, dal_credito_ora: 12000, paga_il_credito: ['1'] });

    test('il credito paga tutto: «Non devi versare niente: il tuo credito paga la rata 1.» e «Chiedi allo studio di usare il credito», mai «Ho fatto il bonifico»', () => {
        const pagina = mount(DaPagareAdesso, { props: { elenco: conIlCredito(), credito: 15000 } });

        expect(pulito(pagina.find('[data-campo="paga-il-credito"]').text())).toBe('portale.bonifico.credito_paga#1 {"rate":"1"}');
        expect(pagina.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        expect(pulito(pagina.find('[data-azione="chiedi-il-credito"]').text())).toBe('portale.bonifico.chiedi_il_credito');
        // Nella forma del bollettino (decisione 1630) «In tutto» somma le rate, e sotto il credito le toglie: «Da versare € 0,00».
        expect(pulito(pagina.find('[data-campo="in-tutto"]').text())).toContain('€ 120,00');
        expect(pagina.findAll('[data-riquadro="che-cosa-paghi"] [data-conto]').map((r) => pulito(r.text()))).toEqual([
            'portale.bonifico.conto_dal_credito− € 120,00',
            'portale.bonifico.etichetta_da_versare€ 0,00',
        ]);
        pagina.unmount();
    });

    test('segnalazioni spente e credito che paga tutto: «Il tuo credito paga la rata 1: non devi versare niente adesso», senza pulsanti', () => {
        const pagina = mount(DaPagareAdesso, { props: { elenco: conIlCredito(), credito: 15000, segnalazioni: false } });

        expect(pulito(pagina.find('[data-campo="paga-il-credito"]').text())).toBe('portale.bonifico.credito_paga_senza_richiesta#1 {"rate":"1"}');
        expect(pagina.find('[data-azione="chiedi-il-credito"]').exists()).toBe(false);
        expect(pagina.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        pagina.unmount();
    });

    test('segnalazioni spente: la cifra resta, il pulsante no', () => {
        const pagina = mount(DaPagareAdesso, { props: { elenco: daPagareAdessoDiRossi(), credito: 0, segnalazioni: false } });

        expect(pulito(pagina.find('[data-campo="cifra-importo"]').text())).toBe('€ 200,00');
        expect(pagina.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        pagina.unmount();
    });

    test('il credito spento: il credito si dice a parte, gestione per gestione, e la cifra resta intera', () => {
        const pagina = mount(DaPagareAdesso, {
            props: { elenco: daPagareAdessoDiRossi(), credito: 0, creditiAParte: [{ gestione: 'Ordinaria 2027', importo: 15000 }, { gestione: null, importo: 3000 }] },
        });

        const frasi = pagina.findAll('[data-campo="credito-a-parte"]').map((s) => pulito(s.text()));
        expect(frasi).toEqual([
            'portale.bonifico.credito_a_parte {"importo":"€ 150,00","gestione":"Ordinaria 2027"}',
            'portale.bonifico.credito_a_parte_semplice {"importo":"€ 30,00"}',
        ]);
        expect(pulito(pagina.find('[data-campo="cifra-importo"]').text())).toBe('€ 200,00');
        expect(pagina.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(true);
        pagina.unmount();
    });

    test('il credito spento e niente da pagare adesso: il piede dice lo stesso il credito', () => {
        const pagina = mount(DaPagareAdesso, {
            props: { elenco: daPagareAdessoDiRossi({ rate: [], totale: 0, cifra: 0, numero_rate: 0 }), credito: 0, creditiAParte: [{ gestione: 'Ordinaria 2027', importo: 15000 }] },
        });

        expect(pagina.findAll('[data-campo="credito-a-parte"]')).toHaveLength(1);
        expect(pagina.find('[data-campo="in-tutto"]').exists()).toBe(false);
        pagina.unmount();
    });
});

describe('la scheda di una gestione a parte', () => {
    test('segnalazioni spente: IBAN e causale restano, il pulsante no', () => {
        const scheda = mount(GestioneAParte, { props: { bonifico: bonificoDeiLavoriAParte(), segnalazioni: false } });

        expect(scheda.find('[data-azione="copia-iban"]').exists()).toBe(true);
        expect(scheda.find('[data-azione="copia-causale"]').exists()).toBe(true);
        expect(scheda.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        scheda.unmount();
    });

    test('il credito paga la F2: la frase, «Chiedi allo studio di usare il credito», e niente IBAN né causale', () => {
        const lavori = bonificoDeiLavoriAParte();
        const pagata = { ...lavori, cifra: 0, paga_il_credito: ['F2'], rate: [{ ...lavori.rate[0], dal_credito_ora: 25000, da_versare: 0 }] };
        const scheda = mount(GestioneAParte, { props: { bonifico: pagata } });

        expect(pulito(scheda.find('[data-campo="paga-il-credito"]').text())).toBe('portale.bonifico.credito_paga#1 {"rate":"F2"}');
        expect(scheda.find('[data-azione="chiedi-il-credito"]').exists()).toBe(true);
        expect(scheda.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        expect(scheda.find('[data-azione="copia-iban"]').exists()).toBe(false);
        expect(scheda.find('[data-campo="conto-mancante"]').exists()).toBe(false);
        scheda.unmount();
    });
});
