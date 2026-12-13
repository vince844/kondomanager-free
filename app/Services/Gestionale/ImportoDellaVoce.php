<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use Illuminate\Support\Facades\DB;

/**
 * L'importo della voce nell'esercizio (decisione 1122). Le voci hanno la gestione e non l'esercizio, e l'ordinaria si riaggancia all'esercizio nuovo:
 * senza altro, il 2026 terminato e il 2027 in corso leggerebbero e scriverebbero la stessa riga di `conti`. All'apertura del nuovo esercizio gli importi
 * delle voci si fotografano (`fotografie_del_preventivo`, una riga per esercizio e voce, in centesimi); da lì il 2027 cambia `conti.importo` e il 2026
 * legge la sua fotografia.
 *
 * La regola è una sola: la fotografia se c'è, altrimenti `conti.importo`. La leggono il riepilogo per competenza, il residuo e lo sforo della fattura,
 * il piano dei conti, la copertura, le differenze delle versioni del preventivo, il tetto sulle voci e il piano rate dell'esercizio. Sulla fotografia
 * scrivono solo la rata integrativa e il suo storno, per una fattura dell'esercizio fotografato.
 */
final class ImportoDellaVoce
{
    public const TABELLA = 'fotografie_del_preventivo';

    /** L'importo della voce nell'esercizio, in centesimi: la fotografia se c'è, altrimenti `conti.importo`. */
    public static function nellEsercizio(Conto|int $voce, Esercizio|int|null $esercizio): int
    {
        $id = $voce instanceof Conto ? (int) $voce->id : $voce;
        $foto = self::fotografia($esercizio, [$id]);
        if (array_key_exists($id, $foto)) {
            return $foto[$id];
        }

        return $voce instanceof Conto ? (int) $voce->importo : (int) DB::table('conti')->where('id', $id)->value('importo');
    }

    /**
     * La stessa regola per molte voci (modelli o righe con `id` e `importo`): [id => centesimi].
     *
     * @param  iterable<object>  $voci
     * @return array<int, int>
     */
    public static function delleVoci(iterable $voci, Esercizio|int|null $esercizio): array
    {
        $voci = collect($voci);
        $foto = self::fotografia($esercizio, $voci->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $voci->mapWithKeys(fn ($v) => [(int) $v->id => $foto[(int) $v->id] ?? (int) $v->importo])->all();
    }

    /**
     * La fotografia dell'esercizio: [voce => centesimi], vuota se l'esercizio non ne ha una. Con `$voci`, solo quelle.
     *
     * @param  list<int>|null  $voci
     * @return array<int, int>
     */
    public static function fotografia(Esercizio|int|null $esercizio, ?array $voci = null): array
    {
        $id = $esercizio instanceof Esercizio ? (int) $esercizio->id : $esercizio;
        if ($id === null || $voci === []) {
            return [];
        }

        return DB::table(self::TABELLA)->where('esercizio_id', $id)->when($voci !== null, fn ($q) => $q->whereIn('conto_id', $voci))
            ->pluck('importo', 'conto_id')->map(fn ($c) => (int) $c)->mapWithKeys(fn ($c, $voce) => [(int) $voce => $c])->all();
    }

    public static function haLaFotografia(Esercizio|int|null $esercizio): bool
    {
        $id = $esercizio instanceof Esercizio ? (int) $esercizio->id : $esercizio;

        return $id !== null && DB::table(self::TABELLA)->where('esercizio_id', $id)->exists();
    }

    /**
     * La stessa regola in SQL, per le query che leggono l'importo di molte voci insieme (decisione 1138): la fotografia dell'esercizio se c'è, altrimenti
     * la colonna dell'importo. `$esercizio` è un'espressione SQL già sicura (un id intero, o una sottoquery sulla riga): senza esercizio vale la colonna.
     */
    public static function sqlNellEsercizio(string $colonnaVoce, string $colonnaImporto, ?string $esercizio): string
    {
        if ($esercizio === null) {
            return $colonnaImporto;
        }

        return 'COALESCE((SELECT foto_della_voce.importo FROM ' . self::TABELLA . ' foto_della_voce WHERE foto_della_voce.conto_id = ' . $colonnaVoce
            . ' AND foto_della_voce.esercizio_id = ' . $esercizio . '), ' . $colonnaImporto . ')';
    }

    /**
     * Una voce nata dopo la fotografia (decisione 1138): € 0,00 in ogni esercizio della sua gestione che ha già la fotografia. Senza la riga, l'esercizio
     * fotografato leggerebbe `conti.importo`, cioè l'importo dell'esercizio dopo. La chiama l'evento `created` del modello, per ogni strada che crea una
     * voce (la scheda, le sopravvenienze, l'importazione, la gemella degli accessori). Ritorna le righe scritte.
     */
    public static function aZeroNegliEserciziFotografati(Conto $voce): int
    {
        $gestione = $voce->piano_conto_id === null ? null : DB::table('piani_conti')->where('id', $voce->piano_conto_id)->value('gestione_id');
        if ($gestione === null) {
            return 0;
        }
        $esercizi = DB::table('esercizio_gestione')->where('gestione_id', $gestione)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from(self::TABELLA)->whereColumn(self::TABELLA . '.esercizio_id', 'esercizio_gestione.esercizio_id'))
            ->distinct()->pluck('esercizio_id')->all();
        if ($esercizi === []) {
            return 0;
        }
        $adesso = now();
        $righe = array_map(fn ($e) => ['esercizio_id' => (int) $e, 'conto_id' => (int) $voce->id, 'importo' => 0, 'created_at' => $adesso, 'updated_at' => $adesso], $esercizi);

        // Il nome della tabella per intero, come in fotografa(): la guardia del registro legge dal testo su quale tabella si scrive in blocco.
        return DB::table('fotografie_del_preventivo')->insertOrIgnore($righe);
    }

