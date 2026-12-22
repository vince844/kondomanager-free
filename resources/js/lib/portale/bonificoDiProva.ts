// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I bonifici di prova della cifra unica (1.13.0-beta.6, Coda 1054), come li manda il server: servono ai test, le pagine non li importano.
 *
 * Il caso di tutti: Mario Rossi, int. 8 e box 12, in Via Roma 12, oggi 20/01/2027. Deve la rata 1 dell'ordinaria (€ 100,00 + € 20,00) e la R3 del
 * riscaldamento (€ 80,00), tutte e due entro il 31/01, e la F2 dei lavori della facciata (€ 250,00) entro il 15/02. Il palazzo ha un conto solo.
 */

import type { Bonifico, DaPagareAdesso, PaginaPosizione, RataDaPagareAdesso, RataDelBonifico } from '@/types/portale';

export const CONTO_DEL_PALAZZO = { intestatario: 'Condominio Via Roma 12', iban: 'IT60 X054 2811 1010 0000 0123 456', banca: 'Intesa Sanpaolo' };

/** Una rata del bonifico, di serie e da € 100,00, con i campi che servono sovrascritti. */
export function rataDelBonifico(campi: Partial<RataDelBonifico> = {}): RataDelBonifico {
    return {
        chiave: 1001,
        rata_id: 1,
        titolo: 'Rata 1 · Ordinaria 2027',
        nome: 'Rata 1',
        gestione: 'Ordinaria 2027',
        gestione_id: 10,
        scadenza: '2027-01-31',
        scaduta: false,
        giorni_ritardo: null,
        residuo: 10000,
        dal_credito: 0,
        dal_credito_ora: 0,
        da_versare: 10000,
        unita: [{ nome: 'Int. 8', residuo: 10000 }],
        interni: ['8'],
        sigla: '1',
        nella_finestra: true,
        di_serie: true,
        segnalabile: true,
        coperta: false,
        segnalazione: null,
        motivo: null,
        ...campi,
    };
}

/** La rata 1 dell'ordinaria: int. 8 € 100,00 e box 12 € 20,00, entro il 31/01. */
export const RATA_1 = rataDelBonifico({
    chiave: 1001,
    rata_id: 1,
    titolo: 'Rata 1 · Ordinaria 2027',
    nome: 'Rata 1',
    residuo: 12000,
    da_versare: 12000,
    unita: [
        { nome: 'Int. 8', residuo: 10000 },
        { nome: 'Box 12', residuo: 2000 },
    ],
    interni: ['8', '12'],
    sigla: '1',
});

/** La rata R3 del riscaldamento: int. 8 € 80,00, entro il 31/01. */
export const RATA_R3 = rataDelBonifico({
    chiave: 1002,
    rata_id: 2,
    titolo: 'Rata R3 · Riscaldamento 2026-2027',
    nome: 'Rata R3',
    gestione: 'Riscaldamento 2026-2027',
    gestione_id: 11,
    residuo: 8000,
    da_versare: 8000,
    unita: [{ nome: 'Int. 8', residuo: 8000 }],
    interni: ['8'],
    sigla: 'R3',
});

/** La rata F2 dei lavori: int. 8 € 250,00, entro il 15/02, da aggiungere. */
export const RATA_F2 = rataDelBonifico({
    chiave: 1003,
    rata_id: 3,
    titolo: 'Rata F2 · Lavori facciata 2026',
    nome: 'Rata F2',
    gestione: 'Lavori facciata 2026',
    gestione_id: 12,
    scadenza: '2027-02-15',
    residuo: 25000,
    da_versare: 25000,
    unita: [{ nome: 'Int. 8', residuo: 25000 }],
    interni: ['8'],
    sigla: 'F2',
    nella_finestra: false,
    di_serie: false,
});

