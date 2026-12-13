<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import;

use App\Exceptions\Gestionale\EsercizioDaAprireException;
use App\Models\Condominio;
use App\Models\Esercizio;
use App\Models\Saldo;
use App\Services\Gestionale\Esercizi\AperturaDellEsercizio;
use App\Services\Gestionale\Esercizi\CreazioneDellEsercizio;
use App\Services\Import\Canonical\CanonicalEsercizio;
use Carbon\CarbonImmutable;

/**
 * Che cosa diventa l'esercizio che il file porta, e dove vanno i suoi saldi (1.13.0-beta.2, tappa 4a; decisioni 1081, 1104, 1120, 1121, 1123).
 *
 * Una sola domanda, che l'anteprima, la verifica e i livelli dell'importazione si fanno nello stesso modo:
 * - il condominio è nuovo, o non ha esercizi, o l'anno importato è l'esercizio in corso: non cambia niente, i saldi entrano nell'anno importato;
 * - l'anno viene prima dell'esercizio in corso: nasce terminato, o bloccato se dopo di lui c'è un approvato o un bloccato (1120). Un anno che non è in
 *   corso non riceve saldi nuovi (1081): i saldi del foglio entrano nell'esercizio in corso, ognuno con l'anno importato come esercizio d'origine (1104), ma solo se l'in corso comincia il giorno dopo la fine dell'anno e l'anno non ha già i suoi saldi: altrimenti non entrano, e la verifica lo dice (N2);
 * - l'anno viene dopo l'esercizio in corso: si rifiuta, con la frase e il nome dell'esercizio da aprire (1123, 1125). Nasce solo dall'apertura.
 *
 * La regola dello stato è quella della funzione unica degli esercizi: {@see CreazioneDellEsercizio::statoPer()}.
 */
