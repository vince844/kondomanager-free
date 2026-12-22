<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1115 (decisioni 1523 e 1530): dal saldo riportato al conguaglio dell'anno prima, sulla persona.
 *
 * - La scritta del saldo riportato nella pagina «Saldi iniziali», quella sotto il «Saldo iniziale» dell'estratto conto della persona e la causale «Rata 4,
 *   riportata nel 2027» portano alla scheda «Conguaglio» del 2026 filtrata sulla persona (`?solo=p…`). Senza persona, o senza esercizio d'origine, niente.
 * - Gli indirizzi li aggiunge solo lo studio: il portale della stessa persona non ne ha.
 * - La testa della scheda filtrata su una persona sola: quando c'è e quando no, il conto di oggi diverso, e che si calcola solo quando la pagina la chiede.
 *   I casi in cui l'approvata, la cifra portata e il conto di oggi non coincidono, e il confronto con i saldi scritti e con la stampa del prospetto, sono
 *   in `Beta6_113TestaDelRiportoCasiTest`.
 *
 * Il caso della chiusura: Bianchi e Rossi con € 100,00 di conguaglio ciascuno; Bianchi ha € 200,00 della rata 4 non pagati, portati nel saldo. Cifre in
 * centesimi. Prefisso `ddr`.
 */

use App\Enums\Role;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\ImpostazioniCondominio;
use App\Models\Saldo;
use App\Models\User;
use App\Services\Gestionale\EstrattoContoDellaPersona;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->user = be52Utente();
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** L'indirizzo che la scritta deve avere: la scheda «Conguaglio» dell'esercizio approvato, sulla persona. */
function ddrIndirizzo(array $s, string $chi): string
{
    return '/admin/gestionale/' . $s['c']->id . '/esercizi/' . $s['e26']->id . '/rendiconto/conguaglio?solo=p' . $s['persone'][$chi]->id;
}

/** Una nota di credito del fornitore nel 2026, registrata dopo la versione approvata: i costi scendono, e il conto di oggi con loro. */
function ddrNotaDiCredito(array $s, int $importo): void
{
    $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'esercizio_id' => $s['e26']->id, 'data_registrazione' => '2026-12-20',
        'data_competenza' => '2026-12-20', 'numero_protocollo' => 'DDR-' . $importo, 'causale' => 'nota di credito', 'tipo_movimento' => 'fattura_acquisto', 'stato' => 'registrata',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('righe_scritture')->insert([
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['debiti'], 'voce_spesa_id' => null, 'tipo_riga' => 'dare', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
        ['scrittura_id' => $sc, 'conto_contabile_id' => $s['giornale']['costi'], 'voce_spesa_id' => $s['voce']->id, 'tipo_riga' => 'avere', 'importo' => $importo, 'created_at' => now(), 'updated_at' => now()],
    ]);
}

/** La testa della scheda «Conguaglio» del 2026 con i filtri dati. */
function ddrTesta($test, array $s, array $query): ?array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id] + $query))
        ->assertOk()->viewData('page')['props']['testa_del_riporto'];
}

/** I saldi della pagina «Saldi iniziali» dell'esercizio in corso, per id. */
function ddrSaldiDellaPagina($test, array $s): \Illuminate\Support\Collection
{
    $props = $test->actingAs($test->user)->get(route('admin.gestionale.saldi.index', [$s['c']]))->assertOk()->viewData('page')['props'];

    return collect($props['immobili'])->flatMap(fn ($i) => is_array($i) ? $i['saldi'] : $i->saldi->toArray())->keyBy('id');
}

it('la pagina «Saldi iniziali»: la scritta del riporto porta al conguaglio del 2026 sulla persona; senza persona, o un saldo scritto a mano, niente', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $rossi = Saldo::whereNotNull('chiusura_id')->where('anagrafica_id', $s['persone']['rossi']->id)->sole();
    $bianchi = Saldo::whereNotNull('chiusura_id')->where('anagrafica_id', $s['persone']['bianchi']->id)->sole();
    $aMano = Saldo::create(['esercizio_id' => $s['e27']->id, 'condominio_id' => $s['c']->id, 'anagrafica_id' => $s['persone']['rossi']->id, 'immobile_id' => $s['immobili']['2']->id,
        'gestione_id' => $s['g']->id, 'saldo_iniziale' => 1500, 'origine' => 'manuale', 'is_applicato' => false, 'descrizione' => 'Scritto a mano']);

    $saldi = ddrSaldiDellaPagina($this, $s);
    expect($saldi[$rossi->id]['descrizione'])->toBe('Dal 2026: conguaglio € 100,00')
        ->and($saldi[$rossi->id]['riporto_href'])->toBe(ddrIndirizzo($s, 'rossi'))
        ->and($saldi[$bianchi->id]['riporto_href'])->toBe(ddrIndirizzo($s, 'bianchi'))
        ->and($saldi[$aMano->id]['riporto_href'])->toBeNull();

    // Senza l'esercizio d'origine sul saldo, quello della sua chiusura; il saldo dell'unità, senza persona, resta testo.
    DB::table('saldi')->where('id', $rossi->id)->update(['esercizio_origine_id' => null]);
    DB::table('saldi')->where('id', $bianchi->id)->update(['anagrafica_id' => null]);
    $saldi = ddrSaldiDellaPagina($this, $s);
    expect($saldi[$rossi->id]['riporto_href'])->toBe(ddrIndirizzo($s, 'rossi'))->and($saldi[$bianchi->id]['riporto_href'])->toBeNull();
});

