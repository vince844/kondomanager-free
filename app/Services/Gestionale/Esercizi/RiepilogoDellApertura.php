<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Helpers\DateHelper;
use App\Http\Controllers\Gestionale\Movimenti\StatoPatrimonialeController;
use App\Models\Condominio;
use App\Models\Documento;
use App\Models\Esercizio;
use App\Models\Gestionale\Conto;
use App\Models\Gestionale\PianoRate;
use App\Models\Gestione;
use App\Services\Riparto\CompetenzaDelPiano;
use App\Services\Documenti\ArchivioDocumenti;
use App\Services\Gestionale\Debiti\SeiMesiPerAgire;
use App\Services\Gestionale\ImportoDellaVoce;
use App\Services\PDF\GruppoCarta;
use App\Services\PDF\PdfService;
use Illuminate\Support\Facades\DB;

/**
 * Il riepilogo dell'apertura in PDF (1.13.0-beta.2; decisione 1154): al clic di «Apri il 2027», nella stessa transazione, il foglio di com'erano
 * le cose. Il 2026 terminato e il 2027 in corso, con le date; le gestioni portate, con il periodo e il motivo, e quelle lasciate; il preventivo conservato
 * (la fotografia) e quello di partenza, con la scelta del passo «Il preventivo»; la parte del preventivo che nessun piano chiede (1159 (b), 1160); le rate
 * del 2026 da incassare, per persona; i piani rate passati nel nuovo e quelli rimasti; i saldi liberi, con quelli dei passaggi a parte (1156); le ritenute da versare; la scadenza del rendiconto; i
 * controlli com'erano prima del clic.
 *
 * Il PDF è un `Documento` legato al nuovo esercizio (`documentable`), come il PDF della versione del rendiconto: nessuna tabella nuova, mai nell'archivio
 * né nel portale, fuori dal registro delle modifiche (`DocumentoNelRegistro::registra`: è un PDF che fa il programma). Il foglio sta con il 2027 perché è
 * quello della partenza e nasce con lui; si scarica dall'elenco degli esercizi e dalla riga verde dopo il clic.
 *
 * Il file sul disco non torna indietro con la transazione: `conserva` lo scrive prima della riga e mette il percorso in `$percorso` appena c'è, così chi
 * tiene la transazione (`AperturaDellEsercizio::apri`) lo toglie se la transazione cade.
 */
final class RiepilogoDellApertura
{
    /** La sottocartella dei riepiloghi, dentro la cartella dei documenti del condominio. */
    public const CARTELLA = 'riepiloghi-apertura';

    public const VISTA = 'pdf.gestionale.riepilogo_apertura';

    public const TITOLO = 'Riepilogo dell\'apertura';

    /**
     * Le rate dell'uscente a giornale e non pagate, per persona (le quote con un residuo, come le conseguenze del passo 3), dalla persona con il nome
     * che viene prima.
     *
     * @return array{persone: list<array{nome: string, numero: int, residuo_cents: int}>, numero: int, totale_cents: int, prima: list<array{esercizio: string, numero: int, totale_cents: int}>}
     */
    public static function rateDaIncassare(Esercizio $uscente): array
    {
        $righe = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->leftJoin('anagrafiche', 'anagrafiche.id', '=', 'rate_quote.anagrafica_id')
            ->where('piani_rate.esercizio_id', $uscente->id)->whereNotNull('rate_quote.scrittura_contabile_id')
            ->whereRaw('rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0) > 0')
            ->groupBy('rate_quote.anagrafica_id', 'anagrafiche.nome')
            ->selectRaw('anagrafiche.nome as nome, COUNT(*) as numero, COALESCE(SUM(rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0)), 0) as residuo')
            ->get();
        $persone = $righe->map(fn ($r) => ['nome' => trim((string) ($r->nome ?? '')) === '' ? 'Senza persona' : (string) $r->nome,
            'numero' => (int) $r->numero, 'residuo_cents' => (int) $r->residuo])
            ->sortBy(fn ($p) => mb_strtolower($p['nome']))->values()->all();

        return ['persone' => $persone, 'numero' => (int) array_sum(array_column($persone, 'numero')),
            'totale_cents' => (int) array_sum(array_column($persone, 'residuo_cents')), 'prima' => self::rateDegliAnniPrima($uscente)];
    }

