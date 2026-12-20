<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * L'agenda del portale come la leggevano le prove prima della tappa 12 della 1.13.0-beta.5: tutte le date che la persona vede, di ogni suo palazzo.
 *
 * Con la tappa 12 l'agenda (`portale/agenda/Agenda`) mostra un palazzo alla volta, questo mese e il prossimo (il resto dietro «Mostra anche i mesi
 * dopo»), e ogni riga è una voce (`VoceDellAgenda`): la rata porta nel suo `promemoria` l'evento come lo riceve la finestra della rata, con il `meta`
 * e le cifre degli arretrati e dei crediti. Le prove che chiedevano «che cosa trova la persona nell'agenda» lo chiedono qui alla pagina vera, palazzo per
 * palazzo, con tutti i mesi: la regola di chi vede che cosa resta provata dalla rotta. Sta qui e non in un file di prova perché la usano più file.
 *
 * Dalla tappa 14 la pagina si apre su «Prossimi», da oggi, senza le rate scadute: qui si chiedono «Le mie rate» e «Del palazzo», che insieme sono
 * tutte le voci, come prima.
 */

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Le voci dell'agenda del portale della persona, per id della voce («rata-12», «ev-7», «ev-7-20270114»): ogni suo palazzo (o la pagina senza palazzo,
 * per chi non ne ha), con tutti i mesi e tutte le caselle (o quella data in `filtro`). Una data «orfana» sta in ogni palazzo: qui una volta sola.
 *
 * @return Collection<string, array<string, mixed>>
 */
function vociNellAgendaDelPortale(User $user, array $query = []): Collection
{
    $palazzi = $user->fresh()->anagrafica?->condomini()->pluck('condomini.id')->all() ?? [];
    $voci = collect();
    foreach ($palazzi === [] ? [null] : $palazzi as $palazzo) {
        foreach (isset($query['filtro']) ? [$query['filtro']] : ['rate', 'palazzo'] as $filtro) {
            $props = test()->actingAs($user)
                ->get(route('user.eventi.index', array_filter(['condominio' => $palazzo]) + ['filtro' => $filtro] + $query + ['mesi' => 'tutti']))
                ->assertOk()->viewData('page')['props'];
            $voci = $voci->concat($props['voci']);
        }
    }

    return $voci->keyBy('id');
}

/**
 * I promemoria delle rate nell'agenda del portale, per id dell'evento: la forma della risorsa del portale (`EventoPortaleResource`), con il `meta`.
 *
 * @return Collection<int, array<string, mixed>>
 */
function promemoriaNellAgendaDelPortale(User $user): Collection
{
    return vociNellAgendaDelPortale($user)->pluck('promemoria')->filter()->keyBy('id');
}

/**
 * Le cifre del portale accese in ogni condominio che la prova crea (tappa 13): «I condòmini vedono la loro posizione» è spento di serie, e con
 * l'interruttore spento l'agenda e la Casa non hanno importi. Va chiamata nel `beforeEach`, prima di creare i condomini.
 */
function cifreDelPortaleAccese(): void
{
    \App\Models\Condominio::created(fn (\App\Models\Condominio $c) => \App\Models\ImpostazioniCondominio::updateOrCreate(
        ['condominio_id' => $c->id], ['portale_mostra_situazione' => true]
    ));
}
