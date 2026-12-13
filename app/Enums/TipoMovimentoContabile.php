<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Enums;

/**
 * Vocabolario di dominio per i movimenti contabili del libro giornale.
 *
 * Persistito come VARCHAR(50) su scritture_contabili.tipo_movimento.
 * Cast Eloquent: protected $casts = ['tipo_movimento' => TipoMovimentoContabile::class];
 *
 * IMPORTANTE: tutti i valori string devono corrispondere esattamente ai valori
 * presenti nel DB (case-sensitive). L'aggiunta di nuovi case non richiede
 * migration — basta aggiungere il case PHP e il valore stringa.
 *
 * Valori esistenti pre-v1.9.1 (presenti in DB, non modificabili):
 *   fattura_acquisto, nota_credito_fornitore, pagamento_fornitore,
 *   storno_fattura, emissione_rata, incasso_rata, storno_credito,
 *   stralcio_credito, rimborso_condomino, apertura, chiusura, giroconto,
 *   rettifica, pagamento_f24, incasso_diverso, rimborso_assicurativo
 *
 * Aggiunto in v1.9.1: storno_pagamento_fornitore
 * Aggiunto in v1.10.0-beta.21: storno_pagamento_f24
 * Aggiunto in v1.12.0-beta.5: storno_incasso_diverso (e `incasso_diverso` ha un movimento che lo scrive)
 * Aggiunti in v1.12.0-beta.14: ripianamento_debito, storno_ripianamento_debito (Coda 743)
 * Aggiunto in v1.13.0-beta.3: spostamento_acconto (Coda 1078)
 */
enum TipoMovimentoContabile: string
{
    // ─── Ciclo passivo ────────────────────────────────────────────────────────
    case FATTURA_ACQUISTO            = 'fattura_acquisto';
    case NOTA_CREDITO_FORNITORE      = 'nota_credito_fornitore';
    case PAGAMENTO_FORNITORE         = 'pagamento_fornitore';
    case STORNO_FATTURA              = 'storno_fattura';
    case STORNO_PAGAMENTO_FORNITORE  = 'storno_pagamento_fornitore';  // nuovo v1.9.1

    // ─── Ciclo attivo ─────────────────────────────────────────────────────────
    case EMISSIONE_RATA              = 'emissione_rata';
    case INCASSO_RATA                = 'incasso_rata';
    case STORNO_CREDITO              = 'storno_credito';
    case STRALCIO_CREDITO            = 'stralcio_credito';
    case RIMBORSO_CONDOMINO          = 'rimborso_condomino';
    /**
     * Lo spostamento di un acconto dove non ci sono quote (Coda 1078, decisione 1358): l'acconto della persona in una gestione va a pagare le rate di
     * un'altra (una scrittura, DARE «Anticipi da condomini» / AVERE «Crediti verso condomini») oppure vi resta acconto (due scritture legate dal padre,
     * con una cassa come contropartita). Non è un incasso né un rimborso: il denaro non entra e non esce, né entrata né uscita di cassa.
     */
    case SPOSTAMENTO_ACCONTO         = 'spostamento_acconto';
    /**
     * L'incasso da terzi (`RegistraIncassoDaTerziAction`): denaro che entra in una cassa reale da chi non è un condòmino (l'affitto
     * dell'antenna, gli interessi del conto, un rimborso), in diminuzione della voce di entrata del piano dei conti.
     */
    case INCASSO_DIVERSO             = 'incasso_diverso';

    /** Scrittura inversa che annulla un incasso da terzi (giornale append-only), come lo storno della regolazione immediata. */
    case STORNO_INCASSO_DIVERSO      = 'storno_incasso_diverso';

    case RIMBORSO_ASSICURATIVO       = 'rimborso_assicurativo';

    // ─── Prima nota diretta (Scrittura senza Fattura a monte) ────────────────
    /**
     * Registrazione a regolazione immediata: costo → banca/cassa in scrittura unica,
     * senza aprire una partita fornitore. Per i fatti amministrativi che nascono e si
     * estinguono nello stesso momento (bolli, commissioni bancarie, addebiti automatici).
     * Vietata dove serve la struttura del debito — vedi RegolazioneImmediataNonAmmessaException.
     */
    case REGOLAZIONE_IMMEDIATA       = 'regolazione_immediata';

