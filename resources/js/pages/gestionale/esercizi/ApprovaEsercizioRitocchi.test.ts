// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * «Approva il 2026» dopo i ritocchi della tappa 5 (bozza `approva_esercizio_bozza_tappa5_ritocchi.html`), montata con le props del contratto con il server:
 *
 * - la delibera in tre tessere, le cifre cambiate in una tabella con la differenza, il verbale in un cassetto;
 * - i cassetti dei controlli e delle fatture, con la pila e «‹ Torna a …»; la prop `cassetto` si chiede con una visita parziale sola;
 * - «Come funziona» apre la guida su «Le scelte», alla sezione della carta;
 * - le rate non pagate con il «prima e dopo» della persona dell'esempio, e «Chi sono» con l'estratto conto nello stesso cassetto;
 * - la finestra delle rate mai emesse: dopo l'emissione la pagina rilegge le sue parti senza uscire.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { nextTick, ref } from 'vue';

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
        usePage: () => ({ url: '/admin/gestionale/12/esercizi/5/approva', props: { flash: {}, errors: {}, auth: { user: { roles: ['amministratore'], permissions: [] } } } }),
    };
});

const Pagina = (await import('./ApprovaEsercizio.vue')).default;
const Guida = (await import('@/components/guides/ApprovaEsercizioGuide.vue')).default;
const Cassetti = (await import('@/components/gestionale/esercizi/approvazione/CassettoDellApprovazione.vue')).default;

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
        cambiato: true, frase: 'Le spese erano € 8.680,00, oggi sono € 8.980,00.', persone_cambiate: 3, persone_diverse: 3, persone_su: 3,
        frasi: ['nel giornale 1 registrazione nuova', 'il conguaglio è cambiato per 3 persone su 3'],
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
afterEach(() => { w?.unmount(); w = null; chiamate.post = []; chiamate.get = []; chiamate.reload = []; document.body.innerHTML = ''; });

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
/** Il server risponde al `router.reload` dell'ultima richiesta con il cassetto che gli si dà. */
const risponde = async (dato: unknown) => {
    chiamate.reload.at(-1)!.opzioni.onSuccess({ props: { cassetto: dato } });
    await nextTick();
};

