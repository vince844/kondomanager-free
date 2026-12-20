// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * L'elenco dei ruoli a card (decisioni 949 e 950).
 *
 * - Una card per ruolo, con l'id per chiave (decisione 135.1): quando l'elenco cambia sotto la pagina, ogni card resta
 *   la card del suo ruolo.
 * - I ruoli di serie non hanno il menu «…» (decisione 950 (2)); gli altri hanno «Modifica» ed «Elimina».
 * - «Elimina» sul ruolo dei nuovi iscritti apre la finestra che dice di sceglierne prima un altro, e non manda niente
 *   (Coda 258); sugli altri apre la conferma, che dice che cosa succede agli utenti del ruolo come fa il server
 *   (`RoleController::destroy`, `EliminareUnRuoloTest.php`): perdono quel ruolo, e «utente» lo riceve solo chi non ne
 *   ha un altro. Il numero è `users_count` della card, cioè tutti gli utenti del ruolo, anche quelli con due ruoli.
 * - Il numero dei permessi apre la finestra con i permessi del ruolo della card, riletti dall'elenco di adesso.
 * - Il nome del ruolo è testo, non HTML: lo sceglie chi crea il ruolo.
 * - Il ruolo dei nuovi iscritti dice chi lo riceve e dove si cambia: all'amministratore con il collegamento alle
 *   impostazioni generali, agli altri che lo cambia solo un amministratore.
 *
 * Le traduzioni non sono caricate: `trans()` restituisce la chiave e i suoi valori.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';

const inviate = vi.hoisted(() => ({ eliminazioni: [] as unknown[][] }));
const chiGuarda = vi.hoisted(() => ({ ruoli: ['amministratore'] as string[], flash: {} as Record<string, unknown> }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: (...argomenti: unknown[]) => inviate.eliminazioni.push(argomenti) },
    usePage: () => ({ props: { auth: { user: { get roles() { return chiGuarda.ruoli; }, permissions: [] } }, get flash() { return chiGuarda.flash; } } }),
}));
vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string, valori?: Record<string, string>) => (valori ? `${chiave} ${JSON.stringify(valori)}` : chiave),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const ElencoRuoli = (await import('./ElencoRuoli.vue')).default;

const passa = { template: '<div><slot /></div>' };
const FinestraPermessi = {
    name: 'FinestraPermessi',
    props: ['open', 'titolo', 'sottotitolo', 'permessi', 'etichette'],
    template: '<div v-if="open" data-finestra-permessi>{{ titolo }}</div>',
};
const finestra = { props: ['open'], template: '<div v-if="open" class="finestra"><slot /></div>' };

const permessi = (n: number, conAccesso = false) => [
    ...(conAccesso ? [{ id: 1, name: 'Accesso pannello amministratore', description: 'Il pannello' }] : []),
    ...Array.from({ length: n }, (_, i) => ({ id: 100 + i, name: `Permesso ${i + 1}`, description: null })),
];

const ruolo = (id: number, name: string, extra: Record<string, unknown> = {}) => ({
    id, name, description: `Il ruolo ${name}`, users_count: 0, is_protected: false, is_registration_role: false, permissions: [], ...extra,
});

const AMMINISTRATORE = ruolo(1, 'Amministratore', { is_protected: true, users_count: 21, permissions: permessi(88, true) });
const UTENTE = ruolo(4, 'Utente', { is_protected: true, is_registration_role: true, users_count: 7, permissions: permessi(21) });
const SEGRETERIA = ruolo(7, 'Segreteria', { users_count: 40, permissions: permessi(1, true) });
const CONSIGLIERE = ruolo(8, 'Consigliere', { users_count: 1, permissions: permessi(1) });

