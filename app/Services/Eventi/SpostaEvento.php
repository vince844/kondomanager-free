<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Eventi;

use App\Models\EccezioneEvento;
use App\Models\Evento;
use App\Services\EventoService;
use App\Services\RegistroModifiche\FormatoDelValore;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use Carbon\CarbonImmutable;
use DateTime;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Recurr\Rule;

/**
 * Sposta un evento dell'agenda, o ne cambia la durata, dal calendario (Coda 1055): cambiano solo le date, il resto dell'evento resta com'è.
 *
 * - **Un evento singolo** prende le date nuove.
 * - **Una data di una serie** («solo questo») si stacca dalla serie come dal modulo ({@see EventoService::handleSingleOccurrenceUpdate()}).
 * - **Tutta la serie** si sposta dello stesso tanto: la prima data, i giorni della settimana, la fine della ripetizione, e anche le date tolte. Le date
 *   tolte si confrontano con l'ora al secondo (`RecurrenceService::isNotException`): se restassero dov'erano, tornerebbero nell'agenda.
 *
 * Le ore dell'agenda si salvano come si leggono, quindi qui non si converte nessun fuso.
 */
class SpostaEvento
{
    private const GIORNI = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

    public function __construct(private readonly EventoService $eventi) {}

    /**
     * @throws SerieDaCambiareDalModulo quando la serie spostata non sarebbe più la stessa
     */
    public function sposta(Evento $evento, CarbonImmutable $inizio, CarbonImmutable $fine, ?string $modo = null, ?CarbonImmutable $data = null): void
    {
        $serie = $evento->recurrence_id !== null;
        $prima = $serie ? $data : CarbonImmutable::parse($evento->start_time);
        $durata = (int) CarbonImmutable::parse($evento->start_time)->diffInSeconds(CarbonImmutable::parse($evento->end_time ?? $evento->start_time));
        $parole = self::parole($prima, $prima->addSeconds($durata), $inizio, $fine, $serie && $modo === 'all');

        DB::transaction(function () use ($evento, $serie, $modo, $prima, $inizio, $fine, $parole) {
            if (! $serie) {
                $this->eventi->updateSingleEvent($evento, ['start_time' => $inizio, 'end_time' => $fine]);
            } elseif ($modo === 'all') {
                $this->tuttaLaSerie($evento, $prima, $inizio, $fine);
            } else {
                $this->unaData($evento, $prima, $inizio, $fine);
            }

            // Decisione 547: lo spostamento di una persona è una riga del registro delle modifiche, come dal modulo.
            RegistroModifiche::gesto(GestiDelRegistro::agenda($evento, $parole));
        });
    }

    private function unaData(Evento $evento, CarbonImmutable $data, CarbonImmutable $inizio, CarbonImmutable $fine): void
    {
        // Due richieste uguali (un doppio invio) staccherebbero due volte la stessa data.
        $giaStaccata = EccezioneEvento::query()->where('evento_id', $evento->id)->where('exception_date', $data->toDateTimeString())->exists();
        if ($giaStaccata) {
            return;
        }

        $this->eventi->handleSingleOccurrenceUpdate($evento, [
            'title' => $evento->title,
            'description' => $evento->description,
            'note' => $evento->note,
            'category_id' => $evento->category_id,
            'start_time' => $inizio,
            'end_time' => $fine,
            'occurrence_date' => $data->toDateTimeString(),
            'condomini_ids' => $evento->condomini()->pluck('condomini.id')->all(),
            'anagrafiche' => $evento->anagrafiche()->pluck('anagrafiche.id')->all(),
        ]);
    }

