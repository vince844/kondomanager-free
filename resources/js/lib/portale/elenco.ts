// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I pezzi comuni dei tre elenchi del portale nella stessa forma (tappa 14 della 1.13.0-beta.5): la bacheca, le segnalazioni e l'agenda.
 *
 * - **Le caselle** sopra la barra sono `CardNumeriElenco` dello studio, con la X nera della card accesa (decisione 1468). I numeri li conta il
 *   server; la casella di partenza non ha la X, perché non c'è niente da togliere.
 * - **I passi del piede** dicono a che punto è la voce: il passo fatto ha il pallino verde, quello da fare il cerchio vuoto; «Da leggere» è
 *   azzurro, «Da confermare» ambra. La linea fra due passi è verde quando il passo dopo è fatto.
 * - **I badge** sono `BadgeElenco` con i colori dello stato: verde fatto, rosso scaduto o urgente, ambra in corso o da confermare, azzurro da
 *   leggere, grigio ciò che classifica. Niente viola.
 */

import { trans } from 'laravel-vue-i18n';
import { onBeforeUnmount, ref, watch, type Ref } from 'vue';
import type { CardNumero } from '@/components/moderazione/CardNumeriElenco.vue';
import { ROSSO_DELLO_STATO, TONI_BADGE, TONI_PRIORITA_DEL_LAVORO, TONI_STATO_DEL_LAVORO } from '@/lib/cardElenco';

export type TonoDelPasso = 'verde' | 'azzurro' | 'ambra';

export interface PassoDelPiede {
    chiave: string;
    testo: string;
    /** La parte di `testo` da scrivere in grassetto: il nome di chi l'ha mandata. */
    nome?: string | null;
    fatto: boolean;
    /** Un passo non fatto ma con uno stato suo: «Da leggere» azzurro, «Da confermare» ambra. */
    tono?: TonoDelPasso | null;
}

export interface BadgeDellaScheda {
    chiave: string;
    testo: string;
    /** I colori, interi: `BadgeElenco` li mette sopra la misura comune. */
    classi: string;
    /** Il pallino dello stato, come nella card dello studio. */
    pallino?: string | null;
    /** Il testo intero, per il `title`, quando il badge lo tronca con i puntini (il testo libero di «Altro»). */
    titolo?: string;
}

/** I colori dei badge delle schede: quelli della card dello studio, scritti una volta. */
export const BADGE_DEL_PORTALE = {
    verde: { classi: TONI_STATO_DEL_LAVORO.aperta.classi, pallino: TONI_STATO_DEL_LAVORO.aperta.pallino },
    ambra: { classi: TONI_STATO_DEL_LAVORO.in_lavorazione.classi, pallino: TONI_STATO_DEL_LAVORO.in_lavorazione.pallino },
    grigio: { classi: TONI_STATO_DEL_LAVORO.chiusa.classi, pallino: TONI_STATO_DEL_LAVORO.chiusa.pallino },
    azzurro: { classi: TONI_PRIORITA_DEL_LAVORO.media, pallino: 'bg-sky-500' },
    rosso: { classi: ROSSO_DELLO_STATO, pallino: 'bg-red-500' },
    etichetta: { classi: TONI_BADGE.grigio, pallino: null },
} as const;

export type ColoreDelBadge = keyof typeof BADGE_DEL_PORTALE;

/** Un badge della scheda; `conPallino` per lo stato, che va per primo. */
export function badge(chiave: string, testo: string, colore: ColoreDelBadge, conPallino = false): BadgeDellaScheda {
    const tono = BADGE_DEL_PORTALE[colore];

    return { chiave, testo, classi: tono.classi, pallino: conPallino ? tono.pallino : null };
}

export function classiDelPallinoDelPasso(passo: PassoDelPiede): string {
    if (passo.tono === 'azzurro') return 'bg-sky-500';
    if (passo.tono === 'ambra') return 'bg-amber-500';
    if (passo.fatto) return 'bg-emerald-500';

    return 'border border-slate-300 dark:border-neutral-600';
}

export function classiDelTestoDelPasso(passo: PassoDelPiede): string {
    if (passo.tono === 'azzurro') return 'font-medium text-sky-700 dark:text-sky-300';
    if (passo.tono === 'ambra') return 'font-medium text-amber-700 dark:text-amber-300';
    if (passo.fatto) return 'font-medium text-foreground';

    return '';
}

/** La linea prima di un passo: verde quando quel passo è fatto. */
export function classeDellaLinea(passo: PassoDelPiede): string {
    return passo.fatto && !passo.tono ? 'bg-emerald-500' : 'bg-border';
}

