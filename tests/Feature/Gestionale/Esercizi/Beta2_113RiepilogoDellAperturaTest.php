<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2: il riepilogo dell'apertura in PDF (decisione 1154). Al clic di «Apri il 2027», nella stessa transazione, nasce un
 * `Documento` legato al 2027 con il PDF di com'erano le cose: il 2026 terminato e il 2027 in corso, le gestioni portate e lasciate, il preventivo
 * conservato e quello di partenza con la scelta del passo «Il preventivo», la parte del preventivo che nessun piano chiede, le rate del 2026 da
 * incassare per persona, i saldi liberi, le ritenute, la scadenza del rendiconto e i controlli. Si scarica dall'elenco degli esercizi e subito dopo il
 * clic (il flash `esercizio_aperto` porta l'indirizzo).
 *
 * Il file sul disco non torna indietro con la transazione: si scrive prima della riga, e si toglie se la transazione cade. Un errore a metà non lascia
 * né il file né la riga.
 *
 * Il caso, come in `Beta2_113AperturaIlClicTest`: il 2026 con l'ordinaria (Pulizie € 1.230,00, quattro rate), la facciata (Ponteggi € 60.000,00, sei
 * rate dal 05/10/2026, i lavori fino al 30/06/2027) e l'ascensore (Cabina € 24.000,00, sei rate dal 05/04/2026), tutto emesso il 31/12/2026 e niente
 * pagato; Rossi 600 millesimi, Verdi 400. Il clic del 04/01/2027 porta la facciata e lascia l'ascensore.
 */

use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Gestionale\PianoRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

function a3brpScenario($test): Beta51Scenario
{
    $test->travelTo('2026-01-10 10:00:00');
    $s = Beta51Scenario::nuovo($test)->tabella('Proprietà', ['4' => 600, '5' => 400])->titolare('4', 'rossi')->titolare('5', 'verdi')
        ->gestione('Ordinaria')->gestione('Rifacimento facciata', 'straordinaria')->gestione('Sostituzione ascensore', 'straordinaria');
    app(\App\Services\CondominioService::class)->ensureDefaultConti($s->c);
    $s->voce('Ordinaria', 'Pulizie', 123000, ['Proprietà' => 100])
        ->voce('Rifacimento facciata', 'Ponteggi', 6000000, ['Proprietà' => 100])
        ->voce('Sostituzione ascensore', 'Cabina', 2400000, ['Proprietà' => 100]);
    $s->pianoOrdinario('Preventivo 2026', 'Ordinaria', numeroRate: 4, primaScadenza: '2026-02-05');
    PianoRate::where('nome', 'Preventivo 2026')->where('condominio_id', $s->c->id)->firstOrFail()->capitoli()
        ->attach($s->voci['Pulizie']['conto']->id, ['importo' => null, 'note' => null]);
    $s->genera('Preventivo 2026');
    $s->pianoStraordinario('Facciata', 'Rifacimento facciata', ['Ponteggi' => 6000000], '2026-09-15', 6, '2026-10-05')->genera('Facciata');
    $s->pianoStraordinario('Ascensore', 'Sostituzione ascensore', ['Cabina' => 2400000], '2026-03-15', 6, '2026-04-05')->genera('Ascensore');
    $test->travelTo('2026-12-10 10:00:00');
    $s->emetti('Preventivo 2026', '2026-12-31')->assertSessionHasNoErrors();
    $s->emetti('Facciata', '2026-12-31')->assertSessionHasNoErrors();
    $s->emetti('Ascensore', '2026-12-31')->assertSessionHasNoErrors();
    DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);
    $test->travelTo('2027-01-04 10:00:00');

    return $s;
}

/** Il clic, come lo manda la pagina: la facciata spuntata e la scelta del preventivo. */
function a3brpClic($test, Beta51Scenario $s, string $preventivo = 'importi')
{
    return $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')
        ->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
            'data_fine' => '2027-12-31', 'gestioni' => [$s->gestioni['Rifacimento facciata']['g']->id], 'preventivo' => $preventivo, 'ritorno' => null]);
}

/** I dati che la vista del riepilogo riceve al clic. */
function a3brpCattura(): ArrayObject
{
    $presi = new ArrayObject();
    View::composer('pdf.gestionale.riepilogo_apertura', function ($vista) use ($presi) {
        $presi['dati'] ??= $vista->getData();
    });

    return $presi;
}

