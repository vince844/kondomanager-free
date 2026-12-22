// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Da pagare adesso» nella forma del bollettino (1.13.0-beta.6, decisione 1630): le funzioni pure della matrice e di «Che cosa paghi». Le cifre arrivano
 * dal server già in centesimi interi: qui non si converte niente, si somma soltanto (il totale di un interno) e si controlla che il conto torni.
 *
 * Il caso: Tobia Cecchino, interni 1B e 1C, € 96,25 in 5 rate scadute. Del 1C la situazione a inizio gestione (€ 50,00) e la rata 1 (€ 44,95)
 * dell'ordinaria, scadute il 05/01/2026, e la A1 (€ 0,95); del 1B la A2 (€ 0,01) e la A5 (€ 0,34), scadute il 18/11/2026.
 */

import type { Bonifico, DaPagareAdesso, RataDaPagareAdesso, RataDelBonifico } from '@/types/portale';

/** Una riga del conto nella matrice: «Le rate € 96,25», «Dal tuo credito − € 30,00», «In verifica, del 20/12 € 94,95». */
export interface RigaDelContoDellaMatrice {
    chiave: string;
    etichetta: string;
    importo: number;
    /** Si toglie dalla cifra: «− € 30,00». */
    meno?: boolean;
}

/** Una frase nel corpo del bollettino, al posto dei dati da copiare o accanto: il credito che paga, il bonifico in verifica. */
export interface MessaggioDelModulo {
    /** Il `data-campo` della frase, per le prove e la prova a video. */
    campo: string;
    testo: string;
    tono: 'positivo' | 'neutro';
    icona: 'spunta' | 'orologio' | 'info';
}

/** Le righe di «Che cosa paghi» nella pagina; le altre si aprono nel cassetto (decisione 1630 (2)). */
export const RIGHE_NELLA_TABELLA = 6;

/** Le scadute fra le rate di una cifra: quante sono, se lo sono tutte, e il giorno della più vecchia. */
export interface ScaduteDellaCifra {
    quante: number;
    tutte: boolean;
    /** `AAAA-MM-GG`. */
    dal: string;
}

/** «5 rate, scadute dal 05/01/2026»: le scadute fra le rate della cifra; `null` se nessuna lo è. */
export function scaduteDellaCifra(rate: ReadonlyArray<Pick<RataDaPagareAdesso, 'scaduta' | 'scadenza'>>): ScaduteDellaCifra | null {
    const scadute = rate.filter((r) => r.scaduta && r.scadenza);
    if (scadute.length === 0) {
        return null;
    }

    return { quante: scadute.length, tutte: scadute.length === rate.length, dal: scadute.map((r) => r.scadenza as string).sort()[0] };
}

const giornoDelCalendario = (data: string | null | undefined): number | null => {
    const parti = /^(\d{4})-(\d{2})-(\d{2})/.exec(data ?? '');

    return parti ? Date.UTC(Number(parti[1]), Number(parti[2]) - 1, Number(parti[3])) : null;
};

/** I giorni fra `oggi` (il giorno del server) e `giorno`, come date del calendario: niente ore né fusi. «fra 15 giorni». `null` senza una delle due. */
export function giorniFra(oggi: string | null | undefined, giorno: string | null | undefined): number | null {
    const da = giornoDelCalendario(oggi);
    const a = giornoDelCalendario(giorno);

    return da === null || a === null ? null : Math.round((a - da) / 86_400_000);
}

/**
 * Gli interni delle rate scelte, per la matrice («interni 1B e 1C»): quelli che il server manda su ogni rata del bonifico, nell'ordine delle unità della
 * persona (`causale.interni`). Vuoto senza il bonifico o senza rate scelte.
 */
