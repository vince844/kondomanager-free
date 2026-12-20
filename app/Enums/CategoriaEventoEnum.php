<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Enums;

/**
 * Le categorie di serie dell'agenda. Il valore è il nome che si legge; la riga nel database si ritrova con la chiave fissa
 * ({@see \App\Models\CategoriaEvento::diSerie()}).
 */
enum CategoriaEventoEnum: string
{
    case MANUTENZIONE = 'Manutenzione';
    case ASSEMBLEA = 'Assemblea';
    case PULIZIA = 'Pulizia';
    case GENERICHE = 'Generiche';
    case RICHIESTE_INTERVENTO = 'Richieste di intervento';
    
    // Categorie Gestionali
    case SCADENZE_AMMINISTRATIVE = 'Scadenze amministrative';
    case SCADENZE_RATE_CONDOMINIALI = 'Scadenze rate';

    public function description(): string
    {
        return match($this) {
            self::MANUTENZIONE => 'Attività tecniche programmate o urgenti.',
            self::ASSEMBLEA => 'Incontri ufficiali tra i condomini.',
            self::PULIZIA => 'Interventi di pulizia ordinaria o straordinaria.',
            self::GENERICHE => 'Eventi generici.',
            self::RICHIESTE_INTERVENTO => 'Segnalazioni dai condomini.',
            self::SCADENZE_AMMINISTRATIVE => 'Promemoria tecnici per l\'amministratore (es. emissione rate).',
            self::SCADENZE_RATE_CONDOMINIALI => 'Scadenze di pagamento rate visibili ai condòmini.',
        };
    }

    /** La chiave fissa (`categorie_evento.slug`). */
    public function chiave(): string
    {
        return match ($this) {
            self::MANUTENZIONE => 'manutenzione',
            self::ASSEMBLEA => 'assemblea',
            self::PULIZIA => 'pulizia',
            self::GENERICHE => 'generiche',
            self::RICHIESTE_INTERVENTO => 'richieste_intervento',
            self::SCADENZE_AMMINISTRATIVE => 'scadenze_amministrative',
            self::SCADENZE_RATE_CONDOMINIALI => 'scadenze_rate',
        };
    }

    /** Il colore con cui nasce: poi lo studio lo cambia. */
    public function colore(): ColoreCategoriaEvento
    {
        return match ($this) {
            self::MANUTENZIONE => ColoreCategoriaEvento::ARANCIONE,
            self::ASSEMBLEA => ColoreCategoriaEvento::VIOLA,
            self::PULIZIA => ColoreCategoriaEvento::CELESTE,
            self::GENERICHE => ColoreCategoriaEvento::GRIGIO,
            self::RICHIESTE_INTERVENTO => ColoreCategoriaEvento::ROSSO,
            self::SCADENZE_AMMINISTRATIVE => ColoreCategoriaEvento::BLU,
            self::SCADENZE_RATE_CONDOMINIALI => ColoreCategoriaEvento::VERDE,
        };
    }
}
