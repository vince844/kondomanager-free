// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I conti del calendario dell'agenda (Coda 1055): i periodi, gli eventi come li vuole la libreria, e le date nuove di un evento trascinato o allungato.
 *
 * Le ore dell'agenda sono salvate «come si leggono»: qui si lavora su testi `aaaa-mm-gg` e `aaaa-mm-ggThh:mm`, senza passare dal fuso del browser.
 */
import { giornoInFrase, piuMinuti, titoloDelGiorno } from '@/lib/eventi/agenda';
import { piuGiorni } from '@/lib/giorno';
import type { RigaAgendaStudio } from '@/types/eventi';

export type ModoCalendario = 'mese' | 'settimana' | 'giorno';

/** Una riga del calendario: quella dell'elenco, più il giorno in cui finisce e se si può trascinare. */
export interface RigaDelCalendario extends RigaAgendaStudio {
    giorno_fine: string;
    puo: RigaAgendaStudio['puo'] & { spostare: boolean };
}

/** Un inizio e una fine `aaaa-mm-ggThh:mm`, come li riceve il server. */
export interface Momento {
    inizio: string;
    fine: string;
}

/** Dal primo all'ultimo giorno, compresi. */
export interface Periodo {
    da: string;
    a: string;
}

const MESI = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
const MINUTI_DI_UN_GIORNO = 24 * 60;

const istante = (giornoOMomento: string): number => Date.parse(`${giornoOMomento.length > 10 ? giornoOMomento.slice(0, 16) : `${giornoOMomento}T00:00`}:00Z`);
const minutiFra = (da: string, a: string): number => Math.round((istante(a) - istante(da)) / 60_000);
const giorniFra = (da: string, a: string): number => Math.round((istante(a.slice(0, 10)) - istante(da.slice(0, 10))) / 86_400_000);

/** 0 è lunedì, 6 è domenica. */
export function postoNellaSettimana(giorno: string): number {
    return (new Date(istante(giorno)).getUTCDay() + 6) % 7;
}

export const lunediDi = (giorno: string): string => piuGiorni(giorno, -postoNellaSettimana(giorno));

const meseDi = (giorno: string): string => giorno.slice(0, 7);

// ── I periodi ────────────────────────────────────────────────────────────────────────────────────────────────────────

/** Il giorno da chiedere andando avanti o indietro di un periodo. Nel mese di oggi si torna su oggi, negli altri sul primo. */
export function giornoVicino(modo: ModoCalendario, giorno: string, verso: 1 | -1, oggi: string): string {
    if (modo !== 'mese') return piuGiorni(giorno, modo === 'settimana' ? 7 * verso : verso);
    const primo = verso === 1 ? piuGiorni(`${meseDi(giorno)}-01`, 31) : piuGiorni(`${meseDi(giorno)}-01`, -1);
    return meseDi(primo) === meseDi(oggi) ? oggi : `${meseDi(primo)}-01`;
}

/** Se il periodo che si guarda contiene oggi: «Oggi» non ha niente da fare. */
export function eIlPeriodoDiOggi(modo: ModoCalendario, giorno: string, oggi: string): boolean {
    if (modo === 'mese') return meseDi(giorno) === meseDi(oggi);
    return modo === 'settimana' ? lunediDi(giorno) === lunediDi(oggi) : giorno === oggi;
}

/** «Gennaio 2027», «11 – 17 gennaio 2027», «28 dicembre 2026 – 3 gennaio 2027», «Mercoledì 13 gennaio 2027». */
export function titoloDelPeriodo(modo: ModoCalendario, giorno: string): string {
    const parti = (g: string) => ({ anno: g.slice(0, 4), mese: MESI[Number(g.slice(5, 7)) - 1], numero: String(Number(g.slice(8, 10))) });
    const g = parti(giorno);
    if (modo === 'mese') return `${g.mese.charAt(0).toUpperCase()}${g.mese.slice(1)} ${g.anno}`;
    if (modo === 'giorno') {
        const frase = giornoInFrase(giorno);
        return `${frase.charAt(0).toUpperCase()}${frase.slice(1)} ${g.anno}`;
    }
    const da = parti(lunediDi(giorno));
    const a = parti(piuGiorni(lunediDi(giorno), 6));
    if (da.anno !== a.anno) return `${da.numero} ${da.mese} ${da.anno} – ${a.numero} ${a.mese} ${a.anno}`;
    return da.mese === a.mese ? `${da.numero} – ${a.numero} ${a.mese} ${a.anno}` : `${da.numero} ${da.mese} – ${a.numero} ${a.mese} ${a.anno}`;
}

