<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Allegati;

use App\Http\Controllers\Controller;
use App\Http\Requests\Allegati\AllegatiInBloccoRequest;
use App\Http\Requests\Allegati\AllegatiIndexRequest;
use App\Http\Requests\Allegati\ImpostazioniAllegatiRequest;
use App\Http\Requests\Allegati\StoreAllegatiRequest;
use App\Http\Requests\Allegati\UpdateAllegatoRequest;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Segnalazione;
use App\Services\Allegati\AllegatoService;
use App\Services\Allegati\CardElencoAllegati;
use App\Services\Documenti\ArchivioDocumenti;
use App\Settings\GeneralSettings;
use App\Support\Allegati\RegoleAllegati;
use App\Support\ConteggiPerCondominio;
use App\Support\Segnalazioni\SegnalazioneBloccata;
use App\Traits\HandleFlashMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AllegatoController extends Controller
{
    use HandleFlashMessages;

    public function __construct(
        private readonly AllegatoService $allegatoService,
        private readonly ArchivioDocumenti $archivio,
        private readonly CardElencoAllegati $cardElenco,
    ) {}

    public function storeSegnalazione(StoreAllegatiRequest $request, Segnalazione $segnalazione): RedirectResponse
    {
        Gate::allowIf(RegoleAllegati::puoCaricare($request->user(), $segnalazione));

        $this->allegatoService->carica(
            $request->user(),
            $segnalazione,
            (array) $request->file('allegati', [])
        );

        return back()->with($this->flashSuccess('Allegati caricati.'));
    }

    public function storeComunicazione(StoreAllegatiRequest $request, Comunicazione $comunicazione): RedirectResponse
    {
        Gate::allowIf(RegoleAllegati::puoCaricare($request->user(), $comunicazione));

        $this->allegatoService->carica(
            $request->user(),
            $comunicazione,
            (array) $request->file('allegati', [])
        );

        return back()->with($this->flashSuccess('Allegati caricati.'));
    }

    public function apri(Request $request, Documento $allegato): StreamedResponse
    {
        $elemento = RegoleAllegati::elementoDellAllegato($allegato);
        abort_if($elemento === null, 404);
        Gate::allowIf(RegoleAllegati::puoVedere($request->user(), $allegato, $elemento));
        abort_unless($this->archivio->esiste($allegato->path), 404);

        return $this->archivio->apri(
            $allegato->path,
            $allegato->nomeDiScaricamento(),
            (string) $allegato->mime_type
        );
    }

    public function scarica(Request $request, Documento $allegato): StreamedResponse
    {
        $elemento = RegoleAllegati::elementoDellAllegato($allegato);
        abort_if($elemento === null, 404);
        Gate::allowIf(RegoleAllegati::puoVedere($request->user(), $allegato, $elemento));
        abort_unless($this->archivio->esiste($allegato->path), 404);

        return $this->archivio->scarica(
            $allegato->path,
            $allegato->nomeDiScaricamento(),
            ['X-Content-Type-Options' => 'nosniff']
        );
    }

    public function update(UpdateAllegatoRequest $request, Documento $allegato): RedirectResponse
    {
        $elemento = RegoleAllegati::elementoDellAllegato($allegato);
        abort_if($elemento === null, 404);
        Gate::allowIf(RegoleAllegati::puoModificare($request->user(), $allegato, $elemento));

        $this->allegatoService->rinomina(
            $request->user(),
            $allegato,
            (string) $request->validated('nome')
        );

        return back()->with($this->flashSuccess('Allegato rinominato.'));
    }

    public function destroy(Request $request, Documento $allegato): RedirectResponse
    {
        $elemento = RegoleAllegati::elementoDellAllegato($allegato);
        abort_if($elemento === null, 404);
        Gate::allowIf(
            RegoleAllegati::puoEliminare($request->user(), $allegato, $elemento),
            SegnalazioneBloccata::motivo($request->user(), $elemento, 'allegati', fn ($el) => RegoleAllegati::puoEliminare($request->user(), $allegato, $el)),
        );

        $this->allegatoService->elimina($request->user(), $allegato, $elemento);

        return back()->with($this->flashSuccess('Allegato eliminato.'));
    }

    public function approva(Request $request, Documento $allegato): RedirectResponse
    {
        $elemento = RegoleAllegati::elementoDellAllegato($allegato);
        abort_if($elemento === null, 404);
        Gate::allowIf(RegoleAllegati::puoApprovare($request->user(), $allegato, $elemento));

        $this->allegatoService->approva($request->user(), $allegato, $elemento);

        return back()->with($this->flashSuccess('Allegato approvato.'));
    }

    public function impostazioniSegnalazione(ImpostazioniAllegatiRequest $request, Segnalazione $segnalazione): RedirectResponse
    {
        Gate::allowIf(RegoleAllegati::puoImpostare($request->user(), $segnalazione));
        $dati = $request->validated();

        $this->allegatoService->aggiornaImpostazioni(
            $segnalazione,
            (string) $dati['allegati_accesso'],
            (bool) $dati['allegati_moderati']
        );

        return back()->with($this->flashSuccess('Impostazioni degli allegati aggiornate.'));
    }

    public function impostazioniComunicazione(ImpostazioniAllegatiRequest $request, Comunicazione $comunicazione): RedirectResponse
    {
        Gate::allowIf(RegoleAllegati::puoImpostare($request->user(), $comunicazione));
        $dati = $request->validated();

        $this->allegatoService->aggiornaImpostazioni(
            $comunicazione,
            (string) $dati['allegati_accesso'],
            (bool) $dati['allegati_moderati']
        );

        return back()->with($this->flashSuccess('Impostazioni degli allegati aggiornate.'));
    }

    public function index(AllegatiIndexRequest $request): InertiaResponse
    {
        $user = $request->user();
        Gate::allowIf(RegoleAllegati::puoAprirePagina($user));

        $filtri = $request->filtriDellaPagina();
        $perPage = (int) ($filtri['per_page'] ?? app(GeneralSettings::class)->default_per_page ?: 10);
        $consentite = config('pagination.consentite', [10, 15, 25, 50, 100]);
        if (! in_array($perPage, $consentite, true)) {
            $perPage = (int) (app(GeneralSettings::class)->default_per_page ?: 10);
        }

        $allegati = $this->allegatoService
            ->queryPerPagina($user, $filtri)
            ->orderByRaw('CASE WHEN is_approved = 0 OR is_published = 0 THEN 0 ELSE 1 END ASC')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Documento $d) => $this->allegatoService->rigaPagina($user, $d));

        // Il perimetro di chi guarda, da capo per ogni numero: le card, le voci del menu e lo spazio non dipendono dai filtri.
        $perimetro = fn () => $this->allegatoService->queryPerPagina($user);

        return Inertia::render('allegati/AllegatiList', [
            'allegati'  => $allegati,
            'filtri'    => [
                'cerca'         => (string) ($filtri['cerca'] ?? ''),
                // La linguetta (decisione 971): `pubblicato`, `in_attesa`, o vuoto per «Tutti».
                'stato'         => (string) ($filtri['stato'] ?? ''),
                'card'          => (string) ($filtri['card'] ?? ''),
                'filtri'        => array_values((array) ($filtri['filtri'] ?? [])),
                // Il tipo resta solo con un elemento: il numero da solo non dice se è una segnalazione o una comunicazione.
                'tipo'          => (string) ($filtri['tipo'] ?? ''),
                'condominio_id' => isset($filtri['condominio_id']) && $filtri['condominio_id'] !== '' ? (int) $filtri['condominio_id'] : null,
                // L'elemento scelto (da «Modera» dell'Action inbox) e il suo nome, letto dalle righe che chi guarda può vedere.
                'elemento'      => isset($filtri['elemento']) && $filtri['elemento'] !== '' ? (int) $filtri['elemento'] : null,
                'elemento_nome' => isset($filtri['elemento']) && $filtri['elemento'] !== '' ? (collect($allegati->items())->first()['elemento'] ?? null) : null,
                'dal'           => (string) ($filtri['dal'] ?? ''),
                'al'            => (string) ($filtri['al'] ?? ''),
                // Il campo «Autore» della pagina di prima, com'era scritto: la ricerca lo usa (`cerca`), la pagina nuova non lo legge.
                'autore'        => (string) ($request->validated('autore') ?? ''),
            ],
            'condomini' => Condominio::query()->orderBy('nome')->get(['id', 'nome']),
            // Le linguette, le card, il menu «Filtri» e lo spazio (decisioni 940 e 971): il perché di ogni regola è in `CardElencoAllegati`.
            // Funzioni, così un ricaricamento parziale che non li chiede non li conta.
            'conteggi_card'   => fn () => $this->cardElenco->conteggi($perimetro),
            'conteggi_filtri' => fn () => $this->cardElenco->conteggiFiltri($perimetro),
            'spazio'          => fn () => $this->cardElenco->spazio($perimetro),
            'allegati_per_condominio' => fn () => ConteggiPerCondominio::conta($perimetro(), 'documenti', 'documentable'),
        ]);
    }

    public function approvaInBlocco(AllegatiInBloccoRequest $request): RedirectResponse
    {
        $user = $request->user();
        Gate::allowIf(RegoleAllegati::puoAprirePagina($user));

        $this->allegatoService->approvaInBlocco($user, $request->ids());

        return back()->with($this->flashSuccess('Allegati approvati.'));
    }

    public function eliminaInBlocco(AllegatiInBloccoRequest $request): RedirectResponse
    {
        $user = $request->user();
        Gate::allowIf(RegoleAllegati::puoAprirePagina($user));

        $this->allegatoService->eliminaInBlocco($user, $request->ids());

        return back()->with($this->flashSuccess('Allegati eliminati.'));
    }

    public function zip(AllegatiIndexRequest $request): BinaryFileResponse
    {
        $user = $request->user();
        Gate::allowIf(RegoleAllegati::puoAprirePagina($user));

        $filtri = $request->filtriDellaPagina();
        $tmpFile = $this->allegatoService->creaZipTemporaneo($user, $filtri);

        return response()
            ->download($tmpFile, 'allegati.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }
}
