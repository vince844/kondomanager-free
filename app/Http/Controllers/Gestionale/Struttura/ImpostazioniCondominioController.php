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
 * portale dei condòmini» (1505), l'interruttore delle cifre del portale e il conto per i bonifici, con il suo «Salva» ({@see portale()}). Aprire la
 * pagina non scrive niente (senza la riga valgono le scelte di serie); le salva chi modifica il condominio (`CondominioPolicy::update`, «Modifica
 * condomini»), gli altri le vedono.
 */
class ImpostazioniCondominioController extends Controller
{
    use HandleFlashMessages, HasCondomini, HasEsercizio;

    public const FRASE_SALITA = 'Scegli che cosa succede dopo una lettera, quando scadono rate nuove.';
    public const FRASE_AZIONE = 'Scegli chi sceglie la prossima azione.';

    public const FRASE_PORTALE = 'Scegli se i condòmini vedono la loro posizione.';

    public const FRASE_CONTO = 'Il conto per i bonifici dev\'essere un conto di una cassa di questo condominio.';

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
     * «Salva» della sezione «Il portale dei condòmini» (1505): l'interruttore «I condòmini vedono la loro posizione» e il conto per i bonifici.
     * Il conto dev'essere quello di una cassa di questo condominio, altrimenti si rifiuta: `ContoCorrente` è polimorfico, e un id scritto a mano poteva
     * mostrare ai condòmini l'IBAN di un fornitore o di un altro condominio. Non cambia il conto predefinito.
     */
    public function portale(Request $request, Condominio $condominio): RedirectResponse
    {
        Gate::authorize('update', $condominio);
        $dati = $request->validate([
            'portale_mostra_situazione' => ['required', 'boolean'],
            'portale_conto_corrente_id' => ['nullable', 'integer'],
        ], [
            'portale_mostra_situazione.required' => self::FRASE_PORTALE, 'portale_mostra_situazione.boolean' => self::FRASE_PORTALE,
            'portale_conto_corrente_id.integer' => self::FRASE_CONTO,
        ]);
        $conto = $dati['portale_conto_corrente_id'] ?? null;
        if ($conto !== null && ! PosizioneDelPortale::contiDelCondominio((int) $condominio->id)->contains('id', (int) $conto)) {
            throw ValidationException::withMessages(['portale_conto_corrente_id' => self::FRASE_CONTO]);
        }
        ImpostazioniCondominio::updateOrCreate(['condominio_id' => $condominio->id], [
            'portale_mostra_situazione' => (bool) $dati['portale_mostra_situazione'],
            'portale_conto_corrente_id' => $conto !== null ? (int) $conto : null,
            'aggiornate_da' => $request->user()?->id,
        ]);

        return back()->with($this->flashSuccess('Portale dei condòmini salvato: vale solo per ' . $condominio->nome . '.'));
    }

    /**
     * La sezione «Il portale dei condòmini» per la pagina: le scelte salvate, i conti delle casse del condominio come voci del menu (il predefinito lo
     * dice) e la riga «Adesso» per le due posizioni dell'interruttore, con un esempio vero: la prima persona del condominio con un account e delle rate.
     *
     * @return array{mostra_situazione: bool, conto_corrente_id: int|null, conti: list<array{value: string, label: string}>, adesso: array{spento: string, acceso: string}}
     */
    private function portalePerLaPagina(Condominio $condominio): array
    {
        $conti = PosizioneDelPortale::contiDelCondominio((int) $condominio->id)->map(fn (\App\Models\ContoCorrente $c) => [
            'value' => (string) $c->id,
            'label' => implode(' · ', array_filter([trim((string) $c->istituto) ?: trim((string) $c->intestatario), PosizioneDelPortale::iban($c->iban)]))
                . ($c->predefinito ? ' (predefinito)' : ''),
        ])->values()->all();

        return ImpostazioniCondominio::delCondominio((int) $condominio->id)->perIlPortale() + [
            'conti' => $conti,
            'adesso' => [
                'spento' => 'Adesso: nessun condòmino di ' . $condominio->nome . ' vede cifre nel portale.',
                'acceso' => $this->adessoAcceso($condominio),
            ],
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
