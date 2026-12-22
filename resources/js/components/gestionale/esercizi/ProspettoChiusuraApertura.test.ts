// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il prospetto «chiusura e apertura» (decisioni 1304 e 1314): le voci una accanto all'altra, le righe che non tornano in giallo con la frase e il
 * collegamento, i condòmini che non tornano e «Mostra tutti» senza chiamare il server.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', () => ({ Link: { props: ['href'], template: '<a :href="href"><slot /></a>' }, router: { get: vi.fn(), post: vi.fn() } }));
// Il menu «Stampa» (Coda 1116) come blocchi semplici: le voci si leggono senza aprirlo.
vi.mock('@/components/ui/dropdown-menu', () => {
    const pezzo = { template: '<div><slot /></div>' };
    return { DropdownMenu: pezzo, DropdownMenuContent: pezzo, DropdownMenuItem: pezzo, DropdownMenuTrigger: pezzo };
});

const Prospetto = (await import('./ProspettoChiusuraApertura.vue')).default;

const voce = (chiave: string, etichetta: string, prima: number | null, dopo: number | null, extra: Record<string, unknown> = {}) => ({
    chiave, etichetta, prima, dopo, differenza: prima === null || dopo === null ? null : dopo - prima, torna: dopo === null || dopo === prima, frase: null, href: null, ...extra });
const persona = (id: number, nome: string, approvato: number, portato: number | null, oggi: number, causa: string | null = null) => ({
    anagrafica_id: id, nome, unita: `Interno ${id}`, approvato, portato, oggi, torna: (portato === null || portato === approvato) && oggi === approvato, causa });

const prospetto = (extra: Record<string, unknown> = {}) => ({
    da: { id: 9, nome: 'Esercizio 2026', anno: '2026', al: '2026-12-31' }, a: { id: 10, nome: 'Esercizio 2027', anno: '2027', dal: '2027-01-01' }, portato: false, da_guardare: 2,
    voci: [
        voce('banca_cassa', 'Banca e cassa', 1243055, 1243055), voce('fondi', 'Fondi', 410000, 410000),
        voce('fornitori', 'Fornitori, debiti aperti', 245000, 253420, { frase: 'La fattura Iren n. 7 di € 84,20 è datata il 30/12/2026 ed è registrata nel 2027.', href: '/admin/gestionale/3/fatture/5' }),
        voce('condomini_debito', 'Condòmini, a debito', 194000, 194000), voce('condomini_credito', 'Condòmini, a credito', 31000, 31000), voce('condomini_netto', 'Condòmini, netto', 163000, 163000),
    ],
    condomini: { totale: 3, non_tornano: 1, frase: null, righe: [
        persona(3, 'Rossi', 12000, 12000, 13500, 'Nel 2027 passa la cifra approvata. I € 15,00 in più di oggi restano nel 2026: sono registrazioni fatte dopo la versione approvata.'),
        persona(5, 'Galli', 6000, 6000, 6000), persona(7, 'Bianchi', 0, 0, 0)] },
    ...extra,
});

let w: VueWrapper | null = null;
const monta = (p = prospetto()) => (w = mount(Prospetto, { props: { prospetto: p as never } }));
// Le celle di una tabella a griglia sono span vicini: si leggono con uno spazio fra l'una e l'altra.
const testo = (el: { findAll: (s: string) => { text: () => string }[] }) => el.findAll(':scope > span').map((c) => c.text()).join(' ').replace(/\s+/g, ' ').trim();
afterEach(() => { w?.unmount(); w = null; });

