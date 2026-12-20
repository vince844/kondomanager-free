<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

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
     * Il palazzo della rata ha «I condòmini vedono la loro posizione» spento (1505): la rata resta una data, senza cifre, e il bonifico non si segnala
     * (né dal pulsante né con una richiesta scritta a mano). Una rata di più palazzi si segnala se uno è acceso,
     * come l'agenda mostra le cifre.
     */
    public static function spento(Evento $evento): bool
    {
        return ! $evento->condomini->contains(fn ($c) => PosizioneDelPortale::accesa((int) $c->id));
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
}