function monta(roles: unknown[] = [AMMINISTRATORE, UTENTE, SEGRETERIA, CONSIGLIERE]) {
    return mount(ElencoRuoli as never, {
        props: { roles } as never,
        global: {
            mocks: { route },
            stubs: {
                AppLayout: passa,
                UtentiLayout: { props: ['titolo'], template: '<div><div data-azioni><slot name="azioni" /></div><slot /></div>' },
                FinestraPermessi,
                ConfirmDialog: {
                    props: ['modelValue', 'title'],
                    emits: ['confirm', 'update:modelValue'],
                    template: '<div v-if="modelValue" data-conferma><p data-titolo>{{ title }}</p><slot /><button data-conferma-ok @click="$emit(\'confirm\')">ok</button></div>',
                },
                DropdownMenu: passa, DropdownMenuTrigger: passa, DropdownMenuContent: passa, DropdownMenuSeparator: true,
                DropdownMenuItem: { emits: ['select'], template: '<div class="voce" @click="$emit(\'select\')"><slot /></div>' },
                AlertDialog: finestra, AlertDialogContent: passa, AlertDialogHeader: passa, AlertDialogTitle: passa,
                AlertDialogDescription: passa,
                AlertDialogCancel: { template: '<button class="azione"><slot /></button>' },
            },
        },
    });
}

type Pagina = ReturnType<typeof monta>;

function card(pagina: Pagina, id: number) {
    return pagina.get(`[data-ruolo-card="${id}"]`);
}

async function premiElimina(pagina: Pagina, id: number) {
    const elimina = card(pagina, id).findAll('.voce').find((voce) => voce.text().includes('Elimina'));
    await elimina!.trigger('click');
    await nextTick();
}

function testoDellaConferma(pagina: Pagina): string {
    return pagina.get('[data-conferma]').text().replace(/\s+/g, ' ');
}

beforeEach(() => {
    inviate.eliminazioni = [];
    chiGuarda.flash = {};
});

describe('Elenco dei ruoli — le card', () => {
    test('«Nuovo ruolo» porta al modulo, fra le azioni della cornice', () => {
        expect(monta().get('[data-azioni] [data-azione="nuovo-ruolo"]').attributes('href')).toBe('/ruoli.create');
    });

    test('una card per ruolo, nell\'ordine del server, con il conto dei ruoli nella barra', () => {
        const pagina = monta();

        expect(pagina.findAll('[data-ruolo-card]').map((c) => c.attributes('data-ruolo-card'))).toEqual(['1', '4', '7', '8']);
        expect(pagina.get('[data-conteggio-ruoli]').text()).toBe('4 ruoli');
    });

    test('il messaggio dell\'ultima azione sta sotto la barra, subito sopra la prima card (decisione 1349)', async () => {
        chiGuarda.flash = { message: { type: 'success', message: 'Ruolo eliminato con successo.' } };
        const pagina = monta();
        await nextTick();

        const html = pagina.html();
        expect(html).toContain('Ruolo eliminato con successo.');
        expect(html.indexOf('Ruolo eliminato con successo.')).toBeGreaterThan(html.indexOf('data-conteggio-ruoli'));
        expect(html.indexOf('Ruolo eliminato con successo.')).toBeLessThan(html.indexOf('data-ruolo-card'));
    });

    test('il ruolo di serie ha «Di serie»; il ruolo dei nuovi iscritti anche «Per chi si registra»; la descrizione sotto il nome', () => {
        const pagina = monta();

        expect(card(pagina, 1).find('[data-di-serie]').exists()).toBe(true);
        expect(card(pagina, 1).find('[data-per-chi-si-registra]').exists()).toBe(false);
        expect(card(pagina, 4).find('[data-di-serie]').exists()).toBe(true);
        expect(card(pagina, 4).find('[data-per-chi-si-registra]').text()).toBe('Per chi si registra');
        expect(card(pagina, 7).find('[data-di-serie]').exists()).toBe(false);
        expect(card(pagina, 7).text()).toContain('Il ruolo Segreteria');
    });

    test('i badge stanno a destra e non accanto al nome: «Per chi si registra» con il pallino, poi «Di serie»; senza badge il gruppo non c\'è', () => {
        const pagina = monta();
        const gruppo = card(pagina, 4).get('[data-badge-ruolo]');

        expect([...gruppo.element.children].map((b) => b.textContent?.trim())).toEqual(['Per chi si registra', 'Di serie']);
        expect(gruppo.get('[data-per-chi-si-registra]').find('.rounded-full').exists()).toBe(true);
        expect(gruppo.find('[data-nome-ruolo]').exists()).toBe(false);
        expect(gruppo.classes()).toEqual(expect.arrayContaining(['order-last', 'basis-full', 'md:order-none', 'md:justify-end']));
        expect(card(pagina, 7).find('[data-badge-ruolo]').exists()).toBe(false);
    });

    test('la striscia dice gli utenti e i permessi, al singolare con uno solo, e se il ruolo entra nel pannello', () => {
        const pagina = monta();

        expect(card(pagina, 1).get('[data-utenti-ruolo]').text()).toBe('21');
        expect(card(pagina, 1).get('[data-apri-permessi]').text()).toBe('89 permessi');
        expect(card(pagina, 1).get('[data-pannello]').attributes('data-pannello')).toBe('si');
        expect(card(pagina, 1).get('[data-pannello]').text()).toBe('Entra nel pannello amministratore');

        expect(card(pagina, 8).get('[data-apri-permessi]').text()).toBe('1 permesso');
        expect(card(pagina, 8).get('[data-pannello]').attributes('data-pannello')).toBe('no');
        expect(card(pagina, 8).get('[data-pannello]').text()).toBe('Solo l’area riservata');
    });

    test('un ruolo senza permessi lo dice, senza un numero da aprire', () => {
        const pagina = monta([ruolo(9, 'Vuoto')]);

        expect(card(pagina, 9).find('[data-apri-permessi]').exists()).toBe(false);
        expect(card(pagina, 9).get('[data-nessun-permesso]').text()).toBe('Nessun permesso');
    });

    test('eliminato un ruolo, la card di ogni altro ruolo è la stessa card (chiave per id, decisione 135.1)', async () => {
        const pagina = monta([CONSIGLIERE, SEGRETERIA, ruolo(9, 'Contabile')]);
        const cardDiContabile = card(pagina, 9).element;

        await pagina.setProps({ roles: [CONSIGLIERE, ruolo(9, 'Contabile')] } as never);

        expect(pagina.findAll('[data-ruolo-card]').map((c) => c.attributes('data-ruolo-card'))).toEqual(['8', '9']);
        expect(card(pagina, 9).element).toBe(cardDiContabile);
    });
});