describe('il prospetto «chiusura e apertura»', () => {
    test('le voci in colonna: il 31/12, il 01/01 e la differenza; solo la riga che non torna è in giallo, con la frase e il collegamento', () => {
        const p = monta();

        expect(p.find('[data-test="prospetto-spiegazione"]').text().replace(/\s+/g, ' ')).toContain('Il 31/12/2026 letto dal 2026, il 01/01/2027 letto dal 2027.');
        expect(testo(p.find('[data-test="prospetto-tabella"]'))).toContain('Banca e cassa € 12.430,55 € 12.430,55 € 0,00');
        expect(testo(p.find('[data-test="prospetto-tabella"]'))).toContain('Fornitori, debiti aperti € 2.450,00 € 2.534,20 + € 84,20');
        expect(p.find('[data-differenza="fornitori"]').classes()).toContain('text-amber-700');
        expect(p.find('[data-differenza="fondi"]').classes()).not.toContain('text-amber-700');
        expect(p.find('[data-frase="fornitori"]').text()).toContain('La fattura Iren n. 7 di € 84,20 è datata il 30/12/2026');
        expect(p.find('[data-frase="fornitori"] a').attributes('href')).toBe('/admin/gestionale/3/fatture/5');
        expect(p.find('[data-test="prospetto-da-guardare"]').text()).toBe('2 da guardare');
        // I condòmini: a debito, a credito e netto, mai un totale solo.
        expect(p.find('[data-voce="condomini_debito"]').exists() && p.find('[data-voce="condomini_credito"]').exists() && p.find('[data-voce="condomini_netto"]').exists()).toBe(true);
    });

    test('i condòmini che non tornano: 1 su 3, con le tre cifre e la causa; «Mostra tutti» li apre senza chiamare il server', async () => {
        const p = monta();

        expect(p.find('[data-test="prospetto-conteggio"]').text()).toBe('I condòmini che non tornano: 1 su 3');
        expect(testo(p.find('[data-test="prospetto-condomini"]'))).toContain('Rossi, Interno 3 € 120,00 € 120,00 € 135,00');
        expect(p.find('[data-causa="3"]').text()).toContain('I € 15,00 in più di oggi restano nel 2026');
        expect(p.find('[data-condomino="5"]').exists()).toBe(false);

        await p.find('[data-test="prospetto-mostra-tutti"]').trigger('click');
        expect(p.find('[data-condomino="5"]').exists() && p.find('[data-condomino="7"]').exists()).toBe(true);
        expect(p.find('[data-test="prospetto-mostra-tutti"]').text()).toBe('Mostra solo quelli che non tornano');
        const { router } = await import('@inertiajs/vue3');
        expect(router.get).not.toHaveBeenCalled();
    });

    test('una scelta del clic che sposta una parte all\'inquilino: la frase grigia, e il giallo solo sulla cifra che non torna con lo spostamento', () => {
        const frase = 'le due differenze, a debito e a credito, sono la parte dell\'inquilino senza rate che passa con la scelta del clic; i condòmini, qui sotto, dicono chi.';
        const p = monta(prospetto({ voci: [voce('condomini_debito', 'Condòmini, a debito', 0, 9000, { torna: true, frase }), voce('condomini_credito', 'Condòmini, a credito', 2000, 11000, { torna: true })],
            condomini: { totale: 2, non_tornano: 1, frase: null, righe: [
                { ...persona(5, 'Galli', -600, -9600, -600, 'Con la scelta «All\'inquilino» del clic, € 90,00 passano da Galli a Verdi.'), attesa: -9600, torna: false },
                { ...persona(7, 'Verdi', 0, 9000, 9000, 'Con la scelta «All\'inquilino» del clic, € 90,00 passano da Galli a Verdi.'), attesa: 9000, torna: true }] } }));

        const frasi = p.findAll('[data-frase]');
        expect(frasi).toHaveLength(1);
        expect(frasi[0].classes()).toContain('bg-slate-50');
        const [, , nel, oggi] = p.find('[data-condomino="5"]').element.parentElement!.querySelectorAll('[data-condomino="5"], [data-condomino="5"] ~ span') as unknown as HTMLElement[];
        expect(nel.className).not.toContain('text-amber-700');
        expect(oggi.className).toContain('text-amber-700');
    });

    test('tutto torna: il segno «Torna», nessuna frase, e i condòmini si possono aprire lo stesso', () => {
        const p = monta(prospetto({ da_guardare: 0, voci: prospetto().voci.map((v) => ({ ...v, dopo: v.prima, differenza: 0, torna: true, frase: null })),
            condomini: { totale: 2, non_tornano: 0, frase: null, righe: [persona(3, 'Rossi', 100, 100, 100), persona(5, 'Galli', 0, 0, 0)] } }));

        expect(p.find('[data-test="prospetto-torna"]').exists()).toBe(true);
        expect(p.find('[data-test="prospetto-da-guardare"]').exists()).toBe(false);
        expect(p.findAll('[data-frase]')).toHaveLength(0);
        expect(p.find('[data-test="prospetto-conteggio"]').text()).toBe('Tutti i 2 condòmini tornano');
    });

    test('il riporto rinviato: la colonna del nuovo anno è un trattino e la frase dice perché; dopo il clic la nota dice che è ciò che ha scritto', async () => {
        const rinviato = monta(prospetto({ voci: prospetto().voci.slice(0, 3), condomini: { totale: 1, non_tornano: 0, frase: 'Il conguaglio non è riportato: il riparto aspetta.', righe: [persona(3, 'Rossi', 100, null, 100)] } }));
        await rinviato.find('[data-test="prospetto-mostra-tutti"]').trigger('click');
        expect(testo(rinviato.find('[data-test="prospetto-condomini"]'))).toContain('Rossi, Interno 3 € 1,00 — € 1,00');
        expect(rinviato.find('[data-test="prospetto-frase-condomini"]').text()).toBe('Il conguaglio non è riportato: il riparto aspetta.');
        // Con la frase del server la colonna è fatta di trattini: la nota non dice che cosa il riporto scriverà (scettico della Coda 1102).
        expect(rinviato.find('[data-test="prospetto-nota-colonna"]').exists()).toBe(false);
        expect(rinviato.text()).not.toContain('Prima del clic');
        expect(rinviato.find('[data-test="prospetto-conteggio"]').text()).toBe('Il condòmino torna');

        const dopo = monta(prospetto({ portato: true }));
        expect(dopo.find('[data-test="prospetto-nota-colonna"]').text()).toBe('La colonna «Nel 2027» è ciò che il riporto ha scritto.');
    });

    test('Coda 1102: la nota sulla colonna «Nel 2027» sta sotto la tabella dei condòmini, e solo quando la tabella si vede', async () => {
        const nota = 'Prima del clic la colonna «Nel 2027» è ciò che il riporto scriverà.';

        // Tutti tornano e nessuno ha aperto «Mostra tutti»: la tabella non c'è, e la nota nemmeno.
        const tornano = monta(prospetto({ condomini: { totale: 2, non_tornano: 0, frase: null, righe: [persona(3, 'Rossi', 100, 100, 100), persona(5, 'Galli', 0, 0, 0)] } }));
        expect(tornano.find('[data-test="prospetto-condomini"]').exists()).toBe(false);
        expect(tornano.text()).not.toContain('«Nel 2027»');
        await tornano.find('[data-test="prospetto-mostra-tutti"]').trigger('click');
        expect(tornano.find('[data-test="prospetto-nota-colonna"]').text()).toBe(nota);

        // Con la tabella, la nota viene subito dopo, prima di «Mostra tutti».
        const conTabella = monta();
        const blocco = conTabella.find('[data-test="prospetto-condomini"]').element.parentElement!;
        expect(blocco.nextElementSibling?.getAttribute('data-test')).toBe('prospetto-nota-colonna');

        // Senza i condòmini (nessuna versione approvata) la colonna non c'è, e la nota nemmeno.
        expect(monta(prospetto({ condomini: null })).text()).not.toContain('«Nel 2027»');
    });

    test('senza una versione approvata non ci sono i condòmini; la fascia si chiude e si riapre', async () => {
        const p = monta(prospetto({ condomini: null, voci: prospetto().voci.slice(0, 3) }));

        expect(p.find('[data-test="prospetto-conteggio"]').exists()).toBe(false);
        await p.find('[data-test="prospetto-intestazione"]').trigger('click');
        expect(p.find('[data-test="prospetto-tabella"]').exists()).toBe(false);
        await p.find('[data-test="prospetto-intestazione"]').trigger('click');
        expect(p.find('[data-test="prospetto-tabella"]').exists()).toBe(true);
    });
});

