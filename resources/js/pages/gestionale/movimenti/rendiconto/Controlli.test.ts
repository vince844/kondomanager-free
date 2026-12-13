// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda «Controlli» del rendiconto: i controlli con i loro numeri, un conteggio dove il controllo conta; le registrazioni oltre il confine nei due
 * versi, con la tabella per tipo, l'elenco e «Apri nel Libro Giornale» sul giornale dell'esercizio in cui la registrazione sta; i filtri chiedono al
 * server; nessun pulsante «correggi».
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import vSelect from 'vue-select';

const get = vi.fn();
const post = vi.fn();
vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<span />' },
    // Il prospetto «chiusura e apertura» arriva differito: nella prova la fascia c'è e mostra subito il suo contenuto.
    Deferred: { props: ['data'], template: '<div><slot /></div>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: (...a: unknown[]) => get(...a), post: (...a: unknown[]) => post(...a) },
    usePage: () => ({ props: {} }),
}));
(globalThis as unknown as { route: unknown }).route = (nome: string, p: Record<string, unknown> = {}) => `/${nome}/${Object.values(p).join('/')}`;
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (nome: string) => nome,
        generatePath: (p: string, parametri: Record<string, unknown> = {}) => `/${Object.entries(parametri).reduce((s, [k, v]) => s.replace(`:${k}`, String(v)), p)}`,
    }),
}));

const Pagina = (await import('./Controlli.vue')).default;

const controlli = [
    { id: 'R2', nome: 'Liquidità e riepilogo', titolo: 'Liquidità = finale', sinistra: 750000, destra: 750000, esito: 'quadra', nota: '€ 40,00 + € 500,00 di registrazioni oltre il confine: vedi il controllo.', rimedio: null, azione: null },
    { id: 'AC', nome: 'Registrazioni oltre il confine dell\'esercizio', titolo: 'Nei due versi', sinistra: 3, destra: 0, esito: 'non_quadra', nota: 'Una cambia la competenza.', rimedio: 'Le registrazioni del verso B…', azione: 'anno-a-cavallo' },
    { id: 'CR', nome: 'I costi tornano con il riepilogo', titolo: 'Costi = …', sinistra: 420600, destra: 413100, esito: 'non_quadra', nota: 'costi non classificati € 75,00', rimedio: 'Assegna la voce.', azione: 'riepilogo' },
    { id: 'GE', nome: 'Voci e gestione delle fatture', titolo: '…', sinistra: 1, destra: 0, esito: 'segnalazione', nota: 'FF-ALTRA', rimedio: 'Correggila.', azione: null },
];
const riga = (extra: Record<string, unknown>) => ({ scrittura_id: 1, verso: 'B', data: '2026-12-28', esercizio_id: 12, esercizio: 'Esercizio 2027', protocollo: 'INC-2027-00001', tipo: 'incasso_rata', categoria: 'incasso',
    etichetta: 'Incassi delle rate', causale: null, importo: 50000, rossa: false, senza_esercizio: false, nota: null, ...extra });
const anno = (extra: Record<string, unknown> = {}) => ({
    dal: '2026-01-01', al: '2026-12-31', numero: 3, rosse: 1, da_leggere: 2,
    versi: { A: { numero: 1, rosse: 0, da_leggere: 1 }, B: { numero: 2, rosse: 1, da_leggere: 1 } },
    effetto: { A: { quote: 0, costi: 0, pregresse: 0, frase: null }, B: { quote: 0, costi: 0, pregresse: 100000, frase: 'Il riepilogo di questo esercizio non contiene € 1.000,00 di costi.' } },
    per_tipo: [{ verso: 'A', tipo: 'f24', etichetta: 'Versamenti F24', numero: 1, importo: 4000, rosse: 0 }, { verso: 'B', tipo: 'fattura_pregressa', etichetta: 'Fatture registrate come pregresse', numero: 1, importo: 100000, rosse: 1 }],
    filtri: { verso: null, tipo: null, colore: null }, righe_filtrate: 3,
    righe: [riga({}), riga({ scrittura_id: 2, verso: 'A', data: '2027-01-16', esercizio_id: 9, esercizio: 'Esercizio 2026', protocollo: 'F24-2027-00001', categoria: 'f24', etichetta: 'Versamenti F24', importo: 4000 }),
        riga({ scrittura_id: 3, data: '2026-12-15', protocollo: null, categoria: 'fattura_pregressa', etichetta: 'Fatture registrate come pregresse', importo: 100000, rossa: true, nota: 'registrata come pregressa: nessun riepilogo la conta fra i costi' }),
        riga({ scrittura_id: 4, data: '2026-12-20', protocollo: 'FAT-2027-00002', categoria: 'fattura', etichetta: 'Fatture', importo: 20000, rossa: true, nota: 'costo del 2027 con la data del 2026' })],
    pagine: { current_page: 1, last_page: 1, per_page: 50, total: 3, from: 1, to: 3, nome: 'pagina_confine' },
    fuori_da_ogni_esercizio: { fuori: 0, nel_periodo: 0, prevale: false }, frase_norma: 'Il programma non ha una chiusura guidata dell\'esercizio…', rimedi: ['Le registrazioni del verso A…', 'Le registrazioni del verso B…'], ...extra,
});

