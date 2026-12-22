// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La scheda «Conguaglio»: dice le righe che il server le dà, senza sommarne; il più sul conguaglio e sul saldo a debito; i giorni; le note per
 * l'amministratore sotto la riga; il foglio e l'estratto conto di ogni persona; le righe dopo, a pagine; i fogli in un archivio con il numero delle
 * persone scelte e il tetto. Nessuna delle parole che una proposta non dice.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import vSelect from 'vue-select';

const visita = vi.fn();
vi.mock('@inertiajs/vue3', () => ({
    router: { get: (...a: unknown[]) => visita(...a), reload: vi.fn() },
    Head: { template: '<span />' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ props: { flash: undefined } }),
}));
// Il menu con i tre puntini, aperto: le voci si leggono senza cliccare.
vi.mock('@/components/ui/dropdown-menu', () => {
    const pezzo = { template: '<div><slot /></div>' };
    return { DropdownMenu: pezzo, DropdownMenuContent: pezzo, DropdownMenuItem: pezzo, DropdownMenuLabel: pezzo, DropdownMenuTrigger: pezzo };
});
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generateRoute: (nome: string) => nome,
        generatePath: (p: string, parametri: Record<string, unknown> = {}) => `/${Object.entries(parametri).reduce((s, [k, v]) => s.replace(`:${k}`, String(v)), p)}`,
    }),
}));
(globalThis as any).route = (nome: string, p: Record<string, number>) => `/${nome}/${p.condominio}/${p.esercizio}`;

const Pagina = (await import('./Conguaglio.vue')).default;

const riga = (extra: Record<string, unknown>) => ({
    anagrafica_id: 1, nome: 'Neri', immobile_id: 11, unita: 'Int. U1', giorni: null, a: 210000, personali: 0, b: 200000, b_non_emesse: 0, conguaglio: 10000,
    posizione: 30000, fuori: 0, saldo: 40000, non_disponibile: null, note: [], subtotale: false, gestione_id: 7, ...extra,
});
const totali = { a: 420000, personali: 8000, b: 400000, conguaglio: 28000, posizione: 30000, fuori_dalle_rate: 0, saldo: 58000, non_disponibili: 0 };
/** Come arrivano senza filtri: le voci dei menu e nessuna scelta. */
const filtri = (extra: Record<string, unknown> = {}) => ({
    attivi: false, per_righe: false, query: {}, solo: [], gestione: null, verso: null,
    voci: [{ id: 'p2', nome: 'Bianchi', con: 'Int. U2' }, { id: 'p1', nome: 'Neri', con: 'Int. U1' }, { id: 'u12', nome: 'Int. U2', con: 'Bianchi, Rossi' }],
    gestioni: [{ id: 7, nome: 'Ordinaria 2026' }, { id: 8, nome: 'Riscaldamento' }], nomi: ['Bianchi', 'Neri', 'Verdi'], per_gestione: { 7: { mostrate: 3, tutte: 3 } }, ...extra,
});
const props = (extra: Record<string, unknown> = {}) => ({
    condominio: { id: 3, nome: 'Via Verdi' }, condomini: [], esercizio: { id: 9, nome: 'Esercizio 2026' }, esercizi: [],
    conguaglio: {
        gestioni: [{ id: 7, nome: 'Ordinaria 2026', tipo: 'ordinaria', non_calcolabile: null, totali,
            gia_versato_senza_titolare: 'Già versato registrato e non usato di unità senza un titolare di diritto reale alla data (Int. U3): € 100,01. Resta della gestione: non è nel conguaglio di nessuno.',
            non_attribuite: [{ conto_id: 5, voce: 'Varie', piano_conto_id: 4, importo: 12345, motivo: 'La voce non ha una tabella millesimale. Collega una tabella con i millesimi alla voce.' }] }],
        da_altre_gestioni: { nome: 'Da altre gestioni e da esercizi prima', totali: null },
        fuori_dai_capitoli: [],
        condominio: { ...totali, non_attribuite: 12345, non_emesse: 50000 },
        non_disponibili: 'Le righe non disponibili (1, spese dell\'esercizio € 840,00) non sono nei totali.',
        data: { alla: '2026-12-31', finito: true, calcolato_il: '10/01/2027 alle 10:00', frase: 'Alla fine dell\'esercizio, il 31/12/2026; calcolato il 10/01/2027 alle 10:00.' },
        secondi: 1.5,
        righe: [
            riga({ anagrafica_id: 2, nome: 'Bianchi', immobile_id: 12, unita: 'Int. U2', giorni: 181, a: 62482, b: 59507, conguaglio: 2975, posizione: 0, fuori: -60493, saldo: -57518, note: ['Nelle quote € -604,93 della coppia del passaggio.'] }),
            riga({ non_emesse: 50000 }),
            riga({ anagrafica_id: 4, nome: 'Verdi', immobile_id: 13, unita: 'Int. U3', non_disponibile: 'Il passaggio non ha la cifra nel registro.', b: null, conguaglio: null, saldo: null }),
        ],
        pagine: { corrente: 1, ultima: 2, per_pagina: 200, righe: 450, dopo: 250 },
    },
    frasi: { proposta: 'Proposta di conguaglio, da approvare dall\'assemblea: si registra quando il rendiconto è approvato.', segno: 'Positivo vuol dire da versare, negativo a credito.',
        competenza: 'Per competenza.', giorni: 'I giorni.', centesimi: 'Al centesimo.', colonne: 'Conguaglio = A + personali − B.' },
    fogli: { tutto: 230, pagina: 180, tetto: 200 },
    filtri: filtri(),
    ...extra,
});

