// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { ref } from 'vue';
import { mount } from '@vue/test-utils';

const enable = vi.fn();
const confirm = vi.fn();
const regenerateRecoveryCodes = vi.fn();
const disable = vi.fn();
const copyToClipboard = vi.fn();

const mockState = {
    confirmed: ref(false),
    qrCodeSvg: ref(''),
    secretKey: ref(''),
    recoveryCodesList: ref<string[]>([]),
    copied: ref(false),
    passcode: ref(''),
    error: ref(''),
    verifyStep: ref(false),
    showingRecoveryCodes: ref(false),
    showModal: ref(false),
};

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

vi.mock('@/composables/useTwoFactorAuth', () => ({
    useTwoFactorAuth: (initialConfirmed: boolean, initialCodes: string[]) => {
        mockState.confirmed.value = initialConfirmed;
        mockState.recoveryCodesList.value = [...initialCodes];
        mockState.showingRecoveryCodes.value = false;
        mockState.showModal.value = false;
        mockState.verifyStep.value = false;
        return {
            ...mockState,
            enable,
            confirm,
            regenerateRecoveryCodes,
            disable,
            copyToClipboard,
        };
    },
}));

const TwoFactor = (await import('./TwoFactor.vue')).default;

const stubs = {
    AppLayout: { template: '<div><slot /></div>' },
    TelaioSecondoIlRuolo: { template: '<div><slot /></div>' },
    SettingsLayout: { template: '<div><slot /></div>' },
    Badge: { template: '<span data-badge><slot /></span>' },
    Button: {
        props: ['disabled'],
        emits: ['click'],
        template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
    },
    Dialog: {
        props: ['open'],
        template: '<div v-if="open" data-dialog><slot /></div>',
    },
    DialogContent: { template: '<div data-dialog-content><slot /></div>' },
    DialogHeader: { template: '<div><slot /></div>' },
    DialogTitle: { template: '<h3><slot /></h3>' },
    DialogDescription: { template: '<p><slot /></p>' },
    PinInputRoot: { template: '<div><slot /></div>' },
    PinInputInput: { template: '<input />' },
};

describe('TwoFactor', () => {
    beforeEach(() => {
        enable.mockClear();
        confirm.mockClear();
        regenerateRecoveryCodes.mockClear();
        disable.mockClear();
        copyToClipboard.mockClear();
    });

    test('con 2FA non attiva mostra i 3 passi e apre la finestra di attivazione', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: false, recoveryCodes: [] },
            global: { stubs },
        });

        expect(w.findAll('[data-passo]')).toHaveLength(3);
        expect(w.find('[data-azione="attiva-2fa"]').exists()).toBe(true);
        await w.get('[data-azione="attiva-2fa"]').trigger('click');
        expect(mockState.showModal.value).toBe(true);
    });

    test('con 2FA attiva mostra i 3 fatti, gestisce i codici e chiede conferma prima di disattivare', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: true, recoveryCodes: ['AAAA-1111', 'BBBB-2222'] },
            global: { stubs },
        });

        // Nessun refuso "=" nel badge di stato.
        expect(w.get('[data-campo="stato-2fa"]').text()).not.toContain('=');
        expect(w.findAll('[data-fatto]')).toHaveLength(3);

        // I codici partono nascosti e compaiono al clic.
        expect(w.find('[data-codici-recupero]').exists()).toBe(false);
        await w.get('[data-azione="mostra-codici"]').trigger('click');
        expect(w.find('[data-codici-recupero]').exists()).toBe(true);
        expect(w.text()).toContain('AAAA-1111');

        // Il clic su Disattiva apre la finestra di conferma e non chiama subito disable().
        await w.get('[data-azione="apri-disattiva-2fa"]').trigger('click');
        expect(disable).not.toHaveBeenCalled();
        await w.get('[data-azione="conferma-disattiva-2fa"]').trigger('click');
        expect(disable).toHaveBeenCalledTimes(1);
    });
});
