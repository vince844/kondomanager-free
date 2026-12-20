// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La scheda «Pianificatore» della dashboard (decisione 1053): le frasi, la mappa dei giri e l'anello degli esiti dai dati del registro dei giri
 * (`SchedaDelPianificatore`). Il server manda le date in UTC; qui si scrivono nel fuso di chi guarda.
 */

import { daQuanto, quantoFa } from '@/lib/pianificatore/avvisoDelPianificatore';

export type EsitoDelLavoro = 'fatto' | 'recuperato' | 'saltato' | 'fermo' | 'non_riuscito' | 'in_corso';

export interface LavoroDellaScheda {
    nome: string;
    frequenza: 'minuti' | 'giorno' | 'settimana' | 'altro';
    ogni_minuti: number | null;
    ultima: string | null;
    prossima: string | null;
    esito: EsitoDelLavoro | null;
}

export interface DatiSchedaPianificatore {
    stato: {
        vivo: boolean;
        fermo: boolean;
        sorgente: string | null;
        ultimo_battito: string | null;
        ultima_sorgente: string | null;
        pianificatore_interno: boolean;
        arretrato: boolean;
        lavori_in_attesa: number;
        lavoro_piu_vecchio: string | null;
        email_ferme: number;
        email_ferme_dal: string | null;
    };
    adesso: string;
    registro_dal: string | null;
    esiti_dal: string;
    ore: Array<{ ora: string; giri: number }>;
    esiti: { fatti: number; recuperati: number; saltati: number; non_riusciti: number };
    ultimo_non_riuscito: { nome: string; dovuto_il: string; messaggio: string | null } | null;
    recuperi: Array<{ nome: string; dovuto_il: string; partito_il: string }>;
    lavori: LavoroDellaScheda[];
    puo_cambiare: boolean;
    link_automazione: string | null;
    link_registri: string | null;
}

interface NomeDelLavoro {
    nome: string;
    conArticolo: string;
    partito: string;
    recuperato: string;
}

/** I nomi dei lavori per chi lavora nello studio, con l'articolo e l'accordo per le frasi. */
export const NOMI_DEI_LAVORI: Record<string, NomeDelLavoro> = {
    'pubblica-comunicazioni-programmate': {
        nome: 'Comunicazioni programmate',
        conArticolo: 'le comunicazioni programmate',
        partito: 'sono partite',
        recuperato: 'recuperate',
    },
    'sigilla-registro-modifiche': {
        nome: 'Sigillo del registro delle modifiche',
        conArticolo: 'il sigillo del registro delle modifiche',
        partito: 'è partito',
        recuperato: 'recuperato',
    },
    'system-prune': { nome: 'Pulizia dei file temporanei', conArticolo: 'la pulizia dei file temporanei', partito: 'è partita', recuperato: 'recuperata' },
    'conserva-registro-modifiche': {
        nome: 'Conservazione del registro delle modifiche',
        conArticolo: 'la conservazione del registro delle modifiche',
        partito: 'è partita',
        recuperato: 'recuperata',
    },
    'check-updates': { nome: 'Controllo degli aggiornamenti', conArticolo: 'il controllo degli aggiornamenti', partito: 'è partito', recuperato: 'recuperato' },
    'update-cron-ips': {
        nome: 'Indirizzi di Automazione cloud',
        conArticolo: 'gli indirizzi di Automazione cloud',
        partito: 'sono partiti',
        recuperato: 'recuperati',
    },
    'promemoria-convocazioni': {
        nome: 'Promemoria delle convocazioni',
        conArticolo: 'i promemoria delle convocazioni',
        partito: 'sono partiti',
        recuperato: 'recuperati',
    },
    'pulizia-cache-scaduta': {
        nome: 'Pulizia della cache scaduta',
        conArticolo: 'la pulizia della cache scaduta',
        partito: 'è partita',
        recuperato: 'recuperata',
    },
};

const nomeDi = (chiave: string): NomeDelLavoro => NOMI_DEI_LAVORI[chiave] ?? { nome: chiave, conArticolo: chiave, partito: 'è partito', recuperato: 'recuperato' };

const GIORNI = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
const GIORNI_BREVI = ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'];
const ORA_MS = 3_600_000;
const GIORNO_MS = 24 * ORA_MS;

const due = (n: number) => String(n).padStart(2, '0');
const ora = (d: Date) => `${due(d.getHours())}:${due(d.getMinutes())}`;
const giornoMese = (d: Date) => `${due(d.getDate())}/${due(d.getMonth() + 1)}`;
const inizioGiorno = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate());
const maiuscola = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);

