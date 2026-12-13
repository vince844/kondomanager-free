<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Gestionale\ChiusuraEsercizio;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\Esercizi\StatoDelConguaglio;
use App\Services\Gestionale\InvioDeiFogli;
use App\Services\Gestionale\ParoleDelConguaglio;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Le parole del conguaglio (Coda 1050): una proposta, votato in assemblea, portato nel nuovo esercizio, o rimasto una proposta con il riparto «no».
 * Un posto solo le dice a tutti; qui il caso di base della chiusura (Bianchi e Rossi, € 100,00 di conguaglio ciascuno).
 */

beforeEach(function () {
    $this->user = be52Utente();
    $this->withoutVite();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('senza una versione approvata è una proposta, con le parole di sempre', function () {
    $s = chiCaso($this);
    DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->delete();

    $st = StatoDelConguaglio::per($s['e26']->fresh());

    expect($st['caso'])->toBe('proposta')->and($st['approvato'])->toBeFalse()->and($st['frase'])->toBe(ConguaglioDelRendiconto::FRASE_PROPOSTA)
        ->and(InvioDeiFogli::fraseDelMessaggio($s['e26']->fresh()))->toBe(InvioDeiFogli::FRASE_PROPOSTA)
        ->and(ParoleDelConguaglio::proposta($st))->toBe(ParoleDelConguaglio::PROPOSTA);
});

it('votato dall\'assemblea e non ancora portato: «Passa nel 2027 con Approva il 2026»', function () {
    $s = chiCaso($this);
    $data = DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->value('data_delibera');
    $giorno = \Carbon\Carbon::parse($data)->format('d/m/Y');

    $st = StatoDelConguaglio::per($s['e26']->fresh());

    expect($st['caso'])->toBe('votato')->and($st['approvato'])->toBeTrue()
        ->and($st['frase'])->toBe("Conguaglio approvato dall'assemblea il {$giorno}. Passa nel 2027 con «Approva il 2026».")
        ->and($st['frase_foglio'])->toBe("Conguaglio approvato dall'assemblea il {$giorno}.")
        ->and(ParoleDelConguaglio::proposta($st))->toContain("approvato dall'assemblea il {$giorno}")->not->toContain('va all\'assemblea')
        ->and(InvioDeiFogli::fraseDelMessaggio($s['e26']->fresh()))->toContain("approvato dall'assemblea il {$giorno}")->toContain('non è una richiesta di pagamento');
});

it('portato nel 2027: la data, lo stesso giorno e le persone dei saldi', function () {
    $s = chiCaso($this);
    $data = DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->value('data_delibera');
    $giorno = \Carbon\Carbon::parse($data)->format('d/m/Y');
    $c = chiApprova($this, $s);
    DB::table('chiusure_degli_esercizi')->where('id', $c->id)->update(['riportata_il' => \Carbon\Carbon::parse($data)->setTime(10, 0)]);

    $st = StatoDelConguaglio::per($s['e26']->fresh());

    expect($st['caso'])->toBe('portato')->and($st['persone'])->toBe(2)
        ->and($st['frase'])->toBe("Conguaglio approvato il {$giorno} e portato nel 2027 lo stesso giorno, nei saldi di 2 persone.")
        ->and($st['frase_foglio'])->toBe("Conguaglio approvato il {$giorno}: ti sarà chiesto con una rata del 2027.")
        ->and($st['frase_invio'])->toBe("È il conguaglio approvato il {$giorno} e portato nel 2027: l'avviso della rata arriva a parte.");

    // Un altro giorno: la frase dice quando.
    DB::table('chiusure_degli_esercizi')->where('id', $c->id)->update(['riportata_il' => \Carbon\Carbon::parse($data)->addDays(3)]);
    expect(StatoDelConguaglio::per($s['e26']->fresh())['frase'])->toContain(' e portato nel 2027 il '.\Carbon\Carbon::parse($data)->addDays(3)->format('d/m/Y').', nei saldi di 2 persone.');
});

it('con il riparto «no» il conguaglio resta una proposta, e lo dice con la data del rendiconto', function () {
    $s = chiCaso($this);
    DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->update(['riparto_approvato' => false]);
    $data = DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->value('data_delibera');
    $giorno = \Carbon\Carbon::parse($data)->format('d/m/Y');
    chiApprova($this, $s);

    $st = StatoDelConguaglio::per($s['e26']->fresh());

    expect(ChiusuraEsercizio::dellEsercizio($s['e26']->id)->stato)->toBe(ChiusuraEsercizio::RIPORTO_RINVIATO)
        ->and($st['caso'])->toBe('rinviato')->and($st['approvato'])->toBeFalse()
        ->and($st['frase'])->toBe("Rendiconto approvato il {$giorno}; il riparto no: il conguaglio resta una proposta.")
        ->and(ParoleDelConguaglio::proposta($st))->toBe("Rendiconto approvato il {$giorno}; il riparto no: il conguaglio resta una proposta. Le rate già chieste restano da versare come sempre.");
});

it('le pagine dicono lo stesso: la scheda Conguaglio, la Sintesi e la situazione patrimoniale con la chiusura portata', function () {
    $s = chiCaso($this);
    $data = DB::table('rendiconto_versioni')->where('esercizio_id', $s['e26']->id)->where('stato', 'approvata')->value('data_delibera');
    $giorno = \Carbon\Carbon::parse($data)->format('d/m/Y');
    $conguaglio = fn () => $this->actingAs($this->user)->get(route('admin.gestionale.esercizi.rendiconto.conguaglio', [$s['c'], $s['e26']]));

    $conguaglio()->assertOk()->assertInertia(fn ($page) => $page->where('stato_conguaglio.caso', 'votato')->where('stato_conguaglio.anno_nuovo', '2027')
        ->where('frasi.proposta', "Conguaglio approvato dall'assemblea il {$giorno}. Passa nel 2027 con «Approva il 2026».")
        ->where('conguaglio.secondo_momento.frase', fn ($f) => str_starts_with((string) $f, 'Approvato dall\'assemblea, il conguaglio si registra con «Approva il 2026»')));

    $patrimoniale = fn () => app(\App\Services\Gestionale\StatoPatrimonialePaginaService::class)->costruisci($s['c']->fresh(), $s['e26']->fresh(), '2027-02-01', true)['situazione']['costi_etichetta'];
    expect($patrimoniale())->toBe('Costi non ancora conguagliati');

    $c = chiApprova($this, $s);
    DB::table('chiusure_degli_esercizi')->where('id', $c->id)->update(['riportata_il' => \Carbon\Carbon::parse($data)->setTime(9, 0)]);

    $conguaglio()->assertOk()->assertInertia(fn ($page) => $page->where('stato_conguaglio.caso', 'portato')
        ->where('frasi.proposta', "Conguaglio approvato il {$giorno} e portato nel 2027 lo stesso giorno, nei saldi di 2 persone.")
        ->where('conguaglio.secondo_momento.frase', fn ($f) => str_starts_with((string) $f, 'Il conguaglio è nei saldi del 2027: crediti verso i condòmini')));
    expect($patrimoniale())->toBe("Costi conguagliati con la chiusura del {$giorno}");
});
