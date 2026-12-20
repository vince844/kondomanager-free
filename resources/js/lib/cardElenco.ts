// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I pezzi comuni delle card degli elenchi nella grafica nuova (decisione 997): il badge, «⋯» e l'azione nel piede.
 *
 * - **Il badge** è uno solo in tutte le pagine: alto 22 px, angoli `rounded-md`, bordo, peso 500. Cambia solo il tono.
 *   Lo usa `components/BadgeElenco.vue`; dove serve la classe e non il componente (un `Link`, un `button`) c'è
 *   `classeBadge()`. Prima ogni card scriveva le sue classi a mano, con due pesi e tre altezze.
 * - **I badge stanno a destra, prima di «⋯»**: per primo lo stato, con il suo pallino, poi ciò che classifica. Sul telefono vanno in una riga loro
 *   sotto il nome, da sinistra (`CLASSE_RIGA_CARD` e `CLASSE_BADGE_CARD`).
 * - **«⋯»** è alto 30 px, come i pulsanti della pagina.
 * - **Un'azione con il testo** («Approva», «Rispondi», «Apri gestionale») non sta accanto ai badge ma a destra nel
 *   piede, piccola: in alto a destra restano solo i badge e «⋯».
 */

export type TonoBadge = 'neutro' | 'bianco' | 'grigio' | 'ambra' | 'verde' | 'azzurro' | 'rosso';

/** La misura e il peso, senza colori: i colori li dà il tono, o la card per gli stati che ne hanno uno suo. */
export const CLASSE_BADGE = 'inline-flex h-[22px] shrink-0 items-center gap-1 rounded-md border px-2 text-xs font-medium whitespace-nowrap';

export const TONI_BADGE: Record<TonoBadge, string> = {
    /** Un dato che classifica: il tipo, il formato del file, «Di serie». */
    neutro: 'border-border bg-muted/60 text-muted-foreground',
    /** Il condominio, e ciò che si apre con un clic. */
    bianco: 'border-border bg-card text-foreground',
    /** Un dato spento: «Nascosto», «Bozza». */
    grigio: 'border-slate-300 bg-slate-100 text-slate-600 dark:border-zinc-700 dark:bg-zinc-800/80 dark:text-zinc-300',
    /** Qualcosa che aspetta lo studio: «In attesa», «Da approvare», «fatture da pagare». */
    ambra: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300',
    /** Fatto, pubblicato, attivo. */
    verde: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/35 dark:text-emerald-300',
    azzurro: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-800/60 dark:bg-sky-950/40 dark:text-sky-300',
    rosso: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-300',
};

/** Il rosso di uno stato o di una priorità: quello di «Urgente» nelle segnalazioni e nelle comunicazioni, meno rosa del tono `rosso`. */
export const ROSSO_DELLO_STATO = 'border-red-200 bg-red-50 text-red-800 dark:border-red-800/70 dark:bg-red-950/35 dark:text-red-300';

/**
 * Lo stato di una segnalazione, con il pallino: verde aperta, ambra in lavorazione, ardesia chiusa. Sono i colori della card dello studio, scritti
 * una volta sola qui: li prendono la card dello studio e le schede del portale (tappa 14 della 1.13.0-beta.5). Le parole le dice chi li usa.
 */
export type StatoDelLavoro = 'aperta' | 'in_lavorazione' | 'chiusa';

export const TONI_STATO_DEL_LAVORO: Record<StatoDelLavoro, { classi: string; pallino: string }> = {
    aperta: {
        classi: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/35 dark:text-emerald-300',
        pallino: 'bg-emerald-500',
    },
    in_lavorazione: {
        classi: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300',
        pallino: 'bg-amber-500',
    },
    chiusa: {
        classi: 'border-slate-300 bg-slate-100 text-slate-600 dark:border-zinc-700 dark:bg-zinc-800/80 dark:text-zinc-300',
        pallino: 'bg-slate-400 dark:bg-zinc-500',
    },
};

/** La priorità di una segnalazione: rosso urgente, ambra alta, azzurro media, verde bassa (la card dello studio e il portale). */
export type PrioritaDelLavoro = 'urgente' | 'alta' | 'media' | 'bassa';

export const TONI_PRIORITA_DEL_LAVORO: Record<PrioritaDelLavoro, string> = {
    urgente: ROSSO_DELLO_STATO,
    alta: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-300',
    media: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-800/70 dark:bg-sky-950/35 dark:text-sky-300',
    bassa: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/35 dark:text-emerald-300',
};

/** «In evidenza» accanto al titolo, con la stella ambra (la card dello studio e il portale). */
export const TONO_IN_EVIDENZA = 'border-amber-200/80 bg-amber-50/80 text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300';

/** La classe di un badge, per un elemento che non è `BadgeElenco` (un `Link`, un `button`). */
export function classeBadge(tono?: TonoBadge): string {
    return tono ? `${CLASSE_BADGE} ${TONI_BADGE[tono]}` : CLASSE_BADGE;
}

/**
 * La riga in alto di una card e, dentro, il gruppo dei badge: dal tablet in su a destra prima di «⋯», sul telefono in una riga loro sotto il resto.
 * Nel codice il gruppo sta prima di «⋯»; sul telefono lo sposta `order`, così i badge si scrivono una volta sola.
 */
export const CLASSE_RIGA_CARD = 'flex flex-wrap items-start gap-x-3 gap-y-2.5 px-3.5 py-3 md:flex-nowrap md:items-center md:gap-4 md:px-5 md:py-3.5';
export const CLASSE_BADGE_CARD = 'order-last flex basis-full flex-wrap items-center gap-1.5 md:order-none md:max-w-[60%] md:shrink-0 md:basis-auto md:justify-end';

/** «⋯» della card: il pulsante `outline` di `ui/button`, alto 30 px con gli angoli dei pulsanti della pagina. */
export const CLASSE_MENU_CARD = 'size-[30px] cursor-pointer rounded-lg';

/** L'azione principale accanto a un'azione del piede (come «Invia la risposta» accanto ad «Annulla»): stessa misura, nera. */
export const CLASSE_AZIONE_PIEDE_PIENA =
    'inline-flex h-6 shrink-0 cursor-pointer items-center gap-1.5 rounded-md border border-neutral-950 bg-neutral-950 px-2 text-xs font-semibold whitespace-nowrap text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-60 dark:border-white dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

/** L'azione con il testo, a destra nel piede della card. */
export const CLASSE_AZIONE_PIEDE =
    'inline-flex h-6 shrink-0 cursor-pointer items-center gap-1.5 rounded-md border border-neutral-300 bg-card px-2 text-xs font-semibold whitespace-nowrap text-foreground transition-colors hover:bg-muted/70 disabled:cursor-not-allowed disabled:opacity-60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';
