<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'inquilino senza rate: la frase sul foglio del conguaglio di chi ha le rate, la sua parte fra più persone con le rate (ai giorni in cui ognuna era
 * titolare insieme a lui) e le note del passaggio nel registro delle modifiche.
 *
 * Via Verdi, U2: Bianchi proprietario, Nora inquilina senza rate dal 01/07/2026 (dal passaggio), la sua parte € 190,55.
 */

use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Models\User;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\FogliDelConguaglio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require_once __DIR__ . '/../Riparto/ConsuntivoPerPersonaPosizioneScenario.php';
require_once __DIR__ . '/RendicontoViaRomaScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $ruolo = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    foreach (['Accesso pannello amministratore', 'Visualizza anagrafiche', 'Crea anagrafiche', 'Modifica anagrafiche', 'Elimina anagrafiche'] as $nome) {
        $ruolo->givePermissionTo(Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']));
    }
    $this->user = User::factory()->create();
    $this->user->assignRole($ruolo);
});

/**
 * Il piano generato senza inquilino (con `$neriDal`, Bianchi fino al giorno prima e Neri proprietario di U2 da quel giorno, tutti e due con le rate), poi
 * Nora inquilina dal 01/07/2026 dal passaggio, con la nota interna e il perché.
 */
function t5c_nora($test, ?string $neriDal = null): array
{
    $s = cpcViaVerdi($test, ['saldo_verdi' => 0, 'inquilino' => ['U2', 'Nora', 30, '2026-07-01', null]]);
    DB::table('anagrafica_immobile')->where('anagrafica_id', $s['persone']['Nora']->id)->delete();
    if ($neriDal !== null) {
        $u2 = $s['unita']['U2']->id;
        DB::table('anagrafica_immobile')->where('immobile_id', $u2)->where('anagrafica_id', $s['persone']['Bianchi']->id)
            ->update(['data_fine' => \Carbon\CarbonImmutable::parse($neriDal)->subDay()->toDateString()]);
        DB::table('anagrafica_immobile')->insert(['anagrafica_id' => $s['persone']['Neri']->id, 'immobile_id' => $u2, 'tipologia' => 'proprietario', 'quota' => 100,
            'attivo' => true, 'data_inizio' => $neriDal, 'data_fine' => null, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('rate')->where('piano_rate_id', $s['piano']->id)->delete();
    DB::table('righe_riparto')->where('piano_rate_id', $s['piano']->id)->delete();
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($s['piano']->fresh(), accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e']);
    $test->travelTo('2026-07-05 10:00:00');
    $test->actingAs($test->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['unita']['U2']]), [
        'tipo' => 'inizio_locazione', 'anagrafica_entrante_id' => $s['persone']['Nora']->id, 'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'inquilino',
        'copia_autentica' => false, 'data_fine_locazione' => '2030-06-30', 'regime_contratto' => 'abitativo', 'pertinenze' => [],
        'ho_letto' => true, 'nota' => 'Chiavi consegnate il 30/06', 'nota_cancello' => 'Contratto registrato dopo il preventivo',
    ])->assertSessionHasNoErrors();
    cpcSpese($s);

    return $s;
}

function t5c_salva(array $s, string $scelta, ?int $importo = null): void
{
    SceltaInquilinoSenzaRate::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'gestione_id' => $s['g']->id, 'immobile_id' => $s['unita']['U2']->id,
        'anagrafica_id' => $s['persone']['Nora']->id, 'scelta' => $scelta, 'importo_inquilino' => $importo, 'nota' => 'Accordo a voce, da non stampare']);
}

/** Il foglio di Bianchi: i dati e il testo del PDF. */
function t5c_foglio($test, array $s): array
{
    $test->travelTo('2027-01-10 10:00:00');
    $letto = app(ConguaglioDelRendiconto::class)->leggi($s['e'], [], true);
    $dati = app(FogliDelConguaglio::class)->datiDelFoglio($s['c'], $s['e'], $letto, $s['persone']['Bianchi']->id);
    $testo = vrmTesto(view('pdf.gestionale.foglio_conguaglio', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'foglio' => $dati])->render());

    return [$dati, $testo];
}