    /** Scrittura inversa che annulla una regolazione immediata (giornale append-only). */
    case STORNO_REGOLAZIONE_IMMEDIATA = 'storno_regolazione_immediata';

    // ─── Adempimenti fiscali ──────────────────────────────────────────────────
    case PAGAMENTO_F24               = 'pagamento_f24';

    /** Scrittura inversa che annulla un pagamento F24 (giornale append-only). */
    case STORNO_PAGAMENTO_F24        = 'storno_pagamento_f24';

    // ─── Movimenti tecnici ────────────────────────────────────────────────────
    case APERTURA                    = 'apertura';
    case CHIUSURA                    = 'chiusura';
    case GIROCONTO                   = 'giroconto';

    /**
     * Scrittura inversa che annulla un giroconto (giornale append-only).
     * Come il giroconto, NON è entrata né uscita di cassa: sposta liquidità
     * fra partizioni dell'unico c/c, entrata e uscita si elidono.
     */
    case STORNO_GIROCONTO            = 'storno_giroconto';

    case RETTIFICA                   = 'rettifica';

    /**
     * Coda 743 (1.12.0-beta.14): il ripianamento del debito ereditato (`RipianamentoDelDeficit`), scritto con il piano che lo mette a rate. DARE
     * Sopravvenienze passive (con la voce) / AVERE Fondo Passate Gestioni, legato alla fattura pregressa. Non è una `rettifica`: il programma legge una
     * rettifica con il padre come lo storno di un incasso.
     */
    case RIPIANAMENTO_DEBITO         = 'ripianamento_debito';

    /** Lo storno del ripianamento, quando il suo piano si elimina: la scrittura inversa, con il padre (giornale append-only). */
    case STORNO_RIPIANAMENTO_DEBITO  = 'storno_ripianamento_debito';

    // Attivato in beta.27: RegistraContributoInCassaAction — porta a giornale
    // un "già versato" (beta.26) che l'amministratore dichiara ancora fermo su
    // una cassa/fondo del condominio. DARE cassa / AVERE Fondo Passate Gestioni,
    // sullo stesso schema di APERTURA ma senza toccare saldo_iniziale né essere
    // soggetto alla sua guardia "una volta sola per cassa".
    case ACCANTONAMENTO              = 'accantonamento';

    // ─── Futuri (v1.10+, non ancora in DB) ───────────────────────────────────
    case RIPARTO                     = 'riparto';
    case RICONCILIAZIONE_BANCARIA    = 'riconciliazione_bancaria';

    // ─── Helpers ─────────────────────────────────────────────────────────────

    public function label(): string
    {
        return match($this) {
            self::FATTURA_ACQUISTO           => 'Fattura acquisto',
            self::NOTA_CREDITO_FORNITORE     => 'Nota di credito fornitore',
            self::PAGAMENTO_FORNITORE        => 'Pagamento fornitore',
            self::STORNO_FATTURA             => 'Storno fattura',
            self::STORNO_PAGAMENTO_FORNITORE => 'Storno pagamento fornitore',
            self::EMISSIONE_RATA             => 'Emissione rata',
            self::INCASSO_RATA               => 'Incasso rata',
            self::STORNO_CREDITO             => 'Storno credito',
            self::STRALCIO_CREDITO           => 'Stralcio credito',
            self::RIMBORSO_CONDOMINO         => 'Rimborso condòmino',
            self::SPOSTAMENTO_ACCONTO        => 'Spostamento di acconto',
            self::INCASSO_DIVERSO            => 'Incasso da terzi',
            self::STORNO_INCASSO_DIVERSO     => 'Storno incasso da terzi',
            self::RIMBORSO_ASSICURATIVO      => 'Rimborso assicurativo',
            self::REGOLAZIONE_IMMEDIATA      => 'Regolazione immediata',
            self::STORNO_REGOLAZIONE_IMMEDIATA => 'Storno regolazione immediata',
            self::PAGAMENTO_F24              => 'Pagamento F24',
            self::STORNO_PAGAMENTO_F24       => 'Storno pagamento F24',
            self::APERTURA                   => 'Apertura esercizio',
            self::CHIUSURA                   => 'Chiusura esercizio',
            self::GIROCONTO                  => 'Giroconto',
            self::STORNO_GIROCONTO           => 'Storno giroconto',
            self::RETTIFICA                  => 'Rettifica',
            self::RIPIANAMENTO_DEBITO        => 'Ripianamento del debito ereditato',
            self::STORNO_RIPIANAMENTO_DEBITO => 'Storno del ripianamento del debito ereditato',
            self::ACCANTONAMENTO             => 'Accantonamento',
            self::RIPARTO                    => 'Riparto',
            self::RICONCILIAZIONE_BANCARIA   => 'Riconciliazione bancaria',
        };
    }

