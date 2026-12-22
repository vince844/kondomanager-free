<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # La pagina del piano non porta al browser i segreti di chi ha spostato una spesa (1.13.0-beta.6)
 *
 * Il caso: Marco, amministratore con la verifica in due passaggi attiva, fa «Sposta spesa» da € 100,00 dalla voce «Pulizie» alla voce «Tetto». Un
 * collega apre dopo la pagina del piano: lo storico degli spostamenti mostra «Marco Ferri», e basta. Prima la pagina portava il movimento con l'utente
 * intero: il segreto della verifica e i codici di recupero (cifrati), l'email e le date, che il browser del collega poteva leggere.
 *
 * - la pagina del piano, come visita di Inertia e come HTML, ha il nome di chi ha spostato la spesa e non ha né i campi né i testi cifrati né l'email;
 * - un utente, trasformato in elenco o in JSON, non ha mai il segreto né i codici di recupero (difesa per ogni pagina futura).
 */

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CategoriaEvento;
use App\Models\Gestionale\Conto;
use App\Models\User;
use App\Services\CondominioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

/** Il piano con le voci «Tetto» e «Pulizie» da € 1.000,00, e Marco che sposta € 100,00 dalle Pulizie al Tetto; poi un collega apre la pagina. */
function ssc6Scenario($t): array
{
    $t->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 10:00:00'));
    $s = Beta51Scenario::nuovo($t)->tabella('Proprietà', ['A' => 600, 'B' => 400])->titolare('A', 'ugo')->titolare('B', 'bice')->gestione('Ordinaria 2026');
    app(CondominioService::class)->ensureDefaultConti($s->c);
    foreach (['Tetto', 'Pulizie'] as $nome) {
        $t->actingAs($s->admin)->post(route('admin.gestionale.esercizi.piani-conti.conti.store', [$s->c, $s->e, $s->gestioni['Ordinaria 2026']['pc']]), [
            'nome' => $nome, 'codice' => '', 'default_fornitore_id' => null, 'tipo_spesa' => 'standard', 'tipo' => 'spesa', 'importo' => '1.000,00',
            'descrizione' => '', 'note' => '', 'parent_id' => null, 'tabella_millesimale_id' => $s->tabelle['Proprietà']->id, 'percentuale_proprietario' => 100,
            'percentuale_inquilino' => 0, 'percentuale_usufruttuario' => 0, 'isCapitolo' => false, 'isSottoConto' => false, 'richiedeGiaVersato' => false,
        ])->assertSessionHasNoErrors();
        $s->voci[$nome] = ['conto' => Conto::query()->where('piano_conto_id', $s->gestioni['Ordinaria 2026']['pc']->id)->where('nome', $nome)->sole()];
    }
    $s->cassa();
    CategoriaEvento::firstOrCreate(['name' => 'Scadenze amministrative'], ['description' => 'Auto']);

    $t->actingAs($s->admin)->post(route('admin.gestionale.esercizi.piani-rate.store', [$s->c, $s->e]), [
        'tipo' => 'ordinario', 'gestione_id' => $s->gestioni['Ordinaria 2026']['g']->id, 'nome' => 'Preventivo 2026', 'metodo_distribuzione' => 'tutte_rate',
        'numero_rate' => 2, 'giorno_scadenza' => 30, 'data_prima_scadenza' => '2026-11-30', 'genera_subito' => 1,
    ])->assertSessionHasNoErrors();
    $piano = \App\Models\Gestionale\PianoRate::query()->where('nome', 'Preventivo 2026')->sole();

    // Marco: la verifica in due passaggi attiva, con il segreto e i codici cifrati come li salva il programma.
    $marco = $s->admin;
    $marco->forceFill([
        'name' => 'Marco Ferri',
        'email' => 'marco.ferri@studio.example',
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['marco-recupero-0001', 'marco-recupero-0002'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $t->actingAs($marco)->from('/piano')->post(route('admin.gestionale.piani-rate.move-budget', [$s->c, $piano]), [
        'source_id' => $s->voci['Pulizie']['conto']->id, 'destination_id' => $s->voci['Tetto']['conto']->id, 'amount' => '100', 'reason' => 'La spesa del tetto',
    ])->assertSessionHasNoErrors();
    expect(DB::table('budget_movements')->count())->toBe(1);

    $collega = User::factory()->create(['name' => 'Giulia Neri', 'email' => 'giulia.neri@studio.example', 'email_verified_at' => now()]);
    $collega->assignRole('admin');

    return ['s' => $s, 'piano' => $piano, 'marco' => $marco, 'collega' => $collega];
}

/** Che cosa non deve arrivare al browser: i nomi dei campi, i due testi cifrati come sono nel database, l'email di Marco. */
function ssc6Segreti(User $marco): array
{
    $salvati = DB::table('users')->where('id', $marco->id)->first(['two_factor_secret', 'two_factor_recovery_codes']);
    expect($salvati->two_factor_secret)->not->toBeEmpty()->and($salvati->two_factor_recovery_codes)->not->toBeEmpty();

    return ['two_factor_secret', 'two_factor_recovery_codes', $salvati->two_factor_secret, $salvati->two_factor_recovery_codes, 'marco.ferri@studio.example'];
}

it('la pagina del piano, come visita di Inertia, ha il nome di chi ha spostato la spesa e non i suoi segreti né la sua email', function () {
    $this->withoutVite();
    $x = ssc6Scenario($this);
    $segreti = ssc6Segreti($x['marco']);

    $pagina = $this->flushHeaders()->actingAs($x['collega'])
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'text/html, application/xhtml+xml',
        ])
        ->get(route('admin.gestionale.esercizi.piani-rate.show', [$x['s']->c, $x['s']->e, $x['piano']]))
        ->assertOk()
        ->assertJsonPath('props.pianoRate.budget_movements.0.user.name', 'Marco Ferri');

    expect(array_keys($pagina->json('props.pianoRate.budget_movements.0.user')))->toEqualCanonicalizing(['id', 'name']);
    foreach ($segreti as $segreto) {
        $pagina->assertDontSee($segreto, false);
    }
});

it('la pagina del piano, come HTML dal browser, ha il nome di chi ha spostato la spesa e non i suoi segreti né la sua email', function () {
    $this->withoutVite();
    $x = ssc6Scenario($this);
    $segreti = ssc6Segreti($x['marco']);

    $pagina = $this->flushHeaders()->actingAs($x['collega'])
        ->get(route('admin.gestionale.esercizi.piani-rate.show', [$x['s']->c, $x['s']->e, $x['piano']]))
        ->assertOk()
        ->assertSee('Marco Ferri');

    foreach ($segreti as $segreto) {
        $pagina->assertDontSee($segreto, false);
    }
});

it('un utente trasformato in elenco o in JSON non ha mai il segreto né i codici di recupero', function () {
    $marco = User::factory()->create([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['marco-recupero-0001'])),
        'two_factor_confirmed_at' => now(),
    ]);

    expect(array_keys($marco->toArray()))->not->toContain('two_factor_secret')->not->toContain('two_factor_recovery_codes');
    expect($marco->toJson())->not->toContain('two_factor_secret')->not->toContain('two_factor_recovery_codes');
    // Leggerli a mano, come fa la pagina della verifica, resta possibile.
    expect($marco->two_factor_secret)->not->toBeNull();
});
