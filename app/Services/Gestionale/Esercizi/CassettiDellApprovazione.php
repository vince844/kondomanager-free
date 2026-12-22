<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale\Esercizi;

use App\Helpers\DateHelper;
use App\Helpers\MoneyHelper;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Services\Gestionale\PagatoAllaData;
use App\Services\Riparto\CompetenzaDelPiano;
use Illuminate\Support\Facades\DB;

/**
 * I cassetti della pagina «Approva il 2026» (1.13.0-beta.3, tappa 5, ritocchi): ciò che la pagina apre di fianco invece di uscire. La pagina chiede un cassetto
 * con `?cassetto=tipo:id` (una proprietà facoltativa di Inertia, che arriva solo quando la chiede) e riceve la sua forma, o `null`.
 *
 * Otto tipi: `controlli` (e `controllo:{id}`, che è lo stesso cassetto con un controllo in evidenza), `fatture_da_pagare`, `sforo`, `fatture_voce:{voce}`,
 * `fattura:{id}`, `scrittura:{id}`, `dopo:{cosa}:{registrazione}` (una registrazione nuova, cambiata o tolta dopo l'approvazione: apre il documento da cui
 * nasce) ed `estratto:{anagrafica}`.
 *
 * **Si risponde solo di ciò che è di questo condominio e di questo esercizio.** Un id di un altro condominio, o di un altro esercizio, dà `null`: la richiesta
 * viene dall'indirizzo e non ci si fida. Le fatture attese guardano anche l'esercizio prima; una fattura si apre se è dell'esercizio, di quello prima o di quello
 * dopo (il prospetto «chiusura e apertura»), o se è fra quelle da pagare alla fine dell'anno (può essere di un anno più vecchio).
 *
 * Il denaro è in centesimi; le frasi sono quelle che il cassetto scrive sotto il titolo.
 */
final class CassettiDellApprovazione
{
    private const ESITI_DA_GUARDARE = ['non_quadra', 'segnalazione'];

    /**
     * @param  string|null  $richiesta  «tipo» o «tipo:id»
     * @param  array{controlli:\Closure, sforo:\Closure, con_rate:\Closure, esercizi:list<int>, oggi:string, delibera?:\Closure}  $contesto  `controlli` e `sforo` leggono ciò
     *         che la pagina ha già letto (si calcola solo se il cassetto lo chiede); `con_rate` dà gli id delle persone con rate emesse e non pagate; `esercizi` gli esercizi
     *         da cui si apre una fattura; `delibera` il giorno dell'assemblea che ha approvato il rendiconto
     * @return array<string,mixed>|null
     */
    public static function per(?string $richiesta, Condominio $condominio, Esercizio $esercizio, array $contesto): ?array
    {
        if ($richiesta === null || $richiesta === '') {
            return null;
        }
        [$tipo, $id] = array_pad(explode(':', $richiesta, 2), 2, null);
        $numero = $id !== null && ctype_digit($id) ? (int) $id : null;

        return match ($tipo) {
            'controlli' => $id === null ? self::controlli($condominio, $esercizio, $contesto['controlli'](), null) : null,
            'controllo' => $id === null || $id === '' ? null : self::controlli($condominio, $esercizio, $contesto['controlli'](), $id),
            'fatture_da_pagare' => $id === null ? self::fattureDaPagare($condominio, $esercizio, $contesto['controlli'](), $contesto['oggi']) : null,
            'sforo' => $id === null ? self::sforo($condominio, $esercizio, $contesto['sforo']()) : null,
            'fatture_voce' => $numero === null ? null : self::fattureDellaVoce($condominio, $esercizio, $numero),
            'fattura' => $numero === null ? null : self::fattura($condominio, $contesto['esercizi'], $numero, $contesto['controlli']),
            'scrittura' => $numero === null ? null : self::scrittura($condominio, $esercizio, $numero),
            'dopo' => $id === null ? null : self::dopo($condominio, $esercizio, $id, $contesto),
            'estratto' => $numero === null ? null : self::estratto($condominio, $esercizio, $numero, $contesto['con_rate']()),
            default => null,
        };
    }

    // --- I controlli ------------------------------------------------------------------------------------------------------------------------

