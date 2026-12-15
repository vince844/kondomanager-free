<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\StatoPianoRate;
use App\Helpers\DateHelper;
use App\Models\Esercizio;
use App\Models\Gestionale\RataQuote;
use App\Models\Gestione;
use App\Services\Gestionale\Incassi\OrdineImputazione;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dove può andare l'acconto di una persona che non ha quote nella sua gestione (Coda 1078, decisione 1358): le gestioni aperte del condominio dove la
 * persona ha quote, e per ognuna le rate emesse che l'acconto pagherebbe, nell'ordine di «Nuovo incasso» ({@see OrdineImputazione::rateAperte()}).
 *
 * È la lettura della finestra «Sposta l'acconto» e delle regole di {@see \App\Actions\Gestionale\Movimenti\SpostaAccontoAction}: la finestra e l'azione
 * guardano le stesse rate, così ciò che la finestra propone è ciò che l'azione scrive.
 */
final class DestinazioniDellAcconto
{
    public function __construct(private readonly AccontiDellePersone $acconti, private readonly OrdineImputazione $ordine) {}

    /**
     * Le gestioni aperte del condominio: quelle legate a un esercizio in corso, e le straordinarie ancora in corso (senza fine, o con la fine da venire).
     * Una gestione spenta (`attiva` falso) non riceve niente.
     *
     * @return Collection<int, array{id:int, nome:string, tipo:string, esercizio:?string}>  per id
     */
    public function gestioniAperte(int $condominioId): Collection
    {
        $oggi = DateHelper::oggiUtente();
        $inCorso = Esercizio::where('condominio_id', $condominioId)->orderBy('data_inizio')->get()->filter(fn (Esercizio $e) => $e->inCorso());
        $legate = $inCorso->isEmpty() ? collect() : DB::table('esercizio_gestione')->whereIn('esercizio_id', $inCorso->pluck('id'))->get(['gestione_id', 'esercizio_id'])
            ->groupBy('gestione_id')->map(fn ($g) => $inCorso->firstWhere('id', (int) $g->first()->esercizio_id)?->nome);

        return Gestione::where('condominio_id', $condominioId)->where('attiva', true)->orderBy('nome')->get()
            ->filter(fn (Gestione $g) => $legate->has($g->id) || ($g->tipo !== 'ordinaria' && ($g->data_fine === null || $g->data_fine->toDateString() >= $oggi)))
            ->mapWithKeys(fn (Gestione $g) => [(int) $g->id => ['id' => (int) $g->id, 'nome' => (string) $g->nome, 'tipo' => (string) $g->tipo, 'esercizio' => $legate->get($g->id)]]);
    }

    /**
     * Le destinazioni possibili dell'acconto della persona in una gestione: le gestioni aperte, diverse da quella dell'acconto, dove ha quote.
     *
     * @return list<array{gestione_id:int, nome:string, esercizio:?string, rate_non_emesse:bool, rifiuto:?string, da_pagare:int, rate:list<array<string, mixed>>}>
     */
    public function per(int $condominioId, int $anagraficaId, string $nomePersona, int $gestioneDellAcconto, ?string $alla = null): array
    {
        $conQuote = $this->acconti->gestioniConQuote($condominioId, [$anagraficaId])[$anagraficaId] ?? [];
        $righe = [];
        foreach ($this->gestioniAperte($condominioId) as $g) {
            if ($g['id'] === $gestioneDellAcconto || ! in_array($g['id'], $conQuote, true)) {
                continue;
            }
            $rate = $this->rateDaPagare($condominioId, $anagraficaId, $g['id'], $alla);
            $nonEmesse = $this->haRateNonEmesse($condominioId, $anagraficaId, $g['id']);
            $righe[] = [
                'gestione_id' => $g['id'], 'nome' => $g['nome'], 'esercizio' => $g['esercizio'],
                'rate_non_emesse' => $nonEmesse,
                'rifiuto' => $rate === [] && $nonEmesse ? self::fraseRateNonEmesse($g['nome'], $nomePersona) : null,
                'da_pagare' => (int) array_sum(array_column($rate, 'residuo')),
                'rate' => $rate,
            ];
        }

        return $righe;
    }

    /** «In {gestione} {nome} ha rate non ancora emesse: emettile prima, poi sposta l'acconto.» */
    public static function fraseRateNonEmesse(string $gestione, string $persona): string
    {
        return "In {$gestione} {$persona} ha rate non ancora emesse: emettile prima, poi sposta l'acconto.";
    }