let w: VueWrapper | null = null;
const monta = (a: Record<string, unknown> = {}, conGuide = false, lista: unknown[] = controlli) => {
    w?.unmount();
    const slot = { template: '<div><slot /></div>' };
    const guide = { props: ['guides'], template: '<div><p v-for="g in guides" :key="g.title" data-guida>{{ g.title }}: {{ g.description }}</p></div>' };
    w = mount(Pagina, {
        props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9, nome: 'Esercizio 2026' }, esercizi: [], controlli, esito: { frase: '1 torna, 2 non tornano, 1 da leggere', riga_fissa: 'I controlli verificano…' },
            anno_a_cavallo: anno(a), controlli: lista } as any,
        global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, PageHeaderGuide: conGuide ? guide : true } },
    });

    return w;
};
const testo = (s: string) => s.replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
afterEach(() => { w?.unmount(); w = null; get.mockReset(); post.mockReset(); });

/** Il controllo della banca: un conto, con l'estratto e la contabilità, e le sue cause. */
const banca = (extra: Record<string, unknown> = {}) => ({
    id: 'BC', nome: 'Il saldo della banca e la contabilità', titolo: 'L\'estratto contro il conto', sinistra: 465000, destra: 459000, esito: 'segnalazione',
    nota: 'Il conto «Banca principale» al 31/12/2026: …', rimedio: 'Qui sotto le possibili cause che il programma trova nei movimenti, ognuna con la correzione consigliata.', azione: 'nota',
    conti: 1, scritti: 1,
    banche: [{ cassa_id: 7, cassa: 'Banca principale', data: '2026-12-31', estratto: 465000, contabilita: 459000, differenza: 6000, piste: [
        { chiave: 'transito:5', tipo: 'transito', frase: 'Può dipendere da un movimento registrato in contabilità che la banca al 31/12/2026 non aveva ancora: pagamento fornitore del 30/12/2026.',
            correzione: { etichetta: 'Modifica la data del pagamento', rotta: 'gestionale.pagamenti-fornitori.edit', parametri: { condominio: 3, pagamento: 8 }, query: {} }, ignorata: null },
        { chiave: 'spese:2026-12-31:6000', tipo: 'spese_banca', frase: 'Può dipendere dalle spese della banca.',
            correzione: { etichetta: 'Registra la spesa', rotta: 'gestionale.regolazioni-immediate.create', parametri: { condominio: 3 }, query: { cassa_id: 7, importo: '60.00' } }, ignorata: null },
        { chiave: 'fondi:2026-12-31:6000', tipo: 'fondi', frase: 'Può dipendere dai fondi.', correzione: null, ignorata: { quando: '02/03/2027', utente: 'Anna', nota: 'Il fondo riserva' } },
    ] }],
    ...extra,
});

