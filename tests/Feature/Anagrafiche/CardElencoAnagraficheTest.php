<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Le 4 card dell'elenco anagrafiche (decisione 923):
 * «Tutte», «Senza unità» (prende il posto della fascia ambra, decisione 830), «Non convocabili», «Senza accesso al portale».
 *
 * Verifica:
 * - per ogni card, il numero sul server (`conteggi_card` e `senza_unita.totale`) e il filtro (`senza_unita=1`, `filtro=non_convocabili`, `filtro=senza_portale`);
 * - «Non convocabili» in SQL dà esattamente lo stesso esito di `MezzoDiConvocazione::per()` su ogni caso (solo email, niente, PEC, indirizzo,
 *   PEC scelta senza PEC, raccomandata scelta senza indirizzo, a mano, fax, e senza guardare `email_secondaria`);
 * - tutte le regole della fascia «Senza unità» (chi ha perso le unità, mai avute, filtro per condominio, riga futura, uscito da un solo palazzo, nessuno -> null, validazione);
 * - i numeri non cambiano cambiando card, e il filtro resta insieme a ricerca, condomìni scelti, ordine e righe per pagina;
 * - un utente che vede meno condomini ha numeri più piccoli su tutte le card e nessun filtro scavalca il perimetro.
 */

use App\Enums\Assemblee\MezzoConvocazione;
use App\Enums\Role;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Immobile;
use App\Models\User;
use App\Services\Anagrafiche\CardElencoAnagrafiche;
use App\Services\Assemblee\Convocazione\MezzoDiConvocazione;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->withoutVite();
    $this->travelTo('2026-11-29 10:00:00');

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::AMMINISTRATORE->value);
    $this->admin = $this->admin->fresh();

    $this->aurora = Condominio::factory()->create(['nome' => 'Aurora']);
    $this->platani = Condominio::factory()->create(['nome' => 'Platani']);

    $this->int1 = Immobile::forceCreate([
        'condominio_id' => $this->aurora->id,
        'codice_immobile' => 'CEA-AUR-1',
        'nome' => 'Interno 1',
        'descrizione' => '',
        'interno' => '1',
    ]);
    $this->int9 = Immobile::forceCreate([
        'condominio_id' => $this->platani->id,
        'codice_immobile' => 'CEA-PLA-9',
        'nome' => 'Interno 9',
        'descrizione' => '',
        'interno' => '9',
    ]);

    $this->creaTitolarita = function (Anagrafica $a, Immobile $i, string $dal, ?string $al): void {
        DB::table('anagrafica_immobile')->insert([
            'anagrafica_id' => $a->id,
            'immobile_id' => $i->id,
            'tipologia' => 'proprietario',
            'quota' => 100,
            'attivo' => true,
            'data_inizio' => $dal,
            'data_fine' => $al,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    $accountAda = User::factory()->create(['email_verified_at' => now()]);
    $accountBruno = User::factory()->create(['email_verified_at' => now()]);

    // Ada (Aurora): aveva Int. 1 fino al 2025 -> senza unità; convocabile (ha indirizzo); ha portale.
    $this->ada = Anagrafica::forceCreate([
        'nome' => 'Ada',
        'indirizzo' => 'Via Aurora 1',
        'email' => 'ada@example.com',
        'user_id' => $accountAda->id,
    ]);
    $this->ada->condomini()->attach($this->aurora->id);
    ($this->creaTitolarita)($this->ada, $this->int1, '2015-01-01', '2025-03-31');

    // Bruno (Aurora): ha Int. 1 attivo -> NON senza unità; convocabile (ha indirizzo); ha portale.
    $this->bruno = Anagrafica::forceCreate([
        'nome' => 'Bruno',
        'indirizzo' => 'Via Aurora 2',
        'email' => 'bruno@example.com',
        'user_id' => $accountBruno->id,
    ]);
    $this->bruno->condomini()->attach($this->aurora->id);
    ($this->creaTitolarita)($this->bruno, $this->int1, '2025-04-01', null);

    // Carlo (Aurora): mai avuto unità -> NON senza unità; solo email (indirizzo vuoto) -> non convocabile; senza portale.
    $this->carlo = Anagrafica::forceCreate([
        'nome' => 'Carlo',
        'indirizzo' => '',
        'email' => 'carlo@example.com',
        'pec' => null,
        'user_id' => null,
    ]);
    $this->carlo->condomini()->attach($this->aurora->id);

    // Dora (Platani): aveva Int. 9 fino al 2024 -> senza unità; PEC scelta ma PEC vuota (pur avendo indirizzo) -> non convocabile; senza portale.
    $this->dora = Anagrafica::forceCreate([
        'nome' => 'Dora',
        'indirizzo' => 'Via Platani 9',
        'email' => 'dora@example.com',
        'pec' => null,
        'mezzo_convocazione' => MezzoConvocazione::PEC->value,
        'user_id' => null,
    ]);
    $this->dora->condomini()->attach($this->platani->id);
    ($this->creaTitolarita)($this->dora, $this->int9, '2010-01-01', '2024-06-30');
});

test('per ogni card manda il numero esatto e filtra l\'elenco, senza cambiare i numeri al cambio card', function () {
    $attesi = [
        'tutte' => 4,
        'senza_unita' => 2,      // Ada, Dora
        'non_convocabili' => 2,  // Carlo (solo email), Dora (PEC scelta senza PEC)
        'senza_portale' => 2,    // Carlo, Dora
    ];

    $tutte = $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))->assertOk()->viewData('page')['props'];
    expect($tutte['conteggi_card'])->toBe($attesi)
        ->and($tutte['senza_unita'])->toBe([
            'totale' => 2,
            'condomini' => [
                ['id' => $this->aurora->id, 'nome' => 'Aurora', 'persone' => 1],
                ['id' => $this->platani->id, 'nome' => 'Platani', 'persone' => 1],
            ],
        ])
        ->and($tutte['conteggi_card']['senza_unita'])->toBe($tutte['senza_unita']['totale'])
        ->and(collect($tutte['anagrafiche'])->pluck('nome')->all())->toBe(['Ada', 'Bruno', 'Carlo', 'Dora'])
        ->and(DB::table('anagrafica_condominio')->count())->toBe(4);

    // Card «Senza unità»: usa il filtro senza_unita=1
    $senzaUnita = $this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.index', ['senza_unita' => 1]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($senzaUnita['conteggi_card'])->toBe($attesi)
        ->and(collect($senzaUnita['anagrafiche'])->pluck('nome')->all())->toBe(['Ada', 'Dora'])
        ->and($senzaUnita['meta']['total'])->toBe(2)
        ->and((string) $senzaUnita['filters']['senza_unita'])->toBe('1');

    // Card «Non convocabili»
    $nonConv = $this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.index', ['filtro' => CardElencoAnagrafiche::FILTRO_NON_CONVOCABILI]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($nonConv['conteggi_card'])->toBe($attesi)
        ->and(collect($nonConv['anagrafiche'])->pluck('nome')->all())->toBe(['Carlo', 'Dora'])
        ->and($nonConv['meta']['total'])->toBe(2)
        ->and($nonConv['filters']['filtro'])->toBe(CardElencoAnagrafiche::FILTRO_NON_CONVOCABILI);

    // Card «Senza accesso al portale»
    $senzaPortale = $this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.index', ['filtro' => CardElencoAnagrafiche::FILTRO_SENZA_PORTALE]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($senzaPortale['conteggi_card'])->toBe($attesi)
        ->and(collect($senzaPortale['anagrafiche'])->pluck('nome')->all())->toBe(['Carlo', 'Dora'])
        ->and($senzaPortale['meta']['total'])->toBe(2)
        ->and($senzaPortale['filters']['filtro'])->toBe(CardElencoAnagrafiche::FILTRO_SENZA_PORTALE);
});

