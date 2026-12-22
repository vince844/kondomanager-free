// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le correzioni dello scettico ai ritocchi della tappa 5 di «Approva il 2026» (1.13.0-beta.3): ogni prova fallirebbe senza la sua correzione.
 *
 * - G1: la carta dell'accordo di rientro sta nel passo «Rate non pagate», e nasce dopo «Vanno nel saldo»;
 * - D1: «Due importi» senza importo non vale «€ 0,00», e la strada in alto non porta oltre un passo con scelte che mancano.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick, ref } from 'vue';

const flash = vi.hoisted(() => ({ valore: {} as Record<string, unknown> }));
const chiamate = vi.hoisted(() => ({ post: [] as Array<{ url: string; dati: any; opzioni: any }>, get: [] as Array<{ url: string; dati: any; opzioni: any }>, reload: [] as Array<{ opzioni: any }> }));
vi.mock('@inertiajs/vue3', async (originale) => {
    const vero = await originale<typeof import('@inertiajs/vue3')>();

    return {
        ...vero,
        useRemember: (valore: unknown) => ref(valore),
        Head: { template: '<span />' },
        Deferred: { template: '<div><slot /></div>' },
        Link: { props: ['href', 'prefetch'], template: '<a :href="href"><slot /></a>' },
        router: {
            post: (url: string, dati: any, opzioni: any) => { chiamate.post.push({ url, dati, opzioni }); },
            get: (url: string, dati: any, opzioni: any) => { chiamate.get.push({ url, dati, opzioni }); },
            reload: (opzioni: any) => { chiamate.reload.push({ opzioni }); },
        },
        usePage: () => ({ url: '/admin/gestionale/12/esercizi/5/approva', props: { flash: flash.valore, errors: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
    };
});

const Pagina = (await import('./ApprovaEsercizio.vue')).default;

const PASSI = [
    { chiave: 'delibera', nome: 'La delibera', sotto: 'sotto delibera' },
    { chiave: 'controlli', nome: 'Controlli', sotto: 'sotto controlli' },
    { chiave: 'decidere', nome: 'Da decidere', sotto: 'sotto decidere' },
    { chiave: 'rate', nome: 'Rate non pagate', sotto: 'sotto rate' },
    { chiave: 'conferma', nome: 'Conferma', sotto: 'sotto conferma' },
];
const CONFERMA = {
    rinviato: false, mancano: [], si_puo: true, riporto: { totale: 40000, conguaglio: 20000, non_pagate: 20000, mai_emesse: 0, persone: 2 }, proposta: null,
    gestioni_finite: [], fuori: [], risultato: [], in_corso: [], senza_piano: [], blocco: { dal: null, perche: 'senza_assemblea', frase: 'Il giorno del blocco si propone quando l\'assemblea ha deliberato.' },
    pulsante: 'Approva il 2026', rinviato_prima: false,
};
const DELIBERA = {
    versione: { numero: 1, data: '2027-02-10', verbale: '1/2027', verbale_documento_id: null, verbale_href: null, pdf_href: null, presentata_il: '2027-01-20' },
    rendiconto: { esito: 'si', frase: 'ok' }, riparto: { esito: 'non_detto', data: null, verbale: null, frase: 'Il verbale approva il rendiconto e non parla del riparto.' },
    confronto: {
        cambiato: true, frase: 'Le spese erano € 8.680,00, oggi sono € 8.980,00.', persone_cambiate: 3,
        voci: [
            { etichetta: 'Spese dell\'esercizio', prima: 868000, oggi: 898000, sotto: false },
            { etichetta: 'di cui Pulizia scale', prima: 100000, oggi: 130000, sotto: true },
            { etichetta: 'Debiti verso i fornitori', prima: 24000, oggi: 54000, sotto: false },
        ],
        persone: [
            { nome: 'Anna Bianchi', unita: 'Int. 2', gestione: 'Contabilità generale', prima: -7800, oggi: 1200, saldo_prima: null, saldo_oggi: null },
            { nome: 'Mario Rossi', unita: 'Int. 1', gestione: 'Contabilità generale', prima: -10400, oggi: 1600, saldo_prima: null, saldo_oggi: null },
        ],
        scritture: [{ scrittura_id: 77, cosa: 'nuova', data: '2026-12-22', protocollo: 'FTP-2027-00014', causale: 'Ft. G290-014/2026 - Pulizie Aurora s.r.l.', importo: 30000, quando: '2027-03-12', cassetto: 'dopo:nuova:77' }],
        scritture_quante: { nuova: 1, cambiata: 0, tolta: 0 },
    },
    fuori: [], avviso_dell_anno_prima: null,
};
const CHI = [{ anagrafica_id: 3, nome: 'Mario Rossi', unita: ['Int. 1'], totale: 27000, href: '/estratto/3', estratto: 'estratto:3',
    rate: [{ gestione: 'Contabilità generale', numero: 4, scadenza: '2026-12-01', residuo: 27000 }] }];

const PROPS = {
    condominio: { id: 12, nome: 'Via Roma 12' },
    modo: 'approva', oggetto: { id: 5, nome: 'Esercizio 2026', il: 'il 2026', anno: '2026' }, nuovo: { id: 6, nome: 'Esercizio 2027', anno: '2027' },
    passi: PASSI, riparto: 'non_detto', scelte: {}, delibera: DELIBERA,
    controlli: [
        { chiave: 'tornano', livello: 'a_posto', frase: '13 controlli del rendiconto tornano.', dettaglio: null, collegamento: null, cassetto: 'controlli' },
        { chiave: 'fatture_da_pagare', livello: 'per_sapere', frase: 'Restavano da pagare 2 fatture per € 540,00.', dettaglio: null, collegamento: null, cassetto: 'fatture_da_pagare' },
        { chiave: 'sforo_delle_voci', livello: 'da_guardare', frase: '1 voce ordinaria ha superato il preventivo di € 100,00.', dettaglio: null, collegamento: null, cassetto: 'sforo' },
        { chiave: 'risultato', livello: 'da_guardare', frase: 'Fra le quote e i costi restano − € 300,00.', dettaglio: null, collegamento: { etichetta: 'Apri il conguaglio', href: '/c' }, cassetto: null },
    ],
    fatture_attese: { anno: '2026', anno_prima: '2025', confronto_non_fatto: null, righe: [{ voce_id: 7, voce: 'Luce', prima: 6, adesso: 3, frase: 'Luce: 6 fatture nel 2025, 3 nel 2026', href: '/fatture', fornitori: [], cassetto: 'fatture_voce:7' }] },
    prospetto: null,
    decidere: { carte: [], da_scegliere: 0, indirizzo_emissione: '/piani' },
    rate_non_pagate: { totale: 27000, scelta: null, frase: 'Ci sono rate emesse e non pagate per € 270,00.', sceglie_gia_fatta: false, persone: 1, chi: CHI,
        esempio: { nome: 'Mario Rossi', unita: 'Int. 1', non_pagate: 27000, restano: -10400, nel_saldo: 16600, saldo_gestione: 'Contabilità generale', gestione: 'Contabilità generale', rate: 'La rata 4 del 2026' } },
    conferma: CONFERMA,
    indirizzi: { pagina: '/admin/gestionale/12/esercizi/5/approva', approva: '/admin/gestionale/12/esercizi/5/approva', elenco: '/admin/gestionale/12/esercizi', riallinea_fondi: '/riallinea', piani_del_nuovo: '/piani' },
};

let w: VueWrapper | null = null;
afterEach(() => { flash.valore = {}; w?.unmount(); w = null; chiamate.post = []; chiamate.get = []; chiamate.reload = []; document.body.innerHTML = ''; });

function monta(altre: Record<string, unknown> = {}) {
    w = mount(Pagina, {
        props: { ...PROPS, ...altre } as never,
        attachTo: document.body,
        global: { stubs: { GestionaleLayout: { template: '<div><slot /></div>' }, Alert: true, ApprovaEsercizioGuide: true, MoneyInput: true, SuggerimentoDellaI: true, AccontiDaScalare: true, CampoGiorno: true, RifiutoEsercizioDaAprire: true } },
    });

    return w;
}
const avanti = () => w!.get('[data-azione="avanti"]');
const alPasso = async (n: number) => { for (let i = 0; i < n; i++) await avanti().trigger('click'); };
const cassetto = () => document.body.querySelector('[data-testid="cassetto-dell-approvazione"]');
const testoDelCassetto = () => (cassetto()?.textContent ?? '').replace(/\s+/g, ' ');

const risponde = async (dato: unknown) => {
    chiamate.reload.at(-1)!.opzioni.onSuccess({ props: { cassetto: dato } });
    await nextTick();
};

const ACCORDO = { chiave: 'accordo', da_scegliere: true, accordo_id: 5, nome: 'Mario Bianchi', data_accordo: '2026-03-01', fino_al: '2027-03-01', importo: 60000, scelta: null, nota: 'Rate portate nel 2027 con la chiusura del 2026', frase: 'x',
    titolo: 'Mario Bianchi ha un accordo di rientro', caso: 'L\'accordo è del 01/03/2026.' };
const INQUILINO = { chiave: 'inquilino', da_scegliere: true, gestione_id: 1, immobile_id: 3, anagrafica_id: 8, nome: 'Giuseppe Verdi', unita: 'Int. 3', parte: 9000, a_chi: ['Paola Galli'], proprietari: 'Paola Galli',
    scelta: null, importo_inquilino: null, nota: null, scelte: { proprietario_rimborsa: 'Rimborsa', inquilino: 'Al condominio', fra_loro: 'Non rimborsa', due_importi: 'Due importi' }, frase: 'x', titolo: 'Giuseppe Verdi non ha rate' };
const radio = (valore: string) => w!.get(`[data-scelta="${valore}"] input`);

describe('G1: la carta dell\'accordo di rientro sta nel passo «Rate non pagate»', () => {
    test('scegliere «Vanno nel saldo» rilegge anche «decidere», i passi, le rate non pagate e la conferma: la carta dell\'accordo nasce lì', async () => {
        monta({ passi: PASSI.filter((p) => p.chiave !== 'decidere'), decidere: undefined });
        await alPasso(2);
        expect(w!.find('[data-testid="passo-rate"]').exists()).toBe(true);

        await radio('nel_saldo').setValue(true);

        const lettura = chiamate.get.at(-1)!;
        expect(lettura.url).toBe('/admin/gestionale/12/esercizi/5/approva');
        expect(lettura.opzioni.only).toEqual(['decidere', 'passi', 'rate_non_pagate', 'conferma']);
        expect(lettura.opzioni).toMatchObject({ preserveState: true, preserveScroll: true, replace: true });
        expect(JSON.parse(lettura.dati.scelte).rate_non_pagate).toBe('nel_saldo');
    });

    test('con la scelta fatta e la carta dell\'accordo la carta è nel passo delle rate, «Avanti» è spento finché non si sceglie, e «Da decidere» non c\'è', async () => {
        monta({ passi: PASSI.filter((p) => p.chiave !== 'decidere'), decidere: undefined, scelte: { rate_non_pagate: 'nel_saldo' },
            rate_non_pagate: { ...PROPS.rate_non_pagate, scelta: 'nel_saldo', carte: [ACCORDO] } });
        await alPasso(2);

        expect(w!.findAll('[data-testid="strada"] li').map((v) => v.text())).not.toContain('3Da decidere');
        expect(w!.get('[data-testid="carte-delle-rate"]').text()).toContain('Mario Bianchi ha un accordo di rientro');
        expect(w!.get('[data-testid="carte-delle-rate"]').text()).toContain('Nel saldo, e l\'accordo si chiude');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        expect(w!.get('[data-testid="frase-del-passo"]').text()).toBe('Manca 1 scelta: l\'accordo di rientro qui sotto');

        await w!.get('[data-testid="carte-delle-rate"] [data-scelta="restano"] input').setValue(true);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
        // La scelta dell'accordo parte con le altre, quando si rilegge la conferma.
        await avanti().trigger('click');
        expect(JSON.parse(chiamate.get.at(-1)!.dati.scelte).accordi).toEqual({ 5: 'restano' });
    });

    test('con «Restano» la carta dell\'accordo non c\'è, e il passo non chiede altro', async () => {
        monta({ passi: PASSI.filter((p) => p.chiave !== 'decidere'), decidere: undefined, scelte: { rate_non_pagate: 'restano' }, rate_non_pagate: { ...PROPS.rate_non_pagate, scelta: 'restano', carte: [] } });
        await alPasso(2);

        expect(w!.find('[data-testid="carte-delle-rate"]').exists()).toBe(false);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
    });

    test('il passo delle rate con l\'accordo da scegliere non ha la spunta, e la strada non porta alla conferma', async () => {
        monta({ passi: PASSI.filter((p) => p.chiave !== 'decidere'), decidere: undefined, scelte: { rate_non_pagate: 'nel_saldo' },
            rate_non_pagate: { ...PROPS.rate_non_pagate, scelta: 'nel_saldo', carte: [ACCORDO] } });
        await alPasso(2);
        await w!.findAll('[data-testid="strada"] li')[0].get('button').trigger('click');

        // Tornati alla delibera, il passo «Rate non pagate» è incompleto: «Conferma» non si apre dai cerchi.
        const cerchi = w!.findAll('[data-testid="strada"] li');
        expect(cerchi[2].attributes('data-stato')).not.toBe('fatto');
        await cerchi[3].find('button, div').trigger('click');
        expect(w!.find('[data-testid="passo-conferma"]').exists()).toBe(false);
    });
});

describe('D1: «Due importi» senza importo non è «€ 0,00»', () => {
    const conInquilino = { passi: [PASSI[0], PASSI[2], PASSI[4]], decidere: { carte: [INQUILINO], da_scegliere: 1, indirizzo_emissione: '/piani' }, rate_non_pagate: null };

    test('con «Due importi» e il campo vuoto la carta resta da scegliere e «Avanti» è spento', async () => {
        monta(conInquilino);
        await alPasso(1);
        await radio('due_importi').setValue(true);

        expect(w!.get('[data-testid="badge-della-carta"]').text()).toBe('Da scegliere');
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
    });

    test('i cerchi della strada non portano alla conferma finché un passo prima ha scelte che mancano', async () => {
        monta(conInquilino);
        await alPasso(1);
        await radio('inquilino').setValue(true);
        await avanti().trigger('click');
        expect(w!.find('[data-testid="passo-conferma"]').exists()).toBe(true);
        const cerchi = () => w!.findAll('[data-testid="strada"] li');
        await cerchi()[1].get('button').trigger('click');
        await radio('due_importi').setValue(true);
        expect(w!.get('[data-testid="titolo-del-passo"]').text()).toBe('Da decidere');

        // «Conferma» non è più un pulsante: il cerchio è fermo, e un clic non cambia il passo.
        expect(cerchi()[2].find('button').exists()).toBe(false);
        await cerchi()[2].find('div').trigger('click');
        expect(w!.get('[data-testid="titolo-del-passo"]').text()).toBe('Da decidere');
    });
});

describe('D2: le righe delle scelte che mancano hanno una chiave unica', () => {
    const riga = (chiave: string, breve: string) => ({ chiave, frase: 'x', quali: [], passo: 'decidere', breve });
    const A = riga('inquilini', 'A chi si chiede la parte di Giuseppe Verdi, Int. 3');
    const B = riga('inquilini', 'A chi si chiede la parte di Anna Neri, Int. 4');
    const G = riga('gestioni', 'Il conguaglio di «Tetto 2025»: sull\'ordinaria o su una gestione sua');

    test('due scelte della stessa chiave (due inquilini) sono due righe, e quando le righe cambiano di posto Vue non avvisa di chiavi doppie', async () => {
        const avvisi = vi.spyOn(console, 'warn').mockImplementation(() => {});
        monta({ passi: [PASSI[0], PASSI[4]], conferma: { ...CONFERMA, si_puo: false, mancano: [A, B, G] } });
        await alPasso(1);
        expect(w!.findAll('[data-manca="inquilini"]')).toHaveLength(2);

        // La pagina rilegge `conferma` a ogni scelta: con le righe in un altro ordine le chiavi doppie si vedono.
        await w!.setProps({ conferma: { ...CONFERMA, si_puo: false, mancano: [G, A, B] } });
        await nextTick();

        expect(w!.findAll('[data-manca]').map((r) => r.attributes('data-manca'))).toEqual(['gestioni', 'inquilini', 'inquilini']);
        expect(avvisi.mock.calls.filter((c) => String(c[0]).includes('Duplicate keys'))).toEqual([]);
        avvisi.mockRestore();
    });
});

describe('D3 e D4: il cassetto del verbale', () => {
    const apriIlVerbale = async (versione: Record<string, unknown>) => {
        monta({ delibera: { ...DELIBERA, versione: { ...DELIBERA.versione, ...versione } } });
        await w!.get('[data-azione="il-verbale"]').trigger('click');
        await nextTick();
    };

    test('D3: un PDF o un\'immagine hanno l\'anteprima; un .p7m o un .docx solo «Scarica il verbale» con il nome del file, senza `iframe`', async () => {
        await apriIlVerbale({ verbale_href: '/documenti/9', verbale_nome: 'verbale.pdf', verbale_mime: 'application/pdf' });
        expect(cassetto()!.querySelector('iframe')).not.toBeNull();
        w!.unmount();
        document.body.innerHTML = '';

        await apriIlVerbale({ verbale_href: '/documenti/9', verbale_nome: 'scansione.jpg', verbale_mime: 'image/jpeg' });
        expect(cassetto()!.querySelector('iframe')).not.toBeNull();
        w!.unmount();
        document.body.innerHTML = '';

        await apriIlVerbale({ verbale_href: '/documenti/10', verbale_nome: 'verbale.pdf.p7m', verbale_mime: 'application/pkcs7-mime' });
        expect(cassetto()!.querySelector('iframe')).toBeNull();
        expect(cassetto()!.querySelector('[data-azione="scarica-verbale"]')!.getAttribute('href')).toBe('/documenti/10');
        expect(cassetto()!.querySelector('[data-azione="scarica-verbale"]')!.getAttribute('download')).toBe('verbale.pdf.p7m');
        expect(cassetto()!.querySelector('[data-testid="nome-del-verbale"]')!.textContent).toContain('verbale.pdf.p7m');
    });

    test('D3: senza il tipo del documento non si indovina: nessuna anteprima', async () => {
        await apriIlVerbale({ verbale_href: '/documenti/11', verbale_nome: 'verbale.docx', verbale_mime: null });
        expect(cassetto()!.querySelector('iframe')).toBeNull();
    });

    test('D4: la riga «Il punto «Approvazione del rendiconto …»» non c\'è', async () => {
        await apriIlVerbale({});
        expect(testoDelCassetto()).not.toContain('Approvazione del rendiconto');
        expect(cassetto()!.querySelector('[data-testid="dati-del-verbale"]')!.textContent).toContain('L\'esito');
    });
});

describe('M5: le lettere dei mesi nel cassetto delle fatture sono da 12 px', () => {
    test('nessuna scritta da 11 px nel cassetto', async () => {
        monta();
        await alPasso(1);
        await w!.get('[data-azione="apri-cassetto"][data-cassetto="fatture_voce:7"]').trigger('click');
        await risponde({ tipo: 'fatture_voce', titolo: 'Luce', sotto: '', href: '/f', anni: [{ anno: '2025', fornitore: 'Enel', mesi: [1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0] }], fatture: [] });

        const mesi = cassetto()!.querySelector('[data-testid="mesi-delle-fatture"]')!;
        expect(mesi.className).toContain('text-xs');
        expect(mesi.className).not.toContain('text-[11px]');
    });
});

describe('I pulsanti delle righe sono tutti lo stesso pulsante piccolo, con la freccia', () => {
    const PICCOLO = 'h-[26px]';
    const CONTROLLI = [
        { chiave: 'tornano', livello: 'a_posto', frase: '13 controlli tornano.', dettaglio: null, collegamento: null, cassetto: 'controlli' },
        { chiave: 'controllo_R8', livello: 'per_sapere', frase: 'Vincoli e casse fondo: per un esercizio finito il confronto non si fa', dettaglio: null, cassetto: 'controllo:R8',
            collegamento: { etichetta: 'Apri i controlli', href: '/controlli' } },
    ];

    test('le righe dei controlli: «I controlli» e «Vincoli e casse fondo» aprono il cassetto, con il pulsante piccolo e la freccia →; nessuna porta a un\'altra pagina', async () => {
        monta({ controlli: CONTROLLI });
        await alPasso(1);

        const pulsanti = w!.findAll('[data-controllo] [data-azione="apri-cassetto"]');
        expect(pulsanti.map((p) => p.attributes('data-cassetto'))).toEqual(['controlli', 'controllo:R8']);
        for (const p of pulsanti) {
            expect(p.classes()).toContain(PICCOLO);
            expect(p.find('svg[class*="arrow-right"]').exists()).toBe(true);
            expect(p.find('svg[class*="arrow-up-right"]').exists()).toBe(false);
        }
        expect(w!.find('[data-testid="collegamento-del-controllo"]').exists()).toBe(false);
    });

    test('una riga che ha solo il collegamento resta un pulsante piccolo con la freccia ↗, non un collegamento sottolineato', async () => {
        monta({ controlli: [{ chiave: 'altro', livello: 'per_sapere', frase: 'Una riga senza cassetto.', dettaglio: null, cassetto: null, collegamento: { etichetta: 'Apri i controlli', href: '/controlli' } }] });
        await alPasso(1);

        const fuori = w!.get('[data-testid="collegamento-del-controllo"]');
        expect(fuori.text()).toBe('Apri i controlli');
        expect(fuori.classes()).toContain(PICCOLO);
        expect(fuori.classes()).toContain('rounded-md');
        expect(fuori.classes()).not.toContain('underline');
        expect(fuori.find('svg[class*="arrow-up-right"]').exists()).toBe(true);
    });

    test('la delibera: «Il verbale» ha il pulsante piccolo con la freccia →', async () => {
        monta();
        const verbale = w!.get('[data-azione="il-verbale"]');
        expect(verbale.classes()).toContain(PICCOLO);
        expect(verbale.classes()).not.toContain('underline');
        expect(verbale.find('svg[class*="arrow-right"]').exists()).toBe(true);
    });

    test('i pulsanti di navigazione restano da 30 px', async () => {
        monta();
        expect(avanti().classes()).toContain('h-[30px]');
        expect(avanti().classes()).not.toContain(PICCOLO);
    });
});

describe('La finestra «Emetti le rate»: sotto la tabella una sola linea', () => {
    const RATE = [{ piano_rate_id: 4, piano: 'Rate tetto 2026', rata_id: 41, numero: 2, scadenza: '2026-07-01', importo: 300000, persone: 3, emetti_href: '/piani/4/emetti', acconti_href: '/piani/4/acconti' }];

    const finestra = async (rate = RATE) => {
        const { default: Finestra } = await import('@/components/gestionale/esercizi/approvazione/FinestraEmettiRate.vue');
        const f = mount(Finestra, { props: { open: true, anno: '2025', nuovo: '2026', condominioId: 12, rate }, attachTo: document.body,
            global: { stubs: { AccontiDaScalare: { template: '<!---->' }, CampoGiorno: true, RifiutoEsercizioDaAprire: true } } });
        await nextTick();

        return f;
    };

    test('senza acconti da chiedere (la domanda non disegna niente) non resta un gruppo vuoto con il suo bordo fra la tabella e la data', async () => {
        const f = await finestra();
        const contenuto = document.body.querySelector('[data-testid="finestra-emetti-rate"]')!;
        const conBordo = Array.from(contenuto.querySelectorAll('.border-b'));

        expect(conBordo.length).toBeGreaterThan(0);
        // Ogni elemento con la linea sotto ha qualcosa dentro: nessuna fascia vuota fra i due gruppi.
        expect(conBordo.filter((x) => (x.textContent ?? '').trim() === '' && x.querySelector('table, input, label, button') === null)).toEqual([]);
        // Il gruppo della tabella e quello della data sono vicini, senza altri fratelli in mezzo.
        const tabella = contenuto.querySelector('[data-testid="rate-da-emettere"]')!.closest('.border-b')!;
        expect(tabella.nextElementSibling!.textContent).toContain('Data di emissione');
        f.unmount();
    });

    test('le frasi della finestra dicono che si emette nel 2026 e che la scadenza resta del 2025', async () => {
        const f = await finestra();
        const testo = (document.body.querySelector('[data-testid="finestra-emetti-rate"]')!.textContent ?? '').replace(/\s+/g, ' ');
        expect(testo).toContain('La rata si emette nel 2026, alla data che scegli, e tiene la sua scadenza del 2025.');
        f.unmount();
    });

    test('un avviso del server dopo l\'emissione non è un fallimento: la finestra lo dice, resta aperta, e la pagina rilegge', async () => {
        flash.valore = { message: { type: 'warning', message: 'Nessuna rata è andata a giornale.' } };
        const f = await finestra();
        (document.body.querySelector('[data-azione="emetti"]') as HTMLElement).click();
        await nextTick();
        chiamate.post.at(-1)!.opzioni.onSuccess({});
        await nextTick();

        expect(f.emitted('emesse')).toBeTruthy();
        expect(f.emitted('update:open')).toBeFalsy();
        expect(document.body.querySelector('[data-testid="avviso-dell-emissione"]')!.textContent).toContain('Nessuna rata è andata a giornale.');
        flash.valore = {};
        f.unmount();
    });
});

describe('Le frasi di «Emettile adesso» dicono dove si emette davvero', () => {
    const CARTA = { chiave: 'rate_mai_emesse', da_scegliere: true, scelta: null, importo: 300000, frase: 'x', titolo: 'Rate mai emesse, € 3.000,00', caso: 'x',
        rate: [{ piano_rate_id: 4, piano: 'Rate tetto 2025', rata_id: 41, numero: 2, scadenza: '2025-07-01', importo: 300000, persone: 3, emetti_href: '/piani/4/emetti', acconti_href: '/piani/4/acconti' }] };

    test('la pagina monta la finestra e la carta, che sparisce con l\'ultima rata, non la smonta: dopo l\'emissione la pagina rilegge decidere, passi, rate e conferma', async () => {
        monta({ decidere: { carte: [CARTA], da_scegliere: 1, indirizzo_emissione: '/piani' } });
        await alPasso(2);
        expect(w!.get('[data-scelta="emettile_adesso"]').text()).toContain('Emetti la rata nel 2027, alla data che scegli. Tiene la sua scadenza del 2026');
        await w!.get('[data-azione="emetti-adesso"]').trigger('click');
        await nextTick();
        (document.body.querySelector('[data-azione="emetti"]') as HTMLElement).click();
        await nextTick();
        // La carta sparisce mentre la risposta arriva: la finestra, che sta nella pagina, c'è ancora e dice `emesse`.
        await w!.setProps({ decidere: { carte: [], da_scegliere: 0, indirizzo_emissione: '/piani' } });
        chiamate.get = [];
        chiamate.post.at(-1)!.opzioni.onSuccess({});
        await nextTick();

        expect(chiamate.get.at(-1)!.opzioni.only).toEqual(['decidere', 'passi', 'rate_non_pagate', 'conferma']);
    });
});

describe('M3: «Come si compone il conguaglio» con le parole della bozza', () => {
    const PER_GESTIONE = [{ gestione_id: 1, nome: 'Contabilità generale', dove: null, conguaglio: 20000, non_pagate: 27000, mai_emesse: 120000, totale: 167000 }];
    const conferma = (riporto: Record<string, unknown>) => ({ ...CONFERMA, rate_non_pagate: undefined, riporto: { totale: 167000, conguaglio: 20000, non_pagate: 27000, mai_emesse: 120000, persone: 4, per_gestione: PER_GESTIONE, ...riporto } });
    const allaConferma = async (riporto: Record<string, unknown>) => { monta({ passi: [PASSI[0], PASSI[4]], rate_non_pagate: null, conferma: conferma(riporto) }); await avanti().trigger('click'); };

    test('le righe dicono chi, quale rata e il verbale; con un inquilino che aggiunge una persona c\'è la riga «Per questo le persone sono 4.»', async () => {
        await allaConferma({ chi_non_pagate: 'Mario Rossi', rate_mai_emesse: 'rata 2', persone_degli_inquilini: 1 });

        expect(w!.get('[data-riga="non_pagate"]').text()).toContain('Le rate non pagate · nel saldo, Mario Rossi');
        expect(w!.get('[data-riga="mai_emesse"]').text()).toContain('Le rate mai emesse · nel conguaglio, rata 2');
        expect(w!.get('[data-riga="conguaglio"]').text()).toContain('Il conguaglio approvato · verbale 1/2027');
        expect(w!.get('[data-riga="totale"]').text()).toContain('Nei saldi del 2027 · 4 persone');
        expect(w!.get('[data-testid="persone-degli-inquilini"]').text()).toContain('Per questo le persone sono 4');
    });

    test('senza inquilini che aggiungono persone la riga non c\'è', async () => {
        await allaConferma({ chi_non_pagate: 'Mario Rossi', rate_mai_emesse: null, persone_degli_inquilini: 0 });
        expect(w!.find('[data-testid="persone-degli-inquilini"]').exists()).toBe(false);
        expect(w!.get('[data-riga="mai_emesse"]').text()).toContain('Le rate mai emesse · nel conguaglio');
    });
});

describe('M2: la delibera con le cifre in tabella', () => {
    const conVoci = (voci: unknown[], frasi: string[] = []) => ({ delibera: { ...DELIBERA, confronto: { ...DELIBERA.confronto, voci, frasi } } });

    test('le frasi senza cifra (il giorno delle cifre, l\'esito dei controlli) restano sotto la tabella', () => {
        monta(conVoci([{ etichetta: 'Spese dell\'esercizio', prima: 868000, oggi: 898000, sotto: false }],
            ['le spese dell\'esercizio erano € 8.680,00, oggi sono € 8.980,00', 'il giorno delle cifre era il 31/12/2026, oggi è il 05/01/2027', 'l\'esito dei controlli è cambiato']));

        const sotto = w!.get('[data-testid="frasi-senza-cifra"]').text();
        expect(sotto).toContain('Il giorno delle cifre era il 31/12/2026, oggi è il 05/01/2027.');
        expect(sotto).toContain('L\'esito dei controlli è cambiato.');
        expect(sotto).not.toContain('€');
    });

    test('una riga «di cui» senza la voce madre sopra non compare, e un valore mancante è «—», non «€ 0,00»', () => {
        monta(conVoci([{ etichetta: 'di cui Pulizia scale', prima: 100000, oggi: 130000, sotto: true },
            { etichetta: 'Quote pagate', prima: null, oggi: 5000, sotto: false }]));

        const righe = w!.findAll('[data-testid="voci-cambiate"] tbody tr');
        expect(righe).toHaveLength(1);
        expect(righe[0].text()).toContain('Quote pagate');
        expect(righe[0].text()).toContain('—');
        expect(righe[0].text()).not.toContain('€ 0,00');
    });
});

describe('un esercizio che sta in due anni (Coda 1243)', () => {
    /** Due articoli di fila davanti al nome («nel dell'«Esercizio…»»), o «il» davanti alle virgolette. */
    const STORTI = /.{0,30}(?<![a-z])(nel|del|il|al|dal|sul|in|chiusura) ((l|dell|nell|all|dall|sull)')?«Esercizio.{0,20}/giu;
    const CAVALLO = {
        oggetto: { id: 5, nome: 'Esercizio 2025/2026', il: 'l\'«Esercizio 2025/2026»', anno: 'dell\'«Esercizio 2025/2026»' },
        nuovo: { id: 6, nome: 'Esercizio 2026/2027', anno: 'dell\'«Esercizio 2026/2027»', anni: '2026/2027' },
        conferma: { ...CONFERMA, pulsante: 'Approva l\'«Esercizio 2025/2026»', riporto: { ...CONFERMA.riporto,
            per_gestione: [{ gestione_id: 1, nome: 'Contabilità generale', dove: null, conguaglio: 20000, non_pagate: 20000, mai_emesse: 0, acconto: 0, gia_scritto: -5000, totale: 35000 }] } },
    };
    const GESTIONE = { chiave: 'gestione', da_scegliere: true, gestione_id: 9, nome: 'Tetto', importo: 324000, persone: 3, ordinaria: { id: 1, nome: 'Contabilità generale' }, possibili: ['ordinaria', 'sua'], scelta: null,
        frase: 'x', titolo: 'La gestione «Tetto»', caso: 'x' };
    const MAI = { chiave: 'rate_mai_emesse', da_scegliere: true, scelta: null, importo: 60000, frase: 'x', titolo: 'x', caso: 'x', rate: [
        { rata_id: 1, piano_id: 2, piano: 'Piano', numero: 3, scadenza: '2026-06-01', importo: 30000 }, { rata_id: 2, piano_id: 2, piano: 'Piano', numero: 4, scadenza: '2026-08-01', importo: 30000 }] };
    const RIPARTO = { chiave: 'riparto', da_scegliere: true, scelta: null, persone: 2, netto: 20000, frase: 'x', titolo: 'x', caso: 'x' };
    const testo = () => (document.body.textContent ?? '').replace(/\s+/g, ' ');
    const scelta = <T extends object>(carta: T, valore: string) => ({ ...carta, da_scegliere: false, scelta: valore });

    test('ogni passo, con tutte le carte: mai due articoli di fila, e le frasi dicono «nell\'«Esercizio 2026/2027»»', async () => {
        monta({ ...CAVALLO, scelte: { rate_non_pagate: 'nel_saldo' },
            decidere: { carte: [scelta(RIPARTO, 'riporta'), scelta(INQUILINO, 'inquilino'), scelta(MAI, 'conguaglio'), scelta(GESTIONE, 'sua')], da_scegliere: 0, indirizzo_emissione: '/piani' },
            rate_non_pagate: { ...PROPS.rate_non_pagate, scelta: 'nel_saldo', carte: [scelta(ACCORDO, 'nel_saldo')], esempio: { ...PROPS.rate_non_pagate.esempio, rate: 'Le rate 2, 3 e 4 dell\'«Esercizio 2025/2026»' } } });
        const visti: Record<string, string> = {};
        for (const p of PASSI) {
            expect(w!.get('[data-testid="titolo-del-passo"]').text()).toBe(p.nome);
            visti[p.chiave] = testo();
            expect(testo().match(STORTI) ?? [], p.nome).toEqual([]);
            if (p.chiave !== 'conferma') await avanti().trigger('click');
        }
        expect(visti.delibera).toContain('Il conguaglio che porti nell\'«Esercizio 2026/2027» è quello approvato');
        expect(visti.decidere).toContain('vanno nei saldi dell\'«Esercizio 2026/2027», persona per persona. Le rate 3 e 4 dell\'«Esercizio 2025/2026» risultano «portate nel 2026/2027» e non si emettono più.');
        expect(visti.decidere).toContain('«Tetto» continua nell\'«Esercizio 2026/2027», con i suoi saldi.');
        expect(visti.rate).toContain('Mario Rossi paga le rate 2, 3 e 4 dell\'«Esercizio 2025/2026» dove sono, con le loro scadenze. Il saldo dell\'«Esercizio 2026/2027» è solo il conguaglio.');
        expect(visti.rate).toContain('Le rate 2, 3 e 4 dell\'«Esercizio 2025/2026» risultano «portate nel 2026/2027», e i € 270,00');
        expect(visti.rate).toContain('Ciò che manca va nel saldo dell\'«Esercizio 2026/2027»');
        expect(visti.conferma).toContain('Il conguaglio nell\'«Esercizio 2026/2027»');
        expect(visti.conferma).toContain('Come si compone il conguaglio nell\'«Esercizio 2026/2027»');
        expect(visti.conferma).toContain('Già scritto a mano nell\'«Esercizio 2026/2027»');
        expect(visti.conferma).toContain('Nei saldi dell\'«Esercizio 2026/2027»');
    });
});
