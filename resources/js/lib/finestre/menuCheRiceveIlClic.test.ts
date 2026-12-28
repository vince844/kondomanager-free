// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Un menu aperto sul corpo della pagina da dentro una finestra riceve il clic (Coda 1387).
 *
 * Il caso: in «Prepara le lettere», dal telefono, si apre il menu del canale di Verdi e si tocca «PEC e carta». La finestra aperta spegne i clic su ciò che
 * sta fuori di lei: il tocco attraversava il menu e premeva «Invia 2 email», che stava sotto. Lo stesso nella correzione dei dati del portale e in «Collega
 * a una fattura» della nota di credito. I due pezzi comuni sono `menuFuoriDallaFinestra` sul menu e `restaSeNelMenu` sulla finestra; una finestra nuova che
 * li dimentica rende rossa la prima prova.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

const axiosGet = vi.fn();
const axiosPost = vi.fn();
vi.mock('axios', () => ({ default: { get: (...a: unknown[]) => axiosGet(...a), post: (...a: unknown[]) => axiosPost(...a) } }));
vi.mock('@/composables/permissions', () => ({ usePermission: () => ({ generateRoute: (nome: string) => nome }) }));
(globalThis as unknown as { route: unknown }).route = (nome: string) => `/${nome}`;

const LettereDialog = (await import('@/components/gestionale/lettere/LettereDialog.vue')).default;

const vue = (cartella: string): string[] => readdirSync(cartella, { withFileTypes: true }).flatMap((voce) => {
    const percorso = join(cartella, voce.name);
    return voce.isDirectory() ? vue(percorso) : percorso.endsWith('.vue') ? [percorso] : [];
});
/** Il contenuto di ogni finestra che spegne i clic fuori da sé: `[nome, attributi, corpo]`. */
const finestreDi = (testo: string) => [...testo.matchAll(/<(DialogContent|AlertDialogContent|SheetContent|ConfirmDialog)\b((?:"[^"]*"|[^">])*)>([\s\S]*?)<\/\1>/g)]
    .map(([, nome, attributi, corpo]) => ({ nome, attributi, corpo }));
const menuSulCorpo = (corpo: string) => [...corpo.matchAll(/<v-select\b(?:"[^"]*"|[^">])*>/g)].map(([tag]) => tag).filter((tag) => /append-to-body/.test(tag));

describe('i menu aperti da dentro una finestra', () => {
    const finestre = vue('resources/js').flatMap((file) => finestreDi(readFileSync(file, 'utf8')).map((f) => ({ ...f, file, menu: menuSulCorpo(f.corpo) }))).filter((f) => f.menu.length > 0);

    test('ogni menu sul corpo della pagina riceve i clic, e la finestra non si chiude quando si tocca una voce', () => {
        expect(finestre.length).toBeGreaterThan(10);
        const sbagliati = finestre.filter((f) => f.menu.some((tag) => !/:calculate-position="menu(FuoriDallaFinestra|LargoQuantoLeVoci)"/.test(tag))
            || (/^(Dialog|Sheet)Content$/.test(f.nome) && !/@interact-outside="restaSeNelMenu"/.test(f.attributi)));
        expect(sbagliati.map((f) => f.file)).toEqual([]);
    });
});

describe('«Prepara le lettere»: il canale di una persona', () => {
    const canali = ['email', 'pec_e_carta', 'stampa'];
    const casella = { impostata: true, indirizzo: 'studio@pec.it', perche: null, dove: null, avviso: null };
    const persona = (id: number, nome: string) => ({ id, nome, totale: 64000, righe: 2, credito: 0, canale: 'email', canali, canali_spenti: [], indirizzi: [{ tipo: 'primaria', indirizzo: `p${id}@email.it` }],
        senza_email: false, solo_pec: false, frase_solo_pec: null, pec: `p${id}@pec.it`, pec_comunicata_il: '2026-03-12', pec_non_comunicata: false, pec_partita_oggi: null, scheda: null, senza_indirizzo_postale: false });
    let finestra: VueWrapper | null = null;

    beforeEach(async () => {
        axiosGet.mockResolvedValue({ data: { tipi: [{ tipo: 'sollecito', nome: 'Sollecito', senza_email: false, conservato: true, canali }], testi: { sollecito: 'S' }, conti: [],
            scelta_ricordata: { termini: { sollecito: null }, cassa_id: null, indirizzi: null }, studio_compilato: true, senza_server_posta: false, puo_salvare_il_testo: false, casella_pec: casella } });
        finestra = mount(LettereDialog, { attachTo: document.body, props: { open: false, condominioId: 3, oggi: '2026-12-27', selezione: { tutte: true, ids: [] }, filtri: {}, tipoIniziale: 'sollecito' } });
        await finestra.setProps({ open: true });
        await flushPromises();
        axiosPost.mockResolvedValue({ data: { tipo: 'sollecito', alla: '2026-12-27', gestione: null, conteggi: {}, messaggi: 2, credito: [], senza_niente: [], studio_compilato: true, senza_server_posta: false,
            tetto_messaggi: null, tetto_pec: 20, tetto: 200, oltre_tetto: false, casella_pec: casella, persone: [persona(1, 'Rossi Mario'), persona(2, 'Verdi Luca')] } });
        (document.querySelector('[data-testid="anteprima"]') as HTMLButtonElement).click();
        await flushPromises();
        await new Promise((fatto) => setTimeout(fatto, 0));
    });
    afterEach(() => { finestra?.unmount(); finestra = null; document.body.innerHTML = ''; document.body.removeAttribute('style'); });

    test.each(['canale-2', 'canale-card-2'])('%s: la voce toccata si sceglie, la finestra resta aperta e niente parte', async (campo) => {
        document.querySelector(`[data-testid="${campo}"] .vs__dropdown-toggle`)!.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
        await flushPromises();
        const lista = document.querySelector('body > .vs__dropdown-menu') as HTMLElement;
        expect(document.body.style.pointerEvents).toBe('none');
        expect(lista.style.pointerEvents).toBe('auto');

        const voce = [...lista.querySelectorAll('.vs__dropdown-option')].find((v) => /PEC e carta/.test(v.textContent ?? ''))!;
        const prima = axiosPost.mock.calls.length;
        for (const tipo of ['pointerdown', 'pointerup']) voce.dispatchEvent(new MouseEvent(tipo, { bubbles: true, cancelable: true }));
        voce.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
        await flushPromises();
        await new Promise((fatto) => setTimeout(fatto, 0));
        expect(finestra!.emitted('update:open')).toBeUndefined();
        expect(document.querySelector(`[data-testid="${campo}"] .vs__selected`)?.textContent).toContain('PEC e carta');
        expect(axiosPost.mock.calls.length).toBe(prima);
    });
});
