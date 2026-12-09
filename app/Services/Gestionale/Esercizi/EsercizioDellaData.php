<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Enums\NaturaStorno;
use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Exceptions\Gestionale\NessunEsercizioInCorsoException;
use App\Exceptions\Gestionale\PiuEserciziInCorsoException;
use App\Exceptions\Gestionale\RifiutoDellEsercizioDellaData;
use App\Helpers\DateHelper;
use App\Models\Esercizio;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * L'esercizio della data (progetto dell'apertura, sezione 2): data una data e un condominio, l'esercizio che riceve la registrazione, o la ragione per cui
 * non c'è. Uno solo, al posto dei doppioni che ogni pagina ha oggi (la tabella stato × azione ne conta sette); chi scrive lo chiama nella tappa 2.
 *
 * L'ordine (decisione 1121):
 * - (a) la data è nell'esercizio in corso: l'in corso. Con più di un esercizio in corso nello stesso condominio (la migrazione dei quattro momenti lo
 *   impedisce, l'importatore no) la data va in quello che la contiene, se è uno solo; fuori da tutti, o dentro più di uno, si rifiuta con i nomi, invece
 *   di scegliere in silenzio il più recente (scettico della tappa 1, B3);
 * - (b) la data è dopo la fine dell'in corso: rifiuto «apri il 2027» (1095), **prima** di cercare un altro esercizio di quella data. Un 2027 bloccato o
 *   terminato che c'è già non la riceve: senza (b) le registrazioni del 2027 cadrebbero lì, o nel 2026 con la loro data;
 * - (c) la data è in un esercizio terminato: il terminato, alla sua data; fra più terminati sovrapposti il più recente (scettico M1);
 * - (d) la data è in un esercizio approvato o bloccato, prima del primo esercizio (1111) o in un buco fra due esercizi (scettico A5): l'in corso, con la data
 *   più tarda fra quella del documento e il primo giorno dell'in corso (1096); il documento tiene la sua;
 * - (e) il condominio non ha un esercizio in corso: rifiuto con una frase sua. Una data in un terminato va comunque al terminato (c), che non chiede l'in
 *   corso.
 *
 * Le date si confrontano come giorni, estremi compresi, in PHP: su SQLite una data scritta con l'ora («2026-01-01 00:00:00») confrontata come testo
 * con «2026-01-01» sarebbe dopo (scettico del progetto, basso 9). «Oggi» è il giorno dell'amministratore, a Roma (basso 8).
 */
final class EsercizioDellaData
{
    /** @throws EsercizioDaAprireException (b) @throws NessunEsercizioInCorsoException (e) @throws PiuEserciziInCorsoException (a), più di un in corso */
    public static function per(int $condominioId, string|DateTimeInterface $data): EsitoDellaData
    {
        $giorno = self::giorno($data);
        $esercizi = Esercizio::query()->where('condominio_id', $condominioId)->get();
        $tuttiInCorso = $esercizi->filter(fn (Esercizio $e) => $e->inCorso());
        // Più di un in corso (scettico della tappa 1, B3): la data va nell'in corso che la contiene, se è uno solo; altrimenti non si sceglie in silenzio
        // il più recente, lo si dice, con i nomi.
        if ($tuttiInCorso->count() > 1) {
            $conLaData = $tuttiInCorso->filter(fn (Esercizio $e) => self::contiene($e, $giorno));
            if ($conLaData->count() !== 1) {
                throw new PiuEserciziInCorsoException($tuttiInCorso->sortBy(fn (Esercizio $e) => self::inizio($e))->values());
            }

            return new EsitoDellaData($conLaData->first(), EsitoDellaData::IN_CORSO, $giorno, $giorno, $conLaData->first());
        }
        $inCorso = $tuttiInCorso->first();

        // (a) e (b): l'in corso, o il rifiuto oltre la sua fine.
        if ($inCorso !== null) {
            if (self::contiene($inCorso, $giorno)) {
                return new EsitoDellaData($inCorso, EsitoDellaData::IN_CORSO, $giorno, $giorno, $inCorso);
            }
            if ($giorno > self::fine($inCorso)) {
                throw EsercizioDaAprireException::perLaData($inCorso, $giorno);
            }
        }

        // (c) Un terminato che contiene la data: il più recente.
        $terminato = self::piuRecente($esercizi->filter(fn (Esercizio $e) => $e->terminato() && self::contiene($e, $giorno)));
        if ($terminato !== null) {
            return new EsitoDellaData($terminato, EsitoDellaData::TERMINATO, $giorno, $giorno, $terminato);
        }

        // (e) Senza l'in corso non c'è dove scrivere.
        if ($inCorso === null) {
            throw new NessunEsercizioInCorsoException();
        }

        // (d) Nell'in corso, al più presto al suo primo giorno.
        $nelGiornale = max($giorno, self::inizio($inCorso));
        $chiuso = self::piuRecente($esercizi->filter(fn (Esercizio $e) => $e->chiusoAllaScrittura() && self::contiene($e, $giorno)));
        if ($chiuso !== null) {
            return new EsitoDellaData($inCorso, EsitoDellaData::RETTIFICA, $nelGiornale, $giorno, $chiuso);
        }
        $primoGiorno = $esercizi->map(fn (Esercizio $e) => self::inizio($e))->min();
        $regola = $giorno < $primoGiorno ? EsitoDellaData::PRIMA_DEL_PRIMO : EsitoDellaData::FUORI_DA_OGNI_ESERCIZIO;

        return new EsitoDellaData($inCorso, $regola, $nelGiornale, $giorno, null);
    }

    /** L'esercizio di oggi: il giorno dell'amministratore, a Roma (alle 00:30 del 01/01 il server in UTC è ancora al 31/12). */
    public static function oggi(int $condominioId): EsitoDellaData
    {
        return self::per($condominioId, DateHelper::oggiUtente());
    }

    /**
     * Dove va lo storno o la correzione di una registrazione che c'è già (compito della tappa 2, «la data giusta»; decisione 1099, scettico della tappa 1,
     * M1): con «versamento tornato» (il denaro è tornato davvero) la data di oggi; con «registrazione sbagliata», o senza natura, la data dell'originale.
     * Sempre attraverso il servizio, non solo quando l'anno dell'originale è chiuso: l'errore del 2026 terminato resta nel 2026 alla data dell'originale,
     * il versamento tornato il 15/01/2027 va nel 2027 al 15/01, l'errore di un anno bloccato va nell'in corso al suo primo giorno (1096).
     *
     * @throws RifiutoDellEsercizioDellaData
     */
    public static function perLoStorno(int $condominioId, ?NaturaStorno $natura, string|DateTimeInterface|null $dataOriginale, ?string $oggi = null): EsitoDellaData
    {
        $oggi ??= DateHelper::oggiUtente();

        return self::per($condominioId, $natura === NaturaStorno::VERSAMENTO_TORNATO || $dataOriginale === null ? $oggi : $dataOriginale);
    }

    /**
     * Il giorno di una data, Y-m-d: di una stringa si tiene il giorno anche se ha l'ora; un oggetto si porta prima nel fuso dell'amministratore (Roma):
     * un `now()` in UTC alle 00:30 di Roma del 01/01 è il 01/01, non il 31/12 (scettico della tappa 1, B4).
     */
    private static function giorno(string|DateTimeInterface $data): string
    {
        return $data instanceof DateTimeInterface
            ? CarbonImmutable::instance($data)->setTimezone((string) config('app.user_timezone', 'Europe/Rome'))->format('Y-m-d')
            : CarbonImmutable::parse($data)->toDateString();
    }

    private static function inizio(Esercizio $e): string
    {
        return $e->data_inizio->toDateString();
    }

    private static function fine(Esercizio $e): string
    {
        return $e->data_fine->toDateString();
    }

    private static function contiene(Esercizio $e, string $giorno): bool
    {
        return self::inizio($e) <= $giorno && $giorno <= self::fine($e);
    }

    /** Il più recente: la data di inizio più tarda, a pari data l'ultimo scritto (la regola di `Esercizio::apertoPiuRecente`). */
    private static function piuRecente(Collection $esercizi): ?Esercizio
    {
        return $esercizi->sortByDesc(fn (Esercizio $e) => self::inizio($e) . sprintf('|%020d', $e->id))->first();
    }
}