let w: VueWrapper | null = null;
const monta = (extra: Record<string, unknown> = {}) => {
    w?.unmount();
    const slot = { template: '<div><slot /></div>' };
    w = mount(Pagina, { props: props(extra) as any, global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, PageHeaderGuide: slot, Alert: slot } } });

    return w;
};
const testo = (s: string) => s.replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
afterEach(() => { w?.unmount(); w = null; });

describe('la spiegazione corta e l\'inquilino senza rate', () => {
    const nora = { gestione_id: 7, immobile_id: 12, inquilino_id: 8, inquilino: 'Nora', a_chi: 'Bianchi', parte: 19055, giorni: 184, scelta: 'proprietario_rimborsa',
        salvata: false, importo_inquilino: 0, importo_salvato: null, nota: null, chiuso: false, base_a_chi: -13055, altre_non_salvate: [],
        frase: 'Di cui € 190,55 di Nora (senza rate): li rimborsa a Bianchi (proposta).' };

    test('una riga sotto i filtri: quante persone, di quando sono le cifre, «Come si legge»; la formula e il testo lungo sono nella guida', () => {
        const base = props();
        const p = monta({ conguaglio: { ...base.conguaglio, data: { alla: '2026-11-29', finito: false, calcolato_il: '29/11/2026 alle 14:24', frase: 'Esercizio aperto…' } } });
        expect(testo(p.find('[data-test="di-chi"]').html())).toBe('230 persone · a oggi, 29/11/2026 alle 14:24: cambia a ogni registrazione · Come si legge');
        expect(p.find('[data-test="come-si-legge"]').exists()).toBe(true);
        expect(p.find('[data-test="come-leggere"]').exists()).toBe(false);
    });

    test('la riga sotto chi ha la cifra, con «Cambia» che apre la finestra', async () => {
        const base = props();
        const righe = [{ ...base.conguaglio.righe[0], senza_rate: [nora] }];
        const p = monta({ conguaglio: { ...base.conguaglio, righe } });
        expect(testo(p.find('[data-test="senza-rate"]').html())).toBe('Di cui € 190,55 di Nora (senza rate): li rimborsa a Bianchi (proposta). Cambia');
        await p.find('[data-test="cambia-senza-rate"]').trigger('click');
        expect((p.vm as any).senzaRate.riga.inquilino).toBe('Nora');
    });
});

