<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Events\Comunicazioni\NotifyUserOfCreatedComunicazione;
use App\Listeners\Gestionale\SyncScadenziarioWithFattura;
use App\Models\Comunicazione;
use App\Models\EmailFerma;
use App\Models\Evento;
use App\Models\Gestionale\RegistroInvio;
use App\Models\User;
use App\Notifications\Gestionale\RicevutaIncassoNotification;
use App\Notifications\Users\AvvisoDiSicurezzaNotification;
use App\Services\Coda\EmailFerme;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__ . '/../Gestionale/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

/**
 * Le email ferme da più di 72 ore: non partono e non spariscono, si trattengono in `email_ferme` e nasce un compito nell'Action inbox; decide chi può mandare
 * quel tipo di email. Il fermo è un ascoltatore di `JobProcessing`: vale per ogni worker. Gli ascoltatori del gestionale non si trattengono mai, l'avviso di
 * sicurezza nemmeno.
 *
 * Che cosa NON copre: la finestra dell'elenco (le pagine), il ripristino che azzera la tabella (lo fa il servizio del ripristino); le tre vie del worker le
 * prova `tests/Feature/Pianificatore/` (il webhook e il pianificatore alle richieste).
 */
class EfLavoroDiProva implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(): void
    {
        Cache::put('ef_lavoro_girato', true);
    }
}

function efCoda(): void
{
    config(['queue.default' => 'database', 'mail.default' => 'array']);
    app('mail.manager')->forgetMailers();
}

function efLavora(): void
{
    Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--tries' => 1, '--memory' => 2048]);
}

function efMessaggi(): int
{
    return count(app('mailer')->getSymfonyTransport()->messages());
}

/** Una ricevuta per email accodata `$giorni` giorni fa. */
function efRicevutaInCoda($test, int $giorni, ?object $s = null): object
{
    $s ??= scenarioRicevutaIncasso();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $test->travel(-$giorni)->days();
    $test->actingAs(amministratoreRicevute())
        ->postJson(route('admin.gestionale.ricevute.invia', ['condominio' => $s->condominio->id]),
            ['incassi' => [$incasso->id], 'indirizzi' => ['email'], 'bollo_sopra' => 'assolta', 'modo_bollo' => 'virtuale', 'bollo_sotto' => 'non_dovuta'])
        ->assertOk()->assertJson(['messaggi' => 1]);
    $test->travelBack();

    return $s;
}

/** Un collaboratore con il pannello e i permessi dati. */
function efCollaboratore(array $permessi = []): User
{
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'collaboratore', 'guard_name' => 'web']);
    $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']));
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole($ruolo);
    foreach ($permessi as $p) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
    }

    return $user;
}

/** Una comunicazione pubblicata nel condominio, il cui ascoltatore è in coda da `$giorni` giorni. */
function efComunicazioneInCoda($test, object $s, int $giorni): Comunicazione
{
    $comunicazione = Comunicazione::factory()->create(['subject' => 'Lavori al tetto', 'is_published' => true, 'is_approved' => true]);
    $comunicazione->condomini()->attach($s->condominio->id);
    $test->travel(-$giorni)->days();
    event(new NotifyUserOfCreatedComunicazione([], $comunicazione));
    $test->travelBack();

    return $comunicazione;
}

test('una ricevuta in coda da 4 giorni non parte: si trattiene intatta, la riga del registro resta «in coda» e nasce il compito del condominio', function () {
    efCoda();
    $s = efRicevutaInCoda($this, 4);
    $payload = DB::table('jobs')->value('payload');
    $riga = RegistroInvio::sole();

    efLavora();

    $ferma = EmailFerma::sole();
    $compito = Evento::where('tipo', 'email_ferme')->sole();
    expect(efMessaggi())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($ferma->payload)->toBe($payload)
        ->and($ferma->classe)->toBe(RicevutaIncassoNotification::class)
        ->and($ferma->condominio_id)->toBe($s->condominio->id)
        ->and($ferma->righe_registro)->toBe([$riga->id])
        ->and($ferma->argomento)->toStartWith('Ricevuta')
        ->and($ferma->argomento)->toContain('Anna')
        ->and($riga->fresh()->stato)->toBe('in_coda')
        ->and($compito->title)->toBe('1 email ferma dal ' . \App\Helpers\DateHelper::comeSiLegge(now()->subDays(4))->format('d/m'))
        ->and($compito->is_completed)->toBeFalse()
        ->and($compito->condomini->pluck('id')->all())->toBe([$s->condominio->id])
        ->and($compito->meta['action_url'])->toBe(route('admin.inbox', ['condominio_id' => $s->condominio->id, 'email_ferme' => $s->condominio->id], false));
});

