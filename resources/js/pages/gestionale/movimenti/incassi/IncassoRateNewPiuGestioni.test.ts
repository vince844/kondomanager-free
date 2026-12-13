// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'incasso su più gestioni nel modulo (1.13.0-beta.3). Rossi deve € 120,00 sull'ordinaria e € 80,00 sul tetto, tutte e due con la stessa scadenza.
 *
 * - Senza il filtro «Gestione» il modulo non chiede a quale gestione va l'incasso: nell'anteprima una striscia dice la cifra per gestione.
 * - Con denaro in più si chiede su quale gestione resta a credito, con l'ordinaria già scelta.
 * - Se i soldi finiscono dentro rate con la stessa scadenza compare «Dividi in proporzione», con «Torna alla proposta»; sparisce quando non serve.
 */

import { describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

const server = vi.hoisted(() => ({ rate: [] as any[] }));

vi.mock('axios', () => ({
    default: {
        get: vi.fn(async () => ({ data: { rate: server.rate } })),
        post: vi.fn(async () => ({ data: { esito: 'ordine_scadenze', rata_aperta: null, parte_in_piu: false } })),
    },
}));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<span />' },
    usePage: () => ({ props: { auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
}));

import IncassoRateNew from './IncassoRateNew.vue';

(globalThis as any).route = (name: string) => `/${name}`;
const mocks = { route: (name: string) => `/${name}` };

const stubs = {
    GestionaleLayout: { template: '<div><slot /></div>' },
    PageHeaderGuide: { template: '<div />' },
    Head: { template: '<span />' },
    Link: { template: '<a><slot /></a>' },
    'v-select': true,
    MoneyInput: { name: 'MoneyInput', props: ['modelValue'], template: '<input :value="modelValue" />' },
};

const ORDINARIA = { id: 4, nome: 'Ordinaria', tipo: 'ordinaria' };
const TETTO = { id: 7, nome: 'Tetto', tipo: 'straordinaria' };
const ROSSI = 5;

const riga = (id: number, padre: number, g: typeof ORDINARIA, descrizione: string, residuo: number, scadenza = '2027-01-31') => ({
    id, rata_padre_id: padre, descrizione, residuo, importo_totale: residuo, scadenza_human: scadenza.split('-').reverse().join('/'), scadenza_giorno: scadenza,
    scaduta: false, pregresso: false, gestione_id: g.id, gestione: g.nome, gestione_tipo: g.tipo, intestatario: 'Mario Rossi', intestatari_full: 'Mario Rossi',
    unita: 'Interno 1', tipologia: 'Appartamento', is_credito: false, is_emitted: true, is_published: true,
    dettaglio_quote: [{ unita: 'Interno 1', anagrafica: 'Mario Rossi', anagrafica_id: ROSSI, ruolo: 'P', residuo, residuo_originale: residuo, is_credito: false, componente_saldo: 0, componente_spesa: residuo }],
});

const ORD_120 = riga(601, 91, ORDINARIA, 'Rata n.1', 120);
const TETTO_80 = riga(901, 95, TETTO, 'Rata n.1', 80);

async function apri(rate: any[], importo: number, extra: Record<string, unknown> = {}) {
    server.rate = rate;
    window.history.replaceState({}, '', `/gestionale/incassi/nuovo?prefill_anagrafica_id=${ROSSI}&prefill_importo=${importo}`);
    const wrapper = mount(IncassoRateNew, {
        props: {
            condominio: { id: 28, nome: 'Condominio Demo' },
            risorse: [{ id: 2, nome: 'Banca', tipo: 'banca' }],
            condomini: [{ id: ROSSI, nome: 'Mario Rossi' }],
            persone: [{ id: ROSSI, nome: 'Mario Rossi', indirizzo: null, codice_fiscale: null, ha_rate: true }],
            immobili: [],
            gestioni: [ORDINARIA, TETTO],
            ...extra,
        },
        global: { stubs, mocks },
    });
    await flushPromises();
    await flushPromises();

    return wrapper;
}

const form = (w: any) => (w.vm as any).form;
/** I dati che `submit` manda al server: il modulo li trasforma prima di spedirli, e qui si intercetta la richiesta. */
async function corpoDelSalvataggio(w: any): Promise<any> {
    const f = form(w);
    const inviati: any[] = [];
    let trasforma: (d: any) => any = (d) => d;
    f.transform = (cb: any) => { trasforma = cb; return f; };
    f.post = vi.fn(() => inviati.push(trasforma(f.data())));
    await (w.vm as any).submit();
    await flushPromises();

    return inviati[0];
}
const conferma = (w: any) => w.findAll('button').find((b: any) => b.text().includes('Conferma incasso'));
const pulsante = (w: any, testo: string) => w.findAll('button').find((b: any) => b.text().includes(testo));
const importi = (w: any) => Object.fromEntries(form(w).dettaglio_pagamenti.map((p: any) => [p.rata_id, p.importo]));
async function cambiaImporto(w: any, euro: number) {
    form(w).importo_totale = euro;
    await flushPromises();
    await flushPromises();
}

describe('€ 200,00 su € 120,00 e € 80,00: nessuna domanda, la striscia dice la cifra per gestione', () => {
    test('niente scelta della gestione dell\'incasso, conferma accesa, striscia con le due cifre', async () => {
        const w = await apri([ORD_120, TETTO_80], 200);

        expect(importi(w)).toEqual({ 601: 120, 901: 80 });
        expect(w.text()).not.toContain('Gestione dell\'incasso');
        expect(w.find('[data-testid="gestione-parte-in-piu"]').exists()).toBe(false);
        expect(conferma(w).attributes('disabled')).toBeUndefined();
        const striscia = w.find('[data-testid="striscia-gestioni"]');
        expect(striscia.exists()).toBe(true);
        expect(striscia.text().replace(/\s+/g, ' ')).toContain('Ordinaria € 120,00');
        expect(striscia.text().replace(/\s+/g, ' ')).toContain('Tetto € 80,00');
    });

    test('con una gestione sola la striscia non c\'è', async () => {
        const w = await apri([ORD_120], 120);

        expect(w.find('[data-testid="striscia-gestioni"]').exists()).toBe(false);
    });
});

describe('€ 220,00: si chiede solo dei € 20,00 in più', () => {
    test('l\'ordinaria è già scelta; scegliere il tetto cambia la striscia, e la scelta parte al server', async () => {
        const w = await apri([ORD_120, TETTO_80], 220);

        const domanda = w.find('[data-testid="gestione-parte-in-piu"]');
        expect(domanda.exists()).toBe(true);
        expect(domanda.text().replace(/\s+/g, ' ')).toContain('€ 20,00 in più');
        expect(domanda.findAll('button').map((b: any) => b.text())).toEqual(['Ordinaria', 'Tetto']);
        expect(form(w).gestione_parte_in_piu_id).toBe(ORDINARIA.id);
        expect(w.find('[data-testid="striscia-gestioni"]').text().replace(/\s+/g, ' ')).toContain('Ordinaria € 140,00');

        await w.find('[data-testid="gestione-parte-in-piu-7"]').trigger('click');
        await flushPromises();

        expect(form(w).gestione_parte_in_piu_id).toBe(TETTO.id);
        expect(w.find('[data-testid="striscia-gestioni"]').text().replace(/\s+/g, ' ')).toContain('Tetto € 100,00');
    });

    test('senza denaro in più la domanda sparisce, ma la scelta fatta a mano resta: tornando a un importo con denaro in più vale ancora', async () => {
        const w = await apri([ORD_120, TETTO_80], 220);
        await w.find('[data-testid="gestione-parte-in-piu-7"]').trigger('click');
        expect(form(w).gestione_parte_in_piu_id).toBe(TETTO.id);

        await cambiaImporto(w, 200);
        expect(w.find('[data-testid="gestione-parte-in-piu"]').exists()).toBe(false);

        await cambiaImporto(w, 230);
        expect(w.find('[data-testid="gestione-parte-in-piu"]').exists()).toBe(true);
        expect(form(w).gestione_parte_in_piu_id).toBe(TETTO.id);
        expect(w.find('[data-testid="striscia-gestioni"]').text().replace(/\s+/g, ' ')).toContain('Tetto € 110,00');
    });

    test('riscrivere l\'importo, anche passando da € 0,01 e da € 0,16, non cancella la scelta del tetto', async () => {
        const w = await apri([ORD_120, TETTO_80], 220);
        await w.find('[data-testid="gestione-parte-in-piu-7"]').trigger('click');

        for (const cifra of [0.01, 0.16, 1.6, 16, 160, 230]) await cambiaImporto(w, cifra);

        expect(form(w).gestione_parte_in_piu_id).toBe(TETTO.id);
    });

    test('la scelta si azzera cambiando il filtro, e passando in manuale e tornando alla proposta; l\'ordinaria è di nuovo quella proposta', async () => {
        const w = await apri([ORD_120, TETTO_80], 220);
        await w.find('[data-testid="gestione-parte-in-piu-7"]').trigger('click');
        expect(form(w).gestione_parte_in_piu_id).toBe(TETTO.id);

        form(w).gestione_id = TETTO.id;
        await flushPromises();
        form(w).gestione_id = null;
        await flushPromises();
        await flushPromises();
        expect(form(w).gestione_parte_in_piu_id).toBe(ORDINARIA.id);

        await w.find('[data-testid="gestione-parte-in-piu-7"]').trigger('click');
        (w.vm as any).toggleMode();
        await flushPromises();
        (w.vm as any).toggleMode();
        await flushPromises();
        await flushPromises();
        expect(form(w).gestione_parte_in_piu_id).toBe(ORDINARIA.id);
    });

    test('la scelta parte al server nel corpo della richiesta; senza la domanda non parte', async () => {
        const w = await apri([ORD_120, TETTO_80], 220);
        await w.find('[data-testid="gestione-parte-in-piu-7"]').trigger('click');
        const corpo = await corpoDelSalvataggio(w);

        expect(corpo.gestione_parte_in_piu_id).toBe(TETTO.id);
        expect(corpo.gestione_id).toBeNull();

        const senza = await apri([ORD_120, TETTO_80], 200);
        expect((await corpoDelSalvataggio(senza)).gestione_parte_in_piu_id).toBeNull();
    });

    test('la parte in più si può mettere solo su una gestione delle sue rate: il debito ereditato non conta, e con una gestione sola delle rate non c\'è domanda', async () => {
        const ereditato = { subentro_id: 51, gestione_id: ORDINARIA.id, gestione: ORDINARIA.nome, da: 'Ettore Fabbri', successione_del: '01/10/2026', aperto: 12000, aperto_formattato: '€ 120,00' };
        const w = await apri([TETTO_80], 220, { debiti_ereditati: { [ROSSI]: [ereditato] }, successioni_dei_defunti: {} });
        (w.vm as any).ereditatoScritto = { '51|4': '120,00' };
        await flushPromises();
        await flushPromises();

        expect(form(w).eccedenza).toBe(20);
        expect(w.find('[data-testid="gestione-parte-in-piu"]').exists()).toBe(false);
        expect(form(w).gestione_parte_in_piu_id).toBeNull();
        // I € 20,00 vanno sull'ultima quota che l'incasso paga, la sua del tetto: la striscia dice Tetto € 100,00 e Ordinaria € 120,00.
        const striscia = w.find('[data-testid="striscia-gestioni"]').text().replace(/\s+/g, ' ');
        expect(striscia).toContain('Tetto € 100,00');
        expect(striscia).toContain('Ordinaria € 120,00');
    });

    test('con le rate di due gestioni e un debito ereditato di una terza, i pulsanti offrono solo le due delle rate', async () => {
        const ereditato = { subentro_id: 51, gestione_id: 11, gestione: 'Riscaldamento', da: 'Ettore Fabbri', successione_del: '01/10/2026', aperto: 5000, aperto_formattato: '€ 50,00' };
        const w = await apri([ORD_120, TETTO_80], 270, { debiti_ereditati: { [ROSSI]: [ereditato] }, successioni_dei_defunti: {} });
        (w.vm as any).ereditatoScritto = { '51|11': '50,00' };
        await flushPromises();
        await flushPromises();

        expect(form(w).eccedenza).toBe(20);
        const domanda = w.find('[data-testid="gestione-parte-in-piu"]');
        expect(domanda.findAll('button').map((b: any) => b.text())).toEqual(['Ordinaria', 'Tetto']);
        // La striscia le dice tutte e tre: la terza riceve il debito ereditato, non la parte in più.
        expect(w.find('[data-testid="striscia-gestioni"]').text().replace(/\s+/g, ' ')).toContain('Riscaldamento € 50,00');
    });

    test('fra due ordinarie la proposta è l\'ultima toccata dall\'incasso, non la prima', async () => {
        const ORD_2026 = { id: 4, nome: 'Ordinaria 2026', tipo: 'ordinaria' };
        const ORD_2027 = { id: 9, nome: 'Ordinaria 2027', tipo: 'ordinaria' };
        const arretrato = riga(601, 91, ORD_2026, 'Rata n.1', 300, '2026-10-31');
        const corrente = riga(901, 95, ORD_2027, 'Rata n.1', 100, '2027-01-31');
        const w = await apri([arretrato, corrente], 420, { gestioni: [ORD_2026, ORD_2027] });

        expect(w.find('[data-testid="gestione-parte-in-piu"]').exists()).toBe(true);
        expect(form(w).gestione_parte_in_piu_id).toBe(ORD_2027.id);
    });

    test('se la gestione scelta non riceve più niente, torna la proposta a vista: un pulsante acceso, la striscia intera, e la stessa gestione al server', async () => {
        const FACCIATA = { id: 8, nome: 'Facciata', tipo: 'straordinaria' };
        const w = await apri([ORD_120, TETTO_80, riga(950, 96, FACCIATA, 'Rata n.1', 50)], 270, { gestioni: [ORDINARIA, TETTO, FACCIATA] });
        await w.find('[data-testid="gestione-parte-in-piu-8"]').trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="gestione-parte-in-piu-8"]').attributes('aria-checked')).toBe('true');

        // La facciata non riceve più niente, e restano € 20,00 in più sulle altre due.
        form(w).dettaglio_pagamenti = form(w).dettaglio_pagamenti.filter((p: any) => p.rata_id !== 950);
        form(w).eccedenza = 20;
        await flushPromises();

        const pulsanti = w.find('[data-testid="gestione-parte-in-piu"]').findAll('button');
        expect(pulsanti.map((b: any) => [b.text(), b.attributes('aria-checked')])).toEqual([['Ordinaria', 'true'], ['Tetto', 'false']]);
        const striscia = w.find('[data-testid="striscia-gestioni"]').text().replace(/\s+/g, ' ');
        expect(striscia).toContain('Ordinaria € 140,00');
        expect(striscia).toContain('Tetto € 80,00');
        expect((await corpoDelSalvataggio(w)).gestione_parte_in_piu_id).toBe(ORDINARIA.id);
    });

    test('con una gestione sola, anche con denaro in più, nessuna domanda', async () => {
        const w = await apri([ORD_120], 150);

        expect(w.find('[data-testid="gestione-parte-in-piu"]').exists()).toBe(false);
    });

    test('cambiando persona la scelta del tetto non la segue: torna l\'ordinaria', async () => {
        const w = await apri([ORD_120, TETTO_80], 220);
        await w.find('[data-testid="gestione-parte-in-piu-7"]').trigger('click');
        expect(form(w).gestione_parte_in_piu_id).toBe(TETTO.id);
        form(w).pagante_id = 99;
        await flushPromises();

        expect(form(w).gestione_parte_in_piu_id).toBe(ORDINARIA.id);
    });
});

