<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Exceptions\Gestionale\ChiusuraRifiutataException;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Models\Gestionale\SceltaInquilinoSenzaRate;
use App\Services\Gestionale\CifreDelRendiconto;
use App\Services\Gestionale\ConfrontoDelRendiconto;
use App\Services\Gestionale\ConguaglioDelRendiconto;
use App\Services\Gestionale\ControlliDelRendiconto;
use App\Services\Gestionale\Debiti\FascicoloLegale;
use App\Services\Gestionale\FattiDellaNota;
use App\Services\Gestionale\RiallineaFondiService;
use App\Services\Gestionale\VersioniDelRendiconto;
use App\Services\Subentro\FrasiObbligati;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * La pagina «Approva il 2026» (1.13.0-beta.3, tappa 5): i passi, e per ognuno ciò che la pagina mostra. Non scrive niente: il clic è di
 * {@see ChiusuraDellEsercizio}, e le cifre del riporto sono di {@see RiportoDellaChiusura}.
 *
 * - **Due modi**: `approva` (l'esercizio è terminato: il clic lo approva) e `riporta` (è approvato e il conguaglio non è tutto riportato: il clic è «Riporta il
 *   conguaglio»). Nel secondo non ci sono la delibera e i controlli, che sono già passati.
 * - **Un passo che non ha niente da dire non c'è**, e i numeri restano di fila: la strada si ricostruisce dai passi che ci sono.
 * - **Le letture sono una sola per richiesta**: il conguaglio, i controlli e il riporto si calcolano la prima volta che servono e si riusano. Le proprietà
 *   pesanti sono funzioni: una visita parziale che chiede solo `conferma` calcola quella.
 *
 * - **I cassetti** (ritocchi della tappa 5): ciò che la pagina apre di fianco invece di uscire. `cassetto` è una proprietà facoltativa di Inertia, che arriva solo
 *   quando la pagina la chiede con `?cassetto=tipo:id` ({@see CassettiDellApprovazione}); le righe dei controlli, delle fatture attese e del prospetto dicono quale
 *   cassetto aprono (`cassetto`), e `collegamento` resta solo per ciò che esce davvero dalla pagina.
 *
 * `fatture_attese` (Coda 960, la forma è nel docblock di {@see FattureAttese}) e `prospetto` (Coda 1046, differito) sono del passo «Controlli»: in «riporta», che
 * non ha quel passo, sono `null`.
 */
final class ApprovazioneDellEsercizio
{
    public const MODO_APPROVA = 'approva';

    public const MODO_RIPORTA = 'riporta';

    /** Le quattro scelte dell'inquilino senza rate, con le parole della scheda «Conguaglio». */
    private const SCELTE_DELL_INQUILINO = [
        SceltaInquilinoSenzaRate::RIMBORSA => 'Rimborsa',
        SceltaInquilinoSenzaRate::AL_CONDOMINIO => 'Al condominio',
        SceltaInquilinoSenzaRate::FRA_LORO => 'Non rimborsa',
        SceltaInquilinoSenzaRate::DUE_IMPORTI => 'Due importi',
    ];

    /** Perché il risultato dell'anno non è zero, in parole; mai «arrotondamenti», e gli interessi di mora non sono una causa. */
    private const CAUSE_DEL_RISULTATO = [
        'dopo_la_versione' => 'registrazioni cambiate dopo la versione approvata',
        'di_nessuno' => 'spese che nessuno riceve (per esempio fatture contestate)',
        'contributi_di_una_persona' => 'contributi chiesti a una persona sola',
        'gia_versato' => 'quanto era già stato versato',
        'righe_fuori' => 'righe rimaste fuori dal riporto',
        'emissioni' => 'rate emesse per una cifra diversa dal conguaglio',
        'senza_voce' => 'spese senza una voce',
        'altra_gestione' => 'spese di un\'altra gestione',
        'altro' => 'altro, non spiegato dalle registrazioni',
    ];

    private ?Esercizio $nuovo = null;

    /** @var array<string,mixed>|null */
    private ?array $versione = null;

    /** @var array<string,mixed>|null */
    private ?array $letto = null;

    /** @var array<string,mixed>|null */
    private ?array $controlli = null;

    private ?RiportoDellaChiusura $riporto = null;

    /** @var array<string,mixed> */
    private array $scelte;

    private string $oggi;

    /** @param array<string,mixed> $scelte */
    private function __construct(private readonly Condominio $condominio, private readonly Esercizio $esercizio, private readonly string $modo, array $scelte)
    {
        $this->scelte = $scelte;
        $this->oggi = DateHelper::oggiUtente();
    }

    /**
     * Il collegamento nel punto del rendiconto del verbale (tappa 5): «Approva il 2026 ›» se l'esercizio è terminato e si può approvare, «Il 2026 è approvato dal …» se
     * lo è già; niente per un esercizio in corso o senza un esercizio dopo.
     *
     * @return array{stato:string, frase:string, href:?string}|null
     */
    public static function delVerbale(?Esercizio $esercizio): ?array
    {
        if ($esercizio === null) {
            return null;
        }
        $il = AperturaDellEsercizio::detto($esercizio, 'il');
        if ($esercizio->stato === Esercizio::TERMINATO) {
            return ['stato' => 'da_approvare', 'frase' => 'Approva ' . $il, 'href' => route('admin.gestionale.esercizi.approvazione', ['condominio' => $esercizio->condominio_id, 'esercizio' => $esercizio->id], false)];
        }
        if ($esercizio->stato === Esercizio::APPROVATO || $esercizio->stato === Esercizio::BLOCCATO) {
            $dal = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id)?->approvata_il;

            return ['stato' => 'approvato', 'frase' => ucfirst($il) . ' è approvato' . ($dal !== null ? ' dal ' . $dal->format('d/m/Y') : ''), 'href' => null];
        }

