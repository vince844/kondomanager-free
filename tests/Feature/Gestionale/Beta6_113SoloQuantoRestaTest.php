<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.6, tappa 4 (Coda 1126, decisione 1598): «Solo quanto resta» nello scadenziario delle rate.
 *
 * Con `?importi=resta` la stampa dice ogni rata al netto di quanto è già pagato e dell'acconto non ancora scalato, tolto dalla rata da cui lo scalerà
 * l'emissione; senza, o con un valore che non conosce, stampa tutto il piano come prima. Le cifre sono rifatte a mano:
 *  - Bianchi (la Coda): acconto di € 150,00 del 15/01/2026, 1ª rata € 300,00 → € 150,00 «di € 300,00», resta € 1.050,00; dopo l'emissione con lo scalo
 *    le stesse cifre, con «pagati € 150,00» al posto dell'acconto;
 *  - quattro casi in un piano da € 4.840,00 (pannello 3 della bozza): Bianchi pagata in parte, Galli con la rata 0 a credito, Neri con la rata 0 pagata,
 *    Verdi con l'acconto di € 200,00 e la 1ª e la 2ª pagate → restano € 2.240,00;
 *  - Rossi con l'Int. 3 (€ 200,00 a rata) e il Box 2 (€ 50,00), la 2ª emessa e non pagata, acconto di € 100,00 → 3ª dell'Int. 3 € 100,00, € 650,00 per
 *    condòmino e per unità.
 *
 * Le prove leggono l'HTML della vista che diventa il PDF (i dati presi mentre la vista si compone, rifatta con gli stessi dati) e controllano che il PDF ci sia.
 */

use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\RataQuote;
use App\Services\Gestionale\AccontiDellePersone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;

require_once __DIR__.'/Beta52VoceEntrataScenari.php';
require_once __DIR__.'/Beta3_113StagioneScenario.php';
require_once __DIR__.'/Beta3_113ChiusuraScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
    Event::fake([\App\Events\Gestionale\FatturaRegistrata::class]);
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il piano «Preventivo 2026» di quattro rate mensili dal 31/01/2026 (31/01, 28/02, 31/03, 30/04): unità interno => [persona, millesimi]; i saldi danno la rata 0. */
function sqrCaso($test, array $unita, int $preventivo, array $saldi = []): array
{
    $test->travelTo('2026-01-10 10:00:00');

    return lcdScenario($unita, 4, $saldi === [] ? 'tutte_rate' : 'rata_zero', $saldi, $preventivo, '2026-01-31', 31);
}

/**
 * L'acconto dalla rotta della pagina, come lo manda «Registra l'acconto». Nasce solo per chi non ha rate da pagare nella gestione: i piani tornano in bozza
 * per il versamento, come prima che il piano ci fosse, e poi riprendono il loro stato. Restituisce l'id della scrittura.
 */
function sqrAcconto($test, array $s, string $chi, string $importo, string $giorno): int
{
    $test->travelTo($giorno.' 10:00:00');
    $stati = DB::table('piani_rate')->where('condominio_id', $s['c']->id)->pluck('stato', 'id');
    DB::table('piani_rate')->where('condominio_id', $s['c']->id)->update(['stato' => 'bozza']);
    $test->actingAs($test->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
        'acconto' => true, 'pagante_id' => $s['persone'][$chi]->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => $giorno, 'importo_totale' => $importo,
        'descrizione' => 'Bonifico', 'gestione_id' => $s['g']->id, 'dettaglio_pagamenti' => [],
    ])->assertSessionHasNoErrors()->assertRedirect();
    foreach ($stati as $id => $stato) {
        DB::table('piani_rate')->where('id', $id)->update(['stato' => $stato]);
    }

    return (int) DB::table('scritture_contabili')->where('condominio_id', $s['c']->id)->where('tipo_movimento', 'incasso_rata')->max('id');
}

/** L'emissione dalla pagina del piano (di serie quello dello scenario), con le persone a cui scalare l'acconto. */
function sqrEmetti($test, array $s, array $numeri, string $giorno, array $scala = [], ?PianoRate $piano = null): void
{
    $test->travelTo($giorno.' 10:00:00');
    $piano ??= $s['piano'];
    $test->actingAs($test->user)->post(route('admin.gestionale.piani-rate.emetti', [$s['c'], $piano]), [
        'rate_ids' => array_map(fn ($n) => sqrRataDel($piano, $n), $numeri), 'data_emissione' => $giorno, 'invia_notifiche' => false,
    ] + ($scala === [] ? [] : ['acconti_da_scalare' => array_map(fn ($chi) => $s['persone'][$chi]->id, $scala)]))->assertSessionHasNoErrors()->assertRedirect();
}

function sqrRataDel(PianoRate $piano, int $numero): int
{
    return (int) DB::table('rate')->where('piano_rate_id', $piano->id)->where('numero_rata', $numero)->value('id');
}

/**
 * Un altro piano approvato della stessa gestione, come il piano della differenza: le rate `numero => [scadenza, [persona => [unità, centesimi]]]`, con le
 * quote scritte come le scrive il motore (da pagare, senza scrittura).
 */
