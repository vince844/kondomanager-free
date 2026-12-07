<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * La tabella «in due passaggi» (issue #75): la spesa si divide prima fra gli edifici e poi dentro ogni edificio con la sua tabella interna, e il
 * risultato si scrive sulle unità, in `quote_tabella`.
 *
 * Tre cose devono restare vere, e sono le tre parti di questo file:
 *
 * 1. **Il conto quadra.** Le unità di un edificio fanno esattamente il valore dell'edificio, a cinque decimali, anche quando la tabella interna è in
 *    terzi; e una spesa ripartita con la tabella scritta, con la funzione del motore, dà a ogni unità la cifra dei due passaggi fatti a mano, a meno di
 *    un centesimo, e il totale torna esatto.
 * 2. **I valori seguono ciò da cui vengono.** Cambiata una riga degli edifici o un millesimo di una tabella interna, la tabella si rifà nello stesso
 *    salvataggio, con una riga nel registro; a mano non si cambia.
 * 3. **Un edificio non pronto non regala la sua parte agli altri.** Non scrive unità, e la generazione del piano si ferma con il suo nome.
 */

use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Gestione;
use App\Models\RegistroModifica;
use App\Models\Tabella;
use App\Services\Tabelle\TabellaInDuePassaggi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function tdpUtente(): \App\Models\User
{
    Permission::firstOrCreate(['name' => 'Accesso pannello amministratore', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'Modifica condomini', 'guard_name' => 'web']);
    $utente = \App\Models\User::factory()->create();
    $utente->givePermissionTo('Accesso pannello amministratore', 'Modifica condomini');

    return $utente;
}

/** Un condominio con l'esercizio, la gestione e il piano dei conti che i middleware della rotta pretendono. @return array{0: Condominio, 1: int, 2: int} */
function tdpCondominio(): array
{
    $condominio = Condominio::factory()->create();
    DB::table('esercizi')->insert(['condominio_id' => $condominio->id, 'nome' => 'Esercizio 2026', 'stato' => 'aperto',
        'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);
    $gestioneId = DB::table('gestioni')->insertGetId(['condominio_id' => $condominio->id, 'nome' => 'Gestione Ordinaria', 'tipo' => 'ordinaria',
        'attiva' => true, 'created_at' => now(), 'updated_at' => now()]);
    $pianoContiId = DB::table('piani_conti')->insertGetId(['condominio_id' => $condominio->id, 'gestione_id' => $gestioneId, 'nome' => 'Piano dei conti 2026',
        'created_at' => now(), 'updated_at' => now()]);

    return [$condominio, $gestioneId, $pianoContiId];
}

function tdpTabella(Condominio $condominio, string $nome): Tabella
{
    return Tabella::create(['condominio_id' => $condominio->id, 'nome' => $nome, 'tipo' => 'standard', 'quota' => 'millesimi',
        'numero_decimali' => 2, 'attiva' => true, 'data_inizio' => now()]);
}

/**
 * Un edificio: la palazzina, le sue unità e la sua tabella interna con i millesimi dati (`null` = non compilato).
 *
 * @param  list<string|int|float|null>  $millesimi
 * @return array{palazzina: int, tabella: Tabella, unita: list<int>}
 */
function tdpEdificio(Condominio $condominio, string $nome, array $millesimi): array
{
    $palazzina = DB::table('palazzine')->insertGetId(['condominio_id' => $condominio->id, 'name' => $nome, 'created_at' => now(), 'updated_at' => now()]);
    $tabella = tdpTabella($condominio, 'Proprietà — ' . $nome);
    $unita = [];
    foreach ($millesimi as $i => $valore) {
        $unita[] = $id = DB::table('immobili')->insertGetId(['condominio_id' => $condominio->id, 'palazzina_id' => $palazzina,
            'codice_immobile' => 'U' . uniqid(), 'nome' => 'Appartamento ' . ($i + 1), 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $id, 'valore' => $valore, 'created_at' => now(), 'updated_at' => now()]);
    }

    return ['palazzina' => $palazzina, 'tabella' => $tabella, 'unita' => $unita];
}

/** Scrive le righe del primo passaggio senza passare dalla pagina. @param list<array{0: array, 1: string|int|null, 2?: bool}> $righe */
function tdpInDuePassaggi(Tabella $tabella, array $righe): Tabella
{
    foreach ($righe as $riga) {
        DB::table('tabelle_primo_passaggio')->insert(['tabella_id' => $tabella->id, 'palazzina_id' => $riga[0]['palazzina'],
            'tabella_interna_id' => ($riga[2] ?? true) ? $riga[0]['tabella']->id : null, 'valore' => $riga[1], 'created_at' => now(), 'updated_at' => now()]);
    }
    $tabella->forceFill(['formazione' => Tabella::DUE_PASSAGGI])->save();

    return $tabella->refresh();
}

/** I valori scritti in `quote_tabella`, per unità. @return array<int, string> */
function tdpValori(Tabella $tabella): array
{
    return DB::table('quote_tabella')->where('tabella_id', $tabella->id)->orderBy('immobile_id')->pluck('valore', 'immobile_id')
        ->map(fn ($v) => $v === null ? null : number_format((float) $v, 5, '.', ''))->all();
}

/*
|--------------------------------------------------------------------------
| 1. Il conto quadra
|--------------------------------------------------------------------------
*/

it('scrive su ogni unità il valore dell\'edificio per il suo millesimo interno, diviso il totale interno', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $d = tdpEdificio($condominio, 'Edificio D', ['94.91', '95.97', '809.12']);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86], [$d, 161]]);

    TabellaInDuePassaggi::ricalcola($tabella);

    expect(tdpValori($tabella))->toBe([
        $a['unita'][0] => '51.60000',   // 86 × 600 / 1000
        $a['unita'][1] => '34.40000',   // 86 × 400 / 1000
        $d['unita'][0] => '15.28051',   // 161 × 94,91 / 1000
        $d['unita'][1] => '15.45117',   // 161 × 95,97 / 1000
        $d['unita'][2] => '130.26832',  // 161 × 809,12 / 1000
    ]);
});

