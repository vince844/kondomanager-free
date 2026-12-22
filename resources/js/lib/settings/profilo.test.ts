// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { describe, expect, test } from 'vitest';
import { etichettaRuolo, raggruppaNotifiche } from './profilo';

describe('raggruppaNotifiche', () => {
    test('raggruppa i tipi reali per area operativa e omette i gruppi vuoti', () => {
        const gruppi = raggruppaNotifiche([
            { type: 'new_communication', label: 'Nuova comunicazione', enabled: true },
            { type: 'ticket_assigned', label: 'Segnalazione assegnata', enabled: false },
            { type: 'error_reported', label: 'Errore avvisato', enabled: true },
        ]);

        expect(gruppi.map((g) => g.chiave)).toEqual(['bacheca', 'segnalazioni', 'moderazione']);
        expect(gruppi[0].voci).toHaveLength(1);
        expect(gruppi[1].voci).toHaveLength(1);
        expect(gruppi[2].voci).toHaveLength(1);
    });

    test('raccoglie eventuali tipi non mappati nel gruppo di ripiego senza perderli', () => {
        const gruppi = raggruppaNotifiche([
            { type: 'tipo_0', label: 'Notifica 0', enabled: true },
            { type: 'tipo_1', label: 'Notifica 1', enabled: false },
        ]);

        expect(gruppi).toHaveLength(1);
        expect(gruppi[0].chiave).toBe('altre');
        expect(gruppi[0].voci.map((v) => v.type)).toEqual(['tipo_0', 'tipo_1']);
    });

    test('restituisce un elenco vuoto se non ci sono preferenze', () => {
        expect(raggruppaNotifiche([])).toEqual([]);
    });
});

describe('etichettaRuolo', () => {
    test('traduce i ruoli principali in etichette leggibili', () => {
        expect(etichettaRuolo('amministratore')).toBe('Amministratore');
        expect(etichettaRuolo('collaboratore')).toBe('Collaboratore');
        expect(etichettaRuolo('fornitore')).toBe('Fornitore');
        expect(etichettaRuolo('utente')).toBe('Condòmino');
        expect(etichettaRuolo('segreteria')).toBe('Segreteria');
    });
});