    /**
     * Tutti i controlli del rendiconto come li elenca la scheda, con quello chiesto in evidenza. Un controllo che non c'è dà `null`.
     *
     * @param  array<string,mixed>  $letti  `ControlliDelRendiconto::perEsercizio()`
     * @return array<string,mixed>|null
     */
    private static function controlli(Condominio $condominio, Esercizio $esercizio, array $letti, ?string $evidenzia): ?array
    {
        // Come nella pagina: «Vincoli e casse fondo» di un anno finito non è da guardare, è un «Per sapere» senza la nota lunga (non si conta fra quelli da guardare).
        $elenco = array_values(array_map(function (array $x) {
            $nonSiFa = ApprovazioneDellEsercizio::nonSiFa($x);

            return ['id' => (string) $x['id'], 'nome' => (string) $x['nome'], 'esito' => $nonSiFa ? 'per_sapere' : (string) $x['esito'],
                'breve' => ! empty($x['breve']) ? (string) $x['breve'] : null, 'nota' => ! $nonSiFa && ! empty($x['nota']) ? (string) $x['nota'] : null];
        }, (array) ($letti['controlli'] ?? [])));
        if ($evidenzia !== null && ! in_array($evidenzia, array_column($elenco, 'id'), true)) {
            return null;
        }
        $tornano = count(array_filter($elenco, fn (array $x) => $x['esito'] === 'quadra'));
        $daGuardare = count(array_filter($elenco, fn (array $x) => in_array($x['esito'], self::ESITI_DA_GUARDARE, true)));
        $sotto = ($tornano === 1 ? '1 torna' : $tornano . ' tornano') . ', ' . ($daGuardare === 1 ? '1 da guardare' : $daGuardare . ' da guardare');

        return ['tipo' => 'controlli', 'titolo' => 'I controlli ' . AperturaDellEsercizio::detto($esercizio, 'del'), 'sotto' => $sotto, 'controlli' => $elenco, 'evidenzia' => $evidenzia,
            'href' => route('admin.gestionale.esercizi.rendiconto.controlli', ['condominio' => $condominio->id, 'esercizio' => $esercizio->id], false)];
    }

    // --- Le fatture da pagare alla fine dell'anno ---------------------------------------------------------------------------------------

    /**
     * Le fatture ancora da pagare alla fine dell'esercizio, con quelle pagate dopo (il giorno dell'ultimo pagamento). Sono le stesse della riga «Alla fine
     * dell'esercizio restavano da pagare …» dei controlli.
     *
     * @param  array<string,mixed>  $letti
     * @return array<string,mixed>|null
     */
    private static function fattureDaPagare(Condominio $condominio, Esercizio $esercizio, array $letti, string $oggi): ?array
    {
        $aperte = array_values(array_filter((array) ($letti['pagina']['debiti']['fatture'] ?? []), fn (array $f) => ! $f['nota_credito'] && (int) $f['residuo'] > 0));
        if ($aperte === []) {
            return null;
        }
        $ids = array_map(fn (array $f) => (int) $f['id'], $aperte);
        $aperteOggi = app(PagatoAllaData::class)->perFatture((int) $condominio->id, $oggi, null, true);
        $totali = DB::table('fatture_passive')->whereIn('id', $ids)->pluck('totale_documento', 'id');
        $ultimo = DB::table('fattura_scrittura as fs')->join('scritture_contabili as sc', fn ($j) => $j->on('sc.id', '=', 'fs.scrittura_contabile_id')->whereNull('sc.deleted_at'))
            ->whereIn('fs.fattura_passiva_id', $ids)->whereIn('fs.tipo', ['pagamento', 'compensazione'])->groupBy('fs.fattura_passiva_id')
            ->selectRaw('fs.fattura_passiva_id as id, MAX(sc.data_competenza) as giorno')->pluck('giorno', 'id');

        $fatture = array_map(function (array $f) use ($aperteOggi, $totali, $ultimo) {
            $id = (int) $f['id'];
            $pagata = ! isset($aperteOggi[$id]) || (int) $aperteOggi[$id]['residuo'] <= 0;

            return ['fattura_id' => $id, 'data' => (string) ($f['data'] ?? ''), 'numero' => (string) $f['numero'], 'fornitore' => (string) $f['fornitore'],
                'importo' => (int) ($totali[$id] ?? $f['residuo']), 'da_pagare' => (int) $f['residuo'],
                'pagata_il' => $pagata && isset($ultimo[$id]) ? substr((string) $ultimo[$id], 0, 10) : null, 'cassetto' => 'fattura:' . $id];
        }, $aperte);
        $n = count($fatture);

        return ['tipo' => 'fatture_da_pagare', 'titolo' => 'Le fatture da pagare alla fine ' . AperturaDellEsercizio::detto($esercizio, 'del'),
            'sotto' => ($n === 1 ? '1 fattura' : $n . ' fatture') . ', ' . MoneyHelper::format((int) array_sum(array_column($fatture, 'da_pagare'))) . ' da pagare',
            'fatture' => $fatture, 'href' => route('admin.gestionale.fatture.index', ['condominio' => $condominio->id], false)];
    }

