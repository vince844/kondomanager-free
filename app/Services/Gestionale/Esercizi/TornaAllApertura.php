<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\AperturaRifiutataException;
use App\Models\Condominio;
use Illuminate\Http\Request;

/**
 * «Torna all'apertura del 2027» (1.13.0-beta.2, decisione 1229 (1)): i collegamenti del passo 1 del wizard portano a una pagina dello stesso condominio
 * con `dall_apertura=1` nell'indirizzo (lo aggiunge la pagina del wizard, `conIlRitorno`), e l'intestazione comune (`PageHeaderGuide`) mostra il pulsante per tornare al wizard al posto di «Indietro».
 * Il segno non porta dati: l'indirizzo dell'apertura e il nome dell'esercizio si calcolano qui, dal condominio della pagina.
 */
final class TornaAllApertura
{
    public const SEGNO = 'dall_apertura';

    /** @return array{href: string, etichetta: string}|null */
    public static function per(Request $request): ?array
    {
        if (! $request->isMethod('GET') || $request->query(self::SEGNO) !== '1') {
            return null;
        }
        $condominio = $request->route('condominio');
        if (! $condominio instanceof Condominio) {
            return null;
        }
        try {
            $uscente = AperturaDellEsercizio::uscente($condominio);
            $prossimo = AperturaDellEsercizio::prossimo($uscente, AperturaDellEsercizio::esistente($uscente));
        } catch (AperturaRifiutataException) {
            return null;
        }

        return ['href' => route('admin.gestionale.esercizi.apertura', ['condominio' => $condominio->id], false), 'etichetta' => 'Torna all\'apertura del ' . $prossimo['etichetta']];
    }
}
