// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * «Password e accesso» (compito 7, fase 5; bozza, scena 2): `resources/js/pages/portale/profilo/Accesso.vue`, con
 * `components/portale/profilo/LaPassword.vue` e `DuePassaggi.vue`. Props di `PaginaAccesso`. `TestaDelProfilo` con la scheda
 * `accesso`; due colonne uguali da `lg`. La password con la sua regola detta prima (il minimo vero, 10), i tre campi e «Cambia
 * la password»; la verifica in due passaggi spiegata in tre passi, con lo stato e «Attiva», che porta alla pagina dei due
 * fattori di oggi.
 * Compito 8 (decisione 716): la card dei due passaggi apre le sue finestre, senza uscire dal portale: «Attiva»
 * (`FinestraDuePassaggi`, modo `attiva`), e da attivi «Nuovi codici di recupero» (la stessa finestra, modo `codici`) e
 * «Disattiva» (`FinestraDisattiva`). Con `apri_attivazione` la finestra si apre da sola.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { accessoDelCaso } from '@/lib/portale/casiDiProva';
import type { PaginaAccesso } from '@/types/portale';

const richieste = vi.hoisted(() => ({ cambia: vi.fn(), sostituisci: vi.fn() }));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, unknown>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
    transChoice: (chiave: string, numero: number) => `${chiave}#${numero}`,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
}));
vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    router: { replace: richieste.sostituisci },
    Head: { name: 'Head', props: ['title'], template: '<div data-head :data-titolo="title" />' },
    Link: { name: 'Link', props: ['href', 'prefetch'], template: '<a data-link :href="href"><slot /></a>' },
}));
vi.mock('@/layouts/PortaleLayout.vue', () => ({
    default: { name: 'PortaleLayout', props: ['conteggi', 'nomePalazzo'], template: '<div data-layout><slot /></div>' },
}));
vi.mock('@/components/portale/profilo/TestaDelProfilo.vue', () => ({
    default: { name: 'TestaDelProfilo', props: ['persona', 'schede', 'scheda'], emits: ['guida'], template: '<div data-testa-finta :data-scheda-di-adesso="scheda" @click="$emit(\'guida\')" />' },
}));
vi.mock('@/components/portale/profilo/GuidaDelProfilo.vue', () => ({
    default: { name: 'GuidaDelProfilo', props: ['open'], emits: ['update:open'], template: '<div data-guida-finta :data-aperta="String(open)" />' },
}));
vi.mock('@/components/portale/profilo/FinestraDuePassaggi.vue', () => ({
    default: { name: 'FinestraDuePassaggi', props: ['open', 'duePassaggi', 'modo'], emits: ['update:open'], template: '<div data-finestra-due-finta :data-aperta="String(open)" :data-modo="modo" />' },
}));
vi.mock('@/components/portale/profilo/FinestraDisattiva.vue', () => ({
    default: { name: 'FinestraDisattiva', props: ['open', 'duePassaggi'], emits: ['update:open'], template: '<div data-finestra-disattiva-finta :data-aperta="String(open)" />' },
}));
vi.mock('@/lib/portale/profilo', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/lib/portale/profilo')>()),
    cambiaLaPassword: richieste.cambia,
}));

const Accesso = (await import('./Accesso.vue')).default;
const { classiDelBadge } = await import('@/lib/portale/casa');
const { giornoInItaliano } = await import('@/lib/portale/posizione');

const monta = (props: PaginaAccesso) => mount(Accesso, { props: props as never });
const conLeClassi = (e: { classes: () => string[] }, classi: string) => classi.split(/\s+/).every((c) => e.classes().includes(c));
const nero = (e: { classes: () => string[] }) => e.classes().some((c) => /^bg-(primary|slate-900|foreground)$/.test(c));

beforeEach(() => {
    richieste.cambia.mockReset();
    richieste.sostituisci.mockReset();
});

