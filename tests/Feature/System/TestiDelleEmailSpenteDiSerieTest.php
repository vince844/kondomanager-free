<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Coda 1250: i testi dello studio non promettono un'email a chi non l'ha accesa. Senza una scelta salvata quasi tutti gli avvisi sono spenti
 * (`config/notifications.php`, `predefinito`): «Chi lo ha scritto riceve un'email, salvo che abbia spento l'avviso» era falso per chi non ha mai aperto le
 * sue preferenze. Il caso: elimini il commento di Lucia Verdi, che non ha mai toccato gli avvisi; la conferma diceva che le arrivava l'email, e non partiva.
 *
 * Se un giorno uno di questi avvisi diventa acceso di serie la prova diventa rossa: va riscritto il suo testo.
 */

use App\Enums\NotificationType;
use App\Support\Notifiche\PreferenzeDegliAvvisi;

it('gli avvisi di cui parlano questi testi sono spenti di serie', function (NotificationType $tipo) {
    expect(PreferenzeDegliAvvisi::predefinito($tipo->value))->toBeFalse();
})->with([
    NotificationType::COMMENT_REMOVED, NotificationType::COMMUNICATION_COMMENT_REMOVED, NotificationType::COMMENT_HIDDEN, NotificationType::COMMUNICATION_COMMENT_HIDDEN,
    NotificationType::TICKET_ASSIGNED, NotificationType::APPROVED_TICKET, NotificationType::UPDATED_TICKET, NotificationType::UPDATED_COMMUNICATION,
    NotificationType::UPDATED_ARCHIVE_DOCUMENT, NotificationType::APPROVED_ARCHIVE_DOCUMENT,
]);

it('nelle quattro lingue il testo dice che l\'email arriva a chi ha acceso l\'avviso', function (string $chiave, array $parole) {
    foreach ($parole as $lingua => $frase) {
        expect(__($chiave, ['autore' => 'Lucia Verdi'], $lingua))->toContain($frase);
    }
})->with([
    'elimina un commento' => ['commenti_pagina.confirm_delete.description', ['it' => 'se ha acceso l\'avviso', 'en' => 'if they turned on', 'es' => 'si ha activado', 'pt' => 'se tiver ligado']],
    'elimina più commenti' => ['commenti_pagina.confirm_delete.bulk_description', ['it' => 'se ha acceso l\'avviso', 'en' => 'if they turned on', 'es' => 'si han activado', 'pt' => 'se tiverem ligado']],
    'nascondi un commento' => ['commenti_pagina.confirm_hide.description', ['it' => 'se ha acceso l\'avviso', 'en' => 'if they turned on', 'es' => 'si ha activado', 'pt' => 'se tiver ligado']],
    'assegna una segnalazione' => ['segnalazioni.tooltip.assigned_to', ['it' => 'se ha acceso l\'avviso', 'en' => 'if they turned on', 'es' => 'si ha activado', 'pt' => 'se tiver ligado']],
    'approva una segnalazione' => ['segnalazioni.tooltip.approval', ['it' => 'se l\'ha accesa', 'en' => 'if they turned it on', 'es' => 'si lo ha activado', 'pt' => 'se o tiver ligado']],
    'modifica una segnalazione' => ['segnalazioni.tooltip.notify_update', ['it' => 'solo a chi ha acceso', 'en' => 'only reaches those', 'es' => 'solo a quien', 'pt' => 'só chega a quem']],
    'modifica una comunicazione' => ['comunicazioni.tooltip.notify_update', ['it' => 'solo a chi ha acceso', 'en' => 'only reaches those', 'es' => 'solo a quien', 'pt' => 'só chega a quem']],
    'modifica un documento' => ['documenti.tooltip.notify_update', ['it' => 'solo a chi ha acceso', 'en' => 'only reaches those', 'es' => 'solo a quien', 'pt' => 'só chega a quem']],
]);

it('le pagine dello studio con il testo scritto lì non promettono l\'email a tutti', function () {
    $pagina = fn (string $file) => file_get_contents(resource_path('js/' . $file));
    foreach (['pages/commenti/CommentiList.vue', 'pages/comunicazioni/ComunicazioniList.vue', 'components/comunicazioni/GuidaDellaBachecaStudio.vue',
        'components/documenti/GuidaDocumentiStudio.vue', 'components/moderazione/GuidaModerazioneStudio.vue', 'components/segnalazioni/GuidaNuovaSegnalazioneStudio.vue',
        'components/segnalazioni/GuidaElencoSegnalazioniStudio.vue'] as $file) {
        expect($pagina($file))->not->toMatch('/salvo ch[ei][^.]*spento|sono già state inviate|ai destinatari, come dalla card|e avvisa i destinatari|avvisa chi l’ha caricato\.|riceve l[’\']avviso/u', $file);
    }
});
