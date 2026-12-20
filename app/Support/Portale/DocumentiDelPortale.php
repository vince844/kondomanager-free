<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\Permission;
use App\Helpers\DateHelper;
use App\Models\CategoriaDocumento;
use App\Models\Documento;
use App\Models\User;
use App\Services\DocumentoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * I documenti del portale (1.13.0-beta.5, tappa 12; decisioni 700, 1494): le prop di `portale/documenti/Documenti` e di `portale/documenti/Cartella`,
 * nella forma del contratto di F (`PaginaDocumenti`, `PaginaCartellaDocumenti` di `types/portale.ts`), il riquadro della Casa e il numero del menu.
 *
 * **Chi vede che cosa** lo dice solo `DocumentoService::visibiliNelPortale()`, la regola del condòmino di sempre, per chiunque guardi, anche chi ha
 * il pannello: pubblicati e approvati, dell'archivio (mai un allegato del gestionale), indirizzati alla persona o, senza destinatari, ai suoi palazzi,
 * e solo con «Visualizza documenti archivio». Un documento riservato o di un altro palazzo non entra mai: né nelle righe, né nella ricerca, né nei
 * numeri. Lo scaricamento resta di `DocumentoPolicy::view` (`user.documenti.download`).
 * - **I propri non ancora usciti** (19/12/2026, come la Coda 389 per le segnalazioni e le comunicazioni): chi ha caricato un documento lo vede anche
 *   mentre aspetta lo studio, con `stato` «da_approvare» (non approvato) o «bozza» (approvato e non pubblicato), nelle righe, nelle cartelle e nei
 *   loro numeri, nella ricerca e nella Casa, e lo scarica. Non è «Nuovo» e non entra nei numeri dei nuovi (il menu, la Casa, «N nuovi» delle
 *   cartelle): non è una cosa nuova da aprire. Gli altri non lo vedono finché non è pubblicato e approvato.
 *
 * - **Il palazzo**: i documenti del palazzo scelto della tappa 11, più gli «orfani», quelli che la persona vede senza nessuno dei suoi palazzi fra i
 *   destinatari (un documento indirizzato a lei fuori dal palazzo): stanno nella pagina di ogni palazzo, come la bacheca e le segnalazioni.
 * - **Nuovo** (scelta P9): caricato negli ultimi trenta giorni, per tutti.
 * - **Più cartelle** (scelta P11): fra le cartelle insieme (i nuovi, la ricerca, la Casa, il totale) un documento compare una volta sola, con la prima
 *   cartella in ordine di nome; dentro una cartella compare in ognuna delle sue, come dal 1.11.0-beta.10, e ogni cartella lo conta.
 * - **La cartella** (scelta P12) manda tutti i suoi documenti, senza pagine; vuota per quel palazzo è un 404. Le cartelle vuote non si mostrano (700).
 * - **Il menu** (decisione 1494): i nuovi del solo palazzo scelto.
 * - **«Carica documento» e «Modifica»** (tappa 16): `carica_href` delle due pagine e `modifica_href` di ogni riga, solo a chi il controller apre il
 *   modulo ({@see CollegamentiDelPortale}).
 */
final class DocumentiDelPortale
{
    /**
     * «Nuovo» (P9): caricato da meno di questi giorni e non ancora aperto dalla persona (decisione 1545). Gli elenchi dei recenti (la Casa, «Nuovi»
     * nella pagina) guardano solo i giorni; il badge «Nuovo», «N nuovi» delle cartelle e i numeri del menu e della Casa anche l'apertura.
     */
    public const GIORNI_DEL_NUOVO = 30;

    /** I documenti nuovi nella Casa: la pagina ne mostra quattro. */
    private const NELLA_CASA = 4;

