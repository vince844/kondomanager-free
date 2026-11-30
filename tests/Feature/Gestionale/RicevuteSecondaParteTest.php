<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Actions\Gestionale\Movimenti\StornoIncassoRateAction;
use App\Enums\NaturaStorno;
use App\Enums\TipoMovimentoContabile;
use App\Exceptions\Gestionale\LetteraNonEmettibileException;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Gestionale\ScritturaContabile;
use App\Notifications\Gestionale\RicevutaIncassoNotification;
use App\Services\Gestionale\Lettere\CorrispondenzaDellaPersona;
use App\Services\Gestionale\Lettere\EmissioneLettere;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

require_once __DIR__ . '/RicevutaIncassoScenario.php';

uses(RefreshDatabase::class);

/**
 * La seconda parte delle ricevute: l'email di un incasso annullato e quella di una copia lo dicono (anche nella bozza di «Prepara l'email»);
 * lo .zip e il PDF per l'email non risultano «stampati»; chi ha solo la PEC si riconosce; la conferma dello storno nomina l'avviso di
 * compensazione uscito; la lettera rimasta in coda, con le email mandate mentre la pagina aspetta, non dice che parte da sola.
 *
 * La posta è finta (il trasporto `array`): nessun messaggio parte davvero.
 *
 * Che cosa NON copre: la consegna, le frasi a video (le prove dei componenti).
 */
function t6h_quando(string $adesso): void
{
    Carbon::setTestNow(Carbon::parse($adesso, 'Europe/Rome'));
}

afterEach(fn () => Carbon::setTestNow());

function t6h_invia($test, object $s, ScritturaContabile $incasso, $utente): RegistroInvio
{
    $test->actingAs($utente)->postJson(route('admin.gestionale.ricevute.invia-una', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]),
        ['destinatari' => [['anagrafica_id' => $s->anna->id, 'tipi' => ['email']]], 'bollo' => 'assolta'])->assertOk();

    return RegistroInvio::where('canale', RegistroInvio::CANALE_EMAIL)->latest('id')->first();
}

function t6h_inviaDiNuovo($test, object $s, RegistroInvio $riga, $utente): void
{
    $test->actingAs($utente)->postJson(route('admin.gestionale.ricevute.invia-di-nuovo', ['condominio' => $s->condominio->id, 'invio' => $riga->id]))->assertOk();
}

/** @return array{oggetto: string, testo: string} l'ultimo messaggio che il trasporto finto ha ricevuto */
function t6h_ultimaEmail(): array
{
    $messaggi = app('mailer')->getSymfonyTransport()->messages();
    $email = $messaggi[count($messaggi) - 1]->getOriginalMessage();

    return ['oggetto' => $email->getSubject(), 'testo' => preg_replace('/\s+/', ' ', (string) $email->getTextBody())];
}

function t6h_bozza($test, object $s, ScritturaContabile $incasso, $utente): array
{
    return $test->actingAs($utente)->getJson(route('admin.gestionale.ricevute.opzioni', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]))
        ->assertOk()->json('bozza_email');
}

function t6h_fraseStorno($test, object $s, ScritturaContabile $incasso, $utente): ?string
{
    return $test->actingAs($utente)->getJson(route('admin.gestionale.movimenti-rate.storno.anteprima', ['condominio' => $s->condominio->id, 'scrittura' => $incasso->id]))
        ->assertOk()->json('ricevuta');
}

