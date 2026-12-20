<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # «Nuova assemblea nel portale» e «Verbale pubblicato» partono (1.13.0-beta.5, tappa 16, decisione 1554 (3))
 *
 * Le due voci c'erano nella pagina «Avvisi per email» e nessuno le mandava (lente decide, R3). Il Condominio Via Roma 12 della sala: l'ordinaria del
 * 15/12/2026, convocata; oggi è il 26/11/2026.
 *
 * - «Nuova assemblea nel portale» parte una volta sola per persona, la prima volta che la persona vede l'assemblea con il portale acceso: «Mostra» con
 *   la convocazione già spedita, o la convocazione spedita con «Mostra» già acceso (la stampa da sola non spedisce); chi è convocato dopo, con un altro
 *   mezzo, la riceve quando la vede. Spenta e riaccesa non riparte; dopo «Annulla e riconvoca» non riparte a chi l'ha già ricevuta. Il segno sono le righe
 *   del registro scritte dopo ogni invio, con le persone fra i soggetti: «Mostra» a portale spento non ne scrive;
 * - «Verbale pubblicato» parte la prima volta che la copia registrata si legge nel portale con il portale acceso, a chi la legge: chi è convocato solo per
 *   alcuni punti (Ferri Luca, il conduttore, per il riscaldamento) non la riceve;
 * - a chi vede l'assemblea nel portale (convocato, con l'account, non sospeso, del palazzo) e ha la voce accesa: le due voci non sono nell'essenziale, di
 *   serie sono spente; mai a portale spento;
 * - una email per persona, dalla coda; il saluto con il nome, il palazzo e il giorno, il pulsante per la pagina dell'assemblea, nelle quattro lingue.
 */

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\NotificationType;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\VerbaleDellAssemblea;
use App\Models\Condominio;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Notifications\Assemblee\AssembleaNelPortaleNotification;
use App\Notifications\Assemblee\VerbalePubblicatoNotification;
use App\Services\Assemblee\Convocazione\EmissioneDelleConvocazioni;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use App\Settings\GeneralSettings;
use App\Support\Portale\AvvisiDelPortale;
use App\Support\Portale\EmailDelleAssemblee;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__ . '/../Assemblee/Sala/SalaDiViaRoma12.php';
require_once __DIR__ . '/../Assemblee/Verbale/VerbaleDiViaRoma12.php';

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi('2026-11-26 10:00');
    Storage::fake(app(ArchivioDocumenti::class)->nomeDisco());
    $this->withoutVite();
});
afterEach(fn () => Carbon::setTestNow());

/** Il condòmino della persona di Via Roma 12, con l'account, collegato al palazzo; `$voce` accende la voce degli avvisi come la pagina del profilo. */
function peaCondomino(Beta51Scenario $s, string $chi, ?string $voce = null, bool $nelPalazzo = true): User
{
    $user = User::factory()->create(['name' => $s->persone[$chi]->nome, 'email' => $chi . '@example.com', 'email_verified_at' => now()]);
    $user->assignRole(Role::UTENTE->value);
    $s->persone[$chi]->forceFill(['user_id' => $user->id])->saveQuietly();
    $nelPalazzo ? $s->persone[$chi]->condomini()->syncWithoutDetaching([$s->c->id]) : $s->persone[$chi]->condomini()->detach($s->c->id);
    if ($voce !== null) {
        AvvisiDelPortale::cambiaLaVoce($user->fresh(), $voce, true);
    }

    return $user->fresh();
}

/** «Mostra l'assemblea ai convocati» dalla rotta vera dello studio: acceso, o spento con il motivo. */
function peaMostra(TestCase $t, Beta51Scenario $s, Assemblea $a, bool $acceso): void
{
    $t->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.convocazione.nel-portale', [$s->c, $a]),
        $acceso ? ['acceso' => true] : ['acceso' => false, 'motivo' => 'Le date vanno ricontrollate.'])->assertRedirect()->assertSessionHasNoErrors();
}

