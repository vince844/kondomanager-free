<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Eventi;

use App\Helpers\DateHelper;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Services\RecurrenceService;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * L'agenda dello studio, come la mostra la pagina «Agenda» (decisione 935).
 *
 * - **Le righe.** Gli eventi vengono da `RecurrenceService` (gli eventi singoli più le date delle serie), con le sue regole
 *   su chi vede che cosa. I promemoria della scadenza di una rata (`scadenza_rata_condomino`, uno per condòmino) diventano
 *   **una riga per rata e piano**, con le persone e gli importi dentro: prima la rata 12 del 05/12 erano 11 righe uguali.
 * - **Le card.** «Prossimi 60 giorni», «Scaduti negli ultimi 7 giorni», «Entro 7 giorni», «Entro 30 giorni», contate a
 *   giorni interi e sulle stesse righe dell'elenco che aprono. Prima «Scaduti» contava anche le attività nascoste dello
 *   studio (diceva 5, e l'elenco ne mostrava 0) e «30 giorni» ne contava 28.
 * - **Il periodo.** «Dal … al …» comprende tutto l'ultimo giorno (prima il «al» si fermava alla sua mezzanotte). Con
 *   «Prossimi 60 giorni» prende il posto della finestra, anche nel passato; con un'altra card la restringe.
 */
class AgendaDelloStudio
{
    public const CARD = ['tutti', 'scaduti', 'sette', 'trenta'];

    public function __construct(private readonly RecurrenceService $recurrence) {}

    /**
     * I giorni di ogni card, contati da oggi: [primo, ultimo].
     *
     * @return array{0: int, 1: int}
     */
    public static function giorni(string $card): array
    {
        return match ($card) {
            'scaduti' => [-7, -1],
            'sette' => [0, 7],
            'trenta' => [0, 30],
            default => [0, 60],
        };
    }

    /**
     * L'elenco: le righe della card scelta (e del periodo, se c'è), con i filtri del testo e delle categorie.
     *
     * @param  array<string, mixed>  $filtri
     */
    public function elenco(string $card, array $filtri, int $pagina, int $perPagina): LengthAwarePaginator
    {
        // Il giorno di Roma: fra le 00:00 e le 02:00 `today()` (UTC) è ancora ieri, e un evento di ieri finirebbe «Entro 7 giorni».
        $oggi = DateHelper::oggiUtenteImmutable();
        [$primo, $ultimo] = self::giorni($card);
        $da = $oggi->addDays($primo);
        $a = $oggi->addDays($ultimo)->endOfDay();

        // Con «Prossimi 60 giorni» il periodo scelto prende il posto della finestra, anche nel passato (come prima della
        // 935); con un'altra card la restringe.
        $sostituisce = $card === 'tutti';
        if (! empty($filtri['date_from'])) {
            $inizio = CarbonImmutable::parse($filtri['date_from'])->startOfDay();
            $da = $sostituisce ? $inizio : $da->max($inizio);
        }
        if (! empty($filtri['date_to'])) {
            $fine = CarbonImmutable::parse($filtri['date_to'])->endOfDay();
            $a = $sostituisce ? $fine : $a->min($fine);
        }

        $righe = $da->greaterThan($a) ? collect() : $this->righe($da, $a, $filtri);

        return new LengthAwarePaginator(
            $righe->forPage($pagina, $perPagina)->values(),
            $righe->count(),
            $perPagina,
            $pagina,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()],
        );
    }

    /**
     * Le righe del calendario (Coda 1055): le stesse dell'elenco nello stesso periodo, più gli eventi cominciati prima e non ancora finiti il primo giorno,
     * che nel calendario sono una barra su più giorni.
     *
     * @return Collection<int, array{evento: Evento, gruppo: array<string, mixed>|null}>
     */
    public function calendario(CarbonImmutable $da, CarbonImmutable $a): Collection
    {
        return $this->righe($da, $a, ['in_corso' => true])->values();
    }

    /**
     * I numeri delle card e delle categorie, senza i filtri della barra: una lettura sola, dal settimo giorno passato al
     * sessantesimo. Le categorie contano le righe dei «Prossimi 60 giorni», come dice il menu.
     *
     * @return array{card: array<string, int>, categorie: array<int, int>}
     */
    public function numeri(): array
    {
        $oggi = DateHelper::oggiUtenteImmutable();
        $righe = $this->righe($oggi->subDays(7), $oggi->addDays(60)->endOfDay(), [])
            ->map(fn (array $riga) => $riga + [
                'fra' => (int) $oggi->diffInDays(CarbonImmutable::parse($riga['evento']->occurs_at)->startOfDay(), false),
            ]);

        $card = [];
        foreach (self::CARD as $chiave) {
            [$primo, $ultimo] = self::giorni($chiave);
            $card[$chiave] = $righe->filter(fn (array $riga) => $riga['fra'] >= $primo && $riga['fra'] <= $ultimo)->count();
        }

        [$primo, $ultimo] = self::giorni('tutti');
        $categorie = $righe->filter(fn (array $riga) => $riga['fra'] >= $primo && $riga['fra'] <= $ultimo && $riga['evento']->category_id)
            ->countBy(fn (array $riga) => (int) $riga['evento']->category_id)
            ->all();

        return ['card' => $card, 'categorie' => $categorie];
    }

    /**
     * Le righe fra due istanti, in ordine di data: ognuna è `['evento' => Evento, 'gruppo' => array|null]`.
     *
     * @param  array<string, mixed>  $filtri
     * @return Collection<int, array{evento: Evento, gruppo: array<string, mixed>|null}>
     */
    private function righe(CarbonImmutable $da, CarbonImmutable $a, array $filtri): Collection
    {
        /** @var Collection<int, Evento> $eventi */
        $eventi = $this->recurrence->getEventsInNextDays(
            filters: array_merge($filtri, ['date_from' => $da->toDateTimeString(), 'date_to' => $a->toDateTimeString()]),
        );

        $righe = collect();
        $gruppi = [];

        // Solo ciò che cade fra i due istanti: `RecurrenceService` aggiunge le emissioni di rata da fare di qualsiasi data,
        // e le card e l'elenco devono contare le stesse righe.
        $eventi = $eventi->filter(function (Evento $evento) use ($da, $a, $filtri) {
            $quando = CarbonImmutable::parse($evento->occurs_at);
            $inCorso = ! empty($filtri['in_corso']) && $evento->end_time !== null && CarbonImmutable::parse($evento->end_time)->greaterThan($da);

            return ($quando->greaterThanOrEqualTo($da) || $inCorso) && $quando->lessThanOrEqualTo($a);
        });

        foreach ($eventi as $evento) {
            $chiave = $this->chiaveDellaRata($evento);

            if ($chiave === null) {
                $righe->push(['evento' => $evento, 'gruppo' => null]);
                continue;
            }

            if (! isset($gruppi[$chiave])) {
                $gruppi[$chiave] = $righe->count();
                $righe->push(['evento' => $evento, 'gruppo' => ['persone' => []]]);
            }

            $riga = $righe->get($gruppi[$chiave]);
            $persona = $evento->anagrafiche->first();
            $riga['gruppo']['persone'][] = [
                'evento_id' => $evento->id,
                'anagrafica_id' => $persona?->id,
                'nome' => $persona?->nome ?? '—',
                'importo' => (int) ($evento->meta['importo_originale'] ?? $evento->meta['totale_rata'] ?? 0),
            ];
            $righe->put($gruppi[$chiave], $riga);
        }

        return $this->completaIGruppi($righe);
    }

    /**
     * Rata, piano e giorno: la chiave che mette insieme i promemoria di una stessa scadenza. Gli altri eventi non ne hanno.
     */
    private function chiaveDellaRata(Evento $evento): ?string
    {
        $meta = is_array($evento->meta) ? $evento->meta : [];
        $piano = $meta['context']['piano_rate_id'] ?? null;

        if (($meta['type'] ?? null) !== 'scadenza_rata_condomino' || $piano === null) {
            return null;
        }

        return implode('|', [$piano, $meta['numero_rata'] ?? $meta['context']['rata_id'] ?? '', CarbonImmutable::parse($evento->occurs_at)->toDateString()]);
    }

    /**
     * Il totale, l'ordine alfabetico delle persone e la strada al piano rate (solo se il piano ha l'esercizio: la pagina
     * del piano lo chiede nell'indirizzo).
     *
     * @param  Collection<int, array{evento: Evento, gruppo: array<string, mixed>|null}>  $righe
     * @return Collection<int, array{evento: Evento, gruppo: array<string, mixed>|null}>
     */
    private function completaIGruppi(Collection $righe): Collection
    {
        $idPiani = $righe->filter(fn ($r) => $r['gruppo'] !== null)
            ->map(fn ($r) => (int) $r['evento']->meta['context']['piano_rate_id'])
            ->unique()->values();

        $piani = $idPiani->isEmpty()
            ? collect()
            : PianoRate::query()->whereIn('id', $idPiani)->get(['id', 'condominio_id', 'esercizio_id'])->keyBy('id');

        return $righe->map(function (array $riga) use ($piani) {
            if ($riga['gruppo'] === null) {
                return $riga;
            }

            $persone = collect($riga['gruppo']['persone'])->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
            $piano = $piani->get((int) $riga['evento']->meta['context']['piano_rate_id']);

            $riga['gruppo'] = [
                'persone' => $persone,
                'totale' => array_sum(array_column($persone, 'importo')),
                'numero_rata' => $riga['evento']->meta['numero_rata'] ?? null,
                'piano_url' => $piano && $piano->esercizio_id && $piano->condominio_id
                    ? route('admin.gestionale.esercizi.piani-rate.show', [
                        'condominio' => $piano->condominio_id,
                        'esercizio' => $piano->esercizio_id,
                        'pianoRate' => $piano->id,
                    ])
                    : null,
            ];

            return $riga;
        });
    }
}
