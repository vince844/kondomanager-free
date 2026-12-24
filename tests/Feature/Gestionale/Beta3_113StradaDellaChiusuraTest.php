<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Gestionale\Esercizi\StradaDellaChiusura;
use Illuminate\Support\Facades\DB;

require_once __DIR__ . '/Beta3_113ChiusuraScenario.php';
require_once __DIR__ . '/Beta3_113ApprovaCombinazioniScenario.php';

/**
 * La strada della chiusura (1.13.0-beta.3, tappa 5): i sei passi, il pulsante del passo di adesso e i gesti dopo l'approvazione, nei casi del condominio.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->user = be52Utente();
});

afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

/** I sei passi come «chiave:stato». */
function sdcStati(array $strada): array
{
    return array_map(fn (array $p) => $p['chiave'] . ':' . $p['stato'], $strada['passi']);
}

it('non c\'è prima di «Apri»: con l\'esercizio in corso e nessuno dopo la strada non si mostra', function () {
    $s = chiCaso($this);
    DB::table('esercizi')->where('id', $s['e26']->id)->update(['stato' => Esercizio::IN_CORSO]);
    expect(StradaDellaChiusura::per($s['c']))->toBeNull();
});

it('caso A: terminato senza una versione, il passo di adesso è il rendiconto e il pulsante lo ferma', function () {
    $s = chiTermina($this, chiCaso($this, ['versione' => false]), versione: false);
    $strada = StradaDellaChiusura::per($s['c']);

    expect(sdcStati($strada))->toBe(['apri:fatto', 'presentato:adesso', 'assemblea:dopo', 'approva:dopo', 'conguaglio:dopo', 'blocca:dopo'])
        ->and($strada['azione']['etichetta'])->toBe('Ferma il rendiconto per l\'assemblea')->and($strada['secondarie'])->toBe([])
        ->and($strada['esercizio']['il'])->toBe('il 2026')->and($strada['altro_anno'])->toBeNull();
});

it('caso B: una versione fermata e non deliberata: il passo di adesso è l\'assemblea', function () {
    $s = chiTermina($this, chiCaso($this, ['versione' => false]), versione: false);
    cdpVersione($s['e26']->fresh(), ['stato' => RendicontoVersione::PRESENTATA]);
    $strada = StradaDellaChiusura::per($s['c']);

    expect(sdcStati($strada))->toBe(['apri:fatto', 'presentato:fatto', 'assemblea:adesso', 'approva:dopo', 'conguaglio:dopo', 'blocca:dopo'])
        ->and($strada['azione']['etichetta'])->toBe('Registra l\'approvazione del rendiconto');
});

it('caso C: approvata dall\'assemblea, il pulsante è «Approva il 2026»', function () {
    $s = chiTermina($this, chiCaso($this));
    $strada = StradaDellaChiusura::per($s['c']);

    expect(sdcStati($strada))->toBe(['apri:fatto', 'presentato:fatto', 'assemblea:fatto', 'approva:adesso', 'conguaglio:dopo', 'blocca:dopo'])
        ->and($strada['azione'])->toMatchArray(['tipo' => 'link', 'etichetta' => 'Approva il 2026'])->and($strada['secondarie'])->toBe([]);
});

it('approvato con i saldi fuori da un piano: «Rendi incassabili questi saldi», e i due gesti chiari', function () {
    $s = chiTermina($this, chiCaso($this));
    chiApprova($this, $s);
    $strada = StradaDellaChiusura::per($s['c']);

    expect(sdcStati($strada))->toBe(['apri:fatto', 'presentato:fatto', 'assemblea:fatto', 'approva:fatto', 'conguaglio:adesso', 'blocca:dopo'])
        ->and($strada['azione']['etichetta'])->toBe('Rendi incassabili questi saldi')->and($strada['azione']['href'])->toContain('origine=saldi')
        ->and(array_column($strada['secondarie'], 'etichetta'))->toBe(['Manda la stampa del riporto', 'Rifai le scelte', 'Annulla l\'approvazione'])
        ->and(count($strada['con_un_riporto']))->toBe(2)
        // Sotto «Blocca» una riga corta come le altre; la frase intera sta nella finestra del blocco.
        ->and($strada['passi'][5]['riga'])->toBe('Dopo i trenta giorni')->and($strada['blocco']['frase'])->toContain('trenta giorni');
});

