<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Dopo lo storno la stessa fattura si registra di nuovo, con lo stesso numero e la stessa data.
 *
 * L'indice unico delle fatture conta solo i documenti vivi: la fattura stornata e la nota dello storno hanno in `chiave_storno` il proprio id e non
 * occupano più il numero. Il doppio invio dello stesso documento vivo resta fermo. Eliminare la nota dello storno riporta in vita la fattura di prima:
 * se nel frattempo è stata registrata di nuovo, l'eliminazione si rifiuta e dice che cosa fare.
 *
 * Tutto dalle rotte, come l'amministratore; cifre tonde con IVA 0. Cosa resta scoperto: MySQL (la suite gira su SQLite: l'indice è un indice unico
 * ordinario, senza NULL, e si comporta allo stesso modo sui due motori).
 */

use App\Models\Gestionale\FatturaPassiva;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

function srnRegistra($test, array $s, \App\Models\Fornitore $f, string $num, array $extra = [])
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.fatture.store', [$s['c']]), be52PayloadFattura($s, $f, $s['spesa']->id, 300.00, $extra, $num));
}

function srnStorna($test, array $s, FatturaPassiva $ft)
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.fatture.storno', [$s['c'], $ft]))->assertRedirect();
}

it('la fattura stornata si registra di nuovo con lo stesso numero e la stessa data, e il doppio invio resta fermo', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();

    srnRegistra($this, $s, $f, 'FT-45')->assertSessionHasNoErrors();
    $prima = FatturaPassiva::where('numero_documento', 'FT-45')->firstOrFail();
    srnStorna($this, $s, $prima);
    expect(be52Flash()['type'] ?? null)->toBe('success');

    srnRegistra($this, $s, $f, 'FT-45')->assertSessionHasNoErrors();
    expect(FatturaPassiva::where('numero_documento', 'FT-45')->count())->toBe(2);

    $nuova = FatturaPassiva::where('numero_documento', 'FT-45')->where('id', '!=', $prima->id)->firstOrFail();
    $nota = FatturaPassiva::find($prima->fresh()->dati_extra['stornata_da_id']);
    expect((int) $prima->fresh()->chiave_storno)->toBe($prima->id)
        ->and((int) $nota->chiave_storno)->toBe($nota->id)
        ->and((int) $nuova->chiave_storno)->toBe(0);

    // Il doppio invio dello stesso documento vivo: fermo, con il messaggio accanto al numero.
    srnRegistra($this, $s, $f, 'FT-45');
    expect(be52Errori()['numero_documento'][0] ?? null)->toContain('Esiste già una fattura di questo fornitore');
    expect(FatturaPassiva::where('numero_documento', 'FT-45')->count())->toBe(2);
});

it('la fattura registrata di nuovo si storna di nuovo lo stesso giorno, e poi si registra una terza volta', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();

    srnRegistra($this, $s, $f, 'FT-46')->assertSessionHasNoErrors();
    srnStorna($this, $s, FatturaPassiva::where('numero_documento', 'FT-46')->firstOrFail());
    srnRegistra($this, $s, $f, 'FT-46')->assertSessionHasNoErrors();
    $seconda = FatturaPassiva::where('numero_documento', 'FT-46')->where('stato_pagamento', '!=', 'stornata')->firstOrFail();

    srnStorna($this, $s, $seconda);
    expect(be52Flash()['type'] ?? null)->toBe('success');
    expect(DB::table('fatture_passive')->where('numero_documento', 'STORNO-FT-46')->count())->toBe(2);

    srnRegistra($this, $s, $f, 'FT-46')->assertSessionHasNoErrors();
    expect(FatturaPassiva::where('numero_documento', 'FT-46')->where('stato_pagamento', '!=', 'stornata')->count())->toBe(1);
});

it('eliminare la nota dello storno quando la fattura è stata registrata di nuovo si rifiuta e dice che cosa fare', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();

    srnRegistra($this, $s, $f, 'FT-47')->assertSessionHasNoErrors();
    $prima = FatturaPassiva::where('numero_documento', 'FT-47')->firstOrFail();
    srnStorna($this, $s, $prima);
    $nota = FatturaPassiva::find($prima->fresh()->dati_extra['stornata_da_id']);
    srnRegistra($this, $s, $f, 'FT-47')->assertSessionHasNoErrors();

    $motivo = $nota->fresh()->motivoBloccoEliminazione();
    expect($motivo)->toContain('n. FT-47 del 10/03/2026')
        ->toContain('registrata di nuovo')
        ->toContain('elimina o storna prima quella registrata dopo');

    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$s['c'], $nota]))->assertRedirect();
    expect(be52Flash()['type'] ?? null)->toBe('error');
    expect(FatturaPassiva::find($nota->id))->not->toBeNull()
        ->and($prima->fresh()->stato_pagamento->value)->toBe('stornata');
});

