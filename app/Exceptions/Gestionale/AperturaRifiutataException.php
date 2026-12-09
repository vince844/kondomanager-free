<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Exceptions\Gestionale;

use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * L'apertura del nuovo esercizio che non si fa (1.13.0-beta.2, tappa 3): la pagina e il clic tornano all'elenco degli esercizi con una frase, senza
 * scrivere niente. Tre casi: il condominio non ha nessun esercizio (o ne ha più d'uno in corso), il giorno dopo la fine dell'in corso non è ancora arrivato
 * (decisione 1094), il nuovo esercizio è già aperto (il secondo clic, S38).
 *
 * `livello` è il tipo del messaggio flash: `warning` per ciò che ferma, `info` per il secondo clic, che non ha niente da fare.
 */
final class AperturaRifiutataException extends RuntimeException
{
    public function __construct(string $messaggio, public readonly string $livello = 'warning')
    {
        parent::__construct($messaggio);
    }

    /**
     * Il condominio senza nessun esercizio. Senza un esercizio in corso l'apertura parte dall'ultimo (decisione 1219); senza nessuno non c'è da dove
     * partire: il primo nasce con il condominio o con l'importazione (1216, 1177).
     */
    public static function senzaEsercizi(): self
    {
        return new self('Il condominio non ha nessun esercizio: il primo nasce con il condominio o con l\'importazione.');
    }

    /** @param  Collection<int, Esercizio>  $inCorso */
    public static function piuDiUnInCorso(Collection $inCorso): self
    {
        $nomi = $inCorso->map(fn (Esercizio $e) => '«' . $e->nome . '»')->values()->all();
        $ultimo = array_pop($nomi);

        return new self('Il condominio ha ' . $inCorso->count() . ' esercizi in corso, ' . implode(', ', $nomi) . ' e ' . $ultimo
            . ': l\'apertura parte da un esercizio in corso solo, e il programma non sceglie quale.');
    }

    /** Decisione 1094: il nuovo esercizio si apre dal giorno dopo la fine dell'in corso. La data della fine non si ripete: è il giorno prima di `$dal`. */
    public static function nonAncora(Esercizio $uscente, string $nome, string $dal): self
    {
        return new self(ucfirst(AperturaDellEsercizio::nominato($nome)) . ' si apre dal ' . CarbonImmutable::parse($dal)->format('d/m/Y')
            . ', il giorno dopo la fine ' . AperturaDellEsercizio::nominato((string) $uscente->nome, 'del') . ', che è ' . Esercizio::statoInParole($uscente->stato) . '.');
    }

    /** Il secondo clic (S38): il nuovo esercizio è già quello in corso. */
    public static function giaAperto(Esercizio $inCorso): self
    {
        return new self(ucfirst(AperturaDellEsercizio::nominato((string) $inCorso->nome)) . ' è già aperto: è l\'esercizio in corso. Non è cambiato niente.', 'info');
    }
}