describe('la scheda «Controlli»', () => {
    test('il prospetto «chiusura e apertura» c\'è con il nuovo esercizio e il rendiconto terminato o approvato; senza, la scheda è quella di prima', () => {
        const prospetto = { da: { id: 9, nome: 'Esercizio 2026', anno: '2026', al: '2026-12-31' }, a: { id: 10, nome: 'Esercizio 2027', anno: '2027', dal: '2027-01-01' }, portato: false, da_guardare: 0,
            voci: [{ chiave: 'fornitori', etichetta: 'Fornitori, debiti aperti', prima: 245000, dopo: 245000, differenza: 0, torna: true, frase: null, href: null }], condomini: null };
        const con = monta({}, false, controlli);
        expect(con.find('[data-test="prospetto-chiusura-apertura"]').exists()).toBe(false);

        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, {
            props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9, nome: 'Esercizio 2026' }, esercizi: [], controlli, esito: { frase: '', riga_fissa: '' },
                anno_a_cavallo: anno(), con_il_prospetto: true, prospetto } as any,
            global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, PageHeaderGuide: true } },
        });
        expect(w.find('[data-test="prospetto-chiusura-apertura"]').text()).toContain('Fornitori, debiti aperti');
        // «Stampa» porta alla stampa del solo prospetto di questo esercizio.
        expect(w.get('[data-test="prospetto-stampa"]').attributes('href')).toBe('/gestionale.esercizi.rendiconto.prospetto.stampa/3/9');
    });

    test('i controlli: un\'uguaglianza con i suoi due numeri, un conteggio dove il controllo conta, il rimedio con il suo collegamento', () => {
        const p = monta();
        expect(testo(p.find('[data-controllo="R2"]').html())).toContain('€ 7.500,00 = € 7.500,00');
        expect(testo(p.find('[data-controllo="AC"]').html())).toContain('3 registrazioni oltre il confine');
        expect(testo(p.find('[data-controllo="GE"]').html())).toContain('1 fattura con voci di un\'altra gestione');
        expect(testo(p.find('[data-controllo="CR"]').html())).toContain('€ 4.206,00 ≠ € 4.131,00');
        expect(p.find('[data-controllo="CR"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/rendiconto/riepilogo-finanziario');
        expect(p.find('[data-controllo="AC"] a').attributes('href')).toBe('#anno-a-cavallo');
        expect(p.find('[data-test="riga-fissa"]').text()).toContain('I controlli verificano');
    });

    test('una riga «per sapere»: il suo esito, la frase, senza i due numeri né il fondo colorato, e il collegamento alla gestione, alla nuova gestione e ai millesimi della tabella', () => {
        const riga = (id: string, azione: string, parametro: string | null) => ({ id, nome: 'Le rate vanno oltre l\'esercizio', titolo: 'Le rate vanno oltre l\'esercizio', sinistra: 0, destra: 0, esito: 'per_sapere',
            nota: 'La gestione «Riscaldamento» non ha le date: le rate arrivano fino al 15/03/2027 e il conguaglio è − € 2.100,00 a testa.', breve: null, rimedio: null, azione, azione_parametro: parametro });
        const p = monta({}, false, [riga('PD-7', 'gestione', '7'), riga('PD-8', 'gestione-nuova', null), riga('PT-4', 'tabella', '4')]);
        const r = testo(p.find('[data-controllo="PD-7"]').html());
        expect(r).toContain('per sapere');
        expect(r).toContain('Solo per sapere');
        expect(r).toContain('le rate arrivano fino al 15/03/2027');
        expect(r).not.toContain('=');
        expect(p.find('[data-controllo="PD-7"]').classes()).not.toContain('bg-amber-50/60');
        expect(p.find('[data-controllo="PD-7"] [data-test="per-sapere-azione"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/gestioni/7/edit');
        expect(testo(p.find('[data-controllo="PD-7"] [data-test="per-sapere-azione"]').html())).toContain('Correggi le date della gestione');
        expect(p.find('[data-controllo="PD-8"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/gestioni/create');
        expect(p.find('[data-controllo="PT-4"] a').attributes('href')).toBe('/gestionale/3/tabelle/4/quote');
    });

    test('oltre il confine: i due versi, la tabella per tipo, la norma detta una volta, i rimedi; nessun pulsante «correggi»', () => {
        const a = monta().find('[data-test="anno-a-cavallo"]');
        expect(testo(a.find('[data-verso="B"]').html())).toContain('2 con la data di questo esercizio, scritte in un altro: 1 in rosso, 1 da leggere.');
        expect(testo(a.find('[data-test="per-tipo"] thead').html())).toContain('In rosso');
        expect(testo(a.find('[data-verso="B"]').html())).toContain('non contiene € 1.000,00 di costi');
        expect(a.findAll('[data-test="norma"]')).toHaveLength(1);
        expect(a.findAll('[data-test="rimedio"]')).toHaveLength(2);
        expect(testo(a.find('[data-test="per-tipo"]').html())).toContain('In un altro esercizio Fatture registrate come pregresse 1 1 € 1.000,00');
        expect(a.text().toLowerCase()).not.toContain('correggi');
    });

    test('«Apri nel Libro Giornale» porta al giornale dell\'esercizio in cui la registrazione sta, cercato sul suo protocollo; senza protocollo, alla scrittura', () => {
        const link = monta().findAll('[data-test="apri-giornale"]').map((l) => l.attributes('href'));
        expect(link).toEqual(['/gestionale/3/esercizi/12/scritture?search=INC-2027-00001', '/gestionale/3/esercizi/9/scritture?search=F24-2027-00001', '/gestionale/3/scritture/3',
            '/gestionale/3/esercizi/12/scritture?search=FAT-2027-00002']);
    });

    test('la riga di una fattura registrata come pregressa, vista dall\'esercizio della sua data (verso B), è in rosso e dice il vero: «pregressa», non «cambia la competenza»; una fattura sì', () => {
        const p = monta();
        const pregressa = testo(p.find('[data-scrittura="3"]').html());
        expect(pregressa).toContain('pregressa');
        expect(pregressa).toContain('nessun riepilogo la conta fra i costi');
        expect(pregressa).not.toContain('cambia la competenza');
        expect(testo(p.find('[data-scrittura="4"]').html())).toContain('cambia la competenza');
    });

    test('una fattura registrata come pregressa ha il suo segno in tutti e due i versi: in rosso nella pagina dell\'esercizio della sua data (verso B), da leggere, senza il fondo rosso, in quella dell\'esercizio in cui sta (verso A)', () => {
        const nota = 'registrata come pregressa: nessun riepilogo la conta fra i costi';
        const pregressa = { categoria: 'fattura_pregressa', etichetta: 'Fatture registrate come pregresse', protocollo: null, importo: 100000, nota };
        const p = monta({ numero: 4, righe_filtrate: 4, righe: [
            riga({ ...pregressa, scrittura_id: 10, verso: 'A', data: '2025-11-30', esercizio_id: 9, esercizio: 'Esercizio 2026', rossa: false }),
            riga({ ...pregressa, scrittura_id: 11, verso: 'B', data: '2026-12-15', rossa: true }),
            riga({ scrittura_id: 12, verso: 'B', data: '2026-12-20', categoria: 'fattura', etichetta: 'Fatture', rossa: true, nota: 'costo del 2027 con la data del 2026' }),
            riga({ scrittura_id: 13, verso: 'B', data: '2026-12-28' }),
        ] });
        const segno = (id: number) => p.find(`[data-scrittura="${id}"] [data-test="segno"]`);
        const daLeggere = p.find('[data-scrittura="10"]');
        const inRosso = p.find('[data-scrittura="11"]');

        // Il segno «pregressa» c'è su tutte e due, con la stessa nota, e nessuna dice «cambia la competenza».
        for (const id of [10, 11]) {
            expect(segno(id).text()).toBe('pregressa');
            expect(testo(p.find(`[data-scrittura="${id}"]`).html())).toContain(nota);
            expect(testo(p.find(`[data-scrittura="${id}"]`).html())).not.toContain('cambia la competenza');
        }
        expect(segno(12).text()).toBe('cambia la competenza');
        // Un\'altra riga da leggere (l\'incasso del 28/12) non ha segno: il segno è delle righe in rosso e della pregressa.
        expect(p.find('[data-scrittura="13"]').exists()).toBe(true);
        expect(segno(13).exists()).toBe(false);

        // Il rosso è solo della riga del verso B: il fondo e il segno. La riga da leggere ha il segno neutro, e ogni colore ha la sua coppia per il tema scuro.
        expect(inRosso.classes()).toContain('bg-rose-50/40');
        expect(segno(11).classes()).toEqual(expect.arrayContaining(['text-rose-700', 'dark:text-rose-400']));
        expect(daLeggere.classes()).not.toContain('bg-rose-50/40');
        expect(segno(10).classes()).not.toContain('text-rose-700');
        expect(segno(10).classes()).toEqual(expect.arrayContaining(['text-slate-500', 'dark:text-slate-400']));
    });

    test('i riquadri dicono in breve; dove la fattura registrata come pregressa è in rosso e dove è da leggere lo dice la guida', () => {
        const riquadri = monta({}, true).findAll('[data-guida]').map((g) => g.text());
        expect(riquadri).toEqual(['I controlli: Ogni riga confronta due cifre. Se non torna, dice che cosa fare.',
            'Oltre il confine: Le registrazioni con la data in un anno e scritte in un altro.', 'Resta a te: L\'estratto conto della banca e le fatture non registrate.']);
        const guida = readFileSync(resolve(process.cwd(), 'resources/js/components/guides/RendicontoControlliGuide.vue'), 'utf8');
        expect(guida).toContain('Una fattura registrata come pregressa è in rosso nell\'esercizio della sua data e da leggere in quello in cui sta, che non la conta come costo.');
        expect(guida).toContain('Un incasso di interessi o spese addebitati cambia le spese dell\'esercizio in cui sta');
    });

    test('il sottotitolo dice l\'esito senza gli zeri', () => {
        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, { props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9, nome: 'Esercizio 2026' }, esercizi: [], controlli,
            esito: { frase: '13 tornano, 1 non torna, 0 da leggere, 1 non calcolato', riga_fissa: '…' }, anno_a_cavallo: anno({}) } as any,
        global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, PageHeaderGuide: { props: ['pageSubtitle'], template: '<p data-sotto>{{ pageSubtitle }}</p>' } } } });
        expect(w.find('[data-sotto]').text()).toBe('Esercizio 2026: 13 tornano, 1 non torna, 1 non calcolato.');
    });

    test('i filtri chiedono al server le righe; quando sono più di una pagina, le pagine con i filtri scelti', async () => {
        const p = monta({ righe_filtrate: 120, filtri: { verso: 'A', tipo: 'incasso', colore: null }, pagine: { current_page: 2, last_page: 3, per_page: 50, total: 120, from: 51, to: 100, nome: 'pagina_confine' } });
        // I due filtri sono `v-select`: si sceglie con il loro evento, come fanno il mouse e la tastiera. Le voci dicono dove stanno, non «verso A».
        const menu = (nome: string) => p.findAllComponents(vSelect).find((c) => c.attributes('data-filtro') === nome)!;
        expect((menu('verso').props('options') as { nome: string }[]).map((v) => v.nome)).toEqual(['Scritte qui, con la data fuori', 'Di quest\'anno, scritte in un altro']);
        expect(menu('verso').text()).toContain('Scritte qui, con la data fuori');
        expect((menu('colore').props('options') as { nome: string }[]).map((v) => v.nome)).toEqual(['In rosso', 'Da leggere']);
        menu('colore').vm.$emit('update:modelValue', 'rosso');
        expect(get).toHaveBeenCalledWith('/gestionale/3/esercizi/9/rendiconto/controlli', { verso: 'A', tipo: 'incasso', colore: 'rosso' }, expect.objectContaining({ only: ['anno_a_cavallo'] }));
        const pagine = p.find('[data-test="pagine-confine"]');
        expect(testo(pagine.html())).toContain('Righe 51–100 di 120');
        expect(pagine.findAll('a').map((l) => [l.text(), l.attributes('href')])).toEqual([
            ['Precedenti', '/gestionale/3/esercizi/9/rendiconto/controlli?verso=A&tipo=incasso&per_page=50&pagina_confine=1'],
            ['Successive', '/gestionale/3/esercizi/9/rendiconto/controlli?verso=A&tipo=incasso&per_page=50&pagina_confine=3'],
        ]);
        expect(p.text()).not.toContain('con i filtri si leggono le altre');
        expect(monta().find('[data-test="pagine-confine"]').exists()).toBe(false);
    });

    test('le pagine portano le righe per pagina scelte: con 20 righe per pagina «Successive» apre la pagina 2 da 20, non da 50', () => {
        const p = monta({ righe_filtrate: 80, pagine: { current_page: 1, last_page: 4, per_page: 20, total: 80, from: 1, to: 20, nome: 'pagina_confine' } });
        expect(p.find('[data-test="pagine-confine"]').findAll('a').map((l) => [l.text(), l.attributes('href')])).toEqual([
            ['Successive', '/gestionale/3/esercizi/9/rendiconto/controlli?per_page=20&pagina_confine=2'],
        ]);
    });

    test('una pagina dopo l\'ultima lo dice, con il collegamento alla prima, e non dice che non ci sono registrazioni; una pagina vuota per i filtri sì', () => {
        // Con più pagine: la pagina 4 di 3 (le righe 31–80 non esistono più), 30 righe per pagina.
        const oltre = monta({ righe: [], righe_filtrate: 80, pagine: { current_page: 4, last_page: 3, per_page: 30, total: 80, from: null, to: null, nome: 'pagina_confine' } });
        expect(testo(oltre.find('[data-test="elenco"]').html())).toContain('Questa pagina è dopo l\'ultima.');
        expect(testo(oltre.text())).not.toContain('Nessuna registrazione con questi filtri');
        expect(testo(oltre.find('[data-test="pagine-confine"]').html())).not.toContain('Righe');
        expect(oltre.find('[data-test="dopo-l-ultima"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/rendiconto/controlli?per_page=30&pagina_confine=1');
        expect(oltre.find('[data-test="pagine-confine"]').findAll('a').map((l) => l.text())).toEqual(['Precedenti']);

        // Con una pagina sola (la barra non c'è): la riga lo dice lo stesso.
        const una = monta({ righe: [], righe_filtrate: 30, filtri: { verso: 'A', tipo: null, colore: null }, pagine: { current_page: 2, last_page: 1, per_page: 50, total: 30, from: null, to: null, nome: 'pagina_confine' } });
        expect(testo(una.find('[data-test="elenco"]').html())).toContain('Questa pagina è dopo l\'ultima.');
        expect(una.find('[data-test="dopo-l-ultima"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/rendiconto/controlli?verso=A&per_page=50&pagina_confine=1');

        // Nessuna riga per i filtri, alla prima pagina: è vero che non ce ne sono.
        const vuota = monta({ righe: [], righe_filtrate: 0, filtri: { verso: 'B', tipo: 'f24', colore: null }, pagine: { current_page: 1, last_page: 1, per_page: 50, total: 0, from: null, to: null, nome: 'pagina_confine' } });
        expect(testo(vuota.find('[data-test="elenco"]').html())).toContain('Nessuna registrazione con questi filtri');
        expect(vuota.find('[data-test="dopo-l-ultima"]').exists()).toBe(false);
    });

    test('Coda 561 — la guida dei controlli non dice che alcuni non compaiono: sono sempre tutti', () => {
        const guida = testo(monta({}, true).findAll('[data-guida]').map((g) => g.text()).find((t) => t.startsWith('I controlli:')) ?? '');

        expect(guida).toContain('Ogni riga confronta due cifre. Se non torna, dice che cosa fare.');
        expect(guida).not.toContain('non può eseguire');
        expect(guida).not.toContain('non compaiono');
    });
});