test('la stessa ricevuta in coda da 2 giorni parte', function () {
    efCoda();
    efRicevutaInCoda($this, 2);

    efLavora();

    expect(efMessaggi())->toBe(1)
        ->and(EmailFerma::count())->toBe(0)
        ->and(RegistroInvio::sole()->stato)->toBe('inviata')
        ->and(Evento::where('tipo', 'email_ferme')->count())->toBe(0);
});

test('un ascoltatore del gestionale in coda da 10 giorni gira, e l\'avviso di sicurezza vecchio parte: non si trattengono mai', function () {
    efCoda();
    EfLavoroDiProva::dispatch();
    // Il lavoro porta il nome di un ascoltatore dello scadenziario, come lo scrive Laravel, e ha 10 giorni.
    $lavoro = DB::table('jobs')->sole();
    $payload = json_decode($lavoro->payload, true);
    $payload['displayName'] = SyncScadenziarioWithFattura::class;
    $payload['createdAt'] = now()->subDays(10)->getTimestamp();
    DB::table('jobs')->where('id', $lavoro->id)->update(['payload' => json_encode($payload)]);

    efLavora();

    expect(Cache::get('ef_lavoro_girato'))->toBeTrue()
        ->and(EmailFerma::count())->toBe(0)
        ->and(EmailFerme::vaTrattenuto(['displayName' => AvvisoDiSicurezzaNotification::class], now()->subDays(10)->getTimestamp()))->toBeFalse()
        ->and(EmailFerme::vaTrattenuto(['displayName' => RicevutaIncassoNotification::class], now()->subDays(10)->getTimestamp()))->toBeTrue()
        ->and(EmailFerme::vaTrattenuto(['displayName' => RicevutaIncassoNotification::class, 'decisione' => 'manda'], now()->subDays(10)->getTimestamp()))->toBeFalse()
        // Una classe che non è in nessuno dei due elenchi (di un plugin) parte come prima.
        ->and(EmailFerme::vaTrattenuto(['displayName' => 'Plugin\\Avviso'], now()->subDays(10)->getTimestamp()))->toBeFalse();
});

test('«Manda» rimette il lavoro in coda con la chiave decisione: al giro dopo parte, non si ritrattiene, la riga del registro va a «inviata» e il compito si chiude', function () {
    efCoda();
    $s = efRicevutaInCoda($this, 4);
    efLavora();
    $ferma = EmailFerma::sole();

    $this->actingAs(amministratoreRicevute())->postJson(route('admin.email-ferme.manda'), ['ids' => [$ferma->id]])
        ->assertOk()->assertJson(['mandate' => 1, 'non_mandate' => 0]);

    $payload = json_decode(DB::table('jobs')->value('payload'), true);
    expect($payload['decisione'])->toBe('manda')
        ->and(EmailFerma::count())->toBe(0);

    efLavora();

    $compito = Evento::where('tipo', 'email_ferme')->sole();
    expect(efMessaggi())->toBe(1)
        ->and(EmailFerma::count())->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(RegistroInvio::sole()->stato)->toBe('inviata')
        ->and($compito->is_completed)->toBeTrue()
        ->and(DB::table('registro_modifiche')->where('oggetto_tipo', 'email_ferme')->value('riepilogo'))->toBe('Email ferme: 1 mandata');
});

