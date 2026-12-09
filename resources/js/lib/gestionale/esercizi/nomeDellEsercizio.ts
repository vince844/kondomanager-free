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
