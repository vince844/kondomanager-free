// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
/**
 * Le email ferme da più di 3 giorni, fuori dalla finestra: i gruppi dell'elenco, che cosa dice una riga, il riepilogo fisso in fondo, che cosa si manda al
 * server con «Manda le spuntate» e «Non mandare», e le frasi delle schermate del registro degli invii («Ferma dal 30/11: decidi nell'Action inbox»).
 *
 * L'elenco arriva dal server (`EmailFermeController@index`): una riga per messaggio (ricevute, lettere, fogli, assemblee, inviti) o per argomento (gli avvisi
 * del portale), con chi può decidere. Qui non si decide niente: si scrive.
 */

export interface RigaFerma {
    chiave: string;
    ids: number[];
    famiglia: string;
    argomento: string;
    destinatari: number;
    a_chi_la_vede_oggi: boolean;
    condominio: { id: number; nome: string } | null;
    accodata_il: string | null;
    ferma_dal: string | null;
    righe_registro: number[];
    esiste: boolean;
    puo_decidere: boolean;
    si_puo_mandare: boolean;
    chi_decide: string | null;
    nota: string | null;
    /** Perché la riga non parte anche se chi guarda decide (il portale dei condòmini spento): la riga non ha la casella. */
    non_parte?: string | null;
    /** L'importo in centesimi di ricevute, lettere e avvisi di compensazione (dal server); null se il messaggio non ne porta. */
    importo?: number | null;
}
export interface ElencoFerme { righe: RigaFerma[]; puo_decidere: boolean; totale: number }
/** Una riga del registro degli invii ferma, dal server: il giorno (`Y-m-d`) e l'Action inbox che apre la finestra. */
export interface FermaNelRegistro { dal: string | null; url: string }
/** Il conto delle ferme di una schermata del registro, dal server. */
export interface FermeNelRegistro extends FermaNelRegistro { quante: number }
/** Quale elenco chiedere: quello di un condominio, o quello delle email senza condominio. */
export interface RichiestaFerme { condominio: number | null }

export const DESCRIZIONE = 'Non sono partite perché il programma era chiuso. Scegli quali mandare adesso.';
export const AVVISA_L_AMMINISTRATORE = 'Su queste email decide un altro: avvisa l\'amministratore dello studio.';
export const NESSUNA = 'Nessuna email ferma.';
export const NON_C_E_PIU = 'Non c\'è più: non parte';
export const RICONTROLLA = 'Si ricontrollano cifre e termine';
/** Il collegamento delle schermate del registro. */
export const DECIDI = 'decidi nell\'Action inbox';
/**
 * Ciò che si dice di un'email in coda da più di un'ora e non ancora ferma. Con `subito` (la coda `sync`) le email partono mentre la pagina aspetta:
 * una rimasta in coda vuol dire che la pagina si è interrotta, nessun lavoro la manderà e non si fermerà da sola. Altrimenti chi gestisce il
 * programma guarda la dashboard, e dopo 3 giorni si fermano.
 */
export function inCodaDaUnOra(subito: boolean): string {
    return subito
        ? 'Questa installazione manda le email mentre la pagina aspetta: un invio rimasto in coda vuol dire che la pagina si è interrotta a metà. '
            + 'Non parte da solo: se serve, mandalo di nuovo.'
        : 'Di solito vuol dire che il pianificatore non gira: la dashboard lo dice, con che cosa fare. Dopo 3 giorni non partono più da sole: '
            + 'si fermano e decidi tu nell\'Action inbox.';
}

const FUSO = 'Europe/Rome';

/** «30/11»: il giorno a Roma di un istante del server, o di un giorno `Y-m-d`. */
export function giornoBreve(istante: string | null | undefined): string {
    if (!istante) return '';
    if (/^\d{4}-\d{2}-\d{2}$/.test(istante)) return `${istante.slice(8, 10)}/${istante.slice(5, 7)}`;
    const d = new Date(istante);
    if (Number.isNaN(d.getTime())) return '';

    return new Intl.DateTimeFormat('it-IT', { day: '2-digit', month: '2-digit', timeZone: FUSO }).format(d);
}