test('«Non mandare» toglie la riga: il registro degli invii dice chi l\'ha deciso e quando, nessuna email parte e il compito si chiude', function () {
    efCoda();
    efRicevutaInCoda($this, 4);
    efLavora();
    $chi = amministratoreRicevute();
    $chi->update(['name' => 'Giulia Neri']);
    // La decisione alle 00:30 di Roma (la prossima), quando a Greenwich è ancora il giorno prima (Code 952 e 958): il registro scrive il giorno di Roma. La data
    // attesa si scrive dall'ora di Roma, non con la funzione del programma, e la prova controlla che quella di Greenwich sia un'altra.
    $alle = \Illuminate\Support\Carbon::now('Europe/Rome')->addDay()->setTime(0, 30);
    $this->travelTo($alle->copy()->utc());

    $this->actingAs($chi)->postJson(route('admin.email-ferme.non-mandare'), ['ids' => [EmailFerma::sole()->id]])
        ->assertOk()->assertJson(['mandate' => 0, 'non_mandate' => 1]);
    efLavora();

    $riga = RegistroInvio::sole();
    expect(now()->format('d/m/Y'))->not->toBe($alle->format('d/m/Y'))
        ->and(efMessaggi())->toBe(0)
        ->and(EmailFerma::count())->toBe(0)
        ->and($riga->stato)->toBe('non_partita')
        ->and($riga->errore)->toBe('Non mandata: deciso da Giulia Neri il ' . $alle->format('d/m/Y'))
        ->and(Evento::where('tipo', 'email_ferme')->sole()->is_completed)->toBeTrue()
        ->and(DB::table('registro_modifiche')->where('oggetto_tipo', 'email_ferme')->value('riepilogo'))->toBe('Email ferme: 1 non mandata');
});

test('l\'ascoltatore di una comunicazione fermo da 4 giorni si trattiene sotto il suo argomento, con le persone contate adesso; l\'elenco risponde con le righe', function () {
    efCoda();
    $s = efRicevutaInCoda($this, 4);
    efComunicazioneInCoda($this, $s, 5);
    efLavora();

    expect(EmailFerma::count())->toBe(2)
        ->and(Evento::where('tipo', 'email_ferme')->sole()->title)->toBe('2 email ferme dal ' . \App\Helpers\DateHelper::comeSiLegge(now()->subDays(5))->format('d/m'));

    $elenco = $this->actingAs(amministratoreRicevute())->getJson(route('admin.email-ferme.index', ['condominio' => $s->condominio->id]))
        ->assertOk()->json();
    $righe = collect($elenco['righe'])->keyBy('famiglia');
    expect($elenco['totale'])->toBe(2)
        ->and($elenco['puo_decidere'])->toBeTrue()
        ->and($righe['comunicazioni']['argomento'])->toBe('Comunicazione «Lavori al tetto»')
        ->and($righe['comunicazioni']['a_chi_la_vede_oggi'])->toBeTrue()
        ->and($righe['comunicazioni']['destinatari'])->toBeInt()
        ->and($righe['comunicazioni']['si_puo_mandare'])->toBeTrue()
        ->and($righe['gestionale']['righe_registro'])->toBe([RegistroInvio::sole()->id])
        ->and($righe['gestionale']['condominio']['id'])->toBe($s->condominio->id)
        ->and(array_key_exists('payload', $righe['gestionale']))->toBeFalse();
});

test('un collaboratore senza «Pubblica comunicazioni» manda la ricevuta ma non la comunicazione: 403 e niente deciso; la riga gli dice chi decide', function () {
    efCoda();
    $s = efRicevutaInCoda($this, 4);
    efComunicazioneInCoda($this, $s, 4);
    efLavora();
    $ricevuta = EmailFerma::where('classe', RicevutaIncassoNotification::class)->sole();
    $comunicazione = EmailFerma::where('classe', '!=', RicevutaIncassoNotification::class)->sole();
    $collaboratore = efCollaboratore();

    $righe = collect($this->actingAs($collaboratore)->getJson(route('admin.email-ferme.index'))->assertOk()->json('righe'))->keyBy('famiglia');
    expect($righe['comunicazioni']['puo_decidere'])->toBeFalse()
        ->and($righe['comunicazioni']['chi_decide'])->toBe('Decide chi può pubblicare le comunicazioni')
        ->and($righe['gestionale']['puo_decidere'])->toBeTrue();

    $this->actingAs($collaboratore)->postJson(route('admin.email-ferme.manda'), ['ids' => [$ricevuta->id, $comunicazione->id]])->assertForbidden();
    $this->actingAs($collaboratore)->postJson(route('admin.email-ferme.non-mandare'), ['ids' => [$comunicazione->id]])->assertForbidden();
    expect(EmailFerma::count())->toBe(2);

    $this->actingAs($collaboratore)->postJson(route('admin.email-ferme.manda'), ['ids' => [$ricevuta->id]])->assertOk();
    expect(EmailFerma::pluck('id')->all())->toBe([$comunicazione->id]);

    // Con il permesso la decide.
    $editore = efCollaboratore(['Pubblica comunicazioni']);
    $this->actingAs($editore)->postJson(route('admin.email-ferme.non-mandare'), ['ids' => [$comunicazione->id]])->assertOk();
    expect(EmailFerma::count())->toBe(0);
});