describe('la scheda «Conguaglio»', () => {
    test('le righe del server con il segno, i giorni, la nota sotto la riga, «non disponibile», il foglio e l\'estratto conto, la riga del condominio', () => {
        const p = monta();
        const righe = p.findAll('[data-test="riga"]');
        expect(righe).toHaveLength(3);
        expect(testo(righe[0].html())).toContain('Bianchi');
        expect(testo(righe[0].html())).toContain('181 giorni');
        expect(testo(righe[0].html())).toContain('Conguaglio € 29,75 da versare');
        expect(testo(righe[0].html())).toContain('Saldo finale € 575,18 a credito');
        // La parola al posto del segno: nessun più né meno davanti alla cifra.
        expect(testo(righe[0].html())).not.toMatch(/€ [+-]/);
        expect(testo(p.findAll('[data-test="note"]')[0].html())).toBe('Nelle quote € -604,93 della coppia del passaggio.');
        expect(testo(righe[1].html())).toContain('Conguaglio € 100,00 da versare');
        // Il saldo con le rate non ancora emesse lo dice sotto la cifra; senza, niente.
        expect(testo(righe[1].find('[data-test="non-emesse-riga"]').html())).toBe('più € 500,00 da emettere');
        expect(righe[0].find('[data-test="non-emesse-riga"]').exists()).toBe(false);
        // Una colonna vuota in tutte le righe non c'è; quella con una cifra in almeno una riga sì.
        expect(p.find('[data-colonna="personali"]').exists()).toBe(false);
        expect(righe[1].find('[data-colonna="fuori"]').text()).toContain('—');
        expect(testo(righe[2].html())).toContain('non disponibile');
        expect(testo(p.findAll('[data-test="note"]')[1].html())).toBe('Non disponibile: Il passaggio non ha la cifra nel registro.');
        // Il menu con i tre puntini: due voci con le parole.
        expect(righe[1].find('[data-test="azioni"]').attributes('aria-label')).toBe('Azioni per Neri');
        expect(righe[1].findAll('a').map((a) => testo(a.html()))).toEqual(['Il suo foglio, in PDF', 'Il suo estratto conto']);
        expect(righe[1].findAll('a').map((a) => a.attributes('href'))).toEqual(['/gestionale/3/esercizi/9/rendiconto/conguaglio/fogli/1', '/gestionale/3/anagrafiche/1/estratto-conto']);
        expect(testo(p.find('[data-test="condominio"]').html())).toBe('Il condominio Spese € 4.200,00 Personali non chieste € 80,00 Quote dei piani € 4.000,00 Conguaglio € 280,00 da versare '
            + 'Posizione sulle rate € 300,00 da versare Saldo finale € 580,00 da versare Il saldo non comprende le rate non ancora emesse: € 500,00.');
        // Il già versato non usato di un'unità senza titolare: una riga della gestione, sotto le righe.
        expect(testo(p.find('[data-test="senza-titolare"]').html())).toBe('Ordinaria 2026: Già versato registrato e non usato di unità senza un titolare di diritto reale alla data (Int. U3): € 100,01. Resta della gestione: non è nel conguaglio di nessuno.');
        expect(testo(p.find('[data-test="non-attribuita"]').html())).toBe('Varie (Ordinaria 2026): € 123,45 non attribuiti. La voce non ha una tabella millesimale. Collega una tabella con i millesimi alla voce. Apri il riepilogo');
        expect(p.find('[data-test="apri-riepilogo"]').attributes('href')).toBe('/gestionale/3/esercizi/9/rendiconto/riepilogo-finanziario');
        expect(testo(p.find('[data-test="non-disponibili"]').html())).toBe('Le righe non disponibili (1, spese dell\'esercizio € 840,00) non sono nei totali.');
        expect(p.find('[data-test="non-attribuita"] a').attributes('href')).toBe('/gestionale/3/esercizi/9/piani-conti/4');
        expect(testo(p.find('[data-test="data"]').html())).toBe('al 31/12/2026, calcolato il 10/01/2027 alle 10:00');
        expect(testo(p.find('[data-test="pagine"]').html())).toContain('altre 250 righe');
        expect(p.find('[data-test="altre"]').attributes('href')).toBe('/gestionale/3/esercizi/9/rendiconto/conguaglio?pagina=2');
        expect(p.find('[data-scheda="conguaglio"]').attributes('aria-current')).toBe('page');
    });

    test('chi ha avuto l\'unità in più di un ruolo: sotto l\'unità i giorni di ogni ruolo, con il ruolo; con un ruolo solo il numero dei giorni', () => {
        const righe = (extra: Record<string, unknown>) => props({ conguaglio: { ...props().conguaglio, righe: [riga(extra)] } });
        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        const monta2 = (extra: Record<string, unknown>) => mount(Pagina, { props: righe(extra) as any, global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, PageHeaderGuide: slot, Alert: slot } } });
        const due = monta2({ nome: 'Nora', giorni: null, giorni_per_ruolo: [{ ruolo: 'inquilino', giorni: 59 }, { ruolo: 'proprietario', giorni: 306 }] });
        expect(testo(due.find('[data-test="giorni"]').html())).toBe('59 giorni come inquilino, 306 giorni come proprietario');
        due.unmount();
        const nuda = monta2({ nome: 'Nina', giorni: null, giorni_per_ruolo: [{ ruolo: 'nuda_proprietario', giorni: 1 }] });
        expect(testo(nuda.find('[data-test="giorni"]').html())).toBe('1 giorno come nudo proprietario');
        nuda.unmount();
        const uno = monta2({ nome: 'Bianchi', giorni: 181, giorni_per_ruolo: [] });
        expect(testo(uno.find('[data-test="giorni"]').html())).toBe('181 giorni');
        uno.unmount();
        // Tutto l'anno, o una riga senza i giorni per ruolo: niente.
        const tutto = monta2({ giorni: null });
        expect(tutto.find('[data-test="giorni"]').exists()).toBe(false);
        tutto.unmount();
    });

    test('il sottotitolo: l\'esercizio e la frase della proposta, con un punto e i due punti una volta sola', () => {
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, { props: props() as any, global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, Alert: slot,
            PageHeaderGuide: { props: ['pageSubtitle'], template: '<div data-test="sottotitolo">{{ pageSubtitle }}</div>' } } } });
        const sotto = w.find('[data-test="sottotitolo"]').text();
        expect(sotto).toBe('Esercizio 2026. Proposta di conguaglio, da approvare dall\'assemblea: si registra quando il rendiconto è approvato.');
        expect(sotto.split(':')).toHaveLength(2);
    });

    test('i due menu: «Stampa» con le due stampe, «Fogli per le persone» con i fogli; oltre il tetto si scaricano quelli della pagina', async () => {
        const p = monta();
        expect(p.find('[data-test="menu-stampa"]').text()).toBe('Stampa');
        expect(p.find('[data-test="menu-fogli"]').text()).toBe('Fogli per le persone');
        expect(testo(p.find('[data-test="stampa-per-persona"]').html())).toBe('Conguaglio per persona tutte le persone in una stampa');
        expect(p.find('[data-test="scarica-fogli"]').exists()).toBe(false);
        expect(testo(p.find('[data-test="scarica-pagina"]').html())).toBe('Scarica i 180 fogli di questa pagina in un archivio ne stanno al massimo 200');
        expect(p.find('[data-test="scarica-pagina"]').attributes('href')).toBe('/gestionale.esercizi.rendiconto.conguaglio.fogli/3/9?pagina=1');
        // Le persone si scelgono con i filtri: il riquadro con le tre scelte non c'è più.
        expect(p.find('input[type="radio"]').exists()).toBe(false);
        expect(p.text()).not.toContain('Con un indirizzo email');

        const base = props();
        const poche = monta({ fogli: { tutto: 11, pagina: 11, tetto: 200 }, conguaglio: { ...base.conguaglio, pagine: { corrente: 1, ultima: 1, per_pagina: 200, righe: 12, dopo: 0 } } });
        expect(testo(poche.find('[data-test="scarica-fogli"]').html())).toBe('Scarica gli 11 fogli un PDF a testa, in un archivio');
        expect(poche.find('[data-test="scarica-fogli"]').attributes('href')).toBe('/gestionale.esercizi.rendiconto.conguaglio.fogli/3/9');
        expect(poche.find('[data-test="scarica-pagina"]').exists()).toBe(false);
    });

    test('una persona sola: «Scarica il foglio» dice «in PDF», e anche «Scarica il foglio di questa pagina» quando nella pagina ce n\'è una; il server dà il PDF (Coda 1094)', async () => {
        const base = props();
        const una = monta({ fogli: { tutto: 1, pagina: 1, tetto: 200 }, conguaglio: { ...base.conguaglio, pagine: { corrente: 1, ultima: 1, per_pagina: 200, righe: 2, dopo: 0 } } });
        expect(testo(una.find('[data-test="scarica-fogli"]').html())).toBe('Scarica il foglio in PDF');
        expect(una.find('[data-test="scarica-fogli"]').attributes('href')).toBe('/gestionale.esercizi.rendiconto.conguaglio.fogli/3/9');

        // L'ultima pagina con una persona sola, oltre il tetto: il foglio di quella pagina è un PDF, non un archivio.
        const ultima = monta({ fogli: { tutto: 201, pagina: 1, tetto: 200 }, conguaglio: { ...base.conguaglio, pagine: { corrente: 2, ultima: 2, per_pagina: 200, righe: 2, dopo: 0 } } });
        expect(ultima.find('[data-test="scarica-fogli"]').exists()).toBe(false);
        expect(testo(ultima.find('[data-test="scarica-pagina"]').html())).toBe('Scarica il foglio di questa pagina in PDF');
        expect(ultima.find('[data-test="scarica-pagina"]').attributes('href')).toBe('/gestionale.esercizi.rendiconto.conguaglio.fogli/3/9?pagina=2');
    });

    test('«Invia per email», nel menu dei fogli, apre la finestra dell\'invio', async () => {
        const p = monta();
        expect(document.body.textContent).not.toContain('Invia i fogli per email');
        await p.find('[data-test="invia-per-email"]').trigger('select');
        await flushPromises();
        expect(document.body.textContent).toContain('Invia i fogli per email');
        expect(document.body.textContent).toContain('Il foglio di ognuna delle 230 persone che vedi nella scheda');
    });

    test('gli avvisi della gestione per l\'amministratore: una riga per frase sotto il nome della gestione, come le coperture; senza avvisi nessuna riga', () => {
        const base = props().conguaglio as any;
        const avvisi = [
            'Spese per singole unità di giorni in cui l\'unità non aveva un titolare (Int. U3): € 50,00. Non sono nel conguaglio di nessuno: controlla le date dei titolari, o scrivi la competenza sulla fattura.',
            'Il piano «Piano luglio» non ha l\'esercizio scritto: il programma lo legge come piano di «Esercizio 2026» dalla sua data. Se non è il suo, scrivi l\'esercizio nel piano.',
        ];
        const p = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0], avvisi }] } });
        const righe = p.findAll('[data-test="avviso"]');
        expect(righe).toHaveLength(2);
        expect(testo(righe[0].html())).toBe(avvisi[0]);
        expect(testo(righe[1].html())).toBe(avvisi[1]);
        // Sotto il nome della gestione, nel suo gruppo di righe.
        expect(p.find('[data-gestione="7"]').find('[data-test="avviso"]').exists()).toBe(true);
        expect(monta().find('[data-test="avviso"]').exists()).toBe(false);
    });

    test('l\'opera in corso: la frase sotto il nome della gestione, «Lavori in corso» e «Chiudi i lavori» (Coda 1037); l\'opera finita; la copertura dal fondo', () => {
        const base = props().conguaglio as any;
        const p = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0],
            in_corso: { frase: 'Spesi € 65.000,00, chiesti € 60.000,00. Il conguaglio si propone quando chiudi i lavori.',
                gestione_id: 7, senza_data_fine: true, lavori_in_corso: true, spesi: 6500000, chiesti: 6000000 },
            opera_finita: null,
            coperture: ['Pulizie: la fattura n. F-1 indica la copertura dello sforo con il fondo «Fondo di riserva», € 300,00. Il conguaglio è lordo: se usare il fondo lo decide l\'assemblea quando approva.'] }] } });
        expect(testo(p.find('[data-test="in-corso"]').html())).toContain('Spesi € 65.000,00, chiesti € 60.000,00. Il conguaglio si propone quando chiudi i lavori.');
        expect(p.find('[data-test="lavori-in-corso"]').text()).toBe('Lavori in corso');
        expect(p.find('[data-test="chiudi-lavori"]').text()).toBe('Chiudi i lavori');
        expect(p.find('[data-test="scrivi-data-fine"]').exists()).toBe(false);
        expect(testo(p.find('[data-test="copertura"]').html())).toContain('copertura dello sforo con il fondo «Fondo di riserva»');
        expect(p.find('[data-test="opera-finita"]').exists()).toBe(false);

        const conData = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0],
            in_corso: { frase: 'Opera in corso fino al 30/06/2027: spesi € 40.000,00, chiesti € 60.000,00. Il conguaglio si propone quando l\'opera è finita.', gestione_id: 7, senza_data_fine: false, spesi: 4000000, chiesti: 6000000 } }] } });
        expect(conData.find('[data-test="chiudi-lavori"]').exists()).toBe(false);
        expect(conData.find('[data-test="lavori-in-corso"]').exists()).toBe(false);
        // La pagina di un anno fermo: il titolo sì, il gesto no.
        const fermo = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0],
            in_corso: { frase: 'Spesi € 40.000,00, chiesti € 60.000,00. Il conguaglio si propone quando i lavori sono chiusi.', gestione_id: 7, senza_data_fine: false, lavori_in_corso: true, spesi: 4000000, chiesti: 6000000 } }] } });
        expect(fermo.find('[data-test="lavori-in-corso"]').exists()).toBe(true);
        expect(fermo.find('[data-test="chiudi-lavori"]').exists()).toBe(false);
        const finita = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0], opera_finita: 'Opera finita il 30/06/2027: il conguaglio è sull\'intera gestione.' }] } });
        expect(testo(finita.find('[data-test="opera-finita"]').html())).toBe('Opera finita il 30/06/2027: il conguaglio è sull\'intera gestione.');
    });

    test('la stagione in corso: il titolo accanto al nome, i totali a oggi, e ogni persona una volta sola con le spese, le rate emesse e la cifra a oggi; la finita ha, per persona, una riga per anno', () => {
        const base = props().conguaglio as any;
        const stagione = { stato: 'in_corso', titolo: 'Stagione in corso fino al 15/04/2027', dal: '2026-10-15', al: '2027-04-15', esercizio_della_fine: 'Esercizio 2027',
            a_oggi: { giorno: '28/02/2027', speso: 480000, emesse: 500000, nota: 'Solo per sapere: non si riporta e non si paga.', dove: 'Il conguaglio della stagione è nel rendiconto 2027.' } };
        const zero = { a: 0, b: 0, conguaglio: 0, posizione: 60000, saldo: 60000, in_corso: true };
        const p = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0], stagione,
            in_corso: { frase: 'Spesi finora € 4.800,00…', gestione_id: 7, senza_data_fine: false, spesi: 480000, chiesti: 600000 } }],
            righe: [riga({ ...zero, nome: 'Rossi', a_oggi: { spese: 240000, emesse: 250000, differenza: -10000 } }),
                riga({ ...zero, anagrafica_id: 2, immobile_id: 12, nome: 'Bianchi', unita: 'Int. B', posizione: 0, a_oggi: { spese: 240000, emesse: 250000, differenza: null } })] } });
        expect(testo(p.find('[data-test="titolo-stagione"]').html())).toBe('Stagione in corso fino al 15/04/2027');
        expect(testo(p.find('[data-test="in-corso"]').html())).toBe('Il conguaglio della stagione è nel rendiconto 2027. Solo per sapere: non si riporta e non si paga.');
        const scheda = testo(p.find('[data-gestione="7"]').html());
        expect(scheda).toContain('Spesi finora € 4.800,00');
        expect(scheda).toContain('Rate emesse € 5.000,00 su € 6.000,00');
        const righe = p.findAll('[data-test="riga"]');
        expect(righe).toHaveLength(2);
        expect(testo(righe[0].html())).toContain('Rossi Int. U1 Spese € 2.400,00 Rate emesse € 2.500,00 Al 28/02/2027 € 100,00 a credito Rate da pagare € 600,00');
        expect(testo(righe[0].find('[data-colonna="posizione"]').html())).not.toContain('da versare');
        expect(testo(righe[1].find('[data-test="a-oggi"]').html())).toContain('non c\'è: l\'unità ha cambiato titolare');
        // Nessuna colonna del conguaglio: la stagione non lo propone.
        for (const c of ['a', 'b', 'conguaglio', 'saldo']) {
            expect(p.find(`[data-colonna="${c}"]`).exists(), c).toBe(false);
        }

        const finita = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0], stagione: { ...stagione, stato: 'finita', titolo: 'Stagione finita il 15/04/2027', a_oggi: null }, opera_finita: 'Stagione finita il 15/04/2027. Il conguaglio è sull\'intera stagione.' }],
            righe: [riga({ anni: [{ nome: '2026', importo: 90000 }, { nome: '2027', importo: 252000 }] })] } });
        expect(finita.find('[data-test="a-oggi"]').exists()).toBe(false);
        // Il titolo è accanto al nome: la frase non lo ripete.
        expect(testo(finita.find('[data-test="opera-finita"]').html())).toBe('Il conguaglio è sull\'intera stagione.');
        expect(finita.find('[data-colonna="conguaglio"]').exists()).toBe(true);
        expect(testo(finita.find('[data-test="anni"]').html())).toBe('2026 € 900,00 · 2027 € 2.520,00');
    });

    test('l\'opera finita in un esercizio prima con spese scritte dopo la fine: la frase e la porta per spostare la data di fine', () => {
        const base = props().conguaglio as any;
        const frase = 'Opera finita il 30/11/2026: il conguaglio dell\'opera è nel rendiconto di «Esercizio 2026»; qui le spese scritte dopo la fine, € 25.000,00. Se l\'opera non era finita, sposta la data di fine della gestione.';
        const p = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0],
            in_corso: { frase, gestione_id: 7, senza_data_fine: false, sposta_data_fine: true, spesi: null, chiesti: null } }] } });
        expect(testo(p.find('[data-test="in-corso"]').html())).toContain(frase);
        expect(p.find('[data-test="sposta-data-fine"]').attributes('href')).toBe('/gestionale/3/esercizi/9/gestioni/7/edit');
        expect(p.find('[data-test="chiudi-lavori"]').exists()).toBe(false);
        const senza = monta({ conguaglio: { ...base, gestioni: [{ ...base.gestioni[0],
            in_corso: { frase: 'Opera finita il 30/11/2026: il conguaglio è nel rendiconto di «Esercizio 2026».', gestione_id: 7, senza_data_fine: false, sposta_data_fine: false, spesi: null, chiesti: null } }] } });
        expect(senza.find('[data-test="sposta-data-fine"]').exists()).toBe(false);
    });

    test('il secondo momento: la frase del server sotto la tabella; senza, niente', () => {
        const base = props().conguaglio as any;
        const frase = 'Se l\'assemblea approva, il conguaglio si registra: crediti verso i condòmini € 580,00 (oggi € 380,00, meno le spese personali comprese nel conguaglio € 80,00, più i conguagli a debito € 280,00); debiti verso i condòmini per i conguagli a credito € 0,00.';
        const p = monta({ conguaglio: { ...base, secondo_momento: { crediti_oggi: 38000, personali: 8000, a_debito: 28000, crediti_dopo: 58000, a_credito: 0, frase } } });
        expect(testo(p.find('[data-test="secondo-momento"]').html())).toBe(frase);
        expect(monta().find('[data-test="secondo-momento"]').exists()).toBe(false);
    });

    test('nessuna delle parole che una proposta di conguaglio non dice', () => {
        const t = monta().text().toLowerCase();
        for (const parola of ['dovuto', 'esigibile', 'pronto', 'conforme', 'corretto', 'in regola']) {
            expect(t).not.toMatch(new RegExp(`(^|[^\\p{L}])${parola}($|[^\\p{L}])`, 'u'));
        }
    });
});