    // --- Le voci ordinarie oltre il preventivo ------------------------------------------------------------------------------------------

    /**
     * @param  list<array{voce_id:?int, voce:string, preventivo:int, speso:int, oltre:int}>  $voci  {@see VociOltreIlPreventivo::da()}: senza le voci tecniche
     * @return array<string,mixed>|null
     */
    private static function sforo(Condominio $condominio, Esercizio $esercizio, array $voci): ?array
    {
        if ($voci === []) {
            return null;
        }
        $n = count($voci);

        return ['tipo' => 'sforo', 'titolo' => 'Le voci oltre il preventivo', 'sotto' => ($n === 1 ? '1 voce ordinaria ha superato il preventivo' : $n . ' voci ordinarie hanno superato il preventivo')
            . ' di ' . MoneyHelper::format((int) array_sum(array_column($voci, 'oltre'))), 'voci' => $voci,
            'href' => route('admin.gestionale.esercizi.rendiconto.riepilogo', ['condominio' => $condominio->id, 'esercizio' => $esercizio->id], false)];
    }

    // --- Le fatture di una voce, mese per mese ----------------------------------------------------------------------------------------

    /**
     * Le fatture di una voce dell'esercizio e dell'anno prima, per fornitore e per mese, e quelle dell'esercizio una per una. La voce deve essere fra quelle che le
     * fatture attese dicono (una voce di una gestione ordinaria che l'anno prima aveva).
     *
     * @return array<string,mixed>|null
     */
    private static function fattureDellaVoce(Condominio $condominio, Esercizio $esercizio, int $voce): ?array
    {
        $attesa = collect(FattureAttese::per($esercizio)['righe'])->firstWhere('voce_id', $voce);
        if ($attesa === null) {
            return null;
        }
        $prima = self::esercizioPrima($esercizio);
        // «2026», o «2025/2026»: è l'etichetta di una riga del disegno dei mesi, senza un articolo davanti.
        $anni = ['adesso' => [(int) $esercizio->id, AggancioDellaGestione::anni($esercizio)]];
        if ($prima !== null) {
            $anni = ['prima' => [(int) $prima->id, AggancioDellaGestione::anni($prima)]] + $anni;
        }
        $righe = DB::table('righe_fattura as r')->join('fatture_passive as f', 'f.id', '=', 'r.fattura_passiva_id')->join('fornitori as fo', 'fo.id', '=', 'f.fornitore_id')
            ->where('f.condominio_id', $condominio->id)->whereIn('f.esercizio_id', array_column($anni, 0))->where('f.tipo_documento', 'fattura')->where('f.stato_pagamento', '!=', 'stornata')
            ->where(fn ($q) => $q->where('r.conto_id', $voce)->orWhere(fn ($w) => $w->whereNull('r.conto_id')->where('r.conto_addebito_id', $voce)))
            ->orderBy('f.data_documento')->orderBy('f.id')
            ->get(['f.id', 'f.esercizio_id', 'f.numero_documento', 'f.data_documento', 'f.totale_documento', 'f.dati_extra', 'fo.ragione_sociale as fornitore']);

        $visti = [];
        $mesi = [];
        $fatture = [];
        foreach ($righe as $r) {
            $extra = is_string($r->dati_extra) ? (json_decode($r->dati_extra, true) ?: []) : [];
            if (isset($visti[$r->id]) || ($extra['is_stornata'] ?? false)) {
                continue;
            }
            $visti[$r->id] = true;
            $mese = (int) substr((string) $r->data_documento, 5, 2);
            $mesi[(int) $r->esercizio_id][(string) $r->fornitore] ??= array_fill(0, 12, 0);
            $mesi[(int) $r->esercizio_id][(string) $r->fornitore][max(1, min(12, $mese)) - 1]++;
            if ((int) $r->esercizio_id === (int) $esercizio->id) {
                $fatture[] = ['fattura_id' => (int) $r->id, 'data' => substr((string) $r->data_documento, 0, 10), 'numero' => (string) $r->numero_documento,
                    'fornitore' => (string) $r->fornitore, 'importo' => (int) $r->totale_documento, 'cassetto' => 'fattura:' . $r->id];
            }
        }
        // Fornitore per fornitore, i due anni uno sotto l'altro: prima quelli che l'anno prima avevano di più.
        $perFornitore = collect($attesa['fornitori'])->pluck('nome')->map(fn ($n) => (string) $n)->all();
        $elenco = [];
        foreach ($perFornitore as $fornitore) {
            foreach ($anni as [$esercizioId, $anno]) {
                if (isset($mesi[$esercizioId][$fornitore])) {
                    $elenco[] = ['anno' => $anno, 'fornitore' => $fornitore, 'mesi' => $mesi[$esercizioId][$fornitore]];
                }
            }
        }
        $dettaglio = collect($attesa['fornitori'])->map(fn (array $f) => $f['nome'] . ' ' . $f['prima'] . ' → ' . $f['adesso'])->implode(', ');

        return ['tipo' => 'fatture_voce', 'titolo' => $attesa['voce'] . ': le fatture ' . ($prima === null ? '' : AperturaDellEsercizio::detto($prima, 'del') . ' e ')
            . AperturaDellEsercizio::detto($esercizio, 'del'), 'sotto' => $dettaglio, 'anni' => $elenco, 'fatture' => $fatture,
            'href' => $attesa['href'] ?? route('admin.gestionale.fatture.index', ['condominio' => $condominio->id], false)];
    }

