<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le card e il menu «Filtri» dell'elenco dei fornitori (decisione 926).
 *
 * Verifica, sul server:
 * - i quattro numeri delle card e il filtro di ognuna («Da pagare» senza le note di credito, «Senza IBAN» che guarda
 *   anche il conto corrente ordinario come `FornitoreResource`, «Con ritenuta»);
 * - le voci del menu «Filtri»: in OR dentro il gruppo, in AND fra i gruppi, e il numero accanto a ognuna;
 * - «Tutti i condomini»: i fornitori con fatture nei condomini scelti, e il numero per condominio;
 * - sulla card: tutte le fatture (con una non si elimina) e quelle da pagare;
 * - i numeri non cambiano cambiando card o filtri, e i filtri restano insieme alla ricerca e alla categoria;
 * - una voce sconosciuta è rifiutata.
 */

use App\Models\CategoriaFornitore;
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

    $this->user = User::factory()->create();
    $this->user->givePermissionTo('Accesso pannello amministratore', 'Visualizza anagrafiche');
    $this->actingAs($this->user);

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->platani = Condominio::factory()->create(['nome' => 'Platani']);
    $esercizio = fn (Condominio $c) => DB::table('esercizi')->insertGetId([
        'condominio_id' => $c->id, 'nome' => '2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->esercizi = [$this->aurora->id => $esercizio($this->aurora), $this->platani->id => $esercizio($this->platani)];
    $this->idraulico = CategoriaFornitore::create(['name' => 'Idraulico']);

    $this->fornitore = fn (string $nome, array $dati = []) => Fornitore::create(array_merge([
        'ragione_sociale' => $nome,
        'stato' => 'attivo',
        'giorni_scadenza' => 30,
        'modalita_pagamento_default' => 'bonifico',
        'soggetto_ritenuta' => false,
        'perc_imponibile_ritenuta' => 100,
    ], $dati));

    $this->fattura = function (Fornitore $f, Condominio $c, array $dati = []): void {
        DB::table('fatture_passive')->insert(array_merge([
            'condominio_id' => $c->id,
            'fornitore_id' => $f->id,
            'esercizio_id' => $this->esercizi[$c->id],
            'tipo_documento' => 'fattura',
            'numero_documento' => 'FT-'.uniqid(),
            'data_documento' => '2026-11-01',
            'data_scadenza' => '2026-12-31',
            'importo_imponibile' => 10000,
            'importo_iva' => 0,
            'totale_documento' => 10000,
            'netto_a_pagare' => 10000,
            'stato_pagamento' => 'aperta',
            'stato_approvazione' => 'approvata',
            'created_at' => now(), 'updated_at' => now(),
        ], $dati));
    };

    // Alfa: due fatture da pagare ad Aurora, una scaduta; ritenuta; categoria; email; P.IVA; IBAN sulla colonna.
    $this->alfa = ($this->fornitore)('Alfa Impianti', [
        'soggetto_ritenuta' => true, 'categoria_id' => $this->idraulico->id, 'email' => 'alfa@esempio.it',
        'partita_iva' => '01234567890', 'iban_principale' => 'IT60X0542811101000000123456',
    ]);
    ($this->fattura)($this->alfa, $this->aurora, ['data_scadenza' => '2026-11-15']);
    ($this->fattura)($this->alfa, $this->aurora, ['stato_pagamento' => 'parziale']);
    ($this->fattura)($this->alfa, $this->aurora, ['stato_pagamento' => 'pagata']);

    // Beta: solo una nota di credito aperta a Platani (netto negativo): non è da pagare. IBAN dal conto ordinario.
    $this->beta = ($this->fornitore)('Beta Energia', ['codice_fiscale' => 'BTANRG80A01H501U', 'telefono' => '0612345']);
    ($this->fattura)($this->beta, $this->platani, ['tipo_documento' => 'nota_credito', 'netto_a_pagare' => -5000, 'totale_documento' => -5000]);
    DB::table('conti_correnti')->insert([
        'contable_type' => (new Fornitore)->getMorphClass(), 'contable_id' => $this->beta->id,
        'iban' => 'IT02A0301503200000003517230', 'tipo' => 'ordinario', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Gamma: nessuna fattura, niente di niente, forfetario, cessato.
    $this->gamma = ($this->fornitore)('Gamma Pulizie', ['regime_forfetario' => true, 'stato' => 'cessato']);

    // Delta: non residente, sospeso, una fattura pagata a Platani; un conto ordinario senza IBAN non basta.
    $this->delta = ($this->fornitore)('Delta Servizi', ['residente_fiscale' => false, 'stato' => 'sospeso', 'pec' => 'delta@pec.it']);
    ($this->fattura)($this->delta, $this->platani, ['stato_pagamento' => 'pagata']);
    DB::table('conti_correnti')->insert([
        'contable_type' => (new Fornitore)->getMorphClass(), 'contable_id' => $this->delta->id,
        'iban' => null, 'tipo' => 'ordinario', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->elenco = function (array $parametri = []): array {
        $props = null;
        $this->get(route('admin.fornitori.index', $parametri))
            ->assertOk()
            ->assertInertia(function ($pagina) use (&$props) {
                $props = $pagina->toArray()['props'];
            });

        return $props;
    };
    $this->nomi = fn (array $props) => collect($props['fornitori'])->pluck('ragione_sociale')->sort()->values()->all();
});

it('conta le quattro card su tutti i fornitori', function () {
    expect(($this->elenco)()['conteggi_card'])->toBe([
        'tutti' => 4,
        'da_pagare' => 1,
        'senza_iban' => 2,
        'con_ritenuta' => 1,
    ]);
});

it('ogni card filtra l\'elenco, e i numeri non cambiano cambiando card', function () {
    $daPagare = ($this->elenco)(['card' => 'da_pagare']);
    expect(($this->nomi)($daPagare))->toBe(['Alfa Impianti']);
    expect($daPagare['conteggi_card']['tutti'])->toBe(4);

    // Beta ha l'IBAN sul conto ordinario; Delta ha un conto senza IBAN, che non basta.
    expect(($this->nomi)(($this->elenco)(['card' => 'senza_iban'])))->toBe(['Delta Servizi', 'Gamma Pulizie']);
    expect(($this->nomi)(($this->elenco)(['card' => 'con_ritenuta'])))->toBe(['Alfa Impianti']);
});

it('una nota di credito aperta non fa «Da pagare»', function () {
    expect(($this->nomi)(($this->elenco)(['card' => 'da_pagare'])))->not->toContain('Beta Energia');
});

it('sulla card ci sono tutte le fatture e quelle da pagare', function () {
    $righe = collect(($this->elenco)()['fornitori'])->keyBy('ragione_sociale');

    expect($righe['Alfa Impianti']['fatture_count'])->toBe(3);
    expect($righe['Alfa Impianti']['fatture_da_pagare'])->toBe(2);
    expect($righe['Beta Energia']['fatture_count'])->toBe(1);
    expect($righe['Beta Energia']['fatture_da_pagare'])->toBe(0);
    expect($righe['Gamma Pulizie']['fatture_count'])->toBe(0);
});

it('conta ogni voce del menu «Filtri»', function () {
    expect(($this->elenco)()['conteggi_filtri'])->toBe([
        'senza_categoria' => 3,
        'senza_contatti' => 1,
        'senza_piva_cf' => 2,
        'scadute' => 1,
        'senza_fatture' => 1,
        'forfetari' => 1,
        'non_residenti' => 1,
        'stato_attivo' => 2,
        'stato_sospeso' => 1,
        'stato_cessato' => 1,
    ]);
});

it('dentro un gruppo le voci si sommano, fra gruppi valgono insieme', function () {
    // Stato: sospesi o cessati.
    expect(($this->nomi)(($this->elenco)(['filtri' => ['stato_sospeso', 'stato_cessato']])))->toBe(['Delta Servizi', 'Gamma Pulizie']);

    // Da sistemare (senza P.IVA né CF) e Stato (cessati) insieme: solo Gamma.
    expect(($this->nomi)(($this->elenco)(['filtri' => ['senza_piva_cf', 'stato_cessato']])))->toBe(['Gamma Pulizie']);

    // Fatture: scadute o nessuna fattura.
    expect(($this->nomi)(($this->elenco)(['filtri' => ['scadute', 'senza_fatture']])))->toBe(['Alfa Impianti', 'Gamma Pulizie']);
});

it('ogni voce filtra secondo la sua regola', function () {
    $voci = [
        'senza_categoria' => ['Beta Energia', 'Delta Servizi', 'Gamma Pulizie'],
        'senza_contatti' => ['Gamma Pulizie'],
        'senza_piva_cf' => ['Delta Servizi', 'Gamma Pulizie'],
        'scadute' => ['Alfa Impianti'],
        'senza_fatture' => ['Gamma Pulizie'],
        'forfetari' => ['Gamma Pulizie'],
        'non_residenti' => ['Delta Servizi'],
        'stato_attivo' => ['Alfa Impianti', 'Beta Energia'],
    ];

    foreach ($voci as $voce => $attesi) {
        expect(($this->nomi)(($this->elenco)(['filtri' => [$voce]])))->toBe($attesi, $voce);
    }
});

it('«Tutti i condomini» tiene i fornitori con fatture nei condomini scelti, e conta per condominio', function () {
    expect(($this->nomi)(($this->elenco)(['condominio_id' => [$this->platani->id]])))->toBe(['Beta Energia', 'Delta Servizi']);
    expect(($this->nomi)(($this->elenco)(['condominio_id' => [$this->aurora->id, $this->platani->id]])))
        ->toBe(['Alfa Impianti', 'Beta Energia', 'Delta Servizi']);

    expect(($this->elenco)()['fornitori_per_condominio'])->toBe([
        $this->aurora->id => 1,
        $this->platani->id => 2,
    ]);
});

it('card, filtri e condomini restano insieme alla ricerca e alla categoria, e tornano alla pagina', function () {
    $props = ($this->elenco)([
        'card' => 'con_ritenuta',
        'filtri' => ['scadute'],
        'condominio_id' => [$this->aurora->id],
        'categoria_id' => [$this->idraulico->id],
        'ragione_sociale' => 'alfa',
    ]);

    expect(($this->nomi)($props))->toBe(['Alfa Impianti']);
    expect($props['filters']['card'])->toBe('con_ritenuta');
    expect($props['filters']['filtri'])->toBe(['scadute']);
    expect($props['filters']['condominio_id'])->toBe([(string) $this->aurora->id]);
    expect($props['conteggi_card']['tutti'])->toBe(4);
});

it('una card o una voce sconosciuta è rifiutata', function () {
    $this->get(route('admin.fornitori.index', ['card' => 'tutto_gratis']))->assertSessionHasErrors('card');
    $this->get(route('admin.fornitori.index', ['filtri' => ['inventata']]))->assertSessionHasErrors('filtri.0');
});

it('sulla card del fornitore c\'è il ruolo del referente', function () {
    $persona = \App\Models\Anagrafica::forceCreate(['nome' => 'Giuseppe Rossi', 'indirizzo' => 'Via Roma 1']);
    $this->alfa->referenti()->attach($persona->id, ['ruolo' => 'titolare', 'referente_principale' => true]);

    $alfa = collect(($this->elenco)()['fornitori'])->firstWhere('ragione_sociale', 'Alfa Impianti');

    expect($alfa['referenti_ruoli'])->toBe([['id' => $persona->id, 'ruolo' => 'Titolare']]);
});
