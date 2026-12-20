<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Support\Portale;

use App\Enums\Assemblee\ArrivoDellaDelega;
use App\Enums\Assemblee\ConvocazioneSeduta;
use App\Enums\Assemblee\EsitoDelibera;
use App\Enums\Assemblee\EsitoSeduta;
use App\Enums\Assemblee\ModalitaAssemblea;
use App\Enums\Assemblee\StatoAssemblea;
use App\Enums\Assemblee\StatoDelega;
use App\Enums\Assemblee\StatoVerbale;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Helpers\DateHelper;
use App\Models\Anagrafica;
use App\Models\Assemblee\Assemblea;
use App\Models\Assemblee\ConvocatoDellAssemblea;
use App\Models\Assemblee\DelegaDellAssemblea;
use App\Models\Assemblee\Delibera;
use App\Models\Assemblee\PresenzaInSala;
use App\Models\Assemblee\PuntoDellOrdineDelGiorno;
use App\Models\Assemblee\SedutaDellAssemblea;
use App\Models\Assemblee\VerbaleDellAssemblea;
use App\Models\Documento;
use App\Models\DocumentoVersione;
use App\Models\Gestionale\RegistroInvio;
use App\Models\Immobile;
use App\Models\RegistroModifica;
use App\Models\User;
use App\Notifications\Assemblee\DelegaDalPortaleNotification;
use App\Services\Assemblee\AssembleeDellaPersona;
use App\Services\Assemblee\Convocazione\AvvisoInBacheca;
use App\Services\Assemblee\Sala\DelegaInPdf;
use App\Services\Assemblee\Sala\DelegheDellAssemblea;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\RegistroModifiche\AccessoAlRegistro;
use App\Services\RegistroModifiche\Schede\VerbaleNelRegistro;
use App\Support\Notifiche\DestinatariDelPortale;
use App\Support\Notifiche\PreferenzeDegliAvvisi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Le assemblee del portale (1.13.0-beta.5, tappa 15; decisioni 492, 640, 681, 684): le prop di `portale/assemblee/Elenco` e di
 * `portale/assemblee/Assemblea`, il numero del menu, la prossima assemblea della Casa e la delega data dal condòmino.
 *
 * **Chi vede un'assemblea** lo dice una funzione sola, {@see visibili()}, e la usano l'elenco, la pagina, i numeri, i file, la delega e la Casa: la persona la
 * vede se il suo palazzo è fra i suoi, lo studio l'ha mostrata ai convocati (`nel_portale_dal`), non è in preparazione ed è fra i convocati. Altrimenti è
 * fuori dall'elenco e dai numeri, e la pagina e i file rispondono 404 (mai 403: non si dice che esiste). Anche l'assemblea annullata segue la stessa regola.
 *
 * **Lo stato nel portale** ({@see stato()}) non è quello della sala: `chiusa` vuol dire «il verbale registrato è nel portale» (`assemblee_verbali.nel_portale_dal`),
 * `tenuta` che la riunione c'è stata e il verbale non c'è ancora. **In arrivo** è la convocata di oggi o dopo, o quella con la sala aperta.
 *
 * **I punti**: la persona vede solo quelli per cui è convocata (`assemblee_convocati.punti`, numeri; vuoto = tutti) e li legge con la frase pubblica, o con la
 * riga neutra della materia: **mai il testo** del punto, che può portare un nome (Cass. 29323/2022). La ricerca guarda solo quelle frasi.
 *
 * **La delega** si dà dal portale fino all'apertura della sala e fino al giorno della riunione, se lo studio non l'ha spenta
 * ({@see DelegheDellAssemblea::chiusaDalPortale()}); passa dal servizio delle deleghe dello studio, con gli stessi controlli e lo stesso quinto.
 */
final class AssembleeDelPortale
{
    public const FILTRI = ['in_arrivo', 'chiuse', 'tutte'];

    public const ORDINI = ['recenti', 'vecchie'];

    /** Il motivo con cui il condòmino ritira la delega dal portale (la riga del registro e l'elenco dello studio). */
    public const MOTIVO_DELLA_REVOCA = 'Revocata dal condòmino nel portale.';

    // ── Chi vede ────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Le assemblee che la persona vede nel portale, nel palazzo dato (o in tutti i suoi): la regola unica. Senza anagrafica o senza palazzi, nessuna.
     *
     * @return Builder<Assemblea>
     */
    public static function visibili(User $user, ?int $palazzo = null): Builder
    {
        $anagrafica = $user->anagrafica;
        $palazzi = $anagrafica?->condomini->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [];
        if ($anagrafica === null || $palazzi === []) {
            return Assemblea::query()->whereRaw('1 = 0');
        }

        return Assemblea::query()
            ->whereIn('condominio_id', $palazzi)
            ->when($palazzo !== null, fn (Builder $q) => $q->where('condominio_id', $palazzo))
            ->whereNotNull('nel_portale_dal')
            ->where('stato', '!=', StatoAssemblea::IN_PREPARAZIONE->value)
            ->whereIn('id', ConvocatoDellAssemblea::query()->where('anagrafica_id', $anagrafica->id)->select('assemblea_id'));
    }

    /** L'assemblea, se la persona la vede; altrimenti 404. Per la pagina, i file e la delega. */
    public static function trovaVisibile(User $user, Assemblea $assemblea): Assemblea
    {
        abort_unless(self::visibili($user)->whereKey($assemblea->id)->exists(), 404);

        return $assemblea;
    }

    /**
     * Fra le assemblee date, gli id di quelle che la persona vede: una domanda sola per chi deve collegarne molte (le tappe delle segnalazioni).
     *
     * @param  iterable<int>  $ids
     * @return list<int>
     */
    public static function idVisibili(User $user, iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($ids === []) {
            return [];
        }

        return self::visibili($user)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Restringe alle assemblee in arrivo: convocate di oggi o dopo, o con la sala aperta. @param Builder<Assemblea> $query @return Builder<Assemblea> */
    public static function soloInArrivo(Builder $query): Builder
    {
        $oggi = DateHelper::oggiUtente();

        return $query->where(fn (Builder $q) => $q->where('stato', StatoAssemblea::IN_CORSO->value)
            ->orWhere(fn (Builder $c) => $c->where('stato', StatoAssemblea::CONVOCATA->value)->where('data', '>=', $oggi)));
    }

    /** Quante assemblee in arrivo ha la persona nel palazzo scelto: il numero del menu ({@see TelaioDelPortale::conteggi()}). */
    public static function quanteInArrivo(Request $request): int
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        if ($user === null || $scelto === null) {
            return 0;
        }

        return self::soloInArrivo(self::visibili($user, $scelto))->count();
    }

    // ── L'elenco ────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Le prop dell'elenco (`PaginaAssemblee`), senza `palazzi` e `scelto`, che dà il telaio. In testa «In arrivo» (aperte, dalla più vicina), poi le altre per
     * anno; con la ricerca, che guarda solo le frasi pubbliche dei punti che la persona vede. I numeri sono quelli delle caselle, con la ricerca.
     *
     * @return array<string, mixed>
     */
    public static function elenco(Request $request): array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        $palazzo = TelaioDelPortale::palazzoScelto($request);
        $cerca = $request->query('cerca');
        $filtri = [
            'filtro' => in_array($request->query('filtro'), self::FILTRI, true) ? (string) $request->query('filtro') : 'tutte',
            'cerca' => is_string($cerca) ? mb_substr(trim($cerca), 0, 100) : '',
            'ordine' => in_array($request->query('ordine'), self::ORDINI, true) ? (string) $request->query('ordine') : 'recenti',
        ];
        $oggi = DateHelper::oggiUtente();

        $letture = [];
        if ($user !== null && $scelto !== null) {
            $assemblee = self::visibili($user, $scelto)->with(['sedute', 'punti'])->get();
            $contesto = self::contesto($assemblee, $user->anagrafica);
            foreach ($assemblee as $a) {
                $lettura = self::leggi($a, $contesto, $oggi);
                if ($filtri['cerca'] === '' || self::trovata($lettura['punti'], $filtri['cerca'])) {
                    $letture[] = $lettura;
                }
            }
        }
        $inArrivo = array_values(array_filter($letture, fn (array $l) => $l['in_arrivo']));
        $altre = array_values(array_filter($letture, fn (array $l) => ! $l['in_arrivo']));

        usort($inArrivo, fn (array $a, array $b) => [$a['giorno'], $a['assemblea']->id] <=> [$b['giorno'], $b['assemblea']->id]);
        usort($altre, fn (array $a, array $b) => $filtri['ordine'] === 'vecchie'
            ? [$a['giorno'], $a['assemblea']->id] <=> [$b['giorno'], $b['assemblea']->id]
            : [$b['giorno'], $b['assemblea']->id] <=> [$a['giorno'], $a['assemblea']->id]);

        $anni = [];
        foreach ($altre as $l) {
            $anni[substr((string) $l['giorno'], 0, 4)][] = self::rigaDellElenco($l);
        }
        $anni = collect($anni)->map(fn (array $righe, string $anno) => ['anno' => $anno, 'assemblee' => $righe])->values()->all();

