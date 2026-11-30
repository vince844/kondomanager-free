// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le email ferme fuori dalla finestra: i gruppi, la riga, il riepilogo, che cosa va al server, le frasi del registro degli invii.
 *
 * Il caso della bozza approvata: tre ricevute e un sollecito del 30/11, una comunicazione a 24 persone, un documento che decide un altro, una comunicazione che
 * non c'è più. Che cosa NON copre: il server (`EmailFermeTest`), la finestra a video (`EmailFermeDialog.test.ts`).
 */
import { describe, expect, test } from 'vitest';
import {
    corpoDiManda, corpoDiNonMandare, confermaDiNonMandare, esitoDellaDecisione, giornoBreve, gruppiDellElenco, partiDellaRiga, parametriDellElenco, richiestaDalCompito,
    richiestaDallIndirizzo, riepilogo, cifraDellaRiga, sottoDellaRiga, spuntateDiSerie, testoDelleFerme, testoDellaRigaFerma, titoloDellaFinestra, inCodaDaUnOra, FOGLI, RICEVUTE,
    type RigaFerma,
} from './emailFerme';

const riga = (r: Partial<RigaFerma> & Pick<RigaFerma, 'chiave' | 'argomento'>): RigaFerma => ({
    ids: [Number(r.chiave.replace(/\D/g, '')) || 1], famiglia: 'gestionale', destinatari: 1, a_chi_la_vede_oggi: false, condominio: { id: 5, nome: 'Via Roma 12' },
    accodata_il: '2026-11-30T09:30:00+00:00', ferma_dal: '2026-12-07T08:15:00+00:00', righe_registro: [], esiste: true, puo_decidere: true, si_puo_mandare: true,
    chi_decide: null, nota: null, ...r,
});

const CASO: RigaFerma[] = [
    riga({ chiave: 'messaggio:14', argomento: 'Ricevuta n. 14 — Rossi Mario' }),
    riga({ chiave: 'messaggio:15', argomento: 'Ricevuta n. 15 — Bianchi Anna' }),
    riga({ chiave: 'messaggio:16', argomento: 'Ricevuta n. 16 — Verdi Luca' }),
    riga({ chiave: 'messaggio:17', argomento: 'Lettera — Neri Paola', nota: 'Prima di partire si ricontrollano le cifre e il termine: se le cifre sono cambiate o il termine è passato, non parte e la riga lo dice.' }),
    riga({ chiave: 'argomento:5:comunicazioni:1', ids: [20], famiglia: 'comunicazioni', argomento: 'Comunicazione «Lavori al tetto»', destinatari: 24, a_chi_la_vede_oggi: true }),
    riga({ chiave: 'argomento:5:documenti:2', ids: [21, 22], famiglia: 'documenti', argomento: 'Documento «Verbale del 28/11»', destinatari: 18, puo_decidere: false,
        si_puo_mandare: false, chi_decide: 'Decide chi può pubblicare i documenti' }),
    riga({ chiave: 'argomento:5:comunicazioni:3', ids: [23], famiglia: 'comunicazioni', argomento: 'Comunicazione «Chiusura cortile» — Non c\'è più: non parte',
        destinatari: 0, esiste: false, si_puo_mandare: false }),
];

describe('un invio in coda da più di un\'ora', () => {
    test('con una coda vera guarda il pianificatore e dice che dopo 3 giorni si ferma', () => {
        expect(inCodaDaUnOra(false)).toBe('Di solito vuol dire che il pianificatore non gira: la dashboard lo dice, con che cosa fare. Dopo 3 giorni non partono più da sole: '
            + 'si fermano e decidi tu nell\'Action inbox.');
    });

    test('con le email che partono mentre la pagina aspetta non nomina il pianificatore né i 3 giorni', () => {
        expect(inCodaDaUnOra(true)).toBe('Questa installazione manda le email mentre la pagina aspetta: un invio rimasto in coda vuol dire che la pagina si è interrotta a metà. '
            + 'Non parte da solo: se serve, mandalo di nuovo.');
    });
});