    /**
     * Le rate degli esercizi prima dell'uscente, a giornale e non pagate, per esercizio, dal più vecchio (Coda 985, R7). Restano incassabili sui loro
     * piani, come quelle dell'uscente: il passo «Conferma» e il riepilogo le dicono, invece di tacerle dietro «Nessuna rata del 2025 da incassare».
     *
     * `esercizio` è l'esercizio nelle frasi, con la preposizione: «del 2024», «dell'«Esercizio 2023/2024»» (`AperturaDellEsercizio::detto`).
     *
     * @return list<array{esercizio: string, numero: int, totale_cents: int}>
     */
    public static function rateDegliAnniPrima(Esercizio $uscente): array
    {
        return array_map(fn (array $r) => ['esercizio' => AperturaDellEsercizio::detto($r['esercizio'], 'del'), 'numero' => $r['numero'], 'totale_cents' => $r['totale_cents']],
            self::residuiDegliAnniPrima($uscente));
    }

    /**
     * La regola sola di «rate degli anni prima»: gli esercizi del condominio finiti prima dell'inizio di `$inCorso`, dal più vecchio, e per ognuno le quote
     * emesse a giornale (con la scrittura) di un piano di quell'esercizio che hanno ancora un residuo. Con `$anagraficaId` solo le quote di quella persona.
     * Un esercizio senza residui non c'è. Le usano il riepilogo dell'apertura e la riga rapida dell'estratto conto della persona.
     *
     * @return list<array{esercizio: Esercizio, numero: int, totale_cents: int}>
     */
    public static function residuiDegliAnniPrima(Esercizio $inCorso, ?int $anagraficaId = null): array
    {
        $prima = Esercizio::query()->where('condominio_id', $inCorso->condominio_id)->where('data_fine', '<', $inCorso->data_inizio->toDateString())
            ->orderBy('data_inizio')->get();
        // I piani di prima che il piano ricordasse l'esercizio (`esercizio_id` nullo): l'esercizio si deduce, come fa l'estratto conto della persona.
        $competenza = app(CompetenzaDelPiano::class);
        $dedotti = [];
        foreach (PianoRate::where('condominio_id', $inCorso->condominio_id)->whereNull('esercizio_id')->get() as $piano) {
            $dedotto = $competenza->esercizioDelPiano($piano)?->id;
            if ($dedotto !== null) {
                $dedotti[(int) $dedotto][] = (int) $piano->id;
            }
        }
        $esito = [];
        foreach ($prima as $e) {
            $q = DB::table('rate_quote')->join('rate', 'rate.id', '=', 'rate_quote.rata_id')->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
                ->where(fn ($w) => $w->where('piani_rate.esercizio_id', $e->id)->when(isset($dedotti[(int) $e->id]), fn ($d) => $d->orWhereIn('piani_rate.id', $dedotti[(int) $e->id])))
                ->whereNotNull('rate_quote.scrittura_contabile_id')
                ->when($anagraficaId !== null, fn ($query) => $query->where('rate_quote.anagrafica_id', $anagraficaId))
                ->whereRaw('rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0) > 0')
                ->selectRaw('COUNT(*) as numero, COALESCE(SUM(rate_quote.importo - COALESCE(rate_quote.importo_pagato, 0)), 0) as totale')->first();
            if ((int) ($q->numero ?? 0) > 0) {
                $esito[] = ['esercizio' => $e, 'numero' => (int) $q->numero, 'totale_cents' => (int) $q->totale];
            }
        }

        return $esito;
    }

