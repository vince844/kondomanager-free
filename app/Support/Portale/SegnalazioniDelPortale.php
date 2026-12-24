<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Permission;
use App\Helpers\DateHelper;
use App\Models\Assemblee\Delibera;
use App\Models\Assemblee\OggettoDelPunto;
use App\Models\Commento;
use App\Models\Documento;
use App\Models\Segnalazione;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use App\Support\Allegati\RegoleAllegati;
use App\Support\Commenti\RegoleCommenti;
use App\Support\LimiteCaricamento;
use App\Support\Segnalazioni\AssegnazioneSegnalazioni;
use App\Support\Segnalazioni\ContatoriElencoSegnalazioni;
use App\Support\Segnalazioni\SegnalazioneBloccata;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Le segnalazioni del portale (1.13.0-beta.5, tappa 12; decisioni 700, 703, 1486–1489, 1496): le prop di `portale/segnalazioni/Elenco` e di
 * `portale/segnalazioni/Segnalazione`, nella forma del contratto di F (`PaginaSegnalazioni`, `PaginaSegnalazione` di `types/portale.ts`).
 *
 * **Chi vede che cosa** lo dice solo `Segnalazione::scopeVisibiliNelPortale()`, per chiunque guardi, anche chi ha il pannello: la privata di un
 * vicino non entra mai, né nelle righe né nei numeri; la scheda la apre la policy, con la stessa regola. Le righe sono del palazzo scelto della
 * tappa 11 ({@see TelaioDelPortale::scelto()}), più le «orfane»: quelle che la persona vede in un palazzo che non è più suo.
 *
 * - **«Le tue»** (scelta B7): quelle che la persona ha fatto e quelle indirizzate alla sua anagrafica; **«Del condominio»** le altre che vede.
 * - **«Com'è andata»**: «Segnalata» (il giorno in cui è nata), «Presa in carico» e «Chiusa» dalle colonne di M4 (decisione 1488), «Portata in
 *   assemblea» e «Deliberata» dai punti che ne parlano. «Deliberata» senza nota e niente «Lavori ordinati» fino alla Coda 739 (decisione 1496); la
 *   data dell'intervento aspetta la Coda 639 (decisione 1486); l'assemblea ha l'indirizzo della sua pagina solo per chi la vede (tappa 15).
 * - **Bloccata** (Coda 1122, decisione 1489): a chi non ha il pannello i commenti arrivano «chiusi» e senza modulo, e mancano «Aggiungi foto»,
 *   «Modifica» ed «Elimina» anche sui propri commenti; il server rifiuta comunque le richieste scritte a mano (`SegnalazioneBloccata`).
 * - **Chi commenta**: un commento dello studio è «Lo studio», mai il nome di chi ci lavora; di un condòmino il nome, senza la scala (1487).
 */
final class SegnalazioniDelPortale
{
    /** «Dove» (M1, decisione 700 (2)): le parti del palazzo, in quest'ordine; le parole sono quelle di `portale.segnalazioni.dove`. */
    public const DOVE = [
        'ingresso' => 'Ingresso',
        'scale' => 'Scale',
        'ascensore' => 'Ascensore',
        'cortile' => 'Cortile',
        'tetto_facciata' => 'Tetto e facciata',
        'box_cantine' => 'Box e cantine',
        'casa_mia' => 'Casa mia',
        'altro' => 'Altro',
    ];

    public const SCHEDE = ['tue', 'palazzo'];

    /**
     * Le caselle dell'elenco (tappa 14): «Aperte» qui sono solo le aperte, «In lavorazione» le prese in carico, «Risolte» le chiuse. La Casa e
     * {@see conLoStato()} contano ancora come «aperte» anche quelle in lavorazione.
     */
    public const STATI = ['tutte', 'aperte', 'in_lavorazione', 'risolte'];

    public const ORDINI = ['recenti', 'vecchie'];

    /** Lo stato di oggi (`in lavorazione`, con lo spazio) come lo scrive il contratto. */
    private const STATO = ['aperta' => 'aperta', 'in lavorazione' => 'in_lavorazione', 'chiusa' => 'chiusa'];

    private const PRIORITA = ['bassa', 'media', 'alta', 'urgente'];