it('l\'estratto conto della persona: le scritte sotto il «Saldo iniziale» e la riga «Rata 4, riportata nel 2027» portano al conguaglio del 2026', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);

    $props = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone']['bianchi']]))->assertOk()->viewData('page')['props'];
    $riga = collect($props['timeline'])->firstWhere('tipo_movimento', 'riporto_chiusura');
    $nelBlocco = collect($props['blocchi'][0]['righe'])->firstWhere('tipo_movimento', 'riporto_chiusura');

    // Il saldo iniziale del 2027: il riporto di € 300,00 e i € 200,00 della rata 4 ancora aperti nel 2026, che la riga del riporto toglie.
    expect((int) $props['stats']['saldo_iniziale_raw'])->toBe(50000)
        ->and($props['saldo_iniziale_riporti'])->toBe([['descrizione' => 'Dal 2026: conguaglio € 100,00, rate non pagate € 200,00', 'href' => ddrIndirizzo($s, 'bianchi')]])
        ->and($riga['descrizione'])->toStartWith('Rata 4, riportata nel 2027')->and($riga['riporto_href'])->toBe(ddrIndirizzo($s, 'bianchi'))
        ->and($nelBlocco['riporto_href'])->toBe(ddrIndirizzo($s, 'bianchi'));
    // Le altre righe non portano a niente.
    expect(collect($props['timeline'])->reject(fn ($r) => $r['tipo_movimento'] === 'riporto_chiusura')->filter(fn ($r) => isset($r['riporto_href']))->all())->toBe([]);
});

it('l\'estratto conto del solo 2026: il suo saldo iniziale non ha il riporto, e la scritta non c\'è', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);

    $solo26 = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone']['bianchi']]) . '?esercizi=' . $s['e26']->id)
        ->assertOk()->viewData('page')['props'];
    $tutti = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone']['bianchi']]) . '?esercizi=' . $s['e27']->id . ',' . $s['e26']->id)
        ->assertOk()->viewData('page')['props'];

    expect($solo26['saldo_iniziale_riporti'])->toBe([])->and((int) $solo26['stats']['saldo_iniziale_raw'])->toBe(0)
        // Con i due esercizi il saldo iniziale è quello del 2026: il riporto sta nel 2027, sotto.
        ->and($tutti['saldo_iniziale_riporti'])->toBe([]);
});

it('il portale della stessa persona non ha l\'indirizzo del gestionale, né nelle props né nel servizio che legge; lo studio sì', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    $s = chiCaso($this);
    chiApprova($this, $s);
    // Il piano del 2027 prende il riporto nella rata zero: il portale ha le cifre del palazzo.
    $piano27 = \App\Models\Gestionale\PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Preventivo 2027',
        'stato' => 'approvato', 'tipo' => 'ordinario', 'numero_rate' => 4, 'giorno_scadenza' => 15, 'data_prima_scadenza' => '2027-03-15', 'metodo_distribuzione' => 'rata_zero', 'applica_saldi' => true]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano27, forzaApplicazioneSaldi: true, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    ImpostazioniCondominio::updateOrCreate(['condominio_id' => $s['c']->id], ['portale_mostra_situazione' => true]);
    $condomino = User::factory()->create(['email_verified_at' => now()]);
    $condomino->assignRole(Role::UTENTE->value);
    $s['persone']['bianchi']->forceFill(['user_id' => $condomino->id])->save();

    $studio = $this->actingAs($this->user)->get(route('admin.gestionale.anagrafiche.estratto-conto', [$s['c'], $s['persone']['bianchi']]))->assertOk()->viewData('page')['props'];
    expect(json_encode($studio))->toContain('rendiconto\/conguaglio?solo=p' . $s['persone']['bianchi']->id);

    $portale = $this->actingAs($condomino)->get(route('user.posizione', ['condominio' => $s['c']->id]))->assertOk()->viewData('page')['props'];
    expect($portale['posizione'])->not->toBeNull()
        ->and(json_encode($portale))->not->toContain('rendiconto\/conguaglio')->not->toContain('rendiconto/conguaglio')->not->toContain('riporto_href');
    // Il servizio dell'estratto conto, che leggono il portale e le stampe, non scrive indirizzi.
    $letto = app(EstrattoContoDellaPersona::class)->perEsercizi($s['c'], collect([$s['e27']->fresh()]), $s['e27']->fresh(), $s['persone']['bianchi']->fresh());
    expect(json_encode($letto))->not->toContain('conguaglio?solo')->not->toContain('riporto_href');
    $this->actingAs($condomino)->get(route('user.estratto-conto', ['condominio' => $s['c']->id]))->assertOk();
});

