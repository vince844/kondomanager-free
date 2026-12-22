<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Gestionale\Struttura;

use App\Http\Controllers\Controller;
use App\Http\Resources\Condominio\CondominioResource;
use App\Models\Condominio;
use App\Models\ImpostazioniCondominio;
use App\Support\Portale\PosizioneDelPortale;
use App\Traits\HandleFlashMessages;
use App\Traits\HasCondomini;
use App\Traits\HasEsercizio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Le impostazioni del condominio, nella scheda «Impostazioni» dell'area «Condominio»: le scelte che valgono solo per questo condominio, una riga per condominio
 * ({@see ImpostazioniCondominio}). Oggi la sezione «Il recupero dei crediti»: che cosa succede dopo una lettera quando scadono rate nuove, e se il programma
 * suggerisce la prossima azione; la sezione «Le assemblee», le teste nel caso misto ({@see \App\Services\Assemblee\Sala\TesteDelCondominio}); e la sezione «Il
 * portale dei condòmini» (1505), l'interruttore delle cifre del portale, il conto per i bonifici e, dalla 1.13.0-beta.6, le gestioni che si pagano a
 * parte (1611 (3)), con il suo «Salva» ({@see portale()}). Aprire la
 * pagina non scrive niente (senza la riga valgono le scelte di serie); le salva chi modifica il condominio (`CondominioPolicy::update`, «Modifica
 * condomini»), gli altri le vedono.
 */
class ImpostazioniCondominioController extends Controller
{
    use HandleFlashMessages, HasCondomini, HasEsercizio;

    public const FRASE_SALITA = 'Scegli che cosa succede dopo una lettera, quando scadono rate nuove.';
    public const FRASE_AZIONE = 'Scegli chi sceglie la prossima azione.';

    public const FRASE_PORTALE = 'Scegli se i condòmini vedono la loro posizione.';

    /** Il credito e le segnalazioni dal portale (1614 e 1615) arrivano con un valore che non è acceso né spento. */
    public const FRASE_INTERRUTTORE = 'Scegli acceso o spento.';

    public const FRASE_CONTO = 'Il conto per i bonifici dev\'essere un conto di una cassa di questo condominio.';

    public const FRASE_GESTIONE = 'La gestione dev\'essere una gestione di questo condominio.';

    public function index(Request $request, Condominio $condominio): Response
    {
        return Inertia::render('gestionale/struttura/ImpostazioniCondominio', [
            'condominio' => new CondominioResource($condominio),
            'condomini' => $this->getCondomini(),
            'esercizio' => $this->getEsercizioCorrente($condominio),
            'impostazioni' => ImpostazioniCondominio::delCondominio((int) $condominio->id)->perLaPagina(),
            // La «Storia» della pagina (1.12.0-beta.13): l'id della riga delle impostazioni, vuoto finché non sono state salvate la prima volta.
            'impostazioni_id' => ImpostazioniCondominio::query()->where('condominio_id', $condominio->id)->value('id'),
            'puo_modificare' => Gate::allows('update', $condominio),
            // La sezione «Le assemblee»: le teste nel caso misto, con l'esempio vero del condominio; si salva con la sua rotta (`assemblee.teste`).
            'assemblee' => fn () => app(\App\Services\Assemblee\Sala\TesteDelCondominio::class)->perLaPagina($condominio),
            // La sezione «Il portale dei condòmini» (1505): l'interruttore, il conto scelto, i conti delle casse del condominio e la riga «Adesso».
            'portale' => fn () => $this->portalePerLaPagina($condominio),
        ]);
    }