/** «Email ferme dal 30/11»: dal giorno della più vecchia. */
export function titoloDellaFinestra(righe: readonly RigaFerma[]): string {
    const prima = righe.map((r) => r.accodata_il).filter((d): d is string => !!d).sort()[0] ?? null;
    if (!prima) return 'Email ferme';

    return `${righe.length === 1 && righe[0].ids.length === 1 ? 'Email ferma' : 'Email ferme'} dal ${giornoBreve(prima)}`;
}

/** I gruppi dell'elenco, in quest'ordine; la prima parola della riga dice di quale è. */
const GRUPPI: ReadonlyArray<{ titolo: string; prima?: string; portale?: boolean }> = [
    { titolo: 'Ricevute degli incassi', prima: 'Ricevuta' },
    { titolo: 'Lettere', prima: 'Lettera' },
    { titolo: 'Fogli di conguaglio', prima: 'Foglio di conguaglio' },
    { titolo: 'Avvisi di compensazione', prima: 'Avviso di compensazione' },
    { titolo: 'Assemblee', prima: 'Promemoria' },
    { titolo: 'Inviti', prima: 'Invito' },
    { titolo: 'Avvisi del portale', portale: true },
    { titolo: 'Altre email' },
];
const FAMIGLIE_DEL_PORTALE = ['portale', 'comunicazioni', 'documenti', 'segnalazioni', 'commenti', 'allegati'];
export const eDelPortale = (r: Pick<RigaFerma, 'famiglia'>): boolean => FAMIGLIE_DEL_PORTALE.includes(r.famiglia);

export function titoloDelGruppo(r: Pick<RigaFerma, 'famiglia' | 'argomento'>): string {
    if (eDelPortale(r)) return 'Avvisi del portale';
    const g = GRUPPI.find((x) => x.prima && r.argomento.startsWith(x.prima));

    return g?.titolo ?? 'Altre email';
}

/** Le righe nei loro gruppi, nell'ordine dei gruppi; dentro un gruppo, come arrivano (dalla più vecchia). */
export function gruppiDellElenco(righe: readonly RigaFerma[]): Array<{ titolo: string; righe: RigaFerma[] }> {
    return GRUPPI.map((g) => ({ titolo: g.titolo, righe: righe.filter((r) => titoloDelGruppo(r) === g.titolo) })).filter((g) => g.righe.length > 0);
}

/** La riga in due: «Ricevuta n. 14» e «Rossi Mario» (dal server: «Ricevuta n. 14 — Rossi Mario»). */
export function partiDellaRiga(r: Pick<RigaFerma, 'argomento'>): { titolo: string; persona: string | null } {
    const senza = r.argomento.replace(` — ${NON_C_E_PIU}`, '');
    const i = senza.indexOf(' — ');

    return i < 0 ? { titolo: senza, persona: null } : { titolo: senza.slice(0, i), persona: senza.slice(i + 3) };
}

const persone = (n: number) => (n === 1 ? '1 persona' : `${n} persone`);

/** Sotto il titolo: chi la riceve e da quando aspetta. Per un avviso del portale, a quante persone (contate adesso, se è ancora da dividere). */
export function sottoDellaRiga(r: RigaFerma): string {
    const parti: string[] = [];
    if (eDelPortale(r)) {
        if (r.esiste) parti.push(r.a_chi_la_vede_oggi ? `A chi la vede oggi: ${persone(r.destinatari)}` : persone(r.destinatari));
    } else {
        const p = partiDellaRiga(r).persona;
        if (p) parti.push(p);
    }
    if (r.accodata_il) parti.push(`dal ${giornoBreve(r.accodata_il)}`);

    return parti.join(' · ');
}