describe('La delibera in tre tessere', () => {
    test('il rendiconto, il riparto e «Dall\'approvazione a oggi» sono tre tessere con il badge e la riga che dice', () => {
        monta();
        const t = w!.get('[data-testid="tessere-della-delibera"]');

        expect(t.get('[data-testid="versione-approvata"]').text()).toContain('Il rendiconto');
        expect(t.get('[data-testid="versione-approvata"]').text()).toContain('Versione 1 · assemblea del 10/02/2027 · verbale 1/2027');
        expect(t.get('[data-testid="esito-del-riparto"]').text()).toContain('Il verbale non lo dice');
        expect(t.get('[data-testid="tessera-del-confronto"]').text()).toContain('Cambiato');
        expect(t.get('[data-testid="tessera-del-confronto"]').text()).toContain('1 registrazione nuova · 3 persone con un conguaglio diverso');
    });

    test('«Che cosa è cambiato nei conti»: Approvato, Oggi e Differenza con il segno, e la voce «di cui» rientrata', () => {
        monta();
        const righe = w!.findAll('[data-testid="voci-cambiate"] tbody tr');

        expect(righe.map((r) => r.findAll('td').map((c) => c.text()))).toEqual([
            ['Spese dell\'esercizio', '€ 8.680,00', '€ 8.980,00', '+ € 300,00'],
            ['di cui Pulizia scale', '€ 1.000,00', '€ 1.300,00', '+ € 300,00'],
            ['Debiti verso i fornitori', '€ 240,00', '€ 540,00', '+ € 300,00'],
        ]);
        expect(righe[1].attributes('data-voce')).toBe('sotto');
        // La frase gialla di prima non si ripete: le stesse cifre stanno nella tabella.
        expect(w!.find('[data-testid="frase-del-confronto"]').exists()).toBe(false);
    });

    test('il conguaglio di ognuno è una tabella per gestione con la colonna «Differenza», e il riquadro «Che cosa vuol dire» non ha cifre', () => {
        monta();
        const tabella = w!.get('[data-testid="persone-cambiate"] [data-gestione="Contabilità generale"]');

        expect(tabella.text()).toContain('il segno meno è un credito');
        expect(tabella.findAll('tbody tr').map((r) => r.findAll('td').map((c) => c.text()))).toEqual([
            ['Anna Bianchi, Int. 2', '− € 78,00', '€ 12,00', '+ € 90,00'],
            ['Mario Rossi, Int. 1', '− € 104,00', '€ 16,00', '+ € 120,00'],
        ]);
        const vuolDire = w!.get('[data-testid="che-cosa-vuol-dire"]').text();
        expect(vuolDire).toContain('Che cosa vuol dire.');
        expect(vuolDire).toContain('Riporti da esercizi precedenti');
        expect(vuolDire).not.toMatch(/€ \d/);
    });

    test('«Le registrazioni dopo l\'approvazione»: una tabella con la data, la riga grigia, il badge, l\'importo e «Apri», che apre la fattura nel cassetto', async () => {
        monta();
        const sezione = w!.get('[data-testid="registrazioni-dopo"]');

        expect(sezione.text()).toContain('Le registrazioni dopo l\'approvazione');
        expect(sezione.get('[data-testid="sotto-delle-registrazioni"]').text()).toBe('1 registrazione nuova dopo l\'assemblea del 10/02/2027.');
        const riga = sezione.get('[data-testid="registrazione-dopo"]');
        expect(riga.text()).toContain('Ft. G290-014/2026 - Pulizie Aurora s.r.l.');
        expect(riga.get('[data-testid="riga-grigia"]').text()).toContain('FTP-2027-00014 · registrata il 12/03/2027');
        expect(riga.get('[data-testid="badge-della-registrazione"]').text()).toBe('Nuova');
        expect(riga.text()).toContain('€ 300,00');
        // La frase «nel giornale …» e quella del conguaglio non si ripetono sotto la tabella delle voci.
        expect(w!.find('[data-testid="frasi-senza-cifra"]').exists()).toBe(false);
        await riga.get('[data-azione="apri-la-registrazione"]').trigger('click');

        const r = chiamate.reload.at(-1)!.opzioni;
        expect(r).toMatchObject({ only: ['cassetto'], data: { cassetto: 'dopo:nuova:77' }, preserveState: true, preserveScroll: true, replace: true });
        await risponde({ tipo: 'fattura', titolo: 'Fattura G290-014/2026', sotto: 'Pulizie Aurora s.r.l. · 22/12/2026 · € 300,00', href: '/fattura/945',
            righe: [{ etichetta: 'Fornitore', valore: 'Pulizie Aurora s.r.l.' }, { etichetta: 'Voce', valore: 'Pulizia scale', badge: 'Oltre il preventivo' }],
            registrazione: [{ conto: 'Costi per servizi', dare: 30000, avere: 0 }, { conto: 'Debiti verso fornitori', dare: 0, avere: 30000 }],
            avviso: { titolo: 'Registrata dopo l\'approvazione', testo: 'L\'hai registrata il 12/03/2027, dopo l\'assemblea del 10/02/2027: nel rendiconto approvato non c\'è.' },
            che_fare: [{ titolo: 'È del 2026 e va bene così', testo: 'non fai niente.' }, { titolo: 'È di un altro anno, o è sbagliata', testo: 'la correggi dalla fattura.' }],
            nota: 'È già pagata: si corregge con lo storno, prima del pagamento (da «Pagamenti fornitori») e poi della fattura.' });
        const testo = testoDelCassetto();
        expect(testo).toContain('Registrata dopo l\'approvazione. L\'hai registrata il 12/03/2027');
        expect(cassetto()!.querySelector('[data-testid="badge-della-voce"]')?.textContent).toBe('Oltre il preventivo');
        expect(cassetto()!.querySelector('[data-testid="registrazione-della-fattura"]')?.textContent).toContain('Costi per servizi');
        expect(testo).toContain('Che cosa puoi fare');
        expect(testo).toContain('È di un altro anno, o è sbagliata: la correggi dalla fattura.');
        expect(cassetto()!.querySelector('[data-testid="nota-dello-storno"]')?.textContent).toContain('prima del pagamento');
        expect(testo).toContain('Apri la fattura');
    });

    test('il conguaglio di ognuno dice su quante persone è cambiato, sotto il suo titolo', () => {
        monta();
        expect(w!.get('[data-testid="persone-su"]').text()).toBe('È cambiato per 3 persone su 3.');
    });

    test('una persona con due unità ha due righe ma conta una volta: la tessera e la riga dicono lo stesso numero', () => {
        monta({ delibera: { ...DELIBERA, confronto: { ...DELIBERA.confronto, persone_cambiate: 3, persone_diverse: 2, persone_su: 2 } } });
        expect(w!.get('[data-testid="persone-su"]').text()).toBe('È cambiato per 2 persone su 2.');
        expect(w!.get('[data-testid="tessera-del-confronto"]').text()).toContain('2 persone con un conguaglio diverso');
    });

    test('una registrazione cancellata del tutto dice che non si apre più, senza «Apri» e senza importo', () => {
        const cancellata = { scrittura_id: 90, cosa: 'tolta', data: null, protocollo: null, causale: null, importo: null, quando: null, cancellata: true, cassetto: null };
        monta({ delibera: { ...DELIBERA, confronto: { ...DELIBERA.confronto, scritture: [cancellata], scritture_quante: { nuova: 0, cambiata: 0, tolta: 1 } } } });
        const riga = w!.get('[data-testid="registrazione-dopo"]');

        expect(riga.text()).toContain('Registrazione cancellata');
        expect(riga.get('[data-testid="riga-grigia"]').text()).toBe('Cancellata del tutto: non si apre più.');
        expect(riga.get('[data-testid="badge-della-registrazione"]').text()).toBe('Tolta');
        expect(riga.find('[data-azione="apri-la-registrazione"]').exists()).toBe(false);
        expect(w!.get('[data-testid="sotto-delle-registrazioni"]').text()).toBe('1 registrazione tolta dopo l\'assemblea del 10/02/2027.');
    });

    test('«Come funziona» delle registrazioni apre la guida su «Le scelte», alla sua sezione', async () => {
        monta();
        await w!.get('[data-azione="come-funziona-registrazioni"]').trigger('click');
        expect(w!.findComponent(Guida).props()).toMatchObject({ open: true, scheda: 'scelte', sezione: 'registrazioni_dopo' });
    });

    test('una registrazione del pagamento apre il pagamento: il collegamento in fondo dice «Apri il pagamento»', async () => {
        monta();
        await w!.get('[data-azione="apri-la-registrazione"]').trigger('click');
        await risponde({ tipo: 'scrittura', titolo: 'Registrazione PAG-2027-00012', sotto: '22/12/2026 · Pag. G290-014/2026', href: '/pagamento/12', apri: 'Apri il pagamento',
            righe: [{ conto: 'Debiti verso fornitori', dare: 30000, avere: 0 }, { conto: 'Banca', dare: 0, avere: 30000 }] });
        expect(testoDelCassetto()).toContain('Apri il pagamento');
        expect(testoDelCassetto()).not.toContain('Apri la registrazione');
    });
});

