<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Helpers\DateHelper;
use App\Http\Resources\Portale\PalazziDelCondomino;
use App\Models\Comunicazione;
use App\Models\ComunicazioneLettura;
use App\Models\Documento;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\PrintSettings;
use App\Support\Allegati\RegoleAllegati;
use App\Support\Commenti\RegoleCommenti;
use App\Support\Comunicazioni\ContatoriElenco;
use App\Support\Comunicazioni\LettureComunicazione;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * La bacheca del portale (1.13.0-beta.5, tappa 12; decisioni 700, 724, 1490): le prop di `portale/bacheca/Bacheca` e di `portale/bacheca/Comunicazione`,
 * nella forma del contratto di F (`PaginaBacheca`, `PaginaComunicazione` di `types/portale.ts`).
 *
 * **Chi vede che cosa** lo dice solo `Comunicazione::scopeVisibiliNelPortale()`, per chiunque guardi, anche chi ha il pannello: l'elenco non passa da
 * `ComunicazioneService`, che a chi ha il pannello mostra tutto. Ogni numero (i tre filtri) è contato sulla stessa domanda delle righe.
 * Le righe sono del palazzo scelto della tappa 11 ({@see TelaioDelPortale::scelto()}).
 *
 * - **Da confermare**: lo studio chiede la conferma di lettura, è pubblicata, non l'ha scritta la persona e la persona non l'ha ancora data (la stessa
 *   regola di `LettureComunicazione::perPortale()`).
 * - **Nuova** (scelta B10): non aperta e non confermata, se lo studio registra le aperture; con le aperture spente `null`, e il filtro non c'è.
 * - **Il mittente** (decisione 1490): il nome dello studio delle stampe, `null` se è vuoto; per una comunicazione scritta da un condòmino senza il
 *   pannello, il suo nome, come lo mostrava il portale di prima. Lo stesso nella riga, nella Casa e nella comunicazione aperta (tappa 16).
 * - **I commenti** nella riga (scelta B2, decisione 441 (3)): i pubblicati e i propri in attesa, delle discussioni che la persona legge.
 * - **«Solo per te»** (scelta B11): la comunicazione va a persone (o è privata); ognuno vede solo la sua conversazione con lo studio.
 * - **«Mostra le precedenti»**: la pagina ricarica solo le righe senza unirle, quindi l'indirizzo chiede tutte le righe fino alle dieci dopo.
 * - **Le caselle e il menu** (tappa 14): «Urgenti» è la priorità urgente, la stessa scelta del menu della priorità; «Importanti» è la priorità alta.
 *   I numeri delle caselle sono contati qui, con la ricerca e senza i filtri. «Più recenti» o «Meno recenti»; quelle in evidenza sempre in testa.
 * - **«Modifica»** nella comunicazione aperta (tappa 16): solo a chi il controller apre il modulo ({@see CollegamentiDelPortale::modificaComunicazione()}).
 */
final class BachecaDelPortale
{
    public const PER_VOLTA = 10;

    /** Il massimo che «Mostra le precedenti» chiede insieme. */
    private const MASSIMO = 500;

    public const FILTRI = ['tutte', 'da_confermare', 'nuove'];

    /** Il menu della priorità: «Urgenti» è anche una casella. */
    public const PRIORITA = ['urgente', 'importante'];

    public const ORDINI = ['recenti', 'vecchie'];

    public const NOME_DELLO_STUDIO = 'Lo studio';

    public const SIGLA_DELLO_STUDIO = 'St';

    /** @return array<string, mixed> le prop di `PaginaBacheca`, senza `palazzi` e `scelto`, che dà il telaio */
    public static function pagina(Request $request): array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        $registra = self::registraAperture();
        $filtro = in_array($request->query('filtro'), self::FILTRI, true) ? (string) $request->query('filtro') : 'tutte';
        if ($filtro === 'nuove' && ! $registra) {
            $filtro = 'tutte';
        }
        $cerca = self::cerca($request);
        $priorita = in_array($request->query('priorita'), self::PRIORITA, true) ? (string) $request->query('priorita') : null;
        $ordine = in_array($request->query('ordine'), self::ORDINI, true) ? (string) $request->query('ordine') : 'recenti';
        $quante = min(self::MASSIMO, max(self::PER_VOLTA, (int) $request->query('mostra', self::PER_VOLTA)));