    private static function esercizioPrima(Esercizio $esercizio): ?Esercizio
    {
        return Esercizio::where('condominio_id', $esercizio->condominio_id)->where('data_inizio', '<', $esercizio->data_inizio->format('Y-m-d'))->orderByDesc('data_inizio')->first();
    }

    // --- Una fattura -----------------------------------------------------------------------------------------------------------------------

    private const STATI_DEL_PAGAMENTO = ['aperta' => 'Da pagare', 'parziale' => 'Pagata in parte', 'pagata' => 'Pagata', 'stornata' => 'Stornata'];

    private const STATI_DELL_APPROVAZIONE = ['da_approvare' => 'Da approvare', 'approvata' => 'Approvata', 'contestata' => 'Contestata', 'sforo_motivato' => 'Sforo motivato'];

    /**
     * Una fattura del condominio: dell'esercizio, di quello prima o dopo, o fra quelle da pagare alla fine dell'anno (`$letti`, che si legge solo se serve).
     *
     * @param  list<int>  $esercizi
     * @return array<string,mixed>|null
     */
    private static function fattura(Condominio $condominio, array $esercizi, int $id, \Closure $letti): ?array
    {
        $f = DB::table('fatture_passive as f')->leftJoin('fornitori as fo', 'fo.id', '=', 'f.fornitore_id')->leftJoin('esercizi as e', 'e.id', '=', 'f.esercizio_id')
            ->where('f.id', $id)->where('f.condominio_id', $condominio->id)->first(['f.*', 'fo.ragione_sociale as fornitore', 'e.nome as esercizio']);
        if ($f === null) {
            return null;
        }
        if (! in_array((int) $f->esercizio_id, $esercizi, true)) {
            $daPagare = array_column((array) ($letti()['pagina']['debiti']['fatture'] ?? []), 'id');
            if (! in_array($id, array_map('intval', $daPagare), true)) {
                return null;
            }
        }
        $giorno = fn (?string $d) => $d === null ? '—' : \Carbon\CarbonImmutable::parse(substr($d, 0, 10))->format('d/m/Y');
        $nota = $f->tipo_documento === 'nota_credito';
        $righe = [
            ['etichetta' => 'Fornitore', 'valore' => (string) ($f->fornitore ?? '—')],
            ['etichetta' => $nota ? 'Nota di credito' : 'Fattura', 'valore' => (string) $f->numero_documento],
            ['etichetta' => 'Data del documento', 'valore' => $giorno($f->data_documento)],
            ['etichetta' => 'Scadenza', 'valore' => $giorno($f->data_scadenza)],
            ['etichetta' => 'Totale', 'valore' => MoneyHelper::format((int) $f->totale_documento)],
        ];
        if ((int) $f->importo_ritenuta !== 0) {
            $righe[] = ['etichetta' => 'Ritenuta', 'valore' => MoneyHelper::format((int) $f->importo_ritenuta)];
        }
        $righe[] = ['etichetta' => 'Netto da pagare', 'valore' => MoneyHelper::format((int) $f->netto_a_pagare)];
        $righe[] = ['etichetta' => 'Pagamento', 'valore' => self::STATI_DEL_PAGAMENTO[(string) $f->stato_pagamento] ?? (string) $f->stato_pagamento];
        $righe[] = ['etichetta' => 'Approvazione', 'valore' => self::STATI_DELL_APPROVAZIONE[(string) $f->stato_approvazione] ?? (string) $f->stato_approvazione];
        $righe[] = ['etichetta' => 'Registrata nell\'esercizio', 'valore' => (string) ($f->esercizio ?? '—')];
        if (! empty($f->numero_protocollo)) {
            $righe[] = ['etichetta' => 'Protocollo', 'valore' => (string) $f->numero_protocollo];
        }

        return ['tipo' => 'fattura', 'titolo' => ($nota ? 'Nota di credito ' : 'Fattura ') . $f->numero_documento, 'sotto' => (string) ($f->fornitore ?? '') . ' · ' . $giorno($f->data_documento),
            'righe' => $righe, 'href' => route('admin.gestionale.fatture.show', ['condominio' => $condominio->id, 'fattura' => $id], false)];
    }