    private function tuttaLaSerie(Evento $evento, CarbonImmutable $data, CarbonImmutable $inizio, CarbonImmutable $fine): void
    {
        $secondi = (int) $data->diffInSeconds($inizio);
        $giorni = (int) $data->startOfDay()->diffInDays($inizio->startOfDay());
        $primaData = CarbonImmutable::parse($evento->start_time)->addSeconds($secondi);

        $evento->update(['start_time' => $primaData, 'end_time' => $primaData->addSeconds((int) $inizio->diffInSeconds($fine))]);

        if ($secondi === 0) {
            return;
        }

        $ricorrenza = $evento->ricorrenza;
        $fuso = new DateTimeZone(config('app.timezone'));
        $regola = new Rule($ricorrenza->rrule, null, null, config('app.timezone'));
        $regola->setStartDate(new DateTime($primaData->toDateTimeString(), $fuso));

        $cambi = [];
        if ($regola->getByDay()) {
            $giorniNuovi = self::giorniSpostati($regola->getByDay(), $giorni, (int) $regola->getInterval());
            $regola->setByDay($giorniNuovi);
            $cambi['by_day'] = $giorniNuovi;
        }
        if ($regola->getByMonthDay()) {
            $regola->setByMonthDay([$primaData->day]);
            $cambi['by_month_day'] = $primaData->day;
        }
        if ($regola->getUntil()) {
            // «Fino al» è un giorno intero: si sposta di giorni. Una fine messa all'ora di una data («questo e quelli dopo») si sposta con l'ora.
            $fino = CarbonImmutable::parse($regola->getUntil()->format('Y-m-d H:i:s'));
            $fino = $fino->format('H:i') === '23:59' ? $fino->addDays($giorni) : $fino->addSeconds($secondi);
            $regola->setUntil(new DateTime($fino->toDateTimeString(), $fuso));
            $cambi['until'] = $fino;
        }

        $ricorrenza->update($cambi + ['rrule' => $regola->getString()]);

        foreach (EccezioneEvento::query()->where('evento_id', $evento->id)->get() as $eccezione) {
            $eccezione->update(['exception_date' => $eccezione->exception_date->addSeconds($secondi)]);
        }
    }

    /**
     * I giorni della settimana spostati di N. Una serie ogni due o più settimane, in più giorni, di cui solo alcuni passano alla settimana dopo (o prima),
     * non è più «ogni N settimane in questi giorni»: quella si cambia dal modulo. Lo stesso per «il primo lunedì del mese».
     *
     * @param  list<string>  $giorni
     * @return list<string>
     */
    private static function giorniSpostati(array $giorni, int $di, int $ogni): array
    {
        $posti = [];
        $settimane = [];
        foreach ($giorni as $giorno) {
            $posto = array_search($giorno, self::GIORNI, true);
            if ($posto === false) {
                throw new SerieDaCambiareDalModulo();
            }
            $settimane[] = (int) floor(($posto + $di) / 7);
            $posti[] = (($posto + $di) % 7 + 7) % 7;
        }
        if ($ogni > 1 && count(array_unique($settimane)) > 1) {
            throw new SerieDaCambiareDalModulo();
        }
        sort($posti);

        return array_map(fn (int $posto) => self::GIORNI[$posto], $posti);
    }

    /** La riga del registro: il giorno se è cambiato, altrimenti l'ora, altrimenti la fine. */
    private static function parole(CarbonImmutable $primaInizio, CarbonImmutable $primaFine, CarbonImmutable $inizio, CarbonImmutable $fine, bool $tutta): string
    {
        $giorno = fn (CarbonImmutable $quando) => (string) FormatoDelValore::testo($quando, 'data');

        $parole = match (true) {
            ! $primaInizio->isSameDay($inizio) => "Spostato: dal {$giorno($primaInizio)} al {$giorno($inizio)}",
            ! $primaInizio->equalTo($inizio) => "Spostato: il {$giorno($inizio)}, dalle {$primaInizio->format('H:i')} alle {$inizio->format('H:i')}",
            ! $primaFine->isSameDay($fine) => "Cambiata la fine: dal {$giorno($primaFine)} al {$giorno($fine)}",
            default => "Cambiata la fine: il {$giorno($fine)}, dalle {$primaFine->format('H:i')} alle {$fine->format('H:i')}",
        };

        return $tutta ? "{$parole}, con tutte le ripetizioni" : $parole;
    }
}