it('le unità di un edificio fanno esattamente il valore dell\'edificio, anche con una tabella interna in terzi', function () {
    [$condominio] = tdpCondominio();
    $terzi = tdpEdificio($condominio, 'Edificio B', ['333.33', '333.33', '333.33']);
    $settimi = tdpEdificio($condominio, 'Edificio C', [1, 1, 1, 1, 1, 1, 1]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$terzi, 108], [$settimi, '43.5']]);

    TabellaInDuePassaggi::ricalcola($tabella);
    $valori = tdpValori($tabella);
    $somma = fn (array $unita) => array_reduce($unita, fn (string $s, int $id) => bcadd($s, $valori[$id], 5), '0');

    expect($somma($terzi['unita']))->toBe('108.00000')
        ->and($somma($settimi['unita']))->toBe('43.50000')
        // 43,5 / 7 = 6,2142857…: sette unità a 6,21428 fanno 43,49996, sette a 6,21429 fanno 43,50003. I quattro centomillesimi che mancano
        // vanno a quattro unità (a pari resto, a quelle con l'id più basso), e l'edificio fa 43,50000.
        ->and(array_map(fn (int $id) => $valori[$id], $settimi['unita']))->toBe(['6.21429', '6.21429', '6.21429', '6.21429', '6.21428', '6.21428', '6.21428'])
        ->and(bcadd($somma($terzi['unita']), $somma($settimi['unita']), 5))->toBe('151.50000');
});