    // --- Una registrazione -----------------------------------------------------------------------------------------------------------------

    /**
     * Una registrazione del giornale dell'esercizio: scritta in lui, o con la data nel suo periodo. Quella tolta si legge lo stesso (il confronto la elenca) e
     * non ha il collegamento alla pagina.
     *
     * @return array<string,mixed>|null
     */
    private static function scrittura(Condominio $condominio, Esercizio $esercizio, int $id): ?array
    {
        $s = self::registrazioneDellEsercizio($condominio, $esercizio, $id);
        if ($s === null) {
            return null;
        }
        $righe = self::righeInDareEAvere($id);
        $tolta = $s->deleted_at !== null;

        return ['tipo' => 'scrittura', 'titolo' => 'Registrazione ' . ($s->numero_protocollo ?: 'senza numero'),
            'sotto' => \Carbon\CarbonImmutable::parse(substr((string) $s->data_competenza, 0, 10))->format('d/m/Y') . ' · ' . $s->causale . ($tolta ? ' · tolta' : ''),
            'righe' => $righe, 'href' => $tolta ? null : route('admin.gestionale.scritture.show', ['condominio' => $condominio->id, 'scrittura' => $id], false)];
    }

    /** La registrazione, se è dell'esercizio: scritta in lui, o con la data nel suo periodo. Si legge anche tolta. */
    private static function registrazioneDellEsercizio(Condominio $condominio, Esercizio $esercizio, int $id): ?object
    {
        $dal = substr((string) $esercizio->data_inizio, 0, 10);
        $dopo = \Carbon\CarbonImmutable::parse(substr((string) $esercizio->data_fine, 0, 10), 'UTC')->addDay()->format('Y-m-d');

        return DB::table('scritture_contabili')->where('id', $id)->where('condominio_id', $condominio->id)
            ->where(fn ($q) => $q->where('esercizio_id', $esercizio->id)->orWhere(fn ($w) => $w->where('data_competenza', '>=', $dal)->where('data_competenza', '<', $dopo)))->first();
    }

    /** @return list<array{conto:string, dare:int, avere:int}> */
    private static function righeInDareEAvere(int $id): array
    {
        return DB::table('righe_scritture as r')->leftJoin('conti_contabili as c', 'c.id', '=', 'r.conto_contabile_id')->where('r.scrittura_id', $id)->orderBy('r.id')
            ->get(['r.tipo_riga', 'r.importo', 'c.codice', 'c.nome'])
            ->map(fn ($r) => ['conto' => trim(($r->codice ? $r->codice . ' ' : '') . ($r->nome ?? 'Conto')), 'dare' => $r->tipo_riga === 'dare' ? (int) $r->importo : 0,
                'avere' => $r->tipo_riga === 'avere' ? (int) $r->importo : 0])->all();
    }

    // --- Una registrazione dopo l'approvazione ----------------------------------------------------------------------------------------------