    /**
     * Stampa il riepilogo, lo scrive sul disco e crea il suo `Documento`, legato al nuovo esercizio. Va chiamata dentro la transazione del clic, dopo
     * il gesto: la fotografia del preventivo c'è già, e gli importi di partenza sono scritti. `$percorso` riceve il file appena scritto.
     *
     * @param  array{controlli: list<array<string, mixed>>, proposta: array<string, mixed>, rate: array<string, mixed>}  $alClic  com'erano le cose prima del clic
     */
    public static function conserva(Condominio $condominio, Esercizio $uscente, Esercizio $nuovo, array $alClic, bool $vuoto, ?string &$percorso): Documento
    {
        $adesso = DateHelper::adessoUtente();
        $dati = self::dati($uscente, $nuovo, $alClic, $vuoto, $adesso);
        $mpdf = app(PdfService::class)->generate(self::VISTA, $dati + ['condominio' => $condominio, 'esercizio' => $nuovo, 'senza_firma' => true,
            'gruppo_carta' => GruppoCarta::RENDICONTO_E_ASSEMBLEA], StatoPatrimonialeController::OPZIONI_STAMPA);
        $contenuto = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
        $percorso = app(ArchivioDocumenti::class)->salvaContenuto($contenuto, 'pdf', self::cartella($condominio));

        $documento = new Documento([
            'name' => PdfService::nomeFile('riepilogo-apertura', (string) $condominio->nome, $nuovo->data_inizio->format('Y')),
            'description' => 'Riepilogo dell\'apertura ' . AperturaDellEsercizio::nominato((string) $nuovo->nome, 'del') . ', del ' . $adesso->format('d/m/Y'),
            'path' => $percorso, 'mime_type' => 'application/pdf', 'file_size' => strlen($contenuto),
            'created_by' => auth()->id(), 'is_published' => false, 'is_approved' => true,
        ]);
        $documento->documentable()->associate($nuovo);
        $documento->save();

        return $documento;
    }

    /** Il riepilogo dell'apertura dell'esercizio, se c'è (l'ultimo, se per un dato di prima ce ne fosse più d'uno). */
    public static function dellEsercizio(Condominio $condominio, Esercizio $esercizio): ?Documento
    {
        return self::delCondominio($condominio)->where('documentable_id', $esercizio->id)->orderByDesc('id')->first();
    }

    /**
     * Tutti i riepiloghi dell'esercizio, per l'eliminazione (`EsercizioController::destroy`): il documento non ha una chiave verso `esercizi`, e senza
     * toglierlo resterebbe, con il suo file, legato a un esercizio che non c'è più.
     *
     * @return \Illuminate\Support\Collection<int, Documento>
     */
    public static function tuttiDellEsercizio(Condominio $condominio, Esercizio $esercizio): \Illuminate\Support\Collection
    {
        return self::delCondominio($condominio)->where('documentable_id', $esercizio->id)->orderBy('id')->get();
    }

    /** L'indirizzo per scaricarlo, come percorso. */
    public static function indirizzo(Condominio $condominio, Esercizio $esercizio): string
    {
        return route('admin.gestionale.esercizi.apertura.riepilogo', ['condominio' => $condominio->id, 'esercizio' => $esercizio->id], false);
    }

