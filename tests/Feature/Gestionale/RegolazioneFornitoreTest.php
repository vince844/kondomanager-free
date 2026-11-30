<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il fornitore di una regolazione immediata si scrive sulla registrazione (`scritture_contabili.fornitore_id`), e lo storno lo ricopia. Prima si
 * ricordava solo attraverso il suo primo rappresentante, scritto sulla riga del costo: un fornitore senza rappresentanti si perdeva, e cancellata la
 * persona dalla rubrica, tolta dalla ditta o aggiunta a una seconda ditta, il registro perdeva la ditta. Le registrazioni già scritte prendono, con la
 * migrazione, il fornitore che il registro mostrava già. Un fornitore con regolazioni non si elimina.
 *
 * Le cifre: una regolazione di € 50,00 il 30/06/2026 sulla voce «Spese generali», dalla banca.
 */

use App\Models\Anagrafica;
use App\Models\Fornitore;
use App\Models\Gestionale\ScritturaContabile;
use App\Models\User;
use App\Services\Gestionale\RegistroContabilitaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/GestionaleTestHelpers.php';
require_once __DIR__.'/Beta52VoceEntrataScenari.php';

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
    $this->travelTo(Carbon::parse('2026-06-30 10:00', 'Europe/Rome'));
    $this->s = be52Scenario($this);
    app(\App\Actions\Cassa\RegistraAperturaCassaAction::class)->execute($this->s['cassa']->fresh());
});

/** Una regolazione dalla rotta del modulo, con il fornitore scelto; la registrazione scritta. */
function rfRegola($test, ?Fornitore $fornitore, string $causale = 'Piccola riparazione'): ScritturaContabile
{
    $s = $test->s;
    $test->actingAs($test->user)->post(route('admin.gestionale.regolazioni-immediate.store', [$s['c']]), [
        'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e']->id, 'conto_id' => $s['spesa']->id, 'cassa_id' => $s['cassa']->id, 'fornitore_id' => $fornitore?->id,
        'data_operazione' => '2026-06-30', 'causale' => $causale, 'importo' => 50.00,
    ])->assertRedirect()->assertSessionHasNoErrors();

    return ScritturaContabile::where('condominio_id', $s['c']->id)->where('causale', $causale)->latest('id')->firstOrFail();
}