test('l\'email della ricevuta di un incasso annullato lo dice nell\'oggetto e nella prima riga, anche nella bozza', function () {
    config(['mail.default' => 'array']);
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    t6h_quando('2026-02-03 10:00');
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $riga = t6h_invia($this, $s, $incasso, $utente);
    expect(t6h_ultimaEmail()['oggetto'])->toBe("Condominio Via dei Pini — Ricevuta n. {$incasso->numero_protocollo} del 01/02/2026");

    t6h_quando('2026-02-05 10:00');
    app(StornoIncassoRateAction::class)->execute($incasso->fresh(['righe', 'quotePagate', 'figlie']), $s->condominio, NaturaStorno::VERSAMENTO_TORNATO);
    $storno = ScritturaContabile::where('scrittura_padre_id', $incasso->id)->where('tipo_movimento', TipoMovimentoContabile::RETTIFICA->value)->sole();
    t6h_inviaDiNuovo($this, $s, $riga->fresh(), $utente);

    $email = t6h_ultimaEmail();
    $frase = "L'incasso è stato annullato il 05/02/2026 con lo storno n. {$storno->numero_protocollo}.";
    $oggetto = "Condominio Via dei Pini — Ricevuta n. {$incasso->numero_protocollo} del 01/02/2026 — incasso annullato";
    expect($email['oggetto'])->toBe($oggetto)
        ->and($email['testo'])->toContain($frase)
        ->and(strpos($email['testo'], $frase))->toBeLessThan(strpos($email['testo'], 'In allegato'))
        // È una copia, e il testo lo dice anche per l'annullato: vince «incasso annullato» nell'oggetto.
        ->and($email['testo'])->toContain("l'originale è del 03/02/2026.");

    $bozza = t6h_bozza($this, $s, $incasso, $utente);
    expect($bozza['oggetto'])->toBe($oggetto)->and($bozza['righe'][0])->toBe($frase);
});

test('la ricevuta rimandata dice di essere una copia, con il giorno dell\'originale, anche nella bozza', function () {
    config(['mail.default' => 'array']);
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    t6h_quando('2026-02-03 10:00');
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $riga = t6h_invia($this, $s, $incasso, $utente);
    expect(t6h_ultimaEmail()['testo'])->toContain('In allegato la ricevuta del versamento di € 150,00 del 01/02/2026')
        ->not->toContain('originale');

    t6h_quando('2026-11-29 10:00');
    t6h_inviaDiNuovo($this, $s, $riga->fresh(), $utente);

    $email = t6h_ultimaEmail();
    $oggetto = "Condominio Via dei Pini — Copia della ricevuta n. {$incasso->numero_protocollo} del 01/02/2026";
    $riga1 = "In allegato la copia della ricevuta del versamento di € 150,00 del 01/02/2026, numero {$incasso->numero_protocollo}; l'originale è del 03/02/2026.";
    expect($email['oggetto'])->toBe($oggetto)->and($email['testo'])->toContain($riga1);

    $bozza = t6h_bozza($this, $s, $incasso, $utente);
    expect($bozza['oggetto'])->toBe($oggetto)->and($bozza['righe'])->toBe([$riga1]);
});

test('in un messaggio di più ricevute ogni riga dice se l\'incasso è annullato e se è una copia; senza lo storno l\'annullato si dice senza data', function () {
    $c = fn (string $numero, bool $annullato = false) => ['numero' => $numero, 'data_versamento' => '2026-02-01', 'importo_versato' => 15000, 'annullato' => $annullato, 'storno' => null];

    $testo = RicevutaIncassoNotification::testo('Condominio Via dei Pini', [$c('INC-1', true), $c('INC-2')], 'Anna Bruni', [null, '2026-02-03']);
    expect($testo['oggetto'])->toBe('Condominio Via dei Pini — Ricevute di pagamento (2)')
        ->and($testo['righe'])->toBe([
            'In allegato le ricevute dei versamenti:',
            'n. INC-1 del 01/02/2026: € 150,00 (incasso annullato)',
            'n. INC-2 del 01/02/2026: € 150,00 (copia; l\'originale è del 03/02/2026)',
        ]);

    $uno = RicevutaIncassoNotification::testo('Condominio Via dei Pini', [$c('INC-1', true)], null);
    expect($uno['righe'][0])->toBe('L\'incasso è stato annullato.')
        ->and($uno['oggetto'])->toEndWith('— incasso annullato');
});

