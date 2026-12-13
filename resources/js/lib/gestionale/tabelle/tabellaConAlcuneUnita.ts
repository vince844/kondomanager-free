// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Una tabella con alcune unità» (Coda 1016, decisioni 1275 e 1276): le regole della finestra, in un posto solo.
 *
 * **I valori li calcola il server** (`App\Services\Gestionale\Tabelle\TabellaConAlcuneUnita`): questa è la stessa regola, per l'anteprima «Quanto paga
 * ognuno» prima di salvare. Le due si provano sugli stessi casi (`tests/Fixtures/tabella_con_alcune_unita_casi.json`, letto da questo test e dalla prova PHP).
 *
 * Tutto in interi, in unità di 10^-5 (la colonna `quote_tabella.valore` è `decimal(12,5)`): niente virgola mobile fra il valore letto e quello scritto.
 * I prodotti sono in `BigInt`: 1000 millesimi a cinque decimali per 1000 a cinque decimali superano i 2^53 dei numeri.
 *
 * «Riporta a 1000» e l'anteprima in euro usano lo stesso metodo del motore di riparto (`MoneyHelper::ripartisciPerQuote`): la parte intera di ognuno,
 * poi il resto va uno per uno a chi ha il resto più grande, a pari resto al primo dell'elenco. Il totale torna sempre.
 *
 * **L'anteprima divide per unità, il motore anche per titolare.** Con un titolare solo per unità le cifre sono le stesse; se una unità ha due titolari il
 * motore divide la sua parte fra le due persone e il centesimo che avanza può andare a un'altra unità: la differenza è di un centesimo, e il totale torna
 * lo stesso (caso `due_titolari` della fixture).
 */

import { euroToCents } from '@/lib/gestionale/money';

export type ModoDeiValori = 'millesimi' | 'uguali';

export interface UnitaDellaFinestra {
    id: number;
    nome: string;
    palazzina: { id: number; nome: string } | null;
    scala: { id: number; nome: string } | null;
    proprietari: string[];
}

export interface TabellaDellaFinestra {
    id: number;
    nome: string;
    decimali: number;
    /** id unità => valore come testo col punto («12.50»); le unità senza valore non ci sono. */
    valori: Record<string, string>;
}

const SCALA = 100000;
const SCALA_BIG = 100000n;

/** Un valore scritto («12.50», «12,5», «») in unità di 10^-5; 0 se non si legge. Come `intero()` del server. */
export function aInteri(testo: string | number | null | undefined): number {
    const n = Number(String(testo ?? '').trim().replace(',', '.'));

    return Number.isFinite(n) ? Math.round(n * SCALA) : 0;
}

/** Un valore in unità di 10^-5 come testo col punto, con almeno `decimali` decimali e senza zeri di coda oltre quelli. Come `testo()` del server. */
export function inTesto(intero: number, decimali: number): string {
    const intera = Math.floor(intero / SCALA);
    let frazione = String(intero % SCALA).padStart(5, '0').replace(/0+$/, '');
    if (frazione.length < decimali) frazione = frazione.padEnd(decimali, '0');

    return frazione === '' ? String(intera) : `${intera}.${frazione}`;
}

/**
 * «Riporta a 1000»: i valori in proporzione, il totale di 1000 esatti ai decimali dati. Le caselle che non hanno un valore positivo restano come sono. Con
 * il totale a zero non c'è niente da riportare: i valori tornano uguali.
 */
