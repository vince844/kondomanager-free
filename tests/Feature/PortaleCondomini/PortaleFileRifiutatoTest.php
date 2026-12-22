<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due frasi del portale (1.13.0-beta.6, Coda 1238, decisione 1701). Un file che non si può aggiungere a una segnalazione: la pagina ha il limite in byte e le
 * estensioni della stessa regola che poi lo rifiuta, per dirlo subito a Giulia che sceglie un PDF da 22 MB (che arrivino alla pagina lo prova
 * `AllegatiCoda683Test`). E «Aggiornamento segnalazione» in «Avvisi per
 * email»: dice quando l'email parte davvero, non «quando cambia lo stato».
 *
 * E «Le email» nella guida della bacheca (Coda 1249): di serie arriva l'email delle comunicazioni da confermare; per le altre la persona accende «Nuova
 * comunicazione» (che cosa parte e a chi lo prova `PortaleAvvisiNuoviTest`).
 */

use App\Enums\NotificationType;
use App\Support\Allegati\RegoleAllegati;
use App\Support\LimiteCaricamento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

it('1238 — il limite che la pagina scrive è quello della regola: un KB in più è rifiutato, un .txt anche', function () {
    $passa = fn (UploadedFile $f) => Validator::make(['allegati' => [$f]], array_map(
        fn (array $r) => array_values(array_filter($r, 'is_string')), RegoleAllegati::regoleValidazioneFile()))->passes();
    $limite = LimiteCaricamento::regolaMax();
    expect($passa(UploadedFile::fake()->create('verbale.pdf', $limite, 'application/pdf')))->toBeTrue()
        ->and($passa(UploadedFile::fake()->create('verbale.pdf', $limite + 1, 'application/pdf')))->toBeFalse()
        ->and($passa(UploadedFile::fake()->create('note.txt', 1, 'text/plain')))->toBeFalse();
});

it('1238 — le frasi ci sono nelle quattro lingue, e «Aggiornamento segnalazione» non promette un\'email a ogni cambio di stato', function (string $lingua, string $vietata) {
    $t = require lang_path("{$lingua}/portale.php");

    expect($t['segnalazioni']['scheda']['file_troppo_grande'])->toContain(':nome')->toContain(':peso')->toContain(':limite')
        ->and($t['segnalazioni']['scheda']['file_di_un_altro_tipo'])->toContain(':nome')->toContain('PDF')
        ->and($t['avvisi_email']['voci']['a_che_punto']['testo'])->not->toContain($vietata);
})->with([['it', 'cambia lo stato'], ['en', 'status'], ['es', 'cambia el estado'], ['pt', 'muda o estado']]);

it('1249 — la guida della bacheca e la bacheca vuota non promettono un\'email per ogni comunicazione: dice la conferma, e il nome della voce da accendere per le altre', function (string $lingua, string $vietata, string $conferma) {
    $t = require lang_path("{$lingua}/portale.php");
    $frase = $t['guida']['bacheca']['email']['testo'];

    // Di serie: accesa quella da confermare, spenta la comunicazione nuova.
    expect(config('notifications.types.portale.'.NotificationType::COMMUNICATION_TO_CONFIRM->value.'.predefinito'))->toBeTrue()
        ->and(config('notifications.types.common.'.NotificationType::NEW_COMMUNICATION->value.'.predefinito'))->toBeNull()
        ->and($frase)->not->toContain($vietata)
        ->and($frase)->toContain('«'.$t['avvisi_email']['voci']['comunicazione_nuova']['titolo'].'»')
        ->and($frase)->toContain('«'.$t['persona']['schede']['avvisi'].'»');

    // La bacheca vuota diceva la stessa cosa: «lo trovi qui e ti arriva anche per email».
    expect($t['bacheca']['vuoti']['nessuna_testo'])->toContain($conferma);
})->with([
    ['it', 'per ogni comunicazione nuova', 'confermare la lettura'], ['en', 'for each new notice', 'confirm that you have read it'],
    ['es', 'por cada comunicación nueva', 'confirmar la lectura'], ['pt', 'por cada comunicação nova', 'confirmar a leitura'],
]);