it('una spesa ripartita con la tabella scritta dà a ogni unità la cifra dei due passaggi fatti a mano, al centesimo, e il totale torna', function () {
    [$condominio] = tdpCondominio();
    // La tabella fra gli edifici della issue #75, con tabelle interne di forme diverse: in terzi, a parti uguali, con decimali, con uno zero.
    $forme = [
        [86, [600, 400]], [108, ['333.33', '333.33', '333.33']], [108, [125, 125, 125, 125, 125, 125, 125, 125]], [161, ['94.91', '95.97', '809.12']],
        [85, [250, 250, 250, 250]], [86, ['67.455', '67.455', '68.098', '797.002']], [43, [1000]], [107, [500, 0, 500]], [162, ['66.667', '66.667', '866.671']],
        [54, [1, 2, 3, 4]],
    ];
    $edifici = [];
    foreach ($forme as $i => [$valore, $millesimi]) {
        $edifici[] = [tdpEdificio($condominio, 'Edificio ' . chr(65 + $i), $millesimi), $valore];
    }
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), $edifici);
    TabellaInDuePassaggi::ricalcola($tabella);
    $valori = array_map('floatval', tdpValori($tabella));

    expect(round(array_sum($valori), 5))->toBe(1000.0);

    foreach ([132_00, 1_10, 12_345_67, 100_000_01, 7] as $importo) {
        // Il motore: pesi `valore / somma dei valori`, e i centesimi che avanzano ai resti maggiori.
        $pesi = array_map(fn (float $v) => $v / array_sum($valori), $valori);
        $quote = MoneyHelper::distribuisciPesiNormalizzati($pesi, $importo);

        expect(array_sum($quote))->toBe($importo);

        foreach ($edifici as [$edificio, $valoreEdificio]) {
            $interni = DB::table('quote_tabella')->where('tabella_id', $edificio['tabella']->id)->pluck('valore', 'immobile_id')->map(fn ($v) => (float) $v);
            $parteEdificio = 0;
            foreach ($edificio['unita'] as $id) {
                $aMano = $importo * $valoreEdificio / 1000 * $interni[$id] / $interni->sum();
                expect(abs($quote[$id] - $aMano))->toBeLessThan(1.0, "unità {$id}, importo {$importo}");
                $parteEdificio += $quote[$id];
            }
            // L'edificio: la sua parte esatta spesso non è un numero intero di centesimi (108 ‰ di € 132,00 sono 1.425,6 centesimi), e il motore dà i
            // centesimi che avanzano ai resti maggiori di **tutte** le unità, non edificio per edificio. Lo scarto dell'edificio resta quindi sotto un
            // centesimo per unità: è lo stesso scarto di una tabella scritta a mano, non uno in più dei due passaggi.
            expect(abs($parteEdificio - $importo * $valoreEdificio / 1000))->toBeLessThan((float) count($edificio['unita']), "edificio di valore {$valoreEdificio}, importo {$importo}");
        }
    }
});

it('dice da dove viene il valore di ogni unità: l\'edificio, il suo valore, il millesimo e il totale interno', function () {
    [$condominio] = tdpCondominio();
    $d = tdpEdificio($condominio, 'Edificio D', ['94.91', '905.09']);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$d, 161]]);

    expect(TabellaInDuePassaggi::calcola($tabella)[$d['unita'][0]])->toBe([
        'valore' => '15.28051',
        'passaggi' => [['edificio' => 'Edificio D', 'valore_edificio' => '161.00000', 'millesimo' => '94.91000', 'totale_interno' => '1000.00000']],
    ]);
});

/*
|--------------------------------------------------------------------------
| 2. I valori seguono ciò da cui vengono
|--------------------------------------------------------------------------
*/

it('salvare gli edifici segna la tabella in due passaggi e scrive le unità, con una riga nel registro', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $b = tdpEdificio($condominio, 'Edificio B', [500, 500]);
    $tabella = tdpTabella($condominio, 'Millesimi complesso');
    $primaDelRegistro = RegistroModifica::query()->max('id') ?? 0;

    $this->actingAs(tdpUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), ['edifici' => [
            ['palazzina_id' => $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $a['tabella']->id],
            ['palazzina_id' => $b['palazzina'], 'valore' => '108', 'tabella_interna_id' => $b['tabella']->id],
        ]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.gestionale.tabelle.edifici.index', [$condominio->id, $tabella->id]));

    expect($tabella->refresh()->inDuePassaggi())->toBeTrue()
        ->and(tdpValori($tabella))->toBe([$a['unita'][0] => '51.60000', $a['unita'][1] => '34.40000', $b['unita'][0] => '54.00000', $b['unita'][1] => '54.00000'])
        ->and(RegistroModifica::query()->where('id', '>', $primaDelRegistro)->where('riepilogo', 'like', '%in due passaggi «Millesimi complesso» ricalcolati%')->count())->toBe(1);
});

it('cambiato un millesimo di una tabella interna, la tabella in due passaggi si rifà nello stesso salvataggio', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86]]);
    TabellaInDuePassaggi::ricalcola($tabella);
    $quote = DB::table('quote_tabella')->where('tabella_id', $a['tabella']->id)->pluck('id', 'immobile_id');

    $this->actingAs(tdpUtente())
        ->put(route('admin.gestionale.tabelle.quote.update', [$condominio->id, $a['tabella']->id]), ['quote' => [
            ['id' => $quote[$a['unita'][0]], 'immobile' => ['id' => $a['unita'][0]], 'valore' => '750'],
            ['id' => $quote[$a['unita'][1]], 'immobile' => ['id' => $a['unita'][1]], 'valore' => '250'],
        ]])
        ->assertSessionHasNoErrors();

    expect(tdpValori($tabella))->toBe([$a['unita'][0] => '64.50000', $a['unita'][1] => '21.50000']);
});