    /**
     * Il rifiuto dell'importo dalla pagina dell'esercizio terminato (decisione 1138): «Il preventivo dell'esercizio «Esercizio 2026», terminato, è fermato
     * all'apertura del 2027: lo cambia solo la rata integrativa di una fattura del 2026. L'importo di oggi si cambia dalla pagina dell'esercizio in corso.»
     * Un esercizio a cavallo di due anni si dice con il suo nome.
     */
    public static function fraseDelTerminato(Esercizio $terminato): string
    {
        $periodo = fn (Esercizio $e) => $e->data_inizio !== null && $e->data_fine !== null && $e->data_inizio->year === $e->data_fine->year
            ? 'del ' . $e->data_inizio->year : 'dell\'esercizio «' . $e->nome . '»';
        $dopo = $terminato->data_fine === null ? null : Esercizio::query()->where('condominio_id', $terminato->condominio_id)->whereKeyNot($terminato->id)
            ->where('data_inizio', '>', $terminato->data_fine->toDateString())->orderBy('data_inizio')->first();

        $quando = self::fermoDal($terminato);

        return 'Il preventivo dell\'esercizio ' . $terminato->nomeEStato() . ', è ' . ($quando ?? 'fermato all\'apertura ' . ($dopo !== null ? $periodo($dopo) : 'dell\'esercizio dopo'))
            . ': lo cambia solo la rata integrativa di una fattura ' . $periodo($terminato) . '. L\'importo di oggi si cambia dalla pagina dell\'esercizio in corso.';
    }

    /**
     * Il rifiuto dell'importo dalla pagina di un esercizio approvato o bloccato (Coda 964): «Il preventivo dell'«Esercizio 2026», bloccato, non cambia più.
     * L'importo di oggi si cambia dalla pagina dell'esercizio in corso.» Il nome con `AperturaDellEsercizio::nominato`: un nome che comincia già con
     * «Esercizio» non ripete la parola. A differenza del terminato, lì non c'è più nemmeno la rata integrativa: una rettifica va nell'anno in corso (1096).
     */
    public static function fraseDelChiuso(Esercizio $chiuso): string
    {
        return 'Il preventivo ' . AperturaDellEsercizio::nominato((string) $chiuso->nome, 'del') . ', ' . Esercizio::statoInParole($chiuso->stato)
            . ', non cambia più. L\'importo di oggi si cambia dalla pagina dell\'esercizio in corso.';
    }

    /** Se l'importo della voce è fermo in questo esercizio: terminato, approvato o bloccato (non in corso). */
    public static function eFermo(Esercizio $esercizio): bool
    {
        return $esercizio->terminato() || $esercizio->chiusoAllaScrittura();
    }

    /** La frase del rifiuto per l'esercizio dato, quella del suo momento; null nell'in corso. */
    public static function fraseDelFermo(Esercizio $esercizio): ?string
    {
        if ($esercizio->terminato()) {
            return self::fraseDelTerminato($esercizio);
        }

        return $esercizio->chiusoAllaScrittura() ? self::fraseDelChiuso($esercizio) : null;
    }

