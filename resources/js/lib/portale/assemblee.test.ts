// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le regole delle assemblee nel portale (compito 2, fase 1): `resources/js/lib/portale/assemblee.ts`.
 *
 * Funzioni pure: i toni (i colori li dà `classiDelBadge` di `casa.ts`), le date e i numeri all'italiana, i punti in breve
 * («1, 2, 3 e 5–8», come nella bozza, scena 3: si accorciano solo quattro numeri di fila o più), e le frasi composte con i
 * testi di `lang/<lingua>/portale.php`. Le pagine le usano così come sono: niente frasi composte nei componenti.
 */

import { describe, expect, test, vi } from 'vitest';

// Alcune frasi vere (quelle in cui conta dove cade il nome o il giorno), le altre come chiave e valori.
const { FRASI, riempi } = vi.hoisted(() => {
    const FRASI: Record<string, string> = {
    'portale.assemblee.tu_piede.per_delega': 'Tu: per delega a :delegato',
    'portale.assemblee.tu_piede.assente': 'Tu: assente',
    'portale.assemblee.piede.convocata': 'Convocata',
    'portale.assemblee.piede.convocata_il': 'Convocata il :giorno',
    'portale.assemblee.piede.svolta': 'Svolta',
    'portale.assemblee.piede.svolta_il': 'Svolta il :giorno',
    'portale.assemblee.piede.verbale': 'Verbale registrato',
    'portale.assemblee.piede.verbale_il': 'Verbale registrato il :giorno',
    'portale.assemblee.piede.annullata_il': 'Annullata il :giorno',
    'portale.assemblee.settimana.1': 'lunedì',
    'portale.assemblee.settimana.2': 'martedì',
    'portale.assemblee.ore': 'ore :ora',
    'portale.assemblee.punti_odg': '{1} :count punto|[2,*] :count punti',
    'portale.assemblee.mezzi.pec': 'per PEC',
    'portale.assemblee.riga.consegnata_alle': 'convocazione :mezzo consegnata il :giorno alle :ora',
    };
    function riempi(frase: string, valori?: Record<string, unknown>): string {
        return frase.replace(/:(\w+)/g, (tutto, nome) => (valori && nome in valori ? String(valori[nome]) : tutto));
    }

    return { FRASI, riempi };
});

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) =>
        chiave in FRASI ? riempi(FRASI[chiave], valori) : valori ? `${chiave} ${JSON.stringify(valori)}` : chiave,
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) =>
        chiave === 'portale.assemblee.punti_odg'
            ? `${numero} ${numero === 1 ? 'punto' : 'punti'}`
            : `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
}));

const a = await import('./assemblee');
const { assembleaDiProva } = await import('./casiDiProva');

describe('i toni', () => {
    test('lo stato dell\'assemblea: convocata e tenuta azzurre, chiusa e deserta grigie, annullata rossa', () => {
        expect(a.tonoDellAssemblea('convocata')).toBe('assemblea');
        expect(a.tonoDellAssemblea('tenuta')).toBe('informazione');
        expect(a.tonoDellAssemblea('chiusa')).toBe('neutro');
        expect(a.tonoDellAssemblea('annullata')).toBe('critico');
        expect(a.tonoDellAssemblea('deserta')).toBe('neutro');
    });

    test('l\'esito di un punto: approvata verde (anche con modifiche), respinta rossa, rinviata e senza voto grigie', () => {
        expect(a.tonoDellEsito('approvata')).toBe('positivo');
        expect(a.tonoDellEsito('approvata_con_modifiche')).toBe('positivo');
        expect(a.tonoDellEsito('respinta')).toBe('critico');
        expect(a.tonoDellEsito('rinviata')).toBe('neutro');
        expect(a.tonoDellEsito('senza_voto')).toBe('neutro');
    });

    test('il seguito: eseguita verde, in corso ambra, da eseguire grigia', () => {
        expect(a.tonoDelSeguito('eseguita')).toBe('positivo');
        expect(a.tonoDelSeguito('in_corso')).toBe('attenzione');
        expect(a.tonoDelSeguito('da_eseguire')).toBe('neutro');
    });

    test('la delega: non data grigia, ricevuta verde, non accettata arancio', () => {
        expect(a.tonoDellaDelega('non_data')).toBe('neutro');
        expect(a.tonoDellaDelega('ricevuta')).toBe('positivo');
        expect(a.tonoDellaDelega('non_accettata')).toBe('avviso');
    });

    test('com\'eri: presente verde (anche in collegamento), per delega azzurro, assente grigio', () => {
        expect(a.tonoDellaPresenza('in_sala')).toBe('positivo');
        expect(a.tonoDellaPresenza('in_collegamento')).toBe('positivo');
        expect(a.tonoDellaPresenza('per_delega')).toBe('assemblea');
        expect(a.tonoDellaPresenza('assente')).toBe('neutro');
    });
});

describe('i passi', () => {
    test('le classi del cerchio e della linea di un passo: fatto in verde, ora scuro, dopo grigio; tre forme diverse', () => {
        const fatto = a.classiDelPasso('fatto');
        const ora = a.classiDelPasso('ora');
        const dopo = a.classiDelPasso('dopo');

        expect(fatto.cerchio).toMatch(/\bbg-emerald-\d{3}\b/);
        expect(fatto.linea).toMatch(/\bbg-emerald-\d{3}\b/);
        expect(ora.linea).toMatch(/\bbg-emerald-\d{3}\b/);
        expect(dopo.linea).not.toMatch(/emerald/);
        expect(new Set([fatto.cerchio, ora.cerchio, dopo.cerchio]).size).toBe(3);
        for (const classi of [fatto.cerchio, ora.cerchio, dopo.cerchio]) {
            expect(classi).toMatch(/\bdark:/);
        }
    });
});

describe('le date e i numeri', () => {
    test('il giorno breve e l\'ora', () => {
        expect(a.giornoBreve('2026-12-15')).toBe('15/12');
        expect(a.giornoBreve('2026-12-10 18:32')).toBe('10/12');
        expect(a.giornoBreve(null)).toBe('');
        expect(a.oraDi('2026-12-10 18:32')).toBe('18:32');
        expect(a.oraDi('2026-12-10')).toBe('');
    });

    test('i millesimi: due decimali se ci sono, il punto delle migliaia', () => {
        expect(a.millesimiInItaliano(38.5)).toBe('38,50');
        expect(a.millesimiInItaliano(712)).toBe('712');
        expect(a.millesimiInItaliano(1000)).toBe('1.000');
        expect(a.millesimiInItaliano(1000.25)).toBe('1.000,25');
    });

    test('i punti in breve: in ordine, una volta sola, quattro di fila o più con il trattino', () => {
        expect(a.puntiInBreve([1, 2, 3, 5, 6, 7, 8], 'e')).toBe('1, 2, 3 e 5–8');
        expect(a.puntiInBreve([4], 'e')).toBe('4');
        expect(a.puntiInBreve([3, 1], 'e')).toBe('1 e 3');
        expect(a.puntiInBreve([1, 2, 3, 4], 'e')).toBe('1–4');
        expect(a.puntiInBreve([6, 1, 2, 3, 4, 2], 'e')).toBe('1–4 e 6');
        expect(a.puntiInBreve([1, 2, 3], 'and')).toBe('1, 2 and 3');
        expect(a.puntiInBreve([], 'e')).toBe('');
    });
});

describe('le frasi', () => {
    test('il titolo: il tipo e il giorno intero; nell\'elenco il tipo breve', () => {
        expect(a.titoloDellAssemblea('ordinaria', '2026-12-15')).toBe(
            'portale.assemblee.del_giorno {"tipo":"portale.assemblee.tipi.ordinaria","giorno":"15/12/2026"}',
        );
        expect(a.titoloNellElenco('straordinaria', '2026-05-12')).toBe(
            'portale.assemblee.del_giorno {"tipo":"portale.assemblee.tipi_brevi.straordinaria","giorno":"12/05/2026"}',
        );
    });

    test('le due convocazioni: il giorno della settimana, la data intera e l\'ora senza lo zero', () => {
        expect(a.quandoDellaConvocazione({ giorno: '2026-12-14', ora: '08:00' })).toBe('lunedì 14/12/2026, ore 8:00');
        expect(a.quandoDellaConvocazione({ giorno: '2026-12-15', ora: '18:30' })).toBe('martedì 15/12/2026, ore 18:30');
    });

    test('la riga sotto l\'assemblea in arrivo: i punti e la convocazione col suo mezzo, la consegna e l\'ora', () => {
        const { convocazione, punti } = assembleaDiProva(990801);
        expect(a.rigaDellInArrivo(punti.length, convocazione)).toBe('8 punti · convocazione per PEC consegnata il 20/11/2026 alle 10:42');
        expect(a.rigaDellInArrivo(3, null)).toBe('3 punti');
        expect(a.rigaDellaConvocazione({ mezzo: 'raccomandata', spedita: '2026-10-02', consegnata_il: null, consegnata_alle: null, avviso_url: null })).toBe(
            'portale.assemblee.riga.spedita {"mezzo":"portale.assemblee.mezzi.raccomandata","giorno":"02/10/2026"}',
        );
    });

    test('la riga sotto le altre: i punti e come si è tenuta; con la prima deserta, annullata, deserta', () => {
        const base = { stato: 'chiusa', punti: 3, tenuta_in: 'seconda', prima_deserta: false } as const;
        expect(a.rigaDellAltra(base)).toBe('3 punti · portale.assemblee.riga.tenuta_seconda');
        expect(a.rigaDellAltra({ ...base, tenuta_in: 'prima' })).toBe('3 punti · portale.assemblee.riga.tenuta_prima');
        expect(a.rigaDellAltra({ ...base, prima_deserta: true })).toBe('3 punti · portale.assemblee.riga.prima_deserta_tenuta_seconda');
        expect(a.rigaDellAltra({ ...base, stato: 'annullata', tenuta_in: null })).toBe('3 punti · portale.assemblee.riga.annullata');
        expect(a.rigaDellAltra({ ...base, stato: 'deserta', tenuta_in: null })).toBe('3 punti · portale.assemblee.riga.deserta');
        expect(a.rigaDellAltra({ ...base, stato: 'convocata', tenuta_in: null, punti: 1 })).toBe('1 punto · portale.assemblee.riga.non_aperta');
    });

    test('la prima è deserta quando c\'era e si è tenuta la seconda', () => {
        expect(a.primaDeserta({ prima: { giorno: '2026-03-19', ora: '08:00' }, tenuta_in: 'seconda' })).toBe(true);
        expect(a.primaDeserta({ prima: null, tenuta_in: 'seconda' })).toBe(false);
        expect(a.primaDeserta({ prima: { giorno: '2026-03-19', ora: '08:00' }, tenuta_in: 'prima' })).toBe(false);
    });

    test('il voto: il suo, quello del delegato, l\'assenza; niente per un punto non votato', () => {
        const delibera = (v: Partial<Parameters<typeof a.testoDelVoto>[0]>) => ({ numero: 1, titolo: 'x', esito: 'approvata', voto: null, per_delega: false, assente: false, nota: null, segnalazione: null, ...v }) as Parameters<typeof a.testoDelVoto>[0];
        expect(a.testoDelVoto(delibera({ voto: 'favorevole' }))).toBe('portale.assemblee.voti.favorevole');
        expect(a.testoDelVoto(delibera({ voto: 'astenuto' }))).toBe('portale.assemblee.voti.astenuto');
        expect(a.testoDelVoto(delibera({ voto: 'contrario', per_delega: true }))).toBe('portale.assemblee.voti.delegato_contrario');
        expect(a.testoDelVoto(delibera({ assente: true }))).toBe('portale.assemblee.voti.assente');
        expect(a.testoDelVoto(delibera({ esito: 'senza_voto' }))).toBeNull();
    });

    test('la riga sotto un punto votato: il voto e la nota, separati dal punto in mezzo', () => {
        const [, , terza] = assembleaDiProva(990811).delibere!;
        expect(a.rigaDellaDelibera(terza)).toBe('portale.assemblee.voti.contrario');
        const [prima] = assembleaDiProva(990811).delibere!;
        expect(a.rigaDellaDelibera(prima)).toBe('portale.assemblee.voti.astenuto · scelto il preventivo di Tetti Sicuri');
        const senzaVoto = assembleaDiProva(990812).delibere!.find((d) => d.esito === 'rinviata')!;
        expect(a.rigaDellaDelibera(senzaVoto)).toBeNull();
    });

    test('i passi del piede: «Convocata il 20/11 → Svolta → Verbale registrato», il giorno solo quando è fatto', () => {
        const passi = [
            { chiave: 'convocata', giorno: '2026-11-20', fatto: true },
            { chiave: 'svolta', giorno: null, fatto: false },
            { chiave: 'verbale', giorno: null, fatto: false },
        ] as const;
        expect(a.passiDelPiedeDellAssemblea(passi, '2026-12-18').map((p) => [p.chiave, p.testo, p.fatto])).toEqual([
            ['convocata', 'Convocata il 20/11', true],
            ['svolta', 'Svolta', false],
            ['verbale', 'Verbale registrato', false],
        ]);
        // Un giorno di un altro anno porta l'anno; un annullamento ha il suo passo.
        expect(a.passiDelPiedeDellAssemblea([{ chiave: 'annullata', giorno: '2025-10-26', fatto: true }], '2026-12-18')[0].testo).toBe('Annullata il 26/10/2025');
        // Fatto ma senza giorno: niente giorno inventato.
        expect(a.passiDelPiedeDellAssemblea([{ chiave: 'svolta', giorno: null, fatto: true }], '2026-12-18')[0].testo).toBe('Svolta');
    });

    test('com\'eri: il badge, la riga «In sala» e la riga «Ai voti»', () => {
        expect(a.testoDellaPresenza(assembleaDiProva(990811).come_c_eri!)).toEqual({
            badge: 'portale.assemblee.come_c_eri.badge.in_sala',
            inSala: 'portale.assemblee.come_c_eri.valori.in_sala {"ora":"18:40"}',
            aiVoti: 'portale.assemblee.come_c_eri.ai_voti_tutti#3',
        });
        expect(a.testoDellaPresenza(assembleaDiProva(990812).come_c_eri!)).toEqual({
            badge: 'portale.assemblee.come_c_eri.badge.per_delega',
            inSala: 'portale.assemblee.come_c_eri.valori.per_delega {"delegato":"Lucia Bianchi"}',
            aiVoti: 'portale.assemblee.come_c_eri.ai_voti_tutti#4',
        });
        expect(a.testoDellaPresenza(assembleaDiProva(990813).come_c_eri!)).toEqual({
            badge: 'portale.assemblee.come_c_eri.badge.assente',
            inSala: 'portale.assemblee.come_c_eri.valori.assente',
            aiVoti: 'portale.assemblee.come_c_eri.ai_voti_nessuno',
        });
        expect(a.testoDellaPresenza({ presenza: 'in_collegamento', dalle: '18:50', delegato: null, punti_votati: 6, punti_presente: 4 }).aiVoti).toBe(
            'portale.assemblee.come_c_eri.ai_voti_alcuni {"presente":4,"count":6}',
        );
    });

    test('«Tu: …» del piede: il nome del delegato in grassetto, il resto come testo', () => {
        expect(a.pezziDelTu({ come: 'per_delega', delegato: 'Lucia Bianchi' })).toEqual([
            { testo: 'Tu: per delega a ', grassetto: false },
            { testo: 'Lucia Bianchi', grassetto: true },
        ]);
        expect(a.pezziDelTu({ come: 'assente', delegato: null })).toEqual([{ testo: 'Tu: assente', grassetto: false }]);
    });

    test('i punti della delega: tutti, o i numeri in breve con la congiunzione dei testi', () => {
        expect(a.puntiDellaDelega(null, 8)).toBe('portale.delega.tutti_i_punti#8');
        expect(a.puntiDellaDelega([1, 2, 3, 5, 6, 7, 8], 8)).toBe('portale.delega.alcuni_punti#7 {"punti":"1, 2, 3 portale.delega.congiunzione 5–8"}');
        expect(a.puntiDellaDelega([4], 8)).toBe('portale.delega.alcuni_punti#1 {"punti":"4"}');
    });

    test('la tappa di una segnalazione: il titolo e la riga sotto', () => {
        const segnalata = { tipo: 'segnalata', giorno: '2026-11-03', mese: 'nov', foto: 2, punto: null, assemblea: null, esito: null, nota: null } as const;
        expect(a.testoDellaTappa(segnalata, true)).toEqual({ titolo: 'portale.com_e_andata.tappe.segnalata_tua', testo: 'portale.com_e_andata.foto#2' });
        // Giro di correzioni 2 del compito 5 (decisione 706): una riga sotto ogni tappa che non ha foto né nota.
        expect(a.testoDellaTappa({ ...segnalata, foto: 0 }, false)).toEqual({ titolo: 'portale.com_e_andata.tappe.segnalata', testo: 'portale.com_e_andata.sottotitoli.segnalata' });
        expect(a.testoDellaTappa({ ...segnalata, tipo: 'presa_in_carico', foto: null }, true)).toEqual({ titolo: 'portale.com_e_andata.tappe.presa_in_carico', testo: 'portale.com_e_andata.sottotitoli.presa_in_carico' });
        expect(a.testoDellaTappa({ ...segnalata, tipo: 'presa_in_carico', foto: null, nota: 'chiamato l\'elettricista' }, true).testo).toBe('chiamato l\'elettricista');
        expect(
            a.testoDellaTappa({ ...segnalata, tipo: 'portata_in_assemblea', foto: null, punto: 4, assemblea: { tipo: 'ordinaria', giorno: '2026-12-15', href: '/x' } }, true),
        ).toEqual({
            titolo: 'portale.com_e_andata.tappe.portata_in_assemblea {"punto":4}',
            testo: 'portale.assemblee.del_giorno {"tipo":"portale.assemblee.tipi.ordinaria","giorno":"15/12"}',
        });
        // La nota della delibera passa dal titolo alla riga sotto; senza nota, il punto.
        expect(a.testoDellaTappa({ ...segnalata, tipo: 'deliberata', foto: null, punto: 4, esito: 'approvata', nota: 'incaricata Serramenti Marino' }, true)).toEqual({
            titolo: 'portale.com_e_andata.tappe.deliberata {"esito":"portale.assemblee.esiti_testo.approvata"}',
            testo: 'incaricata Serramenti Marino',
        });
        expect(a.testoDellaTappa({ ...segnalata, tipo: 'deliberata', foto: null, punto: 4, esito: 'respinta', nota: null }, true)).toEqual({
            titolo: 'portale.com_e_andata.tappe.deliberata {"esito":"portale.assemblee.esiti_testo.respinta"}',
            testo: 'portale.com_e_andata.sottotitoli.deliberata {"punto":4}',
        });
        expect(a.testoDellaTappa({ ...segnalata, tipo: 'lavori_ordinati', foto: null }, true)).toEqual({ titolo: 'portale.com_e_andata.tappe.lavori_ordinati', testo: 'portale.com_e_andata.sottotitoli.lavori_ordinati' });
        expect(a.testoDellaTappa({ ...segnalata, tipo: 'lavori_ordinati', foto: null, nota: 'Serramenti Marino' }, true).testo).toBe('Serramenti Marino');
        expect(a.testoDellaTappa({ ...segnalata, tipo: 'chiusa', foto: null }, true)).toEqual({ titolo: 'portale.com_e_andata.tappe.chiusa', testo: 'portale.com_e_andata.sottotitoli.chiusa' });
    });
});

describe('i badge, l\'avviso e i parametri', () => {
    test('lo stato ha il pallino e il suo colore: convocata azzurra, annullata rossa, le altre in ardesia; il tipo è un\'etichetta senza pallino; mai viola', () => {
        const colori = (stato: Parameters<typeof a.badgeDelloStatoDellAssemblea>[0]) => a.badgeDelloStatoDellAssemblea(stato);
        expect(colori('convocata').pallino).toBe('bg-sky-500');
        expect(colori('annullata').pallino).toBe('bg-red-500');
        for (const stato of ['chiusa', 'tenuta', 'deserta'] as const) {
            expect(colori(stato).pallino).toMatch(/slate|zinc|neutral|gray/);
        }
        const tipo = a.badgeDelTipoDellAssemblea('ordinaria');
        expect(tipo.pallino).toBeNull();
        expect(tipo.testo).toBe('portale.assemblee.tipi_brevi.ordinaria');
        for (const stato of ['convocata', 'tenuta', 'deserta', 'chiusa', 'annullata'] as const) {
            expect(`${colori(stato).classi} ${colori(stato).pallino}`).not.toMatch(/indigo|violet|purple|fuchsia/);
        }
        expect(`${tipo.classi}`).not.toMatch(/indigo|violet|purple|fuchsia/);
    });

    test('l\'esito di un punto: approvata verde, respinta rossa, rinviata in ardesia', () => {
        expect(a.badgeDellEsito('approvata').classi).toMatch(/emerald/);
        expect(a.badgeDellEsito('respinta').classi).toMatch(/red/);
        expect(a.badgeDellEsito('rinviata').classi).toMatch(/slate|zinc/);
    });

    test('una delibera annullata o revocata dopo: badge in ardesia con la sua parola, non più l\'esito di allora', () => {
        for (const esito of ['annullata', 'revocata'] as const) {
            expect(a.badgeDellEsito(esito).classi).toMatch(/slate|zinc/);
            expect(a.badgeDellEsito(esito).classi).not.toMatch(/emerald|red/);
            expect(a.badgeDellEsito(esito).testo).toBe(`portale.assemblee.esiti.${esito}`);
            expect(a.tonoDellEsito(esito)).toBe('neutro');
        }
    });

    test('la delega di un\'assemblea annullata non resta nel verde di «Ricevuta dallo studio»: in ardesia con «Non serve più»', () => {
        expect(a.badgeDellaDelega('ricevuta').classi).toMatch(/emerald/);
        expect(a.badgeDellaDelega('ricevuta', 'deserta').classi).toMatch(/emerald/);
        const annullata = a.badgeDellaDelega('ricevuta', 'annullata');
        expect(annullata.classi).not.toMatch(/emerald|amber/);
        expect(annullata.testo).toBe('portale.delega.stati.annullata');
        expect(a.badgeDellaDelega('non_accettata', 'annullata').testo).toBe('portale.delega.stati.annullata');
        expect(a.badgeDellaDelega('non_data', 'annullata').testo).toBe('portale.delega.stati.non_data');
    });

    test('la frase della delega che non si cambia più segue il perché del server; senza, la frase generale', () => {
        for (const perche of ['cominciata', 'passata', 'spenta', 'annullata', 'deserta', 'tenuta', 'chiusa'] as const) {
            expect(a.fraseDellaDelegaChiusa(perche)).toBe(`portale.delega.chiusa.${perche}`);
        }
        expect(a.fraseDellaDelegaChiusa(null)).toBe('portale.delega.chiusa.chiusa');
    });

    test('la delega si può dare solo per un\'assemblea convocata con la delega modificabile; il pulsante cambia con la delega ricevuta', () => {
        const convocata = assembleaDiProva(990801);
        expect(a.siPuoDelegare(convocata)).toBe(true);
        expect(a.chiaveDelPulsanteDellaDelega(convocata)).toBe('portale.assemblee.dai_la_delega');
        expect(a.siPuoDelegare({ ...convocata, delega: { ...convocata.delega!, modificabile: false } })).toBe(false);
        expect(a.siPuoDelegare({ ...convocata, delega: null })).toBe(false);
        expect(a.siPuoDelegare({ ...convocata, stato: 'tenuta' })).toBe(false);
        expect(a.chiaveDelPulsanteDellaDelega({ delega: { ...convocata.delega!, stato: 'ricevuta' } })).toBe('portale.delega.cambia');
    });

    test('l\'avviso: la convocazione che vale è quella arrivata col suo mezzo; cambia con lo stato', () => {
        const convocata = assembleaDiProva(990801);
        expect(a.avvisoDellAssemblea(convocata)).toContain('portale.assemblee.avviso_vale');
        expect(a.avvisoDellAssemblea(convocata)).toContain('portale.assemblee.avviso_riscarica');
        expect(a.avvisoDellAssemblea({ ...convocata, convocazione: null })).toContain('portale.assemblee.avviso_senza_invio');
        expect(a.avvisoDellAssemblea({ ...convocata, stato: 'annullata', annullata_il: '2026-10-26' })).toContain('portale.assemblee.avviso_annullata');
        expect(a.avvisoDellAssemblea({ ...convocata, stato: 'deserta' })).toContain('portale.assemblee.avviso_deserta');
        expect(a.avvisoDellAssemblea({ ...convocata, stato: 'tenuta' })).toContain('portale.assemblee.avviso_tenuta');
    });

    test('i parametri dell\'elenco: solo ciò che non è di serie', () => {
        const di = { filtro: 'tutte', cerca: '', ordine: 'recenti' } as const;
        expect(a.parametriDelleAssemblee(6, di)).toEqual({ condominio: 6 });
        expect(a.parametriDelleAssemblee(null, di)).toEqual({});
        expect(a.parametriDelleAssemblee(6, { filtro: 'in_arrivo', cerca: ' tetto ', ordine: 'vecchie' })).toEqual({ condominio: 6, filtro: 'in_arrivo', cerca: 'tetto', ordine: 'vecchie' });
    });
});
