<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Eventi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evento\Categoria\SalvaCategoriaEventoRequest;
use App\Http\Resources\Evento\Categorie\CategoriaEventoResource;
use App\Models\CategoriaEvento;
use App\Models\Evento;
use App\Services\Eventi\AgendaDelloStudio;
use App\Services\Eventi\VistaDellAgenda;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le categorie dell'agenda (Coda 936): la pagina «Categorie», e «+ Nuova» nel modulo di un evento.
 */
class CategoriaEventoController extends Controller
{
    use HandleFlashMessages;

    /**
     * Tutte insieme: sono poche, e la ricerca e l'ordine li fa la pagina.
     *
     * Di ognuna due numeri: `in_arrivo`, gli eventi dei prossimi 60 giorni come li conta l'agenda (è l'elenco che il nome apre), ed `eventi_count`, tutti
     * quelli che ha, anche passati: sono quelli da spostare se si elimina.
     */
    public function index(Request $request, AgendaDelloStudio $agenda): Response
    {
        Gate::authorize('viewAny', CategoriaEvento::class);

        VistaDellAgenda::ricordaDaDove($request);

        return Inertia::render('eventi/CategorieEventi', [
            'categorie' => function () use ($request, $agenda) {
                $inArrivo = $agenda->numeri()['categorie'];

                return CategoriaEvento::query()->withCount('eventi')->orderBy('name')->get()
                    ->map(fn (CategoriaEvento $categoria) => (new CategoriaEventoResource($categoria))->resolve($request) + [
                        'eventi_count' => (int) $categoria->getAttribute('eventi_count'),
                        'in_arrivo' => $inArrivo[$categoria->id] ?? 0,
                    ]);
            },
        ]);
    }

    public function store(SalvaCategoriaEventoRequest $request): RedirectResponse
    {
        Gate::authorize('create', CategoriaEvento::class);

        $categoria = CategoriaEvento::create($request->campi());

        return back()->with($this->flashSuccess(__('eventi.categorie.creata', ['nome' => $categoria->name])));
    }

    public function update(SalvaCategoriaEventoRequest $request, CategoriaEvento $categoriaEvento): RedirectResponse
    {
        Gate::authorize('update', $categoriaEvento);

        $categoriaEvento->update($request->campi());

        return back()->with($this->flashSuccess(__('eventi.categorie.modificata', ['nome' => $categoriaEvento->name])));
    }

    public function destroy(Request $request, CategoriaEvento $categoriaEvento): RedirectResponse
    {
        Gate::authorize('delete', $categoriaEvento);

        return back()->with($this->flashSuccess(DB::transaction(fn () => $this->elimina($request, $categoriaEvento))));
    }

    /**
     * Se ha degli eventi, anche passati, si dice in quale categoria metterli: nessuno resta senza. La riga si blocca prima di contarli, così un evento salvato
     * intanto da un'altra persona aspetta, e non resta senza categoria.
     */
    private function elimina(Request $request, CategoriaEvento $categoriaEvento): string
    {
        $categoriaEvento = CategoriaEvento::query()->lockForUpdate()->findOrFail($categoriaEvento->id);
        $quanti = $categoriaEvento->eventi()->count();
        $destinazione = null;

        if ($quanti > 0) {
            $scelta = $request->validate(
                ['sposta_in' => ['required', 'integer', Rule::exists('categorie_evento', 'id')->whereNot('id', $categoriaEvento->id)]],
                ['sposta_in.*' => trans_choice('eventi.categorie.dove_spostare', $quanti)],
            );
            $destinazione = CategoriaEvento::query()->findOrFail($scelta['sposta_in']);
        }

        $esito = $destinazione === null
            ? __('eventi.categorie.eliminata', ['nome' => $categoriaEvento->name])
            : trans_choice('eventi.categorie.eliminata_e_spostati', $quanti, ['nome' => $categoriaEvento->name, 'dove' => $destinazione->name]);

        $gesto = Gesto::sulModello($categoriaEvento)->azione('eliminata')->riepilogo($destinazione === null
            ? null : trans_choice('eventi.categorie.spostati', $quanti, ['dove' => $destinazione->name]));

        RegistroModifiche::durante($gesto, function () use ($categoriaEvento, $destinazione) {
            if ($destinazione !== null) {
                Evento::query()->where('category_id', $categoriaEvento->id)->update(['category_id' => $destinazione->id]);
            }
            $categoriaEvento->delete();
        });

        return $esito;
    }
}