it('eliminare la nota dello storno senza una registrazione nuova riporta in vita la fattura, che torna a occupare il suo numero', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();

    srnRegistra($this, $s, $f, 'FT-48')->assertSessionHasNoErrors();
    $prima = FatturaPassiva::where('numero_documento', 'FT-48')->firstOrFail();
    srnStorna($this, $s, $prima);
    $nota = FatturaPassiva::find($prima->fresh()->dati_extra['stornata_da_id']);
    expect($nota->motivoBloccoEliminazione())->toBeNull();

    $this->actingAs($this->user)->delete(route('admin.gestionale.fatture.destroy', [$s['c'], $nota]))->assertRedirect();
    expect(FatturaPassiva::find($nota->id))->toBeNull();
    $viva = $prima->fresh();
    expect($viva->stato_pagamento->value)->toBe('aperta')
        ->and((int) $viva->chiave_storno)->toBe(0);

    // Tornata viva, ferma di nuovo il doppione.
    srnRegistra($this, $s, $f, 'FT-48');
    expect(be52Errori()['numero_documento'][0] ?? null)->toContain('Esiste già una fattura di questo fornitore');
});

it('una nota di credito del fornitore resta vincolata al suo numero: non è uno storno', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();
    $nota = ['tipo_documento' => 'nota_credito'];

    srnRegistra($this, $s, $f, 'NC-9', $nota)->assertSessionHasNoErrors();
    expect((int) FatturaPassiva::where('numero_documento', 'NC-9')->value('chiave_storno'))->toBe(0);
    srnRegistra($this, $s, $f, 'NC-9', $nota);
    expect(FatturaPassiva::where('numero_documento', 'NC-9')->count())->toBe(1);
});

it('lo stesso documento su un altro condominio passa come prima', function () {
    $s = be52Scenario($this);
    $altro = be52Scenario($this);
    $f = be52Fornitore();

    srnRegistra($this, $s, $f, 'FT-49')->assertSessionHasNoErrors();
    srnRegistra($this, $altro, $f, 'FT-49')->assertSessionHasNoErrors();
    expect(FatturaPassiva::where('numero_documento', 'FT-49')->count())->toBe(2);
});

it('la migrazione segna le fatture stornate e le note dello storno già scritte, anche le note vecchie senza la loro chiave', function () {
    $s = be52Scenario($this);
    $f = be52Fornitore();

    srnRegistra($this, $s, $f, 'FT-50')->assertSessionHasNoErrors();
    $prima = FatturaPassiva::where('numero_documento', 'FT-50')->firstOrFail();
    srnStorna($this, $s, $prima);
    $nota = FatturaPassiva::find($prima->fresh()->dati_extra['stornata_da_id']);
    srnRegistra($this, $s, $f, 'FT-51')->assertSessionHasNoErrors();
    $viva = FatturaPassiva::where('numero_documento', 'FT-51')->firstOrFail();

    // I dati come li ha scritti la versione di prima: tutto a 0, e la nota più vecchia senza `nota_storno`.
    $extraNota = $nota->dati_extra;
    unset($extraNota['nota_storno']);
    DB::table('fatture_passive')->update(['chiave_storno' => 0]);
    DB::table('fatture_passive')->where('id', $nota->id)->update(['dati_extra' => json_encode($extraNota)]);

    $migrazione = require database_path('migrations/2026_11_28_220000_add_chiave_storno_to_fatture_passive.php');
    $migrazione->up();
    $migrazione->up();

    expect((int) $prima->fresh()->chiave_storno)->toBe($prima->id)
        ->and((int) $nota->fresh()->chiave_storno)->toBe($nota->id)
        ->and((int) $viva->fresh()->chiave_storno)->toBe(0);

    srnRegistra($this, $s, $f, 'FT-50')->assertSessionHasNoErrors();
    expect(FatturaPassiva::where('numero_documento', 'FT-50')->count())->toBe(2);
});

it('la migrazione interrotta dopo la colonna, o fra i due indici, si riprende e lascia l\'indice dei soli documenti vivi', function () {
    $migrazione = require database_path('migrations/2026_11_28_220000_add_chiave_storno_to_fatture_passive.php');
    $stato = fn () => [
        'colonna' => \Illuminate\Support\Facades\Schema::hasColumn('fatture_passive', 'chiave_storno'),
        'indici' => collect(\Illuminate\Support\Facades\Schema::getIndexes('fatture_passive'))->filter(fn ($i) => str_starts_with($i['name'], 'unique_ft'))
            ->mapWithKeys(fn ($i) => [$i['name'] => implode(',', $i['columns'])])->sortKeys()->all(),
    ];
    $atteso = ['colonna' => true, 'indici' => ['unique_ft_vivi' => 'fornitore_id,condominio_id,numero_documento,data_documento,chiave_storno']];
    expect($stato())->toBe($atteso);

    // Interrotta dopo la colonna: l'indice nuovo manca e il vecchio c'è ancora.
    $migrazione->down();
    \Illuminate\Support\Facades\Schema::table('fatture_passive', fn ($t) => $t->unsignedBigInteger('chiave_storno')->default(0));
    expect($stato()['indici'])->toBe(['unique_ft_condominio' => 'fornitore_id,condominio_id,numero_documento,data_documento']);
    $migrazione->up();
    $migrazione->up();
    expect($stato())->toBe($atteso);

    // Interrotta fra i due indici: ci sono tutti e due.
    \Illuminate\Support\Facades\Schema::table('fatture_passive', fn ($t) => $t->unique(['fornitore_id', 'condominio_id', 'numero_documento', 'data_documento'], 'unique_ft_condominio'));
    $migrazione->up();
    expect($stato())->toBe($atteso);

    $migrazione->down();
    $migrazione->down();
    expect($stato())->toBe(['colonna' => false, 'indici' => ['unique_ft_condominio' => 'fornitore_id,condominio_id,numero_documento,data_documento']]);
    $migrazione->up();
    expect($stato())->toBe($atteso);
});