describe('la pagina', () => {
    test('il titolo, la testa con la scheda «accesso» e la guida; due colonne uguali da lg, prima la password', async () => {
        const w = monta(accessoDelCaso('con_assemblea'));

        expect(w.find('[data-head]').attributes('data-titolo')).toBe('portale.persona.schede.accesso');
        expect(w.find('[data-testa-finta]').attributes('data-scheda-di-adesso')).toBe('accesso');
        await w.find('[data-testa-finta]').trigger('click');
        expect(w.find('[data-guida-finta]').attributes('data-aperta')).toBe('true');
        const corpo = w.find('[data-riga="corpo"]');
        expect(conLeClassi(corpo, 'grid gap-4 lg:grid-cols-2 lg:items-start')).toBe(true);
        expect(corpo.findAll('[data-riquadro]').map((r) => r.attributes('data-riquadro'))).toEqual(['password', 'due-passaggi']);
        for (const card of corpo.findAll('[data-riquadro]')) {
            expect(conLeClassi(card, 'rounded-xl border bg-card')).toBe(true);
        }
    });
});

describe('la password', () => {
    test('la regola con il minimo vero, i tre campi di password con i loro segnaposto, la nota', () => {
        const card = monta(accessoDelCaso('con_assemblea')).find('[data-riquadro="password"]');

        expect(card.find('h3').text()).toBe('portale.accesso.password.titolo');
        expect(card.text()).toContain('portale.accesso.password.regola {"minimo":10}');
        const campi = card.findAll('input');
        expect(campi.map((c) => c.attributes('data-campo'))).toEqual(['attuale', 'nuova', 'ripeti']);
        expect(campi.map((c) => c.attributes('type'))).toEqual(['password', 'password', 'password']);
        expect(campi.map((c) => c.attributes('autocomplete'))).toEqual(['current-password', 'new-password', 'new-password']);
        expect(campi[1].attributes('placeholder')).toBe('portale.accesso.password.nuova_segnaposto {"minimo":10}');
        expect(campi[2].attributes('placeholder')).toBe('portale.accesso.password.ripeti_segnaposto');
        expect(card.text()).toContain('portale.accesso.password.attuale');
        expect(card.text()).toContain('portale.accesso.password.ripeti');
        expect(card.find('[data-campo="nota"]').text()).toBe('portale.accesso.password.nota');
    });

    test('«Cambia la password» nero, spento finché manca un campo; manda i tre campi di oggi', async () => {
        const props = accessoDelCaso('con_assemblea');
        const card = monta(props).find('[data-riquadro="password"]');
        const cambia = card.find('button[data-azione="cambia"]');
        expect(cambia.attributes('type')).toBe('submit');
        expect(cambia.text()).toBe('portale.accesso.password.cambia');
        expect(nero(cambia)).toBe(true);
        expect(cambia.attributes('disabled')).toBeDefined();

        await card.find('[data-campo="attuale"]').setValue('vecchia');
        await card.find('[data-campo="nuova"]').setValue('una frase lunga');
        expect(cambia.attributes('disabled')).toBeDefined();
        await card.find('[data-campo="ripeti"]').setValue('una frase lunga');
        expect(cambia.attributes('disabled')).toBeUndefined();
        await card.find('form[data-modulo="password"]').trigger('submit');

        expect(richieste.cambia).toHaveBeenCalledTimes(1);
        expect(richieste.cambia.mock.calls[0].slice(0, 2)).toEqual([props.password_url, { current_password: 'vecchia', password: 'una frase lunga', password_confirmation: 'una frase lunga' }]);
    });

    test('gli errori sotto i campi; dopo il cambio i campi si svuotano e la nota dice che è cambiata', async () => {
        const w = monta(accessoDelCaso('con_assemblea'));
        const card = () => w.find('[data-riquadro="password"]');
        richieste.cambia.mockImplementationOnce((_u: string, _d: unknown, o: { onError: (e: Record<string, string>) => void; onFinish?: () => void }) => {
            o.onError({ current_password: 'Non è la password di adesso.', password: 'Almeno 10 caratteri.' });
            o.onFinish?.();
        });
        await card().find('[data-campo="attuale"]').setValue('x');
        await card().find('[data-campo="nuova"]').setValue('corta');
        await card().find('[data-campo="ripeti"]').setValue('corta');
        await card().find('form').trigger('submit');
        await flushPromises();
        expect(card().find('[data-errore="current_password"]').text()).toBe('Non è la password di adesso.');
        expect(card().find('[data-errore="password"]').classes()).toContain('text-destructive');

        richieste.cambia.mockImplementationOnce((_u: string, _d: unknown, o: { onSuccess?: () => void; onFinish?: () => void }) => {
            o.onSuccess?.();
            o.onFinish?.();
        });
        await card().find('form').trigger('submit');
        await flushPromises();
        expect(card().findAll('input').map((c) => (c.element as HTMLInputElement).value)).toEqual(['', '', '']);
        expect(card().find('[data-errore="password"]').exists()).toBe(false);
        expect(card().find('[data-campo="nota"]').text()).toBe('portale.accesso.password.cambiata');
    });
});

