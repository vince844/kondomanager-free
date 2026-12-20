<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La descrizione di una comunicazione o di una segnalazione scritta con l'editor è HTML. La «Storia» e la finestra «Rimetti …» la
 * dicono come testo (il formato `testo_formattato` di `FormatoDelValore`, che usa `TestoFormattato::inTesto`): «Primo testo», non
 * «<p>Primo testo</p>», e l'apostrofo vero, non «&#039;».
 *
 * Il ripristino invece rimette l'HTML di prima: legge il valore grezzo della riga, non il testo.
 */

use App\Enums\Role;
use App\Models\Comunicazione;
use App\Models\Condominio;
use App\Models\RegistroModifica;
use App\Models\Segnalazione;
use App\Models\User;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use App\Services\RegistroModifiche\FormatoDelValore;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    Notification::fake();
    Bus::fake();
    $this->admin = User::factory()->create(['name' => 'Andrea Costa', 'email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->condominio = Condominio::factory()->create(['nome' => 'Via Roma 12']);
});

/** Il campo `description` dell'ultima riga del registro della scheda. @return array<string, mixed> */
function dfsCampo(string $tipo, int $id): array
{
    $riga = RegistroModifica::query()->where('oggetto_tipo', $tipo)->where('oggetto_id', $id)->orderByDesc('id')->firstOrFail();

    return collect($riga->campi)->firstWhere('chiave', 'description') + ['riga_id' => $riga->id];
}

it('il formato `testo_formattato`: l\'HTML dell\'editor diventa testo, il testo semplice resta com\'è', function () {
    expect(FormatoDelValore::testo('<p>L&#039;acqua torna <strong>domani</strong></p><p>Rossi &amp; figli</p>', 'testo_formattato'))
        ->toBe("L'acqua torna domani\nRossi & figli")
        ->and(FormatoDelValore::testo('se a<b allora', 'testo_formattato'))->toBe('se a<b allora')
        ->and(FormatoDelValore::testo('', 'testo_formattato'))->toBeNull();
});

it('la comunicazione: la «Storia» dice il prima e il dopo senza tag, la finestra «Rimetti» anche, e il ripristino rimette l\'HTML', function () {
    $modulo = fn (string $descrizione) => ['subject' => 'Acqua', 'description' => $descrizione, 'priority' => 'media',
        'condomini_ids' => [$this->condominio->id], 'can_comment' => false, 'is_featured' => false, 'is_published' => true];
    $this->actingAs($this->admin)->post(route('admin.comunicazioni.store'), $modulo('<p>Primo testo</p>'))->assertSessionHasNoErrors();
    $c = Comunicazione::query()->latest('id')->firstOrFail();
    $this->actingAs($this->admin)->put(route('admin.comunicazioni.update', $c), $modulo("<p>L'acqua torna <strong>domani</strong></p>"))->assertSessionHasNoErrors();

    $campo = dfsCampo('comunicazione', $c->id);
    expect($campo['prima'])->toBe('Primo testo')
        ->and($campo['dopo'])->toBe("L'acqua torna domani")
        // Il valore grezzo resta l'HTML, per il ripristino.
        ->and($campo['valore_prima'])->toBe('<p>Primo testo</p>');

    $finestra = $this->actingAs($this->admin)
        ->getJson(route('admin.registro-modifiche.ripristina.anteprima', ['riga' => $campo['riga_id'], 'campo' => 'description']))->assertOk()->json();
    expect($finestra['adesso'])->toBe("L'acqua torna domani")
        ->and($finestra['torna_a'])->toBe('Primo testo');

    $this->actingAs($this->admin)->postJson(route('admin.registro-modifiche.ripristina', $campo['riga_id']), ['campo' => 'description'])->assertOk()
        ->assertJsonPath('message', 'Rimesso: «Descrizione comunicazione» torna a «Primo testo». Il ripristino è una riga del registro, con il tuo nome.');
    expect($c->fresh()->getRawOriginal('description'))->toBe('<p>Primo testo</p>');
});

it('la segnalazione: la «Storia» dice il prima e il dopo senza tag', function () {
    $this->actingAs($this->admin);
    $s = Segnalazione::query()->create(['subject' => 'Ascensore fermo', 'description' => '<p>Bloccato al <em>secondo</em> piano.</p>',
        'priority' => 'alta', 'stato' => 'aperta', 'condominio_id' => $this->condominio->id, 'created_by' => $this->admin->id,
        'is_published' => true, 'is_approved' => true, 'can_comment' => false, 'is_featured' => false]);
    $s->update(['description' => '<p>L&#039;ascensore è ripartito &amp; funziona.</p>']);

    $campo = dfsCampo('segnalazione', $s->id);
    expect($campo['prima'])->toBe('Bloccato al secondo piano.')
        ->and($campo['dopo'])->toBe("L'ascensore è ripartito & funziona.")
        ->and($campo['valore_prima'])->toBe('<p>Bloccato al <em>secondo</em> piano.</p>');
});
