<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Gestionale;

use App\Enums\TipoMovimentoContabile;
use App\Helpers\DateHelper;
use App\Models\Esercizio;
use App\Models\Gestionale\ContoContabile;
use App\Models\Gestionale\RigaScrittura;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Il registro di contabilità ex art. 1130, comma 1, n. 7 c.c. — entrate e uscite reali,
 * in ordine cronologico, con saldo progressivo. Vedi docs/registri_contabili.md §6, D10, D15.
 *
 * PERIMETRO (§6 punto 2, D15). Una riga entra nel registro solo se appoggiata a una cassa di
 * liquidità reale (`banca`, `contanti`): `fondo` e `virtuale` sono partizioni contabili
 * dell'unico conto corrente reale, non denaro che si muove davvero. Di conseguenza è esclusa
 * anche la riga reale gemella di un accantonamento verso una di quelle due: un banca→fondo
 * scrive comunque una riga vera sul conto banca, ma quella riga non è né un'entrata né
 * un'uscita — è la banca che parla con sé stessa. Si esclude guardando le righe SORELLE
 * della stessa scrittura, non il tipo_movimento: la regola vale per ogni scrittura che lo fa,
 * presente o futura, senza un elenco di enum da tenere aggiornato.
 *
 * ⚠️ **L'assunzione su cui questo poggia**: nessuna scrittura mescola, sulla stessa
 * `scrittura_id`, una riga di cassa reale che rappresenta un movimento indipendente dal fondo
 * insieme a una riga sul fondo. Vera oggi (i giroconti sono sempre due righe, cassa↔cassa,
 * senza terze righe estranee) — verificata dalla Fase 1-bis su tutti gli scrittori di
 * fondo/virtuale esistenti. **Se una futura scrittura la violasse** (es. un incasso e un
 * accantonamento uniti nella stessa registrazione), la riga di cassa reale ne uscirebbe
 * esclusa per errore. Da ricontrollare quando nasce una scrittura così.
 *
 * IL RIPORTO. Il saldo progressivo parte dalla cassa all'inizio dell'esercizio ({@see RiportoDiCassa}, la forma per cassa reale): la colonna
 * `saldo_iniziale` più le righe di cassa degli esercizi che cominciano prima, oppure l'apertura di questo esercizio su quella cassa. L'apertura è la riga
 * del riporto, non un movimento: non ha un numero e non entra in «Totale entrate». La stessa regola dà la disponibilità iniziale del prospetto per cassa.
 *
 * ESCLUSIONE ELIMINATE, NON ANNULLATE. Una scrittura con `stato = 'annullata'` è l'originale
 * di uno storno (`StornoIncassoRateAction`): resta nel registro, intatta, mentre una seconda
 * scrittura "rettifica" ne inverte dare e avere. Le due si annullano da sole nella somma. Il
 * filtro è sul soft-delete (`deleted_at`), stesso perimetro di `SaldoCassaService`.
 *
 * CONTROPARTE — il dato non vive in un posto solo (§6): la riga di cassa di un incasso o di
 * un pagamento fornitore non porta MAI `anagrafica_id` (lo portano le righe di debito/credito
 * "sorelle", sulla stessa scrittura); un pagamento fornitore lo sa solo `pagamenti_fornitori`;
 * un versamento F24 non ha altra controparte che l'erario; un giroconto ha come controparte
 * l'altra cassa della stessa scrittura. Risolta con quattro fonti in ordine di priorità,
 * mai con un JOIN diretto sulle tabelle 1:N (moltiplicherebbe la riga di cassa).
 *
 * ⚠️ **Un conto contabile NON è una controparte, e la cella vuota è più onesta.** La norma chiede
 * «il destinatario del pagamento o il soggetto che lo ha corrisposto»: un soggetto, non una voce
 * di piano dei conti. Una versione precedente, quando non trovava né fornitore né erario né
 * anagrafica, ripiegava sul nome del conto della riga sorella — e in stampa uscivano controparti
 * come «Attivo», «Costi per Servizi», «Fondo Passate Gestioni», che a un condòmino non dicono
 * niente e a un CTU dicono una cosa falsa. Visto solo generando la stampa con 5.000 movimenti
 * veri. Oggi l'ultima fonte guarda **solo le casse**, perché in un giroconto l'altra cassa è
 * davvero la controparte del movimento; per tutto il resto la colonna resta vuota, ed è corretto
 * così: un saldo di apertura non ha un destinatario.
 */
class RegistroContabilitaService
{
    /** Tipi di cassa che rappresentano liquidità reale — D15. */
    private const CASSE_REALI = ['banca', 'contanti'];


    /**
     * Il registro di contabilità dell'esercizio: righe cronologiche, numerate, con saldo
     * progressivo.
     *
     * ⚠️ **Numero e saldo si calcolano sull'esercizio INTERO, il filtro si applica dopo.** È la
     * differenza fra un registro e un elenco filtrabile, e non è una raffinatezza: il registro
     * serve perché dia, come scrive la dottrina, «un continuo e diretto controllo, in tempo reale, della
     * situazione contabile e delle somme a disposizione del condominio». Se filtrando
     * giugno il saldo ripartisse da zero, la colonna direbbe una cifra che non è mai stata sul
     * conto — e il numero progressivo, che D5 vuole calcolato in lettura per identificare
     * l'operazione, cambierebbe a ogni filtro, cioè non identificherebbe più niente.
     *
     * Costo accettato: si legge tutto l'esercizio anche quando se ne mostra un mese. Il volume è
     * quello dei soli movimenti di cassa reale di un anno — l'ordine delle centinaia, non delle
     * migliaia — e il filtro in PHP su un array già in memoria non è la parte cara.
     *
     * @param  array{data_da?:string,data_a?:string,search?:string}  $filtri
     * @return array<int, array<string, mixed>>
     */
    public function registro(Esercizio $esercizio, array $filtri = []): array
    {
        return $this->applicaFiltri($this->calcola($esercizio), $filtri);
    }

    /** Le righe del registro dell'esercizio senza filtri, contate senza leggerle: le stesse del registro (le righe di cassa reale, senza le aperture e gli accantonamenti). */
    public function numeroRighe(Esercizio $esercizio): int
    {
        return $this->queryBase($esercizio)->count();
    }