    /**
     * «Salva» della sezione «Il portale dei condòmini» (1505): l'interruttore «I condòmini vedono la loro posizione» e il conto per i bonifici; dalla
     * 1.13.0-beta.6 anche «I condòmini possono usare il loro credito» (1614) e «I condòmini possono segnalare i bonifici» (1615).
     * Il conto dev'essere quello di una cassa di questo condominio, altrimenti si rifiuta: `ContoCorrente` è polimorfico, e un id scritto a mano poteva
     * mostrare ai condòmini l'IBAN di un fornitore o di un altro condominio. Non cambia il conto predefinito.
     */
    public function portale(Request $request, Condominio $condominio): RedirectResponse
    {
        Gate::authorize('update', $condominio);
        $dati = $request->validate([
            'portale_mostra_situazione' => ['required', 'boolean'],
            'portale_conto_corrente_id' => ['nullable', 'integer'],
            // Il credito e le segnalazioni dal portale (1.13.0-beta.6, 1614 e 1615): facoltativi, chi non li manda non li cambia.
            'portale_usa_credito' => ['sometimes', 'boolean'],
            'portale_segnalazioni' => ['sometimes', 'boolean'],
            // «Le gestioni che si pagano a parte» (1.13.0-beta.6, Coda 1054): facoltative, chi non le manda non le cambia.
            'gestioni' => ['sometimes', 'array', 'max:200'],
            'gestioni.*.id' => ['required', 'integer', 'distinct'],
            'gestioni.*.a_parte' => ['required', 'boolean'],
            'gestioni.*.conto_corrente_id' => ['nullable', 'integer'],
        ], [
            'portale_mostra_situazione.required' => self::FRASE_PORTALE, 'portale_mostra_situazione.boolean' => self::FRASE_PORTALE,
            'portale_conto_corrente_id.integer' => self::FRASE_CONTO,
            'portale_usa_credito.boolean' => self::FRASE_INTERRUTTORE, 'portale_segnalazioni.boolean' => self::FRASE_INTERRUTTORE,
            'gestioni.*.id.*' => self::FRASE_GESTIONE, 'gestioni.*.a_parte.*' => self::FRASE_GESTIONE, 'gestioni.*.conto_corrente_id.*' => self::FRASE_CONTO,
        ]);
        $conti = PosizioneDelPortale::contiDelCondominio((int) $condominio->id);
        $conto = $dati['portale_conto_corrente_id'] ?? null;
        if ($conto !== null && ! $conti->contains('id', (int) $conto)) {
            throw ValidationException::withMessages(['portale_conto_corrente_id' => self::FRASE_CONTO]);
        }
        $gestioni = $this->gestioniDaSalvare($condominio, $dati['gestioni'] ?? [], PosizioneDelPortale::contiPerLeGestioniAParte((int) $condominio->id));
        \Illuminate\Support\Facades\DB::transaction(function () use ($condominio, $dati, $conto, $gestioni, $request) {
            ImpostazioniCondominio::updateOrCreate(['condominio_id' => $condominio->id], [
                'portale_mostra_situazione' => (bool) $dati['portale_mostra_situazione'],
                'portale_conto_corrente_id' => $conto !== null ? (int) $conto : null,
                'aggiornate_da' => $request->user()?->id,
            ] + array_map(fn ($v) => (bool) $v, array_intersect_key($dati, array_flip(['portale_usa_credito', 'portale_segnalazioni']))));
            // Con il modello, non con una query: il cambio resta nel registro delle modifiche della gestione (`RegistraLeModifiche`).
            foreach (\App\Models\Gestione::query()->whereKey(array_keys($gestioni))->where('condominio_id', $condominio->id)->get() as $g) {
                $g->fill($gestioni[(int) $g->id]);
                if ($g->isDirty()) {
                    $g->save();
                }
            }
        });

        return back()->with($this->flashSuccess('Portale dei condòmini salvato: vale solo per ' . $condominio->nome . '.'));
    }

