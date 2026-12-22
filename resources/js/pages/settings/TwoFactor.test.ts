// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

import { beforeEach, describe, expect, test, vi } from 'vitest';
import { ref } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';

const enable = vi.fn();
const confirm = vi.fn();
const regenerateRecoveryCodes = vi.fn();
const disable = vi.fn();
const copyToClipboard = vi.fn(async (_testo: string) => true);

const mockState = {
    confirmed: ref(false),
    qrCodeSvg: ref(''),
    secretKey: ref(''),
    recoveryCodesList: ref<string[]>([]),
    codiciRimasti: ref(0),
    copied: ref(false),
    passcode: ref(''),
    error: ref(''),
    verifyStep: ref(false),
    showModal: ref(false),
    rigenerazioneInCorso: ref(false),
    rigenerazioneFallita: ref(false),
};

// Come il composable vero: chi lascia la pagina non ritrova codici, chiave e QR.
const dimentica = vi.fn(() => {
    mockState.recoveryCodesList.value = [];
    mockState.secretKey.value = '';
    mockState.qrCodeSvg.value = '';
    mockState.showModal.value = false;
    mockState.verifyStep.value = false;
    mockState.passcode.value = '';
});

vi.mock('@inertiajs/vue3', () => ({
    Head: { template: '<div />' },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (chiave: string) => chiave,
}));

