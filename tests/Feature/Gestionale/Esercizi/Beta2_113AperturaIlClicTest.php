<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 3a: il clic di «Apri il 2027» (progetto §5; decisioni 1088, 1089, 1091, 1094, 1121 (3), 1122, 1147).
 *
 * Il caso: Pulizie a € 1.230,00 nel preventivo 2026, emesso; la straordinaria «Rifacimento facciata» con 3 rate su 6 dopo il 31/12/2026 e la gestione fino
 * al 30/06/2027; «Sostituzione ascensore» con l'ultima rata il 05/09/2026. Il 04/01/2027 si apre il 2027: il 2026 diventa terminato e legge € 1.230,00
 * dalla fotografia; il 2027 parte da € 1.230,00, o da € 0,00 con «Parti vuoto» (solo le ordinarie); la facciata spuntata si aggancia dal 01/01/2027 al
 * 30/06/2027, l'ascensore no. Il secondo clic non fa niente; prima del giorno dopo la fine non si apre; il 2027 bloccato del giro a tre passi si apre
 * con le sue date; una sovrapposizione si rifiuta; un errore a metà non lascia niente; il lucchetto si legge nel codice.
 */

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\ImportoDellaVoce;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/../Beta51PianoRateScenario.php';

uses(RefreshDatabase::class);

// Il clic scrive il riepilogo dell'apertura in PDF (1154): sul disco finto, non in quello della cartella.
beforeEach(fn () => \Illuminate\Support\Facades\Storage::fake('local'));

/** Il condominio del caso, il 04/01/2027: il 2026 in corso, finito, con l'ordinaria e le due straordinarie. */
function ap3cScenario($test): Beta51Scenario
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
    // I lavori della facciata finiscono a giugno 2027.
    DB::table('gestioni')->where('id', $s->gestioni['Rifacimento facciata']['g']->id)->update(['data_fine' => '2027-06-30']);
    $test->travelTo('2027-01-04 10:00:00');

    return $s;
}

/** Il clic, come lo manda la pagina: la facciata spuntata, «Parti dagli importi». */
function ap3cClic($test, Beta51Scenario $s, array $piu = [])
{
    return $test->actingAs($s->admin)->from('/admin/gestionale/' . $s->c->id . '/esercizi/apertura')
        ->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), array_merge([
            'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31',
            'gestioni' => [$s->gestioni['Rifacimento facciata']['g']->id], 'preventivo' => 'importi', 'ritorno' => null,
        ], $piu));
}

function ap3cVoce(Beta51Scenario $s, string $nome): int
{
    return (int) $s->voci[$nome]['conto']->id;
}

/** Il pivot di una gestione nell'esercizio: [attiva, dal, al], o null se non è agganciata. */
function ap3cPivot(int $esercizioId, int $gestioneId): ?array
{
    $r = DB::table('esercizio_gestione')->where('esercizio_id', $esercizioId)->where('gestione_id', $gestioneId)->first();

    return $r === null ? null : [(bool) $r->attiva, $r->data_inizio === null ? null : substr((string) $r->data_inizio, 0, 10),
        $r->data_fine === null ? null : substr((string) $r->data_fine, 0, 10)];
}

/** Ciò che il clic scrive: esercizi, agganci, fotografie, righe del registro, scritture. */
function ap3cImpronta(Beta51Scenario $s): array
{
    return [
        'esercizi' => DB::table('esercizi')->where('condominio_id', $s->c->id)->orderBy('id')->get(['id', 'nome', 'stato', 'data_inizio', 'data_fine'])
            ->map(fn ($e) => (array) $e)->all(),
        'agganci' => DB::table('esercizio_gestione')->count(),
        'fotografie' => DB::table('fotografie_del_preventivo')->count(),
        'registro' => DB::table('registro_modifiche')->count(),
        'scritture' => DB::table('scritture_contabili')->count(),
        'voci' => DB::table('conti')->orderBy('id')->pluck('importo', 'id')->all(),
    ];
}