    /**
     * Le righe di «Le gestioni che si pagano a parte» da salvare, controllate: ogni gestione dev'essere di questo condominio, e il conto di una cassa
     * bancaria di questo condominio, attiva e con un IBAN ({@see PosizioneDelPortale::contiPerLeGestioniAParte()}: `ContoCorrente` è polimorfico, e un id
     * scritto a mano poteva mostrare l'IBAN di un fornitore; una cassa chiusa darebbe un conto chiuso). Una gestione spenta torna al conto del palazzo:
     * il suo conto si toglie. Il caso: «Lavori facciata 2026» a parte con il conto della BCC; la «Ordinaria 2027» resta nella cifra del palazzo, senza
     * conto suo.
     *
     * @param  list<array{id: int, a_parte: bool, conto_corrente_id?: int|null}>  $righe
     * @param  \Illuminate\Support\Collection<int, \App\Models\ContoCorrente>  $conti
     * @return array<int, array{portale_a_parte: bool, portale_conto_corrente_id: int|null}>
     */
    private function gestioniDaSalvare(Condominio $condominio, array $righe, \Illuminate\Support\Collection $conti): array
    {
        if ($righe === []) {
            return [];
        }
        $ids = array_map(fn (array $r) => (int) $r['id'], $righe);
        $delCondominio = \App\Models\Gestione::query()->where('condominio_id', $condominio->id)->whereKey($ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $esito = [];
        foreach ($righe as $i => $r) {
            if (! in_array((int) $r['id'], $delCondominio, true)) {
                throw ValidationException::withMessages(["gestioni.{$i}.id" => self::FRASE_GESTIONE]);
            }
            $aParte = (bool) $r['a_parte'];
            $suo = $aParte && isset($r['conto_corrente_id']) && $r['conto_corrente_id'] !== null ? (int) $r['conto_corrente_id'] : null;
            if ($suo !== null && ! $conti->contains('id', $suo)) {
                throw ValidationException::withMessages(["gestioni.{$i}.conto_corrente_id" => self::FRASE_CONTO]);
            }
            $esito[(int) $r['id']] = ['portale_a_parte' => $aParte, 'portale_conto_corrente_id' => $suo];
        }

        return $esito;
    }

    /**
     * Le gestioni della sezione «Le gestioni che si pagano a parte»: quelle di un esercizio in corso o terminato del condominio (le altre non hanno
     * rate da pagare adesso), e quelle già segnate a parte, che si possono sempre togliere. Dalla più vecchia.
     *
     * @return list<array{id: int, nome: string, a_parte: bool, conto_corrente_id: int|null}>
     */
    private function gestioniDelPortale(Condominio $condominio): array
    {
        // Un conto scelto che non va più bene (la cassa disattivata, o non più bancaria) si mostra come «Il conto del palazzo»: è quello che il portale usa.
        $validi = PosizioneDelPortale::contiPerLeGestioniAParte((int) $condominio->id)->pluck('id')->map(fn ($id) => (int) $id)->flip();

        return \App\Models\Gestione::query()->where('condominio_id', $condominio->id)
            ->where(fn ($q) => $q->where('portale_a_parte', true)
                ->orWhereHas('esercizi', fn ($e) => $e->where('esercizi.condominio_id', $condominio->id)->whereIn('esercizi.stato', \App\Models\Esercizio::SCRIVIBILI)))
            ->orderBy('data_inizio')->orderBy('id')
            ->get(['id', 'nome', 'portale_a_parte', 'portale_conto_corrente_id'])
            ->map(fn (\App\Models\Gestione $g) => [
                'id' => (int) $g->id,
                'nome' => (string) $g->nome,
                'a_parte' => (bool) $g->portale_a_parte,
                'conto_corrente_id' => $g->portale_conto_corrente_id !== null && isset($validi[(int) $g->portale_conto_corrente_id])
                    ? (int) $g->portale_conto_corrente_id : null,
            ])->values()->all();
    }

    /**
     * La sezione «Il portale dei condòmini» per la pagina: le scelte salvate, i conti delle casse del condominio come voci del menu (il predefinito lo
     * dice) e la riga «Adesso» per le due posizioni dell'interruttore, con un esempio vero: la prima persona del condominio con un account e delle rate.
     *
     * @return array{mostra_situazione: bool, conto_corrente_id: int|null, conti: list<array{value: string, label: string}>, conti_a_parte: list<array{value: string, label: string}>, adesso: array{spento: string, acceso: string}, gestioni: list<array<string, mixed>>}
     */
    private function portalePerLaPagina(Condominio $condominio): array
    {
        $voce = fn (\App\Models\ContoCorrente $c) => [
            'value' => (string) $c->id,
            'label' => implode(' · ', array_filter([trim((string) $c->istituto) ?: trim((string) $c->intestatario), PosizioneDelPortale::iban($c->iban)]))
                . ($c->predefinito ? ' (predefinito)' : ''),
        ];
        $conti = PosizioneDelPortale::contiDelCondominio((int) $condominio->id)->map($voce)->values()->all();

        return ImpostazioniCondominio::delCondominio((int) $condominio->id)->perIlPortale() + [
            'conti' => $conti,
            // Il menu del conto di una gestione a parte: solo le casse bancarie attive con un IBAN (1.13.0-beta.6), come la lettera di sollecito.
            'conti_a_parte' => PosizioneDelPortale::contiPerLeGestioniAParte((int) $condominio->id)->map($voce)->values()->all(),
            'adesso' => [
                'spento' => 'Adesso: nessun condòmino di ' . $condominio->nome . ' vede cifre nel portale.',
                'acceso' => $this->adessoAcceso($condominio),
            ],
            // «Le gestioni che si pagano a parte» (1.13.0-beta.6, Coda 1054).
            'gestioni' => $this->gestioniDelPortale($condominio),
        ];
    }

    /** «Adesso: Cecilia Angeli vede € 83,00 da pagare e i suoi 3 versamenti.» con la prima persona del condominio che ha un account e delle rate. */
    private function adessoAcceso(Condominio $condominio): string
    {
        $persone = \App\Models\Anagrafica::query()->whereNotNull('user_id')
            ->whereHas('immobili', fn ($q) => $q->where('immobili.condominio_id', $condominio->id))->orderBy('id')->limit(20)->get();
        foreach ($persone as $persona) {
            $lettura = PosizioneDelPortale::leggi((int) $condominio->id, $persona);
            if ($lettura['righe'] === []) {
                continue;
            }
            $daPagare = (int) $lettura['riepilogo']['da_pagare'];
            $versamenti = count($lettura['versamenti']);
            $quanti = match ($versamenti) { 0 => 'nessun versamento', 1 => 'il suo versamento', default => "i suoi {$versamenti} versamenti" };

            return 'Adesso: ' . $persona->nome . ' vede ' . ($daPagare > 0 ? \App\Helpers\MoneyHelper::format($daPagare) . ' da pagare' : 'che è in regola')
                . ' e ' . $quanti . ', e solo i suoi.';
        }

        return 'Adesso: ogni condòmino vede le sue rate, i suoi versamenti e il suo estratto conto, e solo i suoi.';
    }

    public function update(Request $request, Condominio $condominio): RedirectResponse
    {
        Gate::authorize('update', $condominio);

        $dati = $request->validate([
            'recupero_salita' => ['required', Rule::in(ImpostazioniCondominio::SALITE)],
            'recupero_suggerisce_azione' => ['required', 'boolean'],
        ], [
            'recupero_salita.required' => self::FRASE_SALITA, 'recupero_salita.in' => self::FRASE_SALITA,
            'recupero_suggerisce_azione.required' => self::FRASE_AZIONE, 'recupero_suggerisce_azione.boolean' => self::FRASE_AZIONE,
        ]);
        ImpostazioniCondominio::updateOrCreate(['condominio_id' => $condominio->id], [
            'recupero_salita' => $dati['recupero_salita'],
            'recupero_suggerisce_azione' => (bool) $dati['recupero_suggerisce_azione'],
            'aggiornate_da' => $request->user()?->id,
        ]);

        return back()->with($this->flashSuccess('Impostazioni salvate: valgono solo per ' . $condominio->nome . '.'));
    }
}