/** Il bonifico del palazzo di Rossi: € 200,00, 2 rate, entro il 31/01; la F2 si può aggiungere. */
export function bonificoDiRossi(campi: Partial<Bonifico> = {}): Bonifico {
    return {
        chiave: 'palazzo',
        a_parte: false,
        gestione: null,
        conto: { ...CONTO_DEL_PALAZZO },
        entro: '2027-01-31',
        cifra: 20000,
        numero_rate: 2,
        causale: { nome: 'Mario Rossi', interni: ['8', '12'], sigle_di_serie: ['1', 'R3'], testo: 'Mario Rossi, int. 8 e 12, rate 1 e R3' },
        in_verifica: [],
        rate: [{ ...RATA_1 }, { ...RATA_R3 }, { ...RATA_F2 }],
        ...campi,
    };
}

/** I lavori che si pagano a parte, con il loro conto e la loro rata F2. */
export function bonificoDeiLavoriAParte(): Bonifico {
    const f2 = rataDelBonifico({ ...RATA_F2, chiave: 1003, nella_finestra: true, di_serie: true });

    return {
        chiave: 'gestione-12',
        a_parte: true,
        gestione: 'Lavori facciata 2026',
        conto: { intestatario: 'Condominio Via Roma 12 · lavori', iban: 'IT12 A030 6909 6061 0000 0012 345', banca: 'BCC' },
        entro: '2027-02-15',
        cifra: 25000,
        numero_rate: 1,
        causale: { nome: 'Mario Rossi', interni: ['8'], sigle_di_serie: ['F2'], testo: 'Mario Rossi, int. 8, rata F2' },
        in_verifica: [],
        rate: [f2],
    };
}

/** Il bonifico del palazzo con tante rate (per la finestra che deve scorrere): la prima di serie, le altre da aggiungere, una al mese. */
export function bonificoConMolteRate(quante: number): Bonifico {
    const rate = Array.from({ length: quante }, (_, i) =>
        rataDelBonifico({
            chiave: 2000 + i,
            rata_id: 200 + i,
            titolo: `Rata ${i + 1} · Acconti 2027`,
            nome: `Rata ${i + 1}`,
            gestione: 'Acconti 2027',
            scadenza: `2027-${String((i % 12) + 1).padStart(2, '0')}-28`,
            sigla: String(i + 1),
            nella_finestra: i === 0,
            di_serie: i === 0,
        }),
    );

    return bonificoDiRossi({
        cifra: 10000,
        numero_rate: 1,
        entro: '2027-01-28',
        causale: { nome: 'Mario Rossi', interni: ['8'], sigle_di_serie: ['1'], testo: 'Mario Rossi, int. 8, rata 1' },
        rate,
    });
}

/** Una rata di «Da pagare adesso» come la manda il server con la cifra unica. */
export function rataDaPagareAdesso(rata: RataDelBonifico, campi: Partial<RataDaPagareAdesso> = {}): RataDaPagareAdesso {
    return {
        id: `rata-${rata.rata_id}`,
        titolo: rata.titolo,
        unita: rata.unita.map((u) => u.nome).join(' e '),
        gestione: rata.gestione,
        scadenza: rata.scadenza,
        scaduta: rata.scaduta,
        giorni_ritardo: rata.giorni_ritardo,
        residuo: rata.residuo,
        segnalazione: rata.segnalazione,
        promemoria: null,
        segnalabile: rata.segnalabile,
        dal_credito: rata.dal_credito,
        dal_credito_ora: rata.dal_credito_ora,
        gia_segnalato: rata.gia_segnalato ?? 0,
        da_versare: rata.da_versare,
        spaccato: rata.unita,
        di_serie: rata.di_serie,
        chiave: rata.chiave,
        motivo: rata.motivo,
        ...campi,
    } as RataDaPagareAdesso;
}

/** «Da pagare adesso» di Rossi con la cifra unica: € 200,00, entro il 31/01, 2 rate. */
export function daPagareAdessoDiRossi(campi: Partial<DaPagareAdesso> = {}): DaPagareAdesso {
    const rate = [RATA_1, RATA_R3].map((r) => rataDaPagareAdesso(r));

    return {
        rate,
        scadute: 0,
        scaduto: 0,
        totale: 20000,
        copre: null,
        cifra: 20000,
        entro: '2027-01-31',
        numero_rate: 2,
        dal_credito_ora: 0,
        in_verifica: [],
        ...campi,
    };
}

