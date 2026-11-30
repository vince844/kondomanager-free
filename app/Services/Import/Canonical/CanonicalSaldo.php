<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Import\Canonical;

/**
 * Il saldo di apertura di un condòmino su un'unità — il **ponte** fra il vecchio gestionale e
 * Kondomanager (§2, piano 2).
 *
 * È l'unico dato importato che ha conseguenze legali: da qui nascono le morosità, i solleciti
 * e, in fondo alla catena, i decreti ingiuntivi. Un saldo sbagliato non si nota subito — si
 * trascina in ogni riparto successivo, ed è per questo che il §11 impone la quadratura sul
 * totale scritto nel file invece di fidarsi della somma delle righe.
 *
 * ## Il segno è già quello di Kondomanager
 *
 * Danea usa **negativo = debito**; qui vale la convenzione del progetto — **positivo = debito,
 * negativo = credito**. L'inversione avviene una volta sola, nel parser.
 *
 * ## Perché il soggetto può essere nullo
 *
 * I titolari **cessati** (`ex Pr`, `ex Co`) compaiono nel riparto con un saldo residuo che fa
 * parte del totale. Il §3 esclude i ruoli storici, ma il loro debito non sparisce: diventa un
 * **saldo solidale** sull'unità — `anagrafica_id` a NULL — che è la forma con cui Kondomanager
 * rappresenta un debito che segue la casa e non la persona (art. 63 disp. att. c.c.).
 */
final readonly class CanonicalSaldo
{
    public function __construct(
        public string $immobileRef,          // il progressivo come lo stampa il riparto: `01`, `016`
        public ?string $soggettoNome,        // NULL = saldo solidale sull'unità
        public int $importoCents,            // convenzione Kondomanager: positivo = debito
        public bool $daTitolareCessato = false,
        public ?int $rigaSorgente = null,
        /**
         * Vero quando questa posizione era intestata a un nome doppio che l'amministratore ha
         * scelto di dividere. Il saldo **non** si spezza: il file non dice in che proporzione,
         * e inventarla sarebbe decidere su denaro altrui. Resta sull'unità, in solido.
         */
        public bool $daNomeDiviso = false,
        /**
         * Perché quella posizione è aperta — «conguaglio 2024/2025», «rate non versate».
         *
         * Nessuna stampa di Danea la porta: il riparto è una griglia di importi, e la causale è
         * precisamente ciò che va perso passando da un gestionale all'altro. La chiede invece il
         * modello compilato a mano, dove chi scrive quella riga sa **perché** la sta scrivendo, e
         * fra un anno sarà l'unico a saperlo. Finisce in `saldi.descrizione`.
         */
        public ?string $causale = null,
        /**
         * L'esercizio d'origine del pregresso, come l'ha scritto chi compila il modello: l'anno («2025») o il nome dell'esercizio. Lo
         * risolve il livello dei saldi fra gli esercizi del condominio; non trovato, il saldo resta «origine non dichiarata», con un avviso.
         * Le stampe di Danea non lo portano.
         */
        public ?string $esercizioOrigine = null,
    ) {}

    /** Lo stesso saldo su un'altra unità (la chiave intera, scelta da chi importa): importo, segno e tutto il resto restano. */
    public function conUnita(string $immobileRef): self
    {
        return new self(
            immobileRef: $immobileRef,
            soggettoNome: $this->soggettoNome,
            importoCents: $this->importoCents,
            daTitolareCessato: $this->daTitolareCessato,
            rigaSorgente: $this->rigaSorgente,
            daNomeDiviso: $this->daNomeDiviso,
            causale: $this->causale,
            esercizioOrigine: $this->esercizioOrigine,
        );
    }

    public function isSolidale(): bool
    {
        return $this->soggettoNome === null;
    }

    public function toArray(): array
    {
        return [
            'immobile' => $this->immobileRef,
            'soggetto' => $this->soggettoNome,
            'importo_cents' => $this->importoCents,
            'solidale' => $this->isSolidale(),
            'da_titolare_cessato' => $this->daTitolareCessato,
            'causale' => $this->causale,
            'esercizio_origine' => $this->esercizioOrigine,
            'riga' => $this->rigaSorgente,
        ];
    }
}