it('il foglio di Bianchi dice che comprende la parte di Nora e che la rimborsa con il prospetto; la nota dell\'amministratore non si stampa', function () {
    $s = t5c_nora($this);
    t5c_salva($s, SceltaInquilinoSenzaRate::RIMBORSA);

    [$dati, $testo] = t5c_foglio($this, $s);

    expect($dati['gestioni'][0]['unita'][0]['senza_rate'])->toBe(['Comprende € 190,55 di Nora: li rimborsa con il prospetto.'])
        ->and($testo)->toContain('Comprende € 190,55 di Nora: li rimborsa con il prospetto.')
        ->and($testo)->not->toContain('Accordo a voce');
});

it('con «Non rimborsa» il foglio dice «regolati fra voi»; con «Due importi» la parte che resta a Bianchi; con «Al condominio» niente', function () {
    $s = t5c_nora($this);
    t5c_salva($s, SceltaInquilinoSenzaRate::FRA_LORO);
    expect(t5c_foglio($this, $s)[0]['gestioni'][0]['unita'][0]['senza_rate'])->toBe(['Comprende € 190,55 di Nora, regolati fra voi.']);

    SceltaInquilinoSenzaRate::query()->update(['scelta' => SceltaInquilinoSenzaRate::DUE_IMPORTI, 'importo_inquilino' => 10000]);
    expect(t5c_foglio($this, $s)[0]['gestioni'][0]['unita'][0]['senza_rate'])->toBe(['Comprende € 90,55 di Nora: li rimborsa con il prospetto.']);

    SceltaInquilinoSenzaRate::query()->update(['scelta' => SceltaInquilinoSenzaRate::AL_CONDOMINIO, 'importo_inquilino' => null]);
    [$dati, $testo] = t5c_foglio($this, $s);
    expect($dati['gestioni'][0]['unita'][0]['senza_rate'])->toBe([])
        ->and($testo)->not->toContain('Comprende');
});

/** La stampa «Conguaglio per persona», il testo. */
function t5f_stampaPerPersona($test, array $s): string
{
    $test->travelTo('2027-01-10 10:00:00');
    $servizio = app(ConguaglioDelRendiconto::class);
    $righe = $servizio->righe($s['c'], $s['e'], $servizio->leggi($s['e']), null, true);

    return vrmTesto(view('pdf.gestionale.conguaglio_per_persona', ['condominio' => $s['c'], 'esercizio' => $s['e'], 'conguaglio' => $righe])->render());
}

it('la stampa «Conguaglio per persona» porta la stessa riga del foglio sotto Bianchi; la nota no; con «Al condominio» niente', function () {
    $s = t5c_nora($this);
    t5c_salva($s, SceltaInquilinoSenzaRate::RIMBORSA);

    $testo = t5f_stampaPerPersona($this, $s);
    expect($testo)->toMatch('/Bianchi .*?Comprende € 190,55 di Nora: li rimborsa con il prospetto\./u')
        ->and(substr_count($testo, 'Comprende € 190,55 di Nora'))->toBe(1)
        ->and($testo)->not->toContain('Accordo a voce');

    SceltaInquilinoSenzaRate::query()->update(['scelta' => SceltaInquilinoSenzaRate::AL_CONDOMINIO]);
    expect(t5f_stampaPerPersona($this, $s))->not->toContain('Comprende €');
});