describe('le cifre negative', () => {
    test('si scrivono con il meno davanti all\'euro, nella colonna dei condòmini e in «Condòmini, netto»', () => {
        const p = monta(prospetto({
            voci: [voce('condomini_netto', 'Condòmini, netto', -7800, -7800)],
            condomini: { totale: 1, non_tornano: 1, frase: null, righe: [persona(3, 'Rossi', -7800, -7800, 12000)] },
        }));

        expect(testo(p.find('[data-test="prospetto-tabella"]'))).toContain('Condòmini, netto − € 78,00 − € 78,00');
        expect(testo(p.find('[data-test="prospetto-condomini"]'))).toContain('Rossi, Interno 3 − € 78,00 − € 78,00 € 120,00');
        expect(p.text()).not.toContain('€ -');
    });
});


describe('«Stampa» del prospetto', () => {
    const STAMPA = '/admin/gestionale/3/esercizi/9/rendiconto/prospetto-chiusura-apertura/stampa';

    test('senza i condòmini (nessuna versione approvata) c\'è «Stampa» accanto al badge: un collegamento che apre il PDF in una scheda nuova e non chiude il prospetto', async () => {
        const p = mount(Prospetto, { props: { prospetto: prospetto({ condomini: null }) as never, stampa: STAMPA } });
        w = p;
        const a = p.get('[data-test="prospetto-stampa"]');

        expect(a.element.tagName).toBe('A');
        expect(a.text()).toBe('Stampa');
        expect(a.attributes('href')).toBe(STAMPA);
        expect(a.attributes('target')).toBe('_blank');
        expect(a.element.closest('button')).toBeNull();
        expect(p.find('[data-test="prospetto-menu-stampa"]').exists()).toBe(false);
        expect(p.find('[data-test="prospetto-da-guardare"]').exists()).toBe(true);

        await a.trigger('click');
        expect(p.find('[data-test="prospetto-tabella"]').exists()).toBe(true);
    });

    test('senza l\'indirizzo il pulsante non c\'è; il clic sul titolo apre e chiude come prima', async () => {
        const p = monta();
        expect(p.find('[data-test="prospetto-stampa"]').exists()).toBe(false);

        await p.get('[data-test="prospetto-intestazione"]').trigger('click');
        expect(p.find('[data-test="prospetto-tabella"]').exists()).toBe(false);
    });
});

