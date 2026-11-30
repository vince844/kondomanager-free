// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La guida del pagamento a fornitore dice la regola delle voci della commissione come la applicano il modulo (`vociOfferte` in
 * `resources/js/lib/gestionale/pagamenti/voceCommissione.ts`) e il server (`VoceDellaCommissione::verifica()`): una voce di spesa della gestione delle
 * fatture, o di una gestione ordinaria dello stesso esercizio (Coda 553: la commissione dei lavori sulle spese bancarie dell'ordinaria); la proposta è la
 * voce dell'ultima commissione di quella gestione. Le guide sono solo in italiano.
 */
import { describe, expect, test } from 'vitest';
import { mount } from '@vue/test-utils';

import PagamentoFornitoreGuide from './PagamentoFornitoreGuide.vue';

const passa = { template: '<div><slot /></div>' };

function testo(): string {
    const w = mount(PagamentoFornitoreGuide as never, {
        props: { open: true } as never,
        global: {
            stubs: {
                Sheet: passa, SheetContent: passa, SheetHeader: passa, SheetTitle: passa, SheetDescription: passa,
                Tabs: passa, TabsList: passa, TabsTrigger: passa, TabsContent: passa,
            },
        },
    });
    const t = (w.text() ?? '').replace(/\s+/g, ' ');
    w.unmount();

    return t;
}

describe('la guida del pagamento a fornitore', () => {
    test('la commissione va su una voce di spesa della gestione delle fatture o di un\'ordinaria dello stesso esercizio, non solo della gestione delle fatture', () => {
        const t = testo();

        expect(t).toContain('La commissione va sulla voce di spesa che scegli: una voce della gestione delle fatture, o di una gestione ordinaria dello stesso esercizio');
        expect(t).toContain('per esempio le spese bancarie dell\'ordinaria, anche per i lavori di una straordinaria');
        expect(t).toContain('Il modulo propone la voce dell\'ultima commissione di quella gestione.');
        expect(t).not.toContain('della gestione delle fatture: entra nel consuntivo');
    });
});

describe('la guida del pagamento: i contanti e la nota senza ritenuta', () => {
    test('i contanti: quando si ferma, il motivo, a chi, e gli articoli (che la finestra non dice)', () => {
        const t = testo();

        expect(t).toContain('Quando si ferma: il metodo è «Contanti», o il denaro esce dalla cassa dei contanti (anche con «Bonifico»).');
        expect(t).toContain('Per chi: ogni fattura pagata così, con o senza ritenuta. Non le piccole spese e la regolazione immediata.');
        expect(t).toContain('art. 1129 c. 7 c.c.');
        expect(t).toContain('art. 25-ter c. 2-ter DPR 600/1973; dal 1° gennaio 2027 art. 40 del D.Lgs. 33/2025');
        expect(t).toContain('art. 11 c. 1 D.Lgs. 471/1997');
        expect(t).toContain('Questa regola sulla ritenuta non vale per i professionisti.');
        expect(t).toContain('Vale anche per l\'uscita dalla cassa dei contanti.');
    });

    test('la nota senza ritenuta: le cifre, «Correggi la nota» e «Paga comunque» con il perché', () => {
        const t = testo();

        expect(t).toContain('Quando si ferma: la nota non ha la ritenuta, la fattura dello stesso fornitore sì.');
        expect(t).toContain('Correggi la nota: apri la nota, accendi la ritenuta, poi torna a pagare.');
        expect(t).toContain('Paga comunque: se la nota è giusta così (per esempio corregge solo l\'IVA). Scrivi il perché: resta nel pagamento.');
        expect(t).not.toContain('Quattro controlli');
    });
});