    /**
     * Il registro filtrato E il riepilogo che gli si mette accanto — saldo finale e saldo per
     * cassa — calcolati come vanno calcolati: sull'esercizio intero, a una data di riferimento.
     *
     * ⚠️ **Tre difetti della revisione della beta.24 avevano la stessa radice: il riepilogo era
     * calcolato sulle righe FILTRATE.** (1) Una cassa ferma nel periodo spariva dal dettaglio, e
     * il conto scoperto con lei; (2) ogni cassa portava il saldo del suo ultimo movimento
     * *mostrato*, non quello alla data dichiarata in testa, e le due cifre non tornavano;
     * (3) con zero righe il saldo diventava lo zero del `??`, stampato come «Saldo di cassa
     * € 0,00» su un conto che era a −370,56.
     *
     * La regola che li chiude: si fissa una **data di riferimento** — quella dell'ultima riga
     * mostrata, oppure `data_a` se il filtro non lascia righe, oppure l'ultima dell'esercizio —
     * e ogni saldo è il progressivo dell'esercizio intero **a quella data, inclusa**. Il totale è
     * la somma dei saldi per cassa per costruzione, perché tagliano tutti nello stesso punto.
     * Movimenti, entrate e uscite per cassa restano invece contati sulle righe mostrate: sono
     * dichiarati parziali, e lo sono.
     *
     * @param  array{data_da?:string,data_a?:string,search?:string}  $filtri
     * @return array{
     *   righe: array<int, array<string, mixed>>,
     *   data_riferimento: ?string,
     *   saldo_finale: int,
     *   saldi_per_cassa: array<int, array{cassa:string, saldo:int, movimenti:int, entrate:int, uscite:int}>
     * }
     */
    public function registroConRiepilogo(Esercizio $esercizio, array $filtri = []): array
    {
        $riporto = app(RiportoDiCassa::class)->perCassaReale($esercizio);
        $tuttiLeParti = $riporto['parti'] ?? [];
        unset($riporto['parti']);
        $tutte = $this->calcola($esercizio, $riporto);
        $righe = $this->applicaFiltri($tutte, $filtri);

        $dataRiferimento = $righe !== []
            ? $righe[array_key_last($righe)]['data']
            : ($this->dataFiltro($filtri['data_a'] ?? null)
                ?? ($tutte !== [] ? $tutte[array_key_last($tutte)]['data'] : null));

        // Il saldo a quella data, per cassa e in totale, sull'esercizio intero: l'ultima riga
        // di ogni cassa con data ≤ riferimento porta il progressivo giusto. Le righe sono già
        // in ordine cronologico, quindi basta sovrascrivere.
        // Prima di ogni movimento c'è il riporto: una cassa che non si è mossa nell'anno ha il suo saldo, ed è il riporto.
        $saldoFinale = $riporto['totale'];
        $saldi = [];
        foreach ($riporto['per_cassa'] as $r) {
            $saldi[$r['cassa']] = ['cassa' => $r['cassa'], 'saldo' => $r['riporto'], 'movimenti' => 0, 'entrate' => 0, 'uscite' => 0, 'riporto' => $r['riporto']];
        }
        foreach ($tutte as $riga) {
            if ($dataRiferimento !== null && $riga['data'] > $dataRiferimento) {
                break;
            }
            $saldoFinale = $riga['saldo_progressivo'];
            $saldi[$riga['cassa']] = [
                'cassa' => $riga['cassa'],
                'saldo' => $riga['saldo_cassa_progressivo'],
                'movimenti' => 0,
                'entrate' => 0,
                'uscite' => 0,
                'riporto' => $saldi[$riga['cassa']]['riporto'] ?? 0,
            ];
        }

        // Il parziale, invece, è delle righe mostrate — come i due totali in testa alla pagina.
        foreach ($righe as $riga) {
            $c = $riga['cassa'];
            if (! isset($saldi[$c])) {
                // Non può succedere — una riga mostrata è ≤ riferimento per costruzione — ma
                // una cassa senza saldo sarebbe un numero inventato, meglio un errore visibile.
                throw new \LogicException("Cassa «{$c}» mostrata ma senza saldo alla data di riferimento.");
            }
            $saldi[$c]['movimenti']++;
            $saldi[$c]['entrate'] += $riga['entrata'];
            $saldi[$c]['uscite'] += $riga['uscita'];
        }

        // Con il filtro di una cassa le card sono di quella cassa: il suo riporto, il suo saldo alla data, il suo saldo a fine mese. Le stesse cifre del
        // dettaglio delle casse, prese da qui.
        $cassa = isset($filtri['cassa']) ? (int) $filtri['cassa'] : null;
        if ($cassa !== null) {
            $suo = collect($riporto['per_cassa'])->firstWhere('cassa_id', $cassa);
            $riporto = ['totale' => (int) ($suo['riporto'] ?? 0), 'per_cassa' => $suo === null ? [] : [$suo]];
            $saldoFinale = $riporto['totale'];
            foreach ($tutte as $riga) {
                if ($dataRiferimento !== null && $riga['data'] > $dataRiferimento) {
                    break;
                }
                if ($riga['cassa_id'] === $cassa) {
                    $saldoFinale = $riga['saldo_cassa_progressivo'];
                }
            }
            $nome = (string) ($suo['cassa'] ?? DB::table('casse')->where('id', $cassa)->value('nome'));
            $saldi = [$nome => ['cassa' => $nome, 'saldo' => $saldoFinale, 'movimenti' => count($righe), 'entrate' => (int) array_sum(array_column($righe, 'entrata')),
                'uscite' => (int) array_sum(array_column($righe, 'uscita')), 'riporto' => $riporto['totale']]];
        }

        // Il denaro dei fondi nato nell'esercizio senza passare da questa cassa (un fondo accantonato da una banca poi chiusa, il denaro registrato
        // direttamente in un fondo): non è una riga del registro, ma è nel saldo, come nella scheda «Cassa». Quello del primo giorno è già nel riporto.
        $nomi = DB::table('casse')->where('condominio_id', $esercizio->condominio_id)->pluck('nome', 'id');
        $nelSaldo = [];
        foreach ($tuttiLeParti as $id => $parti) {
            foreach ($parti as $parte) {
                if ($parte['quando'] === 'esercizio' && ($cassa === null || $cassa === (int) $id) && ($dataRiferimento === null || $parte['data'] <= $dataRiferimento)) {
                    $nelSaldo[] = $parte + ['cassa_id' => (int) $id];
                    $saldoFinale += $parte['importo'];
                    $n = (string) $nomi[$id];
                    $saldi[$n] ??= ['cassa' => $n, 'saldo' => 0, 'movimenti' => 0, 'entrate' => 0, 'uscite' => 0, 'riporto' => 0];
                    $saldi[$n]['saldo'] += $parte['importo'];
                }
            }
        }
        $partiDelMese = [];
        foreach ($tuttiLeParti as $id => $parti) {
            foreach ($parti as $parte) {
                if ($parte['quando'] === 'esercizio' && ($cassa === null || $cassa === (int) $id)) {
                    $partiDelMese[] = $parte;
                }
            }
        }
        // Con il filtro di una cassa, come è composto il suo saldo: i suoi movimenti nel registro, e le parti dei fondi che non sono passate da lei.
        $composizione = null;
        if ($cassa !== null) {
            $parti = FondiNelConto::unite($tuttiLeParti[$cassa] ?? [], $dataRiferimento);
            $composizione = ['movimenti' => $saldoFinale - (int) array_sum(array_column($parti, 'importo')),
                'voce_movimenti' => 'I movimenti di «'.(string) $nomi[$cassa].'» nel registro', 'parti' => $parti, 'saldo' => $saldoFinale];
        }

        return [
            'composizione' => $composizione,
            'righe' => $righe,
            'data_riferimento' => $dataRiferimento,
            'saldo_finale' => $saldoFinale,
            'saldi_per_cassa' => array_values($saldi),
            // Nel primo esercizio il riporto è l'apertura, e la riga lo dice con il suo nome.
            'riporto' => $riporto + ['etichetta' => $riporto['per_cassa'] !== [] && collect($riporto['per_cassa'])->every('da_apertura')
                ? 'Saldo di apertura' : 'Riporto dall\'esercizio precedente'],
            'totali_per_tipo' => $this->totaliPerTipo($righe),
            'saldi_fine_mese' => $this->saldiFineMese($righe, $tutte, $riporto['totale'], $cassa, $partiDelMese),
        ];
    }

    /**
     * Il registro di una cassa reale contro la sua riga nella scheda «Cassa» del rendiconto, per tutto l'esercizio: le due cifre e che cosa le fa diverse.
     * Il registro mostra i movimenti stornati e i loro storni, che nella scheda si annullano; non mostra gli accantonamenti fra il conto e i suoi fondi,
     * che nella scheda stanno nelle righe «di cui»; la scheda mette nel conto i fondi che gli appartengono, il registro conta i movimenti di questa cassa.
     *
     * @param  array<string,mixed>  $riepilogo  il prospetto per cassa dell'esercizio ({@see RiepilogoFinanziarioService::perEsercizio()})
     * @param  list<int>  $stornate  le registrazioni delle coppie stornate dell'esercizio ({@see RiepilogoFinanziarioService::coppieStornate()})
     * @return array{cassa:string, scheda:?array<string,int>, registro:array<string,int>, storni:array{entrate:int, uscite:int}, interni:int, differenza:?int, frase:string}
     */
    public function confrontoConLaScheda(Esercizio $esercizio, int $cassa, array $riepilogo, array $stornate): array
    {
        $riporto = app(RiportoDiCassa::class)->perCassaReale($esercizio);
        $parti = $riporto['parti'][$cassa] ?? [];
        $righe = array_values(array_filter($this->calcola($esercizio, $riporto), fn ($r) => $r['cassa_id'] === $cassa));
        $inizio = (int) (collect($riporto['per_cassa'])->firstWhere('cassa_id', $cassa)['riporto'] ?? 0);
        $nelSaldo = (int) array_sum(array_column(array_filter($parti, fn ($p) => $p['quando'] === 'esercizio'), 'importo'));
        $registro = ['riporto' => $inizio, 'entrate' => (int) array_sum(array_column($righe, 'entrata')), 'uscite' => (int) array_sum(array_column($righe, 'uscita'))];
        $registro['saldo'] = ($righe === [] ? $inizio : (int) $righe[array_key_last($righe)]['saldo_cassa_progressivo']) + $nelSaldo;
        $inCoppia = array_flip($stornate);
        $storni = ['entrate' => 0, 'uscite' => 0];
        foreach ($righe as $r) {
            if (isset($inCoppia[$r['scrittura_id']])) {
                $storni['entrate'] += (int) ($r['entrata'] ?? 0);
                $storni['uscite'] += (int) ($r['uscita'] ?? 0);
            }
        }
        $conto = collect($riepilogo['conti'] ?? [])->first(fn ($c) => ! $c['senza_banca'] && $c['cassa_id'] === $cassa);
        $nome = (string) ($conto['cassa'] ?? DB::table('casse')->where('id', $cassa)->value('nome'));
        $eur = fn (int $c) => '€'."\u{a0}".number_format($c / 100, 2, ',', '.');
        if ($conto === null) {
            return ['cassa' => $nome, 'scheda' => null, 'registro' => $registro, 'storni' => $storni, 'interni' => 0, 'differenza' => null,
                'frase' => 'Nella scheda Cassa del rendiconto questa cassa non ha una riga.'];
        }
        $scheda = ['iniziale' => (int) $conto['iniziale'], 'entrate' => (int) $conto['entrate'], 'uscite' => (int) $conto['uscite'], 'finale' => (int) $conto['finale']];
        $differenza = $registro['saldo'] - $scheda['finale'];
        $frasi = [$differenza === 0
            ? 'Per tutto l\'esercizio, la scheda Cassa del rendiconto chiude «'.$nome.'» allo stesso saldo, '.$eur($scheda['finale']).'.'
            : 'Per tutto l\'esercizio, la scheda Cassa del rendiconto chiude «'.$nome.'» a '.$eur($scheda['finale']).', il registro a '.$eur($registro['saldo']).'.'];
        if ($storni['entrate'] !== 0 || $storni['uscite'] !== 0) {
            $frasi[] = 'Qui compaiono i movimenti stornati e i loro storni ('.$eur($storni['entrate']).' fra le entrate e '.$eur($storni['uscite'])
                .' fra le uscite), che nella scheda si annullano.';
        }
        if ((int) $conto['interni'] !== 0) {
            $frasi[] = 'Gli spostamenti fra il conto e i suoi fondi ('.$eur((int) $conto['interni']).') qui non compaiono, come nella riga del conto della scheda: '
                .'il denaro resta sullo stesso conto, e la scheda li mostra nelle righe «di cui».';
        }
        if (FondiNelConto::unite($parti) !== []) {
            $frasi[] = 'Il saldo conta anche il denaro dei fondi che non è passato da questa cassa: «Come è composta», accanto al saldo, lo dice voce per voce.';
        }
        if ($differenza !== 0) {
            // Le casse virtuali (i pagamenti online) sono nel conto per la scheda e fuori dal registro, che legge banca e contanti.
            $virtuali = collect($conto['di_cui'])->where('tipo', 'virtuale')->filter(fn ($d) => (int) $d['finale'] !== 0);
            $frasi[] = $virtuali->isNotEmpty() && (int) $virtuali->sum('finale') === -$differenza
                ? 'La differenza, '.$eur(abs($differenza)).', è il denaro '.($virtuali->count() === 1 ? 'della cassa «'.$virtuali->first()['cassa'].'»' : 'delle casse '
                    .$virtuali->map(fn ($d) => '«'.$d['cassa'].'»')->implode(', ')).': '.($virtuali->count() === 1 ? 'è una cassa virtuale (per esempio i pagamenti online), che ' : 'sono casse virtuali, che ')
                    .'la scheda conta nel conto corrente; il registro di contabilità legge solo i movimenti di banca e contanti, e quel denaro qui non c\'è.'
                : 'La differenza, '.$eur(abs($differenza)).', viene da registrazioni che il registro non legge come movimenti di questa cassa: una riga sul conto della '
                    .'banca senza la cassa, o una cassa virtuale. Il Libro Giornale le mostra.';
        }

        return ['cassa' => $nome, 'scheda' => $scheda, 'registro' => $registro, 'storni' => $storni, 'interni' => (int) $conto['interni'], 'differenza' => $differenza,
            'frase' => implode(' ', $frasi)];
    }

