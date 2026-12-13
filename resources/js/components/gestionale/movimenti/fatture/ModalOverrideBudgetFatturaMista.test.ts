// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Decisione 1274 (1), rilievi M1 e B1 dello scettico della tappa 2: la finestra dello sforo con un imprevisto urgente nella stessa fattura, e i blocchi dei
 * lavori urgenti che non restano dopo il cambio di strada.
 *
 * Il caso: l'idraulico fattura € 300,00 per la colonna rotta (urgente, fuori preventivo) più € 220,00 su «Manutenzione ordinaria», che ha un preventivo di
 * € 100,00: € 120,00 oltre il preventivo.
 */
import { afterEach, describe, expect, test } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';

import ModalOverrideBudget from './ModalOverrideBudget.vue';
import { giustificazioneDelloSforo, imprevistoUrgente } from '@/lib/gestionale/fatture/sforoDellaFattura';

enableAutoUnmount(afterEach);
afterEach(() => { document.body.innerHTML = ''; });

const voce = { id: 7, nome: 'Manutenzione ordinaria', sforoLordoCents: 12_000, giaVersatoCents: 5_000, residuoNettoStimatoCents: 7_000 };

async function apri(imprevistoUrgenteCents?: number) {
    const w = mount(ModalOverrideBudget, {
        attachTo: document.body,
        props: {
            show: true, sforoTotale: 12_000, hasSpesePrivate: false, fondiRiserva: [], isProcessing: false, vociInSforo: [voce],
            ...(imprevistoUrgenteCents !== undefined ? { imprevistoUrgenteCents } : {}),
        },
    });
    await w.vm.$nextTick();

    return w;
}
const scegli = async (w: Awaited<ReturnType<typeof apri>>, valore: string) => {
    const r = document.body.querySelector<HTMLInputElement>(`input[type="radio"][value="${valore}"]`)!;
    r.checked = true;
    r.dispatchEvent(new Event('change'));
    await w.vm.$nextTick();
};
const scegliStrategia = scegli;
const conferma = () => [...document.body.querySelectorAll('button')].find((b) => /Conferma e registra/.test(b.textContent ?? ''))! as HTMLButtonElement;
const testo = () => (document.body.textContent ?? '').replace(/[\s ]+/g, ' ');

describe('con una spesa urgente fuori preventivo nella stessa fattura', () => {
    test('le due strade restano, «Lavori urgenti» è consigliata ma non già scelta', async () => {
        await apri(30_000);

        expect(testo()).toContain('Lavori urgenti (art. 1135 c.c.)');
        expect(testo()).toContain('Spesa ordinaria oltre il preventivo: si approva con il rendiconto');
        expect(document.body.querySelector('[data-testid="strada-consigliata"]')?.textContent).toBe('Consigliata');
        expect([...document.body.querySelectorAll<HTMLInputElement>('input[type="radio"]')].some((r) => r.checked)).toBe(false);
        expect(conferma().disabled).toBe(true);
    });

    test('la scheda dei lavori urgenti dice che si ratifica tutta la fattura (€ 420,00)', async () => {
        await apri(30_000);

        expect(document.body.querySelector('[data-testid="urgente-ratifica-tutta"]')?.textContent?.replace(/[\s ]+/g, ' ').trim())
            .toBe('Si ratifica tutta la fattura: € 420,00 oltre il preventivo.');
    });

    test('la scheda della spesa ordinaria dice che la spesa urgente (€ 300,00) si ratifica comunque e i € 120,00 si approvano con il rendiconto', async () => {
        await apri(30_000);

        expect(document.body.querySelector('[data-testid="frase-della-fattura-mista"]')?.textContent?.replace(/[\s ]+/g, ' ').trim())
            .toBe('La spesa urgente fuori preventivo, € 300,00, va comunque ratificata: nascono la convocazione e la ratifica. I € 120,00 oltre il preventivo si approvano con il rendiconto.');
        expect(testo()).not.toContain('non nasce nessun compito per l\'assemblea');
    });

    test('«Spesa ordinaria» si conferma con la nota facoltativa, e la strada resta «rendiconto»', async () => {
        const w = await apri(30_000);
        await scegli(w, 'rendiconto');

        expect(conferma().disabled).toBe(false);
        conferma().click();
        expect(w.emitted('confirm')![0][0]).toEqual({ strada: 'rendiconto', strategia: 'conguaglio_fine_anno', fondoId: null, motivazione: '' });
    });

    test('senza l\'imprevisto la finestra è quella di prima: niente «Consigliata», la frase dice che non nasce nessun compito per l\'assemblea', async () => {
        await apri();

        expect(document.body.querySelector('[data-testid="strada-consigliata"]')).toBeNull();
        expect(document.body.querySelector('[data-testid="frase-della-fattura-mista"]')).toBeNull();
        expect(testo()).toContain('non nasce nessun compito per l\'assemblea');
    });
});