/** «Pubblica nel portale» sul verbale registrato, dalla rotta vera dello studio. */
function peaPubblica(TestCase $t, Beta51Scenario $s, Assemblea $a, VerbaleDellAssemblea $v, bool $acceso): void
{
    $t->actingAs($s->admin)->patch(route('admin.gestionale.assemblee.verbale.nel_portale', [$s->c, $a, $v]),
        $acceso ? ['acceso' => true] : ['acceso' => false, 'motivo' => 'Manca una pagina della copia.'])->assertRedirect()->assertSessionHasNoErrors();
}

/** Quante email «Nuova assemblea nel portale» (o della classe data) ha ricevuto ognuno: `email => numero`. @param list<User> $persone */
function peaRicevute(array $persone, string $classe = AssembleaNelPortaleNotification::class): array
{
    return collect($persone)->mapWithKeys(fn (User $u) => [$u->email => Notification::sent($u, $classe)->count()])->all();
}

/** Le righe del registro che fanno da segno su un'assemblea («assemblea») o su un verbale («verbale»). @return list<RegistroModifica> */
function peaSegni(string $tipo, int $id): array
{
    return RegistroModifica::query()->where('oggetto_tipo', $tipo)->where('oggetto_id', $id)->whereNotNull('lotto')->orderBy('id')->get()
        ->filter(fn (RegistroModifica $r) => isset($r->lotto[EmailDelleAssemblee::LOTTO]))->values()->all();
}

/** Il portale dei condòmini acceso o spento, come «Impostazioni generali». */
function peaPortale(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

/** La mail composta nella lingua data, come la compone l'invio vero. */
function peaMail(object $avviso, User $chi, string $lingua = 'it'): \Illuminate\Notifications\Messages\MailMessage
{
    $prima = app()->getLocale();
    try {
        app()->setLocale($lingua);

        return $avviso->toMail($chi);
    } finally {
        app()->setLocale($prima);
    }
}

/** La sala del 15/12 chiusa, il verbale n. 42 registrato, l'assemblea già mostrata ai convocati (senza il gesto, quindi senza la sua email). */
function peaVerbale(TestCase $t): array
{
    [$s, $a] = VerbaleDiViaRoma12::salaChiusa($t);
    $verbale = VerbaleDiViaRoma12::genera($t, $s, $a);
    VerbaleDiViaRoma12::registra($t, $s, $verbale)->assertSessionHasNoErrors();
    $a->forceFill(['nel_portale_dal' => now()])->saveQuietly();
    ConvocazioneDiViaRoma12::oggi('2026-12-16 10:00');

    return [$s, $a->refresh(), $verbale->refresh()];
}

// ─── «Nuova assemblea nel portale» ────────────────────────────────────────────────────────────────────────────────

it('«Mostra l\'assemblea ai convocati» la prima volta manda «Nuova assemblea nel portale» a chi ha la voce accesa; spenta e riaccesa, no', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    $gallo = peaCondomino($s, 'gallo', 'assemblea_nel_portale');
    // Rossi non ha mai scelto: l'essenziale di serie non ha questa voce (1479). Bianchi l'aveva accesa e poi spenta.
    $rossi = peaCondomino($s, 'rossi');
    $bianchi = peaCondomino($s, 'bianchi', 'assemblea_nel_portale');
    AvvisiDelPortale::cambiaLaVoce($bianchi, 'assemblea_nel_portale', false);

    peaMostra($this, $s, $a, true);

    expect(peaRicevute([$rita, $gallo, $rossi, $bianchi]))->toBe([
        'rita@example.com' => 1, 'gallo@example.com' => 1, 'rossi@example.com' => 0, 'bianchi@example.com' => 0,
    ]);
    // Mai all'anagrafica, una email per account.
    Notification::assertNotSentTo([$s->persone['rita'], $s->persone['gallo']], AssembleaNelPortaleNotification::class);

    // Il segno: una riga nella «Storia» dell'assemblea, con le due persone che l'hanno ricevuta.
    $segni = peaSegni('assemblea', $a->id);
    expect($segni)->toHaveCount(1)
        ->and($segni[0]->riepilogo)->toBe('Assemblea ordinaria del 15/12/2026: email «Nuova assemblea nel portale» a 2 convocati che hanno acceso l\'avviso')
        ->and(collect($segni[0]->soggetti())->pluck(1)->sort()->values()->all())
        ->toBe(collect([$s->persone['rita']->id, $s->persone['gallo']->id])->sort()->values()->all());

    // Spenta (con il motivo) e riaccesa: il segno c'è già, l'email non riparte.
    peaMostra($this, $s, $a, false);
    peaMostra($this, $s, $a, true);
    expect($a->refresh()->nel_portale_dal)->not->toBeNull()
        ->and(peaRicevute([$rita, $gallo, $rossi, $bianchi]))->toBe([
            'rita@example.com' => 1, 'gallo@example.com' => 1, 'rossi@example.com' => 0, 'bianchi@example.com' => 0,
        ])
        ->and(peaSegni('assemblea', $a->id))->toHaveCount(1);
});