    /**
     * I versamenti dei condòmini dell'esercizio: le entrate delle righe di incasso delle rate, sul perimetro del registro (`queryBase`), sommate nel
     * database senza costruire le righe. È il numero del gruppo «Versamenti dei condòmini» dei totali per tipo dell'esercizio intero, per chi lo legge
     * fuori dal registro (il riepilogo per competenza).
     */
    public function versamentiDeiCondomini(Esercizio $esercizio): int
    {
        return (int) $this->queryBase($esercizio)
            ->whereIn('sc.tipo_movimento', self::GRUPPI_PER_TIPO['versamenti_condomini'][1])
            ->where('rs.tipo_riga', 'dare')
            ->sum('rs.importo');
    }

    /**
     * I gruppi dei totali per tipo, nell'ordine in cui il registro li dice: dal `tipo_movimento` che ogni riga ha già. «Altri movimenti» prende tutto il
     * resto, così la somma dei gruppi è sempre il totale del registro.
     */
    private const GRUPPI_PER_TIPO = [
        'versamenti_condomini' => ['Versamenti dei condòmini', ['incasso_rata']],
        'entrate_terzi' => ['Entrate da terzi', ['incasso_diverso', 'rimborso_assicurativo']],
        'pagamenti_fornitori' => ['Pagamenti ai fornitori', ['pagamento_fornitore']],
        'regolazioni' => ['Regolazioni immediate', ['regolazione_immediata']],
        'f24' => ['Versamenti F24', ['pagamento_f24']],
        'giroconti' => ['Giroconti fra le casse', ['giroconto']],
        'rimborsi' => ['Rimborsi ai condòmini', ['rimborso_condomino']],
        'spostamenti_acconto' => ['Spostamenti di acconto', ['spostamento_acconto']],
        'storni' => ['Storni', ['rettifica', 'storno_fattura', 'storno_pagamento_fornitore', 'storno_regolazione_immediata', 'storno_pagamento_f24', 'storno_giroconto', 'storno_incasso_diverso']],
    ];

    /**
     * I totali per tipo delle righe mostrate (come i due totali in testa: con un filtro sono un parziale). Per i pagamenti ai fornitori, la parte che paga
     * fatture di un altro esercizio (l'esercizio della fattura pagata): «di cui fatture di esercizi precedenti».
     *
     * @param  array<int, array<string, mixed>>  $righe
     * @return list<array{chiave:string, etichetta:string, movimenti:int, entrate:int, uscite:int, di_cui_esercizi_precedenti:int}>
     */
    private function totaliPerTipo(array $righe): array
    {
        $gruppo = [];
        foreach (self::GRUPPI_PER_TIPO as $chiave => [, $tipi]) {
            foreach ($tipi as $t) {
                $gruppo[$t] = $chiave;
            }
        }
        $esito = [];
        foreach ([...array_keys(self::GRUPPI_PER_TIPO), 'altri'] as $chiave) {
            $esito[$chiave] = ['chiave' => $chiave, 'etichetta' => self::GRUPPI_PER_TIPO[$chiave][0] ?? 'Altri movimenti', 'movimenti' => 0, 'entrate' => 0, 'uscite' => 0,
                'di_cui_esercizi_precedenti' => 0];
        }
        foreach ($righe as $r) {
            $chiave = $gruppo[(string) $r['tipo_movimento']] ?? 'altri';
            $esito[$chiave]['movimenti']++;
            $esito[$chiave]['entrate'] += (int) ($r['entrata'] ?? 0);
            $esito[$chiave]['uscite'] += (int) ($r['uscita'] ?? 0);
            $esito[$chiave]['di_cui_esercizi_precedenti'] += (int) ($r['pagato_esercizi_precedenti'] ?? 0);
        }

        return array_values(array_filter($esito, fn ($g) => $g['movimenti'] > 0));
    }

    /**
     * Il saldo a fine mese: una riga per ogni mese con movimenti mostrati, con le entrate e le uscite di quei movimenti e il saldo vero alla fine del mese
     * (il progressivo dell'esercizio intero all'ultimo movimento entro quel giorno, o il riporto se prima non ce ne sono).
     *
     * @param  array<int, array<string, mixed>>  $righe
     * @param  array<int, array<string, mixed>>  $tutte
     * @return list<array{mese:string, fine:string, movimenti:int, entrate:int, uscite:int, saldo:int}>
     */
    private function saldiFineMese(array $righe, array $tutte, int $riporto, ?int $cassa = null, array $partiEsercizio = []): array
    {
        $mesi = [];
        foreach ($righe as $r) {
            $mese = substr((string) $r['data'], 0, 7);
            $mesi[$mese] ??= ['mese' => $mese, 'fine' => Carbon::parse($mese.'-01')->endOfMonth()->format('Y-m-d'), 'movimenti' => 0, 'entrate' => 0, 'uscite' => 0, 'saldo' => $riporto];
            $mesi[$mese]['movimenti']++;
            $mesi[$mese]['entrate'] += (int) ($r['entrata'] ?? 0);
            $mesi[$mese]['uscite'] += (int) ($r['uscita'] ?? 0);
        }
        // Con il filtro di una cassa, il saldo di quella cassa.
        foreach ($mesi as &$m) {
            foreach ($tutte as $r) {
                if ($r['data'] > $m['fine']) {
                    break;
                }
                if ($cassa === null) {
                    $m['saldo'] = $r['saldo_progressivo'];
                } elseif ($r['cassa_id'] === $cassa) {
                    $m['saldo'] = $r['saldo_cassa_progressivo'];
                }
            }
            // Il denaro dei fondi nato nell'esercizio senza passare dalla cassa, fino alla fine del mese.
            foreach ($partiEsercizio as $p) {
                if ($p['data'] <= $m['fine']) {
                    $m['saldo'] += $p['importo'];
                }
            }
        }
        unset($m);

        return array_values($mesi);
    }