    /**
     * Le prop dell'elenco (`PaginaSegnalazioni`), senza `palazzi` e `scelto`, che dà il telaio.
     *
     * @return array<string, mixed>
     */
    public static function elenco(Request $request, bool $apriLaNuova = false): array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        $palazzo = TelaioDelPortale::palazzoScelto($request);
        $filtri = [
            'scheda' => in_array($request->query('scheda'), self::SCHEDE, true) ? (string) $request->query('scheda') : 'tue',
            'stato' => in_array($request->query('stato'), self::STATI, true) ? (string) $request->query('stato') : 'tutte',
            'cerca' => self::cerca($request),
            'ordine' => in_array($request->query('ordine'), self::ORDINI, true) ? (string) $request->query('ordine') : 'recenti',
        ];

        $base = fn () => self::visibili($user, $scelto, $filtri['cerca']);
        $dellaScheda = fn (string $scheda) => $scheda === 'tue' ? self::tue($base(), $user) : self::delPalazzo($base(), $user);

        $righe = self::nellaCasella($dellaScheda($filtri['scheda']), $filtri['stato'])
            ->with(['createdBy.anagrafica'])
            ->get();
        $nuova = self::nuova($request, $scelto, $palazzo);
        // «Più recenti» è il giorno della segnalazione (scelta 6 della tappa 14), non l'ultimo aggiornamento: lo stesso ordine delle righe, e della Casa.
        $inOrdine = collect(self::righe($user, $righe))
            ->sort(fn (array $a, array $b) => $filtri['ordine'] === 'vecchie'
                ? [$a['giorno'], $a['id']] <=> [$b['giorno'], $b['id']]
                : [$b['giorno'], $b['id']] <=> [$a['giorno'], $a['id']])
            ->values()->all();

