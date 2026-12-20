// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Le categorie dell'agenda (Coda 936): la pagina e le sue due finestre.
 *
 * - Di una di serie il menu ha solo «Cambia colore», e la finestra solo il colore; delle altre «Modifica» ed «Elimina», ognuna con il suo permesso.
 * - Un colore già usato dice chi ce l'ha, e si può scegliere; con le frecce si passa da uno all'altro.
 * - Eliminandone una con degli eventi si sceglie prima dove metterli; se il server dice che intanto ne ha, la finestra lo chiede.
 *
 * Le regole vere sono nel server (`CategorieDellAgendaTest.php`): qui si guarda che cosa la pagina mostra e manda.
 */

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { router } from '@inertiajs/core';

const chiGuarda = vi.hoisted(() => ({ permessi: [] as string[] }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/vue3')>()),
    Head: { render: () => null },
    usePage: () => ({
        url: '/admin/eventi/categorie',
        props: { flash: {}, auth: { user: { id: 1, roles: ['collaboratore'], get permissions() { return chiGuarda.permessi; } } } },
    }),
}));

const route = (nome: string, parametri?: Record<string, unknown>) => `/${nome}${parametri ? `/${Object.values(parametri).join('/')}` : ''}`;
(globalThis as Record<string, unknown>).route = route;

const CategorieEventi = (await import('./CategorieEventi.vue')).default;

const PANNELLO = ['Accesso pannello amministratore', 'Visualizza scadenze in agenda'];
const TUTTI = [...PANNELLO, 'Crea scadenza in agenda', 'Modifica scadenza in agenda', 'Elimina scadenza in agenda'];

beforeEach(() => {
    chiGuarda.permessi = TUTTI;
    for (const metodo of ['post', 'put', 'delete'] as const) {
        vi.spyOn(router, metodo).mockImplementation(() => undefined as never);
        vi.mocked(router[metodo]).mockClear();
    }
});

const categoria = (id: number, name: string, colore: string | null, extra: Record<string, unknown> = {}) => ({
    id, name, colore, description: '', di_serie: false, in_arrivo: 0, eventi_count: 0, ...extra,
});
const CATEGORIE = [
    categoria(1, 'Ascensore', 'fucsia', { in_arrivo: 2, eventi_count: 5 }),
    categoria(2, 'Assemblea', 'viola', { di_serie: true, description: 'Incontri ufficiali tra i condomini.', in_arrivo: 1, eventi_count: 9 }),
    categoria(3, 'Giardino', null),
    categoria(4, 'Pulizia', 'celeste', { di_serie: true, in_arrivo: 8, eventi_count: 8 }),
];

const passa = { template: '<div><slot /></div>' };
const stubs = {
    AppLayout: passa,
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    GuidaAgendaStudio: true,
    MenuFiltroSelect: { name: 'MenuFiltroSelect', props: ['modelValue', 'options'], emits: ['update:modelValue'], template: '<div data-menu :data-opzioni="options.map((o) => o.label).join(\'|\')" />' },
    Dialog: { props: ['open'], template: '<div v-if="open"><slot /></div>' },
    DialogContent: passa, DialogHeader: passa, DialogTitle: { template: '<h2><slot /></h2>' }, DialogDescription: passa,
    DropdownMenu: { template: '<div><slot /></div>' }, DropdownMenuTrigger: passa, DropdownMenuContent: passa, DropdownMenuSeparator: true,
    DropdownMenuItem: { template: '<div class="voce" @click="$emit(\'click\')"><slot /></div>' },
};

const monta = (props: Record<string, unknown> = {}) =>
    mount(CategorieEventi as never, { props: { categorie: CATEGORIE, ...props } as never, global: { mocks: { route }, stubs }, attachTo: document.body });
type Pagina = ReturnType<typeof monta>;
const card = (pagina: Pagina, id: number) => pagina.find(`[data-categoria-card="${id}"]`);
const voci = (pagina: Pagina, id: number) => card(pagina, id).findAll('.voce').map((v) => v.text());
const apri = async (pagina: Pagina, id: number, voce: 'modifica' | 'elimina') => card(pagina, id).find(`[data-azione-menu="${voce}"]`).trigger('click');