describe('Elenco dei ruoli — il menu «…» (decisione 950 (2))', () => {
    test('i ruoli di serie non hanno il menu; gli altri sì, con «Modifica» che porta al modulo ed «Elimina»', () => {
        const pagina = monta();

        expect(card(pagina, 1).find('[data-azione="menu-ruolo"]').exists()).toBe(false);
        expect(card(pagina, 4).find('[data-azione="menu-ruolo"]').exists()).toBe(false);
        expect(card(pagina, 1).find('.voce').exists()).toBe(false);

        expect(card(pagina, 7).find('[data-azione="menu-ruolo"]').exists()).toBe(true);
        expect(card(pagina, 7).get('[data-azione-menu="modifica"]').attributes('href')).toBe('/ruoli.edit/7');
        expect(card(pagina, 7).find('[data-azione-menu="elimina"]').exists()).toBe(true);
    });

    test('le finestre dei ruoli protetti non ci sono più', () => {
        const testo = monta().text();

        expect(testo).not.toContain('Eliminazione ruolo protetto');
        expect(testo).not.toContain('Modifica ruolo protetto');
    });
});

describe('Elenco dei ruoli — «Elimina» (Coda 258)', () => {
    test('sul ruolo dei nuovi iscritti apre la finestra che dice di sceglierne prima un altro, con un solo pulsante che la chiude, e non manda niente', async () => {
        const pagina = monta([ruolo(9, 'Amministratore Demo', { is_registration_role: true, users_count: 40 })]);

        await premiElimina(pagina, 9);

        expect(pagina.find('[data-conferma]').exists()).toBe(false);
        const aperte = pagina.findAll('.finestra');
        expect(aperte).toHaveLength(1);
        expect(aperte[0].text()).toContain('ruoli.registration_role_dialog_title');
        expect(aperte[0].text()).toContain('ruoli.cannot_delete_registration_role {"role":"Amministratore Demo"}');
        expect(aperte[0].text()).not.toContain('utenti associati');

        expect(aperte[0].findAll('.azione')).toHaveLength(1);
        await aperte[0].get('.azione').trigger('click');
        await nextTick();
        expect(pagina.findAll('.finestra')).toHaveLength(0);
        expect(inviate.eliminazioni).toHaveLength(0);
    });

    test('su un altro ruolo apre la conferma, che manda l\'eliminazione del ruolo della card', async () => {
        const pagina = monta();

        await premiElimina(pagina, 7);

        expect(pagina.findAll('.finestra')).toHaveLength(0);
        expect(pagina.get('[data-conferma] [data-titolo]').text()).toBe('Eliminare il ruolo «Segreteria»?');

        await pagina.get('[data-conferma-ok]').trigger('click');
        expect(inviate.eliminazioni).toHaveLength(1);
        expect(inviate.eliminazioni[0][0]).toBe('/ruoli.destroy/7');
        expect(inviate.eliminazioni[0][1]).toMatchObject({ preserveScroll: true });
    });

    test('la conferma dice che gli utenti del ruolo lo perdono e che «utente» lo riceve solo chi non ne ha un altro', async () => {
        const pagina = monta();

        await premiElimina(pagina, 7);

        const testo = testoDellaConferma(pagina);
        expect(testo).toContain('ha 40 utenti associati: lo perderanno, e chi non ha un altro ruolo riceverà il ruolo «utente».');
        expect(testo).not.toContain('verranno automaticamente');
    });

    test('con un utente solo la conferma lo dice al singolare, con la stessa regola', async () => {
        const pagina = monta();

        await premiElimina(pagina, 8);

        expect(testoDellaConferma(pagina)).toContain('ha 1 utente associato: lo perderà, e se non ha un altro ruolo riceverà il ruolo «utente».');
    });

    test('senza utenti la conferma resta quella di prima', async () => {
        const pagina = monta([ruolo(9, 'Contabile', { users_count: 0 })]);

        await premiElimina(pagina, 9);

        const testo = testoDellaConferma(pagina);
        expect(testo).toContain('Questa azione non è reversibile.');
        expect(testo).not.toContain('utenti associati');
        expect(testo).not.toContain('utente associato');
    });
});