describe('Sette registrazioni dopo l\'approvazione', () => {
    const R = (id: number, cosa: string, causale: string) => ({ scrittura_id: id, cosa, data: '2026-11-15', protocollo: `FTP-2027-000${id}`, causale, importo: 10000, quando: '2027-03-11', cassetto: `dopo:${cosa}:${id}` });
    const SETTE = [R(1, 'cambiata', 'Accantonamento'), R(2, 'tolta', 'Ft. Enel'), R(3, 'cambiata', 'Ft. Aurora'), R(4, 'cambiata', 'Ft. Verde'), R(5, 'nuova', 'Pag. Aurora'),
        R(6, 'nuova', 'Ft. Aurora 2'), R(7, 'nuova', 'Ft. Verde 2')];
    const conSette = () => ({ delibera: { ...DELIBERA, confronto: { ...DELIBERA.confronto, scritture: SETTE, scritture_quante: { nuova: 3, cambiata: 3, tolta: 1 } } } });

    test('la riga sotto il titolo le conta per che cosa è successo, e se ne vedono cinque con «e altre 2»', () => {
        monta(conSette());
        expect(w!.get('[data-testid="sotto-delle-registrazioni"]').text()).toBe('7 registrazioni dopo l\'assemblea del 10/02/2027: 3 nuove, 3 cambiate e 1 tolta.');
        const righe = w!.findAll('[data-testid="registrazioni-dopo"] [data-testid="registrazione-dopo"]');
        expect(righe).toHaveLength(5);
        expect(righe.map((r) => r.get('[data-testid="badge-della-registrazione"]').text())).toEqual(['Cambiata', 'Tolta', 'Cambiata', 'Cambiata', 'Nuova']);
        expect(righe[1].get('[data-testid="riga-grigia"]').text()).toContain('tolta il 11/03/2027');
        expect(righe[0].get('[data-testid="riga-grigia"]').text()).toContain('cambiata il 11/03/2027');
        expect(w!.get('[data-azione="altre-registrazioni"]').text()).toContain('e altre 2');
        expect(w!.get('[data-testid="tessera-del-confronto"]').text()).toContain('3 registrazioni nuove, 3 cambiate e 1 tolta');
    });

    test('«e altre 2» apre l\'elenco intero nel cassetto senza chiederlo al server, e una riga apre il suo cassetto con «‹ Torna alle registrazioni»', async () => {
        monta(conSette());
        await w!.get('[data-azione="altre-registrazioni"]').trigger('click');
        await nextTick();
        expect(chiamate.reload).toHaveLength(0);
        expect(cassetto()!.getAttribute('data-vista')).toBe('registrazioni');
        expect(cassetto()!.querySelectorAll('[data-testid="registrazione-dopo"]')).toHaveLength(7);
        expect(testoDelCassetto()).toContain('7 registrazioni dopo l\'assemblea del 10/02/2027');
        (cassetto()!.querySelectorAll('[data-testid="registrazione-dopo"]')[6].querySelector('[data-azione="apri-la-registrazione"]') as HTMLElement).click();
        await nextTick();
        expect(chiamate.reload.at(-1)!.opzioni.data).toEqual({ cassetto: 'dopo:nuova:7' });
        await risponde({ tipo: 'scrittura', titolo: 'Registrazione FTP-2027-0007', sotto: '15/11/2026', href: '/s/7', righe: [] });
        expect(testoDelCassetto()).toContain('Torna alle registrazioni');
    });
});

