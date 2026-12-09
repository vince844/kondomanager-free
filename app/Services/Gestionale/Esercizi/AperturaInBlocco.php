<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\AperturaRifiutataException;
use App\Helpers\DateHelper;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * «Apri gli esercizi» (1.13.0-beta.2; tappa 4b, decisioni 1109 e 1173; Coda 990, decisione 1195): la fila dei condomini con l'esercizio in corso già
 * finito, da aprire uno alla volta, ognuno con il suo wizard.
 *
 * Fino alla Coda 990 la pagina apriva più condomini con un clic solo. Ora non apre niente: ogni riga porta al wizard del condominio
 * (`AperturaDellEsercizio::pagina` e `::apri`, con i suoi cinque passi), con il ritorno a questa pagina; tornati dal wizard, la pagina dice chi è aperto
 * oggi e il prossimo della fila.
 *
 * - **Chi si vede** (`condominiVisibili`): un punto solo, con il permesso della rotta `esercizi.apertura` (il gruppo del pannello, `routes/admin.php`);
 *   la pagina, il conto del pulsante e il posto nella fila lo usano tutti.
 * - **Il conto del pulsante** (`quanti`): una query sola sugli esercizi in corso, non una per condominio.
 * - **La fila** (`fila`): i condomini da aprire e quelli aperti oggi, per nome; «aperto oggi» vuol dire un riepilogo dell'apertura (1154) scritto oggi
 *   per l'esercizio in corso. Il wizard la legge per dire gli aperti oggi e il prossimo (`posto`); la pagina aggiunge per ogni riga da aprire quanti controlli
 *   del passo 1 sono da guardare (`elenco`).
 */
final class AperturaInBlocco
{
    /** L'indirizzo di questa pagina: il `ritorno` che il wizard accetta (`AperturaEsercizioController::ritorno`). */
    public const PAGINA_ROTTA = 'admin.esercizi.apertura-in-blocco';

    public const DA_APRIRE = 'da_aprire';

    public const APERTO_OGGI = 'aperto_oggi';

    // --- Chi vede che cosa -----------------------------------------------------------------------------------------------------

    /**
     * Se l'utente entra dove si apre l'esercizio: lo stesso predicato del gruppo `admin` di `routes/admin.php`
     * (`role_or_permission:amministratore|collaboratore|Accesso pannello amministratore`), a cui appartiene `esercizi.apertura`.
     */
    public static function puoAprire(?User $utente): bool
    {
        return $utente !== null && ($utente->hasAnyRole(['amministratore', 'collaboratore']) || $utente->hasAnyPermission(['Accesso pannello amministratore']));
    }

    /** I condomini su cui l'utente può aprire l'esercizio: tutti quelli dello studio con il permesso del pannello, nessuno senza. */
    public static function condominiVisibili(?User $utente): Builder
    {
        return self::puoAprire($utente) ? Condominio::query() : Condominio::query()->whereRaw('1 = 0');
    }

    public static function visibile(?User $utente, Condominio $condominio): bool
    {
        return self::condominiVisibili($utente)->whereKey($condominio->id)->exists();
    }

    // --- Chi ha l'esercizio finito ---------------------------------------------------------------------------------------------

    /**
     * Per ogni condominio visibile con un esercizio in corso, quello più recente (come `Esercizio::apertoPiuRecente`): una query sola. In `$doppi` i
     * condomini con più d'un esercizio in corso, che il wizard rifiuta (`AperturaDellEsercizio::uscente`): restano in fila con la sua frase, ma non sono
     * mai «il prossimo».
     *
     * @param  array<int, true>|null  $doppi
     * @return array<int, Esercizio> per `condominio_id`
     */
    private static function inCorsoPerCondominio(?User $utente, ?array &$doppi = null): array
    {
        $esercizi = Esercizio::query()->where('stato', Esercizio::IN_CORSO)
            ->whereIn('condominio_id', self::condominiVisibili($utente)->select('id'))
            ->orderBy('condominio_id')->orderByDesc('data_inizio')->orderByDesc('id')->get();
        $per = [];
        $doppi = [];
        foreach ($esercizi as $e) {
            if (isset($per[(int) $e->condominio_id])) {
                $doppi[(int) $e->condominio_id] = true;
            }
            $per[(int) $e->condominio_id] ??= $e;
        }

        return $per;
    }

    /** L'esercizio in corso è già finito: il giorno dopo la sua fine è arrivato (`AperturaDellEsercizio::pulsante`, `attiva`). */
    private static function finito(Esercizio $e, string $oggi): bool
    {
        return $e->data_fine !== null && $e->data_fine->toDateString() < $oggi;
    }

