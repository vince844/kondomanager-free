<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Eventi;

use App\Models\EccezioneEvento;
use App\Models\Evento;
use Carbon\CarbonImmutable;
use Recurr\Frequency;
use Recurr\Rule;

/**
 * Le date eliminate di una serie restano eliminate quando «tutta la serie» si cambia dal modulo (Coda 1060).
 *
 * Una data tolta si riconosce dal giorno e dall'ora (`RecurrenceService::isNotException`), e «questo e i successivi» chiude la serie un secondo prima della
 * data scelta (`EventoController::eliminaEvento`): cambiando l'ora, le une e l'altra devono seguire la serie, altrimenti quelle date tornano nell'agenda.
 *
 * Si prende una fotografia della serie prima di cambiarla ({@see self::prima()}), e si rimettono a posto le date dopo ({@see self::riallinea()}).
 * Trascinando dal calendario ci pensa {@see SpostaEvento}, che sposta tutto dello stesso tanto; il modulo invece può cambiare anche i giorni.
 */
final class DateTolteDellaSerie
{
    private const GIORNI = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

    private function __construct(
        private readonly CarbonImmutable $inizio,
        private readonly ?string $regola,
        private readonly ?CarbonImmutable $fino,
    ) {}

    public static function prima(Evento $evento): self
    {
        $ricorrenza = $evento->ricorrenza;

        return new self(
            CarbonImmutable::parse($evento->start_time),
            $ricorrenza?->rrule,
            $ricorrenza?->until ? CarbonImmutable::parse($ricorrenza->until) : null,
        );
    }

    /**
     * «Fino al» com'è arrivato dal modulo, che conosce solo il giorno. Se il giorno è lo stesso e la serie era stata chiusa con «questo e i successivi», la
     * fine resta un secondo prima della data tolta, all'ora nuova.
     */
    public function fine(?string $scelta, string $inizioNuovo): ?string
    {
        if (empty($scelta) || $this->fino === null || ! CarbonImmutable::parse($scelta)->isSameDay($this->fino)) {
            return $scelta;
        }
        $chiusaPrimaDiUnaData = $this->fino->addSecond()->format('H:i:s') === $this->inizio->format('H:i:s');
        $primaNuova = $this->fino->setTimeFrom(CarbonImmutable::parse($inizioNuovo))->subSecond();

        // A mezzanotte un secondo prima è il giorno prima: lì la fine è già un giorno intero, e quella del modulo va bene.
        return $chiusaPrimaDiUnaData && $this->fino->format('H:i') !== '23:59' ? $primaNuova->toDateTimeString() : $scelta;
    }

    /** Le date tolte prendono l'ora nuova e restano nel loro giorno, o seguono la serie se è passata a un altro giorno. */
    public function riallinea(Evento $evento): void
    {
        $inizio = CarbonImmutable::parse($evento->start_time);
        $giorni = $this->giorniDiSpostamento($inizio, (string) $evento->ricorrenza()->value('rrule'));

        foreach (EccezioneEvento::query()->where('evento_id', $evento->id)->get() as $eccezione) {
            $tolta = CarbonImmutable::parse($eccezione->exception_date);
            // Una data con un'altra ora non toglieva già più niente: non deve ricominciare adesso.
            if ($tolta->format('H:i:s') !== $this->inizio->format('H:i:s')) {
                continue;
            }
            $eccezione->update(['recurrence_id' => $evento->recurrence_id, 'exception_date' => $tolta->addDays($giorni)->setTimeFrom($inizio)]);
        }
    }

    /**
     * Di quanti giorni si è spostata la serie intera: dal lunedì al martedì, dal 5 al 6 di ogni mese. Zero se comincia solo prima o dopo, o se i giorni sono
     * cambiati in un altro modo: allora una data tolta resta nel suo giorno.
     */
    private function giorniDiSpostamento(CarbonImmutable $inizio, string $regolaNuova): int
    {
        if (! $this->regola || $regolaNuova === '') {
            return 0;
        }
        $prima = new Rule($this->regola, null, null, config('app.timezone'));
        $dopo = new Rule($regolaNuova, null, null, config('app.timezone'));
        $giorni = (int) $this->inizio->startOfDay()->diffInDays($inizio->startOfDay());
        $passo = (int) $dopo->getInterval() * match ($dopo->getFreq()) {
            Frequency::WEEKLY => 7,
            Frequency::MONTHLY => 28,
            Frequency::YEARLY => 365,
            default => 1,
        };

        $spostata = $prima->getFreq() === $dopo->getFreq()
            && (int) $prima->getInterval() === (int) $dopo->getInterval()
            && abs($giorni) < $passo
            && self::posti($prima->getByDay(), $giorni) === self::posti($dopo->getByDay(), 0);

        return $spostata ? $giorni : 0;
    }

    /**
     * I giorni della settimana come numeri in ordine, spostati di N.
     *
     * @param  list<string>|null  $giorni
     * @return list<int>
     */
    private static function posti(?array $giorni, int $di): array
    {
        $posti = array_map(fn (string $giorno) => (((int) array_search($giorno, self::GIORNI, true) + $di) % 7 + 7) % 7, $giorni ?? []);
        sort($posti);

        return $posti;
    }
}
