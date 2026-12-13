<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Illuminate\Support\Facades\DB;

/**
 * Le spese personali che una chiusura dell'esercizio ha già portato nel nuovo, per fattura (1.13.0-beta.3, tappa 4a, 3.8). La chiusura le conserva riga di
 * fattura per riga di fattura in `righe.persone[].personali`; qui si sommano per fattura, per chi propone una spesa a rate: il carrello del piano
 * straordinario non la offre due volte, e la richiesta che la ripete si rifiuta con l'anno.
 */
final class SpesePersonaliPortate
{
    /**
     * Quanto di ogni fattura è già stato portato, e da quale chiusura. Una fattura senza niente di portato non c'è. Contano le chiusure valide con il riporto
     * scritto; quella con il riporto rinviato non ha portato niente, e una annullata non conta.
     *
     * @param  list<int>  $fatture
     * @return array<int, array{importo: int, frase: string}> fattura => i centesimi portati e «con la chiusura del 2026, nel 2027»
     */
    public static function perFatture(int $condominioId, array $fatture): array
    {
        if ($fatture === []) {
            return [];
        }
        $chiusure = ChiusuraEsercizio::valide()->where('stato', ChiusuraEsercizio::APPROVATA)->where('condominio_id', $condominioId)->orderBy('id')->get();
        if ($chiusure->isEmpty()) {
            return [];
        }
        $dellaRiga = DB::table('righe_fattura')->whereIn('fattura_passiva_id', $fatture)->pluck('fattura_passiva_id', 'id')->map(fn ($id) => (int) $id)->all();
        // Una riga rimasta fuori può essere andata in un esercizio dopo quello del primo riporto: lo dice la riga.
        $esercizi = Esercizio::where('condominio_id', $condominioId)->get()->keyBy('id');
        $esito = [];
        foreach ($chiusure as $chiusura) {
            $portato = [];
            $dove = [];
            foreach ((array) ($chiusura->righe['persone'] ?? []) as $p) {
                foreach ((array) ($p['personali'] ?? []) as $voce) {
                    $fattura = $dellaRiga[(int) ($voce['riga_fattura_id'] ?? 0)] ?? null;
                    if ($fattura !== null) {
                        $portato[$fattura] = ($portato[$fattura] ?? 0) + (int) ($voce['importo'] ?? 0);
                        $dove[$fattura] = (int) ($p['nuovo_esercizio_id'] ?? $chiusura->nuovo_esercizio_id);
                    }
                }
            }
            $da = $esercizi[(int) $chiusura->esercizio_id] ?? null;
            foreach ($portato as $fattura => $importo) {
                $a = $esercizi[$dove[$fattura]] ?? null;
                $frase = 'con la chiusura '.($da === null ? 'dell\'esercizio' : AperturaDellEsercizio::detto($da, 'del')).($a === null ? '' : ', '.AperturaDellEsercizio::detto($a, 'nel'));
                // Un credito portato (una riga in meno) non toglie niente da ciò che si può mettere a rate.
                if ($importo > 0) {
                    $esito[$fattura] = ['importo' => ($esito[$fattura]['importo'] ?? 0) + $importo, 'frase' => $frase];
                }
            }
        }

        return $esito;
    }
}