describe('le email ferme', () => {
    test('il giorno a Roma, e il titolo dal giorno della più vecchia', () => {
        expect(giornoBreve('2026-11-30T23:30:00+00:00')).toBe('01/12');
        expect(giornoBreve('2026-11-30')).toBe('30/11');
        expect(giornoBreve(null)).toBe('');
        expect(titoloDellaFinestra(CASO)).toBe('Email ferme dal 30/11');
        expect(titoloDellaFinestra([CASO[0]])).toBe('Email ferma dal 30/11');
        expect(titoloDellaFinestra([])).toBe('Email ferme');
    });

    test('i gruppi nell\'ordine della bozza, con gli avvisi del portale insieme', () => {
        expect(gruppiDellElenco(CASO).map((g) => [g.titolo, g.righe.length])).toEqual([['Ricevute degli incassi', 3], ['Lettere', 1], ['Avvisi del portale', 3]]);
    });

    test('la riga: il titolo, la persona, sotto chi la riceve e da quando', () => {
        expect(partiDellaRiga(CASO[0])).toEqual({ titolo: 'Ricevuta n. 14', persona: 'Rossi Mario' });
        expect(partiDellaRiga(CASO[6])).toEqual({ titolo: 'Comunicazione «Chiusura cortile»', persona: null });
        expect(sottoDellaRiga(CASO[0])).toBe('Rossi Mario · dal 30/11');
        expect(sottoDellaRiga(CASO[4])).toBe('A chi la vede oggi: 24 persone · dal 30/11');
        expect(sottoDellaRiga({ ...CASO[4], a_chi_la_vede_oggi: false })).toBe('24 persone · dal 30/11');
        expect(sottoDellaRiga(CASO[6])).toBe('dal 30/11');
    });

    test('di serie tutte spuntate, tranne quelle che non si possono mandare', () => {
        expect(spuntateDiSerie(CASO)).toEqual(['messaggio:14', 'messaggio:15', 'messaggio:16', 'messaggio:17', 'argomento:5:comunicazioni:1']);
    });

    test('«Manda le spuntate»: le spuntate partono, le altre di chi guarda no; quelle di un altro restano', () => {
        const spuntate = ['messaggio:14', 'messaggio:15', 'messaggio:16', 'messaggio:17'];
        expect(corpoDiManda(CASO, spuntate)).toEqual({ ids: [14, 15, 16, 17], non_mandare: [20, 23] });
        expect(corpoDiNonMandare(CASO)).toEqual({ ids: [14, 15, 16, 17, 20, 23] });
    });

    test('il riepilogo della bozza: «Partono 4 email a 4 persone.», e quante non partono', () => {
        const spuntate = ['messaggio:14', 'messaggio:15', 'messaggio:16', 'messaggio:17'];
        expect(riepilogo(CASO, spuntate)).toBe('Partono 4 email a 4 persone. Le altre 25 non partono.');
        expect(riepilogo(CASO, spuntateDiSerie(CASO))).toBe('Partono 28 email a 28 persone. L\'altra non parte.');
        expect(riepilogo([CASO[0]], ['messaggio:14'])).toBe('Parte 1 email a 1 persona.');
        // Due ricevute alla stessa persona: due email, una persona.
        expect(riepilogo([CASO[0], { ...CASO[1], argomento: 'Ricevuta n. 15 — Rossi Mario' }], ['messaggio:14', 'messaggio:15'])).toBe('Partono 2 email a 1 persona.');
        expect(riepilogo(CASO, [])).toBe('Nessuna spuntata: con «Non mandare» non parte niente (29 email).');
        expect(riepilogo([CASO[5]], [])).toBe('Niente da decidere qui.');
        expect(confermaDiNonMandare(CASO)).toBe('Nessuna delle 29 email partirà: premi di nuovo per confermare.');
    });

    test('a destra: l\'importo per ricevute e lettere, con l\'euro prima; le persone per gli avvisi del portale', () => {
        expect(cifraDellaRiga({ ...CASO[0], importo: 32000 })).toBe('€ 320,00');
        expect(cifraDellaRiga({ ...CASO[1], importo: 185200 })).toBe('€ 1.852,00');
        expect(cifraDellaRiga({ ...CASO[0], importo: null })).toBe('');
        expect(cifraDellaRiga(CASO[4])).toBe('24');
        expect(cifraDellaRiga(CASO[6])).toBe('—');
    });

    test('l\'esito', () => {
        expect(esitoDellaDecisione({ mandate: 3, non_mandate: 1 })).toBe('Email ferme: 3 email mandate, 1 non mandata.');
        expect(esitoDellaDecisione({ mandate: 0, non_mandate: 2 })).toBe('Email ferme: 2 non mandate.');
    });

    test('quale elenco: dal compito, dall\'indirizzo dell\'Action inbox; senza condominio, quelle dello studio', () => {
        expect(richiestaDalCompito('/admin/email-ferme?condominio=5')).toEqual({ condominio: 5 });
        expect(richiestaDalCompito('/admin/email-ferme', null)).toEqual({ condominio: null });
        expect(richiestaDalCompito('/admin/inbox?condominio_id=5&email_ferme=5', 9)).toEqual({ condominio: 5 });
        expect(richiestaDalCompito('/admin/inbox?email_ferme=studio', 9)).toEqual({ condominio: null });
        expect(richiestaDallIndirizzo('?condominio_id=5&email_ferme=5')).toEqual({ condominio: 5 });
        expect(richiestaDallIndirizzo('?email_ferme=studio')).toEqual({ condominio: null });
        expect(richiestaDallIndirizzo('?condominio_id=5')).toBeNull();
        expect(parametriDellElenco({ condominio: 5 })).toEqual({ condominio: 5 });
        expect(parametriDellElenco({ condominio: null })).toEqual({ studio: 1 });
    });

    test('le frasi del registro degli invii', () => {
        expect(testoDellaRigaFerma({ dal: '2026-11-30', url: '/admin/inbox' })).toBe('Ferma dal 30/11');
        expect(testoDelleFerme({ quante: 1, dal: '2026-11-30', url: '' }, RICEVUTE)).toBe('1 ricevuta è ferma dal 30/11');
        expect(testoDelleFerme({ quante: 3, dal: '2026-11-30', url: '' }, RICEVUTE)).toBe('3 ricevute sono ferme dal 30/11');
        expect(testoDelleFerme({ quante: 2, dal: '2026-11-30', url: '' }, FOGLI)).toBe('2 fogli per email sono fermi dal 30/11');
    });
});