describe('«Dividi in proporzione»', () => {
    test('€ 150,00: di serie € 120,00 e € 30,00; il pulsante divide in € 90,00 e € 60,00, «Torna alla proposta» riporta com\'era', async () => {
        const w = await apri([ORD_120, TETTO_80], 150);
        expect(importi(w)).toEqual({ 601: 120, 901: 30 });
        expect(pulsante(w, 'Dividi in proporzione')).toBeTruthy();

        await pulsante(w, 'Dividi in proporzione').trigger('click');
        await flushPromises();
        expect(importi(w)).toEqual({ 601: 90, 901: 60 });
        expect(pulsante(w, 'Dividi in proporzione')).toBeUndefined();

        await pulsante(w, 'Torna alla proposta').trigger('click');
        await flushPromises();
        expect(importi(w)).toEqual({ 601: 120, 901: 30 });
        expect(pulsante(w, 'Dividi in proporzione')).toBeTruthy();
    });

    test('cambiando l\'importo la divisione si rifà, e sparisce quando non serve più', async () => {
        const w = await apri([ORD_120, TETTO_80], 150);
        await pulsante(w, 'Dividi in proporzione').trigger('click');
        await flushPromises();

        await cambiaImporto(w, 100);
        expect(importi(w)).toEqual({ 601: 60, 901: 40 });
        expect(pulsante(w, 'Torna alla proposta')).toBeTruthy();

        await cambiaImporto(w, 200);
        expect(importi(w)).toEqual({ 601: 120, 901: 80 });
        expect(w.find('[data-testid="dividi-in-proporzione"]').exists()).toBe(false);

        // Tornando a una cifra che divide, la scelta vale ancora: la divisione si rifà.
        await cambiaImporto(w, 150);
        expect(importi(w)).toEqual({ 601: 90, 901: 60 });
        expect(pulsante(w, 'Torna alla proposta')).toBeTruthy();
    });

    test('riscrivere l\'importo cifra per cifra non cancella «Dividi in proporzione»: da € 150,00 a € 160,00 passando da € 1,00 e € 16,00 si divide in € 96,00 e € 64,00', async () => {
        const w = await apri([ORD_120, TETTO_80], 150);
        await pulsante(w, 'Dividi in proporzione').trigger('click');
        await flushPromises();

        for (const cifra of [1, 16, 160]) await cambiaImporto(w, cifra);

        expect(importi(w)).toEqual({ 601: 96, 901: 64 });
    });

    test('passando in manuale e tornando alla proposta, «Dividi in proporzione» non resta', async () => {
        const w = await apri([ORD_120, TETTO_80], 150);
        await pulsante(w, 'Dividi in proporzione').trigger('click');
        await flushPromises();
        (w.vm as any).toggleMode();
        await flushPromises();
        (w.vm as any).toggleMode();
        await flushPromises();
        await flushPromises();

        expect(importi(w)).toEqual({ 601: 120, 901: 30 });
        expect(pulsante(w, 'Dividi in proporzione')).toBeTruthy();
    });

    test('€ 100,00 su tre rate uguali: € 33,34, € 33,33, € 33,33', async () => {
        const tre = [riga(601, 91, ORDINARIA, 'Rata n.1', 50), riga(602, 92, ORDINARIA, 'Rata n.2', 50), riga(901, 95, TETTO, 'Rata n.1', 50)];
        const w = await apri(tre, 100);
        await pulsante(w, 'Dividi in proporzione').trigger('click');
        await flushPromises();

        expect(importi(w)).toEqual({ 601: 33.34, 602: 33.33, 901: 33.33 });
    });

    test('con una rata scaduta prima: quella per intera, poi il resto in proporzione', async () => {
        const prima = riga(501, 90, ORDINARIA, 'Rata n.0', 40, '2026-12-31');
        const w = await apri([prima, ORD_120, TETTO_80], 190);
        await pulsante(w, 'Dividi in proporzione').trigger('click');
        await flushPromises();

        expect(importi(w)).toEqual({ 501: 40, 601: 90, 901: 60 });
    });

    test('con scadenze diverse, o se i soldi finiscono su una rata sola, il pulsante non c\'è', async () => {
        let w = await apri([ORD_120, riga(901, 95, TETTO, 'Rata n.1', 80, '2027-02-28')], 150);
        expect(w.find('[data-testid="dividi-in-proporzione"]').exists()).toBe(false);

        w = await apri([ORD_120, TETTO_80], 100);
        expect(importi(w)).toEqual({ 601: 100 });
        // € 100,00 finiscono dentro il gruppo: 60 e 40 in proporzione, quindi il pulsante c'è.
        expect(pulsante(w, 'Dividi in proporzione')).toBeTruthy();

        w = await apri([riga(501, 90, ORDINARIA, 'Rata n.0', 40, '2026-12-31'), ORD_120, TETTO_80], 30);
        expect(w.find('[data-testid="dividi-in-proporzione"]').exists()).toBe(false);
    });

    test('con un accordo di rientro in corso il pulsante non c\'è: l\'ordine ha due parti per rata', async () => {
        // Senza l'accordo, con le stesse cifre, il pulsante c'è.
        expect(pulsante(await apri([ORD_120, TETTO_80], 150), 'Dividi in proporzione')).toBeTruthy();

        const w = await apri([{ ...ORD_120, in_accordo: 50 }, TETTO_80], 150);

        expect(w.find('[data-testid="dividi-in-proporzione"]').exists()).toBe(false);
    });

    test('con il credito in gioco, o in manuale, il pulsante non c\'è', async () => {
        const credito = { ...riga(701, 93, ORDINARIA, 'Saldo iniziale', -30, '2026-01-01'), is_credito: true, pregresso: true };
        let w = await apri([credito, ORD_120, TETTO_80], 150);
        await pulsante(w, 'Usa credito').trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="dividi-in-proporzione"]').exists()).toBe(false);

        w = await apri([ORD_120, TETTO_80], 150);
        expect(pulsante(w, 'Dividi in proporzione')).toBeTruthy();
        (w.vm as any).mode = 'manual';
        await flushPromises();
        expect(w.find('[data-testid="dividi-in-proporzione"]').exists()).toBe(false);
    });
});
