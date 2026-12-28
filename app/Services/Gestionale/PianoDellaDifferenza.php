<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Actions\PianoRate\GeneratePianoRateAction;
use App\Enums\StatoPianoRate;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoConto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Models\Immobile;
use App\Services\CalcoloQuoteService;
use App\Services\PianoRateCreatorService;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Il piano della differenza (1.13.0-beta.3, tappa 7, Coda 962, decisioni 1351 e 1352): l'assemblea alza il preventivo di una voce che un piano con le rate
 * già emesse tiene (`LaVoceSale`), e la differenza si chiede con un piano nuovo sulle **rate non ancora emesse** di quel piano, alle stesse scadenze. Il
 * piano di gennaio non cambia, nessuna quota esistente si muove; da aprile il condòmino paga la rata di oggi più la nuova, su due righe.
 *
 * - **Quando c'è la differenza:** una voce di spesa che sta, con la sua riga o con quella di un capitolo, in un piano ordinario approvato dell'esercizio con
 *   almeno una rata emessa e una non emessa, e il cui preventivo supera ciò che i piani attivi dell'esercizio le chiedono (`BudgetCoverageService`, il
 *   pianificato per esercizio). Un altro piano che la copre la fa sparire: il piano della differenza, una volta creato, è proprio quello.
 * - **Più piani con le rate emesse:** un piano alla volta. Si parte da quello che tiene più voci salite; a parità, quello con più rate non emesse, poi il più
 *   vecchio. Le voci salite tenute da un altro piano tornano nel riquadro dopo, per quel piano.
 * - **Le cifre per persona** si leggono dal motore vero: il piano si scrive in una transazione e si annulla (`anteprima`), così coincidono con quelle che
 *   `crea` genererà. Non cambia niente nel database.
 * - **Le scadenze** sono quelle delle rate non emesse del piano di partenza, anche se scritte a mano: la regola mensile dà le date alla generazione, e
 *   subito dopo ogni rata prende la scadenza corrispondente.
 * - **Il clic crea ciò che la finestra ha mostrato** (decisione 1365 (1)): la finestra rimanda l'`impronta` dell'anteprima, `crea` la rifà sul piano che
 *   scrive e, se non è la stessa (un'altra rata emessa, un preventivo o dei millesimi cambiati nel frattempo), si rifiuta e non resta niente.
 */
final class PianoDellaDifferenza
{
    public const SENZA_SALDI = false;

    /** La frase del rifiuto quando ciò che si creerebbe non è quello che la finestra ha mostrato (decisione 1365 (1)). */
    public const CIFRE_CAMBIATE = 'Le cifre sono cambiate dopo che hai aperto la finestra: chiudila e riaprila per vedere quelle di adesso.';

    /**
     * I dati del confronto per l'esercizio: il piano di partenza, le voci con la differenza, le rate non ancora emesse. Null se non c'è niente da chiedere.
     *
     * @return array{piano: PianoRate, gestione: Gestione, voci: list<array{id: int, nome: string, capitolo: ?string, differenza: int, preventivo: int, chiesto: int}>,
     *     totale: int, rate: list<array{numero: int, scadenza: string}>, chiede_ancora: int, emesse: int, totale_rate: int}|null
     */
    public static function calcola(Esercizio $esercizio, PianoConto $pianoConto): ?array
    {
        $gestione = $pianoConto->gestione;
        if ($gestione === null || $gestione->tipo !== 'ordinaria' || ! $esercizio->inCorso()) {
            return null;
        }
        $competenza = app(CompetenzaDelPiano::class);
        $piani = PianoRate::query()->where('gestione_id', $gestione->id)->where('tipo', '!=', 'straordinario')->where('stato', StatoPianoRate::APPROVATO->value)
            ->orderBy('id')->get()
            ->filter(fn (PianoRate $p) => ! $p->eDegliAddebiti() && ! $p->eDiSoliSaldi() && (int) ($competenza->esercizioDelPiano($p)?->id ?? 0) === (int) $esercizio->id);
        if ($piani->isEmpty()) {
            return null;
        }
        $rate = DB::table('rate')->whereIn('piano_rate_id', $piani->pluck('id'))->orderBy('numero_rata')->get(['piano_rate_id', 'numero_rata', 'data_scadenza', 'stato'])->groupBy('piano_rate_id');
        $piani = $piani->filter(function (PianoRate $p) use ($rate) {
            $sue = $rate->get($p->id, collect());

            return $sue->contains(fn ($r) => in_array($r->stato, ['emessa', 'chiusa'], true)) && $sue->contains(fn ($r) => $r->stato === 'bozza');
        });
        if ($piani->isEmpty()) {
            return null;
        }

        // Il preventivo contro ciò che i piani attivi dell'esercizio (o della stagione a cavallo, Coda 1366) chiedono: la differenza è per voce, sulle sole voci
        // di spesa a preventivo.
        $report = app(BudgetCoverageService::class)->analyze($gestione->fresh(), [], [],
            \App\Services\Gestionale\Esercizi\CoperturaPerEsercizio::eserciziDeiPiani($gestione, $esercizio), (int) $esercizio->id);
        $conti = Conto::query()->where('piano_conto_id', $pianoConto->id)->get()->keyBy('id');
        $candidate = [];
        foreach ($report['items'] ?? [] as $r) {
            $voce = $conti[(int) $r['id']] ?? null;
            if ($voce === null || ! $r['is_leaf'] || (int) $r['segno'] <= 0 || $r['spesa_negativa'] || self::tecnica($voce, $conti)) {
                continue;
            }
            $differenza = (int) $r['budget_teorico'] - (int) $r['pianificato'];
            if ($differenza > 0) {
                $candidate[(int) $r['id']] = ['id' => (int) $r['id'], 'nome' => (string) $r['nome'], 'capitolo' => $r['padre'] ?: null, 'differenza' => $differenza,
                    'preventivo' => (int) $r['budget_teorico'], 'chiesto' => (int) $r['pianificato']];
            }
        }
        if ($candidate === []) {
            return null;
        }
        $tenute = Conto::pianiCheBloccanoLaVoce(array_keys($candidate));
        $pianiIds = $piani->pluck('id')->map(fn ($id) => (int) $id)->all();
        $perPiano = [];
        foreach ($candidate as $id => $voce) {
            foreach (array_unique(array_map(fn (array $p) => (int) $p['id'], $tenute[$id] ?? [])) as $pianoId) {
                if (in_array($pianoId, $pianiIds, true)) {
                    $perPiano[$pianoId][] = $id;
                }
            }
        }
        if ($perPiano === []) {
            return null;
        }
        // La regola: il piano che tiene più voci salite; a parità, quello con più rate non emesse; poi il più vecchio.
        $non = fn (int $pianoId) => $rate->get($pianoId, collect())->where('stato', 'bozza')->count();
        uksort($perPiano, fn (int $a, int $b) => [count($perPiano[$b]), $non($b), $a] <=> [count($perPiano[$a]), $non($a), $b]);
        $pianoId = array_key_first($perPiano);
        $piano = $piani->firstWhere('id', $pianoId);
        $voci = array_values(array_map(fn (int $id) => $candidate[$id], $perPiano[$pianoId]));
        usort($voci, fn (array $a, array $b) => strcmp((string) $a['capitolo'], (string) $b['capitolo']) ?: strcmp($a['nome'], $b['nome']));

        $sue = $rate->get($pianoId, collect());
        $chiesto = app(CalcoloQuoteService::class)->chiestoDaQuestoPiano($piano, $gestione);
        $chiedeAncora = 0;
        foreach ($chiesto as $contoId => [$cents]) {
            if (isset($conti[$contoId]) && Conto::segnoDelTipo((string) $conti[$contoId]->tipo) > 0) {
                $chiedeAncora += (int) $cents;
            }
        }

        return [
            'piano' => $piano,
            'gestione' => $gestione,
            'voci' => $voci,
            'totale' => (int) array_sum(array_column($voci, 'differenza')),
            'rate' => $sue->where('stato', 'bozza')->values()->map(fn ($r) => ['numero' => (int) $r->numero_rata, 'scadenza' => substr((string) $r->data_scadenza, 0, 10)])->all(),
            'chiede_ancora' => $chiedeAncora,
            'emesse' => $sue->whereIn('stato', ['emessa', 'chiusa'])->count(),
            'totale_rate' => $sue->count(),
        ];
    }

    /** Il riquadro sopra la griglia del piano dei conti (bozza 3): null se non c'è differenza. */
    public static function riquadro(Esercizio $esercizio, PianoConto $pianoConto): ?array
    {
        $c = self::calcola($esercizio, $pianoConto);
        if ($c === null) {
            return null;
        }

        return [
            'anno' => self::anno($esercizio),
            'totale' => $c['totale'],
            'voci' => count($c['voci']),
            'piano' => ['id' => (int) $c['piano']->id, 'nome' => (string) $c['piano']->nome],
            'chiede_ancora' => $c['chiede_ancora'],
            'rate_non_emesse' => count($c['rate']),
        ];
    }

    /**
     * La finestra (bozza 4): il nome, le voci salite, le rate e, per ogni condòmino, la differenza, la rata nuova e la rata di oggi. Le cifre per persona
     * sono quelle del motore, in una transazione che si annulla.
     */
    public static function anteprima(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto): ?array
    {
        $c = self::calcola($esercizio, $pianoConto);
        if ($c === null) {
            return null;
        }
        $nome = self::nomePredefinito($esercizio, $c['gestione']);
        $finestra = [
            'nome' => $nome,
            'anno' => self::anno($esercizio),
            'piano' => ['id' => (int) $c['piano']->id, 'nome' => (string) $c['piano']->nome],
            'voci' => $c['voci'],
            'totale' => $c['totale'],
            'rate' => ['numero' => count($c['rate']), 'dal' => $c['rate'][0]['scadenza'], 'al' => $c['rate'][count($c['rate']) - 1]['scadenza']],
            'persone' => [],
            'ultima_diversa' => false,
            'errore' => null,
            'impronta' => null,
        ];
        DB::beginTransaction();
        try {
            $nuovo = self::scrivi($condominio, $esercizio, $c, $nome);
            $finestra = [...$finestra, ...self::persone($c, $nuovo)];
            $finestra['da_mese'] = Carbon::parse($c['rate'][0]['scadenza'])->locale('it')->translatedFormat('F');
            $finestra['impronta'] = self::impronta($c, $finestra['persone']);
        } catch (\Throwable $e) {
            $finestra['errore'] = \App\Support\Errori\MessaggioPerLaPagina::di($e, 'PianoDellaDifferenza@anteprima');
        } finally {
            DB::rollBack();
        }

        return $finestra;
    }

    /**
     * Crea il piano (nasce da approvare, come gli altri) nella transazione di chi chiama, se è quello che la finestra ha mostrato (decisione 1365 (1)): lo stesso
     * piano di partenza, le stesse voci e rate, le stesse cifre per condòmino. Le cifre per condòmino le dà il motore solo a piano scritto: si rifanno sul piano
     * appena generato e, se non sono quelle, la transazione si annulla e non resta niente.
     *
     * @param  string|null  $impronta  l'impronta di ciò che la finestra ha mostrato (`anteprima`); senza, il piano non si crea
     * @param  int|null  $pianoVisto  il piano di partenza che la finestra ha mostrato: serve solo alla frase del rifiuto
     *
     * @throws \DomainException se non c'è più niente da chiedere o il tetto sulle voci lo ferma
     * @throws ValidationException sull'`impronta` se ciò che si creerebbe non è quello che la finestra ha mostrato
     */
    public static function crea(Condominio $condominio, Esercizio $esercizio, PianoConto $pianoConto, string $nome, ?string $impronta = null, ?int $pianoVisto = null): PianoRate
    {
        return DB::transaction(function () use ($condominio, $esercizio, $pianoConto, $nome, $impronta, $pianoVisto) {
            Immobile::bloccaDelCondominio((int) $condominio->id);
            $c = self::calcola($esercizio, $pianoConto);
            if ($c === null) {
                throw new \DomainException('Non c\'è più una differenza da chiedere: il preventivo è già coperto dai piani.');
            }
            // Un altro piano di partenza o una richiesta senza l'impronta si fermano prima di scrivere.
            if ($pianoVisto !== null && $pianoVisto !== (int) $c['piano']->id) {
                throw ValidationException::withMessages(['impronta' => 'La differenza ora riguarda il piano «' . $c['piano']->nome
                    . '»: chiudi la finestra e riaprila per vedere le cifre di adesso.']);
            }
            if ($impronta === null) {
                throw ValidationException::withMessages(['impronta' => self::CIFRE_CAMBIATE]);
            }
            $piano = self::scrivi($condominio, $esercizio, $c, $nome);
            if (! hash_equals(self::impronta($c, self::persone($c, $piano)['persone']), $impronta)) {
                throw ValidationException::withMessages(['impronta' => self::CIFRE_CAMBIATE]);
            }

            return $piano;
        });
    }

    /**
     * Per ogni condòmino la differenza, la rata nuova e la rata di oggi, lette dalle quote del piano della differenza appena generato: nella prova della finestra
     * e nel gesto, le stesse righe.
     *
     * @return array{persone: list<array{nome: string, differenza: int, per_rata: int, di_oggi: int, da: int}>, ultima_diversa: bool}
     */
    private static function persone(array $c, PianoRate $nuovo): array
    {
        $rate = DB::table('rate')->where('piano_rate_id', $nuovo->id)->orderBy('numero_rata')->get(['id', 'numero_rata']);
        $prima = $rate->first();
        $ultima = $rate->last();
        $quote = fn (?int $rataId) => $rataId === null ? collect() : DB::table('rate_quote')->where('rata_id', $rataId)->where('tipo', 'ordinaria')
            ->selectRaw('anagrafica_id, SUM(importo) as importo')->groupBy('anagrafica_id')->pluck('importo', 'anagrafica_id');
        $laPrima = $quote($prima?->id);
        $lUltima = $quote($ultima?->id);
        $tutte = DB::table('rate_quote')->whereIn('rata_id', $rate->pluck('id'))->where('tipo', 'ordinaria')->selectRaw('anagrafica_id, SUM(importo) as importo')->groupBy('anagrafica_id')->pluck('importo', 'anagrafica_id');
        // La rata di oggi: la prima non ancora emessa del piano di partenza.
        $numeroDiOggi = $c['rate'][0]['numero'];
        $rataDiOggi = DB::table('rate')->where('piano_rate_id', $c['piano']->id)->where('numero_rata', $numeroDiOggi)->value('id');
        $diOggi = $quote($rataDiOggi === null ? null : (int) $rataDiOggi);
        $nomi = DB::table('anagrafiche')->whereIn('id', $tutte->keys()->all())->pluck('nome', 'id');
        $persone = [];
        $ultimaDiversa = false;
        foreach ($tutte as $anagraficaId => $differenza) {
            $persona = [
                'nome' => (string) ($nomi[$anagraficaId] ?? 'N/D'),
                'differenza' => (int) $differenza,
                // La rata di quasi tutti i mesi: il motore dà i centesimi che avanzano alle prime, e l'ultima è quella che si ripete.
                'per_rata' => (int) ($lUltima[$anagraficaId] ?? 0),
                'di_oggi' => (int) ($diOggi[$anagraficaId] ?? 0),
            ];
            $persona['da'] = $persona['di_oggi'] + $persona['per_rata'];
            $persone[] = $persona;
            $ultimaDiversa = $ultimaDiversa || (int) ($laPrima[$anagraficaId] ?? 0) !== $persona['per_rata'];
        }
        usort($persone, fn (array $a, array $b) => strcmp($a['nome'], $b['nome']));

        return ['persone' => $persone, 'ultima_diversa' => $ultimaDiversa];
    }

    /**
     * L'impronta di ciò che la finestra mostra (decisione 1365 (1)): il piano di partenza, le voci salite con la loro differenza, il totale, le rate non emesse
     * con le scadenze e le cifre di ogni condòmino, in centesimi. I condòmini in un ordine che non dipende da come il database li restituisce.
     *
     * @param  list<array{nome: string, differenza: int, per_rata: int, di_oggi: int, da: int}>  $persone
     */
    private static function impronta(array $c, array $persone): string
    {
        $righe = array_map(fn (array $p) => [$p['nome'], $p['differenza'], $p['per_rata'], $p['di_oggi']], $persone);
        sort($righe);

        return sha1(json_encode([
            (int) $c['piano']->id, array_map(fn (array $v) => [$v['id'], $v['differenza']], $c['voci']), $c['totale'], $c['rate'], $righe,
        ], JSON_THROW_ON_ERROR));
    }

    /** Il nome di partenza: «Differenza del preventivo 2026», con un numero se esiste già. */
    public static function nomePredefinito(Esercizio $esercizio, Gestione $gestione): string
    {
        $base = 'Differenza del preventivo ' . self::anno($esercizio);
        $nome = $base;
        for ($i = 2; PianoRate::query()->where('gestione_id', $gestione->id)->where('nome', $nome)->exists(); $i++) {
            $nome = $base . ' (' . $i . ')';
        }

        return $nome;
    }

    public static function nomeLibero(Gestione $gestione, string $nome): bool
    {
        return ! PianoRate::query()->where('gestione_id', $gestione->id)->where('condominio_id', $gestione->condominio_id)->where('nome', $nome)->exists();
    }

    /** «2026» per l'esercizio dentro un anno, il nome per gli altri. */
    public static function anno(Esercizio $esercizio): string
    {
        return $esercizio->data_inizio !== null && $esercizio->data_fine !== null && $esercizio->data_inizio->year === $esercizio->data_fine->year
            ? (string) $esercizio->data_inizio->year : (string) $esercizio->nome;
    }

    /** Il piano, le righe, la ricorrenza, la generazione e le scadenze: come `PianoRateController::store` per un piano dalle voci, senza i saldi. */
    private static function scrivi(Condominio $condominio, Esercizio $esercizio, array $c, string $nome): PianoRate
    {
        Immobile::bloccaDelCondominio((int) $condominio->id);
        $gestione = $c['gestione'];
        $servizio = app(PianoRateCreatorService::class);
        $servizio->verificaGestione((int) $gestione->id);
        $prima = Carbon::parse($c['rate'][0]['scadenza']);
        $dati = [
            'gestione_id' => (int) $gestione->id,
            'nome' => $nome,
            'descrizione' => 'La differenza del preventivo sulle rate che mancano di «' . $c['piano']->nome . '»',
            'metodo_distribuzione' => 'prima_rata',
            'numero_rate' => count($c['rate']),
            'data_prima_scadenza' => $prima->toDateString(),
            'giorno_scadenza' => $prima->day,
        ];
        $piano = $servizio->creaPianoRate($dati, $condominio);
        $piano->tipo = 'ordinario';
        // Le somme di prima sono già nel piano di partenza: i saldi non si applicano due volte.
        $piano->applica_saldi = self::SENZA_SALDI;
        $piano->esercizio_id = $esercizio->id;
        $piano->contesto_creazione = 'integrazione_dashboard';
        $piano->save();

        $righe = [];
        foreach ($c['voci'] as $voce) {
            $righe[$voce['id']] = ['importo' => $voce['differenza'], 'note' => 'Differenza del preventivo'];
        }
        RegistroModifiche::legame($piano, 'capitoli', 'Capitoli', fn () => $piano->capitoli()->sync($righe));
        // Il tetto sulle voci: la somma dei piani non supera il preventivo. Per costruzione sta dentro, ma se un altro piano è cambiato nel frattempo si ferma qui.
        $sforo = app(TettoSulleVoci::class)->primoSforo($piano, $esercizio);
        if ($sforo !== null) {
            throw new \DomainException(TettoSulleVoci::giaChiesta($sforo) . ': restano ' . TettoSulleVoci::euro($sforo['residuo']) . ' da chiedere. Ricarica la pagina e riprova.');
        }
        $servizio->creaRicorrenza($piano, ['recurrence_frequency' => 'MONTHLY', 'recurrence_interval' => 1, 'giorno_scadenza' => $prima->day]);

        // La generazione e le scadenze in un gesto solo: il gesto della generazione si unisce a questo, e il registro ha le date giuste.
        RegistroModifiche::durante(GestiDelRegistro::pianoGenerato($piano), function () use ($piano, $esercizio, $c) {
            app(GeneratePianoRateAction::class)->execute(
                pianoRate: $piano,
                forzaApplicazioneSaldi: false,
                esercizio: $esercizio,
                allaCreazione: true,
            );

            // Le scadenze delle rate non emesse del piano di partenza, anche scritte a mano: ogni rata prende la sua.
            $generate = DB::table('rate')->where('piano_rate_id', $piano->id)->orderBy('numero_rata')->get(['id', 'data_scadenza']);
            foreach ($generate as $i => $rata) {
                $giorno = $c['rate'][$i]['scadenza'] ?? null;
                if ($giorno === null || substr((string) $rata->data_scadenza, 0, 10) === $giorno) {
                    continue;
                }
                DB::table('rate')->where('id', $rata->id)->update(['data_scadenza' => $giorno]);
                DB::table('rate_quote')->where('rata_id', $rata->id)->update(['data_scadenza' => $giorno]);
            }
        });

        return $piano->fresh();
    }

    /** Se la voce è tecnica: segnata lei, o un suo antenato. */
    private static function tecnica(Conto $voce, $conti): bool
    {
        for ($v = $voce, $giri = 0; $v !== null && $giri < 10; $v = $v->parent_id === null ? null : ($conti[(int) $v->parent_id] ?? null), $giri++) {
            if ($v->is_tecnico) {
                return true;
            }
        }

        return false;
    }
}
