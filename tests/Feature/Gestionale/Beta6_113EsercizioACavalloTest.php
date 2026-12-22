<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\InvioDellaStampaDelRiporto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

/**
 * Coda 1243 (1.13.0-beta.6): le frasi con un esercizio che sta in due anni. Il condominio va dal 01/10 al 30/09: si approva l'«Esercizio 2025/2026» e il
 * conguaglio va nell'«Esercizio 2026/2027». Prima le pagine scrivevano «Il conguaglio nel dell'«Esercizio 2026/2027»», «Sul dell'«Esercizio…» c'è già un saldo».
 * La prova raccoglie ogni testo che il server manda (le pagine, i cassetti, le stampe, l'email) e cerca le due forme messe una sull'altra; con un esercizio
 * dentro un anno le frasi restano «nel 2027», «del 2026».
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

const B6EC_ANNI = [['2025-10-01', '2026-09-30'], ['2026-10-01', '2027-09-30']];

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Tutti i testi dentro una risposta, uno per uno. @return list<string> */
function b6ecTesti(mixed $x): array
{
    $testi = [];
    $x = json_decode((string) json_encode($x), true) ?? [];
    array_walk_recursive($x, function ($v) use (&$testi) {
        if (is_string($v)) {
            $testi[] = $v;
        }
    });

    return $testi;
}

/** I testi con due articoli di fila davanti al nome dell'esercizio, o con «il» davanti alle virgolette. @return list<string> */
function b6ecStorti(array $testi): array
{
    return array_values(array_filter($testi, fn (string $t) => preg_match('/\b(nel|del|il|al|dal|sul|in|chiusura) ((l|dell|nell|all|dall|sull)\'|)«Esercizio/iu', $t) === 1));
}

/** Il condominio del caso con un accordo di rientro di Bianchi e un saldo scritto a mano per Rossi nel nuovo esercizio: le carte da decidere. */
function b6ecCaso($test, array $o = []): array
{
    $s = chiCaso($test, $o);
    chiAccordo($s, 'bianchi', 4, null);
    Saldo::create(['condominio_id' => $s['c']->id, 'esercizio_id' => $s['e27']->id, 'gestione_id' => $s['g']->id, 'anagrafica_id' => $s['persone']['rossi']->id,
        'immobile_id' => $s['immobili']['2']->id, 'saldo_iniziale' => 5000, 'origine' => 'manuale', 'is_applicato' => false, 'descrizione' => 'Conguaglio']);

    return $s;
}

function b6ecPagina($test, array $s, array $query = []): array
{
    $r = $test->actingAs($test->user)->get(route('admin.gestionale.esercizi.approvazione', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]) . ($query === [] ? '' : '?' . http_build_query($query)));

    return $r->assertOk()->viewData('page')['props'];
}

it('la pagina dell\'approvazione, prima e dopo le scelte: nessun testo con due articoli, e le carte dicono «Sull\'«Esercizio 2026/2027»»', function () {
    $s = b6ecCaso($this, ['anni' => B6EC_ANNI, 'giorno' => '2026-09-20']);
    $p = b6ecPagina($this, $s);
    $carte = collect(b6ecTesti($p));

    expect(b6ecStorti($carte->all()))->toBe([])
        ->and($carte->first(fn ($t) => str_contains($t, 'c\'è già un saldo scritto a mano per Int')))->toStartWith('Sull\'«Esercizio 2026/2027» c\'è già un saldo scritto a mano');

    $saldo = (int) Saldo::where('descrizione', 'Conguaglio')->value('id');
    $accordo = (int) DB::table('accordi_rientro')->value('id');
    $q = b6ecPagina($this, $s, ['scelte' => json_encode(chiScelte(['saldi' => [$saldo => 'tieni'], 'accordi' => [$accordo => ChiusuraEsercizio::NEL_SALDO]]))]);
    $conferma = collect(b6ecTesti($q['conferma']));
    expect(b6ecStorti(b6ecTesti($q)))->toBe([])
        // La nota della carta dell'accordo è quella che il clic scrive.
        ->and(b6ecTesti($q))->toContain('Rate portate nel 2026/2027 con la chiusura del 2025/2026')
        ->and($conferma->first(fn ($t) => str_contains($t, 'porta la nota')))->toContain('vanno nel saldo dell\'«Esercizio 2026/2027», e l\'accordo porta la nota «Rate portate nel 2026/2027 con la chiusura del 2025/2026».');
});