it('«Mostra» acceso prima delle convocazioni: la stampa non manda niente, la prima spedizione registrata sì, una volta sola', function () {
    $s = SalaDiViaRoma12::nuovo($this, false);
    $a = SalaDiViaRoma12::ordinaria($s);
    $gallo = peaCondomino($s, 'gallo', 'assemblea_nel_portale');
    $carla = peaCondomino($s, 'carla', 'assemblea_nel_portale');
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    $tutti = fn () => peaRicevute([$gallo, $carla, $rita]);

    // Lo studio accende «Mostra» nel passo «Convocazione», con l'assemblea in preparazione: nessuno la vede, nessuna email e nessun segno.
    peaMostra($this, $s, $a, true);
    expect($tutti())->toBe(['gallo@example.com' => 0, 'carla@example.com' => 0, 'rita@example.com' => 0])
        ->and(peaSegni('assemblea', $a->id))->toBe([]);

    // Le lettere stampate fissano i convocati, ma la stampa non spedisce: l'assemblea resta in preparazione.
    $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.convocazione.lettere', [$s->c, $a]), ['formato' => 'pdf'])->assertOk();
    expect($a->refresh()->stato)->toBe(StatoAssemblea::IN_PREPARAZIONE)
        ->and($tutti())->toBe(['gallo@example.com' => 0, 'carla@example.com' => 0, 'rita@example.com' => 0]);

    // La raccomandata di Gallo registrata spedita: l'assemblea è convocata e chi ha la lettera stampata la vede. Gallo e Neri Carla ricevono l'email;
    // Colombo Rita no, la sua convocazione va per PEC e non è partita.
    $this->post(route('admin.gestionale.assemblee.convocazione.spedizione', [$s->c, $a]), ['invii' => [ConvocazioneDiViaRoma12::invio($a, $s, 'gallo')->id],
        'canale' => 'raccomandata', 'data' => '2026-11-26'])->assertSessionHasNoErrors();
    expect($a->refresh()->stato)->toBe(StatoAssemblea::CONVOCATA)
        ->and($tutti())->toBe(['gallo@example.com' => 1, 'carla@example.com' => 1, 'rita@example.com' => 0])
        ->and(peaSegni('assemblea', $a->id))->toHaveCount(1);

    // La raccomandata di Neri Carla, registrata dopo: non riparte.
    $this->post(route('admin.gestionale.assemblee.convocazione.spedizione', [$s->c, $a]), ['invii' => [ConvocazioneDiViaRoma12::invio($a, $s, 'carla')->id],
        'canale' => 'raccomandata', 'data' => '2026-11-26'])->assertSessionHasNoErrors();
    expect($tutti())->toBe(['gallo@example.com' => 1, 'carla@example.com' => 1, 'rita@example.com' => 0])
        ->and(peaSegni('assemblea', $a->id))->toHaveCount(1);
});