export function riportaA1000(valori: string[], decimali: number): string[] {
    const interi = valori.map(aInteri);
    const totale = interi.reduce((s, v) => s + Math.max(v, 0), 0);
    if (totale <= 0) return [...valori];

    const bersaglio = 1000n * 10n ** BigInt(decimali);
    const parti: bigint[] = [];
    const resti: bigint[] = [];
    interi.forEach((v) => {
        const prodotto = BigInt(Math.max(v, 0)) * bersaglio;
        parti.push(prodotto / BigInt(totale));
        resti.push(prodotto % BigInt(totale));
    });

    let avanzo = bersaglio - parti.reduce((s, p) => s + p, 0n);
    // I resti dal più grande; a pari resto vince chi viene prima nell'elenco.
    const ordine = interi.map((_, i) => i).sort((a, b) => (resti[a] === resti[b] ? a - b : resti[a] > resti[b] ? -1 : 1));
    for (const i of ordine) {
        if (avanzo <= 0n) break;
        if (interi[i] > 0) {
            parti[i] += 1n;
            avanzo -= 1n;
        }
    }

    const perCinque = 10 ** (5 - decimali);

    return valori.map((v, i) => (interi[i] > 0 ? inTesto(Number(parti[i]) * perCinque, decimali) : v));
}

/** Se «Riporta a 1000» si può fare sui valori dati, e se no perché (è il suggerimento del pulsante spento). */
export function puoRiportare(valori: string[]): { si: true } | { si: false; perche: string } {
    const totale = valori.map(aInteri).reduce((s, v) => s + Math.max(v, 0), 0);
    if (totale <= 0) return { si: false, perche: 'Il totale è zero: non c\'è niente da riportare a 1000.' };
    if (totale === 1000 * SCALA) return { si: false, perche: 'Il totale è già 1000.' };

    return { si: true };
}

/** I decimali della tabella nuova: quelli della tabella di partenza (2 se non c'è); con «Riporta a 1000» almeno due. Come `decimaliDellaTabellaNuova()` del server. */
export function decimaliDellaTabellaNuova(partenza: TabellaDellaFinestra | null, riporta: boolean): number {
    const decimali = Math.max(0, Math.min(5, partenza?.decimali ?? 2));

    return riporta ? Math.max(2, decimali) : decimali;
}

/**
 * I valori di ogni unità scelta, le unità che non ne hanno (assenti o a zero nella tabella di partenza) e quelle che «Riporta a 1000» porterebbe a zero,
 * come fa il server. `unita` è nell'ordine in cui la tabella le scrive.
 */
export function valoriDelleUnita(unita: number[], modo: ModoDeiValori, riporta: boolean, partenza: TabellaDellaFinestra | null):
    { valori: Record<number, string>; senzaValore: number[]; azzerate: number[]; decimali: number } {
    const decimali = decimaliDellaTabellaNuova(partenza, riporta);
    const senzaValore: number[] = [];
    const interi = unita.map((id) => {
        if (modo === 'uguali') return SCALA;
        const v = aInteri(partenza?.valori[String(id)]);
        if (v <= 0) {
            senzaValore.push(id);

            return 0;
        }

        return v;
    });

    const testi = interi.map((v) => inTesto(v, decimali));
    const finali = riporta ? riportaA1000(testi, decimali) : testi;
    const azzerate = riporta ? unita.filter((_, i) => interi[i] > 0 && aInteri(finali[i]) <= 0) : [];
    const valori: Record<number, string> = {};
    unita.forEach((id, i) => { valori[id] = finali[i]; });

    return { valori, senzaValore, azzerate, decimali };
}

/** Le posizioni dei valori maggiori di zero che «Riporta a 1000» porterebbe a zero (una cantina da 3 su 10.000, a due decimali). */
export function azzeratiDalRiporto(prima: string[], dopo: string[]): number[] {
    return prima.map((v, i) => (aInteri(v) > 0 && aInteri(dopo[i]) <= 0 ? i : -1)).filter((i) => i >= 0);
}

