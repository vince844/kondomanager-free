<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La casella PEC con la password salvata che non si legge più, perché la chiave dell'installazione è cambiata (Coda 881): non è «Da impostare», è «Da
 * riscrivere», con la stessa frase della posta. Una casella senza password, invece, resta «Da impostare».
 */

use App\Enums\Role;
use App\Models\User;
use App\Settings\PecSettings;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Crypt;

beforeEach(function () {
    ContestoDelRegistro::azzera();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->chi = User::factory()->create(['email_verified_at' => now()]);
    $this->chi->assignRole(Role::AMMINISTRATORE->value);
});

function pecSalvataCon(?string $password): void
{
    $pec = app(PecSettings::class);
    $pec->indirizzo = 'studio@pec.example.it';
    $pec->server = 'smtps.pec.example.it';
    $pec->porta = 465;
    $pec->cifratura = 'ssl';
    $pec->utente = 'studio@pec.example.it';
    $pec->password = $password;
    $pec->save();
}

function casellaPecDellaPagina($test): array
{
    return $test->actingAs($test->chi)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('impostazioni.mail'))->assertOk()->viewData('page')['props']['caselle']['pec'];
}

test('la password cifrata con un\'altra chiave: «Da riscrivere», e la frase lo dice', function () {
    pecSalvataCon('eyJpdiI6ImNoaWF2ZS1kaS1wcmltYSJ9');

    $pec = casellaPecDellaPagina($this);

    expect($pec['password_illeggibile'])->toBeTrue()
        ->and($pec['password_impostata'])->toBeFalse()
        ->and($pec['parola'])->toBe('Da riscrivere')
        ->and($pec['card'])->toBe(['valore' => 'Da riscrivere', 'sotto' => 'la password va scritta di nuovo'])
        ->and($pec['adesso'])->toBe('Adesso: la password salvata non si legge più, perché la chiave di questa installazione è cambiata. Scrivila di nuovo e salva.')
        ->and($pec['riga'])->toBe('studio@pec.example.it · smtps.pec.example.it, porta 465, SSL');
});

test('la password che si legge, o che non c\'è, resta com\'era', function () {
    pecSalvataCon(Crypt::encryptString('segreto-pec'));
    $letta = casellaPecDellaPagina($this);

    pecSalvataCon(null);
    $vuota = casellaPecDellaPagina($this);

    expect($letta['password_illeggibile'])->toBeFalse()->and($letta['parola'])->toBe('Da provare')
        ->and($vuota['password_illeggibile'])->toBeFalse()->and($vuota['parola'])->toBe('Da impostare');
});