function sqrAltroPiano(array $s, string $nome, array $rate): PianoRate
{
    $piano = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e']->id, 'nome' => $nome, 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => count($rate), 'giorno_scadenza' => 20, 'data_prima_scadenza' => reset($rate)[0], 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    foreach ($rate as $numero => [$scadenza, $quote]) {
        $rata = DB::table('rate')->insertGetId(['piano_rate_id' => $piano->id, 'numero_rata' => $numero, 'data_scadenza' => $scadenza, 'descrizione' => 'Rata '.$numero,
            'importo_totale' => array_sum(array_column($quote, 1)), 'stato' => 'bozza', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($quote as $chi => [$unita, $importo]) {
            DB::table('rate_quote')->insert(['rata_id' => $rata, 'anagrafica_id' => $s['persone'][$chi]->id, 'immobile_id' => $s['immobili'][$unita]->id, 'importo' => $importo,
                'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => $scadenza, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    return $piano->fresh();
}

/** La quota di una persona in una rata, sull'unità data (per chi ne ha più d'una). */
function sqrQuota(array $s, string $chi, int $numero, ?string $unita = null): int
{
    return (int) DB::table('rate_quote')->where('rata_id', lcdRata($s, $numero))->where('anagrafica_id', $s['persone'][$chi]->id)
        ->when($unita !== null, fn ($q) => $q->where('immobile_id', $s['immobili'][$unita]->id))->value('id');
}

/** L'HTML della stampa: la rotta vera, che deve dare un PDF, e la vista rifatta con i dati che la rotta le ha passato. */
function sqrStampa($test, array $s, array $query = [], ?PianoRate $piano = null, ?string $oggi = null, ?\App\Models\Esercizio $esercizio = null): string
{
    if ($oggi !== null) {
        $test->travelTo($oggi.' 10:00:00');
    }
    $dati = null;
    View::composer('pdf.gestionale.prospetto_rate', function ($view) use (&$dati) {
        $dati ??= $view->getData();
    });
    $r = $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.piani-rate.print-scadenziario', [
        'condominio' => $s['c']->id, 'esercizio' => ($esercizio ?? $s['e26'] ?? $s['e'])->id, 'pianoRate' => ($piano ?? $s['piano'])->id,
    ]).($query === [] ? '' : '?'.http_build_query($query)));
    $r->assertOk();
    expect($r->getContent())->toStartWith('%PDF')->and($dati)->not->toBeNull();

    return View::make('pdf.gestionale.prospetto_rate', $dati)->render();
}

/** Il testo che si legge di un pezzo di HTML: i tag diventano spazi, gli spazi uno solo. */
function sqrTesto(string $html): string
{
    return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/** Il testo delle righe della tabella che contengono la parola, nell'ordine. */
function sqrRighe(string $html, string $parola): array
{
    preg_match_all('#<tr\b.*?</tr>#s', $html, $m);

    return array_values(array_filter(array_map('sqrTesto', $m[0]), fn ($t) => str_contains($t, $parola)));
}

/** Le quattro persone del pannello 3 della bozza, al 20/05/2026 con la 1ª e la 2ª rata emesse e la 3ª e la 4ª no. */
function sqrQuattroCasi($test, string $accontoVerdi = '200.00'): array
{
    $s = sqrCaso($test, ['1' => ['bianchi', 250], '2' => ['galli', 250], '3' => ['neri', 250], '4' => ['verdi', 250]], 480000, [['galli', '2', -8000], ['neri', '3', 12000]]);
    sqrAcconto($test, $s, 'verdi', $accontoVerdi, '2026-01-10');
    // La 1ª e la 2ª si emettono senza scalare l'acconto di Verdi: la casella tolta.
    sqrEmetti($test, $s, [1], '2026-01-31');
    lcdIncassa($test, $s, 'bianchi', [sqrQuota($s, 'bianchi', 1) => 30000], '2026-01-31');
    lcdIncassa($test, $s, 'galli', [sqrQuota($s, 'galli', 1) => 30000], '2026-01-31');
    lcdIncassa($test, $s, 'neri', [sqrQuota($s, 'neri', 0) => 12000, sqrQuota($s, 'neri', 1) => 30000], '2026-01-31');
    lcdIncassa($test, $s, 'verdi', [sqrQuota($s, 'verdi', 1) => 30000], '2026-01-31');
    sqrEmetti($test, $s, [2], '2026-02-28');
    lcdIncassa($test, $s, 'bianchi', [sqrQuota($s, 'bianchi', 2) => 18000], '2026-02-28');
    lcdIncassa($test, $s, 'galli', [sqrQuota($s, 'galli', 2) => 30000], '2026-02-28');
    lcdIncassa($test, $s, 'neri', [sqrQuota($s, 'neri', 2) => 30000], '2026-02-28');
    lcdIncassa($test, $s, 'verdi', [sqrQuota($s, 'verdi', 2) => 30000], '2026-02-28');
    $test->travelTo('2026-05-20 10:00:00');

    return $s;
}

/** Rossi con l'Int. 3 (€ 200,00 a rata) e il Box 2 (€ 50,00): 1ª emessa e pagata, acconto di € 100,00 del 12/03/2026, 2ª emessa e non pagata. */
function sqrRossi($test): array
{
    $s = sqrCaso($test, ['3' => ['rossi', 800], 'B2' => ['rossi', 200]], 100000);
    DB::table('immobili')->where('id', $s['immobili']['3']->id)->update(['nome' => 'Int. 3']);
    DB::table('immobili')->where('id', $s['immobili']['B2']->id)->update(['nome' => 'Box 2']);
    sqrEmetti($test, $s, [1], '2026-01-31');
    lcdIncassa($test, $s, 'rossi', [sqrQuota($s, 'rossi', 1, '3') => 20000, sqrQuota($s, 'rossi', 1, 'B2') => 5000], '2026-01-31');
    sqrAcconto($test, $s, 'rossi', '100.00', '2026-03-12');
    // La 2ª si emette senza scalare l'acconto: non è pagata.
    sqrEmetti($test, $s, [2], '2026-04-01');
    $test->travelTo('2026-05-20 10:00:00');

    return $s;
}

const SQR_FRASE = 'Ogni rata è al netto di quanto risulta pagato a questa data e degli acconti non ancora scalati, tolti dalla rata da cui li scalerà l\'emissione.';
const SQR_PIEDE = '* «pagata»: la rata è pagata tutta; «di € …»: la cifra della rata nel piano. Un credito ha il segno meno e si toglie dal totale della riga, come nella '
    .'stampa «Tutto il piano». Un acconto si toglie dalla rata da cui lo scalerà l\'emissione; finché la rata non è emessa, nel piano la rata resta intera.';

// --- Il caso della Coda: Bianchi -------------------------------------------------------------------------------------------------------------------

it('Bianchi prima dell\'emissione: la 1ª rata dice € 150,00 «di € 300,00», sotto il nome l\'acconto e la rata da cui è tolto, restano € 1.050,00', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    $html = sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20');
    $testo = sqrTesto($html);

    expect($testo)->toContain('SCADENZIARIO RATE — QUANTO RESTA DA PAGARE AL 20/01/2026 — PER CONDÒMINO')
        ->and($testo)->toContain('Quanto resta da pagare al 20/01/2026. '.SQR_FRASE.' Le rate del piano approvato restano quelle: € 2.400,00 in tutto, con le cifre '
            .'intere nella stampa «Tutto il piano». Nella tabella: acconti da scalare € 150,00, restano € 2.250,00.')
        ->and(sqrRighe($html, 'Condòmino / Intestatario'))->toBe(['Condòmino / Intestatario 1ª Rata 31/01/2026 2ª Rata 28/02/2026 3ª Rata 31/03/2026 4ª Rata 30/04/2026 Resta da pagare'])
        ->and(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi acconto di € 150,00 del 15/01/2026, tolto dalla 1ª rata € 150,00 di € 300,00 € 300,00 € 300,00 € 300,00 '
            .'€ 1.050,00 piano € 1.200,00 · acconto € 150,00'])
        // Chi non ha niente da togliere non ha la riga piccola.
        ->and(sqrRighe($html, 'Rossi'))->toBe(['Rossi € 300,00 € 300,00 € 300,00 € 300,00 € 1.200,00'])
        ->and(sqrRighe($html, 'TOTALI'))->toBe(['TOTALI € 450,00 € 600,00 € 600,00 € 600,00 € 2.250,00'])
        ->and($testo)->toContain(SQR_PIEDE)
        ->and($testo)->not->toContain('Ogni condòmino può avere più unità immobiliari');

    // Il piano resta di € 300,00: senza la scelta la stampa dice le rate intere.
    expect(sqrRighe(sqrStampa($this, $s), 'Bianchi'))->toBe(['Bianchi € 300,00 € 300,00 € 300,00 € 300,00 € 1.200,00'])
        ->and((int) RataQuote::findOrFail(sqrQuota($s, 'bianchi', 1))->importo)->toBe(30000);
});

it('Bianchi dopo l\'emissione della 1ª con lo scalo: le stesse cifre, la colonna «· emessa» e «pagati € 150,00» al posto dell\'acconto', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    sqrEmetti($this, $s, [1], '2026-01-25', ['bianchi']);
    $quota = RataQuote::findOrFail(sqrQuota($s, 'bianchi', 1));
    expect((int) $quota->importo)->toBe(30000)->and((int) $quota->importo_pagato)->toBe(15000)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $s['persone']['bianchi']->id, $s['g']->id))->toBe(0);

    $html = sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-26');
    expect(sqrRighe($html, 'Condòmino / Intestatario'))->toBe(['Condòmino / Intestatario 1ª Rata 31/01/2026 · emessa 2ª Rata 28/02/2026 3ª Rata 31/03/2026 4ª Rata 30/04/2026 Resta da pagare'])
        ->and(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi € 150,00 di € 300,00 € 300,00 € 300,00 € 300,00 € 1.050,00 piano € 1.200,00 · pagati € 150,00'])
        ->and(sqrTesto($html))->toContain('Nella tabella: pagati € 150,00, restano € 2.250,00.');
});

it('con più versamenti l\'acconto dice «dal», e quando copre più di una rata le dice tutte e due', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrAcconto($this, $s, 'bianchi', '300.00', '2026-01-15');
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-18');
    $html = sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20');

    expect(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi acconto di € 450,00 dal 15/01/2026, tolto dalla 1ª e dalla 2ª rata € 0,00 di € 300,00 € 150,00 di € 300,00 € 300,00 '
        .'€ 300,00 € 750,00 piano € 1.200,00 · acconto € 450,00']);
});

