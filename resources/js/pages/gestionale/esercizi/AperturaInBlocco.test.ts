// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina «Apri gli esercizi» (tappa 4b; Coda 990, decisione 1195), la fila dei wizard, montata con le props del server e i sei condomini della bozza
 * approvata (`docs/design/apri_gli_esercizi_fila_dei_wizard_bozza.html`):
 *
 * - A, la fila: una riga per condominio, «Apri col wizard», «Controlli», la nota, la barra con il prossimo; niente caselle, gestioni né preventivo;
 * - C, tornati dal wizard: la riga «Aperto oggi» con il riepilogo e il piano rate, il prossimo al posto 2 di 6; niente riga verde in cima;
 * - tutti aperti, nessuno in fila, una riga con l'avviso al posto del numero;
 * - il telefono e il tema scuro: le classi.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h, nextTick } from 'vue';

vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();

    return {
        ...vero,
        usePage: () => ({ props: { flash: { esercizio_aperto: { aperto: 'Esercizio 2027', terminato: 'Esercizio 2026', condominio: 'Corso Italia 30' } } } }),
        Head: { template: '<span />' },
        Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    };
});

const Pagina = (await import('./AperturaInBlocco.vue')).default;

const passa = { template: '<div><slot /></div>' };
const Guida = defineComponent({ props: { open: Boolean }, setup: (p) => () => h('div', { 'data-testid': 'guida', 'data-aperta': p.open ? 'si' : 'no' }) });
const STUBS = { AppLayout: passa, AperturaInBloccoGuide: Guida };

const ELENCO = '/condomini';
const wizard = (id: number) => `/admin/gestionale/${id}/esercizi/apertura?ritorno=%2Fadmin%2Fapri-gli-esercizi`;
const daAprire = (id: number, nome: string, da_guardare: number | null, extra: Record<string, unknown> = {}) => ({
    condominio_id: id, nome, stato: 'da_aprire', uscente: { id: id * 10, nome: 'Esercizio 2026', data_inizio: '2026-01-01', data_fine: '2026-12-31' },
    da_guardare, avviso: null, apribile: true, wizard: wizard(id), nuovo: null, riepilogo: null, piano_rate: null, ...extra,
});
const apertoOggi = (r: ReturnType<typeof daAprire>, anni = '2027', nome = 'Esercizio 2027') => ({
    ...r, stato: 'aperto_oggi', da_guardare: null, avviso: null, apribile: false, wizard: null, nuovo: { nome, anni },
    riepilogo: `/admin/gestionale/${r.condominio_id}/documenti/${r.condominio_id}/riepiloghi-apertura/riepilogo.pdf`,
    piano_rate: `/admin/gestionale/${r.condominio_id}/esercizi/${r.condominio_id * 10 + 1}/piani-rate/create`,
});

const GARIBALDI = daAprire(2, 'Piazza Garibaldi 2', 0, { uscente: { id: 20, nome: 'Esercizio 2025/2026', data_inizio: '2025-07-01', data_fine: '2026-06-30' } });
const FILA = [
    daAprire(3, 'Corso Italia 30', 1), GARIBALDI, daAprire(4, 'Via Bianchi 4', 0), daAprire(6, 'Via dei Mille 5', 2), daAprire(1, 'Via Roma 12', 0),
    daAprire(5, 'Via Verdi 9', 1),
];

let w: VueWrapper | null = null;
afterEach(() => { w?.unmount(); w = null; });
const monta = (righe: unknown[] = FILA, non_finiti = 2) => {
    w = mount(Pagina as never, { props: { righe, non_finiti, elenco: ELENCO } as never, global: { stubs: STUBS } });

    return w;
};
const piatto = (t: string) => t.replace(/\s+/g, ' ').trim();
const riga = (x: VueWrapper, id: number) => x.get(`[data-condominio="${id}"]`);

