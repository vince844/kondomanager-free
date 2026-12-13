<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ApprovaCombinazioniScenario.php';

/**
 * Il caso B di «Approva il 2026» (1.13.0-beta.3, tappa 5), quello che il condominio 290 non ha: un accordo di rientro con una rata da portare, un saldo scritto a
 * mano sul 2027, e le registrazioni dei fondi da riallineare. Otto combinazioni: accordo (Restano, Nel saldo) × saldo a mano (Tieni, Sostituisci) × rate non
 * pagate (Restano, Nel saldo). Le cifre sono scritte a mano in {@see apcAtteseB()}; i gesti sono le rotte della pagina.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('accordo di rientro e saldo a mano: i saldi, le rate, l\'accordo, il giornale; «Rifai le scelte» e «Annulla» rimettono tutto com\'era; una seconda approvazione dà altre cifre', function (array $c) {
    [$s, $accordo, $mano] = apcCasoB($this);
    $prima = chiFoto($s);

    apcApprova($this, $s, apcScelteB($s, $accordo, $mano, $c));
    apcControllaB($s, $accordo, $c);

    apcGesto($this, $s, 'rifai')->assertSessionHasNoErrors()->assertRedirect();
    expect(chiFoto($s))->toEqual($prima)->and($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO)->and(gdcNonTorna((int) $s['c']->id))->toBe([]);

    $altra = apcAltraB($c);
    apcApprova($this, $s, apcScelteB($s, $accordo, $mano, $altra));
    apcControllaB($s, $accordo, $altra);

    apcGesto($this, $s, 'annulla', ['motivo' => ChiusuraEsercizio::ERRORE_MATERIALE, 'nota' => ''])->assertSessionHasNoErrors()->assertRedirect();
    expect(chiFoto($s))->toEqual($prima)->and(gdcNonTorna((int) $s['c']->id))->toBe([]);
})->with(fn () => apcCombinazioniB());

it('con il saldo a mano e l\'accordo senza una scelta il clic si ferma; l\'accordo si chiede solo con «Nel saldo» per le rate non pagate', function () {
    [$s, $accordo, $mano] = apcCasoB($this);
    $prima = chiFoto($s);
    $base = apcScelteB($s, $accordo, $mano, ['accordo' => 'nel_saldo', 'a_mano' => 'tieni', 'non_pagate' => 'nel_saldo']);
    foreach (['saldi', 'accordi'] as $manca) {
        apcGesto($this, $s, '', ['scelte' => array_diff_key($base, [$manca => 1])])->assertSessionHasErrors('rifiuto');
        expect(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::count())->toBe(0);
    }
    // Con «Restano» le rate non si portano: l'accordo non si chiede, e il saldo a mano sì (il riporto del conguaglio ci va sopra).
    apcGesto($this, $s, '', ['scelte' => array_diff_key(['rate_non_pagate' => 'restano'] + $base, ['accordi' => 1])])->assertSessionDoesntHaveErrors('rifiuto');
    expect(ChiusuraEsercizio::count())->toBe(1);
    // Il saldo a mano resta accanto al riporto del conguaglio: € −50,00 e € 100,00.
    expect(chiSaldi($s, 'bianchi'))->toBe([-5000, 10000]);
});

// --- I fondi --------------------------------------------------------------------------------------------------------------------------------

/** Una registrazione storica che tocca un fondo: la fattura del 2026 pagata dal fondo di riserva, come le fatture di prima della beta.19. */
function apsFondo(array $s, int $quante): array
{
    $conto = DB::table('conti_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'codice' => '10.99', 'nome' => 'Fondo di riserva', 'tipo' => 'attivo', 'categoria' => 'liquidita', 'created_at' => now(), 'updated_at' => now()]);
    \App\Models\Gestionale\Cassa::create(['condominio_id' => $s['c']->id, 'nome' => 'Fondo di riserva', 'tipo' => 'fondo', 'conto_contabile_id' => $conto, 'saldo_iniziale' => 100000, 'attiva' => true, 'sottotipo_fondo' => 'generico']);
    $ids = [];
    for ($i = 1; $i <= $quante; $i++) {
        $sc = DB::table('scritture_contabili')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e26']->id, 'gestione_id' => $s['g']->id, 'data_registrazione' => '2026-06-1' . $i,
            'data_competenza' => '2026-06-1' . $i, 'causale' => 'Dal fondo', 'tipo_movimento' => 'fattura_acquisto', 'numero_protocollo' => 'FONDO-' . $i, 'stato' => 'registrata', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$conto, 'dare'], [$s['giornale']['costi'], 'avere']] as [$id, $lato]) {
            DB::table('righe_scritture')->insert(['scrittura_id' => $sc, 'conto_contabile_id' => $id, 'tipo_riga' => $lato, 'importo' => 30000, 'created_at' => now(), 'updated_at' => now()]);
        }
        $ids[] = $sc;
    }

    return $ids;
}

it('con i fondi da riallineare «Approva» si ferma, per ogni riparto; dopo «Riallinea i fondi» passa', function (int $quante, ?bool $riparto, string $frase) {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => $riparto]);
    $scritture = apsFondo($s, $quante);
    $prima = chiFoto($s);
    $scelte = chiScelte($riparto === null ? ['riparto' => 'riporta'] : []);

    apcGesto($this, $s, '', ['scelte' => $scelte])->assertSessionHasErrors(['motivo_del_rifiuto' => 'fondi']);
    expect(session('errors')->first('rifiuto'))->toBe($frase)->and(chiFoto($s))->toEqual($prima)->and(ChiusuraEsercizio::count())->toBe(0)->and($s['e26']->fresh()->stato)->toBe(Esercizio::TERMINATO);

    // «Riallinea i fondi» dalla pagina dei giroconti: una rettifica per ogni registrazione, scritta oggi nel 2027 (l'esercizio in corso).
    $this->actingAs($this->user)->post(route('admin.gestionale.giroconti.riallinea', $s['c']))->assertSessionHasNoErrors()->assertRedirect();
    expect(DB::table('scritture_contabili')->whereIn('scrittura_padre_id', $scritture)->where('esercizio_id', $s['e27']->id)->count())->toBe($quante);

    apcApprova($this, $s, $scelte);
    $chiusura = ChiusuraEsercizio::where('esercizio_id', $s['e26']->id)->sole();
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)->and($chiusura->stato)->toBe($riparto === false ? ChiusuraEsercizio::RIPORTO_RINVIATO : ChiusuraEsercizio::APPROVATA)
        ->and(gdcNonTorna((int) $s['c']->id))->toBe([]);
    if ($riparto !== false) {
        expect(chiSaldi($s, 'bianchi'))->toBe([30000])->and(chiSaldi($s, 'rossi'))->toBe([10000]);
    }
})->with(['una registrazione, riparto approvato' => [1, true, 'Ci sono fondi da riallineare: 1 registrazione. Riallineali da «Giroconti», perché dopo non si scrive più nel 2026.'],
    'due registrazioni, riparto approvato' => [2, true, 'Ci sono fondi da riallineare: 2 registrazioni. Riallineali da «Giroconti», perché dopo non si scrive più nel 2026.'],
    'una registrazione, riparto no' => [1, false, 'Ci sono fondi da riallineare: 1 registrazione. Riallineali da «Giroconti», perché dopo non si scrive più nel 2026.'],
    'una registrazione, il verbale non lo dice' => [1, null, 'Ci sono fondi da riallineare: 1 registrazione. Riallineali da «Giroconti», perché dopo non si scrive più nel 2026.']]);