describe('La pagina', () => {
    test('una riga per categoria: il colore nell’icona, «Di serie», e il numero che apre l’agenda su di lei', () => {
        const pagina = monta();
        expect(pagina.findAll('[data-nome-categoria]').map((n) => n.text())).toEqual(['Ascensore', 'Assemblea', 'Giardino', 'Pulizia']);
        expect(card(pagina, 1).find('[data-colore-categoria]').classes()).toContain('bg-fuchsia-100');
        expect(card(pagina, 3).find('[data-colore-categoria]').classes()).toContain('bg-neutral-200/80');
        expect(pagina.findAll('[data-di-serie]')).toHaveLength(2);
        expect(card(pagina, 1).find('[data-in-arrivo] a').text()).toBe('2 in arrivo');
        expect(card(pagina, 1).find('[data-in-arrivo] a').attributes('href')).toBe('/admin.eventi.index/1');
        expect(card(pagina, 3).find('[data-in-arrivo]').text()).toBe('Niente in arrivo');
    });

    test('la ricerca e l’ordine senza chiedere al server', async () => {
        const pagina = monta();
        const nomi = () => pagina.findAll('[data-nome-categoria]').map((n) => n.text());
        await pagina.findComponent({ name: 'MenuFiltroSelect' }).vm.$emit('update:modelValue', 'arrivo');
        await pagina.vm.$nextTick();
        expect(nomi()).toEqual(['Pulizia', 'Ascensore', 'Assemblea', 'Giardino']);
        await pagina.find('[data-campo="cerca-categorie"]').setValue('ASS');
        expect(nomi()).toEqual(['Assemblea']);
        expect(pagina.find('[data-conteggio-categorie]').text()).toBe('1 categoria');
        await pagina.find('[data-campo="cerca-categorie"]').setValue('zzz');
        expect(pagina.find('[data-stato-vuoto]').exists()).toBe(true);
    });

    test('ogni azione con il suo permesso; di una di serie solo «Cambia colore»', () => {
        let pagina = monta();
        expect(voci(pagina, 1)).toEqual(['Modifica', 'Elimina']);
        expect(voci(pagina, 2)).toEqual(['Cambia colore']);
        expect(pagina.find('[data-azione="nuova-categoria"]').exists()).toBe(true);

        chiGuarda.permessi = [...PANNELLO, 'Elimina scadenza in agenda'];
        pagina = monta();
        expect(voci(pagina, 1)).toEqual(['Elimina']);
        expect(card(pagina, 2).find('[data-azione="menu-categoria"]').exists()).toBe(false);

        chiGuarda.permessi = PANNELLO;
        pagina = monta();
        expect(pagina.find('[data-azione="menu-categoria"]').exists()).toBe(false);
        expect(pagina.find('[data-azione="nuova-categoria"]').exists()).toBe(false);
    });
});

describe('La finestra di una categoria', () => {
    test('una nuova parte dal primo colore libero; uno già usato dice chi ce l’ha e si può scegliere', async () => {
        const pagina = monta();
        await pagina.find('[data-azione="nuova-categoria"]').trigger('click');
        expect(pagina.find('[data-colore="rosso"]').attributes('aria-checked')).toBe('true');
        expect(pagina.findAll('[data-gia-usato]')).toHaveLength(3);

        await pagina.find('[data-colore="viola"]').trigger('click');
        expect(pagina.find('[data-nota-colore]').text()).toBe('Viola: ce l’ha già «Assemblea».');
        await pagina.find('[data-campo="nome-categoria"]').setValue(' Tetto ');
        expect(pagina.find('[data-nel-calendario]').text()).toContain('Tetto');
        await pagina.find('[data-finestra-categoria] form').trigger('submit');
        expect(vi.mocked(router.post).mock.calls[0].slice(0, 2)).toEqual(['/admin.eventi.categorie.store', { name: 'Tetto', description: '', colore: 'viola' }]);
    });

    test('con le frecce si passa da un colore all’altro, anche dall’ultimo al primo', async () => {
        const pagina = monta();
        await pagina.find('[data-azione="nuova-categoria"]').trigger('click');
        const scelto = () => pagina.find('[role="radio"][aria-checked="true"]').attributes('data-colore');
        await pagina.find('[role="radiogroup"]').trigger('keydown', { key: 'ArrowLeft' });
        expect(scelto()).toBe('grigio');
        await pagina.find('[role="radiogroup"]').trigger('keydown', { key: 'ArrowRight' });
        expect(scelto()).toBe('rosso');
        expect(pagina.findAll('[role="radio"][tabindex="0"]')).toHaveLength(1);
    });

    test('di una di serie si cambia solo il colore', async () => {
        const pagina = monta();
        await apri(pagina, 2, 'modifica');
        expect(pagina.find('[data-finestra-categoria] h2').text()).toBe('Colore di «Assemblea»');
        expect(pagina.find('[data-campo="nome-categoria"]').exists()).toBe(false);
        // Il suo colore non è «già usato» da lei stessa.
        expect(pagina.find('[data-nota-colore]').text()).not.toContain('Assemblea');
        await pagina.find('[data-colore="marrone"]').trigger('click');
        await pagina.find('[data-finestra-categoria] form').trigger('submit');
        const [indirizzo, dati] = vi.mocked(router.put).mock.calls[0];
        expect(indirizzo).toBe('/admin.eventi.categorie.update/2');
        expect(dati).toMatchObject({ colore: 'marrone' });
    });
});