it('dopo il clic: l\'elenco degli esercizi, le stampe conservate, la stampa del riporto e l\'email', function () {
    $viste = [];
    view()->composer('pdf.gestionale.*', function ($v) use (&$viste) {
        $viste[$v->name()] = $v;
    });
    $s = chiCaso($this, ['anni' => B6EC_ANNI, 'giorno' => '2026-09-20']);
    $this->actingAs($this->user)->post(route('admin.gestionale.esercizi.approvazione.store', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), ['scelte' => chiScelte()])->assertSessionHasNoErrors();
    expect(b6ecStorti(b6ecTesti((array) session()->all())))->toBe([]);

    $elenco = $this->get(route('admin.gestionale.esercizi.index', $s['c']))->assertOk()->viewData('page')['props'];
    $testi = collect(b6ecTesti($elenco));
    expect(b6ecStorti($testi->all()))->toBe([])->and($testi->first(fn ($t) => str_starts_with($t, 'Conguaglio portato')))->toStartWith('Conguaglio portato nell\'«Esercizio 2026/2027» il ');

    $c = ChiusuraEsercizio::firstOrFail();
    \App\Services\Gestionale\Esercizi\StampaDelRiporto::pdf($c, \App\Services\Gestionale\Esercizi\StampaDelRiporto::persone($c, 'tutte'));
    expect(array_keys($viste))->toContain('pdf.gestionale.riepilogo_chiusura', 'pdf.gestionale.stampa_riporto');
    $stampe = '';
    foreach ($viste as $nome => $v) {
        $stampe .= ' ' . preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</td>', '</th>', '</p>', '</div>'], ' ', view($nome, $v->getData())->render())), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    expect(preg_match_all('/.{0,30}\b(nel|del|il|al|dal|sul|in|chiusura|origine) ((l|dell|nell|all|dall|sull)\'|)«Esercizio.{0,20}/iu', $stampe, $m))->toBe(0, implode("\n", $m[0]))
        ->and($stampe)->toContain('Nell\'«Esercizio 2026/2027» passano le cifre approvate.')->toContain('origine 2025/2026')->toContain('rendiconto dell\'«Esercizio 2025/2026»');

    $a = $this->postJson(route('admin.gestionale.esercizi.stampa-riporto.anteprima', ['condominio' => $s['c']->id, 'esercizio' => $s['e26']->id]), ['chi' => 'con_riporto', 'indirizzi' => ['email'],
        'oggetto' => InvioDellaStampaDelRiporto::OGGETTO_DI_SERIE, 'testo' => InvioDellaStampaDelRiporto::TESTO_DI_SERIE])->assertOk()->json();
    expect($a['esempio']['oggetto'])->toBe($s['c']->nome . ': che cosa passa dal 2025/2026 al nuovo esercizio');
});

it('un esercizio dentro un anno: le stesse frasi con il numero dell\'anno, come prima', function () {
    $s = b6ecCaso($this);
    $testi = collect(b6ecTesti(b6ecPagina($this, $s)));

    expect($testi->first(fn ($t) => str_contains($t, 'c\'è già un saldo scritto a mano per Int')))->toStartWith('Sul 2027 c\'è già un saldo scritto a mano');
    chiApprova($this, $s, ['saldi' => [(int) Saldo::where('descrizione', 'Conguaglio')->value('id') => 'tieni'], 'accordi' => [(int) DB::table('accordi_rientro')->value('id') => ChiusuraEsercizio::NEL_SALDO]]);
    $elenco = collect(b6ecTesti($this->get(route('admin.gestionale.esercizi.index', $s['c']))->viewData('page')['props']));
    expect($elenco->first(fn ($t) => str_starts_with($t, 'Conguaglio portato')))->toStartWith('Conguaglio portato nel 2027 il ')
        ->and(DB::table('accordi_rientro')->value('nota_chiusura'))->toBe('Rate portate nel 2027 con la chiusura del 2026');
});

it('i lavori in corso, nei controlli del conguaglio: «Se sono finiti nell\'«Esercizio 2025/2026»»', function (bool $aCavallo, string $nel, string $dopo) {
    $s = chiCaso($this, ['versione' => false] + ($aCavallo ? ['anni' => B6EC_ANNI, 'giorno' => '2026-09-20'] : []));
    $righe = (new ReflectionMethod(\App\Services\Gestionale\PerSapereDelConguaglio::class, 'lavoriInCorso'))->invoke(null, ['esercizio_id' => $s['e26']->id, 'gestioni' => [
        $s['g']->id => ['nome' => 'Facciata', 'in_corso' => ['data_fine' => null, 'spesi' => 100000, 'chiesti' => 120000]]]]);

    expect(json_encode($righe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toContain('Se sono finiti ' . $nel . ', chiudili prima')->toContain('il conguaglio va ' . $dopo . '.');
})->with([
    'dentro un anno' => [false, 'nel 2026', 'nel 2027'],
    'in due anni' => [true, 'nell\'«Esercizio 2025/2026»', 'nell\'«Esercizio 2026/2027»'],
]);

it('le forme del nome: «sul 2026», «sull\'«Esercizio 2025/2026»», «sull\'esercizio «2024/2025»»', function () {
    $solare = new Esercizio(['nome' => 'Esercizio 2026', 'data_inizio' => '2026-01-01', 'data_fine' => '2026-12-31']);
    $cavallo = new Esercizio(['nome' => 'Esercizio 2025/2026', 'data_inizio' => '2025-10-01', 'data_fine' => '2026-09-30']);

    expect(AperturaDellEsercizio::detto($solare, 'sul'))->toBe('sul 2026')->and(AperturaDellEsercizio::detto($cavallo, 'sul'))->toBe('sull\'«Esercizio 2025/2026»')
        ->and(AperturaDellEsercizio::nominato('2024/2025', 'sul'))->toBe('sull\'esercizio «2024/2025»');
});
