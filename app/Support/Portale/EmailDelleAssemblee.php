<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\NotificationType;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\ConvocatoDellAssemblea;
use App\Models\Assemblee\SedutaDellAssemblea;
use App\Models\Assemblee\VerbaleDellAssemblea;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Notifications\Assemblee\AssembleaNelPortaleNotification;
use App\Notifications\Assemblee\VerbalePubblicatoNotification;
use App\Notifications\Concerns\TestoScrittoDaAltri;
use App\Services\Gestionale\Lettere\TestiLettere;
use App\Services\RegistroModifiche\GestiDelRegistro;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Services\RegistroModifiche\Schede\AssembleaNelRegistro;
use App\Services\RegistroModifiche\Schede\VerbaleNelRegistro;
use App\Support\Notifiche\PreferenzeDegliAvvisi;
use App\Support\PortaleCondomini;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Le due email del portale sulle assemblee (1.13.0-beta.5, tappa 16, decisione 1554 (3)): «Nuova assemblea nel portale» e «Verbale pubblicato». Le voci
 * c'erano nella pagina «Avvisi per email» e nessuno le mandava (lente decide, R3).
 *
 * **Quando**: una volta sola per persona, la prima volta che la persona vede l'assemblea (o la copia del verbale) con il portale acceso (decisione 1554 (3),
 * «solo la prima volta, ai convocati»). Le convocazioni partono in giorni e con mezzi diversi: le PEC giovedì, le raccomandate lunedì; chi diventa
 * convocato dopo la riceve quando la vede, chi l'ha già ricevuta no. Il momento lo fa un gesto dello studio, e i gesti che possono farlo chiamano
 * {@see dopoUnGesto()} o {@see dopoLaPubblicazione()}:
 * - «Mostra l'assemblea ai convocati» acceso ({@see \App\Services\Assemblee\PortaleDelleAssemblee::mostra()}), se le convocazioni sono già partite;
 * - la convocazione spedita con «Mostra» già acceso: le PEC, la spedizione o la consegna registrata, le lettere stampate
 *   ({@see \App\Services\Assemblee\Convocazione\EmissioneDelleConvocazioni::dopoLaSpedizione()}). È il caso di tutti i giorni: lo studio accende «Mostra»
 *   nel passo «Convocazione» e poi spedisce; finché l'assemblea è in preparazione nessuno la vede;
 * - «Pubblica nel portale» sul verbale registrato, o l'assemblea mostrata quando il verbale è già pubblicato.
 *
 * **Il segno** di chi l'ha già ricevuta sono le righe del registro delle modifiche scritte dopo ogni invio ({@see segna()}), una per gesto: sull'assemblea
 * («Assemblea ordinaria del 15/12/2026: email «Nuova assemblea nel portale» a 2 convocati che hanno acceso l'avviso»), sul verbale per il verbale, con
 * {@see LOTTO} nel lotto e fra i soggetti le persone che l'hanno ricevuta con quel gesto. A ogni gesto l'email va a chi la vede adesso, con la voce
 * accesa, e non è fra i soggetti delle righe di prima ({@see giaRicevuta()}). A portale spento non parte niente e non si scrive niente: il primo gesto
 * con il portale acceso la manda. Per un'assemblea nata da «Annulla e riconvoca» contano anche le righe di quella annullata: chi l'ha ricevuta per
 * quella non la riceve di nuovo, la convocazione nuova va per PEC, raccomandata, fax o a mano.
 *
 * **A chi**, una regola sola, letta dopo il gesto e riletta quando la coda manda ({@see ancoraDaMandare()}):
 * - il portale dei condòmini è acceso: a portale spento non parte niente, neanche a chi ha acceso la voce lui;
 * - la persona è fra i convocati, con l'account, non sospesa, con un indirizzo;
 * - la voce è accesa ({@see PreferenzeDegliAvvisi}): le due voci non sono nell'essenziale, quindi di serie sono spente e le riceve chi le ha accese;
 * - l'assemblea è fra quelle che la persona vede nel portale ({@see AssembleeDelPortale::visibili()}: il palazzo è suo, è mostrata, non è in preparazione,
 *   è fra i convocati con la sua anagrafica);
 * - per il verbale, anche la copia: è quella che il portale mostra ({@see AssembleeDelPortale::verbaleNelPortale()}) e la persona non è convocata solo per
 *   alcuni punti ({@see AssembleeDelPortale::soloAlcuniPunti()}: la copia intera per lei è un 404).
 *
 * Dopo che il gesto è salvato (`DB::afterCommit`). Le email sono una per persona e passano dalla coda (le classi sono `ShouldQueue`, in `ClassiInCoda`):
 * lo studio non aspetta i quaranta invii di un palazzo. Un errore va nel log e non ferma il gesto; chi non è nella riga lo riprova il gesto dopo.
 */
