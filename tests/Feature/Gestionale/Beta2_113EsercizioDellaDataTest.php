<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * 1.13.0-beta.2, tappa 1 — il servizio «l'esercizio della data» (progetto dell'apertura, sezione 2; decisioni 1081, 1095, 1096, 1111, 1121, 1125).
 *
 * L'ordine (1121): (a) la data nell'in corso va all'in corso; (b) dopo la fine dell'in corso si rifiuta con la 1095, prima di cercare un altro esercizio
 * di quella data; (c) in un terminato va lì, e fra più terminati sovrapposti vince il più recente; (d) in un approvato, in un bloccato, prima del primo
 * esercizio o in un buco fra due esercizi va all'in corso, con la data più tarda fra la sua e il primo giorno dell'in corso (1096); (e) senza un esercizio
 * in corso si rifiuta con una frase sua. Gli estremi sono compresi; le date si confrontano come giorni, anche quando arrivano con l'ora o sono scritte
 * nel database con l'ora (scettico del progetto, basso 9); «oggi» è il giorno a Roma (basso 8).
 *
 * Che cosa non copre: chi chiama il servizio (i punti che scrivono sono della tappa 2) e il pulsante che mostra il rifiuto (tappa 3).
 */

use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Exceptions\Gestionale\NessunEsercizioInCorsoException;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\Esercizi\EsercizioDellaData;
use App\Services\Gestionale\Esercizi\EsitoDellaData;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** Un esercizio scritto come lo scrive la pagina (con il modello: le date vanno nel database con l'ora, sotto SQLite). */
function eddEsercizio(Condominio $c, string $nome, string $dal, string $al, string $stato): Esercizio
{
    return Esercizio::factory()->create(['condominio_id' => $c->id, 'nome' => $nome, 'data_inizio' => $dal, 'data_fine' => $al, 'stato' => $stato]);
}

/** Il 2025 nello stato dato e il 2026 in corso. */
function eddSolare(string $stato2025 = 'terminato'): array
{
    $c = Condominio::factory()->create();

    return ['c' => $c, 2025 => eddEsercizio($c, 'Esercizio 2025', '2025-01-01', '2025-12-31', $stato2025),
        2026 => eddEsercizio($c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto')];
}

/** @return array{0: int, 1: string, 2: string, 3: ?int} esercizio, regola, data nel giornale, esercizio della data */
function eddEsito(EsitoDellaData $e): array
{
    return [$e->esercizio->id, $e->regola, $e->dataNelGiornale, $e->esercizioDellaData?->id];
}

it('(a) una data nell\'esercizio in corso va all\'in corso, estremi compresi', function (string $data) {
    $s = eddSolare();

    $esito = EsercizioDellaData::per($s['c']->id, $data);

    expect(eddEsito($esito))->toBe([$s[2026]->id, EsitoDellaData::IN_CORSO, substr($data, 0, 10), $s[2026]->id])
        ->and($esito->dataDelDocumento)->toBe(substr($data, 0, 10));
})->with(['il primo giorno' => '2026-01-01', 'a metà' => '2026-06-15', 'l\'ultimo giorno' => '2026-12-31', 'l\'ultimo giorno con l\'ora' => '2026-12-31 18:30:00']);

it('(a) le date con l\'ora e gli oggetti data contano come giorni', function () {
    $s = eddSolare();

    // Un oggetto data si legge a Roma (scettico della tappa 1, B4; tappa 2): gli orari qui sono già di Roma.
    expect(EsercizioDellaData::per($s['c']->id, Carbon::parse('2026-01-01 00:00:00', 'Europe/Rome'))->esercizio->id)->toBe($s[2026]->id)
        ->and(EsercizioDellaData::per($s['c']->id, Carbon::parse('2026-12-31 23:59:59', 'Europe/Rome'))->esercizio->id)->toBe($s[2026]->id)
        ->and(EsercizioDellaData::per($s['c']->id, new \DateTimeImmutable('2025-12-31 23:59:59', new \DateTimeZone('Europe/Rome')))->esercizio->id)->toBe($s[2025]->id);
});

it('(b) una data dopo la fine dell\'in corso si rifiuta con la frase della 1095 (rifinita dalla 1151) e il codice del pulsante', function () {
    $s = eddSolare();

    try {
        EsercizioDellaData::per($s['c']->id, '2027-01-04');
        $this->fail('Il 04/01/2027 non doveva avere un esercizio.');
    } catch (EsercizioDaAprireException $e) {
        expect($e->getMessage())->toBe('Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.')
            ->and([$e::CODICE, $e->daAprire, $e->dal, $e->inCorso->id])->toBe(['esercizio_da_aprire', '2027', '2027-01-01', $s[2026]->id]);

        // La forma per le pagine: l'errore sotto il codice, con la frase, una riga sola; l'esercizio da aprire con il dal e l'al fuori dagli errori, nel
        // flash `esercizio_da_aprire` (1125, B8; scettico della tappa 2, B7: nel sacco degli errori le pagine li mostravano come tre righe d'errore).
        $pagina = $e->perLaPagina();
        expect($pagina)->toBeInstanceOf(ValidationException::class)
            ->and($pagina->errors())->toBe(['esercizio_da_aprire' => ['Il 04/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.']])
            ->and(session('esercizio_da_aprire'))->toBe(['da_aprire' => '2027', 'dal' => '2027-01-01', 'al' => '2027-12-31'])
            ->and($e->perIlPulsante())->toBe(['da_aprire' => '2027', 'dal' => '2027-01-01', 'al' => '2027-12-31']);
    }
});

it('(b) il rifiuto viene prima di cercare un altro esercizio della data, anche se il successivo c\'è', function (string $statoSuccessivo) {
    $s = eddSolare();
    eddEsercizio($s['c'], 'Esercizio 2027', '2027-01-01', '2027-12-31', $statoSuccessivo);

    expect(fn () => EsercizioDellaData::per($s['c']->id, '2027-03-10'))
        ->toThrow(EsercizioDaAprireException::class, 'Il 10/03/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.');
})->with(['un 2027 bloccato' => 'bloccato', 'un 2027 terminato' => 'terminato']);

it('(c) una data in un esercizio terminato va al terminato, alla sua data, estremi compresi', function (string $data) {
    $s = eddSolare();

    expect(eddEsito(EsercizioDellaData::per($s['c']->id, $data)))->toBe([$s[2025]->id, EsitoDellaData::TERMINATO, $data, $s[2025]->id]);
})->with(['2025-01-01', '2025-07-31', '2025-12-31']);

it('(c) fra due terminati sovrapposti vince il più recente (scettico M1)', function () {
    $c = Condominio::factory()->create();
    eddEsercizio($c, 'Esercizio 2024/2025', '2024-07-01', '2025-06-30', 'terminato');
    $recente = eddEsercizio($c, 'Esercizio 2025', '2025-01-01', '2025-12-31', 'terminato');
    eddEsercizio($c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto');

    expect(eddEsito(EsercizioDellaData::per($c->id, '2025-03-01')))->toBe([$recente->id, EsitoDellaData::TERMINATO, '2025-03-01', $recente->id]);
});

it('(a) fra l\'in corso e un terminato sovrapposti vince l\'in corso (scettico M1)', function () {
    $c = Condominio::factory()->create();
    eddEsercizio($c, 'Esercizio 2025/2026', '2025-07-01', '2026-06-30', 'terminato');
    $inCorso = eddEsercizio($c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'aperto');

    expect(eddEsito(EsercizioDellaData::per($c->id, '2026-03-01')))->toBe([$inCorso->id, EsitoDellaData::IN_CORSO, '2026-03-01', $inCorso->id]);
});

it('(d) una data in un esercizio approvato o bloccato va all\'in corso, al suo primo giorno; il documento tiene la sua data (1096)', function (string $stato) {
    $s = eddSolare($stato);

    $esito = EsercizioDellaData::per($s['c']->id, '2025-12-31');

    expect(eddEsito($esito))->toBe([$s[2026]->id, EsitoDellaData::RETTIFICA, '2026-01-01', $s[2025]->id])
        ->and($esito->dataDelDocumento)->toBe('2025-12-31');
})->with(['approvato', 'bloccato']);

it('(d) una data prima del primo esercizio va all\'in corso, al suo primo giorno (1111)', function () {
    $s = eddSolare();

    $esito = EsercizioDellaData::per($s['c']->id, '2019-05-05');

    expect(eddEsito($esito))->toBe([$s[2026]->id, EsitoDellaData::PRIMA_DEL_PRIMO, '2026-01-01', null])
        ->and($esito->dataDelDocumento)->toBe('2019-05-05');
});

it('(d) una data nel buco fra due esercizi va all\'in corso, al suo primo giorno (scettico A5)', function () {
    // Il 2026 finisce il 31/12/2026, il 2027 comincia il 01/02/2027: il bonifico del 15/01/2027 va nel 2027, al 01/02/2027.
    $c = Condominio::factory()->create();
    eddEsercizio($c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'terminato');
    $inCorso = eddEsercizio($c, 'Esercizio 2027', '2027-02-01', '2028-01-31', 'aperto');

    $esito = EsercizioDellaData::per($c->id, '2027-01-15');

    expect(eddEsito($esito))->toBe([$inCorso->id, EsitoDellaData::FUORI_DA_OGNI_ESERCIZIO, '2027-02-01', null])
        ->and($esito->dataDelDocumento)->toBe('2027-01-15');
});

it('(e) un condominio senza un esercizio in corso rifiuta con una frase sua', function (array $stati, string $data) {
    $c = Condominio::factory()->create();
    foreach ($stati as $anno => $stato) {
        eddEsercizio($c, "Esercizio {$anno}", "{$anno}-01-01", "{$anno}-12-31", $stato);
    }

    try {
        EsercizioDellaData::per($c->id, $data);
        $this->fail('Senza un esercizio in corso non c\'era dove scrivere.');
    } catch (NessunEsercizioInCorsoException $e) {
        // Decisione 1216: la frase non manda più a «Nuovo esercizio», che non c'è.
        expect($e->getMessage())->toBe('Il condominio non ha un esercizio in corso: non c\'è un esercizio dove registrare.')
            ->and($e->perLaPagina()->errors())->toBe([NessunEsercizioInCorsoException::CODICE => [$e->getMessage()]]);
    }
})->with([
    'nessun esercizio' => [[], '2026-05-05'],
    'una data in un bloccato, senza l\'in corso' => [[2025 => 'bloccato', 2026 => 'bloccato'], '2026-05-05'],
    'una data dopo il solo terminato' => [[2026 => 'terminato'], '2027-02-02'],
]);

it('(c) senza un esercizio in corso, una data in un terminato va comunque al terminato: (c) viene prima di (e)', function () {
    // I dati di prima della 1.13: l'unico esercizio, chiuso a mano a dicembre, è diventato terminato (decisione 1118).
    $c = Condominio::factory()->create();
    $terminato = eddEsercizio($c, 'Esercizio 2026', '2026-01-01', '2026-12-31', 'terminato');

    expect(eddEsito(EsercizioDellaData::per($c->id, '2026-05-05')))->toBe([$terminato->id, EsitoDellaData::TERMINATO, '2026-05-05', $terminato->id]);
});

it('l\'esercizio non solare: estremi, rifiuto con l\'anno doppio, terminato', function () {
    $c = Condominio::factory()->create();
    $terminato = eddEsercizio($c, 'Esercizio 2025/2026', '2025-07-01', '2026-06-30', 'terminato');
    $inCorso = eddEsercizio($c, 'Esercizio 2026/2027', '2026-07-01', '2027-06-30', 'aperto');

    expect(eddEsito(EsercizioDellaData::per($c->id, '2026-06-30')))->toBe([$terminato->id, EsitoDellaData::TERMINATO, '2026-06-30', $terminato->id])
        ->and(eddEsito(EsercizioDellaData::per($c->id, '2026-07-01')))->toBe([$inCorso->id, EsitoDellaData::IN_CORSO, '2026-07-01', $inCorso->id])
        ->and(eddEsito(EsercizioDellaData::per($c->id, '2027-06-30')))->toBe([$inCorso->id, EsitoDellaData::IN_CORSO, '2027-06-30', $inCorso->id]);

    try {
        EsercizioDellaData::per($c->id, '2027-07-01');
        $this->fail('Il 01/07/2027 non doveva avere un esercizio.');
    } catch (EsercizioDaAprireException $e) {
        expect($e->getMessage())->toBe('Il 01/07/2027 non cade in nessun esercizio: il 2026/2027 è finito il 30/06/2027. Apri il 2027/2028 e registra di nuovo.')
            ->and([$e->daAprire, $e->dal])->toBe(['2027/2028', '2027-07-01']);
    }
});

it('«oggi» è il giorno a Roma, non quello del server (scettico, basso 8)', function () {
    $s = eddSolare();

    // Le 23:30 del 31/12/2026 a Roma sono le 22:30 UTC: è ancora il 2026.
    $this->travelTo(Carbon::parse('2026-12-31 22:30', 'UTC'));
    expect(EsercizioDellaData::oggi($s['c']->id)->esercizio->id)->toBe($s[2026]->id);

    // Le 00:30 del 01/01/2027 a Roma sono le 23:30 UTC del 31/12: a Roma è il 2027, e il 2027 va aperto.
    $this->travelTo(Carbon::parse('2026-12-31 23:30', 'UTC'));
    expect(fn () => EsercizioDellaData::oggi($s['c']->id))
        ->toThrow(EsercizioDaAprireException::class, 'Il 01/01/2027 non cade in nessun esercizio: il 2026 è finito il 31/12/2026. Apri il 2027 e registra di nuovo.');
});

it('il servizio guarda solo gli esercizi del condominio chiesto', function () {
    $s = eddSolare();
    $altro = Condominio::factory()->create();
    eddEsercizio($altro, 'Esercizio 2027', '2027-01-01', '2027-12-31', 'aperto');

    expect(fn () => EsercizioDellaData::per($s['c']->id, '2027-02-02'))->toThrow(EsercizioDaAprireException::class);
});