    /** I condomini visibili con l'esercizio in corso già finito, e quanti hanno l'in corso non ancora finito. @return array{finiti: array<int, Esercizio>, non_finiti: int} */
    private static function chiHaFinito(?User $utente): array
    {
        $oggi = DateHelper::oggiUtente();
        $finiti = [];
        $non = 0;
        foreach (self::inCorsoPerCondominio($utente) as $id => $e) {
            if ($e->data_fine === null) {
                continue;
            }
            self::finito($e, $oggi) ? $finiti[$id] = $e : $non++;
        }

        return ['finiti' => $finiti, 'non_finiti' => $non];
    }

    /** Il numero del pulsante «Apri gli esercizi» nell'elenco dei condomini: quanti hanno l'esercizio in corso già finito. */
    public static function quanti(?User $utente): int
    {
        return count(self::chiHaFinito($utente)['finiti']);
    }

    // --- La fila -------------------------------------------------------------------------------------------------------------

    /**
     * Gli esercizi in corso dei condomini visibili aperti oggi dal wizard: quelli con un riepilogo dell'apertura (1154) scritto oggi, nel giorno
     * dell'amministratore. Un condominio aperto oggi con l'esercizio nuovo già finito (un anno di prima aperto in ritardo) resta fra i da aprire.
     *
     * @param  array<int, Esercizio>  $inCorso  per `condominio_id`
     * @return array<int, Esercizio> per `condominio_id`
     */
    private static function apertiOggi(array $inCorso): array
    {
        $inizio = \Carbon\Carbon::parse(DateHelper::oggiUtente(), (string) config('app.user_timezone', 'Europe/Rome'))->startOfDay()
            ->setTimezone((string) config('app.timezone'));
        $ids = array_map(fn (Esercizio $e) => (int) $e->id, $inCorso);
        $conRiepilogo = $ids === [] ? [] : Documento::query()->where('documentable_type', Esercizio::class)->whereIn('documentable_id', $ids)
            ->where('path', 'like', '%/' . RiepilogoDellApertura::CARTELLA . '/%')->where('created_at', '>=', $inizio)
            ->pluck('documentable_id')->map(fn ($id) => (int) $id)->all();

        return array_filter($inCorso, fn (Esercizio $e) => in_array((int) $e->id, $conRiepilogo, true));
    }

    /**
     * La fila, per nome: i condomini con l'esercizio in corso già finito («da aprire») e quelli aperti oggi dal wizard, con l'esercizio terminato oggi e
     * quello in corso; e quanti hanno l'in corso non ancora finito, tolti gli aperti oggi.
     *
     * Un condominio aperto oggi di cui non si trova più l'esercizio terminato (eliminato dopo il clic) non ha la riga, e si conta fra i non finiti. In
     * `doppi` i condomini con più d'un esercizio in corso.
     *
     * @return array{righe: list<array{condominio: Condominio, stato: string, uscente: Esercizio, nuovo: ?Esercizio}>, non_finiti: int, doppi: array<int, true>}
     */
    public static function fila(?User $utente): array
    {
        $oggi = DateHelper::oggiUtente();
        $inCorso = self::inCorsoPerCondominio($utente, $doppi);
        $finiti = array_filter($inCorso, fn (Esercizio $e) => $e->data_fine !== null && self::finito($e, $oggi));
        $aperti = self::apertiOggi(array_diff_key($inCorso, $finiti));
        $nonFiniti = count(array_filter(array_diff_key($inCorso, $finiti, $aperti), fn (Esercizio $e) => $e->data_fine !== null));
        $righe = [];
        foreach (Condominio::query()->whereIn('id', array_keys($finiti + $aperti))->orderBy('nome')->orderBy('id')->get() as $condominio) {
            $id = (int) $condominio->id;
            if (isset($finiti[$id])) {
                $righe[] = ['condominio' => $condominio, 'stato' => self::DA_APRIRE, 'uscente' => $finiti[$id], 'nuovo' => null];

                continue;
            }
            $nuovo = $aperti[$id];
            // Il terminato di oggi: l'esercizio del condominio finito prima dell'inizio del nuovo, il più vicino.
            $uscente = Esercizio::query()->where('condominio_id', $id)->where('data_fine', '<', $nuovo->data_inizio->toDateString())
                ->orderByDesc('data_fine')->orderByDesc('id')->first();
            if ($uscente !== null) {
                $righe[] = ['condominio' => $condominio, 'stato' => self::APERTO_OGGI, 'uscente' => $uscente, 'nuovo' => $nuovo];
            } else {
                $nonFiniti++;
            }
        }

        return ['righe' => $righe, 'non_finiti' => $nonFiniti, 'doppi' => $doppi];
    }