    /**
     * Il rifiuto dell'eliminazione della voce (scettico della tappa 2, B2): `fotografie_del_preventivo.conto_id` cancella con la voce, e il preventivo
     * fermato di un esercizio che non è più in corso perderebbe la sua riga. Caso: «La voce «Giardino» ha il preventivo dell'esercizio «Esercizio 2026»,
     * bloccato, che non cambia più: eliminata, quel preventivo perderebbe € 400,00. Lasciala nel piano dei conti.» Dalla tappa 3 (I31; il clic
     * dell'apertura scrive la fotografia del terminato) anche il terminato, con la frase della 1138: «La voce «Giardino» ha il preventivo dell'esercizio
     * «Esercizio 2026», terminato, fermato all'apertura del 2027: eliminata, quel preventivo perderebbe € 400,00. Lasciala nel piano dei conti.» Una
     * fotografia a € 0,00 non trattiene la voce: senza la riga, nessun totale cambia. Null se la voce si elimina.
     */
    public static function rifiutoDellEliminazione(Conto $voce): ?string
    {
        $foto = DB::table(self::TABELLA)->join('esercizi', 'esercizi.id', '=', self::TABELLA . '.esercizio_id')
            ->where(self::TABELLA . '.conto_id', $voce->id)->where(self::TABELLA . '.importo', '!=', 0)
            ->where('esercizi.stato', '!=', Esercizio::IN_CORSO)
            ->orderBy('esercizi.data_inizio')->first([self::TABELLA . '.esercizio_id', self::TABELLA . '.importo']);
        if ($foto === null) {
            return null;
        }
        $esercizio = Esercizio::query()->findOrFail((int) $foto->esercizio_id);
        $perde = ': eliminata, quel preventivo perderebbe ' . \App\Helpers\MoneyHelper::format(abs((int) $foto->importo)) . '. Lasciala nel piano dei conti.';
        $quando = self::fermoDal($esercizio);
        if ($quando !== null) {
            return 'La voce «' . $voce->nome . '» ha il preventivo dell\'esercizio ' . $esercizio->nomeEStato() . ', ' . $quando . $perde;
        }
        if ($esercizio->terminato()) {
            return 'La voce «' . $voce->nome . '» ha il preventivo dell\'esercizio ' . $esercizio->nomeEStato() . ', fermato all\'apertura '
                . self::periodoDopo($esercizio) . $perde;
        }

        return 'La voce «' . $voce->nome . '» ha il preventivo dell\'esercizio ' . $esercizio->nomeEStato() . ', che non cambia più' . $perde;
    }

    /** «fermo dal 10/02/2026, copiato dal preventivo dell'«Esercizio 2026» di quel giorno» per un esercizio nato con la copia; null per gli altri. */
    private static function fermoDal(Esercizio $esercizio): ?string
    {
        if (! self::eUnaCopiaDellaNascita($esercizio)) {
            return null;
        }

        // La data nel fuso dell'amministratore, non in UTC.
        $giorno = $esercizio->created_at->copy()->setTimezone((string) config('app.user_timezone', 'Europe/Rome'))->format('d/m/Y');
        // Da dove viene la copia: l'esercizio in corso, o senza un in corso l'esercizio dopo che legge `conti.importo` (senza fotografia); altrimenti le voci.
        $origine = Esercizio::apertoPiuRecente((int) $esercizio->condominio_id);
        if ($origine === null || (int) $origine->id === (int) $esercizio->id) {
            $origine = Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->whereKeyNot($esercizio->id)
                ->whereDate('data_inizio', '>', $esercizio->data_fine->toDateString())
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from(self::TABELLA)->whereColumn(self::TABELLA . '.esercizio_id', 'esercizi.id'))
                ->orderByDesc('data_inizio')->first();
        }

