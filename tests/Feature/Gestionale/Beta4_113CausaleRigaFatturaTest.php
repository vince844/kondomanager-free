<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Services\Gestionale\FatturaPassivaService;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    app()[Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

    $permesso = Spatie\Permission\Models\Permission::firstOrCreate(
        ['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']
    );
    $ruolo = Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $ruolo->givePermissionTo($permesso);

    $this->user = App\Models\User::factory()->create();
    $this->user->assignRole($ruolo);
});

require_once __DIR__.'/FatturaLifecycleTest.php';

/**
 * La causale di una riga di fattura fino a 1000 caratteri (1.13.0-beta.4, Coda 1093, decisione 1414).
 *
 * Il difetto: `righe_fattura.descrizione` era da 255 caratteri e né il campo né la convalida ponevano un limite. Su MySQL in modo `strict` una causale più
 * lunga faceva fallire il salvataggio con «Data too long for column 'descrizione'» (provato il 14/12/2026 sul cantiere, 300 caratteri), un errore del
 * database e non un messaggio. La strada più probabile era l'XML: `<Descrizione>` di `DettaglioLinee` ammette fino a 1000 caratteri.
 *
 * La correzione: la colonna a 1000, e con lei `righe_riparto.riga_descrizione`, dove il piano rate copia la spesa di una sola unità
 * (migrazione `2026_12_14_200000_allunga_la_causale_delle_righe_di_fattura`); oltre i 1000, la convalida lo dice. Nello stesso giro la causale della
 * registrazione, «Ft. {numero} - {ragione sociale}», che con un numero da 50 e una ragione sociale da 255 passava i 255 di `scritture_contabili.causale`.
 *
 * Che cosa non copre: la lunghezza delle colonne su MySQL (la suite gira su SQLite, che la lunghezza non la controlla). L'ho provata sul MySQL del
 * cantiere: 1000 caratteri accentati entrano, 1001 il database li rifiuta, la seconda corsa della migrazione non fa niente, e il ritorno indietro rimette 255.
 * La frase sotto il campo la prova `resources/js/lib/causaleRiga.test.ts`.
 */
function corpoConCausale(array $ctx, string $numero, string $causale): array
{
    [, $esercizio, $gestione, $fornitore, $capitolo] = $ctx;

    return [
        'fornitore_id' => $fornitore->id,
        'esercizio_id' => $esercizio->id,
        'gestione_id' => $gestione->id,
        'tipo_documento' => 'fattura',
        'numero_documento' => $numero,
        'data_documento' => now()->format('Y-m-d'),
        'data_scadenza' => now()->addDays(15)->format('Y-m-d'),
        'modalita_pagamento' => 'bonifico',
        'applica_ritenuta' => false,
        'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => null],
        'righe' => [
            ['descrizione' => $causale, 'importo_imponibile' => 100, 'aliquota_iva' => 22,
                'conto_id' => $capitolo->id, 'is_sopravvenienza' => false],
        ],
    ];
}

it('una causale di riga da 1001 caratteri è rifiutata con una frase, nella registrazione e nella modifica; da 1000 passa', function () {
    $ctx = setupEcosistemaLifecycle();
    [$condominio] = $ctx;
    $frase = 'La causale della riga può avere al massimo 1.000 caratteri.';

    $this->actingAs($this->user)
        ->post(route('admin.gestionale.fatture.store', $condominio), corpoConCausale($ctx, 'FT-1093-1', str_repeat('è', 1001)))
        ->assertSessionHasErrors(['righe.0.descrizione' => $frase]);

    $this->actingAs($this->user)
        ->post(route('admin.gestionale.fatture.store', $condominio), corpoConCausale($ctx, 'FT-1093-2', str_repeat('è', 1000)))
        ->assertSessionDoesntHaveErrors(['righe.0.descrizione']);

    $fattura = (new FatturaPassivaService())->registraFattura(corpoConCausale($ctx, 'FT-1093-3', 'Sostituzione pompa'), $condominio->id);
    $modifica = corpoConCausale($ctx, 'FT-1093-3', str_repeat('x', 1001));
    unset($modifica['fornitore_id'], $modifica['esercizio_id'], $modifica['tipo_documento'], $modifica['applica_ritenuta']);

    $this->actingAs($this->user)
        ->put(route('admin.gestionale.fatture.update', [$condominio->id, $fattura->id]), $modifica)
        ->assertSessionHasErrors(['righe.0.descrizione' => $frase]);
});

it('la causale di una riga da 1000 caratteri arriva intera nella riga della fattura', function () {
    $ctx = setupEcosistemaLifecycle();
    [$condominio] = $ctx;
    $causale = str_repeat('Fornitura gas metano periodo novembre e dicembre, ', 20);
    expect(mb_strlen($causale))->toBe(1000);

    $fattura = (new FatturaPassivaService())->registraFattura(corpoConCausale($ctx, 'FT-1093-4', $causale), $condominio->id);

    expect(DB::table('righe_fattura')->where('fattura_passiva_id', $fattura->id)->value('descrizione'))->toBe($causale);
});

