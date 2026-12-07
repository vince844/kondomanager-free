<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Tabelle\Edifici;

use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\Tabella;
use App\Services\Import\PartiUguali;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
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
 * Salvare le righe fa due cose **nello stesso salvataggio**: segna la tabella come «in due passaggi» e rifà i valori delle unità in `quote_tabella`
 * ({@see TabellaInDuePassaggi::ricalcola()}), con il registro delle modifiche. Da quel momento la pagina delle quote della tabella è in sola lettura.
 *
 * Una tabella con dei millesimi già scritti a mano non diventa in due passaggi da sola: il ricalcolo li sostituirebbe, e chi salva deve dirlo
 * (`sostituisci`). «Torna a mano» toglie le righe degli edifici e lascia i valori delle unità come sono, di nuovo modificabili.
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
            // I millesimi scritti a mano che il primo salvataggio sostituirebbe.
            'scritti_a_mano' => $tabella->inDuePassaggi() ? 0 : DB::table('quote_tabella')->where('tabella_id', $tabella->id)->whereNotNull('valore')->count(),
            'usata_da' => TabellaInDuePassaggi::cheUsano($tabella)->pluck('nome')->all(),
        ]);
    }

    public function update(Request $request, Condominio $condominio, Tabella $tabella): RedirectResponse
    {
        abort_unless($tabella->condominio_id === $condominio->id, 404);
        Gate::authorize('update', $condominio);

        $dati = $request->validate([
            'sostituisci' => ['sometimes', 'boolean'],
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

        if (! $tabella->inDuePassaggi() && ! ($dati['sostituisci'] ?? false)
            && ($scritti = DB::table('quote_tabella')->where('tabella_id', $tabella->id)->whereNotNull('valore')->count()) > 0) {
            throw ValidationException::withMessages(['sostituisci' => 'Questa tabella ha ' . ($scritti === 1 ? 'un millesimo scritto' : $scritti . ' millesimi scritti')
                . ' a mano: formandola in due passaggi il programma li sostituisce con quelli calcolati. Conferma per procedere.']);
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
            TabellaInDuePassaggi::ricalcola($tabella, $utenteId, 'sono cambiati gli edifici');
        });

        return to_route('admin.gestionale.tabelle.edifici.index', ['condominio' => $condominio->id, 'tabella' => $tabella->id])
            // Gli edifici non pronti li dice il riquadro giallo della pagina: il messaggio verde non li ripete.
            ->with($this->flashSuccess('Edifici salvati: i millesimi delle unità sono stati ricalcolati.'));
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

    /**
     * «Usa parti uguali fra le unità dell'edificio, in via provvisoria»: per un edificio che non ha ancora la sua tabella interna (l'amministratore
     * dell'edificio non l'ha mandata). Crea una tabella a mano dell'edificio, segnata `provvisoria` (il segno resta se la si rinomina; il nome proposto
     * dice «provvisoria» come aiuto), con 1000 millesimi in parti uguali fra le sue unità che pagano da sé: le pertinenze di un'unità del condominio
     * e le unità non attive restano fuori, perché pagano con la loro unità principale. La tabella diventa la tabella interna della riga dell'edificio, e se questa tabella è già in due passaggi i
     * millesimi delle unità si ricalcolano nello stesso salvataggio. È una tabella normale: quando arriva quella vera, si sceglie quella.
     */
    public function partiUguali(Request $request, Condominio $condominio, Tabella $tabella, int $palazzina): RedirectResponse
    {
        abort_unless($tabella->condominio_id === $condominio->id, 404);
        Gate::authorize('update', $condominio);

        $edificio = DB::table('palazzine')->where('condominio_id', $condominio->id)->where('id', $palazzina)->first(['id', 'name']);
        abort_if($edificio === null, 404);

        $unita = self::unitaCheTengonoMillesimi($condominio->id, (int) $edificio->id);
        if ($unita === []) {
            throw ValidationException::withMessages(['edifici' => "«{$edificio->name}» non ha unità che paghino da sé: le parti uguali non hanno su chi andare."]);
        }

        $utenteId = $request->user()?->id;

        $interna = DB::transaction(function () use ($condominio, $tabella, $edificio, $unita, $utenteId) {
            $adesso = now();
            $interna = Tabella::create([
                'condominio_id' => $condominio->id,
                'palazzina_id' => $edificio->id,
                'nome' => "Proprietà — {$edificio->name} (provvisoria, parti uguali)",
                'tipo' => 'standard',
                'quota' => 'millesimi',
                'numero_decimali' => 2,
                'attiva' => true,
                'data_inizio' => $adesso,
                'provvisoria' => true,
            ]);
            // I millesimi della tabella nuova nel registro come quelli salvati dalla pagina delle quote: una riga con le unità e i valori.
            $prima = GestiDelRegistro::millesimi($interna);
            $gesto = Gesto::sulModello($interna)->allaFine(function (Gesto $g) use ($prima, $interna, $edificio, $unita) {
                $g->campi(GestiDelRegistro::campiDeiMillesimi($prima, GestiDelRegistro::millesimi($interna), 2))
                    ->riepilogo('Millesimi in parti uguali, in via provvisoria, fra ' . count($unita) . ' unità di «' . $edificio->name . '»');
            });
            RegistroModifiche::durante($gesto, function () use ($interna, $unita, $utenteId, $adesso) {
                foreach (PartiUguali::di(count($unita), 1000.0) as $k => $valore) {
                    DB::table('quote_tabella')->insert(['tabella_id' => $interna->id, 'immobile_id' => $unita[$k], 'valore' => $valore,
                        'created_by' => $utenteId, 'updated_by' => $utenteId, 'created_at' => $adesso, 'updated_at' => $adesso]);
                }
            });

            $riga = DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->where('palazzina_id', $edificio->id);
            if ($riga->exists()) {
                $riga->update(['tabella_interna_id' => $interna->id, 'updated_by' => $utenteId, 'updated_at' => $adesso]);
            } elseif ($tabella->inDuePassaggi()) {
                DB::table('tabelle_primo_passaggio')->insert(['tabella_id' => $tabella->id, 'palazzina_id' => $edificio->id, 'tabella_interna_id' => $interna->id,
                    'valore' => null, 'created_by' => $utenteId, 'updated_by' => $utenteId, 'created_at' => $adesso, 'updated_at' => $adesso]);
            }

            if ($tabella->inDuePassaggi()) {
                TabellaInDuePassaggi::ricalcola($tabella, $utenteId, "parti uguali provvisorie per {$edificio->name}");
            }

            return $interna;
        });

        return to_route('admin.gestionale.tabelle.edifici.index', ['condominio' => $condominio->id, 'tabella' => $tabella->id])
            ->with($this->flashSuccess("Creata «{$interna->nome}»: " . count($unita) . ' unità in parti uguali, in via provvisoria.'
                . ($tabella->inDuePassaggi() ? ' I millesimi delle unità sono stati ricalcolati.' : ' Salva gli edifici per formare la tabella.')));
    }

    /**
     * @return list<int> le unità attive dell'edificio che pagano da sé. Restano fuori le pertinenze di un'unità di questo condominio, legate
     *   (`pertinenza_di_immobile_id`) o di tipologia «pertinenza»: pagano con l'unità principale. Una pertinenza di un'unità che sta in un altro
     *   condominio (`pertinenza_di_esterna`) entra: qui nessuno paga per lei, e prende la sua parte come un appartamento.
     */
    private static function unitaCheTengonoMillesimi(int $condominioId, int $palazzinaId): array
    {
        return DB::table('immobili')
            ->leftJoin('tipologie_immobili', 'tipologie_immobili.id', '=', 'immobili.tipologia_id')
            ->where('immobili.condominio_id', $condominioId)
            ->where('immobili.palazzina_id', $palazzinaId)
            ->where('immobili.attivo', true)
            ->whereNull('immobili.pertinenza_di_immobile_id')
            ->where(fn ($q) => $q->whereNull('tipologie_immobili.categoria')->orWhere('tipologie_immobili.categoria', '!=', 'pertinenza')
                ->orWhere(fn ($e) => $e->whereNotNull('immobili.pertinenza_di_esterna')->where('immobili.pertinenza_di_esterna', '!=', '')))
            ->orderBy('immobili.id')
            ->pluck('immobili.id')->map(fn ($id) => (int) $id)->all();
    }

    /** Un numero come lo scrive la pagina: col punto, senza zeri in coda. */
    private static function numero(string $valore): string
    {
        return rtrim(rtrim(number_format((float) $valore, 5, '.', ''), '0'), '.');
    }
}
