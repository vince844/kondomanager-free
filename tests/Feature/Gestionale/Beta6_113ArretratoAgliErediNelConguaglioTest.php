<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1216, decisione 1664: con «Arretrato agli eredi» la posizione del defunto si chiude. Le righe dell'arretrato non sono rate dell'anno e non entrano
 * nelle quote del conguaglio; il conguaglio di fine anno sui giorni in cui il defunto era vivo passa agli eredi per quota.
 *
 * Il caso: Sarti muore il 10/05/2027 (129 giorni su 365), le rate del 2027 dell'interno 1, € 675,30, emesse e non pagate. Conguaglio della successione
 * € 436,63 (236 giorni), arretrato € 238,67. Spesa del 2027 sull'interno 1 € 844,35: di Sarti € 298,41, degli eredi € 545,94.
 */

use App\Models\Gestionale\Subentro;
use App\Services\Gestionale\Esercizi\ProspettoChiusuraApertura;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il 2027 con le rate emesse e la fattura di € 1.500,40; il 2026 approvato senza conguaglio. */
function aecNel2027($test): PassaggiNelConguaglio
{
    $x = PassaggiNelConguaglio::conIl2026Approvato($test, 120000);
    $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10'));
    $x->il('2027-06-05')->fattura(2027, 150040, '2027-06-05');

    return $x;
}

it('un erede: la posizione del defunto si chiude, e dopo «Approva il 2027» resta chiusa', function () {
    $x = aecNel2027($this);
    $x->successione('2027-05-10', Subentro::ARRETRATO_AGLI_EREDI);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 67530]);

    // Sarti: spese 298,41, rate 675,30, la coppia −436,63: € 59,74 da chiedere, che passano a Dolci. Dolci: 545,94 − 436,63 + 59,74 = € 169,05.
    $sarti = $x->conguaglio(2027, 'sarti');
    $dolci = $x->conguaglio(2027, 'dolci');
    expect($sarti['b'])->toMatchArray(['quote' => 67530, 'coppie' => -43663, 'agli_eredi' => 5974, 'totale' => 29841])
        ->and([$sarti['a'], $sarti['conguaglio'], $sarti['saldo']])->toBe([29841, 0, 0])
        ->and($dolci['b'])->toMatchArray(['quote' => 0, 'coppie' => 43663, 'agli_eredi' => -5974, 'totale' => 37689])
        ->and([$dolci['a'], $dolci['conguaglio'], $dolci['saldo']])->toBe([54594, 16905, 84435]);

    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 84435]);
});

it('con l\'arretrato a nome del defunto resta suo: € 298,41 a Sarti, € 545,94 a Dolci', function () {
    $x = aecNel2027($this);
    $x->successione('2027-05-10', Subentro::ARRETRATO_AL_DEFUNTO);
    expect($x->conguaglio(2027, 'sarti')['b'])->not->toHaveKey('agli_eredi');
    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 29841, 'dolci' => 54594]);
});

it('due eredi, 60 e 40: ognuno paga la sua quota di tutto l\'anno, a meno del centesimo degli arrotondamenti', function () {
    $x = aecNel2027($this);
    $x->successione('2027-05-10', Subentro::ARRETRATO_AGLI_EREDI, [], ['dolci' => 60, 'elmi' => 40]);
    $x->chiudeIl(2027);
    // 844,35 × 60 % = 506,61: la spesa dei giorni degli eredi (545,94 → 327,56) e il conguaglio di Sarti (59,74 → 35,84) si arrotondano ognuno per sé.
    expect($x->devono(['sarti', 'dolci', 'elmi']))->toBe(['sarti' => 0, 'dolci' => 50660, 'elmi' => 33775]);
});

it('la successione registrata tardi con l\'arretrato agli eredi: il conguaglio del 2026 approvato e il 2027 sono di Dolci, comunque vadano i giorni del 2026', function (string $giorni) {
    $x = PassaggiNelConguaglio::conIl2026Approvato($this, 140000);
    $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10'));
    $x->il('2027-05-05')->fattura(2027, 150040, '2027-05-05');
    $x->successione('2026-10-10', Subentro::ARRETRATO_AGLI_EREDI, ['spese_dopo_il_decesso' => $giorni]);
    expect($x->deve('sarti'))->toBe(0);

    // Il 2026 è approvato da prima, e il suo conguaglio è già il saldo che l'arretrato ha passato a Dolci: lì non passa una seconda volta.
    expect($x->conguaglio(2026, 'sarti')['b'])->not->toHaveKey('agli_eredi');

    $x->chiudeIl(2027);
    // 112,55 del 2026 e 844,35 del 2027.
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 95690]);
})->with(['restano', 'agli_eredi']);