export function interniDelleRate(bonifico: Bonifico | null | undefined, scelta: (rata: RataDelBonifico) => boolean): string[] {
    if (!bonifico) {
        return [];
    }
    const presenti = new Set(bonifico.rate.filter(scelta).flatMap((r) => r.interni));
    const inOrdine = bonifico.causale.interni.filter((i) => presenti.has(i));

    return [...inOrdine, ...[...presenti].filter((i) => !inOrdine.includes(i))];
}

/** Un gruppo di «Che cosa paghi»: le righe di un'unità (o di più unità insieme, se la rata è di tutte e due) e il loro totale. */
export interface GruppoDiRate {
    /** L'etichetta delle unità come la scrive la rata («Scala A, interno 1C», «Interno 8 e Box 12»); `null` per una rata senza unità. */
    unita: string | null;
    rate: RataDaPagareAdesso[];
    /** Quanto resta su tutte le rate del gruppo, anche su quelle che stanno nel cassetto. */
    totale: number;
}

/**
 * Le righe divise per unità, nell'ordine in cui compare la prima rata di ognuna. Una rata di più unità resta una riga sola, nel gruppo con tutte le sue
 * unità: l'importo non si divide. Il totale del gruppo somma il resto di tutte le sue rate (`tutte`), anche di quelle che la tabella non mostra.
 */
export function gruppiPerUnita(mostrate: ReadonlyArray<RataDaPagareAdesso>, tutte: ReadonlyArray<RataDaPagareAdesso> = mostrate): GruppoDiRate[] {
    const gruppi: GruppoDiRate[] = [];
    for (const rata of mostrate) {
        const unita = rata.unita ?? null;
        let gruppo = gruppi.find((g) => g.unita === unita);
        if (!gruppo) {
            gruppo = { unita, rate: [], totale: tutte.filter((r) => (r.unita ?? null) === unita).reduce((somma, r) => somma + r.residuo, 0) };
            gruppi.push(gruppo);
        }
        gruppo.rate.push(rata);
    }

    return gruppi;
}

/** Con una sola unità per tutte le rate la riga del gruppo non serve: la matrice dice già l'interno. */
export function conPiuUnita(rate: ReadonlyArray<RataDaPagareAdesso>): boolean {
    return new Set(rate.map((r) => r.unita ?? null)).size > 1;
}

/**
 * Le rate dell'elenco da pagare che restano fuori dalla cifra, perché dal portale non si possono segnalare (senza il loro promemoria): né di serie, né in
 * verifica, né pagate tutte dal credito. La cifra del server non le conta, e senza dirlo la pagina scriveva «Da versare € 0,00» a chi doveva € 96,25.
 */
export function rateFuoriDallaCifra<R extends Pick<RataDaPagareAdesso, 'di_serie' | 'coperta' | 'segnalazione' | 'residuo' | 'da_versare'>>(
    rate: ReadonlyArray<R>,
): R[] {
    return rate.filter((r) => r.di_serie === false && r.segnalazione !== 'in_verifica' && r.coperta !== true && (r.da_versare ?? r.residuo) > 0);
}

/**
 * Quanto si versa per delle rate: il resto di ognuna, meno il credito che la paga adesso. Il server toglie il credito dalla rata più vecchia, anche se
 * dal portale non si segnala: due rate fuori da € 100,00 e € 50,00 con € 100,00 di credito fanno € 50,00, non € 150,00.
 */
export function sommaDaVersare(rate: ReadonlyArray<{ residuo: number; da_versare?: number }>): number {
    return rate.reduce((somma, r) => somma + (r.da_versare ?? r.residuo), 0);
}

/** Il credito che paga adesso le rate fuori dalla cifra, anche quelle che paga tutte: per il conto della matrice quando restano solo loro. */
export function creditoSulleRateFuori(
    rate: ReadonlyArray<Pick<RataDaPagareAdesso, 'di_serie' | 'coperta' | 'segnalazione' | 'dal_credito_ora'>>,
): number {
    return rate
        .filter((r) => r.di_serie === false && r.segnalazione !== 'in_verifica' && r.coperta !== true)
        .reduce((somma, r) => somma + (r.dal_credito_ora ?? 0), 0);
}