    /**
     * Il mastrino di un conto contabile — la seconda proiezione della stessa query (D10, D21).
     *
     * Stessa fonte del registro — le righe di scrittura di un conto, in ordine cronologico —
     * con due differenze che sono di natura, non di forma: la **restrizione** è un conto
     * contabile qualunque e non le casse reali; il **perimetro è per data**, non per
     * `esercizio_id`. Un estratto conto risponde a «cosa c'era sul conto a quella data»: è il
     * dettaglio della fotografia dello Stato patrimoniale (D16), e deve chiudere sul suo numero
     * sempre — anche quando una scrittura è datata fuori dal periodo del suo esercizio, che è il
     * caso che il controllo R2 segnala. Il registro di contabilità resta per `esercizio_id`
     * perché è un registro **numerato** dentro l'esercizio (D5, D15). Due nature, dichiarate.
     *
     * Il **riporto** è la somma di tutto ciò che precede il periodo, su tutti gli esercizi: è
     * da lì che il saldo progressivo parte (il riporto del registro è un'altra cosa: per esercizio, sulle sole casse reali). Il saldo è nel verso
     * naturale del conto — dare − avere per attivo e costo, avere − dare per passivo e ricavo —
     * cioè la stessa convenzione di `StatoPatrimonialeService::saldiPerConto()`: il numero in
     * fondo al mastrino è quello della riga da cui si è cliccato, senza conversioni.
     *
     * ⚠️ **Il saldo di apertura di una cassa non ancora registrato a giornale non è una riga e
     * non si somma.** La fotografia lo conta (`liquidita_non_contabilizzata`), il mastrino no:
     * la differenza si dichiara (`apertura_non_registrata`) invece di nasconderla in una riga
     * inventata. È lo stesso importo che il controllo di quadratura patrimoniale segnala.
     *
     * @param  array{data_da?:string,data_a?:string,search?:string}  $filtri
     * @return array<string, mixed>
     */
    public function mastrino(Esercizio $esercizio, ContoContabile $conto, array $filtri = []): array
    {
        ['dal' => $dal, 'al' => $al, 'stato' => $stato, 'riporto_al' => $riportoAl] = $this->periodo($esercizio);
        $dopoAl = Carbon::parse($al)->addDay()->format('Y-m-d');
        // Il riporto si ferma dove comincia il periodo — o dove finisce, se il periodo è vuoto
        // perché l'esercizio è nel futuro: così riporto + righe = fotografia ad `al`, sempre.
        $fineRiporto = min($dal, $dopoAl);

        // Coda 754 (8), decisione 696 (D5): il mastro «Entrate e proventi» è di tipo costo, in diminuzione dei costi (`VociDiEntrataNelMastro`), ma qui si
        // legge come un'entrata, avere meno dare: l'affitto dell'antenna, € 100,00 in avere, è € 100,00 e non «−€ 100,00 contro natura». Solo il mastrino
        // (e il libro mastro, che lo ripete): la situazione patrimoniale e il risultato di gestione lo contano ancora fra i costi con il meno.
        $entrate = $conto->ruolo === VociDiEntrataNelMastro::RUOLO;
        $naturaDare = in_array($conto->tipo->value, ['attivo', 'costo'], true) && ! $entrate;
        $verso = fn (int $dare, int $avere) => $naturaDare ? $dare - $avere : $avere - $dare;

        $base = fn () => DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', function ($join) {
                $join->on('rs.scrittura_id', '=', 'sc.id')
                    ->whereNull('sc.deleted_at');
            })
            ->where('rs.conto_contabile_id', $conto->id);

        // ⚠️ `< giorno` e mai `<= giorno`: su SQLite `data_competenza` è testo 'Y-m-d 00:00:00'
        // e il confronto con 'Y-m-d' esclude il giorno stesso — stessa trappola già pagata da
        // StatoPatrimonialeService. Con «minore del giorno dopo» le due basi rispondono uguale.
        $riporto = $base()
            ->where('sc.data_competenza', '<', $fineRiporto)
            ->selectRaw("COALESCE(SUM(CASE WHEN rs.tipo_riga = 'dare' THEN rs.importo ELSE 0 END), 0) as dare")
            ->selectRaw("COALESCE(SUM(CASE WHEN rs.tipo_riga = 'avere' THEN rs.importo ELSE 0 END), 0) as avere")
            ->first();
        $saldoRiporto = $verso((int) $riporto->dare, (int) $riporto->avere);

        // Postdatate: righe oltre `al`. Non ha senso solo per un esercizio chiuso — lì «dopo la
        // data di fine» è semplicemente l'esercizio successivo, non un'anomalia. Per uno futuro
        // sì: una riga fra oggi e la data di inizio non è né riporto né riga, e va contata.
        $postdatate = $stato !== 'chiuso'
            ? (int) $base()->where('sc.data_competenza', '>=', $dopoAl)->count()
            : 0;

        // D21.9: il caso speculare delle righe di altri esercizi — una riga di QUESTO esercizio
        // datata prima del suo inizio (una fattura pregressa) sta nel riporto. Contata, perché
        // «il riporto contiene gli esercizi precedenti» sarebbe falso in silenzio.
        $riportoProprie = (int) $base()
            ->where('sc.esercizio_id', $esercizio->id)
            ->where('sc.data_competenza', '<', $fineRiporto)
            ->count();

        $righe = $base()
            ->leftJoin('casse as ca', 'ca.id', '=', 'rs.cassa_id')
            ->leftJoin('esercizi as es', 'es.id', '=', 'sc.esercizio_id')
            ->where('sc.data_competenza', '>=', $dal)
            ->where('sc.data_competenza', '<', $dopoAl)
            ->orderBy('sc.data_competenza')
            ->orderBy('sc.id')
            ->orderBy('rs.id')
            ->select([
                'rs.id as riga_id',
                'sc.id as scrittura_id',
                'sc.esercizio_id',
                'es.nome as esercizio_nome',
                'sc.data_competenza',
                'sc.data_registrazione',
                'sc.numero_protocollo',
                'sc.causale',
                'sc.note',
                'sc.stato',
                DB::raw($this->stornataSql().' as stornata'),
                'sc.tipo_movimento',
                'ca.nome as cassa_nome',
                'rs.tipo_riga',
                'rs.importo',
                DB::raw($this->controparteSql().' as controparte'),
                DB::raw($this->versatoDaSql('anv.nome').' as versato_da'),
                DB::raw($this->versatoDaSql('anv.id').' as versato_da_id'),
                'rs.anagrafica_id as riga_anagrafica_id',
                'sc.scrittura_padre_id',
            ])
            ->get();
        $this->chiHaPagatoAgliEredi($righe);

        $saldo = $saldoRiporto;
        $numero = 0;
        $altriEsercizi = 0;

        $tutte = $righe->map(function ($r) use (&$saldo, &$numero, &$altriEsercizi, $esercizio, $verso) {
            $dare = $r->tipo_riga === 'dare' ? (int) $r->importo : null;
            $avere = $r->tipo_riga === 'avere' ? (int) $r->importo : null;
            $saldo += $verso($dare ?? 0, $avere ?? 0);
            $numero++;

            $altroEsercizio = (int) $r->esercizio_id !== (int) $esercizio->id;
            if ($altroEsercizio) {
                $altriEsercizi++;
            }

            return [
                'id' => (int) $r->riga_id,
                'scrittura_id' => (int) $r->scrittura_id,
                'numero' => $numero,
                'data' => Carbon::parse($r->data_competenza)->format('Y-m-d'),
                'data_registrazione' => Carbon::parse($r->data_registrazione)->format('Y-m-d'),
                'protocollo' => $r->numero_protocollo,
                'descrizione' => $r->causale,
                'controparte' => $this->conChiHaVersato($r->controparte, $r->versato_da, $r->versato_da_id, $r->riga_anagrafica_id),
                // Coda 167 (R9): le due metà della controparte composta, per la cella a schermo che le mette su due righe.
                // `controparte` resta intera per il PDF e per la ricerca.
                ...$this->metaDellaControparte($r),
                'stato' => $r->stato,
                'stornata' => (bool) $r->stornata,
                // Il nome dell'esercizio a cui la scrittura appartiene, solo quando non è quello
                // del periodo: è l'anomalia che R2 segnala, vista dal conto (D21.2).
                'altro_esercizio' => $altroEsercizio ? (string) $r->esercizio_nome : null,
                // Presente solo sulle righe di cassa: serve alla ricerca (stessi campi del
                // registro) e al pannello, non a una colonna.
                'cassa' => (string) ($r->cassa_nome ?? ''),
                'tipo_movimento' => $r->tipo_movimento,
                'tipo_movimento_label' => TipoMovimentoContabile::tryFrom((string) $r->tipo_movimento)?->label()
                    ?? $r->tipo_movimento,
                'nota' => $r->note,
                'dare' => $dare,
                'avere' => $avere,
                'saldo_progressivo' => $saldo,
            ];
        })->all();

        // Senza il nome della cassa fra i campi cercati: sul mastrino di una cassa ogni riga lo
        // porta, e una parola del nome avrebbe selezionato tutto dichiarandolo «ricerca».
        $mostrate = $this->applicaFiltri($tutte, $filtri, ['descrizione', 'protocollo', 'controparte']);

        // Come nel registro: il saldo dichiarato è quello alla data dell'ultima riga mostrata,
        // sul periodo intero — non il netto delle righe filtrate. Una `data_a` fuori dal periodo
        // si ritaglia dentro [riporto_al, al]: prima di riporto_al il riporto NON è il saldo a
        // quella data (revisione della beta.26), e il controller già scarta i filtri che cadono
        // tutti fuori dal periodo.
        $dataFiltroA = $this->dataFiltro($filtri['data_a'] ?? null);
        if ($dataFiltroA !== null) {
            $dataFiltroA = max(min($dataFiltroA, $al), $riportoAl);
        }
        $dataRiferimento = $mostrate !== []
            ? $mostrate[array_key_last($mostrate)]['data']
            : ($dataFiltroA
                ?? ($tutte !== [] ? $tutte[array_key_last($tutte)]['data'] : null));

        $saldoAllaData = $saldoRiporto;
        foreach ($tutte as $riga) {
            if ($dataRiferimento !== null && $riga['data'] > $dataRiferimento) {
                break;
            }
            $saldoAllaData = $riga['saldo_progressivo'];
        }

        // D21.9 (a): la liquidità di una cassa mai passata a giornale, dichiarata sopra il riporto.
        $aperturaNonRegistrata = (int) DB::table('casse')
            ->where('condominio_id', $conto->condominio_id)
            ->where('conto_contabile_id', $conto->id)
            ->sum('saldo_iniziale');

        return [
            'conto' => [
                'id' => (int) $conto->id,
                'codice' => $conto->codice,
                'nome' => $conto->nome,
                'tipo' => $conto->tipo->value,
                'natura_dare' => $naturaDare,
                // Il mastro delle entrate: la pagina e la stampa dicono perché la situazione patrimoniale ha la stessa cifra con il meno.
                'entrate' => $entrate,
            ],
            'periodo' => ['dal' => $dal, 'al' => $al, 'stato' => $stato],
            // La data a cui il riporto è davvero il saldo: il giorno prima del periodo, oppure
            // oggi per un esercizio non ancora cominciato (dove il riporto è la fotografia a oggi).
            'riporto_al' => $riportoAl,
            'riporto' => $saldoRiporto,
            'riporto_dare' => (int) $riporto->dare,
            'riporto_avere' => (int) $riporto->avere,
            'righe' => $mostrate,
            'totale_righe' => count($tutte),
            'totale_dare' => (int) array_sum(array_column($mostrate, 'dare')),
            'totale_avere' => (int) array_sum(array_column($mostrate, 'avere')),
            'saldo_finale' => $tutte !== [] ? $tutte[array_key_last($tutte)]['saldo_progressivo'] : $saldoRiporto,
            'saldo_alla_data' => $saldoAllaData,
            'data_riferimento' => $dataRiferimento,
            'altri_esercizi' => $altriEsercizi,
            'riporto_proprie' => $riportoProprie,
            'postdatate' => $postdatate,
            'apertura_non_registrata' => $aperturaNonRegistrata,
        ];
    }

    /**
     * Il libro mastro dell'esercizio: i mastrini di tutti i conti foglia che hanno qualcosa da
     * dire nel periodo — righe, oppure un riporto diverso da zero — nell'ordine del piano dei
     * conti. È la stampa «tutti in una volta» chiesta da Vincenzo guardando la pagina: la stessa
     * proiezione di `mastrino()`, ripetuta, senza filtri (un libro mastro è intero per
     * definizione, e con un filtro sarebbe un estratto di ogni conto).
     *
     * @return array{periodo:array{dal:string,al:string,stato:string}, mastrini:array<int, array<string, mixed>>, righe_totali:int}
     */
    public function libroMastro(Esercizio $esercizio): array
    {
        $periodo = $this->periodo($esercizio);
        $mastrini = [];
        $righeTotali = 0;

        foreach ($this->contiPerSelettore($esercizio) as $voce) {
            $conto = ContoContabile::find($voce['id']);
            if ($conto === null) {
                continue;
            }
            $m = $this->mastrino($esercizio, $conto);
            if ($m['righe'] === [] && $m['riporto'] === 0 && $m['apertura_non_registrata'] === 0) {
                continue;
            }
            $mastrini[] = $m;
            $righeTotali += count($m['righe']);
        }

        return ['periodo' => $periodo, 'mastrini' => $mastrini, 'righe_totali' => $righeTotali];
    }

    /**
     * Il periodo del mastrino (D21.2): dal primo giorno dell'esercizio ad `al`, che è lo stesso
     * della fotografia dello Stato patrimoniale — oggi per l'esercizio aperto, la data di fine
     * per uno chiuso. Un esercizio non ancora cominciato ha un periodo vuoto e un riporto che
     * vale la fotografia a oggi.
     *
     * ⚠️ «Oggi» è quello dell'utente (`DateHelper::oggiUtente()`, Europe/Rome), non `Carbon::today()`
     * in UTC: fra le 00:00 e le 02:00 ora italiana le due pagine avrebbero tagliato a giorni
     * diversi, e il mastrino non avrebbe più chiuso sul numero da cui si è cliccato. Trovato
     * dalla revisione della beta.26 — la stessa lezione già scritta nel riepilogo finanziario.
     *
     * @return array{dal:string, al:string, stato:string, riporto_al:string}
     */
    public function periodo(Esercizio $esercizio): array
    {
        $oggi = DateHelper::oggiUtente();
        $dal = $esercizio->data_inizio->format('Y-m-d');
        $fine = $esercizio->data_fine->format('Y-m-d');
        $stato = $dal > $oggi ? 'futuro' : ($fine < $oggi ? 'chiuso' : 'aperto');
        $al = $stato === 'chiuso' ? $fine : $oggi;
        $riportoAl = $stato === 'futuro' ? $al : Carbon::parse($dal)->subDay()->format('Y-m-d');

        return ['dal' => $dal, 'al' => $al, 'stato' => $stato, 'riporto_al' => $riportoAl];
    }

    /**
     * Le righe sorelle di alcune scritture — la contropartita vera del mastrino, anche quando
     * sono più di una — per il pannello della riga. Si chiede solo per le righe a video, non
     * per tutto il periodo: è un dettaglio che si apre una riga alla volta.
     *
     * @param  array<int>  $scrittureIds
     * @return array<int, array<int, array{conto:string, codice:string, dare:?int, avere:?int, cassa:?string}>>
     */
    public function sorelle(array $scrittureIds): array
    {
        if ($scrittureIds === []) {
            return [];
        }

        $righe = DB::table('righe_scritture as rs')
            ->join('conti_contabili as cc', 'cc.id', '=', 'rs.conto_contabile_id')
            ->leftJoin('casse as ca', 'ca.id', '=', 'rs.cassa_id')
            ->whereIn('rs.scrittura_id', $scrittureIds)
            ->orderBy('rs.scrittura_id')
            // Dare prima di avere, come nel Libro Giornale — per indice esplicito: su MySQL
            // `tipo_riga` è un ENUM e `ORDER BY DESC` seguirebbe l'indice (avere prima), non il testo.
            ->orderByRaw("CASE WHEN rs.tipo_riga = 'dare' THEN 0 ELSE 1 END")
            ->orderBy('rs.id')
            ->select(['rs.scrittura_id', 'rs.id', 'cc.codice', 'cc.nome', 'rs.tipo_riga', 'rs.importo', 'ca.nome as cassa'])
            ->get();

        $perScrittura = [];
        foreach ($righe as $r) {
            $perScrittura[(int) $r->scrittura_id][] = [
                'id' => (int) $r->id,
                'codice' => $r->codice,
                'conto' => $r->nome,
                'dare' => $r->tipo_riga === 'dare' ? (int) $r->importo : null,
                'avere' => $r->tipo_riga === 'avere' ? (int) $r->importo : null,
                'cassa' => $r->cassa,
            ];
        }

        return $perScrittura;
    }

    /**
     * I conti contabili foglia del condominio con il numero di righe nel periodo del mastrino:
     * il selettore in testa alla pagina (D21.1). I mastri — chi ha figli — non hanno un
     * mastrino: le righe stanno sulle foglie.
     *
     * @return array<int, array{id:int, codice:string, nome:string, tipo:string, righe:int}>
     */
    public function contiPerSelettore(Esercizio $esercizio): array
    {
        ['dal' => $dal, 'al' => $al] = $this->periodo($esercizio);
        $dopoAl = Carbon::parse($al)->addDay()->format('Y-m-d');

        $conteggi = DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', function ($join) {
                $join->on('rs.scrittura_id', '=', 'sc.id')->whereNull('sc.deleted_at');
            })
            ->where('sc.condominio_id', $esercizio->condominio_id)
            ->where('sc.data_competenza', '>=', $dal)
            ->where('sc.data_competenza', '<', $dopoAl)
            ->groupBy('rs.conto_contabile_id')
            ->select('rs.conto_contabile_id', DB::raw('COUNT(*) as n'))
            ->pluck('n', 'conto_contabile_id');

        return ContoContabile::query()
            ->where('condominio_id', $esercizio->condominio_id)
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('conti_contabili as figli')
                    ->whereColumn('figli.parent_id', 'conti_contabili.id')
                    ->whereNull('figli.deleted_at');
            })
            ->orderBy('codice')
            ->get(['id', 'codice', 'nome', 'tipo'])
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'codice' => $c->codice,
                'nome' => $c->nome,
                'tipo' => $c->tipo->value,
                'righe' => (int) ($conteggi[$c->id] ?? 0),
            ])
            ->all();
    }

    /**
     * «Stornata» come espressione SQL, condivisa dalle proiezioni.
     *
     * ⚠️ **«Stornata» non è `stato = 'annullata'`, e la differenza è l'art. 2219.** Solo lo
     * storno di un incasso marca l'originale `annullata`; giroconto, regolazione immediata,
     * pagamento fornitore e F24 non lo fanno — scrivono la scrittura contraria con
     * `scrittura_padre_id` e lasciano l'originale `registrata`. Guardando lo stato, tre storni
     * su quattro uscivano in stampa senza marca sotto una legenda che promette il contrario. Il
     * segnale che vale per tutti: esiste una figlia di tipo storno. `RETTIFICA` non entra nel
     * criterio perché `RiallineaFondiService` la usa per correzioni che non sono storni; gli
     * incassi restano coperti dallo stato. Trovato dalla revisione della beta.24.
     * ⚠️ Elenco esplicito, non `LIKE 'storno_%'`: `storno_credito` è la quota pagata con un
     * credito, figlia di un incasso VALIDO — col LIKE quell'incasso usciva «stornato» in stampa
     * (trovato il 12/09/2026 sul condominio «Via roma»).
     */
    private function stornataSql(): string
    {
        $storni = implode(',', array_map(fn ($t) => "'".$t."'", TipoMovimentoContabile::storniDiScrittura()));

        // Terzo ramo (revisione della beta.26): lo storno di una FATTURA non scrive
        // `scrittura_padre_id` (la nota di credito generata non lo porta) e lascia l'originale
        // `registrata`: sul registro non si vedeva, perché una fattura non ha righe di cassa; sul
        // mastrino dei fornitori e dei costi la fattura stornata usciva senza marca. Il segnale
        // che il documento lascia è `stato_pagamento = 'stornata'` sulla fattura collegata.
        // Quarto ramo (1.13.0-beta.2, A5): con l'incasso in un esercizio approvato o bloccato lo storno non lo segna «annullata» (decisione 1081), e
        // l'incasso stornato si riconosce dalla rettifica figlia con la causale dello storno, come in `StornoIncassoRateAction::giaStornata`. Le altre
        // rettifiche (i riallineamenti) non hanno quella causale e restano fuori.
        // Il predicato è quello di `StornoIncassoRateAction::stornataSql` (B9): uno solo per il PHP e per l'SQL.
        return "CASE WHEN ".\App\Actions\Gestionale\Movimenti\StornoIncassoRateAction::stornataSql('sc.id', 'sc.stato')." OR EXISTS (
                    SELECT 1 FROM scritture_contabili f
                    WHERE f.scrittura_padre_id = sc.id
                      AND f.tipo_movimento IN (".$storni.")
                      AND f.deleted_at IS NULL
                ) OR EXISTS (
                    SELECT 1 FROM fattura_scrittura fs
                    JOIN fatture_passive fp ON fp.id = fs.fattura_passiva_id
                    WHERE fs.scrittura_contabile_id = sc.id
                      AND fs.tipo = 'competenza'
                      AND fp.stato_pagamento = 'stornata'
                ) THEN 1 ELSE 0 END";
    }

    /**
     * Tutte le righe dell'esercizio, numerate e con i saldi progressivi: il registro di legge,
     * prima di qualunque filtro di visualizzazione.
     *
     * @return array<int, array<string, mixed>>
     */
    private function calcola(Esercizio $esercizio, ?array $riporto = null): array
    {
        $riporto ??= app(RiportoDiCassa::class)->perCassaReale($esercizio);
        $righe = $this->queryBase($esercizio)
            ->orderBy('sc.data_competenza')
            ->orderBy('sc.id')
            ->orderBy('rs.id')
            ->select([
                'rs.id as riga_id',
                'sc.id as scrittura_id',
                'sc.data_competenza',
                'sc.data_registrazione',
                'sc.numero_protocollo',
                'sc.causale',
                'sc.note',
                'sc.stato',
                // Il criterio di «stornata» è uno solo per tutte le proiezioni: vedi stornataSql().
                DB::raw($this->stornataSql().' as stornata'),
                'sc.tipo_movimento',
                'ca.nome as cassa_nome',
                'rs.cassa_id',
                'rs.tipo_riga',
                'rs.importo',
                DB::raw($this->controparteSql().' as controparte'),
                DB::raw($this->versatoDaSql('anv.nome').' as versato_da'),
                DB::raw($this->versatoDaSql('anv.id').' as versato_da_id'),
                'rs.anagrafica_id as riga_anagrafica_id',
                'sc.scrittura_padre_id',
            ])
            ->get();
        $this->chiHaPagatoAgliEredi($righe);

        // Il saldo parte dal riporto, in totale e per cassa: la cassa all'inizio dell'esercizio.
        $saldo = $riporto['totale'];
        $numero = 0;
        $pagamenti = $this->documentiDeiPagamenti(
            $righe->where('tipo_movimento', TipoMovimentoContabile::PAGAMENTO_FORNITORE->value)->pluck('scrittura_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
            (int) $esercizio->id
        );

        // Un secondo saldo, uno per cassa. Serve a una domanda che quello complessivo non può
        // rispondere — «e su QUESTO conto quanto c'era?» — quando le casse reali sono più di una
        // (banca + contanti, o due conti bancari). Non è una colonna: vive nel pannello che si
        // apre sulla riga, perché è una domanda che si fa su un movimento, non su tutti.
        // Per cassa, non per nome: due casse con lo stesso nome restano due.
        $saldiPerCassa = [];
        foreach ($riporto['per_cassa'] as $r) {
            $saldiPerCassa[$r['cassa_id']] = $r['riporto'];
        }

        $tutte = $righe->map(function ($r) use (&$saldo, &$numero, &$saldiPerCassa, $pagamenti) {
            $entrata = $r->tipo_riga === 'dare' ? (int) $r->importo : null;
            $uscita = $r->tipo_riga === 'avere' ? (int) $r->importo : null;
            $saldo += ($entrata ?? 0) - ($uscita ?? 0);

            $chiaveCassa = (int) $r->cassa_id;
            $saldiPerCassa[$chiaveCassa] = ($saldiPerCassa[$chiaveCassa] ?? 0) + ($entrata ?? 0) - ($uscita ?? 0);
            $numero++;

            $dataCompetenza = \Carbon\Carbon::parse($r->data_competenza);
            $dataRegistrazione = \Carbon\Carbon::parse($r->data_registrazione);

            return [
                'id' => (int) $r->riga_id,
                'scrittura_id' => (int) $r->scrittura_id,
                // D5: il numero dell'operazione non è una colonna a database, si calcola in
                // lettura sull'ordine cronologico dell'esercizio. La fonte citata al §2 elenca
                // fra i dati minimi del registro proprio il «numero operazione», prima ancora
                // della data. Conseguenza accettata da D5: un movimento annotato in ritardo —
                // che la norma consente entro trenta giorni — rinumera quelli successivi.
                'numero' => $numero,
                'data' => $dataCompetenza->format('Y-m-d'),
                'data_annotazione' => $dataRegistrazione->format('Y-m-d'),
                // D9: lo scarto si misura, non si nasconde — la norma dà trenta giorni.
                // ⚠️ **Il verso conta: da Carbon 3 `diffInDays()` ha il segno.** `a->diffInDays(b)`
                // vale `b − a`: qui deve essere «annotazione meno movimento», positivo quando
                // l'annotazione è in ritardo. Scritto al contrario dava sempre un numero
                // negativo e il flag non scattava mai — trovato dalla revisione della beta.24 con
                // 73 giorni di ritardo e `false`. Un movimento postdatato (annotato PRIMA della
                // sua data effettiva) dà un valore negativo e resta correttamente non marcato:
                // non è un'annotazione tardiva.
                'oltre_trenta_giorni' => $dataCompetenza->diffInDays($dataRegistrazione) > 30,
                'protocollo' => $r->numero_protocollo,
                'descrizione' => $this->descrizioneDelPagamento($pagamenti[(int) $r->scrittura_id] ?? null, $r->controparte) ?? $r->causale,
                'controparte' => $this->conChiHaVersato($r->controparte, $r->versato_da, $r->versato_da_id, $r->riga_anagrafica_id),
                // Coda 167 (R9): le due metà della controparte composta, per la cella a schermo che le mette su due righe.
                // `controparte` resta intera per il PDF e per la ricerca.
                ...$this->metaDellaControparte($r),
                'stato' => $r->stato,
                'stornata' => (bool) $r->stornata,
                // La parte di un pagamento che paga fatture di un altro esercizio: i totali per tipo la dicono a parte.
                'pagato_esercizi_precedenti' => min((int) ($pagamenti[(int) $r->scrittura_id]['altri_esercizi'] ?? 0), (int) ($uscita ?? 0)),
                // Quale cassa reale ha effettivamente mosso il denaro — non deducibile dal
                // resto della riga quando il condominio ne ha più di una (due conti bancari,
                // banca + contanti): senza questo campo un saldo combinato in calo non direbbe
                // quale dei due è scoperto. Richiesto da Vincenzo aprendo la pagina a video.
                'cassa' => $r->cassa_nome,
                'cassa_id' => (int) $r->cassa_id,
                'tipo_movimento' => $r->tipo_movimento,
                'tipo_movimento_label' => TipoMovimentoContabile::tryFrom((string) $r->tipo_movimento)?->label()
                    ?? $r->tipo_movimento,
                'nota' => $r->note,
                'entrata' => $entrata,
                'uscita' => $uscita,
                'saldo_progressivo' => $saldo,
                'saldo_cassa_progressivo' => $saldiPerCassa[$chiaveCassa],
            ];
        })->all();

        return $tutte;
    }

    /**
     * Il filtro di visualizzazione, applicato DOPO la numerazione e i saldi — mai dentro la
     * query, per la ragione scritta nel docblock di `registro()`.
     *
     * Gli stessi filtri valgono per lo schermo e per la stampa: se divergessero, il PDF
     * mostrerebbe un registro diverso da quello che l'amministratore ha guardato.
     *
     * @param  array<int, array<string, mixed>>  $righe
     * @param  array{data_da?:string,data_a?:string,search?:string,cassa?:int}  $filtri
     * @return array<int, array<string, mixed>>
     */
    private function applicaFiltri(array $righe, array $filtri, array $campi = ['descrizione', 'protocollo', 'controparte', 'cassa']): array
    {
        $da = ! empty($filtri['data_da']) ? $this->dataFiltro($filtri['data_da']) : null;
        $a = ! empty($filtri['data_a']) ? $this->dataFiltro($filtri['data_a']) : null;
        $cerca = ! empty($filtri['search']) && is_string($filtri['search'])
            ? mb_strtolower(trim($filtri['search']))
            : null;
        $cassa = isset($filtri['cassa']) ? (int) $filtri['cassa'] : null;

        if ($da === null && $a === null && $cerca === null && $cassa === null) {
            return $righe;
        }

        return array_values(array_filter($righe, function (array $riga) use ($da, $a, $cerca, $campi, $cassa) {
            if ($cassa !== null && (int) ($riga['cassa_id'] ?? 0) !== $cassa) {
                return false;
            }

            if ($da !== null && $riga['data'] < $da) {
                return false;
            }

            if ($a !== null && $riga['data'] > $a) {
                return false;
            }

            if ($cerca !== null) {
                $testo = mb_strtolower(implode(' ', array_map(fn ($c) => (string) ($riga[$c] ?? ''), $campi)));

                if (! str_contains($testo, $cerca)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Una data di filtro in `Y-m-d`, o null se non è una data.
     *
     * Non lancia mai: il valore arriva dalla query string e può essere qualunque cosa — `pippo`,
     * un array, niente. Stessa tolleranza che l'elenco del Libro Giornale aveva già, e che la
     * Fase 1-bis della beta.23 aveva dovuto imporre alla sua stampa dopo un 500.
     */
    private function dataFiltro($valore): ?string
    {
        return self::dataValida($valore);
    }

    /**
     * L'unica forma ammessa per una data di filtro è `Y-m-d`, quella dei campi `<input type="date">`.
     *
     * ⚠️ **`Carbon::parse()` leggeva «10/01/2026» come 1° ottobre, senza errore.** Un indirizzo
     * battuto a mano in formato italiano produceva un registro filtrato su un altro mese, con la
     * pagina che dichiarava il filtro chiesto. Qui una data che non è `Y-m-d` — o che lo è ma non
     * esiste, come il 31/02 — vale «nessun filtro», e il controller rimanda indietro solo i
     * filtri davvero applicati, così «(parziale)» compare quando il registro lo è. Pubblica e
     * statica perché la stampa deve scrivere nella fascia la stessa data che il registro ha usato.
     */
    public static function dataValida(mixed $valore): ?string
    {
        if (! is_string($valore) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($valore), $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? trim($valore) : null;
    }

    /** Il perimetro del registro: righe di cassa reale dell'esercizio, in ordine cronologico, senza le aperture, che sono il riporto. */
    private function queryBase(Esercizio $esercizio)
    {
        // La riga vera di un accantonamento verso una partizione (D15): esclusa guardando le sorelle, non il tipo_movimento — vedi il docblock della
        // classe. Lo stesso filtro del riporto, da un posto solo.
        return RiportoDiCassa::senzaAccantonamenti(DB::table('righe_scritture as rs')
            ->join('scritture_contabili as sc', function ($join) {
                $join->on('rs.scrittura_id', '=', 'sc.id')
                    ->whereNull('sc.deleted_at');
            })
            ->join('casse as ca', 'ca.id', '=', 'rs.cassa_id')
            ->where('sc.esercizio_id', $esercizio->id)
            ->whereIn('ca.tipo', self::CASSE_REALI)
            ->where(fn ($q) => $q->whereNull('sc.tipo_movimento')->orWhere('sc.tipo_movimento', '<>', TipoMovimentoContabile::APERTURA->value)));
    }

    /**
     * I documenti pagati da ogni scrittura di pagamento, dalle allocazioni (`fattura_scrittura`): le fatture pagate, le note di credito compensate (il
     * segno del documento: il netto a pagare negativo) e quanto paga fatture di un altro esercizio. La causale scritta dice «Pag. cumulativo N fatture» e
     * conta anche la nota: il registro legge i documenti, così dice i numeri anche per i pagamenti scritti prima. Una query per tutte le scritture.
     *
     * @param  list<int>  $scrittureIds
     * @return array<int, array{fatture:list<string>, note:list<string>, altri_esercizi:int}>
     */
    private function documentiDeiPagamenti(array $scrittureIds, int $esercizioId): array
    {
        if ($scrittureIds === []) {
            return [];
        }
        $esito = [];
        foreach (DB::table('fattura_scrittura as fs')->join('fatture_passive as fp', 'fp.id', '=', 'fs.fattura_passiva_id')
            ->whereIn('fs.scrittura_contabile_id', $scrittureIds)->whereIn('fs.tipo', ['pagamento', 'compensazione'])
            ->orderBy('fs.id')
            ->get(['fs.scrittura_contabile_id', 'fs.tipo', 'fs.importo_allocato', 'fp.id', 'fp.numero_documento', 'fp.netto_a_pagare', 'fp.esercizio_id']) as $a) {
            $e = &$esito[(int) $a->scrittura_contabile_id];
            $e ??= ['fatture' => [], 'note' => [], 'altri_esercizi' => 0];
            $numero = (string) ($a->numero_documento ?? 'FT#'.$a->id);
            if ((int) $a->netto_a_pagare < 0) {
                $e['note'][$numero] = $numero;
            } else {
                $e['fatture'][$numero] = $numero;
                if ($a->tipo === 'pagamento' && (int) $a->esercizio_id !== $esercizioId) {
                    $e['altri_esercizi'] += (int) $a->importo_allocato;
                }
            }
            unset($e);
        }

        return array_map(fn ($e) => ['fatture' => array_values($e['fatture']), 'note' => array_values($e['note']), 'altri_esercizi' => $e['altri_esercizi']], $esito);
    }

    /** «Pag. FT-12, FT-15 (nota NC-3 compensata) — Rossi srl», o null se il pagamento non ha documenti (resta la causale scritta). */
    private function descrizioneDelPagamento(?array $documenti, ?string $fornitore): ?string
    {
        if ($documenti === null || $documenti['fatture'] === []) {
            return null;
        }
        $note = $documenti['note'];
        $testo = 'Pag. '.implode(', ', $documenti['fatture'])
            .($note === [] ? '' : (count($note) === 1 ? " (nota {$note[0]} compensata)" : ' (note '.implode(', ', $note).' compensate)'));

        return $fornitore ? "{$testo} — {$fornitore}" : $testo;
    }

    /**
     * La controparte, risolta con quattro fonti in ordine di priorità — mai un JOIN
     * diretto sulla riga di cassa, perché nessuna delle quattro fonti vive lì (vedi
     * docblock della classe). Ogni fonte è una sottoquery scalare, non un JOIN: una
     * scrittura con più righe di debito/credito (co-intestatari, quote multiple)
     * moltiplicherebbe altrimenti la riga di cassa.
     *
     * ⚠️ **Ogni sottoquery ordina esplicitamente, anche con `LIMIT 1`.** Trovato dalla Fase
     * 1-bis: senza un `ORDER BY`, quale riga vince fra più corrispondenze è deciso dal piano
     * di esecuzione del motore, non dalla query — e SQLite (i test) e MySQL (la produzione)
     * non garantiscono di scegliere la stessa. Le ultime due sono stabili sull'id della riga.
     *
     * ⚠️ **Le prime due NON usano `WHERE ... OR ... ORDER BY (x = sc.id) DESC` per preferire il
     * collegamento diretto a quello del padre** — la forma naturale, provata per prima — perché
     * **SQLite rifiuta la query**: «no such column: sc.id», un parse-error, non un risultato
     * sbagliato. Riferire due volte la stessa colonna esterna dentro una sottoquery scalare
     * (una volta nel `WHERE`, di nuovo nell'`ORDER BY`) supera qualcosa che il planner di SQLite
     * non risolve in questa posizione — MySQL lo accetta, i test (SQLite) no. Misurato isolando
     * la query col client `sqlite3` diretto, fuori da Eloquent, per togliere ogni dubbio che
     * fosse un problema di binding. La forma che regge sono **due sottoquery scalari separate**,
     * ciascuna con un solo confronto: `COALESCE` prende la prima non nulla, cioè il collegamento
     * diretto se c'è, il padre altrimenti — stesso risultato, senza il doppio riferimento che
     * SQLite non digerisce.
     */
    /*
     * ⚠️ **La regolazione immediata non scrive il fornitore da nessuna parte: lo «tagga» con
     * l'anagrafica del suo referente** (`RegistraRegolazioneImmediataAction`, stesso pattern
     * delle fatture) — cioè una PERSONA. Letto dal solo ramo dell'anagrafica sorella, il registro
     * stampava «Mario Rossi» dove il pagato era «Mario Rossi Impianti s.r.l.»: il nome di una
     * persona fisica su un documento da assemblea, al posto della società. Il ramo aggiunto
     * risale dal referente al fornitore attraverso `anagrafica_fornitore` — la stessa strada
     * che l'azione ha fatto all'andata — ma **solo se il referente appartiene a un fornitore
     * solo**: chi tiene la contabilità di tre ditte non decide per noi quale sia stata pagata,
     * e in quel caso il ramo torna NULL e vale il nome della persona, come prima. Ristretto ai
     * due tipi di movimento in cui il tag ha quel significato. Revisione della beta.24.
     */
    /*
     * ➕ 13/09/2026, beta.26 (mastrino): **la fattura risolve il suo fornitore da `fattura_scrittura`.**
     * Sul registro non serviva — una riga di cassa non appartiene mai a una scrittura di competenza —
     * ma sul mastrino di «Debiti v/Fornitori» la riga della fattura usciva senza controparte, che
     * per un mastrino fornitori è la colonna che conta. Il ramo sta dopo pagamenti ed Erario e prima
     * delle sorelle: per un pagamento vince comunque `pagamenti_fornitori`, per una fattura (e per
     * il suo storno, via padre) risponde il documento.
     */
    /*
     * ➕ 1.12.0-beta.16: **la regolazione immediata ha il fornitore sulla registrazione**
     * (`scritture_contabili.fornitore_id`, e lo storno lo ricopia; per uno storno senza, quello
     * del padre). Il ramo sta prima di quello del referente: cancellata la persona dalla rubrica,
     * tolta dalla ditta o aggiunta a una seconda ditta, il registro dice ancora la ditta. Il ramo
     * del referente resta per le registrazioni scritte prima che la migrazione non ha potuto
     * riempire (la persona di due ditte), e dice quello che diceva.
     */
    private function controparteSql(): string
    {
        return "COALESCE(
            (SELECT f.ragione_sociale
                FROM pagamenti_fornitori pf
                JOIN fornitori f ON f.id = pf.fornitore_id
                WHERE pf.scrittura_contabile_id = sc.id
                LIMIT 1),
            (SELECT f.ragione_sociale
                FROM pagamenti_fornitori pf
                JOIN fornitori f ON f.id = pf.fornitore_id
                WHERE pf.scrittura_contabile_id = sc.scrittura_padre_id
                LIMIT 1),
            (SELECT 'Erario'
                FROM deleghe_f24 f24
                WHERE f24.scrittura_contabile_id = sc.id
                LIMIT 1),
            (SELECT 'Erario'
                FROM deleghe_f24 f24
                WHERE f24.scrittura_contabile_id = sc.scrittura_padre_id
                LIMIT 1),
            (SELECT f.ragione_sociale
                FROM fattura_scrittura fs
                JOIN fatture_passive fp ON fp.id = fs.fattura_passiva_id
                JOIN fornitori f ON f.id = fp.fornitore_id
                WHERE fs.scrittura_contabile_id = sc.id
                ORDER BY fs.id ASC
                LIMIT 1),
            (SELECT f.ragione_sociale
                FROM fattura_scrittura fs
                JOIN fatture_passive fp ON fp.id = fs.fattura_passiva_id
                JOIN fornitori f ON f.id = fp.fornitore_id
                WHERE fs.scrittura_contabile_id = sc.scrittura_padre_id
                ORDER BY fs.id ASC
                LIMIT 1),
            (SELECT f.ragione_sociale
                FROM fornitori f
                WHERE f.id = sc.fornitore_id),
            (SELECT f.ragione_sociale
                FROM scritture_contabili p6
                JOIN fornitori f ON f.id = p6.fornitore_id
                WHERE p6.id = sc.scrittura_padre_id),
            (SELECT CASE WHEN COUNT(DISTINCT f.id) = 1 THEN MIN(f.ragione_sociale) END
                FROM righe_scritture rs5
                JOIN anagrafica_fornitore af ON af.anagrafica_id = rs5.anagrafica_id
                JOIN fornitori f ON f.id = af.fornitore_id
                WHERE rs5.scrittura_id = rs.scrittura_id
                  AND sc.tipo_movimento IN ('regolazione_immediata', 'storno_regolazione_immediata')),
            (SELECT an0.nome
                FROM anagrafiche an0
                WHERE an0.id = rs.anagrafica_id),
            (SELECT an.nome
                FROM righe_scritture rs3
                JOIN anagrafiche an ON an.id = rs3.anagrafica_id
                WHERE rs3.scrittura_id = rs.scrittura_id AND rs3.id != rs.id
                ORDER BY rs3.id ASC
                LIMIT 1),
            (SELECT ca3.nome
                FROM righe_scritture rs4
                JOIN casse ca3 ON ca3.id = rs4.cassa_id
                WHERE rs4.scrittura_id = rs.scrittura_id AND rs4.id != rs.id
                ORDER BY rs4.id ASC
                LIMIT 1)
        )";
    }

    /**
     * Chi ha versato per conto di altri, dalla scrittura della riga (Coda 167, beta.40): il `riferimento` che
     * `StoreIncassoRateAction` scrive sulle righe che chiudono il debito. `$colonna` è `anv.nome` o `anv.id`.
     *
     * Per una **rettifica** — lo storno di un incasso — lo si legge dalla scrittura annullata (`scrittura_padre_id`):
     * lo storno è l'annullamento di una registrazione, non una restituzione, e ha la controparte dell'incasso, come già
     * succede qui sotto per pagamenti, F24 e fatture (reperto R8 della Fase 1-bis). Solo la rettifica: la compensazione
     * del credito, figlia dell'incasso, e il suo storno restano del debitore, perché il credito era suo — un ramo sul
     * padre senza la restrizione li faceva diventare «per conto di».
     *
     * ⚠️ **`LIKE '%Anagrafica'` e non il nome della classe.** In un letterale SQL la barra rovesciata di
     * `App\Models\Anagrafica` è un carattere di escape per MySQL e un carattere qualunque per SQLite: lo stesso
     * confronto darebbe esiti diversi in produzione e nei test (la famiglia di trappole del docblock di
     * `controparteSql()`). E la condizione sul tipo di movimento sta **fuori** dalle sottoquery, in un `CASE`, per la
     * stessa ragione per cui `controparteSql()` usa due sottoquery separate invece di un `OR`.
     */
    private function versatoDaSql(string $colonna): string
    {
        return "COALESCE(
            (SELECT {$colonna}
                FROM righe_scritture rs6
                JOIN anagrafiche anv ON anv.id = rs6.riferimento_id
                WHERE rs6.scrittura_id = rs.scrittura_id
                  AND rs6.riferimento_id IS NOT NULL
                  AND rs6.riferimento_type LIKE '%Anagrafica'
                ORDER BY rs6.id ASC
                LIMIT 1),
            CASE WHEN sc.tipo_movimento = 'rettifica' THEN
                (SELECT {$colonna}
                    FROM righe_scritture rs7
                    JOIN anagrafiche anv ON anv.id = rs7.riferimento_id
                    WHERE rs7.scrittura_id = sc.scrittura_padre_id
                      AND rs7.riferimento_id IS NOT NULL
                      AND rs7.riferimento_type LIKE '%Anagrafica'
                    ORDER BY rs7.id ASC
                    LIMIT 1)
            END
        )";
    }

    /**
     * Il versamento del defunto «per il debito degli eredi»: chi ha versato si legge dalla riga di cassa, non dal `riferimento`
     * ({@see ChiDellaScrittura::versamentoAgliEredi()}, la stessa lettura del libro giornale), e così il suo storno. Riscrive `versato_da` e
     * `versato_da_id` delle righe lette, prima che la controparte si componga.
     *
     * @param Collection<int, object> $righe le righe lette, con `scrittura_id`, `scrittura_padre_id` e `tipo_movimento`
     */
    private function chiHaPagatoAgliEredi(Collection $righe): void
    {
        $incassoDi = fn (object $r): int => (int) ($r->tipo_movimento === 'rettifica' ? $r->scrittura_padre_id : $r->scrittura_id);
        $ids = $righe->map($incassoDi)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        $divisi = $ids->chunk(500)->flatMap(fn (Collection $blocco) => DB::table('righe_scritture')->whereIn('scrittura_id', $blocco->all())
            ->where('note', 'like', '%'.ChiDellaScrittura::NOTA_AGLI_EREDI.'%')->distinct()->pluck('scrittura_id'));
        if ($divisi->isEmpty()) {
            return;
        }
        $letti = RigaScrittura::with('anagrafica')->whereIn('scrittura_id', $divisi->all())->orderBy('id')->get()->groupBy('scrittura_id')
            ->map(fn ($sue) => ChiDellaScrittura::versamentoAgliEredi($sue))->filter();
        foreach ($righe as $r) {
            if ($chi = $letti->get($incassoDi($r))) {
                $r->versato_da = $chi['versato_da'];
                $r->versato_da_id = $chi['versato_da_id'];
            }
        }
    }

    /**
     * La controparte di un incasso versato da un'altra persona: «chi ha versato per conto di chi» (decisione di Vincenzo
     * del 30/09/2026 sulla Coda 167 — il registro è dove si controlla chi ha messo il denaro in cassa). La riga intestata
     * a chi ha versato — la sua parte in più — resta com'è.
     *
     * Il confronto è per **id**, non per nome (reperto R16 della Fase 1-bis): padre e figlio con lo stesso nome sono due
     * persone, e confrontando i nomi il «per conto di» spariva proprio lì.
     */
    private function conChiHaVersato(?string $controparte, ?string $versatoDa, mixed $versatoDaId, mixed $rigaAnagraficaId): ?string
    {
        if ($versatoDa === null || $versatoDa === '' || ($rigaAnagraficaId !== null && (int) $rigaAnagraficaId === (int) $versatoDaId)) {
            return $controparte;
        }

        return $controparte ? "{$versatoDa} per conto di {$controparte}" : $versatoDa;
    }

    /**
     * Chi ha versato e il debitore, separati, quando la controparte è «X per conto di Y»; `null` altrimenti.
     *
     * @return array{versato_da: ?string, per_conto_di: ?string}
     */
    private function metaDellaControparte(object $r): array
    {
        $composta = $this->conChiHaVersato($r->controparte, $r->versato_da, $r->versato_da_id, $r->riga_anagrafica_id);

        return $composta !== $r->controparte && $r->controparte
            ? ['versato_da' => $r->versato_da, 'per_conto_di' => $r->controparte]
            : ['versato_da' => null, 'per_conto_di' => null];
    }
}