describe('A, la fila del 04/01/2027', () => {
    test('la testa, «Aperti oggi: 0 di 6» con la barra vuota, l\'intestazione e una riga per condominio, nell\'ordine del server', () => {
        const x = monta();
        expect(piatto(x.get('[data-testid="testa"]').text())).toBe('6 condomini hanno l\'esercizio in corso già finito. Si aprono uno alla volta, ognuno con il suo '
            + 'wizard: i controlli, le date, le gestioni, il preventivo e la conferma. Nessun clic li apre tutti insieme.');
        expect(x.get('[data-testid="conta-aperti"]').text()).toBe('Aperti oggi: 0 di 6');
        expect(x.get('[data-testid="riempimento"]').attributes('style')).toContain('width: 0%');
        expect(x.get('[role="progressbar"]').attributes('aria-valuemax')).toBe('6');
        expect(x.get('[data-testid="intestazione"]').findAll('span').map((s) => s.text())).toEqual(['Condominio', 'L\'esercizio da chiudere', 'Controlli', 'Stato', '']);
        expect(x.findAll('[data-condominio]').map((r) => r.get('[data-testid="nome"]').text()))
            .toEqual(['Corso Italia 30', 'Piazza Garibaldi 2', 'Via Bianchi 4', 'Via dei Mille 5', 'Via Roma 12', 'Via Verdi 9']);
    });

    test('la riga: l\'esercizio da chiudere con il giorno della fine, i controlli, «Da aprire» e «Apri col wizard» al suo wizard', () => {
        const x = monta();
        const italia = riga(x, 3);
        expect(piatto(italia.get('[data-testid="esercizio"]').text())).toBe('Da chiudere: Esercizio 2026 · finito il 31/12/2026');
        expect(piatto(riga(x, 2).get('[data-testid="esercizio"]').text())).toBe('Da chiudere: Esercizio 2025/2026 · finito il 30/06/2026');
        expect(piatto(italia.get('[data-testid="controlli"]').text())).toBe('Controlli: 1 da guardare');
        expect(italia.get('[data-testid="controlli"] .rounded-md').classes()).toContain('bg-amber-50');
        expect(piatto(riga(x, 6).get('[data-testid="controlli"]').text())).toBe('Controlli: 2 da guardare');
        expect(piatto(riga(x, 1).get('[data-testid="controlli"]').text())).toBe('Controlli: Niente');
        expect(italia.get('[data-testid="stato"]').text()).toBe('Da aprire');
        expect(italia.get('[data-testid="stato"] span').classes()).toContain('rounded-md');
        const apri = italia.get('[data-azione="apri-col-wizard"]');
        expect(apri.text()).toBe('Apri col wizard');
        expect(apri.attributes('href')).toBe(wizard(3));
    });

    test('«Apri col wizard» è nero solo sul prossimo, il primo da aprire; gli altri chiari', () => {
        const x = monta();
        const classi = x.findAll('[data-azione="apri-col-wizard"]').map((b) => b.classes().includes('bg-neutral-950'));
        expect(classi).toEqual([true, false, false, false, false, false]);
    });

    test('la nota dice i non finiti e che cosa conta «Controlli»; la barra il prossimo con il suo posto', () => {
        const x = monta();
        expect(piatto(x.get('[data-testid="nota"]').text())).toBe('2 condomini hanno l\'esercizio in corso non ancora finito: non sono in elenco. '
            + '«Controlli» conta quelli da guardare nel primo passo del wizard: nessuno ferma l\'apertura.');
        expect(piatto(x.get('[data-testid="frase-della-barra"]').text())).toBe('Prossimo: Corso Italia 30 (1 di 6)');
        const prossimo = x.get('[data-azione="apri-il-prossimo"]');
        expect(prossimo.text()).toBe('Apri il prossimo');
        expect(prossimo.attributes('href')).toBe(wizard(3));
        expect(prossimo.classes()).toContain('bg-neutral-950');
    });

    test('la pagina non apre niente: niente caselle, niente «Apri 4 esercizi», niente gestioni né preventivo', () => {
        const x = monta();
        expect(x.findAll('input').length).toBe(0);
        expect(x.findAll('button').map((b) => b.attributes('data-azione'))).toEqual(['guida']);
        expect(x.text()).not.toMatch(/Apri \d+ esercizi|€|Gestione ordinaria|Pronti|Per sapere/);
    });

    test('in alto «‹ Torna ai condomini» all\'elenco e «Guida» nera, che apre il cassetto', async () => {
        const x = monta();
        expect(x.get('[data-azione="torna"]').attributes('href')).toBe(ELENCO);
        expect(x.get('[data-testid="guida"]').attributes('data-aperta')).toBe('no');
        await x.get('[data-azione="guida"]').trigger('click');
        await nextTick();
        expect(x.get('[data-testid="guida"]').attributes('data-aperta')).toBe('si');
    });
});

