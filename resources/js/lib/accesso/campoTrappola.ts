// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il campo trappola dei moduli che mandano posta (1.13.0-beta.1, Coda 944): il server passa i nomi dei due campi e il momento dell'apertura, cifrato
 * (`App\Support\Accesso\CampoTrappola`); la pagina li mette nel modulo. Senza i due campi il server ferma l'invio. Null quando il controllo è spento.
 */
export type CampoTrappola = { nome: string; nomeDelMomento: string; momento: string };

/** I due campi da aggiungere ai dati del modulo: quello che deve restare vuoto e il momento cifrato. */
export function campiDellaTrappola(trappola?: CampoTrappola | null): Record<string, string> {
    return trappola ? { [trappola.nome]: '', [trappola.nomeDelMomento]: trappola.momento } : {};
}