it('«Mostra» acceso a portale spento e il portale acceso dopo: l\'email parte con le PEC della convocazione, non prima', function () {
    ConvocazioneDiViaRoma12::conLaCasella();
    $s = SalaDiViaRoma12::nuovo($this, false);
    $a = SalaDiViaRoma12::ordinaria($s);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    $rossi = peaCondomino($s, 'rossi');

    peaPortale(false);
    peaMostra($this, $s, $a, true);
    // Il portale si accende in «Impostazioni generali»: accenderlo non manda niente.
    peaPortale(true);
    expect(peaRicevute([$rita, $rossi]))->toBe(['rita@example.com' => 0, 'rossi@example.com' => 0])->and(peaSegni('assemblea', $a->id))->toBe([]);

    // «Manda le PEC»: Rossi e Colombo Rita sono convocati, l'assemblea è convocata e la vedono. Rita ha acceso l'avviso, Rossi no.
    $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.convocazione.pec', [$s->c, $a]))->assertRedirect();
    $segni = peaSegni('assemblea', $a->id);
    expect($a->refresh()->stato)->toBe(StatoAssemblea::CONVOCATA)
        ->and(peaRicevute([$rita, $rossi]))->toBe(['rita@example.com' => 1, 'rossi@example.com' => 0])
        ->and($segni)->toHaveCount(1)
        ->and($segni[0]->riepilogo)->toBe('Assemblea ordinaria del 15/12/2026: email «Nuova assemblea nel portale» a 1 convocato che ha acceso l\'avviso');
});

it('una volta sola per persona: le PEC giovedì a Colombo Rita, le lettere lunedì a Gallo; la riceve anche Gallo, Rita una volta sola', function () {
    ConvocazioneDiViaRoma12::conLaCasella();
    $s = SalaDiViaRoma12::nuovo($this, false);
    $a = SalaDiViaRoma12::ordinaria($s);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    $gallo = peaCondomino($s, 'gallo', 'assemblea_nel_portale');
    peaMostra($this, $s, $a, true);

    // Giovedì 26/11 «Manda le PEC»: Rita è convocata e la vede; Gallo non ancora.
    $this->actingAs($s->admin)->post(route('admin.gestionale.assemblee.convocazione.pec', [$s->c, $a]))->assertRedirect();
    expect(peaRicevute([$rita, $gallo]))->toBe(['rita@example.com' => 1, 'gallo@example.com' => 0]);

    // Lunedì 30/11 le lettere: l'assemblea è già convocata, Gallo fissato fra i convocati la vede e la riceve. Rita no, l'ha già ricevuta.
    ConvocazioneDiViaRoma12::oggi('2026-11-30 10:00');
    $this->post(route('admin.gestionale.assemblee.convocazione.lettere', [$s->c, $a]), ['formato' => 'pdf'])->assertOk();
    expect(peaRicevute([$rita, $gallo]))->toBe(['rita@example.com' => 1, 'gallo@example.com' => 1]);

    // La raccomandata di Gallo registrata, «Mostra» tolto e rimesso: nessuno di nuovo.
    $this->post(route('admin.gestionale.assemblee.convocazione.spedizione', [$s->c, $a]), ['invii' => [ConvocazioneDiViaRoma12::invio($a, $s, 'gallo')->id],
        'canale' => 'raccomandata', 'data' => '2026-11-30'])->assertSessionHasNoErrors();
    peaMostra($this, $s, $a, false);
    peaMostra($this, $s, $a, true);
    $segni = peaSegni('assemblea', $a->id);
    expect(peaRicevute([$rita, $gallo]))->toBe(['rita@example.com' => 1, 'gallo@example.com' => 1])
        // Una riga per gesto, con chi l'ha ricevuta con quel gesto.
        ->and(array_map(fn (RegistroModifica $r) => $r->soggetti(), $segni))->toBe([
            [['anagrafica', (int) $s->persone['rita']->id]],
            [['anagrafica', (int) $s->persone['gallo']->id]],
        ]);
});

