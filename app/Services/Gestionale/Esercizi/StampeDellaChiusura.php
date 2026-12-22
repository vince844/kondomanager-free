<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Http\Controllers\Gestionale\Movimenti\StatoPatrimonialeController;
use App\Models\Anagrafica;
use App\Models\Assemblee\Delibera;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Gestionale\ChiusuraEsercizio;
use App\Models\Gestionale\RendicontoVersione;
use App\Services\Assemblee\DeliberaInParole;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\FascicoloDelRendiconto;
use App\Services\Gestionale\VersioniDelRendiconto;
use App\Services\PDF\GruppoCarta;
use App\Services\PDF\PdfService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Le stampe della chiusura: ciò che resta con l'esercizio approvato, per ritrovare dopo com'erano le cose al clic di «Approva il …».
 *
 * Sono documenti legati all'esercizio approvato, come il riepilogo dell'apertura ({@see RiepilogoDellApertura}), e i loro id stanno nelle righe della chiusura
 * (`righe['stampe']`), senza una tabella nuova:
 * - il riepilogo della chiusura, per l'amministratore: la delibera, le scelte, che cosa passa per persona, il prospetto «chiusura e apertura» e i controlli,
 *   com'erano al clic;
 * - la stampa del riporto, una pagina per condòmino ({@see StampaDelRiporto}), anche a € 0,00;
 * - le rate non pagate dell'esercizio, al giorno del clic.
 * Il fascicolo del rendiconto non si ristampa: è quello della versione approvata, e l'elenco lo apre dalla versione.
 *
 * Ciò che dopo il clic non si ricostruisce si legge prima ({@see alClic()}); le stampe si scrivono dopo, fuori dalla transazione: una stampa che non riesce non
 * annulla l'approvazione, si scrive nel registro e si dice.
 *
 * `righe['stampe']`: lista di `['tipo' => 'riepilogo'|'riporto'|'rate_non_pagate', 'documento_id' => int, 'il' => 'Y-m-d H:i:s']`, con in più `pagine`
 * (il riporto), `rate` e `totale` (le rate non pagate). Vale l'ultimo di ogni tipo: il riporto rinviato e poi riportato ne ha due di riepilogo.
 */
final class StampeDellaChiusura
{
    public const CARTELLA = 'stampe-chiusura';

    public const TIPI = ['riepilogo', 'riporto', 'rate_non_pagate'];

    // --- Prima del clic ---------------------------------------------------------------------------------------------------------------------

    /**
     * Ciò che le stampe dicono «com'era al clic»: la pagina «Approva» di adesso ({@see ApprovazioneDellEsercizio::alClic()}). Non lancia mai: se la pagina non si
     * legge, il riepilogo avrà le sue parti vuote e l'approvazione procede.
     *
     * @param  array<string,mixed>  $scelte
     * @return array<string,mixed>
     */
    public static function alClic(Condominio $condominio, Esercizio $esercizio, string $modo, array $scelte): array
    {
        try {
            return ApprovazioneDellEsercizio::per($condominio, $esercizio, $modo, $scelte)->alClic();
        } catch (\Throwable $e) {
            Log::warning('Lettura per le stampe della chiusura non riuscita', ['esercizio_id' => $esercizio->id, 'message' => $e->getMessage()]);

            return ['il' => DateHelper::adessoUtente()->format('Y-m-d H:i:s'), 'controlli' => [], 'delibera' => null, 'conferma' => null, 'rate_non_pagate' => [], 'rate_mai_emesse' => []];
        }
    }

    // --- Al clic ------------------------------------------------------------------------------------------------------------------------------

