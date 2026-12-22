// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * La richiesta «Usa il credito» non è un bonifico, e la rata che il credito paga tutta lo dice (1.13.0-beta.6, tappa 5, rilievi V1 e V3): «Da pagare
 * adesso», la scheda di una gestione a parte, la riga di «Tutte le rate» e la voce dell'agenda.
 *
 * - **V1.** Con `credito` sulla segnalazione in verifica la frase è `portale.bonifico.credito_in_verifica` con le sigle, non «Il bonifico di € 0,00 …
 *   è in verifica»; con `richiesta_del_credito` sulla rata il badge è `portale.segnalazione.credito_in_verifica` e la riga dice «credito chiesto il …»;
 *   nell'agenda il badge è quello della richiesta del credito, in verifica o da rivedere.
 * - **V3.** Con `paga_il_credito` il pulsante della riga dice «Chiedi allo studio di usare il credito» e apre la finestra sulla rata (la stessa emissione
 *   di prima); senza `segnalabile` (le segnalazioni spente) nessun pulsante della segnalazione. La voce dell'agenda dice lo stesso.
 *
 * Il caso: Mario Rossi, la rata 1 (€ 120,00) che il credito paga tutta; nella riga di «Tutte le rate», la rata 4-21 del palazzo 2 dei casi di prova.
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { RATA_1, bonificoDeiLavoriAParte, daPagareAdessoDiRossi, rataDaPagareAdesso } from '@/lib/portale/bonificoDiProva';
import { posizioneDiProva } from '@/lib/portale/casiDiProva';
import type { VoceDellAgenda } from '@/types/portale';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number, valori?: Record<string, unknown>) => `${chiave}#${numero}${valori ? ` ${JSON.stringify(valori)}` : ''}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const DaPagareAdesso = (await import('./DaPagareAdesso.vue')).default;
const GestioneAParte = (await import('./GestioneAParte.vue')).default;
const RateDellUnita = (await import('./RateDellUnita.vue')).default;
const SchedaDellaVoce = (await import('./agenda/SchedaDellaVoce.vue')).default;
const { badgeDellaVoce } = await import('@/lib/portale/agenda');

const pulito = (t: string | null | undefined) => (t ?? '').split(String.fromCharCode(160)).join(' ').replace(/\s+/g, ' ').trim();

describe('V1: «Da pagare adesso» e la scheda a parte, con la richiesta del credito in verifica', () => {
    test('la frase è la richiesta del credito con la sigla della rata, non «Il bonifico di € 0,00 … è in verifica»', () => {
        const elenco = daPagareAdessoDiRossi({
            cifra: 0, numero_rate: 0, rate: [rataDaPagareAdesso(RATA_1, { segnalazione: 'in_verifica', segnalabile: false, di_serie: false, richiesta_del_credito: true })],
            in_verifica: [{ importo: 0, giorno: '2026-12-17', numero_rate: 1, credito: true, rate: ['1'] }],
        });
        const w = mount(DaPagareAdesso, { props: { elenco, credito: 0 } });
        const frasi = w.findAll('[data-campo="bonifico-in-verifica"]').map((f) => pulito(f.text()));

        expect(frasi).toEqual(['portale.bonifico.credito_in_verifica#1 {"rate":"1"}']);
        // Nessuna frase del bonifico: il badge «In verifica» del bollettino (decisione 1630) vale anche per la richiesta del credito.
        expect(w.text()).not.toMatch(/portale\.bonifico\.in_verifica \{/);
        // La riga della rata: il badge della richiesta del credito.
        expect(pulito(w.find('[data-da-pagare="rata-1"] [data-segnalazione="in_verifica"]').text())).toBe('portale.segnalazione.credito_in_verifica');
    });

    test('due rate nella stessa richiesta: la frase al plurale, con le due sigle', () => {
        const elenco = daPagareAdessoDiRossi({
            cifra: 0, numero_rate: 0, rate: [rataDaPagareAdesso(RATA_1, { segnalazione: 'in_verifica', segnalabile: false, di_serie: false, richiesta_del_credito: true })],
            in_verifica: [{ importo: 0, giorno: '2026-12-17', numero_rate: 2, credito: true, rate: ['1', 'R3'] }],
        });
        const w = mount(DaPagareAdesso, { props: { elenco, credito: 0 } });

        expect(pulito(w.find('[data-campo="bonifico-in-verifica"]').text())).toBe('portale.bonifico.credito_in_verifica#2 {"rate":"1 e R3"}');
    });

    test('un bonifico resta un bonifico: la frase di prima, con la cifra e il giorno, e il badge di prima', () => {
        const elenco = daPagareAdessoDiRossi({
            rate: [rataDaPagareAdesso(RATA_1, { segnalazione: 'in_verifica', segnalabile: false })],
            in_verifica: [{ importo: 20000, giorno: '2026-12-17', numero_rate: 2, credito: false, rate: [] }],
        });
        const w = mount(DaPagareAdesso, { props: { elenco, credito: 0 } });

        expect(pulito(w.find('[data-campo="bonifico-in-verifica"]').text())).toBe('portale.bonifico.in_verifica {"importo":"€ 200,00","giorno":"17/12"}');
        expect(pulito(w.find('[data-da-pagare="rata-1"] [data-segnalazione="in_verifica"]').text())).toBe('portale.segnalazione.in_verifica');
    });

    test('la scheda di una gestione a parte dice lo stesso', () => {
        const bonifico = { ...bonificoDeiLavoriAParte(), in_verifica: [{ importo: 0, giorno: '2026-12-17', numero_rate: 1, credito: true, rate: ['F2'] }] };
        const w = mount(GestioneAParte, { props: { bonifico } });

        expect(w.text()).toContain('portale.bonifico.credito_in_verifica#1 {"rate":"F2"}');
        expect(w.text()).not.toContain('portale.bonifico.in_verifica');
    });
});

describe('V1 e V3: la riga di «Tutte le rate»', () => {
    const unitaCon = (campi: Record<string, Record<string, unknown>>) => {
        const unita = posizioneDiProva(2)!.unita[0];
        for (const [id, valori] of Object.entries(campi)) {
            Object.assign(unita.rate.find((r) => r.id === id)!, valori);
        }

        return unita;
    };

    test('V1: la richiesta del credito in verifica ha il suo badge e «credito chiesto il …», non «Bonifico in verifica» e «segnalato il …»', () => {
        const riga = mount(RateDellUnita, { props: { unita: unitaCon({ '2-21': { richiesta_del_credito: true } }) } as never }).find('[data-rata="2-21"]');

        expect(pulito(riga.find('[data-stato-rata]').text())).toBe('portale.segnalazione.credito_in_verifica');
        expect(riga.find('[data-stato-rata]').attributes('data-tono')).toBe('informazione');
        expect(pulito(riga.find('[data-segnalazione="in_verifica"]').text())).toBe('portale.rate.credito_chiesto_il {"giorno":"10/11"}');
    });

    test('V3: il credito paga tutta la rata: «Chiedi allo studio di usare il credito», e il clic apre la finestra sulla rata', async () => {
        const unita = unitaCon({ '4-21': { paga_il_credito: true, segnalabile: true } });
        const w = mount(RateDellUnita, { props: { unita } as never });
        const pulsante = w.find('[data-rata="4-21"] [data-azione="chiedi-il-credito"]');

        expect(pulito(pulsante.text())).toBe('portale.bonifico.chiedi_il_credito');
        expect(w.find('[data-rata="4-21"] [data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
        await pulsante.trigger('click');
        expect(w.emitted('bonifico')).toEqual([[unita.rate.find((r) => r.id === '4-21')!.promemoria!.id]]);
    });

    test('V3: rifiutata e pagata dal credito, il pulsante chiede ancora il credito, non «Rivedi la segnalazione»', () => {
        const riga = mount(RateDellUnita, { props: { unita: unitaCon({ '3-21': { paga_il_credito: true, richiesta_del_credito: true } }) } as never }).find('[data-rata="3-21"]');

        expect(pulito(riga.find('[data-azione="chiedi-il-credito"]').text())).toBe('portale.bonifico.chiedi_il_credito');
        expect(pulito(riga.find('[data-stato-rata]').text())).toBe('portale.segnalazione.rifiutata');
    });

    test('V3 con le segnalazioni spente: la riga non si segnala, e non c\'è nessun pulsante della segnalazione', () => {
        const riga = mount(RateDellUnita, { props: { unita: unitaCon({ '4-21': { paga_il_credito: true, segnalabile: false } }) } as never }).find('[data-rata="4-21"]');

        expect(riga.find('[data-azione="chiedi-il-credito"]').exists()).toBe(false);
        expect(riga.find('[data-azione="ho-fatto-il-bonifico"]').exists()).toBe(false);
    });

    test('senza `paga_il_credito` il pulsante è quello di prima', () => {
        const riga = mount(RateDellUnita, { props: { unita: unitaCon({ '4-21': { segnalabile: true } }) } as never }).find('[data-rata="4-21"]');

        expect(pulito(riga.find('[data-azione="ho-fatto-il-bonifico"]').text())).toBe('portale.rate.segnala');
    });
});

describe('V1 e V3: la voce dell\'agenda', () => {
    const promemoria = { id: 501, title: 'Scadenza rata 1', description: null, start_time: '2027-01-05T00:00:00', meta: {} } as never;
    const voce = (campi: Partial<VoceDellAgenda>): VoceDellAgenda => ({
        id: 'rata-501', tipo: 'rata', giorno: '2027-01-05', mese: '2027-01', giorno_numero: '05', mese_corto: 'GEN', settimana: 'mar', titolo: 'Rata 1 · ordinaria 2026',
        dettaglio: '', importo: 10000, stato_rata: 'da_pagare', href: null, azione: null, promemoria, segnalabile: true, orario: '', descrizione: '', unita: '',
        posizione_href: '/user.posizione', calendario_url: null, ...campi,
    });
    const statoDelBadge = (v: VoceDellAgenda) => badgeDellaVoce(v).find((b) => b.chiave === 'stato')?.testo;

    test('V1: in verifica e rifiutata, la richiesta del credito ha il suo badge; un bonifico quello di prima', () => {
        expect(statoDelBadge(voce({ stato_rata: 'in_verifica', richiesta_del_credito: true }))).toBe('portale.agenda.stati_rata.credito_in_verifica');
        expect(statoDelBadge(voce({ stato_rata: 'rifiutata', richiesta_del_credito: true }))).toBe('portale.agenda.stati_rata.credito_rifiutato');
        expect(statoDelBadge(voce({ stato_rata: 'in_verifica' }))).toBe('portale.agenda.stati_rata.in_verifica');
        expect(statoDelBadge(voce({ stato_rata: 'rifiutata', richiesta_del_credito: false }))).toBe('portale.agenda.stati_rata.rifiutata');
    });

    test('V3: la rata che il credito paga tutta dice «Chiedi allo studio di usare il credito» nel piede; le altre il pulsante di prima', () => {
        const conIlCredito = mount(SchedaDellaVoce, { props: { voce: voce({ paga_il_credito: true }) } });
        const senza = mount(SchedaDellaVoce, { props: { voce: voce({}) } });

        expect(pulito(conIlCredito.find('[data-azione="segnala-bonifico"]').text())).toBe('portale.bonifico.chiedi_il_credito');
        expect(pulito(senza.find('[data-azione="segnala-bonifico"]').text())).toBe('portale.agenda.azioni.bonifico');
    });
});
