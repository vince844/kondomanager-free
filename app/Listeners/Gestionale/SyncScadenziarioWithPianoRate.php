<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Listeners\Gestionale;

use App\Enums\CategoriaEventoEnum;
use App\Enums\StatoPianoRate;
use App\Events\Gestionale\PianoRateStatusUpdated;
use App\Models\CategoriaEvento;
use App\Models\Evento;
use App\Enums\EventoTipo;
use App\Services\Gestionale\EventiRataCondomino;
use App\Services\Gestionale\InboxService;
use App\Services\Gestionale\VerificaDegliIncassi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\User;

class SyncScadenziarioWithPianoRate implements ShouldQueue
{
    use InteractsWithQueue;

    public function handle(PianoRateStatusUpdated $event): void
    {
        Log::info("Listener avviato per Piano Rate ID: {$event->pianoRate->id} - Stato: {$event->newStatus->value}");

        if ($event->newStatus === StatoPianoRate::APPROVATO) {
            $this->createEvents($event->pianoRate, $event->condominio, $event->esercizio, $event->user);
        } elseif ($event->newStatus === StatoPianoRate::BOZZA) {
            $this->deleteEvents($event->pianoRate, $event->user);
        }
    }

    private function createEvents(PianoRate $pianoRate, Condominio $condominio, Esercizio $esercizio, User $user)
    {
        Log::info("Inizio creazione eventi...");

        $pianoRate->loadMissing('gestione');
        $nomeGestione = $pianoRate->gestione->nome ?? 'Gestione';

        $idRate = $pianoRate->rate()->pluck('rate.id')->all();

        DB::transaction(function () use ($pianoRate, $condominio, $esercizio, $user, $nomeGestione, $idRate) {
            // Le quote si bloccano come prima istruzione, come fa l'emissione (Coda 873): se la rata si emette mentre questa coda passa, il secondo aspetta
            // il primo e legge ciò che ha scritto. Senza, la coda creava compiti e promemoria per una rata già emessa.
            DB::table('rate_quote')->whereIn('rata_id', $idRate)->lockForUpdate()->pluck('id');

            $catAdmin = CategoriaEvento::firstOrCreate(
                ['name' => CategoriaEventoEnum::SCADENZE_AMMINISTRATIVE->value],
                ['description' => 'Auto']
            );
            $eventiRata = app(EventiRataCondomino::class);

            $rate = $pianoRate->rate()
                ->with(['rateQuote.anagrafica', 'rateQuote.immobile']) 
                ->get()
                ->sortBy('data_scadenza');

            foreach ($rate as $rata) {
                $aGiornale = $rata->rateQuote->contains(fn ($q) => $q->scrittura_contabile_id !== null);

                // --- 1. EVENTO ADMIN --- (non per una rata già emessa: non c'è più niente da emettere, e il compito resterebbe scaduto)
                $dataPromemoria = $rata->data_scadenza->copy()->subDays(7)->setTime(9, 0);
                $urlEmissione = route('admin.gestionale.esercizi.piani-rate.show', [
                    'condominio' => $condominio->id,
                    'esercizio'  => $esercizio->id,
                    'pianoRate'  => $pianoRate->id
                ]);

                // Evita duplicati usando where
                $esisteAdmin = Evento::where('tipo', EventoTipo::EMISSIONE_RATA->value)
                    ->whereJsonContains('meta->context->rata_id', $rata->id)
                    ->exists();

                if (! $esisteAdmin && ! $aGiornale) {
                    InboxService::createTask(
                        tipo: EventoTipo::EMISSIONE_RATA,
                        title: "Emettere rata {$rata->numero_rata} - {$condominio->nome}",
                        description: "Ricordati di emettere le rate per il condominio {$condominio->nome}.",
                        scadenza: $dataPromemoria,
                        createdByUserId: $user->id,
                        condominioId: $condominio->id,
                        context: ['piano_rate_id' => $pianoRate->id, 'rata_id' => $rata->id],
                        actionUrl: $urlEmissione,
                        extraMeta: [
                            'is_emitted' => false,
                            'gestione' => $nomeGestione,
                            'condominio_nome' => $condominio->nome,
                            'totale_rata' => $rata->importo_totale,
                            'numero_rata' => $rata->numero_rata,
                        ]
                    );
                }

                // La «Verifica incassi» non nasce qui: nasce quando la rata è emessa (`VerificaDegliIncassi`, chiamata dall'emissione; sotto, le rate già emesse).

                // --- 2. EVENTI CONDÒMINI ---
                // Quelli che ci sono restano: di una rata emessa prima che la coda passasse li ha già creati l'emissione, con la scelta di renderli visibili.
                $eventiRata->creaQuelliCheMancano($pianoRate, $rata, $condominio, (int) $user->id);
            }

            // Le rate già a giornale senza la loro «Verifica incassi» la riavono (il piano messo in bozza da una versione di prima l'ha tolta, e l'emissione
            // non si ripete): senza, lo storno di un incasso non avrebbe niente da riaprire. Quella che c'è resta com'è.
            VerificaDegliIncassi::perLeRate(
                $rate->filter(fn ($rata) => $rata->rateQuote->contains(fn ($q) => $q->scrittura_contabile_id !== null)),
                $pianoRate, $condominio, (int) $user->id,
            );
        }); 

        InboxService::clearAdminCache();
        Log::info("Listener: Eventi creati con successo.");
    }

    private function deleteEvents(PianoRate $pianoRate, User $user)
    {
        Log::info("Cancellazione eventi...");
        // Restano le «Verifica incassi» delle rate già a giornale: la rata è emessa lo stesso, e chi ci ha scritto («Non serve», una nota) la ritrova
        // com'era, non un compito rifatto da capo alla nuova approvazione. Restano per la stessa ragione i promemoria dei condòmini di quelle rate (Coda 873):
        // la rata è chiesta anche con il piano in bozza, e con loro si perderebbero la segnalazione «Ho pagato» e la scelta di non renderla visibile.
        $aGiornale = $pianoRate->rate()->whereExists(Rata::aGiornale())->pluck('rate.id')->map(fn ($id) => (int) $id)->all();
        // Resta anche il compito dell'eccedenza del già versato: è denaro dei condòmini da restituire, e rinasce solo con un ricalcolo (che lo
        // aggiorna o lo chiude). La prima condizione per il campo che manca: su MySQL il confronto con un nullo non dà né vero né falso, e senza di lei
        // un evento senza tipo resterebbe.
        Evento::whereJsonContains('meta->context->piano_rate_id', $pianoRate->id)
            ->whereNotIn('id', VerificaDegliIncassi::delleRate($aGiornale)->pluck('id')->merge(EventiRataCondomino::delleRate($aGiornale)->pluck('id'))->all())
            ->where(fn ($q) => $q->whereNull('meta->type')->orWhere('meta->type', '!=', EventoTipo::ECCEDENZA_GIA_VERSATO_RILEVATA->value))
            ->delete();
        InboxService::clearAdminCache();
    }
}