    /**
     * Una registrazione nuova, cambiata o tolta dopo l'assemblea che ha approvato il rendiconto (`dopo:{cosa}:{id}`, una riga del passo «La delibera»). Non chiede
     * di registrare niente: dice che cosa è successo e da dove si corregge, perché la pagina della registrazione è di sola lettura.
     *
     * - **Di una fattura:** il cassetto della fattura, con la voce (e se è oltre il preventivo), la registrazione in dare e avere e «Apri la fattura».
     * - **Di un pagamento:** la registrazione, con «Apri il pagamento».
     * - **Le altre:** la registrazione, con «Apri la registrazione».
     *
     * In tutte, in testa, quando è successo rispetto all'assemblea; poi «Che cosa puoi fare», con le due strade. Una fattura già pagata si corregge con lo storno,
     * prima del pagamento: lo dice la nota.
     *
     * @return array<string,mixed>|null
     */
    private static function dopo(Condominio $condominio, Esercizio $esercizio, string $richiesta, array $contesto): ?array
    {
        [$cosa, $numero] = array_pad(explode(':', $richiesta, 2), 2, '');
        if (! in_array($cosa, ['nuova', 'cambiata', 'tolta'], true) || ! ctype_digit($numero)) {
            return null;
        }
        $id = (int) $numero;
        $s = self::registrazioneDellEsercizio($condominio, $esercizio, $id);
        if ($s === null) {
            return null;
        }
        $giorno = fn (?string $d) => $d === null ? null : \Carbon\CarbonImmutable::parse(substr($d, 0, 10))->format('d/m/Y');
        $ora = match ($cosa) { 'nuova' => $s->created_at, 'tolta' => $s->deleted_at ?? $s->updated_at, default => $s->updated_at };
        $quando = $ora === null ? null : DateHelper::istanteUtente(\Carbon\CarbonImmutable::parse((string) $ora, 'UTC'), 'd/m/Y');
        $delibera = isset($contesto['delibera']) ? $giorno(($contesto['delibera'])()) : null;
        $dopoLAssemblea = $delibera === null ? '' : ', dopo l\'assemblea del ' . $delibera;

        $fattura = DB::table('fattura_scrittura as fs')->join('fatture_passive as f', 'f.id', '=', 'fs.fattura_passiva_id')
            ->leftJoin('fornitori as fo', 'fo.id', '=', 'f.fornitore_id')->leftJoin('esercizi as e', 'e.id', '=', 'f.esercizio_id')
            ->where('fs.scrittura_contabile_id', $id)->where('f.condominio_id', $condominio->id)->orderByRaw("fs.tipo = 'competenza' desc")->orderBy('fs.id')
            ->first(['f.*', 'fo.ragione_sociale as fornitore', 'e.nome as esercizio']);
        $pagamento = $fattura === null ? DB::table('pagamenti_fornitori')->where('scrittura_contabile_id', $id)->where('condominio_id', $condominio->id)->first(['id', 'stato']) : null;
        $documento = $fattura !== null ? 'fattura' : ($pagamento !== null ? 'pagamento' : 'registrazione');
        $nome = ['fattura' => ['la', 'fattura'], 'pagamento' => ['il', 'pagamento'], 'registrazione' => ['la', 'registrazione']][$documento];
        // La pagina di una registrazione è di sola lettura: quella che non nasce da un documento si corregge da dove è nata.
        $dalla = ['fattura' => 'dalla fattura', 'pagamento' => 'dal pagamento, con lo storno', 'registrazione' => 'da dove l\'hai registrata'][$documento];

        $avviso = match ($cosa) {
            'nuova' => ['titolo' => 'Registrata dopo l\'approvazione', 'testo' => ($quando === null ? 'L\'hai registrata' : 'L\'hai registrata il ' . $quando) . $dopoLAssemblea
                . ': nel rendiconto approvato non c\'è.'],
            'cambiata' => ['titolo' => 'Cambiata dopo l\'approvazione', 'testo' => ($quando === null ? 'L\'hai cambiata' : 'L\'hai cambiata il ' . $quando) . $dopoLAssemblea
                . ': nel rendiconto approvato c\'è com\'era prima.'],
            default => ['titolo' => 'Tolta dopo l\'approvazione', 'testo' => ($quando === null ? 'L\'hai tolta' : 'L\'hai tolta il ' . $quando) . $dopoLAssemblea
                . ': nel rendiconto approvato c\'è ancora.'],
        };
        $riporti = 'Alla conferma la differenza va sui «Riporti da esercizi precedenti».';
        $cheFare = match ($cosa) {
            'nuova' => [
                ['titolo' => 'È ' . AperturaDellEsercizio::detto($esercizio, 'del') . ' e va bene così', 'testo' => 'non fai niente. ' . $riporti],
                ['titolo' => 'È di un altro anno, o è sbagliata', 'testo' => 'la correggi ' . $dalla . ': con la data giusta passa all\'anno giusto, e qui sparisce.'],
            ],
            'cambiata' => [
                ['titolo' => 'La modifica va bene', 'testo' => 'non fai niente. ' . $riporti],
                ['titolo' => 'La modifica è sbagliata', 'testo' => 'la correggi ' . $dalla . '.'],
            ],
            default => [
                ['titolo' => 'Andava tolta', 'testo' => 'non fai niente. ' . $riporti],
                ['titolo' => 'È stata tolta per errore', 'testo' => 'la registri di nuovo.'],
            ],
        };
        $pagata = $fattura !== null && in_array((string) $fattura->stato_pagamento, ['pagata', 'parziale'], true) && $cosa !== 'tolta';
        $nota = $pagata ? ($fattura->stato_pagamento === 'pagata' ? 'È già pagata' : 'Ha già un pagamento')
            . ': si corregge con lo storno, prima del pagamento (da «Pagamenti fornitori») e poi della fattura.' : null;
        $extra = ['avviso' => $avviso, 'che_fare' => $cheFare, 'nota' => $nota];

        if ($fattura === null) {
            $tolta = $s->deleted_at !== null;
            $href = $tolta ? null : ($pagamento !== null
                ? route('admin.gestionale.pagamenti-fornitori.show', ['condominio' => $condominio->id, 'pagamento' => $pagamento->id], false)
                : route('admin.gestionale.scritture.show', ['condominio' => $condominio->id, 'scrittura' => $id], false));

            return ['tipo' => 'scrittura', 'titolo' => 'Registrazione ' . ($s->numero_protocollo ?: 'senza numero'),
                'sotto' => $giorno((string) $s->data_competenza) . ' · ' . $s->causale . ($tolta ? ' · tolta' : ''), 'righe' => self::righeInDareEAvere($id),
                'href' => $href, 'apri' => 'Apri ' . $nome[0] . ' ' . $nome[1]] + $extra;
        }

        // La voce della fattura, dalle sue righe; «Oltre il preventivo» se è fra le voci che hanno superato il preventivo.
        $voci = DB::table('righe_fattura as r')->join('conti as c', 'c.id', '=', DB::raw('coalesce(r.conto_id, r.conto_addebito_id)'))
            ->where('r.fattura_passiva_id', $fattura->id)->orderBy('r.id')->get(['c.id', 'c.nome'])->unique('id');
        $oltre = isset($contesto['sforo']) ? array_map('intval', array_filter(array_column(($contesto['sforo'])(), 'voce_id'))) : [];
        $notaDiCredito = $fattura->tipo_documento === 'nota_credito';
        $righe = [
            ['etichetta' => 'Fornitore', 'valore' => (string) ($fattura->fornitore ?? '—')],
            ['etichetta' => $notaDiCredito ? 'Nota di credito' : 'Fattura', 'valore' => $fattura->numero_documento . ' del ' . $giorno((string) $fattura->data_documento)],
        ];
        if ($voci->isNotEmpty()) {
            $righe[] = ['etichetta' => $voci->count() === 1 ? 'Voce' : 'Voci', 'valore' => $voci->pluck('nome')->implode(', '),
                'badge' => $voci->contains(fn ($v) => in_array((int) $v->id, $oltre, true)) ? 'Oltre il preventivo' : null];
        }
        $righe[] = ['etichetta' => 'Totale', 'valore' => MoneyHelper::format((int) $fattura->totale_documento)];
        $righe[] = ['etichetta' => 'Pagamento', 'valore' => self::STATI_DEL_PAGAMENTO[(string) $fattura->stato_pagamento] ?? (string) $fattura->stato_pagamento];
        $righe[] = ['etichetta' => 'Esercizio', 'valore' => (string) ($fattura->esercizio ?? '—') . (! empty($fattura->numero_protocollo) ? ' · protocollo ' . $fattura->numero_protocollo : '')];

        return ['tipo' => 'fattura', 'titolo' => ($notaDiCredito ? 'Nota di credito ' : 'Fattura ') . $fattura->numero_documento,
            'sotto' => (string) ($fattura->fornitore ?? '') . ' · ' . $giorno((string) $fattura->data_documento) . ' · ' . MoneyHelper::format((int) $fattura->totale_documento),
            'righe' => $righe, 'registrazione' => self::righeInDareEAvere($id),
            'href' => route('admin.gestionale.fatture.show', ['condominio' => $condominio->id, 'fattura' => $fattura->id], false)] + $extra;
    }