/** Il testo della vista con quei dati, senza i tag e con gli spazi raccolti. */
function a3brpTesto(array $dati): string
{
    $html = view('pdf.gestionale.riepilogo_apertura', $dati)->render();

    return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

it('il clic crea il riepilogo: un Documento legato al 2027, con il PDF sul disco, e il flash porta l\'indirizzo per scaricarlo', function () {
    $s = a3brpScenario($this);

    a3brpClic($this, $s)->assertSessionHasNoErrors();

    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
    $documento = Documento::query()->where('documentable_type', Esercizio::class)->where('documentable_id', $e2027->id)->sole();
    $indirizzo = route('admin.gestionale.esercizi.apertura.riepilogo', ['condominio' => $s->c->id, 'esercizio' => $e2027->id], false);
    expect($documento->name)->toBe('riepilogo-apertura-' . \Illuminate\Support\Str::slug($s->c->nome) . '-2027.pdf')
        ->and($documento->description)->toBe('Riepilogo dell\'apertura dell\'«Esercizio 2027», del 04/01/2027')
        ->and($documento->mime_type)->toBe('application/pdf')
        ->and($documento->is_published)->toBeFalsy()
        ->and((int) $documento->created_by)->toBe((int) $s->admin->id)
        ->and(str_starts_with($documento->path, 'documenti/' . $s->c->id . '/riepiloghi-apertura/'))->toBeTrue()
        ->and(Storage::disk('local')->exists($documento->path))->toBeTrue()
        ->and(str_starts_with((string) Storage::disk('local')->get($documento->path), '%PDF'))->toBeTrue()
        ->and((int) $documento->file_size)->toBe(strlen((string) Storage::disk('local')->get($documento->path)))
        ->and(\Illuminate\Support\Arr::except(session('esercizio_aperto'), ['piano_rate', 'anni']))->toBe(['aperto' => 'Esercizio 2027', 'terminato' => 'Esercizio 2026', 'condominio' => (string) $s->c->nome, 'riepilogo' => $indirizzo]);
    // Il 2026 non ha un riepilogo: il foglio è della partenza, e sta con il 2027.
    expect(Documento::query()->where('documentable_type', Esercizio::class)->where('documentable_id', $s->e->id)->exists())->toBeFalse();
});

it('il contenuto, com\'era al clic: i due esercizi, le gestioni portate e lasciate, il preventivo, le rate per persona, i saldi, le ritenute, il termine e i controlli', function () {
    $s = a3brpScenario($this);
    $presi = a3brpCattura();

    a3brpClic($this, $s)->assertSessionHasNoErrors();
    $testo = a3brpTesto($presi['dati']);

    expect($testo)
        ->toContain('Riepilogo dell\'apertura')
        // I due esercizi, con lo stato e le date; il termine del rendiconto.
        ->toContain('Il vecchio esercizio Esercizio 2026 Terminato · dal 01/01/2026 al 31/12/2026')
        ->toContain('Il nuovo esercizio Esercizio 2027 In corso · dal 01/01/2027 al 31/12/2027')
        ->toContain('Il rendiconto 2026 entro il 29/06/2027')
        ->toContain('Rate del 2026 da incassare € 55.230,00 26 rate')
        // Le gestioni: l'ordinaria e la facciata portate con il loro periodo, l'ascensore lasciato nel 2026, ognuna con il motivo.
        ->toContain('Ordinaria Portata, dal 01/01/2027 al 31/12/2027 Sempre, dal 01/01/2027 al 31/12/2027')
        ->toContain('Rifacimento facciata · straordinaria Portata, dal 01/01/2027 al 30/06/2027 3 rate su 6 scadono dopo il 31/12/2026')
        ->toContain('Sostituzione ascensore · straordinaria Lasciata nel 2026 L\'ultima rata è scaduta il 05/09/2026')
        // Il preventivo: la scelta del passo «Il preventivo», la voce conservata nel 2026 e quella di partenza nel 2027; la facciata tiene il suo.
        ->toContain('«Parti dagli importi del 2026»')
        ->toContain('Conservato nel 2026Di partenza nel 2027 Pulizie Ordinaria € 1.230,00 € 1.230,00')
        ->toContain('Totale delle spese senza le voci tecniche € 1.230,00 € 1.230,00')
        ->toContain('«Rifacimento facciata» tiene il suo preventivo: € 60.000,00')
        // Le rate del 2026 da incassare, per persona, con il totale: Pulizie (4 rate, € 1.230,00), le 3 rate della facciata emesse nel 2026
        // (€ 30.000,00) e le 6 dell'ascensore (€ 24.000,00); Rossi il 60%, Verdi il 40%.
        ->toContain('Rossi 13 € 33.138,00')
        ->toContain('Verdi 13 € 22.092,00')
        ->toContain('Totale 26 € 55.230,00')
        // I saldi liberi, le ritenute e i controlli com'erano prima del clic.
        ->toContain('Nessun saldo libero del 2026')
        ->toContain('Nessuna ritenuta da versare')
        ->toContain('I controlli, com\'erano prima del clic')
        ->toContain('A posto Il 2026 è l\'esercizio in corso ed è finito il 31/12/2026')
        ->toContain('Per sapere 3 rate del piano «Facciata» da emettere')
        ->toContain('Per sapere Il rendiconto 2026 si presenta all\'assemblea entro il 29/06/2027')
        ->not->toContain('chiuso')
        ->not->toContain('anno solare');
});

it('con «Parti vuoto» il riepilogo dice la scelta e Pulizie parte da € 0,00 nel 2027; il 2026 la conserva a € 1.230,00', function () {
    $s = a3brpScenario($this);
    $presi = a3brpCattura();

    a3brpClic($this, $s, 'vuoto')->assertSessionHasNoErrors();
    $testo = a3brpTesto($presi['dati']);

    expect($testo)->toContain('«Parti vuoto»')
        ->toContain('Pulizie Ordinaria € 1.230,00 € 0,00')
        ->not->toContain('«Parti dagli importi del 2026»');
});

it('la parte del preventivo 2026 che nessun piano chiede entra nel riepilogo, con il recupero al futuro', function () {
    $s = a3brpScenario($this);
    // Giardino a € 400,00 nel preventivo dell'ordinaria, che nessun piano chiede.
    $s->voce('Ordinaria', 'Giardino', 40000, ['Proprietà' => 100]);
    $presi = a3brpCattura();

    a3brpClic($this, $s)->assertSessionHasNoErrors();
    $testo = a3brpTesto($presi['dati']);

    expect($testo)->toContain('La parte del preventivo 2026 che nessun piano chiede')
        ->toContain('Giardino € 400,00 € 0,00 € 0,00 € 400,00 € 0,00')
        ->toContain('li recupererà il conguaglio, quando si approverà il rendiconto 2026');
});

it('lo scarico: il PDF del riepilogo si apre nel browser; un esercizio senza riepilogo e l\'esercizio di un altro condominio danno 404', function () {
    $s = a3brpScenario($this);
    a3brpClic($this, $s)->assertSessionHasNoErrors();
    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();

    $risposta = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura.riepilogo', [$s->c, $e2027]))->assertOk();
    expect($risposta->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($risposta->headers->get('Content-Disposition'))->toContain('inline')
        ->and($risposta->headers->get('Content-Disposition'))->toContain('riepilogo-apertura-');

    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura.riepilogo', [$s->c, $s->e]))->assertNotFound();
    $altro = \App\Models\Condominio::factory()->create();
    $this->actingAs($s->admin)->get('/admin/gestionale/' . $altro->id . '/esercizi/' . $e2027->id . '/riepilogo-apertura')->assertNotFound();
});

it('l\'elenco degli esercizi ha l\'indirizzo del riepilogo per il 2027, e nessuno per il 2026', function () {
    $s = a3brpScenario($this);
    a3brpClic($this, $s)->assertSessionHasNoErrors();
    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();

    $riepiloghi = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.index', $s->c))->assertOk()->viewData('page')['props']['riepiloghi'];

    expect((array) $riepiloghi)->toBe([$e2027->id => route('admin.gestionale.esercizi.apertura.riepilogo', ['condominio' => $s->c->id, 'esercizio' => $e2027->id], false)]);
});

it('un errore a metà non lascia niente: né il file del riepilogo né la sua riga, e il 2026 resta in corso', function () {
    $s = a3brpScenario($this);
    $documenti = Documento::query()->count();
    Documento::created(fn () => throw new \RuntimeException('La riga del documento non si scrive'));

    a3brpClic($this, $s)->assertSessionHasErrors(['apertura']);

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and(Documento::query()->count())->toBe($documenti)
        ->and($s->e->fresh()->stato)->toBe(Esercizio::IN_CORSO)
        ->and(Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->exists())->toBeFalse();
});