    /** Il tipo del contratto dall'estensione del file. */
    private const TIPI = [
        'pdf' => 'pdf',
        'xls' => 'foglio', 'xlsx' => 'foglio', 'ods' => 'foglio', 'csv' => 'foglio', 'numbers' => 'foglio',
        'jpg' => 'immagine', 'jpeg' => 'immagine', 'png' => 'immagine', 'gif' => 'immagine', 'webp' => 'immagine', 'heic' => 'immagine', 'bmp' => 'immagine', 'svg' => 'immagine', 'tif' => 'immagine', 'tiff' => 'immagine',
        'doc' => 'testo', 'docx' => 'testo', 'odt' => 'testo', 'rtf' => 'testo', 'txt' => 'testo', 'pages' => 'testo',
    ];

    /**
     * Le prop di `PaginaDocumenti`, senza `palazzi` e `scelto`, che dà il telaio.
     *
     * @return array<string, mixed>
     */
    public static function pagina(Request $request): array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        $palazzo = TelaioDelPortale::palazzoScelto($request);
        $cerca = self::cerca($request);

        $documenti = self::delPalazzo($user, $scelto)->get();
        $risultati = $cerca === '' ? collect() : self::delPalazzo($user, $scelto)->tap(fn (Builder $q) => self::conLaRicerca($q, $cerca, true))->get()
            ->map(fn (Documento $d) => self::riga($d, self::primaCartella($d), $user))->values();