/**
 * Il conto sotto «In tutto» (decisione 1630, scene 4, 5 e 6): le rate, meno il credito che le paga adesso, meno quelle già segnalate, fa la cifra da
 * versare. Il credito è quello che paga adesso ogni rata (`dal_credito_ora`) e il resto intero di una rata coperta; «In verifica» è quanto dice il
 * bonifico segnalato, la stessa cifra della matrice, quando la differenza con il resto delle sue rate è il credito chiesto insieme (due rate da € 94,95
 * segnalate con € 64,95 di bonifico e € 30,00 di credito); se la differenza ha un'altra ragione, il credito non c'entra e «In verifica» resta il resto
 * delle rate. Con le rate già segnalate c'è anche la parte segnalata di una rata che si paga per il resto (`gia_segnalato`, Coda 1219). `fuori` sono le rate che dal portale non si segnalano ({@link rateFuoriDallaCifra}). Il conto si scrive a
 * pezzi solo se torna con la cifra del server; altrimenti resta solo «Da versare», perché una sottrazione sbagliata costa più di una che manca. Senza la
 * cifra (dati di prima), o con la cifra uguale a «In tutto», niente conto. Se tutto ciò che resta è fuori, la cifra da versare è quella.
 */
export interface ContoDellaTabella {
    in_tutto: number;
    dal_credito: number;
    in_verifica: number;
    /** Quanto resta sulle rate che dal portale non si segnalano. */
    fuori: number;
    /** `null` quando non c'è niente da togliere. */
    da_versare: number | null;
}

export function contoDellaTabella(elenco: DaPagareAdesso): ContoDellaTabella {
    const inTutto = elenco.totale;
    const senzaPezzi = { in_tutto: inTutto, dal_credito: 0, in_verifica: 0, fuori: 0 };
    if (elenco.cifra === undefined || elenco.cifra === inTutto) {
        return { ...senzaPezzi, da_versare: null };
    }
    let credito = 0;
    let verifica = 0;
    for (const r of elenco.rate) {
        if (r.segnalazione === 'in_verifica') {
            verifica += r.residuo;
        } else if (r.coperta) {
            credito += r.residuo;
        } else {
            credito += r.dal_credito_ora ?? 0;
            verifica += r.gia_segnalato ?? 0;
        }
    }

    const fuori = sommaDaVersare(rateFuoriDallaCifra(elenco.rate));
    if (inTutto - credito - verifica - fuori !== elenco.cifra) {
        return { ...senzaPezzi, da_versare: elenco.cifra };
    }
    const segnalato = (elenco.in_verifica ?? []).reduce((somma, v) => somma + v.importo, 0);
    const chiesto = (elenco.in_verifica ?? []).reduce((somma, v) => somma + (v.dal_credito ?? 0), 0);
    if (chiesto > 0 && verifica - segnalato === chiesto) {
        credito += chiesto;
        verifica = segnalato;
    }
    if (soloRateFuori(elenco)) {
        return { in_tutto: inTutto, dal_credito: credito, in_verifica: verifica, fuori: 0, da_versare: fuori === inTutto ? null : fuori };
    }

    return { in_tutto: inTutto, dal_credito: credito, in_verifica: verifica, fuori, da_versare: elenco.cifra };
}

/** Niente da segnalare adesso, e restano solo rate che dal portale non si segnalano: la cifra da versare è la loro. */
export function soloRateFuori(elenco: DaPagareAdesso): boolean {
    return elenco.cifra === 0 && (elenco.numero_rate ?? 0) === 0 && rateFuoriDallaCifra(elenco.rate).length > 0;
}

/** La rata che il credito paga tutta: coperta per il server, o con niente da versare e il resto dal credito di adesso. «Coperta dal tuo credito». */
export function pagataDalCredito(rata: RataDaPagareAdesso): boolean {
    if (rata.segnalazione === 'in_verifica') {
        return false;
    }

    return rata.coperta === true || ((rata.da_versare ?? rata.residuo) === 0 && (rata.dal_credito_ora ?? 0) > 0);
}