/** Quanti giorni di calendario fra `d` e `adesso` (positivo nel passato). */
function giorniFa(d: Date, adesso: Date): number {
    return Math.round((inizioGiorno(adesso).getTime() - inizioGiorno(d).getTime()) / GIORNO_MS);
}

/** Il giorno di una data, detto come si dice: «oggi», «ieri», «domani», «sabato» nella settimana, «29/11» più in là. */
export function ilGiorno(d: Date, adesso: Date = new Date()): string {
    const fa = giorniFa(d, adesso);
    if (fa === 0) return 'oggi';
    if (fa === 1) return 'ieri';
    if (fa === -1) return 'domani';
    if (Math.abs(fa) < 7) return GIORNI[d.getDay()];

    return giornoMese(d);
}

/** «oggi alle 10:41», «ieri alle 01:00», «sabato alle 18:20», «29/11 alle 04:30». */
export function allaData(d: Date, adesso: Date = new Date()): string {
    return `${ilGiorno(d, adesso)} alle ${ora(d)}`;
}

/** «da oggi alle 09:10», «da sabato alle 18:20», «dal 29/11 alle 18:20». */
export function daQuandoFermo(d: Date, adesso: Date = new Date()): string {
    const giorno = ilGiorno(d, adesso);

    return `${giorno.includes('/') ? 'dal' : 'da'} ${giorno} alle ${ora(d)}`;
}

/** Quanto spesso gira: «ogni minuto», «ogni 5 minuti», «ogni giorno alle 05:00», «ogni domenica alle 04:30» (l'ora della prossima volta, nel fuso di chi guarda). */
export function quandoGira(lavoro: LavoroDellaScheda): string {
    if (lavoro.frequenza === 'minuti') return !lavoro.ogni_minuti || lavoro.ogni_minuti === 1 ? 'ogni minuto' : `ogni ${lavoro.ogni_minuti} minuti`;
    const prossima = lavoro.prossima ? new Date(lavoro.prossima) : null;
    if (lavoro.frequenza === 'giorno') return prossima ? `ogni giorno alle ${ora(prossima)}` : 'ogni giorno';
    if (lavoro.frequenza === 'settimana') return prossima ? `ogni ${GIORNI[prossima.getDay()]} alle ${ora(prossima)}` : 'ogni settimana';

    return '—';
}

const CON_CHE_COSA: Record<string, { gira: string; dalla: string }> = {
    system: { gira: 'lo fa girare il cron del server', dalla: 'dal cron del server' },
    webhook: { gira: 'lo fa girare cron-job.org', dalla: 'da cron-job.org' },
    richiesta: { gira: 'lo fa girare il pianificatore interno', dalla: 'dal pianificatore interno' },
};

export type Tono = 'verde' | 'rosso' | 'grigio' | 'normale';

export interface Cifra {
    valore: string;
    tono: Tono;
    sotto: string;
}

/** Le quattro cifre in testa alla scheda: lo stato, l'ultimo giro, i lavori in attesa, le email ferme. */
export function cifreDellaScheda(dati: DatiSchedaPianificatore, adesso: Date = new Date()): Record<'stato' | 'ultimoGiro' | 'lavori' | 'email', Cifra> {
    const s = dati.stato;
    const ultimo = s.ultimo_battito ? new Date(s.ultimo_battito) : null;
    const sorgente = s.sorgente ?? (s.pianificatore_interno ? 'richiesta' : null);

    const stato: Cifra = s.fermo
        ? { valore: 'Fermo', tono: 'rosso', sotto: ultimo ? daQuandoFermo(ultimo, adesso) : 'non ha ancora girato' }
        : { valore: 'Gira', tono: 'verde', sotto: (sorgente && CON_CHE_COSA[sorgente]?.gira) || 'gira' };

    const dalla = s.fermo && s.ultima_sorgente ? CON_CHE_COSA[s.ultima_sorgente]?.dalla : null;
    const ultimoGiro: Cifra = ultimo
        ? { valore: quantoFa(ultimo, adesso), tono: 'normale', sotto: `${allaData(ultimo, adesso)}${dalla ? `, ${dalla}` : ''}` }
        : { valore: '—', tono: 'grigio', sotto: 'non ha ancora girato' };

    const vecchio = s.lavoro_piu_vecchio ? new Date(s.lavoro_piu_vecchio) : null;
    const lavori: Cifra =
        s.lavori_in_attesa === 0
            ? { valore: '0', tono: 'grigio', sotto: 'niente è rimasto indietro' }
            : {
                  valore: String(s.lavori_in_attesa),
                  tono: s.arretrato ? 'rosso' : 'normale',
                  sotto: vecchio ? `il più vecchio aspetta da ${daQuanto(vecchio, adesso)}` : 'partono fra poco',
              };

    const dal = s.email_ferme_dal ? new Date(s.email_ferme_dal) : null;
    const email: Cifra =
        s.email_ferme === 0
            ? { valore: '0', tono: 'grigio', sotto: 'nessuna da decidere' }
            : { valore: String(s.email_ferme), tono: 'normale', sotto: `${dal ? `dal ${giornoMese(dal)}, ` : ''}da decidere` };

    return { stato, ultimoGiro, lavori, email };
}

