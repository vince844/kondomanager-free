// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Il pannello della fattura di un debito ereditato, quando la fattura supera il debito: il testo nomina le scelte vere della finestra che si apre
 * («Attesa conguaglio», «Rata integrativa», «Usa fondo riserva»), non quelle di un assistente che non c'è più, e la quadratura non mostra righe
 * «Split extra» che nessuna pagina riempie. Letto montato.
 */
import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as any).route = (nome: string, p?: Record<string, unknown>) => `/${nome}/${Object.values(p ?? {}).join('/')}`;

const WidgetDoubleLock = (await import('./WidgetDoubleLock.vue')).default;

/** La fattura di € 1.500,00 su un debito d'apertura di € 1.000,00: restano € 500,00 da coprire. */
const proprieta = () => ({
    form: { saldo_patrimoniale_id: 5, data_competenza_originaria: null, coperture: [{ importo: 100 }] }, fornitoreId: 1,
    debitiPatrimoniali: [{ id: 5, fornitore_id: 1, importo_disponibile: 100000, descrizione: 'Debito 2025' }],
    contiSpesa: [], fondiRiserva: [], capienzaRataZero: 100000, incassatoRataZero: 0, totaleFatturaLordoCents: 150000,
    bankForecast: null, fatturePregresseRegistrate: [], condominioId: 7,
});

describe('la fattura che supera il debito ereditato', () => {
    test('il testo nomina le tre scelte della finestra', () => {
        const w = mount(WidgetDoubleLock, { props: proprieta() as any, global: { stubs: { vSelect: true, 'v-select': true } } });
        const testo = w.text().replace(/\s+/g, ' ');

        expect(testo).toContain('Restano fuori esattamente');
        expect(testo).toContain('«Attesa conguaglio», «Rata integrativa» o «Usa fondo riserva»');
        expect(testo).not.toContain('Rata Extra');
    });

    test('la quadratura non mostra righe «Split extra»', () => {
        const w = mount(WidgetDoubleLock, { props: proprieta() as any, global: { stubs: { vSelect: true, 'v-select': true } } });

        expect(w.text()).not.toContain('Split extra');
    });
});