    /**
     * Le quote emesse della persona nella gestione con ancora qualcosa da pagare, nell'ordine in cui l'acconto le paga: quello delle rate di «Nuovo
     * incasso» (per scadenza), e dentro una rata per id della quota. Niente quote di una rata che una chiusura ha portato nel nuovo (`chiusura_id`).
     *
     * Con `$alla` (decisione 1381, Coda 1092) le rate sono quelle del giorno dello spostamento: anche quelle che oggi risultano pagate da un versamento con una
     * data dopo, che si può rimettere in ordine; la riga lo dice con `pagata_dopo`.
     *
     * @return list<array{rata_id:int, rata_quote_id:int, numero:int, piano:string, scadenza:string, importo:int, residuo:int, pagata_dopo:bool}>
     */
    public function rateDaPagare(int $condominioId, int $anagraficaId, int $gestioneId, ?string $alla = null): array
    {
        $rate = collect($this->ordine->rateAperte($condominioId, $anagraficaId, $alla))
            ->filter(fn (array $r) => $r['emessa'] && (int) $r['gestione_id'] === $gestioneId)->values();
        if ($rate->isEmpty()) {
            return [];
        }
        $dopo = $alla === null ? [] : app(\App\Services\Gestionale\Incassi\OrdineDelleDate::class)->pagatoDopo($condominioId, $anagraficaId, $alla);
        $quote = RataQuote::query()->with('rata.pianoRate:id,nome')->where('anagrafica_id', $anagraficaId)->whereIn('rata_id', $rate->pluck('rata_id')->all())
            ->whereNotNull('scrittura_contabile_id')->whereNull('chiusura_id')->where('importo', '>', 0)
            ->where(fn ($q) => $q->whereRaw('importo - importo_pagato > 0')->when($dopo !== [], fn ($q) => $q->orWhereIn('id', array_keys($dopo))))
            ->orderBy('id')->get()->groupBy('rata_id');

        // Una rata si paga fino a quanto resta davvero da pagare (`aperto` di `rateAperte`, il netto con le quote a credito della stessa rata), non fino
        // al residuo di ogni quota: con una quota di € 300,00 e una a credito di − € 100,00 l'acconto ne paga € 200,00 (scettico della Coda 1078, 3).
        $righe = [];
        foreach ($rate as $r) {
            $resta = (int) $r['aperto'];
            foreach ($quote->get($r['rata_id'], collect()) as $q) {
                $residuo = min((int) $q->importo - ((int) $q->importo_pagato - (int) ($dopo[(int) $q->id] ?? 0)), $resta);
                if ($residuo <= 0) {
                    break;
                }
                $righe[] = [
                    'rata_id' => (int) $q->rata_id, 'rata_quote_id' => (int) $q->id, 'numero' => (int) $r['numero_rata'], 'piano' => (string) ($q->rata?->pianoRate?->nome ?? ''),
                    'scadenza' => (string) $r['scadenza'], 'importo' => (int) $q->importo, 'residuo' => $residuo,
                    'pagata_dopo' => (int) ($dopo[(int) $q->id] ?? 0) > 0,
                ];
                $resta -= $residuo;
            }
        }

        return $righe;
    }

    /**
     * Quanto lo spostamento paga su ogni rata, come lo scrive {@see \App\Actions\Gestionale\Movimenti\SpostaAccontoAction}: le quote nell'ordine della
     * finestra, ognuna fino al suo residuo.
     *
     * @param  list<array{rata_id:int, residuo:int}>  $rate  le righe di {@see rateDaPagare()}
     * @return array<int, int> centesimi per rata
     */
    public static function distribuzione(array $rate, int $importoCents): array
    {
        $esito = [];
        $resto = $importoCents;
        foreach ($rate as $r) {
            if ($resto <= 0) {
                break;
            }
            $x = min($resto, (int) $r['residuo']);
            if ($x > 0) {
                $esito[(int) $r['rata_id']] = ($esito[(int) $r['rata_id']] ?? 0) + $x;
                $resto -= $x;
            }
        }
        ksort($esito);

        return $esito;
    }

    /** Se la persona ha nella gestione una quota di un piano approvato ancora da emettere (con qualcosa da chiedere): la rata non esiste ancora sul giornale. */
    public function haRateNonEmesse(int $condominioId, int $anagraficaId, int $gestioneId): bool
    {
        return RataQuote::query()->where('anagrafica_id', $anagraficaId)->whereNull('scrittura_contabile_id')->whereNull('chiusura_id')->where('importo', '>', 0)
            ->whereHas('rata.pianoRate', fn ($p) => $p->where('condominio_id', $condominioId)->where('gestione_id', $gestioneId)->where('stato', StatoPianoRate::APPROVATO->value))
            ->exists();
    }
}