it('dopo «Annulla e riconvoca» non riparte a chi l\'ha già ricevuta per quella annullata; chi non l\'aveva ricevuta sì', function () {
    $s = SalaDiViaRoma12::nuovo($this, false);
    // Gallo non era convocato nell'assemblea annullata (senza avviso); in quella nuova sì.
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s, ['gallo']);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    $gallo = peaCondomino($s, 'gallo', 'assemblea_nel_portale');
    peaMostra($this, $s, $a, true);
    expect(peaRicevute([$rita, $gallo]))->toBe(['rita@example.com' => 1, 'gallo@example.com' => 0]);

    $this->post(route('admin.gestionale.assemblee.riconvoca', [$s->c, $a]), ['motivo' => 'Le raccomandate non arrivano in tempo',
        'sedute' => [['convocazione' => 'prima', 'fissata_il' => '2026-12-21 08:00'], ['convocazione' => 'seconda', 'fissata_il' => '2026-12-22 18:30']]])
        ->assertRedirect();
    $nuova = Assemblea::query()->where('riconvocata_da_id', $a->id)->firstOrFail();
    // La nuova convocazione spedita: i convocati fissati come li lascia il passo «Convocazione», poi il «dopo» della spedizione.
    SalaDiViaRoma12::convoca($nuova, $s);
    app(EmissioneDelleConvocazioni::class)->dopoLaSpedizione($nuova->refresh(), $s->admin, true);

    // Rita la vede e ha la voce accesa, ma l'email le era già partita per l'assemblea annullata: la convocazione nuova va per PEC, raccomandata, fax o a
    // mano. Gallo la vede per la prima volta e la riceve.
    $segni = peaSegni('assemblea', $nuova->id);
    expect($nuova->refresh()->nel_portale_dal)->not->toBeNull()
        ->and(EmailDelleAssemblee::destinatari($nuova, NotificationType::MEETING_IN_PORTAL)->pluck('email')->all())->toBe(['rita@example.com', 'gallo@example.com'])
        ->and(peaRicevute([$rita, $gallo]))->toBe(['rita@example.com' => 1, 'gallo@example.com' => 1])
        ->and($segni)->toHaveCount(1)->and($segni[0]->soggetti())->toBe([['anagrafica', (int) $s->persone['gallo']->id]]);
});

it('non la ricevono un sospeso, chi non è convocato, chi non è del palazzo e un condòmino di un altro palazzo', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    // Gallo è condòmino del palazzo ma senza avviso: non è fra i convocati.
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s, ['gallo']);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    $gallo = peaCondomino($s, 'gallo', 'assemblea_nel_portale');
    $sospeso = peaCondomino($s, 'rossi', 'assemblea_nel_portale');
    $sospeso->forceFill(['suspended_at' => now()])->save();
    // Il condomino 30 è fra i convocati, ma la sua anagrafica non è più collegata al palazzo: nel portale non la vede.
    $fuori = peaCondomino($s, 'c30', 'assemblea_nel_portale', nelPalazzo: false);
    // Un condòmino di Corso Italia, con la voce accesa.
    $corso = Condominio::factory()->create(['nome' => 'Corso Italia 3']);
    $altro = User::factory()->create(['name' => 'Verdi Luigi', 'email' => 'luigi@example.com', 'email_verified_at' => now()]);
    $altro->assignRole(Role::UTENTE->value);
    Anagrafica::create(['user_id' => $altro->id, 'nome' => 'Verdi Luigi', 'indirizzo' => 'Corso Italia 3'])->condomini()->attach($corso->id);
    AvvisiDelPortale::cambiaLaVoce($altro->fresh(), 'assemblea_nel_portale', true);

    peaMostra($this, $s, $a, true);

    expect(peaRicevute([$rita, $gallo, $sospeso, $fuori, $altro]))->toBe([
        'rita@example.com' => 1, 'gallo@example.com' => 0, 'rossi@example.com' => 0, 'c30@example.com' => 0, 'luigi@example.com' => 0,
    ]);
    expect(EmailDelleAssemblee::destinatari($a->refresh(), NotificationType::MEETING_IN_PORTAL)->pluck('email')->all())->toBe(['rita@example.com']);
});

