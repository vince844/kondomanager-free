<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Models\Esercizio;

/**
 * Che cosa dice `EsercizioDellaData` per una data: l'esercizio dove la registrazione va, la regola che l'ha scelto, la data che la registrazione ha nel
 * giornale e quella del documento. Le due date sono diverse solo quando la data del documento cade fuori dagli esercizi che ricevono registrazioni e la
 * registrazione va nell'in corso, al suo primo giorno (decisioni 1096, 1111, 1121 (d)).
 */
final class EsitoDellaData
{
    /** La data cade nell'esercizio in corso (1081). */
    public const IN_CORSO = 'in_corso';

    /** La data cade in un esercizio terminato: la registrazione va lì, alla sua data (1081, 1102). */
    public const TERMINATO = 'terminato';

    /** La data cade in un esercizio approvato o bloccato: la registrazione è una rettifica nell'in corso, al suo primo giorno (1096). */
    public const RETTIFICA = 'rettifica';

    /** La data viene prima del primo esercizio: va nell'in corso come una pregressa, al suo primo giorno (1111). */
    public const PRIMA_DEL_PRIMO = 'prima_del_primo';

    /** La data cade in un buco fra due esercizi: va nell'in corso, al suo primo giorno (1121 (d), scettico del progetto A5). */
    public const FUORI_DA_OGNI_ESERCIZIO = 'fuori_da_ogni_esercizio';

    public function __construct(
        /** L'esercizio dove la registrazione va: l'in corso o un terminato. */
        public readonly Esercizio $esercizio,
        public readonly string $regola,
        /** La data della registrazione nel giornale, Y-m-d. */
        public readonly string $dataNelGiornale,
        /** La data del documento, Y-m-d: la registrazione la tiene (1096). */
        public readonly string $dataDelDocumento,
        /** L'esercizio che contiene la data del documento, se ce n'è uno: per una rettifica è l'approvato o il bloccato. */
        public readonly ?Esercizio $esercizioDellaData,
    ) {}

    /** Se la data nel giornale non è quella del documento. */
    public function spostata(): bool
    {
        return $this->dataNelGiornale !== $this->dataDelDocumento;
    }

    /**
     * Dove è andata una registrazione spostata, detto a chi l'ha appena salvata (1.13.0-beta.2, la (dd) della prova insieme): «Il 15/06/2025 è
     * nell'«Esercizio 2025», che è bloccato: la registrazione è andata nell'«Esercizio 2026» al 01/01/2026; il documento tiene il 15/06/2025.» `null`
     * se non è spostata.
     */
    public function fraseDelloSpostamento(string $che = 'la registrazione è andata'): ?string
    {
        if (! $this->spostata()) {
            return null;
        }
        $gg = fn (string $d) => \Carbon\Carbon::parse($d)->format('d/m/Y');
        $dove = $this->esercizioDellaData
            ? 'è nell\'«' . $this->esercizioDellaData->nome . '», che è ' . Esercizio::statoInParole($this->esercizioDellaData->stato)
            : 'non è in nessun esercizio';

        return 'Il ' . $gg($this->dataDelDocumento) . ' ' . $dove . ': ' . $che . ' nell\'«' . $this->esercizio->nome . '» al '
            . $gg($this->dataNelGiornale) . '; il documento tiene il ' . $gg($this->dataDelDocumento) . '.';
    }
}
