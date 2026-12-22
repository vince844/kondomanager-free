// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * La pagina di modifica di una segnalazione (pannello): la riga sotto la tendina «Pubblicata».
 *
 * Scegliere «Pubblicata» e salvare non approva (decisione 127.2). Su una segnalazione in moderazione — come nasce
 * quella aperta dal portale da un condòmino di serie — chi approva le segnalazioni ha accanto la tendina
 * «Approvazione», che si salva con «Salva» (decisione 303: le prove sono in `SegnalazioniEditAssegnazione.test.ts`);
 * a chi non le approva la riga sotto la tendina dice chi lo fa. Su una approvata la riga non c'è.
 *
 * Aperta e mandata senza toccare niente, la pagina manda i dati ricevuti (una privata senza residenti
 * compresa: il server la salva com'è, `tests/Feature/Portale/ResidentiDiUnaPrivataTest.php`).
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, shallowMount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { template: '<div />' },
    Link: { template: '<a><slot /></a>' },
    usePage: () => ({ props: { auth: { user: { id: 1, roles: ['amministratore'], permissions: [] } } } }),
}));
// I permessi di chi apre la pagina: `null` = tutti (l'amministratore), altrimenti l'elenco dei concessi.
const permessi = vi.hoisted(() => ({ concessi: null as string[] | null }));
vi.mock('@/composables/permissions', () => ({
    usePermission: () => ({
        generatePath: (p: string) => `/${p}`, generateRoute: (n: string) => n, hasRole: () => true,
        hasPermission: (chiesti: string[]) => permessi.concessi === null || chiesti.some((p) => permessi.concessi!.includes(p)),
    }),
}));
(globalThis as Record<string, unknown>).route = (nome: string) => `/${nome}`;

const SegnalazioniEdit = (await import('./SegnalazioniEdit.vue')).default;

function segnalazione(campi: Record<string, unknown> = {}) {
    return {
        id: 9, subject: "Muffa nell'angolo della camera «nord»", description: "Prima riga\nseconda riga",
        priority: 'urgente', stato: 'in lavorazione', is_private: true, is_published: false, is_approved: false,
        is_featured: true, can_comment: false,
        condominio: { option: { value: 3, label: 'Condominio Aurora' }, full: { nome: 'Condominio Aurora' } },
        anagrafiche: [],
        ...campi,
    };
}

function monta(campi: Record<string, unknown> = {}, altre: Record<string, unknown> = {}) {
    return shallowMount(SegnalazioniEdit, {
        props: { condomini: [], anagrafiche: [], segnalazione: segnalazione(campi), ...altre },
        global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
    });
}

beforeEach(() => {
    permessi.concessi = null;
    vi.spyOn(router, 'put').mockImplementation(() => undefined as never);
    vi.mocked(router.put).mockClear();
});