        return [
            'palazzo' => $palazzo !== null ? (string) $palazzo['nome'] : null,
            'filtri' => $filtri,
            'numeri' => [
                'tue' => self::tue($base(), $user)->count(),
                'palazzo' => self::delPalazzo($base(), $user)->count(),
                // Le caselle, della linguetta scelta e con la ricerca.
                'tutte' => $dellaScheda($filtri['scheda'])->count(),
                'aperte' => self::nellaCasella($dellaScheda($filtri['scheda']), 'aperte')->count(),
                'in_lavorazione' => self::nellaCasella($dellaScheda($filtri['scheda']), 'in_lavorazione')->count(),
                'risolte' => self::nellaCasella($dellaScheda($filtri['scheda']), 'risolte')->count(),
            ],
            'segnalazioni' => $inOrdine,
            'nuova' => $nuova,
            'apri_la_nuova' => $apriLaNuova && $nuova !== null,
            // «Chiedi una correzione» del profilo è una richiesta allo studio, non una segnalazione (decisione 1480).
            'gia_scritta' => null,
            'oggi' => DateHelper::oggiUtente(),
            'conteggi' => TelaioDelPortale::conteggi(),
        ];
    }

    /**
     * Le segnalazioni che la persona vede nel portale, del palazzo dato; con la ricerca nel titolo e nel testo. Senza palazzo nessuna.
     *
     * @return Builder<Segnalazione>
     */
    public static function visibili(User $user, ?int $palazzo, string $cerca = ''): Builder
    {
        $suoi = self::palazziDellaPersona($user);

        return Segnalazione::query()
            ->visibiliNelPortale($user)
            ->where(function (Builder $q) use ($palazzo, $suoi) {
                if ($palazzo !== null) {
                    $q->where('condominio_id', $palazzo);
                }
                // Le orfane: quelle che la persona vede in un palazzo che non è più suo (la privata resta del suo autore, Coda 304; quella
                // indirizzata a lei). Il selettore non ha quel palazzo: stanno fra «Le tue» di ogni palazzo, come la platea dei loro avvisi (Coda 302).
                $q->orWhereNull('condominio_id');
                if ($suoi !== []) {
                    $q->orWhereNotIn('condominio_id', $suoi);
                } else {
                    $q->orWhereNotNull('condominio_id');
                }
            })
            ->when($cerca !== '', function (Builder $q) use ($cerca) {
                $simile = '%' . addcslashes($cerca, '%_\\') . '%';
                $q->where(fn (Builder $w) => $w->where('subject', 'like', $simile)->orWhere('description', 'like', $simile));
            });
    }

    /** «Le tue»: fatte dalla persona, o indirizzate alla sua anagrafica (B7). @param Builder<Segnalazione> $query */
    public static function tue(Builder $query, User $user): Builder
    {
        $anagrafica = $user->anagrafica?->id;

        return $query->where(function (Builder $q) use ($user, $anagrafica) {
            $q->where('created_by', $user->id);
            if ($anagrafica !== null) {
                $q->orWhereHas('anagrafiche', fn (Builder $a) => $a->where('anagrafiche.id', $anagrafica));
            }
        });
    }

    /** «Del condominio»: tutte le altre che la persona vede. @param Builder<Segnalazione> $query */
    public static function delPalazzo(Builder $query, User $user): Builder
    {
        $anagrafica = $user->anagrafica?->id;

        return $query->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))
            ->when($anagrafica !== null, fn (Builder $q) => $q->whereDoesntHave('anagrafiche', fn (Builder $a) => $a->where('anagrafiche.id', $anagrafica)));
    }

    /** Il filtro dello stato: «Aperte» sono le aperte e quelle in lavorazione. @param Builder<Segnalazione> $query */
    public static function conLoStato(Builder $query, string $stato): Builder
    {
        return match ($stato) {
            'aperte' => $query->whereIn('stato', ['aperta', 'in lavorazione']),
            'risolte' => $query->where('stato', 'chiusa'),
            default => $query,
        };
    }

    /** La casella dell'elenco: «Aperte» solo le aperte, «In lavorazione», «Risolte» le chiuse, «Tutte». @param Builder<Segnalazione> $query */
    public static function nellaCasella(Builder $query, string $casella): Builder
    {
        return match ($casella) {
            'aperte' => $query->where('stato', 'aperta'),
            'in_lavorazione' => $query->where('stato', 'in lavorazione'),
            'risolte' => $query->where('stato', 'chiusa'),
            default => $query,
        };
    }

    /**
     * Le righe dell'elenco (`SegnalazioneNellElenco`), dalla più recente: il giorno della segnalazione, come «Più recenti» dell'elenco (scelta 6
     * della tappa 14). La Casa le prende in quest'ordine (B13): prima le metteva in fila per l'ultimo aggiornamento, e una segnalazione vecchia
     * portata in assemblea saliva sopra una più nuova (tappa 16).
     *
     * @param  Collection<int, Segnalazione>  $segnalazioni
     * @return list<array<string, mixed>>
     */
    public static function righe(User $user, Collection $segnalazioni): array
    {
        if ($segnalazioni->isEmpty()) {
            return [];
        }
        $contatori = ContatoriElencoSegnalazioni::per($user, $segnalazioni, 'user');
        $strade = self::strade($user, $segnalazioni);

        return $segnalazioni->map(function (Segnalazione $s) use ($user, $contatori, $strade) {
            $tua = self::eTua($s, $user);
            $strada = $strade[(int) $s->id];

            return [
                'id' => (int) $s->id,
                'titolo' => (string) $s->subject,
                'incipit' => TestoDelPortale::incipit($s->description),
                'mittente' => $tua ? self::nomeDi($user) : self::autore($s),
                'stato' => self::STATO[$s->stato] ?? 'aperta',
                'non_uscita' => NonAncoraUscito::stato($s),
                'priorita' => self::priorita($s->priority),
                'giorno' => self::giornoDi($s),
                'aggiornata' => $strada['aggiornata'],
                'dove' => isset(self::DOVE[(string) $s->dove]) ? (string) $s->dove : null,
                'dove_altro' => \App\Support\Segnalazioni\DoveDellaSegnalazione::testoAltro($s->dove, $s->dove_altro),
                'foto' => (int) ($contatori[$s->id]['allegati'] ?? 0),
                'commenti' => (int) ($contatori[$s->id]['commenti'] ?? 0),
                'autore' => $tua ? null : self::autore($s),
                'ultima_tappa' => $strada['tappe'][count($strada['tappe']) - 1],
                'passi' => self::passi($strada['tappe']),
                'intervento' => null,
                'href' => route('user.segnalazioni.show', $s->id),
            ];
        })->sort(fn (array $a, array $b) => [$b['giorno'], $b['id']] <=> [$a['giorno'], $a['id']])->values()->all();
    }

    /**
     * Le prop della scheda (`PaginaSegnalazione`).
     *
     * @return array<string, mixed>
     */
    public static function scheda(Request $request, Segnalazione $segnalazione): array
    {
        $user = $request->user();
        $relazioni = ['createdBy.anagrafica', 'condominio', 'commenti.autore.anagrafica', ...RegoleCommenti::inAttesaInScheda($user, $segnalazione, 'user')];
        if (self::mostraChiLaSegue()) {
            $relazioni[] = 'assignedTo';
        }
        $s = Segnalazione::with($relazioni)->findOrFail($segnalazione->id);
        $tua = self::eTua($s, $user);
        $strada = self::strade($user, collect([$s]))[(int) $s->id];
        $ferma = SegnalazioneBloccata::ferma($user, $s);

        return [
            'segnalazione' => [
                'id' => (int) $s->id,
                'titolo' => (string) $s->subject,
                'stato' => self::STATO[$s->stato] ?? 'aperta',
                'non_uscita' => NonAncoraUscito::stato($s),
                'priorita' => self::priorita($s->priority),
                'giorno' => self::giornoDi($s),
                'tua' => $tua,
                'autore' => $tua ? null : self::autore($s),
                'dove' => isset(self::DOVE[(string) $s->dove]) ? (string) $s->dove : null,
                'dove_altro' => \App\Support\Segnalazioni\DoveDellaSegnalazione::testoAltro($s->dove, $s->dove_altro),
                'chi_la_vede' => self::chiLaVede($s),
                'descrizione' => TestoDelPortale::inParagrafi($s->description),
                'foto' => self::foto($user, $s),
                'aggiungi_foto' => $ferma ? null : self::aggiungiFoto($user, $s),
                'commenti' => self::commenti($user, $s, $ferma),
                'seguita_da' => self::seguitaDa($s),
                'prossimo' => $strada['prossimo'],
                'tappe' => $strada['tappe'],
                'modifica_href' => ! $ferma && Gate::forUser($user)->allows('update', $s) ? route('user.segnalazioni.edit', $s->id) : null,
            ],
            'palazzo' => (string) ($s->condominio?->nome ?? ''),
            // Il palazzo della segnalazione solo se è della persona: di un'orfana (Luigi ha venduto in Via dei Pini) il telaio risponderebbe
            // 404, e senza `condominio` l'elenco è quello del palazzo scelto, dove l'orfana sta fra «Le tue» (D2 dello scettico della tappa 12).
            'elenco_href' => route('user.segnalazioni.index', array_filter([
                'condominio' => in_array((int) $s->condominio_id, array_column(TelaioDelPortale::palazzi($request), 'id'), true) ? (int) $s->condominio_id : null,
                'scheda' => self::eDelleTue($s, $user) ? null : 'palazzo',
            ])),
            'oggi' => DateHelper::oggiUtente(),
            'conteggi' => TelaioDelPortale::conteggi(),
        ];
    }

    /**
     * Ciò che serve a «Nuova segnalazione» per il palazzo scelto; `null` senza il permesso o senza palazzo.
     *
     * @param  array<string, mixed>|null  $palazzo
     * @return array{manda_url: string, palazzo: string, massimo_foto: int, approvazione: bool}|null
     */
    public static function nuova(Request $request, ?int $scelto, ?array $palazzo): ?array
    {
        $user = $request->user();
        if ($scelto === null || $palazzo === null || Gate::forUser($user)->denies('create', Segnalazione::class)) {
            return null;
        }

        return [
            'manda_url' => route('user.segnalazioni.store', ['condominio' => $scelto]),
            'palazzo' => (string) $palazzo['nome'],
            'massimo_foto' => RegoleAllegati::haPermesso($user, RegoleAllegati::permesso('segnalazioni', 'carica')) ? RegoleAllegati::massimoPerElemento() : 0,
            'approvazione' => ! $user->checkPermissionTo(Permission::PUBLISH_SEGNALAZIONI->value),
        ];
    }

    /** I palazzi dell'anagrafica della persona (quelli del selettore), per le «orfane». @return list<int> */
    public static function palazziDellaPersona(User $user): array
    {
        return $user->anagrafica?->condomini()->pluck('condomini.id')->map(fn ($id) => (int) $id)->values()->all() ?? [];
    }

    /** La priorità come la scrive il contratto; una vuota o sconosciuta è «media». */
    public static function priorita(?string $priorita): string
    {
        return in_array($priorita, self::PRIORITA, true) ? (string) $priorita : 'media';
    }

    /** `palazzo`: la vede tutto il palazzo; `palazzo_dopo`: dopo l'approvazione dello studio; `studio`: la privata. */
    public static function chiLaVede(Segnalazione $s): string
    {
        if ($s->is_private) {
            return 'studio';
        }

        return $s->is_published && $s->is_approved ? 'palazzo' : 'palazzo_dopo';
    }

    /** La persona l'ha fatta. */
    public static function eTua(Segnalazione $s, User $user): bool
    {
        return $s->created_by !== null && (int) $s->created_by === (int) $user->id;
    }

    /**
     * Le tappe di «Com'è andata», l'ultimo giorno in cui è cambiato qualcosa e il prossimo passo, per ogni segnalazione, con una domanda per tipo.
     *
     * @param  Collection<int, Segnalazione>  $segnalazioni
     * @return array<int, array{tappe: list<array<string, mixed>>, aggiornata: string, prossimo: array<string, mixed>|null}>
     */
    public static function strade(User $user, Collection $segnalazioni): array
    {
        $ids = $segnalazioni->pluck('id')->map(fn ($id) => (int) $id)->all();
        $tipo = (new Segnalazione)->getMorphClass();

        $allegati = Documento::query()->where('documentable_type', $tipo)->whereIn('documentable_id', $ids)
            ->get(['id', 'documentable_id', 'created_by', 'is_published', 'is_approved', 'created_at'])->groupBy('documentable_id');
        $ultimoCommento = Commento::query()->where('commentable_type', $tipo)->whereIn('commentable_id', $ids)->where('stato', 'pubblicato')
            ->selectRaw('commentable_id, MAX(created_at) as ultimo')->groupBy('commentable_id')->pluck('ultimo', 'commentable_id');
        $collegamenti = OggettoDelPunto::query()->where('oggetto_tipo', 'segnalazione')->whereIn('oggetto_id', $ids)
            ->with(['punto.assemblea', 'punto.delibere'])->get()->groupBy('oggetto_id');
        $oggi = DateHelper::oggiUtente();
        // La pagina dell'assemblea c'è solo per chi la vede (la regola unica di {@see AssembleeDelPortale::visibili()}); le altre restano senza indirizzo.
        $assembleeVisibili = AssembleeDelPortale::idVisibili($user, $collegamenti->flatten(1)->map(fn ($o) => $o->punto?->assemblea?->id)->filter()->all());

        $strade = [];
        foreach ($segnalazioni as $s) {
            $id = (int) $s->id;
            $giornoDellaSegnalazione = self::giornoDi($s);
            // I file che la persona vede (i pubblicati e approvati, e i suoi): «segnalata» conta quelli dell'autore del giorno in cui è nata.
            $visibili = ($allegati->get($id) ?? collect())->filter(fn (Documento $d) => ($d->is_published && $d->is_approved)
                || ($d->created_by !== null && (int) $d->created_by === (int) $user->id));
            $foto = $visibili->filter(fn (Documento $d) => (int) $d->created_by === (int) $s->created_by
                && TestoDelPortale::giorno($d->created_at) === $giornoDellaSegnalazione)->count();

            $tappe = [self::tappa('segnalata', $giornoDellaSegnalazione, ['foto' => $foto])];
            // Decisione 1488: i giorni sono quelli delle colonne M4. Una segnalazione presa in carico o chiusa prima della migrazione non ha il
            // giorno, e la riga di quella tappa non compare.
            $presaIl = TestoDelPortale::giorno($s->presa_in_carico_il);
            if ($presaIl !== null) {
                $tappe[] = self::tappa('presa_in_carico', $presaIl);
            }

            $prossimo = null;
            foreach (($collegamenti->get($id) ?? collect()) as $oggetto) {
                $assemblea = $oggetto->punto?->assemblea;
                if ($assemblea === null || in_array($assemblea->stato, [StatoAssemblea::IN_PREPARAZIONE, StatoAssemblea::ANNULLATA], true)) {
                    continue;
                }
                $numero = (int) $oggetto->punto->numero;
                $tappe[] = self::tappa('portata_in_assemblea', TestoDelPortale::giorno($oggetto->created_at) ?? $giornoDellaSegnalazione, ['punto' => $numero,
                    'assemblea' => in_array((int) $assemblea->id, $assembleeVisibili, true) ? [
                        'tipo' => (string) $assemblea->tipo?->value,
                        'giorno' => (string) $assemblea->data?->format('Y-m-d'),
                        'href' => route('user.assemblee.show', $assemblea->id),
                    ] : null]);
                foreach ($oggetto->punto->delibere as $delibera) {
                    /** @var Delibera $delibera */
                    if ($delibera->annullata_il !== null || $delibera->esito === null || $delibera->deliberata_il === null) {
                        continue;
                    }
                    $tappe[] = self::tappa('deliberata', $delibera->deliberata_il->format('Y-m-d'), ['punto' => $numero, 'esito' => $delibera->esito->value]);
                }
                $giornoAssemblea = $assemblea->data?->format('Y-m-d');
                if ($giornoAssemblea !== null && $giornoAssemblea >= $oggi
                    && in_array($assemblea->stato, [StatoAssemblea::CONVOCATA, StatoAssemblea::IN_CORSO], true)
                    && ($prossimo === null || $giornoAssemblea < $prossimo['giorno'])) {
                    $prossimo = ['tipo' => 'assemblea', 'giorno' => $giornoAssemblea, 'ora' => null];
                }
            }

            $chiusaIl = TestoDelPortale::giorno($s->chiusa_il);
            if ($s->stato === 'chiusa' && $chiusaIl !== null) {
                $tappe[] = self::tappa('chiusa', $chiusaIl);
            }

            // Dalla più vecchia; «segnalata» resta prima e «chiusa» ultima anche nello stesso giorno.
            $ordine = ['segnalata' => 0, 'presa_in_carico' => 1, 'portata_in_assemblea' => 2, 'deliberata' => 3, 'chiusa' => 9];
            usort($tappe, fn (array $a, array $b) => [$a['tipo'] === 'segnalata' ? 0 : 1, $a['tipo'] === 'chiusa' ? 1 : 0, $a['giorno'], $ordine[$a['tipo']]]
                <=> [$b['tipo'] === 'segnalata' ? 0 : 1, $b['tipo'] === 'chiusa' ? 1 : 0, $b['giorno'], $ordine[$b['tipo']]]);

            $giorni = array_column($tappe, 'giorno');
            if (isset($ultimoCommento[$id])) {
                $giorni[] = TestoDelPortale::giorno(\Carbon\Carbon::parse($ultimoCommento[$id], 'UTC'));
            }
            foreach ($visibili as $d) {
                $giorni[] = TestoDelPortale::giorno($d->created_at);
            }
            $giorni = array_filter($giorni, fn ($g) => $g !== null && $g <= $oggi);

            $strade[$id] = ['tappe' => $tappe, 'aggiornata' => $giorni === [] ? $giornoDellaSegnalazione : max($giorni), 'prossimo' => $prossimo];
        }

        return $strade;
    }

    /**
     * I passi del piede della scheda nell'elenco (tappa 14, decisione 1488): il giorno della presa in carico e della chiusura dalle colonne nuove,
     * `null` se non c'è (la pagina disegna il passo dallo stato, senza giorno); l'ultimo punto d'assemblea che ne ha parlato, con l'esito.
     *
     * @param  list<array<string, mixed>>  $tappe
     * @return array{presa_in_carico: ?string, chiusa: ?string, assemblea: array{punto: int, esito: ?string}|null}
     */
    private static function passi(array $tappe): array
    {
        $giornoDi = fn (string $tipo) => collect($tappe)->firstWhere('tipo', $tipo)['giorno'] ?? null;
        $assemblea = collect($tappe)->filter(fn (array $t) => in_array($t['tipo'], ['portata_in_assemblea', 'deliberata'], true))->last();

        return [
            'presa_in_carico' => $giornoDi('presa_in_carico'),
            'chiusa' => $giornoDi('chiusa'),
            'assemblea' => $assemblea !== null ? ['punto' => (int) $assemblea['punto'], 'esito' => $assemblea['esito']] : null,
        ];
    }

    /** @param array<string, mixed> $altro @return array<string, mixed> */
    private static function tappa(string $tipo, string $giorno, array $altro = []): array
    {
        return [
            'tipo' => $tipo,
            'giorno' => $giorno,
            'mese' => TestoDelPortale::meseCorto($giorno),
            'foto' => $tipo === 'segnalata' ? (int) ($altro['foto'] ?? 0) : null,
            'punto' => $altro['punto'] ?? null,
            // La pagina dell'assemblea nel portale (tappa 15): il collegamento c'è solo se la persona vede quell'assemblea.
            'assemblea' => $tipo === 'portata_in_assemblea' ? ($altro['assemblea'] ?? null) : null,
            'esito' => $altro['esito'] ?? null,
            // Decisione 1496: niente nota della delibera fino alla Coda 739.
            'nota' => null,
        ];
    }

    /**
     * Le foto e i PDF che la persona vede (`FotoDellaSegnalazione`). Per la scheda del file come nello studio (Vincenzo, 19/12, decisione 1534)
     * servono il peso e se l'ha caricato lo studio («Lo studio», come nei commenti, mai il nome di chi ci lavora). Del file di un vicino non
     * arriva il nome di chi l'ha caricato (`AllegatiVisibilitaTest`).
     *
     * @return list<array<string, mixed>>
     */
    private static function foto(User $user, Segnalazione $s): array
    {
        $file = RegoleAllegati::visibiliInScheda($user, $s);
        $delloStudio = BachecaDelPortale::autoriConIlPannello($file->pluck('created_by')->filter()->unique()->all());

        return $file
            ->map(function (Documento $a) use ($user, $s, $delloStudio) {
                $immagine = str_starts_with((string) $a->mime_type, 'image/');
                $tua = $a->created_by !== null && (int) $a->created_by === (int) $user->id;
                $studio = $a->created_by !== null && isset($delloStudio[(int) $a->created_by]);

                return [
                    'id' => (int) $a->id,
                    'nome' => (string) $a->name,
                    'tipo' => $immagine ? 'immagine' : 'pdf',
                    'anteprima_url' => $immagine ? route('user.allegati.apri', ['allegato' => $a->id]) : null,
                    'apri_url' => route('user.allegati.apri', ['allegato' => $a->id]),
                    // «Scarica» nel visore delle foto, come nello studio (1534).
                    'scarica_url' => route('user.allegati.scarica', ['allegato' => $a->id]),
                    'in_attesa' => $tua && ! ($a->is_published && $a->is_approved),
                    'tua' => $tua,
                    'caricata_il' => TestoDelPortale::giorno($a->created_at) ?? DateHelper::oggiUtente(),
                    'dallo_studio' => ! $tua && $studio,
                    'peso' => (int) ($a->file_size ?? 0),
                    'elimina_url' => $tua && RegoleAllegati::puoEliminare($user, $a, $s) ? route('user.allegati.destroy', ['allegato' => $a->id]) : null,
                ];
            })->values()->all();
    }

    /** «Aggiungi foto o documenti»: `null` senza il permesso o senza posti. @return array{carica_url: string, rimaste: int, limite: string}|null */
    private static function aggiungiFoto(User $user, Segnalazione $s): ?array
    {
        if (! RegoleAllegati::puoCaricare($user, $s)) {
            return null;
        }
        $rimaste = max(0, RegoleAllegati::massimoPerElemento() - $s->allegati()->count());

        return $rimaste === 0 ? null : [
            'carica_url' => route('user.segnalazioni.allegati.store', $s->id),
            'rimaste' => $rimaste,
            'limite' => LimiteCaricamento::etichetta(),
            // Per dire subito, senza mandarlo, che un file non va (Coda 1238): il peso in byte e le estensioni della regola di chi lo riceve.
            'limite_byte' => LimiteCaricamento::regolaMax() * 1024,
            'formati' => RegoleAllegati::FORMATI,
        ];
    }

    /**
     * I commenti (`CommentiDellaSegnalazione`): i pubblicati e i propri in attesa, dal più vecchio. `null` senza il permesso di leggerli.
     *
     * @return array<string, mixed>|null
     */
    private static function commenti(User $user, Segnalazione $s, bool $ferma): ?array
    {
        if (! RegoleCommenti::haPermesso($user, RegoleCommenti::permesso($s, 'visualizza'))) {
            return null;
        }
        $tutti = $s->commenti->concat($s->relationLoaded('commentiInAttesa') ? $s->commentiInAttesa : collect())
            ->filter(fn (Commento $c) => $c->stato === 'pubblicato' || ($c->stato === 'in_attesa' && (int) $c->user_id === (int) $user->id))
            ->unique('id')->sortBy('id')->values();
        $delloStudio = BachecaDelPortale::autoriConIlPannello($tutti->pluck('user_id')->filter()->unique()->all());

        return [
            'elenco' => $tutti->map(function (Commento $c) use ($user, $delloStudio) {
                $studio = $c->user_id !== null && isset($delloStudio[(int) $c->user_id]);
                $tuo = $c->user_id !== null && (int) $c->user_id === (int) $user->id;

                return [
                    'id' => (int) $c->id,
                    'dallo_studio' => $studio,
                    'autore' => $studio ? null : self::nomeDi($c->autore),
                    // Decisione 1487: la scala di chi commenta non si scrive.
                    'scala' => null,
                    'giorno' => TestoDelPortale::giorno($c->created_at) ?? DateHelper::oggiUtente(),
                    'testo' => (string) $c->corpo,
                    'tuo' => $tuo,
                    'in_attesa' => $tuo && $c->stato === 'in_attesa',
                    'elimina_url' => RegoleCommenti::puoEliminare($user, $c) ? route('user.commenti.destroy', $c->id) : null,
                    'modifica_url' => RegoleCommenti::puoModificare($user, $c) ? route('user.commenti.update', $c->id) : null,
                ];
            })->values()->all(),
            'manda_url' => RegoleCommenti::puoScrivereSegnalazione($user, $s, 'user') ? route('user.segnalazioni.commenti.store', $s->id) : null,
            'chiusi' => ! $s->can_comment || $ferma,
            'moderati' => (bool) $s->commenti_moderati,
        ];
    }

    /** «Seguita da», solo se lo studio lo mostra nel portale (Coda 591). */
    private static function seguitaDa(Segnalazione $s): ?string
    {
        if (! self::mostraChiLaSegue() || ! $s->relationLoaded('assignedTo') || $s->assignedTo === null
            || ! AssegnazioneSegnalazioni::puoRicevere($s->assignedTo)) {
            return null;
        }

        return (string) $s->assignedTo->name;
    }

    private static function mostraChiLaSegue(): bool
    {
        return (bool) rescue(fn () => app(GeneralSettings::class)->segnalazioni_assegnazione_visibile_nel_portale, false, false);
    }

    /** Chi l'ha fatta: un condòmino con il suo nome, lo studio con il nome dello studio (decisione 1490), mai chi ci lavora. */
    private static function autore(Segnalazione $s): ?string
    {
        $autore = $s->createdBy;
        if ($autore === null) {
            return null;
        }
        if (RegoleCommenti::haPannello($autore)) {
            $studio = trim((string) rescue(fn () => app(PrintSettings::class)->studio_nome, '', false));

            return $studio !== '' ? $studio : BachecaDelPortale::NOME_DELLO_STUDIO;
        }

        return self::nomeDi($autore);
    }

    private static function nomeDi(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }
        $nome = trim((string) ($user->anagrafica?->nome ?: $user->name));

        return $nome === '' ? null : $nome;
    }

    private static function giornoDi(Segnalazione $s): string
    {
        return TestoDelPortale::giorno($s->created_at) ?? DateHelper::oggiUtente();
    }

    /** La segnalazione sta fra «Le tue» della persona. */
    private static function eDelleTue(Segnalazione $s, User $user): bool
    {
        if (self::eTua($s, $user)) {
            return true;
        }
        $anagrafica = $user->anagrafica?->id;

        return $anagrafica !== null && $s->anagrafiche()->where('anagrafiche.id', $anagrafica)->exists();
    }

    private static function cerca(Request $request): string
    {
        $cerca = $request->query('cerca');

        return is_string($cerca) ? mb_substr(trim($cerca), 0, 100) : '';
    }
}
