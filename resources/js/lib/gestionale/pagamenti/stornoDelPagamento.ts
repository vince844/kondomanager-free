// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le due nature dello storno di un pagamento al fornitore (decisione 1099), con le stesse date dello storno dell'incasso: la registrazione sbagliata vale
 * dal giorno del pagamento, il pagamento tornato indietro da oggi. I valori sono quelli di `App\Enums\NaturaStorno`.
 */
export type NaturaStornoPagamento = 'errore_registrazione' | 'versamento_tornato';

export const SCELTE_DELLO_STORNO_DEL_PAGAMENTO: { valore: NaturaStornoPagamento; titolo: string; valeDal: string }[] = [
    {
        valore: 'errore_registrazione',
        titolo: 'Registrazione sbagliata: il pagamento non c\'è mai stato, o va registrato di nuovo in un altro modo (fattura, importo, data)',
        valeDal: 'Vale dal giorno del pagamento.',
    },
    {
        valore: 'versamento_tornato',
        titolo: 'Il pagamento c\'era ed è tornato indietro (bonifico respinto o richiamato, assegno non incassato)',
        valeDal: 'Vale da oggi.',
    },
];