describe('C, tornati dal wizard di Corso Italia 30', () => {
    const DOPO = [apertoOggi(FILA[0]), ...FILA.slice(1)];

    test('la riga «Aperto oggi», al suo posto: terminato oggi, il riepilogo e il piano rate, senza «Apri col wizard» né controlli', () => {
        const x = monta(DOPO);
        const italia = riga(x, 3);
        expect(x.findAll('[data-condominio]')[0].attributes('data-condominio')).toBe('3');
        expect(italia.attributes('data-stato')).toBe('aperto_oggi');
        expect(italia.get('[data-testid="stato"]').text()).toBe('Aperto oggi');
        expect(italia.get('[data-testid="stato"] span').classes()).toContain('bg-emerald-50');
        expect(piatto(italia.get('[data-testid="esercizio"]').text())).toBe('Da chiudere: Esercizio 2026 · terminato oggi, il 2027 è in corso');
        expect(italia.get('[data-testid="controlli"]').text()).toBe('');
        expect(italia.find('[data-azione="apri-col-wizard"]').exists()).toBe(false);
        const scarica = italia.get('[data-azione="scarica-il-riepilogo"]');
        expect(scarica.text()).toBe('Scarica il riepilogo');
        expect(scarica.attributes('href')).toBe(DOPO[0].riepilogo);
        expect(scarica.attributes('target')).toBe('_blank');
        const piano = italia.get('[data-azione="crea-il-piano-rate"]');
        expect(piano.text()).toBe('Crea il piano rate');
        expect(piano.attributes('href')).toBe(DOPO[0].piano_rate);
    });

    test('«Aperti oggi: 1 di 6», il prossimo è Piazza Garibaldi 2 al posto 2 di 6, e il suo «Apri col wizard» diventa nero', () => {
        const x = monta(DOPO);
        expect(x.get('[data-testid="conta-aperti"]').text()).toBe('Aperti oggi: 1 di 6');
        expect(x.get('[data-testid="riempimento"]').attributes('style')).toContain('width: 17%');
        expect(piatto(x.get('[data-testid="testa"]').text())).toMatch(/^5 condomini hanno l'esercizio in corso già finito/);
        expect(piatto(x.get('[data-testid="frase-della-barra"]').text())).toBe('Prossimo: Piazza Garibaldi 2 (2 di 6)');
        expect(x.get('[data-azione="apri-il-prossimo"]').attributes('href')).toBe(wizard(2));
        expect(riga(x, 2).get('[data-azione="apri-col-wizard"]').classes()).toContain('bg-neutral-950');
    });

    test('niente riga verde in cima: i collegamenti sono nella tabella (Vincenzo, 07/12/2026), anche con il flash del wizard', () => {
        const x = monta(DOPO);
        expect(x.find('[data-testid="appena-aperto"]').exists()).toBe(false);
        expect(x.text()).not.toContain('è aperto;');
        expect(x.findAll('[data-azione="scarica-il-riepilogo"]').length).toBe(1);
    });

    test('un esercizio non solare aperto oggi: «terminato oggi, l\'«Esercizio 2026/2027» è in corso»', () => {
        const x = monta([apertoOggi(GARIBALDI, '2026/2027', 'Esercizio 2026/2027')]);
        expect(piatto(riga(x, 2).get('[data-testid="esercizio"]').text()))
            .toBe('Da chiudere: Esercizio 2025/2026 · terminato oggi, l\'«Esercizio 2026/2027» è in corso');
    });
});

describe('gli altri stati', () => {
    test('tutti aperti: la testa lo dice, la barra «Nessun condominio da aprire.» e «‹ Torna ai condomini»', () => {
        const x = monta(FILA.map((r) => apertoOggi(r)), 0);
        expect(piatto(x.get('[data-testid="testa"]').text())).toBe('Tutti i 6 condomini con l\'esercizio finito sono aperti. Domani le righe «Aperto oggi» non ci sono più.');
        expect(x.get('[data-testid="conta-aperti"]').text()).toBe('Aperti oggi: 6 di 6');
        expect(x.get('[data-testid="frase-della-barra"]').text()).toBe('Nessun condominio da aprire.');
        expect(x.get('[data-azione="torna-in-fondo"]').attributes('href')).toBe(ELENCO);
        expect(x.find('[data-azione="apri-il-prossimo"]').exists()).toBe(false);
        expect(piatto(x.get('[data-testid="nota"]').text())).toBe('«Controlli» conta quelli da guardare nel primo passo del wizard: nessuno ferma l\'apertura.');
    });

    test('nessuno in fila: la testa, niente intestazione né conta', () => {
        const x = monta([], 3);
        expect(x.get('[data-testid="testa"]').text()).toBe('Nessun condominio ha l\'esercizio in corso già finito: non c\'è niente da aprire.');
        expect(x.find('[data-testid="intestazione"]').exists()).toBe(false);
        expect(x.find('[data-testid="aperti-oggi"]').exists()).toBe(false);
        expect(x.get('[data-testid="frase-della-barra"]').text()).toBe('Nessun condominio da aprire.');
        expect(piatto(x.get('[data-testid="nota"]').text())).toMatch(/^3 condomini hanno l'esercizio in corso non ancora finito/);
    });

    test('una riga i cui controlli non si leggono: l\'avviso sotto, niente numero né pulsante, e non è il prossimo', () => {
        const avviso = 'Non riesco a leggere i controlli di questo condominio: l\'errore è scritto nel registro dell\'applicazione';
        const x = monta([daAprire(1, 'Via Roma 12', null, { avviso, apribile: false, wizard: null }), daAprire(5, 'Via Verdi 9', 1)]);
        const r = riga(x, 1);
        expect(r.get('[data-testid="avviso-della-riga"]').text()).toBe(avviso);
        expect(r.get('[data-testid="controlli"]').text()).toBe('Controlli:');
        expect(r.find('[data-azione="apri-col-wizard"]').exists()).toBe(false);
        expect(piatto(x.get('[data-testid="frase-della-barra"]').text())).toBe('Prossimo: Via Verdi 9 (1 di 2)');
    });

    test('due esercizi in corso nel primo per nome: «Apri col wizard» chiaro, il prossimo è il secondo; se resta solo lui la barra lo dice', () => {
        const avviso = 'Ci sono due esercizi in corso';
        const x = monta([daAprire(3, 'Corso Italia 30', null, { avviso, apribile: false }), daAprire(2, 'Via Bianchi 4', 0)]);
        expect(riga(x, 3).get('[data-azione="apri-col-wizard"]').classes()).not.toContain('bg-neutral-950');
        expect(riga(x, 2).get('[data-azione="apri-col-wizard"]').classes()).toContain('bg-neutral-950');
        expect(piatto(x.get('[data-testid="frase-della-barra"]').text())).toBe('Prossimo: Via Bianchi 4 (1 di 2)');
        w!.unmount();
        const solo = monta([daAprire(3, 'Corso Italia 30', null, { avviso, apribile: false }), apertoOggi(daAprire(2, 'Via Bianchi 4', 0))]);
        expect(solo.get('[data-testid="frase-della-barra"]').text()).toBe('Nessun condominio da aprire col wizard: 1 condominio ha un avviso nella riga.');
        expect(solo.find('[data-azione="apri-il-prossimo"]').exists()).toBe(false);
    });
});

describe('F, il telefono e il tema scuro', () => {
    test('al telefono la riga va a capo con le etichette davanti ai valori; dal tablet le colonne; la barra resta in fondo', () => {
        const x = monta([apertoOggi(FILA[0]), ...FILA.slice(1)]);
        const r = riga(x, 4);
        expect(r.classes()).toContain('grid-cols-[minmax(0,1fr)_auto]');
        // Colonne fisse, come la bozza: i due collegamenti di una riga «Aperto oggi» non allargano solo la sua ultima colonna (prova a video, 08/12).
        const colonne = 'grid-cols-[minmax(0,1.25fr)_minmax(0,1.35fr)_118px_132px_150px]';
        expect(r.classes().join(' ')).toContain(`md:${colonne}`);
        expect(x.get('[data-testid="intestazione"]').classes()).toContain(colonne);
        for (const riga of x.findAll('[data-condominio]')) expect(riga.classes().join(' '), riga.attributes('data-condominio')).toContain(`md:${colonne}`);
        expect(x.html()).not.toContain('auto)]');
        expect(r.get('[data-testid="esercizio"] span').classes()).toContain('md:hidden');
        expect(x.get('[data-testid="intestazione"]').classes()).toEqual(expect.arrayContaining(['hidden', 'md:grid']));
        expect(x.get('[data-testid="barra"]').classes()).toEqual(expect.arrayContaining(['sticky', 'bottom-0', 'flex-wrap']));
        expect(riga(x, 3).classes()).toContain('dark:bg-emerald-950/20');
        expect(x.get('[data-testid="riempimento"]').classes()).toContain('dark:bg-emerald-400');
    });
});