it('a portale spento non la riceve nessuno, neanche chi ha acceso la voce lui; il segno non si scrive e parte al primo gesto con il portale acceso', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    peaPortale(false);

    peaMostra($this, $s, $a, true);
    expect($a->refresh()->nel_portale_dal)->not->toBeNull()->and(peaRicevute([$rita]))->toBe(['rita@example.com' => 0])
        ->and(peaSegni('assemblea', $a->id))->toBe([]);

    // Il portale acceso: niente finché lo studio non fa un gesto. Tolta e rimostrata, parte; tolta e rimostrata ancora, no.
    peaPortale(true);
    expect(peaRicevute([$rita]))->toBe(['rita@example.com' => 0]);
    peaMostra($this, $s, $a, false);
    peaMostra($this, $s, $a, true);
    expect(peaRicevute([$rita]))->toBe(['rita@example.com' => 1]);
    peaMostra($this, $s, $a, false);
    peaMostra($this, $s, $a, true);
    expect(peaRicevute([$rita]))->toBe(['rita@example.com' => 1])->and(peaSegni('assemblea', $a->id))->toHaveCount(1);
});

it('quando la coda manda si rilegge la scelta: chi spegne la voce nel frattempo, o l\'assemblea tolta dal portale, non parte', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    $gallo = peaCondomino($s, 'gallo', 'assemblea_nel_portale');
    peaMostra($this, $s, $a, true);
    $avviso = Notification::sent($rita, AssembleaNelPortaleNotification::class)->first();

    // È in coda: lo studio non aspetta gli invii.
    expect($avviso)->toBeInstanceOf(ShouldQueue::class)->and($avviso->shouldSend($rita, 'mail'))->toBeTrue();

    AvvisiDelPortale::cambiaLaVoce($rita, 'assemblea_nel_portale', false);
    expect($avviso->shouldSend($rita, 'mail'))->toBeFalse()->and($avviso->shouldSend($gallo, 'mail'))->toBeTrue();

    peaMostra($this, $s, $a, false);
    expect($avviso->shouldSend($gallo, 'mail'))->toBeFalse();
});

it('la mail: il saluto con il nome, il palazzo e il giorno, la delega, la convocazione che vale e il pulsante per la pagina dell\'assemblea', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $rita = peaCondomino($s, 'rita', 'assemblea_nel_portale');
    peaMostra($this, $s, $a, true);

    $mail = peaMail(Notification::sent($rita, AssembleaNelPortaleNotification::class)->first(), $rita);
    expect($mail->subject)->toBe('Nuova assemblea nel portale: Condominio Via Roma 12, 15/12/2026')
        ->and($mail->greeting)->toBe('Salve Colombo Rita')
        ->and($mail->introLines)->toBe([
            'Lo studio ha messo nel portale dei condòmini l\'assemblea ordinaria del Condominio Via Roma 12 del 15/12/2026.',
            'Nella pagina dell\'assemblea trovi le date, il luogo e i punti all\'ordine del giorno per cui sei convocato.',
            'Se non puoi esserci, da lì puoi dare la delega.',
            'Questa email è un avviso: la convocazione vale solo se arriva per PEC, raccomandata, fax o a mano.',
        ])
        ->and($mail->actionText)->toBe('Apri l\'assemblea')
        ->and($mail->actionUrl)->toBe(route('user.assemblee.show', $a->id));

    // Con le deleghe dal portale spente la riga della delega non c'è.
    $a->forceFill(['deleghe_dal_portale' => false])->saveQuietly();
    expect(peaMail(new AssembleaNelPortaleNotification($a->refresh()), $rita)->introLines)
        ->not->toContain('Se non puoi esserci, da lì puoi dare la delega.')
        ->toContain('Questa email è un avviso: la convocazione vale solo se arriva per PEC, raccomandata, fax o a mano.');
});