describe('i controlli del conguaglio', () => {
    const tre = [
        { id: 'CG', nome: 'Il conguaglio divide le spese dell\'esercizio', titolo: '…', sinistra: 432345, destra: 432345, segno: '=', esito: 'quadra', nota: 'Spese divise fra le persone € 4.200,00 …', rimedio: null, azione: null },
        { id: 'CU', nome: 'Ogni unità ha la sua parte', titolo: '…', sinistra: 1, destra: 3, esito: 'non_quadra', nota: 'Un\'unità non torna: Int. U2 …', rimedio: 'Controlla le date dei titolari dell\'unità.', azione: 'titolari', azione_parametro: '12' },
        { id: 'CB', nome: 'Le quote tornano con il riparto', titolo: '…', sinistra: 2, destra: 3, esito: 'non_quadra', nota: '2 unità non tornano …', rimedio: 'Apri il piano.', azione: 'piano', azione_parametro: '40' },
    ];
    const montaTre = (lista: Record<string, unknown>[]) => {
        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, {
            props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9, nome: 'Esercizio 2026' }, esercizi: [], controlli: lista, esito: { frase: '…', riga_fissa: '…' },
                anno_a_cavallo: anno() } as any,
            global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, PageHeaderGuide: true } },
        });

        return w;
    };

    test('la 8.3 con le cifre; i due per unità con quante non tornano su quante; il rimedio porta ai titolari dell\'unità e al piano', () => {
        const p = montaTre(tre);
        const testoDi = (id: string) => p.find(`[data-controllo="${id}"]`).text().replace(/\s+/g, ' ');
        expect(testoDi('CG')).toContain('€ 4.323,45 = € 4.323,45');
        expect(testoDi('CU')).toContain('1 unità su 3 non torna');
        expect(testoDi('CB')).toContain('2 unità su 3 non tornano');
        expect(p.find('[data-controllo="CU"] a').attributes('href')).toBe('/gestionale/3/immobili/12/anagrafiche');
        expect(p.find('[data-controllo="CU"] a').text()).toContain('Apri i titolari dell\'unità');
        expect(p.find('[data-controllo="CB"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/piani-rate/40');
    });

    test('senza la lettura i tre ci sono, non calcolati, senza cifre e senza il fondo giallo', () => {
        const nonLetti = tre.map((c) => ({ ...c, sinistra: 0, destra: 0, esito: 'non_calcolato', rimedio: null, azione: null, non_letto: true, nota: 'Questo controllo legge il conguaglio per persona, che qui non si calcola.' }));
        const p = montaTre(nonLetti);
        for (const id of ['CG', 'CU', 'CB']) {
            const riga = p.find(`[data-controllo="${id}"]`);
            const t = riga.text().replace(/\s+/g, ' ');
            expect(t).toContain('non calcolato');
            expect(t).not.toContain('da leggere');
            expect(riga.classes().join(' ')).not.toContain('bg-amber');
            expect(t).toContain('—');
            expect(t).not.toContain('€ 0,00');
        }
    });
});