/** Le props di «La mia posizione» di un caso già nei casi di prova, con i bonifici aggiunti. */
export function conIBonifici(pagina: PaginaPosizione, bonifici: Bonifico[], campi: Partial<NonNullable<PaginaPosizione['posizione']>> = {}): PaginaPosizione {
    return { ...pagina, posizione: { ...pagina.posizione!, bonifici, apri_bonifico: null, ...campi } } as PaginaPosizione;
}

/**
 * Tobia Cecchino nel «Condominio via roma», il 21/12/2026: il caso delle bozze del bollettino (decisione 1630). € 96,25 in 5 rate scadute dei suoi
 * interni 1C (la situazione a inizio gestione € 50,00 e la rata 1 € 44,95 dell'ordinaria, scadute il 05/01/2026, e la A1 € 0,95) e 1B (la A2 € 0,01
 * e la A5 € 0,34, scadute il 18/11/2026).
 */
export const OGGI_DI_TOBIA = '2026-12-21';
export const CONTO_DI_VIA_ROMA = { intestatario: 'Condominio via roma', iban: 'IT60 X054 2811 1010 0000 0123 456', banca: 'Intesa Sanpaolo' };
const ORDINARIA_DI_TOBIA = 'Gestione ordinaria 2026-2027';
const ADDEBITI_DI_TOBIA = 'Addebiti individuali – Gestione ordinaria 2026-2027';

function rataDiTobia(rata_id: number, titolo: string, sigla: string, residuo: number, interno: '1B' | '1C', scadenza: string, giorni: number): RataDelBonifico {
    const addebito = sigla.startsWith('A');

    return rataDelBonifico({
        chiave: 5000 + rata_id,
        rata_id,
        titolo,
        nome: titolo,
        gestione: addebito ? ADDEBITI_DI_TOBIA : ORDINARIA_DI_TOBIA,
        // Gli addebiti individuali sono un altro piano della stessa gestione, come nel condominio di prova.
        gestione_id: 20,
        scadenza,
        scaduta: true,
        giorni_ritardo: giorni,
        residuo,
        da_versare: residuo,
        unita: [{ nome: interno === '1C' ? 'Scala A, interno 1C' : 'Interno 1B', residuo }],
        interni: [interno],
        sigla,
    });
}

export const RATE_DI_TOBIA: RataDelBonifico[] = [
    rataDiTobia(51, 'Situazione a inizio gestione', 'situazione a inizio gestione', 5000, '1C', '2026-01-05', 350),
    rataDiTobia(52, 'Rata 1', '1', 4495, '1C', '2026-01-05', 350),
    rataDiTobia(53, 'Rata A1', 'A1', 95, '1C', '2026-11-18', 33),
    rataDiTobia(54, 'Rata A2', 'A2', 1, '1B', '2026-11-18', 33),
    rataDiTobia(55, 'Rata A5', 'A5', 34, '1B', '2026-11-18', 33),
];

export function bonificoDiTobia(campi: Partial<Bonifico> = {}): Bonifico {
    return {
        chiave: 'palazzo',
        a_parte: false,
        gestione: null,
        conto: { ...CONTO_DI_VIA_ROMA },
        entro: null,
        cifra: 9625,
        numero_rate: 5,
        causale: {
            nome: 'Tobia Cecchino',
            interni: ['1B', '1C'],
            sigle_di_serie: RATE_DI_TOBIA.map((r) => r.sigla),
            testo: 'Tobia Cecchino, int. 1B e 1C, rate situazione a inizio gestione, 1, A1, A2 e A5',
        },
        in_verifica: [],
        rate: RATE_DI_TOBIA.map((r) => ({ ...r })),
        ...campi,
    };
}

export function daPagareAdessoDiTobia(campi: Partial<DaPagareAdesso> = {}, rate: RataDelBonifico[] = RATE_DI_TOBIA): DaPagareAdesso {
    return {
        rate: rate.map((r) => rataDaPagareAdesso(r)),
        scadute: 5,
        scaduto: 9625,
        totale: 9625,
        copre: null,
        cifra: 9625,
        entro: null,
        numero_rate: 5,
        dal_credito_ora: 0,
        in_verifica: [],
        ...campi,
    };
}