test('«Manda le spuntate» con le non spuntate: partono le spuntate, le altre no, e il registro delle modifiche scrive un gesto solo', function () {
    efCoda();
    $s = efRicevutaInCoda($this, 4);
    efComunicazioneInCoda($this, $s, 4);
    efLavora();
    $ricevuta = EmailFerma::where('classe', RicevutaIncassoNotification::class)->value('id');
    $comunicazione = EmailFerma::where('classe', '!=', RicevutaIncassoNotification::class)->value('id');

    $this->actingAs(amministratoreRicevute())->postJson(route('admin.email-ferme.manda'), ['ids' => [$ricevuta], 'non_mandare' => [$comunicazione]])
        ->assertOk()->assertJson(['mandate' => 1, 'non_mandate' => 1]);
    efLavora();

    expect(efMessaggi())->toBe(1)
        ->and(EmailFerma::count())->toBe(0)
        ->and(DB::table('registro_modifiche')->where('oggetto_tipo', 'email_ferme')->pluck('riepilogo')->all())->toBe(['Email ferme: 1 mandata, 1 non mandata']);
});

test('chi non ha il pannello non legge l\'elenco e non decide', function () {
    efCoda();
    efRicevutaInCoda($this, 4);
    efLavora();
    $condomino = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($condomino)->getJson(route('admin.email-ferme.index'))->assertForbidden();
    $this->actingAs($condomino)->postJson(route('admin.email-ferme.manda'), ['ids' => [EmailFerma::sole()->id]])->assertForbidden();
    expect(EmailFerma::count())->toBe(1);
});

test('le schermate del registro degli invii sanno quali righe sono ferme e dove si decide', function () {
    efCoda();
    $s = efRicevutaInCoda($this, 4);
    efLavora();
    $riga = RegistroInvio::sole()->id;

    $ferme = EmailFerme::righeDelRegistroFerme([$riga, 999]);
    expect(array_keys($ferme))->toBe([$riga])
        ->and($ferme[$riga]['compito_url'])->toBe(route('admin.inbox', ['condominio_id' => $s->condominio->id, 'email_ferme' => $s->condominio->id], false));
});

test('se il fermo non riesce (la tabella non c\'è ancora), la ricevuta di 4 giorni non parte: torna in coda più tardi, con i tentativi da capo', function () {
    efCoda();
    efRicevutaInCoda($this, 4);
    // Un worker vecchio che gira dopo il cambio dei file: senza la tabella il fermo non può scrivere. La verifica dell'aggiornamento si salta qui per provare
    // l'ascoltatore da solo.
    Cache::put(\App\Support\Pianificatore\AggiornamentoNonFinito::CHIAVE, false, 60);
    \Illuminate\Support\Facades\Schema::drop('email_ferme');

    efLavora();

    $lavoro = DB::table('jobs')->sole();
    expect(efMessaggi())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and((int) $lavoro->attempts)->toBe(0)
        ->and((int) $lavoro->available_at)->toBeGreaterThan(now()->getTimestamp())
        ->and(RegistroInvio::sole()->stato)->toBe('in_coda');
});

