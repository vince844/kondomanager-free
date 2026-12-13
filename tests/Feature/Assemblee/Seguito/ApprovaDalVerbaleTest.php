<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Assemblee\Seguito\SeguitoDelleDelibere;
use App\Services\RegistroModifiche\ContestoDelRegistro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__ . '/SeguitoDiViaRoma12.php';

/**
 * «Approva il 2026 ›» nel verbale (1.13.0-beta.3, tappa 5), dal lato del server: la riga della delibera del rendiconto approvato lo porta, quella del riparto
 * no; con l'esercizio terminato è il collegamento alla pagina «Approva il …», con l'esercizio approvato è la frase «è approvato». La pagina che lo disegna ha
 * la sua prova (`TabellaDelleDelibere.test.ts`).
 */
beforeEach(function () {
    ContestoDelRegistro::azzera();
    ConvocazioneDiViaRoma12::oggi();
    Storage::fake(app(\App\Services\Documenti\ArchivioDocumenti::class)->nomeDisco());
    $this->withoutVite();
});
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** L'ordinaria con il punto del rendiconto 2026, tenuta e registrata: due votazioni, rendiconto e riparto, tutte e due approvate. */
function advTenuta($test): array
{
    $s = SalaDiViaRoma12::nuovo($test);
    $v = SeguitoDiViaRoma12::versioneDelRendiconto($s);
    $a = SeguitoDiViaRoma12::tenuta($test, $s, [['testo' => 'Approvazione del rendiconto 2026 e dello stato di riparto', 'materia' => 'rendiconto',
        'esercizio_id' => $s->e->id, 'oggetti' => [['rendiconto_versione', $v->id, 'documento']]]]);

    return [$s, $a];
}

/** La riga della tabella del verbale per la delibera data. @return array<string, mixed> */
function advRiga(\App\Models\Assemblee\Assemblea $a, $s, int $deliberaId): array
{
    return collect(SeguitoDelleDelibere::perLaPagina($a->refresh(), $s->admin)['tabella'])->firstWhere('delibera_id', $deliberaId);
}

it('il rendiconto approvato, con l\'esercizio terminato, porta «Approva il 2026» alla sua pagina; il riparto no', function () {
    [$s, $a] = advTenuta($this);
    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::TERMINATO]);

    $rendiconto = advRiga($a, $s, SeguitoDiViaRoma12::delibera($a, 1, 1)->id);
    expect($rendiconto['approva_esercizio'])->toMatchArray(['stato' => 'da_approvare', 'frase' => 'Approva il 2026',
        'href' => route('admin.gestionale.esercizi.approvazione', ['condominio' => $s->c->id, 'esercizio' => $s->e->id], false)])
        ->and(advRiga($a, $s, SeguitoDiViaRoma12::delibera($a, 1, 2)->id)['approva_esercizio'])->toBeNull();
});

it('con l\'esercizio approvato la riga dice «è approvato», senza collegamento; con l\'esercizio in corso non dice niente', function () {
    [$s, $a] = advTenuta($this);
    $deliberaId = SeguitoDiViaRoma12::delibera($a, 1, 1)->id;

    // In corso: l'anno non è finito, non c'è niente da approvare.
    expect(advRiga($a, $s, $deliberaId)['approva_esercizio'])->toBeNull();

    DB::table('esercizi')->where('id', $s->e->id)->update(['stato' => Esercizio::APPROVATO]);
    expect(advRiga($a, $s, $deliberaId)['approva_esercizio'])->toMatchArray(['stato' => 'approvato', 'href' => null])
        ->and(advRiga($a, $s, $deliberaId)['approva_esercizio']['frase'])->toStartWith('Il 2026 è approvato');
    expect(ChiusuraEsercizio::dellEsercizio((int) $s->e->id))->toBeNull();
});
