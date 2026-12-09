<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\ScritturaInEsercizioChiusoException;
use App\Models\Esercizio;
use App\Models\Gestionale\RigaScrittura;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\Saldo;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * La guardia comune degli esercizi (progetto dell'apertura, sezione 2, parti 3 e 4; decisioni 1081, 1096, 1112): in un esercizio approvato o bloccato
 * non si scrive niente.
 *
 * - **L'ultima linea sui modelli:** `ScritturaContabile`, `RigaScrittura` e `Saldo` hanno il tratto `SottoLaGuardiaDegliEsercizi`, che chiama
 *   `controllaIlModello()` a ogni creazione, modifica e cancellazione (anche il ripristino, la cancellazione per sempre e `increment`/`decrement` su
 *   un'istanza, che passano da quegli eventi). La modifica guarda l'esercizio di prima e quello di dopo: spostare una registrazione dentro un anno chiuso
 *   alla scrittura, o fuori, si rifiuta (scettico del progetto, basso 11). Una riga guarda l'esercizio della sua scrittura, di prima e di dopo.
 * - **La chiamata esplicita**, `controlla()`, per le scritture che non passano dagli eventi (le operazioni in blocco, `DB::table`, i `…Quietly`): le elenca
 *   la prova che legge il codice, e ognuna la chiama nella tappa 2 con gli esercizi che tocca.
 * - **L'uscita dichiarata**, `perLeScrittureDiChiusura()`, per le scritture di chiusura della beta.3 (T-02), che si scrivono nell'anno che si chiude: vale
 *   solo dentro la funzione passata, e si richiude anche quando la funzione si ferma con un errore.
 * - **La data** (decisione 1129): una scrittura con la data, di prima o di dopo, nel periodo di un esercizio approvato o bloccato dello stesso condominio
 *   si rifiuta, qualunque sia il suo esercizio (`controllaLaData()`).
 *
 * Un rifiuto qui è un difetto, non un messaggio per la pagina: il punto che scrive doveva chiedere prima l'esercizio della data (`EsercizioDellaData`).
 * Resta nel registro degli errori, ma a chi registra arriva come un errore del modulo con la frase che dice l'esercizio, mai come «Server Error»
 * (decisione 1131, `ScritturaInEsercizioChiusoException::render`). Le scritture e i saldi cancellati in blocco, senza gli eventi, la chiedono prima
 * con `controllaLeScritture()`, `controllaLeRighe()` e `controllaISaldi()` (1.13.0-beta.2, A4).
 * La guardia non dice dove va una registrazione e non distingue la natura (una rata nuova in un terminato): sono le regole dei singoli punti (tappa 2).
 */
final class GuardiaDegliEsercizi
{
    /** Quante uscite dichiarate sono aperte (una chiusura può chiamarne un'altra). */
    private static int $usciteAperte = 0;

    private const MODELLI = [
        ScritturaContabile::class => 'la scrittura contabile',
        RigaScrittura::class => 'la riga di una scrittura',
        Saldo::class => 'il saldo',
    ];

    private const AZIONI = ['creating' => 'creazione', 'updating' => 'modifica', 'deleting' => 'cancellazione'];

    /**
     * L'uscita dichiarata per le scritture di chiusura (beta.3): dentro `$lavoro` si scrive anche in un esercizio approvato o bloccato.
     *
     * @template T
     * @param Closure(): T $lavoro
     * @return T
     */
    public static function perLeScrittureDiChiusura(Closure $lavoro): mixed
    {
        self::$usciteAperte++;
        try {
            return $lavoro();
        } finally {
            self::$usciteAperte--;
        }
    }

    /**
     * Per le scritture che non passano dagli eventi: rifiuta se uno degli esercizi è approvato o bloccato. I `null` (nessun esercizio) non contano.
     *
     * @param iterable<int|string|null> $eserciziIds
     * @param string $cosa che cosa si stava scrivendo, per il messaggio: «i saldi del piano, cancellati in blocco»
     * @throws ScritturaInEsercizioChiusoException
     */
    public static function controlla(iterable $eserciziIds, string $cosa): void
    {
        if (self::$usciteAperte > 0) {
            return;
        }
        $ids = [];
        foreach ($eserciziIds as $id) {
            if ($id !== null && $id !== '') {
                $ids[(int) $id] = true;
            }
        }
        if ($ids === []) {
            return;
        }
        $chiuso = DB::table('esercizi')->whereIn('id', array_keys($ids))->whereNotIn('stato', Esercizio::SCRIVIBILI)
            ->orderBy('data_inizio')->orderBy('id')->first(['nome', 'stato']);
        if ($chiuso !== null) {
            throw new ScritturaInEsercizioChiusoException((string) $chiuso->nome, (string) $chiuso->stato, $cosa);
        }
    }

    /**
     * `controlla()` per le scritture date per id, con gli esercizi e le date che hanno (decisione 1129): per chi le cambia o le cancella in blocco (A4).
     *
     * @param iterable<int|string> $scritturaIds
     * @throws ScritturaInEsercizioChiusoException
     */
    public static function controllaLeScritture(iterable $scritturaIds, string $cosa): void
    {
        $ids = self::interi($scritturaIds);
        if ($ids === [] || self::$usciteAperte > 0) {
            return;
        }
        $scritture = DB::table('scritture_contabili')->whereIn('id', $ids)->get(['esercizio_id', 'condominio_id', 'data_competenza']);
        self::controlla($scritture->pluck('esercizio_id'), $cosa);
        self::controllaLaData($scritture->pluck('condominio_id')->unique()->values()->all(), $scritture->pluck('data_competenza')->filter()->all(), $cosa);
    }

    /**
     * `controlla()` per le righe date per id: gli esercizi e le date delle loro scritture (A4).
     *
     * @param iterable<int|string> $rigaIds
     * @throws ScritturaInEsercizioChiusoException
     */
    public static function controllaLeRighe(iterable $rigaIds, string $cosa): void
    {
        $ids = self::interi($rigaIds);
        if ($ids === [] || self::$usciteAperte > 0) {
            return;
        }
        self::controllaLeScritture(DB::table('righe_scritture')->whereIn('id', $ids)->distinct()->pluck('scrittura_id'), $cosa);
    }

    /**
     * `controlla()` per i saldi dati per id: i loro esercizi (A4).
     *
     * @param iterable<int|string> $saldoIds
     * @throws ScritturaInEsercizioChiusoException
     */
    public static function controllaISaldi(iterable $saldoIds, string $cosa): void
    {
        $ids = self::interi($saldoIds);
        if ($ids === [] || self::$usciteAperte > 0) {
            return;
        }
        self::controlla(DB::table('saldi')->whereIn('id', $ids)->distinct()->pluck('esercizio_id'), $cosa);
    }

    /** @return list<int> */
    private static function interi(iterable $ids): array
    {
        $interi = [];
        foreach ($ids as $id) {
            if ($id !== null && $id !== '') {
                $interi[(int) $id] = (int) $id;
            }
        }

        return array_values($interi);
    }

    /**
     * L'ultima linea sui modelli: la chiama il tratto `SottoLaGuardiaDegliEsercizi` a ogni evento. Guarda l'esercizio di prima (`getOriginal`) e quello di
     * dopo; per una riga, gli esercizi delle sue scritture di prima e di dopo.
     *
     * @param string $evento `creating`, `updating` o `deleting`
     * @throws ScritturaInEsercizioChiusoException
     */
    public static function controllaIlModello(Model $modello, string $evento): void
    {
        if (self::$usciteAperte > 0) {
            return;
        }
        $cosa = (self::MODELLI[$modello::class] ?? class_basename($modello)) . ', ' . (self::AZIONI[$evento] ?? $evento);

        if ($modello instanceof RigaScrittura) {
            $scritture = array_filter([$modello->getOriginal('scrittura_id'), $modello->getAttribute('scrittura_id')], fn ($id) => $id !== null);
            if ($scritture === []) {
                return;
            }
            $esercizi = DB::table('scritture_contabili')->whereIn('id', array_map('intval', $scritture))->pluck('esercizio_id')->all();
            self::controlla($esercizi, $cosa);

            return;
        }

        self::controlla([$modello->getOriginal('esercizio_id'), $modello->getAttribute('esercizio_id')], $cosa);

        if ($modello instanceof ScritturaContabile) {
            self::controllaLaData([$modello->getOriginal('condominio_id'), $modello->getAttribute('condominio_id')],
                [$modello->getOriginal('data_competenza'), $modello->getAttribute('data_competenza')], $cosa);
        }
    }

    /**
     * La data di una scrittura, di prima e di dopo, non cade nel periodo (estremi compresi) di un esercizio approvato o bloccato dello stesso condominio,
     * qualunque sia l'esercizio della scrittura (decisione 1129, scettico della tappa 1, M5): lo stato patrimoniale somma per data su tutti gli esercizi,
     * e una scrittura dell'in corso datata nel 2026 bloccato lo cambierebbe. Che la data stia nel periodo del suo esercizio (I28) non lo guarda: lo
     * garantiscono i punti che scrivono, passando da `EsercizioDellaData`. Vale anche qui l'uscita delle scritture di chiusura.
     *
     * @param array<int|string|null> $condomini
     * @param array<mixed> $date
     * @throws ScritturaInEsercizioChiusoException
     */
    public static function controllaLaData(array $condomini, array $date, string $cosa): void
    {
        if (self::$usciteAperte > 0) {
            return;
        }
        $condomini = array_values(array_unique(array_map('intval', array_filter($condomini, fn ($id) => $id !== null && $id !== ''))));
        $giorni = [];
        foreach ($date as $d) {
            if ($d instanceof DateTimeInterface) {
                $giorni[$d->format('Y-m-d')] = true;
            } elseif (is_string($d) && $d !== '') {
                $giorni[substr($d, 0, 10)] = true;
            }
        }
        if ($condomini === [] || $giorni === []) {
            return;
        }
        $giorni = array_keys($giorni);
        sort($giorni);
        $chiuso = DB::table('esercizi')->whereIn('condominio_id', $condomini)->whereNotIn('stato', Esercizio::SCRIVIBILI)
            ->where(function ($q) use ($giorni) {
                foreach ($giorni as $g) {
                    $q->orWhere(fn ($w) => $w->whereDate('data_inizio', '<=', $g)->whereDate('data_fine', '>=', $g));
                }
            })
            ->orderBy('data_inizio')->orderBy('id')->first(['nome', 'stato', 'data_inizio', 'data_fine']);
        if ($chiuso === null) {
            return;
        }
        $dal = substr((string) $chiuso->data_inizio, 0, 10);
        $al = substr((string) $chiuso->data_fine, 0, 10);
        $giorno = collect($giorni)->first(fn (string $g) => $dal <= $g && $g <= $al) ?? $giorni[0];

        throw ScritturaInEsercizioChiusoException::perLaData((string) $chiuso->nome, (string) $chiuso->stato, $giorno, $cosa);
    }

    /**
     * Se una scrittura che c'è già si può ancora cambiare (stato, natura, righe): il suo esercizio riceve registrazioni e la sua data non cade nel periodo
     * di un esercizio approvato o bloccato (decisione 1129). È la domanda che uno storno fa prima di segnare l'originale «annullata»: se la risposta è no,
     * l'originale resta com'è e lo storno la lega con `scrittura_padre_id` (tabella stato × azione, riga X07). Non rifiuta niente.
     */
    public static function siCambia(ScritturaContabile $scrittura): bool
    {
        if (self::$usciteAperte > 0) {
            return true;
        }
        $stato = $scrittura->esercizio_id === null ? null : DB::table('esercizi')->where('id', $scrittura->esercizio_id)->value('stato');
        if (Esercizio::statoChiusoAllaScrittura($stato)) {
            return false;
        }
        try {
            self::controllaLaData([$scrittura->condominio_id], [$scrittura->data_competenza], 'la domanda');
        } catch (ScritturaInEsercizioChiusoException) {
            return false;
        }

        return true;
    }
}