/** Il primo e l'ultimo giorno che si vedono: nel mese le settimane intere, come la griglia. */
export function estremiDelPeriodo(modo: ModoCalendario, giorno: string): Periodo {
    if (modo === 'giorno') return { da: giorno, a: giorno };
    if (modo === 'settimana') return { da: lunediDi(giorno), a: piuGiorni(lunediDi(giorno), 6) };
    const giorni = giorniDellaGriglia(giorno);
    return { da: giorni[0], a: giorni[giorni.length - 1] };
}

/** Se i giorni che si vedono sono già tutti arrivati: cambiare vista o giorno non chiede niente al server. */
export function eArrivato(arrivati: Periodo | null | undefined, modo: ModoCalendario, giorno: string): boolean {
    if (!arrivati) return false;
    const { da, a } = estremiDelPeriodo(modo, giorno);
    return da >= arrivati.da && a <= arrivati.a;
}

/** I giorni del mese a settimane intere, dal lunedì: la griglia del telefono. */
export function giorniDellaGriglia(giorno: string): string[] {
    const primo = lunediDi(`${meseDi(giorno)}-01`);
    const ultimo = piuGiorni(`${meseDi(piuGiorni(`${meseDi(giorno)}-01`, 31))}-01`, -1);
    const quanti = giorniFra(primo, piuGiorni(lunediDi(ultimo), 6)) + 1;
    return Array.from({ length: quanti }, (_, i) => piuGiorni(primo, i));
}

export const delloStessoMese = (a: string, b: string): boolean => meseDi(a) === meseDi(b);

// ── Gli eventi ───────────────────────────────────────────────────────────────────────────────────────────────────────

/** Inizio e fine di una riga. Senza una fine vera: un'ora, o tutto il giorno se l'evento non ha un'ora. */
export function momentoDellaRiga(riga: RigaDelCalendario): Momento {
    const inizio = `${riga.giorno}T${riga.ora}`;
    const fine = riga.ora_fine ? `${riga.giorno_fine}T${riga.ora_fine}` : '';
    if (fine > inizio) return { inizio, fine };
    return { inizio, fine: riga.ora === '00:00' ? `${riga.giorno}T23:59` : piuMinuti(inizio, 60) };
}

/**
 * Se la riga sta nella fascia «Tutto il giorno»: un evento senza un'ora (mezzanotte, come nell'elenco), o uno che dura un giorno intero o di più, che nella
 * griglia delle ore riempirebbe le colonne da cima a fondo.
 */
export function eDiTuttoIlGiorno(riga: RigaDelCalendario): boolean {
    const { inizio, fine } = momentoDellaRiga(riga);
    return riga.ora === '00:00' || minutiFra(inizio, fine) >= MINUTI_DI_UN_GIORNO;
}

/** L'ultimo giorno in cui la riga si vede. Un evento che finisce di notte, entro le sei, resta nel giorno in cui comincia. */
export function ultimoGiorno(riga: RigaDelCalendario): string {
    const { inizio, fine } = momentoDellaRiga(riga);
    return minutiFra(inizio, fine) < MINUTI_DI_UN_GIORNO && fine.slice(11) <= '06:00' ? riga.giorno : piuMinuti(fine, -1).slice(0, 10);
}

export const occupaIlGiorno = (riga: RigaDelCalendario, giorno: string): boolean => giorno >= riga.giorno && giorno <= ultimoGiorno(riga);

/** Le righe che si vedono. Il server manda il mese intero: nella settimana e nel giorno le altre restano pronte, senza mostrarle. */
export function visibili(righe: RigaDelCalendario[], modo: ModoCalendario, giorno: string): RigaDelCalendario[] {
    const { da, a } = estremiDelPeriodo(modo, giorno);
    return righe.filter((riga) => riga.giorno <= a && ultimoGiorno(riga) >= da);
}

