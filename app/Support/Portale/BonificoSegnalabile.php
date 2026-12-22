<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\VisibilityStatus;
use App\Models\Evento;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * «Ho fatto il bonifico» (decisione 363): quando il server accetta la segnalazione del pagamento di una rata. Un posto solo (T-S2 della tappa 13):
 * lo chiedono l'agenda e «La mia posizione» per `segnalabile`, e `PaymentReportingController` usa le stesse regole per rifiutare.
 *
 * Si segnala quando la policy lo permette (`EventoPolicy::reportPayment`: «Visualizza scadenze in agenda», un promemoria di rata, la rata è della
 * persona), il palazzo della rata ha «I condòmini vedono la loro posizione» acceso (1505), la rata non è pagata né già segnalata, resta qualcosa da
 * versare e lo studio l'ha emessa (o ha rifiutato la segnalazione di prima).
 *
 * E quando il credito della gestione della rata non la copre per intero (decisioni 1536 e 1554 (4)): {@see self::copertaDalCredito()}, che legge la
 * posizione e per questo sta fuori da {@see self::per()} (la posizione chiede `per` per ogni rata). La pagina lo sa già dalla lettura, dove le rate
 * coperte hanno `segnalabile` falso; il server lo chiede qui.
 */
final class BonificoSegnalabile
{
    /** Il server accetterebbe adesso la segnalazione di questa persona su questo promemoria. */
    public static function per(?User $user, Evento $evento): bool
    {
        $meta = is_array($evento->meta) ? $evento->meta : [];

        return $user !== null
            && Gate::forUser($user)->allows('reportPayment', $evento)
            && ! self::spento($evento)
            && ! in_array($meta['status'] ?? 'pending', ['paid', 'reported'], true)
            && ! self::nienteDaVersare($meta)
            && ! self::nonEmessa($meta);
    }