it('il nome del palazzo e il nome di chi riceve arrivano come testo, senza collegamenti', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $s->c->forceFill(['nome' => 'Via [Roma](https://altrove.example/x) 12'])->saveQuietly();
    $rita = peaCondomino($s, 'rita');
    $rita->forceFill(['name' => 'Rita [Colombo](https://altrove.example/n)'])->save();

    $mail = peaMail(new AssembleaNelPortaleNotification($a->refresh()), $rita);
    $tutto = implode(' ', [$mail->subject, $mail->greeting, ...$mail->introLines]);
    expect($tutto)->not->toContain('[')->not->toContain('](')->toContain('Condominio Via Roma(https://altrove.example/x) 12')
        ->and($mail->greeting)->toBe('Salve Rita Colombohttps://altrove.example/n');
});

// ─── «Verbale pubblicato» ─────────────────────────────────────────────────────────────────────────────────────────

it('«Pubblica nel portale» la prima volta manda «Verbale pubblicato» a chi legge la copia; non a chi è convocato solo per alcuni punti; tolta e ripubblicata, no', function () {
    [$s, $a, $verbale] = peaVerbale($this);
    $gallo = peaCondomino($s, 'gallo', 'verbale');
    $rita = peaCondomino($s, 'rita');
    // Ferri Luca, il conduttore dell'Int. 12, è convocato solo per il riscaldamento: la copia intera per lui è un 404, e l'email non parte.
    $luca = peaCondomino($s, 'luca', 'verbale');
    expect(\App\Support\Portale\AssembleeDelPortale::soloAlcuniPunti($luca, $a))->toBeTrue();

    peaPubblica($this, $s, $a, $verbale, true);

    $segni = peaSegni('verbale', $verbale->id);
    expect($segni)->toHaveCount(1)->and($segni[0]->riepilogo)->toBe('Verbale n. ' . $verbale->numero . ': email «Verbale pubblicato» a 1 convocato che ha acceso l\'avviso')
        ->and(peaRicevute([$gallo, $rita, $luca], VerbalePubblicatoNotification::class))->toBe([
        'gallo@example.com' => 1, 'rita@example.com' => 0, 'luca@example.com' => 0,
    ])
        // «Nuova assemblea nel portale» no: l'assemblea era già nel portale.
        ->and(peaRicevute([$gallo, $rita, $luca]))->toBe(['gallo@example.com' => 0, 'rita@example.com' => 0, 'luca@example.com' => 0]);

    peaPubblica($this, $s, $a, $verbale, false);
    peaPubblica($this, $s, $a, $verbale->refresh(), true);
    expect($verbale->refresh()->nel_portale_dal)->not->toBeNull()
        ->and(peaRicevute([$gallo, $rita, $luca], VerbalePubblicatoNotification::class))->toBe([
            'gallo@example.com' => 1, 'rita@example.com' => 0, 'luca@example.com' => 0,
        ]);

    $mail = peaMail(Notification::sent($gallo, VerbalePubblicatoNotification::class)->first(), $gallo);
    expect($mail->subject)->toBe('Verbale pubblicato: Condominio Via Roma 12, assemblea del 15/12/2026')
        ->and($mail->greeting)->toBe('Salve Gallo Enzo')
        ->and($mail->introLines)->toBe([
            'Lo studio ha pubblicato nel portale dei condòmini il verbale dell\'assemblea ordinaria del Condominio Via Roma 12 del 15/12/2026.',
            'Nella pagina dell\'assemblea trovi la copia registrata, l\'esito di ogni punto e come hai partecipato.',
        ])
        ->and($mail->actionText)->toBe('Apri l\'assemblea')
        ->and($mail->actionUrl)->toBe(route('user.assemblee.show', $a->id));
});