test('«Non convocabili» in SQL dà lo stesso esito di MezzoDiConvocazione::per() su tutti i casi e ignora email_secondaria', function () {
    Anagrafica::query()->delete();

    $casi = [
        'solo email' => [
            'email' => 'solo@example.com',
            'email_secondaria' => null,
            'pec' => null,
            'indirizzo' => '',
            'mezzo_convocazione' => null,
            'atteso_non_convocabile' => true,
        ],
        'niente (con email_secondaria che non conta)' => [
            'email' => null,
            'email_secondaria' => 'secondaria@example.com',
            'pec' => null,
            'indirizzo' => '',
            'mezzo_convocazione' => null,
            'atteso_non_convocabile' => true,
        ],
        'PEC' => [
            'email' => null,
            'email_secondaria' => null,
            'pec' => 'mario@pec.example.com',
            'indirizzo' => '',
            'mezzo_convocazione' => null,
            'atteso_non_convocabile' => false,
        ],
        'indirizzo' => [
            'email' => null,
            'email_secondaria' => null,
            'pec' => null,
            'indirizzo' => 'Via Roma 12, Milano',
            'mezzo_convocazione' => null,
            'atteso_non_convocabile' => false,
        ],
        'PEC scelta senza PEC (anche con indirizzo)' => [
            'email' => 'pecvuota@example.com',
            'email_secondaria' => null,
            'pec' => '   ',
            'indirizzo' => 'Via Dante 8, Milano',
            'mezzo_convocazione' => MezzoConvocazione::PEC->value,
            'atteso_non_convocabile' => true,
        ],
        'raccomandata scelta senza indirizzo (anche con PEC)' => [
            'email' => 'raccvuota@example.com',
            'email_secondaria' => null,
            'pec' => 'racc@pec.example.com',
            'indirizzo' => '   ',
            'mezzo_convocazione' => MezzoConvocazione::RACCOMANDATA->value,
            'atteso_non_convocabile' => true,
        ],
        'a mano (senza PEC né indirizzo)' => [
            'email' => null,
            'email_secondaria' => null,
            'pec' => null,
            'indirizzo' => '',
            'mezzo_convocazione' => MezzoConvocazione::A_MANO->value,
            'atteso_non_convocabile' => false,
        ],
        'fax (senza PEC né indirizzo)' => [
            'email' => null,
            'email_secondaria' => null,
            'pec' => null,
            'indirizzo' => '',
            'mezzo_convocazione' => MezzoConvocazione::FAX->value,
            'atteso_non_convocabile' => false,
        ],
        'PEC scelta con PEC' => [
            'email' => null,
            'email_secondaria' => null,
            'pec' => 'scelta@pec.example.com',
            'indirizzo' => '',
            'mezzo_convocazione' => MezzoConvocazione::PEC->value,
            'atteso_non_convocabile' => false,
        ],
        'raccomandata scelta con indirizzo' => [
            'email' => null,
            'email_secondaria' => null,
            'pec' => null,
            'indirizzo' => 'Corso Italia 4, Milano',
            'mezzo_convocazione' => MezzoConvocazione::RACCOMANDATA->value,
            'atteso_non_convocabile' => false,
        ],
    ];

    $create = [];
    foreach ($casi as $etichetta => $dati) {
        $record = Anagrafica::forceCreate([
            'nome' => $etichetta,
            'email' => $dati['email'],
            'email_secondaria' => $dati['email_secondaria'],
            'pec' => $dati['pec'],
            'indirizzo' => $dati['indirizzo'],
            'mezzo_convocazione' => $dati['mezzo_convocazione'],
        ]);
        $create[$etichetta] = $record;

        // Verifica che MezzoDiConvocazione::per() coincida con l'attesa
        $esitoPer = MezzoDiConvocazione::per($record->toArray());
        expect(! $esitoPer['valido'], "MezzoDiConvocazione::per() per «{$etichetta}»")
            ->toBe($dati['atteso_non_convocabile']);
    }

    $servizio = new CardElencoAnagrafiche();
    $trovateSql = $servizio->applicaNonConvocabili(Anagrafica::query())->pluck('id')->all();

    foreach ($create as $etichetta => $record) {
        $nonConvocabilePer = ! MezzoDiConvocazione::per($record->toArray())['valido'];
        $nonConvocabileSql = in_array($record->id, $trovateSql, true);
        expect($nonConvocabileSql, "Equivalenza SQL vs per() per «{$etichetta}»")->toBe($nonConvocabilePer);
    }

    $props = $this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.index', ['filtro' => CardElencoAnagrafiche::FILTRO_NON_CONVOCABILI]))
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['conteggi_card']['non_convocabili'])->toBe(4)
        ->and($props['meta']['total'])->toBe(4);
});