final readonly class AnnoImportato
{
    public function __construct(
        /** Lo stato che l'esercizio ha o avrà: `Esercizio::IN_CORSO` per il condominio nuovo o senza esercizi. */
        public string $stato,
        /** L'esercizio con le stesse date, se c'è già in archivio. */
        public ?Esercizio $esistente,
        /** L'esercizio in corso del condominio, se c'è: la destinazione dei saldi di un anno che non è in corso. */
        public ?Esercizio $inCorso,
        /** Il rifiuto «apri il 2027», se l'anno viene dopo l'esercizio in corso. */
        public ?EsercizioDaAprireException $rifiuto,
        /** Il primo esercizio che le date toccano senza coincidere, se c'è. */
        public ?Esercizio $sovrapposto,
        public string $etichetta,
        /** Le date del file, Y-m-d: per le frasi. */
        public string $dal = '',
        public string $al = '',
        public ?int $condominioId = null,
    ) {}

    public static function per(?Condominio $condominio, CanonicalEsercizio $dati): self
    {
        if ($condominio === null) {
            return new self(Esercizio::IN_CORSO, null, null, null, null, $dati->etichetta, $dati->dataInizio->toDateString(), $dati->dataFine->toDateString());
        }

        $dal = $dati->dataInizio->toDateString();
        $al = $dati->dataFine->toDateString();
        $inCorso = Esercizio::apertoPiuRecente((int) $condominio->id);
        $esistente = Esercizio::where('condominio_id', $condominio->id)->whereDate('data_inizio', $dal)->whereDate('data_fine', $al)->first();

        if ($esistente !== null) {
            return new self((string) $esistente->stato, $esistente, $inCorso, null, null, $dati->etichetta, $dal, $al, (int) $condominio->id);
        }

        // Il primo che le date toccano; se uno è l'in corso, è quello (la sovrapposizione con l'in corso si rifiuta, con un terminato è un avviso).
        $sovrapposto = Esercizio::where('condominio_id', $condominio->id)->whereDate('data_inizio', '<=', $al)->whereDate('data_fine', '>=', $dal)
            ->orderByRaw("CASE WHEN stato = 'aperto' THEN 0 ELSE 1 END")->orderBy('data_inizio')->orderBy('id')->first();

        try {
            $stato = CreazioneDellEsercizio::statoPer((int) $condominio->id, $dal);
            $rifiuto = null;
        } catch (EsercizioDaAprireException $e) {
            $stato = Esercizio::IN_CORSO;
            $rifiuto = $e;
        }

        return new self($stato, null, $inCorso, $rifiuto, $sovrapposto, $dati->etichetta, $dal, $al, (int) $condominio->id);
    }

    /** Lo stesso, per un esercizio che c'è già in archivio: chi scrive i saldi (`LivelloSaldi`) dice perché non entrano. */
    public static function perEsercizio(Esercizio $esercizio): self
    {
        return new self((string) $esercizio->stato, $esercizio, Esercizio::apertoPiuRecente((int) $esercizio->condominio_id), null, null, (string) $esercizio->nome,
            $esercizio->data_inizio->toDateString(), $esercizio->data_fine->toDateString(), (int) $esercizio->condominio_id);
    }

    /**
     * Perché i saldi di un anno che non è in corso non possono entrare nell'esercizio in corso (N2, 1.13.0-beta.2): `in_mezzo` se fra i due c'è un altro
     * esercizio (il saldo finale dell'anno è già nel suo saldo d'apertura), `buco` se l'in corso non comincia il giorno dopo la fine dell'anno, `gia_saldi`
     * se l'anno ha già i suoi saldi in archivio (entrerebbero due volte), `nessun_in_corso` se non c'è un in corso. Null: i saldi entrano.
     */
    public static function ostacoloAiSaldi(int $condominioId, string $al, ?Esercizio $anno, ?Esercizio $inCorso): ?string
    {
        if ($inCorso === null) {
            return 'nessun_in_corso';
        }
        if (self::esercizioDopo($condominioId, $al, $anno, $inCorso) !== null) {
            return 'in_mezzo';
        }
        if ($inCorso->data_inizio->toDateString() !== CarbonImmutable::parse($al)->addDay()->toDateString()) {
            return 'buco';
        }
        if ($anno !== null && Saldo::where('esercizio_id', $anno->id)->exists()) {
            return 'gia_saldi';
        }
        // 1.13.0-beta.3: un anno che ha una chiusura valida ha già portato il suo conguaglio nell'in corso: i saldi del file lo conterebbero due volte.
        if ($anno !== null && \App\Models\Gestionale\ChiusuraEsercizio::valide()->where('esercizio_id', $anno->id)->exists()) {
            return 'chiusura';
        }

        return null;
    }

    /** Il primo esercizio che comincia dopo la fine dell'anno, escluso l'anno stesso e l'in corso. */
    private static function esercizioDopo(int $condominioId, string $al, ?Esercizio $anno, ?Esercizio $inCorso): ?Esercizio
    {
        return Esercizio::where('condominio_id', $condominioId)->whereDate('data_inizio', '>', $al)
            ->when($anno !== null, fn ($q) => $q->where('id', '!=', $anno->id))
            ->when($inCorso !== null, fn ($q) => $q->where('id', '!=', $inCorso->id))
            ->orderBy('data_inizio')->orderBy('id')->first();
    }

    private function ostacolo(): ?string
    {
        return self::ostacoloAiSaldi((int) $this->condominioId, $this->al, $this->esistente, $this->inCorso);
    }

    /** L'anno importato non è in corso, ed esiste un esercizio in corso che riceve i saldi al suo posto. */
    public function saldiNelInCorso(): bool
    {
        return $this->rifiuto === null && $this->stato !== Esercizio::IN_CORSO && $this->inCorso !== null
            && ($this->esistente === null || (int) $this->esistente->id !== (int) $this->inCorso->id)
            && $this->ostacolo() === null;
    }

    /** L'anno nasce terminato o bloccato (non si dice per un esercizio che c'è già in archivio: quello ha il suo stato). */
    public function nasceNonInCorso(): bool
    {
        return $this->esistente === null && $this->rifiuto === null && $this->stato !== Esercizio::IN_CORSO;
    }

    /** Il rifiuto per un anno che si accavalla a un esercizio approvato o bloccato (1121 (3)): su quei giorni non si scrive più. */
    public function sovrappostoAChiuso(): ?Esercizio
    {
        return $this->sovrapposto !== null && $this->sovrapposto->chiusoAllaScrittura() ? $this->sovrapposto : null;
    }

    /** Il rifiuto per un anno che si accavalla all'esercizio in corso (858, I26): l'in corso viene dopo ogni terminato. */
    public function sovrappostoAllInCorso(): ?Esercizio
    {
        return $this->sovrapposto !== null && $this->sovrapposto->inCorso() ? $this->sovrapposto : null;
    }

    /**
     * I saldi non hanno dove entrare: l'anno importato non è in corso e nessun esercizio in corso li riceve (non c'è, o non viene subito dopo l'anno, o
     * l'anno ha già i suoi saldi). Con l'anno che si accavalla all'in corso (si rifiuta) la domanda non si pone.
     */
    public function saldiSenzaDestinazione(): bool
    {
        return $this->rifiuto === null && $this->sovrapposto?->inCorso() !== true && $this->stato !== Esercizio::IN_CORSO && ! $this->saldiNelInCorso();
    }

    public function fraseDeiSaldiSenzaDestinazione(): string
    {
        $anno = ucfirst(AperturaDellEsercizio::nominato($this->etichetta));
        $inizio = $anno . ($this->esistente === null ? ' nasce ' : ' è ') . Esercizio::statoInParole($this->stato);
        $dopo = self::esercizioDopo((int) $this->condominioId, $this->al, $this->esistente, $this->inCorso);

        return match ($this->ostacolo()) {
            'in_mezzo' => sprintf('Fra %s e l\'esercizio in corso c\'è %s: il saldo finale di %s è già nel suo saldo d\'apertura, e i saldi del file non entrano.',
                AperturaDellEsercizio::nominato($this->etichetta), AperturaDellEsercizio::nominato((string) $dopo?->nome), AperturaDellEsercizio::nominato($this->etichetta)),
            'buco' => sprintf('%s finisce il %s e l\'esercizio in corso comincia il %s: non si seguono, e i saldi del file non entrano.', $anno,
                CarbonImmutable::parse($this->al)->format('d/m/Y'), $this->inCorso?->data_inizio->format('d/m/Y')),
            'gia_saldi' => $anno . ' ha già i suoi saldi in archivio: quelli del file non entrano nell\'esercizio in corso, perché si conterebbero due volte.',
            'chiusura' => $anno . ' ha già la sua chiusura: il conguaglio è nell\'esercizio in corso, e i saldi del file non entrano, perché si conterebbero due volte.',
            default => $inizio . ' e il condominio non ha un esercizio in corso: i saldi non entrano'
                . ($dopo === null ? '.' : sprintf(', perché il saldo finale di %s è già nel saldo d\'apertura di %s.', AperturaDellEsercizio::nominato($this->etichetta),
                    AperturaDellEsercizio::nominato((string) $dopo->nome))),
        };
    }

    /** Il rimedio dei saldi che non entrano: senza un in corso, il wizard dell'apertura; negli altri casi, i saldi dalla loro pagina. Mai «ricarica il file». */
    public function rimedioDeiSaldiSenzaDestinazione(): string
    {
        if ($this->ostacolo() === 'nessun_in_corso') {
            return 'Apri l\'esercizio in corso con l\'apertura guidata da «Esercizi», e scrivi i saldi dalla loro pagina. '
                .'Oppure, nella schermata di conferma, importa tutto il resto senza i saldi: li scriverai dalla loro pagina.';
        }

        return 'Nella schermata di conferma importa tutto il resto senza i saldi: se servono, li scrivi dalla loro pagina nell\'esercizio giusto.';
    }

    /** La frase dell'anteprima: che stato prende l'anno, e dove vanno i saldi. Null se non cambia niente. */
    public function frase(): ?string
    {
        if ($this->rifiuto !== null) {
            return $this->fraseDelRifiuto();
        }

        $anno = ucfirst(AperturaDellEsercizio::nominato($this->etichetta));
        $inizio = '';
        if ($this->nasceNonInCorso()) {
            $inizio = $this->stato === Esercizio::BLOCCATO
                ? "{$anno} nasce bloccato, perché dopo di lui c'è un esercizio approvato o bloccato"
                : ($this->inCorso === null
                    ? "{$anno} nasce terminato, perché dopo di lui c'è " . AperturaDellEsercizio::nominato((string) self::esercizioDopo((int) $this->condominioId, $this->al, null, null)?->nome)
                    : "{$anno} nasce terminato, perché il condominio ha già un esercizio in corso");
        } elseif ($this->esistente !== null && $this->stato !== Esercizio::IN_CORSO && $this->saldiNelInCorso()) {
            $inizio = "{$anno} c'è già in archivio, " . Esercizio::statoInParole($this->stato);
        }
        if ($inizio === '') {
            return null;
        }

        if (! $this->saldiNelInCorso()) {
            return $inizio . '.';
        }

        return $inizio . ': i saldi entrano nell\'esercizio in corso, ' . AperturaDellEsercizio::nominato((string) $this->inCorso->nome)
            . ', con ' . AperturaDellEsercizio::nominato($this->etichetta) . ' come esercizio d\'origine.';
    }

    /** Il rifiuto: la frase, con l'esercizio in corso e quello da aprire. */
    public function fraseDelRifiuto(): ?string
    {
        if ($this->rifiuto === null) {
            return null;
        }

        return ucfirst(AperturaDellEsercizio::nominato($this->etichetta)) . ' viene dopo ' . AperturaDellEsercizio::nominato((string) $this->rifiuto->inCorso->nome)
            . ', che è in corso: l\'importazione non lo crea, perché un esercizio dopo quello in corso nasce solo dall\'apertura.';
    }

    /** Il rimedio del rifiuto: il nome dell'esercizio da aprire e il giorno da cui si apre. */
    public function rimedioDelRifiuto(): ?string
    {
        if ($this->rifiuto === null) {
            return null;
        }

        return sprintf('Apri prima il %s da «Esercizi», con «Apri il %s» (dal %s), poi ricarica il file.', $this->rifiuto->daAprire, $this->rifiuto->daAprire,
            CarbonImmutable::parse($this->rifiuto->dal)->format('d/m/Y'));
    }

    /**
     * I rilievi della verifica: un errore se l'anno si rifiuta o si accavalla a un esercizio che non si scrive più, un avviso se nasce terminato e i saldi
     * vanno altrove.
     *
     * @return list<Rilievo>
     */
    public function rilievi(): array
    {
        if ($this->rifiuto !== null) {
            return [Rilievo::errore('esercizi.da_aprire', (string) $this->fraseDelRifiuto(), $this->rimedioDelRifiuto())];
        }

        if (($inCorso = $this->sovrappostoAllInCorso()) !== null) {
            return [Rilievo::errore('esercizi.sovrapposto_in_corso', $this->fraseDellaSovrapposizioneInCorso($inCorso),
$this->rimedioDellaSovrapposizioneInCorso($inCorso))];
        }

        if (($chiuso = $this->sovrappostoAChiuso()) !== null) {
            return [Rilievo::errore('esercizi.sovrapposto_chiuso', $this->fraseDellaSovrapposizione($chiuso),
                'Su quei giorni non si scrive più: controlla il periodo del file, o l\'esercizio già in archivio.')];
        }

        $frase = $this->frase();

        return $frase === null ? [] : [Rilievo::avviso('esercizi.nasce_terminato', $frase)];
    }

    /** Il rimedio: un file che comincia prima dell'in corso deve finire prima; uno che comincia dentro l'in corso ha le date sbagliate, o viene dopo. */
    public function rimedioDellaSovrapposizioneInCorso(Esercizio $inCorso): string
    {
        if ($this->dal < $inCorso->data_inizio->toDateString()) {
            return 'Controlla il periodo del file: l\'anno importato deve finire prima del ' . $inCorso->data_inizio->format('d/m/Y') . ', quando comincia l\'esercizio in corso.';
        }

        return sprintf('Correggi le date del file, o apri prima l\'esercizio dopo %s da «Esercizi», con «Apri il %s».', AperturaDellEsercizio::nominato((string) $inCorso->nome),
            EsercizioDaAprireException::perIlNuovoEsercizio($inCorso)->daAprire);
    }

    public function fraseDellaSovrapposizioneInCorso(Esercizio $inCorso): string
    {
        return sprintf('Il periodo del file (dal %s al %s) si accavalla con %s, che è in corso (dal %s al %s): l\'importazione non lo crea.',
            CarbonImmutable::parse($this->dal)->format('d/m/Y'), CarbonImmutable::parse($this->al)->format('d/m/Y'), AperturaDellEsercizio::nominato((string) $inCorso->nome),
            $inCorso->data_inizio->format('d/m/Y'), $inCorso->data_fine->format('d/m/Y'));
    }

    public function fraseDellaSovrapposizione(Esercizio $chiuso): string
    {
        return sprintf('Il periodo dell\'esercizio importato si accavalla con %s, che è %s: su quei giorni non si scrive più.',
            AperturaDellEsercizio::nominato((string) $chiuso->nome), Esercizio::statoInParole($chiuso->stato));
    }
}
