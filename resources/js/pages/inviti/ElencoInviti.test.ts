// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco degli inviti a card (decisioni 949 e 950).
 *
 * - Le 4 card mostrano quanti inviti ci sono per stato e filtrano l'elenco; il secondo clic torna a «Tutti».
 * - La ricerca per email filtra l'elenco e il conto.
 * - «Nuovo invito» ed «Elimina» chiedono «Crea utenti», come il server (`InvitoController`); con la sola consultazione
 *   l'elenco si legge e basta.
 * - La conferma dell'eliminazione nomina l'indirizzo e manda il DELETE dell'invito giusto.
 * - Il messaggio dell'ultima azione sta sopra l'elenco, sotto i numeri e i filtri (decisione 1349). Dopo un invio l'esito ne
 *   prende il posto: una riga nello stesso punto e, se qualcuno è rimasto fuori, un cassetto che si apre da solo e che «Vedi
 *   com'è andata» riapre (Coda 945, decisioni 991, 992 e 994).
 * - La card ha lo stato nella striscia e i condomini nei badge; la casella sceglie le card della pagina, e con qualcosa di
 *   scelto la barra ha «Rinnova» (solo con uno scaduto) ed «Elimina», con la conferma; «Rinnova» c'è anche nel menu della
 *   card di un invito scaduto (decisione 994).
 *
 * Le regole dei filtri e dell'ordine sono provate in `lib/inviti/elencoInviti.test.ts`; il server in `tests/Feature/Users/InvitiTest.php`.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));
