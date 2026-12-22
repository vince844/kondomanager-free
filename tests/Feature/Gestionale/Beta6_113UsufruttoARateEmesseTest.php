<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1030: l'usufrutto che comincia con le rate già emesse. La voce «Servizi» è sul «Proprietario» e un piano emesso la blocca, quindi il passaggio non la
 * sposta; la scelta «l'ordinaria all'usufruttuario» la applica il conguaglio del passaggio, sulle rate di quel piano. Il consuntivo dell'anno la segue allo
 * stesso modo: prima divideva la voce sul nudo proprietario e disfaceva il passaggio.
 *
 * Il caso: rate 2026 dell'interno 1 € 675,30, spesa € 844,35 (1.500,40 × 562,75 / 1.000). L'usufrutto dal 10/05/2026: 129 giorni prima, 236 dopo.
 */

use App\Models\Gestionale\Subentro;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta6_113PassaggiScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** Il 2026 con le rate emesse e la fattura di € 1.500,40. */
function ureNel2026($test): PassaggiNelConguaglio
{
    $x = PassaggiNelConguaglio::apre($test);
    $p = $x->piano(2026, 'Rate 2026', '2026-01-10');
    $x->il('2026-06-05')->emette($p);
    $x->fattura(2026, 150040, '2026-06-05');

    return $x;
}

function ureCostituisce(PassaggiNelConguaglio $x, string $il = '2026-05-10', array $piu = []): Subentro
{
    return $x->passaggio($piu + ['tipo' => 'usufrutto', 'sottotipo' => 'costituzione', 'tipologia' => 'usufruttuario', 'decorrenza' => $il, 'anagrafica_entrante_id' => $x->id('dolci'),
        'ordinaria_dopo_atto' => Subentro::ORDINARIA_ALL_USUFRUTTUARIO, 'voci_da_tenere' => []]);
}

function ureRiserva(PassaggiNelConguaglio $x, string $il = '2026-05-10', array $piu = []): Subentro
{
    return $x->passaggio($piu + ['tipo' => 'vendita', 'sottotipo' => 'riserva_usufrutto', 'tipologia' => 'nuda_proprietario', 'decorrenza' => $il, 'anagrafica_entrante_id' => $x->id('dolci'),
        'ordinaria_dopo_atto' => Subentro::ORDINARIA_ALL_USUFRUTTUARIO, 'voci_da_tenere' => []]);
}

it('l\'usufrutto costituito: dopo «Approva il 2026» Dolci, usufruttuaria, deve € 545,94 e Sarti € 298,41', function () {
    $x = ureNel2026($this);
    ureCostituisce($x);

    // La voce è rimasta sul «Proprietario»: la blocca il piano emesso.
    expect(DB::table('conto_tabella_ripartizioni')->where('soggetto', 'usufruttuario')->count())->toBe(0);
    // 844,35 × 236/365 = 545,94 a Dolci, 298,41 a Sarti; le rate: 675,30 × 236/365 = 436,63 passate a Dolci.
    expect($x->conguaglio(2026, 'dolci')['a'])->toBe(54594)
        ->and($x->conguaglio(2026, 'sarti')['a'])->toBe(29841)
        ->and($x->daConguagliare(2026, 'dolci') + $x->daConguagliare(2026, 'sarti'))->toBe(84435 - 67530);

    $x->il('2027-01-12')->apri(2027);
    $x->il('2027-02-20')->approva(2026);
    expect($x->devono(['dolci', 'sarti']))->toBe(['dolci' => 54594, 'sarti' => 29841]);
});

it('la nuda proprietà venduta con riserva: le spese e le rate restano a Sarti, e Dolci non deve niente', function () {
    $x = ureNel2026($this);
    ureRiserva($x);

    expect($x->daConguagliare(2026, 'dolci'))->toBe(0)
        ->and($x->conguaglio(2026, 'sarti')['a'])->toBe(84435)
        ->and($x->daConguagliare(2026, 'sarti'))->toBe(84435 - 67530);
    $x->il('2027-01-12')->apri(2027);
    $x->il('2027-02-20')->approva(2026);
    expect($x->devono(['dolci', 'sarti']))->toBe(['dolci' => 0, 'sarti' => 84435]);
});

it('con «come dice ogni voce» il consuntivo segue la voce, come prima', function () {
    $x = ureNel2026($this);
    ureCostituisce($x, piu: ['ordinaria_dopo_atto' => Subentro::ORDINARIA_COME_LA_VOCE]);

    expect($x->conguaglio(2026, 'sarti')['a'])->toBe(84435)->and($x->daConguagliare(2026, 'dolci'))->toBe(0);
});