it('un ricalcolo che non cambia niente non scrive nel registro', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86]]);
    TabellaInDuePassaggi::ricalcola($tabella);
    $primaDelRegistro = RegistroModifica::query()->max('id') ?? 0;

    expect(TabellaInDuePassaggi::ricalcola($tabella))->toBe(0)
        ->and(RegistroModifica::query()->where('id', '>', $primaDelRegistro)->count())->toBe(0);
});

it('i millesimi di una tabella in due passaggi non si cambiano a mano, nemmeno con una richiesta scritta a mano', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86]]);
    TabellaInDuePassaggi::ricalcola($tabella);

    $this->actingAs(tdpUtente())
        ->from(route('admin.gestionale.tabelle.quote.index', [$condominio->id, $tabella->id]))
        ->put(route('admin.gestionale.tabelle.quote.update', [$condominio->id, $tabella->id]), ['quote' => [
            ['id' => null, 'immobile' => ['id' => $a['unita'][0]], 'valore' => '1000'],
        ]])
        ->assertRedirect(route('admin.gestionale.tabelle.quote.index', [$condominio->id, $tabella->id]));

    expect(tdpValori($tabella))->toBe([$a['unita'][0] => '51.60000', $a['unita'][1] => '34.40000']);
});

it('la pagina delle quote di una tabella in due passaggi porta il calcolo accanto a ogni unità', function () {
    [$condominio] = tdpCondominio();
    $d = tdpEdificio($condominio, 'Edificio D', ['94.91', '905.09']);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$d, 161]]);
    TabellaInDuePassaggi::ricalcola($tabella);

    $this->actingAs(tdpUtente())->withoutVite()
        ->get(route('admin.gestionale.tabelle.quote.index', [$condominio->id, $tabella->id]))
        ->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $pagina) => $pagina
            ->where('tabella.formazione', 'due_passaggi')
            ->where('due_passaggi.calcolo.' . $d['unita'][0], 'Edificio D 161 × 94,91 / 1.000')
            ->where('due_passaggi.non_pronti', []));

    // Una tabella a mano non porta niente di tutto questo.
    $this->actingAs(tdpUtente())->withoutVite()
        ->get(route('admin.gestionale.tabelle.quote.index', [$condominio->id, $d['tabella']->id]))
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $pagina) => $pagina->where('due_passaggi', null));
});

it('una tabella con dei millesimi scritti a mano non diventa in due passaggi senza dirlo', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $tabella = tdpTabella($condominio, 'Millesimi complesso');
    DB::table('quote_tabella')->insert(['tabella_id' => $tabella->id, 'immobile_id' => $a['unita'][0], 'valore' => 999, 'created_at' => now(), 'updated_at' => now()]);
    $richiesta = ['edifici' => [['palazzina_id' => $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $a['tabella']->id]]];

    $this->actingAs(tdpUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), $richiesta)
        ->assertSessionHasErrors('sostituisci');
    expect($tabella->refresh()->inDuePassaggi())->toBeFalse()
        ->and(tdpValori($tabella))->toBe([$a['unita'][0] => '999.00000']);

    $this->actingAs(tdpUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), $richiesta + ['sostituisci' => true])
        ->assertSessionHasNoErrors();
    expect(tdpValori($tabella))->toBe([$a['unita'][0] => '51.60000', $a['unita'][1] => '34.40000']);
});

it('la tabella interna di un edificio è una tabella a mano di questo condominio, e non la tabella stessa', function () {
    [$condominio] = tdpCondominio();
    [$altro] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $diUnAltro = tdpEdificio($altro, 'Edificio Z', [1000]);
    $tabella = tdpTabella($condominio, 'Millesimi complesso');
    $prova = fn (int $interna, ?int $palazzina = null) => $this->actingAs(tdpUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), ['edifici' => [
            ['palazzina_id' => $palazzina ?? $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $interna],
        ]]);

    $prova($tabella->id)->assertSessionHasErrors('edifici.0.tabella_interna_id');
    $prova($diUnAltro['tabella']->id)->assertSessionHasErrors('edifici.0.tabella_interna_id');
    $prova($a['tabella']->id, $diUnAltro['palazzina'])->assertSessionHasErrors('edifici.0.palazzina_id');

    expect($tabella->refresh()->inDuePassaggi())->toBeFalse();
});