const instradatore = vi.hoisted(() => ({ delete: vi.fn(), post: vi.fn() }));
const paginaInertia = vi.hoisted(() => ({ flash: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    router: instradatore,
    usePage: () => ({
        url: '/inviti',
        props: {
            get flash() { return paginaInertia.flash; },
            schede: { utenti: 3, inviti: 3 },
            auth: { user: { roles: ['amministratore'], get permissions() { return chiGuarda.permessi; } } },
        },
    }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const ElencoInviti = (await import('./ElencoInviti.vue')).default;

const GESTIONE = ['Accesso pannello amministratore', 'Visualizza utenti', 'Crea utenti'];
const CONSULTAZIONE = ['Accesso pannello amministratore', 'Visualizza utenti'];

beforeEach(() => {
    chiGuarda.permessi = GESTIONE;
    instradatore.delete.mockReset();
    instradatore.post.mockReset();
    paginaInertia.flash = {};
});

const passa = { template: '<div><slot /></div>' };

const aurora = { id: 16, codice_identificativo: 'AUR', nome: 'Condominio Aurora' };

// Date lontane dall'oggi di chi lancia la prova: lo stato non cambia con il calendario.
const INVITI = [
    { id: 1, email: 'anna.bianchi@esempio.it', created_at: '2026-01-10T12:00:00Z', expires_at: '2026-01-13T12:00:00Z', accepted_at: '2026-01-11T12:00:00Z', condomini: [aurora] },
    { id: 2, email: 'mario.rossi@esempio.it', created_at: '2026-01-20T12:00:00Z', expires_at: '2026-01-23T12:00:00Z', accepted_at: null, condomini: [aurora] },
    { id: 3, email: 'carla.verdi@esempio.it', created_at: '2099-01-05T12:00:00Z', expires_at: '2099-01-08T12:00:00Z', accepted_at: null, condomini: [] },
];

function monta(inviti: unknown[] = INVITI, altro: Record<string, unknown> = {}) {
    return mount(ElencoInviti as never, {
        props: { inviti, ...altro } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                UtentiLayout: { template: '<div><nav data-azioni><slot name="azioni" /></nav><slot /></div>' },
                Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                MenuFiltroSelect: true,
                BarraPaginazioneElenco: true,
                // Il menu «…» aperto: le voci si vedono senza il portale del menu vero.
                DropdownMenu: passa, DropdownMenuTrigger: passa, DropdownMenuContent: passa,
                DropdownMenuItem: { template: '<button type="button" v-bind="$attrs"><slot /></button>' },
                // Il pulsante della conferma chiude la finestra e poi conferma, nell'ordine di `AlertDialogAction`.
                ConfirmDialog: {
                    name: 'ConfirmDialog',
                    props: ['modelValue', 'title', 'description', 'confirmText', 'cancelText', 'disabled'],
                    emits: ['confirm', 'update:modelValue'],
                    template:
                        '<div v-if="modelValue" data-conferma><h2>{{ title }}</h2><p>{{ description }}</p><button data-conferma-elimina :disabled="disabled" @click="$emit(\'update:modelValue\', false); $emit(\'confirm\')">{{ confirmText }}</button><button data-conferma-annulla>{{ cancelText }}</button></div>',
                },
            },
        },
    });
}

const emailVisibili = (pagina: ReturnType<typeof monta>) => pagina.findAll('[data-email-invito]').map((e) => e.text());

describe('Elenco degli inviti — le 4 card dei numeri', () => {
    test('contano gli inviti per stato', () => {
        const testi = monta().findAll('[data-card-filtro]').map((c) => c.text().replace(/\s+/g, ''));
        expect(testi).toEqual(['Tutti3', 'Nonaccettati1', 'Scaduti1', 'Accettati1']);
    });

    test('«Tutti» è la card scelta all\'apertura', () => {
        expect(monta().find('[data-card-filtro="tutti"]').attributes('aria-pressed')).toBe('true');
    });

    test('un clic tiene solo gli inviti di quello stato; il secondo sulla stessa torna a «Tutti»', async () => {
        const pagina = monta();
        await pagina.find('[data-card-filtro="scaduto"]').trigger('click');
        expect(emailVisibili(pagina)).toEqual(['mario.rossi@esempio.it']);
        expect(pagina.find('[data-conteggio-inviti]').text()).toBe('1 invito');

        await pagina.find('[data-card-filtro="scaduto"]').trigger('click');
        expect(pagina.find('[data-card-filtro="tutti"]').attributes('aria-pressed')).toBe('true');
        expect(emailVisibili(pagina)).toHaveLength(3);
    });

    test('con nessun invito le card non ci sono e lo stato vuoto lo dice', () => {
        const pagina = monta([]);
        expect(pagina.find('[data-card-riepilogo]').exists()).toBe(false);
        expect(pagina.find('[data-stato-vuoto]').text()).toContain('Nessun invito mandato');
    });
});

describe('Elenco degli inviti — ricerca e card', () => {
    test('la ricerca per email filtra le card e il conto', async () => {
        const pagina = monta();
        expect(pagina.find('[data-conteggio-inviti]').text()).toBe('3 inviti');
        await pagina.find('[data-campo="cerca-inviti"]').setValue('ROSSI');
        expect(emailVisibili(pagina)).toEqual(['mario.rossi@esempio.it']);
        expect(pagina.find('[data-conteggio-inviti]').text()).toBe('1 invito');
    });

    test('una ricerca senza risultati mostra lo stato vuoto della ricerca', async () => {
        const pagina = monta();
        await pagina.find('[data-campo="cerca-inviti"]').setValue('nessuno');
        expect(pagina.find('[data-stato-vuoto]').text()).toContain('Nessun invito trovato con questa ricerca');
    });

    test('l\'elenco parte dai più recenti', () => {
        expect(emailVisibili(monta())).toEqual(['carla.verdi@esempio.it', 'mario.rossi@esempio.it', 'anna.bianchi@esempio.it']);
    });

    test('ogni card ha in alto a destra il badge del suo stato, con il pallino, e nella striscia il condominio e la data che conta', () => {
        const pagina = monta();
        const card = (id: number) => pagina.find(`[data-invito-card="${id}"]`);
        // Le parole della striscia sono distanziate dal `gap`, non da spazi: si confrontano senza.
        const striscia = (id: number) => card(id).find('[data-striscia-invito]').text().replace(/\s+/g, '');
        expect(card(1).find('[data-striscia-invito] [data-badge-stato]').exists()).toBe(false);
        expect(card(1).find('[data-badge-stato]').text()).toBe('Accettato');
        expect(striscia(1)).toBe('CondominioAurora·Inviatoil10/01/2026·Accettatoil11/01/2026');
        expect(card(2).find('[data-badge-stato]').text()).toBe('Scaduto');
        expect(striscia(2)).toBe('CondominioAurora·Inviatoil20/01/2026·Scadutoil23/01/2026');
        expect(card(3).find('[data-badge-stato]').text()).toBe('Non accettato');
        expect(striscia(3)).toBe('Nessuncondominio·Inviatoil05/01/2099·Scadeil08/01/2099');
        expect(card(1).find('[data-badge-stato] .rounded-full').exists()).toBe(true);
        expect(card(2).find('[data-striscia-invito] [data-badge-condominio]').text()).toBe('Condominio Aurora');
        expect(card(3).find('[data-badge-condominio]').exists()).toBe(false);
    });
});

describe('Elenco degli inviti — il condominio nella striscia', () => {
    test('con più condomini il primo e «+N», come nelle comunicazioni: il clic apre il cassetto con tutti i nomi', async () => {
        const altri = [{ id: 17, codice_identificativo: 'ROM', nome: 'Via Roma' }, { id: 18, codice_identificativo: 'FER', nome: 'Ferrari SPA' }];
        const pagina = monta([{ ...INVITI[1], condomini: [aurora, ...altri] }]);
        const badge = pagina.get('[data-striscia-invito] [data-apri-condomini]');
        expect(badge.findAll('span').map((s) => s.text())).toEqual(['Condominio Aurora', '+2']);

        await badge.trigger('click');
        const cassetto = pagina.getComponent({ name: 'CassettoCondomini' });
        expect(cassetto.props()).toMatchObject({ open: true, titolo: 'Condomini dell’invito', sottotitolo: 'mario.rossi@esempio.it', nomi: ['Condominio Aurora', 'Via Roma', 'Ferrari SPA'] });
        pagina.unmount();
    });
});

describe('Elenco degli inviti — «Nuovo invito» ed «Elimina» chiedono «Crea utenti»', () => {
    test('con «Crea utenti» c\'è «Nuovo invito», che porta al modulo, e ogni card ha «Elimina»', () => {
        const pagina = monta();
        expect(pagina.find('[data-azione="nuovo-invito"]').attributes('href')).toBe('/inviti.create');
        expect(pagina.findAll('[data-azione-menu="elimina"]')).toHaveLength(3);
    });

    test('con la sola consultazione non ci sono né «Nuovo invito» né il menu delle card', () => {
        chiGuarda.permessi = CONSULTAZIONE;
        const pagina = monta();
        expect(pagina.find('[data-azione="nuovo-invito"]').exists()).toBe(false);
        expect(pagina.find('[data-azione="menu-invito"]').exists()).toBe(false);
        expect(pagina.find('[data-azione-menu="elimina"]').exists()).toBe(false);
        expect(pagina.find('[data-scegli]').exists()).toBe(false);
        expect(pagina.find('[data-scegli-tutti]').exists()).toBe(false);
        expect(emailVisibili(pagina)).toHaveLength(3);
    });
});

describe('Elenco degli inviti — rinnovare e scegliere più inviti (decisione 994)', () => {
    test('«Rinnova» c\'è solo nel menu dell\'invito scaduto, e manda la richiesta di quell\'invito', async () => {
        const pagina = monta();
        expect(pagina.findAll('[data-azione-menu="rinnova"]')).toHaveLength(1);

        await pagina.find('[data-invito-card="2"] [data-azione-menu="rinnova"]').trigger('click');
        expect(instradatore.post).toHaveBeenCalledTimes(1);
        expect(instradatore.post.mock.calls[0][0]).toBe('/inviti.rinnova/2');
    });

    test('scelta una card, la barra prende il posto dei filtri; «Rinnova» c\'è solo con uno scaduto fra gli scelti', async () => {
        const pagina = monta();
        expect(pagina.find('[data-barra-blocco]').exists()).toBe(false);

        await pagina.find('[data-invito-card="3"] [data-scegli]').trigger('click');
        expect(pagina.find('[data-barra-blocco]').exists()).toBe(true);
        expect(pagina.find('[data-campo="cerca-inviti"]').exists()).toBe(false);
        expect(pagina.find('[data-quanti-scelti]').text()).toBe('1 selezionato');
        expect(pagina.find('[data-azione-blocco="elimina"]').exists()).toBe(true);
        expect(pagina.find('[data-azione-blocco="rinnova"]').exists()).toBe(false);

        await pagina.find('[data-invito-card="2"] [data-scegli]').trigger('click');
        expect(pagina.find('[data-azione-blocco="rinnova"]').exists()).toBe(true);
        expect(pagina.find('[data-invito-card="2"]').classes()).toContain('border-foreground/40');
    });

    test('«Elimina» in blocco chiede conferma e manda gli inviti scelti', async () => {
        const pagina = monta();
        await pagina.find('[data-scegli-tutti]').trigger('click');
        expect(pagina.find('[data-quanti-scelti]').text()).toBe('3 selezionati');

        await pagina.find('[data-azione-blocco="elimina"]').trigger('click');
        const conferma = pagina.find('[data-conferma]');
        expect(conferma.find('h2').text()).toBe('Eliminare 3 inviti?');
        expect(conferma.find('p').text()).toBe('I link nelle loro mail non varranno più. Chi si è già registrato tiene il suo accesso.');

        await conferma.find('[data-conferma-elimina]').trigger('click');
        expect(instradatore.post).toHaveBeenCalledTimes(1);
        const [url, dati] = instradatore.post.mock.calls[0];
        expect(url).toBe('/inviti.elimina-in-blocco');
        expect([...(dati as { ids: number[] }).ids].sort()).toEqual([1, 2, 3]);
    });

    test('«Rinnova» in blocco conta solo gli scaduti e dice che gli altri restano come sono', async () => {
        const pagina = monta();
        await pagina.find('[data-invito-card="2"] [data-scegli]').trigger('click');
        await pagina.find('[data-invito-card="3"] [data-scegli]').trigger('click');

        await pagina.find('[data-azione-blocco="rinnova"]').trigger('click');
        const conferma = pagina.find('[data-conferma]');
        expect(conferma.find('h2').text()).toBe("Rinnovare l'invito scaduto?");
        expect(conferma.find('p').text()).toBe(
            "All'indirizzo parte un invito nuovo, che vale tre giorni; il link della mail di prima non varrà più. Uno dei selezionati resta com’è: non è scaduto.",
        );

        await conferma.find('[data-conferma-elimina]').trigger('click');
        expect(instradatore.post.mock.calls[0][0]).toBe('/inviti.rinnova-in-blocco');
    });
});

describe('Elenco degli inviti — «Rinnova» in blocco col portale dei condòmini spento (D4 della tappa 16)', () => {
    const RIGA = 'Il portale dei condòmini è spento: gli inviti non partono. Per invitare i condòmini accendi il portale in Impostazioni generali.';
    const SPENTO = { acceso: false, riga: RIGA, url_interruttore: '/impostazioni/generali' };
    const ACCESO = { acceso: true, riga: null, url_interruttore: '/impostazioni/generali' };

    async function chiedi(portale: unknown, scelti: number[] = [2, 3]) {
        const pagina = monta(INVITI, { portale });
        for (const id of scelti) await pagina.find(`[data-invito-card="${id}"] [data-scegli]`).trigger('click');
        await pagina.find('[data-azione-blocco="rinnova"]').trigger('click');

        return pagina;
    }

    test('la finestra dice prima che non parte niente, con la frase del server, e non manda la richiesta', async () => {
        const pagina = await chiedi(SPENTO);
        const conferma = pagina.find('[data-conferma]');

        expect(conferma.find('h2').text()).toBe('L’invito scaduto resta com’è');
        expect(conferma.find('p').text()).toBe(RIGA);
        expect(conferma.find('[data-conferma-elimina]').text()).toBe('Rinnova');
        expect(conferma.find('[data-conferma-elimina]').attributes('disabled')).toBeDefined();
        expect(conferma.find('[data-conferma-annulla]').text()).toBe('Chiudi');

        await conferma.find('[data-conferma-elimina]').trigger('click');
        expect(instradatore.post).not.toHaveBeenCalled();
    });

    test('con più scaduti lo dice al plurale', async () => {
        const scaduto = { ...INVITI[1], id: 4, email: 'gino.neri@esempio.it' };
        const pagina = monta([...INVITI, scaduto], { portale: SPENTO });
        await pagina.find('[data-scegli-tutti]').trigger('click');
        await pagina.find('[data-azione-blocco="rinnova"]').trigger('click');

        expect(pagina.find('[data-conferma] h2').text()).toBe('I 2 inviti scaduti restano come sono');
        expect(pagina.find('[data-conferma] p').text()).toBe(RIGA);
    });

    test('col portale acceso la finestra di oggi, uguale', async () => {
        const pagina = await chiedi(ACCESO);
        const conferma = pagina.find('[data-conferma]');

        expect(conferma.find('h2').text()).toBe("Rinnovare l'invito scaduto?");
        expect(conferma.find('p').text()).toBe(
            "All'indirizzo parte un invito nuovo, che vale tre giorni; il link della mail di prima non varrà più. Uno dei selezionati resta com’è: non è scaduto.",
        );
        expect(conferma.find('[data-conferma-elimina]').attributes('disabled')).toBeUndefined();
        expect(conferma.find('[data-conferma-annulla]').text()).toBe('Annulla');

        await conferma.find('[data-conferma-elimina]').trigger('click');
        expect(instradatore.post.mock.calls[0][0]).toBe('/inviti.rinnova-in-blocco');
    });
});

describe('Elenco degli inviti — eliminare', () => {
    test('«Elimina» apre la conferma con l\'indirizzo; «Elimina» nella conferma manda il DELETE di quell\'invito', async () => {
        const pagina = monta();
        await pagina.find('[data-invito-card="2"] [data-azione-menu="elimina"]').trigger('click');

        const conferma = pagina.find('[data-conferma]');
        expect(conferma.find('h2').text()).toBe('Eliminare l\'invito a mario.rossi@esempio.it?');
        expect(conferma.find('p').text()).toBe('Il link nella mail non varrà più: per far registrare questa persona servirà un nuovo invito.');
        expect(conferma.findAll('button').map((b) => b.text())).toEqual(['Elimina', 'Annulla']);

        await conferma.find('[data-conferma-elimina]').trigger('click');
        expect(instradatore.delete).toHaveBeenCalledTimes(1);
        expect(instradatore.delete.mock.calls[0][0]).toBe('/inviti.destroy/2');
    });

    test('per un invito accettato la conferma dice che l\'accesso della persona resta', async () => {
        const pagina = monta();
        await pagina.find('[data-invito-card="1"] [data-azione-menu="elimina"]').trigger('click');
        expect(pagina.find('[data-conferma] p').text()).toContain('si è già registrata e il suo accesso resta');
    });

    test('un doppio clic sulla conferma manda una richiesta sola', async () => {
        const pagina = monta();
        await pagina.find('[data-invito-card="3"] [data-azione-menu="elimina"]').trigger('click');
        // Due conferme di fila, prima che la richiesta finisca.
        const finestra = pagina.findAllComponents({ name: 'ConfirmDialog' })[0];
        finestra.vm.$emit('confirm');
        finestra.vm.$emit('confirm');
        expect(instradatore.delete).toHaveBeenCalledTimes(1);
        expect(instradatore.delete.mock.calls[0][0]).toBe('/inviti.destroy/3');
    });
});

describe('Elenco degli inviti — le pagine solo quando servono', () => {
    const molti = (n: number) =>
        Array.from({ length: n }, (_, i) => ({
            id: i + 1,
            email: `persona${i + 1}@esempio.it`,
            created_at: `2026-01-${String((i % 28) + 1).padStart(2, '0')}T12:00:00Z`,
            expires_at: '2099-01-01T12:00:00Z',
            accepted_at: null,
            condomini: [],
        }));

    test('con pochi inviti non c\'è la barra delle pagine', () => {
        expect(monta().find('barra-paginazione-elenco-stub').exists()).toBe(false);
    });

    test('con più inviti di una pagina la barra c\'è e si vedono i primi 15', () => {
        const pagina = monta(molti(20));
        expect(pagina.find('barra-paginazione-elenco-stub').exists()).toBe(true);
        expect(pagina.findAll('[data-invito-card]')).toHaveLength(15);
        expect(pagina.find('[data-conteggio-inviti]').text()).toBe('20 inviti');
    });
});

describe('Elenco degli inviti — l\'esito dell\'invio (Coda 945, decisioni 991, 992 e 994)', () => {
    const PARTITI = [
        { email: 'nuova@esempio.it', rinnovato: false, scade_il: '2099-01-08' },
        { email: 'tornata@esempio.it', rinnovato: true, scade_il: '2099-01-08' },
    ];
    const ESITO = {
        partiti: PARTITI,
        fuori: [
            { email: 'registrata@esempio.it', motivo: 'account', scheda_href: '/admin/anagrafiche/7', scade_il: null },
            { email: 'attesa@esempio.it', motivo: 'invitato', scheda_href: null, scade_il: '2099-01-08' },
        ],
    };

    // Il cassetto vero, con le parti del `Sheet` che disegnano il loro contenuto qui e non in fondo alla pagina.
    const passaSheet = { template: '<div><slot /></div>' };
    const conCassetto = (inviti: unknown[] = INVITI) =>
        mount(ElencoInviti as never, {
            props: { inviti } as never,
            global: {
                mocks: { route },
                stubs: {
                    AppLayout: passa,
                    UtentiLayout: passa,
                    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
                    Sheet: { props: ['open'], template: '<div v-if="open" data-sheet-aperto><slot /></div>' },
                    SheetContent: passaSheet,
                    SheetHeader: passaSheet,
                    SheetTitle: { template: '<h2><slot /></h2>' },
                    SheetDescription: passaSheet,
                    SheetClose: { template: '<button type="button"><slot /></button>' },
                    BarraPaginazioneElenco: true,
                    MenuFiltroSelect: true,
                    ConfirmDialog: true,
                },
            },
        });

    test('senza un invio appena fatto non c\'è la riga dell\'esito: il messaggio sta sopra l\'elenco, sotto i numeri', async () => {
        paginaInertia.flash = { message: { type: 'success', message: 'Invito eliminato con successo.' } };
        const elenco = conCassetto();
        await elenco.vm.$nextTick();
        expect(elenco.find('[data-sheet-aperto]').exists()).toBe(false);
        expect(elenco.find('[data-riga-esito-invio]').exists()).toBe(false);

        const html = elenco.html();
        expect(html).toContain('Invito eliminato con successo.');
        expect(html.indexOf('Invito eliminato con successo.')).toBeGreaterThan(html.indexOf('data-card-riepilogo'));
        expect(html.indexOf('Invito eliminato con successo.')).toBeLessThan(html.indexOf('data-invito-card'));
    });

    test('con qualcuno rimasto fuori il cassetto si apre da solo: rimasti fuori con il perché, poi partiti', () => {
        paginaInertia.flash = { message: { type: 'warning', message: 'frase per le pagine di prima' }, inviti_esito: ESITO };
        const elenco = conCassetto();

        const cassetto = elenco.find('[data-sheet-aperto]');
        expect(cassetto.exists()).toBe(true);
        expect(cassetto.find('[data-esito-titolo]').text()).toBe('2 inviti partiti, 2 indirizzi rimasti fuori');
        // Con l'esito di un invio la frase del messaggio, scritta per le pagine di prima, non si mostra.
        expect(elenco.html()).not.toContain('frase per le pagine di prima');

        const account = cassetto.find('[data-indirizzo-fuori="account"]');
        expect(account.text()).toContain('registrata@esempio.it');
        expect(account.text()).toContain('Ha già un account');
        expect(account.find('[data-azione="apri-scheda"]').attributes('href')).toBe('/admin/anagrafiche/7');
        expect(cassetto.find('[data-indirizzo-fuori="invitato"]').text()).toContain('scade il 08/01');

        const partiti = cassetto.findAll('[data-indirizzo-partito]');
        expect(partiti).toHaveLength(2);
        expect(partiti[1].text()).toContain('Rinnovato');
        expect(cassetto.html().indexOf('data-sezione-esito="fuori"')).toBeLessThan(cassetto.html().indexOf('data-sezione-esito="partiti"'));
        expect(cassetto.html()).not.toMatch(/\bred-\d/);
    });

    test('chiuso il cassetto resta la riga: «Vedi com\'è andata» lo riapre, la × la toglie', async () => {
        paginaInertia.flash = { inviti_esito: ESITO };
        const elenco = conCassetto();
        elenco.findComponent({ name: 'CassettoEsitoInvio' }).vm.$emit('update:open', false);
        await elenco.vm.$nextTick();
        expect(elenco.find('[data-sheet-aperto]').exists()).toBe(false);

        const riga = elenco.find('[data-riga-esito-invio]');
        expect(riga.text()).toContain('2 inviti partiti, 2 indirizzi rimasti fuori');
        expect(riga.text()).toContain('Il dettaglio è nel cassetto.');

        await riga.find('[data-azione="apri-esito"]').trigger('click');
        expect(elenco.find('[data-sheet-aperto]').exists()).toBe(true);

        elenco.findComponent({ name: 'CassettoEsitoInvio' }).vm.$emit('update:open', false);
        await elenco.vm.$nextTick();
        await elenco.find('[data-riga-esito-invio] [data-azione="chiudi-esito"]').trigger('click');
        expect(elenco.find('[data-riga-esito-invio]').exists()).toBe(false);
    });

    test('se sono partiti tutti non c\'è il cassetto: una riga sopra l\'elenco, sotto i numeri, che la × chiude', async () => {
        paginaInertia.flash = { inviti_esito: { partiti: PARTITI, fuori: [] } };
        const elenco = conCassetto();

        expect(elenco.find('[data-sheet-aperto]').exists()).toBe(false);
        const riga = elenco.find('[data-riga-esito-invio]');
        expect(riga.text()).toContain('2 inviti partiti');
        expect(riga.text()).toContain("Li trovi in cima all'elenco. Uno era scaduto e si è rinnovato.");
        expect(riga.find('[data-azione="apri-esito"]').exists()).toBe(false);
        expect(elenco.html().indexOf('data-riga-esito-invio')).toBeGreaterThan(elenco.html().indexOf('data-card-riepilogo'));
        expect(elenco.html().indexOf('data-riga-esito-invio')).toBeLessThan(elenco.html().indexOf('data-invito-card'));

        await riga.find('[data-azione="chiudi-esito"]').trigger('click');
        expect(elenco.find('[data-riga-esito-invio]').exists()).toBe(false);
    });
});