/**
 * Perché di una rata si versa meno del suo resto: la chiave della frase e le cifre che la frase nomina, `null` se si versa tutta. Il credito la paga in parte («€ 30,00 dal
 * tuo credito: da versare € 20,00»), o una parte è in un bonifico segnalato che lo studio non ha ancora registrato (Coda 1219: «€ 255,61 già segnalati: da
 * versare € 52,79»), o tutte e due.
 */
export function restoDaVersare(
    rata: Pick<RataDaPagareAdesso, 'dal_credito_ora' | 'gia_segnalato' | 'da_versare' | 'residuo'>,
): { chiave: string; cifre: Record<string, number> } | null {
    const credito = rata.dal_credito_ora ?? 0;
    const segnalato = rata.gia_segnalato ?? 0;
    if (credito <= 0 && segnalato <= 0) {
        return null;
    }
    const importo = rata.da_versare ?? rata.residuo;
    if (segnalato <= 0) {
        return { chiave: 'portale.bonifico.dal_credito_da_versare', cifre: { credito, importo } };
    }

    return credito <= 0
        ? { chiave: 'portale.bonifico.gia_segnalati_da_versare', cifre: { segnalato, importo } }
        : { chiave: 'portale.bonifico.dal_credito_e_segnalati_da_versare', cifre: { credito, segnalato, importo } };
}

/** Quanto delle rate date è già in un bonifico segnalato: «In verifica, del 10/03 − € 255,61» nel conto della matrice. */
export function sommaGiaSegnalata(rate: ReadonlyArray<Pick<RataDaPagareAdesso, 'gia_segnalato'>>): number {
    return rate.reduce((somma, r) => somma + (r.gia_segnalato ?? 0), 0);
}

/**
 * Il conto della matrice, in voci: le rate, meno il credito che le paga adesso, meno la parte già segnalata, fa la cifra; un bonifico in verifica che non è
 * quella parte si legge a parte, con il suo giorno. Quando la parte già segnalata è il bonifico in verifica la voce è una sola, col meno e il giorno. Il
 * caso: Conti, rate per € 564,02 e € 255,61 segnalati il 10/03, da versare € 308,41.
 */
export function vociDellaMatrice(
    cifra: number,
    credito: number,
    segnalato: number,
    verifiche: ReadonlyArray<{ importo: number; giorno: string | null; credito?: boolean }>,
): { chiave: 'le-rate' | 'dal-credito' | 'gia-segnalati' | 'in-verifica'; importo: number; giorno?: string | null; meno?: boolean }[] {
    const bonifici = verifiche.filter((v) => !v.credito);
    const quello = segnalato > 0 && bonifici.length === 1 && bonifici[0].importo === segnalato ? bonifici[0] : null;

    return [
        ...(credito > 0 || segnalato > 0 ? [{ chiave: 'le-rate' as const, importo: cifra + credito + segnalato }] : []),
        ...(credito > 0 ? [{ chiave: 'dal-credito' as const, importo: credito, meno: true }] : []),
        ...(segnalato > 0 && quello === null ? [{ chiave: 'gia-segnalati' as const, importo: segnalato, meno: true }] : []),
        ...bonifici.map((v) => ({ chiave: 'in-verifica' as const, importo: v.importo, giorno: v.giorno, ...(v === quello ? { meno: true } : {}) })),
    ];
}

/** La rata che il credito paga in parte: «€ 30,00 dal tuo credito: da versare € 20,00». */
export function pagataInParteDalCredito(rata: RataDaPagareAdesso): boolean {
    return rata.segnalazione !== 'in_verifica' && rata.coperta !== true && (rata.dal_credito_ora ?? 0) > 0 && (rata.da_versare ?? rata.residuo) > 0;
}
