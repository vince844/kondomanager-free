<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La presa visione chiesta dopo la pubblicazione (1.13.0-beta.6, Coda 1251, decisione 1719). Lunedì lo studio pubblica «Lavori in cortile»; martedì la
 * modifica e accende «Chiedi la presa visione». Prima non partiva niente, o «Comunicazione aggiornata» con «Avvisa via mail», che di serie è spenta: Lucia
 * doveva confermare e non lo sapeva. Adesso al salvataggio parte «Comunicazione da confermare» a chi la vede già e non ha ancora confermato.
 *
 * Non copre l'invio vero (`Notification::fake()`), né il testo sotto l'interruttore della pagina (`ComunicazioniModuliPresaVisione.test.ts`).
 */

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Models\Anagrafica;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Models\Condominio;
use App\Models\User;
use App\Notifications\Comunicazioni\ComunicazioneDaConfermareNotification;
use App\Notifications\Comunicazioni\UpdatedComunicazioneNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Una persona del palazzo con l'accesso al portale; `$avvisi` sono le scelte salvate, senza le quali valgono quelle di serie. @param array<string, bool> $avvisi */
function ccdPersona(Condominio $c, string $nome, array $avvisi = []): Anagrafica
{
    $user = User::factory()->create(['name' => $nome]);
    $user->givePermissionTo(Permission::VIEW_COMUNICAZIONI->value);
    foreach ($avvisi as $tipo => $acceso) {
        DB::table('notification_preferences')->insert(['user_id' => $user->id, 'type' => $tipo, 'enabled' => $acceso, 'created_at' => now(), 'updated_at' => now()]);
    }
    $a = Anagrafica::factory()->create(['nome' => $nome, 'user_id' => $user->id]);
    $a->condomini()->attach($c->id);

    return $a;
}

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->c = Condominio::factory()->create(['nome' => 'Via Roma 1']);
    $this->studio = User::factory()->create(['name' => 'Studio Bianchi']);
    $this->studio->givePermissionTo([Permission::VIEW_COMUNICAZIONI->value, Permission::EDIT_COMUNICAZIONI->value, Permission::ACCESS_ADMIN_PANEL->value, Permission::PUBLISH_COMUNICAZIONI->value]);
    // Lucia non ha mai aperto le sue preferenze.
    $this->lucia = ccdPersona($this->c, 'Lucia Verdi');
    $this->com = Comunicazione::create(['subject' => 'Lavori in cortile', 'description' => 'Da lunedì.', 'priority' => 'alta', 'can_comment' => false, 'is_featured' => false,
        'is_published' => true, 'is_approved' => true, 'chiedi_presa_visione' => false, 'created_by' => $this->studio->id]);
    $this->com->condomini()->attach($this->c->id);
    Notification::fake();
    // Il modulo della pagina, con ciò che cambia.
    $this->salva = fn (array $cambia = []) => $this->actingAs($this->studio)->put(route('admin.comunicazioni.update', ['comunicazione' => $this->com->id]), $cambia + [
        'subject' => $this->com->subject, 'description' => $this->com->description, 'priority' => 'alta', 'can_comment' => false, 'is_featured' => false,
        'is_published' => (bool) $this->com->fresh()->is_published, 'chiedi_presa_visione' => (bool) $this->com->fresh()->chiedi_presa_visione, 'condomini_ids' => [$this->c->id],
        'anagrafiche' => [], 'avvisa_destinatari' => false])->assertSessionHasNoErrors();
});

it('1251 — accesa dopo la pubblicazione, Lucia riceve «Comunicazione da confermare», e niente altro', function () {
    ($this->salva)(['chiedi_presa_visione' => true]);

    Notification::assertSentToTimes($this->lucia->user, ComunicazioneDaConfermareNotification::class, 1);
    Notification::assertCount(1);
});

it('1251 — l\'email dice che la comunicazione è già in bacheca e che la conferma la chiede chi l\'ha modificata, non chi l\'ha scritta', function () {
    $marta = ccdPersona($this->c, 'Marta Neri');
    $this->com->forceFill(['created_by' => $marta->user_id])->saveQuietly();
    ($this->salva)(['chiedi_presa_visione' => true]);

    Notification::assertSentTo($this->lucia->user, ComunicazioneDaConfermareNotification::class, function ($n) {
        $testo = implode("\n", $n->toMail($this->lucia->user)->introLines);

        return str_contains($testo, 'Studio Bianchi') && ! str_contains($testo, 'Marta Neri') && str_contains($testo, 'già nella bacheca');
    });
    // Marta l'ha scritta: non la conferma, e non riceve l'email.
    Notification::assertNotSentTo($marta->user, ComunicazioneDaConfermareNotification::class);
});