/** Le righe da contare: nel mese la griglia mostra anche i giorni vicini, che non sono di quel mese. */
export function delPeriodo(righe: RigaDelCalendario[], modo: ModoCalendario, giorno: string): RigaDelCalendario[] {
    if (modo !== 'mese') return visibili(righe, modo, giorno);
    return righe.filter((riga) => meseDi(riga.giorno) <= meseDi(giorno) && meseDi(ultimoGiorno(riga)) >= meseDi(giorno));
}

/** «Perdita» trova «PERDÌTA»: maiuscole e accenti non contano, come nella ricerca dell'elenco. */
const senzaAccenti = (testo: string): string => testo.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

/** La ricerca per titolo e le categorie, sulle righe già arrivate. */
export function filtrate(righe: RigaDelCalendario[], ricerca: string, categorie: string[]): RigaDelCalendario[] {
    const cercato = senzaAccenti(ricerca.trim());
    if (cercato === '' && categorie.length === 0) return righe;
    return righe.filter(
        (riga) => (cercato === '' || senzaAccenti(riga.title).includes(cercato)) && (categorie.length === 0 || categorie.includes(String(riga.categoria?.id ?? ''))),
    );
}

export const chiaveDellaRiga = (riga: RigaAgendaStudio): string => `${riga.id}-${riga.giorno}-${riga.ora}`;

/** Le righe che restano eliminando un evento: quella, da quella in poi, o tutta la serie. Le stesse che toglie il server. */
export function dopoEliminazione<R extends RigaAgendaStudio>(righe: R[], tolta: RigaAgendaStudio, modo: 'only_this' | 'this_and_future' | 'all' = 'only_this'): R[] {
    const quando = (riga: RigaAgendaStudio) => `${riga.giorno} ${riga.ora}`;
    return righe.filter((riga) => {
        if (modo === 'only_this' || !tolta.recurrence_id) return chiaveDellaRiga(riga) !== chiaveDellaRiga(tolta);
        return riga.recurrence_id !== tolta.recurrence_id || (modo === 'this_and_future' && quando(riga) < quando(tolta));
    });
}

/** La riga con le date nuove, prima che il server risponda. */
export function rigaSpostata(riga: RigaDelCalendario, { inizio, fine }: Momento): RigaDelCalendario {
    return {
        ...riga,
        giorno: inizio.slice(0, 10),
        ora: inizio.slice(11, 16),
        giorno_fine: fine.slice(0, 10),
        ora_fine: fine.slice(11, 16),
    };
}

/** La riga come la legge la libreria. La fine di un evento di tutto il giorno è il giorno dopo l'ultimo. */
export function perLaGriglia(riga: RigaDelCalendario) {
    const { inizio, fine } = momentoDellaRiga(riga);
    const tutto = eDiTuttoIlGiorno(riga);
    return {
        id: chiaveDellaRiga(riga),
        title: riga.title,
        allDay: tutto,
        start: tutto ? riga.giorno : `${inizio}:00`,
        end: tutto ? piuGiorni(piuMinuti(fine, -1).slice(0, 10), 1) : `${fine}:00`,
        startEditable: riga.puo.spostare,
        durationEditable: riga.puo.spostare,
        extendedProps: { riga },
    };
}

// ── Trascinare e allungare ───────────────────────────────────────────────────────────────────────────────────────────

/** Dove sta un evento nella griglia: `start` e `end` come li scrive la libreria (`aaaa-mm-gg`, o `aaaa-mm-ggThh:mm:ssZ` con un'ora). */
export interface PostoNellaGriglia {
    allDay: boolean;
    start: string;
    end?: string;
}

/**
 * Le date nuove di un evento trascinato.
 * - Da un giorno a un altro tiene le sue ore e la sua durata.
 * - Portato nella fascia «Tutto il giorno» non ha più un'ora.
 * - Tolto da lì e messo su un'ora dura un'ora, o quanto durava se un'ora l'aveva.
 */
export function doveSiSposta(riga: RigaDelCalendario, prima: PostoNellaGriglia, dopo: PostoNellaGriglia): Momento {
    const { inizio, fine } = momentoDellaRiga(riga);

    if (dopo.allDay && prima.allDay) {
        const giorni = giorniFra(prima.start, dopo.start);
        return { inizio: `${piuGiorni(inizio, giorni)}T${inizio.slice(11)}`, fine: `${piuGiorni(fine, giorni)}T${fine.slice(11)}` };
    }
    if (dopo.allDay) {
        const giorno = dopo.start.slice(0, 10);
        return { inizio: `${giorno}T00:00`, fine: `${giorno}T23:59` };
    }

    const nuovo = dopo.start.slice(0, 16);
    const durata = prima.allDay && riga.ora === '00:00' ? 60 : minutiFra(inizio, fine);
    return { inizio: nuovo, fine: piuMinuti(nuovo, durata) };
}

