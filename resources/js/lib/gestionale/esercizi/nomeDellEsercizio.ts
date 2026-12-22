// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export type ArticoloDellEsercizio = 'il' | 'del' | 'nel' | 'al' | 'dal';

const ARTICOLI: Record<ArticoloDellEsercizio, string> = { il: 'l\'', del: 'dell\'', nel: 'nell\'', al: 'all\'', dal: 'dall\'' };

/**
 * Il nome di un esercizio nelle frasi, con l'articolo, come lo scrive il server (`AperturaDellEsercizio::nominato`): un nome che comincia con
 * «Esercizio» non ripete la parola, «dell'«Esercizio 2025/2026»»; un altro la dice, «dell'esercizio «2024/2025»». Con `inTesta` la maiuscola.
 */
export function nominato(nome: string, come: ArticoloDellEsercizio = 'il', inTesta = false): string {
    const frase = /^esercizio(\s|$)/iu.test(nome.trim()) ? `${ARTICOLI[come]}«${nome}»` : `${ARTICOLI[come]}esercizio «${nome}»`;

    return inTesta ? frase.charAt(0).toUpperCase() + frase.slice(1) : frase;
}

/** Dalla forma con l'articolo che manda il server (`il`: «il 2026», «l'«Esercizio 2025/2026»») a «del 2026», «dell'«Esercizio 2025/2026»». */
export function delDaIl(il: string): string {
    return il.startsWith(ARTICOLI.il) ? ARTICOLI.del + il.slice(ARTICOLI.il.length) : il.replace(/^il /, 'del ');
}

/**
 * L'articolo davanti all'`anno` che manda il server (`AperturaDellEsercizio::anno`): «2026» per un periodo dentro un anno, «dell'«Esercizio 2025/2026»»
 * per gli altri. Con `nel` dà «nel 2026» e «nell'«Esercizio 2025/2026»»; scrivere «nel » davanti ad `anno` dava «nel dell'«Esercizio…»» (Coda 1243).
 */
export function annoDetto(anno: string, come: ArticoloDellEsercizio, inTesta = false): string {
    const frase = anno.startsWith(ARTICOLI.del) ? ARTICOLI[come] + anno.slice(ARTICOLI.del.length) : `${come} ${anno}`;

    return inTesta ? frase.charAt(0).toUpperCase() + frase.slice(1) : frase;
}