test('a metà di un aggiornamento nessun lavoro vecchio parte, nemmeno del gestionale, da nessun worker: aspetta e niente va perso', function () {
    efCoda();
    EfLavoroDiProva::dispatch();
    config(['installer.run_installer' => true, 'app.version' => '9.9.9']);

    efLavora();

    $lavoro = DB::table('jobs')->sole();
    expect(Cache::get('ef_lavoro_girato'))->toBeNull()
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and((int) $lavoro->attempts)->toBe(0);

    // Finito l'aggiornamento, il lavoro parte.
    config(['app.version' => app(\App\Settings\GeneralSettings::class)->version]);
    \App\Support\Pianificatore\AggiornamentoNonFinito::dimentica();
    DB::table('jobs')->update(['available_at' => now()->getTimestamp()]);
    efLavora();
    expect(Cache::get('ef_lavoro_girato'))->toBeTrue();
});

/** Anna con l'account del portale, il permesso di vedere le comunicazioni e la preferenza accesa; la comunicazione dell'amministratore ferma da 5 giorni. */
function efComunicazioneAdAnna($test, object $s): Comunicazione
{
    $anna = User::factory()->create(['email' => $s->anna->email, 'email_verified_at' => now()]);
    $anna->givePermissionTo(Permission::firstOrCreate(['name' => \App\Enums\Permission::VIEW_COMUNICAZIONI->value, 'guard_name' => 'web']));
    \App\Models\NotificationPreference::create(['user_id' => $anna->id, 'type' => 'new_communication', 'enabled' => true]);
    $s->anna->forceFill(['user_id' => $anna->id])->save();
    $comunicazione = Comunicazione::factory()->create(['subject' => 'Lavori al tetto', 'is_published' => true, 'is_approved' => true, 'is_private' => false,
        'created_by' => amministratoreRicevute()->id]);
    $comunicazione->condomini()->attach($s->condominio->id);
    $test->travel(-5)->days();
    event(new NotifyUserOfCreatedComunicazione([], $comunicazione));
    $test->travelBack();

    return $comunicazione;
}