    /**
     * La fila vista dal wizard aperto da qui: «aperti oggi: 1 di 6», con le parole della fila (decisione 1200: «2 di 6» si leggeva come la posizione nella
     * pagina), e il prossimo, il primo da
     * aprire nell'ordine della pagina tolto lui e chi ha più d'un esercizio in corso: quello che la barra in fondo dice tornando dal clic. `oggi`, nel giorno
     * dell'amministratore, serve al wizard per dire che un anno di prima aperto in ritardo, già finito, lascia il condominio in fila. Null se il condominio
     * non è da aprire nella fila.
     *
     * @return array{aperti: int, totale: int, prossimo: ?string, oggi: string}|null
     */
    public static function posto(?User $utente, Condominio $condominio): ?array
    {
        ['righe' => $righe, 'doppi' => $doppi] = self::fila($utente);
        $daAprire = array_values(array_filter($righe, fn (array $r) => $r['stato'] === self::DA_APRIRE));
        $qui = array_filter($daAprire, fn (array $r) => (int) $r['condominio']->id === (int) $condominio->id);
        if ($qui === []) {
            return null;
        }
        $altri = array_values(array_filter($daAprire, fn (array $r) => (int) $r['condominio']->id !== (int) $condominio->id && ! isset($doppi[(int) $r['condominio']->id])));

        return ['aperti' => count($righe) - count($daAprire), 'totale' => count($righe), 'prossimo' => $altri === [] ? null : (string) $altri[0]['condominio']->nome,
            'oggi' => DateHelper::oggiUtente()];
    }

    // --- La pagina -------------------------------------------------------------------------------------------------------------

    /**
     * Le righe della pagina, per nome, e quanti condomini hanno l'in corso non ancora finito.
     *
     * @return array{righe: list<array<string, mixed>>, non_finiti: int}
     */
    public static function elenco(?User $utente): array
    {
        ['righe' => $fila, 'non_finiti' => $non] = self::fila($utente);

        return ['righe' => array_map(fn (array $r) => self::riga($r['condominio'], $r['stato'], $r['uscente'], $r['nuovo']), $fila), 'non_finiti' => $non];
    }

    /**
     * La riga di un condominio: l'esercizio da chiudere e il giorno della fine, lo stato e il wizard con il ritorno a questa pagina. Da aprire: quanti
     * controlli del passo 1 sono da guardare (tutti quelli ambra del wizard; nessuno ferma l'apertura), o la frase del wizard se oggi non si apre; `apribile`
     * è falso con la frase, e la riga non è mai il prossimo. Aperto oggi: il nuovo esercizio, il riepilogo e «Crea il piano rate».
     *
     * @return array<string, mixed>
     */
    private static function riga(Condominio $condominio, string $stato, Esercizio $uscente, ?Esercizio $nuovo): array
    {
        $base = [
            'condominio_id' => (int) $condominio->id,
            'nome' => (string) $condominio->nome,
            'stato' => $stato,
            'uscente' => ['id' => (int) $uscente->id, 'nome' => (string) $uscente->nome, 'data_inizio' => $uscente->data_inizio->toDateString(),
                'data_fine' => $uscente->data_fine->toDateString()],
            'da_guardare' => null, 'avviso' => null, 'apribile' => false, 'wizard' => null, 'nuovo' => null, 'riepilogo' => null, 'piano_rate' => null,
        ];
        if ($stato === self::APERTO_OGGI) {
            return array_merge($base, [
                'nuovo' => ['nome' => (string) $nuovo->nome, 'anni' => AperturaDellEsercizio::etichettaDelPeriodo($nuovo->data_inizio->toDateString(), $nuovo->data_fine->toDateString())],
                'riepilogo' => RiepilogoDellApertura::indirizzo($condominio, $nuovo),
                'piano_rate' => AperturaDellEsercizio::indirizzoDelPianoRate($condominio, $nuovo),
            ]);
        }
        // Il wizard con il ritorno a questa pagina: finita l'apertura, si torna qui.
        $base['wizard'] = route('admin.gestionale.esercizi.apertura', ['condominio' => $condominio->id, 'ritorno' => route(self::PAGINA_ROTTA, [], false)], false);
        try {
            $controlli = AperturaDellEsercizio::pagina($condominio)['controlli'];
        } catch (AperturaRifiutataException $e) {
            // Più d'un esercizio in corso: la frase del wizard, che con «Apri col wizard» porta agli esercizi del condominio e la ripete. Non è il prossimo.
            return array_merge($base, ['avviso' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // Un dato rotto in un condominio non porta a 500 la pagina di tutti gli altri. Il wizard legge gli stessi controlli: senza il pulsante.
            Log::error('Apri gli esercizi: controlli non letti', ['condominio_id' => $condominio->id, 'message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return array_merge($base, ['wizard' => null, 'avviso' => 'Non riesco a leggere i controlli di questo condominio: l\'errore è scritto nel registro dell\'applicazione']);
        }

        return array_merge($base, ['apribile' => true, 'da_guardare' => count(array_filter($controlli, fn (array $c) => $c['livello'] === 'da_guardare'))]);
    }
}