// --- Le sette scelte: la stampa intera del pannello 3 --------------------------------------------------------------------------------------------

it('pannello 3: la rata pagata in parte e tutta, la rata 0 a credito e a debito pagata, l\'acconto di Verdi dalla 3ª; i totali tornano', function () {
    $s = sqrQuattroCasi($this);
    $html = sqrStampa($this, $s, ['importi' => 'resta']);
    $testo = sqrTesto($html);

    expect($testo)->toContain('SCADENZIARIO RATE — QUANTO RESTA DA PAGARE AL 20/05/2026 — PER CONDÒMINO')
        ->and($testo)->toContain('Le rate del piano approvato restano quelle: € 4.840,00 in tutto, con le cifre intere nella stampa «Tutto il piano». '
            .'Nella tabella: pagati € 2.400,00, acconti da scalare € 200,00, restano € 2.240,00.')
        ->and(sqrRighe($html, 'Condòmino / Intestatario'))->toBe(['Condòmino / Intestatario 0ª Rata saldi dell\'anno prima 1ª Rata 31/01/2026 · emessa '
            .'2ª Rata 28/02/2026 · emessa 3ª Rata 31/03/2026 4ª Rata 30/04/2026 Resta da pagare'])
        ->and(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi — pagata € 120,00 di € 300,00 € 300,00 € 300,00 € 720,00 piano € 1.200,00 · pagati € 480,00'])
        ->and(sqrRighe($html, 'Galli'))->toBe(['Galli − € 80,00 credito pagata pagata € 300,00 € 300,00 € 520,00 piano € 1.120,00 · pagati € 600,00'])
        ->and(sqrRighe($html, 'Neri'))->toBe(['Neri pagata pagata pagata € 300,00 € 300,00 € 600,00 piano € 1.320,00 · pagati € 720,00'])
        ->and(sqrRighe($html, 'Verdi'))->toBe(['Verdi acconto di € 200,00 del 10/01/2026, tolto dalla 3ª rata — pagata pagata € 100,00 di € 300,00 € 300,00 '
            .'€ 400,00 piano € 1.200,00 · pagati € 600,00 · acconto € 200,00'])
        // La colonna della 1ª resta anche se l'hanno pagata tutti; il credito della rata 0 si toglie dal totale.
        ->and(sqrRighe($html, 'TOTALI'))->toBe(['TOTALI − € 80,00 € 0,00 € 120,00 € 1.000,00 € 1.200,00 € 2.240,00']);

    // «pagata» è grigia, il credito no.
    expect($html)->toMatch('#<td[^>]*color: \#8a96a3[^>]*>\s*pagata\s*</td>#');
});

/** Le parole che solo «Solo quanto resta» scrive: nessuna deve comparire in «Tutto il piano». */
const SQR_PAROLE_NUOVE = ['QUANTO RESTA', 'Quanto resta', 'Resta da pagare', 'Resta del soggetto', 'Resta dell\'unità', 'pagata', 'di € ', 'acconto', 'emessa', 'Nella tabella',
    'credito', 'riportata', 'piano € ', 'pagati', 'tolto', 'da pagare', 'senza unità', 'saldi dell\'anno prima', 'Tutto il piano', '−'];

it('«Tutto il piano» non cambia: le cifre intere del piano, nessuna parola nuova, e di serie è la stessa stampa di «tutto» e di un valore che non conosce', function () {
    $s = sqrQuattroCasi($this);
    $diSerie = sqrStampa($this, $s);
    expect(sqrStampa($this, $s, ['importi' => 'tutto']))->toBe($diSerie)->and(sqrStampa($this, $s, ['importi' => 'boh']))->toBe($diSerie);

    // Le cifre sono quelle del piano, scritte qui: Bianchi ha pagato € 480,00, Neri € 720,00, Verdi € 600,00 e ha l'acconto, e niente di questo si legge.
    $testo = sqrTesto($diSerie);
    expect($testo)->toContain('SCADENZIARIO RATE — PER CONDÒMINO Piano rate: Preventivo 2026')
        ->and($testo)->toContain('* Ogni condòmino può avere più unità immobiliari: l\'importo mostrato è la somma di tutte le sue quote.')
        ->and(sqrRighe($diSerie, 'Condòmino / Intestatario'))->toBe(['Condòmino / Intestatario 0ª Rata 31/01/2026 1ª Rata 31/01/2026 2ª Rata 28/02/2026 3ª Rata 31/03/2026 4ª Rata 30/04/2026 TOTALE (€)'])
        ->and(sqrRighe($diSerie, 'Bianchi'))->toBe(['Bianchi — € 300,00 € 300,00 € 300,00 € 300,00 € 1.200,00'])
        ->and(sqrRighe($diSerie, 'Galli'))->toBe(['Galli € -80,00 € 300,00 € 300,00 € 300,00 € 300,00 € 1.120,00'])
        ->and(sqrRighe($diSerie, 'Neri'))->toBe(['Neri € 120,00 € 300,00 € 300,00 € 300,00 € 300,00 € 1.320,00'])
        ->and(sqrRighe($diSerie, 'Verdi'))->toBe(['Verdi — € 300,00 € 300,00 € 300,00 € 300,00 € 1.200,00'])
        ->and(sqrRighe($diSerie, 'TOTALI'))->toBe(['TOTALI € 40,00 € 1.200,00 € 1.200,00 € 1.200,00 € 1.200,00 € 4.840,00']);
    foreach (SQR_PAROLE_NUOVE as $parola) {
        expect($testo)->not->toContain($parola);
    }

    // Anche per unità, con la 2ª emessa e non pagata e l'acconto di Rossi.
    $r = sqrRossi($this);
    $perUnita = sqrStampa($this, $r, ['modalita' => 'immobile']);
    $righe = sqrRighe($perUnita, 'Rossi');
    expect(sqrStampa($this, $r, ['modalita' => 'immobile', 'importi' => 'tutto']))->toBe($perUnita)
        ->and($righe)->toHaveCount(2)
        ->and($righe[0])->toStartWith('Box 2 int. B2')->and($righe[0])->toEndWith(' Rossi P € 50,00 € 50,00 € 50,00 € 50,00 € 200,00 € 200,00')
        ->and($righe[1])->toStartWith('Int. 3 int. 3')->and($righe[1])->toEndWith(' Rossi P € 200,00 € 200,00 € 200,00 € 200,00 € 800,00 € 800,00');
    foreach (SQR_PAROLE_NUOVE as $parola) {
        expect(sqrTesto($perUnita))->not->toContain($parola);
    }
});

it('la stampa non scrive niente: le quote, il giornale e gli acconti restano come sono', function () {
    $s = sqrQuattroCasi($this);
    $prima = [DB::table('scritture_contabili')->count(), DB::table('righe_scritture')->count(), DB::table('quota_scrittura')->count(),
        DB::table('rate_quote')->orderBy('id')->get(['id', 'importo', 'importo_pagato', 'stato'])->toArray()];
    sqrStampa($this, $s, ['importi' => 'resta']);
    sqrStampa($this, $s, ['importi' => 'resta', 'modalita' => 'entrambi']);

    expect([DB::table('scritture_contabili')->count(), DB::table('righe_scritture')->count(), DB::table('quota_scrittura')->count(),
        DB::table('rate_quote')->orderBy('id')->get(['id', 'importo', 'importo_pagato', 'stato'])->toArray()])->toEqual($prima);
});

// --- Rossi: la 2ª emessa e non pagata, due unità -------------------------------------------------------------------------------------------------

it('Rossi per condòmino: l\'acconto va sulla 3ª, la prossima da emettere, e la 2ª emessa resta € 250,00; sotto il nome le sue due unità', function () {
    $s = sqrRossi($this);
    $html = sqrStampa($this, $s, ['importi' => 'resta']);

    expect(sqrRighe($html, 'Rossi'))->toBe(['Rossi 2 unità: Int. 3, Box 2 · acconto di € 100,00 del 12/03/2026, tolto dalla 3ª rata, la prossima da emettere '
        .'pagata € 250,00 € 150,00 di € 250,00 € 250,00 € 650,00 piano € 1.000,00 · pagati € 250,00 · acconto € 100,00']);
});

it('Rossi per unità: l\'acconto va prima sull\'Int. 3, il Box resta € 50,00; il totale è lo stesso, e dopo l\'emissione della 3ª con lo scalo anche le cifre', function () {
    $s = sqrRossi($this);
    $html = sqrStampa($this, $s, ['importi' => 'resta', 'modalita' => 'immobile']);
    $testo = sqrTesto($html);

    expect($testo)->toContain('SCADENZIARIO RATE — QUANTO RESTA DA PAGARE AL 20/05/2026 — PER UNITÀ IMMOBILIARE E PER SOGGETTO')
        ->and($testo)->toContain('Le rate del piano approvato restano quelle: € 1.000,00 in tutto, con le cifre intere nella stampa «Tutto il piano». '
            .'Nella tabella: pagati € 250,00, acconti da scalare € 100,00, restano € 650,00.')
        ->and(sqrRighe($html, 'Soggetto'))->toBe(['Unità Soggetto Ruolo 1ª Rata 31/01/2026 · emessa 2ª Rata 28/02/2026 · emessa 3ª Rata 31/03/2026 4ª Rata 30/04/2026 '
            .'Resta del soggetto Resta dell\'unità']);
    // Le unità nell'ordine di «Tutto il piano», per nome: il Box 2 prima dell'Int. 3.
    $righe = sqrRighe($html, 'Rossi');
    expect($righe)->toHaveCount(2)
        ->and($righe[0])->toStartWith('Box 2 int. B2')
        ->and($righe[0])->toEndWith('Rossi P pagata € 50,00 € 50,00 € 50,00 € 150,00 piano € 200,00 · pagati € 50,00 € 150,00')
        ->and($righe[1])->toStartWith('Int. 3 int. 3')
        ->and($righe[1])->toEndWith('Rossi acconto di € 100,00, tolto dalla 3ª rata P pagata € 200,00 € 100,00 di € 200,00 € 200,00 € 500,00 '
            .'piano € 800,00 · pagati € 200,00 · acconto € 100,00 € 500,00')
        ->and(sqrRighe($html, 'TOTALI'))->toBe(['TOTALI € 0,00 € 250,00 € 150,00 € 250,00 € 650,00 € 650,00']);

    // L'emissione della 3ª con lo scalo mette l'acconto dove la stampa l'aveva tolto: sull'Int. 3.
    sqrEmetti($this, $s, [3], '2026-05-25', ['rossi']);
    expect((int) RataQuote::findOrFail(sqrQuota($s, 'rossi', 3, '3'))->importo_pagato)->toBe(10000)
        ->and((int) RataQuote::findOrFail(sqrQuota($s, 'rossi', 3, 'B2'))->importo_pagato)->toBe(0);
    $dopo = sqrStampa($this, $s, ['importi' => 'resta', 'modalita' => 'immobile'], null, '2026-05-26');
    $righe = sqrRighe($dopo, 'Rossi');
    expect($righe[0])->toEndWith('Rossi P pagata € 50,00 € 50,00 € 50,00 € 150,00 piano € 200,00 · pagati € 50,00 € 150,00')
        ->and($righe[1])->toEndWith('Rossi P pagata € 200,00 € 100,00 di € 200,00 € 200,00 € 500,00 piano € 800,00 · pagati € 300,00 € 500,00')
        ->and(sqrRighe($dopo, 'TOTALI'))->toBe(['TOTALI € 0,00 € 250,00 € 150,00 € 250,00 € 650,00 € 650,00']);
});

it('«Entrambi i prospetti»: il titolo con la data anche nell\'intestazione ripetuta, e le due tabelle con lo stesso totale', function () {
    $s = sqrRossi($this);
    $html = sqrStampa($this, $s, ['importi' => 'resta', 'modalita' => 'entrambi']);
    $testo = sqrTesto($html);

    expect(substr_count($testo, 'SCADENZIARIO RATE — QUANTO RESTA DA PAGARE AL 20/05/2026 — PER CONDÒMINO E PER UNITÀ IMMOBILIARE'))->toBe(2)
        ->and(substr_count($testo, 'Nella tabella: pagati € 250,00, acconti da scalare € 100,00, restano € 650,00.'))->toBe(2)
        ->and(sqrRighe($html, 'TOTALI'))->toBe(['TOTALI € 0,00 € 250,00 € 150,00 € 250,00 € 650,00', 'TOTALI € 0,00 € 250,00 € 150,00 € 250,00 € 650,00 € 650,00']);
});

// --- La convocazione e l'anno dopo -------------------------------------------------------------------------------------------------------------

it('la convocazione dell\'assemblea allega tutto il piano anche con un acconto da scalare, e lo chiede con «tutto»', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    $this->travelTo('2026-01-20 10:00:00');
    // Il controller della stampa che la convocazione chiama, con una spia sulla richiesta che riceve.
    $richieste = new ArrayObject();
    app()->instance(\App\Http\Controllers\Gestionale\PianiRate\PianoRatePrintController::class, new class($richieste) extends \App\Http\Controllers\Gestionale\PianiRate\PianoRatePrintController {
        public function __construct(private ArrayObject $richieste) {}

        public function scadenziario(Request $request, \App\Models\Condominio $condominio, \App\Models\Esercizio $esercizio, PianoRate $pianoRate,
            \App\Services\PDF\PdfService $pdfService, \App\Services\PianoRateQuoteService $quoteService)
        {
            $this->richieste[] = $request->all();

            return parent::scadenziario($request, $condominio, $esercizio, $pianoRate, $pdfService, $quoteService);
        }
    });
    $dati = null;
    View::composer('pdf.gestionale.prospetto_rate', function ($view) use (&$dati) {
        $dati ??= $view->getData();
    });
    $assemblea = new \App\Models\Assemblee\Assemblea();
    $assemblea->setRelation('condominio', $s['c']);
    $stampe = (fn () => $this->stampeDelPiano($assemblea, $s['e'], $s['piano']->fresh()))->call(app(\App\Services\Assemblee\Convocazione\VersioniDelPreventivo::class));

    expect($stampe['scadenziario'] ?? '')->toStartWith('%PDF')->and($dati)->not->toBeNull();
    $html = View::make('pdf.gestionale.prospetto_rate', $dati)->render();
    expect(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi € 300,00 € 300,00 € 300,00 € 300,00 € 1.200,00'])
        ->and(sqrTesto($html))->not->toContain('QUANTO RESTA')
        ->and($richieste->getArrayCopy())->toBe([['modalita' => 'anagrafica', 'importi' => 'tutto']]);
    app()->forgetInstance(\App\Http\Controllers\Gestionale\PianiRate\PianoRatePrintController::class);
});

it('l\'acconto per le rate dell\'esercizio dopo non si toglie dalle rate di un piano dello stesso esercizio', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    $id = sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    DB::table('scritture_contabili')->where('id', $id)->update(['acconto_anno_dopo' => 1]);
    $html = sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20');

    expect(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi € 300,00 € 300,00 € 300,00 € 300,00 € 1.200,00'])
        ->and(sqrTesto($html))->toContain('Nella tabella: restano € 2.400,00.');
});

// --- I casi decisi nel codice -----------------------------------------------------------------------------------------------------------------

it('il credito della rata 0 già usato tutto dice «credito usato» e conta zero; la rata che l\'ha preso resta di quanto manca', function () {
    $s = sqrQuattroCasi($this);
    // Galli usa il credito di € 80,00 sulla 3ª, con un incasso a zero come «Usa credito».
    lcdIncassa($this, $s, 'galli', [sqrQuota($s, 'galli', 3) => 8000, sqrQuota($s, 'galli', 0) => -8000], '2026-05-20');
    $html = sqrStampa($this, $s, ['importi' => 'resta']);

    expect(sqrRighe($html, 'Galli'))->toBe(['Galli credito usato pagata pagata € 220,00 di € 300,00 € 300,00 € 520,00 piano € 1.120,00 · pagati € 600,00']);
});

it('il credito della rata 0 rimborsato con «Rimborsa» dice «credito rimborsato», non «credito usato»', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['galli', 500]], 240000, [['galli', '2', -8000]]);
    // Galli paga le quattro rate e chiede indietro il credito di € 80,00.
    $this->travelTo('2026-01-15 10:00:00');
    lcdIncassa($this, $s, 'galli', [sqrQuota($s, 'galli', 1) => 30000, sqrQuota($s, 'galli', 2) => 30000, sqrQuota($s, 'galli', 3) => 30000, sqrQuota($s, 'galli', 4) => 30000], '2026-01-12');
    $this->actingAs($this->user)->post(route('admin.gestionale.anagrafiche.rimborsi.store', [$s['c'], $s['persone']['galli']]), [
        'rata_quote_id' => sqrQuota($s, 'galli', 0), 'cassa_id' => $s['cassa']->id, 'data_rimborso' => '2026-01-15', 'importo' => '80,00',
    ])->assertSessionHasNoErrors();
    expect((int) DB::table('rate_quote')->where('id', sqrQuota($s, 'galli', 0))->value('importo_pagato'))->toBe(-8000);
    $html = sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20');

    expect(sqrRighe($html, 'Galli'))->toBe(['Galli credito rimborsato pagata pagata pagata pagata € 0,00 piano € 1.120,00 · pagati € 1.120,00']);
});