describe('la scheda «Conguaglio» con gli addebiti a singole persone', () => {
    const conAddebiti = (addebiti: unknown, coperti = 5096) => {
        const base = props();
        const g = { ...base.conguaglio.gestioni[0], non_attribuite: [{ conto_id: 5, voce: 'Pulizie', piano_conto_id: 4, importo: 5605, coperti, motivo: 'In alcuni giorni l\'unità non aveva un titolare.' }], addebiti };

        return monta({ conguaglio: { ...base.conguaglio, gestioni: [g] } });
    };

    test('la voce dice quanto è addebitato per lei; la gestione dice a chi e quanto resta, con «Addebita a una persona»', () => {
        const p = conAddebiti({ coperti: 6795, non_attribuite: 7134, restano: 339, per_persona: [{ anagrafica_id: 4, nome: 'Verdi', unita: 'Int. U3', importo: 6795 }],
            frase: 'Addebitati per queste spese: € 67,95 a Verdi (Int. U3). Restano € 3,39 delle spese non attribuite di giorni senza titolare.' });
        expect(testo(p.find('[data-test="non-attribuita"]').html())).toContain('Pulizie (Ordinaria 2026): € 56,05 non attribuiti; addebitati per questa voce € 50,96.');
        expect(testo(p.find('[data-test="coperti-da-addebiti"]').html()))
            .toBe('Ordinaria 2026: Addebitati per queste spese: € 67,95 a Verdi (Int. U3). Restano € 3,39 delle spese non attribuite di giorni senza titolare. Addebita a una persona');
        expect(p.find('[data-test="addebita-non-attribuite"]').exists()).toBe(true);
    });

    test('quando non resta niente il pulsante non c\'è; senza addebiti né spese con un\'unità la riga non c\'è', () => {
        const tutto = conAddebiti({ coperti: 7134, non_attribuite: 7134, restano: 0, per_persona: [], frase: 'Addebitati per queste spese: € 71,34 a Verdi (Int. U3).' });
        expect(tutto.find('[data-test="addebita-non-attribuite"]').exists()).toBe(false);
        expect(conAddebiti(null, 0).find('[data-test="coperti-da-addebiti"]').exists()).toBe(false);
        expect(testo(conAddebiti(null, 0).find('[data-test="non-attribuita"]').html())).toContain('€ 56,05 non attribuiti. In alcuni giorni');
    });
});