test('senza_unita con filtro condominio, riga futura, uscita parziale, stato a zero e validazione', function () {
    // 1. Con filtro condominio Platani: conta solo Platani (Dora)
    $soloPlatani = $this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.index', ['condominio_id' => [$this->platani->id]]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($soloPlatani['senza_unita'])->toBe([
        'totale' => 1,
        'condomini' => [['id' => $this->platani->id, 'nome' => 'Platani', 'persone' => 1]],
    ])->and($soloPlatani['conteggi_card'])->toBe([
        'tutte' => 1,
        'senza_unita' => 1,
        'non_convocabili' => 1,
        'senza_portale' => 1,
    ]);

    $soloPlataniFiltrato = $this->actingAs($this->admin)
        ->get(route('admin.anagrafiche.index', ['condominio_id' => [$this->platani->id], 'senza_unita' => 1]))
        ->assertOk()
        ->viewData('page')['props'];
    expect(collect($soloPlataniFiltrato['anagrafiche'])->pluck('nome')->all())->toBe(['Dora']);

    // 2. Ada ricompra in Aurora dal mese prossimo (non conta più); Bruno esce da Platani pur restando attivo in Aurora (conta per Platani).
    ($this->creaTitolarita)($this->ada, $this->int1, '2026-12-15', null);
    $this->bruno->condomini()->attach($this->platani->id);
    ($this->creaTitolarita)($this->bruno, $this->int9, '2024-07-01', '2025-06-30');

    $dopo = $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))->assertOk()->viewData('page')['props'];
    expect($dopo['senza_unita'])->toBe([
        'totale' => 2,
        'condomini' => [['id' => $this->platani->id, 'nome' => 'Platani', 'persone' => 2]],
    ])->and($dopo['conteggi_card']['senza_unita'])->toBe(2);

    // 3. Senza nessuno da contare: senza_unita è null e la card segna 0.
    DB::table('anagrafica_condominio')
        ->where('condominio_id', $this->platani->id)
        ->whereIn('anagrafica_id', [$this->dora->id, $this->bruno->id])
        ->delete();
    $zero = $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))->assertOk()->viewData('page')['props'];
    expect($zero['senza_unita'])->toBeNull()
        ->and($zero['conteggi_card']['senza_unita'])->toBe(0);

    // 4. Validazione: un array o un valore non ammesso non fa 500.
    $this->actingAs($this->admin)->get(route('admin.anagrafiche.index', ['senza_unita' => ['x']]))->assertSessionHasErrors('senza_unita');
    $this->actingAs($this->admin)->get(route('admin.anagrafiche.index', ['filtro' => 'senza_email_pec']))->assertSessionHasErrors('filtro');
    $this->actingAs($this->admin)->get(route('admin.anagrafiche.index', ['filtro' => ['x']]))->assertSessionHasErrors('filtro');
});

