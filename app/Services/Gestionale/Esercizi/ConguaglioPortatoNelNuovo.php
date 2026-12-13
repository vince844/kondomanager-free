<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Condominio;
use App\Models\Gestionale\ChiusuraEsercizio;
use Illuminate\Support\Facades\DB;

/**
 * Lo storico della decisione 1309, nella riga dell'esercizio: quando e in quale anno il suo conguaglio è stato riportato. Se l'anno è quello che segue, la riga dice
 * «Conguaglio portato nel 2027 il 15/04/2027»; se il conguaglio è stato riportato in un anno più in là (il 2027 era già approvato), aggiunge il protocollo
 * della scrittura, perché si trovi nel giornale.
 */
final class ConguaglioPortatoNelNuovo
{
    /**
     * @param  list<int>  $esercizi  gli esercizi della pagina
     * @return array<int,array{frase:string}> per esercizio che ha il conguaglio riportato
     */
    public static function per(Condominio $condominio, array $esercizi): array
    {
        if ($esercizi === []) {
            return [];
        }
        $righe = ChiusuraEsercizio::query()->where('condominio_id', $condominio->id)->whereIn('esercizio_id', $esercizi)
            ->where('stato', ChiusuraEsercizio::APPROVATA)->whereNotNull('riportata_il')->with('esercizio', 'nuovoEsercizio')->get();
        $fuori = [];
        foreach ($righe as $c) {
            // L'esercizio dove sono andati i saldi del riporto: il nuovo, o l'in corso di allora se il nuovo era già approvato (1309).
            $doveId = DB::table('saldi')->where('chiusura_id', $c->id)->orderBy('id')->value('esercizio_id');
            $dove = $doveId !== null ? \App\Models\Esercizio::find($doveId) : $c->nuovoEsercizio;
            $protocollo = DB::table('scritture_contabili')->where('chiusura_id', $c->id)->orderBy('id')->value('numero_protocollo');
            if ($dove === null) {
                continue;
            }
            $anno = AperturaDellEsercizio::anno($dove);
            $frase = 'Conguaglio portato ' . (preg_match('/^\d{4}$/', $anno) === 1 ? 'nel ' . $anno : 'in ' . $anno) . ' il ' . $c->riportata_il->format('d/m/Y');
            if ($c->nuovoEsercizio !== null && (int) $dove->id !== (int) $c->nuovoEsercizio->id && $protocollo) {
                $frase .= ', scrittura ' . $protocollo;
            }
            $fuori[(int) $c->esercizio_id] = ['frase' => $frase];
        }

        return $fuori;
    }
}