export type StatoDellOra = 'pieno' | 'parte' | 'fermo' | 'chiuso' | 'futuro' | 'prima';

export interface MappaDeiGiri {
    giorni: Array<{ etichetta: string; celle: Array<{ ora: number; stato: StatoDellOra; titolo: string; inizio: number }> }>;
    oreConGiri: number;
    oreContate: number;
    /** Lo fa girare il pianificatore interno, alle pagine: le ore si leggono «programma aperto» e «programma chiuso» (decisione 1208). */
    allaRichieste: boolean;
}

/**
 * Lo fa girare il pianificatore interno: l'interruttore è acceso e l'ultimo giro è venuto da una pagina. Con un cron vero o con cron-job.org l'ultimo
 * giro viene da lì (il pianificatore alle pagine si fa da parte), e un'ora senza giri resta un guasto.
 */
export function giraAlleRichieste(dati: DatiSchedaPianificatore): boolean {
    return dati.stato.pianificatore_interno && dati.stato.sorgente === 'richiesta';
}

/**
 * La mappa degli ultimi 7 giorni, un quadretto per ora (oggi in fondo): pieno quando ha girato almeno 50 minuti su 60 (nell'ora in corso e nella prima
 * del registro, in proporzione ai minuti che contano), «parte» quando ha girato meno, «fermo» quando mai; le ore prima del registro non contano.
 * Con il pianificatore interno (decisione 1208) gira solo a programma aperto, ed è normale: pieno ogni ora in cui ha girato almeno una volta,
 * «chiuso» le altre. Il registro non dice chi ha fatto girare ogni ora: la mappa si legge secondo chi lo fa girare adesso.
 */
export function mappaDeiGiri(dati: DatiSchedaPianificatore, adesso: Date = new Date()): MappaDeiGiri {
    const perOra = new Map<number, number>();
    for (const r of dati.ore) perOra.set(new Date(r.ora).getTime(), r.giri);
    const registro = dati.registro_dal ? new Date(dati.registro_dal).getTime() : null;
    const ora0 = adesso.getTime();
    const allaRichieste = giraAlleRichieste(dati);

    let oreConGiri = 0;
    let oreContate = 0;
    const giorni: MappaDeiGiri['giorni'] = [];
    for (let fa = 6; fa >= 0; fa--) {
        const giorno = inizioGiorno(adesso);
        giorno.setDate(giorno.getDate() - fa);
        const etichetta = `${GIORNI_BREVI[giorno.getDay()]} ${giorno.getDate()}/${giorno.getMonth() + 1}`;
        const celle: MappaDeiGiri['giorni'][number]['celle'] = [];
        for (let h = 0; h < 24; h++) {
            const inizio = new Date(giorno.getFullYear(), giorno.getMonth(), giorno.getDate(), h).getTime();
            const fine = inizio + ORA_MS;
            const giri = perOra.get(inizio) ?? 0;
            const titolo = `${etichetta}, ${due(h)}:00`;
            let stato: StatoDellOra;
            if (inizio > ora0) stato = 'futuro';
            else if (registro === null || fine <= registro) stato = 'prima';
            else {
                const minuti = (Math.min(fine, ora0) - Math.max(inizio, registro)) / 60_000;
                if (giri === 0 && minuti < 2) stato = 'futuro';
                else if (giri === 0) stato = allaRichieste ? 'chiuso' : 'fermo';
                else if (allaRichieste) stato = 'pieno';
                else stato = giri >= Math.max(1, Math.ceil((minuti * 50) / 60)) ? 'pieno' : 'parte';
            }
            if (stato !== 'futuro' && stato !== 'prima') {
                oreContate++;
                if (stato !== 'fermo' && stato !== 'chiuso') oreConGiri++;
            }
            celle.push({ ora: h, stato, titolo, inizio });
        }
        giorni.push({ etichetta, celle });
    }

    return { giorni, oreConGiri, oreContate, allaRichieste };
}