function efPortale(bool $acceso): void
{
    $impostazioni = app(\App\Settings\GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

test('«a chi la vede oggi» conta chi riceve davvero (account, preferenza, permesso, tolto l\'autore): il numero dell\'elenco è quello delle email che partono', function () {
    efCoda();
    efPortale(true);
    $s = efRicevutaInCoda($this, 4);
    efComunicazioneAdAnna($this, $s);
    efLavora();
    $riga = collect($this->actingAs(amministratoreRicevute())->getJson(route('admin.email-ferme.index', ['condominio' => $s->condominio->id]))->json('righe'))
        ->firstWhere('famiglia', 'comunicazioni');
    $messaggiPrima = efMessaggi();

    $this->actingAs(amministratoreRicevute())->postJson(route('admin.email-ferme.manda'), ['ids' => $riga['ids']])->assertOk();
    efLavora();

    expect($riga['destinatari'])->toBe(1)
        ->and(efMessaggi() - $messaggiPrima)->toBe(1);
});

test('a portale spento le righe degli avvisi del portale non hanno la casella e dicono perché; «Manda» le rifiuta e non parte niente; la ricevuta sì', function () {
    efCoda();
    efPortale(true);
    $s = efRicevutaInCoda($this, 4);
    efComunicazioneAdAnna($this, $s);
    efLavora();
    efPortale(false);
    $ricevuta = EmailFerma::where('classe', RicevutaIncassoNotification::class)->value('id');
    $comunicazione = EmailFerma::where('classe', '!=', RicevutaIncassoNotification::class)->value('id');

    $righe = collect($this->actingAs(amministratoreRicevute())->getJson(route('admin.email-ferme.index', ['condominio' => $s->condominio->id]))->json('righe'))
        ->keyBy('famiglia');
    expect($righe['comunicazioni']['si_puo_mandare'])->toBeFalse()
        ->and($righe['comunicazioni']['puo_decidere'])->toBeTrue()
        ->and($righe['comunicazioni']['non_parte'])->toBe(\App\Support\PortaleCondomini::AVVISO_FERMO_SPENTO)
        ->and($righe['gestionale']['si_puo_mandare'])->toBeTrue()
        ->and($righe['gestionale']['non_parte'])->toBeNull();

    $this->actingAs(amministratoreRicevute())->postJson(route('admin.email-ferme.manda'), ['ids' => [$ricevuta, $comunicazione]])
        ->assertStatus(422)->assertJson(['message' => \App\Support\PortaleCondomini::AVVISO_FERMO_SPENTO]);
    expect(EmailFerma::count())->toBe(2);

    $this->actingAs(amministratoreRicevute())->postJson(route('admin.email-ferme.manda'), ['ids' => [$ricevuta], 'non_mandare' => [$comunicazione]])->assertOk();
    efLavora();
    expect(efMessaggi())->toBe(1)
        ->and(EmailFerma::count())->toBe(0);
});

test('dopo un ripristino il compito delle email ferme si chiude e le righe del registro rimaste «in coda» dicono che non sono partite, e perché', function () {
    efCoda();
    efRicevutaInCoda($this, 4);
    efLavora();
    expect(Evento::where('tipo', 'email_ferme')->sole()->is_completed)->toBeFalse();

    $manager = app(\App\Services\Restore\RestoreManager::class);
    (new ReflectionMethod($manager, 'resetVolatileState'))->invoke($manager);

    $riga = RegistroInvio::sole();
    expect(EmailFerma::count())->toBe(0)
        ->and(Evento::where('tipo', 'email_ferme')->sole()->is_completed)->toBeTrue()
        ->and($riga->stato)->toBe('non_partita')
        ->and($riga->errore)->toBe(EmailFerme::AZZERATA_DAL_RIPRISTINO);
});

test('dubbio 1: la coda passata a «sync» dopo il fermo; «Manda» fa partire la ricevuta subito, perché nessun worker prenderebbe un lavoro rimesso sul database', function () {
    efCoda();
    efRicevutaInCoda($this, 4);
    efLavora();
    $ferma = EmailFerma::sole();
    config(['queue.default' => 'sync']);

    $this->actingAs(amministratoreRicevute())->postJson(route('admin.email-ferme.manda'), ['ids' => [$ferma->id]])->assertOk();

    expect(efMessaggi())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(RegistroInvio::sole()->stato)->toBe('inviata');
});

test('il compito delle email ferme ha solo «Ricordamelo»: «Fatto», «Non serve», «Completa» e «Rifiuta» non lo chiudono, e il suo giorno è quello dell\'email più vecchia', function () {
    efCoda();
    $s = efRicevutaInCoda($this, 4);
    efLavora();
    $compito = Evento::where('tipo', 'email_ferme')->sole();
    expect($compito->start_time->format('d/m'))->toBe(\App\Helpers\DateHelper::comeSiLegge(now()->subDays(4))->format('d/m'));

    // Se ne ferma una più vecchia: il titolo e il giorno del compito vanno con lei.
    efComunicazioneInCoda($this, $s, 6);
    efLavora();
    $giorno = \App\Helpers\DateHelper::comeSiLegge(now()->subDays(6))->format('d/m');
    expect($compito->fresh()->title)->toBe("2 email ferme dal {$giorno}")
        ->and($compito->fresh()->start_time->format('d/m'))->toBe($giorno);

    $utente = efCollaboratore(['Visualizza scadenze in agenda', 'Modifica scadenza in agenda']);
    $frase = EmailFerme::FRASE_SOLO_RICORDAMELO;
    $this->actingAs($utente)->post(route('admin.inbox.risposta', $compito), ['tipo' => 'fatto'])->assertSessionHasErrors(['tipo' => $frase]);
    $this->actingAs($utente)->post(route('admin.inbox.risposta', $compito), ['tipo' => 'non_serve', 'motivo' => 'non mi serve'])->assertSessionHasErrors(['tipo' => $frase]);
    $this->actingAs($utente)->patch(route('admin.inbox.complete', $compito))->assertSessionHasErrors(['tipo' => $frase]);
    $this->actingAs($utente)->post(route('admin.inbox.reject', $compito), ['reason' => 'non mi serve'])->assertSessionHasErrors(['reason' => $frase]);
    expect($compito->fresh()->is_completed)->toBeFalse();

    // «Ricordamelo» non sposta il giorno del compito: scrive un promemoria a parte.
    $prima = $compito->fresh()->start_time->toDateTimeString();
    $this->actingAs($utente)->post(route('admin.inbox.risposta', $compito), ['tipo' => 'ricordamelo', 'giorno' => now()->addDays(3)->format('Y-m-d')])->assertSessionHasNoErrors();
    expect($compito->fresh()->start_time->toDateTimeString())->toBe($prima);
});