it('1251 — chiesta alla pubblicazione, l\'email resta quella di sempre', function () {
    $this->com->update(['is_published' => false]);
    ($this->salva)(['chiedi_presa_visione' => true, 'is_published' => true]);

    Notification::assertSentTo($this->lucia->user, ComunicazioneDaConfermareNotification::class,
        fn ($n) => str_contains(implode("\n", $n->toMail($this->lucia->user)->introLines), 'ha pubblicato una comunicazione'));
    Notification::assertCount(1);
});

it('1251 — chi ha già confermato non la riceve; chi ha aperto senza confermare sì', function () {
    $ugo = ccdPersona($this->c, 'Ugo Rossi');
    ComunicazioneLettura::create(['comunicazione_id' => $this->com->id, 'user_id' => $ugo->user_id, 'presa_visione_il' => now()->subDay()]);
    ComunicazioneLettura::create(['comunicazione_id' => $this->com->id, 'user_id' => $this->lucia->user_id, 'aperta_il' => now()->subDay()]);
    ($this->salva)(['chiedi_presa_visione' => true]);

    Notification::assertSentToTimes($this->lucia->user, ComunicazioneDaConfermareNotification::class, 1);
    Notification::assertNotSentTo($ugo->user, ComunicazioneDaConfermareNotification::class);
});

it('1251 — con «Avvisa via mail» ognuno riceve una sola email: da confermare, o aggiornata se quella è spenta', function () {
    $ugo = ccdPersona($this->c, 'Ugo Rossi', [NotificationType::UPDATED_COMMUNICATION->value => true]);
    $ines = ccdPersona($this->c, 'Ines Gallo', [NotificationType::COMMUNICATION_TO_CONFIRM->value => false, NotificationType::UPDATED_COMMUNICATION->value => true]);
    $elsa = ccdPersona($this->c, 'Elsa Riva', [NotificationType::COMMUNICATION_TO_CONFIRM->value => false]);
    ($this->salva)(['chiedi_presa_visione' => true, 'avvisa_destinatari' => true]);

    Notification::assertSentToTimes($ugo->user, ComunicazioneDaConfermareNotification::class, 1);
    Notification::assertNotSentTo($ugo->user, UpdatedComunicazioneNotification::class);
    Notification::assertSentToTimes($ines->user, UpdatedComunicazioneNotification::class, 1);
    Notification::assertNotSentTo($ines->user, ComunicazioneDaConfermareNotification::class);
    Notification::assertNothingSentTo($elsa->user);
});

it('1251 — salvata di nuovo con la presa visione già accesa, o spenta: nessuna email', function () {
    $this->com->update(['chiedi_presa_visione' => true]);
    ($this->salva)(['subject' => 'Lavori in cortile dal 12']);
    ($this->salva)(['chiedi_presa_visione' => false]);

    Notification::assertNothingSent();
});

it('1251 — in bozza, in attesa di approvazione o con il portale spento non parte niente', function () {
    $this->com->update(['is_published' => false]);
    ($this->salva)(['chiedi_presa_visione' => true]);
    $this->com->update(['is_published' => true, 'is_approved' => false, 'chiedi_presa_visione' => false]);
    ($this->salva)(['chiedi_presa_visione' => true]);
    Notification::assertNothingSent();

    $this->com->update(['is_approved' => true, 'chiedi_presa_visione' => false]);
    $s = app(\App\Settings\GeneralSettings::class);
    $s->user_frontend_enabled = false;
    $s->save();
    ($this->salva)(['chiedi_presa_visione' => true]);
    Notification::assertNothingSent();
});

it('1251 — chi viene aggiunto nella stessa modifica la riceve come nuova, una volta sola', function () {
    $ugo = ccdPersona($this->c, 'Ugo Rossi');
    $this->com->anagrafiche()->attach($this->lucia->id);
    ($this->salva)(['chiedi_presa_visione' => true, 'anagrafiche' => [$this->lucia->id, $ugo->id]]);

    Notification::assertSentTo($ugo->user, ComunicazioneDaConfermareNotification::class,
        fn ($n) => str_contains(implode("\n", $n->toMail($ugo->user)->introLines), 'ha pubblicato una comunicazione'));
    Notification::assertSentTo($this->lucia->user, ComunicazioneDaConfermareNotification::class,
        fn ($n) => str_contains(implode("\n", $n->toMail($this->lucia->user)->introLines), 'già nella bacheca'));
    Notification::assertCount(2);
});

it('1251 — la conferma tolta prima che l\'email in coda parta: non parte niente', function () {
    $evento = new \App\Events\Notifiche\DestinatariDaAvvisare($this->com->fresh(), [$this->lucia->id], 'da_confermare');
    app(\App\Listeners\Notifiche\AvvisaIDestinatari::class)->handle($evento);

    Notification::assertNothingSent();
});

