<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Http\Controllers\Allegati\AllegatoController;
use App\Http\Controllers\Anagrafiche\Utenti\AnagraficaController;
use App\Http\Controllers\Comunicazioni\ComunicazioneCommentoController;
use App\Http\Controllers\Comunicazioni\Utenti\ComunicazioneController;
use App\Http\Controllers\Comunicazioni\Utenti\ComunicazionePresaVisioneController;
use App\Http\Controllers\Documenti\Utenti\CategoriaDocumentoController;
use App\Http\Controllers\Documenti\Utenti\DocumentoController;
use App\Http\Controllers\Segnalazioni\Utenti\SegnalazioneController;
use App\Http\Controllers\Dashboard\UserDashboardController;
use App\Http\Controllers\Eventi\Utenti\EventoController;
use App\Http\Controllers\Eventi\Utenti\PaymentReportingController;
use App\Http\Controllers\Notifications\NotificationPreferenceController;
use App\Http\Controllers\Portale\AssembleeDelPortaleController;
use App\Http\Controllers\Portale\PosizioneDelPortaleController;
use App\Http\Controllers\Portale\ProfiloDelPortaleController;
use App\Http\Controllers\Portale\RichiesteDalPortaleController;
use App\Http\Controllers\Segnalazioni\CommentoController;
use Illuminate\Support\Facades\Route;

