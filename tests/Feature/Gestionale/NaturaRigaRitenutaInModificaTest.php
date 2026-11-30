<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La modifica di una fattura tiene la natura delle righe della ritenuta.
 *
 * La parcella di un professionista: la prestazione (natura «imponibile») e il contributo della cassa professionale (natura «cassa_professionale», fuori
 * dalla base). Il servizio ricrea le righe da zero con la natura che riceve: la pagina di modifica non la mandava, e ogni salvataggio la azzerava. Con le
 * righe come le manda ora la pagina, la natura resta; senza la chiave (un client vecchio) diventa vuota come prima.
 *
 * Cosa resta scoperto: la pagina (`FatturaRegisterEditNaturaRiga.test.ts`); la Certificazione Unica, che un giorno la leggerà.
 */

use App\Services\Gestionale\FatturaPassivaService;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/GestionaleTestHelpers.php';

it('modificando la parcella, la natura delle due righe resta quella salvata', function () {
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    $user = \App\Models\User::factory()->create();
    $user->givePermissionTo('Accesso pannello amministratore');
    $this->actingAs($user);

    [$condominio, $esercizio, $gestione, $fornitore, $capitolo] = setupContabile();
    $righe = [
        ['descrizione' => 'Prestazione', 'importo_imponibile' => 1000, 'aliquota_iva' => 22, 'conto_id' => $capitolo->id, 'is_sopravvenienza' => false, 'natura_riga_ritenuta' => 'imponibile'],
        ['descrizione' => 'Contributo cassa 4 %', 'importo_imponibile' => 40, 'aliquota_iva' => 22, 'conto_id' => $capitolo->id, 'is_sopravvenienza' => false,
            'concorre_base_ritenuta' => false, 'natura_riga_ritenuta' => 'cassa_professionale'],
    ];
    $fattura = (new FatturaPassivaService())->registraFattura(datiBase([$condominio, $esercizio, $gestione, $fornitore], ['righe' => $righe]), $condominio->id);

    $this->put(route('admin.gestionale.fatture.update', ['condominio' => $condominio->id, 'fattura' => $fattura->id]), [
        'gestione_id' => $gestione->id, 'numero_documento' => $fattura->numero_documento, 'data_documento' => now()->format('Y-m-d'),
        'data_scadenza' => now()->addDays(45)->format('Y-m-d'), 'modalita_pagamento' => 'bonifico', 'applica_ritenuta' => '',
        'righe' => array_map(fn (array $r) => array_diff_key($r, ['is_sopravvenienza' => true]), $righe),
    ])->assertSessionHasNoErrors();

    expect(DB::table('righe_fattura')->where('fattura_passiva_id', $fattura->id)->orderBy('id')->pluck('natura_riga_ritenuta')->all())
        ->toBe(['imponibile', 'cassa_professionale']);
});