describe('«Stampa» con la scelta delle righe (Coda 1116)', () => {
    const STAMPA = '/admin/gestionale/3/esercizi/9/rendiconto/prospetto-chiusura-apertura/stampa';
    // 40 condòmini: 2 non tornano, 23 devono, 15 sono a credito (le righe mostrate bastano per la pagina: i numeri li dà il server).
    const quaranta = (extra: Record<string, unknown> = {}) => prospetto({ condomini: { totale: 40, non_tornano: 2, frase: null, chi_deve: 23, a_credito: 15, righe: [
        persona(3, 'Rossi', 12000, 12000, 13500, 'Oggi € 15,00 in più.'), persona(4, 'Neri', -7800, -7800, -6000, 'Oggi € 18,00 in meno.'), persona(5, 'Galli', 6000, 6000, 6000)], ...extra } });
    const conMenu = (p = quaranta()) => (w = mount(Prospetto, { props: { prospetto: p as never, stampa: STAMPA } }));
    const voci = (p: VueWrapper) => p.findAll('[data-scelta]').map((a) => ({ scelta: a.attributes('data-scelta'), testo: a.text().replace(/\s+/g, ' ').trim(), href: a.attributes('href'), spunta: a.attributes('data-spunta') !== undefined }));

    test('quattro voci con la riga sotto, ognuna con il suo indirizzo, in una scheda nuova; niente pulsante semplice', () => {
        const p = conMenu();

        expect(p.get('[data-test="prospetto-menu-stampa"]').text()).toBe('Stampa');
        expect(p.find('[data-test="prospetto-stampa"]').exists()).toBe(false);
        expect(voci(p)).toEqual([
            { scelta: 'non_tornano', testo: 'Solo chi non torna2 righe, con i totali di tutti i 40', href: `${STAMPA}?righe=non_tornano`, spunta: true },
            { scelta: 'tutti', testo: 'Tutti i condòminile 40 righe', href: STAMPA, spunta: false },
            { scelta: 'chi_deve', testo: 'Solo chi deve23 righe, con i totali di tutti i 40', href: `${STAMPA}?righe=chi_deve`, spunta: false },
            { scelta: 'a_credito', testo: 'Solo chi è a credito15 righe, con i totali di tutti i 40', href: `${STAMPA}?righe=a_credito`, spunta: false },
        ]);
        expect(p.findAll('[data-scelta]').every((a) => a.attributes('target') === '_blank')).toBe(true);
    });

    test('la spunta segue «Mostra tutti»: aperto, è su «Tutti i condòmini»; chiuso di nuovo, torna su «Solo chi non torna»', async () => {
        const p = conMenu();
        const spuntata = () => voci(p).filter((v) => v.spunta).map((v) => v.scelta);
        expect(spuntata()).toEqual(['non_tornano']);

        await p.get('[data-test="prospetto-mostra-tutti"]').trigger('click');
        expect(spuntata()).toEqual(['tutti']);
        expect(p.get('[data-scelta="tutti"]').attributes('aria-current')).toBe('true');

        await p.get('[data-test="prospetto-mostra-tutti"]').trigger('click');
        expect(spuntata()).toEqual(['non_tornano']);
    });

    test('le voci che stamperebbero zero righe non ci sono: tornano tutti e nessuno è a credito, restano «Tutti» (spuntata) e «Solo chi deve»', () => {
        const p = conMenu(quaranta({ non_tornano: 0, chi_deve: 40, a_credito: 0, righe: [persona(5, 'Galli', 6000, 6000, 6000)] }));

        expect(voci(p).map((v) => [v.scelta, v.spunta])).toEqual([['tutti', true], ['chi_deve', false]]);
    });

    test('con una voce sola resta il pulsante di prima: tutti a zero, «Stampa» stampa tutte le righe', () => {
        const p = conMenu(quaranta({ totale: 2, non_tornano: 0, chi_deve: 0, a_credito: 0, righe: [persona(5, 'Galli', 0, 0, 0), persona(7, 'Bianchi', 0, 0, 0)] }));

        expect(p.find('[data-test="prospetto-menu-stampa"]').exists()).toBe(false);
        expect(p.get('[data-test="prospetto-stampa"]').attributes('href')).toBe(STAMPA);
    });

    test('un condòmino solo: la riga sotto non dice «di tutti i 1»', () => {
        const p = conMenu(prospetto({ condomini: { totale: 1, non_tornano: 1, frase: null, chi_deve: 1, a_credito: 0, righe: [persona(3, 'Rossi', 12000, 12000, 13500, 'Oggi € 15,00 in più.')] } }));

        expect(voci(p).map((v) => v.testo)).toEqual(['Solo chi non torna1 riga', 'Tutti i condòminila riga', 'Solo chi deve1 riga']);
    });
});
