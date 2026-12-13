<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.3, decisione 1274: una fattura con la spesa ordinaria oltre il preventivo ha il badge «Oltre il preventivo» e la frase «si approvano con il
 * rendiconto» finché il rendiconto del suo esercizio non è approvato. Dopo «Approva il …» il server dice «approvata con il rendiconto», con il giorno della
 * delibera; dopo «Annulla l'approvazione» torna com'era. Non si scrive niente nella fattura: lo dice lo stato dell'esercizio. L'elenco legge gli esercizi
 * con una lettura sola, qualunque sia il numero delle righe.
 *
 * Che cosa non copre: il badge e la frase a video (`columnsBadge.test.ts`, `FatturaShow…test.ts`, `BadgeOltreIlPreventivo.test.ts`).
 */

use App\Events\Gestionale\FatturaRegistrata;
use App\Models\Gestionale\FatturaPassiva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([FatturaRegistrata::class]);
});

function sarScena($test, int $fatture = 1): array
{
    $s = be52Condominio();
    be52Unita($s, 'A', 'ugo', $s['tabella'], 500.0);
    be52Unita($s, 'C', 'bice', $s['tabella'], 500.0);
    $s['pc'] = \App\Models\Gestionale\PianoConto::create(['condominio_id' => $s['c']->id, 'gestione_id' => $s['g']->id, 'nome' => 'Piano dei conti']);
    $s['pulizia'] = be52Voce($test, $s, $s['pc'], 'Pulizia scale', 'spesa', '100,00');
    $s['fornitore'] = be52Fornitore();
    $override = ['strada' => 'rendiconto', 'motivazione' => 'aumento ISTAT', 'importo_sforo' => 18680, 'strategia_rientro' => 'conguaglio_fine_anno', 'timestamp' => '2026-03-10T10:00:00Z'];
    for ($i = 1; $i <= $fatture; $i++) {
        $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['pulizia']->id, 286.80, [
            'dati_extra' => ['fiscal' => [], 'competenza' => null, 'override_budget' => $override],
        ], 'FT-'.$i))->assertSessionHasNoErrors();
    }

    return $s;
}

/** Il rendiconto approvato dall'assemblea: la versione approvata e l'esercizio approvato, come li lascia «Approva il …». */
function sarApprova(array $s, ?string $giorno = '2027-02-10'): void
{
    $id = DB::table('rendiconto_versioni')->insertGetId(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'numero' => 1, 'stato' => 'approvata', 'forma' => 1, 'cifre' => '{}',
        'calcolato_il' => now(), 'data_delibera' => $giorno, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'approvato']);
}

/** «Annulla l'approvazione»: la versione resta, annullata, e l'esercizio torna scrivibile. */
function sarAnnulla(array $s): void
{
    DB::table('rendiconto_versioni')->where('esercizio_id', $s['e']->id)->update(['stato' => 'annullata']);
    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'terminato']);
}

function sarElenco($test, array $s): array
{
    return $test->actingAs($test->user)->get(route('admin.gestionale.fatture.index', [$s['c']]))->assertOk()->viewData('page')['props']['fatture']['data'];
}

function sarRiga(array $righe, string $num): array
{
    return collect($righe)->firstWhere('numero_documento', $num);
}

it('prima dell\'approvazione: «Oltre il preventivo», non approvata; dopo: approvata con il rendiconto il giorno della delibera; dopo l\'annullo: com\'era', function () {
    $s = sarScena($this);

    $r = sarRiga(sarElenco($this, $s), 'FT-1');
    expect($r['oltre_il_preventivo'])->toBeTrue()->and($r['approvata_con_il_rendiconto'])->toBeFalse()->and($r['approvata_il'])->toBeNull();

    sarApprova($s);
    $r = sarRiga(sarElenco($this, $s), 'FT-1');
    expect($r['oltre_il_preventivo'])->toBeTrue()->and($r['approvata_con_il_rendiconto'])->toBeTrue()->and($r['approvata_il'])->toBe('10/02/2027');

    sarAnnulla($s);
    $r = sarRiga(sarElenco($this, $s), 'FT-1');
    expect($r['oltre_il_preventivo'])->toBeTrue()->and($r['approvata_con_il_rendiconto'])->toBeFalse()->and($r['approvata_il'])->toBeNull();

    // La fattura non è stata toccata.
    expect(FatturaPassiva::where('numero_documento', 'FT-1')->sole()->eSforoOrdinario())->toBeTrue();
});

it('senza il giorno della delibera: approvata, senza data; con l\'esercizio bloccato vale lo stesso', function () {
    $s = sarScena($this);
    sarApprova($s, null);
    $r = sarRiga(sarElenco($this, $s), 'FT-1');
    expect($r['approvata_con_il_rendiconto'])->toBeTrue()->and($r['approvata_il'])->toBeNull();

    DB::table('esercizi')->where('id', $s['e']->id)->update(['stato' => 'bloccato']);
    expect(sarRiga(sarElenco($this, $s), 'FT-1')['approvata_con_il_rendiconto'])->toBeTrue();
});

it('la pagina della fattura dice lo stesso: null prima, il giorno dopo l\'approvazione', function () {
    $s = sarScena($this);
    $f = FatturaPassiva::where('numero_documento', 'FT-1')->sole();
    $pagina = fn () => $this->actingAs($this->user)->get(route('admin.gestionale.fatture.show', [$s['c'], $f]))->assertOk()->viewData('page')['props']['approvazione_del_rendiconto'];

    expect($pagina())->toBeNull();
    sarApprova($s);
    expect($pagina())->toBe(['il' => '10/02/2027']);
    sarAnnulla($s);
    expect($pagina())->toBeNull();
});

it('una fattura senza sforo ordinario non è mai «approvata con il rendiconto»', function () {
    $s = sarScena($this);
    $this->actingAs($this->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $s['fornitore'], $s['pulizia']->id, 50.00, [], 'FT-DENTRO'))->assertSessionHasNoErrors();
    sarApprova($s);

    $r = sarRiga(sarElenco($this, $s), 'FT-DENTRO');
    expect($r['oltre_il_preventivo'])->toBeFalse()->and($r['approvata_con_il_rendiconto'])->toBeFalse();
});

it('le query sugli esercizi e sulle versioni dell\'elenco non crescono con le righe', function () {
    $conta = function (int $fatture) {
        $s = sarScena($this, $fatture);
        sarApprova($s);
        DB::flushQueryLog();
        DB::enableQueryLog();
        sarElenco($this, $s);
        $query = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        return ['rendiconto' => $query->filter(fn ($q) => str_contains($q, 'rendiconto_versioni'))->count(), 'tutte' => $query->count()];
    };
    $due = $conta(2);
    $sei = $conta(6);

    expect($due['rendiconto'])->toBe(1)->and($sei['rendiconto'])->toBe($due['rendiconto']);
});
