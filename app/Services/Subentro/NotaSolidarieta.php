<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Subentro;

use App\Enums\NaturaGestione;
use App\Helpers\MoneyHelper;
use App\Models\Anagrafica;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Gestionale\Subentro;
use App\Models\Immobile;
use App\Models\TitolaritaImmobile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * La nota **calcolata** dell'art. 63 co. 4 disp. att. c.c. (1.11.0-beta.31, B2 S7, §7 del progetto).
 *
 * Chi subentra risponde in solido con il cedente per i contributi dell'anno in corso e di quello precedente.
 * Il programma **non intesta** nulla a chi entra — i saldi intestati all'unità restano a chi ne era titolare il primo giorno
 * del loro esercizio, salvo una scelta diversa nel piano rate (la nota lo dice, decisione 28.8 a e issue 58) — e **non sollecita**: le quote emesse a
 * chi è uscito restano sue (invariante 20, la morosità resta all'uscente). Ma chi legge la posizione di chi è entrato — o
 * l'elenco delle rate aperte di un'unità — deve sapere che quel debito esiste e che la legge glielo fa rispondere: la
 * nota lo dice, con il residuo ancora aperto a nome di chi è uscito su quell'unità, finché il passaggio è
 * nella finestra della solidarietà (decorrenza dall'inizio dell'esercizio precedente a quello aperto).
 *
 * Solo le vendite: nella locazione e nell'usufrutto la solidarietà dell'art. 63 co. 4 non c'è. Nella vendita con
 * riserva d'usufrutto (1.11.0-beta.38, decisione 28.2) la nota afferma la solidarietà dell'art. 67 ult. co. dal giorno
 * dell'atto e dice che l'arretrato è un punto aperto su cui decide l'amministratore: nessuna fonte chiarisce se chi
 * compra la sola nuda proprietà risponda ex art. 63 co. 4. L'arretrato sono i contributi sorti prima dell'atto; quelli
 * sorti dopo, che chi vende deve da usufruttuario, la nota li dice a parte, in solido (testi T4 della Fase 1-bis). Per
 * l'ordinaria decide la scadenza della rata, per le spese straordinarie la data della delibera (cantiere C6, decisione 25).
 * Nella vendita della sola nuda proprietà, con un usufruttuario sull'unità alla data dell'atto, la nota della vendita dice
 * anche che dal giorno dell'atto chi compra risponde in solido con l'usufruttuario (art. 67 ult. co., decisione 28.8 b): per
 * nome quando l'usufrutto grava con certezza sulla quota venduta, altrimenti senza nomi (`usufruttuariAlla`).
 *
 * La cifra «non pagati» è al netto della coppia (Coda 172, decisione 85.2, 1.11.0-beta.51). Il conguaglio della vendita ha già messo a
 * debito di chi compra la parte dei suoi giorni delle quote emesse a chi vende (`RegistraSubentroAction::scriviCoppie`): la nota la
 * legge dai saldi del passaggio, non la rifà, e dice la cifra di chi vende meno quella coppia, con la coppia nella stessa frase
 * («€ 394,52 non pagati (€ 1.200,00 nelle rate, di cui € 805,48 già a debito di Elsa con il conguaglio del 1 maggio 2026)»). Il conto
 * è per gestione e mai sotto zero: il credito di una gestione non copre il debito di un'altra (decisione 30.11). Nella riserva la
 * coppia toglie solo dalle quote «certe», quelle dell'art. 67 ult. co., e mai dal punto aperto dell'art. 63 co. 4.
 *
 * Conta la coppia finché è nel Wallet (`is_applicato` falso). Assorbita da un secondo piano della stessa gestione, il credito di chi
 * vende diventa una quota a credito di quel piano, e se lui lo usa in compensazione le sue quote emesse risultano già pagate di quella
 * cifra: toglierla ancora la conterebbe due volte e direbbe «nulla di non pagato» a chi deve ancora la sua parte (decisione 86.3). Nella
 * .51 la nota torna allora alla cifra lorda, che non sottostima mai il debito; il netto del solo credito non ancora usato (la fonte
 * sarebbe `RataQuote::creditoDisponibile` delle quote di chi esce nel piano di `saldi.piano_rate_id`) è della 1.11.1.
 *
 * Le righe del Wallet legate alla vendita (1.11.0-beta.53, Coda 244: la parte di una fermata passata a mano) **non** entrano nel netto: nel
 * caso di base la parte che spostano viene dalla coppia della fine di una locazione, un saldo fuori dalle rate di chi vende, e toglierla
 * direbbe meno del dovuto. La nota resta lorda per loro (lo stesso principio della 86.3, la cifra che non sottostima mai il debito) e le
 * dice a parte, dopo la parentesi della coppia: «Elsa ha inoltre a suo debito € 60,16 con un saldo scritto a mano per lo stesso passaggio.»
 * Dove la riga sposta una parte delle rate emesse (la fermata della 31.11) quella parte compare due volte, in eccesso. Una riga legata già
 * assorbita da un piano non si dice più, come la coppia assorbita.
 */
final class NotaSolidarieta
{
    public function __construct(private readonly FrasiObbligati $frasi = new FrasiObbligati())
    {
    }

    /**
     * Le note per una persona (come entrante) e/o per un'unità, nel condominio.
     *
     * `residuo_uscente_cents` è la cifra della nota: il non pagato di chi è uscito al netto della coppia ancora nel Wallet; nella riserva
     * il punto aperto dell'art. 63 co. 4. `residuo_lordo_cents` è la stessa cifra prima della coppia (nella riserva coincide, perché la
     * coppia non tocca il punto aperto) e `coppia_cents` la coppia del conguaglio ancora nel Wallet, di chi compra e a suo debito.
     *
     * La pagina dell'estratto conto legge `subentro_id`, `immobile` e `testo`, che dice le cifre a parole; le cifre in centesimi e gli altri campi
     * (`residuo_*`, `coppia_cents`, `decorrenza`, `esercizi`) servono ai test e al laboratorio, non alla pagina.
     *
     * @return list<array{subentro_id:int, immobile:string, uscente:string, entrante:string, decorrenza:string, esercizi:string, residuo_uscente_cents:int, residuo_uscente_formattato:string, residuo_lordo_cents:int, coppia_cents:int, testo:string}>
     */
    public function per(Condominio $condominio, ?Anagrafica $entrante = null, ?Immobile $immobile = null): array
    {
        if ($entrante === null && $immobile === null) {
            return [];
        }

        $finestraDal = $this->inizioFinestra($condominio);

        $query = Subentro::with(['uscente', 'entrante', 'immobile'])
            ->where('condominio_id', $condominio->id)
            ->where('tipo_passaggio', 'vendita')
            ->whereNotNull('anagrafica_uscente_id')
            ->whereNotNull('anagrafica_entrante_id');
        if ($finestraDal !== null) {
            // La finestra si legge sulla data dell'atto (decisione 1130 (1); scettico della tappa 2, B6): un atto del 2025 registrato nel 2027, che nei conti
            // vale dal 01/01/2027 (1113), resta un atto del 2025. Senza `data_atto` la data dell'atto è la decorrenza (`Subentro::dataDellAtto`).
            $dal = $finestraDal->toDateString();
            $query->where(fn ($q) => $q->whereDate('data_atto', '>=', $dal)->orWhere(fn ($q) => $q->whereNull('data_atto')->whereDate('decorrenza', '>=', $dal)));
        }
        if ($entrante !== null) {
            $query->where('anagrafica_entrante_id', $entrante->id);
        }
        if ($immobile !== null) {
            $query->where('immobile_id', $immobile->id);
        }

        return $query->orderByDesc('decorrenza')->get()->map(function (Subentro $s) use ($condominio) {
            $decorrenza = CarbonImmutable::parse($s->decorrenza->toDateString());
            // Decisione 1113: gli esercizi della solidarietà sono quelli dell'anno dell'atto, anche quando nei conti il passaggio vale dall'in corso. Dalla
            // data dell'atto anche il taglio della riserva («sorti prima del …») e il giorno da cui chi compra e chi vende rispondono in solido (art. 67):
            // 1130 (1), scettico della tappa 2, B6. La decorrenza resta per il conguaglio, che nei conti è di quel giorno.
            $atto = CarbonImmutable::parse($s->dataDellAtto()->toDateString());
            [$corrente, $precedente] = $this->frasi->esercizi($condominio, $atto);
            // Testi T4 della Fase 1-bis (beta.38): nella riserva il residuo di chi vende ha due parti. I contributi sorti prima
            // dell'atto sono l'arretrato su cui decide l'amministratore (art. 63 co. 4, decisione 28.2); quelli sorti dal giorno
            // dell'atto chi vende li deve da usufruttuario, e per quelli la solidarietà è certa (art. 67 ult. co.). Tutti
            // insieme, il «punto aperto» cresceva a ogni emissione. Nella vendita piena il residuo resta uno solo. «Sorti»: per
            // l'ordinaria la scadenza della rata; per la straordinaria la data della delibera (cantiere C6, decisione 25) — una
            // spesa deliberata quando chi vende era proprietario pieno è arretrato anche se la rata scade dopo l'atto.
            $riserva = $s->riservaUsufrutto();
            $coppia = $this->coppiaDellEntrante($s);
            $allAtto = $riserva ? $this->residuoAllAtto((int) $s->anagrafica_uscente_id, (int) $s->immobile_id, $atto->toDateString(), $coppia) : null;
            // Fuori dalla riserva la coppia toglie dal non pagato di ogni gestione; nella riserva il punto aperto resta com'è.
            $aperto = $allAtto === null ? $this->residuoAperto((int) $s->anagrafica_uscente_id, (int) $s->immobile_id, $coppia) : ['lordo' => $allAtto['prima'], 'netto' => $allAtto['prima'], 'coperto' => 0];
            $residuo = $aperto['netto'];
            $dopoLAtto = $allAtto['dopo'] ?? 0;
            $chiCompraNome = $s->entrante?->nome ?? 'chi è entrato';
            $unita = $s->immobile?->nome . ($s->immobile?->interno ? " (Int. {$s->immobile->interno})" : '');
            // Con sole quote ordinarie il criterio è la scadenza, e la frase dice quella; con una straordinaria fra le non
            // pagate dice «sorti», e in fondo il criterio.
            $criterio = $allAtto !== null && $allAtto['straordinarie'];
            $alGiorno = $atto->locale('it')->translatedFormat('j F Y');
            $primaDellAtto = $riserva ? ($criterio ? ' per contributi sorti prima del ' : ' con scadenza prima del ') . $alGiorno : '';

            $conLaCoppia = fn (int $lordo, int $coperto) => $this->parentesiDellaCoppia($lordo, $coperto, $chiCompraNome, $decorrenza->locale('it')->translatedFormat('j F Y'));
            $legate = $this->fraseDelleLegate($s, $chiCompraNome);
            $residuoFrase = $residuo > 0
                ? sprintf('a nome di %s risultano oggi %s non pagati su questa unità%s%s', $s->uscente?->nome ?? 'chi è uscito', MoneyHelper::format($residuo), $conLaCoppia($aperto['lordo'], $aperto['coperto']), $primaDellAtto)
                : sprintf('a nome di %s non risulta oggi nulla di non pagato su questa unità%s%s', $s->uscente?->nome ?? 'chi è uscito', $conLaCoppia($aperto['lordo'], $aperto['coperto']), $primaDellAtto);
            // Decisione 28.8 b (e 28.4): nella vendita della sola nuda proprietà — la rivendita dopo una riserva, o la nuda
            // proprietà nata da una costituzione — chi compra risponde dal giorno dell'atto anche con l'usufruttuario (art. 67
            // ult. co.). La nota nomina gli usufruttuari solo quando l'usufrutto grava con certezza sulla quota venduta; se no
            // dice «l'usufruttuario della quota acquistata», senza nomi: le righe non dicono su quale quota stia ciascun
            // usufrutto. Nella vendita piena l'usufruttuario non c'è, e il testo resta quello di sempre.
            // Gli usufruttuari al giorno dell'atto, da cui la frase dice che rispondono in solido, non alla decorrenza nei conti (il 01/01/2027
            // di un atto del 2026 bloccato, quando l'usufrutto può essere già finito).
            $usufruttuari = ! $riserva && $s->tipologia === 'nuda_proprietario' ? $this->usufruttuariAlla($s, $atto) : ['nomi' => [], 'certi' => false];
            $chiCompra = $s->entrante?->nome ?? 'chi è entrato';
            $conUsufruttuario = match (true) {
                $usufruttuari['nomi'] === [] => '',
                ! $usufruttuari['certi'] => sprintf(' Dal %s %s, nudo proprietario, risponde in solido con l\'usufruttuario della quota acquistata per i contributi di %s (art. 67 ult. co. disp. att. c.c.).', $alGiorno, $chiCompra, $unita),
                count($usufruttuari['nomi']) === 1 => sprintf(' Dal %s %s, nudo proprietario, e %s, usufruttuario, rispondono in solido per i contributi di %s (art. 67 ult. co. disp. att. c.c.).', $alGiorno, $chiCompra, $usufruttuari['nomi'][0], $unita),
                default => sprintf(' Dal %s %s, nudo proprietario, risponde in solido con gli usufruttuari %s per i contributi di %s (art. 67 ult. co. disp. att. c.c.).', $alGiorno, $chiCompra, $this->elenco($usufruttuari['nomi']), $unita),
            };
            // Decisione 28.8 a con la issue 58 (Coda 174, decisione 674): un saldo intestato all'unità, o a una pertinenza passata con
            // lo stesso atto, resta a chi ne era titolare il primo giorno del suo esercizio, salvo una scelta diversa nel piano rate:
            // «Nessuna quota è intestata a …» lo dice, con la forma delle frasi dello storico.
            $salvo = $this->frasi->saldiIntestatiAllUnita($this->frasi->immobiliDelPassaggio($s)) ? FrasiObbligati::saldiDellUnita(true) : '';
            $testo = $s->riservaUsufrutto() ? sprintf(
                'Dal %s %s, nudo proprietario, e %s, usufruttuario, rispondono in solido per i contributi di %s (art. 67 ult. co. disp. att. c.c.)%s. Se %s risponda anche di quelli non pagati da %s prima dell\'atto, negli esercizi %s e %s (art. 63 co. 4), la legge non lo dice: decide l\'amministratore. Nessuna quota è intestata %s per quel periodo%s: %s.%s%s',
                $alGiorno, $s->entrante?->nome ?? 'chi è entrato', $s->uscente?->nome ?? 'chi è uscito', $unita,
                match (true) {
                    $dopoLAtto > 0 => sprintf(': a nome di %s ne risultano oggi %s non pagati, %s%s', $s->uscente?->nome ?? 'chi è uscito', MoneyHelper::format($dopoLAtto), $criterio ? 'per contributi sorti da quel giorno in poi' : 'con scadenza da quel giorno in poi', $conLaCoppia($allAtto['dopo_lordo'], $allAtto['coperto'])),
                    // Le certe ci sono ma la coppia le ha già messe tutte a debito di chi compra: la nota lo dice, non tace.
                    ($allAtto['coperto'] ?? 0) > 0 => sprintf(': a nome di %s non ne risulta oggi nulla di non pagato, %s%s', $s->uscente?->nome ?? 'chi è uscito', $criterio ? 'per contributi sorti da quel giorno in poi' : 'con scadenza da quel giorno in poi', $conLaCoppia($allAtto['dopo_lordo'], $allAtto['coperto'])),
                    default => '',
                },
                $s->entrante?->nome ?? 'chi è entrato', $s->uscente?->nome ?? 'chi è uscito', $corrente, $precedente,
                FrasiObbligati::a($s->entrante?->nome ?? 'chi è entrato'), $salvo, $residuoFrase, $legate,
                ($criterio ? ' Per le spese straordinarie conta la data della delibera, per le altre la scadenza della rata.' : '')
                    . (($allAtto['senza_delibera'] ?? 0) > 0 ? sprintf(' Le spese straordinarie senza data della delibera (%s) sono contate prima dell\'atto.', MoneyHelper::format($allAtto['senza_delibera'])) : ''),
            ) : sprintf(
                '%s risponde in solido con %s per i contributi di %s relativi agli esercizi %s e %s (art. 63 co. 4 disp. att. c.c.). Nessuna quota è intestata %s per quel periodo%s: %s.%s Chi paga in forza della solidarietà ha regresso verso il venditore, salvo diverso accordo.%s',
                $s->entrante?->nome ?? 'Chi è entrato', $s->uscente?->nome ?? 'chi è uscito', $unita, $corrente, $precedente,
                FrasiObbligati::a($s->entrante?->nome ?? 'chi è entrato'), $salvo,
                $residuoFrase,
                $legate,
                $conUsufruttuario,
            );

            return [
                'subentro_id'   => (int) $s->id,
                'immobile'      => $unita,
                'uscente'       => $s->uscente?->nome,
                'entrante'      => $s->entrante?->nome,
                'decorrenza'    => $decorrenza->toDateString(),
                'esercizi'      => "{$corrente} e {$precedente}",
                'residuo_uscente_cents' => $residuo,
                'residuo_uscente_formattato' => MoneyHelper::format($residuo),
                'residuo_lordo_cents' => $aperto['lordo'],
                'coppia_cents' => array_sum($coppia),
                'testo'         => $testo,
                // La 1232 (2), a schema, per l'estratto conto: con la riserva di usufrutto resta il testo, che ha due periodi e due articoli.
                'schema'        => $riserva ? null : [
                    'titolo'   => ($s->immobile?->nome ?? 'L\'unità') . ': chi risponde anche per ' . ($s->tipo_passaggio === 'vendita' ? 'chi ha venduto' : 'chi è uscito'),
                    'riga'     => sprintf('Per il %s e il %s il condominio può chiedere a %s ciò che %s non ha pagato su questa unità (art. 63, co. 4, disp. att. c.c.)',
                        $precedente, $corrente, $chiCompra, $s->uscente?->nome ?? 'chi è uscito'),
                    'oggi'     => $residuo > 0 ? 'Oggi: ' . MoneyHelper::format($residuo) . ' non pagati' : 'Oggi: nulla di non pagato',
                    'dettaglio' => trim(trim($conLaCoppia($aperto['lordo'], $aperto['coperto'])), '()') ?: null,
                    'note'     => trim($legate . $conUsufruttuario) ?: null,
                    'regresso' => 'Chi paga per l\'altro se lo fa rendere, salvo accordi diversi nell\'atto.',
                ],
            ];
        })->values()->all();
    }

    /**
     * L'inizio della finestra di solidarietà: il primo giorno dell'esercizio **precedente** a quello aperto. Senza esercizi
     * aperti la finestra non taglia (si guarda tutto). Senza un precedente registrato lo si deduce, un anno prima di quello
     * aperto, come fa `FrasiObbligati::esercizi` per le frasi: la solidarietà dell'art. 63 co. 4 vale comunque, e una
     * vendita datata nell'anno prima ha la sua nota anche se quell'esercizio non è in banca dati (decisione 28.8 d).
     */
    private function inizioFinestra(Condominio $condominio): ?CarbonImmutable
    {
        $aperto = Esercizio::apertoPiuRecente((int) $condominio->id); // con due aperti, il più recente (Coda 646, decisione 707 (4))
        if ($aperto === null) {
            return null;
        }
        $precedente = Esercizio::where('condominio_id', $condominio->id)
            ->whereDate('data_fine', '<', $aperto->data_inizio->toDateString())
            ->orderByDesc('data_fine')->first();

        return $precedente !== null
            ? CarbonImmutable::parse($precedente->data_inizio->toDateString())
            : CarbonImmutable::parse($aperto->data_inizio->toDateString())->subYear();
    }

    /**
     * Gli usufruttuari dell'unità alla data dell'atto, per nome, e se l'usufrutto grava **con certezza** sulla quota venduta
     * (decisione 28.8 b). Le righe di titolarità non dicono su quale quota stia ciascun usufrutto: è certo solo quando le quote
     * degli usufrutti sommano quelle delle nude proprietà e c'è un solo usufruttuario (grava su tutte) o un solo nudo
     * proprietario, chi compra (tutte gravano sulla sua). Con due nudi proprietari e due usufruttuari, o con una nuda proprietà
     * senza il suo usufrutto registrato, la nota non nomina persone: non si tira a indovinare. Chi compra non è fra i nomi: non
     * risponde in solido con sé stesso.
     *
     * @return array{nomi: list<string>, certi: bool}
     */
    private function usufruttuariAlla(Subentro $s, CarbonImmutable $atto): array
    {
        if ($s->immobile === null) {
            return ['nomi' => [], 'certi' => false];
        }
        [$usufrutti, $nude] = $s->immobile->titolarita()->with('anagrafica')->whereIn('tipologia', ['usufruttuario', 'nuda_proprietario'])
            ->orderBy('anagrafica_immobile.id')->get()
            ->filter(fn (TitolaritaImmobile $t) => $t->inCorsoIl($atto))
            ->partition(fn (TitolaritaImmobile $t) => $t->tipologia === 'usufruttuario');
        $quoteTornano = abs((float) $usufrutti->sum(fn ($t) => (float) $t->quota) - (float) $nude->sum(fn ($t) => (float) $t->quota)) < 0.005;
        $unoSolo = $usufrutti->pluck('anagrafica_id')->unique()->count() === 1 || $nude->pluck('anagrafica_id')->unique()->count() === 1;

        return [
            'nomi' => $usufrutti->filter(fn (TitolaritaImmobile $t) => (int) $t->anagrafica_id !== (int) $s->anagrafica_entrante_id)
                ->map(fn (TitolaritaImmobile $t) => $t->anagrafica?->nome)->filter()->unique()->values()->all(),
            'certi' => $quoteTornano && $unoSolo,
        ];
    }

    private function elenco(array $nomi): string
    {
        if (count($nomi) <= 1) {
            return $nomi[0] ?? '';
        }
        $ultimo = array_pop($nomi);

        return implode(', ', $nomi) . ' e ' . $ultimo;
    }

    /**
     * La coppia del conguaglio di questo passaggio che sta ancora nel Wallet, per gestione: ciò che la vendita ha già messo a debito di chi
     * compra (Coda 172). Le righe di `saldi` che `RegistraSubentroAction::scriviCoppie` ha scritto: il `subentro_id` è quello del padre
     * anche per il box, l'`immobile_id` quello della riga, la persona chi compra e la cifra positiva (un debito). Una riga assorbita da un
     * piano (`is_applicato`) non conta: il credito di chi esce è diventato una quota di quel piano (decisione 86.3, vedi la classe). Una
     * riga a credito di chi compra (un'entrata che nei suoi giorni supera la spesa) non è un debito da togliere. Senza coppia (la
     * rinuncia al conguaglio, il conguaglio annullato) l'elenco è vuoto e la nota resta lorda.
     *
     * @return array<int, int> gestione_id => centesimi
     */
    private function coppiaDellEntrante(Subentro $s): array
    {
        return DB::table('saldi')
            ->where('subentro_id', $s->capo()->id)
            ->where('anagrafica_id', $s->anagrafica_entrante_id)
            ->where('immobile_id', $s->immobile_id)
            ->where('saldo_iniziale', '>', 0)
            ->where('is_applicato', false)
            ->selectRaw('gestione_id, SUM(saldo_iniziale) as coppia')->groupBy('gestione_id')
            ->pluck('coppia', 'gestione_id')->map(fn ($c) => (int) $c)->all();
    }

    /**
     * Le righe del Wallet legate a questo passaggio (1.11.0-beta.53), a chi compra e sull'unità della nota, ancora nel Wallet (`is_applicato`
     * falso): dette a parte, con la loro somma e il verso, perché non entrano nel netto. « Elsa ha inoltre a suo debito € 60,16 con un saldo
     * scritto a mano per lo stesso passaggio.», o con più righe «con saldi scritti a mano»; a credito «a suo credito». Vuota senza righe, o se
     * le righe sommano zero.
     */
    private function fraseDelleLegate(Subentro $s, string $chiCompra): string
    {
        $righe = DB::table('saldi')
            ->where('passaggio_id', $s->capo()->id)
            ->where('anagrafica_id', $s->anagrafica_entrante_id)
            ->where('immobile_id', $s->immobile_id)
            ->where('is_applicato', false)
            ->where('saldo_iniziale', '!=', 0)
            ->pluck('saldo_iniziale')->map(fn ($c) => (int) $c);
        $somma = (int) $righe->sum();
        if ($somma === 0) {
            return '';
        }

        return sprintf(' %s ha inoltre a suo %s %s con %s per lo stesso passaggio.', $chiCompra, $somma < 0 ? 'credito' : 'debito', MoneyHelper::format(abs($somma)),
            $righe->count() > 1 ? 'saldi scritti a mano' : 'un saldo scritto a mano');
    }

    /**
     * «(€ 1.200,00 nelle rate, di cui € 805,48 già a debito di Elsa con il conguaglio del 1 maggio 2026)»; se la coppia copre tutto il non
     * pagato, «(€ 500,00 nelle rate, tutte già a debito di Elsa con il conguaglio del …)». Vuota se la coppia non ha tolto niente: la
     * nota non dice una coppia che non c'è o che non tocca questa cifra.
     */
    private function parentesiDellaCoppia(int $lordo, int $coperto, string $chiCompra, string $alGiorno): string
    {
        if ($coperto <= 0) {
            return '';
        }

        return $coperto >= $lordo
            ? sprintf(' (%s nelle rate, tutte già a debito di %s con il conguaglio del %s)', MoneyHelper::format($lordo), $chiCompra, $alGiorno)
            : sprintf(' (%s nelle rate, di cui %s già a debito di %s con il conguaglio del %s)', MoneyHelper::format($lordo), MoneyHelper::format($coperto), $chiCompra, $alGiorno);
    }

    /**
     * Il non pagato a nome di chi è uscito sull'unità: quote emesse con importo > pagato, gestione per gestione. Da ogni gestione si toglie
     * la sua coppia, e mai oltre il non pagato di quella gestione (il credito di una non copre il debito di un'altra, decisione 30.11).
     *
     * @param array<int, int> $coppia gestione_id => centesimi, la coppia ancora nel Wallet
     * @return array{lordo: int, netto: int, coperto: int}
     */
    private function residuoAperto(int $anagraficaId, int $immobileId, array $coppia = []): array
    {
        $perGestione = $this->nonPagate($anagraficaId, $immobileId)
            ->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->selectRaw('piani_rate.gestione_id as gestione_id, COALESCE(SUM(rate_quote.importo - rate_quote.importo_pagato), 0) as residuo')
            ->groupBy('piani_rate.gestione_id')
            ->pluck('residuo', 'gestione_id');

        $lordo = 0;
        $coperto = 0;
        foreach ($perGestione as $gestioneId => $residuo) {
            $lordo += (int) $residuo;
            $coperto += min((int) $residuo, (int) ($coppia[(int) $gestioneId] ?? 0));
        }

        return ['lordo' => $lordo, 'netto' => $lordo - $coperto, 'coperto' => $coperto];
    }

    /**
     * Lo stesso residuo nella riserva d'usufrutto, diviso al giorno dell'atto (testi T4 e cantiere C6): prima c'è l'arretrato
     * di chi vende, su cui decide l'amministratore (art. 63 co. 4, decisione 28.2); dal giorno dell'atto, i contributi che
     * deve da usufruttuario, in solido con il nudo proprietario (art. 67 ult. co.). Le quote ordinarie si dividono per
     * scadenza della rata. Quelle dei piani straordinari — la natura la dice la gestione (decisione 11), come in
     * `CompetenzaDelPiano` — per **data della delibera** (`piani_rate.data_delibera_assemblea`, decisione 25): una spesa
     * deliberata quando chi vende era proprietario pieno è sua anche se la rata scade dopo l'atto. Senza la data della
     * delibera la quota va con l'arretrato: la lettura prudente, su cui decide l'amministratore, e la nota lo dice. La
     * competenza dichiarata sulla fattura (decisione 26) qui non si legge: la nota non divide una rata per giorni.
     *
     * La coppia (Coda 172) toglie solo dalle certe, gestione per gestione, e mai dal punto aperto: l'arretrato dell'art. 63 co. 4 resta
     * quello che chi vende deve, e su cui decide l'amministratore. La coppia non dice a quale piano appartiene: se la gestione ha quote
     * certe, la si toglie da quelle. `dopo_lordo` è il non pagato delle certe prima della coppia, `dopo` quello dopo, `coperto` ciò che la
     * coppia ne ha tolto.
     *
     * @param array<int, int> $coppia gestione_id => centesimi, la coppia ancora nel Wallet
     * @return array{prima: int, dopo: int, dopo_lordo: int, coperto: int, straordinarie: bool, senza_delibera: int} in centesimi
     */
    private function residuoAllAtto(int $anagraficaId, int $immobileId, string $giorno, array $coppia = []): array
    {
        $esito = ['prima' => 0, 'dopo' => 0, 'dopo_lordo' => 0, 'coperto' => 0, 'straordinarie' => false, 'senza_delibera' => 0];
        $certe = [];
        $righe = $this->nonPagate($anagraficaId, $immobileId)
            ->join('piani_rate', 'piani_rate.id', '=', 'rate.piano_rate_id')
            ->leftJoin('gestioni', 'gestioni.id', '=', 'piani_rate.gestione_id')
            ->get(['rate.data_scadenza', 'piani_rate.data_delibera_assemblea', 'piani_rate.gestione_id', 'gestioni.tipo as natura', DB::raw('rate_quote.importo - rate_quote.importo_pagato as residuo')]);
        foreach ($righe as $r) {
            $residuo = (int) $r->residuo;
            $straordinaria = NaturaGestione::daStringa($r->natura) === NaturaGestione::Straordinaria;
            $delibera = $r->data_delibera_assemblea ? substr((string) $r->data_delibera_assemblea, 0, 10) : null;
            $dopo = $straordinaria ? ($delibera !== null && $delibera >= $giorno) : substr((string) $r->data_scadenza, 0, 10) >= $giorno;
            if ($dopo) {
                $certe[(int) $r->gestione_id] = ($certe[(int) $r->gestione_id] ?? 0) + $residuo;
            } else {
                $esito['prima'] += $residuo;
            }
            $esito['straordinarie'] = $esito['straordinarie'] || $straordinaria;
            if ($straordinaria && $delibera === null) {
                $esito['senza_delibera'] += $residuo;
            }
        }
        foreach ($certe as $gestioneId => $lordo) {
            $esito['dopo_lordo'] += $lordo;
            $esito['coperto'] += min($lordo, (int) ($coppia[$gestioneId] ?? 0));
        }
        $esito['dopo'] = $esito['dopo_lordo'] - $esito['coperto'];

        return $esito;
    }

    /** Le quote emesse a nome di chi è uscito sull'unità con un residuo da pagare: la base dei due conti qui sopra. */
    private function nonPagate(int $anagraficaId, int $immobileId): \Illuminate\Database\Query\Builder
    {
        return DB::table('rate_quote')
            ->join('rate', 'rate.id', '=', 'rate_quote.rata_id')
            ->where('rate_quote.anagrafica_id', $anagraficaId)
            ->where('rate_quote.immobile_id', $immobileId)
            // Decisione 34 (1.11.0-beta.42): emessa è la rata a giornale.
            ->whereExists(\App\Models\Gestionale\Rata::aGiornale())
            ->where('rate_quote.stato', '!=', 'annullata')
            ->whereRaw('rate_quote.importo > rate_quote.importo_pagato')
            ->where('rate_quote.importo', '>', 0);
    }
}