describe('la guida della scheda', () => {
    test('il pulsante «Guida» dell\'intestazione, uno solo, apre la guida della scheda «Conguaglio»', async () => {
        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, {
            props: props() as any,
            global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, Alert: slot,
                PageHeaderGuide: { props: { hasTextGuide: Boolean, textGuideTitle: String }, emits: ['open-text-guide'],
                template: '<div><button v-if="hasTextGuide" type="button" data-testid="apri-guida" @click="$emit(\'open-text-guide\')">{{ textGuideTitle }}</button><slot name="actions" /></div>' },
                RendicontoConguaglioGuide: { props: ['open'], template: '<div v-if="open" data-testid="guida-aperta" />' } } },
        });
        expect(w.find('[data-testid="guida-aperta"]').exists()).toBe(false);
        expect(w.findAll('button').filter((b) => b.text().trim() === 'Guida')).toHaveLength(1);
        const pulsante = w.get('[data-testid="apri-guida"]');
        expect(pulsante.text().trim()).toBe('Guida');
        await pulsante.trigger('click');
        expect(w.find('[data-testid="guida-aperta"]').exists()).toBe(true);
    });
});

describe('i filtri', () => {
    const campo = (p: VueWrapper, nome: string) => p.findAllComponents(vSelect as any).find((x) => x.attributes('data-filtro') === nome)!;
    const conDue = () => {
        const base = props();
        return monta({
            conguaglio: { ...base.conguaglio, righe: base.conguaglio.righe.slice(0, 2), pagine: { corrente: 1, ultima: 1, per_pagina: 200, righe: 2, dopo: 0 },
                secondo_momento: { frase: 'Se l\'assemblea approva…' }, fuori_dai_capitoli: [{ nome: 'Interessi', importo: 100, motivo: 'Perché.' }] },
            filtri: filtri({ attivi: true, per_righe: true, query: { solo: 'p2,p1' }, solo: ['p2', 'p1'], nomi: ['Bianchi', 'Neri'], per_gestione: { 7: { mostrate: 2, tutte: 3 } } }),
            fogli: { ...base.fogli, tutto: 2, pagina: 2 },
        });
    };

    test('una scelta chiede la pagina con le scelte nell\'indirizzo, e si somma alle altre; «Togli i filtri» torna a tutte', async () => {
        visita.mockClear();
        const p = monta();
        expect(p.find('[data-test="togli-filtri"]').exists()).toBe(false);
        await campo(p, 'solo').vm.$emit('update:modelValue', ['p2', 'u12']);
        expect(visita.mock.calls[0][0]).toBe('/gestionale/3/esercizi/9/rendiconto/conguaglio?solo=p2%2Cu12');
        expect(visita.mock.calls[0][2]).toMatchObject({ preserveState: true, preserveScroll: true, replace: true });
        await campo(p, 'verso').vm.$emit('update:modelValue', 'debito');
        await campo(p, 'gestione').vm.$emit('update:modelValue', 7);
        expect(visita.mock.calls[2][0]).toBe('/gestionale/3/esercizi/9/rendiconto/conguaglio?solo=p2%2Cu12&gestione=7&verso=debito');
        await p.find('[data-test="togli-filtri"]').trigger('click');
        expect(visita.mock.calls[3][0]).toBe('/gestionale/3/esercizi/9/rendiconto/conguaglio');
    });

    test('si cerca nel nome e in ciò che gli sta accanto', () => {
        const trova = campo(monta(), 'solo').props('filterBy') as (v: unknown, e: string, c: string) => boolean;
        const voci = filtri().voci;
        expect(voci.filter((v) => trova(v, v.nome, 'bianchi')).map((v) => v.id)).toEqual(['p2', 'u12']);
        expect(voci.filter((v) => trova(v, v.nome, ' INT. U1 ')).map((v) => v.id)).toEqual(['p1']);
    });

    test('due persone scelte: i nomi, la stampa, i fogli e le pagine con gli stessi filtri; le loro righe senza i totali né le uscite del condominio', async () => {
        const p = conDue();
        expect(testo(p.find('[data-test="di-chi"]').html())).toContain('2 persone : Bianchi, Neri · al 31/12/2026');
        expect(p.find('[data-test="scarica-fogli"]').attributes('href')).toBe('/gestionale.esercizi.rendiconto.conguaglio.fogli/3/9?solo=p2%2Cp1');
        expect(testo(p.find('[data-test="scarica-fogli"]').html())).toBe('Scarica i 2 fogli un PDF a testa, in un archivio');
        expect(testo(p.find('[data-test="stampa-per-persona"]').html())).toBe('Conguaglio per persona delle 2 persone che vedi');
        const apri = vi.spyOn(window, 'open').mockImplementation(() => null);
        await p.find('[data-test="stampa-per-persona"]').trigger('select');
        expect(apri).toHaveBeenCalledWith('/gestionale.esercizi.rendiconto.conguaglio.stampa/3/9?solo=p2%2Cp1', '_blank');
        // Il consuntivo per tabella è sempre di tutto il condominio: lo dice, e non prende i filtri.
        await p.find('[data-test="stampa-per-tabella"]').trigger('select');
        expect(apri).toHaveBeenLastCalledWith('/gestionale.esercizi.rendiconto.conguaglio.per-tabella.stampa/3/9', '_blank');
        expect(p.find('[data-test="stampa-per-tabella"]').text()).toContain('di tutto il condominio');
        apri.mockRestore();
        expect(p.findComponent({ name: 'InvioDeiFogli' }).props()).toMatchObject({ quante: 2, filtri: { solo: 'p2,p1' } });

        expect(testo(p.find('[data-test="su-quante"]').html())).toBe('2 di 3 persone');
        expect(testo(p.find('[data-gestione="7"] header').html())).not.toContain('€');
        for (const assente of ['condominio', 'secondo-momento', 'nessuno', 'senza-titolare', 'non-disponibili', 'fuori-dal-verso', 'scarica-pagina']) {
            expect(p.find(`[data-test="${assente}"]`).exists(), assente).toBe(false);
        }
    });

    test('con le persone scelte la frase di un\'opera in corso o finita dice che i suoi importi sono di tutta la gestione; senza filtri no', () => {
        const base = props();
        const con = (gestione: Record<string, unknown>, persone: boolean) => monta({ conguaglio: { ...base.conguaglio, gestioni: [{ ...base.conguaglio.gestioni[0], ...gestione }] },
            ...(persone ? { filtri: filtri({ attivi: true, per_righe: true, query: { solo: 'p1' }, solo: ['p1'], nomi: ['Neri'], per_gestione: { 7: { mostrate: 1, tutte: 3 } } }) } : {}) });
        const inCorso = (frase: string) => ({ in_corso: { frase, gestione_id: 7, senza_data_fine: false, sposta_data_fine: false, spesi: 4000000, chiesti: 6000000 } });
        const opera = inCorso('Opera in corso fino al 30/06/2027: spesi € 40.000,00, chiesti € 60.000,00.');
        const finita = { opera_finita: 'Opera finita il 30/11/2026: il conguaglio è sull\'intera gestione (le spese degli esercizi prima: € 900,00).' };
        const coda = 'Le cifre di questa frase sono di tutta la gestione.';
        expect(testo(con(opera, true).find('[data-test="in-corso"]').html())).toContain(`chiesti € 60.000,00. ${coda}`);
        expect(testo(con(opera, false).find('[data-test="in-corso"]').html())).not.toContain(coda);
        expect(testo(con(finita, true).find('[data-test="opera-finita"]').html())).toContain(coda);
        expect(testo(con(finita, false).find('[data-test="opera-finita"]').html())).not.toContain(coda);
        expect(testo(con(inCorso('Opera finita il 30/11/2026: il conguaglio è nel rendiconto di «Esercizio 2026».'), true).find('[data-test="in-corso"]').html())).not.toContain(coda);
    });

    test('con la sola gestione i suoi totali e le sue uscite restano, quelli del condominio no; nessuna persona: lo dice, e i fogli non ci sono', () => {
        const base = props();
        const p = monta({ filtri: filtri({ attivi: true, query: { gestione: '7' }, gestione: 7 }) });
        expect(testo(p.find('[data-gestione="7"] header').html())).toContain('Spese € 4.200,00');
        expect(p.find('[data-test="su-quante"]').exists()).toBe(false);
        expect(p.find('[data-test="non-attribuita"]').exists()).toBe(true);
        expect(p.find('[data-test="condominio"]').exists()).toBe(false);
        expect(p.find('[data-test="altre"]').attributes('href')).toBe('/gestionale/3/esercizi/9/rendiconto/conguaglio?gestione=7&pagina=2');

        const vuota = monta({ conguaglio: { ...base.conguaglio, righe: [], pagine: { corrente: 1, ultima: 1, per_pagina: 200, righe: 0, dopo: 0 } },
            filtri: filtri({ attivi: true, per_righe: true, query: { verso: 'credito' }, verso: 'credito', nomi: [], non_disponibili: 2 }), fogli: { tutto: 0, pagina: 0, tetto: 200 } });
        expect(vuota.find('[data-test="nessuna-riga"]').text()).toBe('Nessuna persona con questi filtri');
        expect(vuota.find('[data-test="menu-fogli"]').exists()).toBe(false);
        expect(vuota.find('[data-test="stampa-per-persona"]').exists()).toBe(false);
        expect(testo(vuota.find('[data-test="fuori-dal-verso"]').html())).toBe('2 persone hanno il conguaglio non disponibile: non sono fra queste.');
        expect(vuota.find('[data-test="togli-filtri"]').exists()).toBe(true);
    });

    test('i nomi in fila: fino a sei, poi quante altre; l\'articolo davanti al numero dei fogli', async () => {
        const { iFogli, nomiInFila } = await import('@/lib/gestionale/rendiconto/righeDelConguaglio');
        const nomi = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        expect(nomiInFila(nomi.slice(0, 6))).toBe('A, B, C, D, E, F');
        expect(nomiInFila(nomi.slice(0, 7))).toBe('A, B, C, D, E, F e un\'altra');
        expect(nomiInFila(nomi)).toBe('A, B, C, D, E, F e altre 2');
        expect([1, 2, 8, 11, 18, 80, 110].map(iFogli)).toEqual(['il foglio', 'i 2 fogli', 'gli 8 fogli', 'gli 11 fogli', 'i 18 fogli', 'gli 80 fogli', 'i 110 fogli']);
    });
});

