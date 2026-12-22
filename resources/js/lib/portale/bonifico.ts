// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La finestra «Ho fatto il bonifico» del portale (1.13.0-beta.6, Coda 1054, decisioni 1316, 1318, 1537 e 1611): le funzioni pure che servono a scegliere
 * le rate, sommare quanto va versato e riscrivere la causale quando la scelta cambia.
 *
 * Le cifre arrivano dal server **già in centesimi interi**: qui non si converte niente, si somma soltanto. Il credito non si ricalcola: ogni rata porta
 * la sua parte da versare (`da_versare`, già al netto del credito della sua gestione) e la pagina somma quelle delle rate scelte; il server rifà il
 * conto all'invio e rifiuta se non torna.
 *
 * Il caso: Mario Rossi, int. 8 e box 12, deve la rata 1 dell'ordinaria (€ 100,00 + € 20,00) e la R3 del riscaldamento (€ 80,00) entro il 31/01, e la F2
 * dei lavori (€ 250,00) entro il 15/02. Di serie sono spuntate la 1 e la R3: € 200,00, «Mario Rossi, int. 8 e 12, rate 1 e R3». Se aggiunge la F2:
 * € 450,00, «Mario Rossi, int. 8 e 12, rate 1, R3 e F2».
 */

import type { Bonifico, CausaleDelBonifico, RataDelBonifico } from '@/types/portale';

/** Il limite delle informazioni di un bonifico SEPA, lo stesso di `PosizioneDelPortale::CAUSALE_MASSIMA`. */
export const CAUSALE_MASSIMA = 140;

/** Le lettere di una frase come le conta il server (`mb_strlen`): un carattere accentato è uno, non due. */
const lunghezza = (testo: string): number => Array.from(testo).length;
const taglia = (testo: string, massimo: number): string => Array.from(testo).slice(0, massimo).join('');

/**
 * Gli spazi in testa e in coda che toglie `trim()` di PHP, e solo quelli (rilievo U9 della tappa 5): spazio, tabulazione, a capo, ritorno, carattere nullo e
 * tabulazione verticale. `String.prototype.trim()` toglie anche lo spazio non separabile e lascia il carattere nullo: con «Anna Bianchi» seguito da uno
 * spazio non separabile la pagina copiava una causale e il server ne scriveva un'altra.
 */
function comeTrimDiPhp(testo: string): string {
    return testo.replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '');
}

/** «8», «8 e 12», «8, 12 e 14»: come `TelaioDelPortale::unisci()`. */
export function unisciAllItaliana(parti: string[]): string {
    const piene = parti.filter((p) => p !== '');
    if (piene.length < 2) {
        return piene[0] ?? '';
    }

    return `${piene.slice(0, -1).join(', ')} e ${piene[piene.length - 1]}`;
}

/**
 * **La regola della causale**, la stessa di `PosizioneDelPortale::testoDellaCausale()` (decisioni 1500 e 1611; la prova `causale.casi.json` le confronta
 * sugli stessi casi): il nome, «int.» con gli interni delle rate scelte uniti all'italiana (senza interni il pezzo non c'è), «rata 1» o «rate 1 e R3»
 * con le sigle nell'ordine delle rate. Al massimo 140 lettere: oltre, si tengono le prime sigle e le altre diventano «e altre N» («e un'altra» se è
 * una sola); se nemmeno la prima sigla ci sta, la frase si tronca a 140.
 */
export function testoDellaCausale(nome: string, interni: string[], sigle: string[]): string {
    const testa = `${comeTrimDiPhp(nome)}${interni.length === 0 ? '' : `, int. ${unisciAllItaliana(interni)}`}, `;
    const n = sigle.length;
    const tutta = `${testa}${n === 1 ? 'rata ' : 'rate '}${unisciAllItaliana(sigle)}`;
    if (lunghezza(tutta) <= CAUSALE_MASSIMA || n < 2) {
        return taglia(tutta, CAUSALE_MASSIMA);
    }
    for (let k = n - 1; k >= 1; k--) {
        const altre = n - k;
        const frase = `${testa}rate ${sigle.slice(0, k).join(', ')}${altre === 1 ? " e un'altra" : ` e altre ${altre}`}`;
        if (lunghezza(frase) <= CAUSALE_MASSIMA) {
            return frase;
        }
    }

    return taglia(`${testa}rate ${sigle[0]} e altre ${n - 1}`, CAUSALE_MASSIMA);
}

