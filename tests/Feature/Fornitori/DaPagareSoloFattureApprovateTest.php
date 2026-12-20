<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La card «Da pagare» dell'elenco dei fornitori conta le fatture con la base della distinta e del «Pagare»
 * (`FatturaPassiva::scopePagabili`, decisione 1108 (8)): approvate, aperte o pagate in parte, con il netto positivo. Una
 * fattura ancora da approvare, contestata o con lo sforo da motivare non si paga ancora, quindi non conta.
 *
 * Il numero della card, l'elenco filtrato e la scritta «N fatture da pagare» sulla card del fornitore si tengono.
 *
 * Cosa NON copre: le altre card e i filtri (`CardElencoFornitoriTest.php`).
 */

use App\Models\Condominio;
use App\Models\Fornitore;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'Visualizza anagrafiche', 'guard_name' => 'web']);
    $this->withoutVite();
    $this->travelTo('2026-12-03 10:00:00');

    $utente = User::factory()->create();
    $utente->givePermissionTo('Accesso pannello amministratore', 'Visualizza anagrafiche');
    $this->actingAs($utente);

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->esercizio = DB::table('esercizi')->insertGetId([
        'condominio_id' => $this->aurora->id, 'nome' => '2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->fornitore = fn (string $nome) => Fornitore::create([
        'ragione_sociale' => $nome, 'stato' => 'attivo', 'giorni_scadenza' => 30, 'modalita_pagamento_default' => 'bonifico',
        'soggetto_ritenuta' => false, 'perc_imponibile_ritenuta' => 100,
    ]);
    $this->fattura = fn (Fornitore $f, array $dati = []) => DB::table('fatture_passive')->insert(array_merge([
        'condominio_id' => $this->aurora->id, 'fornitore_id' => $f->id, 'esercizio_id' => $this->esercizio,
        'tipo_documento' => 'fattura', 'numero_documento' => 'FT-' . uniqid(), 'data_documento' => '2026-11-01', 'data_scadenza' => '2026-12-31',
        'importo_imponibile' => 10000, 'importo_iva' => 0, 'totale_documento' => 10000, 'netto_a_pagare' => 10000,
        'stato_pagamento' => 'aperta', 'stato_approvazione' => 'approvata', 'created_at' => now(), 'updated_at' => now(),
    ], $dati));

    // Alfa: una approvata da pagare e una da approvare. Beta: solo fatture non ancora approvate, contestate o con lo
    // sforo da motivare. Gamma: una approvata pagata in parte.
    $this->alfa = ($this->fornitore)('Alfa Impianti');
    ($this->fattura)($this->alfa);
    ($this->fattura)($this->alfa, ['stato_approvazione' => 'da_approvare']);
    $this->beta = ($this->fornitore)('Beta Energia');
    ($this->fattura)($this->beta, ['stato_approvazione' => 'da_approvare']);
    ($this->fattura)($this->beta, ['stato_approvazione' => 'contestata']);
    ($this->fattura)($this->beta, ['stato_approvazione' => 'sforo_motivato']);
    $this->gamma = ($this->fornitore)('Gamma Pulizie');
    ($this->fattura)($this->gamma, ['stato_pagamento' => 'parziale']);

    $this->elenco = function (array $parametri = []): array {
        $props = null;
        $this->get(route('admin.fornitori.index', $parametri))->assertOk()
            ->assertInertia(function ($pagina) use (&$props) {
                $props = $pagina->toArray()['props'];
            });

        return $props;
    };
});

it('una fattura non ancora approvata non fa «Da pagare»: né il numero della card né l\'elenco', function () {
    $daPagare = ($this->elenco)(['card' => 'da_pagare']);

    expect(collect($daPagare['fornitori'])->pluck('ragione_sociale')->sort()->values()->all())->toBe(['Alfa Impianti', 'Gamma Pulizie'])
        ->and($daPagare['conteggi_card']['da_pagare'])->toBe(2);
});

it('il numero della card è quello dell\'elenco filtrato', function () {
    $daPagare = ($this->elenco)(['card' => 'da_pagare']);

    expect($daPagare['conteggi_card']['da_pagare'])->toBe(count($daPagare['fornitori']));
});

it('sulla card del fornitore «da pagare» conta solo le approvate; il totale le conta tutte', function () {
    $righe = collect(($this->elenco)()['fornitori'])->keyBy('ragione_sociale');

    expect($righe['Alfa Impianti']['fatture_count'])->toBe(2)
        ->and($righe['Alfa Impianti']['fatture_da_pagare'])->toBe(1)
        ->and($righe['Beta Energia']['fatture_count'])->toBe(3)
        ->and($righe['Beta Energia']['fatture_da_pagare'])->toBe(0)
        ->and($righe['Gamma Pulizie']['fatture_da_pagare'])->toBe(1);
});

it('«Scadute» del menu «Filtri» segue la stessa base: una fattura scaduta ma da approvare non conta', function () {
    ($this->fattura)($this->beta, ['stato_approvazione' => 'da_approvare', 'data_scadenza' => '2026-11-15']);

    $scadute = ($this->elenco)(['filtri' => ['scadute']]);

    expect(collect($scadute['fornitori'])->pluck('ragione_sociale')->all())->toBe([])
        ->and($scadute['conteggi_filtri']['scadute'])->toBe(0);
});