/** La frase sotto la mappa: da quando è fermo; o l'ultima volta che si è fermato, con il lavoro recuperato dopo; o che non si è mai fermato. */
export function fraseDellaMappa(dati: DatiSchedaPianificatore, mappa: MappaDeiGiri, adesso: Date = new Date()): string {
    const ultimo = dati.stato.ultimo_battito ? new Date(dati.stato.ultimo_battito) : null;
    if (dati.stato.fermo) {
        return ultimo ? `Fermo ${daQuandoFermo(ultimo, adesso)}: l'ultimo giro è di ${daQuanto(ultimo, adesso)} fa.` : 'Fermo: non ha ancora girato.';
    }
    if (!dati.registro_dal) return 'Il registro comincia con il primo giro del pianificatore.';

    // Con il pianificatore interno un'ora senza giri non è una fermata: lo dice, con l'ultimo lavoro recuperato alla prima pagina (decisione 1208).
    if (mappa.allaRichieste) {
        const ultimoRecupero = dati.recuperi[dati.recuperi.length - 1];
        const frase = 'Con il pianificatore interno gira solo a programma aperto, ed è normale. Ciò che salta a programma chiuso parte alla prima pagina';
        if (!ultimoRecupero) return `${frase} che apri.`;
        const n = nomeDi(ultimoRecupero.nome);
        const partito = new Date(ultimoRecupero.partito_il);

        return `${frase}: ${ilGiorno(partito, adesso)} ${n.conArticolo} delle ${ora(new Date(ultimoRecupero.dovuto_il))} ${n.partito} alle ${ora(partito)}.`;
    }

    const celle = mappa.giorni.flatMap((g) => g.celle);
    let fine = -1;
    for (let i = celle.length - 1; i >= 0; i--) {
        if (celle[i].stato === 'fermo') {
            fine = i;
            break;
        }
    }
    if (fine === -1) {
        // Il registro è cominciato dopo la prima ora della mappa: la frase dice da quando.
        const registro = new Date(dati.registro_dal);
        return celle.length && registro.getTime() > celle[0].inizio
            ? `Da ${allaData(registro, adesso)}, quando è cominciato il registro, non si è mai fermato.`
            : 'Negli ultimi 7 giorni non si è mai fermato.';
    }
    let inizio = fine;
    while (inizio > 0 && celle[inizio - 1].stato === 'fermo') inizio--;
    const da = new Date(celle[inizio].inizio);
    const a = new Date(celle[fine].inizio + ORA_MS);

    const quando =
        giorniFa(da, adesso) === giorniFa(new Date(a.getTime() - 1), adesso)
            ? `${maiuscola(ilGiorno(da, adesso))} dalle ${ora(da)} alle ${ora(a)}`
            : `Da ${ilGiorno(da, adesso)} alle ${ora(da)} a ${ilGiorno(a, adesso)} alle ${ora(a)}`;

    const recupero = dati.recuperi.find((r) => new Date(r.partito_il).getTime() >= da.getTime());
    if (!recupero) return `${quando} è stato fermo.`;
    const n = nomeDi(recupero.nome);

    return `${quando} è stato fermo: ${n.conArticolo} delle ${ora(new Date(recupero.dovuto_il))} ${n.partito} alle ${ora(new Date(recupero.partito_il))}, ${n.recuperato}.`;
}

export const COLORI_DEGLI_ESITI = { fatti: '#10b981', recuperati: '#0ea5e9', saltati: '#f59e0b', non_riusciti: '#f43f5e' } as const;

export interface Anello {
    totale: number;
    riusciti: number | null;
    archi: Array<{ chiave: keyof typeof COLORI_DEGLI_ESITI; colore: string; lunghezza: number; spostamento: number }>;
    voci: Array<{ chiave: keyof typeof COLORI_DEGLI_ESITI; etichetta: string; colore: string; quanti: number; percentuale: number }>;
}