it('una quota pagata più del dovuto è un credito: col meno, «di € 300,00», e il totale della riga lo toglie', function () {
    $s = sqrQuattroCasi($this);
    DB::table('rate_quote')->where('id', sqrQuota($s, 'bianchi', 1))->update(['importo_pagato' => 35000]);
    $html = sqrStampa($this, $s, ['importi' => 'resta']);

    expect(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi — − € 50,00 credito · di € 300,00 € 120,00 di € 300,00 € 300,00 € 300,00 € 670,00 piano € 1.200,00 · pagati € 530,00']);
});

it('l\'acconto che avanza dopo le rate da emettere resta in acconto, e la frase lo dice; senza rate da emettere non si toglie da nessuna cella', function () {
    $s = sqrQuattroCasi($this, '1500.00');
    $html = sqrStampa($this, $s, ['importi' => 'resta']);
    expect(sqrRighe($html, 'Verdi'))->toBe(['Verdi acconto di € 1.500,00 del 10/01/2026: € 600,00 tolti dalla 3ª e dalla 4ª rata; € 900,00 restano in acconto '
        .'— pagata pagata € 0,00 di € 300,00 € 0,00 di € 300,00 € 0,00 piano € 1.200,00 · pagati € 600,00 · acconto € 600,00']);

    // Emesse anche la 3ª e la 4ª, senza lo scalo: l'acconto resta, sotto il nome, e le celle dicono le rate come sono.
    sqrEmetti($this, $s, [3, 4], '2026-05-20');
    $html = sqrStampa($this, $s, ['importi' => 'resta']);
    expect(sqrRighe($html, 'Verdi'))->toBe(['Verdi acconto di € 1.500,00 del 10/01/2026, resta in acconto: in questo piano non c\'è una rata da emettere da cui toglierlo '
        .'— pagata pagata € 300,00 € 300,00 € 600,00 piano € 1.200,00 · pagati € 600,00']);
});

it('con due piani approvati nella stessa gestione l\'acconto si toglie una volta sola, per scadenza: ogni stampa dice la sua parte e dove va il resto', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    // Il piano della differenza ha la sua rata il 20/01/2026, prima della 1ª del preventivo (31/01/2026): l'acconto di € 150,00 va prima lì.
    $differenza = sqrAltroPiano($s, 'Piano della differenza 2026', [1 => ['2026-01-20', ['bianchi' => ['1', 10000]]]]);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    $this->travelTo('2026-01-18 10:00:00');
    $preventivo = sqrRighe(sqrStampa($this, $s, ['importi' => 'resta']), 'Bianchi');
    $diff = sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], $differenza), 'Bianchi');

    expect($preventivo)->toBe(['Bianchi acconto di € 150,00 del 15/01/2026: € 50,00 tolti dalla 1ª rata; € 100,00 vanno sulle rate di «Piano della differenza 2026» '
            .'€ 250,00 di € 300,00 € 300,00 € 300,00 € 300,00 € 1.150,00 piano € 1.200,00 · acconto € 50,00'])
        ->and($diff)->toBe(['Bianchi acconto di € 150,00 del 15/01/2026: € 100,00 tolti dalla 1ª rata; € 50,00 vanno sulle rate di «Preventivo 2026» '
            .'€ 0,00 di € 100,00 € 0,00 piano € 100,00 · acconto € 100,00']);

    // Le emissioni, ognuna alla sua scadenza e con lo scalo, fanno ciò che le stampe dicevano: € 100,00 sulla differenza, € 50,00 sulla 1ª.
    sqrEmetti($this, $s, [1], '2026-01-20', ['bianchi'], $differenza);
    sqrEmetti($this, $s, [1], '2026-01-31', ['bianchi']);
    expect((int) DB::table('rate_quote')->where('rata_id', sqrRataDel($differenza, 1))->value('importo_pagato'))->toBe(10000)
        ->and((int) DB::table('rate_quote')->where('id', sqrQuota($s, 'bianchi', 1))->value('importo_pagato'))->toBe(5000);
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta']), 'Bianchi'))->toBe(['Bianchi € 250,00 di € 300,00 € 300,00 € 300,00 € 300,00 € 1.150,00 piano € 1.200,00 · pagati € 50,00']);
});

