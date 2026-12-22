<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Resources\Evento;

use App\Http\Resources\Anagrafica\AnagraficaNomeResource;
use App\Http\Resources\Condominio\CondominioResource;
use App\Http\Resources\Evento\Categorie\CategoriaEventoResource;
use App\Http\Resources\User\AutoreResource;
use App\Services\Gestionale\CreditoService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class EventoResource extends JsonResource
{

    /**
     * Il `meta` dell'evento, con i valori che invecchiano ricalcolati al momento.
     *
     * `credito_rata_zero` alimenta il «Salvadanaio» del portale: quanto credito il condòmino
     * può ancora usare per saldare la rata. Il listener lo scrive **una volta sola**, quando il
     * piano viene approvato, e non lo riscrive mai (`SyncScadenziarioWithPianoRate`, guardia
     * `if ($esiste) continue;`). Nella realtà il credito si consuma dopo, e lo snapshot resta
     * fermo al valore di allora: il condòmino vedeva un credito che non aveva più, e il
     * pulsante «Sì, salda la rata con il credito» calcolava su quello.
     *
     * Qui passa tutto ciò che arriva al condòmino — quattro controller usano questa Resource —
     * quindi è il punto giusto per far dire al numero la verità di adesso. Il `meta` a database
     * resta com'è: non serve migrare niente, e se un giorno servisse lo storico è ancora lì.
     */
    private function metaAggiornato(): mixed
    {
        $meta = $this->meta;

        if (! is_array($meta) || ! array_key_exists('credito_rata_zero', $meta)) {
            return $meta;
        }

        // Il portale non lo offre più (`EventoPortaleResource`, 1.13.0-beta.6): fuori dal meta, senza calcoli.
        if (! $this->conIlSalvadanaio()) {
            unset($meta['credito_rata_zero']);

            return $meta;
        }

        $pianoRateId = $meta['context']['piano_rate_id'] ?? null;
        $anagraficaId = $this->anagrafiche->first()?->id;

        if (! $pianoRateId || ! $anagraficaId) {
            return $meta;
        }

        // Solo per il condòmino intestatario. Questa Resource serve anche le liste
        // dell'amministratore, che contengono gli eventi di TUTTI i condòmini: ricalcolare lì
        // costerebbe una query per persona a ogni pagina, per un numero che quella schermata
        // non mostra — il «Salvadanaio» sta dietro `v-if="isCondomino"`.
        //
        // `auth()` e non `$request->user()`: il secondo passa dal risolutore che il middleware
        // installa sulla richiesta, e chi rende questa Resource fuori da un ciclo HTTP completo
        // non ce l'ha. La fonte è la stessa, l'accesso è uno che vale sempre.
        if (auth()->user()?->anagrafica?->id !== $anagraficaId) {
            return $meta;
        }

        // Meno quello già chiesto in segnalazioni ancora in verifica su altre rate: la pagina non lo propone due volte.
        $crediti = app(CreditoService::class);
        $offerto = max(0, $crediti->creditoRataZeroSpendibile((int) $pianoRateId, (int) $anagraficaId)
            - $crediti->creditoGiaDichiarato((int) $pianoRateId, (int) $anagraficaId, (int) $this->id));
        // Coda 1051 (decisione 1315): il credito va prima sulle rate che scadono prima. Su questa rata si offre solo la parte che avanza dopo le rate di
        // prima ancora da pagare nello stesso piano, che `applyFinancialWaterfall` ha già messo nel promemoria come `storico_crediti`. Prima la stessa cifra si offriva su ogni
        // rata, e chi le seguiva tutte versava meno del dovuto. Dove il calcolo non è passato (nessuna `storico_crediti`) la cifra resta quella di prima.
        if (array_key_exists('storico_crediti', $meta)) {
            $offerto = min($offerto, max(0, (int) $meta['storico_crediti']));
        }
        $meta['credito_rata_zero'] = $offerto;

        return $meta;
    }

    /** Se il `meta` porta l'offerta del «Salvadanaio» (`credito_rata_zero`): sì qui, no nel portale. */
    protected function conIlSalvadanaio(): bool
    {
        return true;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $occursAt = $this->occurs_at ?? $this->start_time;

        return [
            'id'              => $this->id,
            'title'           => Str::ucfirst($this->title),
            'description'     => $this->description,
            'recurrence_id'   => $this->recurrence_id,
            
            // Date
            'start_time'      => $this->start_time,
            'end_time'        => $this->end_time,
            'occurs_at_human' => Carbon::parse($occursAt)->diffForHumans(),
            'occurs'          => $this->occurs_at,
            'occurs_at'       => Carbon::parse($occursAt)->format('d/m/Y \a\l\l\e H:i'),
            // Il giorno e le ore nel fuso del programma, come `occurs_at`: l'agenda dello studio raggruppa per giorno e scrive
            // «In giornata» per le scadenze senza ora (decisione 935). Dalla stringa ISO il browser sposterebbe l'ora.
            'giorno'          => Carbon::parse($occursAt)->toDateString(),
            'ora'             => Carbon::parse($occursAt)->format('H:i'),
            'ora_fine'        => $this->end_time ? Carbon::parse($this->end_time)->format('H:i') : null,
            'updated_at'      => $this->updated_at,
            
            // Relazioni
            'categoria'       => new CategoriaEventoResource($this->whenLoaded('categoria')),
            'condomini'       => CondominioResource::collection($this->whenLoaded('condomini')),
            // I destinatari: l'elenco e la dashboard ne leggono id e nome (Coda 408).
            'anagrafiche'     => AnagraficaNomeResource::collection($this->whenLoaded('anagrafiche')),
            // Come si ripete, per la riga dell'agenda dello studio («Ogni 2 settimane, il lunedì», decisione 935).
            'ricorrenza'      => $this->whenLoaded('ricorrenza', fn () => $this->ricorrenza ? [
                'frequency' => $this->ricorrenza->frequency,
                'interval'  => (int) ($this->ricorrenza->interval ?? 1),
                'by_day'    => $this->ricorrenza->giorni(),
                'until'     => $this->ricorrenza->until,
            ] : null),
            
            // Configurazione
            'timezone'        => $this->timezone,
            'visibility'      => $this->visibility,
            'is_approved'     => $this->is_approved,
            
            'meta'            => $this->metaAggiornato(),

            // Coda 1027: un compito rimandato con «Ricordamelo» che l'agenda mostra nel giorno scelto. «Elimina» ne toglie solo il rinvio: la finestra di
            // conferma lo dice, con il giorno a cui il compito torna. Solo per i nascosti (i compiti), così le liste dei condòmini non fanno una lettura per riga.
            'rinvio_del_compito' => $this->visibility === 'hidden' && $this->resource instanceof \App\Models\Evento
                && ($rinvio = \App\Services\Gestionale\RispostePromemoria::giornoDelRinvioTolto($this->resource)) !== null
                ? ['torna_il' => $rinvio['giorno'], 'cambiato' => $rinvio['cambiato']] : null,

            'created_by'      => $this->whenLoaded('createdBy', function () {
                                    // Un promemoria del programma non ha un autore (§7 del registro delle modifiche).
                                    if ($this->createdBy === null) {
                                        return ['user' => null, 'anagrafica' => null];
                                    }

                                    return [
                                        'user'       => new AutoreResource($this->createdBy),
                                        'anagrafica' => $this->createdBy->relationLoaded('anagrafica')
                                            ? new AnagraficaNomeResource($this->createdBy->anagrafica)
                                            : null,
                                    ];
                                 }),
        ];
    }
}