/** L'anello degli esiti (raggio 64): un arco per voce, in proporzione; «Saltati» nella legenda solo quando ce ne sono. */
export function anelloDegliEsiti(esiti: DatiSchedaPianificatore['esiti'], raggio = 64): Anello {
    const totale = esiti.fatti + esiti.recuperati + esiti.saltati + esiti.non_riusciti;
    const circonferenza = 2 * Math.PI * raggio;
    const etichette = { fatti: 'Fatti', recuperati: 'Recuperati', saltati: 'Saltati', non_riusciti: 'Non riusciti' } as const;
    const chiavi = ['fatti', 'recuperati', 'saltati', 'non_riusciti'] as const;

    let spostamento = 0;
    const archi: Anello['archi'] = [];
    for (const chiave of chiavi) {
        if (totale === 0 || esiti[chiave] === 0) continue;
        const lunghezza = (esiti[chiave] / totale) * circonferenza;
        archi.push({ chiave, colore: COLORI_DEGLI_ESITI[chiave], lunghezza, spostamento });
        spostamento += lunghezza;
    }
    const voci = chiavi
        .filter((chiave) => chiave !== 'saltati' || esiti.saltati > 0)
        .map((chiave) => ({
            chiave,
            etichetta: etichette[chiave],
            colore: COLORI_DEGLI_ESITI[chiave],
            quanti: esiti[chiave],
            percentuale: totale === 0 ? 0 : Math.round((esiti[chiave] / totale) * 100),
        }));

    return { totale, riusciti: totale === 0 ? null : Math.round(((esiti.fatti + esiti.recuperati) / totale) * 100), archi, voci };
}

/** Il sottotitolo dell'anello: «Ultimi 30 giorni, …», o «Dal 01/12, …» quando il registro è più giovane. */
export function sottotitoloDellAnello(dati: DatiSchedaPianificatore, adesso: Date = new Date()): string {
    const dal = new Date(dati.esiti_dal);
    const recente = adesso.getTime() - dal.getTime() < 30 * GIORNO_MS - ORA_MS;

    return `${recente ? `Dal ${giornoMese(dal)}` : 'Ultimi 30 giorni'}, i lavori di ogni giorno e di ogni settimana`;
}

/** La frase sotto l'anello: l'ultimo lavoro non riuscito, con il suo messaggio quando arriva (solo a chi gestisce le impostazioni). */
export function fraseDellAnello(dati: DatiSchedaPianificatore): string {
    const ultimo = dati.ultimo_non_riuscito;
    if (ultimo) {
        const quando = new Date(ultimo.dovuto_il);
        return `L'ultimo non riuscito: ${nomeDi(ultimo.nome).conArticolo} del ${giornoMese(quando)} alle ${ora(quando)}${ultimo.messaggio ? `, «${ultimo.messaggio}»` : ''}.`;
    }
    const { fatti, recuperati, saltati, non_riusciti } = dati.esiti;

    return fatti + recuperati + saltati + non_riusciti === 0 ? 'Ancora nessun orario da contare.' : 'Nessun lavoro non riuscito.';
}

export interface RigaDeiLavori {
    chiave: string;
    nome: string;
    quando: string;
    ultima: string;
    prossima: string;
    esito: EsitoDelLavoro | null;
}

/** Le righe della tabella dei lavori; a pianificatore fermo la prossima volta di un lavoro di ogni minuto è «appena riparte». */
export function righeDeiLavori(dati: DatiSchedaPianificatore, adesso: Date = new Date()): RigaDeiLavori[] {
    return dati.lavori.map((lavoro) => ({
        chiave: lavoro.nome,
        nome: nomeDi(lavoro.nome).nome,
        quando: quandoGira(lavoro),
        ultima: lavoro.ultima ? allaData(new Date(lavoro.ultima), adesso) : '—',
        prossima: lavoro.prossima ? allaData(new Date(lavoro.prossima), adesso) : lavoro.esito === 'fermo' ? 'appena riparte' : '—',
        esito: lavoro.esito,
    }));
}

export const BADGE_DEGLI_ESITI: Record<EsitoDelLavoro, { testo: string; classi: string }> = {
    fatto: { testo: 'Fatto', classi: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300' },
    recuperato: { testo: 'Recuperato', classi: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300' },
    saltato: { testo: 'Saltato', classi: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300' },
    fermo: { testo: 'Fermo', classi: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300' },
    non_riuscito: { testo: 'Non riuscito', classi: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300' },
    in_corso: { testo: 'In corso', classi: 'border-border bg-muted/40 text-muted-foreground' },
};

/** La nota sotto la tabella, solo per gli esiti che ci sono: «Recuperato» e «Saltato» non si capiscono da soli. */
export function notaDeiLavori(righe: RigaDeiLavori[]): string | null {
    const frasi: string[] = [];
    if (righe.some((r) => r.esito === 'recuperato')) {
        frasi.push("«Recuperato»: il lavoro è saltato perché il pianificatore era fermo all'ora giusta, ed è partito al primo giro dopo.");
    }
    if (righe.some((r) => r.esito === 'saltato')) {
        frasi.push("«Saltato»: all'ora giusta il pianificatore non girava.");
    }

    return frasi.length ? frasi.join(' ') : null;
}