it('con due piani nella stessa gestione e la rata dell\'altro dopo, l\'acconto che basta per la prima rata non si legge anche nell\'altro piano', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    $cancello = sqrAltroPiano($s, 'Lavori al cancello', [1 => ['2026-03-31', ['bianchi' => ['1', 10000]]]]);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    $this->travelTo('2026-01-20 10:00:00');

    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta']), 'Bianchi')[0])->toStartWith('Bianchi acconto di € 150,00 del 15/01/2026, tolto dalla 1ª rata € 150,00 di € 300,00')
        ->and(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], $cancello), 'Bianchi'))->toBe(['Bianchi acconto di € 150,00 del 15/01/2026, va sulle rate di «Preventivo 2026» '
            .'€ 100,00 € 100,00'])
        ->and(sqrTesto(sqrStampa($this, $s, ['importi' => 'resta'], $cancello)))->toContain('Nella tabella: restano € 100,00.');
});

it('un piano in bozza: la frase non dice «approvato»', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    DB::table('piani_rate')->where('id', $s['piano']->id)->update(['stato' => 'bozza']);
    $testo = sqrTesto(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20'));

    expect($testo)->toContain('Le rate del piano restano quelle: € 2.400,00 in tutto, con le cifre intere nella stampa «Tutto il piano». Nella tabella: acconti da scalare € 150,00, restano € 2.250,00.')
        ->and($testo)->not->toContain('piano approvato');
});