function rfFornitore(string $nome): Fornitore
{
    return Fornitore::find(DB::table('fornitori')->insertGetId(['ragione_sociale' => $nome, 'soggetto_ritenuta' => false, 'ritenuta_decisa_il' => now(),
        'perc_imponibile_ritenuta' => 100, 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico', 'created_at' => now(), 'updated_at' => now()]));
}

function rfPersona(string $nome, string $email, string $cf): Anagrafica
{
    return Anagrafica::forceCreate(['nome' => $nome, 'email' => $email, 'indirizzo' => 'Via Po 2', 'codice_fiscale' => $cf]);
}

/** La controparte del registro di contabilità per ogni registrazione (la riga della banca). */
function rfControparte($test): array
{
    return collect(app(RegistroContabilitaService::class)->registro($test->s['e']->fresh()))
        ->mapWithKeys(fn ($r) => [(int) $r['scrittura_id'] => $r['controparte'] ?? null])->all();
}

function rfAdmin(): User
{
    test()->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('amministratore');

    return $admin;
}

it('il fornitore senza rappresentanti si scrive sulla registrazione e il registro lo nomina; la riga del costo non porta più una persona', function () {
    $fornitore = rfFornitore('Fornitore Test Srl');
    $r = rfRegola($this, $fornitore, 'Bollo senza referente');

    expect((int) $r->fresh()->fornitore_id)->toBe($fornitore->id)
        ->and(DB::table('righe_scritture')->where('scrittura_id', $r->id)->whereNotNull('anagrafica_id')->count())->toBe(0)
        ->and(rfControparte($this)[$r->id])->toBe('Fornitore Test Srl');

    // Senza fornitore la registrazione resta senza, come prima.
    $senza = rfRegola($this, null, 'Bollo senza fornitore');
    expect($senza->fresh()->fornitore_id)->toBeNull();
});

it('cancellato il rappresentante dalla rubrica, tolto dalla ditta o aggiunto a una seconda ditta, il registro dice ancora la ditta', function () {
    $ditta = rfFornitore('Idraulica Rossi Srl');
    $mario = rfPersona('Mario Rossi', 'mario-rf@test.it', 'RSSMRA80A01H501Z');
    $ditta->referenti()->attach($mario->id, ['ruolo' => 'titolare']);
    $r = rfRegola($this, $ditta);
    expect(rfControparte($this)[$r->id])->toBe('Idraulica Rossi Srl');

    // Aggiunto a una seconda ditta.
    rfFornitore('Rossi Giardini Srl')->referenti()->attach($mario->id, ['ruolo' => 'titolare']);
    expect(rfControparte($this)[$r->id])->toBe('Idraulica Rossi Srl');

    // Tolto dalla ditta.
    $ditta->referenti()->detach($mario->id);
    expect(rfControparte($this)[$r->id])->toBe('Idraulica Rossi Srl');

    // Cancellato dalla rubrica.
    $this->actingAs(rfAdmin())->delete(route('admin.anagrafiche.destroy', $mario->id))->assertRedirect();
    expect(Anagrafica::whereKey($mario->id)->exists())->toBeFalse()
        ->and(rfControparte($this)[$r->id])->toBe('Idraulica Rossi Srl');
});

it('lo storno ricopia il fornitore della regolazione, e il registro nomina la ditta anche sullo storno', function () {
    $fornitore = rfFornitore('Fornitore Test Srl');
    $r = rfRegola($this, $fornitore);
    $this->actingAs($this->user)->post(route('admin.gestionale.regolazioni-immediate.storno', [$this->s['c'], $r]), ['motivo' => 'Addebito annullato dalla banca'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $storno = ScritturaContabile::where('scrittura_padre_id', $r->id)->firstOrFail();

    expect((int) $storno->fornitore_id)->toBe($fornitore->id)
        ->and(rfControparte($this)[$storno->id])->toBe('Fornitore Test Srl');
});

it('il dettaglio dei movimenti di una voce nomina il fornitore della regolazione, anche senza rappresentanti', function () {
    $fornitore = rfFornitore('Fornitore Test Srl');
    $r = rfRegola($this, $fornitore, 'Bollo senza referente');

    $movimenti = app(\App\Services\Gestionale\SpesaPerVoceService::class)->movimentiPerVoce($this->s['e']->fresh(), $this->s['spesa']->id);

    expect(collect($movimenti)->firstWhere('scrittura_id', $r->id)['controparte'] ?? null)->toBe('Fornitore Test Srl');
});

it('un fornitore con regolazioni non si elimina, e la frase dice perché; senza regolazioni sì', function () {
    $fornitore = rfFornitore('Fornitore Test Srl');
    rfRegola($this, $fornitore);
    $admin = rfAdmin();

    $this->actingAs($admin)->delete(route('admin.fornitori.destroy', $fornitore))
        ->assertSessionHas('message', fn ($m) => $m['type'] === 'error'
            && $m['message'] === 'Il fornitore «Fornitore Test Srl» ha 1 regolazione immediata nel giornale: non si può eliminare, perché il registro di contabilità lo nomina.');
    expect(Fornitore::whereKey($fornitore->id)->exists())->toBeTrue();

    $libero = rfFornitore('Fornitore Libero Srl');
    $this->actingAs($admin)->delete(route('admin.fornitori.destroy', $libero))->assertSessionHas('message', fn ($m) => $m['type'] === 'success');
    expect(Fornitore::whereKey($libero->id)->exists())->toBeFalse();
});

it('la migrazione dà alle regolazioni già scritte e ai loro storni il fornitore che il registro mostrava: il rappresentante di un fornitore solo sì, di due no; quelle che lo hanno già non cambiano', function () {
    $s = $this->s;
    $n = 0;
    $vecchia = function (string $causale, ?int $persona, string $tipo = 'regolazione_immediata', ?int $padre = null) use ($s, &$n): int {
        $n++;
        $id = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'numero_protocollo' => 'RIM-VECCHIA-'.$n, 'esercizio_id' => $s['e']->id, 'gestione_id' => $s['g']->id,
            'data_registrazione' => '2026-06-30', 'data_competenza' => '2026-06-30', 'causale' => $causale, 'tipo_movimento' => $tipo, 'scrittura_padre_id' => $padre,
            'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
        [$costo, $banca] = $tipo === 'regolazione_immediata' ? ['dare', 'avere'] : ['avere', 'dare'];
        DB::table('righe_scritture')->insert([
            ['scrittura_id' => $id, 'conto_contabile_id' => $s['spesa']->conto_contabile_id, 'voce_spesa_id' => $s['spesa']->id, 'cassa_id' => null, 'anagrafica_id' => $persona,
                'tipo_riga' => $costo, 'importo' => 5000, 'created_at' => now(), 'updated_at' => now()],
            ['scrittura_id' => $id, 'conto_contabile_id' => $s['cassa']->conto_contabile_id, 'voce_spesa_id' => null, 'cassa_id' => $s['cassa']->id, 'anagrafica_id' => null,
                'tipo_riga' => $banca, 'importo' => 5000, 'created_at' => now(), 'updated_at' => now()],
        ]);

        return $id;
    };
    $ditta = rfFornitore('Idraulica Rossi Srl');
    $mario = rfPersona('Mario Rossi', 'mario-rf@test.it', 'RSSMRA80A01H501Z');
    $ditta->referenti()->attach($mario->id, ['ruolo' => 'titolare']);
    $luca = rfPersona('Luca Bianchi', 'luca-rf@test.it', 'BNCLCU80A01H501Z');
    rfFornitore('Bianchi Pulizie Snc')->referenti()->attach($luca->id, ['ruolo' => 'amministrativo']);
    rfFornitore('Bianchi Giardini Srl')->referenti()->attach($luca->id, ['ruolo' => 'amministrativo']);
    $altra = rfFornitore('Altra Ditta Srl');

    $diMario = $vecchia('Bollo di Mario', $mario->id);
    $stornoDiMario = $vecchia('Storno del bollo di Mario', $mario->id, 'storno_regolazione_immediata', $diMario);
    $diLuca = $vecchia('Bollo di Luca', $luca->id);
    $senza = $vecchia('Bollo senza persona', null);
    $giaScritta = $vecchia('Bollo già con il fornitore', $mario->id);
    DB::table('scritture_contabili')->where('id', $giaScritta)->update(['fornitore_id' => $altra->id]);
    $primaDelRegistro = rfControparte($this);

    $migrazione = require database_path('migrations/2026_11_28_230000_add_fornitore_id_to_scritture_contabili.php');
    $migrazione->up();
    $migrazione->up();
    $fornitori = DB::table('scritture_contabili')->whereIn('id', [$diMario, $stornoDiMario, $diLuca, $senza, $giaScritta])->pluck('fornitore_id', 'id')
        ->map(fn ($v) => $v === null ? null : (int) $v)->all();

    expect($fornitori)->toBe([$diMario => $ditta->id, $stornoDiMario => $ditta->id, $diLuca => null, $senza => null, $giaScritta => $altra->id])
        // Il registro dice quello che diceva, per le registrazioni che la migrazione ha riempito.
        ->and([rfControparte($this)[$diMario], rfControparte($this)[$stornoDiMario], rfControparte($this)[$diLuca]])
        ->toBe([$primaDelRegistro[$diMario], $primaDelRegistro[$stornoDiMario], $primaDelRegistro[$diLuca]])
        ->and($primaDelRegistro[$diMario])->toBe('Idraulica Rossi Srl')
        ->and($primaDelRegistro[$diLuca])->toBe('Luca Bianchi');

    // Dopo la migrazione, Mario cancellato: la ditta resta.
    DB::table('righe_scritture')->where('anagrafica_id', $mario->id)->update(['anagrafica_id' => null]);
    expect(rfControparte($this)[$diMario])->toBe('Idraulica Rossi Srl');
});
