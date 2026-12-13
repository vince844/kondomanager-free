// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 1014 (decisione 1264 (2)): la finestra dello sforo ha due strade, e nessuna è già scelta. Caso: la pulizia scale, preventivo € 2.400,00 e fattura che
 * porta la voce a € 2.520,00 (sforo € 120,00).
 */
import { afterEach, describe, expect, test } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';

import ModalOverrideBudget from './ModalOverrideBudget.vue';
import { giustificazioneDelloSforo } from '@/lib/gestionale/fatture/sforoDellaFattura';

enableAutoUnmount(afterEach);
afterEach(() => { document.body.innerHTML = ''; });

async function apri() {
    const w = mount(ModalOverrideBudget, {
        attachTo: document.body,
        props: {
            show: true, sforoTotale: 12_000, hasSpesePrivate: false, fondiRiserva: [], isProcessing: false,
            vociInSforo: [{ id: 7, nome: 'Pulizia scale', sforoLordoCents: 12_000, giaVersatoCents: 0, residuoNettoStimatoCents: 12_000 }],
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
const conferma = () => [...document.body.querySelectorAll('button')].find((b) => /Conferma e registra/.test(b.textContent ?? ''))! as HTMLButtonElement;

describe('le due strade dello sforo', () => {
    test('il titolo è «Spesa oltre il preventivo» con la voce e la cifra; la spesa ordinaria è la prima strada; i pulsanti sono da 30 px', async () => {
        // Decisione 1333: prima l'ordinaria, nessuna già scelta.
        await apri();
        const testo = document.body.textContent ?? '';

        expect(testo).toContain('Spesa oltre il preventivo');
        expect(testo).not.toContain('Sforamento budget rilevato');
        expect(testo).not.toContain('Eccesso complessivo');
        expect(document.body.querySelector('[data-testid="voci-oltre-il-preventivo"]')?.textContent).toMatch(/Pulizia scale:\s*€\s*120,00 in più del preventivo/);
        expect(testo.indexOf('Spesa ordinaria oltre il preventivo')).toBeLessThan(testo.indexOf('Lavori urgenti (art. 1135 c.c.)'));
        const radio = [...document.body.querySelectorAll<HTMLInputElement>('input[type="radio"]')];
        expect(radio.map((r) => r.value)).toEqual(['rendiconto', 'urgente']);
        expect(radio.some((r) => r.checked)).toBe(false);
        expect(conferma().className).toContain('h-[30px]');
    });

    test('senza una scelta non si conferma, e non si chiede ancora né la motivazione né la strategia', async () => {
        const w = await apri();

        expect(document.body.textContent).toContain('Lavori urgenti (art. 1135 c.c.)');
        expect(document.body.textContent).toContain('Spesa ordinaria oltre il preventivo: si approva con il rendiconto');
        expect(conferma().disabled).toBe(true);
        expect(document.body.textContent).not.toContain('Motivazione dell\'urgenza');
        expect(document.body.textContent).not.toContain('Scegli la strategia di rientro');
        conferma().click();
        expect(w.emitted('confirm')).toBeUndefined();
    });

    test('la finestra non è più alta dello schermo: scorre il corpo, e «Annulla» e «Conferma e registra» restano fuori, sempre in vista', async () => {
        // Prova a video del 09/12/2026: con «Lavori urgenti» e «Fondo di riserva» era alta 977 px in uno schermo da 823, e i due pulsanti non si raggiungevano.
        const w = await apri();
        await scegli(w, 'urgente');
        const corpo = document.body.querySelector('[data-testid="corpo-dello-sforo"]')!;

        expect(corpo.classList.contains('overflow-y-auto')).toBe(true);
        expect(corpo.parentElement!.classList.contains('max-h-[90vh]')).toBe(true);
        expect(corpo.contains(conferma())).toBe(false);
        // Il campo della motivazione può restare sotto il bordo: accanto al pulsante spento c'è scritto che cosa manca.
        const manca = () => document.body.querySelector('[data-testid="che-cosa-manca"]')?.textContent ?? null;
        expect(manca()).toBe('Per registrare scrivi la motivazione dell\'urgenza (almeno 10 caratteri).');
        await scegli(w, 'fondo_riserva');
        expect(manca()).toBe('Per registrare scegli il fondo e scrivi la motivazione dell\'urgenza (almeno 10 caratteri).');
        await scegli(w, 'rendiconto');
        expect(manca()).toBeNull();
        expect(document.body.querySelector('[data-testid="azioni-dello-sforo"]')!.contains(conferma())).toBe(true);
    });

    test('lavori urgenti: la motivazione è obbligatoria, e si conferma con la strada «urgente»', async () => {
        const w = await apri();
        await scegli(w, 'urgente');

        expect(document.body.textContent).toContain('Motivazione dell\'urgenza *');
        expect(conferma().disabled).toBe(true);
        const t = document.body.querySelector('textarea')!;
        t.value = 'Rottura improvvisa della colonna di scarico';
        t.dispatchEvent(new Event('input'));
        await w.vm.$nextTick();
        expect(conferma().disabled).toBe(false);
        conferma().click();

        expect(w.emitted('confirm')![0][0]).toMatchObject({ strada: 'urgente', strategia: 'conguaglio_fine_anno', motivazione: 'Rottura improvvisa della colonna di scarico' });
    });

    test('spesa ordinaria: la nota è facoltativa, niente strategia né citazione dell\'articolo, e si conferma subito', async () => {
        const w = await apri();
        await scegli(w, 'rendiconto');

        expect(document.body.textContent).toContain('Nota (facoltativa)');
        expect(document.body.textContent).not.toContain('Scegli la strategia di rientro');
        expect(document.body.textContent).not.toContain('Motivazione dell\'urgenza');
        expect(conferma().disabled).toBe(false);
        conferma().click();
        expect(w.emitted('confirm')![0][0]).toEqual({ strada: 'rendiconto', strategia: 'conguaglio_fine_anno', fondoId: null, motivazione: '' });
    });

    test('la nota «aumento ISTAT» arriva con la conferma', async () => {
        const w = await apri();
        await scegli(w, 'rendiconto');
        const t = document.body.querySelector<HTMLTextAreaElement>('[data-testid="nota-sforo-ordinario"]')!;
        t.value = ' aumento ISTAT ';
        t.dispatchEvent(new Event('input'));
        await w.vm.$nextTick();
        conferma().click();

        expect(w.emitted('confirm')![0][0]).toMatchObject({ strada: 'rendiconto', motivazione: 'aumento ISTAT' });
    });
});

describe('la giustificazione mandata al server', () => {
    const voci = { motivazione: 'aumento ISTAT', importoCents: 12_000, strategia: 'conguaglio_fine_anno' as const, fondoId: null, timestamp: '2026-12-09T10:00:00Z' };

    test('spesa ordinaria: strada «rendiconto», sforo € 120,00, conguaglio, nessun fondo', () => {
        expect(giustificazioneDelloSforo({ ...voci, strada: 'rendiconto' }, null)).toMatchObject({
            strada: 'rendiconto', importo_sforo: 12_000, strategia_rientro: 'conguaglio_fine_anno', fondo_patrimoniale_id: null, motivazione: 'aumento ISTAT',
        });
    });

    test('lavori urgenti: nessuna chiave «strada», come prima', () => {
        expect(giustificazioneDelloSforo({ ...voci, strada: 'urgente', motivazione: 'Rottura improvvisa' }, null)).not.toHaveProperty('strada');
    });

    // Cambiata dopo il rilievo M1 dello scettico della tappa 2 (decisione 1274 (1)): prima la scelta «Spesa ordinaria» con un imprevisto urgente nella stessa
    // fattura diventava urgente per intero in silenzio (€ 170,00 da ratificare). Ora sceglie l'amministratore: «Spesa ordinaria» ratifica la sola spesa
    // urgente (€ 50,00) e porta la parte oltre il preventivo (€ 120,00) a parte, con il rendiconto; «Lavori urgenti» ratifica tutta la fattura (€ 170,00).
    // Le prove della finestra e del payload completo: `ModalOverrideBudgetFatturaMista.test.ts`.
    test('con un imprevisto urgente nella stessa fattura, «Spesa ordinaria» ratifica la sola spesa urgente e porta la parte con il rendiconto a parte', () => {
        const g = giustificazioneDelloSforo({ ...voci, strada: 'rendiconto', motivazione: '' }, { motivazione: 'Perdita improvvisa', importoCents: 5_000, strategia: 'conguaglio_fine_anno', fondoId: null });
        expect(g).not.toHaveProperty('strada');
        expect(g).toMatchObject({ motivazione: 'Perdita improvvisa', importo_sforo: 5_000, parte_con_il_rendiconto: { importo: 12_000, nota: '' } });
    });

    test('con un imprevisto urgente nella stessa fattura, «Lavori urgenti» ratifica tutta la fattura e unisce la nota delle voci', () => {
        const g = giustificazioneDelloSforo({ ...voci, strada: 'urgente', motivazione: 'pulizie' }, { motivazione: 'Perdita improvvisa', importoCents: 5_000, strategia: 'conguaglio_fine_anno', fondoId: null });
        expect(g).toMatchObject({ motivazione: 'Perdita improvvisa — pulizie', importo_sforo: 17_000 });
        expect(g).not.toHaveProperty('parte_con_il_rendiconto');
    });
});