    public function isUscitaCassa(): bool
    {
        return in_array($this, [
            self::PAGAMENTO_FORNITORE,
            self::PAGAMENTO_F24,
            self::REGOLAZIONE_IMMEDIATA,
            // Dalla 1.11.0-beta.31 (B2, S6) è una scrittura vera: denaro che esce per un credito rimborsato.
            self::RIMBORSO_CONDOMINO,
            // Lo storno di un'entrata di cassa è un'uscita.
            self::STORNO_INCASSO_DIVERSO,
        ]);
    }

    public function isEntrataCassa(): bool
    {
        return in_array($this, [
            self::INCASSO_RATA,
            self::INCASSO_DIVERSO,
            self::RIMBORSO_ASSICURATIVO,
            self::STORNO_PAGAMENTO_FORNITORE,
            // Lo storno di un'uscita di cassa è, per definizione, un rientro.
            self::STORNO_REGOLAZIONE_IMMEDIATA,
            self::STORNO_PAGAMENTO_F24,
            self::ACCANTONAMENTO,
        ]);
    }

    /**
     * Gli storni che sono la scrittura INVERSA di un'altra, collegata da `scrittura_padre_id`:
     * originale e storno si annullano, e il registro marca l'originale «stornata». Elenco
     * esplicito, non `LIKE 'storno_%'`: `storno_credito` comincia allo stesso modo ma è la quota
     * pagata con un credito — figlia di un incasso che resta valido — e con il LIKE quell'incasso
     * usciva «stornato» dal registro di contabilità e sparivano 24,57 dal riepilogo finanziario (trovato il
     * 12/09/2026 sul condominio «Via roma»). `storno_fattura` non porta il padre ma è uno storno
     * vero, e sta nell'elenco per coerenza. Lo storno di un incasso non è qui: è una `rettifica`
     * con l'originale in stato `annullata`.
     */
    public function isStornoDiScrittura(): bool
    {
        return in_array($this, [
            self::STORNO_FATTURA,
            self::STORNO_PAGAMENTO_FORNITORE,
            self::STORNO_REGOLAZIONE_IMMEDIATA,
            self::STORNO_PAGAMENTO_F24,
            self::STORNO_GIROCONTO,
            self::STORNO_INCASSO_DIVERSO,
            self::STORNO_RIPIANAMENTO_DEBITO,
        ]);
    }

    /** @return string[] i valori a database di `isStornoDiScrittura()`, per le query. */
    public static function storniDiScrittura(): array
    {
        return array_values(array_map(fn ($c) => $c->value, array_filter(self::cases(), fn ($c) => $c->isStornoDiScrittura())));
    }

    public function isCicloPassivo(): bool
    {
        return in_array($this, [
            self::FATTURA_ACQUISTO,
            self::NOTA_CREDITO_FORNITORE,
            self::PAGAMENTO_FORNITORE,
            self::STORNO_FATTURA,
            self::STORNO_PAGAMENTO_FORNITORE,
        ]);
    }

    public static function cicloPassivo(): array
    {
        return array_filter(self::cases(), fn($c) => $c->isCicloPassivo());
    }
}