describe('il controllo della banca', () => {
    test('senza un conto in banca, o senza il saldo della banca, dice che cosa manca e non due cifre a zero; accanto, «Scrivi il saldo della banca» apre la nota sul campo di quel conto', () => {
        const senzaConti = monta({}, false, [banca({ esito: 'quadra', sinistra: 0, destra: 0, conti: 0, scritti: 0, banche: [], rimedio: null, azione: null })]).find('[data-controllo="BC"]');
        expect(testo(senzaConti.html())).toContain('nessun conto in banca');
        expect(testo(senzaConti.html())).not.toContain('€ 0,00 = € 0,00');
        expect(senzaConti.find('[data-scrivi-saldo]').exists()).toBe(false);
        const senzaSaldo = { cassa_id: 7, cassa: 'Banca principale', data: '2026-12-31', estratto: null, contabilita: 459000, differenza: null, piste: [] };
        const senzaEstratto = monta({}, false, [banca({ esito: 'non_calcolato', sinistra: 0, destra: 0, scritti: 0, banche: [senzaSaldo],
            rimedio: 'Scrivi nella nota sintetica il saldo che leggi sull\'estratto conto che ti manda la banca.' })]).find('[data-controllo="BC"]');
        expect(testo(senzaEstratto.html())).toContain('saldo della banca non scritto');
        expect(testo(senzaEstratto.html())).toContain('non calcolato');
        const scrivi = senzaEstratto.get('[data-scrivi-saldo="7"]');
        expect(scrivi.text()).toBe('Scrivi il saldo della banca');
        expect(scrivi.attributes('href')).toBe('/gestionale/3/esercizi/9/rendiconto/nota?banca=7');
        // Un collegamento solo: il generico «Apri la nota sintetica» non si ripete sotto.
        expect(senzaEstratto.findAll('a').filter((a) => a.text().includes('Apri la nota sintetica'))).toHaveLength(0);
        // Con due conti senza il saldo, uno per conto, con il suo nome.
        const unoSuDue = monta({}, false, [banca({ esito: 'non_calcolato', sinistra: 0, destra: 0, conti: 2, scritti: 1, banche: [
            { ...senzaSaldo, estratto: 465000, differenza: 0 }, { ...senzaSaldo, cassa_id: 9, cassa: 'Banca seconda' }] })]).find('[data-controllo="BC"]');
        expect(testo(unoSuDue.html())).toContain('saldo della banca scritto per 1 conto su 2');
        expect(unoSuDue.findAll('[data-scrivi-saldo]').map((a) => a.attributes('data-scrivi-saldo'))).toEqual(['9']);
        const dueSenza = monta({}, false, [banca({ esito: 'non_calcolato', sinistra: 0, destra: 0, conti: 2, scritti: 0, banche: [senzaSaldo, { ...senzaSaldo, cassa_id: 9, cassa: 'Banca seconda' }] })])
            .find('[data-controllo="BC"]');
        expect(dueSenza.findAll('[data-scrivi-saldo]').map((a) => a.text())).toEqual(['Scrivi il saldo della banca di «Banca principale»', 'Scrivi il saldo della banca di «Banca seconda»']);
        expect(testo(senzaEstratto.html())).not.toMatch(/estratto non scritto|nell'estratto/);
    });

    test('una differenza: il conto con le due cifre, le possibili cause con la correzione consigliata, le ignorate con la loro nota', () => {
        const b = monta({}, false, [banca()]).find('[data-controllo="BC"]');
        expect(testo(b.find('[data-banca="7"]').html())).toContain('Banca principale al 31/12/2026: secondo la banca € 4.650,00, registrato in KondoManager € 4.590,00; la differenza è € 60,00, in più secondo la banca.');
        // Con i fondi, la contabilità dice le sue due parti.
        const conFondi = monta({}, false, [banca({ banche: [{ cassa_id: 7, cassa: 'Banca principale', data: '2026-12-31', estratto: 465000, contabilita: 459000, sul_conto: 409000,
            nei_fondi: 50000, differenza: 6000, piste: [] }] })]).find('[data-banca="7"]');
        expect(testo(conFondi.html())).toContain('registrato in KondoManager € 4.590,00 (€ 4.090,00 sul conto e € 500,00 nei fondi); la differenza è € 60,00');
        expect(b.find('[data-pista="transito:5"] [data-test="correzione"]').attributes('href')).toBe('/gestionale.pagamenti-fornitori.edit/3/8');
        expect(b.find('[data-pista="transito:5"] [data-test="correzione"]').text()).toContain('Modifica la data del pagamento');
        expect(b.find('[data-pista="spese:2026-12-31:6000"] [data-test="correzione"]').attributes('href')).toBe('/gestionale.regolazioni-immediate.create/3?cassa_id=7&importo=60.00');
        // La causa ignorata non è fra le aperte: dice quando, chi e perché, e si riapre.
        expect(b.find('[data-pista="fondi:2026-12-31:6000"]').exists()).toBe(false);
        expect(testo(b.find('[data-ignorata="fondi:2026-12-31:6000"]').html())).toContain('Ignorata il 02/03/2027 da Anna: Il fondo riserva');
        expect(testo(b.html())).not.toMatch(/errore|sbagliat/i);
    });

    test('«Ignora» chiede la nota prima di mandarla; «Riapri» la riapre', async () => {
        const b = monta({}, false, [banca()]).find('[data-controllo="BC"]');
        await b.find('[data-pista="transito:5"] [data-test="ignora"]').trigger('click');
        await b.find('[data-test="conferma-ignora"]').trigger('click');
        expect(post).not.toHaveBeenCalled();
        expect(b.find('[data-test="errore-ignora"]').text()).toContain('Scrivi perché la ignori');
        await b.find('[data-test="nota-ignora"]').setValue('  Assegno non ancora incassato ');
        await b.find('[data-test="conferma-ignora"]').trigger('click');
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/gestionale.esercizi.rendiconto.controlli.banca.ignora/3/9');
        expect(post.mock.calls[0][1]).toEqual({ cassa_id: 7, chiave: 'transito:5', nota: 'Assegno non ancora incassato' });
        await b.find('[data-ignorata="fondi:2026-12-31:6000"] [data-test="riapri"]').trigger('click');
        expect(post.mock.calls[1][0]).toBe('/gestionale.esercizi.rendiconto.controlli.banca.riapri/3/9');
        expect(post.mock.calls[1][1]).toEqual({ cassa_id: 7, chiave: 'fondi:2026-12-31:6000' });
    });

    test('una differenza senza cause trovate nei movimenti: lo dice, e porta al registro di contabilità', () => {
        const b = monta({}, false, [banca({ banche: [{ cassa_id: 7, cassa: 'Banca principale', data: '2026-12-31', estratto: 465000, contabilita: 459000, differenza: 6000, piste: [] }] })])
            .find('[data-controllo="BC"]');
        expect(b.find('[data-test="nessuna-causa"]').text()).toContain('il programma non trova una causa con questo importo');
        expect(b.find('[data-test="nessuna-causa"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/registro-contabilita');
    });
});

describe('la guida della scheda', () => {
    test('il pulsante «Guida» dell\'intestazione, uno solo, apre la guida della scheda «Controlli»', async () => {
        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, {
            props: { condominio: { id: 3, nome: 'Via Roma' }, condomini: [], esercizio: { id: 9, nome: 'Esercizio 2026' }, esercizi: [], controlli, esito: { frase: '1 torna, 2 non tornano, 1 da leggere', riga_fissa: 'I controlli verificano…' }, anno_a_cavallo: anno() } as any,
            global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot,
                PageHeaderGuide: { props: { hasTextGuide: Boolean, textGuideTitle: String }, emits: ['open-text-guide'],
                template: '<div><button v-if="hasTextGuide" type="button" data-testid="apri-guida" @click="$emit(\'open-text-guide\')">{{ textGuideTitle }}</button><slot name="actions" /></div>' },
                RendicontoControlliGuide: { props: ['open'], template: '<div v-if="open" data-testid="guida-aperta" />' } } },
        });
        expect(w.find('[data-testid="guida-aperta"]').exists()).toBe(false);
        expect(w.findAll('button').filter((b) => b.text().trim() === 'Guida')).toHaveLength(1);
        const pulsante = w.get('[data-testid="apri-guida"]');
        expect(pulsante.text().trim()).toBe('Guida');
        await pulsante.trigger('click');
        expect(w.find('[data-testid="guida-aperta"]').exists()).toBe(true);
    });
});