vi.mock('@/composables/useTwoFactorAuth', () => ({
    // Come il composable vero: all'apertura nessun codice in pagina, solo il numero che manda il server (Coda 1184).
    useTwoFactorAuth: (initialConfirmed: boolean, codiciRimasti: number) => {
        mockState.confirmed.value = initialConfirmed;
        mockState.codiciRimasti.value = codiciRimasti;
        mockState.recoveryCodesList.value = [];
        mockState.secretKey.value = '';
        mockState.qrCodeSvg.value = '';
        mockState.showModal.value = false;
        mockState.verifyStep.value = false;
        mockState.rigenerazioneInCorso.value = false;
        mockState.rigenerazioneFallita.value = false;
        return {
            ...mockState,
            enable,
            confirm,
            regenerateRecoveryCodes,
            disable,
            copyToClipboard,
            dimentica,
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
        copyToClipboard.mockImplementation(async () => true);
        dimentica.mockClear();
    });

    test('con 2FA non attiva mostra i 3 passi e apre la finestra di attivazione', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: false, codiciRimasti: 0 },
            global: { stubs },
        });

        expect(w.findAll('[data-passo]')).toHaveLength(3);
        expect(w.find('[data-azione="attiva-2fa"]').exists()).toBe(true);
        await w.get('[data-azione="attiva-2fa"]').trigger('click');
        expect(mockState.showModal.value).toBe(true);
    });

    test('con 2FA attiva mostra i 3 fatti, i codici solo dopo «Nuovi codici di recupero», e chiede conferma prima di disattivare', async () => {
        regenerateRecoveryCodes.mockImplementationOnce(async () => {
            mockState.recoveryCodesList.value = ['AAAA-1111', 'BBBB-2222'];
            mockState.codiciRimasti.value = 2;
        });
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: 8 },
            global: { stubs },
        });

        // Nessun refuso "=" nel badge di stato.
        expect(w.get('[data-campo="stato-2fa"]').text()).not.toContain('=');
        expect(w.findAll('[data-fatto]')).toHaveLength(3);

        // I codici compaiono solo quando arrivano dal server, con «Nuovi codici di recupero» (Coda 1184).
        expect(w.find('[data-codici-recupero]').exists()).toBe(false);
        await w.get('[data-azione="rigenera-codici"]').trigger('click');
        expect(regenerateRecoveryCodes).toHaveBeenCalledTimes(1);
        await flushPromises();
        expect(w.find('[data-codici-recupero]').exists()).toBe(true);
        expect(w.text()).toContain('AAAA-1111');
        expect(w.get('[data-fatto="codici"]').text()).toContain('2 disponibili');

        // Il clic su Disattiva apre la finestra di conferma e non chiama subito disable().
        await w.get('[data-azione="apri-disattiva-2fa"]').trigger('click');
        expect(disable).not.toHaveBeenCalled();
        await w.get('[data-azione="conferma-disattiva-2fa"]').trigger('click');
        expect(disable).toHaveBeenCalledTimes(1);
    });

    test('Coda 1184 — con la 2FA attiva la pagina non ha «Visualizza codici ripristino» e non mostra codici finché non arrivano dal server', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: 8 },
            global: { stubs },
        });

        expect(w.find('[data-azione="mostra-codici"]').exists()).toBe(false);
        expect(w.text()).not.toContain('settings.two_factor.show_recovery_codes');
        expect(w.find('[data-codici-recupero]').exists()).toBe(false);
        expect(w.get('[data-azione="rigenera-codici"]').text()).toContain('settings.two_factor.regenerate_codes');

        // Il riquadro dice quanti codici restano e, prima del clic, che quelli di prima smettono di valere e arriva un'email.
        const riquadro = w.get('[data-riquadro="codici-recupero"]');
        expect(riquadro.get('[data-campo="codici-rimasti"]').text()).toContain('Ti restano 8 codici di recupero.');
        expect(riquadro.text()).toContain('quelli di prima smettono di valere');
        expect(riquadro.text()).toContain('email');
        expect(w.get('[data-fatto="codici"]').text()).toContain('8 disponibili · uno per volta');
        expect(riquadro.text()).toContain('Non li mostriamo più: li hai visti quando li hai fatti.');
        expect(riquadro.text()).toContain('Se non li trovi, premi «settings.two_factor.regenerate_codes»: ne ricevi otto, quelli di prima smettono di valere e ti mandiamo un’email.');

        // Arrivano dalla conferma (all'attivazione) o da «Nuovi codici di recupero»: allora la griglia, «Copia tutti» e «Scarica .txt».
        mockState.recoveryCodesList.value = ['CCCC-3333', 'DDDD-4444', 'EEEE-5555'];
        mockState.codiciRimasti.value = 3;
        await flushPromises();
        const codici = w.get('[data-codici-recupero]');
        expect(codici.text()).toContain('CCCC-3333');
        expect(codici.text()).toContain('Copia tutti');
        expect(codici.text()).toContain('Scarica .txt');
        expect(codici.text()).toContain('Si vedono solo adesso');
        expect(w.find('[data-campo="codici-rimasti"]').exists()).toBe(false);
        expect(w.get('[data-fatto="codici"]').text()).toContain('3 disponibili');
    });

    test.each([
        [1, 'Ti resta 1 codice di recupero.', 'Non li mostriamo più', '1 disponibile'],
        [0, 'Non ti resta nessun codice di recupero.', 'Se perdi il telefono, non hai un altro modo per entrare.', 'Nessuno disponibile'],
    ])('Coda 1184 — con %i codici rimasti il riquadro e il fatto lo dicono con le parole giuste', (rimasti, frase, seguito, fatto) => {
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: rimasti },
            global: { stubs },
        });

        const riquadro = w.get('[data-campo="codici-rimasti"]');
        expect(riquadro.get('b').text()).toBe(frase);
        expect(riquadro.text()).toContain(seguito);
        expect(w.get('[data-fatto="codici"]').text()).toContain(fatto);
        if (rimasti === 1) {
            expect(w.get('[data-fatto="codici"]').text()).not.toContain('uno per volta');
            expect(riquadro.text()).toContain('Se non li trovi, premi');
        } else {
            expect(riquadro.text()).toContain('Con «settings.two_factor.regenerate_codes» ne ricevi otto e ti mandiamo un’email.');
        }
    });

    test('con i codici in pagina la riga sotto la griglia dice che «Nuovi codici di recupero» annulla questi, e il pulsante c\'è ancora', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: 8 },
            global: { stubs },
        });
        mockState.recoveryCodesList.value = ['AAAA-1111', 'BBBB-2222', 'CCCC-3333'];
        await flushPromises();

        const riquadro = w.get('[data-riquadro="codici-recupero"]');
        expect(riquadro.text()).toContain('smettono di valere');
        expect(riquadro.get('[data-campo="avviso-nuovi-codici"]').text()).toBe(
            'Ognuno vale una volta. Se premi di nuovo «settings.two_factor.regenerate_codes», questi 3 smettono di valere e ti mandiamo un’altra email.',
        );
        expect(riquadro.find('[data-azione="rigenera-codici"]').exists()).toBe(true);
    });

    test.each(['pageshow', 'pagehide'])('chi torna indietro con il browser (%s) non ritrova codici, chiave e QR a video', async (nome) => {
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: 8 },
            global: { stubs },
            attachTo: document.body,
        });
        mockState.recoveryCodesList.value = ['AAAA-1111', 'BBBB-2222'];
        mockState.secretKey.value = 'SEGRETO';
        mockState.qrCodeSvg.value = 'QR';
        await flushPromises();
        expect(w.find('[data-codici-recupero]').exists()).toBe(true);

        // Senza `persisted` non si cancella niente: `pageshow` di una pagina nuova, e `pagehide` che al telefono arriva anche quando si passa all'app
        // dell'autenticatore per scrivere la chiave, senza che la pagina entri nella memoria del browser.
        const senza = new Event(nome);
        Object.defineProperty(senza, 'persisted', { value: false });
        window.dispatchEvent(senza);
        await flushPromises();
        expect(w.find('[data-codici-recupero]').exists()).toBe(true);
        expect(mockState.secretKey.value).toBe('SEGRETO');

        const evento = new Event(nome);
        Object.defineProperty(evento, 'persisted', { value: true });
        window.dispatchEvent(evento);
        await flushPromises();

        expect(w.find('[data-codici-recupero]').exists()).toBe(false);
        expect(mockState.secretKey.value).toBe('');
        expect(mockState.qrCodeSvg.value).toBe('');
        expect(mockState.showModal.value).toBe(false);

        // Smontata la pagina, gli ascoltatori non ci sono più (le pagine montate dalle altre prove restano in ascolto: si guarda che questa tolga i suoi).
        const togli = vi.spyOn(window, 'removeEventListener');
        w.unmount();
        expect(togli).toHaveBeenCalledWith('pagehide', expect.any(Function));
        expect(togli).toHaveBeenCalledWith('pageshow', expect.any(Function));
        togli.mockRestore();
    });

    test('il blocco dei codici appena fatti è annunciato a chi non vede lo schermo, e le icone dei pulsanti sono nascoste', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: 8 },
            global: { stubs },
        });
        mockState.recoveryCodesList.value = ['AAAA-1111'];
        await flushPromises();

        const blocco = w.get('[data-codici-recupero] [role="status"]');
        expect(blocco.text()).toContain('Si vedono solo adesso');
        for (const icona of w.findAll('[data-riquadro="codici-recupero"] button svg')) {
            expect(icona.attributes('aria-hidden')).toBe('true');
        }
    });

    test('con «Nuovi codici di recupero» in corso il pulsante è disattivato e gira; se la richiesta fallisce lo dice', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: 8 },
            global: { stubs },
        });
        expect(w.get('[data-azione="rigenera-codici"]').attributes('disabled')).toBeUndefined();

        mockState.rigenerazioneInCorso.value = true;
        await flushPromises();
        expect(w.get('[data-azione="rigenera-codici"]').attributes('disabled')).toBeDefined();
        expect(w.get('[data-azione="rigenera-codici"]').find('svg').classes()).toContain('animate-spin');

        mockState.rigenerazioneInCorso.value = false;
        expect(w.find('[data-campo="rigenerazione-fallita"]').exists()).toBe(false);
        mockState.rigenerazioneFallita.value = true;
        await flushPromises();
        expect(w.get('[data-campo="rigenerazione-fallita"]').text()).toBe('Non sono arrivati i codici nuovi: riprova tra poco.');
    });

    test('se il browser non dà gli appunti, «Copia tutti» non scrive «Copiati» e dice di scaricare o copiare a mano', async () => {
        copyToClipboard.mockImplementation(async () => false);
        const w = mount(TwoFactor, {
            props: { confirmed: true, codiciRimasti: 8 },
            global: { stubs },
        });
        mockState.recoveryCodesList.value = ['AAAA-1111', 'BBBB-2222'];
        await flushPromises();

        await w.get('[data-azione="copia-codici"]').trigger('click');
        await flushPromises();

        expect(copyToClipboard).toHaveBeenCalledWith('AAAA-1111\nBBBB-2222');
        expect(w.get('[data-azione="copia-codici"]').text()).not.toContain('Copiati');
        expect(w.get('[data-campo="copia-codici-fallita"]').text()).toBe('Copia non riuscita: usa «Scarica .txt», o selezionali e copiali a mano.');
    });

    test('se il browser non dà gli appunti, «Copia chiave» non scrive «Copiata» e dice di copiare a mano', async () => {
        copyToClipboard.mockImplementation(async () => false);
        const w = mount(TwoFactor, {
            props: { confirmed: false, codiciRimasti: 0 },
            global: { stubs },
        });
        mockState.showModal.value = true;
        mockState.qrCodeSvg.value = 'PHN2Zz48L3N2Zz4=';
        mockState.secretKey.value = 'JBSWY3DPEHPK3PXP';
        await flushPromises();

        await w.get('[data-azione="copia-chiave"]').trigger('click');
        await flushPromises();

        expect(w.get('[data-azione="copia-chiave"]').text()).not.toContain('Copiata');
        expect(w.get('[data-campo="copia-chiave-fallita"]').text()).toBe('Copia non riuscita: seleziona la chiave e copiala a mano.');
    });

    test('Coda 1184 — la chiave da scrivere a mano sta in un riquadro solo, intera, maiuscola e senza spazi', async () => {
        const w = mount(TwoFactor, {
            props: { confirmed: false, codiciRimasti: 0 },
            global: { stubs },
        });
        mockState.showModal.value = true;
        mockState.qrCodeSvg.value = 'PHN2Zz48L3N2Zz4=';
        mockState.secretKey.value = 'jbsw y3dp ehpk 3pxp kfqw 4rtz';
        await flushPromises();

        const chiave = w.findAll('[data-chiave]');
        expect(chiave).toHaveLength(1);
        expect(chiave[0].text()).toBe('JBSWY3DPEHPK3PXPKFQW4RTZ');
        // Un clic la seleziona tutta; se non sta su una riga va a capo.
        expect(chiave[0].classes()).toEqual(expect.arrayContaining(['select-all', 'break-all', 'max-w-full']));

        await w.get('[data-azione="copia-chiave"]').trigger('click');
        expect(copyToClipboard).toHaveBeenCalledWith('JBSWY3DPEHPK3PXPKFQW4RTZ');
    });
});