test('lo .zip e il PDF per l\'email scrivono il formato nel registro, la stampa no; le pagine lo leggono', function () {
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    $a = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $b = incassaPerRicevuta($s, $s->anna, [[$s->anna2, 120.50]], '2026-03-01', 120.50);
    $c = incassaPerRicevuta($s, $s->ugo, [[$s->ugo1, 60.00]], '2026-03-01', 60.00);
    $stampa = fn (array $campi) => $this->actingAs($utente)->post(route('admin.gestionale.ricevute.stampa', ['condominio' => $s->condominio->id]), $campi)->assertOk();

    $this->actingAs($utente)->post(route('admin.gestionale.ricevute.pdf-per-persona', ['condominio' => $s->condominio->id]),
        ['incassi' => [$a->id], 'bollo' => 'assolta'])->assertOk();
    $stampa(['incassi' => [$b->id], 'per_email' => 1, 'bollo' => 'assolta']);
    $stampa(['incassi' => [$c->id], 'bollo' => 'non_dovuta']);

    $formato = fn (ScritturaContabile $i) => RegistroInvio::where('documentabile_id', $i->id)->sole()->dati['formato'] ?? null;
    expect($formato($a))->toBe('zip')->and($formato($b))->toBe('per_email')->and($formato($c))->toBeNull();

    // La finestra della ricevuta e la pagina dell'incasso.
    $emissioni = fn (ScritturaContabile $i) => $this->actingAs($utente)
        ->getJson(route('admin.gestionale.ricevute.opzioni', ['condominio' => $s->condominio->id, 'scrittura' => $i->id]))->assertOk()->json('emissioni.0.formato');
    expect($emissioni($a))->toBe('zip')->and($emissioni($b))->toBe('per_email')->and($emissioni($c))->toBeNull();

    // La pagina delle ricevute (la colonna dell'ultima emissione).
    $righe = collect($this->actingAs($utente)->get(route('admin.gestionale.ricevute.index', ['condominio' => $s->condominio->id, 'ricevuta' => 'stampata']))
        ->assertOk()->viewData('page')['props']['incassi']['data'])->keyBy('id');
    expect($righe[$a->id]['ultima']['formato'])->toBe('zip')
        ->and($righe[$b->id]['ultima']['formato'])->toBe('per_email')
        ->and($righe[$c->id]['ultima']['formato'])->toBeNull();

    // La scheda «Corrispondenza» della persona.
    $voci = collect(app(CorrispondenzaDellaPersona::class)->documenti($s->condominio, $s->anna));
    expect($voci->pluck('righe.0.formato')->sort()->values()->all())->toBe(['per_email', 'zip']);
});

test('chi ha solo la PEC si riconosce: la riga lo dice e il filtro «Solo PEC» la trova, «Senza email» no', function () {
    $s = scenarioRicevutaIncasso();
    $s->ugo->update(['pec' => 'ugo.neri@pec.it']);
    $anna = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $ugo = incassaPerRicevuta($s, $s->ugo, [[$s->ugo1, 60.00]], '2026-02-01', 60.00);
    $utente = amministratoreRicevute();
    $righe = fn (?string $email) => collect($this->actingAs($utente)->get(route('admin.gestionale.ricevute.index',
        ['condominio' => $s->condominio->id, 'ricevuta' => 'tutte'] + ($email ? ['email' => $email] : [])))
        ->assertOk()->viewData('page')['props']['incassi']['data'])->keyBy('id');

    expect($righe(null)[$ugo->id])->toMatchArray(['ha_email' => false, 'solo_pec' => true])
        ->and($righe(null)[$anna->id])->toMatchArray(['ha_email' => true, 'solo_pec' => false])
        ->and($righe('solo_pec')->keys()->all())->toBe([$ugo->id])
        ->and($righe('senza')->keys()->all())->toBe([])
        ->and($righe('con')->keys()->all())->toBe([$anna->id]);

    $s->ugo->update(['pec' => null]);
    expect($righe('senza')->keys()->all())->toBe([$ugo->id])
        ->and($righe('solo_pec')->keys()->all())->toBe([]);
});

