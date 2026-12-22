<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Anagrafiche\Utenti;

use App\Services\RegistroModifiche\RegistroModifiche;
use App\Helpers\RedirectHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Anagrafica\CreateUserAnagraficaRequest;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Invito;
use App\Models\User;
use App\Settings\PrintSettings;
use App\Traits\HandleFlashMessages;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AnagraficaController extends Controller
{
    use HandleFlashMessages;

    /** I campi che la pagina «Benvenuto» chiede: gli unici che un salvataggio successivo cambia. */
    public const CAMPI_DEL_BENVENUTO = ['nome', 'indirizzo', 'codice_fiscale', 'cellulare', 'pec', 'tipologia_documento', 'numero_documento', 'scadenza_documento'];

    /**
     * «Benvenuto» (`portale/Benvenuto.vue`, la 986 e la 987 del registro delle decisioni): la pagina di chi è entrato e non è ancora collegato a un
     * condominio, con i suoi dati da completare. Chi arriva da un invito accettato legge il nome dei palazzi dell'invito al posto dei tre passi; chi è
     * stato scollegato legge i palazzi di prima e che cosa gli resta nel portale (la 988); chi è già collegato va alla sua Casa.
     */
    public function create(): Response|RedirectResponse
    {
        $user = Auth::user();
        $anagrafica = $user->anagrafica;
        if ($anagrafica !== null && $anagrafica->condomini()->exists()) {
            return redirect()->to(RedirectHelper::userHomeRoute());
        }
        $invito = $this->invitoAccettato($user);
        $studio = app(PrintSettings::class)->studio_email;
        $scadenza = $anagrafica?->scadenza_documento;

        return Inertia::render('portale/Benvenuto', [
            'nome_breve'  => Str::before(trim((string) ($anagrafica?->nome ?: $user->name)), ' '),
            'email'       => (string) $user->email,
            'scrivi_url'  => $studio ? 'mailto:'.$studio : null,
            'dati'        => [
                'nome'                => (string) ($anagrafica?->nome ?: $user->name),
                'indirizzo'           => $anagrafica?->indirizzo,
                'codice_fiscale'      => $anagrafica?->codice_fiscale,
                'cellulare'           => $anagrafica?->cellulare,
                'pec'                 => $anagrafica?->pec,
                'tipologia_documento' => in_array($anagrafica?->tipologia_documento, ['id_card', 'passport'], true) ? $anagrafica->tipologia_documento : null,
                'numero_documento'    => $anagrafica?->numero_documento,
                'scadenza_documento'  => $scadenza ? Carbon::parse($scadenza)->toDateString() : null,
            ],
            'salva_url'   => route('user.anagrafiche.store'),
            'salvati_il'  => $anagrafica?->updated_at?->toDateString(),
            'conteggi'    => ['assemblee' => 0, 'documenti' => 0],
            'invito_per'  => $invito === null ? [] : Condominio::whereIn('codice_identificativo', (array) $invito->building_codes)->orderBy('nome')->pluck('nome')->all(),
            'scollegato_da' => $this->palazziDiPrima($anagrafica),
            'agenda_href'  => route('user.eventi.index'),
        ]);
    }

    /**
     * I palazzi in cui la persona è stata, per chi è stato scollegato (la 988 del registro delle decisioni): quelli delle sue unità, anche chiuse, e
     * dei suoi saldi. Chi è nuovo non ne ha, e legge i tre passi.
     *
     * @return list<string>
     */
    private function palazziDiPrima(?Anagrafica $anagrafica): array
    {
        if ($anagrafica === null) {
            return [];
        }
        $ids = $anagrafica->immobili()->pluck('immobili.condominio_id')
            ->merge($anagrafica->saldi()->pluck('condominio_id'))
            ->filter()->unique();

        return $ids->isEmpty() ? [] : Condominio::whereIn('id', $ids)->orderBy('nome')->pluck('nome')->all();
    }

    /** L'invito accettato con il link dell'email dell'account: solo da lì vengono i condomini (Fase 1-bis della 1.11.0-beta.45, rilievo X2). */
    private function invitoAccettato(User $user): ?Invito
    {
        return Invito::where('email', $user->email)->whereNotNull('accepted_at')->first();
    }

    /**
     * «Salva i miei dati» di «Benvenuto» (la 987 del registro delle decisioni): la prima volta crea l'anagrafica dell'account, le volte dopo cambia solo i
     * campi della pagina. Con un invito accettato, l'anagrafica appena creata è collegata ai condomini dell'invito e si va alla Casa; senza, si resta su
     * «Benvenuto», con il giorno del salvataggio, finché lo studio non la collega. Chi è già collegato non arriva qui (`CreateUserAnagraficaRequest`).
     */
    public function store(CreateUserAnagraficaRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = Auth::user();
        $invito = $this->invitoAccettato($user);

        // L'anagrafica e i condomini dell'invito in una transazione: una riga sola «Creata», con i condomini, nel registro di ognuno (decisione 554).
        $anagrafica = DB::transaction(function () use ($user, $validated, $invito) {
            $anagrafica = $user->anagrafica;
            $nuova = $anagrafica === null;
            if ($nuova) {
                $anagrafica = Anagrafica::create(['user_id' => $user->id, ...$validated]);
            } else {
                $anagrafica->update(Arr::only($validated, self::CAMPI_DEL_BENVENUTO));
            }

            // Con un invito accettato, i suoi condomini, solo alla creazione; senza (l'utente creato a mano, o chi si è registrato da solo), nessuno.
            // Chi è stato scollegato dallo studio non si ricollega da solo con l'invito di allora (Coda 201, la 988).
            if ($nuova && $invito !== null) {
                $buildingIds = Condominio::whereIn('codice_identificativo', (array) $invito->building_codes)->pluck('id');
                if ($buildingIds->isNotEmpty()) {
                    RegistroModifiche::legame($anagrafica, 'condomini', 'Condomini', fn () => $anagrafica->condomini()->attach($buildingIds));
                }
            }

            return $anagrafica;
        });

        if ($anagrafica->condomini()->exists()) {
            // La relazione letta prima del salvataggio era vuota: la Casa si sceglie con l'anagrafica appena salvata.
            $user->setRelation('anagrafica', $anagrafica);

            return RedirectHelper::versoLaPaginaChiesta(RedirectHelper::userHomeRoute());
        }

        return redirect()->route('user.anagrafiche.create')->with($this->flashSuccess(__('portale.benvenuto.dati.salvati_avviso')));
    }
}
