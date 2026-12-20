<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Anagrafiche;

use App\Http\Controllers\Controller;
use App\Http\Requests\Anagrafica\AnagraficheInBloccoRequest;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Services\Anagrafiche\AnagraficheInBlocco;
use App\Support\Elenchi\ColonneAnagrafiche;
use App\Support\Elenchi\EsportaElenco;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le azioni in blocco dell'elenco «Anagrafiche» (decisioni 941 e 943): aggiungi a un condominio, togli da un condominio,
 * esporta in CSV. Il lavoro è in `AnagraficheInBlocco`; qui il messaggio, che nomina le persone fatte e quelle no.
 */
class AnagraficheInBloccoController extends Controller
{
    use HandleFlashMessages;

    /** Quanti nomi si scrivono per intero nel messaggio; oltre, «e altre N». */
    private const NOMI_NEL_MESSAGGIO = 4;

    public function __construct(private readonly AnagraficheInBlocco $servizio) {}

    public function aggiungi(AnagraficheInBloccoRequest $request): RedirectResponse
    {
        Gate::authorize('viewAny', Anagrafica::class);
        $condominio = Condominio::findOrFail((int) $request->validated('condominio_id'));
        $esito = $this->servizio->aggiungi($request->user(), (array) $request->validated('ids'), $condominio);

        $frasi = [];
        $frasi[] = $esito['fatti'] === []
            ? __('anagrafiche.in_blocco.nessuna_aggiunta', ['condominio' => $condominio->nome])
            : trans_choice('anagrafiche.in_blocco.aggiunte', count($esito['fatti']), ['condominio' => $condominio->nome, 'nomi' => $this->nomi($esito['fatti'])]);
        if ($esito['gia'] !== []) {
            $frasi[] = trans_choice('anagrafiche.in_blocco.gia', count($esito['gia']), ['nomi' => $this->nomi($esito['gia'])]);
        }
        if ($esito['rifiutati'] > 0) {
            $frasi[] = trans_choice('anagrafiche.in_blocco.rifiutate', $esito['rifiutati'], ['count' => $esito['rifiutati']]);
        }

        // Chi c'era già non è un errore: il condominio ce l'ha. Giallo solo se qualcuno è rimasto fuori per il permesso.
        $messaggio = implode(' ', $frasi);

        return back()->with(match (true) {
            $esito['fatti'] === [] && $esito['gia'] === [] => $this->flashError($messaggio),
            $esito['rifiutati'] > 0 => $this->flashWarning($messaggio),
            default => $this->flashSuccess($messaggio),
        });
    }

    public function togli(AnagraficheInBloccoRequest $request): RedirectResponse
    {
        Gate::authorize('viewAny', Anagrafica::class);
        $condominio = Condominio::findOrFail((int) $request->validated('condominio_id'));
        $esito = $this->servizio->togli($request->user(), (array) $request->validated('ids'), $condominio);

        $frasi = [];
        $frasi[] = $esito['fatti'] === []
            ? __('anagrafiche.in_blocco.nessuna_tolta', ['condominio' => $condominio->nome])
            : trans_choice('anagrafiche.in_blocco.tolte', count($esito['fatti']), ['condominio' => $condominio->nome, 'nomi' => $this->nomi($esito['fatti'])]);
        if ($esito['restano'] !== []) {
            $frasi[] = trans_choice('anagrafiche.in_blocco.restano', count($esito['restano']), ['nomi' => $this->nomi($esito['restano'])]);
        }
        if ($esito['con_dati'] !== []) {
            $frasi[] = trans_choice('anagrafiche.in_blocco.restano_con_dati', count($esito['con_dati']), ['nomi' => $this->nomi($esito['con_dati'])]);
        }
        if ($esito['fuori'] !== []) {
            $frasi[] = trans_choice('anagrafiche.in_blocco.fuori', count($esito['fuori']), ['nomi' => $this->nomi($esito['fuori'])]);
        }
        if ($esito['rifiutati'] > 0) {
            $frasi[] = trans_choice('anagrafiche.in_blocco.rifiutate', $esito['rifiutati'], ['count' => $esito['rifiutati']]);
        }

        // Chi non era nel condominio non è un errore; chi resta per le unità, per le quote e i saldi o per il permesso sì, e il messaggio è giallo.
        $messaggio = implode(' ', $frasi);

        return back()->with(match (true) {
            $esito['fatti'] === [] && $esito['fuori'] === [] => $this->flashError($messaggio),
            $esito['restano'] !== [] || $esito['con_dati'] !== [] || $esito['rifiutati'] > 0 => $this->flashWarning($messaggio),
            default => $this->flashSuccess($messaggio),
        });
    }

    /**
     * Le persone scelte in CSV, in Excel o in stampa (`formato`, decisione 1466). Il CSV è quello di prima: separatore `;` e BOM, come
     * `elenco.csv` degli allegati, così Excel lo apre con gli accenti giusti.
     */
    public function esporta(AnagraficheInBloccoRequest $request, EsportaElenco $esporta): Response
    {
        Gate::authorize('viewAny', Anagrafica::class);
        $persone = $this->servizio->personeDaEsportare($request->user(), (array) $request->validated('ids'));

        return $esporta->risposta(new ColonneAnagrafiche(), $persone, $request->validated(), scelte: true);
    }

    /**
     * «A, B e C»; oltre quattro, «A, B, C e altre N».
     *
     * @param  list<string>  $nomi
     */
    private function nomi(array $nomi): string
    {
        $e = __('anagrafiche.in_blocco.e');

        if (count($nomi) > self::NOMI_NEL_MESSAGGIO) {
            $altre = count($nomi) - (self::NOMI_NEL_MESSAGGIO - 1);

            return implode(', ', array_slice($nomi, 0, self::NOMI_NEL_MESSAGGIO - 1)) . ' ' . trans_choice('anagrafiche.in_blocco.e_altre', $altre, ['count' => $altre]);
        }

        if (count($nomi) === 1) {
            return $nomi[0];
        }

        return implode(', ', array_slice($nomi, 0, -1)) . " {$e} " . end($nomi);
    }
}