describe('«Casse reali sotto zero» con i fondi dentro', () => {
    test('la parte libera sotto zero, con il conto sopra zero, è un avviso a parte: il conteggio lo dice accanto alle casse, la frase e il rimedio sono i suoi', () => {
        const cn = { id: 'CN', nome: 'Casse reali sotto zero', titolo: 'Nessuna banca (con i fondi dentro) o cassa contanti sotto zero, in nessun giorno dell\'esercizio',
            sinistra: 0, destra: 0, liberi: 1, esito: 'segnalazione', azione: 'giroconti',
            nota: 'Il conto «Conto corrente» con i suoi fondi non è mai sceso sotto zero, ma la sua parte libera sì: € -300,00 il 01/06/2026. Vuol dire che un pagamento ha usato il denaro di un fondo, che sta sullo stesso conto.',
            rimedio: 'Di solito è un pagamento fatto con il denaro di un fondo senza il giroconto prima.' };
        const r = monta({}, false, [cn]).find('[data-controllo="CN"]');
        expect(testo(r.html())).toContain('0 casse sotto zero; 1 parte libera sotto zero');
        expect(testo(r.html())).toContain('da leggere');
        expect(testo(r.html())).toContain('Vuol dire che un pagamento ha usato il denaro di un fondo');
        expect(r.find('a').text()).toContain('Vai ai giroconti');
        const senza = monta({}, false, [{ ...cn, liberi: 0, esito: 'quadra', nota: 'Banca e contanti non sono mai scesi sotto zero, giorno per giorno.', rimedio: null, azione: null }])
            .find('[data-controllo="CN"]');
        expect(testo(senza.html())).toContain('0 casse sotto zero');
        expect(testo(senza.html())).not.toContain('parte libera');
    });
});