describe('la testa della scheda su una persona, con il conguaglio riportato (Coda 1115)', () => {
    const suRossi = { attivi: true, per_righe: true, query: { solo: 'p3' }, solo: ['p3'], nomi: ['Rossi'] };

    test('il conto di oggi diverso: la frase del server, in giallo, sopra le righe', () => {
        const p = monta({ filtri: filtri(suRossi), testa_del_riporto: { frase: 'Riportato nel 2027: € 100,00, l\'approvato. Il conto di oggi dà € 112,40, € 12,40 in più.', torna: false } });
        const testa = p.get('[data-test="testa-del-riporto"]');

        expect(testa.text()).toBe('Riportato nel 2027: € 100,00, l\'approvato. Il conto di oggi dà € 112,40, € 12,40 in più.');
        expect(testa.classes()).toEqual(expect.arrayContaining(['bg-amber-50', 'text-amber-900']));
        // Sta prima delle righe della scheda.
        expect(testa.element.compareDocumentPosition(p.get('[data-test="righe"]').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    test('uguali: la sola cifra riportata, in grigio', () => {
        const testa = monta({ filtri: filtri(suRossi), testa_del_riporto: { frase: 'Riportato nel 2027: € 100,00, l\'approvato.', torna: true } }).get('[data-test="testa-del-riporto"]');

        expect(testa.text()).toBe('Riportato nel 2027: € 100,00, l\'approvato.');
        expect(testa.classes()).toEqual(expect.arrayContaining(['bg-slate-50', 'text-slate-700']));
        expect(testa.classes()).not.toContain('bg-amber-50');
    });

    test('senza la testa del server (altri filtri, nessun riporto) non c\'è niente', () => {
        expect(monta({ testa_del_riporto: null }).find('[data-test="testa-del-riporto"]').exists()).toBe(false);
        expect(monta().find('[data-test="testa-del-riporto"]').exists()).toBe(false);
    });

    test('dopo un addebito la pagina ricarica la scheda e la testa, che sul server si calcola solo quando la si chiede', async () => {
        const { router } = await import('@inertiajs/vue3');
        w?.unmount();
        const slot = { template: '<div><slot /></div>' };
        w = mount(Pagina, {
            props: props({ filtri: filtri(suRossi), testa_del_riporto: { frase: 'Riportato nel 2027: € 100,00, l\'approvato.', torna: true } }) as any,
            global: { stubs: { GestionaleLayout: slot, MovimentiLayout: slot, PageHeaderGuide: slot, Alert: slot,
                NuovoAddebitoDialog: { emits: ['fatto'], template: '<button type="button" data-testid="addebito-fatto" @click="$emit(\'fatto\')" />' } } },
        });
        await w.get('[data-testid="addebito-fatto"]').trigger('click');

        expect(router.reload).toHaveBeenLastCalledWith({ only: ['conguaglio', 'testa_del_riporto'] });
    });
});
