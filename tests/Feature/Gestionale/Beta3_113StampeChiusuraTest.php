<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\Gestionale\Esercizi\StampeDellaChiusura;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * Le stampe della chiusura conservate al clic di «Approva il 2026»: il riepilogo, la stampa del riporto e le rate non pagate, come documenti dell'esercizio
 * approvato, e il loro elenco e scaricamento.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

function stcApprova($test, array $s, array $scelte = []): \Illuminate\Testing\TestResponse
{
    return $test->actingAs($test->user)->post(route('admin.gestionale.esercizi.approvazione.store', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), ['scelte' => chiScelte($scelte)]);
}

/** Le stampe di una chiusura per tipo: l'ultima di ognuno. */
function stcStampe(ChiusuraEsercizio $c): array
{
    $per = [];
    foreach ((array) ($c->fresh()->righe['stampe'] ?? []) as $x) {
        $per[$x['tipo']] = $x;
    }

    return $per;
}

it('il clic conserva il riepilogo, la stampa del riporto e le rate non pagate come documenti dell\'esercizio approvato', function () {
    $s = chiCaso($this);
    stcApprova($this, $s)->assertSessionHasNoErrors()->assertSessionHas('esercizio_approvato');
    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $stampe = stcStampe($c);

    expect(array_keys($stampe))->toEqualCanonicalizing(['riepilogo', 'riporto', 'rate_non_pagate']);
    foreach ($stampe as $x) {
        $d = Documento::findOrFail($x['documento_id']);
        expect($d->documentable_type)->toBe(Esercizio::class)->and((int) $d->documentable_id)->toBe((int) $s['e26']->id)->and($d->mime_type)->toBe('application/pdf')
            ->and($d->path)->toStartWith(ArchivioDocumenti::CARTELLA . '/' . $s['c']->id . '/stampe-chiusura/')->and(Storage::disk('local')->exists($d->path))->toBeTrue()
            ->and(substr(Storage::disk('local')->get($d->path), 0, 5))->toBe('%PDF-');
    }
    // Le rate non pagate del caso di base: la quarta di Bianchi, € 200,00.
    expect($stampe['rate_non_pagate']['rate'])->toBe(1)->and($stampe['rate_non_pagate']['totale'])->toBe(20000)->and($stampe['riporto']['pagine'])->toBe(2);
});

it('con il riporto rinviato si conservano il riepilogo e le rate, non la stampa del riporto; «Riporta il conguaglio» aggiunge un riepilogo nuovo, le rate di quel momento e la stampa', function () {
    $s = chiCaso($this, ['versione' => false]);
    cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    stcApprova($this, $s)->assertSessionHasNoErrors();
    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $prima = (array) $c->fresh()->righe['stampe'];

    expect($c->fresh()->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)->and(array_column($prima, 'tipo'))->toBe(['riepilogo', 'rate_non_pagate']);
    $pdf = Storage::disk('local')->get(Documento::find(stcStampe($c)['riepilogo']['documento_id'])->path);
    expect(substr($pdf, 0, 5))->toBe('%PDF-');

    // Il riparto si approva dopo, e il conguaglio si riporta: le stampe di prima restano e se ne aggiungono tre (le rate si rifanno: è questo clic che le chiude).
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.approvazione.riparto', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), ['data_delibera' => '2027-02-10', 'numero_verbale' => '3'])
        ->assertSessionHasNoErrors();
    stcApprova($this, $s)->assertSessionHasNoErrors();
    $dopo = (array) $c->fresh()->righe['stampe'];

    expect($c->fresh()->stato)->toBe(ChiusuraEsercizio::APPROVATA)->and(array_slice($dopo, 0, 2))->toBe($prima)
        ->and(array_column($dopo, 'tipo'))->toBe(['riepilogo', 'rate_non_pagate', 'riepilogo', 'rate_non_pagate', 'riporto'])
        // Vale l'ultimo di ogni tipo.
        ->and(stcStampe($c)['riepilogo']['documento_id'])->not->toBe($prima[1]['documento_id'])->and(Documento::whereIn('id', array_column($dopo, 'documento_id'))->count())->toBe(5);
});

it('una stampa che non riesce non annulla il clic: l\'esercizio è approvato, le altre restano e il messaggio lo dice', function () {
    $s = chiCaso($this);
    // Il PDF della stampa del riporto non si scrive: l'unica che si rompe.
    $this->app->bind(\App\Services\PDF\PdfService::class, fn () => new class extends \App\Services\PDF\PdfService {
        public function generate(string $view, array $data = [], array $config = []): \Mpdf\Mpdf
        {
            if ($view === 'pdf.gestionale.stampa_riporto') {
                throw new \RuntimeException('prova');
            }

            return parent::generate($view, $data, $config);
        }
    });
    $r = stcApprova($this, $s);
    $r->assertSessionHas('esercizio_approvato');

    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    expect($c->stato)->toBe(ChiusuraEsercizio::APPROVATA)->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)->and(array_keys(stcStampe($c)))->toEqualCanonicalizing(['riepilogo', 'rate_non_pagate'])
        ->and(json_encode(session()->all(), JSON_UNESCAPED_UNICODE))->toContain('È approvato, ma le stampe della chiusura non sono riuscite: la stampa del riporto');
});

