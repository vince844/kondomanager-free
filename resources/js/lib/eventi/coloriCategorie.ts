// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * I dodici colori pronti delle categorie dell'agenda (Coda 936). Nel database c'è la chiave (`App\Enums\ColoreCategoriaEvento`, gli stessi dodici e
 * nello stesso ordine); qui come si vedono, nel chiaro e nello scuro:
 *
 * - `punto`: il pallino della legenda e dei menu, e il quadrato da scegliere;
 * - `sfondo`: il pastello con il suo testo, per l'icona di una categoria;
 * - `evento`: un evento nel calendario, il pastello con la riga piena a sinistra.
 */
export interface ColoreCategoria {
    chiave: string;
    nome: string;
    punto: string;
    sfondo: string;
    evento: string;
}

const tono = (chiave: string, nome: string, punto: string, sfondo: string, riga: string): ColoreCategoria => ({
    chiave,
    nome,
    punto,
    sfondo,
    evento: `${sfondo} ${riga} ps-[3px]`,
});

export const COLORI: ColoreCategoria[] = [
    tono('rosso', 'Rosso', 'bg-red-500', 'bg-red-100 text-red-900 dark:bg-red-500/25 dark:text-red-100', 'shadow-[inset_3px_0_0_0_var(--color-red-500)]'),
    tono('arancione', 'Arancione', 'bg-orange-500', 'bg-orange-100 text-orange-900 dark:bg-orange-500/25 dark:text-orange-100', 'shadow-[inset_3px_0_0_0_var(--color-orange-500)]'),
    tono('giallo', 'Giallo', 'bg-yellow-500', 'bg-yellow-100 text-yellow-900 dark:bg-yellow-500/25 dark:text-yellow-100', 'shadow-[inset_3px_0_0_0_var(--color-yellow-500)]'),
    tono('lime', 'Verde chiaro', 'bg-lime-500', 'bg-lime-100 text-lime-900 dark:bg-lime-500/25 dark:text-lime-100', 'shadow-[inset_3px_0_0_0_var(--color-lime-500)]'),
    tono('verde', 'Verde', 'bg-emerald-500', 'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/25 dark:text-emerald-100', 'shadow-[inset_3px_0_0_0_var(--color-emerald-500)]'),
    tono('celeste', 'Celeste', 'bg-cyan-500', 'bg-cyan-100 text-cyan-900 dark:bg-cyan-500/25 dark:text-cyan-100', 'shadow-[inset_3px_0_0_0_var(--color-cyan-500)]'),
    tono('blu', 'Blu', 'bg-blue-500', 'bg-blue-100 text-blue-900 dark:bg-blue-500/25 dark:text-blue-100', 'shadow-[inset_3px_0_0_0_var(--color-blue-500)]'),
    tono('viola', 'Viola', 'bg-violet-500', 'bg-violet-100 text-violet-900 dark:bg-violet-500/25 dark:text-violet-100', 'shadow-[inset_3px_0_0_0_var(--color-violet-500)]'),
    tono('fucsia', 'Fucsia', 'bg-fuchsia-500', 'bg-fuchsia-100 text-fuchsia-900 dark:bg-fuchsia-500/25 dark:text-fuchsia-100', 'shadow-[inset_3px_0_0_0_var(--color-fuchsia-500)]'),
    tono('rosa', 'Rosa', 'bg-pink-400', 'bg-pink-100 text-pink-900 dark:bg-pink-500/25 dark:text-pink-100', 'shadow-[inset_3px_0_0_0_var(--color-pink-400)]'),
    tono('marrone', 'Marrone', 'bg-[#92603a]', 'bg-[#efe0d2] text-[#4f3118] dark:bg-[#92603a]/40 dark:text-[#f3e4d6]', 'shadow-[inset_3px_0_0_0_#92603a]'),
    tono('grigio', 'Grigio', 'bg-neutral-500', 'bg-neutral-200/80 text-neutral-800 dark:bg-neutral-500/30 dark:text-neutral-100', 'shadow-[inset_3px_0_0_0_var(--color-neutral-500)]'),
];

const GRIGIO = COLORI[COLORI.length - 1];

/** Vuoto o sconosciuto è il grigio. */
export const colore = (chiave: string | null | undefined): ColoreCategoria => COLORI.find((c) => c.chiave === chiave) ?? GRIGIO;

/** Il colore di una categoria, com'è arrivata dal server; senza categoria è il grigio. */
export const coloreDellaCategoria = (categoria: { colore?: string | null } | null | undefined): ColoreCategoria => colore(categoria?.colore);

/** Il colore da proporre per una categoria nuova: il primo che nessuna usa; usati tutti, il grigio. */
export const coloreLibero = (categorie: { colore?: string | null }[]): string =>
    (COLORI.find((c) => !categorie.some((x) => x.colore === c.chiave)) ?? GRIGIO).chiave;