describe('«Il verbale»', () => {
    test('apre il cassetto con i dati della versione, senza chiedere niente al server; senza il documento dice che non è allegato', async () => {
        monta();
        await w!.get('[data-azione="il-verbale"]').trigger('click');
        await nextTick();

        expect(chiamate.reload).toHaveLength(0);
        expect(cassetto()!.querySelector('[data-testid="titolo-del-cassetto"]')!.textContent).toBe('Il verbale 1/2027');
        expect(testoDelCassetto()).toContain('Assemblea del 10/02/2027');
        // La riga «Il punto «Approvazione del rendiconto …»» non c'è: il server non la manda, e non si scrive a mano.
        expect(testoDelCassetto()).not.toContain('Approvazione del rendiconto');
        expect(testoDelCassetto()).toContain('Versione 1, presentata il 20/01/2027');
        expect(testoDelCassetto()).toContain('Il verbale non è allegato. Lo alleghi dalla Sintesi del rendiconto.');
        expect(cassetto()!.querySelector('iframe')).toBeNull();
    });

    test('con il documento c\'è l\'anteprima, «Scarica il verbale» e «Il rendiconto approvato»', async () => {
        monta({ delibera: { ...DELIBERA, versione: { ...DELIBERA.versione, verbale_href: '/documenti/9', verbale_nome: 'verbale.pdf', verbale_mime: 'application/pdf', pdf_href: '/rendiconto.pdf' } } });
        await w!.get('[data-azione="il-verbale"]').trigger('click');
        await nextTick();

        expect(cassetto()!.querySelector('iframe')!.getAttribute('src')).toBe('/documenti/9');
        expect(cassetto()!.querySelector('[data-azione="scarica-verbale"]')!.getAttribute('href')).toBe('/documenti/9');
        expect(cassetto()!.querySelector('[data-azione="rendiconto-approvato"]')!.getAttribute('href')).toBe('/rendiconto.pdf');
        expect(testoDelCassetto()).not.toContain('non è allegato');
    });
});