it('con Bianchi fino al 30/09 e Neri dal 01/10, tutti e due con le rate, la parte di Nora va 92 giorni a Bianchi e 92 a Neri', function () {
    $s = t5c_nora($this, '2026-10-01');

    $c = cpcLeggi($this, $s);
    $nora = $c['gestioni'][$s['g']->id]['conduttori_senza_rate'][$s['unita']['U2']->id][$s['persone']['Nora']->id];
    $bianchi = $nora['a_chi'][$s['persone']['Bianchi']->id] ?? 0;
    $neri = $nora['a_chi'][$s['persone']['Neri']->id] ?? 0;

    // A mano: dal 01/07 al 30/09 sono 92 giorni (Bianchi), dal 01/10 al 31/12 altri 92 (Neri): metà per uno, il centesimo in più a uno solo.
    expect($bianchi + $neri)->toBe($nora['parte'])
        ->and(abs($bianchi - $neri))->toBeLessThanOrEqual(1)
        ->and($nora['giorni'])->toBe(184);
});

it('le note del passaggio, la nota interna e il perché, entrano nel perché della riga del registro', function () {
    $s = t5c_nora($this);
    $sub = \App\Models\Gestionale\Subentro::where('anagrafica_entrante_id', $s['persone']['Nora']->id)->firstOrFail();

    $riga = DB::table('registro_modifiche')->where('oggetto_tipo', 'passaggio')->where('oggetto_id', $sub->id)->latest('id')->first();

    expect($riga)->not->toBeNull()
        ->and((string) $riga->perche)->toBe("Nota: Chiavi consegnate il 30/06\nPerché è stato registrato così: Contratto registrato dopo il preventivo");
});

it('con la parte a credito la frase dice che il credito spetta all\'inquilino, senza «rimborsa»', function () {
    $nora = \App\Models\Anagrafica::factory()->create(['nome' => 'Nora']);
    $frasi = fn (string $scelta) => \App\Services\Gestionale\ConguaglioDelRendiconto::frasiComprese([$nora->id => ['a_chi' => [1 => -9055], 'scelta' => $scelta]], 1);

    expect($frasi('proprietario_rimborsa'))->toBe(['Comprende un credito di € 90,55 che spetta a Nora.'])
        ->and($frasi('fra_loro'))->toBe(['Comprende un credito di € 90,55 di Nora, regolato fra voi.']);
});

// ── Le righe non salvate si confermano prima di mandare i fogli ──────────────

/** La rotta dell'invio dei fogli, e le scelte della finestra: tutte le persone, alla primaria, con l'oggetto e il testo del programma. */
function t5c_invio(array $s, string $nome = ''): string
{
    return route('admin.gestionale.esercizi.rendiconto.conguaglio.invio' . ($nome === '' ? '' : '.' . $nome), ['condominio' => $s['c']->id, 'esercizio' => $s['e']->id]);
}

function t5c_scelte(array $altro = []): array
{
    return array_merge(['chi' => 'tutte', 'indirizzi' => ['email'], 'oggetto' => \App\Services\Gestionale\InvioDeiFogli::OGGETTO_DI_SERIE,
        'testo' => \App\Services\Gestionale\InvioDeiFogli::TESTO_DI_SERIE], $altro);
}

function t5c_perInvio($test): array
{
    config(['mail.default' => 'array']);
    $s = t5c_nora($test);
    foreach ($s['persone'] as $nome => $p) {
        $p->forceFill(['email' => mb_strtolower($nome) . '@prova.it'])->save();
    }
    $test->travelTo('2027-01-10 10:00:00');

    return $s;
}

it('l\'anteprima elenca la riga dell\'inquilino senza rate non ancora scelta, con la cifra e che cosa vorrebbe dire', function () {
    $s = t5c_perInvio($this);

    $a = $this->actingAs($this->user)->postJson(t5c_invio($s, 'anteprima'), t5c_scelte())->assertOk()->json();

    expect($a['proposte'])->toHaveCount(1)
        ->and($a['proposte'][0]['inquilino'])->toBe('Nora')
        ->and($a['proposte'][0]['cifra'])->toBe('€ 190,55')
        ->and($a['proposte'][0]['frase'])->toBe('li rimborsa a Bianchi')
        ->and($a['proposte'][0]['chiave'])->toMatch('/^\d+\|\d+\|\d+$/')
        ->and($a['si_salvano'])->toBeTrue();
});

