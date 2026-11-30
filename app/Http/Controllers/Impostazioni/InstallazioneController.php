<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Controllers\Impostazioni;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Condominio;
use App\Models\User;
use App\Services\Documenti\SpazioDocumenti;
use App\Support\DiarioDellAvvio;
use App\Support\FunzioniInstallazione;
use App\Support\PersistenzaStorage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Questa installazione» (1.11.0-beta.33): cosa può fare e quanto ha usato, in numeri neutri.
 * Condomini su tetto, spazio su tetto (solo se c'è un tetto: senza, un totale è una curiosità —
 * roadmap, Coda 55), le funzioni accese, dove stanno i documenti. Nessuna parola «piano» se
 * `GESTIONE_PIANO_URL` manca: chi si autoospita vede i suoi fatti e basta.
 */
class InstallazioneController extends Controller
{
    public function __invoke(SpazioDocumenti $spazio, DiarioDellAvvio $diario): Response
    {
        Gate::allowIf(
            fn (User $user) => $user->hasPermissionTo(Permission::MANAGE_GENERAL_SETTINGS->value),
            __('errors.403_message')
        );

        $limiteSpazio = $spazio->limiteByte();

        return Inertia::render('impostazioni/impostazioniInstallazione', [
            'versione' => (string) config('app.version'),
            'condomini' => Condominio::query()->where('is_demo', false)->count(),
            'condomini_dimostrativi' => Condominio::query()->where('is_demo', true)->count(),
            'limite_condomini' => (int) config('kondomanager.limite_condomini', 0),
            // Lo spazio si calcola solo se c'è un tetto: senza, la riga non compare e la query non si fa.
            'spazio_usato_byte' => $limiteSpazio !== null ? $spazio->usatoByte() : null,
            'limite_spazio_byte' => $limiteSpazio,
            'funzioni' => FunzioniInstallazione::mappa(),
            'documenti_stato' => PersistenzaStorage::statoDocumenti(),
            'gestione_piano_url' => config('kondomanager.gestione_piano_url') ?: null,
            // L'avvio del contenitore (Coda 625): fuori dal contenitore non c'è.
            'ultimo_avvio' => config('kondomanager.container', false) ? $this->ultimoAvvio($diario) : null,
        ]);
    }

    /** @return array{esito: string, passo: ?string, data: string, ora: string, secondi: ?int}|null */
    private function ultimoAvvio(DiarioDellAvvio $diario): ?array
    {
        $avvio = $diario->ultimoAvvio();
        if ($avvio === null) {
            return null;
        }

        $quando = Carbon::parse($avvio['inizio'])->setTimezone((string) config('app.user_timezone', 'Europe/Rome'));

        return [
            'esito' => $avvio['esito'],
            'passo' => $avvio['passo'],
            'data' => $quando->format('d/m'),
            'ora' => $quando->format('H:i'),
            'secondi' => $avvio['secondi'],
        ];
    }
}