describe('I cassetti dei controlli', () => {
    test('dove c\'è un cassetto c\'è un pulsante chiaro; il collegamento sottolineato resta solo dove esce davvero', async () => {
        monta();
        await alPasso(1);

        expect(w!.findAll('[data-azione="apri-cassetto"]').map((b) => b.text())).toEqual(['I controlli', 'Quali', 'Quale', 'Le fatture']);
        expect(w!.get('[data-controllo="risultato"] a').text()).toBe('Apri il conguaglio');
        expect(w!.find('[data-controllo="tornano"] a').exists()).toBe(false);
    });

    test('«I controlli» chiede il cassetto con una visita parziale e lo mostra con «Apri la scheda dei controlli»', async () => {
        monta();
        await alPasso(1);
        await w!.get('[data-cassetto="controlli"]').trigger('click');

        expect(chiamate.reload).toHaveLength(1);
        expect(chiamate.reload[0].opzioni).toMatchObject({ only: ['cassetto'], data: { cassetto: 'controlli' }, preserveState: true, preserveScroll: true, replace: true });
        await nextTick();
        expect(testoDelCassetto()).toContain('Lo sto leggendo');

        await risponde({ tipo: 'controlli', titolo: 'I controlli del 2026', sotto: '13 tornano', href: '/rendiconto/controlli', evidenzia: null,
            controlli: [{ id: 'AB', nome: 'Attivo e passivo', esito: 'quadra', breve: '€ 1,00 = € 1,00', nota: null }, { id: 'CN', nome: 'Casse sotto zero', esito: 'segnalazione', breve: null, nota: 'Una cassa è sotto zero.' }] });
        expect(testoDelCassetto()).toContain('I controlli del 2026');
        expect(testoDelCassetto()).toContain('Attivo e passivo');
        expect(testoDelCassetto()).toContain('Una cassa è sotto zero.');
        expect(cassetto()!.querySelector('[data-azione="apri-la-pagina"]')!.textContent).toBe('Apri la scheda dei controlli');
        expect(cassetto()!.querySelector('[data-azione="apri-la-pagina"]')!.getAttribute('href')).toBe('/rendiconto/controlli');
    });

    test('un cassetto che il server non apre lo dice, senza rompere la pagina', async () => {
        monta();
        await alPasso(1);
        await w!.get('[data-cassetto="sforo"]').trigger('click');
        await risponde(null);

        expect(cassetto()!.querySelector('[data-testid="cassetto-non-si-apre"]')).not.toBeNull();
    });

    test('«Le fatture» apre i mesi dei due anni, con il tratteggio dove c\'era una fattura e quest\'anno no; «Apri» su una fattura apre un altro cassetto e «‹ Torna alle fatture di Luce» riporta indietro senza chiedere di nuovo', async () => {
        monta();
        await alPasso(1);
        await w!.get('[data-cassetto="fatture_voce:7"]').trigger('click');
        const mesi = (n: number) => Array.from({ length: 12 }, (_, i) => (n === 6 ? (i % 2 === 0 ? 1 : 0) : (i < 4 && i % 2 === 0 ? 1 : 0)));
        await risponde({ tipo: 'fatture_voce', titolo: 'Luce: le fatture del 2025 e del 2026', sotto: 'Enel · 6 nel 2025, 3 nel 2026', href: '/fatture', anni: [{ anno: '2025', fornitore: 'Enel', mesi: mesi(6) }, { anno: '2026', fornitore: 'Enel', mesi: mesi(3) }],
            fatture: [{ fattura_id: 9, data: '2026-01-15', numero: '2026/0114', fornitore: 'Enel', importo: 9640, cassetto: 'fattura:9' }] });

        expect(cassetto()!.querySelector('[data-mese="2025-1"]')!.getAttribute('data-stato')).toBe('si');
        expect(cassetto()!.querySelector('[data-mese="2025-2"]')!.getAttribute('data-stato')).toBe('no');
        expect(cassetto()!.querySelector('[data-mese="2026-5"]')!.getAttribute('data-stato')).toBe('manca');
        expect(cassetto()!.querySelector('[data-mese="2026-1"]')!.getAttribute('data-stato')).toBe('si');
        expect(testoDelCassetto()).toContain('15/01/2026 · Ft. 2026/0114');
        expect(testoDelCassetto()).toContain('Apri l\'elenco delle fatture');
        expect(cassetto()!.querySelector('[data-azione="torna-indietro"]')).toBeNull();

        (cassetto()!.querySelector('[data-azione="apri-fattura"]') as HTMLElement).click();
        await nextTick();
        expect(chiamate.reload.at(-1)!.opzioni.data).toEqual({ cassetto: 'fattura:9' });
        await risponde({ tipo: 'fattura', titolo: 'Fattura 2026/0114', sotto: 'Enel', href: '/fattura/9', righe: [{ etichetta: 'Fornitore', valore: 'Enel Energia s.p.a.' }] });
        expect(testoDelCassetto()).toContain('Enel Energia s.p.a.');
        const indietro = cassetto()!.querySelector('[data-azione="torna-indietro"]') as HTMLElement;
        expect(indietro.textContent!.trim()).toBe('Torna alle fatture di Luce');

        const richieste = chiamate.reload.length;
        indietro.click();
        await nextTick();
        expect(chiamate.reload).toHaveLength(richieste);
        expect(testoDelCassetto()).toContain('Luce: le fatture del 2025 e del 2026');
    });

    test('«Quali» apre le fatture da pagare, ognuna con «Apri» e la data del pagamento se c\'è; «Quale» le voci oltre il preventivo', async () => {
        monta();
        await alPasso(1);
        await w!.get('[data-cassetto="fatture_da_pagare"]').trigger('click');
        await risponde({ tipo: 'fatture_da_pagare', titolo: 'Le fatture da pagare', sotto: '2 fatture, € 540,00', href: '/fatture?stato=da_pagare',
            fatture: [{ fattura_id: 1, data: '2026-11-02', numero: '12', fornitore: 'Pulizie Aurora', importo: 30000, da_pagare: 30000, pagata_il: null, cassetto: 'fattura:1' },
                { fattura_id: 2, data: '2026-10-02', numero: '9', fornitore: 'Idraulica Rossi', importo: 24000, da_pagare: 0, pagata_il: '2027-01-05', cassetto: 'fattura:2' }] });

        expect(testoDelCassetto()).toContain('Pulizie Aurora');
        expect(testoDelCassetto()).toContain('Da pagare € 300,00');
        expect(testoDelCassetto()).toContain('Pagata il 05/01/2027');
        expect(cassetto()!.querySelectorAll('[data-azione="apri-fattura"]')).toHaveLength(2);

        w!.findComponent(Cassetti).vm.$emit('update:open', false);
        await nextTick();
        await w!.get('[data-cassetto="sforo"]').trigger('click');
        await risponde({ tipo: 'sforo', titolo: 'Le voci oltre il preventivo', sotto: '1 voce', href: '/riepilogo', voci: [{ voce: 'Pulizia scale', preventivo: 90000, speso: 100000, oltre: 10000 }] });
        expect(testoDelCassetto()).toContain('Pulizia scale');
        expect(testoDelCassetto()).toContain('€ 100,00');
        expect(testoDelCassetto()).toContain('Apri il riepilogo del rendiconto');
    });

    test('chiuso il cassetto, la pila si svuota e un cassetto già letto si chiede di nuovo', async () => {
        monta();
        await alPasso(1);
        await w!.get('[data-cassetto="controlli"]').trigger('click');
        await risponde({ tipo: 'controlli', titolo: 'I controlli', sotto: '', href: '/x', evidenzia: null, controlli: [] });
        const comp = w!.findComponent(Cassetti);
        comp.vm.$emit('update:open', false);
        await nextTick();
        expect(comp.props('open')).toBe(false);
        expect(comp.props('pila')).toEqual([]);

        await w!.get('[data-cassetto="controlli"]').trigger('click');
        expect(chiamate.reload).toHaveLength(2);
    });
});

