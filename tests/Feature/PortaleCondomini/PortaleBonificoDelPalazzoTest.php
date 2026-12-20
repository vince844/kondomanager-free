<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * «Fatto» sul bonifico segnalato si accetta dopo un incasso della persona, ma solo un incasso del palazzo della rata (1.13.0-beta.5, decisione 1554 (5),
 * lente decide R5). Il caso: Anna Rossi ha l'interno 1 in via Roma e l'interno 1 in via Po. Segnala dal portale il bonifico della rata 3 di via Roma; lo
 * studio registra un suo incasso di via Po. Prima «Fatto» si accettava, il compito si chiudeva, e ad Anna arrivava «Bonifico rivisto, registrato» con la
 * rata di via Po fra le rate «dove è andato il versamento». Ora «Fatto» resta spento, con la sua frase. Un incasso di via Roma lo chiude come prima.
 * Cifre in centesimi. Prefisso `pbp`.
 */

use App\Enums\EventoTipo;
use App\Enums\Role;
use App\Models\Evento;
use App\Models\User;
use App\Notifications\Portale\BonificoRivistoNotification;
use App\Services\Gestionale\RispostePromemoria;
use App\Services\Gestionale\SegnalazioneDelBonifico;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

require_once __DIR__ . '/../../Support/portaleCreditoPerGestione.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-17 10:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    adbAdmin($this);
    // Chi risponde ai compiti della casella: l'amministratore dello studio.
    $this->studio = User::factory()->create(['name' => 'Vincenzo', 'email_verified_at' => now()]);
    $this->studio->assignRole(Role::AMMINISTRATORE->value);

    // Via Roma: le rate 1, 2 e 3 da € 100,00 emesse, tutte scadute; nessun credito.
    $this->roma = pcgAnna();
    $this->roma['c']->update(['nome' => 'Via Roma 1']);
    pcgEmetti($this, $this->roma, [1, 2, 3]);
    // Via Po: anche lì l'interno 1 è di Anna, con il suo piano «Preventivo 2026»; la rata 1 emessa.
    $po = ruScenario('rata_zero', 0);
    $po['c']->update(['nome' => 'Via Po 2']);
    $po['cassa'] = pcgContiECassa($po['c']);
    $anna = $this->roma['v'];
    $anna->condomini()->syncWithoutDetaching([$po['c']->id]);
    DB::table('anagrafica_immobile')->where('id', $po['rigaV'])->update(['anagrafica_id' => $anna->id]);
    DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->where('rate.piano_rate_id', $po['piano']->id)
        ->where('rate_quote.anagrafica_id', $po['v']->id)->update(['rate_quote.anagrafica_id' => $anna->id]);
    pcgEmetti($this, $po, [1]);
    $this->po = $po;

    // Anna segnala dal portale il bonifico della rata 3 di via Roma: il compito della verifica.
    $this->rata = pcgPromemoria($this->roma['piano'], 3);
    $this->actingAs($this->roma['condomino'])->post(route('user.eventi.report_payment', $this->rata))->assertSessionHasNoErrors();
    $this->compito = Evento::where('tipo', EventoTipo::VERIFICA_PAGAMENTO->value)->orderByDesc('id')->firstOrFail();
    expect($this->rata->fresh()->meta['status'])->toBe('reported');
    Carbon::setTestNow('2026-12-17 10:05:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/** «Fatto» sul compito, dalla casella dello studio. */
function pbpFatto($test)
{
    return $test->actingAs($test->studio)->from(route('admin.inbox'))->post(route('admin.inbox.risposta', $test->compito), ['tipo' => RispostePromemoria::FATTO]);
}

/** Gli avvisi «Bonifico rivisto» arrivati ad Anna: `["esito: nota", …]`. */
function pbpAvvisi($test): array
{
    return Notification::sent($test->roma['condomino'], BonificoRivistoNotification::class)
        ->map(fn (BonificoRivistoNotification $n) => $n->esito . ': ' . ($n->nota ?? '-'))->values()->all();
}

test('un incasso di Anna in via Po non chiude la segnalazione di via Roma: «Fatto» resta spento e non parte «registrato»', function () {
    pcgIncassa($this, $this->po, $this->roma['v']->id, [1 => 10000]);
    // L'incasso di via Po c'è, dopo la segnalazione, ed è di Anna.
    expect(DB::table('scritture_contabili')->where('condominio_id', $this->po['c']->id)->where('tipo_movimento', 'incasso_rata')->count())->toBe(1)
        ->and(app(SegnalazioneDelBonifico::class)->fattoSpento($this->compito))->toBeTrue();

    pbpFatto($this)->assertSessionHasErrors(['tipo' => RispostePromemoria::FRASE_PRIMA_L_INCASSO]);

    expect($this->compito->fresh()->is_completed)->toBeFalse()
        ->and($this->rata->fresh()->meta['status'])->toBe('reported')
        ->and($this->rata->fresh()->meta)->not->toHaveKey('esito_segnalazione')
        ->and(pbpAvvisi($this))->toBe([]);

    // Anche la chiusura chiesta da altrove (senza incasso dato) non trova l'incasso di via Po: la rata torna da versare, senza «registrato».
    app(SegnalazioneDelBonifico::class)->chiusa($this->compito);
    expect($this->rata->fresh()->meta['status'])->toBe('pending')
        ->and($this->rata->fresh()->meta)->not->toHaveKey('esito_segnalazione')
        ->and(pbpAvvisi($this))->toBe([]);
});

test('un incasso di Anna in via Roma, su un\'altra rata, chiude la segnalazione come prima: la frase dice dove è andato il versamento', function () {
    pcgIncassa($this, $this->roma, $this->roma['v']->id, [1 => 5000]);
    expect(app(SegnalazioneDelBonifico::class)->fattoSpento($this->compito))->toBeFalse();

    pbpFatto($this)->assertSessionHasNoErrors();

    $frase = 'Il tuo versamento del 17/12/2026, € 50,00, è andato su altre rate: rata 1 di «Preventivo 2026», € 50,00. '
        . 'Questa rata resta da versare: quando l\'hai pagata, puoi segnalarlo di nuovo.';
    expect($this->compito->fresh()->is_completed)->toBeTrue()
        ->and($this->rata->fresh()->meta['status'])->toBe('pending')
        ->and($this->rata->fresh()->meta['esito_segnalazione'])->toBe($frase)
        ->and(pbpAvvisi($this))->toBe([BonificoRivistoNotification::REGISTRATO . ': ' . $frase]);
});

test('una rata segnalata che non ha più un palazzo non ha incasso: «Fatto» resta spento anche dopo un incasso di Anna', function () {
    pcgIncassa($this, $this->roma, $this->roma['v']->id, [1 => 5000]);
    $this->rata->condomini()->detach();

    expect(app(SegnalazioneDelBonifico::class)->fattoSpento($this->compito))->toBeTrue();
});
