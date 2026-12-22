<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Gli elenchi del portale come li leggevano le prove prima della tappa 12 della 1.13.0-beta.5: una pagina sola con tutte le segnalazioni o tutte le
 * comunicazioni che la persona vede, di ogni suo palazzo e in ogni stato.
 *
 * Con la tappa 12 l'elenco delle segnalazioni (`portale/segnalazioni/Elenco`) e la bacheca (`portale/bacheca/Bacheca`) mostrano un palazzo alla volta,
 * le segnalazioni in due schede («Le tue» e «Del condominio») e per stato, le comunicazioni dieci alla volta. Le prove che chiedevano «chi trova che
 * cosa nell'elenco» lo chiedono qui alle pagine vere, palazzo per palazzo, scheda per scheda, con tutti gli stati: la regola di chi vede che cosa resta
 * provata dalle rotte. Le righe arrivano nella forma nuova (`titolo`, `incipit`, …), con l'`id` di sempre. Sta qui e non in un file di prova perché
 * la usano più file.
 */

use App\Models\User;

/**
 * Le righe che la persona trova negli elenchi del portale, per id: ogni suo palazzo (o la pagina senza palazzo, per chi non ne ha), per le
 * segnalazioni le due schede con tutti gli stati, per le comunicazioni tutte le righe.
 *
 * @param  'segnalazioni'|'comunicazioni'  $elenco
 * @return array<int, array<string, mixed>>
 */
function righeNegliElenchiDelPortale(User $user, string $elenco, array $query = []): array
{
    $palazzi = $user->fresh()->anagrafica?->condomini()->pluck('condomini.id')->all() ?? [];
    $richieste = [];
    foreach ($palazzi === [] ? [null] : $palazzi as $palazzo) {
        $base = array_filter(['condominio' => $palazzo]) + $query;
        if ($elenco === 'segnalazioni') {
            foreach (['tue', 'palazzo'] as $scheda) {
                $richieste[] = route('user.segnalazioni.index', $base + ['scheda' => $scheda, 'stato' => 'tutte']);
            }
        } else {
            $richieste[] = route('user.comunicazioni.index', $base + ['filtro' => 'tutte', 'mostra' => 500]);
        }
    }

    $righe = [];
    foreach ($richieste as $indirizzo) {
        $props = test()->actingAs($user)->get($indirizzo)->assertOk()->viewData('page')['props'];
        foreach ($props[$elenco] as $riga) {
            $righe[(int) $riga['id']] = $riga;
        }
    }
    ksort($righe);

    return $righe;
}

/**
 * Gli id che la persona trova negli elenchi del portale ({@see righeNegliElenchiDelPortale()}).
 *
 * @param  'segnalazioni'|'comunicazioni'  $elenco
 * @return list<int>
 */
function idNegliElenchiDelPortale(User $user, string $elenco, array $query = []): array
{
    return array_keys(righeNegliElenchiDelPortale($user, $elenco, $query));
}

/**
 * «Manda la segnalazione» dalla finestra del portale con i campi del modulo di prima (`subject`, `description`, `priority`, `condominio_id`,
 * `is_private`, `allegati`), tradotti in quelli di `SegnalazioneDaMandare`: il titolo, il testo, «Dove» («Altro», con «locale caldaia», se la prova non lo dice), «È
 * urgente?» (sì per la priorità alta o urgente: diventa `urgente`, scelta B4) e «Chi la vede»; il palazzo va nell'indirizzo, come lo manda la pagina.
 */
function mandaDalPortale(User $user, array $campi): \Illuminate\Testing\TestResponse
{
    $dati = [
        'titolo' => $campi['subject'] ?? $campi['titolo'] ?? '',
        'descrizione' => $campi['description'] ?? $campi['descrizione'] ?? '',
        'dove' => $campi['dove'] ?? 'altro',
        // «Altro» chiede il posto a parole (decisione 1601): senza che la prova lo dica, «locale caldaia».
        'dove_altro' => array_key_exists('dove_altro', $campi) ? $campi['dove_altro'] : 'locale caldaia',
        'urgente' => in_array($campi['priority'] ?? null, ['alta', 'urgente'], true) || (bool) ($campi['urgente'] ?? false),
        'pubblica' => ! (bool) ($campi['is_private'] ?? false),
    ];
    if (array_key_exists('allegati', $campi)) {
        $dati['allegati'] = $campi['allegati'];
    }

    return test()->actingAs($user)->post(route('user.segnalazioni.store', array_filter(['condominio' => $campi['condominio_id'] ?? null])), $dati);
}

/**
 * Le righe degli elenchi del portale ({@see righeNegliElenchiDelPortale()}) con i numeri nella forma di prima, `contatori`: i commenti e i file
 * della riga (`commenti` e `allegati` della bacheca, `commenti` e `foto` delle segnalazioni).
 *
 * @param  'segnalazioni'|'comunicazioni'  $elenco
 * @return array<int, array<string, mixed>>
 */
function righeConIContatoriDelPortale(User $user, string $elenco): array
{
    return array_map(fn (array $riga) => $riga + ['contatori' => [
        'commenti' => (int) $riga['commenti'],
        'allegati' => (int) ($riga['allegati'] ?? $riga['foto']),
    ]], righeNegliElenchiDelPortale($user, $elenco));
}
