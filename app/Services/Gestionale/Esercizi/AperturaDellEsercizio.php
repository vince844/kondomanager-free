<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Actions\Gestionale\Movimenti\GeneraDelegheF24Action;
use App\Exceptions\Gestionale\AperturaRifiutataException;
use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\DelegaF24;
use App\Models\Gestionale\FatturaPassiva;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestionale\Rata;
use App\Models\Gestionale\Subentro;
use App\Models\Gestione;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\AnnoACavallo;
use App\Services\Gestionale\CreazioneDellaGestione;
use App\Services\Gestionale\Debiti\SeiMesiPerAgire;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\Gestionale\MillesimiDellEsercizio;
use App\Services\Gestionale\PlafondRitenuteService;
use App\Services\Gestionale\RiportoDiCassa;
use App\Services\RegistroModifiche\Gesto;
use App\Services\RegistroModifiche\Lotto;
use App\Services\RegistroModifiche\RegistroModifiche;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Support\EserciziSovrapposti;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * L'apertura del nuovo esercizio, «Apri il 2027» (1.13.0-beta.2, tappa 3; decisioni 1081, 1088, 1089, 1091, 1093, 1094, 1121, 1122, 1147). Tre
 * risposte: i controlli (nessuno ferma l'apertura), la proposta (date, gestioni, preventivo) e il clic.
 *
 * Il clic, in una transazione e con il lucchetto sulla riga del condominio: rilegge tutto (il giorno, un solo in corso, le date, le sovrapposizioni);
 * l'in corso diventa terminato; il nuovo nasce in corso, o in corso diventa l'esercizio già creato subito dopo (1121 (3), con le sue date); l'ordinaria
 * e le straordinarie scelte si agganciano con le date del periodo; il preventivo dell'uscente si fotografa prima di toccare un importo, e con «Parti
 * vuoto» le voci delle ordinarie vanno a € 0,00 (1147); una riga nel registro delle modifiche. Nessuna scrittura nel giornale (1082). Il secondo clic
 * trova il nuovo già aperto e non fa niente; un errore a metà non lascia niente.
 *
 * Le date si confrontano come testo `aaaa-mm-gg` in PHP, o con `whereDate`: su SQLite una data scritta con l'ora, confrontata come testo, sarebbe dopo.
 */
final class AperturaDellEsercizio
{
    /** Le righe di un controllo che la pagina mostra sotto la frase, al più. */
    public const MASSIMO_RIGHE = 8;

    /** Le prime righe di un gruppo del riquadro «Per tipo» (decisione 1228); le altre sono nell'elenco completo. */
    public const RIGHE_DEL_GRUPPO = 5;

    /** Il tipo di una registrazione sola, nel riquadro «Per tipo»: «1 Fattura», non «1 Fatture» (le categorie di `AnnoACavallo`). */
    private const UNA_REGISTRAZIONE = [
        'fattura' => 'Fattura', 'fattura_pregressa' => 'Fattura registrata come pregressa', 'nota_credito' => 'Nota di credito', 'emissione' => 'Emissione di una rata',
        'regolazione' => 'Regolazione immediata', 'incasso_da_terzi' => 'Incasso da terzi', 'incasso' => 'Incasso di una rata', 'pagamento' => 'Pagamento a un fornitore',
        'f24' => 'Versamento F24', 'giroconto' => 'Giroconto o accantonamento', 'rimborso' => 'Rimborso a un condòmino', 'storno' => 'Storno', 'altro' => 'Altra registrazione',
    ];

    /** Le voci del preventivo che la proposta nomina, per importo. */
    public const PRIME_VOCI = 5;

    /** Le righe di `AnnoACavallo` in una pagina sola: i controlli le contano tutte. */
    private const TUTTE_LE_RIGHE = 100000;

    /** Le titolarità che fanno «un proprietario» per il controllo dei giorni scoperti. */
    private const PROPRIETARI = ['proprietario', 'nuda_proprietario'];

    // --- Chi apre che cosa ------------------------------------------------------------------------------------------------------

    /**
     * L'esercizio da cui l'apertura parte: quello in corso, che diventa terminato. Senza un in corso (decisione 1219, Coda 1003) l'ultimo del condominio,
     * bloccato o approvato, che resta nel suo stato (`restaNelSuoStato`). Senza nessun esercizio, o con più d'uno in corso, l'apertura non si fa.
     */
    public static function uscente(Condominio $condominio): Esercizio
    {
        $inCorso = Esercizio::query()->where('condominio_id', $condominio->id)->where('stato', Esercizio::IN_CORSO)->orderBy('data_inizio')->orderBy('id')->get();
        if ($inCorso->isEmpty()) {
            return self::ultimo($condominio) ?? throw AperturaRifiutataException::senzaEsercizi();
        }
        if ($inCorso->count() > 1) {
            throw AperturaRifiutataException::piuDiUnInCorso($inCorso);
        }

        return $inCorso->first();
    }

    /** L'ultimo esercizio del condominio, per la data di fine (a pari data l'ultimo scritto), o null: la partenza senza un in corso (1219). */
    private static function ultimo(Condominio $condominio): ?Esercizio
    {
        return Esercizio::query()->where('condominio_id', $condominio->id)->whereNotNull('data_fine')->orderByDesc('data_fine')->orderByDesc('id')->first();
    }

    /**
     * Se l'esercizio da cui si parte resta com'è (1219): l'apertura porta a terminato solo quello in corso. Un esercizio bloccato o approvato è chiuso alla
     * scrittura: niente di ciò che c'è scritto passa nel nuovo (`RegistrazioniDelNuovoPeriodo::CHIUSO`).
     */
    public static function restaNelSuoStato(Esercizio $uscente): bool
    {
        return $uscente->stato !== Esercizio::IN_CORSO;
    }

    /**
     * L'esercizio già creato dopo l'in corso (decisione 1121 (3); il 2027 «chiuso» del primo passo del giro a tre passi, bloccato dalla migrazione, 1127 R1):
     * il primo che comincia dopo la fine dell'in corso. Il clic apre quello, con le sue date.
     */
    public static function esistente(Esercizio $uscente): ?Esercizio
    {
        $fine = $uscente->data_fine->toDateString();

        return Esercizio::query()->where('condominio_id', $uscente->condominio_id)->whereKeyNot($uscente->id)->orderBy('data_inizio')->orderBy('id')->get()
            ->first(fn (Esercizio $e) => $e->data_inizio !== null && $e->data_inizio->toDateString() > $fine);
    }

    /**
     * Il nuovo esercizio proposto (decisione 1091): dal giorno dopo la fine dell'in corso, per dodici mesi, «Esercizio 2027» (o «Esercizio 2027/2028» per un
     * periodo che tocca due anni, come `EsercizioDaAprireException::prossimoDopo`). Con un esercizio già creato dopo, quello, con il suo nome e le sue date.
     *
     * @return array{nome: string, data_inizio: string, data_fine: string, etichetta: string}
     */
    public static function prossimo(Esercizio $uscente, ?Esercizio $esistente): array
    {
        if ($esistente !== null) {
            $dal = $esistente->data_inizio->toDateString();
            $al = $esistente->data_fine->toDateString();

            return ['nome' => (string) $esistente->nome, 'data_inizio' => $dal, 'data_fine' => $al, 'etichetta' => self::etichettaDelPeriodo($dal, $al)];
        }
        $p = EsercizioDaAprireException::prossimoDopo($uscente);

        return ['nome' => 'Esercizio ' . $p['etichetta'], 'data_inizio' => $p['dal'], 'data_fine' => $p['al'], 'etichetta' => $p['etichetta']];
    }

    /** Il giorno da cui l'apertura si fa (decisione 1094): il giorno dopo la fine dell'in corso. */
    public static function siApreDal(Esercizio $uscente): string
    {
        return CarbonImmutable::parse($uscente->data_fine->toDateString())->addDay()->toDateString();
    }

    /**
     * La prop `apertura` dell'elenco degli esercizi: l'etichetta del pulsante «Apri il 2027», il giorno da cui si apre, se oggi si apre, l'indirizzo della
     * pagina. Senza un esercizio in corso parte dall'ultimo (1219); null senza nessun esercizio. Con più esercizi in corso conta il più recente: la pagina
     * dice perché non si apre. `finisce` è l'esercizio che finisce, come lo scrive il pulsante «Approva il …»: «il 2026», «l'«Esercizio 2025/2026»».
     *
     * @return array{etichetta: string, si_apre_dal: string, attiva: bool, href: string, finisce: string}|null
     */
    public static function pulsante(Condominio $condominio): ?array
    {
        $uscente = Esercizio::apertoPiuRecente((int) $condominio->id) ?? self::ultimo($condominio);
        if ($uscente === null || $uscente->data_fine === null) {
            return null;
        }
        $prossimo = self::prossimo($uscente, self::esistente($uscente));
        $dal = self::siApreDal($uscente);

        return ['etichetta' => $prossimo['etichetta'], 'si_apre_dal' => $dal, 'attiva' => DateHelper::oggiUtente() >= $dal,
            'href' => route('admin.gestionale.esercizi.apertura', ['condominio' => $condominio->id], false), 'finisce' => self::detto($uscente, 'il')];
    }

    /**
     * Le props della pagina: l'uscente, l'esistente, i controlli, la proposta e le conseguenze. Prima del giorno dopo la fine dell'in corso, senza un in
     * corso o con più d'uno, il rifiuto.
     *
     * @return array<string, mixed>
     */
    public static function pagina(Condominio $condominio): array
    {
        $uscente = self::uscente($condominio);
        $esistente = self::esistente($uscente);
        $prossimo = self::prossimo($uscente, $esistente);
        $dal = self::siApreDal($uscente);
        if (DateHelper::oggiUtente() < $dal) {
            throw AperturaRifiutataException::nonAncora($uscente, $prossimo['nome'], $dal);
        }
        $nuovo = $esistente ?? self::transitorio($condominio, $prossimo);
        // La parte del preventivo che nessun piano chiede (1159 (b), 1160): una volta, per il controllo del passo 1 e per il passo «Il preventivo».
        $nonARate = PreventivoNonARate::dellEsercizio($condominio, $uscente);

        return [
            'uscente' => self::inBreve($uscente),
            'esistente' => $esistente === null ? null : self::inBreve($esistente),
            'controlli' => self::controlli($condominio, $uscente, $esistente, $nuovo, $nonARate),
            'proposta' => self::proposta($uscente, $prossimo, $nonARate),
            'conseguenze' => self::conseguenze($uscente, $nuovo),
            // Le registrazioni che al clic passano nel nuovo (1126), a catene, per gruppi di gestioni: la pagina le conta con le gestioni spuntate al passo 3.
            // I piani rate con tutte le rate nel nuovo periodo passano con le loro emissioni (1126): `piani` e `motivi_dei_piani` stanno accanto ai gruppi.
            'spostamento' => app(RegistrazioniDelNuovoPeriodo::class)->perLaPagina($condominio, $uscente, $nuovo)
                + app(PianiDelNuovoPeriodo::class)->perLaPagina($condominio, $uscente, $nuovo,
                    array_values(array_unique([...self::gestioniCheContinuano($uscente), ...self::gestioniDelNuovo($esistente)]))),
        ];
    }

    // --- I controlli ---------------------------------------------------------------------------------------------------------------

    /**
     * I controlli del passo 1 (progetto §4): nessuno ferma l'apertura. In quest'ordine: `in_corso`, `buco_prima_del_nuovo` (1150), `anni_terminati`,
     * `piani_in_bozza`, `buchi_titolarita`, `oltre_il_confine_passano`, `oltre_il_confine`, `piani_del_nuovo_passano`, `piani_del_nuovo`, `date_da_correggere`, `piani_senza_esercizio`, `preventivo_non_a_rate` (1159 (b), 1160),
     * `ordinarie_che_finiscono` (1186), `senza_ordinaria` (1149), `saldi_liberi`, `passaggi_da_registrare`, `da_emettere`, `ritenute`, `termini`.
     * Quelli che non trovano niente non compaiono; `in_corso`, `passaggi_da_registrare` e `termini` ci sono sempre.
     *
     * Ogni controllo ha `righe` (al più `MASSIMO_RIGHE`) e `altre`, quante righe restano oltre quelle mandate (0 se nessuna; scettico della tappa 3a, B2;
     * 1158): la pagina dice «Vedi le prime 8 di 12», e i controlli con più righe hanno un collegamento alla pagina che le mostra tutte, quando c'è. Quando
     * quella pagina non c'è (`buchi_titolarita`) le righe vanno tutte.
     *
     * @return list<array{chiave: string, livello: string, frase: string, dettaglio: ?string, collegamento: ?array{etichetta: string, href: string}, righe: list<array{frase: string, href: string}>, altre: int}>
     */
    public static function controlli(Condominio $condominio, Esercizio $uscente, ?Esercizio $esistente, Esercizio $nuovo, ?array $nonARate = null,
        ?array $gestioniChePassano = null, ?array $pianiScelti = null, bool $vuoto = false): array
    {
        $acavallo = app(AnnoACavallo::class);
        $dellUscente = $acavallo->perEsercizio($condominio, $uscente, [], 1, self::TUTTE_LE_RIGHE);
        $gestioniChePassano ??= array_values(array_unique([...self::gestioniCheContinuano($uscente), ...self::gestioniDelNuovo($esistente)]));
        // I piani rate che al clic passano nel nuovo: non contano fra i piani in bozza né fra le rate da emettere, e le loro catene passano con loro.
        $decisione = app(PianiDelNuovoPeriodo::class)->decidi($condominio, $uscente, $nuovo, $pianiScelti, $gestioniChePassano, $vuoto);

        return array_values(array_filter([
            self::inCorso($uscente),
            self::bucoPrimaDelNuovo($uscente, $nuovo),
            self::anniTerminati($condominio, $uscente),
            self::pianiInBozza($condominio, $uscente, $decisione['passano']),
            self::buchiDiTitolarita($condominio, $uscente),
            ...self::oltreIlConfine($condominio, $uscente, $nuovo, $dellUscente, $acavallo->perEsercizio($condominio, $nuovo, [], 1, self::TUTTE_LE_RIGHE), $gestioniChePassano,
                $decisione['passano']),
            ...self::pianiDelNuovo($condominio, $uscente, $nuovo, $decisione),
            self::dateDaCorreggere($condominio, $uscente, $dellUscente),
            self::primaDellInizio($condominio, $uscente, $dellUscente),
            self::ordinariaConDateSue($condominio, $uscente),
            self::pianiSenzaEsercizio($condominio, $uscente),
            self::preventivoNonARate($uscente, $nonARate ?? PreventivoNonARate::dellEsercizio($condominio, $uscente)),
            self::ordinarieCheFiniscono($condominio, $uscente, $nuovo),
            self::senzaOrdinaria($condominio, $uscente, $nuovo),
            self::saldiLiberi($condominio, $uscente, $nuovo),
            self::passaggiDaRegistrare($condominio, $uscente),
            self::daEmettere($condominio, $uscente, $decisione['passano']),
            self::ritenute($condominio),
            self::termini($condominio, $uscente, $nuovo),
        ]));
    }

    /**
     * «Il 2026 è l'esercizio in corso ed è finito il 31/12/2026» (1093, 1094); per un anno a cavallo «L'«Esercizio 2025/2026» è in corso ed è finito il …».
     * Senza un in corso (1219), da sapere: «Il condominio non ha un esercizio in corso: si parte dal 2026, che è bloccato ed è finito il 31/12/2026».
     */
    private static function inCorso(Esercizio $uscente): array
    {
        if (! self::restaNelSuoStato($uscente)) {
            $chi = self::solare($uscente) ? ucfirst(self::detto($uscente, 'il')) . ' è l\'esercizio in corso' : ucfirst(self::detto($uscente, 'il')) . ' è in corso';

            return self::controllo('in_corso', 'a_posto', $chi . ' ed è finito il ' . $uscente->data_fine->format('d/m/Y'));
        }
        $stato = Esercizio::statoInParole($uscente->stato);

        return self::controllo('in_corso', 'per_sapere', 'Il condominio non ha un esercizio in corso: si parte ' . self::detto($uscente, 'dal') . ', che è '
            . $stato . ' ed è finito il ' . $uscente->data_fine->format('d/m/Y'),
            ucfirst(self::detto($uscente, 'il')) . ' resta ' . $stato . ': l\'apertura non lo cambia e non sposta niente di ciò che c\'è scritto');
    }

    /**
     * «Fra il 31/12/2026 e il 01/03/2027 restano scoperti 59 giorni: …» (1150), quando l'esercizio già creato dopo l'uscente non comincia il giorno dopo.
     * Le sue date non si cambiano finché non è in corso (1123): l'apertura lo porta in corso con le sue, e i giorni scoperti vanno nel nuovo al suo primo
     * giorno (`EsercizioDellaData`, regola (d)).
     */
    private static function bucoPrimaDelNuovo(Esercizio $uscente, Esercizio $nuovo): ?array
    {
        $buco = self::buco($uscente, $nuovo->data_inizio->toDateString());
        if ($buco === null) {
            return null;
        }
        $giorni = (int) round(abs(CarbonImmutable::parse($buco['dal'])->diffInDays(CarbonImmutable::parse($buco['al'])))) + 1;
        $inizio = $nuovo->data_inizio->format('d/m/Y');

        return self::controllo('buco_prima_del_nuovo', 'per_sapere', 'Fra il ' . $uscente->data_fine->format('d/m/Y') . ' e il ' . $inizio . ' '
            . ($giorni === 1 ? 'resta scoperto 1 giorno: le registrazioni di quel giorno' : 'restano scoperti ' . $giorni . ' giorni: le registrazioni di quei giorni')
            . ' vanno ' . self::detto($nuovo, 'nel') . ' al ' . $inizio . '. Dopo l\'apertura puoi correggere le date ' . self::nominato((string) $nuovo->nome, 'del'));
    }

    /** I giorni scoperti fra la fine dell'uscente e l'inizio del nuovo, il primo e l'ultimo (Y-m-d), o null se il nuovo comincia il giorno dopo (1150). */
    private static function buco(Esercizio $uscente, string $inizioDelNuovo): ?array
    {
        $dal = self::siApreDal($uscente);
        $inizio = substr($inizioDelNuovo, 0, 10);
        if ($inizio <= $dal) {
            return null;
        }

        return ['dal' => $dal, 'al' => CarbonImmutable::parse($inizio)->subDay()->toDateString()];
    }

    /** «Il 2025 non è ancora approvato», per ogni terminato prima dell'uscente, con il rendiconto (1102). */
    private static function anniTerminati(Condominio $condominio, Esercizio $uscente): ?array
    {
        $dal = $uscente->data_inizio->toDateString();
        $terminati = Esercizio::query()->where('condominio_id', $condominio->id)->where('stato', Esercizio::TERMINATO)->whereKeyNot($uscente->id)
            ->orderBy('data_inizio')->get()->filter(fn (Esercizio $e) => $e->data_inizio->toDateString() < $dal)->values();
        if ($terminati->isEmpty()) {
            return null;
        }
        $href = fn (Esercizio $e) => route('admin.gestionale.esercizi.rendiconto.sintesi', ['condominio' => $condominio->id, 'esercizio' => $e->id], false);
        if ($terminati->count() === 1) {
            $t = $terminati->first();

            return self::controllo('anni_terminati', 'per_sapere', ucfirst(self::detto($t, 'il')) . ' non è ancora approvato', null,
                ['etichetta' => 'Apri il rendiconto', 'href' => $href($t)]);
        }

        return self::controllo('anni_terminati', 'per_sapere', ucfirst(self::elenco($terminati->map(fn ($t) => self::detto($t, 'il'))->all()))
            . ' non sono ancora approvati', null,
            ['etichetta' => 'Vedi gli esercizi', 'href' => route('admin.gestionale.esercizi.index', ['condominio' => $condominio->id], false)],
            $terminati->map(fn ($t) => ['frase' => ucfirst(self::detto($t, 'il')) . ' non è ancora approvato', 'href' => $href($t)])->all());
    }

    /** «1 piano del 2026 in bozza, «Rate 2026 bis»: dopo l'apertura non si approva e non si elimina» (1124, 1117). */
    private static function pianiInBozza(Condominio $condominio, Esercizio $uscente, array $passano = []): ?array
    {
        $piani = PianoRate::query()->where('condominio_id', $condominio->id)->where('esercizio_id', $uscente->id)->where('stato', 'bozza')
            ->when($passano !== [], fn ($q) => $q->whereNotIn('id', $passano))->orderBy('id')->get();
        if ($piani->isEmpty()) {
            return null;
        }
        $href = fn (PianoRate $p) => route('admin.gestionale.esercizi.piani-rate.show', ['condominio' => $condominio->id, 'esercizio' => $uscente->id, 'pianoRate' => $p->id], false);
        if ($piani->count() === 1) {
            $p = $piani->first();

            return self::controllo('piani_in_bozza', 'da_guardare', '1 piano ' . self::detto($uscente, 'del') . ' in bozza, «' . $p->nome
                . '»: dopo l\'apertura non si approva e non si elimina', null, ['etichetta' => 'Apri il piano', 'href' => $href($p)]);
        }

        return self::controllo('piani_in_bozza', 'da_guardare', $piani->count() . ' piani ' . self::detto($uscente, 'del')
            . ' in bozza: dopo l\'apertura non si approvano e non si eliminano', null,
            ['etichetta' => 'Apri i piani', 'href' => route('admin.gestionale.esercizi.piani-rate.index', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false)],
            $piani->map(fn (PianoRate $p) => ['frase' => '«' . $p->nome . '»', 'href' => $href($p)])->all());
    }

    /**
     * Le unità con un giorno senza proprietario fra il primo giorno dell'ultimo mese dell'uscente e oggi (Coda 600): «Interno 7: nessun proprietario dal
     * 01/12/2026 al 15/01/2027». Contano le titolarità attive di proprietario e di nudo proprietario, delle unità che ne hanno almeno una: un box senza
     * titolari suoi non è un buco.
     */
    private static function buchiDiTitolarita(Condominio $condominio, Esercizio $uscente): ?array
    {
        $dal = CarbonImmutable::parse($uscente->data_fine->toDateString())->startOfMonth()->toDateString();
        $al = DateHelper::oggiUtente();
        if ($al < $dal) {
            return null;
        }
        $righe = DB::table('anagrafica_immobile as ai')->join('immobili as i', 'i.id', '=', 'ai.immobile_id')
            ->where('i.condominio_id', $condominio->id)->where('ai.attivo', true)->whereIn('ai.tipologia', self::PROPRIETARI)
            ->orderBy('i.id')->get(['i.id', 'i.nome', 'i.interno', 'ai.data_inizio', 'ai.data_fine'])->groupBy('id');
        $buchi = [];
        foreach ($righe as $id => $dellUnita) {
            $periodi = $dellUnita->map(fn ($r) => [$r->data_inizio === null ? '0000-01-01' : substr((string) $r->data_inizio, 0, 10),
                $r->data_fine === null ? '9999-12-31' : substr((string) $r->data_fine, 0, 10)])->sortBy(0)->values()->all();
            $buco = self::primoBuco($periodi, $dal, $al);
            if ($buco !== null) {
                $u = $dellUnita->first();
                $nome = trim((string) $u->nome) !== '' ? (string) $u->nome : 'Interno ' . $u->interno;
                $buchi[] = ['frase' => $nome . ': nessun proprietario dal ' . self::data($buco[0]) . ($buco[1] === null ? ' a oggi' : ' al ' . self::data($buco[1])),
                    'href' => route('admin.gestionale.immobili.show', ['condominio' => $condominio->id, 'immobile' => (int) $id], false)];
            }
        }
        if ($buchi === []) {
            return null;
        }
        if (count($buchi) === 1) {
            return self::controllo('buchi_titolarita', 'da_guardare', $buchi[0]['frase'], null, ['etichetta' => 'Apri l\'unità', 'href' => $buchi[0]['href']]);
        }

        // Nessuna pagina elenca le unità con i giorni senza proprietario: niente collegamento, e le righe tutte, senza il limite di otto.
        return self::controllo('buchi_titolarita', 'da_guardare', count($buchi) . ' unità hanno giorni senza proprietario fra il ' . self::data($dal) . ' e oggi',
            null, null, $buchi, tutte: true);
    }

    /**
     * Il primo tratto di [dal, al] che nessun periodo copre: [primo giorno, ultimo giorno] o [primo giorno, null] se arriva a oggi; null se non c'è.
     *
     * @param  list<array{0: string, 1: string}>  $periodi  ordinati per inizio
     * @return array{0: string, 1: ?string}|null
     */
    private static function primoBuco(array $periodi, string $dal, string $al): ?array
    {
        $giorno = $dal;
        foreach ($periodi as [$inizio, $fine]) {
            if ($fine < $giorno) {
                continue;
            }
            if ($inizio > $giorno) {
                $prima = CarbonImmutable::parse($inizio)->subDay()->toDateString();

                return $prima >= $al ? [$giorno, null] : [$giorno, $prima];
            }
            if ($fine >= $al) {
                return null;
            }
            $giorno = CarbonImmutable::parse($fine)->addDay()->toDateString();
        }

        return $giorno <= $al ? [$giorno, null] : null;
    }

    /**
     * Le gestioni che un nuovo esercizio già creato ha già agganciate: il clic le trova, e le registrazioni delle loro catene passano.
     *
     * @return list<int>
     */
    private static function gestioniDelNuovo(?Esercizio $esistente): array
    {
        return $esistente === null || ! $esistente->exists ? []
            : DB::table('esercizio_gestione')->where('esercizio_id', $esistente->id)->orderBy('gestione_id')->pluck('gestione_id')->map(fn ($g) => (int) $g)->all();
    }

    /**
     * Le gestioni che il nuovo esercizio avrà se non si cambia niente al passo 3: la prima ordinaria e quelle che la proposta spunta (`continua`).
     *
     * @return list<int>
     */
    private static function gestioniCheContinuano(Esercizio $uscente): array
    {
        [$ordinaria, , $agganciabili] = self::gestioniDellUscente($uscente);
        $ids = $ordinaria === null ? [] : [(int) $ordinaria->id];
        foreach ($agganciabili as $g) {
            if (self::continua($g, $uscente)[0]) {
                $ids[] = (int) $g->id;
            }
        }

        return $ids;
    }

    /**
     * Le registrazioni dell'uscente datate dopo la sua fine e quelle di altri esercizi datate nel nuovo periodo (`AnnoACavallo`, 1107; 1126): due controlli.
     * `oltre_il_confine_passano`, «Per sapere»: ciò che al clic passa nel nuovo (`RegistrazioniDelNuovoPeriodo`), con il numero e l'importo. `oltre_il_confine`,
     * «Da guardare»: ciò che resta dov'è, con il perché di ogni riga, e la frase di prima («Si stornano e si rifanno»). `$gestioniChePassano` sono le gestioni
     * che il nuovo avrà: una registrazione di un'altra gestione resta, e la riga dice quale spuntare al passo 3.
     *
     * @param  list<int>  $gestioniChePassano
     * @param  list<int>  $siSpostano  i piani rate che al clic passano: le loro emissioni passano con loro
     * @return list<array<string, mixed>>
     */
    private static function oltreIlConfine(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, array $dellUscente, array $delNuovo, array $gestioniChePassano,
        array $siSpostano = []): array
    {
        $servizio = app(RegistrazioniDelNuovoPeriodo::class);
        $catene = $servizio->catene($condominio, $uscente, $nuovo->data_inizio->toDateString(), $nuovo->data_fine->toDateString(), $nuovo->exists ? (int) $nuovo->id : null);
        $conto = $servizio->conto($catene, $gestioniChePassano, $nuovo->data_inizio->toDateString(), $nuovo->data_fine->toDateString(), $siSpostano);
        $passano = [];
        foreach ($catene as $c) {
            foreach ($c['righe'] as $r) {
                if (! isset($conto['restano']['righe'][(int) $r['scrittura_id']])) {
                    $passano[(int) $r['scrittura_id']] = $r;
                }
            }
        }
        $controlli = [];
        if ($passano !== []) {
            uasort($passano, fn ($a, $b) => [$a['data'], $a['scrittura_id']] <=> [$b['data'], $b['scrittura_id']]);
            $n = count($passano);
            $controlli[] = self::controllo('oltre_il_confine_passano', 'per_sapere',
                'Al clic ' . ($n === 1 ? 'passa ' : 'passano ') . self::detto($nuovo, 'nel') . ': ' . $n . ($n === 1 ? ' registrazione' : ' registrazioni')
                . ' (' . MoneyHelper::format((int) array_sum(array_column($passano, 'importo'))) . ')',
                'Passano insieme alle fatture e alle deleghe F24 a cui sono legate: la conferma le conta per tipo',
                self::elencoCompleto($condominio, $uscente, $n), [], gruppi: self::perTipo($condominio, array_values($passano)));
        }

        $fine = $uscente->data_fine->toDateString();
        $righe = [];
        foreach ($dellUscente['righe'] as $r) {
            if ($r['verso'] === 'A' && $r['data'] > $fine && ! isset($passano[(int) $r['scrittura_id']])) {
                $righe[$r['scrittura_id']] = $r;
            }
        }
        foreach ($delNuovo['righe'] as $r) {
            // Le registrazioni del vecchio datate nel nuovo periodo stanno anche qui, nel verso B: quelle che passano non si ripetono.
            if ($r['verso'] === 'B' && ! isset($passano[(int) $r['scrittura_id']])) {
                $righe[$r['scrittura_id']] ??= $r + ['motivo' => RegistrazioniDelNuovoPeriodo::ALTRO_ESERCIZIO];
            }
        }
        if ($righe === []) {
            return $controlli;
        }
        uasort($righe, fn ($a, $b) => [$a['data'], $a['scrittura_id']] <=> [$b['data'], $b['scrittura_id']]);
        $frasi = RegistrazioniDelNuovoPeriodo::frasi($uscente, $nuovo);
        $nomi = DB::table('gestioni')->where('condominio_id', $condominio->id)->pluck('nome', 'id')->all();
        // Una gestione si spunta al passo 3 solo se lì c'è: le agganciabili dell'uscente.
        $spuntabili = self::gestioniSpuntabili($uscente);
        $perche = function (array $r) use ($conto, $frasi, $nomi, $nuovo, $spuntabili): ?string {
            $r = $conto['restano']['righe'][(int) $r['scrittura_id']] ?? $r;
            $motivo = $r['motivo'] ?? null;
            if ($motivo === RegistrazioniDelNuovoPeriodo::GESTIONE) {
                $mancanti = $r['gestioni_mancanti'];
                $nomiDelleMancanti = array_map(fn ($id) => '«' . ($nomi[$id] ?? $id) . '»', $mancanti);
                $perLaGestione = 'sono di una gestione che ' . self::detto($nuovo, 'il') . ' non ha';

                return array_diff($mancanti, $spuntabili) === [] ? $perLaGestione . ': spunta ' . self::elenco($nomiDelleMancanti) . ' al passo 3 per portarle' : $perLaGestione;
            }

            return $motivo === null ? null : ($frasi[$motivo] ?? null);
        };
        // Il consiglio, per ogni motivo che c'è fra le registrazioni: non per tutte lo stesso.
        $consigli = RegistrazioniDelNuovoPeriodo::consigli($uscente, $nuovo);
        $motivi = [];
        foreach ($righe as $r) {
            $motivi[$conto['restano']['righe'][(int) $r['scrittura_id']]['motivo'] ?? $r['motivo'] ?? RegistrazioniDelNuovoPeriodo::ALTRO_ESERCIZIO] = true;
        }
        $consiglio = [];
        foreach (array_keys($motivi) as $motivo) {
            if ($motivo === RegistrazioniDelNuovoPeriodo::GESTIONE) {
                $mancanti = array_unique(array_merge(...array_map(fn ($r) => $conto['restano']['righe'][(int) $r['scrittura_id']]['gestioni_mancanti'] ?? [], array_values($righe))));
                $consiglio[] = array_diff($mancanti, $spuntabili) === [] ? 'Spunta la gestione al passo 3 per portarle ' . self::detto($nuovo, 'nel')
                    : 'Restano ' . self::detto($uscente, 'nel') . ' con la loro gestione';

                continue;
            }
            $consiglio[] = $consigli[$motivo] ?? null;
        }
        $consiglio = array_values(array_unique(array_filter($consiglio)));
        $numero = count($righe);
        $importo = (int) array_sum(array_column($righe, 'importo'));
        $tutteDellUscente = collect($righe)->every(fn ($r) => (int) $r['esercizio_id'] === (int) $uscente->id);
        $nelNuovo = collect($righe)->every(fn ($r) => $r['data'] >= $nuovo->data_inizio->toDateString() && $r['data'] <= $nuovo->data_fine->toDateString());
        $uno = $numero === 1;
        $quando = ($uno ? 'datata ' : 'datate ') . ($nelNuovo ? self::detto($nuovo, 'nel') : 'dopo il ' . $uscente->data_fine->format('d/m/Y'));
        $dove = ($uno ? 'scritta ' : 'scritte ') . ($tutteDellUscente ? self::detto($uscente, 'nel') : 'in altri esercizi');

        $controlli[] = self::controllo('oltre_il_confine', 'da_guardare',
            $numero . ($uno ? ' registrazione ' : ' registrazioni ') . $quando . ' e ' . $dove . ' (' . MoneyHelper::format($importo) . ')',
            implode('. ', $consiglio), self::elencoCompleto($condominio, $uscente, $numero), [], gruppi: self::perTipo($condominio, array_values($righe), $perche));

        return $controlli;
    }

    /**
     * Le gestioni che si spuntano al passo 3: le agganciabili dell'uscente.
     *
     * @return list<int>
     */
    public static function gestioniSpuntabili(Esercizio $uscente): array
    {
        return array_map(fn (Gestione $g) => (int) $g->id, self::gestioniDellUscente($uscente)[2]->all());
    }

    /**
     * I piani rate con tutte le rate nel periodo del nuovo (1126): `piani_del_nuovo_passano` («Per sapere»), quelli che al clic passano con le loro emissioni, e
     * `piani_del_nuovo` («Da guardare»), quelli che restano, con il perché di ognuno. `$decisione` è quella di `PianiDelNuovoPeriodo::decidi`.
     *
     * @param  array{passano: list<int>, restano: array<int, array{motivo: string, frase: string}>, candidati: array<int, array<string,mixed>>}  $decisione
     * @return list<array<string, mixed>>
     */
    private static function pianiDelNuovo(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, array $decisione): array
    {
        $candidati = $decisione['candidati'];
        $elenco = route('admin.gestionale.esercizi.piani-rate.index', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false);
        $collegamento = fn (array $ids) => count($ids) === 1
            ? ['etichetta' => 'Apri il piano', 'href' => $candidati[$ids[0]]['href']]
            : ['etichetta' => 'Vedi i piani', 'href' => $elenco];
        $nelNuovo = self::detto($nuovo, 'nel');
        $nelVecchio = self::detto($uscente, 'nel');
        $controlli = [];

        $passano = $decisione['passano'];
        if ($passano !== []) {
            $rate = fn (array $p) => $p['rate']['numero'] . ($p['rate']['numero'] === 1 ? ' rata' : ' rate') . ' dal ' . self::data($p['rate']['dal']) . ' al ' . self::data($p['rate']['al']);
            if (count($passano) === 1) {
                $p = $candidati[$passano[0]];
                $frase = 'Al clic passa ' . $nelNuovo . ' il piano rate «' . $p['nome'] . '» (' . $rate($p) . '): al passo 5 puoi lasciarlo ' . $nelVecchio;
            } else {
                $frase = 'Al clic passano ' . $nelNuovo . ' ' . count($passano) . ' piani rate: al passo 5 puoi lasciarli ' . $nelVecchio;
            }
            $controlli[] = self::controllo('piani_del_nuovo_passano', 'per_sapere', $frase, null, $collegamento($passano),
                count($passano) === 1 ? [] : array_map(fn (int $id) => ['frase' => '«' . $candidati[$id]['nome'] . '» (' . $rate($candidati[$id]) . ')', 'href' => $candidati[$id]['href']], $passano));
        }

        $restano = array_keys($decisione['restano']);
        if ($restano !== []) {
            $n = count($restano);
            $controlli[] = self::controllo('piani_del_nuovo', 'da_guardare',
                $n . ($n === 1 ? ' piano rate con tutte le rate ' : ' piani rate con tutte le rate ') . $nelNuovo . ($n === 1 ? ' resta ' : ' restano ') . $nelVecchio,
                'Restano ' . $nelVecchio . ' con le loro rate: si incassano lì, e il rendiconto ' . self::detto($uscente, 'del') . ' conta le loro quote',
                $collegamento($restano),
                array_map(fn (int $id) => ['frase' => '«' . $candidati[$id]['nome'] . '»: ' . $decisione['restano'][$id]['frase'], 'href' => $candidati[$id]['href']], $restano));
        }

        return $controlli;
    }

    /** Una registrazione nel riquadro «Per tipo»: la descrizione (la causale o il tipo), la data, l'importo e, se è diverso da quello delle altre, il perché. */
    private static function rigaDelConfine(Condominio $condominio, array $r, ?string $perche = null): array
    {
        return ['descrizione' => trim((string) $r['causale']) !== '' ? (string) $r['causale'] : (string) $r['etichetta'], 'data' => substr((string) $r['data'], 0, 10),
            'importo' => (int) $r['importo'], 'nota' => $perche,
            'href' => route('admin.gestionale.scritture.show', ['condominio' => $condominio->id, 'scrittura' => $r['scrittura_id']], false)];
    }

    /**
     * Il riquadro «Per tipo» di un controllo con registrazioni (decisione 1228): una riga per tipo, nell'ordine delle categorie di `AnnoACavallo`, con quante
     * sono, la prima e l'ultima data, il totale e le prime `RIGHE_DEL_GRUPPO` registrazioni. Il perché si dice una volta (`motivo`) quando è lo stesso per
     * tutte; altrimenti sulla riga.
     *
     * @param  list<array<string,mixed>>  $righe  tutte, già in ordine di data
     * @return array{motivo: ?string, gruppi: list<array{tipo: string, etichetta: string, numero: int, dal: string, al: string, importo: int, righe: list<array<string,mixed>>, altre: int}>}
     */
    private static function perTipo(Condominio $condominio, array $righe, ?callable $perche = null): array
    {
        $motivi = $perche === null ? [] : array_values(array_unique(array_map(fn ($r) => (string) ($perche($r) ?? ''), $righe)));
        $unico = count($motivi) === 1 && $motivi[0] !== '' ? $motivi[0] : null;
        $gruppi = [];
        foreach ($righe as $r) {
            $tipo = (string) $r['categoria'];
            $giorno = substr((string) $r['data'], 0, 10);
            $gruppi[$tipo] ??= ['tipo' => $tipo, 'numero' => 0, 'dal' => $giorno, 'al' => $giorno, 'importo' => 0, 'righe' => []];
            $gruppi[$tipo]['numero']++;
            $gruppi[$tipo]['dal'] = min($gruppi[$tipo]['dal'], $giorno);
            $gruppi[$tipo]['al'] = max($gruppi[$tipo]['al'], $giorno);
            $gruppi[$tipo]['importo'] += (int) $r['importo'];
            if (count($gruppi[$tipo]['righe']) < self::RIGHE_DEL_GRUPPO) {
                $gruppi[$tipo]['righe'][] = self::rigaDelConfine($condominio, $r, $perche !== null && count($motivi) > 1 ? $perche($r) : null);
            }
        }
        $ordine = array_flip(array_keys(AnnoACavallo::CATEGORIE));
        uksort($gruppi, fn ($a, $b) => ($ordine[$a] ?? 99) <=> ($ordine[$b] ?? 99));

        return ['motivo' => $unico, 'gruppi' => array_values(array_map(fn (array $g) => $g + [
            'etichetta' => $g['numero'] === 1 ? (self::UNA_REGISTRAZIONE[$g['tipo']] ?? (AnnoACavallo::CATEGORIE[$g['tipo']] ?? $g['tipo'])) : (AnnoACavallo::CATEGORIE[$g['tipo']] ?? $g['tipo']),
            'altre' => $g['numero'] - count($g['righe']),
        ], $gruppi))];
    }

    /** «Elenco completo», a destra del riquadro: i controlli del rendiconto dell'uscente, dove le registrazioni sono tutte (1228). */
    private static function elencoCompleto(Condominio $condominio, Esercizio $uscente, int $numero): array
    {
        return ['etichetta' => $numero === 1 ? 'Vedi la registrazione' : 'Elenco completo',
            'href' => route('admin.gestionale.esercizi.rendiconto.controlli', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false)];
    }

    /**
     * Le date dell'uscente forse sbagliate (1126 (1), primo punto): le sue registrazioni fuori da ogni esercizio sono più di quelle nel suo periodo (il
     * criterio `prevale` di `AnnoACavallo`). «Il 2026 tiene 5 registrazioni del 2027: correggi le date», con la modifica dell'esercizio.
     */
    private static function dateDaCorreggere(Condominio $condominio, Esercizio $uscente, array $dellUscente): ?array
    {
        $fuori = $dellUscente['fuori_da_ogni_esercizio'];
        if (! $fuori['prevale']) {
            return null;
        }
        $perAnno = [];
        foreach ($dellUscente['righe'] as $r) {
            if ($r['verso'] === 'A' && ($r['senza_esercizio'] ?? false) && $r['categoria'] !== 'fattura_pregressa') {
                $anno = substr($r['data'], 0, 4);
                $perAnno[$anno] = ($perAnno[$anno] ?? 0) + 1;
            }
        }
        ksort($perAnno);
        $parti = [];
        foreach ($perAnno as $anno => $n) {
            $parti[] = ($parti === [] ? $n . ' ' . ($n === 1 ? 'registrazione' : 'registrazioni') : $n) . ' del ' . $anno;
        }

        return self::controllo('date_da_correggere', 'da_guardare', ucfirst(self::detto($uscente, 'il')) . ' tiene ' . self::elenco($parti) . ': correggi le date',
            'Nel suo periodo ne tiene ' . $fuori['nel_periodo'] . ': se le date dell\'esercizio sono sbagliate, correggile prima di aprire il nuovo',
            ['etichetta' => 'Correggi le date', 'href' => route('admin.gestionale.esercizi.edit', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false)]);
    }

    /**
     * Le registrazioni dell'uscente datate prima del suo inizio, in nessun esercizio (Coda 1002): quelle che «Modifica esercizio» lascia fuori quando sposta
     * l'inizio in avanti, e il suo dialogo dice «le trovi nei controlli dell'apertura». Restano nell'uscente e il suo riepilogo le conta; l'apertura non le
     * sposta. «2 registrazioni datate prima del 01/03/2026 e scritte nell'«Esercizio 2026» (€ 500,00)». Quelle dopo la fine sono di `oltreIlConfine`;
     * quando le registrazioni fuori sono più di quelle dentro le dice `dateDaCorreggere`, e qui si tace. Le fatture pregresse hanno la data di prima per
     * scelta e non contano. Non ferma il clic.
     */
    private static function primaDellInizio(Condominio $condominio, Esercizio $uscente, array $dellUscente): ?array
    {
        if ($dellUscente['fuori_da_ogni_esercizio']['prevale']) {
            return null;
        }
        $dal = $uscente->data_inizio->toDateString();
        $righe = array_values(array_filter($dellUscente['righe'], fn ($r) => $r['verso'] === 'A' && $r['data'] < $dal && ($r['senza_esercizio'] ?? false)
            && $r['categoria'] !== 'fattura_pregressa'));
        if ($righe === []) {
            return null;
        }
        $n = count($righe);
        $uno = $n === 1;

        return self::controllo('prima_dell_inizio', 'per_sapere',
            $n . ($uno ? ' registrazione datata' : ' registrazioni datate') . ' prima del ' . $uscente->data_inizio->format('d/m/Y') . ' e '
            . ($uno ? 'scritta ' : 'scritte ') . self::detto($uscente, 'nel') . ' (' . MoneyHelper::format((int) array_sum(array_column($righe, 'importo'))) . ')',
            ($uno ? 'La sua data non sta in nessun esercizio: resta ' : 'La loro data non sta in nessun esercizio: restano ') . self::detto($uscente, 'nel')
            . ($uno ? ', e il suo riepilogo la conta' : ', e il suo riepilogo le conta'),
            self::elencoCompleto($condominio, $uscente, $n), [], gruppi: self::perTipo($condominio, $righe));
    }

    /**
     * La prima ordinaria nata con l'uscente con date diverse dalle sue (Coda 986, decisione 1206 (2)): i dati scritti prima che le date della gestione
     * seguissero quelle dell'esercizio (`DateDellaPrimaOrdinaria`). I suoi piani rate contano solo i giorni in comune, e in una vendita le quote si dividono su
     * quelli. «La gestione «Ordinaria» va dal 01/01/2026 al 31/12/2026: non sono le date dell'«Esercizio 2026», allineale», con la modifica della gestione.
     * Un'ordinaria nata con un esercizio di prima tiene le date del suo primo anno, e nell'uscente vale con la riga della pivot: lì il controllo tace. Non
     * ferma il clic.
     */
    private static function ordinariaConDateSue(Condominio $condominio, Esercizio $uscente): ?array
    {
        $ordinaria = self::primaOrdinaria($uscente);
        if ($ordinaria === null || $ordinaria->data_inizio === null || $ordinaria->data_fine === null) {
            return null;
        }
        $dal = $ordinaria->data_inizio->toDateString();
        $al = $ordinaria->data_fine->toDateString();
        if ($dal === $uscente->data_inizio->toDateString() && $al === $uscente->data_fine->toDateString()) {
            return null;
        }
        $primo = $ordinaria->esercizi()->orderBy('esercizi.data_inizio')->orderBy('esercizi.id')->first();
        if ($primo === null || (int) $primo->id !== (int) $uscente->id) {
            return null;
        }
        $daComune = max($dal, $uscente->data_inizio->toDateString());
        $alComune = min($al, $uscente->data_fine->toDateString());
        $dettaglio = $daComune <= $alComune
            ? 'I suoi piani rate contano solo i giorni in comune, dal ' . self::data($daComune) . ' al ' . self::data($alComune)
                . ': in una vendita le quote si dividono su quei giorni'
            : 'Nessun giorno in comune con ' . self::detto($uscente, 'il') . ': i suoi piani rate contano le date dell\'esercizio, ma la gestione ne dice altre';

        return self::controllo('ordinaria_con_date_sue', 'da_guardare', 'La gestione «' . $ordinaria->nome . '» va dal ' . self::data($dal) . ' al ' . self::data($al)
            . ': non sono le date ' . self::detto($uscente, 'del') . ', allineale', $dettaglio,
            ['etichetta' => 'Correggi le date della gestione', 'href' => route('admin.gestionale.esercizi.gestioni.edit',
                ['condominio' => $condominio->id, 'esercizio' => $uscente->id, 'gestione' => $ordinaria->id], false)]);
    }

    /**
     * I piani rate senza esercizio (G1-08): dopo l'apertura non si sa di quale anno sono. Con più piani, il collegamento va all'elenco dei piani dell'uscente
     * se li mostra tutti: l'elenco tiene i piani senza esercizio la cui competenza è l'uscente (`PianoRateController::pianiSenzaEsercizioIn`); se uno è di un
     * altro anno, niente collegamento, e ogni riga porta al suo piano.
     */
    private static function pianiSenzaEsercizio(Condominio $condominio, Esercizio $uscente): ?array
    {
        $piani = PianoRate::query()->with('gestione')->where('condominio_id', $condominio->id)->whereNull('esercizio_id')->orderBy('id')->get();
        if ($piani->isEmpty()) {
            return null;
        }
        $href = fn (PianoRate $p) => route('admin.gestionale.esercizi.piani-rate.show', ['condominio' => $condominio->id, 'esercizio' => $uscente->id, 'pianoRate' => $p->id], false);
        if ($piani->count() === 1) {
            return self::controllo('piani_senza_esercizio', 'da_guardare', '1 piano rate senza esercizio, «' . $piani->first()->nome
                . '»: dagli il suo esercizio prima di aprire il nuovo', null, ['etichetta' => 'Apri il piano', 'href' => $href($piani->first())]);
        }
        $competenza = app(CompetenzaDelPiano::class);
        $tuttiNellElenco = $piani->every(fn (PianoRate $p) => (int) ($competenza->esercizioDelPiano($p)?->id ?? 0) === (int) $uscente->id);

        return self::controllo('piani_senza_esercizio', 'da_guardare', $piani->count() . ' piani rate senza esercizio: dagli il loro esercizio prima di aprire il nuovo',
            null, $tuttiNellElenco ? ['etichetta' => 'Apri i piani',
                'href' => route('admin.gestionale.esercizi.piani-rate.index', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false)] : null,
            $piani->take(self::MASSIMO_RIGHE)->map(fn (PianoRate $p) => ['frase' => '«' . $p->nome . '»', 'href' => $href($p)])->values()->all(), $piani->count());
    }

    /**
     * «Pulizie: € 200,00 del preventivo 2026 non sono a rate» (1159 (b), 1160; righe K127 e K128 del laboratorio): la parte del preventivo dell'uscente
     * che nessun suo piano chiede (`PreventivoNonARate`). Dopo il clic non si mette più a rate, e la recupererà il conguaglio all'approvazione del
     * rendiconto (al futuro, 1157); le voci con le tre cifre sono nel passo «Il preventivo». Con più voci, una riga per voce.
     */
    private static function preventivoNonARate(Esercizio $uscente, array $nonARate): ?array
    {
        $voci = $nonARate['voci'];
        // Da un esercizio bloccato o approvato (1219) non si mette più niente a rate: il consiglio non si può seguire (la (v) della prova insieme).
        if ($voci === [] || self::restaNelSuoStato($uscente)) {
            return null;
        }
        $anno = self::anno($uscente);
        $frase = count($voci) === 1
            ? $voci[0]['nome'] . ': ' . MoneyHelper::format($voci[0]['non_a_rate_cents']) . ' del preventivo ' . $anno . ' non sono a rate'
            : MoneyHelper::format($nonARate['non_a_rate_cents']) . ' del preventivo ' . $anno . ' non sono a rate, in ' . count($voci) . ' voci';
        $dettaglio = 'Per chiederli subito a chi è condòmino nel ' . self::etichettaDelPeriodo($uscente->data_inizio->toDateString(), $uscente->data_fine->toDateString())
            . ', mettili a rate prima di aprire; altrimenti li recupererà il conguaglio, quando si approverà il rendiconto ' . $anno
            . '. Le voci sono nel passo «Il preventivo»';
        // Una riga per voce, con la sua gestione e il suo collegamento (1229 (5)): quattro «Spese generali» di quattro ordinarie non si confondono più.
        $righe = count($voci) === 1 ? [] : array_map(fn (array $v) => ['descrizione' => $v['nome'], 'nota' => $v['gestione'], 'importo' => (int) $v['non_a_rate_cents'],
            'href' => $v['piani']['href'] ?? $nonARate['piani']['href']], $voci);

        return self::controllo('preventivo_non_a_rate', 'da_guardare', $frase, $dettaglio, $nonARate['piani'], $righe);
    }

    /**
     * «3 ordinarie finiscono con il 2026, «Scala B», «Scala C» e «Scala D»: scegli quali continuano nel 2027» (1186): le altre ordinarie attive la cui fine è
     * l'ultimo giorno dell'uscente. Ogni scala può avere bisogno della sua gestione anche nel nuovo esercizio: il programma non sceglie, e le spunte si
     * mettono a mano nel passo «Le gestioni». Non ferma il clic.
     */
    private static function ordinarieCheFiniscono(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo): ?array
    {
        $da = self::gestioniDellUscente($uscente)[2]->filter(fn (Gestione $g) => self::finisceConLUscente($g, $uscente))->values();
        if ($da->isEmpty()) {
            return null;
        }
        $nomi = self::elenco($da->map(fn (Gestione $g) => '«' . $g->nome . '»')->all());
        $frase = $da->count() === 1
            ? $nomi . ' finisce con ' . self::detto($uscente, 'il') . ': scegli se continua ' . self::detto($nuovo, 'nel')
            : $da->count() . ' ordinarie finiscono con ' . self::detto($uscente, 'il') . ', ' . $nomi . ': scegli quali continuano ' . self::detto($nuovo, 'nel');

        return self::controllo('ordinarie_che_finiscono', 'da_guardare', $frase, 'Ogni ordinaria può tenere la sua gestione anche nel nuovo esercizio. Le spunti nel passo «Le gestioni»',
            ['etichetta' => 'Gestioni ' . self::detto($uscente, 'del'),
                'href' => route('admin.gestionale.esercizi.gestioni.index', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false)]);
    }

    /** Un'altra ordinaria la cui fine è l'ultimo giorno dell'uscente: né «Continua» né «Finita», la sceglie l'amministratore (1186). */
    private static function finisceConLUscente(Gestione $gestione, Esercizio $uscente): bool
    {
        return $gestione->tipo === 'ordinaria' && $gestione->data_fine !== null && $gestione->data_fine->toDateString() === $uscente->data_fine->toDateString();
    }

    /** «Il condominio non ha una gestione ordinaria: il 2027 si apre senza preventivo» (1149): l'uscente non ha un'ordinaria da agganciare. Il clic apre lo stesso. */
    private static function senzaOrdinaria(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo): ?array
    {
        if (self::gestioniDellUscente($uscente)[0] !== null) {
            return null;
        }

        return self::controllo('senza_ordinaria', 'da_guardare', 'Il condominio non ha una gestione ordinaria: ' . self::detto($nuovo, 'il') . ' si apre senza preventivo',
            null, ['etichetta' => 'Gestioni ' . self::detto($uscente, 'del'),
                'href' => route('admin.gestionale.esercizi.gestioni.index', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false)]);
    }

    /**
     * «€ 85,00 a debito e € 40,00 a credito di saldi liberi del 2026: il piano del 2027 li prende se li spunti; in più 16 saldi dei passaggi (vendite e
     * successioni), che sull'unità si compensano» (1106, `SaldiDelPiano`; 1156). Senza i debiti verso i fornitori.
     *
     * Contano le gestioni che continuano nel nuovo: l'ordinaria e le straordinarie che la proposta spunta (scettico della tappa 3a, B7). Il saldo di una
     * gestione che non si aggancia nessun piano del nuovo lo prende. I saldi dei passaggi sono le coppie che scrive il programma, quelle del conguaglio
     * (`subentro_id`) e quelle dei versamenti degli eredi (`passaggio_id` con l'origine automatica, `VersamentoDegliEredi::rigaDellaCoppia`): sull'unità
     * sommano zero, e si dicono a parte, con il numero.
     */
    private static function saldiLiberi(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo): ?array
    {
        [$ordinaria, , $straordinarie] = self::gestioniDellUscente($uscente);
        $gestioni = $straordinarie->filter(fn (Gestione $g) => self::continua($g, $uscente)[0])->map(fn (Gestione $g) => (int) $g->id)->values()->all();
        if ($ordinaria !== null) {
            array_unshift($gestioni, (int) $ordinaria->id);
        }
        if ($gestioni === []) {
            return null;
        }
        $delPassaggio = "(subentro_id IS NOT NULL OR (passaggio_id IS NOT NULL AND origine = 'automatico'))";
        $r = DB::table('saldi')->where('esercizio_id', $uscente->id)->whereIn('gestione_id', $gestioni)->where('is_applicato', false)->whereNull('fornitore_id')
            ->where('saldo_iniziale', '!=', 0)
            ->selectRaw('COALESCE(SUM(CASE WHEN NOT ' . $delPassaggio . ' AND saldo_iniziale > 0 THEN saldo_iniziale ELSE 0 END), 0) as debito, '
                . 'COALESCE(SUM(CASE WHEN NOT ' . $delPassaggio . ' AND saldo_iniziale < 0 THEN -saldo_iniziale ELSE 0 END), 0) as credito, '
                . 'COALESCE(SUM(CASE WHEN ' . $delPassaggio . ' THEN 1 ELSE 0 END), 0) as dei_passaggi')->first();
        [$debito, $credito, $passaggi] = [(int) ($r->debito ?? 0), (int) ($r->credito ?? 0), (int) ($r->dei_passaggi ?? 0)];
        if ($debito === 0 && $credito === 0 && $passaggi === 0) {
            return null;
        }
        // Dove sono (1229 (3)): nel wizard non si spuntano; dopo l'apertura sono già spuntati in «Saldi pregressi» del nuovo piano rate (1106).
        $prende = 'dopo l\'apertura li trovi già spuntati in «Saldi pregressi», quando crei il piano rate ' . self::detto($nuovo, 'del') . '; lì si possono togliere';
        if ($debito === 0 && $credito === 0) {
            $frase = $passaggi === 1
                ? '1 saldo di un passaggio (vendita o successione) ' . self::detto($uscente, 'del') . ': dopo l\'apertura lo trovi già spuntato in «Saldi pregressi», quando crei il piano rate '
                    . self::detto($nuovo, 'del') . '; lì si può togliere'
                : $passaggi . ' saldi dei passaggi (vendite e successioni) ' . self::detto($uscente, 'del') . ', che sull\'unità si compensano: ' . $prende;
        } else {
            $cifre = $debito > 0 && $credito > 0
                ? MoneyHelper::format($debito) . ' a debito e ' . MoneyHelper::format($credito) . ' a credito'
                : MoneyHelper::format($debito + $credito);
            $frase = $cifre . ' di saldi liberi ' . self::detto($uscente, 'del') . ': ' . $prende . match (true) {
                $passaggi === 0 => '',
                $passaggi === 1 => '; in più 1 saldo di un passaggio (vendita o successione)',
                default => '; in più ' . $passaggi . ' saldi dei passaggi (vendite e successioni), che sull\'unità si compensano',
            };
        }

        return self::controllo('saldi_liberi', 'per_sapere', $frase, null,
            ['etichetta' => 'Saldi ' . self::detto($uscente, 'del'), 'href' => route('admin.gestionale.saldi.index', ['condominio' => $condominio->id], false)]);
    }

    /**
     * Sempre (1143 (3)): le vendite e le successioni dell'anno che finisce si registrano prima che il suo rendiconto sia approvato. Con il numero di quelle
     * già registrate nel periodo dell'uscente, per la data dell'atto (i passaggi registrati insieme contano uno; le pertinenze e gli annullati no): «2 vendite
     * o successioni registrate nel 2026. Se ce ne sono altre, registrale prima che il rendiconto 2026 sia approvato»; senza, «Se ci sono vendite o
     * successioni del 2026 non ancora registrate, registrale prima che …».
     */
    private static function passaggiDaRegistrare(Condominio $condominio, Esercizio $uscente): ?array
    {
        // Da un esercizio bloccato o approvato (1219) un passaggio del suo periodo non cambia più il suo rendiconto: il consiglio non si può seguire (la (v)).
        if (self::restaNelSuoStato($uscente)) {
            return null;
        }
        $dal = $uscente->data_inizio->toDateString();
        $al = $uscente->data_fine->toDateString();
        $numero = Subentro::query()->where('condominio_id', $condominio->id)->whereNull('subentro_padre_id')->whereIn('tipo_passaggio', ['vendita', 'successione'])
            ->get(['id', 'insieme_id', 'decorrenza', 'data_atto'])
            ->filter(function (Subentro $p) use ($dal, $al) {
                $giorno = substr((string) ($p->data_atto ?? $p->decorrenza), 0, 10);

                return $giorno >= $dal && $giorno <= $al;
            })
            ->map(fn (Subentro $p) => (int) ($p->insieme_id ?? $p->id))->unique()->count();
        $periodo = self::etichettaDelPeriodo($dal, $al);
        $prima = 'registrale prima che il rendiconto ' . self::anno($uscente) . ' sia approvato';
        $frase = $numero === 0
            ? 'Se ci sono vendite o successioni del ' . $periodo . ' non ancora registrate, ' . $prima
            : ($numero === 1 ? '1 vendita o successione registrata' : $numero . ' vendite o successioni registrate') . ' nel ' . $periodo
                . '. Se ce ne sono altre, ' . $prima;

        return self::controllo('passaggi_da_registrare', 'per_sapere', $frase, null,
            ['etichetta' => 'Registra un passaggio', 'href' => route('admin.gestionale.immobili.index', ['condominio' => $condominio->id], false)]);
    }

    /** Le rate dell'uscente da emettere (anche dei piani emessi a metà) e le fatture da approvare (G1-05). */
    private static function daEmettere(Condominio $condominio, Esercizio $uscente, array $passano = []): ?array
    {
        // Da un esercizio bloccato o approvato (1219) non si emette e non si approva più niente (la (v) della prova insieme).
        if (self::restaNelSuoStato($uscente)) {
            return null;
        }
        $rate = DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->where('piani_rate.condominio_id', $condominio->id)->where('piani_rate.esercizio_id', $uscente->id)->where('piani_rate.stato', '!=', 'bozza')
            ->when($passano !== [], fn ($q) => $q->whereNotIn('piani_rate.id', $passano))
            ->whereNotExists(Rata::aGiornale('rate.id'))
            // 1.13.0-beta.3: una rata con le sole quote riportate da una chiusura non è da emettere.
            ->where(fn ($q) => \App\Services\Treasury\DatiDelleAzioni::senzaLeSoleQuoteRiportate($q, 'rate.id'))
            ->orderBy('rate.data_scadenza')->orderBy('piani_rate.id')->orderBy('rate.numero_rata')
            ->get(['rate.numero_rata', 'rate.data_scadenza', 'rate.importo_totale', 'piani_rate.id as piano_id', 'piani_rate.nome as piano']);
        $fatture = FatturaPassiva::query()->where('condominio_id', $condominio->id)->where('esercizio_id', $uscente->id)
            ->where('stato_approvazione', 'da_approvare')->count();
        $numero = $rate->count();
        if ($numero === 0 && $fatture === 0) {
            return null;
        }
        $piani = $rate->unique('piano_id')->values();
        $alPiano = fn (int $id) => route('admin.gestionale.esercizi.piani-rate.show', ['condominio' => $condominio->id, 'esercizio' => $uscente->id, 'pianoRate' => $id], false);
        $parti = [];
        if ($numero > 0) {
            $parti[] = $numero . ' ' . ($numero === 1 ? 'rata' : 'rate') . ' ' . ($piani->count() === 1 ? 'del piano «' . $piani->first()->piano . '»'
                : 'di ' . $piani->count() . ' piani ' . self::detto($uscente, 'del')) . ' da emettere';
        }
        if ($fatture > 0) {
            $parti[] = $fatture . ' ' . ($fatture === 1 ? 'fattura' : 'fatture') . ' da approvare';
        }
        // Con un piano solo, il piano (1229 (2)); con più piani, l'elenco; le rate nelle righe, ognuna con il suo piano.
        $collegamento = match (true) {
            $numero > 0 && $piani->count() === 1 => ['etichetta' => 'Apri il piano', 'href' => $alPiano((int) $piani->first()->piano_id)],
            $numero > 0 => ['etichetta' => 'Rate da emettere', 'href' => route('admin.gestionale.esercizi.piani-rate.index', ['condominio' => $condominio->id, 'esercizio' => $uscente->id], false)],
            default => ['etichetta' => 'Fatture', 'href' => route('admin.gestionale.fatture.index', ['condominio' => $condominio->id], false)],
        };
        $righe = $rate->map(fn ($r) => ['descrizione' => 'Rata ' . $r->numero_rata, 'nota' => $piani->count() === 1 ? null : '«' . $r->piano . '»',
            'data' => substr((string) $r->data_scadenza, 0, 10), 'importo' => (int) $r->importo_totale, 'href' => $alPiano((int) $r->piano_id)])->all();

        return self::controllo('da_emettere', 'per_sapere', implode(' e ', $parti), null, $collegamento, $righe);
    }

    /**
     * Le ritenute da versare (G1-07): le deleghe F24 aperte e le ritenute non ancora in una delega, raggruppate con le regole della legge come «Aggiorna
     * scadenze» (lo stesso calcolo del riquadro delle azioni, `DatiDelleAzioni`), senza scrivere niente. «€ 340,00 di ritenute da versare entro il 16/01/2027».
     */
    private static function ritenute(Condominio $condominio): ?array
    {
        $totale = 0;
        $prima = null;
        foreach (DelegaF24::delCondominio((int) $condominio->id)->aperte()->get(['id', 'data_scadenza', 'totale_debito']) as $d) {
            if ((int) $d->totale_debito > 0 && $d->data_scadenza !== null) {
                $totale += (int) $d->totale_debito;
                $prima = $prima === null || $d->data_scadenza->toDateString() < $prima ? $d->data_scadenza->toDateString() : $prima;
            }
        }
        $scoperte = app(GeneraDelegheF24Action::class)->ritenuteDaVersare($condominio)->filter(fn ($r) => $r['data_pagamento'] !== null)->values();
        foreach ($scoperte->isEmpty() ? [] : app(PlafondRitenuteService::class)->raggruppaPerScadenza($scoperte->all()) as $gruppo) {
            if ((int) $gruppo['importo'] > 0) {
                $totale += (int) $gruppo['importo'];
                $giorno = $gruppo['scadenza']->toDateString();
                $prima = $prima === null || $giorno < $prima ? $giorno : $prima;
            }
        }
        if ($totale <= 0 || $prima === null) {
            return null;
        }

        return self::controllo('ritenute', 'per_sapere', MoneyHelper::format($totale) . ' di ritenute da versare entro il ' . self::data($prima), null,
            ['etichetta' => 'Scadenze F24', 'href' => route('admin.gestionale.f24.index', ['condominio' => $condominio->id], false)]);
    }

    /**
     * «Il rendiconto 2026 si presenta all'assemblea entro il 29/06/2027» (G1-09): 180 giorni dalla fine, come «Sei mesi per agire». Se il giorno è già
     * passato (un anno aperto tardi), lo dice (Coda 985, R6): «Il termine per presentare il rendiconto 2024 all'assemblea era il 29/06/2025: è passato».
     */
    private static function termini(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo): ?array
    {
        // Da un esercizio bloccato o approvato (1219) il rendiconto non si presenta più: niente da fare (la (v) della prova insieme).
        if (self::restaNelSuoStato($uscente)) {
            return null;
        }
        $frase = self::fraseDelTermine($uscente);
        // Passato, la frase dice che cosa fare (1229 (4)).
        if (DateHelper::oggiUtente() > SeiMesiPerAgire::dataDelRendiconto($uscente->data_fine->toDateString())) {
            $frase .= '. Convoca l\'assemblea appena puoi: l\'apertura del ' . self::etichettaDelPeriodo($nuovo->data_inizio->toDateString(), $nuovo->data_fine->toDateString())
                . ' non la aspetta';
        }

        // Alla riga del rendiconto nel riquadro della dashboard, con «Apri il rendiconto» e «Mettilo in agenda» (1229 (4); come `SeiMesiRisposteController::ritorno`).
        return self::controllo('termini', 'per_sapere', $frase, null,
            ['etichetta' => 'Sei mesi per agire', 'href' => route('admin.gestionale.index', ['condominio' => $condominio->id], false) . '#rendiconto-' . $uscente->id]);
    }

    /** La frase del termine del rendiconto, al futuro o, se il giorno è passato, al passato: la stessa nel wizard e nel riepilogo. */
    public static function fraseDelTermine(Esercizio $uscente): string
    {
        $termine = SeiMesiPerAgire::dataDelRendiconto($uscente->data_fine->toDateString());

        return DateHelper::oggiUtente() > $termine
            ? 'Il termine per presentare il rendiconto ' . self::anno($uscente) . ' all\'assemblea era il ' . self::data($termine) . ': è passato'
            : 'Il rendiconto ' . self::anno($uscente) . ' si presenta all\'assemblea entro il ' . self::data($termine);
    }

    // --- La proposta e le conseguenze ----------------------------------------------------------------------------------------------

    /**
     * La proposta (passo 2): le date e il nome; le gestioni (1089, 742 (6), 1180: la prima ordinaria sempre; ogni altra gestione attiva, straordinaria o
     * ordinaria in più, spuntata se continua e con la spunta che si toglie); il preventivo
     * (1088) della gestione ordinaria, con le prime cinque voci per importo.
     *
     * @param  array{nome: string, data_inizio: string, data_fine: string, etichetta: string}  $prossimo
     * @return array<string, mixed>
     */
    public static function proposta(Esercizio $uscente, array $prossimo, ?array $nonARate = null): array
    {
        [$ordinaria, , $agganciabili] = self::gestioniDellUscente($uscente);
        $gestioni = [];
        // Coda 985 (R1, R3): le date della gestione, per dire il suo periodo nel nuovo con le date del passo «Le date» (il clic lo scrive con
        // `CreazioneDellaGestione::periodoNellEsercizio`), e il suo preventivo, per il passo «Il preventivo».
        $date = fn (Gestione $g) => ['dal' => $g->data_inizio?->toDateString(), 'al' => $g->data_fine?->toDateString(), 'preventivo' => self::preventivo($g)];
        if ($ordinaria !== null) {
            $gestioni[] = ['id' => (int) $ordinaria->id, 'nome' => (string) $ordinaria->nome, 'tipo' => 'ordinaria', 'sempre' => true, 'spuntata' => true,
                'badge' => 'Sempre', 'motivo' => 'Sempre, dal ' . self::data($prossimo['data_inizio']) . ' al ' . self::data($prossimo['data_fine'])] + $date($ordinaria);
        }
        foreach ($agganciabili as $g) {
            [$continua, $motivo] = self::continua($g, $uscente);
            $gestioni[] = ['id' => (int) $g->id, 'nome' => (string) $g->nome, 'tipo' => (string) $g->tipo, 'sempre' => false, 'spuntata' => $continua,
                'badge' => $continua ? 'Continua' : (self::finisceConLUscente($g, $uscente) ? 'Da scegliere' : 'Finita'), 'motivo' => $motivo] + $date($g);
        }

        return [
            'nome' => $prossimo['nome'],
            'data_inizio' => $prossimo['data_inizio'],
            'data_fine' => $prossimo['data_fine'],
            // I giorni scoperti prima dell'esercizio già creato (1150), o null.
            'buco' => self::buco($uscente, $prossimo['data_inizio']),
            'gestioni' => $gestioni,
            // Con le voci che nessun piano dell'uscente chiede (1160): il passo «Il preventivo» le mostra con le tre cifre.
            'preventivo' => self::preventivo($ordinaria) + ['non_a_rate' => $nonARate
                ?? PreventivoNonARate::dellEsercizio(Condominio::query()->findOrFail($uscente->condominio_id), $uscente)],
        ];
    }

    /**
     * Le gestioni dell'uscente: l'ordinaria da agganciare sempre (la prima attiva, come `CondominioService::gestioneDaAgganciare`; S29), le altre ordinarie,
     * e quelle che si propongono con la spunta (1180): le straordinarie attive e le altre ordinarie attive, per id (un riscaldamento con le sue date accanto
     * all'ordinaria generale).
     *
     * @return array{0: ?Gestione, 1: Collection<int, Gestione>, 2: Collection<int, Gestione>}
     */
    /**
     * La prima ordinaria dell'esercizio, quella che l'apertura aggancia al nuovo: la prima attiva nell'esercizio, poi la prima attiva, poi la prima per id
     * (`gestioniDellUscente`). La usa anche la modifica delle date (`DateDellaPrimaOrdinaria`, Coda 986).
     */
    public static function primaOrdinaria(Esercizio $esercizio): ?Gestione
    {
        return self::gestioniDellUscente($esercizio)[0];
    }

    private static function gestioniDellUscente(Esercizio $uscente): array
    {
        $tutte = $uscente->gestioni()->orderBy('gestioni.id')->get();
        $ordinarie = $tutte->filter(fn (Gestione $g) => $g->tipo === 'ordinaria')
            ->sortBy(fn (Gestione $g) => [$g->pivot->attiva ? 0 : 1, $g->attiva ? 0 : 1, (int) $g->id])->values();
        $altre = $ordinarie->slice(1)->values();
        $agganciabili = $tutte->filter(fn (Gestione $g) => (bool) $g->pivot->attiva && ($g->tipo === 'straordinaria' || $altre->contains('id', $g->id)))->values();

        return [$ordinarie->first(), $altre, $agganciabili];
    }

    /**
     * Se la straordinaria continua nel nuovo esercizio, e il motivo in parole: rate che scadono dopo la fine dell'uscente, rate non ancora emesse, o la
     * gestione che va oltre (per un'altra ordinaria solo il periodo, 1180); altrimenti finita, con l'ultima scadenza.
     *
     * @return array{0: bool, 1: string}
     */
    private static function continua(Gestione $gestione, Esercizio $uscente): array
    {
        $dopo = self::siApreDal($uscente);
        $fine = $uscente->data_fine->format('d/m/Y');
        // Una data di fine che manca è un confine aperto, come in `periodoNellEsercizio`: la gestione continua, e nel nuovo esercizio vale per tutto l'anno.
        $senzaFine = $gestione->data_fine === null;
        // Un'altra ordinaria (1180) continua solo per il suo periodo: le rate non emesse o non pagate restano sul piano dell'anno terminato (1100, 1117), e le
        // da emettere le dice già il controllo `da_emettere`.
        if ($gestione->tipo === 'ordinaria') {
            if ($senzaFine) {
                return [true, 'La gestione non ha una data di fine'];
            }

            if (self::finisceConLUscente($gestione, $uscente)) {
                return [false, 'Finisce il ' . $fine . ', con l\'esercizio: spuntala se continua nel nuovo'];
            }

            // Coda 985 (R2): una gestione finita prima dell'esercizio «è finita», non «finisce entro»: l'apertura si fa dopo la fine.
            return $gestione->data_fine->toDateString() >= $dopo
                ? [true, 'La gestione va fino al ' . $gestione->data_fine->format('d/m/Y')]
                : [false, 'È finita il ' . $gestione->data_fine->format('d/m/Y')];
        }
        // Le rate di un piano in bozza non contano: dopo l'apertura non si emettono, e `da_emettere` le esclude (`daEmettere`).
        $rate = DB::table('rate')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')->where('piani_rate.gestione_id', $gestione->id)
            ->where('piani_rate.stato', '!=', 'bozza')
            ->select('rate.id', 'rate.data_scadenza')
            ->selectRaw('CASE WHEN EXISTS (SELECT 1 FROM rate_quote q_gio WHERE q_gio.rata_id = rate.id AND q_gio.scrittura_contabile_id IS NOT NULL) THEN 1 ELSE 0 END as a_giornale')
            ->get();
        $totale = $rate->count();
        $giorno = fn ($r) => $r->data_scadenza === null ? null : substr((string) $r->data_scadenza, 0, 10);
        $oltre = $rate->filter(fn ($r) => $giorno($r) !== null && $giorno($r) >= $dopo)->count();
        if ($oltre > 0) {
            return [true, $oltre . ' ' . ($oltre === 1 ? 'rata' : 'rate') . ' su ' . $totale . ' ' . ($oltre === 1 ? 'scade' : 'scadono') . ' dopo il ' . $fine];
        }
        $daEmettere = $rate->filter(fn ($r) => (int) $r->a_giornale === 0)->count();
        if ($daEmettere > 0) {
            return [true, $daEmettere . ' ' . ($daEmettere === 1 ? 'rata' : 'rate') . ' su ' . $totale . ' ' . ($daEmettere === 1 ? 'non è ancora emessa' : 'non sono ancora emesse')];
        }
        if ($gestione->data_fine !== null && $gestione->data_fine->toDateString() >= $dopo) {
            return [true, 'La gestione va fino al ' . $gestione->data_fine->format('d/m/Y')];
        }
        if ($senzaFine) {
            return [true, $totale === 0 ? 'Nessuna rata, e la gestione non ha una data di fine' : 'La gestione non ha una data di fine'];
        }
        $ultima = $rate->map($giorno)->filter()->max();

        // Qui la gestione ha la data di fine, e non va oltre l'esercizio: è finita (Coda 985, R2).
        return [false, $ultima === null ? 'Nessuna rata, ed è finita il ' . $gestione->data_fine->format('d/m/Y') : 'L\'ultima rata è scaduta il ' . self::data($ultima)];
    }

    /**
     * Il preventivo della gestione ordinaria (1088): il totale delle voci di spesa, il numero delle voci con un importo e le prime cinque per importo. Come
     * il totale del piano dei conti: le voci tecniche (e i loro figli) fuori, ogni voce col suo tipo. Il riepilogo dell'apertura lo chiede anche per le
     * straordinarie portate, che tengono il loro preventivo.
     *
     * @return array{totale_cents: int, voci: int, prime: list<array{nome: string, importo_cents: int}>}
     */
    public static function preventivo(?Gestione $ordinaria): array
    {
        $vuoto = ['totale_cents' => 0, 'voci' => 0, 'prime' => []];
        if ($ordinaria === null) {
            return $vuoto;
        }
        $piani = DB::table('piani_conti')->where('gestione_id', $ordinaria->id)->pluck('id')->all();
        $voci = Conto::query()->whereIn('piano_conto_id', $piani === [] ? [0] : $piani)->orderBy('id')->get(['id', 'nome', 'tipo', 'importo', 'parent_id', 'is_tecnico'])
            ->keyBy('id');
        $spese = $voci->reject(fn (Conto $v) => self::tecnica($v, $voci))->map(fn (Conto $v) => ['nome' => (string) $v->nome, 'importo_cents' => Conto::partiDelTipo((string) $v->tipo, (int) $v->importo)['spese']])
            ->filter(fn ($v) => $v['importo_cents'] > 0)->values();

        return [
            'totale_cents' => (int) $spese->sum('importo_cents'),
            'voci' => $spese->count(),
            'prime' => $spese->sortByDesc('importo_cents')->take(self::PRIME_VOCI)->values()->all(),
        ];
    }

    /**
     * Se la voce è tecnica: segnata lei, o un suo antenato nello stesso piano dei conti (come il totale del piano dei conti: le voci tecniche e i loro figli).
     *
     * @param  Collection<int, Conto>  $voci  le voci del piano, per id
     */
    public static function tecnica(Conto $voce, Collection $voci): bool
    {
        for ($c = $voce, $giri = 0; $c !== null && $giri < 10; $c = $c->parent_id === null ? null : $voci->get((int) $c->parent_id), $giri++) {
            if ($c->is_tecnico) {
                return true;
            }
        }

        return false;
    }

    /**
     * Le conseguenze (passo 3): le rate dell'uscente a giornale non pagate, che restano incassabili, e le casse con il saldo da cui ripartono (il riporto
     * nel nuovo esercizio, `RiportoDiCassa`).
     *
     * @return array{rate_non_pagate: array{numero: int, totale_cents: int}, rate_prima: list<array{esercizio: string, numero: int, totale_cents: int}>, casse: list<array{cassa_id: int, nome: string, saldo_cents: int, da_apertura: bool}>}
     */
    public static function conseguenze(Esercizio $uscente, Esercizio $nuovo): array
    {
        $quote = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->where('piani_rate.esercizio_id', $uscente->id)->whereNotNull('rate_quote.scrittura_contabile_id')
            ->whereRaw('rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0) > 0')
            ->selectRaw('COUNT(*) as numero, COALESCE(SUM(rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0)), 0) as totale')->first();
        $riporti = collect(app(RiportoDiCassa::class)->perCassaReale($nuovo)['per_cassa'])->keyBy('cassa_id');
        // Tutte le casse reali, anche quelle con il riporto a zero: la pagina toglie dal saldo ciò che al clic passa nel nuovo (le cifre per cassa delle
        // righe dello spostamento), e una cassa a zero oggi può non esserlo dopo. Con l'apertura già scritta nel nuovo il riporto è quella e non cambia.
        $casse = DB::table('casse')->where('condominio_id', $uscente->condominio_id)->whereIn('tipo', RiportoDiCassa::CASSE_REALI)->orderBy('id')->get(['id', 'nome'])
            ->map(fn ($c) => ['cassa_id' => (int) $c->id, 'nome' => (string) $c->nome, 'saldo_cents' => (int) ($riporti[(int) $c->id]['riporto'] ?? 0),
                'da_apertura' => (bool) ($riporti[(int) $c->id]['da_apertura'] ?? false)])
            ->all();

        return [
            'rate_non_pagate' => ['numero' => (int) ($quote->numero ?? 0), 'totale_cents' => (int) ($quote->totale ?? 0)],
            // Coda 985 (R7): le rate degli esercizi di prima, emesse e non pagate, restano incassabili sui loro piani; la stessa lettura del riepilogo.
            'rate_prima' => RiepilogoDellApertura::rateDegliAnniPrima($uscente),
            'casse' => $casse,
        ];
    }

    // --- Il clic -------------------------------------------------------------------------------------------------------------------

    /**
     * Il clic (progetto §5). `$dati`: `nome`, `data_inizio`, `data_fine`, `gestioni` (le straordinarie spuntate), `piani` (i piani rate che passano nel nuovo,
     * se al clic ci passano; senza il campo non passa nessuno), `preventivo` (`importi` o `vuoto`).
     *
     * Il riepilogo dell'apertura (1154) nasce nella stessa transazione: le cose com'erano al clic si leggono sotto il lucchetto, prima del gesto; il PDF si
     * stampa e si scrive dopo il gesto, poi la sua riga (`RiepilogoDellApertura::conserva`). Il file non torna indietro con la transazione: se cade, si
     * toglie qui.
     *
     * @param  array{nome: string, data_inizio: string, data_fine: string, gestioni?: list<int>|null, piani?: list<int>|null, preventivo: string}  $dati
     * @return array{nuovo: Esercizio, uscente: Esercizio, riepilogo: \App\Models\Documento, resta: bool} `resta`: l'uscente non era in corso ed è rimasto com'era (1219)
     *
     * @throws AperturaRifiutataException prima del giorno, senza nessun esercizio, con più d'uno in corso, o con il nuovo già aperto (il secondo clic)
     * @throws ValidationException sotto le chiavi dei campi: le date, il nome, le gestioni, le sovrapposizioni
     */
    public static function apri(Condominio $condominio, array $dati): array
    {
        $dal = CarbonImmutable::parse((string) $dati['data_inizio'])->toDateString();
        $al = CarbonImmutable::parse((string) $dati['data_fine'])->toDateString();
        $nome = trim((string) $dati['nome']);
        $scelte = array_values(array_unique(array_map('intval', (array) ($dati['gestioni'] ?? []))));
        $vuoto = ($dati['preventivo'] ?? 'importi') === 'vuoto';
        // Il campo dei piani assente vuol dire nessuno: nel dubbio un piano resta dov'è. La pagina lo manda sempre.
        $piani = array_values(array_unique(array_map('intval', (array) ($dati['piani'] ?? []))));

        // Il file del riepilogo, appena scritto: se la transazione cade, si toglie.
        $percorso = null;
        try {
            return DB::transaction(function () use ($condominio, $dal, $al, $nome, $scelte, $piani, $vuoto, &$percorso) {
                // Il lucchetto per condominio: due clic insieme (due schede, due persone) passano uno alla volta, e il secondo rilegge tutto dopo il primo.
                Condominio::query()->whereKey($condominio->id)->lockForUpdate()->first();
                // Ciò che la pagina o un altro clic hanno ricalcolato prima non vale più: sotto il lucchetto si decide da capo.
                app(PianiDelNuovoPeriodo::class)->svuotaLaMemoria();

                // Il secondo clic (S38): il nuovo è già l'esercizio in corso.
                $inCorso = Esercizio::query()->where('condominio_id', $condominio->id)->where('stato', Esercizio::IN_CORSO)->get();
                if ($inCorso->count() === 1 && $inCorso->first()->data_inizio->toDateString() === $dal) {
                    throw AperturaRifiutataException::giaAperto($inCorso->first());
                }
                $uscente = self::uscente($condominio);
                $esistente = self::esistente($uscente);
                $prossimo = self::prossimo($uscente, $esistente);
                $daQuando = self::siApreDal($uscente);
                if (DateHelper::oggiUtente() < $daQuando) {
                    throw AperturaRifiutataException::nonAncora($uscente, $prossimo['nome'], $daQuando);
                }
                [$ordinaria, , $straordinarie] = self::gestioniDellUscente($uscente);
                self::controllaIDati($condominio, $uscente, $esistente, $nome, $dal, $al, $scelte, $straordinarie, $piani);

                // Il riepilogo (1154): i controlli, le gestioni con il loro motivo, la parte non a rate e le rate da incassare, com'erano al clic, con il nome
                // e le date scritti nel modulo.
                $scritto = ['nome' => $nome, 'data_inizio' => $dal, 'data_fine' => $al] + $prossimo;
                $nonARate = PreventivoNonARate::dellEsercizio($condominio, $uscente);
                $chePassano = array_values(array_unique(array_merge($ordinaria === null ? [] : [(int) $ordinaria->id], $scelte, self::gestioniDelNuovo($esistente))));
                $alClic = [
                    'controlli' => self::controlli($condominio, $uscente, $esistente, $esistente ?? self::transitorio($condominio, $scritto), $nonARate, $chePassano, $piani, $vuoto),
                    'proposta' => self::proposta($uscente, $scritto, $nonARate),
                    'rate' => RiepilogoDellApertura::rateDaIncassare($uscente),
                ];

                $daAgganciare = $straordinarie->filter(fn (Gestione $g) => in_array((int) $g->id, $scelte, true))->values();
                // Senza un in corso si parte dall'ultimo esercizio, che resta com'è (1219): «2026 resta bloccato». Si legge prima del clic.
                $resta = self::restaNelSuoStato($uscente);
                $comeResta = $resta ? 'resta ' . Esercizio::statoInParole($uscente->stato) : 'terminato';
                // Ciò che il clic sposta nel nuovo (1126): lo scrive lo spostamento, dentro il lavoro, e lo leggono il riepilogo e il lotto del gesto.
                $spostate = null;
                $decisione = null;
                $gesto = Gesto::sulModello($uscente)
                    ->riepilogo(function ($lotto, $esito) use ($nome, $uscente, $comeResta, &$spostate) {
                        $riga = $nome . ' aperto; ' . $uscente->nome . ' ' . $comeResta;
                        $n = (int) ($spostate['numero'] ?? 0);
                        $p = (int) ($spostate['piani'] ?? 0);
                        if ($n > 0) {
                            $riga .= '; ' . $n . ($n === 1 ? ' registrazione passata ' : ' registrazioni passate ') . self::detto($esito, 'nel');
                        }
                        if ($p > 0) {
                            $riga .= '; ' . $p . ($p === 1 ? ' piano rate passato ' : ' piani rate passati ') . self::detto($esito, 'nel');
                        }

                        return $riga;
                    })
                    ->allaFine(function (Gesto $gesto, $lotto, $esito) use ($uscente, &$spostate) {
                        if (($spostate['numero'] ?? 0) > 0 || ($spostate['piani'] ?? 0) > 0) {
                            $conteggi = array_map(fn ($t) => $t['numero'], $spostate['per_tipo']);
                            ksort($conteggi);
                            $id = array_filter(array_map(fn ($ids) => array_slice($ids, 0, Lotto::MASSIMO_ID), $spostate['id']));
                            $gesto->lotto(['spostamento' => ['da' => (int) $uscente->id, 'a' => (int) $esito->id, 'conteggi' => $conteggi, 'id' => $id,
                                'totali' => array_filter(array_map('count', $spostate['id']))]]);
                        }
                    })
                    ->rimando(fn ($lotto, $esito) => ['tipo' => 'esercizio', 'id' => (int) $esito->id, 'etichetta' => ucfirst(self::nominato((string) $esito->nome, ''))]);

                $nuovo = RegistroModifiche::durante($gesto, function () use ($condominio, $uscente, $esistente, $nome, $dal, $al, $ordinaria, $daAgganciare, $vuoto, $piani, $resta, &$spostate, &$decisione) {
                    if (! $resta) {
                        $uscente->stato = Esercizio::TERMINATO;
                        $uscente->save();
                    }

                    if ($esistente !== null) {
                        $esistente->nome = $nome;
                        $esistente->stato = Esercizio::IN_CORSO;
                        if (trim((string) $esistente->descrizione) === '') {
                            $esistente->descrizione = $nome;
                        }
                        $esistente->save();
                        $nuovo = $esistente;
                    } else {
                        // La porta sola degli esercizi (tappa 4a): il clic dichiara il suo stato, perché è l'unica strada per un anno dopo l'in corso; l'uscente è
                        // già terminato, quindi il nuovo è l'unico in corso. L'ordinaria (quella dell'uscente) la aggancia la funzione con le date dell'esercizio.
                        $nuovo = (new CreazioneDellEsercizio)->crea($condominio, ['nome' => $nome, 'descrizione' => $nome, 'data_inizio' => $dal, 'data_fine' => $al],
                            Esercizio::IN_CORSO, $ordinaria, creaLOrdinaria: false)->esercizio;
                    }

                    // L'ordinaria con le date dell'esercizio (le sue sono quelle del primo anno: l'intersezione sarebbe vuota); le straordinarie con il loro
                    // periodo dentro l'esercizio (G2-03), vuoto se finiscono prima.
                    $agganci = [];
                    if ($ordinaria !== null) {
                        $agganci[(int) $ordinaria->id] = ['attiva' => true, 'data_inizio' => $nuovo->data_inizio, 'data_fine' => $nuovo->data_fine];
                    }
                    foreach ($daAgganciare as $g) {
                        $agganci[(int) $g->id] = ['attiva' => true] + CreazioneDellaGestione::periodoNellEsercizio($g, $nuovo);
                    }
                    $nuovo->gestioni()->syncWithoutDetaching($agganci);

                    // Le registrazioni datate nel periodo del nuovo passano nel nuovo, a catene intere (1126): nella stessa transazione e nello stesso gesto, dopo
                    // l'aggancio delle gestioni (una registrazione di una gestione che il nuovo non ha resta nel vecchio). Se più avanti qualcosa cade, tornano indietro.
                    // I piani rate con tutte le rate nel periodo passano con le loro emissioni e le loro fatture (1126): prima si decide chi passa, poi le registrazioni
                    // che seguono il loro piano, poi i piani.
                    $servizioPiani = app(PianiDelNuovoPeriodo::class);
                    $decisione = $servizioPiani->decidi($condominio, $uscente, $nuovo, $piani, null, $vuoto);
                    $spostate = app(RegistrazioniDelNuovoPeriodo::class)->sposta($condominio, $uscente, $nuovo, $decisione['passano']);
                    $dei = $servizioPiani->sposta($condominio, $uscente, $nuovo, $decisione);
                    foreach ($dei['id'] as $tabella => $ids) {
                        $spostate['id'][$tabella] = array_values(array_unique([...($spostate['id'][$tabella] ?? []), ...$ids]));
                        sort($spostate['id'][$tabella]);
                    }
                    $spostate['piani'] = $dei['piani'];

                    // La fotografia prima di toccare un importo (1122, 1138).
                    ImportoDellaVoce::fotografa($uscente, $nuovo);
                    // La fotografia dei millesimi dell'esercizio che si chiude (Coda 956), nella stessa transazione: se l'apertura fallisce non ne resta traccia.
                    // Va prima di ogni cambio che il nuovo esercizio potrà fare a tabelle, unità e percentuali.
                    MillesimiDellEsercizio::scatta($uscente, MillesimiDellEsercizio::APERTURA);

                    // Le voci delle ordinarie agganciate a tutti e due gli esercizi. «Parti vuoto» (1147): tutte a € 0,00, **della prima ordinaria e delle altre che valgono tutto l'anno**. «Parti dagli importi»: solo le tecniche e i loro figli (sopravvenienze, ripianamento del deficit; 1148), che
                    // vengono dai debiti del vecchio esercizio e non sono spese del nuovo. Il vecchio le legge dalla fotografia; le altre gestioni portate,
                    // straordinarie o altre ordinarie, tengono il loro preventivo, tolte le tecniche (1169).
                    $ordinarie = DB::table('esercizio_gestione as u')->join('esercizio_gestione as n', 'n.gestione_id', '=', 'u.gestione_id')
                        ->join('gestioni', 'gestioni.id', '=', 'u.gestione_id')
                        ->where('u.esercizio_id', $uscente->id)->where('n.esercizio_id', $nuovo->id)->where('gestioni.tipo', 'ordinaria')
                        ->distinct()->pluck('u.gestione_id')->all();
                    $piani = DB::table('piani_conti')->whereIn('gestione_id', $ordinarie === [] ? [0] : $ordinarie)->pluck('id')->all();
                    // «Parti vuoto» azzera la prima ordinaria e le altre ordinarie che nel nuovo valgono tutto l'anno (senza periodo, o con il periodo
                    // dell'esercizio): un riscaldamento che continua solo per una parte tiene il suo preventivo.
                    $tuttoAnno = DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->whereIn('gestione_id', $ordinarie === [] ? [0] : $ordinarie)
                        ->get(['gestione_id', 'data_inizio', 'data_fine'])
                        ->filter(fn ($p) => ($p->data_inizio === null || substr((string) $p->data_inizio, 0, 10) === $nuovo->data_inizio->toDateString())
                            && ($p->data_fine === null || substr((string) $p->data_fine, 0, 10) === $nuovo->data_fine->toDateString()))
                        ->pluck('gestione_id')->map(fn ($i) => (int) $i)->all();
                    $dellaPrima = DB::table('piani_conti')->whereIn('gestione_id', $ordinaria === null ? [0] : array_unique([(int) $ordinaria->id, ...$tuttoAnno]))
                        ->pluck('id')->map(fn ($i) => (int) $i)->all();
                    $voci = Conto::query()->whereIn('piano_conto_id', $piani === [] ? [0] : $piani)->orderBy('id')->get()->keyBy('id');
                    foreach ($voci as $voce) {
                        if ((int) $voce->importo !== 0 && (($vuoto && in_array((int) $voce->piano_conto_id, $dellaPrima, true)) || self::tecnica($voce, $voci))) {
                            $voce->importo = 0;
                            $voce->save();
                        }
                    }

                    return $nuovo;
                });

                [$nuovo, $uscente] = [$nuovo->fresh(), $uscente->fresh()];
                // Le rate da incassare dell'uscente, dopo lo spostamento: i piani passati non ci sono più. E i piani, com'è andata.
                $alClic['rate'] = RiepilogoDellApertura::rateDaIncassare($uscente);
                $alClic['piani'] = self::pianiDelRiepilogo($decisione);
                $riepilogo = RiepilogoDellApertura::conserva($condominio, $uscente, $nuovo, $alClic, $vuoto, $percorso);

                return ['nuovo' => $nuovo, 'uscente' => $uscente, 'riepilogo' => $riepilogo, 'resta' => $resta];
            });
        } catch (\Throwable $e) {
            app(ArchivioDocumenti::class)->elimina($percorso);

            throw $e;
        }
    }

    /**
     * I piani rate nel riepilogo: quelli passati, con le rate e il totale, e quelli rimasti (con tutte le rate nel nuovo periodo) con il perché.
     *
     * @param  array{passano: list<int>, restano: array<int, array{motivo: string, frase: string}>, candidati: array<int, array<string,mixed>>}|null  $decisione
     * @return array{passati: list<array{nome: string, rate: int, dal: string, al: string, totale_cents: int}>, rimasti: list<array{nome: string, motivo: string}>}
     */
    private static function pianiDelRiepilogo(?array $decisione): array
    {
        $candidati = $decisione['candidati'] ?? [];
        $giorno = fn (string $g) => CarbonImmutable::parse($g)->format('d/m/Y');

        return [
            'passati' => array_map(fn (int $id) => ['nome' => $candidati[$id]['nome'], 'rate' => $candidati[$id]['rate']['numero'], 'dal' => $giorno($candidati[$id]['rate']['dal']),
                'al' => $giorno($candidati[$id]['rate']['al']), 'totale_cents' => $candidati[$id]['rate']['totale_cents']], $decisione['passano'] ?? []),
            'rimasti' => array_values(array_map(fn (int $id) => ['nome' => $candidati[$id]['nome'], 'motivo' => $decisione['restano'][$id]['frase']], array_keys($decisione['restano'] ?? []))),
        ];
    }

    /**
     * Le regole del clic, rilette sotto il lucchetto: le date ferme dell'esercizio già creato, o un inizio dopo la fine dell'uscente; il nome; le
     * gestioni scelte fra quelle proposte (le straordinarie e le altre ordinarie, 1180); nessuna sovrapposizione (decisione 858).
     *
     * @param  list<int>  $scelte
     * @param  Collection<int, Gestione>  $straordinarie
     */
    private static function controllaIDati(Condominio $condominio, Esercizio $uscente, ?Esercizio $esistente, string $nome, string $dal, string $al,
        array $scelte, Collection $straordinarie, ?array $piani = null): void
    {
        $errori = [];
        if ($esistente !== null) {
            if ($dal !== $esistente->data_inizio->toDateString() || $al !== $esistente->data_fine->toDateString()) {
                $errori['data_inizio'] = 'Le date ' . self::conStato($esistente, 'del') . ', già creato, sono ferme: dal '
                    . $esistente->data_inizio->format('d/m/Y') . ' al ' . $esistente->data_fine->format('d/m/Y') . '. L\'apertura lo porta in corso con queste date.';
            }
        } elseif ($dal <= $uscente->data_fine->toDateString()) {
            $errori['data_inizio'] = 'Il nuovo esercizio comincia dopo la fine ' . self::conStato($uscente, 'del') . ', il '
                . $uscente->data_fine->format('d/m/Y') . ': dal ' . self::data(self::siApreDal($uscente)) . ' in poi.';
        }
        if ($al < $dal) {
            $errori['data_fine'] = 'L\'esercizio finisce prima di cominciare: la fine viene dopo il ' . self::data($dal) . '.';
        }
        if ($nome === '') {
            $errori['nome'] = 'Scrivi il nome del nuovo esercizio.';
        } elseif (Esercizio::query()->where('condominio_id', $condominio->id)->where('nome', $nome)->when($esistente, fn ($q) => $q->whereKeyNot($esistente->id))->exists()) {
            $errori['nome'] = 'C\'è già ' . self::nominato($nome, 'un') . ' in questo condominio: scegli un altro nome.';
        }
        $proposte = $straordinarie->map(fn (Gestione $g) => (int) $g->id)->all();
        if (array_diff($scelte, $proposte) !== []) {
            $errori['gestioni'] = 'Una gestione scelta non è fra quelle proposte ' . self::conStato($uscente, 'del') . ': ricarica la pagina e scegli di nuovo.';
        }
        if ($piani !== null && $piani !== []
            && array_diff($piani, DB::table('piani_rate')->where('condominio_id', $condominio->id)->where('esercizio_id', $uscente->id)->whereIn('id', $piani)->pluck('id')->map(fn ($i) => (int) $i)->all()) !== []) {
            $errori['piani'] = 'Un piano scelto non è fra quelli dell\'esercizio: ricarica la pagina e scegli di nuovo.';
        }
        if (! isset($errori['data_inizio']) && ! isset($errori['data_fine'])) {
            $validatore = Validator::make([], []);
            EserciziSovrapposti::controlla($validatore, (int) $condominio->id, $dal, $al, $esistente?->id);
            if ($validatore->errors()->has('data_inizio')) {
                $errori['data_inizio'] = $validatore->errors()->first('data_inizio');
            }
        }
        if ($errori !== []) {
            throw ValidationException::withMessages($errori);
        }
    }

    // --- Le parole -----------------------------------------------------------------------------------------------------------------

    /** @return array{id: int, nome: string, data_inizio: string, data_fine: string} */
    private static function inBreve(Esercizio $e): array
    {
        return ['id' => (int) $e->id, 'nome' => (string) $e->nome, 'data_inizio' => $e->data_inizio->toDateString(), 'data_fine' => $e->data_fine->toDateString(),
            'stato' => (string) $e->stato];
    }

    /** Il nuovo esercizio non ancora creato, per le letture che vogliono un esercizio (il riporto di cassa, le registrazioni del nuovo periodo). */
    public static function transitorio(Condominio $condominio, array $prossimo): Esercizio
    {
        $e = new Esercizio(['condominio_id' => $condominio->id, 'nome' => $prossimo['nome'], 'data_inizio' => $prossimo['data_inizio'],
            'data_fine' => $prossimo['data_fine'], 'stato' => Esercizio::IN_CORSO]);
        $e->id = 0;

        return $e;
    }

    /** «2027» per un periodo dentro un anno, «2027/2028» per uno che ne tocca due; come la pagina (`etichettaDelPeriodo` in TS) e «Aggancia al 2027» (1161). */
    public static function etichettaDelPeriodo(string $dal, string $al): string
    {
        return substr($dal, 0, 4) === substr($al, 0, 4) ? substr($dal, 0, 4) : substr($dal, 0, 4) . '/' . substr($al, 0, 4);
    }

    /**
     * «Crea il piano rate del 2027» sulla riga verde dopo il clic (decisione 1170, Coda 970): l'indirizzo di «Nuovo piano rate» con il nuovo esercizio e, se il
     * nuovo esercizio ha una sola ordinaria, con la sua gestione già scelta; con due o con nessuna, senza, e l'amministratore sceglie. Un indirizzo, niente
     * altro: il piano nasce con «Salva il piano», come lo fa `PianoStraordinario::indirizzoDelPiano` per il piano di una delibera.
     */
    public static function indirizzoDelPianoRate(Condominio $condominio, Esercizio $nuovo): string
    {
        $ordinarie = $nuovo->gestioni()->where('gestioni.tipo', 'ordinaria')->pluck('gestioni.id');

        return route('admin.gestionale.esercizi.piani-rate.create', array_filter(['condominio' => $condominio->id, 'esercizio' => $nuovo->id,
            'gestione_id' => $ordinarie->count() === 1 ? (int) $ordinarie->first() : null], fn ($v) => $v !== null), false);
    }

    /**
     * Il nome di un esercizio nelle frasi, con l'articolo: un nome che comincia con «Esercizio» non ripete la parola, «l'«Esercizio 2025/2026»»,
     * «dell'«Esercizio 2025/2026»»; un altro la dice, «l'esercizio «2024/2025»». `$come`: `il`, `del`, `nel`, `al`, `dal`, `sul`, `un`, o `''` senza articolo
     * (l'etichetta del rimando nel registro). Lo usano tutte le frasi dell'apertura: i controlli, la proposta, le regole del clic, i rifiuti e il flash.
     */
    public static function nominato(string $nome, string $come = 'il'): string
    {
        $articolo = ['il' => 'l\'', 'del' => 'dell\'', 'nel' => 'nell\'', 'al' => 'all\'', 'dal' => 'dall\'', 'sul' => 'sull\'', 'un' => 'un ', '' => ''][$come];

        return preg_match('/^esercizio(\s|$)/iu', trim($nome)) === 1 ? $articolo . '«' . $nome . '»' : $articolo . 'esercizio «' . $nome . '»';
    }

    /** Il nome con lo stato: «dell'«Esercizio 2026», in corso». */
    private static function conStato(Esercizio $e, string $come): string
    {
        return self::nominato((string) $e->nome, $come) . ', ' . Esercizio::statoInParole($e->stato);
    }

    /** Se il periodo sta dentro un anno: «il 2026». */
    private static function solare(Esercizio $e): bool
    {
        return $e->data_inizio->format('Y') === $e->data_fine->format('Y');
    }

    /**
     * L'esercizio nelle frasi: «il 2026», «del 2026», «nel 2026» per un periodo dentro un anno; per gli altri il nome, con `nominato`: «l'«Esercizio
     * 2025/2026»», «dell'…», «nell'…».
     */
    public static function detto(Esercizio $e, string $come): string
    {
        return self::solare($e) ? $come . ' ' . $e->data_inizio->format('Y') : self::nominato((string) $e->nome, $come);
    }

    /**
     * «2026» per un periodo dentro un anno, «dell'«Esercizio 2025/2026»» per gli altri: «il rendiconto 2026». Va solo dopo un nome («il rendiconto»,
     * «il preventivo»): dopo «nel», «del» o «il» si usa `detto`, altrimenti la frase dice «nel dell'«Esercizio 2025/2026»» (Coda 1243).
     */
    public static function anno(Esercizio $e): string
    {
        return self::solare($e) ? $e->data_inizio->format('Y') : self::nominato((string) $e->nome, 'del');
    }

    /** «a», «a e b», «a, b e c». @param list<string> $parti */
    private static function elenco(array $parti): string
    {
        $ultima = array_pop($parti);

        return $parti === [] ? (string) $ultima : implode(', ', $parti) . ' e ' . $ultima;
    }

    private static function data(string $giorno): string
    {
        return CarbonImmutable::parse(substr($giorno, 0, 10))->format('d/m/Y');
    }

    /**
     * Un controllo: le righe tagliate a `MASSIMO_RIGHE`, e `altre`, quante ne restano fuori. `$totale` è il numero di tutte le righe quando chi chiama ne
     * manda solo le prime; altrimenti si contano quelle mandate. Con `$tutte` le righe non si tagliano: è il controllo senza una pagina che le elenchi.
     *
     * @param  array{etichetta: string, href: string}|null  $collegamento
     * @param  list<array{frase: string, href: string}>  $righe
     */
    private static function controllo(string $chiave, string $livello, string $frase, ?string $dettaglio = null, ?array $collegamento = null, array $righe = [],
        ?int $totale = null, bool $tutte = false, ?array $gruppi = null): array
    {
        $mandate = $tutte ? array_values($righe) : array_slice(array_values($righe), 0, self::MASSIMO_RIGHE);
        // Le righe divise (1228): la descrizione, e quando ci sono la data, l'importo e la nota; una riga scritta come frase diventa la sua descrizione.
        $mandate = array_map(fn (array $r) => isset($r['frase']) ? ['descrizione' => $r['frase']] + array_diff_key($r, ['frase' => true]) : $r, $mandate);

        return ['chiave' => $chiave, 'livello' => $livello, 'frase' => $frase, 'dettaglio' => $dettaglio, 'collegamento' => $collegamento,
            'righe' => $mandate, 'altre' => max(0, ($totale ?? count($righe)) - count($mandate)), 'gruppi' => $gruppi['gruppi'] ?? null, 'motivo' => $gruppi['motivo'] ?? null];
    }
}
