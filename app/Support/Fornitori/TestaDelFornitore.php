<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Fornitori;

use App\Models\Fornitore;
use App\Models\Saldo;

/**
 * La testa della scheda del fornitore: il nome con lo stato, la categoria e i codici, e i numeri sulle linguette
 * (decisione 947).
 *
 * Le pagine della scheda — dettagli, referenti, situazione debitoria, documenti e i moduli dei documenti — ricevono
 * il fornitore in forme diverse (il modello, la risorsa); la testa è la stessa ovunque e arriva da qui, nella prop
 * `testa`, così la card del nome e le linguette non dipendono da quale forma ha ricevuto la pagina.
 */
final class TestaDelFornitore
{
    /**
     * @return array{id: int, ragione_sociale: string, stato: string, categoria: string|null, partita_iva: string|null, codice_fiscale: string|null, conteggi: array{referenti: int, debiti: int, documenti: int}}
     */
    public static function per(Fornitore $fornitore): array
    {
        $fornitore->loadMissing('categoria');

        return [
            'id' => $fornitore->id,
            'ragione_sociale' => $fornitore->ragione_sociale,
            'stato' => $fornitore->stato ?? 'attivo',
            'categoria' => $fornitore->categoria?->name,
            'partita_iva' => $fornitore->partita_iva,
            'codice_fiscale' => $fornitore->codice_fiscale,
            'conteggi' => [
                'referenti' => $fornitore->referenti()->count(),
                'debiti' => Saldo::where('fornitore_id', $fornitore->id)->count(),
                'documenti' => $fornitore->documenti()->count(),
            ],
        ];
    }
}