it('una quota riportata da una chiusura dice «riportata nel 2027» al posto di «pagata», e la riga piccola dice quanto è riportato', function () {
    $s = chiCaso($this);
    chiApprova($this, $s);
    $html = sqrStampa($this, $s, ['importi' => 'resta']);

    expect(sqrRighe($html, 'Bianchi'))->toBe(['Bianchi pagata pagata pagata riportata nel 2027 € 0,00 piano € 1.200,00 · pagati € 1.000,00 · riportati nel 2027 € 200,00'])
        ->and(sqrTesto($html))->toContain('Nella tabella: pagati € 2.200,00, riportati nel 2027 € 200,00, restano € 0,00.')
        ->and(sqrTesto($html))->toContain('«riportata nel 2027»: la chiusura dell\'esercizio l\'ha portata nei saldi del 2027.');
});

// --- Le correzioni dopo lo scettico della tappa 4 ---------------------------------------------------------------------------------------------------

it('la rata 0 lasciata da emettere dopo la 1ª e la 2ª prende l\'acconto dopo le rate che vengono: 3ª € 100,00 e 0ª € 50,00, come dopo l\'emissione della 3ª', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '4' => ['verdi', 500]], 240000, [['verdi', '4', 5000]]);
    sqrAcconto($this, $s, 'verdi', '200.00', '2026-01-10');
    // Senza rate emesse l'ordine è quello dei numeri: prima la 0ª, poi la 1ª.
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20'), 'Verdi'))->toBe(['Verdi acconto di € 200,00 del 10/01/2026, tolto dalla 0ª e dalla 1ª rata '
        .'€ 0,00 di € 50,00 € 150,00 di € 300,00 € 300,00 € 300,00 € 300,00 € 1.050,00 piano € 1.250,00 · acconto € 200,00']);

    // La 1ª e la 2ª si emettono senza la 0ª, e Verdi le paga: la 0ª è rimasta indietro.
    sqrEmetti($this, $s, [1], '2026-01-31');
    lcdIncassa($this, $s, 'verdi', [sqrQuota($s, 'verdi', 1) => 30000], '2026-01-31');
    sqrEmetti($this, $s, [2], '2026-02-28');
    lcdIncassa($this, $s, 'verdi', [sqrQuota($s, 'verdi', 2) => 30000], '2026-02-28');
    $prima = sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-05-20'), 'Verdi');
    expect($prima)->toBe(['Verdi acconto di € 200,00 del 10/01/2026, tolto dalla 3ª rata € 50,00 pagata pagata € 100,00 di € 300,00 € 300,00 € 450,00 '
        .'piano € 1.250,00 · pagati € 600,00 · acconto € 200,00']);

    sqrEmetti($this, $s, [3], '2026-05-25', ['verdi']);
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-05-26'), 'Verdi'))->toBe(['Verdi € 50,00 pagata pagata € 100,00 di € 300,00 € 300,00 € 450,00 '
        .'piano € 1.250,00 · pagati € 800,00']);
});

it('per condòmino un credito su un\'unità e un debito sull\'altra nella stessa rata non fanno «pagata»: € 0,00 con il credito e quanto è da pagare', function () {
    // Il credito di − € 80,00 sull'Int. 3 e € 300,00 sul Box 2, di cui € 220,00 versati: la somma fa zero, ma tutte e due le quote sono aperte.
    $s = sqrCaso($this, ['3' => ['rossi', 500], 'B2' => ['rossi', 500]], 240000, [['rossi', '3', -8000], ['rossi', 'B2', 30000]]);
    $this->travelTo('2026-01-16 10:00:00');
    lcdIncassa($this, $s, 'rossi', [sqrQuota($s, 'rossi', 0, 'B2') => 22000], '2026-01-16');
    $html = sqrStampa($this, $s, ['importi' => 'resta', 'modalita' => 'entrambi'], null, '2026-01-20');
    $riga = sqrRighe($html, 'Rossi')[0];
    expect($riga)->toContain(' € 0,00 credito − € 80,00 · da pagare € 80,00 € 600,00 € 600,00 € 600,00 € 600,00 € 2.400,00 piano € 2.620,00 · pagati € 220,00')
        ->and($riga)->not->toContain('pagata');
    // Per unità le due quote restano come sono (le unità per nome: «Interno 3», poi «Interno B2»).
    $unita = sqrRighe($html, 'Rossi P');
    expect($unita[0])->toContain('Rossi P − € 80,00 credito ')->and($unita[1])->toContain('Rossi P € 80,00 di € 300,00 ');

    // − € 80,00 e € 80,00 senza versamenti: la stessa riga breve, al posto di «—».
    $s = sqrCaso($this, ['3' => ['rossi', 500], 'B2' => ['rossi', 500]], 240000, [['rossi', '3', -8000], ['rossi', 'B2', 8000]]);
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20'), 'Rossi')[0])->toContain(' € 0,00 credito − € 80,00 · da pagare € 80,00 € 600,00');
});

it('per unità le quote senza unità restano fuori come in «Tutto il piano», e una riga sotto la tabella dice la cifra e il totale con loro', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    DB::table('rate_quote')->insert(['rata_id' => lcdRata($s, 1), 'anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => null, 'importo' => 10000,
        'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => '2026-01-31', 'created_at' => now(), 'updated_at' => now()]);
    sqrAcconto($this, $s, 'bianchi', '350.00', '2026-01-15');
    $testo = sqrTesto(sqrStampa($this, $s, ['importi' => 'resta', 'modalita' => 'entrambi'], null, '2026-01-20'));

    expect($testo)->toContain('Nella tabella: acconti da scalare € 350,00, restano € 2.150,00.')
        ->and($testo)->toContain('Nella tabella: acconti da scalare € 300,00, restano € 2.100,00.')
        ->and($testo)->toContain('* Non sono in questa tabella le quote senza unità immobiliare, come nella stampa «Tutto il piano»: di Bianchi, '
            .'piano € 100,00 · acconto € 50,00, resta € 50,00. Con queste, quanto resta è € 2.150,00.');
});

it('un acconto con le rate da emettere già pagate tutte dice che quelle rate non chiedono più niente', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrAcconto($this, $s, 'bianchi', '100.00', '2026-01-10');
    $this->travelTo('2026-01-12 10:00:00');
    lcdIncassa($this, $s, 'bianchi', [sqrQuota($s, 'bianchi', 1) => 30000, sqrQuota($s, 'bianchi', 2) => 30000, sqrQuota($s, 'bianchi', 3) => 30000, sqrQuota($s, 'bianchi', 4) => 30000], '2026-01-12');

    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20'), 'Bianchi'))->toBe(['Bianchi acconto di € 100,00 del 10/01/2026, resta in acconto: '
        .'le rate da emettere di questo piano non chiedono più niente pagata pagata pagata pagata € 0,00 piano € 1.200,00 · pagati € 1.200,00']);
});

it('l\'emissione di due rate insieme le prende nell\'ordine del numero anche se la 2ª è nata prima: lo scalo va prima sulla 1ª, come dice la stampa', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    // La rata nata prima (l'id più basso) diventa la 2ª, l'altra la 1ª, con le loro scadenze.
    $vecchia = sqrRataDel($s['piano'], 1);
    $nuova = sqrRataDel($s['piano'], 2);
    DB::table('rate')->where('id', $vecchia)->update(['numero_rata' => 99]);
    DB::table('rate')->where('id', $nuova)->update(['numero_rata' => 1, 'data_scadenza' => '2026-01-31']);
    DB::table('rate')->where('id', $vecchia)->update(['numero_rata' => 2, 'data_scadenza' => '2026-02-28']);
    DB::table('rate_quote')->where('rata_id', $nuova)->update(['data_scadenza' => '2026-01-31']);
    DB::table('rate_quote')->where('rata_id', $vecchia)->update(['data_scadenza' => '2026-02-28']);
    expect($vecchia)->toBeLessThan($nuova);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20'), 'Bianchi')[0])->toStartWith('Bianchi acconto di € 150,00 del 15/01/2026, tolto dalla 1ª rata € 150,00 di € 300,00 € 300,00');

    sqrEmetti($this, $s, [1, 2], '2026-01-31', ['bianchi']);
    $pagato = fn (int $rata) => (int) DB::table('rate_quote')->where('rata_id', $rata)->where('anagrafica_id', $s['persone']['bianchi']->id)->value('importo_pagato');
    expect($pagato($nuova))->toBe(15000)->and($pagato($vecchia))->toBe(0);
});