it('se l\'elenco delle stampe non si scrive nella chiusura, l\'approvazione resta, le stampe appena scritte si tolgono e il messaggio lo dice', function () {
    $s = chiCaso($this);
    // La scrittura dell'elenco nelle righe della chiusura si rompe: l'approvazione è già fatta.
    ChiusuraEsercizio::updating(function (ChiusuraEsercizio $c) {
        if (isset($c->righe['stampe'])) {
            throw new \RuntimeException('prova');
        }
    });
    $r = stcApprova($this, $s);
    $r->assertSessionHas('esercizio_approvato');

    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    expect($c->stato)->toBe(ChiusuraEsercizio::APPROVATA)->and($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO)->and($c->righe['stampe'] ?? null)->toBeNull()
        ->and(Documento::where('documentable_type', Esercizio::class)->where('documentable_id', $s['e26']->id)->where('path', 'like', '%/stampe-chiusura/%')->count())->toBe(0)
        ->and(array_values(array_filter(Storage::disk('local')->allFiles(), fn ($f) => str_contains($f, 'stampe-chiusura'))))->toBe([])
        ->and(json_encode(session()->all(), JSON_UNESCAPED_UNICODE))->toContain('È approvato, ma le stampe della chiusura non sono riuscite: ')->toContain('il riepilogo della chiusura');
});

it('«Annulla l\'approvazione» lascia le stampe, che restano nell\'elenco sotto «Approvazione annullata»', function () {
    $s = chiCaso($this);
    stcApprova($this, $s)->assertSessionHasNoErrors();
    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $stampe = (array) $c->fresh()->righe['stampe'];
    ChiusuraDellEsercizio::annulla($s['c'], $s['e26']->fresh(), ChiusuraEsercizio::ERRORE_MATERIALE, null, $this->user);

    expect($c->fresh()->stato)->toBe(ChiusuraEsercizio::ANNULLATA)->and((array) $c->fresh()->righe['stampe'])->toBe($stampe)
        ->and(Documento::whereIn('id', array_column($stampe, 'documento_id'))->count())->toBe(3);
    $gruppi = StampeDellaChiusura::perLaPagina($s['c'], [$s['e26']->id])[$s['e26']->id];
    expect($gruppi)->toHaveCount(1)->and($gruppi[0]['annullata'])->toBeTrue()->and($gruppi[0]['titolo'])->toBe('Approvazione annullata il 10/02/2027');

});

it('«Rifai le scelte» lascia le stampe della prima approvazione, e la seconda ha il suo gruppo in cima', function () {
    $s = chiCaso($this);
    stcApprova($this, $s)->assertSessionHasNoErrors();
    $prima = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    ChiusuraDellEsercizio::rifai($s['c'], $s['e26']->fresh(), $this->user);
    stcApprova($this, $s)->assertSessionHasNoErrors();

    $gruppi = StampeDellaChiusura::perLaPagina($s['c'], [$s['e26']->id])[$s['e26']->id];
    expect($prima->fresh()->stato)->toBe(ChiusuraEsercizio::ANNULLATA)->and($gruppi)->toHaveCount(2)->and($gruppi[0]['annullata'])->toBeFalse()->and($gruppi[0]['titolo'])->toBe('Approvato il 10/02/2027')
        ->and($gruppi[1]['annullata'])->toBeTrue()->and(count($gruppi[1]['stampe']))->toBe(3)->and($gruppi[0]['stampe'][0]['href'])->not->toBe($gruppi[1]['stampe'][0]['href']);
});

it('lo scaricamento apre il PDF in linea, e rifiuta un documento che non è una stampa di quell\'esercizio e di quel condominio', function () {
    $s = chiCaso($this);
    stcApprova($this, $s)->assertSessionHasNoErrors();
    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $riepilogo = stcStampe($c)['riepilogo']['documento_id'];
    $url = fn ($condominio, $esercizio, $documento) => route('admin.gestionale.esercizi.stampe-chiusura', ['condominio' => $condominio, 'esercizio' => $esercizio, 'documento' => $documento]);

    $r = $this->actingAs($this->user)->get($url($s['c']->id, $s['e26']->id, $riepilogo));
    $r->assertOk();
    expect($r->headers->get('content-type'))->toContain('application/pdf')->and($r->headers->get('content-disposition'))->toContain('inline');

    // Un altro esercizio dello stesso condominio, un documento qualunque dello stesso esercizio, uno che non c'è.
    $altro = Documento::create(['name' => 'Altro', 'path' => 'archivio/x.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1, 'created_by' => $this->user->id, 'is_published' => false,
        'is_approved' => true, 'documentable_type' => Esercizio::class, 'documentable_id' => $s['e26']->id]);
    $this->actingAs($this->user)->get($url($s['c']->id, $s['e27']->id, $riepilogo))->assertNotFound();
    $this->actingAs($this->user)->get($url($s['c']->id, $s['e26']->id, $altro->id))->assertNotFound();
    $this->actingAs($this->user)->get($url($s['c']->id, $s['e26']->id, 999999))->assertNotFound();

    // Un altro condominio non ha l'esercizio: e un suo documento non si apre dal nostro.
    $altroCondominio = \App\Models\Condominio::factory()->create();
    $this->actingAs($this->user)->get($url($altroCondominio->id, $s['e26']->id, $riepilogo))->assertNotFound();
});

