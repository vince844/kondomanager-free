<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\NaturaStorno;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Gestionale\ScritturaContabile;
use App\Notifications\Gestionale\AvvisoCompensazioneNotification;
use App\Notifications\Gestionale\RicevutaIncassoNotification;
use App\Settings\PrintSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

require_once __DIR__ . '/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

/**
 * Le ricevute e le loro email, i ritocchi: la prova «Mandane una a me» segue «Escludi le già inviate»; la conferma dello storno nomina tutti gli
 * indirizzi a cui la ricevuta è partita; «Non serve comunicarla» resta nel registro di ogni persona a cui la ricevuta era uscita; la ricevuta e
 * l'avviso di compensazione chiudono con lo studio e le risposte vanno allo studio, come le lettere; le pagine sanno se l'installazione manda le
 * email mentre la pagina aspetta (coda `sync`).
 *
 * Che cosa NON copre: la consegna delle email (la posta è finta), le frasi a video (le prove dei componenti).
 */
function t6r_studio(?string $nome, ?string $email): void
{
    $impostazioni = app(PrintSettings::class);
    $impostazioni->studio_nome = $nome;
    $impostazioni->studio_email = $email;
    $impostazioni->save();
}

function t6r_invia($test, object $s, ScritturaContabile $incasso, array $campi, $utente): void
{
    $test->actingAs($utente)
        ->postJson(route('admin.gestionale.ricevute.invia-una', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]), $campi)
        ->assertOk();
}

function t6r_storna(object $s, ScritturaContabile $incasso): void
{
    app(StornoIncassoRateAction::class)->execute($incasso->fresh(['righe', 'quotePagate', 'figlie']), $s->condominio, NaturaStorno::VERSAMENTO_TORNATO);
}

test('«Mandane una a me» con «Escludi le già inviate» manda il messaggio di chi riceve davvero', function () {
    Notification::fake();
    $s = scenarioRicevutaIncasso();
    $s->ugo->update(['email' => 'ugo.neri@prova.it']);
    $utente = amministratoreRicevute();
    $anna = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $ugo = incassaPerRicevuta($s, $s->ugo, [[$s->ugo1, 60.00]], '2026-02-01', 60.00);
    t6r_invia($this, $s, $anna, ['destinatari' => [['anagrafica_id' => $s->anna->id, 'tipi' => ['email']]], 'bollo' => 'assolta'], $utente);

    $prova = fn (array $altro) => $this->actingAs($utente)->postJson(route('admin.gestionale.ricevute.prova', ['condominio' => $s->condominio->id]),
        $altro + ['incassi' => [$anna->id, $ugo->id], 'indirizzi' => ['email'], 'bollo_sopra' => 'assolta', 'bollo_sotto' => 'non_dovuta']);

    $prova(['escludi_gia_inviate' => 1])->assertOk()->assertJson(['persona' => 'Ugo Neri']);
    $prova(['escludi_gia_inviate' => 0])->assertOk()->assertJson(['persona' => 'Anna Bruni']);

    // Tutte già inviate e la casella spuntata: la stessa frase dell'invio.
    t6r_invia($this, $s, $ugo, ['destinatari' => [['anagrafica_id' => $s->ugo->id, 'tipi' => ['email']]], 'bollo' => 'non_dovuta'], $utente);
    $prova(['escludi_gia_inviate' => 1])->assertStatus(422)->assertJson(['message' => 'Le selezionate sono già state inviate tutte: non c\'è niente da mandare.']);
});

test('la conferma dello storno nomina gli indirizzi a cui la ricevuta è partita, o quanti sono se più di tre', function () {
    Notification::fake();
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $frase = fn () => $this->actingAs($utente)
        ->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]))->json('ricevuta');
    $manda = function (array $campi) use ($s, $incasso, $utente) {
        t6r_invia($this, $s, $incasso, $campi + ['bollo' => 'assolta'], $utente);
        RegistroInvio::where('stato', RegistroInvio::STATO_IN_CODA)->update(['stato' => RegistroInvio::STATO_INVIATA]);
    };

    $this->travelTo('2026-11-07 10:00:00');
    $manda(['destinatari' => [['anagrafica_id' => $s->anna->id, 'tipi' => ['email', 'email_secondaria']]]]);
    expect($frase())->toStartWith("La ricevuta di questo incasso è stata inviata a {$s->anna->email} e {$s->anna->email_secondaria} il 07/11/2026. Dopo lo storno");

    // Un terzo indirizzo, un altro giorno: il giorno detto è l'ultimo, e si dice che è l'ultimo. Lo stesso indirizzo due volte è uno.
    $this->travelTo('2026-11-20 10:00:00');
    $manda(['destinatari' => [], 'altro_indirizzo' => 'figlia@prova.it']);
    $manda(['destinatari' => [], 'altro_indirizzo' => 'figlia@prova.it']);
    expect($frase())->toStartWith("La ricevuta di questo incasso è stata inviata a {$s->anna->email}, {$s->anna->email_secondaria} e figlia@prova.it, l'ultima volta il 20/11/2026.");

    $manda(['destinatari' => [], 'altro_indirizzo' => 'nipote@prova.it']);
    expect($frase())->toStartWith('La ricevuta di questo incasso è stata inviata a 4 indirizzi, l\'ultima volta il 20/11/2026.');
});

