<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\EventoTipo;
use App\Models\Condominio;
use App\Models\Evento;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use Illuminate\Support\Facades\DB;

/**
 * Il compito «Verifica incassi» di una rata: nasce quando la rata è emessa (non quando si approva il piano: una rata mai chiesta ai condòmini
 * non ha incassi da verificare), uno solo per rata, e se l'emissione si annulla quello aperto se ne va. L'incasso pieno lo chiude
 * (`IncassoRateController`), lo storno lo riapre (`StornoIncassoController`). Il ritorno in bozza del piano toglie i suoi eventi ma non le verifiche
 * delle rate già emesse; alla nuova approvazione quelle che non l'hanno la riavono (`SyncScadenziarioWithPianoRate`).
 */
class VerificaDegliIncassi
{
    /**
     * La verifica di ogni rata, se non c'è già: quattro giorni dopo la scadenza, alle 9; già chiusa se la rata è saldata (così uno storno la
     * riapre). Quelle che ci sono già si leggono una volta sola per tutte le rate. Rieseguita non ne fa una seconda.
     *
     * Con `$riapriLeChiuse` (la riemissione dopo un annullamento) la verifica chiusa di una rata non saldata si riapre, se nessuno ci ha scritto
     * niente: un «Fatto» senza nota si riferiva all'emissione di prima; una nota o un «Non serve» restano come li ha lasciati chi li ha scritti.
     *
     * @param  iterable<Rata>  $rate
     */
    public static function perLeRate(iterable $rate, PianoRate $pianoRate, Condominio $condominio, int $creataDa, bool $riapriLeChiuse = false): void
    {
        $rate = collect($rate);
        if ($rate->isEmpty()) {
            return;
        }
        $ids = $rate->map(fn (Rata $r) => (int) $r->id)->all();
        $esistenti = self::delleRate($ids)->get();
        $giaFatte = $esistenti->map(fn (Evento $e) => (int) ($e->meta['context']['rata_id'] ?? 0))->all();
        $eventiRata = app(EventiRataCondomino::class);

        if ($riapriLeChiuse) {
            self::riapri($esistenti->where('is_completed', true), $rate, $eventiRata);
        }

        $pianoRate->loadMissing('gestione');
        foreach ($rate->reject(fn (Rata $r) => in_array((int) $r->id, $giaFatte, true)) as $rata) {
            $compito = InboxService::createTask(
                tipo: EventoTipo::CONTROLLO_INCASSI,
                title: "Verifica incassi - Rata {$rata->numero_rata} ({$condominio->nome})",
                description: "Controlla l'estratto conto per verificare gli incassi relativi alla rata n. {$rata->numero_rata}.",
                scadenza: $rata->data_scadenza->copy()->addDays(4)->setTime(9, 0),
                createdByUserId: $creataDa,
                condominioId: $condominio->id,
                context: ['piano_rate_id' => $pianoRate->id, 'rata_id' => $rata->id],
                actionUrl: route('admin.gestionale.movimenti-rate.create', ['condominio' => $condominio->id]),
                extraMeta: [
                    'condominio_nome' => $condominio->nome,
                    'numero_rata' => $rata->numero_rata,
                    'gestione' => $pianoRate->gestione->nome ?? 'Gestione',
                    'totale_rata' => $rata->importo_totale,
                ]
            );
            if ($eventiRata->rataSaldata($rata)) {
                $compito->update(['is_completed' => true, 'completed_at' => now()]);
            }
        }
    }

    /**
     * Le verifiche chiuse da riaprire alla riemissione: la rata non è saldata e nessuno ci ha scritto niente (solo, al più, un «Fatto» senza nota).
     * Un modello alla volta: la riapertura passa dal modello, che la segna come una cosa nuova per l'Inbox.
     *
     * @param  \Illuminate\Support\Collection<int, Evento>  $chiuse
     * @param  \Illuminate\Support\Collection<int, Rata>  $rate
     */
    private static function riapri($chiuse, $rate, EventiRataCondomino $eventiRata): void
    {
        $conUnaRisposta = DB::table('risposte_promemoria')->whereIn('evento_id', $chiuse->pluck('id')->all())
            ->where(fn ($q) => $q->whereNull('stato')->orWhere('stato', '!=', RispostePromemoria::FATTO)->orWhereNotNull('nota'))
            ->pluck('evento_id')->map(fn ($id) => (int) $id)->all();
        $perId = $rate->keyBy(fn (Rata $r) => (int) $r->id);

        foreach ($chiuse as $compito) {
            $rata = $perId->get((int) ($compito->meta['context']['rata_id'] ?? 0));
            if ($rata !== null && ! in_array((int) $compito->id, $conUnaRisposta, true) && ! $eventiRata->rataSaldata($rata)) {
                $compito->update(['is_completed' => false, 'completed_at' => null]);
            }
        }
    }

    /**
     * L'emissione annullata: la verifica aperta della rata se ne va. Resta se ha una risposta (un «Ricordamelo», una nota): quella la tiene chi
     * l'ha scritta, e alla prossima emissione la verifica è la stessa. Quella già chiusa resta; la riemissione la riapre se nessuno ci ha scritto
     * niente ({@see perLeRate()}).
     */
    public static function togliQuellaAperta(int $rataId): void
    {
        self::delleRate([$rataId])
            ->where('is_completed', false)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('risposte_promemoria')->whereColumn('risposte_promemoria.evento_id', 'eventi.id'))
            ->delete();
    }

    /**
     * Le verifiche delle rate date, aperte e chiuse.
     *
     * @param  list<int>  $rateIds
     */
    public static function delleRate(array $rateIds)
    {
        return Evento::query()
            ->where('tipo', EventoTipo::CONTROLLO_INCASSI->value)
            ->where(fn ($q) => $q->whereIn('meta->context->rata_id', $rateIds)->orWhereIn('meta->context->rata_id', array_map('strval', $rateIds)));
    }
}