it('il clic con Pulizie e «Parti dagli importi»: il 2026 terminato legge € 1.230,00 dalla fotografia, il 2027 in corso parte da € 1.230,00', function () {
    $s = ap3cScenario($this);
    $scritture = DB::table('scritture_contabili')->count();

    ap3cClic($this, $s)->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));

    expect(session('message'))->toBe(['type' => 'success', 'message' => 'L\'«Esercizio 2027» è aperto; l\'«Esercizio 2026» è terminato.'])
        ->and(\Illuminate\Support\Arr::except(session('esercizio_aperto'), ['piano_rate', 'anni']))->toBe(['aperto' => 'Esercizio 2027', 'terminato' => 'Esercizio 2026', 'condominio' => (string) $s->c->nome, 'riepilogo' => $riepilogo = route(
            'admin.gestionale.esercizi.apertura.riepilogo', ['condominio' => $s->c->id, 'esercizio' => Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->value('id')], false)]);
    // Il ritorno dopo il clic: la pagina dopo riceve i due nomi in `flash.esercizio_aperto`, con l'indirizzo del riepilogo (1154).
    expect(\Illuminate\Support\Arr::except($this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.index', $s->c))->viewData('page')['props']['flash']['esercizio_aperto'], ['piano_rate', 'anni']))
        ->toBe(['aperto' => 'Esercizio 2027', 'terminato' => 'Esercizio 2026', 'condominio' => (string) $s->c->nome, 'riepilogo' => $riepilogo]);
    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
    expect($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and($e2027->stato)->toBe(Esercizio::IN_CORSO)
        ->and([$e2027->data_inizio->toDateString(), $e2027->data_fine->toDateString(), $e2027->descrizione])->toBe(['2027-01-01', '2027-12-31', 'Esercizio 2027'])
        ->and(ImportoDellaVoce::fotografia($s->e, [ap3cVoce($s, 'Pulizie')]))->toBe([ap3cVoce($s, 'Pulizie') => 123000])
        ->and(ImportoDellaVoce::nellEsercizio(ap3cVoce($s, 'Pulizie'), $s->e->fresh()))->toBe(123000)
        ->and(ImportoDellaVoce::nellEsercizio(ap3cVoce($s, 'Pulizie'), $e2027))->toBe(123000)
        // Nessuna scrittura nel giornale (1082): le scritture di chiusura sono della beta.3.
        ->and(DB::table('scritture_contabili')->count())->toBe($scritture);
});

it('«Parti vuoto» porta a € 0,00 le voci dell\'ordinaria e lascia alla facciata il suo preventivo (1147); il 2026 tiene i suoi importi nella fotografia', function () {
    $s = ap3cScenario($this);

    ap3cClic($this, $s, ['preventivo' => 'vuoto'])->assertSessionHasNoErrors();

    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
    expect(ImportoDellaVoce::nellEsercizio(ap3cVoce($s, 'Pulizie'), $e2027))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio(ap3cVoce($s, 'Pulizie'), $s->e->fresh()))->toBe(123000)
        ->and(ImportoDellaVoce::nellEsercizio(ap3cVoce($s, 'Ponteggi'), $e2027))->toBe(6000000)
        ->and(ImportoDellaVoce::fotografia($s->e, [ap3cVoce($s, 'Ponteggi')]))->toBe([ap3cVoce($s, 'Ponteggi') => 6000000])
        // L'ascensore non si aggancia: la sua voce non si fotografa e non cambia.
        ->and(ImportoDellaVoce::fotografia($s->e, [ap3cVoce($s, 'Cabina')]))->toBe([])
        ->and((int) DB::table('conti')->where('id', ap3cVoce($s, 'Cabina'))->value('importo'))->toBe(2400000);
});

it('le voci tecniche dell\'ordinaria e i loro figli vanno a € 0,00 nel 2027 anche con «Parti dagli importi» (1148); il 2026 le tiene nella fotografia, le spese restano', function () {
    $s = ap3cScenario($this);
    $piano = (int) $s->voci['Pulizie']['conto']->piano_conto_id;
    // Il capitolo tecnico con un importo suo, e un figlio che non è segnato tecnico: lo è per il padre, come nel totale del piano dei conti.
    $padre = Conto::create(['piano_conto_id' => $piano, 'parent_id' => null, 'nome' => 'Integrazioni straordinarie', 'tipo' => 'spesa', 'importo' => 2000,
        'tipo_ripartizione' => 'millesimale', 'is_tecnico' => true]);
    $figlio = Conto::create(['piano_conto_id' => $piano, 'parent_id' => $padre->id, 'nome' => 'Sopravvenienza Fabbro', 'tipo' => 'spesa', 'importo' => 5000,
        'tipo_ripartizione' => 'millesimale', 'is_tecnico' => false]);

    ap3cClic($this, $s)->assertSessionHasNoErrors();
    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();

    expect(ImportoDellaVoce::nellEsercizio((int) $padre->id, $e2027))->toBe(0)
        ->and(ImportoDellaVoce::nellEsercizio((int) $figlio->id, $e2027))->toBe(0)
        ->and(ImportoDellaVoce::fotografia($s->e, [(int) $padre->id, (int) $figlio->id]))->toBe([(int) $padre->id => 2000, (int) $figlio->id => 5000])
        ->and(ImportoDellaVoce::nellEsercizio((int) $figlio->id, $s->e->fresh()))->toBe(5000)
        ->and(ImportoDellaVoce::nellEsercizio(ap3cVoce($s, 'Pulizie'), $e2027))->toBe(123000)
        ->and(ImportoDellaVoce::nellEsercizio(ap3cVoce($s, 'Ponteggi'), $e2027))->toBe(6000000);
});