/** Quanto paga ognuno dei centesimi dati, in proporzione ai valori: i resti maggiori. Senza valori positivi, parti uguali (come `ripartisciPerQuote`). */
export function ripartisciInCentesimi(centesimi: number, valori: string[]): number[] {
    if (valori.length === 0) return [];
    let pesi = valori.map((v) => BigInt(Math.max(aInteri(v), 0)));
    let somma = pesi.reduce((s, p) => s + p, 0n);
    if (somma <= 0n) {
        pesi = valori.map(() => 1n);
        somma = BigInt(valori.length);
    }

    const totale = BigInt(Math.abs(centesimi));
    const parti = pesi.map((p) => (totale * p) / somma);
    const resti = pesi.map((p) => (totale * p) % somma);
    let avanzo = totale - parti.reduce((s, p) => s + p, 0n);
    const ordine = valori.map((_, i) => i).sort((a, b) => (resti[a] === resti[b] ? a - b : resti[a] > resti[b] ? -1 : 1));
    for (const i of ordine) {
        if (avanzo <= 0n) break;
        parti[i] += 1n;
        avanzo -= 1n;
    }
    const segno = centesimi < 0 ? -1 : 1;

    return parti.map((p) => segno * Number(p));
}

/** Le quote percentuali di ognuno, con due decimali («41,67 %»): solo per leggere, il calcolo è in centesimi. */
export function percentuali(valori: string[]): string[] {
    const interi = valori.map((v) => Math.max(aInteri(v), 0));
    const somma = interi.reduce((s, v) => s + v, 0);

    return interi.map((v) => `${((somma > 0 ? (v / somma) : (valori.length > 0 ? 1 / valori.length : 0)) * 100).toFixed(2).replace('.', ',')} %`);
}