it('un piano del 2027 con l\'acconto «per l\'anno dopo» versato nel 2026: la stampa del 2027 lo toglie dalla 1ª, quella del 2026 no, come le emissioni', function () {
    $s = chiCaso($this, ['emesse' => [1, 2, 3], 'pagate' => ['bianchi' => [1 => 30000, 2 => 30000, 3 => 30000], 'rossi' => [1 => 30000, 2 => 30000, 3 => 30000]], 'versione' => false,
        'prima_di_terminare' => function (array $s) {
            $this->travelTo('2026-12-10 10:00:00');
            $this->actingAs($this->user)->from('/x')->post(route('admin.gestionale.movimenti-rate.store', [$s['c']]), [
                'acconto' => true, 'acconto_anno_dopo' => true, 'pagante_id' => $s['persone']['bianchi']->id, 'cassa_id' => $s['cassa']->id, 'data_pagamento' => '2026-12-10',
                'importo_totale' => '120.00', 'descrizione' => 'Bonifico', 'gestione_id' => $s['g']->id, 'dettaglio_pagamenti' => [],
            ])->assertSessionHasNoErrors();
        }]);
    // Il piano del 2027 sulla stessa ordinaria, approvato; nel 2026 la 4ª è ancora da emettere.
    DB::table('conti')->where('id', $s['voce']->id)->update(['importo' => 240000]);
    $piano27 = PianoRate::create(['gestione_id' => $s['g']->id, 'condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'nome' => 'Ordinaria 2027', 'stato' => 'approvato',
        'tipo' => 'ordinario', 'numero_rate' => 4, 'giorno_scadenza' => 5, 'data_prima_scadenza' => '2027-03-05', 'metodo_distribuzione' => 'tutte_rate', 'applica_saldi' => false]);
    app(\App\Actions\PianoRate\GeneratePianoRateAction::class)->execute($piano27, forzaApplicazioneSaldi: false, accettaDestinatari: true, notaDestinatari: 'Prova', esercizio: $s['e27']);
    $piano27 = $piano27->fresh();

    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], $piano27, '2027-02-10', $s['e27']), 'Bianchi'))->toBe(['Bianchi acconto di € 120,00 del 10/12/2026, tolto dalla 1ª rata '
        .'€ 180,00 di € 300,00 € 300,00 € 300,00 € 300,00 € 1.080,00 piano € 1.200,00 · acconto € 120,00'])
        ->and(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2027-02-10'), 'Bianchi'))->toBe(['Bianchi pagata pagata pagata € 300,00 € 300,00 piano € 1.200,00 · pagati € 900,00']);

    sqrEmetti($this, $s, [1], '2027-02-10', ['bianchi'], $piano27);
    expect((int) DB::table('rate_quote')->where('rata_id', sqrRataDel($piano27, 1))->where('anagrafica_id', $s['persone']['bianchi']->id)->value('importo_pagato'))->toBe(12000)
        ->and(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], $piano27, '2027-02-11', $s['e27']), 'Bianchi'))->toBe(['Bianchi € 180,00 di € 300,00 € 300,00 € 300,00 € 300,00 '
            .'€ 1.080,00 piano € 1.200,00 · pagati € 120,00']);
});

it('una quota nata dopo l\'emissione della sua rata non prende l\'acconto, come per l\'emissione: l\'acconto va sulla rata dopo', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrEmetti($this, $s, [1], '2026-01-31');
    lcdIncassa($this, $s, 'bianchi', [sqrQuota($s, 'bianchi', 1) => 30000], '2026-01-31');
    // La 1ª è emessa in parte: la quota nuova non è a giornale, e l'emissione non la riprende («già emessa»).
    DB::table('rate_quote')->insert(['rata_id' => lcdRata($s, 1), 'anagrafica_id' => $s['persone']['bianchi']->id, 'immobile_id' => $s['immobili']['1']->id, 'importo' => 5000,
        'importo_pagato' => 0, 'stato' => 'da_pagare', 'data_scadenza' => '2026-01-31', 'created_at' => now(), 'updated_at' => now()]);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-02-10');
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-02-15'), 'Bianchi'))->toBe(['Bianchi acconto di € 150,00 del 10/02/2026, tolto dalla 2ª rata, la prossima da emettere '
        .'€ 50,00 di € 350,00 € 150,00 di € 300,00 € 300,00 € 300,00 € 800,00 piano € 1.250,00 · pagati € 300,00 · acconto € 150,00']);

    sqrEmetti($this, $s, [2], '2026-02-28', ['bianchi']);
    expect((int) DB::table('rate_quote')->where('id', sqrQuota($s, 'bianchi', 2))->value('importo_pagato'))->toBe(15000)
        ->and(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-03-01'), 'Bianchi'))->toBe(['Bianchi € 50,00 di € 350,00 € 150,00 di € 300,00 € 300,00 € 300,00 € 800,00 '
            .'piano € 1.250,00 · pagati € 450,00']);
});

// --- Coda 1193 (decisione 1603 (2)): la finestra dell'emissione sa le rate, quelle dello scalo e se c'è una rata dopo --------------------------------

/** Le persone del riquadro degli acconti della finestra dell'emissione, dalla rotta vera, per le rate date del piano dello scenario. */
function sqrFinestra($test, array $s, array $numeri): array
{
    $ids = implode('&', array_map(fn ($n) => 'rate_ids[]='.sqrRataDel($s['piano'], $n), $numeri));

    return $test->actingAs($test->user)->getJson(route('admin.gestionale.piani-rate.acconti-da-scalare', [$s['c'], $s['piano']]).'?'.$ids)->assertOk()->json('persone');
}

it('Coda 1193 — Rossi: la stampa toglie l\'acconto dalla 3ª, e la finestra della 3ª dice la 3ª, € 250,00 senza lo scalo, la stessa rata dello scalo e che dopo c\'è la 4ª', function () {
    $s = sqrRossi($this);
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta']), 'Rossi')[0])->toContain('tolto dalla 3ª rata');

    // Le chiavi di prima restano; le nuove dicono la rata della frase (una sola, anche con le due quote dell'Int. 3 e del Box 2), quella dello scalo e la 4ª dopo.
    $una = sqrFinestra($this, $s, [3]);
    expect($una)->toHaveCount(1)
        ->and($una[0])->toMatchArray(['anagrafica_id' => $s['persone']['rossi']->id, 'acconto' => 10000, 'chiede' => 25000, 'scalato' => 10000, 'resta' => 15000,
            'rate' => [3], 'pagato' => 0, 'rata_dopo' => true])
        ->and($una[0]['chiede_formattato'])->toBe('€ 250,00')->and($una[0]['resta_formattato'])->toBe('€ 150,00');

    // La 3ª e la 4ª insieme: la cifra di tutte e due, lo scalo sulla 3ª (l'acconto non basta per la 4ª), e dopo la 4ª il piano non ha altre rate.
    $due = sqrFinestra($this, $s, [3, 4]);
    expect($due[0])->toMatchArray(['chiede' => 50000, 'scalato' => 10000, 'rate' => [3, 4], 'rata_dopo' => false])
        // La 4ª sola, con la 3ª ancora da emettere (un'emissione fuori ordine): la 3ª è una rata da cui l'acconto si toglie, e la finestra non dice «non c'è un'altra rata».
        ->and(sqrFinestra($this, $s, [4])[0])->toMatchArray(['rate' => [4], 'rata_dopo' => true]);
});

