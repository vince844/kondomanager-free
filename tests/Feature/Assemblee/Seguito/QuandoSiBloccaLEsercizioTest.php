<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Assemblee\Delibera;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/SeguitoDiViaRoma12.php';

/**
 * Da che giorno la chiusura propone «Blocca» (1.13.0-beta.3, tappa 4a): il giorno dopo i trenta giorni per impugnare, passati per tutti. Senza un giorno, la
 * ragione. Il pulsante non dipende da qui.
 */
beforeEach(function () {
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi();
    Storage::fake(app(\App\Services\Documenti\ArchivioDocumenti::class)->nomeDisco());
    $this->withoutVite();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('«Blocca» si propone il giorno dopo i trenta giorni; mai con la delibera impugnata, il riporto rinviato o un riparto deliberato senza la sua riunione', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $v = SeguitoDiViaRoma12::versioneDelRendiconto($s);
    expect(ChiusuraDellEsercizio::quandoSiBlocca($s->e->fresh()))->toBe(['dal' => null, 'perche' => 'non_approvato']);
    $a = SeguitoDiViaRoma12::tenuta($this, $s, [['testo' => 'Approvazione del rendiconto 2026 e dello stato di riparto', 'materia' => 'rendiconto',
        'esercizio_id' => $s->e->id, 'oggetti' => [['rendiconto_versione', $v->id, 'documento']]]]);
    SeguitoDiViaRoma12::conferma($this, $s, $a)->assertOk();
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'approvato']);
    $quando = fn () => ChiusuraDellEsercizio::quandoSiBlocca($s->e->fresh());

    // Tutti presenti e favorevoli: nessuno può impugnare, e i giorni sono passati il giorno stesso della delibera.
    expect($quando())->toBe(['dal' => '2026-12-16', 'perche' => null]);

    $chiusura = ChiusuraEsercizio::create(['condominio_id' => $s->c->id, 'esercizio_id' => $s->e->id, 'versione_id' => $v->id, 'stato' => ChiusuraEsercizio::RIPORTO_RINVIATO,
        'righe' => [], 'tolto' => [], 'approvata_il' => now()]);
    expect($quando())->toBe(['dal' => null, 'perche' => 'riporto_rinviato']);
    $chiusura->update(['stato' => ChiusuraEsercizio::APPROVATA]);
    expect($quando()['dal'])->toBe('2026-12-16');

    // Il riparto approvato in un'altra riunione, che il programma non conosce: i suoi trenta giorni non si sanno.
    DB::table('rendiconto_versioni')->where('id', $v->id)->update(['data_delibera_riparto' => '2027-01-20']);
    DB::table('delibere_collegamenti')->where('oggetto_tipo', 'rendiconto_versione')->where('oggetto_id', $v->id)->where('ruolo', 'riparto')->delete();
    expect($quando())->toBe(['dal' => null, 'perche' => 'senza_assemblea']);
    DB::table('rendiconto_versioni')->where('id', $v->id)->update(['data_delibera_riparto' => null]);

    Delibera::query()->where('assemblea_id', $a->id)->update(['impugnata_il' => '2026-12-28']);
    expect($quando())->toBe(['dal' => null, 'perche' => 'impugnata']);
});

it('approvato senza un\'assemblea registrata non c\'è un giorno da proporre, e con il verbale non ancora consegnato nemmeno', function () {
    $s = SalaDiViaRoma12::nuovo($this);
    $v = SeguitoDiViaRoma12::versioneDelRendiconto($s);
    $v->update(['stato' => 'approvata', 'data_delibera' => '2026-12-15', 'riparto_approvato' => true]);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => 'approvato']);
    expect(ChiusuraDellEsercizio::quandoSiBlocca($s->e->fresh()))->toBe(['dal' => null, 'perche' => 'senza_assemblea']);

    ConvocazioneDiViaRoma12::oggi('2026-12-20 10:00');
    $d = ViaRoma12::delibera($s, '2026-12-15', 'Approvato il rendiconto', 'approvata', '41');
    \App\Services\Assemblee\CollegamentiDelleDelibere::collega($v, \App\Enums\Assemblee\RuoloCollegamento::APPROVAZIONE->value, $d, null, $s->admin);
    expect(ChiusuraDellEsercizio::quandoSiBlocca($s->e->fresh()))->toBe(['dal' => null, 'perche' => 'manca_una_consegna']);
});
