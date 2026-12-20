// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * I moduli del portale dei condòmini, l'invito, la password del primo accesso e «Benvenuto» (i dati di chi non è ancora collegato, punto 33
 * della tappa 16), quando il server rifiuta il salvataggio.
 *
 * - La pagina porta in vista il primo campo sbagliato e ci mette il cursore.
 * - Il messaggio resta: prima questi moduli lo cancellavano appena il campo riceveva il cursore, e il salto glielo avrebbe
 *   fatto perdere nello stesso momento. Se ne va quando il campo cambia.
 * - Un menu `vue-select` si porta in vista senza aprirlo: la lista aperta copre il messaggio.
 * - Nella modifica di una segnalazione o di una comunicazione, anche dallo studio, il testo scritto resta anche se nel
 *   frattempo i dati della pagina sono cambiati: basta che un «creata 5 minuti fa» diventi «6 minuti fa».
 *
 * Il modulo di Inertia è quello vero; finto è solo l'invio. Anche le traduzioni: `trans()` restituisce la chiave.
 */

import { afterEach, beforeAll, beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { router } from '@inertiajs/core';
import { benvenutoDiProva } from '@/lib/portale/casiDiProva';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 2, roles: ['utente'], permissions: [] } }, flash: {} } }),
}));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/user/${p}`, generateRoute: (n: string) => `user.${n}`, hasRole: () => false, hasPermission: () => true,
    }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
    transChoice: (chiave: string) => chiave,
    wTrans: (chiave: string) => ({ value: chiave }),
    isLoaded: () => true,
    loadLanguageAsync: async () => undefined,
}));
vi.mock('axios', () => ({ default: { get: vi.fn(async () => ({ data: [] })) } }));
const route = (nome: string) => `/${nome}`;
(globalThis as Record<string, unknown>).route = route;

const passa = { template: '<div><slot /></div>' };
const CONDOMINI = [{ value: 3, label: 'Condominio Aurora', id: 3, nome: 'Condominio Aurora' }];

const segnalazione = (campi: Record<string, unknown> = {}) => ({
    id: 9, subject: 'Muffa in camera', description: 'Dietro l\'armadio', priority: 'alta', stato: 'aperta', is_private: false, is_published: true,
    is_approved: true, condominio: { option: { value: 3, label: 'Condominio Aurora' }, full: { id: 3, nome: 'Condominio Aurora' } },
    created_by: { user: { name: 'Mario Rossi' } }, anagrafiche: [], created_at: '5 minuti fa', ...campi,
});
const comunicazione = (campi: Record<string, unknown> = {}) => ({
    id: 4, subject: 'Cena di cortile', description: 'Sabato sera', priority: 'bassa', is_private: false, is_featured: false, is_published: true,
    condomini: { options: [{ value: 3, label: 'Condominio Aurora' }], full: [] }, anagrafiche: [], created_at: '5 minuti fa', ...campi,
});

interface Modulo {
    carica: () => Promise<{ default: unknown }>;
    props: Record<string, unknown>;
    /** Il campo di testo che il server rifiuta: si controlla che riceva il cursore e tenga il messaggio. */
    campo: string;
    /** L'id del campo, quando non è la chiave dell'errore («Benvenuto»: `benvenuto-nome` per `nome`). */
    idCampo?: string;
    /** Un altro errore, più in basso nella pagina, mandato per primo: conta l'ordine della pagina, non quello del server. */
    sotto: string;
}

const MODULI: Record<string, Modulo> = {
    'comunicazioni/user/ComunicazioniNew': {
        carica: () => import('@/pages/comunicazioni/user/ComunicazioniNew.vue'), props: { condomini: CONDOMINI }, campo: 'subject', sotto: 'condomini_ids',
    },
    'comunicazioni/user/ComunicazioniEdit': {
        carica: () => import('@/pages/comunicazioni/user/ComunicazioniEdit.vue'), props: { condomini: CONDOMINI, comunicazione: comunicazione() }, campo: 'description', sotto: 'priority',
    },
    'segnalazioni/user/SegnalazioniEdit': {
        carica: () => import('@/pages/segnalazioni/user/SegnalazioniEdit.vue'), props: { condomini: CONDOMINI, segnalazione: segnalazione() }, campo: 'description', sotto: 'condominio_id',
    },
    'documenti/user/DocumentiNew': {
        carica: () => import('@/pages/documenti/user/DocumentiNew.vue'), props: { condomini: CONDOMINI, limiteFile: '20 MB', categoria: 1, categories: [{ id: 1, name: 'Verbali' }] }, campo: 'name', sotto: 'file',
    },
    'documenti/user/DocumentiEdit': {
        carica: () => import('@/pages/documenti/user/DocumentiEdit.vue'),
        props: { condomini: CONDOMINI, limiteFile: '20 MB', categories: [{ id: 1, name: 'Verbali' }], documento: { id: 7, name: 'Planimetria', description: 'Piano terra', is_published: true, categorie: [{ id: 1, name: 'Verbali' }] } },
        campo: 'description', sotto: 'categorie',
    },
    'inviti/NuovoInvito': {
        carica: () => import('@/pages/inviti/NuovoInvito.vue'), props: { buildings: [{ nome: 'Condominio Aurora', codice_identificativo: 'AUR' }] }, campo: 'emails', sotto: 'buildings',
    },
    'auth/NewUserCreatePassword': {
        carica: () => import('@/pages/auth/NewUserCreatePassword.vue'), props: { email: 'nuovo@example.test', azione: '/password/new?signature=x' }, campo: 'password', sotto: 'password_confirmation',
    },
    // «Salva i miei dati» parte con il nome e l'indirizzo scritti.
    'portale/Benvenuto': {
        carica: () => import('@/pages/portale/Benvenuto.vue'),
        props: { ...benvenutoDiProva(), dati: { ...benvenutoDiProva().dati, indirizzo: 'Via Roma 12, Milano' } },
        campo: 'nome', idCampo: 'benvenuto-nome', sotto: 'pec',
    },
};

const scorri = vi.fn();
let pagina: VueWrapper | null = null;

async function apri(modulo: Pick<Modulo, 'carica' | 'props'>): Promise<VueWrapper> {
    pagina = mount((await modulo.carica()).default as never, {
        props: modulo.props as never,
        attachTo: document.body,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa, AuthLayout: passa, PortaleLayout: passa, VueDatePicker: { template: '<div><input class="dp__input" /></div>' }, teleport: true, UtentiGuide: true,
                GuidaDelBenvenuto: true,
            },
        },
    });
    await flushPromises();

    return pagina;
}

/** Manda il modulo e fa rispondere il server con questi errori. */
async function rifiuta(errori: Record<string, string>): Promise<void> {
    await pagina!.get('form').trigger('submit');
    const chiamate = [...vi.mocked(router.post).mock.calls, ...vi.mocked(router.put).mock.calls];
    expect(chiamate.length, 'il modulo non è partito').toBeGreaterThan(0);
    const opzioni = chiamate.at(-1)![2] as { onError: (e: Record<string, string>) => void; onFinish?: (v: unknown) => void };
    opzioni.onError(errori);
    opzioni.onFinish?.({});
    await flushPromises();
}

const messaggi = () => [...document.querySelectorAll('p')].filter((p) => p.textContent!.trim() && p.parentElement?.style.display !== 'none').map((p) => p.textContent!.trim());

// Il primo caricamento di una pagina compila anche i suoi componenti: fuori dal tempo delle singole prove.
beforeAll(async () => {
    for (const modulo of Object.values(MODULI)) await modulo.carica();
}, 60_000);

beforeEach(() => {
    scorri.mockClear();
    (Element.prototype as unknown as { scrollIntoView: unknown }).scrollIntoView = scorri;
    vi.spyOn(router, 'post').mockImplementation(() => undefined as never);
    vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
    vi.mocked(router.post).mockClear();
    vi.mocked(router.put).mockClear();
});
afterEach(() => {
    pagina?.unmount();
    pagina = null;
    document.body.innerHTML = '';
});

describe('il salto al primo errore nei moduli', () => {
    test.each(Object.entries(MODULI))('%s: il cursore va sul primo campo sbagliato e il messaggio resta', async (_nome, modulo) => {
        await apri(modulo);

        await rifiuta({ [modulo.sotto]: 'Errore più in basso', [modulo.campo]: 'Errore da leggere' });

        const campo = document.getElementById(modulo.idCampo ?? modulo.campo);
        expect(campo, 'il campo non c\'è').not.toBeNull();
        expect(scorri.mock.instances[0]).toBe(campo);
        expect(document.activeElement).toBe(campo);
        expect(messaggi()).toContain('Errore da leggere');
        expect(messaggi()).toContain('Errore più in basso');
    });

    test.each(Object.entries(MODULI).filter(([nome]) => !nome.startsWith('auth/') && !nome.startsWith('inviti/')))(
        '%s: il messaggio se ne va quando il campo cambia, e gli altri restano',
        async (_nome, modulo) => {
            await apri(modulo);
            await rifiuta({ [modulo.sotto]: 'Errore più in basso', [modulo.campo]: 'Errore da leggere' });

            await pagina!.get(`#${modulo.idCampo ?? modulo.campo}`).setValue('Testo corretto');

            expect(messaggi()).not.toContain('Errore da leggere');
            expect(messaggi()).toContain('Errore più in basso');
        },
    );

    test.each([
        ['comunicazioni/user/ComunicazioniNew', 'condomini_ids'],
        ['comunicazioni/user/ComunicazioniEdit', 'condomini_ids'],
        ['segnalazioni/user/SegnalazioniEdit', 'priority'],
        ['documenti/user/DocumentiNew', 'categorie'],
        ['documenti/user/DocumentiEdit', 'categorie'],
    ])('%s: il menu «%s» si porta in vista senza aprirlo', async (nome, chiave) => {
        await apri(MODULI[nome]);

        await rifiuta({ [chiave]: 'Scegline uno' });

        expect(scorri.mock.instances[0]).toBe(document.getElementById(chiave));
        expect(document.querySelector('.vs--open')).toBeNull();
        expect(messaggi()).toContain('Scegline uno');
    });

    test('documenti/user/DocumentiNew: senza file si va al riquadro dove lo si sceglie', async () => {
        await apri(MODULI['documenti/user/DocumentiNew']);

        await rifiuta({ file: 'Scegli un PDF' });

        expect((scorri.mock.instances[0] as unknown as HTMLElement).getAttribute('for')).toBe('file-upload');
    });

    // Dalla tappa 16 il modulo usa il riquadro degli allegati dello studio: il campo è nascosto e si va alla sua etichetta.
    test.each(['comunicazioni/user/ComunicazioniNew'])('%s: con un allegato rifiutato si va al riquadro degli allegati', async (nome) => {
        await apri(MODULI[nome]);

        await rifiuta({ priority: 'Scegli la priorità', allegati: 'File troppo grande' });

        const bersaglio = scorri.mock.instances[0] as unknown as HTMLElement;
        expect(bersaglio.tagName).toBe('LABEL');
        expect(bersaglio.getAttribute('for')).toMatch(/^allegati-file-/);
    });
});