/** Il testo del passo diviso in pezzi, con il nome in grassetto se c'è. */
export function pezziDelPasso(passo: PassoDelPiede): { testo: string; grassetto: boolean }[] {
    const nome = passo.nome?.trim();
    const dove = nome ? passo.testo.indexOf(nome) : -1;
    if (!nome || dove < 0) {
        return [{ testo: passo.testo, grassetto: false }];
    }

    return [
        { testo: passo.testo.slice(0, dove), grassetto: false },
        { testo: nome, grassetto: true },
        { testo: passo.testo.slice(dove + nome.length), grassetto: false },
    ].filter((pezzo) => pezzo.testo !== '');
}

/** Il giorno nel piede: «23/11», con l'anno quando non è quello di oggi. */
export function giornoDelPiede(giorno: string | null | undefined, oggi: string): string {
    if (!giorno) return '';
    const [anno, mese, g] = giorno.trim().split(' ')[0].split('-');
    if (!anno || !mese || !g) return giorno;

    return anno === oggi.trim().slice(0, 4) ? `${g}/${mese}` : `${g}/${mese}/${anno}`;
}

/** Il quadratino della data: «23» e «nov». */
export function quadratinoDelGiorno(giorno: string): { numero: string; mese: string } {
    const [, mese, g] = giorno.trim().split(' ')[0].split('-');
    if (!mese || !g) return { numero: giorno, mese: '' };

    return { numero: g, mese: trans(`portale.bacheca.mesi_brevi.${mese}`) };
}

/**
 * Le caselle: la chiave, l'etichetta, il numero del server e il pallino. `partenza` è la casella senza filtro, accesa senza la X.
 */
export function caselleDellElenco(
    voci: ReadonlyArray<{ chiave: string; etichetta: string; numero: number; pallino: string; attiva: boolean }>,
    partenza: string,
): CardNumero[] {
    return voci.map((voce) => ({
        chiave: voce.chiave,
        etichetta: voce.etichetta,
        numero: voce.numero,
        pallino: voce.pallino,
        attiva: voce.attiva,
        senzaCroce: voce.chiave === partenza,
    }));
}

/**
 * La ricerca della barra: il testo si scrive subito, la visita parte dopo una pausa. Quando la pagina riceve un'altra ricerca (la cronologia
 * del browser, un'altra casella) il campo la segue, ma non mentre si sta scrivendo.
 */
export function ricercaDellElenco(
    dalServer: () => string,
    visita: (cerca: string) => void,
    pausa = 300,
): { testo: Ref<string>; scrivi: (valore: string) => void; ferma: () => void } {
    const testo = ref(dalServer());
    let timer: ReturnType<typeof setTimeout> | null = null;

    function ferma(): void {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    function scrivi(valore: string): void {
        testo.value = valore;
        ferma();
        timer = setTimeout(() => {
            timer = null;
            visita(valore.trim());
        }, pausa);
    }

    watch(dalServer, (valore) => {
        if (timer === null && valore !== testo.value.trim()) {
            testo.value = valore;
        }
    });

    onBeforeUnmount(ferma);

    return { testo, scrivi, ferma };
}

/** Le voci di un menu dell'ordine o della priorità, dalle chiavi e dalle parole. */
export function opzioniDelMenu(chiavi: ReadonlyArray<string>, sezione: string): { value: string; label: string }[] {
    return chiavi.map((chiave) => ({ value: chiave, label: trans(`${sezione}.${chiave}`) }));
}

/** Il pulsante nero della testa della pagina («Guida», «Nuova segnalazione»), alto 30 px sul computer. */
export const CLASSE_PULSANTE_NERO =
    'inline-flex h-8 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-2.5 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 sm:h-[30px] dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';

/** Il pulsante chiaro della testa e sotto l'elenco («Nel mio calendario», «Mostra le precedenti»), alto 30 px sul computer, con il bordo che si vede (962 (2)). */
export const CLASSE_PULSANTE_CHIARO =
    'inline-flex h-8 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-semibold whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/70 sm:h-[30px] dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';

/** Un'azione nel piede della scheda («Come pagare», «Aggiungi al calendario»). */
export const CLASSE_AZIONE_DEL_PIEDE =
    'inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md border border-neutral-300 bg-card px-2 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700';

/** L'azione che conta nel piede («Ho fatto il bonifico»): nera, alta come le altre del piede. */
export const CLASSE_AZIONE_DEL_PIEDE_PIENA =
    'inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-md border border-neutral-950 bg-neutral-950 px-2 text-xs font-semibold whitespace-nowrap text-white shadow-2xs transition-colors hover:bg-neutral-800 dark:border-white dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200';