it('le gestioni: l\'ordinaria con le date del 2027, la facciata spuntata dal 01/01/2027 al 30/06/2027, l\'ascensore no e resta attiva nel 2026', function () {
    $s = ap3cScenario($this);

    ap3cClic($this, $s)->assertSessionHasNoErrors();

    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
    expect(ap3cPivot($e2027->id, $s->gestioni['Ordinaria']['g']->id))->toBe([true, '2027-01-01', '2027-12-31'])
        ->and(ap3cPivot($e2027->id, $s->gestioni['Rifacimento facciata']['g']->id))->toBe([true, '2027-01-01', '2027-06-30'])
        ->and(ap3cPivot($e2027->id, $s->gestioni['Sostituzione ascensore']['g']->id))->toBeNull()
        ->and(ap3cPivot($s->e->id, $s->gestioni['Sostituzione ascensore']['g']->id)[0])->toBeTrue();
});

it('la riga del registro: «Esercizio 2027 aperto; Esercizio 2026 terminato», sul 2026 con il rimando al 2027', function () {
    $s = ap3cScenario($this);

    ap3cClic($this, $s)->assertSessionHasNoErrors();

    $e2027 = Esercizio::where('condominio_id', $s->c->id)->where('nome', 'Esercizio 2027')->sole();
    $riga = DB::table('registro_modifiche')->where('riepilogo', 'Esercizio 2027 aperto; Esercizio 2026 terminato')->sole();
    expect([$riga->oggetto_tipo, (int) $riga->oggetto_id])->toBe(['esercizio', (int) $s->e->id])
        ->and(json_decode((string) $riga->rimando, true))->toMatchArray(['tipo' => 'esercizio', 'id' => (int) $e2027->id, 'etichetta' => '«Esercizio 2027»']);
});

it('il secondo clic trova il 2027 già aperto e non fa niente (S38)', function () {
    $s = ap3cScenario($this);
    ap3cClic($this, $s)->assertSessionHasNoErrors();
    $prima = ap3cImpronta($s);

    ap3cClic($this, $s)->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));

    expect(session('message'))->toBe(['type' => 'info', 'message' => 'L\'«Esercizio 2027» è già aperto: è l\'esercizio in corso. Non è cambiato niente.'])
        ->and(ap3cImpronta($s))->toBe($prima);
});

it('il giorno prima della fine, e l\'ultimo giorno, la pagina e il clic tornano all\'elenco senza scrivere niente (1094); alle 00:30 del 01/01/2027 di Roma si apre', function (string $quando) {
    $s = ap3cScenario($this);
    $this->travelTo($quando);
    $prima = ap3cImpronta($s);
    $frase = 'L\'«Esercizio 2027» si apre dal 01/01/2027, il giorno dopo la fine dell\'«Esercizio 2026», che è in corso.';

    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));
    expect(session('message'))->toBe(['type' => 'warning', 'message' => $frase]);
    ap3cClic($this, $s)->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));
    expect(session('message'))->toBe(['type' => 'warning', 'message' => $frase])->and(ap3cImpronta($s))->toBe($prima);

    // Alle 00:30 del 01/01/2027 a Roma (le 23:30 del 31/12 in UTC) il 2027 si apre.
    $this->travelTo('2026-12-31 23:30:00');
    $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk();
})->with(['2026-12-30 10:00:00', '2026-12-31 10:00:00']);

it('senza un esercizio in corso la pagina si apre dall\'ultimo, che resta terminato (1219); prima tornava all\'elenco con la frase', function () {
    $s = ap3cScenario($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);

    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];
    expect($props['uscente']['stato'])->toBe(Esercizio::TERMINATO)
        ->and(collect($props['controlli'])->firstWhere('chiave', 'in_corso')['frase'])
        ->toBe('Il condominio non ha un esercizio in corso: si parte dal 2026, che è terminato ed è finito il 31/12/2026');
});