it('il 2026 finito e non ancora approvato quando si registra la successione del 2027: anche il suo conguaglio passa agli eredi', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $p = $x->piano(2026, 'Rate 2026', '2026-02-10');
    $x->emette($p);
    $x->il('2026-06-12')->incassa('sarti', $p);
    $x->fattura(2026, 140000, '2026-06-12');
    $x->il('2027-01-15')->apri(2027);
    $x->emette($x->piano(2027, 'Rate 2027', '2027-03-10'));
    $x->il('2027-06-05')->fattura(2027, 150040, '2027-06-05');
    $x->successione('2027-05-10', Subentro::ARRETRATO_AGLI_EREDI);

    expect([$x->daConguagliare(2026, 'sarti'), $x->daConguagliare(2026, 'dolci')])->toBe([0, 11255]);
    $x->il('2027-06-20')->approva(2026);
    expect([$x->riportati(2026, 'sarti'), $x->riportati(2026, 'dolci')])->toBe([0, 11255]);
    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 95690]);
});

it('due successioni nello stesso anno sulla stessa unità: tutto arriva all\'ultimo erede', function () {
    $x = aecNel2027($this);
    $x->successione('2027-05-10', Subentro::ARRETRATO_AGLI_EREDI);
    $x->il('2027-09-10')->successione('2027-09-01', Subentro::ARRETRATO_AGLI_EREDI, [], ['elmi' => 100]);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 0]);
    $x->chiudeIl(2027);
    expect($x->devono(['sarti', 'dolci', 'elmi']))->toBe(['sarti' => 0, 'dolci' => 0, 'elmi' => 84435]);
});

it('la scheda e il foglio dicono che il conguaglio del defunto passa agli eredi', function () {
    $x = aecNel2027($this);
    $x->successione('2027-05-10', Subentro::ARRETRATO_AGLI_EREDI);
    $pagina = $this->actingAs($x->s->admin)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio', ['condominio' => $x->s->c->id, 'esercizio' => $x->e[2027]->id]))->assertOk()->viewData('page')['props'];
    $testo = json_encode($pagina, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    expect($testo)->toContain('Il conguaglio di questa unità, € 59,74, passa agli eredi con l\'arretrato: la posizione si chiude.')
        ->toContain('Comprende € 59,74 del conguaglio di Sarti, passato agli eredi con l\'arretrato.');
});

it('la successione registrata fra il voto dell\'assemblea e «Approva il 2027»: il conguaglio approvato di Sarti passa agli eredi', function (string $decesso) {
    $x = aecNel2027($this);
    $x->il('2028-01-12')->apri(2028);
    $x->il('2028-01-20')->ferma(2027);
    // La versione dà a Sarti tutto l'anno: 844,35 − 675,30 = € 169,05. La successione arriva dopo.
    $x->il('2028-02-05')->successione($decesso, Subentro::ARRETRATO_AGLI_EREDI);
    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 67530]);
    $x->il('2028-02-18')->premeApprova(2027);

    expect($x->devono(['sarti', 'dolci']))->toBe(['sarti' => 0, 'dolci' => 84435]);
    expect(DB::table('saldi')->whereNotNull('chiusura_id')->where('anagrafica_id', $x->id('dolci'))->value('descrizione'))->toBe('Dal 2027: conguaglio di Sarti € 169,05');
    // Il prospetto «chiusura e apertura»: la cifra spostata è voluta, e torna.
    $righe = collect(ProspettoChiusuraApertura::per($x->anno(2027))['condomini']['righe'])->keyBy('nome');
    expect($righe['Sarti'])->toMatchArray(['approvato' => 16905, 'portato' => 0, 'oggi' => 0, 'torna' => true,
        'causa' => 'Con la successione registrata dopo la versione approvata il suo conguaglio, € 169,05, passa agli eredi.'])
        ->and($righe['Dolci'])->toMatchArray(['approvato' => 0, 'portato' => 16905, 'oggi' => 16905, 'torna' => true,
            'causa' => 'Con la successione registrata dopo la versione approvata prende € 169,05 del conguaglio di Sarti.']);
})->with(['morto nel 2027' => '2027-05-10', 'morto nel 2028' => '2028-02-01']);

it('le rate mai emesse passate agli eredi dopo il voto: la riga resta fuori e si porta con «Riporta il conguaglio», come per ogni passaggio', function () {
    $x = PassaggiNelConguaglio::conIl2026Approvato($this, 120000);
    $p = $x->piano(2027, 'Rate 2027', '2027-03-10');
    $x->emette($p, [1, 2]);
    $x->il('2027-06-05')->fattura(2027, 150040, '2027-06-05');
    $x->il('2028-01-12')->apri(2028);
    $x->il('2028-01-20')->ferma(2027);
    $x->il('2028-02-05')->successione('2027-05-10', Subentro::ARRETRATO_AGLI_EREDI);
    $x->il('2028-02-18')->premeApprova(2027);
    $fuori = collect(\App\Models\Gestionale\ChiusuraEsercizio::dellEsercizio($x->e[2027]->id)->righe['fuori']);
    expect($fuori->pluck('nome')->sort()->values()->all())->toBe(['Dolci', 'Sarti'])
        ->and([$x->riportati(2027, 'sarti'), $x->riportati(2027, 'dolci')])->toBe([0, 0]);
});