/** Un insieme di chiavi (gli id dei promemoria) come lo tiene la finestra. */
export type Scelta = ReadonlySet<number> | readonly number[];

const contiene = (scelta: Scelta, chiave: number | null): boolean =>
    chiave !== null && (Array.isArray(scelta) ? scelta.includes(chiave) : (scelta as ReadonlySet<number>).has(chiave));

/** Le rate scelte, nell'ordine delle rate del bonifico (dalla scadenza più vecchia), non in quello dei clic. */
export function rateScelte(rate: RataDelBonifico[], scelta: Scelta): RataDelBonifico[] {
    return rate.filter((r) => contiene(scelta, r.chiave));
}

/**
 * Quanto va versato con il bonifico: la somma dei `da_versare` delle rate scelte, in centesimi interi. Mai un `* 100` e mai il credito ricalcolato qui:
 * il server ha già tolto da ogni rata la parte che il credito della sua gestione paga adesso.
 */
export function sommaDaVersare(rate: RataDelBonifico[], scelta: Scelta): number {
    return rateScelte(rate, scelta).reduce((somma, r) => somma + r.da_versare, 0);
}

/**
 * La causale delle rate scelte: gli interni sono quelli di `causale.interni` (nell'ordine delle unità della persona) che compaiono in almeno una rata
 * scelta; le sigle quelle delle rate scelte, nell'ordine delle rate. `null` senza rate scelte.
 */
export function causaleDelleScelte(causale: CausaleDelBonifico, rate: RataDelBonifico[], scelta: Scelta): string | null {
    const scelte = rateScelte(rate, scelta);
    if (scelte.length === 0) {
        return null;
    }
    const interniScelti = new Set(scelte.flatMap((r) => r.interni));

    return testoDellaCausale(
        causale.nome,
        causale.interni.filter((i) => interniScelti.has(i)),
        scelte.map((r) => r.sigla),
    );
}

/**
 * Il credito paga tutte le rate scelte (decisione 1614, rilievo U1 della tappa 5): la somma è € 0,00 e ogni rata scelta ha una parte che il credito della
 * sua gestione paga adesso. Allora non c'è un bonifico da fare: la finestra dice «Non devi versare niente: il tuo credito paga la rata 1.» e chiede allo
 * studio di usare il credito. La stessa regola del server (`BonificoDelPortaleController`), che rifiuta un importo a zero in ogni altro caso.
 */
export function pagaIlCredito(rate: RataDelBonifico[], scelta: Scelta): boolean {
    const scelte = rateScelte(rate, scelta);

    return scelte.length > 0 && sommaDaVersare(rate, scelta) === 0 && scelte.every((r) => r.dal_credito_ora > 0);
}

/** Le rate che la persona può spuntare: con un promemoria e che il server accetterebbe adesso. */
export function rateSpuntabili(bonifico: Bonifico): RataDelBonifico[] {
    return bonifico.rate.filter((r) => r.chiave !== null && r.segnalabile);
}

/**
 * Le rate spuntate all'apertura: la sola rata da cui la finestra si apre (dalla riga di «Tutte le rate», dalla finestra di una rata, dalla Casa su una
 * rata) se il bonifico la contiene e si può segnalare; altrimenti quelle di serie (la cifra di «Da pagare adesso»).
 */
export function sceltaIniziale(bonifico: Bonifico, promemoria: number | null = null): number[] {
    const spuntabili = rateSpuntabili(bonifico);
    if (promemoria !== null && spuntabili.some((r) => r.chiave === promemoria)) {
        return [promemoria];
    }

    return spuntabili.filter((r) => r.di_serie).map((r) => r.chiave as number);
}

/** Le rate della finestra raggruppate come nella bozza B: le scadute prima, poi un gruppo per giorno di scadenza della finestra, poi «Puoi aggiungere». */
export interface GruppiDelBonifico {
    scadute: RataDelBonifico[];
    /** Un gruppo per giorno, dal più vecchio; le rate non scadute del «prossimo giorno» (di solito un giorno solo). */
    giorni: { giorno: string | null; rate: RataDelBonifico[] }[];
    /** Le altre rate emesse, che scadono dopo: si possono aggiungere al bonifico. */
    da_aggiungere: RataDelBonifico[];
}