        $base = fn () => self::visibili($user, $scelto, $cerca);
        $conteggi = [
            'tutte' => $base()->count(),
            'da_confermare' => self::daConfermare($base(), $user)->count(),
            'nuove' => $registra ? self::nuove($base(), $user)->count() : null,
            'urgenti' => self::conLaPriorita($base(), 'urgente')->count(),
        ];

        $query = match ($filtro) {
            'da_confermare' => self::daConfermare($base(), $user),
            'nuove' => self::nuove($base(), $user),
            default => $base(),
        };
        if ($priorita !== null) {
            $query = self::conLaPriorita($query, $priorita);
        }
        $ordinata = $ordine === 'vecchie'
            ? $query->orderByDesc('is_featured')->orderByRaw('COALESCE(pubblicata_il, created_at) ASC')->orderBy('id')
            : self::inOrdine($query);
        $trovate = $ordinata->with(['condomini', 'anagrafiche', 'createdBy.anagrafica'])->limit($quante + 1)->get();
        $altre = $trovate->count() > $quante;
        $righe = $trovate->take($quante)->values();

        $parametri = array_filter(['condominio' => $scelto, 'filtro' => $filtro, 'cerca' => $cerca !== '' ? $cerca : null, 'priorita' => $priorita,
            'ordine' => $ordine !== 'recenti' ? $ordine : null], fn ($v) => $v !== null);