Route::prefix('user')->as('user.')->middleware(['auth', 'verified'])->group(function () {

    // La pagina dove chi non ha ancora un'anagrafica completa i suoi dati, e le preferenze delle
    // notifiche: restano fuori dal gruppo qui sotto, che ci rimanda chi non ce l'ha.
    // Solo il primo inserimento dei propri dati: le altre azioni non sono mai state scritte (`RotteSenzaMetodiVuotiTest`).
    Route::resource('anagrafiche', AnagraficaController::class)
        ->only(['create', 'store']);

    // Il condòmino va ai suoi «Avvisi per email» del profilo (`portale.rimanda`); chi ha il pannello e un'anagrafica vede la pagina di prima.
    Route::get('settings/notifications', [NotificationPreferenceController::class, 'index'])
        ->middleware('portale.rimanda')
        ->name('settings.notifications.index');
    
    Route::put('settings/notifications', [NotificationPreferenceController::class, 'update'])
        ->name('settings.notifications.update');

    // Il portale legge i palazzi dall'anagrafica collegata all'account: senza, le pagine andavano in
    // errore 500. Chi non ce l'ha (e non ha il pannello) va a completare i suoi dati, con la frase
    // che dice perché (decisione 134.4, `CheckHasAnagrafica`).
    // Il profilo del portale (1.13.0-beta.5, tappa 11): «Il mio profilo», «Password e accesso», «Avvisi per email» e le due richieste allo studio
    // (eliminare l'account, correggere i dati: decisioni 709 e 1480). Fuori dal gruppo qui sotto, come le impostazioni: l'account si apre anche
    // senza anagrafica. Le pagine parlano solo dell'account che chiede: nessun id nell'indirizzo. La password delle richieste conta fra le prove
    // della password attuale (`password-attuale`), come la cancellazione e il cambio dell'email.
    Route::middleware('portale.telaio')->group(function () {
        Route::get('profilo', [ProfiloDelPortaleController::class, 'profilo'])->name('profilo');
        Route::get('profilo/accesso', [ProfiloDelPortaleController::class, 'accesso'])->name('profilo.accesso');
        Route::get('profilo/avvisi', [ProfiloDelPortaleController::class, 'avvisi'])->name('profilo.avvisi');
        Route::patch('profilo/avvisi', [ProfiloDelPortaleController::class, 'cambiaGliAvvisi'])->name('profilo.avvisi.update');
        Route::post('profilo/eliminazione', [RichiesteDalPortaleController::class, 'chiediDiEliminare'])
            ->middleware('throttle:password-attuale')
            ->name('profilo.eliminazione.store');
        Route::delete('profilo/eliminazione', [RichiesteDalPortaleController::class, 'annullaLEliminazione'])->name('profilo.eliminazione.destroy');
        Route::post('profilo/correzione', [RichiesteDalPortaleController::class, 'chiediUnaCorrezione'])->name('profilo.correzione.store');
        Route::delete('profilo/correzione', [RichiesteDalPortaleController::class, 'annullaLaCorrezione'])->name('profilo.correzione.destroy');
    });

    // `portale.telaio`: i palazzi della persona, il palazzo scelto (`?condominio=`, 404 se non è suo) e i numeri del menu, per ogni pagina.
    Route::middleware(['CheckHasAnagrafica', 'portale.telaio'])->group(function () {

    Route::get('/dashboard', UserDashboardController::class)
        ->name('dashboard');

    // «La mia posizione» (tappa 13, decisioni 1497–1506): la copia della ricevuta di un versamento e l'estratto conto in PDF, solo della persona e con
    // «I condòmini vedono la loro posizione» acceso nel palazzo (1505), altrimenti 404. La pagina, `user.posizione`, sta in fondo al gruppo: la sua
    // rotta accende la voce del menu.
    Route::get('ricevute/{incasso}', [PosizioneDelPortaleController::class, 'ricevuta'])
        ->where('incasso', '[0-9]+')
        ->name('ricevute.show');
    // L'avviso di compensazione emesso dallo studio (1.13.0-beta.6, Coda 1147), con gli stessi controlli della ricevuta.
    Route::get('avvisi-compensazione/{incasso}', [PosizioneDelPortaleController::class, 'avvisoDiCompensazione'])
        ->where('incasso', '[0-9]+')
        ->name('avvisi-compensazione.show');
    Route::get('estratto-conto/{condominio}.pdf', [PosizioneDelPortaleController::class, 'estrattoConto'])
        ->where('condominio', '[0-9]+')
        ->name('estratto-conto');
    
    Route::resource('segnalazioni', SegnalazioneController::class)
        ->parameters([
            'segnalazioni' => 'segnalazione'
        ]);
    
    /*
    |--------------------------------------------------------------------------
    | Commenti Segnalazioni Routes (Utenti)
    |--------------------------------------------------------------------------
    */
    Route::post('segnalazioni/{segnalazione}/commenti', [CommentoController::class, 'store'])
        ->name('segnalazioni.commenti.store');

    Route::patch('commenti/{commento}', [CommentoController::class, 'update'])
        ->name('commenti.update');

    Route::delete('commenti/{commento}', [CommentoController::class, 'destroy'])
        ->name('commenti.destroy');

    Route::resource('comunicazioni', ComunicazioneController::class)
        ->parameters([
            'comunicazioni' => 'comunicazione'
        ]);

    Route::post('comunicazioni/{comunicazione}/commenti', [ComunicazioneCommentoController::class, 'store'])
        ->name('comunicazioni.commenti.store');

    Route::post('comunicazioni/{comunicazione}/presa-visione', ComunicazionePresaVisioneController::class)
        ->name('comunicazioni.presa-visione');

    /*
    |--------------------------------------------------------------------------
    | Allegati Segnalazioni e Comunicazioni Routes (Utenti)
    |--------------------------------------------------------------------------
    */
    Route::post('segnalazioni/{segnalazione}/allegati', [AllegatoController::class, 'storeSegnalazione'])
        ->name('segnalazioni.allegati.store');

    Route::post('comunicazioni/{comunicazione}/allegati', [AllegatoController::class, 'storeComunicazione'])
        ->name('comunicazioni.allegati.store');

    Route::get('allegati/{allegato}/apri', [AllegatoController::class, 'apri'])
        ->name('allegati.apri');

    Route::get('allegati/{allegato}/scarica', [AllegatoController::class, 'scarica'])
        ->name('allegati.scarica');

    Route::patch('allegati/{allegato}', [AllegatoController::class, 'update'])
        ->name('allegati.update');

    Route::delete('allegati/{allegato}', [AllegatoController::class, 'destroy'])
        ->name('allegati.destroy');

    // `only()` e non `except(['update'])`: l'`update` sta a parte più sotto perché accetta anche
    // `POST`. L'`except` però lasciava registrate anche `index` e `show`, che il
    // `DocumentoController` dell'area utente non implementa e che rispondevano **500**. Il
    // condòmino i documenti li sfoglia **per categoria** (`categorie-documenti.index` e
    // `.show`), non da un elenco unico: quelle due schermate non sono mai esistite. Rimosse
    // nella beta.62.
    Route::resource('documenti', DocumentoController::class)
        ->parameters([
            'documenti' => 'documento'
        ])
        ->only(['create', 'store', 'edit', 'destroy']);
    
    // Rotta per segnalare il pagamento (Single Action Controller)
    Route::post('eventi/{evento}/segnala-pagamento', PaymentReportingController::class)
        ->name('eventi.report_payment');

    // «Nel mio calendario» dell'agenda del portale (tappa 12): il file `.ics` del palazzo scelto, solo con la sessione. Prima della risorsa, perché
    // `eventi/{evento}` non lo prenda per un evento.
    Route::get('eventi/calendario.ics', [EventoController::class, 'calendario'])
        ->name('eventi.calendario');

    Route::resource('eventi', EventoController::class)
        ->except(['show'])   // mai scritta: gli eventi si leggono dall'agenda
        ->parameters([
            'eventi' => 'evento'
        ]);

    Route::match(['put', 'patch', 'post'], 'documenti/{documento}', [DocumentoController::class, 'update'])
        ->name('documenti.update');

    Route::get('documenti/{documento}/download', [DocumentoController::class, 'download'])
        ->name('documenti.download');

    // `only()` e non un `resource` intero: il `CategoriaDocumentoController` dell'area utente
    // implementa **solo** `index` (l'elenco delle categorie) e `show` (i documenti di una
    // categoria). Le altre cinque — `create`, `store`, `edit`, `update`, `destroy` — puntavano a
    // metodi inesistenti e rispondevano **500**: il condòmino le categorie le consulta, non le
    // gestisce. Rimosse nella beta.62.
    Route::resource('categorie-documenti', CategoriaDocumentoController::class)
        ->parameters([
            'categorie-documenti' => 'categoriaDocumento'
        ])
        ->only(['index', 'show']);

    // Le assemblee del portale (tappa 15; decisioni 684, 681, 640): l'elenco, la pagina, la ricerca di chi può avere la delega, «Dai la delega» e «Revoca»
    // e i tre file della persona (il suo avviso, la delega firmata a mano, la copia del verbale pubblicata). Un'assemblea che la persona non vede è un 404.
    // La rotta dell'elenco accende la voce «Assemblee» del menu.
    Route::get('assemblee', [AssembleeDelPortaleController::class, 'index'])->name('assemblee.index');
    Route::get('assemblee/{assemblea}', [AssembleeDelPortaleController::class, 'show'])->whereNumber('assemblea')->name('assemblee.show');
    Route::get('assemblee/{assemblea}/delegabili', [AssembleeDelPortaleController::class, 'delegabili'])->whereNumber('assemblea')
        ->middleware('throttle:60,1')->name('assemblee.delegabili');
    Route::post('assemblee/{assemblea}/delega', [AssembleeDelPortaleController::class, 'store'])->whereNumber('assemblea')
        ->middleware('throttle:10,1')->name('assemblee.delega.store');
    Route::delete('assemblee/{assemblea}/delega', [AssembleeDelPortaleController::class, 'destroy'])->whereNumber('assemblea')
        ->middleware('throttle:10,1')->name('assemblee.delega.destroy');
    Route::get('assemblee/{assemblea}/avviso', [AssembleeDelPortaleController::class, 'avviso'])->whereNumber('assemblea')->name('assemblee.avviso');
    Route::get('assemblee/{assemblea}/delega/file', [AssembleeDelPortaleController::class, 'delegaFile'])->whereNumber('assemblea')
        ->name('assemblee.delega.file');
    // «Scarica da firmare» (decisione 1541): la delega intestata, da stampare, firmare e caricare.
    Route::get('assemblee/{assemblea}/delega/modulo', [AssembleeDelPortaleController::class, 'moduloDellaDelega'])->whereNumber('assemblea')
        ->middleware('throttle:20,1')->name('assemblee.delega.modulo');
    Route::get('assemblee/{assemblea}/verbale', [AssembleeDelPortaleController::class, 'verbale'])->whereNumber('assemblea')->name('assemblee.verbale');

    // «Ho fatto il bonifico» della cifra unica (1.13.0-beta.6, Coda 1054): un bonifico per le rate scelte, un compito per lo studio. Il server rifà le
    // cifre sotto lock; la rotta di prima, `eventi.report_payment`, resta per una rata sola, senza il credito.
    Route::post('posizione/bonifico', [\App\Http\Controllers\Portale\BonificoDelPortaleController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('posizione.bonifico');

    // «La mia posizione» (tappa 13): l'ultima rotta del gruppo. La sua presenza accende la voce del menu del portale.
    Route::get('posizione', [PosizioneDelPortaleController::class, 'posizione'])
        ->name('posizione');

    }); // fine del gruppo con CheckHasAnagrafica

});