final class EmailDelleAssemblee
{
    use TestoScrittoDaAltri;

    /** La chiave del lotto della riga del registro che fa da segno: il valore è la voce dell'email («assemblea_nel_portale», «verbale»). */
    public const LOTTO = 'avviso_del_portale';

    /**
     * Dopo un gesto che può aver fatto vedere l'assemblea ai convocati: «Mostra l'assemblea ai convocati» acceso, la convocazione spedita. «Nuova assemblea
     * nel portale» parte a chi la vede per la prima volta, e «Verbale pubblicato» a chi legge per la prima volta la copia nel portale.
     */
    public static function dopoUnGesto(Assemblea $assemblea): void
    {
        DB::afterCommit(function () use ($assemblea) {
            $assemblea = Assemblea::query()->find($assemblea->getKey());
            if ($assemblea === null) {
                return;
            }
            self::seLaVedono($assemblea, NotificationType::MEETING_IN_PORTAL, null);
            $verbale = AssembleeDelPortale::verbaleNelPortale($assemblea);
            if ($verbale !== null) {
                self::seLaVedono($assemblea, NotificationType::MEETING_MINUTES, $verbale);
            }
        });
    }

    /** «Pubblica nel portale» acceso sul verbale registrato. */
    public static function dopoLaPubblicazione(VerbaleDellAssemblea $verbale): void
    {
        DB::afterCommit(function () use ($verbale) {
            $verbale = VerbaleDellAssemblea::query()->find($verbale->getKey());
            $assemblea = $verbale?->assemblea()->first();
            if ($verbale !== null && $assemblea !== null) {
                self::seLaVedono($assemblea, NotificationType::MEETING_MINUTES, $verbale);
            }
        });
    }

    /**
     * Le persone a cui parte l'email, in ordine di account (vedi la testa della classe).
     *
     * @return Collection<int, User>
     */
    public static function destinatari(Assemblea $assemblea, NotificationType $tipo, ?VerbaleDellAssemblea $verbale = null): Collection
    {
        if (PortaleCondomini::spento()) {
            return collect();
        }
        $utenti = self::convocatiConLAccount($assemblea)
            ->whereNotNull('email')->where('email', '!=', '')
            ->where(fn ($q) => PreferenzeDegliAvvisi::soloAccesi($q, $tipo->value))
            ->get();

        return $utenti->filter(fn (User $u) => self::lavede($u, $assemblea, $verbale))->values();
    }

    /**
     * Le anagrafiche che l'email l'hanno già ricevuta: i soggetti delle righe del registro con il segno, sull'assemblea e su quelle annullate da cui è nata
     * con «Annulla e riconvoca» (`riconvocata_da_id`; il limite tiene lontano un giro che non dovrebbe esserci), o sul verbale.
     *
     * @return list<int>
     */
    public static function giaRicevuta(Assemblea $assemblea, NotificationType $tipo, ?VerbaleDellAssemblea $verbale = null): array
    {
        if ($tipo === NotificationType::MEETING_MINUTES) {
            if ($verbale === null) {
                return [];
            }
            [$oggettoTipo, $ids] = [VerbaleNelRegistro::TIPO, [(int) $verbale->id]];
        } else {
            $ids = [];
            $id = (int) $assemblea->id;
            while ($id > 0 && ! in_array($id, $ids, true) && count($ids) < 20) {
                $ids[] = $id;
                $id = (int) Assemblea::query()->whereKey($id)->value('riconvocata_da_id');
            }
            $oggettoTipo = AssembleaNelRegistro::TIPO;
        }
        $voce = self::voce($tipo);
        $righe = RegistroModifica::query()->where('oggetto_tipo', $oggettoTipo)->whereIn('oggetto_id', $ids)->whereNotNull('lotto')->get(['id', 'lotto'])
            ->filter(fn (RegistroModifica $r) => ($r->lotto[self::LOTTO] ?? null) === $voce)->pluck('id');
        if ($righe->isEmpty()) {
            return [];
        }

        return DB::table('registro_modifiche_soggetti')->whereIn('riga_id', $righe)->where('soggetto_tipo', 'anagrafica')->pluck('soggetto_id')
            ->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
    }