export function gruppiDelBonifico(bonifico: Bonifico): GruppiDelBonifico {
    const spuntabili = rateSpuntabili(bonifico);
    const giorni: GruppiDelBonifico['giorni'] = [];
    for (const rata of spuntabili.filter((r) => !r.scaduta && r.nella_finestra)) {
        const gruppo = giorni.find((g) => g.giorno === rata.scadenza);
        if (gruppo) {
            gruppo.rate.push(rata);
        } else {
            giorni.push({ giorno: rata.scadenza, rate: [rata] });
        }
    }

    return {
        scadute: spuntabili.filter((r) => r.scaduta),
        giorni,
        da_aggiungere: spuntabili.filter((r) => !r.scaduta && !r.nella_finestra),
    };
}

/** Il bonifico che contiene la rata con questo promemoria e che la si può segnalare; `null` se nessuno (pagina di prima, o rata non segnalabile). */
export function bonificoDellaRata(bonifici: Bonifico[], chiave: number): Bonifico | null {
    return bonifici.find((b) => rateSpuntabili(b).some((r) => r.chiave === chiave)) ?? null;
}

/** «200,00»: l'importo da incollare nel campo del bonifico della banca, in centesimi interi, senza `€` né separatori delle migliaia. */
export function importoDaCopiare(centesimi: number): string {
    const segno = centesimi < 0 ? '-' : '';
    const assoluto = Math.abs(Math.trunc(centesimi));

    return `${segno}${Math.floor(assoluto / 100)},${String(assoluto % 100).padStart(2, '0')}`;
}

/**
 * L'indirizzo della pagina senza `bonifico` (rilievo U2 della tappa 5): dopo che la finestra si è aperta da `?bonifico=` (la Casa, l'agenda), la pagina lo
 * toglie, così una ricarica o un ritorno sulla pagina non la riaprono. `null` se l'indirizzo non ha `bonifico`; gli altri parametri (il palazzo) restano.
 * Il caso: `/user/posizione?condominio=7&bonifico=palazzo` diventa `/user/posizione?condominio=7`.
 */
export function indirizzoSenzaBonifico(href: string): string | null {
    const url = new URL(href, 'http://localhost');
    if (!url.searchParams.has('bonifico')) {
        return null;
    }
    url.searchParams.delete('bonifico');
    const domanda = url.searchParams.toString();

    return `${url.pathname}${domanda === '' ? '' : `?${domanda}`}${url.hash}`;
}

/** Le cose del bonifico che si copiano una per una; il beneficiario si copia dal bollettino di «Da pagare adesso» (decisione 1630). */
export type CampoDaCopiare = 'beneficiario' | 'iban' | 'importo' | 'causale';

const TESTI_DELLA_COPIA: Record<CampoDaCopiare, { riuscita: string; non_riuscita: string }> = {
    beneficiario: { riuscita: 'portale.bonifico.beneficiario_copiato', non_riuscita: 'portale.bonifico.beneficiario_non_copiato' },
    iban: { riuscita: 'portale.come_pagare.copiato', non_riuscita: 'portale.come_pagare.non_copiato' },
    importo: { riuscita: 'portale.bonifico.importo_copiato', non_riuscita: 'portale.bonifico.importo_non_copiato' },
    causale: { riuscita: 'portale.bonifico.causale_copiata', non_riuscita: 'portale.bonifico.causale_non_copiata' },
};

/**
 * La chiave del testo sotto i dati dopo una «Copia», una per cosa copiata (rilievo U7 della tappa 5): «IBAN copiato», «Importo copiato», «Causale
 * copiata»; se il browser rifiuta, «Copia non riuscita: seleziona l'importo e copialo a mano.». Prima l'IBAN e la cifra dicevano «Copiata» e «selezionala».
 */
export function testoDellaCopia(campo: CampoDaCopiare, riuscita: boolean): string {
    return riuscita ? TESTI_DELLA_COPIA[campo].riuscita : TESTI_DELLA_COPIA[campo].non_riuscita;
}

/** Copia nel blocco appunti; `true` solo se la copia è riuscita (il browser può rifiutarla o non averla). */
export async function copiaNegliAppunti(testo: string): Promise<boolean> {
    try {
        if (!navigator?.clipboard?.writeText) {
            return false;
        }
        await navigator.clipboard.writeText(testo);

        return true;
    } catch {
        return false;
    }
}
