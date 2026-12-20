<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Enums\Role;
use App\Models\MailLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->amministratore = User::factory()->create(['email_verified_at' => now()]);
    $this->amministratore->assignRole(Role::AMMINISTRATORE->value);

    // Record 1: inviata via smtp oggi
    $this->log1 = MailLog::create([
        'recipient' => 'alfa@studio.example',
        'subject' => 'Avviso convocazione',
        'mailer' => 'smtp',
        'status' => 'sent',
        'error_message' => null,
        'sent_at' => now()->startOfDay()->addHours(10),
    ]);

    // Record 2: non partita (log) ieri
    $this->log2 = MailLog::create([
        'recipient' => 'beta@studio.example',
        'subject' => 'Sollecito rate',
        'mailer' => 'log',
        'status' => 'logged',
        'error_message' => null,
        'sent_at' => now()->subDay()->startOfDay()->addHours(12),
    ]);

    // Record 3: fallita via smtp 2 giorni fa
    $this->log3 = MailLog::create([
        'recipient' => 'gamma@studio.example',
        'subject' => 'Rendiconto annuale',
        'mailer' => 'smtp',
        'status' => 'failed',
        'error_message' => 'Connection refused',
        'sent_at' => now()->subDays(2)->startOfDay()->addHours(14),
    ]);
});

test('i filtri di stato, mailer, data e paginazione funzionano correttamente', function () {
    // Filtro per stato: failed
    $resStatus = $this->actingAs($this->amministratore)
        ->get(route('logs.index', ['status' => 'failed']))
        ->assertOk();
    $dataStatus = collect($resStatus->viewData('page')['props']['mailLogs']['data']);
    expect($dataStatus->pluck('id'))->toContain($this->log3->id)
        ->and($dataStatus->pluck('id'))->not->toContain($this->log1->id)
        ->and($dataStatus->pluck('id'))->not->toContain($this->log2->id);

    // Filtro per mailer: log
    $resMailer = $this->actingAs($this->amministratore)
        ->get(route('logs.index', ['mailer' => 'log']))
        ->assertOk();
    $dataMailer = collect($resMailer->viewData('page')['props']['mailLogs']['data']);
    expect($dataMailer->pluck('id'))->toContain($this->log2->id)
        ->and($dataMailer->pluck('id'))->not->toContain($this->log1->id);

    // Filtro per data: solo oggi
    $resDate = $this->actingAs($this->amministratore)
        ->get(route('logs.index', ['date_from' => now()->toDateString(), 'date_to' => now()->toDateString()]))
        ->assertOk();
    $dataDate = collect($resDate->viewData('page')['props']['mailLogs']['data']);
    expect($dataDate->pluck('id'))->toContain($this->log1->id)
        ->and($dataDate->pluck('id'))->not->toContain($this->log2->id)
        ->and($dataDate->pluck('id'))->not->toContain($this->log3->id);

    // Filtro per paginazione (per_page)
    $resPerPage = $this->actingAs($this->amministratore)
        ->get(route('logs.index', ['per_page' => 25]))
        ->assertOk();
    expect($resPerPage->viewData('page')['props']['mailLogs']['per_page'])->toBe(25);
});

test('«Dal» e «Al» contano i giorni di Roma, gli stessi che la riga mostra: un\'email delle 00:30 è di quel giorno (Coda 1035)', function () {
    $this->log1->update(['sent_at' => '2026-06-30 21:59:59']);   // a Roma il 30 giugno, un secondo prima di mezzanotte
    $this->log2->update(['sent_at' => '2026-06-30 22:30:00']);   // a Roma le 00:30 del primo luglio
    $this->log3->update(['sent_at' => '2026-07-31 22:00:00']);   // a Roma la mezzanotte del primo agosto
    $ids = fn (array $date) => collect($this->actingAs($this->amministratore)->get(route('logs.index', $date))->assertOk()
        ->viewData('page')['props']['mailLogs']['data'])->pluck('id')->sort()->values()->all();

    expect($ids(['date_from' => '2026-07-01', 'date_to' => '2026-07-31']))->toBe([$this->log2->id])
        ->and($ids(['date_from' => '2026-07-01']))->toBe([$this->log2->id, $this->log3->id])
        ->and($ids(['date_to' => '2026-06-30']))->toBe([$this->log1->id]);
});