it('l\'«Esercizio 2027» bloccato del giro a tre passi (1127 R1) si apre con le sue date: lo stesso esercizio diventa in corso, niente di nuovo (1121 (3))', function () {
    $s = ap3cScenario($this);
    $bloccato = Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio 2027', 'descrizione' => 'Anno 2027',
        'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::BLOCCATO]);

    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertOk()->viewData('page')['props'];
    expect($props['esistente'])->toBe(['id' => (int) $bloccato->id, 'nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01', 'data_fine' => '2027-12-31', 'stato' => Esercizio::BLOCCATO])
        ->and([$props['proposta']['nome'], $props['proposta']['data_inizio'], $props['proposta']['data_fine']])->toBe(['Esercizio 2027', '2027-01-01', '2027-12-31']);

    // Con altre date: le date dell'esercizio già creato sono ferme.
    ap3cClic($this, $s, ['data_fine' => '2027-06-30'])->assertSessionHasErrors(['data_inizio' => 'Le date dell\'«Esercizio 2027», bloccato, già creato, sono ferme: '
        . 'dal 01/01/2027 al 31/12/2027. L\'apertura lo porta in corso con queste date.']);
    expect($bloccato->fresh()->stato)->toBe(Esercizio::BLOCCATO)->and($s->e->fresh()->stato)->toBe(Esercizio::IN_CORSO);

    ap3cClic($this, $s)->assertSessionHasNoErrors();

    expect(Esercizio::where('condominio_id', $s->c->id)->count())->toBe(2)
        ->and($bloccato->fresh()->stato)->toBe(Esercizio::IN_CORSO)
        ->and($bloccato->fresh()->descrizione)->toBe('Anno 2027')
        ->and($s->e->fresh()->stato)->toBe(Esercizio::TERMINATO)
        ->and(ap3cPivot($bloccato->id, $s->gestioni['Ordinaria']['g']->id))->toBe([true, '2027-01-01', '2027-12-31'])
        ->and(ImportoDellaVoce::fotografia($s->e, [ap3cVoce($s, 'Pulizie')]))->toBe([ap3cVoce($s, 'Pulizie') => 123000]);
});

it('la sovrapposizione si rifiuta (858): un esercizio importato dal 01/07/2026 al 30/06/2027 tocca il 2027', function () {
    $s = ap3cScenario($this);
    Esercizio::factory()->create(['condominio_id' => $s->c->id, 'nome' => 'Esercizio importato', 'data_inizio' => '2026-07-01', 'data_fine' => '2027-06-30',
        'stato' => Esercizio::APPROVATO]);
    $prima = ap3cImpronta($s);

    ap3cClic($this, $s)->assertSessionHasErrors(['data_inizio' => 'Le date si sovrappongono all\'esercizio «Esercizio importato» (01/07/2026–30/06/2027): un giorno sta in un esercizio solo.']);

    expect(ap3cImpronta($s))->toBe($prima);
});

it('le regole dei campi: il nome già usato, una gestione non proposta, l\'inizio prima della fine del 2026, il preventivo senza scelta', function () {
    $s = ap3cScenario($this);
    $prima = ap3cImpronta($s);

    ap3cClic($this, $s, ['nome' => 'Esercizio 2026'])->assertSessionHasErrors(['nome' => 'C\'è già un «Esercizio 2026» in questo condominio: scegli un altro nome.']);
    ap3cClic($this, $s, ['gestioni' => [$s->gestioni['Ordinaria']['g']->id]])->assertSessionHasErrors(['gestioni']);
    ap3cClic($this, $s, ['data_inizio' => '2026-12-31'])->assertSessionHasErrors(['data_inizio' => 'Il nuovo esercizio comincia dopo la fine dell\'«Esercizio 2026», in corso, il 31/12/2026: dal 01/01/2027 in poi.']);
    ap3cClic($this, $s, ['preventivo' => 'meta'])->assertSessionHasErrors(['preventivo']);

    expect(ap3cImpronta($s))->toBe($prima);
});

it('un errore a metà non lascia niente: il 2026 resta in corso, niente 2027, niente fotografia né riga del registro; l\'errore sotto «apertura»', function () {
    $s = ap3cScenario($this);
    $prima = ap3cImpronta($s);
    Esercizio::created(fn () => throw new \RuntimeException('Il disco si è riempito'));

    ap3cClic($this, $s)->assertSessionHasErrors(['apertura']);

    expect(ap3cImpronta($s))->toBe($prima)->and($s->e->fresh()->stato)->toBe(Esercizio::IN_CORSO);
});