describe('la giustificazione con la scelta «Spesa ordinaria» e l\'imprevisto urgente', () => {
    const finestra = { is_ordinario: true, motivazione_sforo: 'Colonna di scarico rotta', strategia_rientro: 'conguaglio_fine_anno', fondo_patrimoniale_id: null };
    const voci = { strada: 'rendiconto' as const, motivazione: ' aumento ISTAT ', importoCents: 12_000, strategia: 'conguaglio_fine_anno' as const, fondoId: null, timestamp: '2026-10-20T10:00:00.000Z' };

    test('lo sforo da ratificare è il solo imprevisto (€ 300,00); la parte di € 120,00 ha la sua chiave; niente «strada» sull\'intero', () => {
        const g = giustificazioneDelloSforo(voci, imprevistoUrgente(finestra, 30_000));

        expect(g).toEqual({
            motivazione: 'Colonna di scarico rotta', importo_sforo: 30_000, timestamp: '2026-10-20T10:00:00.000Z', strategia_rientro: 'conguaglio_fine_anno', fondo_patrimoniale_id: null,
            parte_con_il_rendiconto: { importo: 12_000, nota: 'aumento ISTAT', budget_residuo_al_momento: -12_000 },
        });
        expect(g).not.toHaveProperty('strada');
    });

    test('con «Lavori urgenti» la fattura si ratifica tutta (€ 420,00), com\'era', () => {
        const g = giustificazioneDelloSforo({ ...voci, strada: 'urgente', motivazione: 'pulizie dopo il cantiere' }, imprevistoUrgente(finestra, 30_000));

        expect(g).toMatchObject({ importo_sforo: 42_000, motivazione: 'Colonna di scarico rotta — pulizie dopo il cantiere' });
        expect(g).not.toHaveProperty('parte_con_il_rendiconto');
    });
});

describe('B1: i blocchi dei lavori urgenti non restano dopo il cambio di strada', () => {
    test('il menu del fondo e il già versato si vedono solo con i lavori urgenti', async () => {
        const w = await apri();

        await scegli(w, 'urgente');
        await scegliStrategia(w, 'fondo_riserva');
        expect(testo()).toContain('Seleziona il fondo da utilizzare *');
        await scegliStrategia(w, 'rata_integrativa');
        expect(document.body.querySelector('[data-testid="integrativo-gia-versato"]')).not.toBeNull();

        await scegli(w, 'rendiconto');
        expect(testo()).not.toContain('Seleziona il fondo da utilizzare');
        expect(document.body.querySelector('[data-testid="integrativo-gia-versato"]')).toBeNull();
        expect(document.body.querySelector('[data-testid="integrativo-ricalcola-base"]')).toBeNull();
    });

    test('al cambio di strada si azzerano strategia, fondo e testo: tornando ai lavori urgenti la nota ordinaria non vale come motivazione', async () => {
        const w = await apri();

        await scegli(w, 'urgente');
        await scegliStrategia(w, 'rata_integrativa');
        await scegli(w, 'rendiconto');
        const nota = document.body.querySelector<HTMLTextAreaElement>('[data-testid="nota-sforo-ordinario"]')!;
        nota.value = 'aumento ISTAT';
        nota.dispatchEvent(new Event('input'));
        await w.vm.$nextTick();

        await scegli(w, 'urgente');
        // «aumento ISTAT» è di 13 caratteri: bastava a superare il minimo di 10 della motivazione dell'urgenza.
        expect(document.body.querySelector<HTMLTextAreaElement>('textarea')!.value).toBe('');
        expect(conferma().disabled).toBe(true);
        expect(document.body.querySelector<HTMLInputElement>('input[type="radio"][value="conguaglio_fine_anno"]')!.checked).toBe(true);
        expect(document.body.querySelector('[data-testid="integrativo-gia-versato"]')).toBeNull();
    });
});
