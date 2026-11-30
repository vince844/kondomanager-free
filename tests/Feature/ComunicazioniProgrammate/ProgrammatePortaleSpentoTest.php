<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * # Una comunicazione programmata quando il portale dei condòmini è spento
 *
 * Programmata prima dello spegnimento, all'ora prevista **non si pubblica**: resta bozza (approvata, senza l'ora), non parte nessun avviso, e lo dice: una
 * riga nel registro delle modifiche della comunicazione e un compito nell'Action inbox, uno per comunicazione. Riaccendere il portale non la pubblica da sé:
 * la pubblica chi lavora, quando vuole.
 *
 * L'orologio è fermo al 12/11/2026, ore 10:00 UTC.
 */

use App\Models\Evento;
use App\Settings\GeneralSettings;
use App\Support\Comunicazioni\PubblicazioneProgrammata;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/ProgrammateScenario.php';

beforeEach(function () {
    cprPrepara($this);
});

function ppsPortale(bool $acceso): void
{
    $impostazioni = app(GeneralSettings::class);
    $impostazioni->portale_condomini = $acceso;
    $impostazioni->save();
}

test('a portale spento la programmata con l\'ora passata non esce: resta bozza senza l\'ora, nessun avviso, e lo dicono il registro e un compito', function () {
    $c = cprProgrammata([$this->aurora], $this->admin, '2026-11-12 09:59:00', ['subject' => 'Lavori al tetto']);
    ppsPortale(false);

    cprPubblica($this);

    $riga = cprRiga($c);
    expect((bool) $riga->is_published)->toBeFalse()
        ->and((bool) $riga->is_approved)->toBeTrue()
        ->and($riga->programmata_per)->toBeNull()
        ->and($riga->programmata_da)->toBeNull()
        ->and(cprAvvisati(CPR_MAIL_NUOVA))->toBe([])
        ->and(DB::table('registro_modifiche')->where('oggetto_id', $c->id)->pluck('riepilogo')->implode(' '))
        ->toContain(PubblicazioneProgrammata::NON_USCITA_PORTALE_SPENTO);

    $compito = Evento::where('title', 'like', '%Lavori al tetto%')->sole();
    expect($compito->is_completed)->toBeFalse()
        ->and($compito->description)->toContain(PubblicazioneProgrammata::NON_USCITA_PORTALE_SPENTO)
        ->and($compito->condomini->pluck('id')->all())->toBe([$this->aurora->id]);

    // Un secondo giro del pianificatore non scrive un secondo compito.
    cprPubblica($this);
    expect(Evento::where('title', 'like', '%Lavori al tetto%')->count())->toBe(1);
});

test('riaccendere il portale non la pubblica da sé', function () {
    $c = cprProgrammata([$this->aurora], $this->admin, '2026-11-12 09:59:00');
    ppsPortale(false);
    cprPubblica($this);

    ppsPortale(true);
    cprPubblica($this);

    expect((bool) cprRiga($c)->is_published)->toBeFalse()
        ->and(cprAvvisati(CPR_MAIL_NUOVA))->toBe([]);
});

test('a portale spento la programmata con l\'ora futura resta programmata finché l\'ora non arriva', function () {
    $c = cprProgrammata([$this->aurora], $this->admin, '2026-11-12 10:30:00');
    ppsPortale(false);

    cprPubblica($this);

    expect(cprRiga($c)->programmata_per)->toBe('2026-11-12 10:30:00');
});
