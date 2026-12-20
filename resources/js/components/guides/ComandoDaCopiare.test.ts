// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
// @vitest-environment jsdom

/**
 * Un comando da incollare, nelle guide: il testo intero nel carattere del programma, e «Copia» che lo copia e per due secondi dice «Copiato».
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, expect, test, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ComandoDaCopiare from './ComandoDaCopiare.vue';

const COMANDO = 'cd /var/www/vhosts/tuodominio.it/httpdocs && /opt/plesk/php/8.4/bin/php artisan optimize:clear';

afterEach(() => vi.useRealTimers());

test('«Copia» copia il comando intero, e per due secondi dice «Copiato»', async () => {
    vi.useFakeTimers();
    const scrivi = vi.fn();
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: scrivi }, configurable: true });
    const w = mount(ComandoDaCopiare, { props: { comando: COMANDO } });
    expect(w.find('p').text()).toBe(COMANDO);
    const copia = w.find('[data-azione="copia-comando"]');
    expect(copia.text()).toBe('Copia');
    await copia.trigger('click');
    expect(scrivi).toHaveBeenCalledWith(COMANDO);
    expect(copia.text()).toBe('Copiato');
    expect(copia.attributes('aria-label')).toBe('Copiato');
    vi.advanceTimersByTime(2000);
    await flushPromises();
    expect(copia.text()).toBe('Copia');
    w.unmount();
});

test('niente spaziatura fissa, niente colori, niente testo sotto i 12 px', () => {
    const sorgente = readFileSync(resolve(process.cwd(), 'resources/js/components/guides/ComandoDaCopiare.vue'), 'utf8');
    expect(sorgente).not.toMatch(/font-mono|text-\[(?:[0-9]|1[01])px\]|\b(?:bg|text)-(?:emerald|indigo|blue|green)-/);
});