        return [
            'palazzo' => $palazzo !== null ? (string) $palazzo['nome'] : null,
            'filtri' => $filtri,
            'numeri' => ['in_arrivo' => count($inArrivo), 'chiuse' => count($altre), 'tutte' => count($inArrivo) + count($altre)],
            'in_arrivo' => $filtri['filtro'] === 'chiuse' ? [] : array_map(fn (array $l) => self::rigaInArrivo($l), $inArrivo),
            'anni' => $filtri['filtro'] === 'in_arrivo' ? [] : $anni,
            'oggi' => $oggi,
            'conteggi' => TelaioDelPortale::conteggi($request),
        ];
    }

    /** Una riga di «In arrivo» (`AssembleaInArrivo`). @param array<string, mixed> $l @return array<string, mixed> */
    private static function rigaInArrivo(array $l): array
    {
        $a = $l['assemblea'];
        $href = route('user.assemblee.show', $a->id);

        return [
            'id' => (int) $a->id,
            'tipo' => (string) $a->tipo?->value,
            'stato' => 'convocata',
            'giorno' => $l['giorno'],
            'prima' => $l['prima'],
            'seconda' => $l['seconda'],
            'luogo' => $l['luogo'],
            'convocazione' => $l['convocazione'],
            'punti' => $l['punti'],
            'passi' => $l['passi'],
            'tu' => $l['tu'],
            'puo_delegare' => $l['modificabile'],
            'href' => $href,
            'delega_href' => $l['modificabile'] ? route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1]) : null,
        ];
    }

    /** Una riga delle altre (`AssembleaNellElenco`). @param array<string, mixed> $l @return array<string, mixed> */
    private static function rigaDellElenco(array $l): array
    {
        $a = $l['assemblea'];

        return [
            'id' => (int) $a->id,
            'tipo' => (string) $a->tipo?->value,
            'stato' => $l['stato'],
            'giorno' => $l['giorno'],
            'punti' => count($l['punti']),
            'tenuta_in' => $l['tenuta_in'],
            'prima_deserta' => $l['prima_deserta'],
            'passi' => $l['passi'],
            // Com'era in sala si dice solo con il verbale nel portale.
            'tu' => $l['stato'] === 'chiusa' ? $l['tu'] : null,
            'href' => route('user.assemblee.show', $a->id),
        ];
    }

    /** La ricerca trova una frase pubblica dei punti che la persona vede, senza badare alle maiuscole. @param list<array<string, mixed>> $punti */
    private static function trovata(array $punti, string $cerca): bool
    {
        foreach ($punti as $p) {
            if (mb_stripos((string) $p['titolo'], $cerca) !== false) {
                return true;
            }
        }

        return false;
    }

    // ── La pagina ───────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Le prop della pagina di un'assemblea (`PaginaAssemblea`): l'assemblea già controllata da {@see trovaVisibile()}. Con `$apriLaDelega` (`?delega=1`) la
     * finestra della delega si apre da sola, ma solo se la delega si può dare.
     *
     * @return array<string, mixed>
     */
    public static function pagina(Request $request, Assemblea $assemblea, bool $apriLaDelega = false): array
    {
        $user = $request->user();
        $oggi = DateHelper::oggiUtente();
        $assemblea->loadMissing(['sedute', 'punti', 'condominio:id,nome']);
        $contesto = self::contesto(collect([$assemblea]), $user->anagrafica);
        $l = self::leggi($assemblea, $contesto, $oggi);
        $dopo = $l['stato'] === 'chiusa';
        $delibere = $dopo ? self::delibere($assemblea, $l, $user->anagrafica) : null;

        return [
            'assemblea' => [
                'id' => (int) $assemblea->id,
                'tipo' => (string) $assemblea->tipo?->value,
                'stato' => $l['stato'],
                'giorno' => $l['giorno'],
                'prima' => $l['prima'],
                'seconda' => $l['seconda'],
                'luogo' => $l['luogo'],
                'tenuta_in' => $l['tenuta_in'],
                'annullata_il' => $l['stato'] === 'annullata' ? TestoDelPortale::giorno($assemblea->annullata_il) : null,
                'convocazione' => $l['convocazione'],
                'punti' => $l['punti'],
                'documenti_url' => null,
                'calendario_url' => null,
                'delega' => self::delegaDellaPagina($assemblea, $l),
                'deleghe_ricevute' => self::delegheRicevute($assemblea, $user->anagrafica),
                'idea' => null,
                'presenti' => null,
                'passi' => $l['passi'],
                'tu' => $l['stato'] === 'convocata' || $dopo ? $l['tu'] : null,
                'verbale' => $dopo ? self::verbale($assemblea, $l['verbale'], $l['per_alcuni_punti']) : null,
                'delibere' => $delibere['delibere'] ?? null,
                'come_c_eri' => $delibere['come_c_eri'] ?? null,
                'seguito' => [],
            ],
            'palazzo' => (string) $assemblea->condominio?->nome,
            'elenco_href' => route('user.assemblee.index', ['condominio' => $assemblea->condominio_id]),
            'apri_la_delega' => $apriLaDelega && $l['modificabile'],
            'oggi' => $oggi,
            'conteggi' => TelaioDelPortale::conteggi($request),
        ];
    }

    // ── La lettura di un'assemblea per la persona ───────────────────────────────────────────────────────────

    /**
     * Ciò che serve a più assemblee in una volta, letto con poche domande: il convocato della persona, il suo invio e il PDF del suo avviso, il verbale
     * registrato e pubblicato nel portale, le sue deleghe valide o rifiutate.
     *
     * @param  Collection<int, Assemblea>  $assemblee
     * @return array{persona: Anagrafica, convocati: Collection<int, ConvocatoDellAssemblea>, invii: Collection<int, RegistroInvio>, avvisi: array<int, true>,
     *     verbali: Collection<int, VerbaleDellAssemblea>, deleghe: Collection<int, Collection<int, DelegaDellAssemblea>>}
     */
    private static function contesto(Collection $assemblee, Anagrafica $persona): array
    {
        $ids = $assemblee->pluck('id')->map(fn ($id) => (int) $id)->all();
        $convocati = ConvocatoDellAssemblea::query()->whereIn('assemblea_id', $ids)->where('anagrafica_id', $persona->id)->get()->keyBy(fn ($c) => (int) $c->assemblea_id);
        $invii = RegistroInvio::query()->whereIn('id', $convocati->pluck('invio_id')->filter()->all())->get()->keyBy('id');
        $documenti = $invii->map(fn (RegistroInvio $i) => (int) ($i->dati['documento_id'] ?? 0))->filter()->all();
        $avvisi = [];
        if ($documenti !== []) {
            foreach (Documento::query()->whereIn('id', $documenti)->where('documentable_type', RegistroInvio::class)->get(['id', 'documentable_id']) as $d) {
                $avvisi[(int) $d->documentable_id] = true;
            }
        }
        $verbali = VerbaleDellAssemblea::query()->whereIn('assemblea_id', $ids)->where('stato', StatoVerbale::REGISTRATO->value)
            ->whereNotNull('nel_portale_dal')->orderByDesc('id')->get()->unique('assemblea_id')->keyBy(fn ($v) => (int) $v->assemblea_id);
        $deleghe = DelegaDellAssemblea::query()->whereIn('assemblea_id', $ids)->where('delegante_anagrafica_id', $persona->id)
            ->whereIn('stato', [StatoDelega::VALIDA->value, StatoDelega::RIFIUTATA->value])->orderByDesc('id')->get()->groupBy(fn ($d) => (int) $d->assemblea_id);

        return ['persona' => $persona, 'convocati' => $convocati, 'invii' => $invii, 'avvisi' => $avvisi, 'verbali' => $verbali, 'deleghe' => $deleghe];
    }

    /**
     * L'assemblea letta per la persona: lo stato nel portale, le date, il luogo, i punti che vede, la sua convocazione, i passi e il suo «Tu».
     *
     * @param  array<string, mixed>  $c  {@see contesto()}
     * @return array<string, mixed>
     */
    private static function leggi(Assemblea $a, array $c, string $oggi): array
    {
        $convocato = $c['convocati']->get((int) $a->id);
        $verbale = $c['verbali']->get((int) $a->id);
        $stato = self::stato($a, $verbale);
        $sedute = $a->sedute->filter(fn (SedutaDellAssemblea $s) => (int) $s->numero === 1);
        $prima = $sedute->first(fn (SedutaDellAssemblea $s) => $s->convocazione === ConvocazioneSeduta::PRIMA);
        $seconda = $sedute->first(fn (SedutaDellAssemblea $s) => $s->convocazione === ConvocazioneSeduta::SECONDA);
        $giorno = $a->data?->format('Y-m-d') ?? ($seconda ?? $prima)?->fissata_il?->format('Y-m-d') ?? $oggi;
        $inArrivo = $stato === 'convocata' && ($a->stato === StatoAssemblea::IN_CORSO || $giorno >= $oggi);
        $punti = self::punti($a, $convocato);
        $convocazione = self::convocazione($a, $convocato, $convocato?->invio_id === null ? null : $c['invii']->get((int) $convocato->invio_id), $c['avvisi']);
        $deleghe = $c['deleghe']->get((int) $a->id, collect());
        $chiusa = DelegheDellAssemblea::chiusaDalPortale($a);
        $modificabile = $chiusa === null;
        $apertura = $a->sedute->filter(fn (SedutaDellAssemblea $s) => $s->aperta_il !== null);
        $tenuta = $apertura->first(fn (SedutaDellAssemblea $s) => $s->esito === EsitoSeduta::TENUTA) ?? $apertura->sortByDesc('aperta_il')->first();

        return [
            'assemblea' => $a,
            'stato' => $stato,
            'in_arrivo' => $inArrivo,
            'giorno' => $giorno,
            'prima' => self::convocazioneConLuogo($prima),
            'seconda' => self::convocazioneConLuogo($seconda),
            'luogo' => self::luogo($a, $seconda ?? $prima),
            'tenuta_in' => $tenuta === null || $tenuta->convocazione === null ? null : $tenuta->convocazione->value,
            'prima_deserta' => $prima?->esito === EsitoSeduta::DESERTA,
            'punti' => $punti,
            'per_alcuni_punti' => self::perAlcuniPunti($a, $convocato),
            'convocazione' => $convocazione,
            'modificabile' => $modificabile,
            'chiusa' => $chiusa,
            'deleghe' => $deleghe,
            'verbale' => $verbale,
            'passi' => self::passi($a, $stato, $giorno, $convocazione, $verbale),
            'tu' => $stato === 'chiusa' ? self::comeEri($a, $c['persona']) : self::tuNellaDelega($a, $deleghe, $modificabile),
        ];
    }

    /** Lo stato nel portale, che non è quello della sala (vedi la testa della classe). */
    private static function stato(Assemblea $a, ?VerbaleDellAssemblea $verbaleNelPortale): string
    {
        return match (true) {
            $a->stato === StatoAssemblea::ANNULLATA => 'annullata',
            $a->stato === StatoAssemblea::DESERTA => 'deserta',
            in_array($a->stato, [StatoAssemblea::CONVOCATA, StatoAssemblea::IN_CORSO], true) => 'convocata',
            $verbaleNelPortale !== null => 'chiusa',
            default => 'tenuta',
        };
    }

    /** @return array{giorno: string, ora: string, settimana: string}|null */
    private static function convocazioneConLuogo(?SedutaDellAssemblea $seduta): ?array
    {
        $quando = $seduta?->fissata_il;
        if ($quando === null) {
            return null;
        }

        return ['giorno' => $quando->format('Y-m-d'), 'ora' => $quando->format('H:i'), 'settimana' => __('portale.assemblee.settimana.' . $quando->format('w'))];
    }

    /** Il luogo della seduta, poi quello dell'assemblea; in videoconferenza lo dice. */
    private static function luogo(Assemblea $a, ?SedutaDellAssemblea $seduta): ?string
    {
        if ($a->modalita === ModalitaAssemblea::VIDEOCONFERENZA) {
            return __('portale.assemblee.in_videoconferenza');
        }
        $luogo = filled($seduta?->luogo) ? trim((string) $seduta->luogo) : (filled($a->luogo) ? trim((string) $a->luogo) : null);

        return $luogo;
    }

    /**
     * I punti che la persona vede, con la loro frase pubblica: quelli per cui è convocata (vuoto = tutti), mai il testo interno.
     *
     * @return list<array{numero: int, titolo: string, breve: string, riservato: bool, documenti: list<mixed>, segnalazione: null}>
     */
    private static function punti(Assemblea $a, ?ConvocatoDellAssemblea $convocato): array
    {
        return self::puntiVisibili($a, $convocato)->map(function (PuntoDellOrdineDelGiorno $p) {
            $titolo = self::titolo($p);

            return [
                'numero' => (int) $p->numero,
                'titolo' => $titolo,
                'breve' => Str::limit($titolo, 40, '…'),
                'riservato' => $titolo !== trim((string) $p->testo),
                'documenti' => [],
                'segnalazione' => null,
            ];
        })->values()->all();
    }

    /** @return Collection<int, PuntoDellOrdineDelGiorno> */
    private static function puntiVisibili(Assemblea $a, ?ConvocatoDellAssemblea $convocato): Collection
    {
        $suoi = array_map('intval', (array) ($convocato?->punti ?? []));

        return $a->punti->filter(fn (PuntoDellOrdineDelGiorno $p) => $suoi === [] || in_array((int) $p->numero, $suoi, true))->values();
    }

    private static function titolo(PuntoDellOrdineDelGiorno $p): string
    {
        $frase = trim((string) $p->testo_pubblico);

        return $frase !== '' ? $frase : AvvisoInBacheca::rigaNeutra($p);
    }

    /**
     * La convocazione della persona (`ConvocazioneDellaPersona`): il mezzo, il giorno della spedizione, la consegna e il suo avviso; `null` se l'invio non è
     * ancora partito o lo studio non l'ha registrato.
     *
     * @param  array<int, true>  $avvisi  gli invii con il PDF
     * @return array<string, mixed>|null
     */
    private static function convocazione(Assemblea $a, ?ConvocatoDellAssemblea $convocato, ?RegistroInvio $invio, array $avvisi): ?array
    {
        if ($convocato === null || $invio === null || ! in_array($invio->stato, [RegistroInvio::STATO_INVIATA, RegistroInvio::STATO_SPEDITA], true)) {
            return null;
        }
        $mezzo = $convocato->mezzo?->value ?? ($invio->dati['mezzo'] ?? ($invio->canale === 'pec' ? 'pec' : null));
        $spedita = $invio->canale === 'pec' ? TestoDelPortale::giorno($invio->emesso_il)
            : (($invio->dati['spedizione']['data'] ?? null) ?: $invio->ricevuta_il?->format('Y-m-d') ?? TestoDelPortale::giorno($invio->emesso_il));
        if ($mezzo === null || $spedita === null) {
            return null;
        }
        $consegnata = $invio->esito === RegistroInvio::ESITO_CONSEGNATA;
        $quando = $invio->ricevuta_il?->format('Y-m-d') ?? $invio->esito_il?->format('Y-m-d');

        return [
            'mezzo' => (string) $mezzo,
            'spedita' => (string) $spedita,
            'consegnata_il' => $consegnata ? $quando : null,
            'consegnata_alle' => $consegnata && $mezzo === 'pec' ? $invio->esito_il?->format('H:i') : null,
            'avviso_url' => isset($avvisi[(int) $invio->id]) ? route('user.assemblee.avviso', $a->id) : null,
        ];
    }

    /**
     * I passi della strada: convocata, poi svolta e verbale; o convocata e annullata; o convocata e deserta. Il giorno c'è quando il passo è fatto.
     *
     * @param  array<string, mixed>|null  $convocazione
     * @return list<array{chiave: string, giorno: string|null, fatto: bool}>
     */
    private static function passi(Assemblea $a, string $stato, string $giorno, ?array $convocazione, ?VerbaleDellAssemblea $verbale): array
    {
        $passi = [['chiave' => 'convocata', 'giorno' => $convocazione['spedita'] ?? null, 'fatto' => true]];

        return match ($stato) {
            'annullata' => [...$passi, ['chiave' => 'annullata', 'giorno' => TestoDelPortale::giorno($a->annullata_il), 'fatto' => true]],
            'deserta' => [...$passi, ['chiave' => 'deserta', 'giorno' => $giorno, 'fatto' => true]],
            'tenuta' => [...$passi, ['chiave' => 'svolta', 'giorno' => $giorno, 'fatto' => true], ['chiave' => 'verbale', 'giorno' => null, 'fatto' => false]],
            'chiusa' => [...$passi, ['chiave' => 'svolta', 'giorno' => $giorno, 'fatto' => true],
                ['chiave' => 'verbale', 'giorno' => TestoDelPortale::giorno($verbale?->registrato_il), 'fatto' => true]],
            default => [...$passi, ['chiave' => 'svolta', 'giorno' => null, 'fatto' => false], ['chiave' => 'verbale', 'giorno' => null, 'fatto' => false]],
        };
    }

    // ── «Tu» ────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Prima della riunione: com'è la sua delega. `null` quando la delega dal portale è spenta e non ce n'è una sua.
     *
     * @param  Collection<int, DelegaDellAssemblea>  $deleghe  le sue valide o rifiutate, dalla più recente
     * @return array{come: string, delegato: string|null}|null
     */
    private static function tuNellaDelega(Assemblea $a, Collection $deleghe, bool $modificabile): ?array
    {
        $efficace = self::delegaEfficace($deleghe);
        if ($efficace === null) {
            return $a->deleghe_dal_portale ? ['come' => 'non_data', 'delegato' => null] : null;
        }

        return ['come' => $efficace->stato === StatoDelega::VALIDA ? 'delega' : 'non_accettata', 'delegato' => (string) $efficace->delegato_nome];
    }

    /** La delega che conta per la persona: la valida più recente; altrimenti la rifiutata più recente. @param Collection<int, DelegaDellAssemblea> $deleghe */
    private static function delegaEfficace(Collection $deleghe): ?DelegaDellAssemblea
    {
        return $deleghe->first(fn (DelegaDellAssemblea $d) => $d->stato === StatoDelega::VALIDA) ?? $deleghe->first();
    }

    /**
     * Dopo la riunione, dal verbale nel portale: in sala o in collegamento (con l'ora d'ingresso), per delega, assente. **Se il delegante è entrato in sala vale la
     * sua presenza**, non la delega (a differenza della scheda dello studio, che dice «Per delega» comunque). `null` se la sala non si è mai aperta.
     *
     * Le sedute andate deserte non contano: chi era entrato alla prima convocazione, aperta e poi deserta dopo l'appello, e non alla seconda, non era alla
     * riunione che si è tenuta.
     *
     * @return array{come: string, delegato: string|null, dalle: string|null}|null
     */
    private static function comeEri(Assemblea $a, Anagrafica $persona): ?array
    {
        $tenute = $a->sedute->reject(fn (SedutaDellAssemblea $s) => $s->esito === EsitoSeduta::DESERTA);
        $sedute = $tenute->pluck('id')->all();
        $presenza = PresenzaInSala::query()->whereIn('seduta_id', $sedute)->where('anagrafica_id', $persona->id)->orderBy('entrata_il')->first();
        if ($presenza !== null) {
            return ['come' => $presenza->come?->value ?? 'in_sala', 'delegato' => null, 'dalle' => TestoDelPortale::ora($presenza->entrata_il)];
        }
        $insieme = PresenzaInSala::query()->whereIn('seduta_id', $sedute)->whereNotNull('insieme')->orderBy('entrata_il')->get()
            ->first(fn (PresenzaInSala $p) => in_array((int) $persona->id, array_map(fn ($x) => (int) ($x['anagrafica_id'] ?? 0), (array) $p->insieme), true));
        if ($insieme !== null) {
            return ['come' => $insieme->come?->value ?? 'in_sala', 'delegato' => null, 'dalle' => TestoDelPortale::ora($insieme->entrata_il)];
        }
        $delega = DelegaDellAssemblea::query()->where('assemblea_id', $a->id)->where('delegante_anagrafica_id', $persona->id)
            ->where('stato', StatoDelega::VALIDA->value)->orderByDesc('id')->first();
        if ($delega !== null) {
            return ['come' => 'per_delega', 'delegato' => (string) $delega->delegato_nome, 'dalle' => null];
        }

        return $tenute->contains(fn (SedutaDellAssemblea $s) => $s->aperta_il !== null) ? ['come' => 'assente', 'delegato' => null, 'dalle' => null] : null;
    }

    // ── La delega ───────────────────────────────────────────────────────────────────────────────────────────

    /**
     * La delega della persona nella pagina (`DelegaDellaPersona`); `null` quando «Deleghe dal portale» è spento e lei non ne ha una. `chiusa` dice perché non
     * si cambia più ({@see DelegheDellAssemblea::chiusaDalPortale()}), e la pagina ne sceglie la frase. «Scarica la delega» porta l'id della delega mostrata:
     * il file caricato di quella firmata a mano, o il PDF di quella firmata con l'accesso (decisione 1541). «Scarica da firmare» (`modulo_url`) è la delega
     * intestata da firmare a mano, finché la delega si dà; le firme sono le due, o solo «a mano» se lo studio l'ha scelto (`deleghe_solo_a_mano`).
     * `email_al_delegato` dice se al delegato è partita l'email con la delega; quando non è partita, `nel_portale_del_delegato` dice se lui la trova nel suo
     * portale, in «Rappresenti anche» (decisione 1554 (2): Gallo ha spento «Aggiornamento delega», e la card di Rita non dice «Mandata per email»). La
     * delega che nasce da decidere dal presidente non parte al delegato e non tiene l'indirizzo ({@see DelegheDellAssemblea::dalPortale()}): né l'una né
     * l'altra.
     *
     * @param  array<string, mixed>  $l
     * @return array<string, mixed>|null
     */
    private static function delegaDellaPagina(Assemblea $a, array $l): ?array
    {
        $efficace = self::delegaEfficace($l['deleghe']);
        if ($efficace === null && (! $a->deleghe_dal_portale || $l['stato'] !== 'convocata')) {
            return null;
        }
        $numeri = $a->punti->pluck('numero', 'id');
        $valida = $l['deleghe']->first(fn (DelegaDellAssemblea $d) => $d->stato === StatoDelega::VALIDA);
        $quinto = $efficace !== null && $efficace->stato === StatoDelega::RIFIUTATA
            && (($efficace->dati['quinto']['oltre'] ?? false) || isset($efficace->dati['quinto_all_apertura']));

        return [
            'stato' => match (true) {
                $efficace === null => 'non_data',
                $efficace->stato === StatoDelega::VALIDA => 'ricevuta',
                default => 'non_accettata',
            },
            'modificabile' => $l['modificabile'],
            'chiusa' => $l['chiusa'],
            'firme' => $a->deleghe_solo_a_mano ? ['mano'] : ['accesso', 'mano'],
            'mandata_il' => $efficace === null ? null : self::mandataIl($efficace),
            'delegato' => $efficace?->delegato_nome,
            'punti' => $efficace === null || $efficace->punti === null ? null
                : collect((array) $efficace->punti)->map(fn ($id) => $numeri->get((int) $id))->filter()->map(fn ($n) => (int) $n)->sort()->values()->all(),
            'firma' => $efficace === null ? null : self::firmaDi($efficace),
            'motivo' => $efficace?->stato === StatoDelega::RIFIUTATA ? ($quinto ? 'quinto' : 'altro') : null,
            'delega_url' => $efficace !== null && ($efficace->documento_id !== null || DelegaInPdf::conAccesso($efficace))
                ? route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $efficace->id]) : null,
            'modulo_url' => $l['modificabile'] ? route('user.assemblee.delega.modulo', $a->id) : null,
            'email_al_delegato' => $efficace !== null && filled($efficace->dati['email_al_delegato'] ?? null),
            'nel_portale_del_delegato' => $efficace !== null && ! filled($efficace->dati['email_al_delegato'] ?? null)
                && self::laTrovaNelPortale($a, $efficace),
            'manda_url' => route('user.assemblee.delega.store', $a->id),
            'revoca_url' => $valida !== null && $l['modificabile'] ? route('user.assemblee.delega.destroy', $a->id) : null,
            'cerca_url' => route('user.assemblee.delegabili', $a->id),
        ];
    }

    /**
     * Il delegato trova la delega nel suo portale, in «Rappresenti anche»: vale e non aspetta la decisione del presidente ({@see delegheRicevute()}), ed è di
     * un condòmino con l'account che vede l'assemblea.
     */
    public static function laTrovaNelPortale(Assemblea $a, DelegaDellAssemblea $d): bool
    {
        return $d->stato === StatoDelega::VALIDA && ! self::daDecidere($d) && self::paginaDelDelegato($a, $d) !== null;
    }

    /** `AAAA-MM-GG HH:MM`: quando l'ha mandata dal portale; per una di carta, il giorno in cui lo studio l'ha ricevuta. */
    private static function mandataIl(DelegaDellAssemblea $d): string
    {
        if ($d->arrivata_come === ArrivoDellaDelega::PORTALE) {
            return (string) DateHelper::istanteUtente($d->created_at, 'Y-m-d H:i');
        }

        return ($d->ricevuta_il?->format('Y-m-d') ?? TestoDelPortale::giorno($d->created_at)) . ' 00:00';
    }

    /** La firma: dal portale quella scelta; una delega di carta dello studio è firmata a mano. */
    private static function firmaDi(DelegaDellAssemblea $d): string
    {
        return in_array($d->dati['firma'] ?? null, ['accesso', 'mano'], true) ? (string) $d->dati['firma'] : 'mano';
    }

    /**
     * «Rappresenti anche»: le deleghe valide che la persona ha ricevuto come delegato, con il solo nome di chi gliel'ha data e la sua scala. Quelle oltre il
     * quinto ancora da decidere non contano finché non le accetta il presidente. Il file si scarica solo per quelle date dal portale (il file caricato, o il
     * PDF della firma con l'accesso): la scansione di una delega di carta è dello studio, e può portare il documento di chi delega.
     *
     * @return list<array<string, mixed>>
     */
    private static function delegheRicevute(Assemblea $a, Anagrafica $persona): array
    {
        $numeri = $a->punti->pluck('numero', 'id');

        return self::ricevute($a, $persona)->get()
            ->reject(fn (DelegaDellAssemblea $d) => self::daDecidere($d))
            ->map(fn (DelegaDellAssemblea $d) => [
                'id' => (int) $d->id,
                'delegante' => (string) $d->delegante_nome,
                'scala' => self::scalaDelleUnita((array) $d->unita),
                'punti' => $d->punti === null ? null
                    : collect((array) $d->punti)->map(fn ($id) => $numeri->get((int) $id))->filter()->map(fn ($n) => (int) $n)->sort()->values()->all(),
                'dal' => $d->ricevuta_il?->format('Y-m-d') ?? (string) TestoDelPortale::giorno($d->created_at),
                'firma' => self::firmaDi($d),
                'delega_url' => $d->arrivata_come === ArrivoDellaDelega::PORTALE && ($d->documento_id !== null || DelegaInPdf::conAccesso($d))
                    ? route('user.assemblee.delega.file', ['assemblea' => $a->id, 'delega' => $d->id]) : null,
            ])->values()->all();
    }

    /** Le deleghe valide che la persona ha ricevuto da delegato, dalla prima. @return Builder<DelegaDellAssemblea> */
    private static function ricevute(Assemblea $a, Anagrafica $persona): Builder
    {
        return DelegaDellAssemblea::query()->where('assemblea_id', $a->id)->where('delegato_anagrafica_id', $persona->id)
            ->where('stato', StatoDelega::VALIDA->value)->orderBy('id');
    }

    /** Oltre il quinto con «Decide il presidente», e il presidente non ha ancora deciso: per il delegato non c'è. */
    private static function daDecidere(DelegaDellAssemblea $d): bool
    {
        return ($d->dati['da_decidere'] ?? false) && ! isset($d->dati['decisa_il']);
    }

    /**
     * «scala A», dalla prima unità con una scala; `null` senza.
     *
     * @param  array<int, mixed>  $unita  gli id delle unità, o le unità del convocato con `immobile_id`
     */
    private static function scalaDelleUnita(array $unita): ?string
    {
        $ids = collect($unita)->map(fn ($u) => (int) (is_array($u) ? ($u['immobile_id'] ?? 0) : $u))->filter()->all();
        if ($ids === []) {
            return null;
        }
        $nome = Immobile::query()->whereIn('id', $ids)->whereNotNull('scala_id')->orderBy('id')->with('scala:id,name')->get()
            ->map(fn (Immobile $i) => trim((string) preg_replace('/^scala\b\s*/iu', '', trim((string) $i->scala?->name))))->first(fn ($n) => $n !== '');

        return $nome === null ? null : 'scala ' . $nome;
    }

    /**
     * I convocati a cui si può dare la delega, per la ricerca della finestra: la stessa assemblea, senza chi cerca e senza l'amministratore, al più dieci, in
     * ordine di cognome (il nome è scritto «Cognome Nome»). Le lettere scritte (almeno tre) si dividono in parole, e ognuna deve essere l'inizio di una parola
     * del nome, senza badare a maiuscole e accenti: «De Luca», «Gallo Enzo» ed «Enzo Gallo» trovano. Cerca fra tutti i convocati, anche quelli a cui la
     * lettera non è ancora partita ({@see DelegaInPdf::convocati()}); un inquilino non convocato non c'è, e la finestra porta a «Un'altra persona». `email`
     * dice se la delega gli parte per email, senza dire l'indirizzo: lo studio ha il suo indirizzo e, se ha l'account, la sua voce «Aggiornamento delega» è
     * accesa (decisione 1554 (2)); così la finestra non promette un'email che non parte.
     *
     * @return list<array{id: int, nome: string, scala: string|null, email: bool}>
     */
    public static function delegabili(User $user, Assemblea $assemblea, string $cerca): array
    {
        $parole = array_values(array_filter(explode(' ', self::normale($cerca))));
        if (mb_strlen(implode('', $parole)) < 3 || $user->anagrafica === null) {
            return [];
        }
        $trovati = collect(app(DelegaInPdf::class)->convocati($assemblea))
            ->filter(fn (array $v) => (int) $v['anagrafica_id'] !== (int) $user->anagrafica->id)
            ->filter(function (array $v) use ($parole) {
                $suo = explode(' ', self::normale((string) $v['nome']));
                foreach ($parole as $parola) {
                    if (! collect($suo)->contains(fn (string $s) => str_starts_with($s, $parola))) {
                        return false;
                    }
                }

                return true;
            })
            ->sortBy(fn (array $v) => mb_strtolower((string) $v['nome']))->values();

        $righe = [];
        foreach ($trovati as $v) {
            if (DelegheDellAssemblea::eLAmministratore((string) $v['nome'], (int) $v['anagrafica_id'])) {
                continue;
            }
            $righe[] = ['id' => (int) $v['anagrafica_id'], 'nome' => (string) $v['nome'], 'scala' => self::scalaDelleUnita((array) $v['unita']),
                'email' => self::emailDellaDelega((int) $v['anagrafica_id'])['email'] !== null];
            if (count($righe) === 10) {
                break;
            }
        }

        return $righe;
    }

    /**
     * A chi parte l'email della delega quando il delegato è un condòmino (decisione 1554 (2), che cambia la 1541 (5)). `email`: l'indirizzo che lo studio ha
     * per lui, quello del suo account o, senza account, quello dell'anagrafica; al condòmino con l'account solo se ha accesa la voce «Aggiornamento delega»
     * degli avvisi (`MEETING_PROXY`, nell'essenziale e accesa di serie: decisione 1479); `null` se non parte. `account`: l'account la cui voce decide, quando
     * l'indirizzo è il suo; la revoca la rilegge ({@see emailDellaRevoca()}). Se lo studio non ha un indirizzo, vale quello scritto da chi delega
     * (`$scritta`), che parte sempre, come per un'altra persona.
     *
     * Il caso: Enzo Gallo ha spento «Aggiornamento delega» e Rita Colombo gli dà la delega; l'email va solo allo studio, e Gallo la trova nel portale, in
     * «Rappresenti anche». Se Rita scrive a mano «Enzo Gallo» con un indirizzo, la delega è di Gallo e vale lo stesso la sua voce.
     *
     * @return array{email: ?string, account: ?int}
     */
    private static function emailDellaDelega(int $anagraficaId, ?string $scritta = null): array
    {
        $anagrafica = Anagrafica::query()->find($anagraficaId);
        $chi = $anagrafica === null ? null : DestinatariDelPortale::degliAccount([$anagrafica])->first();
        $email = trim((string) ($chi?->email ?? ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['email' => filled($scritta) ? (string) $scritta : null, 'account' => null];
        }
        if (! $chi instanceof User) {
            return ['email' => $email, 'account' => null];
        }

        return ['email' => self::vuoleLaDelega((int) $chi->id) ? $email : null, 'account' => (int) $chi->id];
    }

    /** La voce «Aggiornamento delega» del delegato con l'account, letta a ogni email: la sua scelta salvata, o l'essenziale di serie (1479). */
    private static function vuoleLaDelega(int $utenteId): bool
    {
        return PreferenzeDegliAvvisi::accesa($utenteId, NotificationType::MEETING_PROXY->value);
    }

    /**
     * A chi dire che la delega non vale più (revocata, o sostituita da una delega a un altro): l'indirizzo a cui era partita, se era partita; al condòmino
     * con l'account solo se la voce «Aggiornamento delega» è ancora accesa (1554 (2)). Gallo riceve la delega, poi spegne la voce: la revoca non gli arriva.
     * Un indirizzo scritto da chi delega la riceve sempre. `null` se non si scrive a nessuno.
     */
    private static function emailDellaRevoca(DelegaDellAssemblea $delega): ?string
    {
        $email = $delega->dati['email_al_delegato'] ?? null;
        if (! filled($email)) {
            return null;
        }
        $account = $delega->dati['account_del_delegato'] ?? null;

        return $account === null || self::vuoleLaDelega((int) $account) ? (string) $email : null;
    }

    /**
     * «Dai la delega» (POST): i controlli del portale con le sue parole sui campi della finestra, poi il servizio delle deleghe. Ritorna la delega scritta:
     * `RIFIUTATA` oltre il quinto con «Rifiuta», che la pagina dice «non accettata».
     *
     * @param  array<string, mixed>  $dati  {@see \App\Http\Requests\Portale\DelegaDalPortaleRequest}
     */
    public static function dai(User $user, Assemblea $assemblea, array $dati, ?UploadedFile $file): DelegaDellAssemblea
    {
        $persona = $user->anagrafica;
        abort_if($persona === null, 404);
        if ($perche = DelegheDellAssemblea::chiusaDalPortale($assemblea)) {
            throw ValidationException::withMessages(['delega' => DelegheDellAssemblea::erroreDelPortale($perche)]);
        }
        $convocato = ConvocatoDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('anagrafica_id', $persona->id)->firstOrFail();
        $assemblea->loadMissing('punti');

        // Chi riceve la delega: un convocato (anche a cui la lettera non è ancora partita), o un'altra persona con nome e cognome.
        $completo = null;
        $convocati = collect(app(DelegaInPdf::class)->convocati($assemblea));
        // L'email al delegato: l'indirizzo e l'account la cui voce decide ({@see emailDellaDelega()}).
        $avviso = ['email' => null, 'account' => null];
        if ($dati['a_chi'] === 'condomino') {
            $scelto = $convocati->first(fn (array $v) => (int) $v['anagrafica_id'] === (int) $dati['condomino_id']);
            if ($scelto === null) {
                throw ValidationException::withMessages(['condomino_id' => __('portale.delega.errori.condomino')]);
            }
            if ((int) $scelto['anagrafica_id'] === (int) $persona->id) {
                throw ValidationException::withMessages(['condomino_id' => __('portale.delega.errori.te_stesso')]);
            }
            if (DelegheDellAssemblea::eLAmministratore((string) $scelto['nome'], (int) $scelto['anagrafica_id'])) {
                throw ValidationException::withMessages(['condomino_id' => __('portale.delega.errori.amministratore')]);
            }
            $delegato = ['anagrafica_id' => (int) $scelto['anagrafica_id']];
            $avviso = self::emailDellaDelega((int) $scelto['anagrafica_id']);
        } else {
            $nome = trim((string) preg_replace('/\s+/u', ' ', (string) ($dati['nome'] ?? '')));
            $cognome = trim((string) preg_replace('/\s+/u', ' ', (string) ($dati['cognome'] ?? '')));
            if ($nome === '' || $cognome === '') {
                throw ValidationException::withMessages(['nome' => __('portale.delega.errori.nome')]);
            }
            // Scritto «Nome Cognome» o «Cognome Nome», con o senza maiuscole e accenti: si confronta nei due modi.
            $scritti = [self::normale($nome . ' ' . $cognome), self::normale($cognome . ' ' . $nome)];
            $completo = $nome . ' ' . $cognome;
            // Un convocato con quel nome è quel condòmino, scelto a mano invece che dall'elenco: la delega va a lui, così il quinto, l'apertura della sala e
            // «Rappresenti anche» la contano con le altre sue. Con più convocati con lo stesso nome non si indovina: si sceglie dall'elenco.
            $uguali = $convocati->filter(fn (array $v) => in_array(self::normale((string) $v['nome']), $scritti, true))
                ->unique(fn (array $v) => (int) $v['anagrafica_id'])->values();
            if ($uguali->count() > 1) {
                throw ValidationException::withMessages(['nome' => __('portale.delega.errori.omonimi')]);
            }
            $condomino = $uguali->first();
            $idCondomino = $condomino === null ? null : (int) $condomino['anagrafica_id'];
            if ($idCondomino === (int) $persona->id || in_array(self::normale((string) $persona->nome), $scritti, true)) {
                throw ValidationException::withMessages(['nome' => __('portale.delega.errori.te_stesso')]);
            }
            if (DelegheDellAssemblea::eLAmministratore($completo, $idCondomino)) {
                throw ValidationException::withMessages(['nome' => __('portale.delega.errori.amministratore')]);
            }
            $delegato = $idCondomino !== null ? ['anagrafica_id' => $idCondomino] : ['nome' => $completo];
            // L'email scritta nella finestra vale per l'altra persona, e parte sempre; se è un condòmino, quella che lo studio ha già, con la sua voce.
            $scritta = trim((string) ($dati['email'] ?? ''));
            $avviso = $idCondomino !== null ? self::emailDellaDelega($idCondomino, $scritta !== '' ? $scritta : null)
                : ['email' => $scritta !== '' ? $scritta : null, 'account' => null];
        }

        // I punti: numeri del contratto da tradurre negli id, solo fra quelli che la persona vede; «tutti» vale per quelli che vede.
        $visibili = self::puntiVisibili($assemblea, $convocato);
        $tutti = (bool) ($dati['tutti_i_punti'] ?? false);
        if ($tutti) {
            $punti = $visibili->count() === $assemblea->punti->count() ? [] : $visibili->pluck('id')->map(fn ($id) => (int) $id)->all();
            $numeri = null;
        } else {
            $numeri = collect((array) ($dati['punti'] ?? []))->map(fn ($n) => (int) $n)->unique()->sort()->values();
            $scelti = $visibili->filter(fn (PuntoDellOrdineDelGiorno $p) => $numeri->contains((int) $p->numero));
            if ($numeri->isEmpty() || $scelti->count() !== $numeri->count()) {
                throw ValidationException::withMessages(['punti' => __('portale.delega.errori.punti')]);
            }
            $punti = $scelti->pluck('id')->map(fn ($id) => (int) $id)->all();
            $numeri = $numeri->all();
        }

        $firma = (string) ($dati['firma'] ?? '');
        if ($firma === 'mano' && $file === null) {
            throw ValidationException::withMessages(['file' => __('portale.delega.errori.file')]);
        }

        // La delega di prima, se c'è: con una delega a un'altra persona non vale più, e chi l'aveva ricevuta per email lo sa.
        $prima = DelegaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('delegante_anagrafica_id', $persona->id)
            ->where('stato', StatoDelega::VALIDA->value)->orderByDesc('id')->first();

        try {
            $delega = app(DelegheDellAssemblea::class)->dalPortale($assemblea, [
                'delegante_anagrafica_id' => (int) $persona->id,
                'delegato' => $delegato,
                'punti' => $punti,
            ], $firma, ['a_chi' => (string) $dati['a_chi'], 'tutti_i_punti' => $tutti, 'punti' => $numeri]
                + ($completo !== null ? ['nome' => $completo] : []), $user, $firma === 'mano' ? $file : null,
                ['email_al_delegato' => $avviso['email'], 'account_del_delegato' => $avviso['account']]);
        } catch (ValidationException $e) {
            // Ciò che il servizio dello studio rifiuta, con le parole del portale sul campo della finestra.
            $errori = $e->errors();
            throw ValidationException::withMessages(match (true) {
                isset($errori['scansione']) => ['file' => __('portale.delega.errori.file')],
                isset($errori['delega']) => ['delega' => $errori['delega'][0]],
                isset($errori['firma']) => ['firma' => $errori['firma'][0]],
                default => ['delega' => __('portale.delega.errori.generico')],
            });
        }

        self::avvisaDellaDelega($assemblea, $delega, $prima);

        return $delega;
    }

    /**
     * Le email della delega data (decisione 1541), a gesto chiuso: al delegato quando la delega vale (non oltre il quinto, non da decidere) e c'è il suo
     * indirizzo, con la delega allegata; allo studio sempre; a chi aveva la delega di prima, se l'aveva ricevuta per email e ora va a un altro. Al condòmino
     * con l'account, l'una e l'altra solo con la sua voce «Aggiornamento delega» accesa (decisione 1554 (2), {@see emailDellaDelega()}). Un'email che non
     * parte non ferma la delega: resta nel registro dello studio, e l'errore nel log.
     */
    private static function avvisaDellaDelega(Assemblea $assemblea, DelegaDellAssemblea $delega, ?DelegaDellAssemblea $prima): void
    {
        $valida = $delega->stato === StatoDelega::VALIDA && ! ($delega->dati['da_decidere'] ?? false);
        // La delega di prima è sostituita quando la nuova nasce valida, anche da decidere dal presidente: chi l'aveva ricevuta non la porta più in sala.
        $prima?->refresh();
        if ($prima !== null && $prima->stato === StatoDelega::REVOCATA
            && DelegheDellAssemblea::chiDelDelegato($prima->delegato_anagrafica_id, $prima->delegato_nome)
                !== DelegheDellAssemblea::chiDelDelegato($delega->delegato_anagrafica_id, $delega->delegato_nome)
            && ($aChiLaAveva = self::emailDellaRevoca($prima)) !== null) {
            self::manda($aChiLaAveva, new DelegaDalPortaleNotification($prima, DelegaDalPortaleNotification::AL_DELEGATO,
                DelegaDalPortaleNotification::REVOCATA));
        }
        if ($valida && filled($delega->dati['email_al_delegato'] ?? null)) {
            self::manda((string) $delega->dati['email_al_delegato'], new DelegaDalPortaleNotification($delega, DelegaDalPortaleNotification::AL_DELEGATO,
                DelegaDalPortaleNotification::DATA, self::paginaDelDelegato($assemblea, $delega)));
        }
        self::avvisaLoStudio($assemblea, new DelegaDalPortaleNotification($delega, DelegaDalPortaleNotification::ALLO_STUDIO, DelegaDalPortaleNotification::DATA,
            self::paginaDelloStudio($assemblea)));
    }

    /** La pagina dell'assemblea nel portale del delegato, se è un condòmino con l'account che la vede; altrimenti nessun pulsante. */
    private static function paginaDelDelegato(Assemblea $assemblea, DelegaDellAssemblea $delega): ?string
    {
        $utente = $delega->delegato_anagrafica_id === null ? null
            : User::query()->whereKey(Anagrafica::query()->whereKey($delega->delegato_anagrafica_id)->value('user_id'))->first();
        if ($utente === null || ! self::visibili($utente)->whereKey($assemblea->id)->exists()) {
            return null;
        }

        return route('user.assemblee.show', $assemblea->id);
    }

    private static function paginaDelloStudio(Assemblea $assemblea): ?string
    {
        return Route::has('admin.gestionale.assemblee.show')
            ? route('admin.gestionale.assemblee.show', [$assemblea->condominio_id, $assemblea->id]) : null;
    }

    private static function manda(string $email, DelegaDalPortaleNotification $avviso): void
    {
        try {
            Notification::route('mail', $email)->notify($avviso);
        } catch (\Throwable $e) {
            Log::error('AssembleeDelPortale: l\'email della delega ' . $avviso->delega->id . ' non è partita: ' . $e->getMessage());
        }
    }

    /** Allo studio: chi gestisce le assemblee, non sospeso, con l'email. */
    private static function avvisaLoStudio(Assemblea $assemblea, DelegaDalPortaleNotification $avviso): void
    {
        try {
            $chi = User::permission(Permission::MANAGE_ASSEMBLEE->value)->whereNull('suspended_at')->whereNotNull('email')->where('email', '!=', '')->get()
                ->reject(fn (User $u) => AccessoAlRegistro::eDelPortale($u));
            if ($chi->isNotEmpty()) {
                Notification::send($chi, $avviso);
            }
        } catch (\Throwable $e) {
            Log::error('AssembleeDelPortale: l\'email allo studio per la delega ' . $avviso->delega->id . ' non è partita: ' . $e->getMessage());
        }
    }

    /**
     * «Revoca» (DELETE): ritira la sua delega valida, anche quella di carta, finché si può; il motivo lo scrive il programma. Come per «Dai la delega», il
     * controllo si rifà con la riga dell'assemblea bloccata: una revoca che arriva mentre la sala si apre non passa dopo l'apertura.
     */
    public static function revoca(User $user, Assemblea $assemblea): void
    {
        $persona = $user->anagrafica;
        abort_if($persona === null, 404);
        $revocata = DB::transaction(function () use ($user, $assemblea, $persona) {
            $adesso = Assemblea::query()->whereKey($assemblea->id)->lockForUpdate()->firstOrFail();
            if (($perche = DelegheDellAssemblea::chiusaDalPortale($adesso)) !== null) {
                throw ValidationException::withMessages(['delega' => DelegheDellAssemblea::erroreDelPortale($perche)]);
            }
            $delega = DelegaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('delegante_anagrafica_id', $persona->id)
                ->where('stato', StatoDelega::VALIDA->value)->orderByDesc('id')->first();
            if ($delega === null) {
                throw ValidationException::withMessages(['delega' => __('portale.delega.errori.niente')]);
            }
            app(DelegheDellAssemblea::class)->revoca($adesso, $delega, self::MOTIVO_DELLA_REVOCA, $user, CarbonImmutable::now());

            return $delega->refresh();
        });

        // Le email della revoca (decisione 1541): al delegato, se aveva ricevuto la delega per email e, con l'account, ha ancora la voce accesa (1554 (2));
        // allo studio sempre.
        $alDelegato = self::emailDellaRevoca($revocata);
        if ($alDelegato !== null) {
            self::manda($alDelegato, new DelegaDalPortaleNotification($revocata, DelegaDalPortaleNotification::AL_DELEGATO,
                DelegaDalPortaleNotification::REVOCATA));
        }
        self::avvisaLoStudio($assemblea, new DelegaDalPortaleNotification($revocata, DelegaDalPortaleNotification::ALLO_STUDIO,
            DelegaDalPortaleNotification::REVOCATA, self::paginaDelloStudio($assemblea)));
    }

    // ── I file ──────────────────────────────────────────────────────────────────────────────────────────────

    /** Il PDF dell'avviso della persona: il documento del suo invio. `null` se non c'è. */
    public static function avviso(User $user, Assemblea $assemblea): ?Documento
    {
        $convocato = ConvocatoDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('anagrafica_id', $user->anagrafica?->id)->first();
        $invio = $convocato?->invio_id === null ? null : RegistroInvio::query()->find($convocato->invio_id);
        if ($invio === null || ! isset($invio->dati['documento_id'])) {
            return null;
        }
        $documento = Documento::query()->whereKey((int) $invio->dati['documento_id'])->where('documentable_type', RegistroInvio::class)
            ->where('documentable_id', $invio->id)->first();

        return $documento !== null && app(ArchivioDocumenti::class)->esiste($documento->path) ? $documento : null;
    }

    /**
     * La delega con il suo file: firmata a mano (il file caricato) o con l'accesso (il suo PDF). Con `$id` (l'indirizzo della pagina lo porta sempre): una
     * delega della persona, valida o rifiutata, o una che ha ricevuto da delegato con le regole di «Rappresenti anche» (valida, data dal portale, non più da
     * decidere). Senza: la delega che la pagina mostra alla persona (la valida più recente, altrimenti la rifiutata più recente). Di nessun altro. `null` se
     * non c'è o non ha file. Il file lo dà {@see DelegaInPdf::fileDi()}.
     */
    public static function delegaDelFile(User $user, Assemblea $assemblea, ?int $id = null): ?DelegaDellAssemblea
    {
        $persona = $user->anagrafica;
        if ($persona === null) {
            return null;
        }
        $sue = fn () => DelegaDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('delegante_anagrafica_id', $persona->id)
            ->whereIn('stato', [StatoDelega::VALIDA->value, StatoDelega::RIFIUTATA->value])->orderByDesc('id');
        if ($id === null) {
            $delega = self::delegaEfficace($sue()->get());
        } else {
            $delega = $sue()->whereKey($id)->first();
            if ($delega === null) {
                $ricevuta = self::ricevute($assemblea, $persona)->whereKey($id)->where('arrivata_come', ArrivoDellaDelega::PORTALE->value)->first();
                $delega = $ricevuta !== null && ! self::daDecidere($ricevuta) ? $ricevuta : null;
            }
        }

        return $delega !== null && ($delega->documento_id !== null || DelegaInPdf::conAccesso($delega)) ? $delega : null;
    }

    /** Il documento conservato della delega ({@see delegaDelFile()}), se c'è e il file esiste. */
    public static function fileDellaDelega(User $user, Assemblea $assemblea, ?int $id = null): ?Documento
    {
        $delega = self::delegaDelFile($user, $assemblea, $id);
        $documento = $delega?->documento_id === null ? null : Documento::query()->find($delega->documento_id);

        return $documento !== null && app(ArchivioDocumenti::class)->esiste($documento->path) ? $documento : null;
    }

    /** «Scarica da firmare»: la delega intestata alla persona, finché la delega si dà dal portale; `null` altrimenti. */
    public static function moduloDaFirmare(User $user, Assemblea $assemblea): ?string
    {
        if ($user->anagrafica === null || DelegheDellAssemblea::chiusaDalPortale($assemblea) !== null) {
            return null;
        }

        return app(DelegaInPdf::class)->daFirmare($assemblea, (int) $user->anagrafica->id);
    }

    /** Il verbale registrato e pubblicato nel portale per questa assemblea. `null` se lo studio non l'ha pubblicato. */
    public static function verbaleNelPortale(Assemblea $assemblea): ?VerbaleDellAssemblea
    {
        return VerbaleDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('stato', StatoVerbale::REGISTRATO->value)
            ->whereNotNull('nel_portale_dal')->whereNotNull('documento_id')->orderByDesc('id')->first();
    }

    /** La persona è convocata solo per alcuni punti (`assemblee_convocati.punti`, come il conduttore per il riscaldamento): la copia intera non è per lei. */
    public static function soloAlcuniPunti(User $user, Assemblea $assemblea): bool
    {
        $convocato = ConvocatoDellAssemblea::query()->where('assemblea_id', $assemblea->id)->where('anagrafica_id', $user->anagrafica?->id)->first();
        $assemblea->loadMissing('punti');

        return self::perAlcuniPunti($assemblea, $convocato);
    }

    private static function perAlcuniPunti(Assemblea $a, ?ConvocatoDellAssemblea $convocato): bool
    {
        return self::puntiVisibili($a, $convocato)->count() < $a->punti->count();
    }

    /**
     * La copia registrata nella pagina (`VerbaleNelPortale`): il giorno, il numero, l'impronta accorciata e i due indirizzi del file. Chi è convocato solo per
     * alcuni punti non ha gli indirizzi (`per_alcuni_punti`): la copia intera parla anche degli altri punti, e la chiede allo studio.
     *
     * @return array<string, mixed>|null
     */
    private static function verbale(Assemblea $a, ?VerbaleDellAssemblea $v, bool $perAlcuniPunti): ?array
    {
        if ($v === null) {
            return null;
        }
        $impronta = self::impronta($v);

        return [
            'registrato_il' => (string) TestoDelPortale::giorno($v->registrato_il),
            'numero' => (string) $v->numero,
            'impronta' => $impronta === '' ? '' : substr($impronta, 0, 4) . '…' . substr($impronta, -4),
            'per_alcuni_punti' => $perAlcuniPunti,
            'apri_url' => $perAlcuniPunti ? null : route('user.assemblee.verbale', ['assemblea' => $a->id, 'come' => 'pdf']),
            'scarica_url' => $perAlcuniPunti ? null : route('user.assemblee.verbale', ['assemblea' => $a->id, 'come' => 'scarica']),
        ];
    }

    /**
     * L'impronta (sha256) della copia registrata, senza rileggere il file a ogni visita. La registrazione la scrive nel lotto della sua riga del registro
     * (`copia.impronta`), e vale finché la copia non è stata sostituita. Dopo una sostituzione, o senza quella riga, si calcola una volta dal file e si tiene
     * in cache per quel file: il percorso cambia quando il file cambia, e con lui la chiave.
     */
    private static function impronta(VerbaleDellAssemblea $v): string
    {
        $documento = $v->documento_id === null ? null : Documento::query()->find($v->documento_id, ['id', 'path']);
        if ($documento === null || (string) $documento->path === '') {
            return '';
        }
        if (! DocumentoVersione::query()->where('documento_id', $documento->id)->exists()) {
            $registrata = RegistroModifica::query()->where('oggetto_tipo', VerbaleNelRegistro::TIPO)->where('oggetto_id', $v->id)->whereNotNull('lotto')
                ->orderByDesc('id')->get(['id', 'lotto'])->map(fn (RegistroModifica $r) => $r->lotto['copia']['impronta'] ?? null)
                ->first(fn ($impronta) => is_string($impronta) && $impronta !== '');
            if ($registrata !== null) {
                return $registrata;
            }
        }
        $chiave = 'portale.verbale.impronta.' . $documento->id . '.' . sha1((string) $documento->path);
        $conservata = Cache::get($chiave);
        if (is_string($conservata) && $conservata !== '') {
            return $conservata;
        }
        $flusso = app(ArchivioDocumenti::class)->esiste($documento->path) ? app(ArchivioDocumenti::class)->disco()->readStream($documento->path) : null;
        if (! is_resource($flusso)) {
            return '';
        }
        $contesto = hash_init('sha256');
        hash_update_stream($contesto, $flusso);
        fclose($flusso);
        $impronta = hash_final($contesto);
        Cache::forever($chiave, $impronta);

        return $impronta;
    }

    // ── Le delibere e «Come c'eri» ──────────────────────────────────────────────────────────────────────────

    /**
     * Le delibere dei punti che la persona vede e com'era lei, **solo con il verbale nel portale**: l'esito dalla delibera del punto, il voto dal verbale registrato
     * ({@see AssembleeDellaPersona::votiPerPunto()}, la lettura della scheda dello studio senza il suo cancello). Una delibera annullata dal giudice o revocata
     * da un'assemblea dopo non mostra più l'esito di allora: l'esito è `annullata` o `revocata`; il voto resta, ed è stata votata lo stesso.
     *
     * @param  array<string, mixed>  $l
     * @return array{delibere: list<array<string, mixed>>, come_c_eri: array<string, mixed>|null}
     */
    private static function delibere(Assemblea $a, array $l, Anagrafica $persona): array
    {
        $voti = AssembleeDellaPersona::votiPerPunto($a, $persona);
        $tu = $l['tu'];
        $assenteInSala = ($tu['come'] ?? null) === 'assente';
        $perDelega = ($tu['come'] ?? null) === 'per_delega';
        $perPunto = Delibera::query()->where('assemblea_id', $a->id)->whereNotNull('esito')->orderBy('votazione')->orderBy('id')->with('punto:id,numero')->get()
            ->groupBy(fn (Delibera $d) => (int) $d->punto?->numero)->map(fn (Collection $d) => $d->first());

        $delibere = [];
        $votati = 0;
        $presente = 0;
        foreach ($l['punti'] as $p) {
            $delibera = $perPunto->get((int) $p['numero']);
            if ($delibera === null) {
                continue;
            }
            $voto = $voti[$p['numero']] ?? null;
            $senzaVoto = $delibera->esito === EsitoDelibera::SENZA_VOTO;
            $assente = ! $senzaVoto && ($voto !== null ? (bool) $voto['assente'] : $assenteInSala);
            if (in_array($delibera->esito, [EsitoDelibera::APPROVATA, EsitoDelibera::APPROVATA_CON_MODIFICHE, EsitoDelibera::RESPINTA], true)) {
                $votati++;
                $presente += $assente ? 0 : 1;
            }
            $delibere[] = [
                'numero' => (int) $p['numero'],
                'titolo' => (string) $p['titolo'],
                'esito' => match (true) {
                    $delibera->annullata_il !== null => 'annullata',
                    $delibera->revocata_il !== null => 'revocata',
                    default => $delibera->esito->value,
                },
                'voto' => $senzaVoto ? null : ($voto['voto'] ?? null),
                'per_delega' => $perDelega,
                'assente' => $assente,
                'nota' => null,
                'segnalazione' => null,
            ];
        }

        return [
            'delibere' => $delibere,
            'come_c_eri' => $tu === null ? null : [
                'presenza' => $tu['come'],
                'dalle' => $tu['dalle'] ?? null,
                'delegato' => $tu['delegato'],
                'punti_votati' => $votati,
                'punti_presente' => $presente,
            ],
        ];
    }

    // ── La Casa ─────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * La prossima assemblea del palazzo scelto per la Casa (`AssembleaNellaCasa`): la prima in arrivo che la persona vede; `null` se non ce n'è. Le frasi si
     * leggono dai file di lingua del portale, nella lingua della persona.
     *
     * @return array<string, mixed>|null
     */
    public static function perLaCasa(Request $request): ?array
    {
        $user = $request->user();
        $scelto = TelaioDelPortale::scelto($request);
        if ($user === null || $scelto === null) {
            return null;
        }
        $a = self::soloInArrivo(self::visibili($user, $scelto))->orderBy('data')->orderBy('id')->with(['sedute', 'punti'])->first();
        if ($a === null) {
            return null;
        }
        $oggi = DateHelper::oggiUtente();
        $l = self::leggi($a, self::contesto(collect([$a]), $user->anagrafica), $oggi);
        $giorno = CarbonImmutable::parse($l['giorno']);
        $riunione = $l['seconda'] ?? $l['prima'];
        $efficace = self::delegaEfficace($l['deleghe']);
        $delega = match (true) {
            $efficace === null => $a->deleghe_dal_portale ? 'non_data' : null,
            $efficace->stato === StatoDelega::VALIDA => 'data',
            default => 'non_accettata',
        };
        $quanti = count($l['punti']);
        $convocazione = $l['convocazione'];

        return [
            'tipo' => __('portale.assemblee.tipi.' . $a->tipo?->value),
            'giorno' => $giorno->format('d'),
            'mese' => mb_strtoupper(TestoDelPortale::meseCorto($l['giorno'])),
            'settimana' => __('portale.assemblee.settimana_breve.' . $giorno->format('w')),
            'dettaglio' => implode(' · ', array_filter([
                $riunione === null ? null : __('portale.casa.assemblea.' . ($l['seconda'] !== null ? 'seconda_alle' : 'convocazione_alle'), ['ora' => $riunione['ora']]),
                $l['luogo'],
            ])),
            // Corta, per stare su una riga con «Dai la delega» e «Apri» (decisione 1543); il giorno è quello della spedizione o della consegna a mano.
            'convocazione' => $convocazione === null ? __('portale.casa.assemblea.convocazione_non_arrivata')
                : __('portale.casa.assemblea.convocazione_per.' . $convocazione['mezzo'], ['giorno' => CarbonImmutable::parse($convocazione['spedita'])->format('d/m')]),
            'punti' => trans_choice('portale.assemblee.punti', $quanti, ['count' => $quanti]),
            'giorni_mancanti' => max(0, (int) CarbonImmutable::parse($oggi)->diffInDays($giorno, false)),
            // Tutti i punti: la Casa ne mostra tre e gli altri nel cassetto di «+ altri N punti», con «riservato» come nella pagina dell'assemblea (1543).
            'punti_anteprima' => array_map(fn (array $p) => ['numero' => $p['numero'], 'titolo' => $p['titolo'], 'riservato' => (bool) ($p['riservato'] ?? false)], $l['punti']),
            'quando' => __('portale.assemblee.settimana.' . $giorno->format('w')) . ' ' . $giorno->format('d/m'),
            'altri_punti' => 0,
            'delega' => $delega,
            'delega_delegato' => $delega === 'data' ? (string) $efficace->delegato_nome : null,
            'href' => route('user.assemblee.show', $a->id),
            'delega_href' => $l['modificabile'] ? route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1]) : null,
        ];
    }

    /**
     * La voce «delega» di «Da fare per te»: per ogni assemblea in arrivo di un suo palazzo in cui la delega che ha dato **non è stata accettata** e si può ancora
     * cambiare, la persona deve scegliere un'altra persona. Dalla più vicina; con più palazzi dice di quale parla.
     *
     * @return list<array<string, mixed>>
     */
    public static function daFare(Request $request): array
    {
        $user = $request->user();
        if ($user === null || $user->anagrafica === null) {
            return [];
        }
        $palazzi = TelaioDelPortale::palazzi($request);
        $nomi = collect($palazzi)->pluck('nome', 'id');
        $assemblee = self::soloInArrivo(self::visibili($user))->where('deleghe_dal_portale', true)->orderBy('data')->orderBy('id')->with(['sedute', 'punti'])->get();
        if ($assemblee->isEmpty()) {
            return [];
        }
        $contesto = self::contesto($assemblee, $user->anagrafica);
        $voci = [];
        foreach ($assemblee as $a) {
            $l = self::leggi($a, $contesto, DateHelper::oggiUtente());
            $efficace = self::delegaEfficace($l['deleghe']);
            if (! $l['modificabile'] || $efficace === null || $efficace->stato !== StatoDelega::RIFIUTATA) {
                continue;
            }
            $giorno = CarbonImmutable::parse($l['giorno']);
            $voci[] = [
                'id' => 'delega-' . $a->id,
                'tipo' => 'delega',
                'palazzo' => count($palazzi) > 1 ? (string) ($nomi->get((int) $a->condominio_id) ?? '') : null,
                'titolo' => __('portale.casa.assemblea.del_giorno', ['giorno' => $giorno->format('d/m')]),
                'testo' => __('portale.casa.assemblea.delega_scegli_altro'),
                'importo' => null,
                'stato' => 'entro',
                'giorno' => $giorno->format('Y-m-d'),
                'azioni' => [
                    ['etichetta' => 'portale.casa.azioni.apri_assemblea', 'principale' => false, 'href' => route('user.assemblee.show', $a->id), 'promemoria' => null],
                    ['etichetta' => 'portale.casa.azioni.dai_la_delega', 'principale' => true,
                        'href' => route('user.assemblee.show', ['assemblea' => $a->id, 'delega' => 1]), 'promemoria' => null],
                ],
            ];
        }

        return $voci;
    }

    /** Un nome per confrontarlo: senza accenti né maiuscole, la punteggiatura come uno spazio («D'Amico» è «d amico»), gli spazi compressi. */
    private static function normale(string $testo): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($testo)))));
    }
}