describe('ciò che si è scritto resta, anche se la pagina torna con i dati di prima', () => {
    const DI_MODIFICA: Array<[string, () => Promise<{ default: unknown }>, string, (c?: Record<string, unknown>) => Record<string, unknown>]> = [
        ['segnalazioni/user/SegnalazioniEdit', () => import('@/pages/segnalazioni/user/SegnalazioniEdit.vue'), 'segnalazione', segnalazione],
        ['segnalazioni/SegnalazioniEdit', () => import('@/pages/segnalazioni/SegnalazioniEdit.vue'), 'segnalazione', segnalazione],
        ['comunicazioni/ComunicazioniEdit', () => import('@/pages/comunicazioni/ComunicazioniEdit.vue'), 'comunicazione', comunicazione],
    ];
    const valore = () => (document.getElementById('subject') as HTMLInputElement).value;

    test.each(DI_MODIFICA)('%s: il testo nuovo non torna quello vecchio', async (_nome, carica, chiave, dati) => {
        await apri({ carica, props: { condomini: CONDOMINI, anagrafiche: [], [chiave]: dati() } });
        await pagina!.get('#subject').setValue('Oggetto corretto');

        await pagina!.setProps({ [chiave]: dati({ created_at: '6 minuti fa' }) } as never);
        await flushPromises();

        expect(valore()).toBe('Oggetto corretto');
    });

    test.each(DI_MODIFICA)('%s: chi non ha toccato niente vede ogni aggiornamento, non solo il primo', async (_nome, carica, chiave, dati) => {
        await apri({ carica, props: { condomini: CONDOMINI, anagrafiche: [], [chiave]: dati() } });

        for (const oggetto of ['Cambiato da un collega', 'Cambiato di nuovo']) {
            await pagina!.setProps({ [chiave]: dati({ subject: oggetto }) } as never);
            await flushPromises();

            expect(valore()).toBe(oggetto);
        }
    });
});