/** «€ 1.250,00»: il punto delle migliaia anche con quattro cifre. */
export function euro(centesimi: number): string {
    const negativo = centesimi < 0;
    const c = Math.abs(centesimi);
    const interi = String(Math.floor(c / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `${negativo ? '-' : ''}€ ${interi},${String(c % 100).padStart(2, '0')}`;
}

/** I valori di una griglia di millesimi, sommati («333.34 + 333.33 + 333.33»): in testo, con i decimali dati. */
export function sommaInTesto(valori: string[], decimali: number): string {
    return inTesto(valori.reduce((s, v) => s + Math.max(aInteri(v), 0), 0), decimali);
}

// ─── Le unità, a gruppi ──────────────────────────────────────────────────────────────────────────────────────

export interface GruppoDiUnita { chiave: string; titolo: string; unita: UnitaDellaFinestra[] }

/** Le unità raggruppate per palazzina e scala, nell'ordine in cui arrivano; «Senza scala» per chi non ne ha. */
export function gruppiDelleUnita(unita: UnitaDellaFinestra[]): GruppoDiUnita[] {
    const gruppi = new Map<string, GruppoDiUnita>();
    for (const u of unita) {
        const chiave = `${u.palazzina?.id ?? 0}:${u.scala?.id ?? 0}`;
        if (!gruppi.has(chiave)) {
            let titolo = 'Senza scala';
            if (u.palazzina && u.scala) titolo = `Palazzina ${nomeSenzaPrefisso(u.palazzina.nome, 'Palazzina')} · Scala ${nomeSenzaPrefisso(u.scala.nome, 'Scala')}`;
            else if (u.scala) titolo = `Scala ${nomeSenzaPrefisso(u.scala.nome, 'Scala')}`;
            else if (u.palazzina) titolo = `Palazzina ${nomeSenzaPrefisso(u.palazzina.nome, 'Palazzina')}, senza scala`;
            gruppi.set(chiave, { chiave, titolo, unita: [] });
        }
        gruppi.get(chiave)!.unita.push(u);
    }

    return [...gruppi.values()];
}

/** «Scala A» e «A» dicono la stessa cosa: il nome senza la parola davanti, se c'è già. */
function nomeSenzaPrefisso(nome: string, parola: string): string {
    return nome.trim().replace(new RegExp(`^${parola}\\s+`, 'i'), '');
}

export interface Scorciatoia { chiave: string; etichetta: string; unita: number[] }

/**
 * «Tutte», «Palazzina …», «Scala …» e «Nessuna»: le scorciatoie che spuntano un gruppo. Quelle senza unità non si mostrano. Se due scale hanno lo stesso
 * nome in due palazzine, l'etichetta dice di quale.
 */
export function scorciatoie(unita: UnitaDellaFinestra[]): Scorciatoia[] {
    if (unita.length === 0) return [];
    const risultato: Scorciatoia[] = [{ chiave: 'tutte', etichetta: 'Tutte', unita: unita.map((u) => u.id) }];

    const palazzine = new Map<number, { nome: string; unita: number[] }>();
    const scale = new Map<number, { nome: string; palazzina: string | null; unita: number[] }>();
    for (const u of unita) {
        if (u.palazzina) {
            const p = palazzine.get(u.palazzina.id) ?? { nome: u.palazzina.nome, unita: [] };
            p.unita.push(u.id);
            palazzine.set(u.palazzina.id, p);
        }
        if (u.scala) {
            const s = scale.get(u.scala.id) ?? { nome: u.scala.nome, palazzina: u.palazzina?.nome ?? null, unita: [] };
            s.unita.push(u.id);
            scale.set(u.scala.id, s);
        }
    }

    for (const [id, p] of palazzine) risultato.push({ chiave: `palazzina-${id}`, etichetta: `Palazzina ${nomeSenzaPrefisso(p.nome, 'Palazzina')}`, unita: p.unita });
    const nomiDelleScale = [...scale.values()].map((s) => nomeSenzaPrefisso(s.nome, 'Scala').toLowerCase());
    for (const [id, s] of scale) {
        const nome = nomeSenzaPrefisso(s.nome, 'Scala');
        const doppia = nomiDelleScale.filter((n) => n === nome.toLowerCase()).length > 1;
        const dove = doppia && s.palazzina ? ` (palazzina ${nomeSenzaPrefisso(s.palazzina, 'Palazzina')})` : '';
        risultato.push({ chiave: `scala-${id}`, etichetta: `Scala ${nome}${dove}`, unita: s.unita });
    }
    risultato.push({ chiave: 'nessuna', etichetta: 'Nessuna', unita: [] });

    return risultato;
}

// ─── Il nome proposto ────────────────────────────────────────────────────────────────────────────────────────

/** Oltre queste unità il nome elenca solo quante sono. */
export const UNITA_NEL_NOME = 6;

/** «A, B e C». */
export function elenco(voci: string[]): string {
    if (voci.length <= 1) return voci.join('');

    return `${voci.slice(0, -1).join(', ')} e ${voci[voci.length - 1]}`;
}

/**
 * Il nome che la finestra propone dalle unità scelte: «Box A e C», «Scala A», «Interno 1, 2 e 5». Una scala o una palazzina intera prende il suo nome; le
 * unità con la stessa parola davanti la dicono una volta sola; con tante unità il nome è breve («Box (12 unità)»). Vuoto se non c'è nessuna unità.
 * `tutte` serve per capire se la scelta è una scala o una palazzina intera.
 */
export function nomeProposto(scelte: UnitaDellaFinestra[], tutte: UnitaDellaFinestra[]): string {
    if (scelte.length === 0) return '';
    const idScelti = new Set(scelte.map((u) => u.id));
    const uguale = (ids: number[]) => ids.length === idScelti.size && ids.every((id) => idScelti.has(id));

    // Una scala o una palazzina intera, o il condominio intero (solo se ha più unità di una).
    if (tutte.length > 1 && uguale(tutte.map((u) => u.id))) return 'Tutte le unità';
    const scaleScelte = new Set(scelte.map((u) => u.scala?.id ?? 0));
    if (scaleScelte.size === 1 && !scaleScelte.has(0)) {
        const scala = scelte[0].scala!;
        if (uguale(tutte.filter((u) => u.scala?.id === scala.id).map((u) => u.id))) return `Scala ${nomeSenzaPrefisso(scala.nome, 'Scala')}`;
    }
    const palazzineScelte = new Set(scelte.map((u) => u.palazzina?.id ?? 0));
    if (palazzineScelte.size === 1 && !palazzineScelte.has(0)) {
        const palazzina = scelte[0].palazzina!;
        if (uguale(tutte.filter((u) => u.palazzina?.id === palazzina.id).map((u) => u.id))) return `Palazzina ${nomeSenzaPrefisso(palazzina.nome, 'Palazzina')}`;
    }

    const nomi = scelte.map((u) => u.nome.trim());
    const parole = nomi.map((n) => n.split(/\s+/));
    let comuni = 0;
    if (nomi.length > 1) {
        while (parole.every((p) => p.length > comuni + 1 && p[comuni].toLowerCase() === parole[0][comuni].toLowerCase())) comuni++;
    }
    const prefisso = comuni > 0 ? parole[0].slice(0, comuni).join(' ') : '';

    if (nomi.length > UNITA_NEL_NOME) return prefisso !== '' ? `${prefisso} (${nomi.length} unità)` : `Tabella di ${nomi.length} unità`;
    if (prefisso === '') return elenco(nomi);

    return `${prefisso} ${elenco(parole.map((p) => p.slice(comuni).join(' ')))}`;
}

/** Il nome proposto, se una tabella del condominio lo porta già: «Scala 1 (2)», «Scala 1 (3)». Due nomi uguali nel menu della voce non si distinguono. */
export function nomeLibero(nome: string, usati: string[]): string {
    const presi = new Set(usati.map((n) => n.trim().toLowerCase()));
    if (nome === '' || !presi.has(nome.toLowerCase())) return nome;
    let n = 2;
    while (presi.has(`${nome} (${n})`.toLowerCase())) n++;

    return `${nome} (${n})`;
}

/** La frase per le unità senza millesimi nella tabella di partenza: la stessa parola per parola del server (`fraseSenzaMillesimi`). */
export function fraseSenzaMillesimi(nomi: string[], tabella: string): string {
    if (nomi.length === 1) return `${nomi[0]} non ha millesimi in «${tabella}»: toglila dalla scelta o scegli «In parti uguali».`;

    return `${elenco(nomi)} non hanno millesimi in «${tabella}»: toglile dalla scelta o scegli «In parti uguali».`;
}

/** La frase per le unità che «Riporta a 1000» porterebbe a zero: la stessa parola per parola del server (`fraseRiportaAZero`). */
export function fraseRiportaAZero(nomi: string[]): string {
    if (nomi.length === 1) return `Con «Riporta a 1000» ${nomi[0]} andrebbe a 0 e non pagherebbe niente: togli «Riporta a 1000» o toglila dalla scelta.`;

    return `Con «Riporta a 1000» ${elenco(nomi)} andrebbero a 0 e non pagherebbero niente: togli «Riporta a 1000» o toglile dalla scelta.`;
}

/** La stessa cosa nella griglia dei millesimi, dove non c'è nessuna scelta da togliere: la strada è dare più decimali alla tabella o lasciare i valori. */
export function fraseRiportaAZeroInGriglia(nomi: string[]): string {
    if (nomi.length === 1) return `Con «Riporta a 1000» ${nomi[0]} andrebbe a 0 e non pagherebbe niente: aumenta i decimali della tabella o lascia i valori come sono.`;

    return `Con «Riporta a 1000» ${elenco(nomi)} andrebbero a 0 e non pagherebbero niente: aumenta i decimali della tabella o lascia i valori come sono.`;
}

/** I centesimi di un importo scritto all'italiana («1.250,00», «300,00»), come lo tiene il modulo della voce; 0 se vuoto o non si legge. Il confine d'ingresso è questo. */
export function centesimiDaTesto(testo: string | number | null | undefined): number {
    const grezzo = String(testo ?? '').trim();
    if (grezzo === '') return 0;
    const n = grezzo.includes(',') ? Number(grezzo.replace(/\./g, '').replace(',', '.')) : Number(grezzo);

    return Number.isFinite(n) && n > 0 ? euroToCents(n) : 0;
}