it('con i saldi dentro un piano il passo di adesso è «Blocca», col giorno dei trenta giorni', function () {
    $s = chiTermina($this, chiCaso($this));
    chiApprova($this, $s);
    DB::table('saldi')->whereNotNull('chiusura_id')->update(['is_applicato' => true]);
    $strada = StradaDellaChiusura::per($s['c']);

    expect(sdcStati($strada))->toBe(['apri:fatto', 'presentato:fatto', 'assemblea:fatto', 'approva:fatto', 'conguaglio:fatto', 'blocca:adesso'])
        ->and($strada['azione'])->toMatchArray(['tipo' => 'finestra', 'chiave' => 'blocca', 'etichetta' => 'Blocca'])->and($strada['blocco']['frase'])->toBeString()->and($strada['passi'][5]['riga'])->toBeString();
});

it('con il riporto rinviato il pulsante è «Registra l\'approvazione del riparto», e col riparto approvato «Riporta il conguaglio»', function () {
    $s = chiCaso($this, ['versione' => false]);
    $s = chiTermina($this, $s, versione: false);
    $v = cdpVersione($s['e26']->fresh(), ['riparto_approvato' => false]);
    chiApprova($this, $s);
    $strada = StradaDellaChiusura::per($s['c']);
    expect($strada['azione'])->toMatchArray(['tipo' => 'finestra', 'chiave' => 'riparto', 'etichetta' => 'Registra l\'approvazione del riparto'])
        ->and($strada['blocco']['perche'])->toBe('riporto_rinviato')->and($strada['passi'][5]['riga'])->toBe('Dopo il riporto');

    $v->forceFill(['riparto_approvato' => true, 'data_delibera_riparto' => '2027-02-10'])->save();
    expect(StradaDellaChiusura::per($s['c'])['azione'])->toMatchArray(['tipo' => 'link', 'etichetta' => 'Riporta il conguaglio']);
});