describe('Rate non pagate: il prima e il dopo di una persona vera', () => {
    const allePate = async () => { monta(); await alPasso(3); };

    test('la frase dice le persone, e le due schede hanno il mini prospetto con le cifre dell\'esempio e la riga «Quando»', async () => {
        await allePate();

        expect(w!.get('[data-testid="frase-delle-rate"]').text()).toBe('Ci sono rate emesse e non pagate per € 270,00, di 1 persona. Chi sono');
        const restano = w!.get('[data-scelta="restano"]');
        expect(restano.text()).toContain('Mario Rossi paga la rata 4 del 2026 dove è, con la sua scadenza. Il saldo del 2027 è solo il conguaglio.');
        expect(restano.get('[data-testid="prima-e-dopo-restano"]').findAll('tr').map((r) => r.text())).toEqual(['Rata 4 del 2026€ 270,00 da pagare', 'Saldo del 2027, Contabilità generale− € 104,00']);
        expect(restano.text()).toContain('Quando: c\'è già un sollecito o un decreto ingiuntivo su quella rata, e vuoi che resti lei.');

        const saldo = w!.get('[data-scelta="nel_saldo"]');
        expect(saldo.text()).toContain('La rata 4 del 2026 risulta «portata nel 2027», e i € 270,00 entrano nel saldo del 2027: un numero solo, chiesto con le rate del 2027.');
        expect(saldo.get('[data-testid="prima-e-dopo-nel-saldo"]').findAll('tr').map((r) => r.text())).toEqual(['Rata 4 del 2026portata nel 2027', 'Saldo del 2027, Contabilità generale€ 166,00']);
        expect(saldo.text()).toContain('Quando: vuoi ripartire con un conto solo per persona. Interessi e solleciti già addebitati restano sulla rata vecchia.');
    });

    test('le schede sono radio neri; la scelta si fa e «Avanti» si accende', async () => {
        await allePate();
        const radio = w!.findAll('[data-testid="passo-rate"] input[type="radio"]');

        expect(radio).toHaveLength(2);
        expect(radio.every((r) => r.classes().includes('accent-neutral-950'))).toBe(true);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(true);
        await w!.get('[data-scelta="nel_saldo"] input').setValue(true);
        expect((avanti().element as HTMLButtonElement).disabled).toBe(false);
        expect(w!.get('[data-scelta="nel_saldo"]').attributes('data-attiva')).toBe('si');
    });

    test('la testa è come quella delle carte: «Come funziona» apre la guida alla sezione delle rate non pagate, e il badge passa da «Da scegliere» a «Scelto»', async () => {
        await allePate();
        const testa = w!.get('[data-testid="testa-delle-rate"]');

        expect(testa.get('[data-testid="badge-delle-rate"]').text()).toBe('Da scegliere');
        await w!.get('[data-scelta="nel_saldo"] input').setValue(true);
        expect(testa.get('[data-testid="badge-delle-rate"]').text()).toBe('Scelto');
        await testa.get('[data-azione="come-funziona-rate"]').trigger('click');
        expect(w!.findComponent(Guida).props()).toMatchObject({ open: true, scheda: 'scelte', sezione: 'rate_non_pagate' });
    });

    test('le rate non pagate e la conferma stanno a tutta larghezza, come la delibera: non mezza scheda vuota a destra', async () => {
        await allePate();
        expect(w!.get('[data-testid="passo-rate"]').classes()).not.toContain('max-w-3xl');
        await w!.get('[data-scelta="restano"] input').setValue(true);
        await avanti().trigger('click');
        expect(w!.get('[data-testid="passo-conferma"]').classes()).not.toContain('max-w-3xl');
    });

    test('«Chi sono» apre il cassetto con l\'elenco; «Estratto conto» lo cambia, e «‹ Torna all\'elenco» lo riporta indietro', async () => {
        await allePate();
        await w!.get('[data-azione="chi-sono"]').trigger('click');
        await nextTick();

        expect(chiamate.reload).toHaveLength(0);
        expect(cassetto()!.querySelector('[data-testid="titolo-del-cassetto"]')!.textContent).toBe('Chi ha rate non pagate del 2026');
        (cassetto()!.querySelector('[data-azione="estratto-conto"]') as HTMLElement).click();
        await nextTick();
        expect(chiamate.reload.at(-1)!.opzioni.data).toEqual({ cassetto: 'estratto:3' });
        await risponde({ tipo: 'estratto', titolo: 'Mario Rossi, Int. 1', sotto: 'Estratto conto del 2026 · Contabilità generale', href: '/estratto/3',
            rate: [{ gestione: 'Contabilità generale', piano: 'Rate 2026', numero: 3, scadenza: '2026-09-01', chiesto: 27000, pagato: 27000, resta: 0, portata: false },
                { gestione: 'Contabilità generale', piano: 'Rate 2026', numero: 4, scadenza: '2026-12-01', chiesto: 27000, pagato: 0, resta: 27000, portata: false }],
            totali: { chiesto: 54000, pagato: 27000, resta: 27000 } });

        expect(testoDelCassetto()).toContain('Estratto conto del 2026');
        expect(cassetto()!.querySelectorAll('[data-testid="rata-dell-estratto"]')).toHaveLength(2);
        expect(testoDelCassetto()).toContain('Totale€ 540,00€ 270,00€ 270,00');
        expect(cassetto()!.querySelector('[data-azione="apri-la-pagina"]')!.textContent).toBe('Apri l\'estratto conto intero');
        const indietro = cassetto()!.querySelector('[data-azione="torna-indietro"]') as HTMLElement;
        expect(indietro.textContent!.trim()).toBe('Torna all\'elenco');
        indietro.click();
        await nextTick();
        expect(cassetto()!.querySelector('[data-testid="cassetto-chi-sono"]')).not.toBeNull();
    });
});