    // --- L'estratto di una persona ----------------------------------------------------------------------------------------------------------

    /**
     * Le rate dell'esercizio di una persona con rate emesse e non pagate: chiesto, pagato e resto per rata, e se la rata è già portata nel nuovo esercizio. Una
     * persona che non ha rate non pagate nel passo (o di un altro condominio) dà `null`.
     *
     * @param  list<int>  $conRate
     * @return array<string,mixed>|null
     */
    private static function estratto(Condominio $condominio, Esercizio $esercizio, int $anagrafica, array $conRate): ?array
    {
        if (! in_array($anagrafica, $conRate, true)) {
            return null;
        }
        $nome = \App\Models\Anagrafica::whereKey($anagrafica)->value('nome');
        if ($nome === null) {
            return null;
        }
        $competenza = app(CompetenzaDelPiano::class);
        $piani = [];
        foreach (\App\Models\Gestionale\PianoRate::query()->where('condominio_id', $condominio->id)->orderBy('id')->get() as $piano) {
            if ((int) ($competenza->esercizioDelPiano($piano)?->id ?? 0) === (int) $esercizio->id) {
                $piani[(int) $piano->id] = ['nome' => (string) $piano->nome, 'gestione' => (string) (DB::table('gestioni')->where('id', $piano->gestione_id)->value('nome') ?? '')];
            }
        }
        if ($piani === []) {
            return null;
        }
        $quote = DB::table('rate_quote as q')->join('rate as r', 'r.id', '=', 'q.rata_id')->whereIn('r.piano_rate_id', array_keys($piani))->where('q.anagrafica_id', $anagrafica)
            ->whereNotNull('q.scrittura_contabile_id')->where('q.stato', '!=', 'annullata')->orderBy('r.data_scadenza')->orderBy('r.numero_rata')->orderBy('q.id')
            ->get(['q.rata_id', 'q.immobile_id', 'q.importo', 'q.importo_pagato', 'q.chiusura_id', 'r.piano_rate_id', 'r.numero_rata', 'r.data_scadenza']);
        $rate = [];
        foreach ($quote as $q) {
            $r = &$rate[(int) $q->rata_id];
            $r ??= ['gestione' => $piani[(int) $q->piano_rate_id]['gestione'], 'piano' => $piani[(int) $q->piano_rate_id]['nome'], 'numero' => (int) $q->numero_rata,
                'scadenza' => $q->data_scadenza === null ? null : substr((string) $q->data_scadenza, 0, 10), 'chiesto' => 0, 'pagato' => 0, 'resta' => 0, 'portata' => false];
            $r['chiesto'] += (int) $q->importo;
            $r['pagato'] += (int) $q->importo_pagato;
            $r['resta'] += (int) $q->importo - (int) $q->importo_pagato;
            $r['portata'] = $r['portata'] || $q->chiusura_id !== null;
            unset($r);
        }
        $rate = array_values($rate);
        $totali = ['chiesto' => (int) array_sum(array_column($rate, 'chiesto')), 'pagato' => (int) array_sum(array_column($rate, 'pagato')), 'resta' => (int) array_sum(array_column($rate, 'resta'))];

        // Il titolo è la persona con la sua unità (come nella riga di «Chi sono»), il sottotitolo dice di quale estratto si tratta e su quale gestione.
        $unita = array_values(array_filter(array_unique(array_map(fn ($iid) => (string) (\App\Models\Immobile::find((int) $iid)?->etichetta ?? ''), array_filter($quote->pluck('immobile_id')->unique()->all())))));
        $gestioni = array_values(array_unique(array_column($rate, 'gestione')));

        return ['tipo' => 'estratto', 'titolo' => (string) $nome . ($unita === [] ? '' : ', ' . implode(', ', $unita)),
            'sotto' => 'Estratto conto ' . AperturaDellEsercizio::detto($esercizio, 'del') . ($gestioni === [] ? '' : ', ' . implode(', ', $gestioni)), 'rate' => $rate, 'totali' => $totali,
            'href' => route('admin.gestionale.anagrafiche.estratto-conto', ['condominio' => $condominio->id, 'anagrafica' => $anagrafica], false)];
    }
}
