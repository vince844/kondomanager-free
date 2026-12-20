// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le azioni della barra della selezione nell'elenco degli inviti (decisione 994), con le regole del server
 * (`InvitiInBloccoController`, `RinnovoInvito`).
 *
 * - «Elimina» vale per ogni invito scelto.
 * - «Rinnova» solo per gli scaduti: un invito accettato ha già fatto il suo lavoro, uno che aspetta vale ancora. Che
 *   l'indirizzo non abbia intanto un account lo sa solo il server: chi ce l'ha resta fuori, e il messaggio lo dice.
 */

import { statoInvito } from '@/lib/inviti/statoInvito';

type InvitoConStato = { accepted_at?: string | null; expires_at?: string | null };

export function invitiDaRinnovare<T extends InvitoConStato>(scelti: T[], adesso: Date = new Date()): T[] {
    return scelti.filter((invito) => statoInvito(invito.accepted_at, invito.expires_at, adesso) === 'scaduto');
}