it('decisione 1139 — con il 2026 bloccato l\'anteprima dice che le scelte non si salvano, con l\'esercizio e il suo stato; aperto, niente frase', function () {
    $s = t5c_perInvio($this);
    $a = $this->actingAs($this->user)->postJson(t5c_invio($s, 'anteprima'), t5c_scelte())->assertOk()->json();
    expect($a['si_salvano'])->toBeTrue()->and($a['frase_chiusa'])->toBeNull();

    $s['e']->update(['stato' => 'bloccato']);
    $a = $this->actingAs($this->user)->postJson(t5c_invio($s, 'anteprima'), t5c_scelte())->assertOk()->json();

    expect($a['si_salvano'])->toBeFalse()
        ->and($a['frase_chiusa'])->toBe('L\'esercizio «Esercizio 2026», bloccato, non cambia più: la scelta per l\'inquilino senza rate non si salva, e i fogli partono con la proposta.');
});

it('senza la conferma i fogli non partono, e niente si salva', function () {
    $s = t5c_perInvio($this);

    $r = $this->actingAs($this->user)->postJson(t5c_invio($s), t5c_scelte())->assertStatus(422);

    expect($r->json('message'))->toContain('inquilino senza rate')
        ->and(\App\Models\Gestionale\RegistroInvio::query()->count())->toBe(0)
        ->and(SceltaInquilinoSenzaRate::count())->toBe(0);
});

it('con la conferma la scelta si salva, con chi l\'ha confermata, e i fogli partono', function () {
    $s = t5c_perInvio($this);
    $a = $this->actingAs($this->user)->postJson(t5c_invio($s, 'anteprima'), t5c_scelte())->assertOk()->json();

    $this->actingAs($this->user)->postJson(t5c_invio($s), t5c_scelte(['conferma_scelte' => array_column($a['proposte'], 'chiave')]))->assertOk();

    $scelta = SceltaInquilinoSenzaRate::sole();
    expect($scelta->scelta)->toBe(SceltaInquilinoSenzaRate::RIMBORSA)
        ->and((int) $scelta->user_id)->toBe((int) $this->user->id)
        ->and(\App\Models\Gestionale\RegistroInvio::query()->count())->toBeGreaterThan(0)
        ->and(DB::table('registro_modifiche')->where('oggetto_tipo', 'like', '%inquilino%')->count())->toBeGreaterThan(0);

    // Salvata: l'anteprima dopo non chiede più niente.
    expect($this->actingAs($this->user)->postJson(t5c_invio($s, 'anteprima'), t5c_scelte())->assertOk()->json('proposte'))->toBe([]);
});

it('anche il rinvio non parte con una riga non scelta', function () {
    $s = t5c_perInvio($this);
    $a = $this->actingAs($this->user)->postJson(t5c_invio($s, 'anteprima'), t5c_scelte())->assertOk()->json();
    $this->actingAs($this->user)->postJson(t5c_invio($s), t5c_scelte(['conferma_scelte' => array_column($a['proposte'], 'chiave')]))->assertOk();
    // Un messaggio non partito, e la scelta tolta (come un inquilino nuovo, non ancora scelto).
    $riga = \App\Models\Gestionale\RegistroInvio::where('anagrafica_id', $s['persone']['Bianchi']->id)->latest('id')->firstOrFail();
    $riga->forceFill(['stato' => \App\Models\Gestionale\RegistroInvio::STATO_NON_PARTITA])->save();
    SceltaInquilinoSenzaRate::query()->delete();
    $prima = \App\Models\Gestionale\RegistroInvio::query()->count();

    $this->actingAs($this->user)->postJson(t5c_invio($s, 'riprova'), [])->assertStatus(422);

    expect(\App\Models\Gestionale\RegistroInvio::query()->count())->toBe($prima);
});
