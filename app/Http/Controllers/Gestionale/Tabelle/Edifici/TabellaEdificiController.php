<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Tabelle\Edifici;

use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Tabella;
use App\Services\Tabelle\TabellaInDuePassaggi;
use App\Traits\HandleFlashMessages;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La pagina «Edifici» di una tabella (issue #75): il primo passaggio di una tabella in due passaggi. Una riga per palazzina, con il valore dell'edificio e
 * la tabella interna con cui la sua parte scende sulle unità; di serie la tabella di proprietà generale scelta per la palazzina.
 *
 * Salvare le righe segna la tabella come «in due passaggi». I valori delle unità, calcolati e scritti in `quote_tabella` nello stesso salvataggio, la
 * pagina delle quote in sola lettura e le guardie arrivano con la seconda PR della #75: questa non tocca né `quote_tabella` né il motore.
 *
 * «Torna a mano» toglie le righe degli edifici e lascia i valori delle unità come sono.
 */
class TabellaEdificiController extends Controller
{
    use HandleFlashMessages, HasEsercizio;

    public function index(Condominio $condominio, Tabella $tabella): Response
    {
        abort_unless($tabella->condominio_id === $condominio->id, 404);

        $righe = DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->get()->keyBy('palazzina_id');
        $unitaPerPalazzina = DB::table('immobili')->where('condominio_id', $condominio->id)->whereNotNull('palazzina_id')
            ->groupBy('palazzina_id')->selectRaw('palazzina_id, COUNT(*) as n')->pluck('n', 'palazzina_id');

        $edifici = DB::table('palazzine')->where('condominio_id', $condominio->id)->orderBy('name')->get(['id', 'name', 'tabella_proprieta_id'])
            ->map(fn ($p) => [
                'palazzina_id' => (int) $p->id,
                'edificio' => (string) $p->name,
                'unita' => (int) ($unitaPerPalazzina[$p->id] ?? 0),
                'valore' => isset($righe[$p->id]) && $righe[$p->id]->valore !== null ? self::numero((string) $righe[$p->id]->valore) : null,
                'tabella_interna_id' => isset($righe[$p->id]) ? ($righe[$p->id]->tabella_interna_id === null ? null : (int) $righe[$p->id]->tabella_interna_id)
                    : ($p->tabella_proprieta_id === null ? null : (int) $p->tabella_proprieta_id),
                // La proposta: la tabella di proprietà generale della palazzina. La pagina la mostra come «di serie».
                'proposta_id' => $p->tabella_proprieta_id === null ? null : (int) $p->tabella_proprieta_id,
            ])->values();

        // Le tabelle che possono fare da tabella interna: quelle a mano di questo condominio, con il totale e i millesimi che mancano.
        $interne = Tabella::query()->where('condominio_id', $condominio->id)->where('id', '!=', $tabella->id)
            ->where('formazione', '!=', Tabella::DUE_PASSAGGI)->orderBy('nome')->get(['id', 'nome', 'palazzina_id', 'provvisoria'])
            ->map(function (Tabella $t) {
                $quote = DB::table('quote_tabella')->where('tabella_id', $t->id)->pluck('valore');

                return [
                    'id' => (int) $t->id,
                    'nome' => (string) $t->nome,
                    'palazzina_id' => $t->palazzina_id === null ? null : (int) $t->palazzina_id,
                    'unita' => $quote->count(),
                    'vuoti' => $quote->filter(fn ($v) => $v === null)->count(),
                    'totale' => self::numero((string) $quote->sum(fn ($v) => (float) ($v ?? 0))),
                    'provvisoria' => (bool) $t->provvisoria,
                ];
            })->values();

        return Inertia::render('gestionale/tabelle/edifici/EdificiList', [
            'condominio' => $condominio,
            'esercizio' => $this->getEsercizioCorrente($condominio),
            'tabella' => ['id' => (int) $tabella->id, 'nome' => (string) $tabella->nome, 'formazione' => $tabella->formazione ?? Tabella::A_MANO],
            'edifici' => $edifici,
            'interne' => $interne,
            'non_pronti' => $tabella->inDuePassaggi() ? TabellaInDuePassaggi::incompleti($tabella) : [],
            'usata_da' => TabellaInDuePassaggi::cheUsano($tabella)->pluck('nome')->all(),
        ]);
    }

    public function update(Request $request, Condominio $condominio, Tabella $tabella): RedirectResponse
    {
        abort_unless($tabella->condominio_id === $condominio->id, 404);
        Gate::authorize('update', $condominio);

        $dati = $request->validate([
            'edifici' => ['present', 'array'],
            'edifici.*.palazzina_id' => ['required', 'integer', 'distinct', Rule::exists('palazzine', 'id')->where('condominio_id', $condominio->id)],
            'edifici.*.valore' => ['nullable', 'numeric', 'min:0', 'max:9999999.99999'],
            'edifici.*.tabella_interna_id' => ['nullable', 'integer', Rule::notIn([$tabella->id]),
                Rule::exists('tabelle', 'id')->where('condominio_id', $condominio->id)->where(fn ($q) => $q->where('formazione', '!=', Tabella::DUE_PASSAGGI))],
        ], [
            'edifici.*.tabella_interna_id.not_in' => 'La tabella interna di un edificio non può essere questa stessa tabella.',
            'edifici.*.tabella_interna_id.exists' => 'La tabella interna deve essere una tabella a mano di questo condominio.',
            'edifici.*.valore.min' => 'Il valore di un edificio non può essere negativo.',
        ]);

        // Una tabella che fa da tabella interna a un'altra non diventa in due passaggi: sarebbero tre passaggi, e il conto non li fa.
        $usataDa = TabellaInDuePassaggi::cheUsano($tabella)->pluck('nome')->all();
        if ($usataDa !== []) {
            throw ValidationException::withMessages(['edifici' => 'Questa tabella è la tabella interna di un edificio in «' . implode('», «', $usataDa)
                . '»: non può formarsi a sua volta in due passaggi.']);
        }

        // Solo gli edifici con qualcosa di scritto: una riga senza valore e senza tabella non è un edificio non pronto, è un edificio che non c'entra.
        $righe = collect($dati['edifici'])->filter(fn ($e) => ($e['valore'] ?? null) !== null || ($e['tabella_interna_id'] ?? null) !== null)->values();
        if ($righe->isEmpty()) {
            throw ValidationException::withMessages(['edifici' => 'Scrivi il valore di almeno un edificio.']);
        }

        $utenteId = $request->user()?->id;

        DB::transaction(function () use ($tabella, $righe, $utenteId) {
            $adesso = now();
            DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->whereNotIn('palazzina_id', $righe->pluck('palazzina_id')->all())->delete();
            foreach ($righe as $e) {
                $valori = ['tabella_interna_id' => $e['tabella_interna_id'] ?? null, 'valore' => $e['valore'] ?? null, 'updated_by' => $utenteId, 'updated_at' => $adesso];
                $esiste = DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->where('palazzina_id', $e['palazzina_id']);
                if ($esiste->exists()) {
                    $esiste->update($valori);
                } else {
                    DB::table('tabelle_primo_passaggio')->insert($valori + ['tabella_id' => $tabella->id, 'palazzina_id' => $e['palazzina_id'],
                        'created_by' => $utenteId, 'created_at' => $adesso]);
                }
            }
            $tabella->forceFill(['formazione' => Tabella::DUE_PASSAGGI])->save();
        });

        return to_route('admin.gestionale.tabelle.edifici.index', ['condominio' => $condominio->id, 'tabella' => $tabella->id])
            // Gli edifici non pronti li dice il riquadro giallo della pagina: il messaggio verde non li ripete.
            ->with($this->flashSuccess('Edifici salvati.'));
    }

    /** «Torna a mano»: via le righe degli edifici; i valori delle unità restano come sono, di nuovo modificabili. */
    public function destroy(Request $request, Condominio $condominio, Tabella $tabella): RedirectResponse
    {
        abort_unless($tabella->condominio_id === $condominio->id, 404);
        Gate::authorize('update', $condominio);

        DB::transaction(function () use ($tabella) {
            DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->delete();
            $tabella->forceFill(['formazione' => Tabella::A_MANO])->save();
        });

        return to_route('admin.gestionale.tabelle.quote.index', ['condominio' => $condominio->id, 'tabella' => $tabella->id])
            ->with($this->flashSuccess('La tabella è di nuovo a mano: i millesimi delle unità sono rimasti com\'erano, e ora si possono cambiare.'));
    }

    /** Un numero come lo scrive la pagina: col punto, senza zeri in coda. */
    private static function numero(string $valore): string
    {
        return rtrim(rtrim(number_format((float) $valore, 5, '.', ''), '0'), '.');
    }
}
