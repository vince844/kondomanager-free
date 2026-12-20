<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Fornitori;

use App\Http\Controllers\Controller;
use App\Http\Requests\InBloccoRequest;
use App\Models\CategoriaFornitore;
use App\Models\Fornitore;
use App\Services\Fornitori\CardElencoFornitori;
use App\Support\Elenchi\ColonneFornitori;
use App\Support\Elenchi\EsportaElenco;
use App\Support\InBlocco\ApplicaInBlocco;
use App\Traits\HandleFlashMessages;
use App\Traits\RispondeInBlocco;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le azioni in blocco dell'elenco «Fornitori» dello studio (decisione 946):
 *
 * - «Categoria»: una per fornitore (`fornitori.categoria_id`), quindi la scelta prende il posto di quella di prima;
 *   «Nessuna» la toglie. Il permesso è quello di «Modifica fornitore»;
 * - «Esporta» dei fornitori scelti che chi guarda può vedere: in CSV come prima, in Excel o in stampa (decisione 1466).
 *
 * «Elimina» in blocco non c'è (decisione 941 (3)): un fornitore porta fatture e movimenti.
 */
class FornitoriInBloccoController extends Controller
{
    use HandleFlashMessages;
    use RispondeInBlocco;

    public function categoria(InBloccoRequest $request): RedirectResponse
    {
        $categoriaId = $request->validated('categoria_id');
        $categoria = $categoriaId !== null ? CategoriaFornitore::query()->findOrFail((int) $categoriaId) : null;
        $user = $request->user();

        $esito = ApplicaInBlocco::aOgnuno($user, Fornitore::class, $request->ids(), 'update', function (Fornitore $f) use ($categoria) {
            if ((int) $f->categoria_id === (int) ($categoria?->id ?? 0)) {
                return ApplicaInBlocco::GIA;
            }

            $f->categoria_id = $categoria?->id;
            $f->save();

            return ApplicaInBlocco::FATTO;
        });

        $quanti = $esito['fatti'] + $esito['gia'];
        $frase = $categoria !== null
            ? trans_choice('fornitori.in_blocco.categoria', $quanti, ['count' => $quanti, 'nome' => $categoria->name])
            : trans_choice('fornitori.in_blocco.senza_categoria', $quanti, ['count' => $quanti]);

        return $this->rispostaInBlocco($esito, [$frase], 'fornitori.in_blocco');
    }

    public function esporta(InBloccoRequest $request, CardElencoFornitori $card, EsportaElenco $esporta): Response
    {
        Gate::authorize('viewAny', Fornitore::class);

        $user = $request->user();
        $fornitori = $card->baseVisibile($user)->with('categoria')->whereIn('id', $request->ids())->orderBy('ragione_sociale')->get()
            ->filter(fn (Fornitore $f) => Gate::forUser($user)->allows('view', $f));

        return $esporta->risposta(new ColonneFornitori(), $fornitori, $request->validated(), scelte: true);
    }
}