test('la conferma dello storno dice che l\'avviso di compensazione è uscito, anche accanto alla ricevuta', function () {
    $s = scenarioRicevutaIncasso();
    $utente = amministratoreRicevute();
    t6h_quando('2026-02-03 10:00');
    $incasso = incassaPerRicevuta($s, $s->anna, [[$s->anna1, 150.00]], '2026-02-01', 150.00);
    $avviso = fn (string $canale, string $stato, ?string $destinatario = null) => RegistroInvio::create([
        'condominio_id' => $s->condominio->id, 'anagrafica_id' => $s->anna->id, 'tipo' => RegistroInvio::TIPO_AVVISO_COMPENSAZIONE, 'canale' => $canale,
        'destinatario' => $destinatario, 'documentabile_type' => ScritturaContabile::class, 'documentabile_id' => $incasso->id, 'stato' => $stato, 'emesso_il' => now()]);

    $stampato = $avviso(RegistroInvio::CANALE_STAMPA, RegistroInvio::STATO_STAMPATA);
    expect(t6h_fraseStorno($this, $s, $incasso, $utente))
        ->toBe('L\'avviso di compensazione di questo incasso è stato stampato il 03/02/2026: dopo lo storno non è più vero, e il programma non lo rifà. Se dirlo alla persona lo decidi tu.');

    $stampato->delete();
    $avviso(RegistroInvio::CANALE_EMAIL, RegistroInvio::STATO_INVIATA, $s->carlo->email);
    expect(t6h_fraseStorno($this, $s, $incasso, $utente))->toStartWith("L'avviso di compensazione di questo incasso è stato inviato a {$s->carlo->email} il 03/02/2026:");

    // Con la ricevuta uscita anche lei, le due frasi: prima la ricevuta, poi l'avviso. Uno .zip è «stampata o scaricata».
    $this->actingAs($utente)->post(route('admin.gestionale.ricevute.pdf-per-persona', ['condominio' => $s->condominio->id]),
        ['incassi' => [$incasso->id], 'bollo' => 'assolta'])->assertOk();
    expect(t6h_fraseStorno($this, $s, $incasso, $utente))
        ->toStartWith('La ricevuta di questo incasso è stata stampata o scaricata il 03/02/2026.')
        ->toContain("L'avviso di compensazione di questo incasso è stato inviato a {$s->carlo->email}");

    // Stampato il 3 e poi inviato il 5: la persona può avere la carta e l'email, e la frase le nomina tutte e due.
    $avviso(RegistroInvio::CANALE_STAMPA, RegistroInvio::STATO_STAMPATA);
    t6h_quando('2026-02-05 10:00');
    RegistroInvio::create(['condominio_id' => $s->condominio->id, 'anagrafica_id' => $s->anna->id, 'tipo' => RegistroInvio::TIPO_RICEVUTA, 'canale' => RegistroInvio::CANALE_EMAIL,
        'destinatario' => $s->anna->email, 'documentabile_type' => ScritturaContabile::class, 'documentabile_id' => $incasso->id, 'stato' => RegistroInvio::STATO_INVIATA, 'emesso_il' => now()]);
    expect(t6h_fraseStorno($this, $s, $incasso, $utente))
        ->toStartWith("La ricevuta di questo incasso è stata stampata o scaricata il 03/02/2026 e inviata a {$s->anna->email} il 05/02/2026. Dopo lo storno")
        ->toContain("L'avviso di compensazione di questo incasso è stato stampato il 03/02/2026 e inviato a {$s->carlo->email} il 03/02/2026:");
});

test('la lettera rimasta in coda non promette di partire se le email partono mentre la pagina aspetta', function (string $coda, string $frase) {
    config(['queue.default' => $coda, 'mail.default' => 'array']);
    $s = scenarioRicevutaIncasso();
    $riga = RegistroInvio::create(['condominio_id' => $s->condominio->id, 'anagrafica_id' => $s->anna->id, 'tipo' => 'sollecito', 'canale' => RegistroInvio::CANALE_EMAIL,
        'destinatario' => $s->anna->email, 'documentabile_type' => ScritturaContabile::class, 'documentabile_id' => 1, 'stato' => RegistroInvio::STATO_IN_CODA, 'emesso_il' => now()]);

    expect(fn () => app(EmissioneLettere::class)->inviaDiNuovo($s->condominio, $riga, null))
        ->toThrow(LetteraNonEmettibileException::class, $frase);
})->with([
    'con la coda' => ['database', 'Questa lettera è ancora in coda: parte da sola.'],
    'mentre la pagina aspetta' => ['sync', 'Questa lettera è rimasta in coda: l\'invio si è interrotto a metà e non parte da sola. Se serve, scrivine una nuova.'],
]);
