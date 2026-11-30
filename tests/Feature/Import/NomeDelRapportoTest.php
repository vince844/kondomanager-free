<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Il nome del file del rapporto di importazione (Coda 153 (b)): era sempre «rapporto-importazione.pdf», uguale per ogni importazione e per ogni
 * condominio. Ora porta il condominio (o «lotto» se non c'è), il giorno dell'importazione nel fuso dell'amministratore e i primi otto caratteri
 * del riferimento del lotto.
 */

use App\Models\Condominio;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function nomeRapportoUtente(): User
{
    foreach (['Crea condomini', 'Accesso pannello amministratore', 'Importa dati'] as $nome) {
        Spatie\Permission\Models\Permission::firstOrCreate(['name' => $nome, 'guard_name' => 'web']);
    }
    $u = User::factory()->create();
    $u->givePermissionTo(['Crea condomini', 'Importa dati']);
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $u;
}

function nomeRapportoLotto(?Condominio $condominio, string $uuid, ?string $completatoUtc): ImportBatch
{
    return ImportBatch::forceCreate([
        'uuid' => $uuid, 'sorgente' => 'danea', 'stato' => ImportBatch::STATO_COMPLETATO, 'condominio_id' => $condominio?->id,
        'completato_at' => $completatoUtc, 'created_at' => '2026-03-01 09:00:00',
        'rapporto' => ['livelli' => [], 'saldi' => null, 'generato_il' => '2026-03-01T09:00:00+00:00'],
    ]);
}

it('due importazioni hanno due nomi diversi: il condominio, il giorno di Roma e il riferimento del lotto', function () {
    $utente = nomeRapportoUtente();
    $rose = Condominio::factory()->create(['nome' => 'Condominio Le Rose']);
    $verdi = Condominio::factory()->create(['nome' => 'Via Verdi 12']);
    // Alle 23:30 UTC del 15/12 a Roma è già il 16/12.
    $a = nomeRapportoLotto($rose, 'aaaaaaaa-1111-4111-8111-111111111111', '2026-12-15 23:30:00');
    $b = nomeRapportoLotto($verdi, 'bbbbbbbb-2222-4222-8222-222222222222', '2026-03-02 10:00:00');

    $this->actingAs($utente)->get(route('import.rapporto', $a->uuid))->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="rapporto-importazione-condominio-le-rose-2026-12-16-aaaaaaaa.pdf"');
    $this->actingAs($utente)->get(route('import.rapporto', $b->uuid))->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="rapporto-importazione-via-verdi-12-2026-03-02-bbbbbbbb.pdf"');
});

it('senza un condominio e senza la data di conclusione, il nome ha «lotto» e il giorno in cui l\'importazione è nata', function () {
    $utente = nomeRapportoUtente();
    $lotto = nomeRapportoLotto(null, 'cccccccc-3333-4333-8333-333333333333', null);

    $this->actingAs($utente)->get(route('import.rapporto', $lotto->uuid))->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="rapporto-importazione-lotto-2026-03-01-cccccccc.pdf"');
});