describe('Da decidere: «Come funziona», la finestra delle rate, e «Vai»', () => {
    const RATE = [{ piano_rate_id: 4, piano: 'Rate tetto 2026', rata_id: 41, numero: 2, scadenza: '2026-07-01', importo: 300000, persone: 3, emetti_href: '/piani/4/emetti', acconti_href: '/piani/4/acconti' }];
    const CARTA = { chiave: 'rate_mai_emesse', da_scegliere: true, scelta: null, importo: 300000, frase: 'La rata non è mai stata emessa.', titolo: 'Rate mai emesse, € 3.000,00',
        caso: 'Nel piano «Rate tetto 2026» la rata 2, con scadenza 01/07/2026, non è mai stata emessa.', rate: RATE };
    const conLaCarta = () => monta({ decidere: { carte: [CARTA], da_scegliere: 1, indirizzo_emissione: '/piani' } });

    test('«Come funziona» di una carta apre la guida su «Le scelte», alla sezione di quella carta; il pulsante «Guida» sulla scheda «I passi»', async () => {
        conLaCarta();
        await alPasso(2);
        await w!.get('[data-azione="come-funziona"]').trigger('click');

        expect(w!.findComponent(Guida).props()).toMatchObject({ open: true, scheda: 'scelte', sezione: 'rate_mai_emesse' });
        await w!.get('[data-azione="guida"]').trigger('click');
        expect(w!.findComponent(Guida).props()).toMatchObject({ open: true, scheda: 'passi', sezione: null });
    });

    test('«Emettile adesso» ha il pulsante «Emetti le rate…», e dopo l\'emissione la pagina rilegge decidere, passi, rate non pagate e conferma senza uscire', async () => {
        conLaCarta();
        await alPasso(2);
        expect(w!.get('[data-carta="rate_mai_emesse"]').text()).toContain('Rate mai emesse, € 3.000,00');
        await w!.get('[data-azione="emetti-adesso"]').trigger('click');
        await nextTick();

        const finestra = document.body.querySelector('[data-testid="finestra-emetti-rate"]')!;
        expect(finestra.textContent).toContain('Emetti le rate mai emesse del 2026');
        (finestra.querySelector('[data-azione="emetti"]') as HTMLElement).click();
        await nextTick();
        expect(chiamate.post.at(-1)!.url).toBe('/piani/4/emetti');
        chiamate.get = [];
        chiamate.post.at(-1)!.opzioni.onSuccess({});
        await nextTick();

        expect(chiamate.get.at(-1)!.opzioni).toMatchObject({ only: ['decidere', 'passi', 'rate_non_pagate', 'conferma'], preserveState: true, preserveScroll: true });
    });
});

describe('Conferma: «Vai» porta al passo', () => {
    test('con una scelta che manca nelle rate non pagate, «Vai» riapre quel passo', async () => {
        monta();
        await alPasso(3);
        await w!.get('[data-scelta="restano"] input').setValue(true);
        await avanti().trigger('click');
        w!.unmount();

        monta({ conferma: { ...CONFERMA, si_puo: false, mancano: [{ chiave: 'rate_non_pagate', frase: 'Scegli.', quali: [], passo: 'rate', breve: 'Le rate non pagate' }] } });
        await alPasso(3);
        await w!.get('[data-scelta="nel_saldo"] input').setValue(true);
        await avanti().trigger('click');
        await w!.get('[data-azione="vai"]').trigger('click');

        expect(w!.find('[data-testid="passo-rate"]').exists()).toBe(true);
    });
});