describe('Elenco dei ruoli — il nome è testo, non HTML', () => {
    const MALIZIOSO = '<img src=x onerror=alert(1)>';

    test('nella card', () => {
        const pagina = monta([ruolo(9, MALIZIOSO)]);

        expect(card(pagina, 9).find('img').exists()).toBe(false);
        expect(card(pagina, 9).get('[data-nome-ruolo]').text()).toBe(MALIZIOSO);
    });

    test('nella finestra del ruolo dei nuovi iscritti e nella conferma', async () => {
        const iscritti = monta([ruolo(9, MALIZIOSO, { is_registration_role: true })]);
        await premiElimina(iscritti, 9);
        expect(iscritti.find('.finestra img').exists()).toBe(false);
        expect(iscritti.get('.finestra').text()).toContain(MALIZIOSO);

        const altro = monta([ruolo(9, MALIZIOSO, { users_count: 3 })]);
        await premiElimina(altro, 9);
        expect(altro.find('[data-conferma] img').exists()).toBe(false);
        expect(altro.get('[data-conferma]').text()).toContain(MALIZIOSO);
    });
});

describe('Elenco dei ruoli — la ricerca', () => {
    test('cerca per nome, senza guardare le maiuscole; il conto segue la ricerca', async () => {
        const pagina = monta();

        await pagina.get('[data-campo="cerca-ruoli"]').setValue('SEGRE');

        expect(pagina.findAll('[data-ruolo-card]').map((c) => c.attributes('data-ruolo-card'))).toEqual(['7']);
        expect(pagina.get('[data-conteggio-ruoli]').text()).toBe('1 ruolo');
    });

    test('senza risultati c\'è lo stato vuoto, e svuotare la ricerca torna all\'elenco', async () => {
        const pagina = monta();

        await pagina.get('[data-campo="cerca-ruoli"]').setValue('nessuno così');
        expect(pagina.find('[data-ruolo-card]').exists()).toBe(false);
        expect(pagina.get('[data-stato-vuoto]').text()).toContain('Nessun ruolo con questo nome');
        expect(pagina.get('[data-conteggio-ruoli]').text()).toBe('0 ruoli');

        await pagina.get('[data-azione="azzera-ricerca"]').trigger('click');
        expect(pagina.findAll('[data-ruolo-card]')).toHaveLength(4);
    });
});

