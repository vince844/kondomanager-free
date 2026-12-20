<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le 4 card dell'elenco condomini (decisione 923): «Tutti», «Esercizio da chiudere», «Senza unità», «Senza codice fiscale».
 *
 * Verifica:
 * - per ogni card, il conteggio restituito dal server (`conteggi_card`) e l'elenco filtrato (`filtro=...`);
 * - «Esercizio da chiudere»: la regola di «Apri gli esercizi» (`AperturaInBlocco::quanti`): l'esercizio in corso più recente del condominio ha la
 *   `data_fine` strettamente prima di oggi, nel giorno dell'amministratore (non terminati né approvati, non con `data_fine` oggi o futura); il numero
 *   della card e quello del pulsante sono lo stesso;
 * - i numeri non cambiano cambiando card;
 * - il filtro resta nell'indirizzo insieme a `nome`, `sort`, `direction` e `per_page`;
 * - un utente che vede meno condomini ha numeri più piccoli su tutte le card e il filtro non scavalca mai il perimetro (nemmeno con `OR`).
 */

use App\Enums\Role;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Immobile;
use App\Models\User;
use App\Services\Condomini\CardElencoCondomini;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo('2026-12-02 10:00:00');

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();

    $aggiungiUnita = function (Condominio $c, string $codice): void {
        Immobile::forceCreate([
            'condominio_id' => $c->id,
            'codice_immobile' => $codice,
            'nome' => 'Interno 1',
            'descrizione' => 'Prova',
            'interno' => '1',
        ]);
    };

    // 1. Aurora: in ordine (CF presente, 1 unità, esercizio aperto con data_fine oggi 2026-12-02 -> NON da chiudere, e uno chiuso passato)
    $this->aurora = Condominio::factory()->create([
        'nome' => 'Aurora',
        'indirizzo' => 'Via Alfa 1',
        'codice_fiscale' => '97000010151',
    ]);
    $aggiungiUnita($this->aurora, 'CEC-AUR-1');
    Esercizio::factory()->create([
        'condominio_id' => $this->aurora->id,
        'nome' => 'Esercizio 2025 approvato',
        'data_inizio' => '2025-01-01',
        'data_fine' => '2025-12-31',
        'stato' => Esercizio::APPROVATO,
    ]);
    Esercizio::factory()->create([
        'condominio_id' => $this->aurora->id,
        'nome' => 'Esercizio 2026 fino a oggi',
        'data_inizio' => '2026-01-01',
        'data_fine' => '2026-12-02',
        'stato' => Esercizio::IN_CORSO,
    ]);

    // 2. Betulle: esercizio in corso con data_fine ieri (2026-12-01) + uno di prima terminato -> conta UNA sola volta come «Esercizio da chiudere».
    //    (Con un secondo esercizio in corso che comincia dopo, il più recente sarebbe quello: lo prova l'ultimo test.)
    $this->betulle = Condominio::factory()->create([
        'nome' => 'Betulle',
        'indirizzo' => 'Via Beta 2',
        'codice_fiscale' => '97000020152',
    ]);
    $aggiungiUnita($this->betulle, 'CEC-BET-1');
    Esercizio::factory()->create([
        'condominio_id' => $this->betulle->id,
        'nome' => 'Esercizio 2025/2026',
        'data_inizio' => '2025-12-02',
        'data_fine' => '2026-12-01',
        'stato' => Esercizio::IN_CORSO,
    ]);
    Esercizio::factory()->create([
        'condominio_id' => $this->betulle->id,
        'nome' => 'Esercizio 2024/2025',
        'data_inizio' => '2024-12-02',
        'data_fine' => '2025-12-01',
        'stato' => Esercizio::TERMINATO,
    ]);

    // 3. Cedri: senza unità e senza codice fiscale (NULL), esercizio in corso che finisce più avanti
    $this->cedri = Condominio::factory()->create([
        'nome' => 'Cedri',
        'indirizzo' => 'Via Gamma 3',
        'codice_fiscale' => null,
    ]);
    Esercizio::factory()->create([
        'condominio_id' => $this->cedri->id,
        'nome' => 'Esercizio 2026',
        'data_inizio' => '2026-01-01',
        'data_fine' => '2026-12-31',
        'stato' => Esercizio::IN_CORSO,
    ]);

    // 4. Dalia: esercizio in corso con data_fine passata, senza unità e codice fiscale stringa vuota ''
    $this->dalia = Condominio::factory()->create([
        'nome' => 'Dalia',
        'indirizzo' => 'Via Delta 4',
        'codice_fiscale' => '',
    ]);
    Esercizio::factory()->create([
        'condominio_id' => $this->dalia->id,
        'nome' => 'Esercizio 2024',
        'data_inizio' => '2024-01-01',
        'data_fine' => '2024-12-31',
        'stato' => Esercizio::IN_CORSO,
    ]);

    // 5. Edera: ha unità e esercizio futuro, ma codice fiscale fatto di soli spazi
    $this->edera = Condominio::factory()->create([
        'nome' => 'Edera',
        'indirizzo' => 'Via Epsilon 5',
        'codice_fiscale' => '   ',
    ]);
    $aggiungiUnita($this->edera, 'CEC-EDE-1');
    Esercizio::factory()->create([
        'condominio_id' => $this->edera->id,
        'nome' => 'Esercizio 2026',
        'data_inizio' => '2026-01-01',
        'data_fine' => '2026-12-31',
        'stato' => Esercizio::IN_CORSO,
    ]);
});