it('il lucchetto: il clic prende la riga del condominio con lockForUpdate dentro la transazione, prima di rileggere l\'esercizio in corso (su SQLite non fa niente: si legge nel codice)', function () {
    $codice = (string) file_get_contents(app_path('Services/Gestionale/Esercizi/AperturaDellEsercizio.php'));
    preg_match('/public static function apri\(.*?\n    }\n/s', $codice, $metodo);
    $corpo = $metodo[0] ?? '';

    $transazione = strpos($corpo, 'DB::transaction(');
    $lucchetto = strpos($corpo, 'Condominio::query()->whereKey($condominio->id)->lockForUpdate()');
    $rilettura = strpos($corpo, 'Esercizio::query()->where(\'condominio_id\', $condominio->id)->where(\'stato\', Esercizio::IN_CORSO)');
    expect($transazione)->toBeInt()->and($lucchetto)->toBeInt()->and($rilettura)->toBeInt()
        ->and($transazione < $lucchetto && $lucchetto < $rilettura)->toBeTrue();
});

it('il ritorno: un percorso del condominio sì, un altro indirizzo no', function () {
    $s = ap3cScenario($this);
    $fatture = '/admin/gestionale/' . $s->c->id . '/fatture?pagina=2';

    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]) . '?ritorno=' . urlencode($fatture))->assertOk()->viewData('page')['props'];
    expect($props['ritorno'])->toBe($fatture);
    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]) . '?ritorno=' . urlencode('https://altrove.example/x'))->assertOk()->viewData('page')['props'];
    expect($props['ritorno'])->toBeNull();

    ap3cClic($this, $s, ['ritorno' => $fatture])->assertSessionHasNoErrors()->assertRedirect($fatture);
});

it('il ritorno di un altro indirizzo non si segue: dopo il clic l\'elenco degli esercizi', function () {
    $s = ap3cScenario($this);

    ap3cClic($this, $s, ['ritorno' => '//altrove.example/admin/gestionale/' . $s->c->id . '/'])->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));
});

it('il ritorno con i segmenti di punti non esce dal condominio (scettico, B1): `..`, `.`, `%2e%2e` in maiuscolo e minuscolo, codificati due volte, dopo un `%3F`', function () {
    $s = ap3cScenario($this);
    $base = '/admin/gestionale/' . $s->c->id;
    $ritorno = fn (mixed $r) => \App\Http\Controllers\Gestionale\Esercizi\AperturaEsercizioController::ritorno($s->c, $r);

    foreach ([$base . '/../999/esercizi', $base . '/%2e%2e/%2e%2e/%2e%2e/logout', $base . '/%2E%2E/999/esercizi', $base . '/.%2e/999', $base . '/%2e./999',
        $base . '/./esercizi', $base . '/%2e/esercizi', $base . '/%252e%252e/999', $base . '/%25252e%25252e/999', $base . '/fatture/..',
        $base . '/%3F/%2e%2e/%2e%2e/999', $base . '/fatture/%2e%2e?pagina=2', $base . '/%2F%2Faltrove.example', $base . '/%5C..%5C999'] as $cattivo) {
        expect($ritorno($cattivo))->toBeNull();
    }
    // I punti dentro un segmento, o nella ricerca, non sono segmenti di punti.
    foreach ([$base . '/fatture?pagina=2&cerca=..', $base . '/documenti/verbale.2026.pdf', $base . '/fatture/..bis', $base . '/esercizi#..'] as $buono) {
        expect($ritorno($buono))->toBe($buono);
    }

    // Dalla pagina («‹ Torna») e dal clic.
    $props = $this->actingAs($s->admin)->get(route('admin.gestionale.esercizi.apertura', [$s->c]) . '?ritorno=' . rawurlencode($base . '/%2e%2e/999/esercizi'))
        ->assertOk()->viewData('page')['props'];
    expect($props['ritorno'])->toBeNull();
    ap3cClic($this, $s, ['ritorno' => $base . '/../999/esercizi'])->assertSessionHasNoErrors()->assertRedirect(route('admin.gestionale.esercizi.index', $s->c));
});

it('il permesso è quello di creare un esercizio: chi non entra nel pannello non apre la pagina e non clicca', function () {
    $s = ap3cScenario($this);
    $altro = \App\Models\User::factory()->create();

    $this->actingAs($altro)->get(route('admin.gestionale.esercizi.apertura', [$s->c]))->assertForbidden();
    $this->actingAs($altro)->post(route('admin.gestionale.esercizi.apertura.store', [$s->c]), ['nome' => 'Esercizio 2027', 'data_inizio' => '2027-01-01',
        'data_fine' => '2027-12-31', 'gestioni' => [], 'preventivo' => 'importi'])->assertForbidden();
    expect($s->e->fresh()->stato)->toBe(Esercizio::IN_CORSO);
});