describe('SegnalazioniEdit — la riga sotto la tendina «Pubblicata» (decisioni 127.2 e 303)', () => {
    test('su una segnalazione in moderazione chi approva ha la tendina «Approvazione», non la riga che manda allo scudo', () => {
        for (const pagina of [monta({ is_approved: false, is_published: false }), monta({ is_approved: 0, is_published: 1 })]) {
            expect(pagina.find('[data-campo="approvazione"]').exists()).toBe(true);
            expect(pagina.text()).not.toContain('segnalazioni.publication.needs_approval');
        }
    });

    test('su una segnalazione approvata la riga non c\'è, in bozza o pubblicata', () => {
        expect(monta({ is_approved: true, is_published: true }).text()).not.toContain('segnalazioni.publication.needs_approval');
        expect(monta({ is_approved: 1, is_published: 0 }).text()).not.toContain('segnalazioni.publication.needs_approval');
    });

    test('aperta e mandata senza toccare niente, una privata senza residenti manda i dati ricevuti', () => {
        const pagina = monta();

        (pagina.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();

        const chiamata = vi.mocked(router.put).mock.calls.at(-1)!;
        expect(chiamata[0]).toBe('/segnalazioni.update');
        expect(chiamata[1]).toEqual({
            subject: "Muffa nell'angolo della camera «nord»", description: "Prima riga\nseconda riga",
            priority: 'urgente', stato: 'in lavorazione', condominio_id: 3, can_comment: false, is_featured: true,
            is_published: false, anagrafiche: [], is_approved: false, avvisa_destinatari: false, dove: null, dove_altro: '',
        });
    });
});

describe('SegnalazioniEdit — la riga sotto la tendina dice chi approva solo a chi non può approvare', () => {
    // Chi ha «Approva segnalazioni» approva dalla tendina accanto: non gli serve una frase. A chi non ce l'ha — il
    // collaboratore di serie, per segnalazioni e comunicazioni — la riga dice chi approva, come la frase dei
    // residenti di una privata.
    test('chi approva non legge nessuna delle due frasi: ha la tendina', () => {
        permessi.concessi = ['Approva segnalazioni'];
        const pagina = monta({ is_approved: false, is_published: false });
        expect(pagina.text()).not.toContain('segnalazioni.publication.needs_approval');
        expect(pagina.text()).not.toContain('segnalazioni.publication.waiting_approver');
        expect(pagina.find('[data-campo="approvazione"]').exists()).toBe(true);
    });

    test('chi non approva legge chi approva, non lo scudo, e non ha la tendina', () => {
        permessi.concessi = [];
        for (const pagina of [monta({ is_approved: false, is_published: false }), monta({ is_approved: false, is_published: true })]) {
            const testo = pagina.text();
            expect(testo).toContain('segnalazioni.publication.waiting_approver');
            expect(testo).not.toContain('segnalazioni.publication.needs_approval');
            expect(pagina.find('[data-campo="approvazione"]').exists()).toBe(false);
        }
    });

    test('il permesso di approvare un\'altra entità non conta', () => {
        permessi.concessi = ['Approva comunicazioni'];
        expect(monta({ is_approved: false, is_published: false }).text()).toContain('segnalazioni.publication.waiting_approver');
    });

    test('su un oggetto approvato la riga non c\'è, con o senza il permesso', () => {
        for (const concessi of [[], ['Approva segnalazioni']]) {
            permessi.concessi = concessi;
            const testo = monta({ is_approved: true, is_published: true }).text();
            expect(testo).not.toContain('segnalazioni.publication.waiting_approver');
            expect(testo).not.toContain('segnalazioni.publication.needs_approval');
        }
    });
});

describe('SegnalazioniEdit — un destinatario che non è più nel palazzo', () => {
    // La stessa forma di `ComunicazioniEdit`: aperta e inviata senza toccare niente, la segnalazione resta
    // indirizzata a chi lo era, anche a chi nel frattempo è stato staccato dal palazzo. Qui l'elenco è
    // quello di tutte le anagrafiche e nessun filtro guarda il palazzo all'apertura: è la guardia.
    const ANNA = { id: 41, nome: 'Anna Neri' };
    const BRUNO = { id: 42, nome: 'Bruno Galli' };
    const dati = { is_private: false, is_published: true, is_approved: true, anagrafiche: [ANNA, BRUNO] };

    test('aperta e inviata senza toccare niente, e dopo che il server la rimanda, il corpo porta tutti i destinatari ricevuti', async () => {
        const pagina = shallowMount(SegnalazioniEdit, {
            props: { condomini: [], anagrafiche: [ANNA] as never, segnalazione: segnalazione(dati) },
            global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
        });
        await flushPromises();
        const submit = () => (pagina.vm as unknown as { $: { setupState: { submit: () => void } } }).$.setupState.submit();

        submit();
        expect(vi.mocked(router.put).mock.calls.at(-1)![1]).toEqual({
            subject: "Muffa nell'angolo della camera «nord»", description: "Prima riga\nseconda riga",
            priority: 'urgente', stato: 'in lavorazione', condominio_id: 3, can_comment: false, is_featured: true,
            is_published: true, anagrafiche: [41, 42], is_approved: true, avvisa_destinatari: false, dove: null, dove_altro: '',
        });

        await pagina.setProps({ segnalazione: segnalazione(dati) });
        await flushPromises();
        submit();
        expect((vi.mocked(router.put).mock.calls.at(-1)![1] as { anagrafiche: number[] }).anagrafiche).toEqual([41, 42]);
    });

    test('dopo un salvataggio rifiutato a palazzo cambiato, il server rimanda la pagina: il palazzo scelto e i destinatari restano', async () => {
        // La stessa forma di `ComunicazioniEdit` (Coda 1065): chi ha cambiato qualcosa ritrova tutto come l'aveva
        // lasciato. Qui il cambio del palazzo non filtra i destinatari: restano tutti.
        const pagina = shallowMount(SegnalazioniEdit, {
            props: { condomini: [], anagrafiche: [ANNA] as never, segnalazione: segnalazione(dati) },
            global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
        });
        await flushPromises();
        const s = (pagina.vm as unknown as { $: { setupState: { submit: () => void; form: Record<string, unknown> } } }).$.setupState;

        s.form.condominio_id = 5;
        await flushPromises();
        expect(s.form.anagrafiche).toEqual([41, 42]);

        await pagina.setProps({ segnalazione: segnalazione(dati) });
        await flushPromises();
        s.submit();

        expect(vi.mocked(router.put).mock.calls.at(-1)![1]).toEqual({
            subject: "Muffa nell'angolo della camera «nord»", description: "Prima riga\nseconda riga",
            priority: 'urgente', stato: 'in lavorazione', condominio_id: 5, can_comment: false, is_featured: true,
            is_published: true, anagrafiche: [41, 42], is_approved: true, avvisa_destinatari: false, dove: null, dove_altro: '',
        });
    });
});

// Fase 2 della 1.12.0-beta.11 (lo scettico del changelog, C1): «Commenti in moderazione» lo cambia solo chi può moderare. Il server ignora il campo
// di chi non modera; il modulo non mostra la casella, come quello delle comunicazioni. Senza la prop la casella non c'è: Vue legge un booleano
// mancante come falso, come nei moduli delle comunicazioni; il server la manda sempre (`ModerazioneSoloAChiModeraTest`).
describe('SegnalazioniEdit — «Commenti in moderazione» solo per chi può moderare', () => {
    function montaCon(puo?: boolean) {
        return shallowMount(SegnalazioniEdit, {
            props: {
                condomini: [], anagrafiche: [], segnalazione: segnalazione({ commenti_moderati: true }),
                ...(puo === undefined ? {} : { puo_scegliere_moderazione: puo }),
            },
            global: { renderStubDefaultSlot: true, mocks: { route: (n: string) => `/${n}` } },
        });
    }

    test('chi non può moderare non vede la casella', () => {
        expect(montaCon(false).find('#commenti_moderati').exists()).toBe(false);
    });

    test('chi può moderare la vede', () => {
        expect(montaCon(true).find('#commenti_moderati').exists()).toBe(true);
    });

    test('senza la prop non la vede: un booleano mancante vale falso', () => {
        expect(montaCon().find('#commenti_moderati').exists()).toBe(false);
    });
});

describe('SegnalazioniEdit — quando il server rimanda la pagina (Coda 1065)', () => {
    type Form = { $: { setupState: { form: Record<string, unknown> } } };
    const form = (pagina: ReturnType<typeof monta>) => (pagina.vm as unknown as Form).$.setupState.form;

    test('dopo un errore, oggetto e descrizione scritti restano anche se «creata 5 minuti fa» è cambiato', async () => {
        const pagina = monta({ created_at: '5 minuti fa' });
        await flushPromises();
        Object.assign(form(pagina), { subject: '', description: "L'acqua scende dal soffitto" });
        await flushPromises();

        await pagina.setProps({ segnalazione: segnalazione({ created_at: '6 minuti fa' }) });
        await flushPromises();

        expect(form(pagina)).toMatchObject({ subject: '', description: "L'acqua scende dal soffitto" });
    });

    test('chi non ha toccato niente vede ogni aggiornamento, non solo il primo', async () => {
        const pagina = monta();
        await flushPromises();
        for (const subject of ['Primo cambio', 'Secondo cambio']) {
            await pagina.setProps({ segnalazione: segnalazione({ subject }) });
            await flushPromises();
            expect(form(pagina).subject).toBe(subject);
        }
    });
});

describe('SegnalazioniEdit — approvare col portale dei condòmini spento (decisione 1555 (1))', () => {
    // A portale spento il server approva ma non pubblica, e non manda l'email: la pagina lo dice prima di «Salva», con la riga del server,
    // appena la tendina dice «approvata» su una segnalazione che i condòmini non vedono.
    const RIGA = "Il portale dei condòmini è spento: la segnalazione resta non pubblicata, nel portale la vede solo chi l'ha scritta e non parte nessuna email.";
    const SPENTO = { portale: { acceso: false, riga: RIGA, url_interruttore: '/impostazioni/generali' } };
    const ACCESO = { portale: { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' } };
    // La riga sotto la tendina, non quella che prende il posto di «Avvisa i destinatari».
    const riga = (pagina: ReturnType<typeof monta>) => {
        const contenitore = pagina.find('[data-riga="portale-spento-approvazione"]');
        return contenitore.exists() ? contenitore.findComponent({ name: 'RigaDelPortaleSpento' }) : contenitore;
    };
    const scegliApprovata = async (pagina: ReturnType<typeof monta>) => {
        (pagina.vm as unknown as { $: { setupState: { cambiaApprovazione: (v: string) => void } } }).$.setupState.cambiaApprovazione('true');
        await flushPromises();
    };

    test('spento, da approvare: la riga non c\'è finché la tendina non dice «approvata», poi c\'è con la frase del server', async () => {
        const pagina = monta({ is_approved: false, is_published: true }, SPENTO);
        expect(riga(pagina).exists()).toBe(false);

        await scegliApprovata(pagina);

        expect(riga(pagina).exists()).toBe(true);
        expect(riga(pagina).props('portale')).toEqual(SPENTO.portale);
    });

    test('spento, approvata in bozza: la riga c\'è subito, perché «Pubblicata» non pubblica', () => {
        expect(riga(monta({ is_approved: true, is_published: false }, SPENTO)).exists()).toBe(true);
    });

    test('spento, già pubblicata: niente riga, resta com\'è', () => {
        expect(riga(monta({ is_approved: true, is_published: true }, SPENTO)).exists()).toBe(false);
    });

    test('acceso: come oggi, niente riga anche approvando', async () => {
        const pagina = monta({ is_approved: false, is_published: true }, ACCESO);
        await scegliApprovata(pagina);

        expect(riga(pagina).exists()).toBe(false);
    });
});

describe('SegnalazioniEdit — «Avvisa i destinatari» col portale dei condòmini spento (decisione 1555 (1), come le comunicazioni)', () => {
    // A portale spento il server non manda nessun avviso dopo la modifica: al posto della casella la riga che lo dice, su una già pubblicata
    // (su una che i condòmini non vedono non c'è niente da avvisare), con le parole del modulo delle comunicazioni.
    const SPENTO = { portale: { acceso: false, riga: 'riga del server', url_interruttore: '/impostazioni/generali' } };
    const ACCESO = { portale: { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' } };
    const casella = (pagina: ReturnType<typeof monta>) => pagina.find('[data-riquadro="avvisa-destinatari"]');
    const rigaAvviso = (pagina: ReturnType<typeof monta>) => pagina.find('[data-riga="portale-spento-avviso"]');

    test('spento, già pubblicata: niente casella, la riga dice prima che non parte nessuna email', () => {
        const pagina = monta({ is_approved: true, is_published: true }, SPENTO);

        expect(casella(pagina).exists()).toBe(false);
        expect(rigaAvviso(pagina).exists()).toBe(true);
        expect(rigaAvviso(pagina).attributes('testo')).toBe('Il portale dei condòmini è spento: salvando non parte nessuna email ai destinatari.');
    });

    test('spento, non ancora nel portale: niente casella e niente riga, non c\'è chi avvisare', () => {
        for (const pagina of [monta({ is_approved: false, is_published: true }, SPENTO), monta({ is_approved: true, is_published: false }, SPENTO)]) {
            expect(casella(pagina).exists()).toBe(false);
            expect(rigaAvviso(pagina).exists()).toBe(false);
        }
    });

    test('acceso, o senza lo stato del portale: la casella come oggi, senza riga', () => {
        for (const pagina of [monta({ is_approved: true, is_published: true }, ACCESO), monta({ is_approved: true, is_published: true })]) {
            expect(casella(pagina).exists()).toBe(true);
            expect(rigaAvviso(pagina).exists()).toBe(false);
        }
    });
});