describe('la testa della scheda «Conguaglio» filtrata su una persona', function () {
    it('uguali: la sola cifra riportata, in grigio', function () {
        $s = chiCaso($this);
        chiApprova($this, $s);

        expect(ddrTesta($this, $s, ['solo' => 'p' . $s['persone']['rossi']->id]))->toBe(['frase' => 'Riportato nel 2027: € 100,00, l\'approvato.', 'torna' => true]);
    });

    it('il conto di oggi più alto: € 12,40 in più', function () {
        $s = chiCaso($this);
        bstSpesa($s, $s['e26'], 2480, '2026-12-20');
        chiApprova($this, $s);

        expect(ddrTesta($this, $s, ['solo' => 'p' . $s['persone']['rossi']->id]))
            ->toBe(['frase' => 'Riportato nel 2027: € 100,00, l\'approvato. Il conto di oggi dà € 112,40, € 12,40 in più.', 'torna' => false]);
    });

    it('il conto di oggi più basso: € 12,40 in meno', function () {
        $s = chiCaso($this);
        ddrNotaDiCredito($s, 2480);
        chiApprova($this, $s);

        expect(ddrTesta($this, $s, ['solo' => 'p' . $s['persone']['rossi']->id]))
            ->toBe(['frase' => 'Riportato nel 2027: € 100,00, l\'approvato. Il conto di oggi dà € 87,60, € 12,40 in meno.', 'torna' => false]);
    });

    it('un credito che cresce: − € 100,00 riportati, − € 112,40 oggi, € 12,40 in meno', function () {
        $s = chiCaso($this, ['spesa' => 220000]);
        ddrNotaDiCredito($s, 2480);
        chiApprova($this, $s);

        expect(ddrTesta($this, $s, ['solo' => 'p' . $s['persone']['rossi']->id]))
            ->toBe(['frase' => 'Riportato nel 2027: − € 100,00, l\'approvato. Il conto di oggi dà − € 112,40, € 12,40 in meno.', 'torna' => false]);
    });

    it('non c\'è con un filtro in più, con due persone, senza filtro, senza la chiusura e con il riporto rinviato', function () {
        $s = chiCaso($this);
        $rossi = 'p' . $s['persone']['rossi']->id;
        expect(ddrTesta($this, $s, ['solo' => $rossi]))->toBeNull();

        chiApprova($this, $s);
        expect(ddrTesta($this, $s, ['solo' => $rossi . ',u' . $s['immobili']['2']->id]))->toBeNull()
            ->and(ddrTesta($this, $s, ['solo' => $rossi, 'verso' => 'debito']))->toBeNull()
            ->and(ddrTesta($this, $s, ['solo' => $rossi, 'gestione' => (string) $s['g']->id]))->toBeNull()
            ->and(ddrTesta($this, $s, ['solo' => $rossi . ',p' . $s['persone']['bianchi']->id]))->toBeNull()
            ->and(ddrTesta($this, $s, []))->toBeNull()
            ->and(ddrTesta($this, $s, ['solo' => $rossi]))->not->toBeNull();
    });

    it('con il riporto rinviato non c\'è', function () {
        $s = chiCaso($this);
        cdpChiusura($s['e26'], $s['e27'], ['versione_id' => $s['versione']->id, 'stato' => ChiusuraEsercizio::RIPORTO_RINVIATO, 'riportata_il' => null]);

        expect(ddrTesta($this, $s, ['solo' => 'p' . $s['persone']['rossi']->id]))->toBeNull();
    });

    it('si calcola solo quando la si chiede: non con la ricarica della sola scheda dopo un addebito, sì con quella che la chiede', function () {
        $s = chiCaso($this);
        bstSpesa($s, $s['e26'], 2480, '2026-12-20');
        chiApprova($this, $s);
        $indirizzo = route('admin.gestionale.esercizi.rendiconto.conguaglio', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id, 'solo' => 'p' . $s['persone']['rossi']->id]);
        $versione = $this->actingAs($this->user)->get($indirizzo)->assertOk()->viewData('page')['version'];
        // La lettura dei saldi scritti dalla chiusura con l'esercizio, per persona: la fa solo la tabella dei condòmini del prospetto (`portataScritta`).
        $letture = function (string $chiede) use ($indirizzo, $versione): array {
            $sql = [];
            DB::listen(function ($q) use (&$sql) {
                $sql[] = $q->sql;
            });
            $props = $this->actingAs($this->user)->get($indirizzo, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versione,
                'X-Inertia-Partial-Component' => 'gestionale/movimenti/rendiconto/Conguaglio', 'X-Inertia-Partial-Data' => $chiede])->assertOk()->json('props');

            return [array_key_exists('testa_del_riporto', $props), count(array_filter($sql, fn (string $q) => str_contains(str_replace(['"', '`'], '', $q),
                'select anagrafica_id, saldo_iniziale, esercizio_id from saldi where chiusura_id = ?')))];
        };

        expect($letture('conguaglio'))->toBe([false, 0])
            ->and($letture('conguaglio,testa_del_riporto')[0])->toBeTrue()->and($letture('conguaglio,testa_del_riporto')[1])->toBeGreaterThan(0);
    });
});