        return [
            'registra_aperture' => $registra,
            'filtro' => $filtro,
            'cerca' => $cerca,
            'priorita' => $priorita,
            'ordine' => $ordine,
            'conteggi' => $conteggi,
            'comunicazioni' => self::righe($request, $righe),
            'precedenti_url' => $altre ? route('user.comunicazioni.index', $parametri + ['mostra' => $quante + self::PER_VOLTA]) : null,
            'avvisi_href' => route('user.profilo.avvisi'),
            'nuova_href' => CollegamentiDelPortale::nuovaComunicazione($user),
            'oggi' => DateHelper::oggiUtente(),
            'conteggi_menu' => TelaioDelPortale::conteggi(),
        ];
    }

    /**
     * Le comunicazioni che la persona vede nel portale, del palazzo dato; con la ricerca nel titolo e nel testo. Senza palazzo nessuna.
     *
     * @return Builder<Comunicazione>
     */
    public static function visibili(User $user, ?int $palazzo, string $cerca = ''): Builder
    {
        $suoi = SegnalazioniDelPortale::palazziDellaPersona($user);

        return Comunicazione::query()
            ->visibiliNelPortale($user)
            ->where(function (Builder $q) use ($palazzo, $suoi) {
                if ($palazzo !== null) {
                    $q->whereHas('condomini', fn (Builder $c) => $c->where('condomini.id', $palazzo));
                }
                // Le orfane: quelle che la persona vede senza nessuno dei suoi palazzi fra i destinatari (la privata resta del suo autore, Coda
                // 304; quella indirizzata a lei fuori dal palazzo). Il selettore non ha il loro palazzo: stanno nella bacheca di ogni palazzo.
                $q->orWhereDoesntHave('condomini', fn (Builder $c) => $c->whereIn('condomini.id', $suoi === [] ? [0] : $suoi));
            })
            ->when($cerca !== '', function (Builder $q) use ($cerca) {
                $simile = '%' . addcslashes($cerca, '%_\\') . '%';
                $q->where(fn (Builder $w) => $w->where('subject', 'like', $simile)->orWhere('description', 'like', $simile));
            });
    }

    /** @param Builder<Comunicazione> $query */
    public static function daConfermare(Builder $query, User $user): Builder
    {
        return self::diAltriPubblicate($query, $user)
            ->where('chiedi_presa_visione', true)
            ->whereDoesntHave('letture', fn (Builder $l) => $l->where('user_id', $user->id)->whereNotNull('presa_visione_il'));
    }

    /** @param Builder<Comunicazione> $query */
    public static function nuove(Builder $query, User $user): Builder
    {
        return self::diAltriPubblicate($query, $user)
            ->whereDoesntHave('letture', fn (Builder $l) => $l->where('user_id', $user->id)
                ->where(fn (Builder $w) => $w->whereNotNull('aperta_il')->orWhereNotNull('presa_visione_il')));
    }

    /** La priorità del menu: «urgente» la urgente, «importante» la alta. @param Builder<Comunicazione> $query */
    public static function conLaPriorita(Builder $query, string $priorita): Builder
    {
        return $query->where('priority', $priorita === 'importante' ? 'alta' : 'urgente');
    }

    /** In evidenza, poi dalla più recente (il giorno di pubblicazione), poi l'id. @param Builder<Comunicazione> $query */
    public static function inOrdine(Builder $query): Builder
    {
        return $query->orderByDesc('is_featured')->orderByRaw('COALESCE(pubblicata_il, created_at) DESC')->orderByDesc('id');
    }

    /**
     * Le righe dell'elenco (`ComunicazioneNellaBacheca`), con `condomini`, `anagrafiche` e `createdBy.anagrafica` già caricati.
     *
     * @param  Collection<int, Comunicazione>  $comunicazioni
     * @return list<array<string, mixed>>
     */
    public static function righe(Request $request, Collection $comunicazioni): array
    {
        $user = $request->user();
        if ($comunicazioni->isEmpty()) {
            return [];
        }
        $contatori = ContatoriElenco::per($user, $comunicazioni, 'user');
        $letture = ComunicazioneLettura::query()->where('user_id', $user->id)->whereIn('comunicazione_id', $comunicazioni->pluck('id'))->get()
            ->keyBy('comunicazione_id');
        $registra = self::registraAperture();

        return $comunicazioni->map(function (Comunicazione $c) use ($request, $user, $contatori, $letture, $registra) {
            $lettura = $letture->get($c->id);
            $diAltri = $c->created_by === null || (int) $c->created_by !== (int) $user->id;
            $pubblicata = (bool) $c->is_published && (bool) $c->is_approved;
            $giorno = TestoDelPortale::giorno($c->pubblicata_il ?? $c->created_at) ?? DateHelper::oggiUtente();

            return [
                'id' => (int) $c->id,
                'titolo' => (string) $c->subject,
                'incipit' => TestoDelPortale::incipit($c->description),
                'mittente' => self::mittente($c),
                'giorno' => $giorno,
                'mese' => substr($giorno, 0, 7),
                'in_evidenza' => (bool) $c->is_featured,
                'priorita' => self::priorita($c->priority),
                'da_confermare' => (bool) $c->chiedi_presa_visione && $pubblicata && $diAltri && $lettura?->presa_visione_il === null,
                'non_uscita' => NonAncoraUscito::stato($c),
                'nuova' => $registra ? ($pubblicata && $diAltri && $lettura?->aperta_il === null && $lettura?->presa_visione_il === null) : null,
                'solo_per_te' => RegoleCommenti::eAPersoneOPrivata($c),
                'palazzi' => PalazziDelCondomino::fra($request, $c->condomini, $c->created_by)->pluck('nome')->map(fn ($n) => (string) $n)->values()->all(),
                'allegati' => (int) ($contatori[$c->id]['allegati'] ?? 0),
                'commenti' => (int) ($contatori[$c->id]['commenti'] ?? 0),
                'href' => route('user.comunicazioni.show', $c->id),
            ];
        })->values()->all();
    }

    /**
     * Le prop di `PaginaComunicazione`. Registra prima l'apertura (se lo studio le registra e la persona è fra i destinatari), poi legge la lettura.
     *
     * @return array<string, mixed>
     */
    public static function scheda(Request $request, Comunicazione $comunicazione): array
    {
        $user = $request->user();
        LettureComunicazione::registraApertura($comunicazione, $user, $request);
        $comunicazione->loadMissing(['condomini:id,nome', 'createdBy.anagrafica']);

        $palazzi = PalazziDelCondomino::fra($request, $comunicazione->condomini, $comunicazione->created_by);
        $scelto = TelaioDelPortale::scelto($request);
        $palazzo = $palazzi->firstWhere('id', $scelto) ?? $palazzi->first();
        $istante = $comunicazione->pubblicata_il ?? $comunicazione->created_at;
        $lettura = LettureComunicazione::perPortale($comunicazione, $user);
        $soloATe = RegoleCommenti::eAPersoneOPrivata($comunicazione);

        return [
            'comunicazione' => [
                'id' => (int) $comunicazione->id,
                'titolo' => (string) $comunicazione->subject,
                'testo' => TestoDelPortale::inParagrafi($comunicazione->description),
                // Lo stesso mittente della riga della bacheca e della Casa (decisione 1490, tappa 16): aperta, la comunicazione di Giulia non dice
                // «Dallo studio».
                'mittente' => self::mittente($comunicazione),
                'giorno' => TestoDelPortale::giorno($istante) ?? DateHelper::oggiUtente(),
                'ora' => TestoDelPortale::ora($istante) ?? '00:00',
                'palazzo' => (string) ($palazzo?->nome ?? ''),
                'in_evidenza' => (bool) $comunicazione->is_featured,
                'priorita' => self::priorita($comunicazione->priority),
                'solo_per_te' => $soloATe,
                'non_uscita' => NonAncoraUscito::stato($comunicazione),
            ],
            'allegati' => self::allegati($user, $comunicazione),
            'chiedi_presa_visione' => (bool) $comunicazione->chiedi_presa_visione,
            'lettura' => $lettura,
            'presa_visione_url' => $lettura['puo_confermare'] ? route('user.comunicazioni.presa-visione', $comunicazione->id) : null,
            'destinatari' => [
                'tipo' => $soloATe ? 'solo_a_te' : 'palazzi',
                'palazzi' => $palazzi->pluck('nome')->map(fn ($n) => (string) $n)->values()->all(),
                'email_il' => LettureComunicazione::giornoDellEmail($comunicazione, $user),
            ],
            'registra_aperture' => self::registraAperture(),
            'discussione' => self::discussione($user, $comunicazione),
            'bacheca_href' => route('user.comunicazioni.index', array_filter(['condominio' => $scelto])),
            // «Modifica» in alto (tappa 16): solo a chi il controller apre il modulo ({@see CollegamentiDelPortale::modificaComunicazione()}).
            'modifica_href' => CollegamentiDelPortale::modificaComunicazione($user, $comunicazione),
            'oggi' => DateHelper::oggiUtente(),
            'conteggi_menu' => TelaioDelPortale::conteggi(),
        ];
    }

    /** «Importante» è la priorità alta; «Bassa» e «Media» non si dicono (decisione 700). */
    public static function priorita(?string $priorita): ?string
    {
        return match ($priorita) {
            'alta' => 'importante',
            'urgente' => 'urgente',
            default => null,
        };
    }

    /** Il mittente della riga (decisione 1490). */
    public static function mittente(Comunicazione $comunicazione): ?string
    {
        $autore = $comunicazione->createdBy;
        if ($autore !== null && ! RegoleCommenti::haPannello($autore)) {
            $nome = trim((string) ($autore->anagrafica?->nome ?: $autore->name));
            if ($nome !== '') {
                return $nome;
            }
        }
        $studio = trim((string) rescue(fn () => app(PrintSettings::class)->studio_nome, '', false));

        return $studio === '' ? null : $studio;
    }

    /** Lo studio registra le aperture delle comunicazioni (impostazioni generali). */
    public static function registraAperture(): bool
    {
        return (bool) rescue(fn () => app(GeneralSettings::class)->comunicazioni_registra_aperture, false, false);
    }

    /** La ricerca dell'indirizzo, pulita e corta. */
    private static function cerca(Request $request): string
    {
        $cerca = $request->query('cerca');

        return is_string($cerca) ? mb_substr(trim($cerca), 0, 100) : '';
    }

    /** @param Builder<Comunicazione> $query */
    private static function diAltriPubblicate(Builder $query, User $user): Builder
    {
        return $query->where('is_published', true)->where('is_approved', true)
            ->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id));
    }

    /** Gli allegati che la persona vede (`AllegatoDellaComunicazione`). @return list<array<string, mixed>> */
    private static function allegati(User $user, Comunicazione $comunicazione): array
    {
        return RegoleAllegati::visibiliInScheda($user, $comunicazione)
            ->map(fn (Documento $a) => [
                'id' => (int) $a->id,
                'nome' => (string) $a->name,
                'tipo' => str_starts_with((string) $a->mime_type, 'image/') ? 'immagine' : 'pdf',
                'peso' => (int) $a->file_size,
                'scarica_url' => route('user.allegati.scarica', ['allegato' => $a->id]),
            ])->values()->all();
    }

    /**
     * La discussione che la persona legge (`DiscussioneDellaComunicazione`): quella del palazzo, o la sua con lo studio. `null` quando non ne legge
     * nessuna, o quando è chiusa e senza commenti (la card non c'è). Dei commenti arrivano i pubblicati e i suoi in attesa, mai quelli in attesa di
     * un altro, anche a chi modera dal pannello: la pagina è del portale.
     *
     * @return array<string, mixed>|null
     */
    private static function discussione(User $user, Comunicazione $comunicazione): ?array
    {
        $d = RegoleCommenti::discussioniVisibili($user, $comunicazione, 'user')->first();
        if ($d === null) {
            return null;
        }
        $aperta = (bool) $comunicazione->can_comment && RegoleCommenti::puoScrivereInDiscussione($user, $comunicazione, $d['chiave'], 'user');
        $righe = collect(RegoleCommenti::commentiInDiscussione($user, $comunicazione, $d, 'user'))
            ->filter(fn (array $r) => $r['stato'] === 'pubblicato' || ($r['stato'] === 'in_attesa' && (int) ($r['autore']['id'] ?? 0) === (int) $user->id))
            ->values();
        if (! $aperta && $righe->isEmpty()) {
            return null;
        }
        $delloStudio = self::autoriConIlPannello($righe->pluck('autore.id')->filter()->unique()->all());

        return [
            'tipo' => $d['tipo'] === 'tutti' ? 'tutti' : 'con_lo_studio',
            'aperta' => $aperta,
            'moderata' => (bool) $comunicazione->commenti_moderati,
            'commenti' => $righe->map(function (array $r) use ($user, $delloStudio) {
                $autoreId = (int) ($r['autore']['id'] ?? 0);
                $studio = $autoreId !== 0 && isset($delloStudio[$autoreId]);
                $nome = $studio ? self::NOME_DELLO_STUDIO : (string) ($r['autore']['nome'] ?? '');
                $istante = $r['created_at'] !== null ? \Carbon\Carbon::parse($r['created_at']) : null;
                $tuo = $autoreId !== 0 && $autoreId === (int) $user->id;

                return [
                    'id' => (int) $r['id'],
                    'autore' => $nome,
                    'sigla' => $studio ? self::SIGLA_DELLO_STUDIO : TestoDelPortale::sigla($nome),
                    'dello_studio' => $studio,
                    'tuo' => $tuo,
                    'giorno' => TestoDelPortale::giorno($istante) ?? DateHelper::oggiUtente(),
                    'ora' => TestoDelPortale::ora($istante),
                    'testo' => (string) $r['corpo'],
                    'in_attesa' => $tuo && $r['stato'] === 'in_attesa',
                    'modifica_url' => $r['azioni']['modifica'] ? route('user.commenti.update', $r['id']) : null,
                    'elimina_url' => $r['azioni']['elimina'] ? route('user.commenti.destroy', $r['id']) : null,
                ];
            })->values()->all(),
            // La pagina manda solo `{ corpo }`: la discussione la sceglie il server, nell'indirizzo.
            'manda_url' => $aperta ? route('user.comunicazioni.commenti.store', ['comunicazione' => $comunicazione->id, 'discussione' => $d['chiave']]) : null,
        ];
    }

    /** Gli autori che hanno il pannello: i loro commenti sono «Lo studio», mai con il nome di chi lavora nello studio. @return array<int, true> */
    public static function autoriConIlPannello(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->get()
            ->filter(fn (User $u) => RegoleCommenti::haPannello($u))
            ->mapWithKeys(fn (User $u) => [(int) $u->id => true])->all();
    }
}