describe('Eliminare', () => {
    test('senza eventi è una conferma; con degli eventi prima si sceglie dove metterli', async () => {
        const pagina = monta();
        await apri(pagina, 3, 'elimina');
        expect(pagina.find('[data-finestra-elimina-categoria]').text()).toContain('Nessun evento la usa');
        await pagina.find('[data-azione="conferma-elimina"]').trigger('click');
        expect(vi.mocked(router.delete).mock.calls[0][0]).toBe('/admin.eventi.categorie.destroy/3');
        await pagina.find('[data-azione="annulla-elimina"]').trigger('click');

        await apri(pagina, 1, 'elimina');
        const finestra = pagina.find('[data-finestra-elimina-categoria]');
        expect(finestra.text()).toContain('Ha 5 eventi, anche passati');
        expect(finestra.find('[data-menu]').attributes('data-opzioni')).toBe('Assemblea|Giardino|Pulizia');
        const conferma = () => pagina.find('[data-azione="conferma-elimina"]');
        expect(conferma().text()).toBe('Sposta ed elimina');
        expect(conferma().attributes('disabled')).toBeDefined();
        await pagina.findAllComponents({ name: 'MenuFiltroSelect' }).at(-1)!.vm.$emit('update:modelValue', '4');
        await pagina.vm.$nextTick();
        await conferma().trigger('click');
        expect(vi.mocked(router.delete).mock.calls[1]).toMatchObject(['/admin.eventi.categorie.destroy/1', { data: { sposta_in: '4' } }]);
    });

    test('dopo averne eliminata una, la destinazione scelta allora non è già lì per la prossima', async () => {
        const pagina = monta({ categorie: [...CATEGORIE, categoria(5, 'Tetto', 'rosa', { eventi_count: 2 })] });
        await apri(pagina, 1, 'elimina');
        await pagina.findAllComponents({ name: 'MenuFiltroSelect' }).at(-1)!.vm.$emit('update:modelValue', '4');
        await pagina.vm.$nextTick();
        await pagina.find('[data-azione="conferma-elimina"]').trigger('click');
        await (vi.mocked(router.delete).mock.calls[0][1] as Record<string, any>).onSuccess({ props: {} });
        await flushPromises();
        expect(pagina.find('[data-finestra-elimina-categoria]').exists()).toBe(false);

        await apri(pagina, 5, 'elimina');
        expect(pagina.find('[data-finestra-elimina-categoria]').text()).toContain('Ha 2 eventi');
        expect(pagina.find('[data-azione="conferma-elimina"]').attributes('disabled')).toBeDefined();
    });

    test('se intanto ha ricevuto un evento, la finestra lo chiede', async () => {
        const pagina = monta();
        await apri(pagina, 3, 'elimina');
        await pagina.setProps({ categorie: CATEGORIE.map((c) => (c.id === 3 ? { ...c, eventi_count: 1 } : c)) } as never);
        expect(pagina.find('[data-finestra-elimina-categoria]').text()).toContain('Ha 1 evento: scegli in quale categoria metterlo.');
        expect(pagina.find('[data-azione="conferma-elimina"]').attributes('disabled')).toBeDefined();
    });
});