describe('Elenco dei ruoli — la finestra dei permessi', () => {
    test('il numero apre la finestra con i permessi, la descrizione e gli utenti del ruolo della card', async () => {
        const pagina = monta();

        await card(pagina, 7).get('[data-apri-permessi]').trigger('click');

        const finestraDeiPermessi = pagina.findComponent(FinestraPermessi);
        expect(finestraDeiPermessi.props('open')).toBe(true);
        expect(finestraDeiPermessi.props('titolo')).toBe('I permessi del ruolo «Segreteria»');
        expect(finestraDeiPermessi.props('sottotitolo')).toBe('Il ruolo Segreteria');
        expect((finestraDeiPermessi.props('permessi') as { name: string }[]).map((p) => p.name)).toEqual([
            'Accesso pannello amministratore',
            'Permesso 1',
        ]);
        expect(finestraDeiPermessi.props('etichette')).toEqual(['40 utenti']);
    });

    test('con un utente solo l\'etichetta è al singolare', async () => {
        const pagina = monta();

        await card(pagina, 8).get('[data-apri-permessi]').trigger('click');

        expect(pagina.findComponent(FinestraPermessi).props('etichette')).toEqual(['1 utente']);
    });

    test('quando l\'elenco si ricarica, la finestra mostra il ruolo di adesso, non la copia di prima (decisione 135.1)', async () => {
        const pagina = monta([SEGRETERIA, CONSIGLIERE]);
        await card(pagina, 7).get('[data-apri-permessi]').trigger('click');

        await pagina.setProps({ roles: [{ ...SEGRETERIA, users_count: 2, permissions: permessi(12) }, CONSIGLIERE] } as never);

        const finestraDeiPermessi = pagina.findComponent(FinestraPermessi);
        expect((finestraDeiPermessi.props('permessi') as unknown[]).length).toBe(12);
        expect(finestraDeiPermessi.props('etichette')).toEqual(['2 utenti']);
    });
});

describe('Elenco dei ruoli — il ruolo dei nuovi iscritti dice dove si cambia', () => {
    test('all\'amministratore: chi lo riceve e il collegamento alle impostazioni generali', () => {
        chiGuarda.ruoli = ['amministratore'];
        const pagina = monta();
        const riga = card(pagina, UTENTE.id).get('[data-ruolo-dei-nuovi]');

        expect(riga.text()).toContain('Lo ricevono i nuovi utenti che si registrano dal sito.');
        expect(riga.text()).toContain('«Ruolo predefinito nuovi utenti»');
        expect(riga.get('[data-azione="cambia-ruolo-dei-nuovi"]').attributes('href')).toBe('/impostazioni.generali');
    });

    test('a chi non è amministratore: che lo cambia solo un amministratore, senza collegamento', () => {
        chiGuarda.ruoli = ['collaboratore'];
        const riga = card(monta(), UTENTE.id).get('[data-ruolo-dei-nuovi]');

        expect(riga.text()).toContain('Lo cambia solo un amministratore');
        expect(riga.find('a').exists()).toBe(false);
        chiGuarda.ruoli = ['amministratore'];
    });

    test('la riga segue il ruolo scelto nelle impostazioni, non il nome: c\'è su quello solo', () => {
        const fornitoreDeiNuovi = ruolo(3, 'Fornitore', { is_protected: true, is_registration_role: true });
        const pagina = monta([AMMINISTRATORE, { ...UTENTE, is_registration_role: false }, fornitoreDeiNuovi]);

        expect(pagina.findAll('[data-ruolo-dei-nuovi]')).toHaveLength(1);
        expect(card(pagina, 3).find('[data-ruolo-dei-nuovi]').exists()).toBe(true);
    });
});