it('Coda 1193 — un acconto che copre più rate: la finestra della 1ª e della 2ª dice lo scalo su tutte e due, come la stampa «dalla 1ª e dalla 2ª rata»', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    sqrAcconto($this, $s, 'bianchi', '450.00', '2026-01-15');
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-01-20'), 'Bianchi')[0])->toContain('tolto dalla 1ª e dalla 2ª rata')
        ->and(sqrFinestra($this, $s, [1, 2])[0])->toMatchArray(['chiede' => 60000, 'scalato' => 45000, 'rate' => [1, 2], 'rata_dopo' => true]);
});

it('Coda 1193 — tolta la spunta, la 3ª di Rossi si emette intera e l\'acconto resta per la rata dopo: la finestra della 4ª lo propone di nuovo e la stampa lo toglie dalla 4ª', function () {
    $s = sqrRossi($this);
    sqrEmetti($this, $s, [3], '2026-05-20');
    $rossi = $s['persone']['rossi']->id;
    expect((int) DB::table('rate_quote')->where('rata_id', lcdRata($s, 3))->where('anagrafica_id', $rossi)->sum('importo_pagato'))->toBe(0)
        ->and(app(AccontiDellePersone::class)->saldoDi((int) $s['c']->id, $rossi))->toBe(10000)
        ->and(sqrFinestra($this, $s, [4])[0])->toMatchArray(['anagrafica_id' => $rossi, 'acconto' => 10000, 'chiede' => 25000, 'scalato' => 10000, 'rate' => [4],
            'rata_dopo' => false])
        ->and(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-05-21'), 'Rossi')[0])->toContain('tolto dalla 4ª rata');
});

// --- Coda 1193, dopo lo scettico della tappa 4d: la finestra legge «la rata dopo» come la stampa, senza dire da quale rata la stampa toglieva l'acconto -----

it('Coda 1193 — la 0ª rimasta indietro è una rata dopo: l\'acconto della 4ª, l\'ultima, va ancora alla 0ª, come dice la stampa «dalla 0ª e dalla 4ª rata»', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '4' => ['verdi', 500]], 240000, [['verdi', '4', 5000]]);
    sqrAcconto($this, $s, 'verdi', '700.00', '2026-01-10');
    sqrEmetti($this, $s, [1], '2026-01-31');
    lcdIncassa($this, $s, 'verdi', [sqrQuota($s, 'verdi', 1) => 30000], '2026-01-31');
    sqrEmetti($this, $s, [2], '2026-02-28');
    lcdIncassa($this, $s, 'verdi', [sqrQuota($s, 'verdi', 2) => 30000], '2026-02-28');
    sqrEmetti($this, $s, [3], '2026-03-31', ['verdi']);
    $verdi = $s['persone']['verdi']->id;

    // La stampa del 10/04 toglie l'acconto dalla 0ª e dalla 4ª, e ne lascia in acconto.
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-04-10'), 'Verdi')[0])->toContain('tolti dalla 0ª e dalla 4ª rata; € 50,00 restano in acconto');
    // Alla 4ª, tolta la spunta: dopo la 4ª nel piano non c'è altro, ma la 0ª è ancora da emettere e prende l'acconto.
    expect(sqrFinestra($this, $s, [4])[0])->toMatchArray(['anagrafica_id' => $verdi, 'rate' => [4], 'rata_dopo' => true]);
    // Emesse insieme la 0ª e la 4ª (la 0ª va con la 4ª): dopo non c'è più niente, e la finestra lo dice.
    expect(sqrFinestra($this, $s, [0, 4])[0])->toMatchArray(['rate' => [0, 4], 'rata_dopo' => false]);
});

it('Coda 1193 — la 0ª rimasta indietro scelta con la 3ª: la finestra dice le due rate e che dopo c\'è la 4ª, senza dire da quale la stampa toglieva l\'acconto', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '4' => ['verdi', 500]], 240000, [['verdi', '4', 5000]]);
    sqrAcconto($this, $s, 'verdi', '200.00', '2026-01-10');
    sqrEmetti($this, $s, [1], '2026-01-31');
    lcdIncassa($this, $s, 'verdi', [sqrQuota($s, 'verdi', 1) => 30000], '2026-01-31');
    sqrEmetti($this, $s, [2], '2026-02-28');
    lcdIncassa($this, $s, 'verdi', [sqrQuota($s, 'verdi', 2) => 30000], '2026-02-28');
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-05-20'), 'Verdi')[0])->toContain('tolto dalla 3ª rata');

    $finestra = sqrFinestra($this, $s, [0, 3])[0];
    expect($finestra)->toMatchArray(['rate' => [0, 3], 'chiede' => 35000, 'rata_dopo' => true])->and($finestra)->not->toHaveKey('rate_dello_scalo');
});

it('Coda 1193 — due piani della stessa gestione: con tutte le rate del preventivo scelte l\'acconto va ancora al piano della differenza, e la finestra lo dice', function () {
    $s = sqrCaso($this, ['1' => ['bianchi', 500], '2' => ['rossi', 500]], 240000);
    $differenza = sqrAltroPiano($s, 'Piano della differenza 2026', [1 => ['2026-01-20', ['bianchi' => ['1', 15000]]]]);
    sqrAcconto($this, $s, 'bianchi', '150.00', '2026-01-15');
    $this->travelTo('2026-01-18 10:00:00');
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta']), 'Bianchi')[0])->toContain('va sulle rate di «Piano della differenza 2026»');

    // Tutte e quattro le rate del preventivo emesse senza lo scalo: dopo, nel preventivo, non c'è niente; nell'altro piano sì.
    expect(sqrFinestra($this, $s, [1, 2, 3, 4])[0])->toMatchArray(['rate' => [1, 2, 3, 4], 'rata_dopo' => true]);
    // Senza l'altro piano, la stessa scelta non ha una rata dopo.
    DB::table('piani_rate')->where('id', $differenza->id)->update(['stato' => 'bozza']);
    expect(sqrFinestra($this, $s, [1, 2, 3, 4])[0])->toMatchArray(['rata_dopo' => false]);
});

it('Coda 1193 — un acconto dato prima di un\'emissione senza lo scalo: la stampa del 20/03 diceva la 2ª, la finestra della 3ª del 20/05 non dice niente di quella stampa', function () {
    $s = sqrCaso($this, ['3' => ['rossi', 800], 'B2' => ['rossi', 200]], 100000);
    sqrEmetti($this, $s, [1], '2026-01-31');
    lcdIncassa($this, $s, 'rossi', [sqrQuota($s, 'rossi', 1, '3') => 20000, sqrQuota($s, 'rossi', 1, 'B2') => 5000], '2026-01-31');
    sqrAcconto($this, $s, 'rossi', '100.00', '2026-03-12');
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-03-20'), 'Rossi')[0])->toContain('tolto dalla 2ª rata');
    sqrEmetti($this, $s, [2], '2026-04-01');
    expect(sqrRighe(sqrStampa($this, $s, ['importi' => 'resta'], null, '2026-05-20'), 'Rossi')[0])->toContain('tolto dalla 3ª rata');

    $finestra = sqrFinestra($this, $s, [3])[0];
    expect($finestra)->toMatchArray(['rate' => [3], 'chiede' => 25000, 'pagato' => 0, 'rata_dopo' => true])->and($finestra)->not->toHaveKey('rate_dello_scalo');
});

it('Coda 1193 — Rossi ha già pagato € 50,00 della 3ª prima che sia emessa: la finestra lo sa (`pagato`) e chiede ancora € 200,00', function () {
    $s = sqrRossi($this);
    lcdIncassa($this, $s, 'rossi', [sqrQuota($s, 'rossi', 3, '3') => 5000], '2026-05-20');

    expect(sqrFinestra($this, $s, [3])[0])->toMatchArray(['rate' => [3], 'chiede' => 20000, 'pagato' => 5000, 'chiede_formattato' => '€ 200,00']);
});
