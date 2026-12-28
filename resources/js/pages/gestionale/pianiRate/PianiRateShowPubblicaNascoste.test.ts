// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Dopo «Pubblica nascoste» la finestra dice la frase del server (Coda 1302): con «I condòmini vedono la loro posizione» spento i condòmini vedono la
 * scadenza, non l'importo, e la pagina diceva lo stesso «Le rate sono ora visibili». La frase del server è provata in `EmissioneRapidaTest`.
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test } from 'vitest';

const pagina = readFileSync(resolve(__dirname, 'PianiRateShow.vue'), 'utf-8');

test('«Pubblica nascoste» mostra il messaggio del server, e non veste da successo un errore o un avviso', () => {
    const gesto = pagina.slice(pagina.indexOf('const executePublishSilent'), pagina.indexOf('const importiScadenziario'));

    expect(gesto).toContain('const esito = (page.props.flash as any)?.message;');
    expect(gesto).toContain("showFeedback('Pubblicazione completata', esito?.message ??");
    expect(gesto).toContain("showFeedback('Pubblicazione non riuscita', esito.message, true);");
    expect(gesto).toContain("showFeedback('Nessuna rata da pubblicare', esito.message, false, true);");
});