it('la tabella interna di un edificio non si elimina da sotto la tabella che la usa', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86]]);

    $this->actingAs(tdpUtente())
        ->delete(route('admin.gestionale.tabelle.destroy', [$condominio->id, $a['tabella']->id]));

    expect(Tabella::query()->whereKey($a['tabella']->id)->exists())->toBeTrue();
});

it('«Torna a mano» toglie gli edifici e lascia i millesimi delle unità come sono', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86]]);
    TabellaInDuePassaggi::ricalcola($tabella);

    $this->actingAs(tdpUtente())
        ->delete(route('admin.gestionale.tabelle.edifici.destroy', [$condominio->id, $tabella->id]))
        ->assertRedirect(route('admin.gestionale.tabelle.quote.index', [$condominio->id, $tabella->id]));

    expect($tabella->refresh()->inDuePassaggi())->toBeFalse()
        ->and(DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->count())->toBe(0)
        ->and(tdpValori($tabella))->toBe([$a['unita'][0] => '51.60000', $a['unita'][1] => '34.40000']);
});

/*
|--------------------------------------------------------------------------
| 3. Un edificio non pronto non regala la sua parte agli altri
|--------------------------------------------------------------------------
*/

it('un edificio senza tabella interna, o con un millesimo non compilato, non scrive nessuna unità e si dice perché', function () {
    [$condominio] = tdpCondominio();
    $pronto = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $senza = tdpEdificio($condominio, 'Edificio B', [500, 500]);
    $aMeta = tdpEdificio($condominio, 'Edificio C', [500, null]);
    $vuota = tdpEdificio($condominio, 'Edificio D', []);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$pronto, 86], [$senza, 108, false], [$aMeta, 108], [$vuota, 161]]);

    TabellaInDuePassaggi::ricalcola($tabella);

    expect(tdpValori($tabella))->toBe([$pronto['unita'][0] => '51.60000', $pronto['unita'][1] => '34.40000'])
        ->and(TabellaInDuePassaggi::incompleti($tabella))->toBe([
            ['palazzina_id' => $senza['palazzina'], 'edificio' => 'Edificio B', 'motivo' => 'non ha una tabella interna'],
            ['palazzina_id' => $aMeta['palazzina'], 'edificio' => 'Edificio C', 'motivo' => 'ha la tabella interna «Proprietà — Edificio C» con un millesimo non compilato'],
            ['palazzina_id' => $vuota['palazzina'], 'edificio' => 'Edificio D', 'motivo' => 'ha la tabella interna «Proprietà — Edificio D» senza unità'],
        ]);
});

it('quando l\'edificio diventa pronto le sue unità entrano, e quando smette di esserlo escono', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, null]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86]]);

    TabellaInDuePassaggi::ricalcola($tabella);
    expect(tdpValori($tabella))->toBe([]);

    DB::table('quote_tabella')->where('tabella_id', $a['tabella']->id)->whereNull('valore')->update(['valore' => 400]);
    TabellaInDuePassaggi::ricalcolaChiUsa($a['tabella']);
    expect(tdpValori($tabella))->toBe([$a['unita'][0] => '51.60000', $a['unita'][1] => '34.40000']);

    DB::table('quote_tabella')->where('tabella_id', $a['tabella']->id)->where('immobile_id', $a['unita'][1])->update(['valore' => null]);
    TabellaInDuePassaggi::ricalcolaChiUsa($a['tabella']);
    expect(tdpValori($tabella))->toBe([]);
});