test('il filtro della card si combina con ricerca per nome, condomìni scelti, ordinamento e righe per pagina', function () {
    $props = $this->actingAs($this->admin)->get(route('admin.anagrafiche.index', [
        'filtro' => CardElencoAnagrafiche::FILTRO_SENZA_PORTALE,
        'condominio_id' => [$this->aurora->id, $this->platani->id],
        'nome' => 'a',
        'sort' => 'nome',
        'direction' => 'desc',
        'per_page' => 10,
    ]))->assertOk()->viewData('page')['props'];

    // Tra Carlo e Dora, entrambi hanno 'a' nel nome; ordine nome desc: Dora, Carlo.
    expect(collect($props['anagrafiche'])->pluck('nome')->all())->toBe(['Dora', 'Carlo'])
        ->and($props['filters'])->toMatchArray([
            'nome' => 'a',
            'filtro' => CardElencoAnagrafiche::FILTRO_SENZA_PORTALE,
        ])
        ->and($props['sort'])->toBe('nome')
        ->and($props['direction'])->toBe('desc')
        ->and($props['meta']['per_page'])->toBe(10);
});

test('un utente che vede meno condomini ha numeri più piccoli su tutte le card e nessun filtro scavalca il perimetro', function () {
    // Bruno è anche uscito da Platani (nascosto al collaboratore) ma ha un'unità in Aurora (visibile):
    // per chi vede solo Aurora, Bruno NON conta come senza_unita!
    $this->bruno->condomini()->attach($this->platani->id);
    ($this->creaTitolarita)($this->bruno, $this->int9, '2024-07-01', '2025-06-30');

    $collaboratore = User::factory()->create(['email_verified_at' => now()]);
    $collaboratore->assignRole(Role::COLLABORATORE->value);
    $collaboratore = $collaboratore->fresh();

    $visibiliIds = [$this->aurora->id];

    // 1. Verifica diretta sul servizio: solo Aurora visibile (Ada, Bruno, Carlo; Dora e Platani fuori perimetro).
    $servizio = new CardElencoAnagrafiche();
    $baseRidotta = $servizio->baseVisibile($visibiliIds);
    $senzaUnitaRidotte = $servizio->senzaUnita($visibiliIds);

    expect($servizio->conteggi($baseRidotta, $senzaUnitaRidotte))->toBe([
        'tutte' => 3,            // Ada, Bruno, Carlo (non Dora)
        'senza_unita' => 1,      // solo Ada in Aurora (non Dora e non Bruno in Platani)
        'non_convocabili' => 1,  // solo Carlo (Dora NON filtra nonostante le OR)
        'senza_portale' => 1,    // solo Carlo (non Dora)
    ]);

    expect($servizio->applicaNonConvocabili(clone $baseRidotta)->pluck('nome')->all())->toBe(['Carlo']);

    // 2. Verifica sulla risposta HTTP completa: collaboratore con perimetro ristretto vs amministratore.
    $this->app->instance(CardElencoAnagrafiche::class, new class($visibiliIds, $collaboratore->id) extends CardElencoAnagrafiche
    {
        public function __construct(private array $ids, private int $userId) {}

        public function condominiVisibili(User $user): ?array
        {
            return $user->id === $this->userId ? $this->ids : null;
        }
    });

    $propsAdmin = $this->actingAs($this->admin)->get(route('admin.anagrafiche.index'))->assertOk()->viewData('page')['props'];
    $propsCollab = $this->actingAs($collaboratore)->get(route('admin.anagrafiche.index'))->assertOk()->viewData('page')['props'];

    expect($propsAdmin['conteggi_card'])->toBe([
        'tutte' => 4,
        'senza_unita' => 3, // Ada (Aurora), Bruno (Platani), Dora (Platani)
        'non_convocabili' => 2,
        'senza_portale' => 2,
    ]);
    expect($propsCollab['conteggi_card'])->toBe([
        'tutte' => 3,
        'senza_unita' => 1,
        'non_convocabili' => 1,
        'senza_portale' => 1,
    ])->and($propsCollab['senza_unita'])->toBe([
        'totale' => 1,
        'condomini' => [['id' => $this->aurora->id, 'nome' => 'Aurora', 'persone' => 1]],
    ])->and(collect($propsCollab['anagrafiche'])->pluck('nome')->all())->toBe(['Ada', 'Bruno', 'Carlo']);

    // Anche richiedendo ?filtro=non_convocabili o ?condominio_id=[platani], Dora non compare mai.
    $collabNonConv = $this->actingAs($collaboratore)
        ->get(route('admin.anagrafiche.index', ['filtro' => CardElencoAnagrafiche::FILTRO_NON_CONVOCABILI]))
        ->assertOk()
        ->viewData('page')['props'];
    expect(collect($collabNonConv['anagrafiche'])->pluck('nome')->all())->toBe(['Carlo']);

    $collabPlatani = $this->actingAs($collaboratore)
        ->get(route('admin.anagrafiche.index', ['condominio_id' => [$this->platani->id]]))
        ->assertOk()
        ->viewData('page')['props'];
    expect($collabPlatani['anagrafiche'])->toBe([])
        ->and($collabPlatani['conteggi_card'])->toBe([
            'tutte' => 0,
            'senza_unita' => 0,
            'non_convocabili' => 0,
            'senza_portale' => 0,
        ]);
});