test('con il solo avviso di compensazione uscito la conferma dello storno non dice che è uscita la ricevuta, e nomina l\'avviso', function () {
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    RegistroInvio::create(['condominio_id' => $s->condominio->id, 'anagrafica_id' => $s->anna->id, 'tipo' => RegistroInvio::TIPO_AVVISO_COMPENSAZIONE,
        'canale' => RegistroInvio::CANALE_STAMPA, 'documentabile_type' => ScritturaContabile::class, 'documentabile_id' => $incasso->id,
        'stato' => RegistroInvio::STATO_STAMPATA, 'emesso_il' => now()]);

    $this->actingAs($utente)
        ->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]))
        ->assertOk()->assertJsonPath('ricevuta', fn (string $frase) => str_starts_with($frase, 'L\'avviso di compensazione di questo incasso è stato stampato il ')
            && ! str_contains($frase, 'La ricevuta'));
});

test('«Non serve comunicarla» resta nel registro di ogni persona a cui la ricevuta era uscita; nella scheda dell\'incasso la riga è una', function () {
    Notification::fake();
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    // Carlo versa per Anna: la ricevuta va a tutti e due.
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00, ['versato_da_id' => $s->carlo->id]);
    t6r_invia($this, $s, $incasso, ['destinatari' => [['anagrafica_id' => $s->anna->id, 'tipi' => ['email']], ['anagrafica_id' => $s->carlo->id, 'tipi' => ['email']]],
        'bollo' => 'assolta'], $utente);
    RegistroInvio::query()->update(['stato' => RegistroInvio::STATO_INVIATA]);
    t6r_storna($s, $incasso);
    $segna = fn () => $this->actingAs($utente)
        ->postJson(route('admin.gestionale.ricevute.non-serve-comunicarla', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]))->assertOk();

    $segna();
    $segna();

    $segnate = RegistroInvio::where('stato', RegistroInvio::STATO_NON_DA_COMUNICARE)->get();
    expect($segnate->pluck('anagrafica_id')->sort()->values()->all())->toBe(collect([$s->anna->id, $s->carlo->id])->sort()->values()->all());

    $emissioni = $this->actingAs($utente)
        ->getJson(route('admin.gestionale.ricevute.opzioni', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]))->assertOk()->json('emissioni');
    expect(collect($emissioni)->where('stato', 'non_da_comunicare'))->toHaveCount(1)
        ->and($emissioni)->toHaveCount(3);
    expect($this->actingAs($utente)->get(route('admin.gestionale.ricevute.index', ['condominio' => $s->condominio->id]))
        ->viewData('page')['props']['annullate_da_comunicare'])->toBe([]);
});

test('la ricevuta e l\'avviso di compensazione chiudono con lo studio, e le risposte vanno allo studio; senza studio chiudono con il condominio', function (?string $nome, ?string $email, string $chiusura, array $rispondi) {
    Queue::fake();
    config(['mail.default' => 'array']);
    t6r_studio($nome, $email);
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 170.00);
    $credito = incassaPerRicevuta($s, $s->anna, [[$s->anna1->fresh(), -20.00], [$s->anna2, 20.00]], '2026-03-01', 0.00);
    $versato = incassaPerRicevuta($s, $s->anna, [[$s->anna3, 150.00]], '2026-03-02', 150.00);

    t6r_invia($this, $s, $versato, ['destinatari' => [['anagrafica_id' => $s->anna->id, 'tipi' => ['email']]], 'bollo' => 'assolta'], $utente);
    $this->actingAs($utente)->postJson(route('admin.gestionale.ricevute.avvisi-compensazione.invia', ['condominio' => $s->condominio->id]),
        ['avvisi' => [$credito->id . ':' . $s->anna->id], 'indirizzi' => ['email']])->assertOk();

    $ricevuta = RegistroInvio::where('tipo', RegistroInvio::TIPO_RICEVUTA)->sole();
    $avviso = RegistroInvio::where('tipo', RegistroInvio::TIPO_AVVISO_COMPENSAZIONE)->sole();
    foreach ([new RicevutaIncassoNotification([$ricevuta->id]), new AvvisoCompensazioneNotification([$avviso->id])] as $notifica) {
        $messaggio = $notifica->toMail(new AnonymousNotifiable);
        expect($messaggio->salutation)->toBe($chiusura)
            ->and($messaggio->replyTo)->toBe($rispondi);
    }

    // «Prepara l'email»: la bozza chiude con le stesse parole.
    expect($this->actingAs($utente)->getJson(route('admin.gestionale.ricevute.opzioni', ['condominio' => $s->condominio->id, 'scrittura' => $versato->id]))
        ->assertOk()->json('bozza_email.chiusura'))->toBe($chiusura);
})->with([
    'lo studio con l\'email' => ['Studio Rossi', 'info@studiorossi.it', 'Cordiali saluti, Studio Rossi', [['info@studiorossi.it', 'Studio Rossi']]],
    'lo studio senza un\'email vera' => ['Studio Rossi', 'non è un indirizzo', 'Cordiali saluti, Studio Rossi', []],
    'senza studio' => [null, null, 'Cordiali saluti, Condominio Via dei Pini', []],
]);

test('le pagine delle ricevute, dell\'incasso e delle rate scadute dicono se le email partono mentre la pagina aspetta', function (string $coda, bool $subito) {
    config(['queue.default' => $coda]);
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $prop = fn (string $url) => $this->actingAs($utente)->get($url)->assertOk()->viewData('page')['props']['email_subito'] ?? null;

    expect($prop(route('admin.gestionale.ricevute.index', ['condominio' => $s->condominio->id])))->toBe($subito)
        ->and($prop(route('admin.gestionale.movimenti-rate.show', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id])))->toBe($subito)
        ->and($prop(route('admin.gestionale.rate-scadute.index', ['condominio' => $s->condominio->id])))->toBe($subito);
})->with([['sync', true], ['database', false]]);
