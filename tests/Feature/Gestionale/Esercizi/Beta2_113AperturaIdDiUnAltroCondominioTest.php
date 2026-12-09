<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: «Apri il 2027» con gli id di un altro condominio.
 *
 * - il clic con una gestione o un piano rate di un altro condominio, o con elementi delle liste che non sono numeri interi, si rifiuta, e nessuna
 *   tabella cambia (il controllo è in `AperturaDellEsercizio::controllaIDati`, dentro la transazione, prima di ogni scrittura);
 * - il messaggio del rifiuto non nomina il piano né il condominio degli altri;
 * - «Aggancia al 2027» con una gestione o un esercizio di un altro condominio dà 404 e non scrive;
 * - chi non entra nel pannello non apre la pagina, non clicca, non scarica il riepilogo, non aggancia e non vede «Apri gli esercizi».
 */

use App\Models\Gestionale\PianoRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

function idAltruiCaso($test): array
{
    $test->travelTo('2026-01-10 10:00:00');
    $mk = function (string $suffisso) use ($test) {
        $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
            ->gestione('Ordinaria')->gestione('Facciata ' . $suffisso, 'straordinaria');
        app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
        $s->voce('Ordinaria', 'Pulizie ' . $suffisso, 123000, ['Proprietà' => 100]);
        $s->pianoOrdinario('Preventivo ' . $suffisso, 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');

        return $s;
    };
    $mio = $mk('A');
    $altro = $mk('B');
    $test->travelTo('2027-01-04 10:00:00');

    return [$mio, $altro];
}

function idAltruiTabelle(): array
{
    $conta = fn (string $t) => DB::table($t)->count();

    return [
        'esercizi' => DB::table('esercizi')->orderBy('id')->get()->map(fn ($e) => (array) $e)->all(),
        'esercizio_gestione' => $conta('esercizio_gestione'), 'fotografie' => $conta('fotografie_del_preventivo'),
        'registro' => $conta('registro_modifiche'), 'documenti' => $conta('documenti'), 'scritture' => $conta('scritture_contabili'),
        'piani' => DB::table('piani_rate')->orderBy('id')->get()->map(fn ($p) => (array) $p)->all(),
        'gestioni' => DB::table('gestioni')->orderBy('id')->get()->map(fn ($p) => (array) $p)->all(),
        'conti' => DB::table('conti')->orderBy('id')->pluck('importo', 'id')->all(),
    ];
}

function idAltruiClic($test, Beta51Scenario $s, array $piu)
{
    return $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')
        ->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), array_merge([
            'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'importi',
        ], $piu));
}

it('una gestione di un altro condominio nel clic è rifiutata e non scrive niente', function () {
    [$mio, $altro] = idAltruiCaso($this);
    $altrui = (int) $altro->gestioni['Facciata B']['g']->id;
    $prima = idAltruiTabelle();

    idAltruiClic($this, $mio, ['gestioni' => [$altrui]])->assertSessionHasErrors('gestioni');

    expect(idAltruiTabelle())->toBe($prima);
});

it('un piano rate di un altro condominio nel clic è rifiutato e non scrive niente; il messaggio non dice nomi', function () {
    [$mio, $altro] = idAltruiCaso($this);
    $altrui = (int) PianoRate::where('condominio_id', $altro->c->id)->firstOrFail()->id;
    $prima = idAltruiTabelle();

    idAltruiClic($this, $mio, ['piani' => [$altrui]])->assertSessionHasErrors('piani');

    expect(idAltruiTabelle())->toBe($prima)
        ->and(json_encode(session('errors')->getBag('default')->all()))->not->toContain('Preventivo B')->not->toContain($altro->c->nome);
});

it('gli elementi delle liste non interi sono rifiutati (integer sul singolo elemento) e non scrivono', function () {
    [$mio, $altro] = idAltruiCaso($this);
    $prima = idAltruiTabelle();

    idAltruiClic($this, $mio, ['gestioni' => [[(int) $altro->gestioni['Facciata B']['g']->id]]])->assertSessionHasErrors('gestioni.0');
    idAltruiClic($this, $mio, ['piani' => [['id' => 1]]])->assertSessionHasErrors('piani.0');

    expect(idAltruiTabelle())->toBe($prima);
});

it('chi non ha il permesso del pannello non clicca, non apre la pagina, non scarica il riepilogo, non aggancia', function () {
    [$mio, $altro] = idAltruiCaso($this);
    $nessuno = User::factory()->create();
    $prima = idAltruiTabelle();

    $this->actingAs($nessuno)->post(route('admin.gestionale.esercizi.apertura.store', [$mio->c]), ['nome' => 'X', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'preventivo' => 'vuoto'])->assertForbidden();
    $this->actingAs($nessuno)->get(route('admin.gestionale.esercizi.apertura', [$mio->c]))->assertForbidden();
    $this->actingAs($nessuno)->get(route('admin.gestionale.esercizi.apertura.riepilogo', [$mio->c, $mio->e]))->assertForbidden();
    $this->actingAs($nessuno)->post(route('admin.gestionale.esercizi.gestioni.aggancio', [$mio->c, $mio->e, $mio->gestioni['Ordinaria']['g']]))->assertForbidden();
    $this->actingAs($nessuno)->get(route('admin.esercizi.apertura-in-blocco'))->assertForbidden();

    expect(idAltruiTabelle())->toBe($prima);
});

it('l\'aggancio con una gestione o un esercizio di un altro condominio dà 404 e non scrive', function () {
    [$mio, $altro] = idAltruiCaso($this);
    $prima = idAltruiTabelle();

    $this->actingAs($mio->admin)->post('/admin/gestionale/' . $mio->c->id . '/esercizi/' . $mio->e->id . '/gestioni/' . $altro->gestioni['Facciata B']['g']->id . '/aggancio')->assertNotFound();
    $this->actingAs($mio->admin)->post('/admin/gestionale/' . $mio->c->id . '/esercizi/' . $altro->e->id . '/gestioni/' . $mio->gestioni['Ordinaria']['g']->id . '/aggancio')->assertNotFound();

    expect(idAltruiTabelle())->toBe($prima);
});