    /**
     * Gli esercizi della pagina dell'elenco che hanno il riepilogo, con l'indirizzo per scaricarlo.
     *
     * @param  list<int>  $esercizi
     * @return array<int, string>
     */
    public static function indirizzi(Condominio $condominio, array $esercizi): array
    {
        if ($esercizi === []) {
            return [];
        }
        $con = self::delCondominio($condominio)->whereIn('documentable_id', $esercizi)->pluck('documentable_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();

        return $con->mapWithKeys(fn (int $id) => [$id => route('admin.gestionale.esercizi.apertura.riepilogo', ['condominio' => $condominio->id, 'esercizio' => $id], false)])->all();
    }

    /** I riepiloghi del condominio: i documenti degli esercizi nella cartella dei riepiloghi. */
    private static function delCondominio(Condominio $condominio)
    {
        return Documento::query()->where('documentable_type', Esercizio::class)->where('path', 'like', self::cartella($condominio) . '/%');
    }

    private static function cartella(Condominio $condominio): string
    {
        return ArchivioDocumenti::CARTELLA . '/' . $condominio->id . '/' . self::CARTELLA;
    }

    /**
     * I dati della stampa. Le gestioni, i controlli, la parte non a rate e le rate sono quelli di prima del clic; il periodo delle gestioni portate e il
     * preventivo (conservato e di partenza) quelli scritti dal clic.
     *
     * @return array<string, mixed>
     */
    private static function dati(Esercizio $uscente, Esercizio $nuovo, array $alClic, bool $vuoto, \Carbon\Carbon $adesso): array
    {
        $agganciate = DB::table('esercizio_gestione')->where('esercizio_id', $nuovo->id)->get(['gestione_id', 'data_inizio', 'data_fine'])->keyBy('gestione_id');
        $giorno = fn ($d) => $d === null ? null : \Carbon\CarbonImmutable::parse(substr((string) $d, 0, 10))->format('d/m/Y');
        $gestioni = [];
        foreach ($alClic['proposta']['gestioni'] ?? [] as $g) {
            $pivot = $agganciate->get($g['id']);
            $gestioni[] = [
                'nome' => (string) $g['nome'],
                'tipo' => (string) $g['tipo'],
                'nel_nuovo' => $pivot === null ? 'Lasciata ' . AperturaDellEsercizio::detto($uscente, 'nel')
                    // Senza un periodo (1172, 1174) valgono le date dell'esercizio, come nell'elenco delle gestioni.
                    : 'Portata, dal ' . ($pivot->data_inizio === null ? $nuovo->data_inizio->format('d/m/Y') . ' al ' . $nuovo->data_fine->format('d/m/Y')
                        : $giorno($pivot->data_inizio) . ' al ' . $giorno($pivot->data_fine)),
                // Coda 985 (R5): dopo il clic la scelta è fatta, e il motivo non dice più «spuntala».
                'motivo' => str_replace(': spuntala se continua nel nuovo', $pivot === null ? ': non spuntata' : ': spuntata, continua nel nuovo', (string) $g['motivo']),
            ];
        }
        // La prima ordinaria (quella «Sempre») è il preventivo del passo; le altre gestioni portate, straordinarie o altre ordinarie (1180), tengono il loro.
        $principale = collect($alClic['proposta']['gestioni'] ?? [])->firstWhere('sempre', true)['id'] ?? null;
        // Con la prima stanno le altre ordinarie che nel nuovo valgono tutto l'anno (senza periodo, o con quello dell'esercizio): «Parti vuoto» le azzera (1188).
        $tuttoAnno = $agganciate->filter(fn ($p) => ($p->data_inizio === null || substr((string) $p->data_inizio, 0, 10) === $nuovo->data_inizio->toDateString())
            && ($p->data_fine === null || substr((string) $p->data_fine, 0, 10) === $nuovo->data_fine->toDateString()))->keys()->map(fn ($i) => (int) $i)->all();
        $dellaPrima = $principale === null ? [] : array_values(array_unique([(int) $principale, ...Gestione::query()->whereIn('id', $tuttoAnno)->where('tipo', 'ordinaria')->pluck('id')->map(fn ($i) => (int) $i)->all()]));
        $straordinarie = Gestione::query()->whereIn('id', $agganciate->keys()->all())
            ->where(fn ($q) => $q->where('tipo', 'straordinaria')->when($principale !== null, fn ($q) => $q->orWhere(fn ($q) => $q->where('tipo', 'ordinaria')->whereNotIn('id', $dellaPrima))))
            ->whereIn('id', array_merge([0], array_map(fn ($g) => (int) $g['id'], $alClic['proposta']['gestioni'] ?? [])))->orderBy('id')->get()
            ->map(fn (Gestione $g) => ['nome' => (string) $g->nome, 'totale_cents' => AperturaDellEsercizio::preventivo($g)['totale_cents']])->all();
        $controlli = collect($alClic['controlli'] ?? []);
        $frase = fn (string $chiave) => $controlli->firstWhere('chiave', $chiave)['frase'] ?? null;

        return [
            'titoloStampa' => self::TITOLO,
            'alla' => $adesso->format('Y-m-d'),
            'riepilogo' => [
                'quando' => $adesso->format('d/m/Y') . ' alle ' . $adesso->format('H:i'),
                'chi' => auth()->user()?->name,
                'del_vecchio' => AperturaDellEsercizio::detto($uscente, 'del'),
                'del_nuovo' => AperturaDellEsercizio::detto($nuovo, 'del'),
                'nel_vecchio' => AperturaDellEsercizio::detto($uscente, 'nel'),
                'nel_nuovo' => AperturaDellEsercizio::detto($nuovo, 'nel'),
                'rendiconto' => AperturaDellEsercizio::anno($uscente),
                'uscente' => self::esercizio($uscente),
                'nuovo' => self::esercizio($nuovo),
                'termine' => \Carbon\CarbonImmutable::parse(SeiMesiPerAgire::dataDelRendiconto($uscente->data_fine->toDateString()))->format('d/m/Y'),
                // Coda 985 (R6): un anno aperto dopo il termine lo dice, invece di «entro il».
                'termine_passato' => $adesso->format('Y-m-d') > SeiMesiPerAgire::dataDelRendiconto($uscente->data_fine->toDateString()),
                'gestioni' => $gestioni,
                'preventivo' => self::preventivo($uscente, $nuovo, $vuoto, $dellaPrima === [] ? null : $dellaPrima) + ['straordinarie' => $straordinarie],
                'non_a_rate' => $alClic['proposta']['preventivo']['non_a_rate'] ?? ['voci' => []],
                'rate' => $alClic['rate'],
                // I piani rate con tutte le rate nel nuovo periodo (1126): quelli passati e quelli rimasti, con il perché.
                'piani' => $alClic['piani'] ?? ['passati' => [], 'rimasti' => []],
                'saldi' => $frase('saldi_liberi'),
                'ritenute' => $frase('ritenute'),
                'controlli' => $controlli->all(),
            ],
        ];
    }

    /** @return array{nome: string, stato: string, dal: string, al: string} */
    private static function esercizio(Esercizio $e): array
    {
        return ['nome' => (string) $e->nome, 'stato' => ucfirst(Esercizio::statoInParole($e->stato)), 'dal' => $e->data_inizio->format('d/m/Y'),
            'al' => $e->data_fine->format('d/m/Y')];
    }

    /**
     * Il preventivo delle ordinarie agganciate ai due esercizi, voce per voce: quello conservato nel vecchio (la fotografia) e quello di partenza nel
     * nuovo (`conti.importo` dopo il clic). Le voci con un importo in uno dei due; le tecniche e i loro figli segnati, fuori dal totale come nel piano
     * dei conti. Con la scelta del passo «Il preventivo».
     *
     * @return array{scelta: string, voci: list<array{nome: string, gestione: string, conservato_cents: int, partenza_cents: int, tecnica: bool, entrata: bool}>, totale_conservato_cents: int, totale_partenza_cents: int}
     */
    private static function preventivo(Esercizio $uscente, Esercizio $nuovo, bool $vuoto, ?array $dellaPrima = null): array
    {
        $ordinarie = DB::table('esercizio_gestione as u')->join('esercizio_gestione as n', 'n.gestione_id', '=', 'u.gestione_id')
            ->join('gestioni', 'gestioni.id', '=', 'u.gestione_id')
            ->where('u.esercizio_id', $uscente->id)->where('n.esercizio_id', $nuovo->id)->where('gestioni.tipo', 'ordinaria')
            ->when($dellaPrima !== null, fn ($q) => $q->whereIn('gestioni.id', $dellaPrima))
            ->orderBy('gestioni.id')->distinct()->pluck('gestioni.nome', 'gestioni.id')->all();
        $voci = [];
        foreach ($ordinarie as $gestioneId => $gestione) {
            $piani = DB::table('piani_conti')->where('gestione_id', $gestioneId)->pluck('id')->all();
            $delPiano = Conto::query()->whereIn('piano_conto_id', $piani === [] ? [0] : $piani)->orderBy('id')
                ->get(['id', 'nome', 'tipo', 'importo', 'parent_id', 'is_tecnico'])->keyBy('id');
            $conservati = ImportoDellaVoce::delleVoci($delPiano->values(), $uscente);
            foreach ($delPiano as $voce) {
                $conservato = (int) ($conservati[(int) $voce->id] ?? 0);
                $partenza = (int) $voce->importo;
                if ($conservato === 0 && $partenza === 0) {
                    continue;
                }
                $padre = $voce->parent_id === null ? null : $delPiano->get((int) $voce->parent_id);
                $voci[] = [
                    'nome' => $padre === null ? (string) $voce->nome : $padre->nome . ' › ' . $voce->nome,
                    'gestione' => (string) $gestione,
                    // Come il totale del piano dei conti (`Conto::partiDelTipo`): la cifra senza il segno, l'entrata detta a parte.
                    'conservato_cents' => abs($conservato),
                    'partenza_cents' => abs($partenza),
                    'tecnica' => AperturaDellEsercizio::tecnica($voce, $delPiano),
                    'entrata' => Conto::partiDelTipo((string) $voce->tipo, 1)['entrate'] > 0,
                ];
            }
        }
        $nelTotale = array_filter($voci, fn ($v) => ! $v['tecnica'] && ! $v['entrata']);

        return [
            'scelta' => $vuoto ? 'vuoto' : 'importi',
            'voci' => $voci,
            'totale_conservato_cents' => (int) array_sum(array_column($nelTotale, 'conservato_cents')),
            'totale_partenza_cents' => (int) array_sum(array_column($nelTotale, 'partenza_cents')),
        ];
    }
}
