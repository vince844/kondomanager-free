<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import;

/**
 * Il risultato della verifica di un livello: i quattro contatori della schermata S3 e i rilievi
 * che li spiegano.
 *
 * ## I quattro contatori, e perché sono quattro
 *
 * `righe totali · valide · da decidere · errori` (§10.2). Non sono una statistica: sono la
 * risposta a quattro domande che l'amministratore si fa in quest'ordine — *quanto ho caricato?
 * quanto è a posto? cosa devo decidere io? cosa è rotto?*
 *
 * **Gli avvisi non hanno un contatore fra i quattro**, e non è una svista: una riga con un
 * avviso è una riga **valida**. Dargli un quinto riquadro accanto agli errori la farebbe
 * sembrare un problema, e in una schermata che deve distinguere il grave dal trascurabile è
 * proprio ciò che non si vuole. Gli avvisi stanno nella sezione richiudibile sotto, con il loro
 * numero.
 *
 * ## Che cosa conta ognuno
 *
 * «Valide» conta le **righe** del file. «Da decidere» ed «errori» contano le **cose** che si
 * leggono sotto, una per una: i riquadri della schermata filtrano l'elenco, e il numero deve
 * essere quello di ciò che si trova cliccando. Fino alla Coda 1028 contavano anche loro le
 * righe, e le decisioni senza una riga (il condominio, l'esercizio e le persone che ci sono già
 * in archivio) finivano tutte nella stessa riga zero: 5 nel riquadro, 12 nell'elenco.
 */
final readonly class EsitoVerifica
{
    /**
     * @param  list<Rilievo>  $rilievi
     */
    public function __construct(
        public int $righeTotali,
        public array $rilievi = [],
    ) {}

    /** Gli errori da correggere, uno per uno. */
    public function errori(): int
    {
        return count($this->perSeverita(Severita::Errore));
    }

    /**
     * Le decisioni da prendere. Una decisione con la sua chiave si conta una volta sola, anche quando la stessa cosa torna su più righe
     * del file: la coppia in un campo solo che possiede tre unità si divide, o si lascia com'è, una volta.
     */
    public function daDecidere(): int
    {
        $viste = [];

        foreach ($this->perSeverita(Severita::DaDecidere) as $i => $rilievo) {
            $viste[$rilievo->chiaveDecisione === null ? $i : $rilievo->codice.'|'.$rilievo->chiaveDecisione] = true;
        }

        return count($viste);
    }

    /**
     * Righe pronte a entrare in archivio. Un avviso non toglie validità.
     *
     * Le toglie un errore o una decisione **su quella riga**. Una decisione che non sta su nessuna riga (una persona che c'è già in
     * archivio) non rende sbagliata nessuna riga del file; un errore senza riga invece è sul file intero, e ne toglie una.
     */
    public function valide(): int
    {
        $bloccate = [];

        foreach ($this->rilievi as $rilievo) {
            if ($rilievo->severita === Severita::Errore || ($rilievo->severita === Severita::DaDecidere && $rilievo->riga !== null)) {
                $bloccate[$rilievo->foglio.'|'.($rilievo->riga ?? 0)] = true;
            }
        }

        return max(0, $this->righeTotali - count($bloccate));
    }

    /** Il numero della sezione richiudibile: gli avvisi si contano per rilievo, non per riga. */
    public function avvisi(): int
    {
        return count($this->perSeverita(Severita::Avviso));
    }

    /**
     * Si può confermare l'import di questo livello?
     *
     * Falso finché resta un errore **o** una decisione in sospeso. Il secondo caso è quello che
     * un validatore binario sbaglierebbe: una decisione non presa non è un errore, ma
     * procedere senza prenderla significa sceglierla al posto dell'utente.
     */
    public function confermabile(): bool
    {
        foreach ($this->rilievi as $rilievo) {
            if ($rilievo->severita->bloccaConferma()) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<Rilievo>
     */
    public function perSeverita(Severita $severita): array
    {
        return array_values(array_filter(
            $this->rilievi,
            fn (Rilievo $r) => $r->severita === $severita,
        ));
    }

    public function con(Rilievo ...$rilievi): self
    {
        return new self($this->righeTotali, [...$this->rilievi, ...$rilievi]);
    }

    /**
     * La forma che la schermata S3 consuma.
     */
    public function toArray(): array
    {
        return [
            'contatori' => [
                'totali' => $this->righeTotali,
                'valide' => $this->valide(),
                'da_decidere' => $this->daDecidere(),
                'errori' => $this->errori(),
            ],
            'avvisi' => $this->avvisi(),
            'confermabile' => $this->confermabile(),
            'rilievi' => array_map(fn (Rilievo $r) => $r->toArray(), $this->rilievi),
        ];
    }
}