    /**
     * Quando la coda manda, la stessa regola di {@see destinatari()} per una persona: lo studio può aver tolto l'assemblea o il verbale dal portale, la persona
     * può aver spento la voce o essere stata sospesa, il portale può essere stato spento.
     */
    public static function ancoraDaMandare(User $utente, NotificationType $tipo, Assemblea $assemblea, ?VerbaleDellAssemblea $verbale = null): bool
    {
        if (PortaleCondomini::spento()) {
            return false;
        }
        $utente = User::query()->whereKey($utente->getKey())->whereNull('suspended_at')->first();
        $assemblea = Assemblea::query()->find($assemblea->getKey());
        $verbale = $verbale === null ? null : VerbaleDellAssemblea::query()->find($verbale->getKey());
        if ($utente === null || $assemblea === null || ($tipo === NotificationType::MEETING_MINUTES && $verbale === null)) {
            return false;
        }

        return PreferenzeDegliAvvisi::accesa($utente, $tipo->value) && self::lavede($utente, $assemblea, $verbale);
    }

    /**
     * Le parole della mail: il tipo nella lingua della mail, il palazzo («Condominio Via Roma 12», come nella delega) e il giorno della riunione, come lo
     * dice il titolo della pagina del portale («Assemblea ordinaria del 15/12/2026»).
     *
     * @return array{tipo: string, condominio: string, giorno: string}
     */
    public static function parole(Assemblea $assemblea): array
    {
        $assemblea->loadMissing('condominio');

        return [
            'tipo' => __('notifications.assemblee_portale.tipi.' . ($assemblea->tipo?->value ?? 'ordinaria')),
            'condominio' => self::testoComeTesto(TestiLettere::condominioConNome((string) $assemblea->condominio?->nome)),
            'giorno' => self::giorno($assemblea),
        ];
    }

    /** La persona vede l'assemblea nel portale; con il verbale, anche la sua copia. */
    private static function lavede(User $utente, Assemblea $assemblea, ?VerbaleDellAssemblea $verbale): bool
    {
        if (! AssembleeDelPortale::visibili($utente)->whereKey($assemblea->id)->exists()) {
            return false;
        }
        if ($verbale === null) {
            return true;
        }
        $nelPortale = AssembleeDelPortale::verbaleNelPortale($assemblea);

        return $nelPortale !== null && (int) $nelPortale->id === (int) $verbale->id && ! AssembleeDelPortale::soloAlcuniPunti($utente, $assemblea);
    }