    /**
     * Il credito che la persona ha sulla gestione della rata la copre per intero: lo studio la compensa e non c'è un bonifico da segnalare (decisioni 1536
     * e 1554 (4)). La regola è quella della pagina ({@see PosizioneDelPortale::perLAgenda()}), nella lettura di ogni palazzo acceso della rata. Il caso:
     * € 200,00 di credito sull'ordinaria e due rate scadute dell'ordinaria da € 100,00, coperta; € 500,00 sull'ordinaria e una rata dei lavori, no.
     */
    public static function copertaDalCredito(Request $request, Evento $evento): bool
    {
        $meta = is_array($evento->meta) ? $evento->meta : [];
        $rata = (int) ($meta['context']['rata_id'] ?? 0);
        if ($rata <= 0) {
            return false;
        }
        foreach ($evento->condomini as $c) {
            $lettura = PosizioneDelPortale::lettura($request, (int) $c->id);
            if ($lettura !== null && in_array($rata, PosizioneDelPortale::perLAgenda($lettura)['coperte'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Quanto della rata è già in un bonifico segnalato che lo studio non ha ancora registrato né rifiutato, anche se il promemoria della rata non lo dice
     * (Coda 1219, {@see BonificiInViaggio}); `null` se la copre tutta, e allora non c'è niente da segnalare. Il caso: dopo «Rimetti in ordine» i € 427,25
     * segnalati da Sala per la rata 3 pagano la rata 4, e dalla rata 4 non si segnala un altro bonifico.
     */
    public static function giaSegnalato(Request $request, Evento $evento): ?int
    {
        $meta = is_array($evento->meta) ? $evento->meta : [];
        $rata = (int) ($meta['context']['rata_id'] ?? 0);
        $parte = 0;
        foreach ($evento->condomini as $c) {
            foreach (PosizioneDelPortale::lettura($request, (int) $c->id)['insieme'] ?? [] as $r) {
                if ((int) $r['rata_id'] !== $rata) {
                    continue;
                }
                if ($r['in_viaggio'] ?? false) {
                    return null;
                }
                $parte = max($parte, (int) ($r['gia_segnalato'] ?? 0));
            }
        }

        return $parte;
    }

    /**
     * La rata è già segnalata, ma il suo bonifico non la paga più, tutta o in parte (Coda 1244, {@see BonificiInViaggio::liberate()}): si segnala di nuovo.
     */
    public static function daSegnalareDiNuovo(Request $request, Evento $evento): bool
    {
        return $evento->condomini->contains(fn ($c) => collect(PosizioneDelPortale::lettura($request, (int) $c->id)['insieme'] ?? [])
            ->contains(fn (array $r) => ($r['e_liberata'] ?? false) && (int) $r['evento_id'] === (int) $evento->id));
    }

    /**
     * Il palazzo della rata ha «I condòmini vedono la loro posizione» spento (1505): la rata resta una data, senza cifre, e il bonifico non si segnala
     * (né dal pulsante né con una richiesta scritta a mano). Una rata di più palazzi si segnala se uno è acceso,
     * come l'agenda mostra le cifre. Lo stesso per la rata emessa «senza avvisi» e non ancora pubblicata, che nel portale non c'è (Coda 1218).
     */
    public static function spento(Evento $evento): bool
    {
        return $evento->visibility === VisibilityStatus::HIDDEN->value || ! $evento->condomini->contains(fn ($c) => PosizioneDelPortale::accesa((int) $c->id));
    }

    /**
     * Nessun palazzo della rata con «I condòmini vedono la loro posizione» acceso lascia segnalare i bonifici dal portale (decisione 1615): la rata resta
     * con la sua cifra, ma la richiesta non parte, né da «La mia posizione» né dalla rotta di prima.
     */
    public static function segnalazioniSpente(Evento $evento): bool
    {
        return ! $evento->condomini->contains(fn ($c) => PosizioneDelPortale::accesa((int) $c->id) && PosizioneDelPortale::segnalazioniAccese((int) $c->id));
    }

    /**
     * Sulla rata non resta niente da versare. Si guarda il valore solo se `importo_restante` c'è: un promemoria scritto senza la chiave non si rifiuta.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function nienteDaVersare(array $meta): bool
    {
        return array_key_exists('importo_restante', $meta) && (int) $meta['importo_restante'] <= 0;
    }

    /**
     * La rata non è ancora emessa: `is_emitted` falso (anche 0, '0', 'false'), salvo una segnalazione rifiutata, che si lascia rifare. Un promemoria
     * scritto prima del campo non ce l'ha e passa.
     *
     * @param  array<string, mixed>  $meta
     */
    public static function nonEmessa(array $meta): bool
    {
        return array_key_exists('is_emitted', $meta) && in_array($meta['is_emitted'], [false, 0, '0', 'false'], true) && ($meta['status'] ?? null) !== 'rejected';
    }

    /** La chiave del segno nel `meta` della rata segnalata ({@see self::conLaRichiesta()}). */
    public const RICHIESTA = 'richiesta';

    /** Il valore del segno per la richiesta «Usa il credito». */
    public const RICHIESTA_DEL_CREDITO = 'credito';

    /**
     * Il segno della richiesta «Usa il credito» (decisione 1614, rilievo V1 della tappa 5): una segnalazione senza bonifico, in cui il credito paga ogni
     * rata scelta. Lo scrive {@see \App\Http\Controllers\Portale\BonificoDelPortaleController} sulle rate della richiesta, e lo toglie ogni segnalazione
     * con un bonifico, da lì o dalla rotta di prima. Resta sulla rata dopo la risposta dello studio: la rata rifiutata e l'avviso per email lo leggono
     * ancora. Il caso: Anna Rossi chiede di usare il credito per la rata 1; la pagina dice «Hai chiesto allo studio di usare il credito per la rata 1»,
     * non «Il bonifico di € 0,00 è in verifica», e l'email dice «Lo studio ha usato il tuo credito», non «Il tuo bonifico è stato registrato».
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function conLaRichiesta(array $meta, bool $delCredito): array
    {
        if ($delCredito) {
            $meta[self::RICHIESTA] = self::RICHIESTA_DEL_CREDITO;
        } else {
            unset($meta[self::RICHIESTA]);
        }

        return $meta;
    }

    /**
     * La rata porta il segno della richiesta «Usa il credito» ({@see self::conLaRichiesta()}), in qualunque stato: chi legge guarda anche lo stato.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public static function richiestaDelCredito(?array $meta): bool
    {
        return ($meta[self::RICHIESTA] ?? null) === self::RICHIESTA_DEL_CREDITO;
    }

    /** La rata è in verifica o rifiutata, e la segnalazione era la richiesta «Usa il credito». @param array<string, mixed>|null $meta */
    public static function richiestaDelCreditoAperta(?array $meta): bool
    {
        return in_array($meta['status'] ?? null, ['reported', 'rejected'], true) && self::richiestaDelCredito($meta);
    }
}
