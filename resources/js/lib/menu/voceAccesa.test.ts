// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/** La voce del menu resta accesa dentro la sua pagina (Coda 1069): filtri, seconda pagina, scheda, moduli. */

import { describe, expect, test } from 'vitest';
import { voceAccesa } from './voceAccesa';

describe('voceAccesa', () => {
    test.each([
        ['/admin/segnalazioni', '/admin/segnalazioni'],
        ['/admin/segnalazioni?priority[]=alta&page=2', '/admin/segnalazioni'],
        ['/admin/segnalazioni/66', '/admin/segnalazioni'],
        ['/admin/segnalazioni/66/edit', '/admin/segnalazioni'],
        ['/condomini/create', '/condomini'],
        ['/admin/inbox?vista=urgenti', 'https://studio.example/admin/inbox'],
        ['/impostazioni/generali', '/impostazioni'],
        ['/utenti/95/edit', '/impostazioni'],
        ['/ruoli', '/impostazioni'],
        ['/inviti?page=2', '/impostazioni'],
        ['/logs', '/impostazioni'],
        ['/system/upgrade/whats-new', '/impostazioni'],
        ['/admin/categorie', '/admin/documenti'],
        ['/admin/categorie-fornitore', '/admin/fornitori'],
        ['/user/documenti/create', '/user/categorie-documenti'],
    ])('%s accende %s', (pagina, voce) => {
        expect(voceAccesa(pagina, voce)).toBe(true);
    });

    test.each([
        ['/admin/comunicazioni/3', '/admin/segnalazioni'],
        ['/admin/categorie-fornitore', '/admin/documenti'],
        ['/admin/categorie', '/admin/fornitori'],
        ['/settings/profile', '/impostazioni'],
        ['/condomini-vecchi', '/condomini'],
        ['/admin/dashboard', undefined],
    ])('%s non accende %s', (pagina, voce) => {
        expect(voceAccesa(pagina, voce)).toBe(false);
    });

    test('una voce può valere anche per altre pagine: nel menu in alto la dashboard vale anche per l\'Action inbox', () => {
        expect(voceAccesa('/admin/inbox', '/admin/dashboard', ['/admin/inbox'])).toBe(true);
        expect(voceAccesa('/admin/inbox', '/admin/dashboard')).toBe(false);
    });
});