it('l\'anno dopo vale la voce: il piano nuovo, con la voce rimasta sul «Proprietario», chiede le rate a Sarti e il consuntivo gli dà la spesa', function () {
    $x = ureNel2026($this);
    ureCostituisce($x);
    $x->il('2027-01-12')->apri(2027);
    $x->il('2027-02-20')->approva(2026);
    $q = $x->piano(2027, 'Rate 2027', '2027-03-10', 4, ['accetta_destinatari' => true, 'nota_destinatari' => 'Letto: piano della prova']);
    $x->emette($q);
    $x->il('2027-06-05')->fattura(2027, 150040, '2027-06-05');

    expect($x->quota($q, 'sarti'))->toBeGreaterThan(0);
    expect($x->conguaglio(2027, 'sarti')['a'])->toBe(84435)
        ->and($x->conguaglio(2027, 'dolci')['a'] ?? 0)->toBe(0);
});

it('l\'usufrutto che finisce nello stesso anno: a Dolci i soli giorni dell\'usufrutto', function () {
    $x = ureNel2026($this);
    ureCostituisce($x);
    // Dal 10/05 al 07/10 sono 151 giorni: 844,35 × 151/365 = 349,31.
    $x->il('2026-10-20')->passaggio(['tipo' => 'usufrutto', 'sottotipo' => 'estinzione', 'tipologia' => 'proprietario', 'decorrenza' => '2026-10-08',
        'riga_uscente_id' => (int) DB::table('anagrafica_immobile')->where('immobile_id', $x->s->unita['1']->id)->where('tipologia', 'usufruttuario')->whereNull('data_fine')->value('id')]);

    expect($x->conguaglio(2026, 'dolci')['a'])->toBe(34931)->and($x->conguaglio(2026, 'sarti')['a'])->toBe(84435 - 34931);
});

it('un piano nato dopo l\'atto su un\'altra voce segue la voce, anche nell\'anno del passaggio; la voce del piano emesso segue il passaggio', function () {
    $x = PassaggiNelConguaglio::apre($this);
    $x->s->voce('Ordinaria', 'Pulizie', 60000, ['Proprietà' => 100]);
    $servizi = $x->piano(2026, 'Rate servizi', '2026-01-10', 4, ['capitoli_ids' => [$x->s->voci['Servizi']['conto']->id]]);
    $x->il('2026-06-05')->emette($servizi);
    $x->fattura(2026, 150040, '2026-06-05');
    // «Pulizie» non è in un piano: il pannello la propone fra le voci da spostare, e si tiene sul «Proprietario».
    $tenuta = (int) DB::table('conto_tabella_millesimale')->where('conto_id', $x->s->voci['Pulizie']['conto']->id)->value('id');
    $s = ureCostituisce($x, piu: ['voci_da_tenere' => [$tenuta]]);
    expect($s->registro['voci_tenute'])->toBe([$tenuta]);
    $pulizie = $x->piano(2026, 'Rate pulizie', '2026-07-10', 2, ['capitoli_ids' => [$x->s->voci['Pulizie']['conto']->id], 'accetta_destinatari' => true, 'nota_destinatari' => 'Letto: piano della prova']);
    $x->emette($pulizie);
    $x->s->voci['Servizi'] = $x->s->voci['Pulizie'];
    $x->fattura(2026, 60000, '2026-07-05');

    // «Servizi» € 844,35: € 545,94 a Dolci. «Pulizie» € 337,65, tutta di Sarti, come nel suo piano.
    expect($x->conguaglio(2026, 'dolci')['a'])->toBe(54594)
        ->and($x->conguaglio(2026, 'sarti')['a'])->toBe(29841 + 33765);
});

it('con il box nello stesso atto l\'ordinaria del box va all\'usufruttuaria come quella dell\'unità', function () {
    $x = PassaggiNelConguaglio::apre($this);
    // L'interno 2 è il box di Sarti, pertinenza dell'interno 1.
    DB::table('immobili')->where('id', $x->s->unita['2']->id)->update(['pertinenza_di_immobile_id' => $x->s->unita['1']->id]);
    DB::table('anagrafica_immobile')->where('immobile_id', $x->s->unita['2']->id)->update(['anagrafica_id' => $x->id('sarti')]);
    $p = $x->piano(2026, 'Rate 2026', '2026-01-10');
    $x->il('2026-06-05')->emette($p);
    $x->fattura(2026, 150040, '2026-06-05');
    ureCostituisce($x, piu: ['pertinenze' => [$x->s->unita['2']->id]]);

    // Il box: 656,05 × 236/365 = 424,19.
    expect($x->conguaglio(2026, 'dolci')['a'])->toBe(54594)->and($x->conguaglio(2026, 'dolci', '2')['a'])->toBe(42419)
        ->and($x->conguaglio(2026, 'sarti', '2')['a'])->toBe(65605 - 42419);
});