test('per ogni card manda il numero esatto e filtra l\'elenco, senza cambiare i numeri al cambio card', function () {
    $attesi = [
        'tutti' => 5,
        'esercizio_da_chiudere' => 2, // Betulle, Dalia
        'senza_unita' => 2,           // Cedri, Dalia
        'senza_codice_fiscale' => 3,  // Cedri (null), Dalia (''), Edera ('   ')
    ];

    $tutti = $this->actingAs($this->admin)->get(route('condomini.index'))->assertOk()->viewData('page')['props'];
    expect($tutti['conteggi_card'])->toBe($attesi)
        ->and(collect($tutti['buildings'])->pluck('nome')->all())->toBe(['Aurora', 'Betulle', 'Cedri', 'Dalia', 'Edera'])
        ->and($tutti['meta']['total'])->toBe(5);

    $daChiudere = $this->actingAs($this->admin)
        ->get(route('condomini.index', ['filtro' => CardElencoCondomini::FILTRO_ESERCIZIO_DA_CHIUDERE]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($daChiudere['conteggi_card'])->toBe($attesi)
        ->and(collect($daChiudere['buildings'])->pluck('nome')->all())->toBe(['Betulle', 'Dalia'])
        ->and($daChiudere['meta']['total'])->toBe(2)
        ->and($daChiudere['filters']['filtro'])->toBe(CardElencoCondomini::FILTRO_ESERCIZIO_DA_CHIUDERE);

    $senzaUnita = $this->actingAs($this->admin)
        ->get(route('condomini.index', ['filtro' => CardElencoCondomini::FILTRO_SENZA_UNITA]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($senzaUnita['conteggi_card'])->toBe($attesi)
        ->and(collect($senzaUnita['buildings'])->pluck('nome')->all())->toBe(['Cedri', 'Dalia'])
        ->and($senzaUnita['meta']['total'])->toBe(2)
        ->and($senzaUnita['filters']['filtro'])->toBe(CardElencoCondomini::FILTRO_SENZA_UNITA);

    $senzaCf = $this->actingAs($this->admin)
        ->get(route('condomini.index', ['filtro' => CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($senzaCf['conteggi_card'])->toBe($attesi)
        ->and(collect($senzaCf['buildings'])->pluck('nome')->all())->toBe(['Cedri', 'Dalia', 'Edera'])
        ->and($senzaCf['meta']['total'])->toBe(3)
        ->and($senzaCf['filters']['filtro'])->toBe(CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE);
});

test('il filtro della card si combina con ricerca per nome, ordinamento e righe per pagina', function () {
    $props = $this->actingAs($this->admin)->get(route('condomini.index', [
        'filtro' => CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE,
        'nome' => 'a',
        'sort' => 'indirizzo',
        'direction' => 'desc',
        'per_page' => 10,
    ]))->assertOk()->viewData('page')['props'];

    // Tra Cedri (Via Gamma 3), Dalia (Via Delta 4), Edera (Via Epsilon 5), quelli con 'a' nel nome sono Dalia e Edera;
    // in ordine indirizzo desc: Via Epsilon 5 (Edera), Via Delta 4 (Dalia).
    expect(collect($props['buildings'])->pluck('nome')->all())->toBe(['Edera', 'Dalia'])
        ->and($props['filters'])->toMatchArray([
            'nome' => 'a',
            'filtro' => CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE,
        ])
        ->and($props['sort'])->toBe('indirizzo')
        ->and($props['direction'])->toBe('desc')
        ->and($props['meta']['per_page'])->toBe(10)
        ->and($props['conteggi_card'])->toBe([
            'tutti' => 5,
            'esercizio_da_chiudere' => 2,
            'senza_unita' => 2,
            'senza_codice_fiscale' => 3,
        ]);
});

test('un valore di filtro non valido viene rifiutato dalla validazione senza 500', function () {
    $this->actingAs($this->admin)
        ->get(route('condomini.index', ['filtro' => 'esercizio_scaduto']))
        ->assertSessionHasErrors('filtro');

    $this->actingAs($this->admin)
        ->get(route('condomini.index', ['filtro' => ['x']]))
        ->assertSessionHasErrors('filtro');
});

test('un utente che vede meno condomini ha numeri più piccoli e il filtro non scavalca il perimetro', function () {
    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->assignRole(Role::COLLABORATORE->value);
    $collaboratore = $collaboratore->fresh();

    $visibiliIds = [$this->aurora->id, $this->betulle->id];
    $servizio = new CardElencoCondomini();

    // 1. Verifica diretta sul servizio con base ristretta ai soli 2 condomini visibili:
    //    Aurora (in ordine) e Betulle (esercizio da chiudere, ha unità e ha CF).
    //    Dalia (esercizio da chiudere, senza unità, CF '') ed Edera (CF '   ') NON entrano nemmeno con OR su codice_fiscale.
    $baseRidotta = Condominio::query()->whereIn('condomini.id', $visibiliIds);
    expect($servizio->conteggi($baseRidotta))->toBe([
        'tutti' => 2,
        'esercizio_da_chiudere' => 1,
        'senza_unita' => 0,
        'senza_codice_fiscale' => 0,
    ]);

    expect($servizio->applicaFiltro(clone $baseRidotta, CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE)->pluck('nome')->all())
        ->toBe([]);
    expect($servizio->applicaFiltro(clone $baseRidotta, CardElencoCondomini::FILTRO_ESERCIZIO_DA_CHIUDERE)->pluck('nome')->all())
        ->toBe(['Betulle']);

    // 2. Verifica sulla risposta HTTP completa: un collaboratore con perimetro ristretto riceve numeri ed elenco più piccoli.
    $this->app->instance(CardElencoCondomini::class, new class($visibiliIds, $collaboratore->id) extends CardElencoCondomini
    {
        public function __construct(private array $ids, private int $userId) {}

        public function baseVisibile(User $user): Builder
        {
            return $user->id === $this->userId
                ? Condominio::query()->whereIn('condomini.id', $this->ids)
                : parent::baseVisibile($user);
        }
    });

    $propsAdmin = $this->actingAs($this->admin)->get(route('condomini.index'))->assertOk()->viewData('page')['props'];
    $propsCollab = $this->actingAs($collaboratore)->get(route('condomini.index'))->assertOk()->viewData('page')['props'];

    expect($propsAdmin['conteggi_card'])->toBe([
        'tutti' => 5,
        'esercizio_da_chiudere' => 2,
        'senza_unita' => 2,
        'senza_codice_fiscale' => 3,
    ]);
    expect($propsCollab['conteggi_card'])->toBe([
        'tutti' => 2,
        'esercizio_da_chiudere' => 1,
        'senza_unita' => 0,
        'senza_codice_fiscale' => 0,
    ]);
    expect(collect($propsCollab['buildings'])->pluck('nome')->all())->toBe(['Aurora', 'Betulle']);

    $propsCollabCf = $this->actingAs($collaboratore)
        ->get(route('condomini.index', ['filtro' => CardElencoCondomini::FILTRO_SENZA_CODICE_FISCALE]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($propsCollabCf['buildings'])->toBe([])
        ->and($propsCollabCf['meta']['total'])->toBe(0);
});

test('«Esercizio da chiudere» conta come «Apri gli esercizi»: il più recente in corso, nel giorno dell\'amministratore; i due numeri sono lo stesso', function () {
    $esercizio = fn (Condominio $c, string $nome, string $inizio, string $fine, string $stato = Esercizio::IN_CORSO) => Esercizio::factory()->create([
        'condominio_id' => $c->id, 'nome' => $nome, 'data_inizio' => $inizio, 'data_fine' => $fine, 'stato' => $stato,
    ]);

    // Felce: due in corso, il vecchio finito e il nuovo no -> il più recente non è finito, non conta (né per la card né per il pulsante).
    $felce = Condominio::factory()->create(['nome' => 'Felce', 'codice_fiscale' => '97000030153']);
    $esercizio($felce, 'Felce 2025', '2025-01-01', '2025-12-31');
    $esercizio($felce, 'Felce 2026', '2026-01-01', '2026-12-31');
    // Ginepro: due in corso, finiti tutti e due -> conta una volta.
    $ginepro = Condominio::factory()->create(['nome' => 'Ginepro', 'codice_fiscale' => '97000040154']);
    $esercizio($ginepro, 'Ginepro 2024', '2024-01-01', '2024-12-31');
    $esercizio($ginepro, 'Ginepro 2025', '2025-01-01', '2025-12-31');
    // Larice: finito ieri, ma ormai terminato -> non conta.
    $larice = Condominio::factory()->create(['nome' => 'Larice', 'codice_fiscale' => '97000060156']);
    $esercizio($larice, 'Larice 2026', '2025-12-02', '2026-12-01', Esercizio::TERMINATO);

    $daChiudere = fn () => $this->actingAs($this->admin)
        ->get(route('condomini.index', ['filtro' => CardElencoCondomini::FILTRO_ESERCIZIO_DA_CHIUDERE]))->assertOk()->viewData('page')['props'];

    $props = $daChiudere();
    expect(collect($props['buildings'])->pluck('nome')->all())->toBe(['Betulle', 'Dalia', 'Ginepro'])
        ->and($props['conteggi_card']['esercizio_da_chiudere'])->toBe(3)
        ->and($props['aperturaInBlocco']['quanti'])->toBe(3);

    // Le 23:30 del 2 dicembre in UTC sono le 00:30 del 3 a Roma: Aurora (fine il 2) è finita nel giorno dell'amministratore, per tutti e due i numeri.
    $this->travelTo(\Carbon\Carbon::parse('2026-12-02 23:30:00', 'UTC'));
    $props = $daChiudere();
    expect(collect($props['buildings'])->pluck('nome')->all())->toBe(['Aurora', 'Betulle', 'Dalia', 'Ginepro'])
        ->and($props['conteggi_card']['esercizio_da_chiudere'])->toBe(4)
        ->and($props['aperturaInBlocco']['quanti'])->toBe(4);
});