/** Le email che partono con una riga spuntata: una per messaggio, o le persone dell'avviso del portale. */
const emailDi = (r: RigaFerma) => Math.max(1, r.destinatari || 0);

/** Le righe che chi guarda decide (con o senza casella: quella che non c'è più se ne va con «Non mandare»). */
export const decidibili = (righe: readonly RigaFerma[]) => righe.filter((r) => r.puo_decidere);

/** Le righe spuntate all'apertura: tutte quelle che si possono mandare. */
export const spuntateDiSerie = (righe: readonly RigaFerma[]): string[] => righe.filter((r) => r.si_puo_mandare).map((r) => r.chiave);

/**
 * Che cosa si manda al server con «Manda le spuntate»: `ids` le spuntate, `non_mandare` le altre che chi guarda decide (le non spuntate e quelle che non ci
 * sono più). Le righe di un altro restano dove sono.
 */
export function corpoDiManda(righe: readonly RigaFerma[], spuntate: readonly string[]): { ids: number[]; non_mandare: number[] } {
    const mie = decidibili(righe);
    const si = mie.filter((r) => r.si_puo_mandare && spuntate.includes(r.chiave));

    return { ids: si.flatMap((r) => r.ids), non_mandare: mie.filter((r) => !si.includes(r)).flatMap((r) => r.ids) };
}

/** «Non mandare»: tutte quelle che chi guarda decide. */
export const corpoDiNonMandare = (righe: readonly RigaFerma[]): { ids: number[] } => ({ ids: decidibili(righe).flatMap((r) => r.ids) });

/**
 * Il riepilogo fisso in fondo: «Partono 4 email a 4 persone.», e quante non partono. Le persone: i nomi diversi delle email del gestionale, più quelle degli
 * avvisi del portale.
 */
export function riepilogo(righe: readonly RigaFerma[], spuntate: readonly string[]): string {
    const { ids, non_mandare } = corpoDiManda(righe, spuntate);
    const si = righe.filter((r) => r.si_puo_mandare && r.puo_decidere && spuntate.includes(r.chiave));
    const fuori = righe.filter((r) => r.puo_decidere && !si.includes(r)).reduce((n, r) => n + emailDi(r), 0);
    const restano = non_mandare.length === 0 ? '' : ` ${fuori === 1 ? 'L\'altra non parte' : `Le altre ${fuori} non partono`}.`;
    if (ids.length === 0) {
        return fuori === 0 ? 'Niente da decidere qui.' : `Nessuna spuntata: con «Non mandare» non parte niente (${fuori === 1 ? '1 email' : `${fuori} email`}).`;
    }
    const email = si.reduce((n, r) => n + emailDi(r), 0);
    const nomi = new Set(si.filter((r) => !eDelPortale(r)).map((r) => partiDellaRiga(r).persona ?? r.chiave));
    const chi = nomi.size + si.filter(eDelPortale).reduce((n, r) => n + emailDi(r), 0);

    return `${email === 1 ? 'Parte 1 email' : `Partono ${email} email`} a ${persone(chi)}.${restano}`;
}

/** Il riepilogo che chiede di confermare «Non mandare». */
export function confermaDiNonMandare(righe: readonly RigaFerma[]): string {
    const n = decidibili(righe).reduce((t, r) => t + emailDi(r), 0);

    return `${n === 1 ? 'L\'email non partirà' : `Nessuna delle ${n} email partirà`}: premi di nuovo per confermare.`;
}

/** Dopo la decisione: «3 email mandate, 1 non mandata.» */
export function esitoDellaDecisione(e: { mandate: number; non_mandate: number }): string {
    const parti = [
        e.mandate > 0 ? (e.mandate === 1 ? '1 email mandata' : `${e.mandate} email mandate`) : null,
        e.non_mandate > 0 ? (e.non_mandate === 1 ? '1 non mandata' : `${e.non_mandate} non mandate`) : null,
    ].filter(Boolean);

    return parti.length ? `Email ferme: ${parti.join(', ')}.` : 'Email ferme: niente da decidere.';
}

