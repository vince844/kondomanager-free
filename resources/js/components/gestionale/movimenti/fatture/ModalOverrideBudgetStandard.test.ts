// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Coda 698: la finestra dello sforo del budget con gli standard della finestra «Configura nuova voce di spesa»: le maiuscole solo a inizio frase, niente
 * scritte sotto i 12 px, i badge squadrati, il tema scuro su ogni colore.
 */
import { afterEach, describe, expect, test, vi } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';

// Il menu: le voci della lista rese con il loro slot, per leggere anche le etichette dei fondi.
vi.mock('vue-select', () => ({
    default: { name: 'MenuFinto', props: ['options', 'modelValue'], template: '<div><div v-for="o in options" :key="o.id"><slot name="option" v-bind="o" /></div></div>' },
}));

const ModalOverrideBudget = (await import('./ModalOverrideBudget.vue')).default;

enableAutoUnmount(afterEach);
afterEach(() => { document.body.innerHTML = ''; });

const FONDO = { id: 90, nome: 'Fondo cassa', tipo: 'fondo', sottotipo_fondo: 'generico', saldo_attuale: 50_000, is_override_assemblea: false };

async function apri(strategia = 'conguaglio_fine_anno') {
    const w = mount(ModalOverrideBudget, {
        attachTo: document.body,
        props: {
            show: true, sforoTotale: 490_000, hasSpesePrivate: false, isProcessing: false,
            fondiRiserva: [FONDO, { ...FONDO, id: 91, nome: 'Fondo lavori', is_override_assemblea: true }],
            vociInSforo: [{ id: 55, nome: 'Spese generali', sforoLordoCents: 400_000, giaVersatoCents: 30_000, residuoNettoStimatoCents: 370_000 },
                { id: 56, nome: 'Ascensore', sforoLordoCents: 90_000, giaVersatoCents: 0, residuoNettoStimatoCents: 90_000 }],
        },
    });
    // Coda 1014: la strada dello sforo non è già scelta; la strategia di rientro è dei lavori urgenti.
    const urgente = document.body.querySelector<HTMLInputElement>('input[type="radio"][value="urgente"]')!;
    urgente.checked = true;
    urgente.dispatchEvent(new Event('change'));
    await w.vm.$nextTick();
    const radio = document.body.querySelector<HTMLInputElement>(`input[type="radio"][value="${strategia}"]`)!;
    radio.checked = true;
    radio.dispatchEvent(new Event('change'));
    await w.vm.$nextTick();
    await new Promise((r) => setTimeout(r, 0));

    return w;
}

const finestra = () => document.body.querySelector('.fixed.inset-0') as HTMLElement;
const testo = () => (finestra().textContent ?? '').replace(/\s+/g, ' ').trim();

/** Le scritte sotto i 12 px, il maiuscolo e i colori chiari senza il loro colore del tema scuro. */
function fuoriStandard(): string[] {
    const errori: string[] = [];
    const chiari = /^(bg|text|border)-(white|slate|gray|amber|blue|emerald|rose|purple|indigo)(-(50|100|200|300|400|500|600|700|800|900))?(\/\d+)?$/;
    for (const el of [finestra(), ...finestra().querySelectorAll('*')]) {
        const classi = (el.getAttribute('class') ?? '').split(/\s+/).filter(Boolean);
        const chi = `${el.tagName.toLowerCase()} «${(el.textContent ?? '').trim().slice(0, 40)}»`;
        for (const c of classi) {
            if (/^text-\[(8|9|10|11)px\]$/.test(c) || c === 'uppercase' || c === 'rounded') errori.push(`${chi}: ${c}`);
            const m = c.match(chiari);
            if (!m || c === 'text-white' || /^bg-(amber|blue|emerald|rose|purple|indigo)-(600|700|800|900)$/.test(c)) continue;
            if (!classi.some((d) => d.startsWith(`dark:${m[1]}-`))) errori.push(`${chi}: ${c} senza dark:${m[1]}-`);
        }
    }

    return [...new Set(errori)];
}

describe('la finestra dello sforo agli standard delle pagine', () => {
    test('le etichette con le maiuscole solo a inizio frase, con le stesse parole', async () => {
        await apri('fondo_riserva');

        for (const etichetta of ['Scegli la strategia di rientro *', '1. Attesa conguaglio', '2. Rata integrativa', '3. Fondo di riserva',
            'Seleziona il fondo da utilizzare *', 'Motivazione dell\'urgenza *', 'Libero', 'Sbloccato (deroga)', 'Conferma e registra']) {
            expect(testo()).toContain(etichetta);
        }
        expect(testo()).not.toContain('2. Rata Integrativa');
    });

    test.each(['conguaglio_fine_anno', 'rata_integrativa', 'fondo_riserva'])('niente scritte sotto i 12 px né in maiuscolo, e il tema scuro: %s', async (strategia) => {
        await apri(strategia);

        expect(fuoriStandard()).toEqual([]);
    });
});

describe('il testo della rata integrativa (Coda 902)', () => {
    test('nomina il piano come lo chiama il programma, non «Piano Rate ordinario integrativo»', async () => {
        await apri('rata_integrativa');

        expect(testo()).toContain('Resta un avviso in Dashboard per ricordarti di creare poi il piano rate «Dalle voci del preventivo» (la rata integrativa).');
        expect(testo()).not.toContain('Piano Rate ordinario integrativo');
    });
});