it('la causale della registrazione resta nei 255 caratteri con un numero da 50 e una ragione sociale da 255; si accorcia la ragione sociale', function () {
    $ctx = setupEcosistemaLifecycle();
    [$condominio, , , $fornitore] = $ctx;
    $fornitore->update(['ragione_sociale' => str_repeat('Idraulica Rossi e figli ', 10) . 'S.r.l.']);
    $numero = str_repeat('7', 50);

    $fattura = (new FatturaPassivaService())->registraFattura(corpoConCausale($ctx, $numero, 'Sostituzione pompa'), $condominio->id);
    $causale = (string) $fattura->scritture()->first()->causale;

    expect(mb_strlen($causale))->toBe(255)
        ->and($causale)->toStartWith("Ft. {$numero} - Idraulica Rossi e figli");

    // Corta, la causale è quella di prima, carattere per carattere.
    expect(FatturaPassivaService::causaleDellaFattura('Ft. 12 - ', 'Idraulica Rossi', ' [modifica]'))->toBe('Ft. 12 - Idraulica Rossi [modifica]')
        ->and(FatturaPassivaService::causaleDellaFattura('[PREGRESSO] Ft. 12 - ', 'Idraulica Rossi'))->toBe('[PREGRESSO] Ft. 12 - Idraulica Rossi');

    // Lunga, l'inizio e la fine restano interi.
    $modifica = FatturaPassivaService::causaleDellaFattura("Ft. {$numero} - ", str_repeat('è', 255), ' [modifica]');
    expect(mb_strlen($modifica))->toBe(255)
        ->and($modifica)->toStartWith("Ft. {$numero} - è")
        ->and($modifica)->toEndWith('è [modifica]');
});

it('lo storno di una fattura con una riga da 1000 caratteri non passa i 1000: la riga della nota di credito perde la fine', function () {
    // Il rilievo dello scettico: lo storno non passa dalla convalida e mette «[STORNO] » davanti, 9 caratteri; senza il taglio la riga ne avrebbe 1009.
    $ctx = setupEcosistemaLifecycle();
    [$condominio] = $ctx;
    $causale = str_repeat('Fornitura gas metano periodo novembre e dicembre, ', 20);

    $fattura = (new FatturaPassivaService())->registraFattura(corpoConCausale($ctx, 'FT-1093-5', $causale), $condominio->id);
    $this->actingAs($this->user)
        ->post(route('admin.gestionale.fatture.storno', [$condominio->id, $fattura->id]))
        ->assertSessionHasNoErrors();

    $nota = App\Models\Gestionale\FatturaPassiva::where('condominio_id', $condominio->id)->where('tipo_documento', 'nota_credito')->latest('id')->first();
    $riga = (string) DB::table('righe_fattura')->where('fattura_passiva_id', $nota->id)->value('descrizione');

    expect(mb_strlen($riga))->toBe(1000)
        ->and($riga)->toBe(mb_substr('[STORNO] ' . $causale, 0, 1000));
});

it('la modifica di una fattura scrive «… [modifica]» nei 255 caratteri, con un numero da 50 e una ragione sociale lunga', function () {
    $ctx = setupEcosistemaLifecycle();
    [$condominio, , , $fornitore] = $ctx;
    $numero = str_repeat('7', 50);
    $fattura = (new FatturaPassivaService())->registraFattura(corpoConCausale($ctx, $numero, 'Sostituzione pompa'), $condominio->id);
    $fornitore->update(['ragione_sociale' => str_repeat('Idraulica Rossi e figli ', 10) . 'S.r.l.']);

    $modifica = corpoConCausale($ctx, $numero, 'Sostituzione pompa e valvola');
    $modifica['righe'][0]['importo_imponibile'] = 120;
    unset($modifica['fornitore_id'], $modifica['esercizio_id'], $modifica['tipo_documento'], $modifica['applica_ritenuta']);
    $this->actingAs($this->user)
        ->put(route('admin.gestionale.fatture.update', [$condominio->id, $fattura->id]), $modifica)
        ->assertSessionHasNoErrors();

    $causale = (string) DB::table('scritture_contabili')->where('causale', 'like', '% [modifica]')->latest('id')->value('causale');
    expect(mb_strlen($causale))->toBe(255)
        ->and($causale)->toStartWith("Ft. {$numero} - Idraulica Rossi e figli")
        ->and($causale)->toEndWith(' [modifica]');
});

it('la causale proposta per la spesa di una sola unità resta nei 245 caratteri che «Addebito: » porta a 255, con una riga da 1000', function () {
    // Il secondo rilievo dello scettico: la proposta ripeteva la riga intera, e la registrazione la scrive dopo «Addebito: » in 255 caratteri.
    $proposta = new ReflectionMethod(App\Http\Controllers\Gestionale\Movimenti\AddebitiController::class, 'causaleDellaQuota');
    $lunga = $proposta->invoke(null, ['motivo' => 'ad_personam_senza_titolare', 'riga_descrizione' => str_repeat('Riparazione citofono, ', 46)], 'U3');
    $corta = $proposta->invoke(null, ['motivo' => 'ad_personam_senza_titolare', 'riga_descrizione' => 'Riparazione citofono'], 'U3');

    expect(mb_strlen($lunga))->toBe(245)
        ->and($lunga)->toStartWith('Spesa di una sola unità: Riparazione citofono, ')
        ->and($lunga)->toEndWith('…, U3')
        ->and($corta)->toBe('Spesa di una sola unità: Riparazione citofono, U3');
});