/**
 * L'elenco da chiedere per il compito: dal suo indirizzo (`/admin/email-ferme?condominio=5`, o l'Action inbox con `email_ferme=5`), o senza condominio
 * quelle dello studio.
 */
export function richiestaDalCompito(url: string | null | undefined, condominioId?: number | null): RichiestaFerme {
    const domanda = (url ?? '').split('?')[1] ?? '';
    const dallInbox = richiestaDallIndirizzo(domanda);
    if (dallInbox) return dallInbox;
    const m = /(?:^|&)condominio=(\d+)/.exec(domanda);
    if (m) return { condominio: Number(m[1]) };

    return { condominio: condominioId ?? null };
}

/** L'elenco da aprire con la pagina, dall'indirizzo dell'Action inbox (`?email_ferme=5`, o `studio`): null se l'indirizzo non lo chiede. */
export function richiestaDallIndirizzo(cerca: string): RichiestaFerme | null {
    const v = new URLSearchParams(cerca).get('email_ferme');
    if (v === null) return null;
    if (/^\d+$/.test(v)) return { condominio: Number(v) };

    return { condominio: null };
}

/** I parametri dell'elenco: il condominio, o `studio` per quelle senza condominio. */
export const parametriDellElenco = (r: RichiestaFerme): Record<string, number> => (r.condominio !== null ? { condominio: r.condominio } : { studio: 1 });

/** Il messaggio di un errore del server: il suo, se ce l'ha (il 403 dice quante righe decide un altro). */
export function messaggioDellErrore(e: unknown, riserva: string): string {
    const risposta = (e as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } } | null)?.response;
    const primo = risposta?.data?.errors ? Object.values(risposta.data.errors)[0]?.[0] : undefined;

    return primo || risposta?.data?.message || riserva;
}

// ── Le schermate del registro degli invii ─────────────────────────────

/** Sulla riga di un'email ferma: «Ferma dal 30/11». Il collegamento («decidi nell'Action inbox») lo mette la schermata. */
export const testoDellaRigaFerma = (f: FermaNelRegistro): string => (f.dal ? `Ferma dal ${giornoBreve(f.dal)}` : 'Ferma');

/** Il conto di una schermata: «2 ricevute sono ferme dal 30/11». `cosa` al singolare e al plurale, con il genere. */
export function testoDelleFerme(f: FermeNelRegistro, cosa: { uno: string; molti: string; femminile: boolean }): string {
    const dal = f.dal ? ` dal ${giornoBreve(f.dal)}` : '';
    const ferma = cosa.femminile ? 'ferma' : 'fermo';
    const ferme = cosa.femminile ? 'ferme' : 'fermi';

    return f.quante === 1 ? `1 ${cosa.uno} è ${ferma}${dal}` : `${f.quante} ${cosa.molti} sono ${ferme}${dal}`;
}

export const RICEVUTE = { uno: 'ricevuta', molti: 'ricevute', femminile: true };
export const LETTERE = { uno: 'lettera per email', molti: 'lettere per email', femminile: true };
export const FOGLI = { uno: 'foglio per email', molti: 'fogli per email', femminile: false };

/** A destra della riga: l'importo con l'euro prima («€ 1.852,00») per ricevute e lettere; per un avviso del portale le persone, «—» se non c'è più. */
export function cifraDellaRiga(r: Pick<RigaFerma, 'famiglia' | 'esiste' | 'destinatari' | 'importo'>): string {
    if (eDelPortale(r)) return r.esiste ? String(r.destinatari) : '—';
    if (r.importo === null || r.importo === undefined) return '';

    return `€ ${new Intl.NumberFormat('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always' } as Intl.NumberFormatOptions).format(r.importo / 100)}`;
}