        return null;
    }

    /**
     * Il modo in cui la pagina si apre per l'esercizio, o il rifiuto: ciò che la pagina non fa si dice con una frase, e il controller torna all'elenco.
     *
     * @throws ChiusuraRifiutataException
     */
    public static function modo(Condominio $condominio, Esercizio $esercizio): string
    {
        if ($esercizio->stato === Esercizio::APPROVATO) {
            $chiusura = ChiusuraEsercizio::dellEsercizio((int) $esercizio->id);
            if ($chiusura !== null && ($chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO || (array) ($chiusura->righe['fuori'] ?? []) !== [])) {
                return self::MODO_RIPORTA;
            }
            throw new ChiusuraRifiutataException('niente', ucfirst(AperturaDellEsercizio::detto($esercizio, 'il')) . ' è approvato e il suo conguaglio è già riportato: non c\'è altro da fare qui.');
        }
        ChiusuraDellEsercizio::siApprova($condominio, $esercizio, false);

        return self::MODO_APPROVA;
    }

    /**
     * Le scelte da cui la pagina parte: quelle dell'ultima chiusura rifatta con «Rifai le scelte» e, per le rate non pagate, quelle già fatte negli anni prima
     * (la scelta è una per il condominio, decisione 1261).
     *
     * @param array<string,mixed> $date quelle mandate dalla pagina, se ci sono
     * @return array<string,mixed>
     */
    public static function scelteIniziali(Condominio $condominio, Esercizio $esercizio, array $date = []): array
    {
        if ($date !== []) {
            return $date;
        }
        $rifatta = ChiusuraEsercizio::query()->where('esercizio_id', $esercizio->id)->where('stato', ChiusuraEsercizio::ANNULLATA)
            ->where('motivo', ChiusuraEsercizio::SCELTE_RIFATTE)->latest('id')->first();
        $scelte = $rifatta === null ? [] : (array) $rifatta->scelte;
        if (! isset($scelte['rate_non_pagate'])) {
            $prima = ChiusuraEsercizio::query()->valide()->where('condominio_id', $condominio->id)->whereNotNull('rate_non_pagate')->latest('id')->value('rate_non_pagate');
            if ($prima !== null) {
                $scelte['rate_non_pagate'] = $prima;
            }
        }

        return $scelte;
    }

    /** @param array<string,mixed> $scelte */
    public static function per(Condominio $condominio, Esercizio $esercizio, string $modo, array $scelte = []): self
    {
        return new self($condominio, $esercizio, $modo, $scelte);
    }

    // --- La pagina --------------------------------------------------------------------------------------------------------------------------

    /** @return array<string,mixed> le proprietà di Inertia: le pesanti sono funzioni */
    public function pagina(): array
    {
        // Anche i passi, il riparto e gli indirizzi sono funzioni: la visita parziale che chiede solo `cassetto` non li calcola (i passi leggono il riporto).
        return [
            'modo' => $this->modo,
            'oggetto' => ['id' => (int) $this->esercizio->id, 'nome' => (string) $this->esercizio->nome, 'il' => AperturaDellEsercizio::detto($this->esercizio, 'il'),
                'anno' => AperturaDellEsercizio::anno($this->esercizio)],
            // `anni` è l'anno dell'etichetta di una rata portata, «portata nel 2026/2027», senza il nome dell'esercizio.
            'nuovo' => ['id' => (int) $this->nuovo()->id, 'nome' => (string) $this->nuovo()->nome, 'anno' => AperturaDellEsercizio::anno($this->nuovo()),
                'anni' => AggancioDellaGestione::anni($this->nuovo())],
            'passi' => fn () => $this->passi(),
            'riparto' => fn () => ChiusuraDellEsercizio::ripartoDi($this->versione()),
            'scelte' => $this->scelte,
            'delibera' => fn () => $this->delibera(),
            'controlli' => fn () => $this->controlli(),
            // Le fatture attese per voce (Coda 960) e il prospetto di chiusura e apertura (Coda 1046) stanno nel passo «Controlli», che c'è solo in «approva».
            // Il prospetto legge il giornale due volte: arriva differito, dopo la prima pagina.
            'fatture_attese' => $this->modo === self::MODO_APPROVA ? fn () => $this->fattureAttese() : null,
            'prospetto' => $this->modo === self::MODO_APPROVA ? Inertia::defer(fn () => ProspettoChiusuraApertura::per($this->esercizio)) : null,
            'decidere' => fn () => $this->decidere(),
            'rate_non_pagate' => fn () => $this->rateNonPagate(),
            'conferma' => fn () => $this->conferma(),
            'indirizzi' => fn () => $this->indirizzi(),
            // Il cassetto che la pagina apre di fianco: arriva solo quando lo chiede, con `?cassetto=tipo:id` ({@see CassettiDellApprovazione}).
            'cassetto' => Inertia::optional(fn () => $this->cassetto((string) request()->query('cassetto', ''))),
        ];
    }

    // --- Ciò che le stampe della chiusura leggono prima del clic ---------------------------------------------------------------------------------

    /**
     * Le righe del passo «Controlli» com'è adesso (livello, frase, dettaglio): le stampe della chiusura le conservano com'erano al clic.
     *
     * @return list<array<string,mixed>>
     */
    public function righeDeiControlli(): array
    {
        return $this->controlli();
    }

    /**
     * Tutto ciò che il riepilogo della chiusura dice «com'era al clic» e che dopo non si ricostruisce: i controlli, la delibera con il confronto, le scelte con
     * ciò che fanno, le rate non pagate e quelle mai emesse. Si legge prima del clic. Una lettura che non riesce lascia la sua parte vuota (`null` o `[]`) e si
     * scrive nel registro: la stampa è un di più, e non deve impedire l'approvazione.
     *
     * @return array{controlli:list<array<string,mixed>>, delibera:?array<string,mixed>, conferma:?array<string,mixed>, rate_non_pagate:list<array<string,mixed>>, rate_mai_emesse:list<array<string,mixed>>, il:string}
     */
    public function alClic(): array
    {
        $leggi = function (string $cosa, \Closure $f, mixed $senza): mixed {
            try {
                return $f();
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Lettura per le stampe della chiusura non riuscita: ' . $cosa, ['esercizio_id' => $this->esercizio->id, 'message' => $e->getMessage()]);

                return $senza;
            }
        };
        $delibera = $leggi('delibera', fn () => $this->delibera(), null);
        $conferma = $leggi('conferma', fn () => $this->conferma(), null);

        return [
            'il' => DateHelper::adessoUtente()->format('Y-m-d H:i:s'),
            'controlli' => $leggi('controlli', fn () => $this->controlli(), []),
            'delibera' => $delibera === null ? null : [
                'versione' => ['numero' => $delibera['versione']['numero'], 'data' => $delibera['versione']['data'], 'verbale' => $delibera['versione']['verbale']],
                'rendiconto' => $delibera['rendiconto'], 'riparto' => $delibera['riparto'], 'confronto' => $delibera['confronto'], 'fuori' => $delibera['fuori'],
            ],
            'conferma' => $conferma === null ? null : array_intersect_key($conferma, array_flip(['rinviato', 'riporto', 'inquilini', 'accordi_e_saldi', 'compensa', 'compensa_per_unita', 'gestioni_finite', 'fuori', 'blocco'])),
            'rate_non_pagate' => $leggi('rate non pagate', fn () => $this->riporto()->elencoNonPagate, []),
            'rate_mai_emesse' => $leggi('rate mai emesse', fn () => $this->rateMaiEmesse(), []),
        ];
    }

    /** Le fatture attese per voce, e per ogni riga il cassetto con i mesi dei due anni. @return array<string,mixed> */
    private function fattureAttese(): array
    {
        $f = FattureAttese::per($this->esercizio);
        $f['righe'] = array_map(fn (array $r) => $r + ['cassetto' => 'fatture_voce:' . $r['voce_id']], $f['righe']);

        return $f;
    }

    /** @return array<string,mixed>|null */
    private function cassetto(string $richiesta): ?array
    {
        return CassettiDellApprovazione::per($richiesta !== '' ? $richiesta : null, $this->condominio, $this->esercizio, [
            'controlli' => fn () => $this->controlliLetti(),
            'sforo' => fn () => VociOltreIlPreventivo::da($this->controlliLetti()['riepilogo']),
            'con_rate' => fn () => array_values(array_unique(array_map(fn (array $x) => (int) $x['anagrafica_id'], $this->riporto()->elencoNonPagate))),
            'esercizi' => array_values(array_filter([(int) $this->esercizio->id, $this->precedente()?->id, $this->seguente()?->id], fn ($id) => $id !== null)),
            'oggi' => $this->oggi,
            'delibera' => fn () => VersioniDelRendiconto::perLaChiusura($this->esercizio)['data_delibera'] ?? null,
        ]);
    }

    private function precedente(): ?Esercizio
    {
        return Esercizio::query()->where('condominio_id', $this->condominio->id)->where('data_inizio', '<', $this->esercizio->data_inizio)->orderByDesc('data_inizio')->first();
    }

    /** L'esercizio dopo: quello in corso se c'è, altrimenti il primo che comincia dopo la fine. */
    private function seguente(): ?Esercizio
    {
        return Esercizio::query()->where('condominio_id', $this->condominio->id)->where('data_inizio', '>', $this->esercizio->data_inizio)->orderBy('data_inizio')->first();
    }

    /** @return list<array{chiave:string, nome:string, sotto:string}> */
    public function passi(): array
    {
        $passi = [];
        if ($this->modo === self::MODO_APPROVA) {
            $passi[] = ['chiave' => 'delibera', 'nome' => 'La delibera', 'sotto' => 'Che cosa ha approvato l\'assemblea, e che cosa è cambiato da allora.'];
            $passi[] = ['chiave' => 'controlli', 'nome' => 'Controlli', 'sotto' => 'Ciò che torna e ciò che conviene guardare prima del clic.'];
        }
        if ($this->haDaDecidere()) {
            $passi[] = ['chiave' => 'decidere', 'nome' => 'Da decidere', 'sotto' => 'Le scelte che il clic non può fare da solo.'];
        }
        if ($this->haRateNonPagate()) {
            $passi[] = ['chiave' => 'rate', 'nome' => 'Rate non pagate', 'sotto' => 'Che cosa fare delle rate emesse e non pagate.'];
        }
        $passi[] = ['chiave' => 'conferma', 'nome' => 'Conferma', 'sotto' => 'Che cosa succede con il clic.'];

        return $passi;
    }

    /** @return array<string,string> */
    private function indirizzi(): array
    {
        $c = ['condominio' => $this->condominio->id];

        return [
            'pagina' => route('admin.gestionale.esercizi.approvazione', $c + ['esercizio' => $this->esercizio->id], false),
            'approva' => route('admin.gestionale.esercizi.approvazione.store', $c + ['esercizio' => $this->esercizio->id], false),
            'elenco' => route('admin.gestionale.esercizi.index', $c, false),
            'riallinea_fondi' => route('admin.gestionale.giroconti.riallinea', $c, false),
            'piani_del_nuovo' => route('admin.gestionale.esercizi.piani-rate.index', $c + ['esercizio' => $this->nuovo()->id], false),
        ];
    }

    // --- Le letture, una volta sola --------------------------------------------------------------------------------------------------------

    private function nuovo(): Esercizio
    {
        if ($this->nuovo === null) {
            $this->nuovo = Esercizio::apertoPiuRecente((int) $this->condominio->id);
            if ($this->nuovo === null) {
                throw new ChiusuraRifiutataException('senza_nuovo', 'Non c\'è un esercizio in corso dopo ' . AperturaDellEsercizio::detto($this->esercizio, 'il') . ': aprilo prima.');
            }
        }

        return $this->nuovo;
    }

    /** @return array<string,mixed> */
    private function versione(): array
    {
        return $this->versione ??= VersioniDelRendiconto::perLaChiusura($this->esercizio)
            ?? throw ChiusuraDellEsercizio::senzaVersione($this->esercizio);
    }

    /** @return array<string,mixed> */
    private function letto(): array
    {
        return $this->letto ??= app(ConguaglioDelRendiconto::class)->leggi($this->esercizio);
    }

    /** @return array<string,mixed> */
    private function controlliLetti(): array
    {
        return $this->controlli ??= app(ControlliDelRendiconto::class)->perEsercizio($this->condominio, $this->esercizio, null, [], null, null, [], $this->letto());
    }

    /** Il riparto di cui il verbale non parla vale «riporta» per le cifre delle carte: si sceglie dopo, ma le carte si mostrano subito. */
    private function riporto(): RiportoDellaChiusura
    {
        return $this->riporto ??= $this->calcolaIlRiporto($this->scelte);
    }

    /** @param array<string,mixed> $scelte */
    private function calcolaIlRiporto(array $scelte): RiportoDellaChiusura
    {
        if ($this->modo === self::MODO_RIPORTA) {
            return ChiusuraDellEsercizio::anteprimaDelRiporto($this->condominio, $this->esercizio, $scelte);
        }
        if (ChiusuraDellEsercizio::ripartoDi($this->versione()) === 'non_detto') {
            $scelte['riparto'] = ($scelte['riparto'] ?? null) === ChiusuraDellEsercizio::ASPETTA ? ChiusuraDellEsercizio::ASPETTA : ChiusuraDellEsercizio::RIPARTA;
        }

        return RiportoDellaChiusura::calcola($this->esercizio, $this->nuovo(), $this->versione(), $this->letto(), $scelte, $this->oggi);
    }

    /** Il riporto con una scelta delle rate non pagate data, le altre scelte come sono: per dire che cosa scrive il clic con l'una e con l'altra. */
    private function riportoCon(string $nonPagate): RiportoDellaChiusura
    {
        return ($this->scelte['rate_non_pagate'] ?? null) === $nonPagate ? $this->riporto() : $this->calcolaIlRiporto(['rate_non_pagate' => $nonPagate] + $this->scelte);
    }

    /**
     * Il riparto «no», o «aspetta» dopo il «non detto»: niente scelte da fare adesso, e il conguaglio si riporta dopo. Con il «non detto» e nessuna scelta ancora
     * il conguaglio non è rinviato: le schede si mostrano subito, con le cifre di «riporta» (decisione 1313).
     */
    private function ripartoRinviato(): bool
    {
        if ($this->modo !== self::MODO_APPROVA) {
            return false;
        }

        return match (ChiusuraDellEsercizio::ripartoDi($this->versione())) {
            'si' => false,
            'non_detto' => ($this->scelte['riparto'] ?? null) === ChiusuraDellEsercizio::ASPETTA,
            default => true,
        };
    }

    private function haDaDecidere(): bool
    {
        return $this->carte() !== [];
    }

    private function haRateNonPagate(): bool
    {
        return ! $this->ripartoRinviato() && $this->riporto()->totali['da_decidere_non_pagate'] > 0;
    }

    private function fondi(): int
    {
        return $this->modo === self::MODO_APPROVA ? app(RiallineaFondiService::class)->rileva($this->condominio)->count() : 0;
    }

    // --- La delibera -----------------------------------------------------------------------------------------------------------------------

    /** @return array<string,mixed> */
    private function delibera(): array
    {
        $v = $this->versione();
        $versione = RendicontoVersione::findOrFail($v['versione_id']);
        $controlli = $this->controlliLetti();
        $cifre = app(CifreDelRendiconto::class)->perEsercizio($this->condominio, $this->esercizio, $this->letto(), DateHelper::adessoUtente(), null, $controlli);
        $confronto = app(ConfrontoDelRendiconto::class)->perLaVersione($this->condominio, $this->esercizio, $versione, $this->letto(), $cifre);
        $riparto = ChiusuraDellEsercizio::ripartoDi($v);

        return [
            'versione' => ['numero' => (int) $v['numero'], 'data' => $v['data_delibera'], 'verbale' => $v['numero_verbale'], 'verbale_documento_id' => $v['verbale_documento_id'] ?? null]
                + $this->documentiDellaVersione($versione, $v['verbale_documento_id'] ?? null),
            'rendiconto' => ['esito' => 'si', 'frase' => 'Il rendiconto è approvato dall\'assemblea del ' . self::giorno($v['data_delibera']) . '.'],
            'riparto' => ['esito' => $riparto, 'data' => $v['data_delibera_riparto'] ?? null, 'verbale' => $v['numero_verbale_riparto'] ?? null,
                'frase' => match ($riparto) {
                    'si' => 'Il riparto è approvato' . (($v['data_delibera_riparto'] ?? null) ? ' il ' . self::giorno($v['data_delibera_riparto']) : '') . '.',
                    'no' => 'Il riparto non è ancora approvato: il conguaglio resta una proposta finché l\'assemblea non lo approva.',
                    default => 'Il verbale approva il rendiconto e non parla del riparto.',
                }],
            'confronto' => ['cambiato' => (bool) $confronto['cambiato'], 'frase' => $confronto['frase'], 'frasi' => $confronto['frasi'], 'voci' => $confronto['voci'],
                'persone' => $confronto['persone'], 'persone_cambiate' => $confronto['persone_cambiate'],
                'persone_diverse' => $confronto['persone_diverse'], 'persone_su' => $confronto['persone_su'], 'scritture' => $confronto['scritture'], 'scritture_quante' => $confronto['scritture_quante']],
            'fuori' => array_map(fn (array $f) => ['nome' => $f['nome'], 'unita' => $f['unita'], 'gestione' => $f['gestione'], 'perche' => $f['perche'], 'frase' => $f['frase'],
                'spesa' => $f['spesa'], 'href' => route('admin.gestionale.esercizi.rendiconto.conguaglio', ['condominio' => $this->condominio->id, 'esercizio' => $this->esercizio->id], false)],
                $this->riporto()->fuori),
            'avviso_dell_anno_prima' => $this->avvisoDellAnnoPrima(),
        ];
    }

    /**
     * Il verbale e il PDF della versione approvata, per aprirli nel cassetto della delibera: l'indirizzo dello stesso documento serve per l'anteprima e per
     * scaricarlo (la rotta apre il file). Senza il documento, `null`.
     *
     * @return array{verbale_href:?string, verbale_nome:?string, verbale_mime:?string, pdf_href:?string, presentata_il:?string}
     */
    private function documentiDellaVersione(RendicontoVersione $versione, mixed $verbaleId): array
    {
        $href = fn (int $documento) => route('admin.gestionale.esercizi.rendiconto.versioni.documento', ['condominio' => $this->condominio->id, 'esercizio' => $this->esercizio->id,
            'versione' => $versione->id, 'documento' => $documento], false);
        $verbale = $verbaleId === null ? null : Documento::query()->find((int) $verbaleId, ['id', 'name', 'mime_type']);
        $parti = collect((array) ($versione->pdf['documenti'] ?? []));
        $pdf = $parti->firstWhere('parte', VersioniDelRendiconto::FASCICOLO) ?? $parti->firstWhere('parte', VersioniDelRendiconto::CARICATO);
        $pdf = $pdf === null || ! Documento::query()->whereKey((int) $pdf['documento_id'])->exists() ? null : (int) $pdf['documento_id'];

        return ['verbale_href' => $verbale === null ? null : $href((int) $verbale->id), 'verbale_nome' => $verbale?->name, 'verbale_mime' => $verbale?->mime_type,
            'pdf_href' => $pdf === null ? null : $href($pdf), 'presentata_il' => VersioniDelRendiconto::emessaIl($versione)->format('Y-m-d')];
    }

    /** Decisione 1309: l'anno prima ha il conguaglio ancora da riportare. Avvisa e non ferma. @return array<string,mixed>|null */
    private function avvisoDellAnnoPrima(): ?array
    {
        $prima = Esercizio::query()->where('condominio_id', $this->condominio->id)->where('data_inizio', '<', $this->esercizio->data_inizio)->orderByDesc('data_inizio')->first();
        $chiusura = $prima === null ? null : ChiusuraEsercizio::dellEsercizio((int) $prima->id);
        if ($prima === null || $chiusura === null || ! in_array($prima->stato, [Esercizio::APPROVATO], true)) {
            return null;
        }
        $rinviato = $chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO;
        $fuori = (array) ($chiusura->righe['fuori'] ?? []);
        if (! $rinviato && $fuori === []) {
            return null;
        }
        $anno = AperturaDellEsercizio::anno($prima);

        return ['esercizio_id' => (int) $prima->id, 'anno' => $anno, 'etichetta' => 'Riporta il conguaglio ' . (preg_match('/^\d{4}$/', $anno) === 1 ? 'del ' . $anno : $anno),
            'href' => route('admin.gestionale.esercizi.approvazione', ['condominio' => $this->condominio->id, 'esercizio' => $prima->id], false),
            'frase' => $rinviato ? 'Il conguaglio ' . AperturaDellEsercizio::detto($prima, 'del') . ' non è ancora riportato: l\'assemblea non aveva approvato il riparto.'
                : 'Del conguaglio ' . AperturaDellEsercizio::detto($prima, 'del') . ' ' . (count($fuori) === 1 ? 'resta fuori 1 riga' : 'restano fuori ' . count($fuori) . ' righe') . '.',
            'nota' => 'Puoi approvare questo esercizio lo stesso: i due conguagli non si toccano.'];
    }

    // --- I controlli -----------------------------------------------------------------------------------------------------------------------

    /** @return list<array<string,mixed>> */
    private function controlli(): array
    {
        $c = $this->controlliLetti();
        $righe = [];
        $tornano = 0;
        foreach ($c['controlli'] as $x) {
            if ($x['esito'] === 'quadra') {
                $tornano++;

                continue;
            }
            if (! in_array($x['esito'], ['non_quadra', 'segnalazione', 'per_sapere'], true)) {
                continue;
            }
            $righe[] = self::delControllo($x, route('admin.gestionale.esercizi.rendiconto.controlli', ['condominio' => $this->condominio->id, 'esercizio' => $this->esercizio->id], false));
        }
        $fatture = FattiDellaNota::r3((int) $this->condominio->id, $c['pagina']['debiti'], (bool) $c['riepilogo']['finito'], (string) $c['riepilogo']['alla'], $this->oggi);
        if ($fatture !== null) {
            $righe[] = self::riga('fatture_da_pagare', 'per_sapere', $fatture['frase'], null, null, 'fatture_da_pagare');
        }
        if (($sforo = $this->sforo($c['riepilogo'])) !== null) {
            $righe[] = $sforo;
        }
        foreach ($this->riporto()->inCorso as $g) {
            $righe[] = self::riga('stagione_in_corso', 'per_sapere', $this->fraseDeiLavoriInCorso((int) $g['gestione_id'], (string) $g['nome']), null);
        }
        if (($risultato = $this->risultato()) !== []) {
            $righe[] = self::riga('risultato_dell_anno', 'da_guardare', 'Fra le quote e i costi dell\'anno restano ' . self::euroConSegno(array_sum(array_column($risultato, 'importo')))
                . ' (' . implode('; ', array_map(fn (array $r) => $r['frase'], $risultato)) . ').', 'Il risultato si porta sui «Riporti da esercizi precedenti», senza una persona.');
        }
        if ($this->riporto()->totali['da_decidere_non_pagate'] > 0) {
            $righe[] = self::riga('versamenti_parziali', 'per_sapere', 'Una rata pagata in parte porta nel saldo solo ciò che manca.', null);
        }
        array_unshift($righe, self::riga('tornano', 'a_posto', $tornano === 1 ? '1 controllo del rendiconto torna.' : $tornano . ' controlli del rendiconto tornano.', null, null, 'controlli'));

        return $righe;
    }

    /**
     * L'opera in corso nel rendiconto approvato (Coda 1037, decisione 1348 (4)): da quando, le cifre che la versione ha fermato, e dove va il conguaglio.
     * «Facciata: lavori in corso dal 01/03/2026, spesi € 40.000,00, chiesti € 60.000,00. Le sue cifre non si toccano: il conguaglio si fa nell'anno in cui
     * chiudi i lavori.» Con la fine già scritta, dopo quest'anno, il conguaglio si fa nell'anno della fine.
     */
    private function fraseDeiLavoriInCorso(int $gestioneId, string $nome): string
    {
        $v = null;
        foreach ($this->versione()['conguaglio']['gestioni'] ?? [] as $g) {
            if ((int) ($g['gestione_id'] ?? 0) === $gestioneId) {
                $v = $g['in_corso'] ?? null;
            }
        }
        $gestione = \App\Models\Gestione::query()->find($gestioneId);
        $fine = $gestione?->data_fine;
        $quando = $fine !== null ? ' fino al ' . $fine->format('d/m/Y') : ($gestione?->data_inizio !== null ? ' dal ' . $gestione->data_inizio->format('d/m/Y') : '');
        $cifre = $v !== null && isset($v['spesi'], $v['chiesti']) ? ', spesi ' . self::euro((int) $v['spesi']) . ', chiesti ' . self::euro((int) $v['chiesti']) : '';

        return $nome . ': lavori in corso' . $quando . $cifre . '. Le sue cifre non si toccano: il conguaglio si fa nell\'anno ' . ($fine !== null ? 'della fine.' : 'in cui chiudi i lavori.');
    }

    /**
     * La riga di un controllo della scheda «Controlli» del rendiconto. «Vincoli e casse fondo» di un esercizio finito non si può confrontare: non è qualcosa
     * da guardare, è un controllo che per quell'anno non si fa. Va fra i «Per sapere», non si conta, e ha una frase sola. Come gli altri apre il cassetto dei
     * controlli, con la sua riga in evidenza: la pagina dei controlli si apre da lì, non dalla riga.
     *
     * @param array<string,mixed> $x
     * @return array<string,mixed>
     */
    public static function delControllo(array $x, string $href): array
    {
        $nonSiFa = self::nonSiFa($x);

        return self::riga('controllo_' . $x['id'], $x['esito'] === 'per_sapere' || $nonSiFa ? 'per_sapere' : 'da_guardare', (string) $x['nome'] . (! empty($x['breve']) ? ': ' . $x['breve'] : ''),
            $nonSiFa ? null : ($x['nota'] ?? null), ['etichetta' => 'Apri i controlli', 'href' => $href], 'controllo:' . $x['id']);
    }

    /** «Vincoli e casse fondo» di un esercizio finito: il confronto non si fa, e la riga è un «Per sapere» sia nella pagina sia nel cassetto dei controlli. @param array<string,mixed> $x */
    public static function nonSiFa(array $x): bool
    {
        return $x['id'] === 'R8' && $x['esito'] === 'segnalazione';
    }

    /** Le voci ordinarie spese oltre il preventivo, dalla lettura dei controlli. @param array<string,mixed> $riepilogo */
    private function sforo(array $riepilogo): ?array
    {
        $voci = VociOltreIlPreventivo::da($riepilogo);
        if ($voci === []) {
            return null;
        }
        $n = count($voci);

        return self::riga('sforo_delle_voci', 'da_guardare', ($n === 1 ? '1 voce ordinaria ha superato' : $n . ' voci ordinarie hanno superato') . ' il preventivo di ' . self::euro((int) array_sum(array_column($voci, 'oltre'))) . '.',
            'La ratifica dell\'assemblea si chiede dalla scheda «Riepilogo».', null, 'sforo');
    }

    /** @return list<array{importo:int, frase:string}> il risultato dell'anno per gestione, con la causa; vuoto quando non c'è */
    private function risultato(): array
    {
        $finta = new ChiusuraEsercizio(['condominio_id' => $this->condominio->id, 'esercizio_id' => $this->esercizio->id, 'righe' => []]);
        $finta->setRelation('esercizio', $this->esercizio);
        $righe = ScrittureDiChiusura::ilRisultato($finta, $this->riporto(), $this->nuovo(), riportato: ! $this->ripartoRinviato(), soloLetto: true);

        return array_map(function (array $r) {
            $cause = array_map(fn (string $k, int $v) => self::CAUSE_DEL_RISULTATO[$k] . ' ' . self::euroConSegno($v), array_keys($r['cause']), array_values($r['cause']));

            return ['importo' => (int) $r['importo'], 'gestione' => $r['gestione'], 'frase' => ($r['gestione'] === null ? '' : $r['gestione'] . ': ') . ($cause === [] ? 'senza una causa' : implode(', ', $cause))];
        }, $righe);
    }

    // --- Da decidere ------------------------------------------------------------------------------------------------------------------------

    /** @var list<array<string,mixed>>|null tutte le carte, quelle di «Da decidere» e quelle dell'accordo di rientro */
    private ?array $tutteLeCarte = null;

    /**
     * Le carte del passo «Da decidere». La carta dell'accordo di rientro non c'è: nasce solo dopo «Vanno nel saldo» delle rate non pagate, e sta nel passo
     * «Rate non pagate» ({@see carteDelleRate()}).
     *
     * @return list<array<string,mixed>>
     */
    private function carte(): array
    {
        return array_values(array_filter($this->tutteLeCarte(), fn (array $c) => $c['chiave'] !== 'accordo'));
    }

    /**
     * Le carte dell'accordo di rientro, sotto le due schede del passo «Rate non pagate»: compaiono appena si sceglie «Vanno nel saldo» (con «Restano» l'accordo
     * resta com'è e non c'è niente da chiedere).
     *
     * @return list<array<string,mixed>>
     */
    private function carteDelleRate(): array
    {
        return array_values(array_filter($this->tutteLeCarte(), fn (array $c) => $c['chiave'] === 'accordo'));
    }

    /** @return list<array<string,mixed>> */
    private function tutteLeCarte(): array
    {
        return $this->tutteLeCarte ??= $this->costruisciLeCarte();
    }

    /** @return list<array<string,mixed>> */
    private function costruisciLeCarte(): array
    {
        $r = $this->riporto();
        $manca = array_column($r->mancano, 'chiave');
        $carte = [];
        if ($this->modo === self::MODO_APPROVA && ChiusuraDellEsercizio::ripartoDi($this->versione()) === 'non_detto') {
            $carte[] = ['chiave' => 'riparto', 'da_scegliere' => ! in_array($this->scelte['riparto'] ?? null, [ChiusuraDellEsercizio::RIPARTA, ChiusuraDellEsercizio::ASPETTA], true),
                'scelta' => $this->scelte['riparto'] ?? null, 'titolo' => 'Il riparto: il verbale non lo dice', 'frase' => ChiusuraDellEsercizio::FRASE_DEL_RIPARTO_NON_DETTO,
                'avviso' => FascicoloLegale::FRASE_RIPARTO_NON_DETTO,
                'persone' => count(array_unique(array_map(fn (array $x) => $x['anagrafica_id'], $r->righe))), 'netto' => (int) $r->totali['riporto'],
                'caso' => 'Il verbale approva il rendiconto e non dice se l\'assemblea ha approvato anche il riparto, cioè chi deve quanto. Il conguaglio da riportare è '
                    . self::euro((int) $r->totali['riporto']) . '.'];
        }
        if (($f = $this->fondi()) > 0) {
            $carte[] = ['chiave' => 'fondi', 'da_scegliere' => true, 'frase' => ($f === 1 ? 'C\'è 1 registrazione' : 'Ci sono ' . $f . ' registrazioni') . ' dei fondi da riallineare: dopo l\'approvazione non si scrive più '
                . AperturaDellEsercizio::detto($this->esercizio, 'nel') . '.', 'quante' => $f, 'titolo' => 'I fondi da riallineare',
                'caso' => ($f === 1 ? 'C\'è 1 registrazione dei fondi non allineata' : 'Ci sono ' . $f . ' registrazioni dei fondi non allineate') . ' con le casse dei fondi, e dopo l\'approvazione '
                    . AperturaDellEsercizio::detto($this->esercizio, 'il') . ' non si scrive più.'];
        }
        if ($this->ripartoRinviato()) {
            return $carte;
        }
        foreach ($r->inquilini as $i) {
            $carte[] = ['chiave' => 'inquilino', 'da_scegliere' => $i['vale'] === null || ($i['vale']['scelta'] === SceltaInquilinoSenzaRate::DUE_IMPORTI && $i['vale']['importo'] === null), 'gestione_id' => $i['gestione_id'], 'immobile_id' => $i['immobile_id'], 'anagrafica_id' => $i['anagrafica_id'],
                'nome' => $i['nome'], 'unita' => $i['unita'], 'parte' => $i['parte'], 'a_chi' => $i['a_chi'], 'scelta' => $i['vale']['scelta'] ?? null,
                'importo_inquilino' => $i['vale']['importo'] ?? null, 'nota' => $i['vale']['nota'] ?? null, 'scelte' => self::SCELTE_DELL_INQUILINO,
                'frase' => (int) $i['parte'] < 0
                    ? $i['nome'] . ' non ha rate a suo nome: scegli dove va il credito della sua parte, ' . self::euro(-(int) $i['parte']) . '.'
                    : $i['nome'] . ' non ha rate a suo nome: scegli a chi si chiede la sua parte, ' . self::euro((int) $i['parte']) . '.',
                'proprietari' => self::elencoDiNomi((array) $i['a_chi']),
                'titolo' => $i['nome'] . ', inquilino ' . self::diUnita((string) $i['unita']) . ', non ha rate a suo nome',
                'caso' => ((int) $i['parte'] < 0 ? 'La sua parte del consuntivo è un credito di ' . self::euro(-(int) $i['parte']) : 'La sua parte del consuntivo è ' . self::euro((int) $i['parte'])) . '. ' . ucfirst(AperturaDellEsercizio::detto($this->esercizio, 'nel')) . ' le rate '
                    . ((string) $i['unita'] === '' ? 'della sua unità' : 'dell\'' . $i['unita']) . ' erano a nome di ' . self::elencoDiNomi((array) $i['a_chi'])
                    . ', ' . (count((array) $i['a_chi']) === 1 ? 'il proprietario' : 'i proprietari') . '. ' . ((int) $i['parte'] < 0 ? 'Dove va il credito?' : 'A chi le chiede il condominio?')];
        }
        if (in_array('rate_mai_emesse', $manca, true) || array_filter($r->quote, fn (array $q) => ! $q['emessa'] && $q['riportato'] !== 0) !== []) {
            $mai = (int) array_sum(array_column(array_filter($r->quote, fn (array $q) => ! $q['emessa'] && $q['riportato'] !== 0), 'riportato'));
            $rate = $this->rateMaiEmesse();
            $carte[] = ['chiave' => 'rate_mai_emesse', 'da_scegliere' => in_array('rate_mai_emesse', $manca, true), 'scelta' => $this->scelte['rate_mai_emesse'] ?? null, 'importo' => $mai,
                'frase' => 'Ci sono rate mai emesse per ' . self::euro($mai) . ': vanno nel conguaglio, oppure le emetti adesso.',
                'titolo' => 'Rate mai emesse, ' . self::euro($mai), 'caso' => self::casoDelleRateMaiEmesse($rate), 'rate' => $rate];
        }
        if ($r->acconti !== []) {
            $carte[] = $this->cartaDegliAcconti($r);
        }
        foreach ($r->gestioniFinite as $g) {
            $carte[] = ['chiave' => 'gestione', 'da_scegliere' => $g['scelta'] === null, 'gestione_id' => $g['gestione_id'], 'nome' => $g['nome'], 'importo' => $g['importo'], 'persone' => $g['persone'],
                'ordinaria' => $g['ordinaria'], 'possibili' => $g['possibili'], 'scelta' => $g['scelta'],
                'frase' => 'La gestione «' . $g['nome'] . '» non c\'è ' . AperturaDellEsercizio::detto($this->nuovo(), 'nel') . ': il suo conguaglio, ' . self::euro((int) $g['importo']) . ', va ' . match ($g['possibili']) {
                        [RiportoDellaChiusura::CON_L_ORDINARIA] => 'sull\'ordinaria',
                        [RiportoDellaChiusura::SULLA_SUA_GESTIONE] => 'su una gestione sua',
                        default => 'sull\'ordinaria o su una gestione sua',
                    } . '.',
                'titolo' => 'La gestione «' . $g['nome'] . '» non c\'è ' . AperturaDellEsercizio::detto($this->nuovo(), 'nel'),
                'caso' => 'Il suo conguaglio è ' . self::euroConMeno((int) $g['importo']) . ' per ' . ($g['persone'] === 1 ? '1 persona' : $g['persone'] . ' persone') . '. ' . $this->stradaDellaGestioneFinita($g)];
        }
        // Coda 1057: dopo le gestioni finite, perché si calcola sulla gestione di arrivo.
        if ($r->compensazione !== null && $r->compensazione->persone !== []) {
            $carte[] = $this->cartaDelleUnitaCompensate($r->compensazione);
        }
        foreach ($r->accordi as $a) {
            $carte[] = ['chiave' => 'accordo', 'da_scegliere' => $a['scelta'] === null, 'accordo_id' => $a['accordo_id'], 'nome' => $a['nome'], 'data_accordo' => $a['data_accordo'], 'fino_al' => $a['fino_al'],
                'importo' => $a['in_accordo'], 'scelta' => $a['scelta'], 'nota' => ChiusuraDellEsercizio::notaDellAccordo($this->nuovo(), $this->esercizio),
                'frase' => $a['nome'] . ' ha un accordo di rientro del ' . self::giorno($a['data_accordo']) . ' su rate da portare: restano sull\'accordo, o vanno nel saldo e l\'accordo si chiude.',
                'titolo' => $a['nome'] . ' ha un accordo di rientro',
                'caso' => 'L\'accordo è del ' . self::giorno($a['data_accordo']) . ', fino al ' . self::giorno($a['fino_al']) . ', e ha ' . self::euro((int) $a['in_accordo'])
                    . ' su rate da portare: restano sull\'accordo, o vanno nel saldo e l\'accordo si chiude.'];
        }
        foreach ($r->aMano as $s) {
            $carte[] = isset($s['divisione']) ? $this->cartaDelSaldoDellUnita($s) : $this->cartaDelSaldoAMano($s);
        }

        return $carte;
    }

    /**
     * La carta di un saldo scritto a mano nel nuovo esercizio (decisione 1262), con le tre scelte della Coda 1227: è già questo conguaglio, è un'altra cosa e si
     * tiene, o si sostituisce. Le cifre sono quelle di quel posto: il saldo, il conguaglio e la differenza. `perche` dice perché non si sostituisce.
     *
     * @param  array<string,mixed>  $s  una riga di {@see RiportoDellaChiusura::$aMano}
     */
    private function cartaDelSaldoAMano(array $s): array
    {
        $caso = ucfirst(AperturaDellEsercizio::detto($this->nuovo(), 'sul')) . ' c\'è già un saldo scritto a mano' . ((string) $s['unita'] !== '' ? ' per ' . $s['unita'] : '') . ', '
            . self::euroConMeno((int) $s['importo']) . ($s['descrizione'] ? ' («' . $s['descrizione'] . '»)' : '') . '. Il conguaglio ' . AperturaDellEsercizio::detto($this->esercizio, 'del') . ' è '
            . self::euroConMeno((int) $s['conguaglio']) . ($s['agli_eredi'] ? ', passato agli eredi con la successione' : '') . ': è lo stesso, o un\'altra cosa?';

        return ['chiave' => 'saldo', 'da_scegliere' => $s['scelta'] === null, 'saldo_id' => $s['saldo_id'], 'nome' => $s['nome'], 'unita' => $s['unita'], 'importo' => $s['importo'],
            'descrizione' => $s['descrizione'], 'scelta' => $s['scelta'], 'conguaglio' => $s['conguaglio'], 'differenza' => $s['differenza'], 'si_sostituisce' => $s['si_sostituisce'], 'perche' => $s['perche'], 'agli_eredi' => $s['agli_eredi'],
            'frase' => 'Sul nuovo esercizio c\'è già un saldo scritto a mano per ' . $s['nome'] . ', ' . self::euroConMeno((int) $s['importo']) . ': è già questo conguaglio, lo tieni insieme al riporto, o lo sostituisci.',
            'titolo' => 'Un saldo scritto a mano per ' . $s['nome'], 'caso' => $caso];
    }

    /**
     * La carta di un saldo scritto a mano per tutta l'unità (Coda 1257): le stesse tre scelte, una volta per unità, con la parte di ognuno.
     *
     * @param  array<string,mixed>  $s  una riga di {@see RiportoDellaChiusura::$aMano} con la sua `divisione`
     * @return array<string,mixed>
     */
    private function cartaDelSaldoDellUnita(array $s): array
    {
        $parti = $s['divisione'];
        $una = count($parti) === 1;
        $caso = ucfirst(AperturaDellEsercizio::detto($this->nuovo(), 'sul')) . ' c\'è già un saldo scritto a mano per ' . $s['nome'] . ', come «Intero immobile (solidale)»: '
            . self::euroConMeno((int) $s['importo']) . ($s['descrizione'] ? ' («' . $s['descrizione'] . '»)' : '') . ', '
            . ($una ? 'tutto di ' . $parti[0]['nome'] : self::elencoDiNomi(self::nomiConLaCifra($parti, 'importo')))
            . '. Il ' . ($una ? 'suo' : 'loro') . ' conguaglio ' . AperturaDellEsercizio::detto($this->esercizio, 'del') . ' è ' . self::euroConMeno((int) $s['conguaglio']) . ': è lo stesso, o un\'altra cosa?';

        return ['chiave' => 'saldo', 'da_scegliere' => $s['scelta'] === null, 'saldo_id' => $s['saldo_id'], 'nome' => $s['nome'], 'unita' => $s['unita'], 'importo' => $s['importo'],
            'descrizione' => $s['descrizione'], 'scelta' => $s['scelta'], 'conguaglio' => $s['conguaglio'], 'differenza' => $s['differenza'], 'si_sostituisce' => $s['si_sostituisce'], 'perche' => $s['perche'], 'agli_eredi' => false,
            'frase_gia' => 'Resta, e del conguaglio ' . self::cheCosaSiAggiunge($s),
            'frase_tieni' => 'Resta per tutta l\'unità, e il riporto si aggiunge a nome di ' . ($una ? $parti[0]['nome'] : 'ognuno') . ': le due cifre si sommano.',
            'frase' => 'Sul nuovo esercizio c\'è già un saldo scritto a mano per ' . $s['nome'] . ', ' . self::euroConMeno((int) $s['importo']) . ': è già questo conguaglio, lo tieni insieme al riporto, o lo sostituisci.',
            'titolo' => 'Un saldo scritto a mano per ' . $s['nome'], 'caso' => $caso];
    }

    /**
     * Che cosa resta del conguaglio con «È già questo conguaglio». Per un saldo dell'unità la differenza è quella di ognuno: con le quote cambiate può non essere
     * zero anche se le due somme sono uguali.
     *
     * @param  array<string,mixed>  $s  una riga di {@see RiportoDellaChiusura::$aMano}
     */
    private static function cheCosaSiAggiunge(array $s): string
    {
        $diverse = array_values(array_filter($s['divisione'] ?? [], fn (array $p) => (int) $p['differenza'] !== 0));

        return match (true) {
            count($s['divisione'] ?? []) > 1 && $diverse !== [] => 'si aggiunge solo la differenza: ' . self::elencoDiNomi(self::nomiConLaCifra($diverse, 'differenza')) . '.',
            (int) $s['differenza'] !== 0 => 'si aggiunge solo la differenza, ' . self::euroConMeno((int) $s['differenza']) . '.',
            default => 'non si aggiunge niente: le due cifre sono uguali.',
        };
    }

    /**
     * @param  list<array{nome:string}>  $parti
     * @return list<string>  «Ada € 49,02»
     */
    private static function nomiConLaCifra(array $parti, string $voce): array
    {
        return array_map(fn (array $p) => $p['nome'] . ' ' . self::euroConMeno((int) $p[$voce]), $parti);
    }

    /**
     * La carta degli acconti rimasti in una gestione che finisce (Coda 1078): una riga per persona e gestione, con le due scelte. Nessuna scelta è già fatta: il
     * clic non sa se l'acconto è del nuovo anno o un errore.
     *
     * @return array<string,mixed>
     */
    private function cartaDegliAcconti(RiportoDellaChiusura $r): array
    {
        $nuovo = AperturaDellEsercizio::detto($this->nuovo(), 'nel');
        $righe = array_map(function (array $a) {
            $versato = $a['data_formattata'] === null ? '' : ($a['quanti'] > 1 ? ', versato dal ' . $a['data_formattata'] : ', versato il ' . $a['data_formattata']);

            return ['gestione_id' => $a['gestione_id'], 'anagrafica_id' => $a['anagrafica_id'], 'nome' => $a['nome'], 'gestione' => $a['gestione'], 'importo' => $a['importo'],
                'senza_quote' => $a['senza_quote'], 'nel_rendiconto' => $a['nel_rendiconto'], 'scelta' => $a['scelta'],
                'frase' => MoneyHelper::format($a['importo']) . ' nella ' . FrasiObbligati::gestione($a['gestione']) . $versato . '.' . ($a['nel_rendiconto'] ? ' Nel rendiconto è già nel suo saldo: ' . self::euroConMeno(-$a['importo']) . '.' : '')];
        }, $r->acconti);
        $quante = count($righe);
        $gestioni = array_values(array_unique(array_column($righe, 'gestione')));
        $tuttiSenza = ! in_array(false, array_column($righe, 'senza_quote'), true);
        $dove = count($gestioni) === 1 ? 'nella ' . FrasiObbligati::gestione($gestioni[0]) : 'nelle gestioni che finiscono';
        $persone = count(array_unique(array_column($righe, 'anagrafica_id')));
        $senzaMillesimi = $tuttiSenza ? ', dove non ' . ($quante === 1 ? 'ha' : 'hanno') . ' millesimi' : '';
        $caso = match (true) {
            $quante === 1 && $tuttiSenza => $righe[0]['nome'] . ' ha versato un acconto ' . $dove . $senzaMillesimi . ': nessuna rata l\'ha scalato. Scegli che cosa diventa ' . $nuovo . '.',
            $quante === 1 => $righe[0]['nome'] . ' ha un acconto ' . $dove . ' che nessuna rata ha scalato. Scegli che cosa diventa ' . $nuovo . '.',
            $persone === $quante => self::numeroInLettere($quante) . ' persone ' . ($tuttiSenza ? 'hanno versato un acconto ' : 'hanno un acconto ') . $dove . $senzaMillesimi . ': nessuna rata l\'ha scalato. Scegli che cosa diventa '
                . $nuovo . ', per ognuna o per tutte.',
            default => 'Ci sono ' . $quante . ' acconti ' . $dove . ' che nessuna rata ha scalato. Scegli che cosa diventa ognuno ' . $nuovo . ', uno per uno o tutti insieme.',
        };
        $conRendiconto = in_array(true, array_column($righe, 'nel_rendiconto'), true);
        $ordinaria = $r->acconti[0]['ordinaria'];

        return ['chiave' => 'acconti', 'da_scegliere' => in_array(null, array_column($righe, 'scelta'), true), 'titolo' => $tuttiSenza ? 'Acconti dove non ci sono quote' : 'Acconti non scalati', 'caso' => $caso,
            'frase' => 'Scegli che cosa diventa ' . ($quante === 1 ? 'l\'acconto rimasto' : 'ognuno degli acconti rimasti') . ' in una gestione che finisce.',
            'nel_conguaglio' => 'entra nei saldi ' . AperturaDellEsercizio::detto($this->nuovo(), 'del') . ' a credito' . ($conRendiconto ? ', la cifra che l\'assemblea ha visto nel rendiconto.' : '.'),
            'resta_un_acconto' => $ordinaria === null ? 'non c\'è un\'ordinaria ' . $nuovo . ': non si può.'
                : 'passa all\'ordinaria ' . AperturaDellEsercizio::detto($this->nuovo(), 'del') . ' come acconto, e la prossima emissione propone di scalarlo.',
            'ordinaria' => $ordinaria, 'persone' => $righe];
    }

    /**
     * La carta «Persone con un credito e un debito» (Coda 1057, decisioni 1383, 1385, 1387): una riga per persona, con le sue unità e le gestioni, «Per unità» già
     * scelto e la casella fra gestioni spenta. Facoltativa: non ferma «Avanti», tranne con una divisione scritta che non torna.
     *
     * @return array<string,mixed>
     */
    private function cartaDelleUnitaCompensate(CompensazioneDelleUnita $c): array
    {
        $n = count($c->persone);
        $stessa = (bool) array_filter($c->persone, fn (array $p) => $p['ha_stessa']);
        $soloStessa = ! array_filter($c->persone, fn (array $p) => ! $p['una_gestione']);
        $soloFra = ! $stessa;
        $dove = match (true) {
            $soloStessa => ', nella stessa gestione',
            $soloFra => ', in due gestioni diverse',
            default => ', nella stessa gestione o in due gestioni diverse',
        };
        $chi = $n === 1 ? $c->persone[0]['nome'] . ' ha' : self::numeroInLettere($n) . ' persone hanno';
        $nonCompaiono = $c->nonCompaiono === [] ? null
            : 'Non compaiono: ' . self::elencoDiNomi(array_map(fn (array $x) => $x['nome'] . ' (' . $x['perche'] . ')', $c->nonCompaiono)) . '. Perché, in «Come funziona».';

        return ['chiave' => 'compensa', 'da_scegliere' => $c->errori !== [], 'facoltativa' => true, 'titolo' => 'Persone con un credito e un debito',
            'caso' => $chi . ' un credito e un debito' . $dove . '. Di serie ogni unità tiene il suo saldo' . ($soloStessa ? '' : ', in ogni gestione') . '; puoi usare il credito per pagare il debito.',
            'frase' => 'Scegli se il credito di una persona paga il debito di un\'altra sua unità.',
            'tutti' => $stessa ? 'Compensa solo nella stessa gestione. Fra gestioni scegli persona per persona.' : null,
            'con_tutti' => count(array_filter($c->persone, fn (array $p) => $p['ha_stessa'])) >= 2,
            'persone' => $c->persone, 'non_compaiono' => $nonCompaiono];
    }

    /**
     * Le persone con le unità compensate, in parole, per «E poi» del passo «Conferma»: «Il credito del Box 3, € 50,00, paga l'Appartamento 2: nel 2027 € 0,00 e € 150,00.»
     *
     * @return list<array{chi:string, frase:string}>
     */
    private function compensateDellaConferma(RiportoDellaChiusura $r): array
    {
        return array_values(array_map(fn (array $p) => ['chi' => (string) $p['nome'], 'frase' => (string) $p['conferma']],
            array_filter($r->compensazione?->persone ?? [], fn (array $p) => $p['conferma'] !== null)));
    }

    /**
     * Le persone della carta «Persone con un credito e un debito» rimaste «Per unità», in una frase per «E poi»: «Mario Rossi e Paola Gialli hanno un credito e
     * un debito: …». Chi ha una divisione che non torna è fra le scelte che mancano, non qui.
     */
    private function perUnitaDellaConferma(RiportoDellaChiusura $r): ?string
    {
        $nomi = array_values(array_map(fn (array $p) => (string) $p['nome'],
            array_filter($r->compensazione?->persone ?? [], fn (array $p) => $p['conferma'] === null && $p['errore'] === null)));
        if ($nomi === []) {
            return null;
        }
        $chi = count($nomi) === 1 ? $nomi[0] . ' ha' : (count($nomi) <= 3 ? self::elencoDiNomi($nomi) . ' hanno' : self::numeroInLettere(count($nomi)) . ' persone hanno');

        return $chi . ' un credito e un debito: ogni unità tiene il suo saldo. Il credito può pagare il debito, con una scelta in «Da decidere».';
    }

    /** «Due», «Tre», …: fino a dieci in parole, poi il numero. */
    private static function numeroInLettere(int $n): string
    {
        return [2 => 'Due', 3 => 'Tre', 4 => 'Quattro', 5 => 'Cinque', 6 => 'Sei', 7 => 'Sette', 8 => 'Otto', 9 => 'Nove', 10 => 'Dieci'][$n] ?? (string) $n;
    }

    /** «a», «a e b», «a, b e c» (i nomi di chi ha le rate dell'unità). @param array<int,string> $nomi */
    private static function elencoDiNomi(array $nomi): string
    {
        $nomi = array_values($nomi);
        $ultimo = array_pop($nomi);

        return $nomi === [] ? (string) $ultimo : implode(', ', $nomi) . ' e ' . $ultimo;
    }

    /** «dell'Int. 3» se l'etichetta comincia con una vocale, «di Negozio 1» negli altri casi; senza unità, «della sua unità». */
    private static function diUnita(string $unita): string
    {
        if ($unita === '') {
            return 'della sua unità';
        }

        return preg_match('/^[AEIOUaeiou]/', $unita) === 1 ? 'dell\'' . $unita : 'di ' . $unita;
    }

    /**
     * Le parole accanto alle righe di «Come si compone il conguaglio»: chi ha le rate non pagate che entrano nel saldo («Mario Rossi», «Mario Rossi e altri 2»), quali sono le
     * rate mai emesse che vanno nel conguaglio («rata 2», «rate 2 e 3»), e quante persone in più ci sono perché un inquilino senza rate ha un saldo suo.
     *
     * @return array{chi_non_pagate:?string, rate_mai_emesse:?string, persone_degli_inquilini:int, persone_compensate:int}
     */
    private function paroleDellaComposizione(RiportoDellaChiusura $r): array
    {
        $nomi = array_values(array_unique(array_map(fn (array $x) => (string) $x['nome'], array_filter($r->righe, fn (array $x) => (int) $x['non_pagate'] !== 0))));
        $chi = $nomi === [] ? null : (count($nomi) <= 2 ? self::elencoDiNomi($nomi) : $nomi[0] . ' e altri ' . (count($nomi) - 1));
        $numeri = array_values(array_unique(array_map(fn (array $x) => $x['numero'], $this->rateMaiEmesse())));
        sort($numeri);
        $rate = $numeri === [] ? null : (count($numeri) === 1 ? 'rata ' . $numeri[0] : 'rate ' . self::elencoDiNomi(array_map('strval', $numeri)));
        $conRighe = array_flip(array_map(fn (array $x) => (int) $x['anagrafica_id'], $r->righe));
        $inquilini = array_unique(array_map(fn (array $i) => (int) $i['anagrafica_id'], array_filter($r->inquilini, fn (array $i) => in_array($i['vale']['scelta'] ?? null,
            [SceltaInquilinoSenzaRate::AL_CONDOMINIO, SceltaInquilinoSenzaRate::DUE_IMPORTI], true))));

        // Coda 1057: chi ha un credito passato da una gestione d'origine all'altra, per «Compensato con altre gestioni · scelto da te, 1 persona».
        $compensate = [];
        foreach ($r->compensazione?->movimenti ?? [] as $m) {
            if ((int) $r->righe[$m['da']]['gestione_id'] !== (int) $r->righe[$m['a']]['gestione_id']) {
                $compensate[(int) $m['anagrafica_id']] = true;
            }
        }

        return ['chi_non_pagate' => $chi, 'rate_mai_emesse' => $rate, 'persone_degli_inquilini' => count(array_filter($inquilini, fn (int $id) => isset($conRighe[$id]))),
            'persone_compensate' => count($compensate)];
    }

    /**
     * Le rate mai emesse del riporto, una per rata: il piano, il numero, la scadenza, la somma e le persone, con le rotte dell'emissione di sempre (la pagina del
     * piano rate la usa così com'è: stessa rotta, stessi dati).
     *
     * @return list<array<string,mixed>>
     */
    private function rateMaiEmesse(): array
    {
        $perRata = [];
        foreach ($this->riporto()->quote as $q) {
            if (! $q['emessa'] && $q['riportato'] !== 0) {
                $perRata[(int) $q['rata_id']]['importo'] = ($perRata[(int) $q['rata_id']]['importo'] ?? 0) + $q['riportato'];
                $perRata[(int) $q['rata_id']]['persone'][(int) $q['anagrafica_id']] = true;
            }
        }
        if ($perRata === []) {
            return [];
        }
        $rate = DB::table('rate as r')->join('piani_rate as p', 'p.id', '=', 'r.piano_rate_id')->whereIn('r.id', array_keys($perRata))->where('p.condominio_id', $this->condominio->id)
            ->orderBy('p.id')->orderBy('r.numero_rata')->get(['r.id', 'r.numero_rata', 'r.data_scadenza', 'p.id as piano_id', 'p.nome as piano']);

        return $rate->map(fn ($r) => ['piano_rate_id' => (int) $r->piano_id, 'piano' => (string) $r->piano, 'rata_id' => (int) $r->id, 'numero' => (int) $r->numero_rata,
            'scadenza' => $r->data_scadenza === null ? null : substr((string) $r->data_scadenza, 0, 10), 'importo' => (int) $perRata[(int) $r->id]['importo'],
            'persone' => count($perRata[(int) $r->id]['persone']),
            'emetti_href' => route('admin.gestionale.piani-rate.emetti', ['condominio' => $this->condominio->id, 'pianoRate' => $r->piano_id], false),
            'acconti_href' => route('admin.gestionale.piani-rate.acconti-da-scalare', ['condominio' => $this->condominio->id, 'pianoRate' => $r->piano_id], false)])->all();
    }

    /**
     * «Nel piano «Rate tetto 2025» la rata 2, con scadenza 01/07/2025, non è mai stata emessa. Il conguaglio la conta come già chiesta: …». Un periodo per piano.
     *
     * @param list<array<string,mixed>> $rate
     */
    private static function casoDelleRateMaiEmesse(array $rate): string
    {
        $perPiano = [];
        foreach ($rate as $r) {
            $perPiano[$r['piano']][] = $r;
        }
        $frasi = [];
        foreach ($perPiano as $piano => $queste) {
            $una = count($queste) === 1;
            $numeri = self::elencoDiNomi(array_map(fn (array $r) => (string) $r['numero'], $queste));
            $scadenze = self::elencoDiNomi(array_values(array_unique(array_map(fn (array $r) => $r['scadenza'] === null ? 'senza scadenza' : self::giorno($r['scadenza']), $queste))));
            $frasi[] = 'Nel piano «' . $piano . '» ' . ($una ? 'la rata ' : 'le rate ') . $numeri . ', con scadenza ' . $scadenze . ', ' . ($una ? 'non è mai stata emessa' : 'non sono mai state emesse') . '.';
        }
        $una = count($rate) === 1;

        return implode(' ', $frasi) . ' Il conguaglio ' . ($una ? 'la conta come già chiesta' : 'le conta come già chieste') . ': se non scegli, quei soldi non li chiede nessuno.';
    }

    /** @return array<string,mixed> */
    private function decidere(): array
    {
        $carte = $this->carte();

        return ['carte' => $carte, 'da_scegliere' => count(array_filter($carte, fn (array $c) => $c['da_scegliere'])),
            'indirizzo_emissione' => route('admin.gestionale.esercizi.piani-rate.index', ['condominio' => $this->condominio->id, 'esercizio' => $this->esercizio->id], false)];
    }

    // --- Le rate non pagate ----------------------------------------------------------------------------------------------------------------

    /** @return array<string,mixed>|null */
    private function rateNonPagate(): ?array
    {
        if (! $this->haRateNonPagate()) {
            return null;
        }
        $r = $this->riporto();
        $scelta = $this->scelte['rate_non_pagate'] ?? null;
        $chi = $this->chiHaRateNonPagate($r);
        $nelSaldo = $this->riportoCon(ChiusuraEsercizio::NEL_SALDO);
        $esempio = $this->esempioDelleRateNonPagate($r, $nelSaldo, $chi);
        $deiGiaScelti = ChiusuraEsercizio::query()->valide()->where('condominio_id', $this->condominio->id)->whereNotNull('rate_non_pagate')->latest('id')->value('rate_non_pagate');

        return ['totale' => (int) $r->totali['da_decidere_non_pagate'], 'scelta' => in_array($scelta, ChiusuraEsercizio::RATE_NON_PAGATE, true) ? $scelta : null,
            'persone' => count($chi), 'esempio' => $esempio, 'sceglie_gia_fatta' => $deiGiaScelti !== null, 'chi' => $chi, 'carte' => $this->carteDelleRate(),
            'frase' => 'Ci sono rate emesse e non pagate per ' . self::euro((int) $r->totali['da_decidere_non_pagate']) . '.', 'crediti' => $this->creditiCheRestano($r, array_column($chi, 'anagrafica_id')),
            'inquilini' => self::frasiDegliInquilini(self::rateDegliInquilini($nelSaldo), array_column($chi, 'totale', 'anagrafica_id'))];
    }

    /**
     * Chi ha rate da pagare e insieme un credito su un'altra rata dell'anno (Coda 1086): il credito non entra nel saldo, e la frase lo dice prima della scelta.
     *
     * @param  list<int>  $diChi
     */
    private function creditiCheRestano(RiportoDellaChiusura $r, array $diChi): ?string
    {
        $per = [];
        foreach ($r->creditiSulleRate as $x) {
            if (in_array($x['anagrafica_id'], $diChi, true)) {
                $per[$x['anagrafica_id']]['nome'] = $x['nome'];
                $per[$x['anagrafica_id']]['numeri'][$x['numero']] = $x['numero'];
                $per[$x['anagrafica_id']]['credito'] = ($per[$x['anagrafica_id']]['credito'] ?? 0) + $x['credito'];
            }
        }
        if ($per === []) {
            return null;
        }
        uasort($per, fn (array $a, array $b) => [$b['credito'], $a['nome']] <=> [$a['credito'], $b['nome']]);
        $uno = count($per) === 1;
        $chi = array_map(function (array $p) {
            sort($p['numeri']);

            return $p['nome'] . ', ' . self::euro($p['credito']) . ' ' . (count($p['numeri']) === 1 ? 'sulla rata ' : 'sulle rate ') . self::elencoDiNomi(array_map('strval', $p['numeri']));
        }, array_slice($per, 0, 5));
        $altri = count($per) - count($chi);

        return ($uno ? 'Una di queste persone ha anche un credito' : self::numeroInLettere(count($per)) . ' di queste persone hanno anche un credito') . ' su una rata ' . AperturaDellEsercizio::detto($this->esercizio, 'del')
            . ': ' . implode('; ', $chi) . ($altri > 0 ? '; e altre ' . $altri : '') . '. Il credito resta su quella rata e non entra nel saldo.';
    }

    /**
     * Le rate non pagate di un inquilino che «nel saldo» passano ai proprietari (decisione 1085 (2)): una voce per inquilino, dalla cifra più alta. Le cifre sono
     * quelle del riporto: una rata che resta sull'accordo di rientro, o che non ha un proprietario a cui andare, qui non c'è.
     *
     * @return array<int, array{nome:string, importo:int, proprietari:array<int,string>}>
     */
    private static function rateDegliInquilini(RiportoDellaChiusura $r): array
    {
        $per = [];
        foreach ($r->righe as $riga) {
            foreach ($riga['di_inquilini'] as $x) {
                $id = (int) $x['anagrafica_id'];
                $per[$id] ??= ['nome' => (string) $x['nome'], 'importo' => 0, 'proprietari' => []];
                $per[$id]['importo'] += (int) $x['importo'];
                $per[$id]['proprietari'][(int) $riga['anagrafica_id']] = (string) $riga['nome'];
            }
        }
        uasort($per, fn (array $a, array $b) => [$b['importo'], $a['nome']] <=> [$a['importo'], $b['nome']]);

        return $per;
    }

    /** «nel saldo di Neri, il proprietario», «nei saldi di Galli e Neri, i proprietari». @param array<int,string> $proprietari */
    private static function nelSaldoDeiProprietari(array $proprietari): string
    {
        return count($proprietari) === 1 ? 'nel saldo di ' . self::elencoDiNomi($proprietari) . ', il proprietario'
            : 'nei saldi di ' . self::elencoDiNomi($proprietari) . ', i proprietari';
    }

    /**
     * Le frasi della scheda «Vanno nel saldo» (Coda 1301): «Verdi è l'inquilino: i suoi € 150,00 vanno nel saldo di Neri, il proprietario.». Se ai proprietari va solo
     * una parte di ciò che non ha pagato (il resto è suo, o resta su un accordo), la frase dice quale. Fino a cinque righe: oltre, l'ultima conta gli altri.
     *
     * @param  array<int, array{nome:string, importo:int, proprietari:array<int,string>}>  $inquilini
     * @param  array<int,int>  $nonPagate  quanto non ha pagato ognuno, per persona
     * @return list<string>
     */
    private static function frasiDegliInquilini(array $inquilini, array $nonPagate): array
    {
        $quanti = count($inquilini) > 5 ? 4 : 5;
        $frasi = [];
        foreach (array_slice($inquilini, 0, $quanti, true) as $id => $x) {
            $frasi[] = $x['nome'] . ' è l\'inquilino: ' . ($x['importo'] === ($nonPagate[$id] ?? null) ? 'i suoi ' . self::euro($x['importo']) : self::euro($x['importo']) . ' delle sue rate')
                . ' vanno ' . self::nelSaldoDeiProprietari($x['proprietari']) . '.';
        }
        $altri = array_slice($inquilini, $quanti);
        if ($altri !== []) {
            $frasi[] = 'Lo stesso per altri ' . count($altri) . ' inquilini: ' . self::euro((int) array_sum(array_column($altri, 'importo'))) . ' nei saldi dei loro proprietari.';
        }

        return $frasi;
    }

    /**
     * La persona dell'esempio «prima e dopo» e le sue cifre, come le scrive il motore. La persona è la prima di «Chi sono» (quella con più da pagare) le cui rate non
     * pagate restano sue: non un inquilino, le cui quote vanno ai proprietari (decisione 1085 (2)), e non chi ha un accordo di rientro. Senza una persona così,
     * niente esempio.
     *
     * Le due cifre «dopo» sono ciò che il riporto scrive per quella persona sulla gestione dove arriva (la somma delle sue righe: il conguaglio, le rate non pagate che
     * entrano nel saldo, le rate mai emesse, anche delle gestioni finite che vanno lì): con «Restano» e con «Nel saldo», con le altre scelte già fatte. La pagina le
     * mostra e non somma niente.
     *
     * @param list<array<string,mixed>> $chi
     * @return array{nome:string, unita:string, gestione:string, rate:string, non_pagate:int, saldo_gestione:string, restano:int, nel_saldo:int}|null
     */
    private function esempioDelleRateNonPagate(RiportoDellaChiusura $r, RiportoDellaChiusura $nelSaldo, array $chi): ?array
    {
        if ($chi === []) {
            return null;
        }
        $restano = $this->riportoCon(ChiusuraEsercizio::RESTANO);
        $inAccordo = array_map('intval', array_column($nelSaldo->accordi, 'anagrafica_id'));
        foreach ($chi as $x) {
            $aid = (int) $x['anagrafica_id'];
            $gestione = (string) $x['rate'][0]['gestione'];
            $rate = array_values(array_filter($r->elencoNonPagate, fn (array $e) => (int) $e['anagrafica_id'] === $aid && (string) $e['gestione'] === $gestione));
            $sue = array_values(array_filter($nelSaldo->righe, fn (array $y) => (int) $y['anagrafica_id'] === $aid && (string) $y['gestione'] === $gestione));
            $residuo = (int) array_sum(array_column($rate, 'residuo'));
            // Le sue rate restano sue se il saldo le conta tutte a lui: niente accordo che le tiene sulla rata, niente inquilino che le passa ai proprietari.
            if ($sue === [] || in_array($aid, $inAccordo, true) || $residuo === 0 || (int) array_sum(array_column($sue, 'non_pagate')) - (int) array_sum(array_map(fn (array $y) => array_sum(array_column($y['di_inquilini'], 'importo')), $sue)) !== $residuo) {
                continue;
            }
            $arrivo = (int) ($sue[0]['gestione_di_arrivo'] ?? $sue[0]['gestione_id']);
            $nomeArrivo = (string) (DB::table('gestioni')->where('id', $arrivo)->value('nome') ?? $gestione);
            $dopo = fn (RiportoDellaChiusura $q) => (int) array_sum(array_map(fn (array $y) => (int) $y['totale'], array_filter($q->righe,
                fn (array $y) => (int) $y['anagrafica_id'] === $aid && (int) ($y['gestione_di_arrivo'] ?? $y['gestione_id']) === $arrivo)));
            $numeri = array_values(array_unique(array_map(fn (array $e) => (int) $e['numero'], $rate)));
            sort($numeri);

            return ['nome' => (string) $x['nome'], 'unita' => implode(', ', $x['unita']), 'gestione' => $gestione,
                'rate' => (count($numeri) === 1 ? 'La rata ' : 'Le rate ') . self::elencoDiNomi(array_map('strval', $numeri)) . ' ' . AperturaDellEsercizio::detto($this->esercizio, 'del'),
                'non_pagate' => $residuo, 'saldo_gestione' => $nomeArrivo, 'restano' => $dopo($restano), 'nel_saldo' => $dopo($nelSaldo)];
        }

        return null;
    }

    /**
     * «Chi sono» del passo «Rate non pagate»: una riga per persona, con le sue rate (gestione, numero, scadenza, residuo) e il totale; per totale, dal più alto. Le
     * cifre sono quelle che il riporto ha già letto: niente altra lettura del giornale.
     *
     * @return list<array{anagrafica_id:int, nome:string, unita:list<string>, totale:int, rate:list<array<string,mixed>>, href:string}>
     */
    private function chiHaRateNonPagate(RiportoDellaChiusura $r): array
    {
        $persone = [];
        foreach ($r->elencoNonPagate as $x) {
            $aid = $x['anagrafica_id'];
            $persone[$aid] ??= ['anagrafica_id' => $aid, 'nome' => $x['nome'], 'unita' => [], 'totale' => 0, 'rate' => [],
                'href' => route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $this->condominio->id, 'anagrafica' => $aid], false), 'estratto' => 'estratto:' . $aid];
            if ($x['unita'] !== '' && ! in_array($x['unita'], $persone[$aid]['unita'], true)) {
                $persone[$aid]['unita'][] = $x['unita'];
            }
            $persone[$aid]['totale'] += $x['residuo'];
            $persone[$aid]['rate'][] = ['gestione' => $x['gestione'], 'numero' => $x['numero'], 'scadenza' => $x['scadenza'], 'residuo' => $x['residuo']];
        }
        foreach ($persone as &$p) {
            usort($p['rate'], fn (array $a, array $b) => [$a['scadenza'], $a['numero']] <=> [$b['scadenza'], $b['numero']]);
        }
        unset($p);
        $persone = array_values($persone);
        usort($persone, fn (array $a, array $b) => [$b['totale'], $a['nome']] <=> [$a['totale'], $b['nome']]);

        return $persone;
    }

    // --- La conferma -----------------------------------------------------------------------------------------------------------------------

    /** @return array<string,mixed> */
    private function conferma(): array
    {
        $r = $this->riporto();
        $v = $this->versione();
        $rinviato = $this->ripartoRinviato();
        $chiusura = $this->modo === self::MODO_RIPORTA ? ChiusuraEsercizio::dellEsercizio((int) $this->esercizio->id) : null;
        $blocco = ChiusuraDellEsercizio::quandoSiBloccaDa($v, $rinviato, $r->fuori);
        $mancano = $this->modo === self::MODO_APPROVA && $rinviato ? [] : $r->mancano;
        if ($this->modo === self::MODO_APPROVA && ChiusuraDellEsercizio::ripartoDi($v) === 'non_detto' && ! in_array($this->scelte['riparto'] ?? null, [ChiusuraDellEsercizio::RIPARTA, ChiusuraDellEsercizio::ASPETTA], true)) {
            $mancano[] = ['chiave' => 'riparto', 'frase' => ChiusuraDellEsercizio::FRASE_DEL_RIPARTO_NON_DETTO, 'quali' => []];
        }
        if ($this->modo === self::MODO_APPROVA && $this->fondi() > 0) {
            $mancano[] = ['chiave' => 'fondi', 'frase' => 'Riallinea i fondi prima di approvare.', 'quali' => []];
        }
        $mancano = $this->mancanoPerScelta($mancano, $r);

        return [
            'rinviato' => $rinviato,
            'mancano' => $mancano,
            'si_puo' => $mancano === [] && ($rinviato || $r->siPuoScrivere()),
            'riporto' => $rinviato ? null : ['totale' => (int) $r->totali['riporto'], 'conguaglio' => (int) $r->totali['conguaglio'], 'non_pagate' => (int) $r->totali['non_pagate'],
                'mai_emesse' => (int) $r->totali['mai_emesse'], 'acconto' => (int) $r->totali['acconto'], 'persone' => RiportoDellaChiusura::quantePersone($r->righe),
                'per_gestione' => $this->riportoPerGestione($r)] + $this->paroleDellaComposizione($r),
            'inquilini' => $rinviato ? [] : $this->inquiliniDellaConferma($r),
            // Con «nel saldo», le rate non pagate degli inquilini passano ai proprietari: qui si legge perché, prima del clic (Coda 1301).
            'rate_degli_inquilini' => $rinviato ? [] : array_values(array_map(fn (array $x) => ['nome' => $x['nome'], 'frase' => 'È l\'inquilino: ' . self::euro($x['importo'])
                . ' di rate non pagate vanno ' . self::nelSaldoDeiProprietari($x['proprietari']) . '.'], self::rateDegliInquilini($r))),
            // Gli accordi di rientro e i saldi scritti a mano, con la scelta fatta: che cosa ne fa il clic.
            'accordi_e_saldi' => $rinviato ? [] : $this->accordiESaldiDellaConferma($r),
            // Gli acconti rimasti in una gestione che finisce, con la scelta fatta: che cosa ne fa il clic (Coda 1078).
            'acconti' => $rinviato ? [] : $this->accontiDellaConferma($r),
            // Le unità della stessa persona compensate (Coda 1057).
            'compensa' => $rinviato ? [] : $this->compensateDellaConferma($r),
            // Chi resta «Per unità»: la carta è facoltativa e sta in «Da decidere», prima delle rate non pagate che spesso la fanno nascere; qui la si ricorda.
            'compensa_per_unita' => $rinviato ? null : $this->perUnitaDellaConferma($r),
            'proposta' => $rinviato ? ['totale' => (int) $r->totali['riporto'], 'persone' => count(array_unique(array_map(fn (array $x) => $x['anagrafica_id'], $r->righe)))] : null,
            // Finché la scelta manca la riga non dice dove va il conguaglio: `dove` è null e la pagina scrive «da scegliere».
            'gestioni_finite' => array_map(fn (array $g) => ['nome' => $g['nome'], 'importo' => $g['importo'], 'dove' => $g['scelta'] === null ? null : ($g['scelta'] === 'sua' ? 'su una gestione sua'
                : ($g['ordinaria'] === null ? null : 'sull\'ordinaria «' . $g['ordinaria']['nome'] . '»'))], $rinviato ? [] : $r->gestioniFinite),
            'fuori' => array_map(fn (array $f) => ['nome' => $f['nome'], 'unita' => $f['unita'], 'spesa' => $f['spesa'], 'frase' => $f['frase']], $r->fuori),
            'risultato' => $this->modo === self::MODO_APPROVA ? $this->risultato() : [],
            'in_corso' => $r->inCorso,
            'senza_piano' => array_map(fn (array $s) => $s + ['href' => route('admin.gestionale.esercizi.piani-rate.create', ['condominio' => $this->condominio->id,
                'esercizio' => $this->nuovo()->id, 'origine' => 'saldi', 'gestione_id' => $s['gestione_id']], false)], $rinviato ? [] : $r->senzaPiano),
            // I saldi scritti a mano sull'intera unità che non si sa dividere fra le persone: il riporto non li conta e non chiede che cosa farne (Coda 1257).
            'dell_unita' => array_map(fn (array $s) => ['saldo_id' => $s['saldo_id'], 'href' => route('admin.gestionale.saldi.index', ['condominio' => $this->condominio->id], false),
                'frase' => ucfirst(AperturaDellEsercizio::detto($this->nuovo(), 'nel')) . ' c\'è già un saldo di ' . self::euroConMeno($s['importo']) . ' scritto a mano per tutta l\'unità ' . $s['unita']
                    . ', come «Intero immobile (solidale)». Il riporto non ne tiene conto: se è già il conguaglio ' . AperturaDellEsercizio::detto($this->esercizio, 'del') . ', la stessa cifra si conta due volte.'],
                $rinviato ? [] : $r->dellUnita),
            // Decisione 1751: un saldo scritto a mano, e dal conguaglio non arriva niente. Il clic non lo chiede e non lo tocca.
            'senza_conguaglio' => array_map(fn (array $s) => ['saldo_id' => $s['saldo_id'], 'href' => route('admin.gestionale.saldi.index', ['condominio' => $this->condominio->id], false),
                'frase' => $this->fraseSenzaConguaglio($s)], $rinviato ? [] : $r->senzaConguaglio),
            'blocco' => $blocco + ['frase' => self::fraseDelBlocco($blocco)],
            'pulsante' => $this->modo === self::MODO_RIPORTA ? 'Riporta il conguaglio' : 'Approva ' . AperturaDellEsercizio::detto($this->esercizio, 'il'),
            'rinviato_prima' => $chiusura?->stato === ChiusuraEsercizio::RIPORTO_RINVIATO,
        ];
    }

    /**
     * «Ada, Int. 1, ha già nel 2027 un saldo scritto a mano di € 98,03, e il suo conguaglio del 2026 è € 0,00.», e che cosa farne. Con più gestioni dice in quale:
     * «… di € 82,50 nella gestione Ordinaria, e il suo conguaglio del 2026 in quella gestione è € 0,00», perché nel Riscaldamento può averne uno.
     *
     * @param  array{saldo_id:int, nome:?string, unita:string, importo:int, conguaglio:int, gestione:?string}  $s
     */
    private function fraseSenzaConguaglio(array $s): string
    {
        $nuovo = AperturaDellEsercizio::detto($this->nuovo(), 'nel');
        $delVecchio = AperturaDellEsercizio::detto($this->esercizio, 'del');
        $vecchio = $delVecchio . ($s['gestione'] === null ? '' : ' in quella gestione');
        $seLoEra = $this->modo === self::MODO_RIPORTA ? '. Il riporto non lo tocca: se è già il conguaglio ' . $delVecchio . ','
            : '. L\'approvazione non lo tocca: se era il conguaglio ' . $delVecchio . ', scritto prima di approvare,';

        return ($s['nome'] === null ? 'L\'unità ' . $s['unita'] : $s['nome'] . ($s['unita'] === '' ? '' : ', ' . $s['unita'] . ',')) . ' ha già ' . $nuovo . ' un saldo scritto a mano di '
            . self::euroConMeno($s['importo']) . ($s['gestione'] === null ? '' : ' nella ' . FrasiObbligati::gestione($s['gestione'])) . ', e ' . ($s['conguaglio'] === 0 ? 'il suo conguaglio ' . $vecchio . ' è ' . MoneyHelper::format(0)
                : 'del suo conguaglio ' . $vecchio . ', ' . self::euroConMeno($s['conguaglio']) . ', non resta niente da riportare')
            . $seLoEra . ' va corretto in «Saldi iniziali»; se è un\'altra cosa resta così.';
    }

    /**
     * Gli acconti con la scelta fatta, in parole: o nel saldo a credito, o un acconto dell'ordinaria nuova. Quelli ancora da scegliere stanno fra le scelte che mancano.
     *
     * @return list<array{chi:string, frase:string}>
     */
    private function accontiDellaConferma(RiportoDellaChiusura $r): array
    {
        $nuovo = AperturaDellEsercizio::detto($this->nuovo(), 'nel');
        $righe = [];
        foreach ($r->acconti as $a) {
            if ($a['scelta'] === null) {
                continue;
            }
            $righe[] = ['chi' => (string) $a['nome'], 'frase' => $a['scelta'] === RiportoDellaChiusura::ACCONTO_NEL_CONGUAGLIO
                ? 'L\'acconto di ' . MoneyHelper::format($a['importo']) . ' nella ' . FrasiObbligati::gestione($a['gestione']) . ' va nel saldo ' . AperturaDellEsercizio::detto($this->nuovo(), 'del') . ', a credito: ' . self::euroConMeno(-$a['importo']) . '.'
                : 'L\'acconto di ' . MoneyHelper::format($a['importo']) . ' nella ' . FrasiObbligati::gestione($a['gestione']) . ' resta un acconto: passa all\'ordinaria «' . ($a['ordinaria']['nome'] ?? '') . '» ' . $nuovo . ', e la prossima emissione propone di scalarlo.'];
        }

        return $righe;
    }

    /**
     * «E poi» della conferma: un accordo di rientro si chiude o resta, un saldo scritto a mano è già il conguaglio, resta accanto al riporto o si toglie. Solo con la scelta fatta:
     * finché manca, la riga è fra quelle che mancano.
     *
     * @return list<array{chi:string, frase:string}>
     */
    private function accordiESaldiDellaConferma(RiportoDellaChiusura $r): array
    {
        $righe = [];
        foreach ($r->accordi as $a) {
            if ($a['scelta'] === null) {
                continue;
            }
            $del = 'L\'accordo di rientro del ' . self::giorno($a['data_accordo']);
            $righe[] = ['chi' => (string) $a['nome'], 'frase' => $a['scelta'] === ChiusuraEsercizio::NEL_SALDO
                ? $del . ' si chiude: i suoi ' . self::euro((int) $a['in_accordo']) . ' vanno nel saldo ' . AperturaDellEsercizio::detto($this->nuovo(), 'del') . ', e l\'accordo porta la nota «'
                    . ChiusuraDellEsercizio::notaDellAccordo($this->nuovo(), $this->esercizio) . '».'
                : $del . ' resta: i suoi ' . self::euro((int) $a['in_accordo']) . ' restano sulle rate, con le date concordate.'];
        }
        foreach ($r->aMano as $m) {
            if ($m['scelta'] === null) {
                continue;
            }
            $saldo = 'Il saldo scritto a mano, ' . self::euroConMeno((int) $m['importo']) . (trim((string) $m['descrizione']) === '' ? '' : ' («' . trim((string) $m['descrizione']) . '»)');
            $righe[] = ['chi' => isset($m['divisione']) ? ucfirst($m['nome']) : $m['nome'] . ((string) $m['unita'] !== '' ? ', ' . $m['unita'] : ''), 'frase' => match ($m['scelta']) {
                RiportoDellaChiusura::SOSTITUISCI => $saldo . ', si toglie: resta il riporto.',
                RiportoDellaChiusura::GIA_QUESTO => $saldo . ', è già questo conguaglio: resta, e del conguaglio ' . (isset($m['divisione']) ? self::cheCosaSiAggiunge($m) : ((int) $m['differenza'] === 0 ? 'non si aggiunge niente.'
                    : 'si aggiunge solo la differenza, ' . self::euroConMeno((int) $m['differenza']) . '.')),
                default => $saldo . ', resta accanto al riporto.',
            }];
        }

        return $righe;
    }

    /**
     * Una colonna per gestione d'origine («Come si compone il conguaglio»): il conguaglio approvato (senza ciò che è già stato chiesto dopo o portato da
     * un'altra chiusura, così le colonne si sommano al totale), le rate non pagate e le rate mai emesse che entrano nel saldo, e il totale. `null` in una cifra:
     * la scelta che la decide manca («da scegliere»). `dove`: dove va il conguaglio di una gestione che il nuovo esercizio non ha, `null` quando resta sulla sua.
     *
     * @return list<array{gestione_id:int, nome:string, dove:?string, conguaglio:int, non_pagate:?int, mai_emesse:?int, acconto:int, gia_scritto:int, totale:int}>
     */
    private function riportoPerGestione(RiportoDellaChiusura $r): array
    {
        $chiavi = array_column($r->mancano, 'chiave');
        $nonPagateDaScegliere = in_array('rate_non_pagate', $chiavi, true);
        $maiEmesseDaScegliere = in_array('rate_mai_emesse', $chiavi, true);
        $finite = collect($r->gestioniFinite)->keyBy('gestione_id');
        $per = [];
        foreach ($r->righe as $x) {
            $g = (int) $x['gestione_id'];
            $per[$g] ??= ['gestione_id' => $g, 'nome' => (string) $x['gestione'], 'conguaglio' => 0, 'non_pagate' => 0, 'mai_emesse' => 0, 'acconto' => 0, 'compensato' => 0, 'gia_scritto' => 0];
            // Ciò che il nuovo esercizio ha già in un saldo scritto a mano (Coda 1227): si toglie, quindi la cifra ha il segno opposto.
            $per[$g]['gia_scritto'] -= (int) ($x['gia_scritto'] ?? 0);
            $per[$g]['acconto'] += (int) $x['acconto'];
            $per[$g]['compensato'] += (int) ($x['compensato'] ?? 0);
            $per[$g]['conguaglio'] += (int) $x['conguaglio'] - (int) $x['chiesto_dopo'] - (int) $x['gia_portate'];
            $per[$g]['non_pagate'] += (int) $x['non_pagate'];
            $per[$g]['mai_emesse'] += (int) $x['mai_emesse'];
        }
        ksort($per);
        // Coda 1057: le unità compensate fra due gestioni d'origine diverse spostano una cifra da una colonna all'altra; nella stessa si annullano. La riga c'è
        // solo dove una colonna cambia, e in «Insieme» fa zero.
        $conCompensato = (bool) array_filter($per, fn (array $g) => $g['compensato'] !== 0);

        return array_values(array_map(function (array $g) use ($finite, $nonPagateDaScegliere, $maiEmesseDaScegliere, $conCompensato) {
            $f = $finite[$g['gestione_id']] ?? null;
            $dove = $f === null || $f['scelta'] === null ? null : ($f['scelta'] === 'sua' ? 'su una gestione sua' : ($f['ordinaria'] === null ? null : 'sull\'ordinaria «' . $f['ordinaria']['nome'] . '»'));

            // La colonna «acconto» c'è solo dove un acconto passa nel saldo (Coda 1078): senza, la colonna ha la forma di sempre.
            return ['gestione_id' => $g['gestione_id'], 'nome' => $g['nome'], 'dove' => $dove, 'conguaglio' => $g['conguaglio'], 'non_pagate' => $nonPagateDaScegliere ? null : $g['non_pagate'],
                'mai_emesse' => $maiEmesseDaScegliere ? null : $g['mai_emesse']] + ($g['acconto'] !== 0 ? ['acconto' => $g['acconto']] : [])
                + ($conCompensato ? ['compensato' => $g['compensato']] : [])
                + ($g['gia_scritto'] !== 0 ? ['gia_scritto' => $g['gia_scritto']] : [])
                + ['totale' => $g['conguaglio'] + ($nonPagateDaScegliere ? 0 : $g['non_pagate']) + ($maiEmesseDaScegliere ? 0 : $g['mai_emesse']) + $g['acconto'] + $g['compensato'] + $g['gia_scritto']];
        }, $per));
    }

    /**
     * La parte a credito di un inquilino senza rate, in parole, come le dice `ConguaglioDelRendiconto::frasiComprese()`: non c'è niente da rimborsare, il credito è di lui.
     *
     * @param  array<string,mixed>  $vale
     */
    private static function fraseDelCredito(array $vale, int $parte, string $proprietari, string $nome): string
    {
        $credito = self::euro(-$parte);

        return match ($vale['scelta']) {
            SceltaInquilinoSenzaRate::AL_CONDOMINIO => 'Un credito di ' . $credito . ' nel suo saldo.',
            SceltaInquilinoSenzaRate::FRA_LORO => 'Un credito di ' . $credito . ' compreso nel saldo di ' . $proprietari . ', regolato fra voi.',
            SceltaInquilinoSenzaRate::RIMBORSA => 'Un credito di ' . $credito . ' compreso nel saldo di ' . $proprietari . ', che spetta a ' . $nome . '.',
            default => 'Un credito di ' . $credito . ': ' . self::euro(-(int) $vale['importo']) . ' nel suo saldo, il resto compreso nel saldo di ' . $proprietari . ', che spetta a ' . $nome . '.',
        };
    }

    /**
     * Gli inquilini senza rate con la scelta fatta, in parole: dove va la loro parte. Quelli ancora da scegliere stanno fra le scelte che mancano.
     *
     * @return list<array{nome:string, unita:?string, frase:string}>
     */
    private function inquiliniDellaConferma(RiportoDellaChiusura $r): array
    {
        $righe = [];
        foreach ($r->inquilini as $i) {
            $vale = $i['vale'];
            if ($vale === null || ($vale['scelta'] === SceltaInquilinoSenzaRate::DUE_IMPORTI && $vale['importo'] === null)) {
                continue;
            }
            $parte = (int) $i['parte'];
            $proprietari = self::elencoDiNomi((array) $i['a_chi']);
            $frase = $parte < 0
                ? self::fraseDelCredito($vale, $parte, $proprietari, (string) $i['nome'])
                : match ($vale['scelta']) {
                    SceltaInquilinoSenzaRate::RIMBORSA => self::euro($parte) . ' nel saldo di ' . $proprietari . ', che se li fa rimborsare.',
                    SceltaInquilinoSenzaRate::AL_CONDOMINIO => self::euro($parte) . ' nel suo saldo.',
                    SceltaInquilinoSenzaRate::FRA_LORO => self::euro($parte) . ' nel saldo di ' . $proprietari . ', senza rimborso: se li vedono fra loro.',
                    default => self::euro((int) $vale['importo']) . ' nel suo saldo; ' . self::euro($parte - (int) $vale['importo']) . ' nel saldo di ' . $proprietari . ', che se li fa rimborsare.',
                };
            $righe[] = ['nome' => (string) $i['nome'], 'unita' => $i['unita'] === '' ? null : (string) $i['unita'], 'frase' => $frase];
        }

        return $righe;
    }

    /**
     * Le scelte che mancano, una riga per scelta, con il passo dove si fanno («Vai») e la riga corta del riquadro. Le scelte che riguardano più persone, più
     * gestioni, più accordi o più saldi si dividono: una riga per ognuna, così «Mancano N scelte» conta quelle vere.
     *
     * @param list<array<string,mixed>> $mancano
     * @return list<array<string,mixed>>
     */
    private function mancanoPerScelta(array $mancano, RiportoDellaChiusura $r): array
    {
        $righe = [];
        $aggiungi = function (array $m, array $quali, string $passo, string $breve) use (&$righe) {
            $righe[] = ['chiave' => $m['chiave'], 'frase' => $m['frase'], 'quali' => $quali, 'passo' => $passo, 'breve' => $breve];
        };
        $inquilino = fn (array $k) => collect($r->inquilini)->first(fn (array $i) => [$i['gestione_id'], $i['anagrafica_id'], $i['immobile_id']] === array_map('intval', $k));
        $nomeDi = fn (?array $i) => $i === null ? 'un inquilino' : $i['nome'] . ($i['unita'] !== '' ? ', ' . $i['unita'] : '');
        foreach ($mancano as $m) {
            // Senza l'elenco di chi manca la scelta resta una riga sola, e il clic non passa lo stesso.
            if ($m['quali'] === [] && ! in_array($m['chiave'], ['riparto', 'fondi'], true)) {
                $aggiungi($m, [], 'decidere', (string) $m['frase']);

                continue;
            }
            switch ($m['chiave']) {
                case 'inquilini':
                    foreach ($m['quali'] as $k) {
                        $aggiungi($m, [$k], 'decidere', 'A chi si chiede la parte di ' . $nomeDi($inquilino($k)));
                    }
                    break;
                case 'inquilini_fermi':
                    foreach ($m['quali'] as $k) {
                        $aggiungi($m, [$k], 'decidere', 'La scelta di ' . $nomeDi($inquilino($k)) . ' non si può cambiare adesso');
                    }
                    break;
                case 'gestioni':
                    foreach ($m['quali'] as $g) {
                        $nome = collect($r->gestioniFinite)->firstWhere('gestione_id', (int) $g)['nome'] ?? 'una gestione';
                        $aggiungi($m, [$g], 'decidere', 'Il conguaglio di «' . $nome . '»: sull\'ordinaria o su una gestione sua');
                    }
                    break;
                case 'accordi':
                    foreach ($m['quali'] as $a) {
                        $nome = collect($r->accordi)->firstWhere('accordo_id', (int) $a)['nome'] ?? 'una persona';
                        $aggiungi($m, [$a], 'rate', 'L\'accordo di rientro di ' . $nome . ': restano sull\'accordo o vanno nel saldo');
                    }
                    break;
                case 'saldi':
                    foreach ($m['quali'] as $s) {
                        $nome = collect($r->aMano)->firstWhere('saldo_id', (int) $s)['nome'] ?? 'una persona';
                        $aggiungi($m, [$s], 'decidere', 'Il saldo scritto a mano per ' . $nome . ': è già questo conguaglio, si tiene o si sostituisce');
                    }
                    break;
                case 'acconti':
                    foreach ($m['quali'] as $k) {
                        $a = collect($r->acconti)->first(fn (array $x) => $x['gestione_id'] . '|' . $x['anagrafica_id'] === (string) $k);
                        $aggiungi($m, [$k], 'decidere', 'L\'acconto di ' . ($a['nome'] ?? 'una persona') . ' nella ' . FrasiObbligati::gestione($a['gestione'] ?? null) . ': nel conguaglio o resta un acconto');
                    }
                    break;
                case 'rate_mai_emesse':
                    $mai = (int) array_sum(array_column(array_filter($r->quote, fn (array $q) => ! $q['emessa'] && $q['riportato'] !== 0), 'riportato'));
                    $aggiungi($m, $m['quali'], 'decidere', 'Le rate mai emesse, ' . self::euro($mai) . ': nel conguaglio o emesse prima');
                    break;
                case 'rate_non_pagate':
                    $aggiungi($m, $m['quali'], 'rate', 'Le rate emesse e non pagate, ' . self::euro((int) $r->totali['da_decidere_non_pagate']) . ': restano sulle loro rate o vanno nel saldo');
                    break;
                case 'riparto':
                    $aggiungi($m, $m['quali'], 'decidere', 'Il riparto: il verbale non lo dice');
                    break;
                case 'compensa':
                    foreach ($m['quali'] as $aid) {
                        $nome = collect($r->compensazione?->persone ?? [])->firstWhere('anagrafica_id', (int) $aid)['nome'] ?? 'una persona';
                        $aggiungi($m, [$aid], 'decidere', 'La divisione del credito di ' . $nome . ': correggi le cifre');
                    }
                    break;
                case 'fondi':
                    $aggiungi($m, $m['quali'], 'decidere', 'I fondi da riallineare');
                    break;
                default:
                    $aggiungi($m, $m['quali'], 'decidere', (string) $m['frase']);
            }
        }

        return $righe;
    }

    /**
     * La domanda della carta, o perché non c'è una domanda: con una strada sola è già scelta, e la frase dice che cosa manca per averne un'altra (Coda 1082).
     *
     * @param array<string,mixed> $g
     */
    private function stradaDellaGestioneFinita(array $g): string
    {
        $il = AperturaDellEsercizio::detto($this->nuovo(), 'il');
        $del = AperturaDellEsercizio::detto($this->nuovo(), 'del');

        return match ($g['possibili']) {
            [RiportoDellaChiusura::SULLA_SUA_GESTIONE] => ucfirst($il) . ' non ha una gestione ordinaria: resta su una gestione sua. Se lo vuoi con l\'ordinaria, crea prima quella ' . $del . '.',
            [RiportoDellaChiusura::CON_L_ORDINARIA] => 'Sono registrazioni senza una gestione: vanno sull\'ordinaria.',
            [] => 'Sono registrazioni senza una gestione, e ' . $il . ' non ha un\'ordinaria: crea prima la gestione ordinaria ' . $del . '.',
            default => 'Dove va ' . AperturaDellEsercizio::detto($this->nuovo(), 'nel') . '?',
        };
    }

    /** @param array{dal:?string, perche:?string} $blocco */
    public static function fraseDelBlocco(array $blocco): string
    {
        if ($blocco['dal'] !== null) {
            return 'Si blocca dal ' . self::giorno($blocco['dal']) . ', passati i trenta giorni per impugnare la delibera.';
        }

        return match ($blocco['perche']) {
            'riporto_rinviato' => 'Il blocco si propone dopo che il conguaglio è riportato.',
            'righe_fuori' => 'Il blocco si propone quando le righe rimaste fuori sono riportate, o si accetta di lasciarle fuori.',
            'impugnata' => 'La delibera è impugnata: il blocco si propone quando è risolta.',
            'manca_una_consegna' => 'Il blocco si propone dopo la consegna del verbale a tutti: manca la data di una consegna.',
            default => 'Il giorno del blocco si propone quando l\'assemblea ha deliberato e sono passati i trenta giorni.',
        };
    }

    // --- Di servizio -----------------------------------------------------------------------------------------------------------------------

    /** @return array<string,mixed> */
    private static function riga(string $chiave, string $livello, string $frase, ?string $dettaglio, ?array $collegamento = null, ?string $cassetto = null): array
    {
        return ['chiave' => $chiave, 'livello' => $livello, 'frase' => $frase, 'dettaglio' => $dettaglio, 'collegamento' => $collegamento, 'cassetto' => $cassetto];
    }

    /** Una cifra com'è: un credito porta il segno meno («− € 78,00»), mai scritto come se fosse un debito. */
    public static function euro(int $centesimi): string
    {
        return self::euroConMeno($centesimi);
    }

    /** Un saldo come lo legge l'amministratore: il segno meno è un credito, e un debito non ha segno. */
    public static function euroConMeno(int $centesimi): string
    {
        return ($centesimi < 0 ? '− ' : '') . MoneyHelper::format(abs($centesimi));
    }

    /**
     * Il risultato dell'anno e le sue cause, con il segno: positivo, le quote superano i costi; negativo, i costi superano le quote (una fattura registrata dopo la
     * versione, «− € 30,00»). Senza il segno due gestioni di segno opposto darebbero «€ 0,00» accanto a due cause da € 100,00.
     */
    public static function euroConSegno(int $centesimi): string
    {
        return ($centesimi < 0 ? '− ' : ($centesimi > 0 ? '+ ' : '')) . MoneyHelper::format(abs($centesimi));
    }

    public static function giorno(string $iso): string
    {
        return \Carbon\CarbonImmutable::parse(substr($iso, 0, 10))->format('d/m/Y');
    }
}