it('1251 — un account con due anagrafiche, una già destinataria e una aggiunta adesso, riceve una sola email', function () {
    $due = Anagrafica::factory()->create(['nome' => 'Lucia Verdi e figli', 'user_id' => $this->lucia->user_id]);
    $due->condomini()->attach($this->c->id);
    $this->com->anagrafiche()->attach($this->lucia->id);
    ($this->salva)(['chiedi_presa_visione' => true, 'avvisa_destinatari' => true, 'anagrafiche' => [$this->lucia->id, $due->id]]);

    Notification::assertSentToTimes($this->lucia->user, ComunicazioneDaConfermareNotification::class, 1);
    Notification::assertCount(1);
});

it('1251 — con la coda ferma, il conto delle persone è quello di chi riceverebbe: due, e nessuna se la conferma è stata tolta', function () {
    ccdPersona($this->c, 'Ugo Rossi');
    $elsa = ccdPersona($this->c, 'Elsa Riva', [NotificationType::COMMUNICATION_TO_CONFIRM->value => false]);
    $evento = new \App\Events\Notifiche\DestinatariDaAvvisare($this->com, Anagrafica::query()->pluck('id')->all(), 'da_confermare');
    $conta = fn () => (new ReflectionMethod(\App\Services\Coda\EmailFerme::class, 'personeCheLoVedono'))
        ->invoke(null, \App\Listeners\Notifiche\AvvisaIDestinatari::class, $evento, $this->com->fresh());

    expect($conta())->toBe(0);
    $this->com->update(['chiedi_presa_visione' => true]);
    expect($conta())->toBe(2)->and($elsa->user_id)->not->toBeNull();
});

it('1251 — chi accende la presa visione e abita nel palazzo non riceve l\'email della propria modifica', function () {
    // Paolo dello studio ha un'unità nel palazzo; la comunicazione l'ha scritta un'altra persona dello studio.
    $paolo = ccdPersona($this->c, 'Paolo Rinaldi');
    $paolo->user->givePermissionTo([Permission::EDIT_COMUNICAZIONI->value, Permission::ACCESS_ADMIN_PANEL->value, Permission::PUBLISH_COMUNICAZIONI->value]);
    $this->studio = $paolo->user;
    ($this->salva)(['chiedi_presa_visione' => true]);

    Notification::assertSentToTimes($this->lucia->user, ComunicazioneDaConfermareNotification::class, 1);
    Notification::assertNotSentTo($paolo->user, ComunicazioneDaConfermareNotification::class);
});

it('1251 — chi conferma prima che l\'email in coda parta non la riceve, e il conto della coda lo sa', function () {
    $ugo = ccdPersona($this->c, 'Ugo Rossi');
    $this->com->update(['chiedi_presa_visione' => true]);
    ComunicazioneLettura::create(['comunicazione_id' => $this->com->id, 'user_id' => $this->lucia->user_id, 'presa_visione_il' => now()]);
    $evento = new \App\Events\Notifiche\DestinatariDaAvvisare($this->com->fresh(), [$this->lucia->id, $ugo->id], 'da_confermare');
    expect((new ReflectionMethod(\App\Services\Coda\EmailFerme::class, 'personeCheLoVedono'))->invoke(null, \App\Listeners\Notifiche\AvvisaIDestinatari::class, $evento, $this->com->fresh()))->toBe(1);
    app(\App\Listeners\Notifiche\AvvisaIDestinatari::class)->handle($evento);

    Notification::assertNothingSentTo($this->lucia->user);
    Notification::assertSentToTimes($ugo->user, ComunicazioneDaConfermareNotification::class, 1);
});

it('1251 — chi lo studio toglie dai destinatari prima che l\'email in coda parta non la riceve, e il conto della coda lo sa', function () {
    // Lucia non vede più la comunicazione: l'email le porterebbe l'oggetto di adesso, «Rossi: sollecito per la caldaia».
    $ugo = ccdPersona($this->c, 'Ugo Rossi');
    $this->com->forceFill(['chiedi_presa_visione' => true, 'subject' => 'Rossi: sollecito per la caldaia'])->saveQuietly();
    $this->com->anagrafiche()->attach($ugo->id);
    $evento = new \App\Events\Notifiche\DestinatariDaAvvisare($this->com->fresh(), [$this->lucia->id, $ugo->id], 'da_confermare');

    app(\App\Listeners\Notifiche\AvvisaIDestinatari::class)->handle($evento);

    Notification::assertSentToTimes($ugo->user, ComunicazioneDaConfermareNotification::class, 1);
    Notification::assertNotSentTo($this->lucia->user, ComunicazioneDaConfermareNotification::class);
    expect((new ReflectionMethod(\App\Services\Coda\EmailFerme::class, 'personeCheLoVedono'))->invoke(null, \App\Listeners\Notifiche\AvvisaIDestinatari::class, $evento, $this->com->fresh()))->toBe(1);
});