    /**
     * Scrive le stampe della chiusura appena fatta e le registra nelle sue righe. Torna le frasi di ciò che non è riuscito (vuota se è andato tutto bene): le altre
     * stampe restano.
     *
     * @param  array<string,mixed>  $alClic  {@see alClic()}
     * @return list<string>
     */
    public static function conserva(ChiusuraEsercizio $chiusura, array $alClic): array
    {
        $chiusura = $chiusura->fresh() ?? $chiusura;
        $errori = [];
        $rinviato = $chiusura->stato === ChiusuraEsercizio::RIPORTO_RINVIATO;
        $fatte = [];
        $adesso = DateHelper::adessoUtente();

        // Prima le stampe che il riepilogo elenca, poi il riepilogo: dice ciò che c'è davvero.
        // Le rate non pagate si rifanno a ogni clic: con il riporto rinviato è «Riporta il conguaglio» che le chiude, e vale la stampa di quel momento.
        $rate = (array) ($alClic['rate_non_pagate'] ?? []);
        if ($rate !== []) {
            self::prova($errori, 'le rate non pagate', function () use ($chiusura, $rate, $adesso, &$fatte) {
                $fatte[] = self::scriviLeRate($chiusura, $rate, $adesso);
            });
        }
        if (! $rinviato) {
            self::prova($errori, 'la stampa del riporto', function () use ($chiusura, $adesso, &$fatte) {
                $persone = StampaDelRiporto::persone($chiusura, 'tutte');
                if ($persone !== []) {
                    $fatte[] = self::scrivi($chiusura, 'riporto', 'stampa-riporto', 'Stampa del riporto', StampaDelRiporto::pdf($chiusura, $persone, $adesso), $adesso, ['pagine' => count($persone)]);
                }
            });
        }
        $riepilogo = null;
        $scritte = $fatte;
        self::prova($errori, 'il riepilogo della chiusura', function () use ($chiusura, $alClic, $adesso, $scritte, &$riepilogo) {
            $riepilogo = self::scrivi($chiusura, 'riepilogo', 'riepilogo-chiusura', 'Riepilogo della chiusura', self::pdfDelRiepilogo($chiusura, $alClic, $adesso, $scritte), $adesso);
        });
        if ($riepilogo !== null) {
            array_unshift($fatte, $riepilogo);
        }

        if ($fatte !== []) {
            try {
                $righe = (array) $chiusura->righe;
                $righe['stampe'] = [...(array) ($righe['stampe'] ?? []), ...$fatte];
                $chiusura->update(['righe' => $righe]);
            } catch (\Throwable $e) {
                // Senza l'elenco nelle righe della chiusura le stampe appena scritte non si ritrovano: si tolgono, e si dice che non sono riuscite.
                // L'approvazione è già scritta e resta.
                Log::error('Stampe della chiusura non registrate nella chiusura', ['chiusura_id' => $chiusura->id, 'message' => $e->getMessage()]);
                self::togli(array_column($fatte, 'documento_id'));
                $nomi = ['riepilogo' => 'il riepilogo della chiusura', 'riporto' => 'la stampa del riporto', 'rate_non_pagate' => 'le rate non pagate'];
                $errori = array_values(array_unique([...$errori, ...array_map(fn (array $f) => $nomi[$f['tipo']] ?? $f['tipo'], $fatte)]));
            }
        }

        return $errori;
    }

    /** @param list<int> $ids i documenti appena scritti, con i loro file */
    private static function togli(array $ids): void
    {
        foreach (Documento::query()->whereIn('id', $ids)->get() as $d) {
            try {
                $d->delete();
                app(ArchivioDocumenti::class)->elimina($d->path);
            } catch (\Throwable $e) {
                Log::error('Stampa della chiusura non tolta', ['documento_id' => $d->id, 'message' => $e->getMessage()]);
            }
        }
    }

    /** @param list<string> $errori */
    private static function prova(array &$errori, string $cosa, \Closure $f): void
    {
        try {
            $f();
        } catch (\Throwable $e) {
            Log::error('Stampa della chiusura non riuscita: ' . $cosa, ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            $errori[] = $cosa;
        }
    }

    /**
     * Un PDF nell'archivio, con il suo documento legato all'esercizio approvato.
     *
     * @param  array<string,mixed>  $extra
     * @return array<string,mixed>  la voce di `righe['stampe']`
     */
    private static function scrivi(ChiusuraEsercizio $c, string $tipo, string $nomeFile, string $descrizione, string $contenuto, CarbonInterface $adesso, array $extra = []): array
    {
        $esercizio = $c->esercizio;
        $condominio = Condominio::findOrFail($c->condominio_id);
        $percorso = app(ArchivioDocumenti::class)->salvaContenuto($contenuto, 'pdf', self::cartella($condominio));
        $documento = new Documento([
            'name' => PdfService::nomeFile($nomeFile, (string) $condominio->nome, $esercizio->data_inizio->format('Y')),
            'description' => $descrizione . ' ' . AperturaDellEsercizio::detto($esercizio, 'del') . ', del ' . $adesso->format('d/m/Y'),
            'path' => $percorso, 'mime_type' => 'application/pdf', 'file_size' => strlen($contenuto),
            'created_by' => auth()->id(), 'is_published' => false, 'is_approved' => true,
        ]);
        $documento->documentable()->associate($esercizio);
        $documento->save();

        return ['tipo' => $tipo, 'documento_id' => (int) $documento->id, 'il' => $adesso->format('Y-m-d H:i:s')] + $extra;
    }

    /**
     * Le rate emesse e non pagate al giorno del clic, per persona: perché con «Vanno nel saldo» il clic le chiude e dopo non si rileggono.
     *
     * @param  list<array<string,mixed>>  $rate
     * @return array<string,mixed>
     */
    private static function scriviLeRate(ChiusuraEsercizio $c, array $rate, CarbonInterface $adesso): array
    {
        $esercizio = $c->esercizio;
        $condominio = Condominio::findOrFail($c->condominio_id);
        $totale = (int) array_sum(array_column($rate, 'residuo'));
        $mpdf = app(PdfService::class)->generate('pdf.gestionale.rate_non_pagate_chiusura', [
            'condominio' => $condominio, 'esercizio' => $esercizio, 'titoloStampa' => 'Rate non pagate', 'alla' => $adesso->format('Y-m-d'), 'senza_firma' => true,
            'rate' => $rate, 'stampato' => $adesso, 'del_vecchio' => AperturaDellEsercizio::detto($esercizio, 'del'), 'gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA,
        ], StatoPatrimonialeController::OPZIONI_STAMPA);

        return self::scrivi($c, 'rate_non_pagate', 'rate-non-pagate', 'Rate non pagate', $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), $adesso,
            ['rate' => count($rate), 'totale' => $totale]);
    }