        return 'fermo dal ' . $giorno . ', copiato ' . ($origine === null ? 'dagli importi delle voci' : 'dal preventivo dell\'«' . $origine->nome . '»') . ' di quel giorno';
    }

    /** «del 2027» per l'esercizio dopo dentro un anno, «dell'esercizio «Esercizio 2027/2028»» per gli altri, «dell'esercizio dopo» se non c'è (come `fraseDelTerminato`). */
    private static function periodoDopo(Esercizio $esercizio): string
    {
        $dopo = $esercizio->data_fine === null ? null : Esercizio::query()->where('condominio_id', $esercizio->condominio_id)->whereKeyNot($esercizio->id)
            ->whereDate('data_inizio', '>', $esercizio->data_fine->toDateString())->orderBy('data_inizio')->first();
        if ($dopo === null) {
            return 'dell\'esercizio dopo';
        }

        return $dopo->data_inizio !== null && $dopo->data_fine !== null && $dopo->data_inizio->year === $dopo->data_fine->year
            ? 'del ' . $dopo->data_inizio->year : 'dell\'esercizio «' . $dopo->nome . '»';
    }

    /**
     * Le voci caricate prendono, in memoria, l'importo dell'esercizio: per le pagine e i calcoli che leggono `$voce->importo` da molte parti (il piano dei
     * conti, la distinta, il piano rate). Scende nei sottoconti caricati, a ogni livello. L'importo resta «non cambiato» per il modello: un `save()` dopo
     * non lo scrive in `conti`.
     *
     * @param  iterable<Conto>  $voci
     */
    public static function sovrapponi(iterable $voci, Esercizio|int|null $esercizio): void
    {
        $tutte = [];
        $raccogli = function (iterable $elenco) use (&$raccogli, &$tutte) {
            foreach ($elenco as $voce) {
                if (! $voce instanceof Conto) {
                    continue;
                }
                $tutte[] = $voce;
                if ($voce->relationLoaded('sottoconti')) {
                    $raccogli($voce->sottoconti);
                }
            }
        };
        $raccogli($voci);
        if ($tutte === []) {
            return;
        }
        $foto = self::fotografia($esercizio, array_values(array_unique(array_map(fn (Conto $v) => (int) $v->id, $tutte))));
        if ($foto === []) {
            return;
        }
        foreach ($tutte as $voce) {
            if (array_key_exists((int) $voce->id, $foto)) {
                $voce->setAttribute('importo', $foto[(int) $voce->id]);
                $voce->syncOriginalAttribute('importo');
            }
        }
    }

    /** Le voci del piano rate (le righe e i sottoconti a ogni livello) con l'importo dell'esercizio del piano. */
    public static function sulPiano(PianoRate $piano): void
    {
        if ($piano->esercizio_id === null || ! self::haLaFotografia((int) $piano->esercizio_id)) {
            return;
        }
        $piano->loadMissing('capitoli.sottoconti.sottoconti');
        self::sovrapponi($piano->capitoli, (int) $piano->esercizio_id);
    }

    /**
     * La fotografia all'apertura (decisione 1122 (1)): gli importi di tutte le voci (entrate, capitoli, voci tecniche, zeri compresi) delle gestioni
     * agganciate sia all'esercizio che termina sia al nuovo. Una voce già fotografata non si riscrive: la fotografia è quella del primo clic, e la rata
     * integrativa può averla alzata dopo. Il clic dell'apertura che la chiama è del wizard (tappa 3); qui la chiamano le prove. Ritorna le righe scritte.
     */
    public static function fotografa(Esercizio $uscente, Esercizio $nuovo): int
    {
        $gestioni = DB::table('esercizio_gestione as u')
            ->join('esercizio_gestione as n', 'n.gestione_id', '=', 'u.gestione_id')
            ->where('u.esercizio_id', $uscente->id)->where('n.esercizio_id', $nuovo->id)
            ->distinct()->pluck('u.gestione_id')->all();
        if ($gestioni === []) {
            return 0;
        }
        $adesso = now();
        $righe = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->whereIn('pc.gestione_id', $gestioni)
            ->orderBy('conti.id')->get(['conti.id', 'conti.importo'])
            ->map(fn ($v) => ['esercizio_id' => (int) $uscente->id, 'conto_id' => (int) $v->id, 'importo' => (int) $v->importo, 'created_at' => $adesso, 'updated_at' => $adesso])
            ->all();

        return $righe === [] ? 0 : DB::table('fotografie_del_preventivo')->insertOrIgnore($righe);
    }

    /**
     * La copia ferma del preventivo di un esercizio che nasce senza essere in corso (importazione; «Nuovo esercizio» fino alla decisione 1216; N1 della tappa 4a):
     * una riga per ogni voce delle gestioni agganciate, con l'importo di oggi che l'esercizio in corso legge (o, senza un in corso, `conti.importo`, che è
     * quello che il programma leggeva già). Il preventivo vero dell'anno passato non lo conosciamo: la copia gli dà il residuo che aveva, una fattura
     * tardiva con la rata integrativa scrive qui e non sul preventivo dell'in corso (decisione 1122), e se l'in corso cambia l'anno passato resta fermo.
     * Le voci nate dopo restano a € 0,00 (`aZeroNegliEserciziFotografati`). Le righe portano `created_at` uguale a quello dell'esercizio, e così l'anno si
     * riconosce come nato con la copia (`eUnaCopiaDellaNascita`). Ritorna le righe scritte.
     */
    public static function fotografaOggi(Esercizio $esercizio): int
    {
        $gestioni = DB::table('esercizio_gestione')->where('esercizio_id', $esercizio->id)->pluck('gestione_id')->all();
        if ($gestioni === []) {
            return 0;
        }
        $inCorso = Esercizio::apertoPiuRecente((int) $esercizio->condominio_id);
        $inCorso = $inCorso !== null && (int) $inCorso->id !== (int) $esercizio->id ? $inCorso : null;
        $quando = $esercizio->created_at ?? now();
        $righe = DB::table('conti')->join('piani_conti as pc', 'pc.id', '=', 'conti.piano_conto_id')->whereIn('pc.gestione_id', $gestioni)
            ->orderBy('conti.id')->get(['conti.id', 'conti.importo'])
            ->map(fn ($v) => ['esercizio_id' => (int) $esercizio->id, 'conto_id' => (int) $v->id,
                'importo' => $inCorso === null ? (int) $v->importo : self::nellEsercizio((int) $v->id, $inCorso), 'created_at' => $quando, 'updated_at' => $quando])
            ->all();

        // Il nome della tabella per intero, come in fotografa(): la guardia del registro legge dal testo su quale tabella si scrive in blocco.
        return $righe === [] ? 0 : DB::table('fotografie_del_preventivo')->insertOrIgnore($righe);
    }

    /**
     * L'anno è nato con la copia di `fotografaOggi`: il `created_at` più vecchio delle righe della sua fotografia è quello dell'esercizio, scritto apposta.
     * Nessuna strada cambia `created_at`: la rata integrativa, il suo storno, l'aggancio di una gestione e le voci nate dopo scrivono righe più tarde. La
     * fotografia del clic dell'apertura ha l'ora del clic, dopo la nascita dell'anno.
     */
    public static function eUnaCopiaDellaNascita(Esercizio $esercizio): bool
    {
        $primo = DB::table(self::TABELLA)->where('esercizio_id', $esercizio->id)->min('created_at');

        return $primo !== null && $esercizio->created_at !== null && \Illuminate\Support\Carbon::parse($primo, 'UTC')->equalTo($esercizio->created_at);
    }

    /**
     * La rata integrativa e il suo storno, per una fattura dell'esercizio fotografato (decisione 1122 (1)): l'importo della voce in quell'esercizio cambia
     * nella fotografia, e `conti.importo` (il preventivo dell'esercizio dopo) resta com'è. False se l'esercizio non ha la fotografia della voce: allora
     * chi chiama scrive `conti.importo`, come prima.
     */
    public static function scriviNellaFotografia(int $esercizioId, int $voceId, int $importo): bool
    {
        // Il nome della tabella per intero: la guardia del registro legge dal testo su quale tabella scrive un aggiornamento in blocco.
        return DB::table('fotografie_del_preventivo')->where('esercizio_id', $esercizioId)->where('conto_id', $voceId)
            ->update(['importo' => $importo, 'updated_at' => now()]) > 0;
    }

    /**
     * I piani che il blocco della voce conta quando cambia l'importo (decisione 1122 (1)): quelli dell'esercizio in corso. Un piano di un esercizio che
     * non è più in corso e ha la fotografia legge da lì il suo preventivo, e l'importo nuovo non lo tocca. Un piano senza esercizio, o di un esercizio
     * senza fotografia (i dati di prima della 1.13.0-beta.2), conta ancora: per lui l'importo nuovo cambierebbe ciò che legge.
     *
     * @param  list<int>  $pianiIds
     * @return list<int> i piani che non contano
     */
    public static function pianiFuoriDalBlocco(array $pianiIds): array
    {
        if ($pianiIds === []) {
            return [];
        }

        return DB::table('piani_rate')->join('esercizi', 'esercizi.id', '=', 'piani_rate.esercizio_id')
            ->whereIn('piani_rate.id', $pianiIds)
            ->where('esercizi.stato', '!=', Esercizio::IN_CORSO)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from(self::TABELLA)->whereColumn(self::TABELLA . '.esercizio_id', 'piani_rate.esercizio_id'))
            ->pluck('piani_rate.id')->map(fn ($id) => (int) $id)->all();
    }
}