        return [
            'palazzo' => $palazzo !== null ? (string) $palazzo['nome'] : null,
            'cerca' => $cerca,
            'totale_documenti' => $documenti->count(),
            // «Nuovi» elenca i recenti, aperti o no; il badge «Nuovo» resta su quelli da aprire (decisione 1545).
            'nuovi' => $documenti->filter(fn (Documento $d) => self::eRecente($d))->map(fn (Documento $d) => self::riga($d, self::primaCartella($d), $user))->values()->all(),
            'cartelle' => self::cartelle($documenti, $scelto),
            'risultati' => $risultati->all(),
            // «Carica documento» in alto (tappa 16), senza cartella: anche con la pagina vuota, quando non c'è ancora una cartella da aprire.
            'carica_href' => CollegamentiDelPortale::caricaDocumento($user),
            'conteggi_menu' => TelaioDelPortale::conteggi($request),
        ];
    }

    /**
     * Le prop di `PaginaCartellaDocumenti`: tutti i documenti della cartella nel palazzo scelto (P12). Una cartella senza documenti per la persona
     * in quel palazzo è un 404, come un palazzo non suo: non dice che cosa c'è negli altri.
     *
     * @return array<string, mixed>
     */
    public static function cartella(Request $request, CategoriaDocumento $cartella): array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        $palazzo = TelaioDelPortale::palazzoScelto($request);
        $cerca = self::cerca($request);

        $dellaCartella = fn () => self::delPalazzo($user, $scelto)->whereHas('categorie', fn (Builder $c) => $c->where('categorie_documento.id', $cartella->id));
        abort_unless($dellaCartella()->exists(), 404);

        $documenti = $dellaCartella()->when($cerca !== '', fn (Builder $q) => self::conLaRicerca($q, $cerca, false))->get();

        return [
            'palazzo' => (string) ($palazzo['nome'] ?? ''),
            'cartella' => [
                'id' => (int) $cartella->id,
                'nome' => (string) $cartella->name,
                'descrizione' => trim((string) $cartella->description),
            ],
            'cerca' => $cerca,
            'documenti' => $documenti->map(fn (Documento $d) => self::riga($d, $cartella, $user))->values()->all(),
            'documenti_href' => route('user.categorie-documenti.index', array_filter(['condominio' => $scelto])),
            // «Carica documento» in alto (tappa 16), con questa cartella già scelta nel modulo.
            'carica_href' => CollegamentiDelPortale::caricaDocumento($user, (int) $cartella->id),
            'conteggi_menu' => TelaioDelPortale::conteggi($request),
        ];
    }

    /**
     * I documenti nuovi del palazzo scelto per la Casa (`DocumentoNellaCasa`), i quattro più recenti; `null` senza «Visualizza documenti archivio»
     * (decisione 1493): il riquadro non si mostra.
     *
     * Il tipo, il peso, la cartella e il giorno vanno nella riga come nelle «Attività recenti» dello studio: «PDF · 23 KB» nel badge,
     * «Avvisi · 17/12/2026» sotto (decisione 1528). Un proprio documento che aspetta lo studio c'è, con il suo `stato` (19/12/2026).
     *
     * @return list<array{id: int, nome: string, dettaglio: string, tipo: string, peso: int, cartella: string, caricato_il: string, href: string, stato: ?string}>|null
     */
    public static function perLaCasa(Request $request): ?array
    {
        $user = $request->user();
        if (! $user->checkPermissionTo(Permission::VIEW_ARCHIVE_DOCUMENTS->value)) {
            return null;
        }

        // L'elenco sono i recenti, aperti o no, come la bacheca; il numero della linguetta conta solo quelli da aprire (decisione 1545).
        return self::recenti(self::delPalazzo($user, TelaioDelPortale::scelto($request)))->limit(self::NELLA_CASA)->get()
            ->map(function (Documento $d) {
                $riga = self::riga($d, self::primaCartella($d));

                return [
                    'id' => $riga['id'],
                    'nome' => $riga['nome'],
                    'dettaglio' => $riga['cartella_nome'] . ' · ' . substr($riga['caricato_il'], 8, 2) . '/' . substr($riga['caricato_il'], 5, 2),
                    'tipo' => $riga['tipo'],
                    'peso' => $riga['peso'],
                    'cartella' => $riga['cartella_nome'],
                    'caricato_il' => $riga['caricato_il'],
                    'href' => $riga['scarica_url'],
                    'stato' => $riga['stato'],
                ];
            })->values()->all();
    }

    /**
     * Il numero del menu (decisione 1494): i documenti nuovi del palazzo scelto, contati come le righe. Si legge su ogni pagina del portale: il
     * permesso con `checkPermissionTo()`, che senza la riga del permesso risponde «no» invece di lanciare (`LetturePermessiTest`).
     */
    public static function quantiNuovi(Request $request): int
    {
        $user = $request->user();
        if ($user === null || $user->anagrafica === null || ! $user->checkPermissionTo(Permission::VIEW_ARCHIVE_DOCUMENTS->value)) {
            return 0;
        }

        return self::nuovi(self::delPalazzo($user, TelaioDelPortale::scelto($request)), $user)->count();
    }

    /**
     * I documenti che la persona vede nel palazzo dato, più gli orfani, dal più recente.
     *
     * @return Builder<Documento>
     */
    public static function delPalazzo(User $user, ?int $palazzo): Builder
    {
        $suoi = SegnalazioniDelPortale::palazziDellaPersona($user);
        if ($suoi === []) {
            // Senza palazzi la regola del condòmino non dà niente (`DocumentoService::getUserBaseQuery`): la stessa risposta, senza la riga nel log.
            return Documento::query()->whereRaw('0 = 1');
        }

        return app(DocumentoService::class)->visibiliNelPortale($user->anagrafica, collect($suoi))
            // `aperto`: la persona l'ha già aperto dal portale (decisione 1545), per il «nuovo» delle righe e delle cartelle.
            ->withExists(['letture as aperto' => fn (Builder $l) => $l->where('user_id', $user->id)])
            ->where(function (Builder $q) use ($palazzo, $suoi) {
                if ($palazzo !== null) {
                    $q->whereHas('condomini', fn (Builder $c) => $c->where('condomini.id', $palazzo));
                }
                $q->orWhereDoesntHave('condomini', fn (Builder $c) => $c->whereIn('condomini.id', $suoi));
            });
    }

    /**
     * I nuovi per la persona (decisione 1545): caricati da meno di `GIORNI_DEL_NUOVO` giorni, usciti (un proprio documento che aspetta lo studio non
     * è una cosa nuova da aprire, 19/12/2026) e che non ha ancora aperto dal portale.
     *
     * @param Builder<Documento> $query @return Builder<Documento>
     */
    private static function nuovi(Builder $query, User $user): Builder
    {
        return self::recenti($query)
            ->where('documenti.is_published', true)->where('documenti.is_approved', true)
            ->whereDoesntHave('letture', fn (Builder $l) => $l->where('user_id', $user->id));
    }

    /** @param Builder<Documento> $query @return Builder<Documento> */
    private static function recenti(Builder $query): Builder
    {
        return $query->where('documenti.created_at', '>=', now()->subDays(self::GIORNI_DEL_NUOVO));
    }

    /**
     * La prima apertura di un documento dal portale (decisione 1545): da lì il documento non è più «nuovo» per la persona. Una riga sola per documento
     * e persona; un precaricamento non conta, come per le comunicazioni. Un errore qui non ferma lo scaricamento: va nel registro degli errori.
     */
    public static function registraApertura(Documento $documento, ?User $user, ?Request $request = null): void
    {
        try {
            $request ??= request();
            if ($user === null || \App\Support\Precaricamento::e($request)) {
                return;
            }

            DB::table('documento_letture')->insertOrIgnore([
                'documento_id' => $documento->id, 'user_id' => $user->id, 'aperto_il' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * La ricerca nel nome e nella descrizione; nella pagina dei documenti anche nel nome delle cartelle. Si aggiunge alla regola di chi vede che
     * cosa, non la sostituisce: un documento nascosto non si trova.
     *
     * @param  Builder<Documento>  $query
     */
    private static function conLaRicerca(Builder $query, string $cerca, bool $ancheLaCartella): void
    {
        $simile = '%' . addcslashes($cerca, '%_\\') . '%';
        $query->where(function (Builder $w) use ($simile, $ancheLaCartella) {
            $w->where('documenti.name', 'like', $simile)->orWhere('documenti.description', 'like', $simile);
            if ($ancheLaCartella) {
                $w->orWhereHas('categorie', fn (Builder $c) => $c->where('categorie_documento.name', 'like', $simile));
            }
        });
    }

    /**
     * Le cartelle con i documenti della persona nel palazzo, in ordine di nome (`CartellaDeiDocumenti`); le vuote non ci sono.
     *
     * @param  Collection<int, Documento>  $documenti
     * @return list<array<string, mixed>>
     */
    private static function cartelle(Collection $documenti, ?int $scelto): array
    {
        $cartelle = [];
        foreach ($documenti as $d) {
            $nuovo = self::eNuovo($d);
            foreach ($d->categorie as $c) {
                $cartelle[$c->id] ??= ['cartella' => $c, 'documenti' => 0, 'nuovi' => 0];
                $cartelle[$c->id]['documenti']++;
                $cartelle[$c->id]['nuovi'] += $nuovo ? 1 : 0;
            }
        }

        return collect($cartelle)
            ->sortBy(fn (array $c) => [mb_strtolower((string) $c['cartella']->name), (int) $c['cartella']->id])
            ->map(fn (array $c) => [
                'id' => (int) $c['cartella']->id,
                'nome' => (string) $c['cartella']->name,
                'descrizione' => trim((string) $c['cartella']->description),
                'documenti' => $c['documenti'],
                'nuovi' => $c['nuovi'],
                'href' => route('user.categorie-documenti.show', array_filter(['categoriaDocumento' => (int) $c['cartella']->id, 'condominio' => $scelto])),
            ])->values()->all();
    }

    /**
     * Una riga (`DocumentoDelPortale`), con la cartella data. Con la persona, «Modifica» nel piede della scheda per chi il controller apre il modulo
     * ({@see CollegamentiDelPortale::modificaDocumento()}, tappa 16); senza (la Casa, che non lo mostra) `null`.
     *
     * @return array<string, mixed>
     */
    private static function riga(Documento $d, ?CategoriaDocumento $cartella, ?User $user = null): array
    {
        $descrizione = trim((string) $d->description);

        return [
            'id' => (int) $d->id,
            'nome' => (string) $d->name,
            'descrizione' => $descrizione === '' ? null : $descrizione,
            'tipo' => self::tipo($d),
            'peso' => (int) $d->file_size,
            'caricato_il' => TestoDelPortale::giorno($d->created_at) ?? DateHelper::oggiUtente(),
            'nuovo' => self::eNuovo($d),
            'cartella_id' => (int) ($cartella?->id ?? 0),
            'cartella_nome' => (string) ($cartella?->name ?? ''),
            'scarica_url' => route('user.documenti.download', $d->id),
            'modifica_href' => $user !== null ? CollegamentiDelPortale::modificaDocumento($user, $d) : null,
            'stato' => self::statoNonUscito($d),
        ];
    }

    /**
     * Il segno di un proprio documento non ancora uscito (19/12/2026), come la Coda 389 per le segnalazioni e le comunicazioni: `da_approvare` finché
     * lo studio non l'approva, `bozza` se l'ha approvato senza pubblicarlo, `null` se è uscito. Nelle righe ci sono solo i propri non usciti
     * ({@see delPalazzo()}), quindi il segno lo legge solo chi l'ha caricato.
     */
    private static function statoNonUscito(Documento $d): ?string
    {
        return match (true) {
            ! (bool) $d->is_approved => 'da_approvare',
            ! (bool) $d->is_published => 'bozza',
            default => null,
        };
    }

    /** La prima cartella in ordine di nome (P11). Un documento dell'archivio ne ha sempre almeno una (`CreateDocumentoRequest`). */
    private static function primaCartella(Documento $d): ?CategoriaDocumento
    {
        return $d->categorie->sortBy(fn (CategoriaDocumento $c) => [mb_strtolower((string) $c->name), (int) $c->id])->first();
    }

    /** Nuovo per la persona: recente, uscito e non ancora aperto (`aperto` viene da {@see delPalazzo()}); lo stesso conto di {@see nuovi()}. */
    private static function eNuovo(Documento $d): bool
    {
        return self::eRecente($d) && self::statoNonUscito($d) === null && ! (bool) ($d->aperto ?? false);
    }

    private static function eRecente(Documento $d): bool
    {
        return $d->created_at !== null && $d->created_at->greaterThanOrEqualTo(now()->subDays(self::GIORNI_DEL_NUOVO));
    }

    /** `pdf`, `foglio`, `immagine`, `testo` (un documento di testo) o `altro`, dall'estensione del file e, senza, dal tipo MIME. */
    private static function tipo(Documento $d): string
    {
        $estensione = mb_strtolower(pathinfo((string) ($d->path ?: $d->name), PATHINFO_EXTENSION));
        if (isset(self::TIPI[$estensione])) {
            return self::TIPI[$estensione];
        }
        $mime = mb_strtolower((string) $d->mime_type);

        return match (true) {
            $mime === 'application/pdf' => 'pdf',
            str_starts_with($mime, 'image/') => 'immagine',
            str_contains($mime, 'spreadsheet') || str_contains($mime, 'excel') || $mime === 'text/csv' => 'foglio',
            str_starts_with($mime, 'text/') || str_contains($mime, 'word') || str_contains($mime, 'opendocument.text') => 'testo',
            default => 'altro',
        };
    }

    /** La ricerca dell'indirizzo, pulita e corta. */
    private static function cerca(Request $request): string
    {
        $cerca = $request->query('cerca');

        return is_string($cerca) ? mb_substr(trim($cerca), 0, 100) : '';
    }
}