it('la prop «stampe_chiusura» dell\'elenco ha un gruppo per chiusura, con i quattro tipi, i nomi e i collegamenti', function () {
    $s = chiCaso($this);
    // La versione ha un fascicolo conservato: il documento è legato alla versione, come lo scrive il fascicolo.
    $doc = Documento::create(['name' => 'Fascicolo', 'path' => 'archivio/f.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1, 'created_by' => $this->user->id, 'is_published' => false,
        'is_approved' => true, 'documentable_type' => \App\Models\Gestionale\RendicontoVersione::class, 'documentable_id' => $s['versione']->id]);
    $s['versione']->update(['pdf' => ['parti' => ['riepilogo', 'conguaglio'], 'documenti' => [['documento_id' => $doc->id, 'parte' => 'fascicolo', 'impronta' => 'x']]]]);
    stcApprova($this, $s)->assertSessionHasNoErrors();
    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);

    $r = $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.index', $s['c']->id));
    $r->assertOk();
    $r->assertInertia(fn (Assert $p) => $p->has('stampe_chiusura.' . $s['e26']->id . '.0.stampe', 4));
    $props = json_decode(json_encode($r->viewData('page')['props']['stampe_chiusura']), true);
    $gruppo = $props[$s['e26']->id][0];
    $per = collect($gruppo['stampe'])->keyBy('chiave');

    expect($gruppo['titolo'])->toBe('Approvato il 10/02/2027')->and($gruppo['annullata'])->toBeFalse()->and(array_column($gruppo['stampe'], 'chiave'))->toBe(['riepilogo', 'riporto', 'fascicolo', 'rate_non_pagate'])
        ->and($per['riepilogo']['nome'])->toBe('Riepilogo della chiusura')->and($per['riepilogo']['sotto'])->toBe('con il prospetto «chiusura e apertura»')
        ->and($per['riporto']['nome'])->toBe('Stampa del riporto')->and($per['riporto']['sotto'])->toBe('2 pagine, una per condòmino')
        ->and($per['fascicolo']['nome'])->toBe('Fascicolo del rendiconto, versione 1')->and($per['fascicolo']['sotto'])->toBe('rendiconto, riparto e conguaglio per persona')
        ->and($per['fascicolo']['href'])->toBe(route('admin.gestionale.esercizi.rendiconto.versioni.documento', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id,
            'versione' => $s['versione']->id, 'documento' => $doc->id], false))
        ->and($per['rate_non_pagate']['nome'])->toBe('Rate non pagate al 10/02/2027')->and($per['rate_non_pagate']['sotto'])->toBe('1 rata, € 200,00')
        ->and($per['riepilogo']['href'])->toBe(StampeDellaChiusura::indirizzo($s['c'], $s['e26'], stcStampe($c)['riepilogo']['documento_id']));
    // Il 2027 non ha stampe: la prop non lo nomina.
    expect(array_keys($props))->toBe([(int) $s['e26']->id]);
});

it('i documenti delle stampe di un esercizio si trovano tutti, per l\'eliminazione, e quelli di un altro esercizio no', function () {
    $s = chiCaso($this);
    stcApprova($this, $s)->assertSessionHasNoErrors();
    $c = ChiusuraEsercizio::dellEsercizio($s['e26']->id);
    $documenti = StampeDellaChiusura::tuttiDellEsercizio($s['c'], $s['e26']);

    expect($documenti)->toHaveCount(3)->and($documenti->pluck('id')->sort()->values()->all())->toBe(collect($c->fresh()->righe['stampe'])->pluck('documento_id')->sort()->values()->all());
    // Di un altro esercizio non ce n'è nessuna.
    expect(StampeDellaChiusura::tuttiDellEsercizio($s['c'], $s['e27']))->toHaveCount(0);
});

it('la stampa del prospetto da sola è un PDF in linea, con le cifre di adesso; senza l\'esercizio dopo, 404', function () {
    $s = chiCaso($this);
    $url = route('admin.gestionale.esercizi.rendiconto.prospetto.stampa', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]);
    $r = $this->actingAs($this->user)->get($url);

    $r->assertOk();
    expect($r->headers->get('content-type'))->toContain('application/pdf')->and($r->headers->get('content-disposition'))->toContain('inline')->and(substr($r->getContent(), 0, 5))->toBe('%PDF-');

    // Il 2027 non c'è: niente da confrontare.
    DB::table('esercizi')->where('id', $s['e27']->id)->delete();
    $this->actingAs($this->user)->get($url)->assertNotFound();
});