it('la generazione del piano si ferma con il nome dell\'edificio, solo se la tabella ripartisce una voce della gestione', function () {
    [$condominio, $gestioneId, $pianoContiId] = tdpCondominio();
    $pronto = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $senza = tdpEdificio($condominio, 'Edificio B', [500, 500]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$pronto, 86], [$senza, 108, false]]);
    $gestione = Gestione::findOrFail($gestioneId);

    // Nessuna voce la usa: la tabella zoppa non ferma niente.
    expect(TabellaInDuePassaggi::fermoDellaGenerazione($gestione))->toBeNull();

    $voce = DB::table('conti')->insertGetId(['piano_conto_id' => $pianoContiId, 'nome' => 'Manutenzione del verde', 'tipo' => 'spesa', 'importo' => 132000,
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('conto_tabella_millesimale')->insert(['conto_id' => $voce, 'tabella_id' => $tabella->id, 'coefficiente' => 100, 'created_at' => now(), 'updated_at' => now()]);

    expect(TabellaInDuePassaggi::fermoDellaGenerazione($gestione))
        ->toContain('Il piano non si genera')
        ->toContain('nella tabella «Millesimi complesso» l\'edificio «Edificio B» non ha una tabella interna')
        ->not->toContain('Edificio A');

    // Scelta la tabella interna, il fermo cade.
    DB::table('tabelle_primo_passaggio')->where('palazzina_id', $senza['palazzina'])->update(['tabella_interna_id' => $senza['tabella']->id]);
    expect(TabellaInDuePassaggi::fermoDellaGenerazione($gestione))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| 4. Le parti uguali provvisorie
|--------------------------------------------------------------------------
*/

it('«parti uguali, in via provvisoria» crea la tabella interna dell\'edificio, la sceglie nella sua riga e rifà le unità', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $c = tdpEdificio($condominio, 'Edificio C', [null, null, null]);
    $tabella = tdpInDuePassaggi(tdpTabella($condominio, 'Millesimi complesso'), [[$a, 86], [$c, 161, false]]);
    TabellaInDuePassaggi::ricalcola($tabella);
    $primaDelRegistro = RegistroModifica::query()->max('id') ?? 0;

    $this->actingAs(tdpUtente())
        ->post(route('admin.gestionale.tabelle.edifici.parti-uguali', [$condominio->id, $tabella->id, $c['palazzina']]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.gestionale.tabelle.edifici.index', [$condominio->id, $tabella->id]));

    $provvisoria = Tabella::query()->where('palazzina_id', $c['palazzina'])->where('provvisoria', true)->sole();
    expect($provvisoria->nome)->toBe('Proprietà — Edificio C (provvisoria, parti uguali)')
        ->and(DB::table('quote_tabella')->where('tabella_id', $provvisoria->id)->orderBy('immobile_id')->pluck('valore')->map(fn ($v) => (float) $v)->all())
        ->toBe([333.33, 333.33, 333.34])
        ->and((int) DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->where('palazzina_id', $c['palazzina'])->value('tabella_interna_id'))
        ->toBe($provvisoria->id)
        ->and(TabellaInDuePassaggi::incompleti($tabella))->toBe([])
        ->and(round(array_sum(array_map('floatval', array_intersect_key(tdpValori($tabella), array_flip($c['unita'])))), 5))->toBe(161.0)
        // Nel registro: i millesimi della tabella provvisoria, e il ricalcolo della tabella in due passaggi con il perché.
        ->and(RegistroModifica::query()->where('id', '>', $primaDelRegistro)
            ->where('riepilogo', 'Millesimi in parti uguali, in via provvisoria, fra 3 unità di «Edificio C»')->count())->toBe(1)
        ->and(RegistroModifica::query()->where('id', '>', $primaDelRegistro)
            ->where('riepilogo', 'like', '%«Millesimi complesso» ricalcolati (parti uguali provvisorie per Edificio C)%')->count())->toBe(1);
});

it('le parti uguali provvisorie lasciano fuori le pertinenze di un\'unità del condominio e le unità non attive, non quelle di un\'unità esterna', function () {
    [$condominio] = tdpCondominio();
    $c = tdpEdificio($condominio, 'Edificio C', [null, null]);
    $box = DB::table('tipologie_immobili')->insertGetId(['nome' => 'Box di prova', 'categoria' => 'pertinenza', 'created_at' => now(), 'updated_at' => now()]);
    $nuova = fn (array $campi) => DB::table('immobili')->insertGetId($campi + ['condominio_id' => $condominio->id, 'palazzina_id' => $c['palazzina'],
        'codice_immobile' => 'U' . uniqid(), 'nome' => 'Altro', 'attivo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $nuova(['tipologia_id' => $box]);
    $nuova(['pertinenza_di_immobile_id' => $c['unita'][0]]);
    $nuova(['attivo' => false]);
    // Il box di un'unità che sta in un altro condominio: qui nessuno paga per lui, e prende la sua parte come un appartamento.
    $esterno = $nuova(['tipologia_id' => $box, 'pertinenza_di_esterna' => 'Condominio Aurora, int. 4']);
    $tabella = tdpTabella($condominio, 'Millesimi complesso');

    $this->actingAs(tdpUtente())
        ->post(route('admin.gestionale.tabelle.edifici.parti-uguali', [$condominio->id, $tabella->id, $c['palazzina']]))
        ->assertSessionHasNoErrors();

    $provvisoria = Tabella::query()->where('palazzina_id', $c['palazzina'])->where('provvisoria', true)->sole();
    expect(DB::table('quote_tabella')->where('tabella_id', $provvisoria->id)->orderBy('immobile_id')->pluck('valore', 'immobile_id')->map(fn ($v) => (float) $v)->all())
        ->toBe([$c['unita'][0] => 333.33, $c['unita'][1] => 333.33, $esterno => 333.34])
        // La tabella non è ancora in due passaggi: la tabella interna nasce, ma le righe degli edifici si scrivono salvando la pagina.
        ->and($tabella->refresh()->inDuePassaggi())->toBeFalse()
        ->and(DB::table('tabelle_primo_passaggio')->where('tabella_id', $tabella->id)->count())->toBe(0);
});

it('le parti uguali provvisorie chiedono «Modifica condomini» e un edificio di questo condominio', function () {
    [$condominio] = tdpCondominio();
    [$altro] = tdpCondominio();
    $c = tdpEdificio($condominio, 'Edificio C', [null]);
    $fuori = tdpEdificio($altro, 'Edificio X', [null]);
    $tabella = tdpTabella($condominio, 'Millesimi complesso');
    $amministratore = tdpUtente();
    $soloLettura = \App\Models\User::factory()->create();
    $soloLettura->givePermissionTo('Accesso pannello amministratore');

    $this->actingAs($soloLettura)
        ->post(route('admin.gestionale.tabelle.edifici.parti-uguali', [$condominio->id, $tabella->id, $c['palazzina']]))
        ->assertForbidden();
    $this->actingAs($amministratore)
        ->post(route('admin.gestionale.tabelle.edifici.parti-uguali', [$condominio->id, $tabella->id, $fuori['palazzina']]))
        ->assertNotFound();

    expect(Tabella::query()->where('provvisoria', true)->count())->toBe(0);
});

it('il segno «provvisoria» resta se la tabella si rinomina, e la pagina degli edifici lo legge dalla colonna', function () {
    [$condominio] = tdpCondominio();
    $c = tdpEdificio($condominio, 'Edificio C', [null, null]);
    $tabella = tdpTabella($condominio, 'Millesimi complesso');
    $utente = tdpUtente();
    $this->actingAs($utente)->post(route('admin.gestionale.tabelle.edifici.parti-uguali', [$condominio->id, $tabella->id, $c['palazzina']]));
    $provvisoria = Tabella::query()->where('provvisoria', true)->sole();
    $provvisoria->update(['nome' => 'Palazzina C']);

    $this->actingAs($utente)->get(route('admin.gestionale.tabelle.edifici.index', [$condominio->id, $tabella->id]))
        ->assertInertia(fn ($pagina) => $pagina->where('interne', fn ($interne) => collect($interne)
            ->contains(fn ($t) => $t['id'] === $provvisoria->id && $t['nome'] === 'Palazzina C' && $t['provvisoria'] === true)));
});

it('salvati gli edifici, il messaggio verde dice il ricalcolo e non ripete gli edifici non pronti', function () {
    [$condominio] = tdpCondominio();
    $a = tdpEdificio($condominio, 'Edificio A', [600, 400]);
    $c = tdpEdificio($condominio, 'Edificio C', [null]);
    $tabella = tdpTabella($condominio, 'Millesimi complesso');

    $this->actingAs(tdpUtente())
        ->put(route('admin.gestionale.tabelle.edifici.update', [$condominio->id, $tabella->id]), ['edifici' => [
            ['palazzina_id' => $a['palazzina'], 'valore' => '86', 'tabella_interna_id' => $a['tabella']->id],
            ['palazzina_id' => $c['palazzina'], 'valore' => '161', 'tabella_interna_id' => null],
        ]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('message', fn ($m) => ($m['message'] ?? null) === 'Edifici salvati: i millesimi delle unità sono stati ricalcolati.');
});
