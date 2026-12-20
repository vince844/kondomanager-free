// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

// @vitest-environment jsdom

/**
 * Il campo per scrivere un commento del portale, come quello dello studio (Vincenzo, 19/12): chiuso è la riga tratteggiata
 * `[data-azione="scrivi-commento"]` con il segnaposto; aperto ha il campo, la nota (`#nota`), «Annulla», che svuota e richiude, e «Manda»,
 * che invia il `<form>` di chi lo usa. Esc fa come «Annulla».
 */

import { describe, expect, test, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { defineComponent, ref } from 'vue';

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

const ScriviUnCommento = (await import('./ScriviUnCommento.vue')).default;

const Modulo = defineComponent({
    components: { ScriviUnCommento },
    setup() {
        const testo = ref('');
        const aperto = ref(false);
        const inviati = ref<string[]>([]);

        return { testo, aperto, inviati, manda: () => inviati.value.push(testo.value) };
    },
    template: `<form @submit.prevent="manda"><ScriviUnCommento v-model="testo" v-model:aperto="aperto" segnaposto="Scrivi" testo-manda="Manda" :puo-mandare="testo.trim() !== ''" :errore="null"><template #nota><span data-nota>Lo legge lo studio</span></template></ScriviUnCommento></form>`,
});

describe('ScriviUnCommento', () => {
    test('chiuso è la riga tratteggiata; un clic lo apre con la nota, «Manda» spento finché il campo è vuoto', async () => {
        const w = mount(Modulo, { attachTo: document.body });
        const riga = w.find('[data-azione="scrivi-commento"]');

        expect(riga.text()).toBe('Scrivi');
        expect(riga.classes()).toContain('border-dashed');
        expect(w.find('textarea').exists()).toBe(false);

        await riga.trigger('click');
        expect(w.find('[data-azione="scrivi-commento"]').exists()).toBe(false);
        expect(w.find('textarea[data-campo="commento"]').attributes('placeholder')).toBe('Scrivi');
        expect(w.find('[data-nota]').text()).toBe('Lo legge lo studio');
        expect(w.find('[data-azione="manda"]').attributes('disabled')).toBeDefined();

        await w.find('textarea').setValue('Grazie');
        expect(w.find('[data-azione="manda"]').attributes('disabled')).toBeUndefined();
        await w.find('form').trigger('submit');
        expect((w.vm as unknown as { inviati: string[] }).inviati).toEqual(['Grazie']);
        w.unmount();
    });

    test('«Annulla» e Esc svuotano e richiudono', async () => {
        const w = mount(Modulo);

        await w.find('[data-azione="scrivi-commento"]').trigger('click');
        await w.find('textarea').setValue('Una bozza');
        await w.find('[data-azione="annulla-commento"]').trigger('click');
        expect(w.find('textarea').exists()).toBe(false);

        await w.find('[data-azione="scrivi-commento"]').trigger('click');
        expect((w.find('textarea').element as HTMLTextAreaElement).value).toBe('');
        await w.find('textarea').setValue('Un\'altra');
        await w.find('textarea').trigger('keydown', { key: 'Escape' });
        expect(w.find('textarea').exists()).toBe(false);
    });
});
