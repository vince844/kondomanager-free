<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Portale;

use App\Http\Resources\Evento\EventoResource;
use App\Support\Portale\BonificoSegnalabile;
use App\Support\Portale\PosizioneDelPortale;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * L'evento come lo riceve l'agenda del condòmino (Coda 260): un elenco di campi ammessi, i
 * condomìni con id e nome. Non arrivano le persone collegate all'evento (in un evento per più
 * persone nessuna riceve i dati delle altre) né l'autore completo. Il `meta` resta: porta
 * i dati della rata di chi la riceve, ed è ciò che l'agenda mostra.
 *
 * Dalla cifra unica (1.13.0-beta.6, Coda 1054) il `meta` del portale non porta più `credito_rata_zero`, l'offerta del
 * «Salvadanaio»: il credito lo toglie «La mia posizione» (decisione 1611 (2)), o lo usa lo studio (decisione 1614), e
 * nessuna pagina del portale lo legge più. Arrivano invece le due scelte dello studio sul portale del palazzo
 * (`scelte_del_portale`, decisioni 1614 e 1615): la finestra della rata dice dove sta il credito, e senza segnalazioni non
 * ha «Ho fatto il bonifico».
 *
 * E `richiesta_del_credito` (rilievo V1 della tappa 5): la rata in verifica o rifiutata è la richiesta «Usa il credito», e la finestra della rata non
 * dice «Pagamento in verifica» né «Se hai già fatto il bonifico». Il segno è uno, in {@see BonificoSegnalabile::richiestaDelCreditoAperta()}.
 */
class EventoPortaleResource extends EventoResource
{
    private const CAMPI = [
        'id', 'title', 'description', 'recurrence_id', 'start_time', 'end_time', 'occurs_at_human', 'occurs',
        'occurs_at', 'updated_at', 'categoria', 'timezone', 'visibility', 'is_approved', 'meta',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return Arr::only(parent::toArray($request), self::CAMPI) + [
            // Coda 668: dei palazzi dell'evento solo quelli di chi guarda, tutti a chi l'ha scritto (`PalazziDelCondomino`), mai il nome di un altro palazzo dello studio.
            'condomini'  => CondominioPortaleResource::collection($this->whenLoaded('condomini', fn () => PalazziDelCondomino::fra($request, $this->condomini, $this->created_by))),
            'created_by' => $this->whenLoaded('createdBy', fn () => AutorePortale::di($this->createdBy)),
            'scelte_del_portale' => $this->whenLoaded('condomini', fn () => ($palazzo = PalazziDelCondomino::fra($request, $this->condomini, $this->created_by)->first()) !== null
                ? PosizioneDelPortale::scelte((int) $palazzo->id) : null),
            'richiesta_del_credito' => BonificoSegnalabile::richiestaDelCreditoAperta(is_array($this->meta) ? $this->meta : null),
        ];
    }

    /** Il portale non offre il credito della rata 0 sulla rata (vedi sopra): niente ricalcolo, e il valore scritto all'approvazione non esce. */
    protected function conIlSalvadanaio(): bool
    {
        return false;
    }
}