it('una riga rimasta fuori senza una cifra non ferma la strada: si arriva a «Blocca», che la nomina e chiede la conferma', function () {
    // Il passaggio di Rossi a Gialli è regolato fra le parti e la cifra non è nel registro: il loro conguaglio resta fuori.
    $s = chiCaso($this, ['versione' => false, 'prima_di_terminare' => function (array $s) {
        $s['persone']['gialli'] = bstPersona($s['c'], 'gialli', 952);
        $this->actingAs($this->user)->post(route('admin.gestionale.immobili.passaggi.store', [$s['c'], $s['immobili']['2']]), [
            'tipo' => 'vendita', 'riga_uscente_id' => DB::table('anagrafica_immobile')->where('immobile_id', $s['immobili']['2']->id)->value('id'), 'anagrafica_entrante_id' => $s['persone']['gialli']->id,
            'decorrenza' => '2026-07-01', 'quota' => 100, 'tipologia' => 'proprietario', 'copia_autentica' => true, 'copia_autentica_il' => '2026-07-01', 'estremi_titolo' => 'atto notaio Bruni, rep. 7',
            'pertinenze' => [], 'ho_letto' => true, 'nota_cancello' => 'Rogito letto, il pannello pure', 'rinuncia_conguaglio' => true, 'nota_conguaglio' => 'Regolato nel rogito del 01/07/2026',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }]);
    $passaggio = \App\Models\Gestionale\Subentro::latest('id')->first();
    $registro = $passaggio->registro;
    DB::table('subentri')->where('id', $passaggio->id)->update(['registro' => json_encode(array_diff_key($registro, ['regolato_fuori' => true]))]);
    cdpVersione($s['e26']->fresh());
    chiApprova($this, $s);

    // Prima i saldi degli altri: le righe fuori non coprono più il passo di adesso.
    expect(StradaDellaChiusura::per($s['c'])['azione']['etichetta'])->toBe('Rendi incassabili questi saldi');
    DB::table('saldi')->whereNotNull('chiusura_id')->update(['is_applicato' => true]);
    $strada = StradaDellaChiusura::per($s['c']);

    expect(sdcStati($strada))->toBe(['apri:fatto', 'presentato:fatto', 'assemblea:fatto', 'approva:fatto', 'conguaglio:fatto', 'blocca:adesso'])
        ->and($strada['azione'])->toMatchArray(['tipo' => 'finestra', 'chiave' => 'blocca', 'etichetta' => 'Blocca'])
        ->and($strada['con_le_righe_fuori'])->toBeTrue()->and(array_column($strada['fuori'], 'nome'))->toBe(['Rossi', 'Gialli'])
        // Con le righe lasciate fuori il giorno del blocco è quello dei trenta giorni, non «dopo le righe rimaste fuori».
        ->and($strada['blocco']['perche'])->not->toBe('righe_fuori')->and($strada['passi'][5]['riga'])->toBe('Dopo i trenta giorni');

    // Scritta la cifra, le righe si possono riportare e la strada torna lì.
    DB::table('subentri')->where('id', $passaggio->id)->update(['registro' => json_encode($registro)]);
    expect(StradaDellaChiusura::per($s['c'])['azione'])->toMatchArray(['tipo' => 'link', 'etichetta' => 'Riporta il conguaglio']);

    // «Blocca» senza la casella si ferma e lo dice; con la casella blocca.
    $blocca = route('admin.gestionale.esercizi.approvazione.blocca', [$s['c'], $s['e26']]);
    $this->actingAs($this->user)->post($blocca, [])->assertSessionHasErrors('rifiuto');
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::APPROVATO);
    $this->actingAs($this->user)->post($blocca, ['con_le_righe_fuori' => true])->assertSessionHasNoErrors();
    expect($s['e26']->fresh()->stato)->toBe(Esercizio::BLOCCATO);
});

it('bloccato non c\'è più, e con due anni da chiudere una riga grigia dice del secondo', function () {
    $s = chiTermina($this, chiCaso($this));
    // Un esercizio più vecchio, terminato, con quello del 2026 dopo.
    $prima = Esercizio::factory()->create(['condominio_id' => $s['c']->id, 'nome' => 'Esercizio 2025', 'data_inizio' => '2025-01-01', 'data_fine' => '2025-12-31', 'stato' => Esercizio::TERMINATO]);
    $strada = StradaDellaChiusura::per($s['c']);
    expect($strada['esercizio']['id'])->toBe($prima->id)->and($strada['altro_anno'])->toBe('Dopo il 2025 c\'è da chiudere anche il 2026.');

    DB::table('esercizi')->whereIn('id', [$prima->id, $s['e26']->id])->update(['stato' => Esercizio::BLOCCATO]);
    expect(StradaDellaChiusura::per($s['c']))->toBeNull();
});

it('il giorno del blocco è il giorno dopo i trenta giorni passati per tutti, e senza la data della consegna non si sa', function () {
    $delibera = ['id' => 1, 'esito' => 'approvato', 'deliberata_il' => '2027-02-10', 'impugnata_il' => null, 'frase' => '', 'trenta_giorni_per_tutti' => '2027-03-15'];
    $versione = ['delibere' => ['rendiconto' => $delibera, 'riparto' => null], 'data_delibera_riparto' => null];

    expect(\App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::quandoSiBloccaDa($versione, false, []))->toBe(['dal' => '2027-03-16', 'perche' => null])
        ->and(\App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::quandoSiBloccaDa($versione, true, [])['perche'])->toBe('riporto_rinviato')
        ->and(\App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::quandoSiBloccaDa($versione, false, [['x' => 1]])['perche'])->toBe('righe_fuori')
        ->and(\App\Services\Gestionale\Esercizi\ChiusuraDellEsercizio::quandoSiBloccaDa(['delibere' => ['rendiconto' => $delibera + [], 'riparto' => null] + [], 'data_delibera_riparto' => '2027-03-01'], false, [])['perche'])
        ->toBe('senza_assemblea');
});

it('«Chi aveva un riporto» dice ogni persona una volta, anche quando la gestione finita sull\'ordinaria le dà due saldi', function () {
    $s = apcCasoA($this);
    apcApprova($this, $s, apcScelte($s, ['riparto' => 'riporta', 'inquilino' => 'rimborsa', 'mai_emesse' => 'conguaglio', 'gestione' => 'ordinaria', 'non_pagate' => 'restano']));
    // Due saldi a testa sull'ordinaria: quello dell'ordinaria e quello del tetto.
    expect(\App\Models\Saldo::where('anagrafica_id', $s['persone']['rossi']->id)->where('esercizio_id', $s['e27']->id)->count())->toBe(2);

    $nomi = array_column(StradaDellaChiusura::per($s['c'])['con_un_riporto'], 'nome');
    expect($nomi)->toHaveCount(3)->and(array_unique($nomi))->toBe($nomi);
});