    /**
     * L'email a chi vede adesso l'assemblea (o la copia del verbale), con la voce accesa, e non l'ha ancora ricevuta; poi il segno con queste persone.
     * Nessuno di nuovo, nessuna email e nessuna riga.
     */
    private static function seLaVedono(Assemblea $assemblea, NotificationType $tipo, ?VerbaleDellAssemblea $verbale): void
    {
        try {
            $chi = self::destinatari($assemblea, $tipo, $verbale);
            if ($chi->isEmpty()) {
                return;
            }
            // L'anagrafica convocata di ognuno: è lei fra i soggetti delle righe.
            $anagrafiche = Anagrafica::query()->whereIn('user_id', $chi->pluck('id'))
                ->whereIn('id', ConvocatoDellAssemblea::query()->where('assemblea_id', $assemblea->id)->select('anagrafica_id'))
                ->get(['id', 'user_id'])->groupBy(fn (Anagrafica $a) => (int) $a->user_id);
            $gia = self::giaRicevuta($assemblea, $tipo, $verbale);
            $chi = $chi->reject(fn (User $u) => ($anagrafiche->get((int) $u->id) ?? collect())->contains(fn (Anagrafica $a) => in_array((int) $a->id, $gia, true)))
                ->values();
            if ($chi->isEmpty()) {
                return;
            }
            Notification::send($chi, $tipo === NotificationType::MEETING_MINUTES
                ? new VerbalePubblicatoNotification($verbale) : new AssembleaNelPortaleNotification($assemblea));
            $persone = $chi->flatMap(fn (User $u) => ($anagrafiche->get((int) $u->id) ?? collect())->pluck('id'))->map(fn ($id) => (int) $id)->unique()->values();
            self::segna($assemblea, $tipo, $verbale, $persone->all(), $chi->count());
        } catch (\Throwable $e) {
            Log::error('EmailDelleAssemblee: «' . $tipo->value . '» dell\'assemblea ' . $assemblea->id . ' non è partita: ' . $e->getMessage());
        }
    }

    /**
     * Il segno: una riga del registro sull'assemblea o sul verbale, nella sua «Storia», con le persone che l'hanno ricevuta con questo gesto fra i soggetti
     * e la voce nel lotto ({@see LOTTO}). Dice anche allo studio che l'email è partita e a quanti.
     *
     * @param list<int> $persone le anagrafiche
     */
    private static function segna(Assemblea $assemblea, NotificationType $tipo, ?VerbaleDellAssemblea $verbale, array $persone, int $quanti): void
    {
        $nomeEmail = $tipo === NotificationType::MEETING_MINUTES ? '«Verbale pubblicato»' : '«Nuova assemblea nel portale»';
        $frase = $quanti === 1 ? 'email ' . $nomeEmail . ' a 1 convocato che ha acceso l\'avviso'
            : 'email ' . $nomeEmail . ' a ' . $quanti . ' convocati che hanno acceso l\'avviso';
        $gesto = $verbale !== null && $tipo === NotificationType::MEETING_MINUTES
            ? GestiDelRegistro::delVerbale($verbale, 'Verbale' . ($verbale->numero !== null ? ' n. ' . $verbale->numero : '') . ': ' . $frase, null, null, $persone)
            : GestiDelRegistro::nelPortale($assemblea, $frase)->soggettiDi('anagrafica', $persone);
        $gesto->lotto([self::LOTTO => self::voce($tipo), 'email' => $quanti]);
        RegistroModifiche::nellaTransazione(fn () => RegistroModifiche::gesto($gesto));
    }

    /** I convocati dell'assemblea con l'account, non sospesi, in ordine di account. */
    private static function convocatiConLAccount(Assemblea $assemblea): \Illuminate\Database\Eloquent\Builder
    {
        $convocati = ConvocatoDellAssemblea::query()->where('assemblea_id', $assemblea->id)->select('anagrafica_id');

        return User::query()
            ->whereIn('id', Anagrafica::query()->whereIn('id', $convocati)->whereNotNull('user_id')->select('user_id'))
            ->whereNull('suspended_at')
            ->orderBy('id');
    }

    /** La voce della pagina «Avvisi per email» del tipo: «assemblea_nel_portale» o «verbale». */
    private static function voce(NotificationType $tipo): string
    {
        return $tipo === NotificationType::MEETING_MINUTES ? 'verbale' : 'assemblea_nel_portale';
    }

    /** Il giorno della riunione (`data`; senza, la seconda o la prima convocazione), come lo legge il portale. */
    private static function giorno(Assemblea $assemblea): string
    {
        if ($assemblea->data !== null) {
            return $assemblea->data->format('d/m/Y');
        }
        $seduta = SedutaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('numero', 1)->whereNotNull('fissata_il')
            ->orderByRaw("CASE convocazione WHEN 'seconda' THEN 0 ELSE 1 END")->first();

        return $seduta?->fissata_il?->format('d/m/Y') ?? '';
    }
}