    // --- Il riepilogo ---------------------------------------------------------------------------------------------------------------------------

    /** @param list<array<string,mixed>> $fatte le stampe già scritte con questa chiusura, per l'ultimo paragrafo */
    private static function pdfDelRiepilogo(ChiusuraEsercizio $c, array $alClic, CarbonInterface $adesso, array $fatte): string
    {
        $dati = self::dati($c, $alClic, $adesso, $fatte);
        $mpdf = app(PdfService::class)->generate('pdf.gestionale.riepilogo_chiusura', $dati + ['esercizio' => $c->esercizio,
            'senza_firma' => true, 'gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA], StatoPatrimonialeController::OPZIONI_STAMPA);

        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /**
     * I dati del riepilogo. Le cifre vengono dalla chiusura scritta dal clic e dalla fotografia di prima del clic; il prospetto è calcolato adesso, subito dopo il
     * clic, quando l'esercizio nuovo ha già il conguaglio.
     *
     * @param  array<string,mixed>  $alClic
     * @param  list<array<string,mixed>>  $fatte
     * @return array<string,mixed>
     */
    public static function dati(ChiusuraEsercizio $c, array $alClic, ?CarbonInterface $adesso = null, array $fatte = []): array
    {
        $adesso ??= DateHelper::adessoUtente();
        $esercizio = $c->esercizio;
        $nuovo = $c->nuovoEsercizio ?? Esercizio::apertoPiuRecente((int) $c->condominio_id);
        $condominio = Condominio::findOrFail($c->condominio_id);
        $rinviato = $c->stato === ChiusuraEsercizio::RIPORTO_RINVIATO;
        $versione = $c->versione_id === null ? null : RendicontoVersione::find($c->versione_id);
        $letta = $versione === null ? null : VersioniDelRendiconto::dellaVersione($versione);
        $vecchio = AperturaDellEsercizio::detto($esercizio, 'del');
        // «origine 2025/2026»: l'anno senza articolo; le frasi usano `del_vecchio` e `nel_nuovo`.
        $anno = AggancioDellaGestione::anni($esercizio);
        $nelNuovo = $nuovo === null ? 'nel nuovo esercizio' : AperturaDellEsercizio::detto($nuovo, 'nel');
        $annoNuovo = $nuovo === null ? 'il nuovo esercizio' : AggancioDellaGestione::anni($nuovo);
        $giorno = fn (?string $d) => $d === null || $d === '' ? '' : \Carbon\CarbonImmutable::parse(substr($d, 0, 10))->format('d/m/Y');
        $approvata = $c->approvata_il?->copy()->setTimezone(config('app.user_timezone', 'Europe/Rome'));
        $persone = (array) ($c->righe['persone'] ?? []);
        $euro = fn (int $x) => ApprovazioneDellEsercizio::euro($x);

        $delibera = $letta === null ? null : self::dellaDelibera($letta, $alClic);
        $totale = (int) array_sum(array_column($persone, 'totale'));
        $quante = RiportoDellaChiusura::quantePersone($persone);
        $ruoli = StampaDelRiporto::ruoli(array_values(array_unique(array_map('intval', array_column($persone, 'anagrafica_id')))),
            array_values(array_unique(array_map('intval', array_column($persone, 'immobile_id')))));
        usort($persone, fn (array $a, array $b) => [(int) $a['immobile_id'], mb_strtolower((string) $a['nome']), (int) $a['gestione_id']] <=> [(int) $b['immobile_id'], mb_strtolower((string) $b['nome']), (int) $b['gestione_id']]);
        $righe = array_map(fn (array $r) => $r + ['ruolo' => $ruoli[(int) $r['anagrafica_id']][(int) $r['immobile_id']] ?? null], $persone);

        // Chi ha qualcosa che passa e chi no: i nomi di chi è nella versione approvata e non nel riporto, o è nel riporto a zero.
        $perPersona = [];
        foreach ($persone as $r) {
            $perPersona[(int) $r['anagrafica_id']] = ($perPersona[(int) $r['anagrafica_id']] ?? 0) + (int) $r['totale'];
        }
        $nomiDelVerbale = [];
        foreach ($letta['conguaglio']['righe'] ?? [] as $r) {
            $nomiDelVerbale[(int) $r['anagrafica_id']] = (string) $r['nome'];
        }
        foreach ($persone as $r) {
            $nomiDelVerbale[(int) $r['anagrafica_id']] ??= (string) $r['nome'];
        }
        // Chi ha il conguaglio già scritto a mano ha la sua colonna: non è fra chi non ha niente (Coda 1227).
        $conIlGiaScritto = array_fill_keys(array_map(fn (array $r) => (int) $r['anagrafica_id'], array_filter($persone, fn (array $r) => (int) ($r['gia_scritto'] ?? 0) !== 0)), true);
        $senzaNiente = [];
        foreach ($nomiDelVerbale as $id => $nome) {
            if (($perPersona[$id] ?? 0) === 0 && ! isset($conIlGiaScritto[(int) $id])) {
                $senzaNiente[] = $nome;
            }
        }
        sort($senzaNiente, SORT_NATURAL | SORT_FLAG_CASE);

        $prospetto = null;
        try {
            $prospetto = ProspettoChiusuraApertura::per($esercizio);
        } catch (\Throwable $e) {
            Log::warning('Prospetto per il riepilogo della chiusura non riuscito', ['esercizio_id' => $esercizio->id, 'message' => $e->getMessage()]);
        }

        $versioneNumero = $versione?->numero;
        $stampe = [];
        $fascicolo = $versione === null ? null : self::fascicoloDi($versione);
        $stampe[] = ['nome' => 'Il fascicolo del rendiconto', 'cosa' => $versione === null ? 'Nessuna versione approvata.'
            : ($fascicolo === null
                ? 'Versione ' . $versioneNumero . ': la versione non ha un fascicolo conservato.'
                : 'Versione ' . $versioneNumero . ', quello approvato' . ($fascicolo['conguaglio'] ? ': rendiconto, riparto del consuntivo e conguaglio per persona.' : ': rendiconto.')
                    . ' Conservato con la versione' . ($fascicolo['il'] === null ? '' : ' il ' . $fascicolo['il']) . ', non si ristampa.'
                    . ($fascicolo['conguaglio'] ? '' : ' Il riparto e il conguaglio per persona non sono nel fascicolo della versione ' . $versioneNumero . '.'))];
        $ratePdf = collect($fatte)->firstWhere('tipo', 'rate_non_pagate');
        if ($ratePdf !== null) {
            $stampe[] = ['nome' => 'Le rate non pagate', 'cosa' => 'Al ' . $giorno($adesso->format('Y-m-d')) . ', prima del clic: ' . self::dette((int) $ratePdf['rate'], 'rata', 'rate') . ', ' . $euro((int) $ratePdf['totale']) . '.'];
        }
        $riportoPdf = collect($fatte)->firstWhere('tipo', 'riporto');
        if ($riportoPdf !== null) {
            $stampe[] = ['nome' => 'La stampa del riporto', 'cosa' => self::dette((int) $riportoPdf['pagine'], 'pagina', 'pagine') . ', una per condòmino, anche a € 0,00.'];
        } elseif ($rinviato) {
            $stampe[] = ['nome' => 'La stampa del riporto', 'cosa' => 'Si conserva quando il conguaglio è riportato.'];
        }
        $stampe[] = ['nome' => 'Questo riepilogo', 'cosa' => ''];

        return [
            'condominio' => $condominio, 'titoloStampa' => 'Riepilogo della chiusura', 'alla' => $esercizio->data_fine->format('Y-m-d'), 'data_emissione_stampe' => $adesso,
            'r' => [
                'quando' => $approvata === null ? $giorno($adesso->format('Y-m-d')) : $approvata->format('d/m/Y') . ' alle ' . $approvata->format('H:i'),
                'chi' => $c->approvataDa?->name,
                'vecchio' => ['nome' => (string) $esercizio->nome, 'anno' => $anno, 'stato' => 'approvato', 'dal' => $esercizio->data_inizio->format('d/m/Y'), 'al' => $esercizio->data_fine->format('d/m/Y')],
                'nuovo' => $nuovo === null ? null : ['nome' => (string) $nuovo->nome, 'anno' => $annoNuovo, 'stato' => Esercizio::statoInParole($nuovo->stato), 'dal' => $nuovo->data_inizio->format('d/m/Y'), 'al' => $nuovo->data_fine->format('d/m/Y')],
                'del_vecchio' => $vecchio, 'il_vecchio' => AperturaDellEsercizio::detto($esercizio, 'il'), 'nel_nuovo' => $nelNuovo,
                'delibera' => $delibera,
                'rinviato' => $rinviato,
                'passa' => ['totale' => $rinviato ? null : $totale, 'persone' => $quante, 'proposta' => (array) ($alClic['conferma']['proposta'] ?? [])],
                'scelte' => self::scelte($c, $alClic, $letta, $persone, $nelNuovo, $vecchio, $nuovo === null ? 'il nuovo esercizio' : AperturaDellEsercizio::detto($nuovo, 'il'), $euro),
                'persone' => $righe, 'con_gia_scritto' => $conIlGiaScritto !== [], 'senza_niente' => $senzaNiente, 'fuori' => (array) ($c->righe['fuori'] ?? []),
                'totali' => [
                    'conguaglio' => (int) array_sum(array_column($persone, 'conguaglio')), 'mai_emesse' => (int) array_sum(array_column($persone, 'mai_emesse')),
                    'non_pagate' => (int) array_sum(array_column($persone, 'non_pagate')), 'gia_scritto' => (int) array_sum(array_column($persone, 'gia_scritto')), 'passa' => $totale,
                    'a_debito' => (int) array_sum(array_filter($perPersona, fn (int $x) => $x > 0)), 'n_debito' => count(array_filter($perPersona, fn (int $x) => $x > 0)),
                    'a_credito' => (int) array_sum(array_filter($perPersona, fn (int $x) => $x < 0)), 'n_credito' => count(array_filter($perPersona, fn (int $x) => $x < 0)),
                ],
                'prospetto' => $prospetto,
                'controlli' => (array) ($alClic['controlli'] ?? []),
                'stampe' => $stampe,
            ],
        ];
    }

    /**
     * La delibera e la versione: ciò che l'assemblea ha approvato, la frase del confronto con oggi e il blocco.
     *
     * @param  array<string,mixed>  $letta
     * @param  array<string,mixed>  $alClic
     * @return array<string,mixed>
     */
    private static function dellaDelibera(array $letta, array $alClic): array
    {
        $giorno = fn (?string $d) => $d === null || $d === '' ? '' : \Carbon\CarbonImmutable::parse(substr($d, 0, 10))->format('d/m/Y');
        $fermata = $letta['calcolato_il'] === null ? null : \Carbon\CarbonImmutable::parse($letta['calcolato_il'], 'UTC')->setTimezone(config('app.user_timezone', 'Europe/Rome'));
        $d = isset($letta['delibere']['rendiconto']['id']) ? Delibera::with('assemblea', 'punto')->find($letta['delibere']['rendiconto']['id']) : null;
        $nelRegistro = $d === null ? null : DeliberaInParole::nelRegistro($d);
        $verbale = filled($letta['numero_verbale']) ? 'verbale n. ' . $letta['numero_verbale'] : null;
        $rendiconto = 'Versione ' . $letta['numero'] . ($fermata === null ? '' : ', fermata il ' . $fermata->format('d/m/Y') . ' alle ' . $fermata->format('H:i')) . '. Approvata dall\'assemblea del '
            . $giorno($letta['data_delibera']) . ($d?->punto !== null ? ', punto ' . $d->punto->numero . ' «' . trim(preg_replace('/\s+/u', ' ', (string) $d->punto->testo)) . '»' : '')
            . ($verbale === null ? '' : ', ' . $verbale) . '.';
        $riparto = match ($letta['riparto']) {
            'si' => 'Approvato' . ($letta['data_delibera_riparto'] !== null && $letta['data_delibera_riparto'] !== $letta['data_delibera'] ? ' dall\'assemblea del ' . $giorno($letta['data_delibera_riparto'])
                : ' con la stessa delibera') . ': il conguaglio passa nel nuovo esercizio adesso.',
            'no' => 'Non approvato: il conguaglio resta una proposta e il riporto aspetta il riparto.',
            default => 'Il verbale approva il rendiconto e non parla del riparto.',
        };
        $confronto = $alClic['delibera']['confronto'] ?? null;
        $dopo = $confronto === null ? null : ($confronto['cambiato'] ? (string) $confronto['frase'] : 'Dopo la versione non sono cambiati i conti dell\'esercizio.');
        $blocco = $alClic['conferma']['blocco']['frase'] ?? null;
        if ($blocco === null) {
            $b = ChiusuraDellEsercizio::quandoSiBloccaDa($letta, $letta['riparto'] === 'no', []);
            $blocco = ApprovazioneDellEsercizio::fraseDelBlocco($b);
        }

        return ['box' => $d === null ? 'assemblea del ' . $giorno($letta['data_delibera']) : (str_contains((string) $nelRegistro, ', punto') ? explode(', punto', (string) $nelRegistro)[0] : 'assemblea del ' . $giorno($letta['data_delibera'])),
            'box_sotto' => implode(' · ', array_filter([$d?->punto !== null ? 'punto ' . $d->punto->numero : null, $verbale, 'versione ' . $letta['numero']])),
            'rendiconto' => $rendiconto, 'riparto' => $riparto, 'dopo' => $dopo, 'blocco' => $blocco,
            'numero' => (int) $letta['numero']];
    }

    /**
     * La tabella «Le scelte fatte nei passi»: una riga per passo che c'era, e in fondo quelli che non c'erano.
     *
     * @param  array<string,mixed>  $alClic
     * @param  array<string,mixed>|null  $letta
     * @param  list<array<string,mixed>>  $persone
     * @return array{righe:list<array{passo:string, scelta:string, cosa:string}>, non_c_erano:?string}
     */
    private static function scelte(ChiusuraEsercizio $c, array $alClic, ?array $letta, array $persone, string $nelNuovo, string $vecchio, string $ilNuovo, \Closure $euro): array
    {
        $nelVecchio = AperturaDellEsercizio::detto($c->esercizio, 'nel');
        $righe = [];
        $nonCerano = [];
        $conf = (array) ($alClic['conferma'] ?? []);
        $nome = fn (array $x) => (string) $x['nome'];

        if (($letta['riparto'] ?? null) === 'non_detto') {
            $righe[] = ['passo' => 'Riparto', 'scelta' => ($c->scelte['riparto'] ?? null) === ChiusuraDellEsercizio::ASPETTA ? '«Aspetta il riparto»' : '«Riporta adesso»',
                'cosa' => ($c->scelte['riparto'] ?? null) === ChiusuraDellEsercizio::ASPETTA ? 'Il verbale non dice del riparto: il riporto aspetta che l\'assemblea lo approvi.' : 'Il verbale non dice del riparto: il conguaglio passa ' . $nelNuovo . ' adesso.'];
        }
        $nonPagate = (array) ($alClic['rate_non_pagate'] ?? []);
        if ($nonPagate !== []) {
            $per = [];
            foreach ($nonPagate as $x) {
                $per[(string) $x['nome']] = ($per[(string) $x['nome']] ?? 0) + (int) $x['residuo'];
            }
            $chi = implode(', ', array_map(fn (string $n, int $v) => $n . ' ' . $euro($v), array_keys($per), array_values($per)));
            $tot = (int) array_sum(array_column($nonPagate, 'residuo'));
            $nelSaldo = ($c->rate_non_pagate ?? $c->scelte['rate_non_pagate'] ?? null) === ChiusuraEsercizio::NEL_SALDO;
            $righe[] = ['passo' => 'Rate non pagate', 'scelta' => $nelSaldo ? '«Vanno nel saldo»' : '«Restano sulle rate»',
                'cosa' => self::dette(count($nonPagate), 'rata', 'rate') . ', ' . $euro($tot) . ' (' . $chi . '): '
                    . ($nelSaldo ? 'chiuse ' . $nelVecchio . ', passano ' . $nelNuovo . ' con il conguaglio. «Approva ' . $ilNuovo . '» riproporrà la stessa scelta.'
                        : 'restano sulle loro rate e si versano come sempre.')];
        } else {
            $nonCerano[] = 'rate non pagate';
        }
        $maiEmesse = array_values(array_filter($persone, fn (array $r) => (int) $r['mai_emesse'] !== 0));
        if ($maiEmesse !== []) {
            $righe[] = ['passo' => 'Rate mai emesse', 'scelta' => '«Nel conguaglio»', 'cosa' => implode(', ', array_map(fn (array $r) => $nome($r) . ' ' . $euro((int) $r['mai_emesse']), $maiEmesse))
                . ': contano come non chieste e passano ' . $nelNuovo . '.'];
        }
        $scelteInq = [];
        foreach ((array) ($c->scelte['inquilini'] ?? []) as $i) {
            $scelteInq[(int) $i['anagrafica_id']] = (string) $i['scelta'];
        }
        $nomiInq = $scelteInq === [] ? [] : Anagrafica::whereIn('id', array_keys($scelteInq))->pluck('nome', 'id')->all();
        $inqLabel = ['proprietario_rimborsa' => '«Al proprietario, che si fa rimborsare»', 'inquilino' => '«All\'inquilino»', 'fra_loro' => '«Se la vedono fra loro»', 'due_importi' => '«Due importi»'];
        foreach ((array) ($conf['inquilini'] ?? []) as $i) {
            $id = array_search($i['nome'], $nomiInq, true);
            $righe[] = ['passo' => 'Inquilino senza rate', 'scelta' => $id !== false && isset($inqLabel[$scelteInq[$id] ?? '']) ? $inqLabel[$scelteInq[$id]] : $i['nome'],
                'cosa' => $i['nome'] . ($i['unita'] ? ', ' . $i['unita'] : '') . ': ' . $i['frase']];
        }
        if (($conf['inquilini'] ?? []) === []) {
            $nonCerano[] = 'inquilini senza rate';
        }
        $accordi = array_values(array_filter((array) ($conf['accordi_e_saldi'] ?? []), fn (array $x) => str_starts_with((string) $x['frase'], 'L\'accordo')));
        $saldi = array_values(array_filter((array) ($conf['accordi_e_saldi'] ?? []), fn (array $x) => ! str_starts_with((string) $x['frase'], 'L\'accordo')));
        foreach ($accordi as $x) {
            $righe[] = ['passo' => 'Accordo di rientro', 'scelta' => str_contains($x['frase'], 'si chiude') ? '«Nel saldo»' : '«Resta»', 'cosa' => $x['chi'] . ': ' . $x['frase']];
        }
        foreach ($saldi as $x) {
            $righe[] = ['passo' => 'Saldo scritto a mano', 'scelta' => str_contains($x['frase'], 'è già questo conguaglio') ? '«È già questo conguaglio»' : (str_contains($x['frase'], 'si toglie') ? '«Solo il riporto»' : '«Tienili tutti e due»'), 'cosa' => $x['chi'] . ': ' . $x['frase']];
        }
        if ($accordi === []) {
            $nonCerano[] = 'accordi di rientro';
        }
        $finite = array_values(array_filter((array) ($conf['gestioni_finite'] ?? []), fn (array $g) => $g['dove'] !== null));
        foreach ($finite as $g) {
            $righe[] = ['passo' => 'Gestione che non c\'è più', 'scelta' => $g['dove'] === 'su una gestione sua' ? '«Sulla sua gestione»' : '«Sull\'ordinaria»',
                'cosa' => '«' . $g['nome'] . '», ' . $euro((int) $g['importo']) . ' ' . $g['dove'] . '.'];
        }
        if ($finite === []) {
            $nonCerano[] = 'gestioni che il nuovo esercizio non ha';
        }
        // I fondi da riallineare il clic li rifiuta: se è stato fatto, non ce n'erano.
        $nonCerano[] = 'fondi da riallineare';

        return ['righe' => $righe, 'non_c_erano' => $nonCerano === [] ? null : 'Non c\'erano: ' . implode(', ', $nonCerano) . '.'];
    }

    /** Il fascicolo conservato con la versione: se c'è, quando è stato conservato e se ha la parte «Riparto del consuntivo e conguaglio». */
    private static function fascicoloDi(RendicontoVersione $v): ?array
    {
        $documenti = (array) ($v->pdf['documenti'] ?? []);
        if ($documenti === []) {
            return null;
        }
        $parti = (array) ($v->pdf['parti'] ?? []);

        return ['il' => VersioniDelRendiconto::emessaIl($v)->format('d/m/Y'), 'conguaglio' => in_array('conguaglio', $parti, true)];
    }

    private static function dette(int $n, string $uno, string $molti): string
    {
        return $n . ' ' . ($n === 1 ? $uno : $molti);
    }

    // --- Dove stanno, per l'elenco e lo scaricamento --------------------------------------------------------------------------------

    private static function cartella(Condominio $condominio): string
    {
        return ArchivioDocumenti::CARTELLA . '/' . $condominio->id . '/' . self::CARTELLA;
    }

    /** L'indirizzo per aprire una stampa, come percorso. */
    public static function indirizzo(Condominio $condominio, Esercizio|int $esercizio, int $documentoId): string
    {
        return route('admin.gestionale.esercizi.stampe-chiusura', ['condominio' => $condominio->id, 'esercizio' => $esercizio instanceof Esercizio ? $esercizio->id : $esercizio, 'documento' => $documentoId], false);
    }

    /**
     * Il documento di una stampa, solo se è fra le stampe di una chiusura di quell'esercizio e di quel condominio.
     */
    public static function documento(Condominio $condominio, Esercizio $esercizio, int $documentoId): ?Documento
    {
        $dentro = ChiusuraEsercizio::query()->where('condominio_id', $condominio->id)->where('esercizio_id', $esercizio->id)->get(['id', 'righe'])
            ->contains(fn (ChiusuraEsercizio $c) => collect((array) ($c->righe['stampe'] ?? []))->contains(fn (array $s) => (int) $s['documento_id'] === $documentoId));

        return $dentro ? Documento::query()->where('documentable_type', Esercizio::class)->where('documentable_id', $esercizio->id)->find($documentoId) : null;
    }

    /**
     * Tutti i documenti delle stampe di un esercizio, per l'eliminazione (`EsercizioController::destroy`).
     *
     * @return \Illuminate\Support\Collection<int, Documento>
     */
    public static function tuttiDellEsercizio(Condominio $condominio, Esercizio $esercizio): \Illuminate\Support\Collection
    {
        $ids = ChiusuraEsercizio::query()->where('condominio_id', $condominio->id)->where('esercizio_id', $esercizio->id)->get(['id', 'righe'])
            ->flatMap(fn (ChiusuraEsercizio $c) => array_column((array) ($c->righe['stampe'] ?? []), 'documento_id'))->map(fn ($i) => (int) $i)->unique()->values()->all();

        return $ids === [] ? collect() : Documento::query()->where('documentable_type', Esercizio::class)->where('documentable_id', $esercizio->id)->whereIn('id', $ids)->get();
    }

    /**
     * La prop `stampe_chiusura` dell'elenco degli esercizi: per esercizio, un gruppo per chiusura che ha stampe, la più recente prima.
     *
     * @param  list<int>  $esercizi
     * @return array<int, list<array{titolo:string, annullata:bool, stampe:list<array{chiave:string, nome:string, sotto:string, href:string}>}>>
     */
    public static function perLaPagina(Condominio $condominio, array $esercizi): array
    {
        if ($esercizi === []) {
            return [];
        }
        $fuso = config('app.user_timezone', 'Europe/Rome');
        $euro = fn (int $x) => MoneyHelper::format($x);
        $esito = [];
        $chiusure = ChiusuraEsercizio::query()->where('condominio_id', $condominio->id)->whereIn('esercizio_id', $esercizi)->orderByDesc('id')->get();
        $esistono = Documento::query()->where('documentable_type', Esercizio::class)->whereIn('id', $chiusure->flatMap(fn ($c) => array_column((array) ($c->righe['stampe'] ?? []), 'documento_id'))->unique()->all() ?: [0])
            ->pluck('id')->flip();
        foreach ($chiusure as $c) {
            $ultime = [];
            foreach ((array) ($c->righe['stampe'] ?? []) as $s) {
                if (isset($esistono[(int) $s['documento_id']])) {
                    $ultime[$s['tipo']] = $s;
                }
            }
            $stampe = [];
            $href = fn (array $s) => self::indirizzo($condominio, (int) $c->esercizio_id, (int) $s['documento_id']);
            if (isset($ultime['riepilogo'])) {
                $stampe[] = ['chiave' => 'riepilogo', 'nome' => 'Riepilogo della chiusura', 'sotto' => 'con il prospetto «chiusura e apertura»', 'href' => $href($ultime['riepilogo'])];
            }
            if (isset($ultime['riporto'])) {
                $n = (int) ($ultime['riporto']['pagine'] ?? 0);
                $stampe[] = ['chiave' => 'riporto', 'nome' => 'Stampa del riporto', 'sotto' => $n > 0 ? self::dette($n, 'pagina', 'pagine') . ', una per condòmino' : 'una pagina per condòmino', 'href' => $href($ultime['riporto'])];
            }
            $versione = $c->versione_id === null ? null : RendicontoVersione::find($c->versione_id);
            if ($versione !== null && ($f = self::documentoDelFascicolo($versione)) !== null) {
                $stampe[] = ['chiave' => 'fascicolo', 'nome' => 'Fascicolo del rendiconto, versione ' . $versione->numero,
                    'sotto' => in_array('conguaglio', (array) ($versione->pdf['parti'] ?? []), true) ? 'rendiconto, riparto e conguaglio per persona' : 'rendiconto',
                    'href' => route('admin.gestionale.esercizi.rendiconto.versioni.documento', ['condominio' => $condominio->id, 'esercizio' => $c->esercizio_id, 'versione' => $versione->id, 'documento' => $f], false)];
            }
            if (isset($ultime['rate_non_pagate'])) {
                $r = $ultime['rate_non_pagate'];
                $stampe[] = ['chiave' => 'rate_non_pagate', 'nome' => 'Rate non pagate al ' . \Carbon\CarbonImmutable::parse($r['il'])->format('d/m/Y'),
                    'sotto' => self::dette((int) ($r['rate'] ?? 0), 'rata', 'rate') . ', ' . $euro((int) ($r['totale'] ?? 0)), 'href' => $href($r)];
            }
            if ($ultime === []) {
                continue;
            }
            $annullata = $c->stato === ChiusuraEsercizio::ANNULLATA;
            $titolo = $annullata
                ? 'Approvazione annullata il ' . ($c->annullata_il?->copy()->setTimezone($fuso)->format('d/m/Y') ?? '')
                : ($c->stato === ChiusuraEsercizio::RIPORTO_RINVIATO ? 'Riporto rinviato, approvato il ' : 'Approvato il ') . ($c->approvata_il?->copy()->setTimezone($fuso)->format('d/m/Y') ?? '');
            $esito[(int) $c->esercizio_id][] = ['titolo' => $titolo, 'annullata' => $annullata, 'stampe' => $stampe];
        }

        return $esito;
    }

    /** L'id del documento da aprire per il fascicolo della versione: quello intero o caricato, e se non c'è il primo. */
    private static function documentoDelFascicolo(RendicontoVersione $v): ?int
    {
        $documenti = (array) ($v->pdf['documenti'] ?? []);
        if ($documenti === []) {
            return null;
        }
        $intero = collect($documenti)->first(fn (array $d) => in_array($d['parte'], [VersioniDelRendiconto::FASCICOLO, VersioniDelRendiconto::CARICATO], true)) ?? $documenti[0];

        return (int) $intero['documento_id'];
    }
}