it('il verbale pubblicato di un\'assemblea che lo studio non ha mostrato avvisa quando lo studio la mostra, una volta sola; a portale spento nessuno', function () {
    [$s, $a, $verbale] = peaVerbale($this);
    $a->forceFill(['nel_portale_dal' => null])->saveQuietly();
    $gallo = peaCondomino($s, 'gallo', 'verbale');

    // Pubblicato con l'assemblea non mostrata: nessuno legge la copia, nessuna email e nessun segno.
    peaPubblica($this, $s, $a, $verbale, true);
    expect(peaRicevute([$gallo], VerbalePubblicatoNotification::class))->toBe(['gallo@example.com' => 0])->and(peaSegni('verbale', $verbale->id))->toBe([]);

    // Lo studio mostra l'assemblea: adesso la copia si legge e «Verbale pubblicato» parte. «Nuova assemblea nel portale» no: Gallo non l'ha accesa.
    peaMostra($this, $s, $a, true);
    expect(peaRicevute([$gallo], VerbalePubblicatoNotification::class))->toBe(['gallo@example.com' => 1])
        ->and(peaRicevute([$gallo]))->toBe(['gallo@example.com' => 0])
        ->and(peaSegni('verbale', $verbale->id))->toHaveCount(1);
    peaMostra($this, $s, $a, false);
    peaMostra($this, $s, $a, true);
    expect(peaRicevute([$gallo], VerbalePubblicatoNotification::class))->toBe(['gallo@example.com' => 1]);

    // A portale spento la regola dei destinatari non trova nessuno.
    expect(EmailDelleAssemblee::destinatari($a->refresh(), NotificationType::MEETING_MINUTES, $verbale->refresh())->pluck('email')->all())->toBe(['gallo@example.com']);
    peaPortale(false);
    expect(EmailDelleAssemblee::destinatari($a, NotificationType::MEETING_MINUTES, $verbale)->all())->toBe([]);
});

// ─── Le quattro lingue ────────────────────────────────────────────────────────────────────────────────────────────

it('le due email ci sono in ogni lingua, senza ripiegare su un\'altra', function (string $lingua, string $oggetto, string $tipo) {
    $s = SalaDiViaRoma12::nuovo($this);
    $a = SalaDiViaRoma12::convoca(SalaDiViaRoma12::ordinaria($s), $s);
    $rita = peaCondomino($s, 'rita');

    foreach (['nuova.subject', 'nuova.greeting', 'nuova.line_1', 'nuova.line_pagina', 'nuova.line_delega', 'nuova.line_convocazione', 'nuova.action',
        'verbale.subject', 'verbale.greeting', 'verbale.line_1', 'verbale.line_pagina', 'verbale.action', 'tipi.ordinaria', 'tipi.straordinaria'] as $chiave) {
        expect(Lang::has('notifications.assemblee_portale.' . $chiave, $lingua, false))->toBeTrue("{$lingua}: notifications.assemblee_portale.{$chiave}");
    }
    $mail = peaMail(new AssembleaNelPortaleNotification($a), $rita, $lingua);
    expect($mail->subject)->toBe($oggetto)
        ->and($mail->introLines[0])->toContain($tipo)->toContain('Condominio Via Roma 12')->toContain('15/12/2026');
})->with([
    'italiano' => ['it', 'Nuova assemblea nel portale: Condominio Via Roma 12, 15/12/2026', 'ordinaria'],
    'inglese' => ['en', 'New meeting on the portal: Condominio Via Roma 12, 15/12/2026', 'ordinary'],
    'spagnolo' => ['es', 'Nueva asamblea en el portal: Condominio Via Roma 12, 15/12/2026', 'ordinaria'],
    'portoghese' => ['pt', 'Nova assembleia no portal: Condominio Via Roma 12, 15/12/2026', 'ordinária'],
]);
