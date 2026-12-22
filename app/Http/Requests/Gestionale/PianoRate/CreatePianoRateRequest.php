<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Http\Requests\Gestionale\PianoRate;

use App\Http\Requests\Gestionale\PianoConto\Conto\ImportoSenzaSegno;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePianoRateRequest extends FormRequest
{
    /**
     * «Urgenza» dalla scheda «Dalle voci del preventivo» di una gestione straordinaria (Coda 688): si accetta, con il motivo e **il giorno dei lavori**
     * («Lavori ordinati il …», `giorno_dei_lavori`), che decide chi paga. Con `false` la scelta si rifiuta con {@see URGENZA_SOLO_DALLE_FATTURE}, com'era
     * prima della Coda 688. Il giorno si chiede anche sulla scheda delle fatture, dove la fattura senza periodo lo prende dal piano.
     */
    public const URGENZA_DALLE_VOCI = true;

    public const URGENZA_SOLO_DALLE_FATTURE = 'Con l\'urgenza il piano si fa dalla scheda delle fatture.';

    /** La delibera scelta con «Scegli la delibera», risolta nel condominio dell'indirizzo (R18 del progetto delle assemblee); `null` senza. */
    private ?\App\Models\Assemblee\Delibera $delibera = null;

    /**
     * Coda 743: il ripianamento del debito ereditato chiesto con il piano (il compito «Deficit da recuperare»), già controllato: la proposta, la cifra in
     * centesimi e la tabella. `null` senza.
     *
     * @var ?array{proposta: array<string, mixed>, importo: int, tabella_id: int}
     */
    private ?array $ripianamento = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * «Scegli la delibera» nello Scudo legale (§1.4 del progetto delle assemblee, decisione 502): con una delibera scelta, «Deliberata il» viene dalla
     * riunione, non da un campo scritto a mano. La delibera è del condominio dell'indirizzo, o la richiesta è un 404 (R18). Con «Urgenza» la delibera non
     * c'è: non si legge. Il server accetta ancora la data scritta senza delibera (le importazioni e le prove la usano): la pagina la manda solo con la
     * delibera.
     */
    protected function prepareForValidation(): void
    {
        // Un elenco al posto del numero non è una delibera: lo ferma la regola `integer`.
        if (! $this->filled('delibera_id') || $this->input('tipo_autorizzazione') === 'urgenza' || ! is_scalar($this->input('delibera_id')) || ! ctype_digit((string) $this->input('delibera_id'))) {
            return;
        }
        // Il permesso prima di tutto: chi non gestisce le assemblee riceve 403, non gli errori del modulo né un 404 sulla delibera.
        \Illuminate\Support\Facades\Gate::allowIf(\App\Services\Assemblee\AccessoAlleAssemblee::gestisce($this->user()), __('errors.403_message'));
        $condominio = \App\Models\Condominio::query()->findOrFail($this->idDelCondominio());
        /** @var \App\Models\Assemblee\Delibera $delibera */
        $delibera = \App\Services\Assemblee\SchedaDelCondominio::risolvi($condominio, 'delibera', (int) $this->input('delibera_id'));
        $this->delibera = $delibera;
        $this->merge(['data_delibera_assemblea' => $delibera->deliberata_il?->format('Y-m-d')]);
    }

    /** La delibera scelta, già risolta nel condominio; `null` senza, o con «Urgenza». */
    public function delibera(): ?\App\Models\Assemblee\Delibera
    {
        return $this->delibera;
    }

    /** Coda 743: il ripianamento del debito ereditato, controllato; `null` senza. @return ?array{proposta: array<string, mixed>, importo: int, tabella_id: int} */
    public function ripianamento(): ?array
    {
        return $this->ripianamento;
    }

    /** La natura della gestione scelta: `gestioni.tipo`, non `piani_rate.tipo` (decisione 11). */
    public function gestioneStraordinaria(): bool
    {
        $id = $this->input('gestione_id');

        // Rilievo T-J del terzo giro: solo una gestione del condominio dell'indirizzo; di un'altra non si legge nemmeno la natura.
        return $id !== null && \App\Models\Gestione::where('condominio_id', $this->idDelCondominio())->whereKey($id)->value('tipo') === 'straordinaria';
    }

    public function messages(): array
    {
        // Coda 686 (b): ogni messaggio in parole semplici, senza il nome tecnico di un campo (`ParoleDelPiano`); qui quelli che dipendono dalla richiesta.
        return array_merge(ParoleDelPiano::messaggi(), [
            // La coda su «Urgenza» solo dove quella scelta esiste a video: il carrello del piano straordinario (verifica S6, R4), e dalla Coda 688 il riquadro
            // «La delibera, o l'urgenza» delle due schede, con il giorno dei lavori.
            'data_delibera_assemblea.required' => 'Indica la data della delibera dell\'assemblea: su una gestione straordinaria è il giorno che decide chi paga (art. 63 disp. att. c.c.).'
                . ($this->input('tipo') === 'straordinario' || self::URGENZA_DALLE_VOCI ? ' Con un intervento d\'urgenza scegli «Urgenza» e scrivi il giorno dei lavori.' : ''),
            // Coda 688: il giorno dei lavori urgenti, sulle due schede, che decide chi paga.
            'giorno_dei_lavori.required' => 'Scrivi il giorno dei lavori urgenti: decide chi paga, chi era titolare dell\'unità quel giorno.',
            'giorno_dei_lavori.date_format' => 'Scegli il giorno dei lavori urgenti.',
            // Con la delibera scelta la motivazione è una nota facoltativa; senza, o con «Urgenza», resta obbligatoria come prima.
            'motivazione_autorizzazione.required' => ParoleDelPiano::messaggi()['motivazione_autorizzazione.required_if'],
            'competenze_capitoli.*.tratti.*.dal.required' => 'Ogni tratto di competenza vuole la data di inizio.',
            'competenze_capitoli.*.tratti.*.al.required' => 'Ogni tratto di competenza vuole la data di fine.',
            // Coda 743: senza il ripianamento del debito ereditato lo straordinario vuole almeno una fattura, come prima.
            'fatture_config.required' => ParoleDelPiano::messaggi()['fatture_config.required_if'],
            'ripianamento.tabella_id.required_with' => 'Scegli la tabella con cui dividere il debito ereditato.',
            'ripianamento.tabella_id.exists' => 'Scegli una tabella attiva di questo condominio.',
            'ripianamento.importo.required_with' => 'Scrivi quanto del debito ereditato mettere a rate.',
        ]);
    }

    /**
     * N4: la frase per una fattura che «Spese fuori preventivo» non mette a rate, con le regole del suo carrello (`CarrelloDelloStraordinario::righe()`, 1a e
     * 1b); null se la mette a rate, o se la fattura non dice niente di sé (né righe su una voce né coperture: decide il motore, come prima).
     * - una fattura corrente con le righe sulle voci del preventivo e nessuna riga «Fuori preventivo» o addebitata a una sola unità: l'altra scheda;
     * - una pregressa coperta in un altro modo (il fondo di riserva, la rata 0) e senza una copertura per sopravvenienza.
     */
    private function fuoriDalloStraordinario(\App\Models\Gestionale\FatturaPassiva $f): ?string
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        if ($f->is_pregresso) {
            $coperture = $db->table('fattura_coperture')->where('fattura_passiva_id', $f->id)->pluck('tipo_copertura')->unique()->all();

            return $coperture === [] || in_array('sopravvenienza', $coperture, true) ? null
                : "La fattura n. {$f->numero_documento} è una pregressa già coperta in un altro modo (il fondo di riserva o la rata 0), senza una copertura per "
                    . 'sopravvenienza: non si mette a rate con «Spese fuori preventivo». Toglila dal carrello.';
        }
        $righe = $db->table('righe_fattura')->leftJoin('conti', 'conti.id', '=', 'righe_fattura.conto_id')->where('righe_fattura.fattura_passiva_id', $f->id)
            ->orderBy('righe_fattura.id')->get(['righe_fattura.is_sopravvenienza', 'righe_fattura.immobile_id', 'conti.nome as voce']);
        $voce = $righe->whereNotNull('voce')->first()?->voce;
        if ($voce === null || $righe->contains(fn ($r) => (bool) $r->is_sopravvenienza || $r->immobile_id !== null)) {
            return null;
        }
        // Coda 742: una riga su una voce che nel preventivo vale € 0 si mette a rate qui, come una riga «Fuori preventivo»; non se la copre il fondo di riserva.
        if (\App\Services\Gestionale\VoceFuoriDalPreventivo::idDaOffrire((int) $f->id) !== []) {
            return null;
        }
        $dalFondo = collect(\App\Services\Gestionale\VoceFuoriDalPreventivo::fuoriDalCarrello((int) $f->id))->firstWhere('perche', 'fondo');
        if ($dalFondo !== null) {
            return $dalFondo['sparito']
                ? "La fattura n. {$f->numero_documento} è sulla voce «{$dalFondo['voce']}», che non è nel preventivo, con la copertura di un fondo che non c'è più: "
                    . 'toglila dal carrello, storna la fattura e registrala di nuovo.'
                : "La fattura n. {$f->numero_documento} è sulla voce «{$dalFondo['voce']}», che non è nel preventivo, e la spesa la copre "
                    . ($dalFondo['fondo'] !== null ? "il fondo «{$dalFondo['fondo']}»" : 'il fondo di riserva') . ': non si mette a rate. Toglila dal carrello.';
        }

        return "La fattura n. {$f->numero_documento} è sulla voce «{$voce}», senza righe «Fuori preventivo»: si mette a rate con «Dalle voci del preventivo», "
            . 'non con «Spese fuori preventivo». Toglila dal carrello.';
    }

    /** Coda 686 (b): il nome a video di ogni campo, per le frasi delle regole generiche. */
    public function attributes(): array
    {
        return ParoleDelPiano::ATTRIBUTI;
    }

    /**
     * I tratti di competenza per voce (B2, S6): ognuno con `al ≥ dal`, tutti dentro l'esercizio del piano,
     * in ordine e **senza un giorno in comune** — «01/01–15/04» e «15/04–31/12» condividono il 15 aprile e
     * `InsiemePeriodi` li rifiuta; qui lo si dice con un 422 sulla voce, non con un 500 alla generazione.
     * Il motore non interseca i tratti con l'esercizio: la validazione è l'unico presidio.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $esercizio = $this->route('esercizio');
            $inizio = $esercizio?->data_inizio ? substr((string) $esercizio->data_inizio, 0, 10) : null;
            $fine = $esercizio?->data_fine ? substr((string) $esercizio->data_fine, 0, 10) : null;
            // Una stagione a cavallo di due esercizi (Coda 984, scettico M5): i tratti possono arrivare fino alla fine della stagione, e per il piano di un esercizio
            // dopo il primo cominciare con la stagione. Il motore porta fino a lì il tratto che si ferma al confine dell'esercizio.
            $perStagione = false;
            $gestioneId = $this->input('gestione_id');
            if ($esercizio !== null && is_numeric($gestioneId)) {
                $gestione = \App\Models\Gestione::where('condominio_id', $this->idDelCondominio())->whereKey($gestioneId)->first();
                $stagione = $gestione === null ? null : \App\Services\Riparto\StagioneDelPiano::riconosci($gestione, $esercizio);
                if ($stagione !== null && $inizio !== null && $fine !== null && $stagione['periodo']->dal->toDateString() <= $fine && $stagione['periodo']->al->toDateString() >= $inizio) {
                    $inizio = min($inizio, $stagione['periodo']->dal->toDateString());
                    $fine = max($fine, $stagione['periodo']->al->toDateString());
                    $perStagione = true;
                }
            }

            // Sullo straordinario la competenza è il giorno della delibera, o quella dichiarata sulla fattura
            // (decisioni 12 e 20): le voci non hanno un periodo proprio, e i tratti si rifiutano invece di
            // scriverli e ignorarli (verifica S6, R1).
            if ($this->input('competenze_capitoli', []) !== [] && $this->gestioneStraordinaria()) {
                $validator->errors()->add('competenze_capitoli', 'Su una gestione straordinaria la competenza è il giorno della delibera dell\'assemblea, o quella dichiarata sulla fattura: le voci di spesa non hanno un periodo proprio.');
            }

            // Una lista che non è una lista (una richiesta costruita a mano) la rifiutano le regole del campo, con il loro messaggio: qui non si legge.
            $competenze = $this->input('competenze_capitoli', []);
            foreach (is_array($competenze) ? $competenze : [] as $i => $voce) {
                if (! is_array($voce) || ! is_array($voce['tratti'] ?? [])) {
                    continue;
                }
                $tratti = collect($voce['tratti'] ?? [])
                    ->filter(fn ($t) => is_array($t))
                    ->map(fn ($t) => ['dal' => substr((string) ($t['dal'] ?? ''), 0, 10), 'al' => substr((string) ($t['al'] ?? ''), 0, 10)])
                    ->filter(fn ($t) => $t['dal'] !== '' && $t['al'] !== '')
                    ->sortBy('dal')->values();
                $precedente = null;
                foreach ($tratti as $t) {
                    if ($t['al'] < $t['dal']) {
                        $validator->errors()->add("competenze_capitoli.{$i}", 'In un tratto di competenza la fine non può precedere l\'inizio.');
                        break;
                    }
                    if ($inizio !== null && $fine !== null && ($t['dal'] < $inizio || $t['al'] > $fine)) {
                        $validator->errors()->add("competenze_capitoli.{$i}", sprintf($perStagione ? 'I tratti di competenza devono stare dentro la stagione (%s – %s).' : 'I tratti di competenza devono stare dentro l\'esercizio (%s – %s): il piano conta i giorni di quell\'anno, non di un altro.', $this->giorno($inizio), $this->giorno($fine)));
                        break;
                    }
                    if ($precedente !== null && $t['dal'] <= $precedente) {
                        $validator->errors()->add("competenze_capitoli.{$i}", sprintf('Due tratti di competenza non possono avere un giorno in comune: il tratto che comincia il %s si sovrappone a quello che finisce il %s. Chiudi il primo il giorno prima.', $this->giorno($t['dal']), $this->giorno($precedente)));
                        break;
                    }
                    $precedente = $t['al'];
                }
            }

            // L'importo che il piano forza su una voce si scrive senza il segno, come quello della voce: lo decide il tipo. Una configurazione che
            // non è una lista, o una riga già in errore, la rifiutano le regole del campo.
            $configurazione = $this->input('capitoli_config');
            foreach (is_array($configurazione) ? $configurazione : [] as $i => $conf) {
                if (is_array($conf) && ImportoSenzaSegno::eNegativo($conf['importo'] ?? null)) {
                    ImportoSenzaSegno::rifiuta($validator, "capitoli_config.{$i}.importo", ImportoSenzaSegno::PER_IL_PIANO);
                }
            }

            $this->guardiaSpeseNegative($validator);
            $this->guardiaFattureRettificate($validator);
            $this->guardiaImportoDelleFatture($validator);
            $this->guardiaDelRipianamento($validator);
            $this->guardiaVociAZeroNeiPianiDelleFatture($validator);
        });
    }

    /**
     * Coda 742, l'altro verso: una voce che nel preventivo vale € 0 e che un piano delle fatture mette già a rate (la fattura nel carrello di «Spese fuori
     * preventivo») non si chiede anche «Dalle voci» con una cifra, né il capitolo che la contiene: la stessa spesa due volte. La pagina la spegne (la
     * copertura della voce conta il piano delle fatture); una richiesta fatta a mano, o una scheda aperta prima, passava. Una riga con l'importo vuoto chiede
     * l'importo della voce, cioè zero.
     */
    private function guardiaVociAZeroNeiPianiDelleFatture($validator): void
    {
        $configurazione = $this->input('capitoli_config');
        if ($this->input('tipo') === 'straordinario' || ! is_array($configurazione)) {
            return;
        }
        foreach ($configurazione as $i => $conf) {
            if (! is_array($conf) || empty($conf['id']) || ! is_numeric($conf['id']) || $validator->errors()->has("capitoli_config.{$i}.id")
                || $validator->errors()->has("capitoli_config.{$i}.importo")) {
                continue;
            }
            $importo = $conf['importo'] ?? null;
            if (! is_string($importo) || trim($importo) === '' || \App\Helpers\MoneyHelper::toCents($importo) <= 0) {
                continue;
            }
            // La voce stessa, o un capitolo con una voce a € 0 sotto di lui: il motore dà la cifra del capitolo anche a lei.
            $piani = \App\Services\Gestionale\VoceFuoriDalPreventivo::pianiDelleFattureSulConto((int) $conf['id']);
            if ($piani === []) {
                continue;
            }
            $conto = (string) \App\Models\Gestionale\Conto::whereKey((int) $conf['id'])->value('nome');
            $primo = $piani[0];
            $validator->errors()->add("capitoli_config.{$i}.importo", \App\Services\Gestionale\VoceFuoriDalPreventivo::fraseDalleVoci($conto, $primo));
        }
    }

    /**
     * Coda 166 (1.12.0-beta.14): l'importo di una fattura **senza note collegate** è più di zero e al massimo quanto ne resta da mettere
     * a rate. Il numero è quello del carrello (`CarrelloDelloStraordinario::righe()`: il documento, meno quello che altri piani in bozza
     * o approvati ne chiedono già), lo stesso che la pagina propone accanto alla fattura. Prima l'importo era libero: una richiesta
     * fatta a mano metteva a rate € 5.000,00 di una fattura da € 3.000,00, e lo zero voleva dire «tutto» per il motore e «niente» per
     * il carrello, che la offriva di nuovo intera a un secondo piano.
     *
     * Le fatture con una nota collegata le guarda `guardiaFattureRettificate()` (il tetto sul netto, e lo zero che vuol dire «il
     * netto»); una fattura che il carrello non offre la rifiutano le regole del campo (`fuoriDalloStraordinario`, la gestione):
     * qui si salta.
     */
    private function guardiaImportoDelleFatture($validator): void
    {
        $fatture = $this->input('fatture_config', []);
        $gestioneId = $this->input('gestione_id');
        if (! is_array($fatture) || $fatture === [] || ! is_numeric($gestioneId)) {
            return;
        }

        $carrello = null;
        foreach ($fatture as $i => $conf) {
            if (! is_array($conf) || empty($conf['id']) || $validator->errors()->has("fatture_config.{$i}.id") || $validator->errors()->has("fatture_config.{$i}.importo")) {
                continue;
            }
            $f = \App\Models\Gestionale\FatturaPassiva::where('condominio_id', $this->idDelCondominio())->find($conf['id']);
            if ($f === null || $f->nettoNoteCollegate() !== null) {
                continue;
            }
            $carrello ??= collect(app(\App\Services\Gestionale\CarrelloDelloStraordinario::class)->righe($this->idDelCondominio(), (int) $gestioneId, null))->keyBy('id');
            $riga = $carrello->get((int) $f->id);
            if ($riga === null) {
                continue;
            }

            $importo = \App\Helpers\MoneyHelper::toCents($conf['importo'] ?? '');
            // Una spesa che una chiusura ha già portato nel nuovo esercizio non si mette a rate un'altra volta (tappa 4a, 3.8): la frase dice l'anno.
            if ($riga['portata'] > 0 && ($riga['residuo'] <= 0 || $importo > $riga['residuo'])) {
                $validator->errors()->add("fatture_config.{$i}.importo", "La fattura n. {$f->numero_documento} ha già "
                    . \App\Helpers\MoneyHelper::format($riga['portata']) . ' riportati ' . $riga['portata_frase'] . ': '
                    . ($riga['residuo'] <= 0 ? 'non resta niente da mettere a rate.' : 'metti al massimo ' . \App\Helpers\MoneyHelper::format($riga['residuo']) . '.'));
            } elseif ($importo <= 0) {
                $validator->errors()->add("fatture_config.{$i}.importo", ParoleDelPiano::importoFatturaAZero((string) $f->numero_documento, $riga['residuo']));
            } elseif ($importo > $riga['residuo']) {
                $validator->errors()->add("fatture_config.{$i}.importo", ParoleDelPiano::importoFatturaOltre((string) $f->numero_documento, $riga['netto'], $riga['gia'], $riga['residuo']));
            }
        }
    }

    /**
     * Coda 743 (decisione 655): il ripianamento del debito ereditato con il piano. Il compito è un deficit aperto del condominio, con una pregressa ancora a
     * carico delle passate gestioni; il piano è uno straordinario nell'esercizio della pregressa (altrove il programma si ferma e dice dove,
     * `RipianamentoDelDeficit::altrove`) e sulla sua gestione (la spesa e le rate nello stesso conguaglio); la cifra è fra zero e il massimo, il minore fra lo
     * scoperto di oggi e quella parte (`RipianamentoDelDeficit::fraseDelMassimo`); la pregressa non sta anche nel carrello. Controllato, il ripianamento resta
     * qui per il salvataggio ({@see ripianamento()}).
     */
    private function guardiaDelRipianamento($validator): void
    {
        $dati = $this->input('ripianamento');
        if (! is_array($dati) || $dati === [] || $validator->errors()->hasAny(['ripianamento', 'ripianamento.compito_id', 'ripianamento.importo', 'ripianamento.tabella_id'])) {
            return;
        }
        if ($this->input('tipo') !== 'straordinario') {
            $validator->errors()->add('ripianamento', 'Il debito ereditato si mette a rate con «Spese fuori preventivo».');

            return;
        }
        $esercizioId = (int) ($this->route('esercizio')?->id ?? $this->route('esercizio'));
        $proposta = \App\Services\Gestionale\RipianamentoDelDeficit::proposta($this->idDelCondominio(), (int) $dati['compito_id'], $esercizioId);
        if ($proposta === null) {
            // Con più debiti ereditati la parte di questo debito può averla presa il compito di un altro: la frase dice quale.
            $validator->errors()->add('ripianamento.compito_id', \App\Services\Gestionale\RipianamentoDelDeficit::fraseSenzaProposta($this->idDelCondominio(), (int) $dati['compito_id']));

            return;
        }
        if ($proposta['altrove'] !== null) {
            $validator->errors()->add('ripianamento', $proposta['altrove']);

            return;
        }
        if ((int) $this->input('gestione_id') !== $proposta['gestione_id']) {
            $validator->errors()->add('gestione_id', 'Il debito verso ' . $proposta['fornitore'] . ' è sulla gestione «' . $proposta['gestione'] . '»: il piano del ripianamento si fa su quella gestione.');

            return;
        }
        $importo = \App\Helpers\MoneyHelper::toCents((string) $dati['importo']);
        if ($importo <= 0) {
            $validator->errors()->add('ripianamento.importo', 'Scrivi quanto del debito ereditato mettere a rate.');

            return;
        }
        if ($importo > $proposta['massimo']) {
            $validator->errors()->add('ripianamento.importo', \App\Services\Gestionale\RipianamentoDelDeficit::fraseDelMassimo($proposta));

            return;
        }
        $nelCarrello = array_map(fn ($c) => is_array($c) ? (int) ($c['id'] ?? 0) : 0, (array) $this->input('fatture_config', []));
        foreach ($proposta['fatture'] as $f) {
            if (in_array($f['id'], $nelCarrello, true)) {
                $validator->errors()->add('ripianamento', "La fattura n. {$f['numero']} è già nel ripianamento del debito ereditato: toglila dal carrello.");

                return;
            }
        }
        $this->ripianamento = ['proposta' => $proposta, 'importo' => $importo, 'tabella_id' => (int) $dati['tabella_id']];
    }

    /**
     * Una voce di spesa scritta con il meno (dato delle versioni fino alla 1.11.0-beta.51) non entra in un piano nuovo con una cifra: il motore la
     * addebita in positivo, e se un piano la tiene già la addebiterebbe una seconda volta. Il selettore della creazione la spegne; una richiesta che
     * la porta lo stesso con un importo si rifiuta sul campo della riga, nominando la voce, e i piani che la addebitano se ce ne sono (`VoceDiSpesaNegativa`).
     * Vale anche per un sottoconto, che il fermo del piano su una copia positiva non vede.
     *
     * Una riga con l'importo vuoto non si rifiuta qui: la copia è l'importo della voce, negativo, e la ferma il fermo del piano. Una riga a zero
     * neppure, e il piano nasce con la copia a zero: non addebita la voce, e `VoceDiSpesaNegativa::pianiPerVoce` non lo conta.
     * Una riga il cui id è già rifiutato (fuori dal condominio, inesistente) si salta: questa regola non legge quella voce e non ne dice il nome.
     */
    private function guardiaSpeseNegative($validator): void
    {
        $configurazione = $this->input('capitoli_config');
        if ($this->input('tipo') === 'straordinario' || ! is_array($configurazione)) {
            return;
        }

        $condominioId = $this->idDelCondominio();
        foreach ($configurazione as $i => $conf) {
            if (! is_array($conf) || empty($conf['id']) || $validator->errors()->has("capitoli_config.{$i}.id") || $validator->errors()->has("capitoli_config.{$i}.importo")) {
                continue;
            }
            $importo = $conf['importo'] ?? null;
            if (! is_string($importo) || trim($importo) === '' || \App\Helpers\MoneyHelper::toCents($importo) <= 0) {
                continue;
            }

            $voce = \App\Models\Gestionale\Conto::whereKey($conf['id'])
                ->whereIn('piano_conto_id', fn ($q) => $q->select('id')->from('piani_conti')->where('condominio_id', $condominioId))
                ->with('pianoConto')
                ->first();
            if ($voce === null || ! \App\Models\Gestionale\Conto::eSpesaNegativa((string) $voce->tipo, (int) $voce->importo)) {
                continue;
            }

            $gestioneId = (int) ($voce->pianoConto?->gestione_id ?? 0);
            $piani = \App\Services\Riparto\VoceDiSpesaNegativa::pianiPerVoce([(int) $voce->id], $gestioneId)[(int) $voce->id] ?? [];
            $bloccano = \App\Models\Gestionale\Conto::pianiCheBloccanoLaVoce([(int) $voce->id])[(int) $voce->id] ?? [];
            $terzoLivello = \App\Services\Riparto\VoceDiSpesaNegativa::alTerzoLivello([(int) $voce->id]) !== [];
            $validator->errors()->add("capitoli_config.{$i}.importo", \App\Services\Riparto\VoceDiSpesaNegativa::rifiuto((string) $voce->nome, (int) $voce->importo, $piani, $bloccano, $terzoLivello));
        }
    }

    /**
     * Coda 165 (1.11.0-beta.36): una fattura rettificata da una nota del fornitore collegata non si mette in un piano per
     * più di quanto ne resta — il netto (`NettoNoteCollegate`), meno quello che altri piani ne chiedono già. È il confine
     * d'ingresso della stessa regola che ferma il ricalcolo: meglio dirlo qui, sull'indice della fattura, che trovarlo
     * alla generazione. Importo vuoto o zero vuol dire «tutto»: ciò che il motore ripartisce, mai oltre il netto.
     *
     * Le fatture senza note collegate le guarda `guardiaImportoDelleFatture()` (Coda 166).
     */
    private function guardiaFattureRettificate($validator): void
    {
        $fatture = $this->input('fatture_config', []);
        foreach (is_array($fatture) ? $fatture : [] as $i => $conf) {
            if (! is_array($conf) || $validator->errors()->has("fatture_config.{$i}.id") || empty($conf['id'])) {
                continue;
            }
            $f = \App\Models\Gestionale\FatturaPassiva::with(['pianiRate', 'noteCollegate', 'righe', 'coperture'])->find($conf['id']);
            if ($f === null || $f->tipo_documento !== 'fattura' || ($netto = $f->nettoNoteCollegate()) === null) {
                continue;
            }

            $importo = \App\Helpers\MoneyHelper::toCents($conf['importo'] ?? '');
            // Zero vuol dire «tutto», e «tutto» è ciò che il motore ripartisce: la parte del piano al netto delle note su
            // quella parte, mai oltre il netto (R2 della Fase 1-bis — lo stesso numero di `chiestoDaiPiani`).
            $chiesto = $importo > 0 ? $importo : max(0, min($netto['parte_piano'] - $netto['rettificato_piano'], $netto['netto']));
            $gia = $f->chiestoDaiPiani();
            // Ciò che una chiusura ha già portato nel nuovo esercizio non si mette a rate di nuovo (tappa 4a, 3.8).
            $portata = \App\Services\Gestionale\SpesePersonaliPortate::perFatture($this->idDelCondominio(), [(int) $f->id])[(int) $f->id] ?? null;
            $resta = max(0, $netto['netto'] - $gia - (int) ($portata['importo'] ?? 0));
            $inPiu = $chiesto - $resta;
            if ($inPiu <= 0) {
                continue;
            }
            if ($portata !== null) {
                $validator->errors()->add("fatture_config.{$i}.importo", "La fattura n. {$f->numero_documento} ha già " . \App\Helpers\MoneyHelper::format($portata['importo'])
                    . ' riportati ' . $portata['frase'] . ': ' . ($resta <= 0 ? 'non resta niente da mettere a rate.' : 'metti al massimo ' . \App\Helpers\MoneyHelper::format($resta) . '.'));

                continue;
            }

            $validator->errors()->add("fatture_config.{$i}.importo",
                "La fattura n. {$f->numero_documento}, al netto {$f->elencoNoteCollegate('di', true)}, vale "
                . \App\Helpers\MoneyHelper::format($netto['netto'])
                . ($gia > 0 ? ', e altri piani ne chiedono già ' . \App\Helpers\MoneyHelper::format($gia) : '')
                . ': con questo importo il piano chiederebbe ' . \App\Helpers\MoneyHelper::format($inPiu)
                . ' più di quanto ne resta. Metti al massimo ' . \App\Helpers\MoneyHelper::format($resta) . '.');
        }
    }

    private function giorno(string $iso): string
    {
        return \Carbon\CarbonImmutable::parse($iso)->format('d/m/Y');
    }

    public function rules(): array
    {
        // Decisione 44 (1.11.0-beta.42, rilievo V11 di sicurezza, c'era già nella .41): ogni id che arriva dal corpo è del condominio
        // dell'indirizzo, e la gestione anche del suo esercizio. Prima bastava che esistesse: con la gestione, una fattura, una voce, un
        // saldo o una persona di un altro condominio il piano nasceva qui con i numeri di là.
        $condominioId = (int) ($this->route('condominio')?->id ?? $this->route('condominio'));
        $esercizioId = (int) ($this->route('esercizio')?->id ?? $this->route('esercizio'));
        $contoDelCondominio = fn () => Rule::exists('conti', 'id')->whereIn('piano_conto_id', fn ($q) => $q->select('id')->from('piani_conti')->where('condominio_id', $condominioId));

        return [

            // --- [INIZIO FIX BIVIO ORDINARIO/STRAORDINARIO] ---
            'tipo' => ['required', 'string', 'in:ordinario,straordinario'],
            
            // Regole specifiche per il Carrello Fatture (Straordinario)
            'fatture_config' => [
                // Coda 743: con il ripianamento del debito ereditato la fattura pregressa entra con il piano, e il carrello può restare vuoto.
                Rule::requiredIf(fn () => $this->input('tipo') === 'straordinario' && ! $this->filled('ripianamento')),
                'array',
                function ($attribute, $value, $fail) {
                    // A lista vuota questa regola non gira (non è implicita): il messaggio di quel caso è quello di `required` (Coda 686 (b)).
                    if ($this->tipo === 'straordinario' && ! $this->filled('ripianamento') && (empty($value) || ! is_array($value) || count($value) === 0)) {
                        $fail('Scegli almeno una fattura da mettere a rate.');
                    }
                },
            ],
            'fatture_config.*.id'      => ['required_with:fatture_config', 'integer', Rule::exists('fatture_passive', 'id')->where('condominio_id', $condominioId),
                // Il carrello esclude le stornate solo quando si carica: stornata nel frattempo (un'altra scheda) o con una
                // richiesta costruita a mano, la fattura entrava nel piano e le rate la chiedevano (verifica delle
                // correzioni della Fase 1-bis, 1.11.0-beta.35).
                function ($attribute, $value, $fail) {
                    // Rilievo T11: solo una fattura del condominio dell'indirizzo, perché il messaggio ne dice il numero; una di un
                    // altro condominio la rifiuta già `exists`, senza dire niente di lei.
                    $f = \App\Models\Gestionale\FatturaPassiva::where('condominio_id', $this->idDelCondominio())->find($value);
                    $stato = $f ? (is_object($f->stato_pagamento) ? $f->stato_pagamento->value : $f->stato_pagamento) : null;
                    if ($f && (($f->dati_extra['is_stornata'] ?? false) || $stato === 'stornata')) {
                        $fail("La fattura n. {$f->numero_documento} è stata stornata nel frattempo: toglila dal carrello.");

                        return;
                    }
                    // Coda 165 (1.11.0-beta.36): un piano finanzia fatture. Il carrello non offre le note, ma una
                    // richiesta costruita a mano le faceva entrare — con una riga ad personam positiva, come fabbisogno.
                    if ($f && $f->tipo_documento !== 'fattura') {
                        $fail("Il documento n. {$f->numero_documento} è una nota di credito: un piano rate finanzia fatture. "
                            . 'La nota riduce la fattura che rettifica: collegala a quella, dall\'elenco delle fatture.');

                        return;
                    }
                    // …e una fattura annullata per intero da una nota del fornitore collegata non ha più niente da chiedere.
                    if ($f && ($netto = $f->nettoNoteCollegate()) !== null && $netto['netto'] <= 0) {
                        $fail("La fattura n. {$f->numero_documento} è annullata per intero {$f->elencoNoteCollegate('da', true)}: "
                            . 'non resta niente da finanziare. Toglila dal carrello.');

                        return;
                    }
                    // Coda 686 (d), D198 (c): il carrello offre le fatture della gestione scelta, e il piano mette a rate solo quelle. Una fattura della
                    // straordinaria in un piano dell'ordinaria si ripartirebbe per giorni invece che alla delibera (decisione 11). Una fattura che non sa
                    // la sua gestione (né colonna, né scrittura, né voci) passa: non si indovina.
                    $gestioneFattura = $f?->gestioneDellaFattura();
                    if ($f && $gestioneFattura !== null && $this->filled('gestione_id') && $gestioneFattura !== (int) $this->input('gestione_id')) {
                        $nome = \App\Models\Gestione::whereKey($gestioneFattura)->value('nome');
                        $fail("La fattura n. {$f->numero_documento} è della gestione «{$nome}»: si mette a rate in un piano di quella gestione. "
                            . "Scegli «{$nome}» come gestione di riferimento.");

                        return;
                    }
                    // N4 della terza prova (Fase 1-bis della beta.12): «Spese fuori preventivo» mette a rate quello che il suo carrello offre
                    // (`CarrelloDelloStraordinario::righe()`): le righe «Fuori preventivo» o di una sola unità, e le pregresse con una copertura per
                    // sopravvenienza. Una fattura della gestione giusta ma sulle voci del preventivo (una pagina rimasta aperta, una richiesta fatta a mano)
                    // arrivava al motore, che si fermava con un messaggio tecnico: qui si dice l'altra scheda.
                    if ($f && $this->input('tipo') === 'straordinario' && ($rifiuto = $this->fuoriDalloStraordinario($f)) !== null) {
                        $fail($rifiuto);
                    }
                },
            ],
            'fatture_config.*.importo' => ['required_with:fatture_config'],
            
            // Scudo Legale (Obbligatorio per Art. 1135 c.c. se straordinario)
            'tipo_autorizzazione'        => ['nullable', 'required_if:tipo,straordinario', 'in:delibera,urgenza',
                // Coda 688: «Urgenza» dalla scheda delle voci di una gestione straordinaria salvava un piano che poi non si generava (chiedeva la data
                // della delibera che con l'urgenza non si scrive). Finché i periodi per voce non ci sono, la scelta si rifiuta con la frase che dice dove si fa.
                function (string $campo, mixed $valore, \Closure $fail): void {
                    if ($valore === 'urgenza' && ! self::URGENZA_DALLE_VOCI && $this->input('tipo') !== 'straordinario' && $this->gestioneStraordinaria()) {
                        $fail(self::URGENZA_SOLO_DALLE_FATTURE);
                    }
                },
            ],
            // Con «Delibera assembleare» e la delibera scelta la motivazione diventa la nota facoltativa del piano; con «Urgenza» è il motivo dell'urgenza,
            // su ogni scheda di una gestione straordinaria, e senza una delibera scelta resta come prima (il server accetta ancora gli estremi scritti a mano).
            'motivazione_autorizzazione' => ['nullable', Rule::requiredIf(fn () => ($this->input('tipo') === 'straordinario'
                && ($this->input('tipo_autorizzazione') === 'urgenza' || ! $this->filled('delibera_id')))
                || ($this->input('tipo_autorizzazione') === 'urgenza' && $this->gestioneStraordinaria())), 'string', 'min:5'],
            // La delibera scelta con «Scegli la delibera»: un id del condominio (la risolve `prepareForValidation`, R18).
            'delibera_id' => ['nullable', 'integer'],
            // Coda 743: il ripianamento del debito ereditato dal compito «Deficit da recuperare» (la cifra e la tabella; il resto lo controlla `withValidator`).
            'ripianamento' => ['nullable', 'array'],
            'ripianamento.compito_id' => ['required_with:ripianamento', 'integer'],
            // Una cifra, non un elenco: un elenco mandato a mano si rifiuta con la frase (prima: un errore del programma).
            'ripianamento.importo' => ['required_with:ripianamento', function (string $campo, mixed $valore, \Closure $fail): void {
                if ($valore !== null && ! is_string($valore) && ! is_int($valore) && ! is_float($valore)) {
                    $fail('Scrivi quanto del debito ereditato mettere a rate, con una cifra sola.');
                }
            }],
            // Una tabella attiva: una tabella spenta non divide più niente (la proposta offre le sole attive).
            'ripianamento.tabella_id' => ['required_with:ripianamento', 'integer', Rule::exists('tabelle', 'id')->where('condominio_id', $condominioId)->where('attiva', true)],
            // Coda 688: «Lavori ordinati il …», obbligatorio con «Urgenza» su una gestione straordinaria, sulle due schede: sulle fatture la fattura senza
            // periodo prende questo giorno, quella con il suo periodo tiene il suo. Un giorno solo, non un periodo: chi era titolare quel giorno paga tutto.
            // Non deve stare dentro l'esercizio: i lavori del 28/12 si mettono a rate l'anno dopo. Sulla gestione ordinaria non si chiede e non si scrive.
            'giorno_dei_lavori' => ['nullable', 'date_format:Y-m-d', Rule::requiredIf(fn () => $this->input('tipo_autorizzazione') === 'urgenza'
                && ($this->input('tipo') === 'straordinario' || self::URGENZA_DALLE_VOCI) && $this->gestioneStraordinaria())],
            // B2 (decisione 12): la data della delibera è **obbligatoria, senza default**, quando la GESTIONE è
            // straordinaria (è la natura che decide, decisione 11 — non `tipo`) e l'autorizzazione non è
            // l'urgenza: è il giorno che fa la competenza dello straordinario (Cass. 24654/2010) e il motore
            // senza si ferma. Con `urgenza` decide il giorno dei lavori (Coda 688), o il periodo della fattura. Facoltativa altrove.
            'data_delibera_assemblea'    => ['nullable', 'date', Rule::requiredIf(fn () => $this->gestioneStraordinaria() && $this->input('tipo_autorizzazione') !== 'urgenza')],
            // --- [FINE FIX BIVIO] ---

            'gestione_id'          => ['required', 'integer', Rule::exists('gestioni', 'id')->where('condominio_id', $condominioId)
                ->whereIn('id', fn ($q) => $q->select('gestione_id')->from('esercizio_gestione')->where('esercizio_id', $esercizioId))],
            'nome' => [
                'required', 
                'string', 
                'max:255',
                // Rilievo T-J: l'unicità del nome solo fra i piani del condominio dell'indirizzo — con la gestione di un altro,
                // «già in uso» diceva se là esisteva un piano con quel nome.
                Rule::unique('piani_rate')->where(function ($query) {
                    return $query->where('gestione_id', $this->gestione_id)->where('condominio_id', $this->idDelCondominio());
                }),
            ],
            'descrizione'          => ['nullable', 'string'],
            'metodo_distribuzione' => ['required', 'in:prima_rata,tutte_rate,rata_zero'],
            'pregresso' => ['sometimes', 'array:debiti,crediti', 'required_array_keys:debiti,crediti'],
            'pregresso.debiti' => ['required_with:pregresso', 'array:modo,rata'],
            'pregresso.crediti' => ['required_with:pregresso', 'array:modo,rata'],
            'pregresso.debiti.modo' => ['required_with:pregresso', 'in:rata_zero,prima_rata,rata,tutte_rate'],
            'pregresso.crediti.modo' => ['required_with:pregresso', 'in:rata_zero,prima_rata,rata,tutte_rate,esaurimento'],
            'pregresso.debiti.rata' => ['exclude_unless:pregresso.debiti.modo,rata', 'required', 'integer', 'min:1', 'lte:numero_rate'],
            'pregresso.crediti.rata' => ['exclude_unless:pregresso.crediti.modo,rata', 'required', 'integer', 'min:1', 'lte:numero_rate'],
            'numero_rate'          => ['required', 'integer', 'min:1'],
            'distribuzione_rate'   => ['nullable', 'in:percentuali,importi'],
            'pesi_rate'            => ['required_with:distribuzione_rate', 'array', 'list'],
            'pesi_rate.*'          => ['required', 'integer', 'min:1', 'max:9007199254740991'],
            'giorno_scadenza'      => ['nullable', 'integer'],
            // Assente o vuota significa «parte dall'inizio della gestione, o dell'esercizio se viene dopo»: è una scelta, non
            // un dato mancante, e per questo è `nullable` e non `required`.
            'data_prima_scadenza'  => ['nullable', 'date'],
            'note'                 => ['nullable', 'string'],
            
            // Ricorrenza
            'recurrence_enabled'   => ['sometimes', 'boolean'],
            'recurrence_frequency' => ['required_if:recurrence_enabled,1', 'in:WEEKLY,MONTHLY,DAILY,YEARLY'],
            'recurrence_interval'  => ['required_if:recurrence_enabled,1', 'integer', 'min:1'],
            'recurrence_by_day'    => ['nullable', 'array'],
            'recurrence_until'     => ['nullable', 'date'],
            'genera_subito'        => ['sometimes', 'boolean'],
            
            // Assicurati che siano conti validi
            'capitoli_ids'         => 'nullable|array',
            'capitoli_ids.*'       => ['integer', $contoDelCondominio()],
            
            // Validazione della configurazione dettagliata
            'capitoli_config'      => 'nullable|array',
            'capitoli_config.*.id' => ['required', 'integer', $contoDelCondominio()],
            'capitoli_config.*.importo' => 'nullable|string', 
            'capitoli_config.*.note' => 'nullable|string|max:255',

            // B2, S6 (decisione 20): la competenza dichiarata per voce, come tratti di date. Si applica alla
            // riga della pivot del conto indicato, o alle sue foglie se la pivot è nata su quelle (il motore
            // cerca prima il conto, poi la radice). I controlli di forma — dentro l'esercizio, ordinati, senza
            // giorni in comune — stanno in `withValidator`: `InsiemePeriodi` li rifiuterebbe con un'eccezione
            // dentro la generazione, che è il posto sbagliato.
            'competenze_capitoli'                => 'nullable|array',
            'competenze_capitoli.*.conto_id'     => ['required', 'integer', $contoDelCondominio()],
            'competenze_capitoli.*.tratti'       => 'required|array|min:1|max:6',
            'competenze_capitoli.*.tratti.*.dal' => 'required|date',
            'competenze_capitoli.*.tratti.*.al'  => 'required|date',
            
            // Configurazione personalizzata dei saldi (Riparto manuale Art. 63)
            'saldi_config'                             => ['nullable', 'array', $this->ripartoManualeQuadra()],
            'saldi_config.*.saldo_id'                  => ['required', 'integer', Rule::exists('saldi', 'id')->where('condominio_id', $condominioId),
                // La riga del riporto di una chiusura è nominale (tappa 4a): il piano la prende com'è, come ogni saldo libero, ma non si divide a mano né si
                // sposta ad altri titolari, perché l'importo e la persona sono quelli del conguaglio approvato.
                function ($attribute, $value, $fail) use ($condominioId) {
                    $saldo = \App\Models\Saldo::where('condominio_id', $condominioId)->whereNotNull('chiusura_id')->find($value);
                    if ($saldo !== null) {
                        // Come la cambia, lo dice la frase del modello: dopo «Blocca» non si annulla più (Coda 1096).
                        $fail('Il piano prende com\'è la riga del riporto, senza dividerla a mano. ' . $saldo->fraseDelRiporto());
                    }
                }],
            // Issue 58 (Coda 174, decisione 674 (2)): un saldo dell'unità che tocca un passaggio si dà ai titolari di un altro giorno
            // (`alla_data`) o si divide a mano (`ripartizioni`); senza nessuno dei due segue la regola, e non si scrive.
            'saldi_config.*.ripartizioni'              => ['required_without:saldi_config.*.alla_data', 'array'],
            'saldi_config.*.alla_data'                 => ['nullable', 'date_format:Y-m-d', $this->giornoOfferto()],
            // Qualunque persona del condominio, come il modulo offre oggi (decisione 44): resta possibile un accordo fra le parti.
            'saldi_config.*.ripartizioni.*.anagrafica_id' => ['required', 'integer', Rule::exists('anagrafiche', 'id')->where(fn ($q) => $q
                // La stessa regola della persona del condominio negli incassi (`StoreIncassoRateRequest::personaDelCondominio()`):
                // associata al condominio o titolare di una sua unità, anche cessata.
                ->whereIn('id', fn ($sub) => $sub->select('anagrafica_id')->from('anagrafica_condominio')->where('condominio_id', $condominioId))
                ->orWhereIn('id', fn ($sub) => $sub->select('anagrafica_immobile.anagrafica_id')->from('anagrafica_immobile')
                    ->join('immobili', 'immobili.id', '=', 'anagrafica_immobile.immobile_id')->where('immobili.condominio_id', $condominioId)))],
            'saldi_config.*.ripartizioni.*.importo'    => ['required', 'string'],
            // Decisione 1106: gli esercizi dei saldi liberi che il piano prende oltre al suo («includili»); assente = tutti, come la pagina propone.
            'esercizi_dei_saldi'                       => ['nullable', 'array'],
            'esercizi_dei_saldi.*'                     => ['integer', Rule::exists('esercizi', 'id')->where('condominio_id', $condominioId)],
        ];
    }

    /**
     * Issue 58 (Coda 174, decisione 674 (2)): il giorno dei titolari scelto per un saldo dell'unità è uno di quelli che la finestra
     * «Riparto saldi iniziali» offre per quel saldo (`GenerateSaldiAction::giorniOfferti()`, le stesse funzioni dell'anteprima), non
     * un giorno qualunque: un giorno senza passaggi intorno darebbe il pregresso a chi non c'entra. Un saldo di un altro condominio
     * lo rifiuta già `exists`, e qui non si legge.
     */
    private function giornoOfferto(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $indice = (int) explode('.', $attribute)[1];
            $saldo = \App\Models\Saldo::where('condominio_id', $this->idDelCondominio())->find($this->input("saldi_config.{$indice}.saldo_id"));
            if ($saldo === null || ! is_string($value)) {
                return;
            }
            if (! in_array($value, app(\App\Actions\PianoRate\GenerateSaldiAction::class)->giorniOfferti($saldo), true)) {
                $fail(ParoleDelPiano::giornoNonOfferto((string) (\App\Models\Immobile::whereKey($saldo->immobile_id)->value('nome') ?? '')));
            }
        };
    }

    /**
     * I dati validati, con le persone della scelta accanto al giorno (rilievo 2 dello scettico della tappa 1 della 1.12.0-beta.14): per
     * ogni saldo dell'unità con `alla_data`, `titolari` sono gli `anagrafica_id` della scelta che la finestra offre per quel giorno, letti
     * dal server con le stesse funzioni dell'anteprima (`GenerateSaldiAction::titolariDellaScelta()`), mai dal browser (il campo non ha
     * una regola, e `validated()` lo lascerebbe fuori). Il piano li conserva in `saldi_config`: se il passaggio di quel giorno viene
     * annullato e registrato di nuovo con un'altra persona, il ricalcolo non dà il pregresso a chi nessuno ha scelto.
     */
    public function validated($key = null, $default = null)
    {
        $dati = parent::validated();
        foreach ((array) ($dati['saldi_config'] ?? []) as $i => $conf) {
            if (! is_array($conf) || empty($conf['alla_data']) || ! empty($conf['ripartizioni'])) {
                continue;
            }
            $saldo = \App\Models\Saldo::where('condominio_id', $this->idDelCondominio())->find($conf['saldo_id'] ?? null);
            if ($saldo !== null) {
                $dati['saldi_config'][$i]['titolari'] = app(\App\Actions\PianoRate\GenerateSaldiAction::class)->titolariDellaScelta($saldo, (string) $conf['alla_data']);
            }
        }

        return data_get($dati, $key, $default);
    }

    /** L'id del condominio dell'indirizzo (decisione 44), letto una volta per le regole e per le chiusure. */
    private function idDelCondominio(): int
    {
        return (int) ($this->route('condominio')?->id ?? $this->route('condominio'));
    }

    /**
     * Il riparto manuale di un saldo solidale deve sommare **esattamente** al saldo.
     *
     * Non è pignoleria contabile. `piano_rate_id` viene scritto sull'**intero** saldo quando il
     * piano lo assorbe: la parte non distribuita resta quindi bloccata e non addebitata a
     * nessuno, e nessun avviso la nomina più. È il quarto modo in cui un pregresso poteva
     * sparire in silenzio, dopo i tre chiusi da questa stessa beta.
     *
     * L'avviso c'era già — `PianiRateNew.vue:2619` colora di giallo la somma che non combacia —
     * ma non legava, e un avviso che si può ignorare non è una guardia. Il controllo sta qui e
     * non nell'azione di generazione perché il riparto manuale entra **solo** da questo modulo,
     * alla creazione del piano, ed è il momento in cui l'amministratore ha ancora i suoi numeri
     * davanti: rifiutarlo alla generazione, giorni dopo, sarebbe un rimprovero fuori tempo.
     *
     * Il confronto è in **valore assoluto**: la casella del form vieta il segno meno e la
     * modale mostra il totale da distribuire senza segno, quindi su un saldo a credito
     * l'amministratore digita numeri positivi. Il verso lo rimette il server, in
     * `GenerateSaldiAction`.
     */
    private function ripartoManualeQuadra(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_array($value)) {
                return;
            }

            foreach ($value as $config) {
                if (empty($config['ripartizioni']) || ! is_array($config['ripartizioni'])) {
                    continue;
                }

                // Un `saldo_id` inesistente, o di un altro condominio, lo segnala già `exists`: qui non si raddoppia
                // l'errore, si tace — e non si legge la cifra di un saldo di un altro condominio (rilievo T11 del giro
                // sulle correzioni della .42: il messaggio della quadratura la mostrava).
                $saldo = \App\Models\Saldo::where('condominio_id', $this->idDelCondominio())->find($config['saldo_id'] ?? null);
                if (! $saldo) {
                    continue;
                }

                $distribuito = 0;
                foreach ($config['ripartizioni'] as $riga) {
                    $distribuito += abs(\App\Helpers\MoneyHelper::toCents($riga['importo'] ?? 0));
                }

                $atteso = abs((int) $saldo->saldo_iniziale);

                // Confronto esatto, in centesimi interi. Una tolleranza qui sarebbe un
                // centesimo che si perde a ogni piano, cioè la cosa che nessuno ritrova più.
                if ($distribuito === $atteso) {
                    continue;
                }

                $scarto = $atteso - $distribuito;

                $fail(sprintf(
                    'Il riparto manuale del pregresso da %s non quadra: hai distribuito %s, '
                    . '%s %s. La differenza resterebbe agganciata al saldo senza essere '
                    . 'addebitata a nessuno, quindi la registrazione si ferma qui.',
                    \App\Helpers\MoneyHelper::format($atteso),
                    \App\Helpers\MoneyHelper::format($distribuito),
                    $scarto > 0 ? 'mancano' : 'ne hai distribuiti in più',
                    \App\Helpers\MoneyHelper::format(abs($scarto))
                ));
            }
        };
    }
}