/** Le date di un evento allungato o accorciato dal bordo: l'inizio resta. */
export function doveFinisce(riga: RigaDelCalendario, dopo: PostoNellaGriglia): Momento {
    const { inizio, fine } = momentoDellaRiga(riga);
    if (!dopo.allDay) return { inizio: dopo.start.slice(0, 16), fine: dopo.end ? dopo.end.slice(0, 16) : piuMinuti(dopo.start.slice(0, 16), 60) };
    const ultimo = piuGiorni(dopo.end ?? piuGiorni(dopo.start, 1), -1);
    const conLaSuaOra = `${ultimo}T${riga.ora === '00:00' ? '23:59' : fine.slice(11)}`;
    return { inizio, fine: conLaSuaOra > inizio ? conLaSuaOra : `${ultimo}T23:59` };
}

/**
 * Il momento di un evento nuovo, da un clic o da una selezione. Un clic su un giorno del mese propone le nove, su un'ora un'ora intera; più giorni scelti
 * insieme, o la fascia «Tutto il giorno», un evento senza ora.
 */
export function momentoNuovo(posto: PostoNellaGriglia, modo: ModoCalendario): Momento {
    if (posto.allDay) {
        const primo = posto.start.slice(0, 10);
        const ultimo = posto.end ? piuGiorni(posto.end, -1) : primo;
        return modo === 'mese' && ultimo === primo ? { inizio: `${primo}T09:00`, fine: `${primo}T10:00` } : { inizio: `${primo}T00:00`, fine: `${ultimo}T23:59` };
    }
    const inizio = posto.start.slice(0, 16);
    return { inizio, fine: posto.end ? posto.end.slice(0, 16) : piuMinuti(inizio, 60) };
}

/** Quando, in una riga: «Giovedì 14 gennaio, 15:00 – 16:30», «…, tutto il giorno», «Da lunedì 4 gennaio a venerdì 8 gennaio». */
export function quandoInFrase({ inizio, fine }: Momento, oggi: string): string {
    const [giorno, ora] = [inizio.slice(0, 10), inizio.slice(11, 16)];
    const [ultimo, oraFine] = [fine.slice(0, 10), fine.slice(11, 16)];
    const intero = ora === '00:00' && (oraFine === '23:59' || oraFine === '00:00');
    if (ultimo === giorno) return `${titoloDelGiorno(giorno, oggi)}, ${intero ? 'tutto il giorno' : `${ora} – ${oraFine}`}`;
    if (!intero && minutiFra(inizio, fine) < MINUTI_DI_UN_GIORNO) return `${titoloDelGiorno(giorno, oggi)}, ${ora} – ${oraFine} del giorno dopo`;
    const minuscolo = (testo: string) => testo.charAt(0).toLowerCase() + testo.slice(1);
    const da = minuscolo(titoloDelGiorno(giorno, oggi));
    const a = minuscolo(titoloDelGiorno(ultimo, oggi));
    return intero ? `Da ${da} a ${a}` : `Da ${da}, ${ora}, a ${a}, ${oraFine}`;
}

/**
 * Quando, per la finestra di un evento: le stesse parole del calendario, ma un evento senza una fine dice solo l'ora d'inizio. La durata viene dalla
 * differenza fra i due momenti del server, così il fuso di chi guarda non c'entra.
 */
export function quandoDellEvento(
    evento: { giorno: string; ora: string; start_time?: string | null; end_time?: string | null },
    oggi: string,
): string {
    const inizio = `${evento.giorno}T${evento.ora}`;
    const minuti = evento.start_time && evento.end_time ? Math.round((Date.parse(evento.end_time) - Date.parse(evento.start_time)) / 60000) : 0;
    if (minuti > 0) return quandoInFrase({ inizio, fine: piuMinuti(inizio, minuti) }, oggi);
    const giorno = titoloDelGiorno(evento.giorno, oggi);
    return evento.ora === '00:00' ? `${giorno}, tutto il giorno` : `${giorno} alle ${evento.ora}`;
}