describe('la verifica in due passaggi', () => {
    test('non attiva: il badge ambra, i tre passi numerati, la nota e «Attiva», nero, che apre la finestra (non porta più fuori)', async () => {
        const w = monta(accessoDelCaso('con_assemblea'));
        const card = w.find('[data-riquadro="due-passaggi"]');

        expect(card.find('h3').text()).toBe('portale.accesso.due_passaggi.titolo');
        expect(card.text()).toContain('portale.accesso.due_passaggi.testo');
        expect(card.find('[data-campo="stato"]').text()).toBe('portale.persona.sicurezza.non_attiva');
        expect(conLeClassi(card.find('[data-campo="stato"]'), classiDelBadge('attenzione'))).toBe(true);
        const passi = card.findAll('[data-passo]');
        expect(passi.map((p) => p.attributes('data-passo'))).toEqual(['app', 'inquadra', 'scrivi']);
        passi.forEach((p, i) => {
            expect(p.find('.rounded-full').text()).toBe(String(i + 1));
            expect(p.text()).toContain(`portale.accesso.due_passaggi.passi.${p.attributes('data-passo')}.titolo`);
        });
        expect(card.find('[data-campo="nota"]').text()).toBe('portale.accesso.due_passaggi.nota');
        expect(card.find('[data-link]').exists()).toBe(false);
        const attiva = card.find('button[data-azione="attiva"]');
        expect(attiva.attributes('type')).toBe('button');
        expect(attiva.text()).toBe('portale.accesso.due_passaggi.attiva');
        expect(nero(attiva)).toBe(true);
        expect(card.find('[data-kv]').exists()).toBe(false);

        const finestra = () => w.find('[data-finestra-due-finta]');
        expect(finestra().attributes('data-aperta')).toBe('false');
        await attiva.trigger('click');
        expect(finestra().attributes('data-aperta')).toBe('true');
        expect(finestra().attributes('data-modo')).toBe('attiva');
        expect(w.find('[data-finestra-disattiva-finta]').attributes('data-aperta')).toBe('false');
    });

    test('con `apri_attivazione` (da «Attiva i due passaggi» del profilo) la finestra è già aperta', () => {
        const w = monta({ ...accessoDelCaso('con_assemblea'), apri_attivazione: true });

        expect(w.find('[data-finestra-due-finta]').attributes('data-aperta')).toBe('true');
        expect(w.find('[data-finestra-due-finta]').attributes('data-modo')).toBe('attiva');
    });

    test("aperta da sola, l'indirizzo perde `attiva`: «indietro» o una ricarica non la riaprono sul QR (Coda 1196)", async () => {
        window.history.replaceState({}, '', '/user/profilo/accesso?attiva=1&da=casa');
        const w = monta({ ...accessoDelCaso('con_assemblea'), apri_attivazione: true });
        expect(richieste.sostituisci).toHaveBeenCalledTimes(1);
        const chiesto = richieste.sostituisci.mock.calls[0][0];
        expect(chiesto).toMatchObject({ url: '/user/profilo/accesso?da=casa', preserveState: true, preserveScroll: true });
        expect(chiesto.props({ apri_attivazione: true, minimo: 10 })).toEqual({ apri_attivazione: false, minimo: 10 });
        // Le props nuove non chiudono la finestra che Tobia sta usando.
        await w.setProps({ apri_attivazione: false } as never);
        expect(w.find('[data-finestra-due-finta]').attributes('data-aperta')).toBe('true');

        richieste.sostituisci.mockReset();
        monta(accessoDelCaso('con_assemblea'));
        expect(richieste.sostituisci).not.toHaveBeenCalled();
    });

    test('attiva: il badge verde, da quando, che cosa succede, i codici; «Nuovi codici di recupero» e «Disattiva» aprono le loro finestre', async () => {
        const w = monta(accessoDelCaso('in_regola'));
        const card = w.find('[data-riquadro="due-passaggi"]');

        expect(card.find('[data-campo="stato"]').text()).toBe('portale.persona.sicurezza.attiva');
        expect(conLeClassi(card.find('[data-campo="stato"]'), classiDelBadge('positivo'))).toBe(true);
        expect(card.findAll('[data-passo]')).toHaveLength(0);
        expect(card.find('[data-campo="nota"]').exists()).toBe(false);
        // Giro di correzioni 1 del compito 8 (decisione 724, bozza, scena «4 bis»): l'etichetta sopra e il valore sotto, tre colonne
        // da `sm` separate da una riga sottile, una sotto l'altra al telefono; nessun valore spinto in fondo alla riga.
        expect(card.find('[data-kv]').exists()).toBe(false);
        expect(card.find('.text-right').exists()).toBe(false);
        const fatti = card.find('[data-fatti]');
        expect(conLeClassi(fatti, 'grid grid-cols-1 sm:grid-cols-3')).toBe(true);
        const voci = fatti.findAll('[data-fatto]');
        expect(voci.map((v) => v.attributes('data-fatto'))).toEqual(['attiva-dal', 'ogni-accesso', 'codici']);
        const attese: Record<string, [string, string]> = {
            'attiva-dal': ['portale.accesso.due_passaggi.attiva_dal', giornoInItaliano('2026-10-15')],
            'ogni-accesso': ['portale.accesso.due_passaggi.ogni_accesso', 'portale.accesso.due_passaggi.ogni_accesso_valore'],
            codici: ['portale.accesso.due_passaggi.codici', 'portale.accesso.due_passaggi.codici_valore#8'],
        };
        voci.forEach((voce, i) => {
            expect(voce.element.children).toHaveLength(2);
            const [etichetta, valore] = [voce.element.firstElementChild!, voce.element.lastElementChild!];
            expect(['DIV', 'P'].includes(valore.tagName) || valore.classList.contains('block')).toBe(true);
            expect([etichetta.textContent!.trim(), valore.textContent!.trim()]).toEqual(attese[voce.attributes('data-fatto')!]);
            if (i > 0) {
                expect(voce.classes()).toContain('sm:border-l');
            }
        });
        // Il numero è quello che resta (Coda 1272): dopo due accessi con un codice, sei.
        const conSei = accessoDelCaso('in_regola');
        conSei.due_passaggi.codici_rimasti = 6;
        expect(monta(conSei).find('[data-fatto="codici"]').text()).toContain('portale.accesso.due_passaggi.codici_valore#6');
        expect(fatti.find('[data-fatto="attiva-dal"] [data-campo="attiva-dal"]').text()).toBe(giornoInItaliano('2026-10-15'));

        const nuovi = card.find('button[data-azione="nuovi-codici"]');
        expect(nuovi.attributes('type')).toBe('button');
        expect(nuovi.text()).toBe('portale.accesso.due_passaggi.nuovi_codici');
        const disattiva = card.find('button[data-azione="disattiva"]');
        expect(disattiva.attributes('type')).toBe('button');
        expect(disattiva.text()).toBe('portale.accesso.due_passaggi.disattiva');
        expect(disattiva.classes()).toContain('text-destructive');
        expect(card.find('button[data-azione="attiva"]').exists()).toBe(false);

        await nuovi.trigger('click');
        expect(w.find('[data-finestra-due-finta]').attributes('data-aperta')).toBe('true');
        expect(w.find('[data-finestra-due-finta]').attributes('data-modo')).toBe('codici');
        await disattiva.trigger('click');
        expect(w.find('[data-finestra-disattiva-finta]').attributes('data-aperta')).toBe('true');
    });
});
