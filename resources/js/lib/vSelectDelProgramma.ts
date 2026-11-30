// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

/**
 * Due correzioni dei menu `v-select` che valgono per tutto il programma, in un posto solo, come `vSelectChiusoDopoLaScelta`. Il file si carica da `app.ts`,
 * prima di ogni pagina.
 *
 * - Coda 862: con un menu aperto, Esc si ferma al menu e lo chiude. `vue-select` non fermava il tasto, che arrivava fino alla finestra (reka-ui lo ascolta
 *   su `window`) e la chiudeva, con ciò che vi si era scritto. Con il menu chiuso il tasto sale come prima: il secondo Esc chiude la finestra. Se nella
 *   ricerca c'è del testo, il primo Esc lo toglie, come fa `vue-select`.
 * - Coda 842: la frase di una ricerca che non trova niente, per i menu che non ne hanno una loro (lo slot `no-options`). `vue-select` la scrive fissa in
 *   inglese. Il gestionale è solo in italiano; le pagine del portale, tradotte, la mostrano nella loro lingua.
 */
import vSelect from 'vue-select';
import { createTextVNode } from 'vue';
import { getActiveLanguage } from 'laravel-vue-i18n';

const NESSUN_RISULTATO: Record<string, string> = {
    it: 'Nessun risultato.',
    en: 'No results.',
    es: 'Sin resultados.',
    pt: 'Nenhum resultado.',
};

interface Menu {
    dropdownOpen: boolean;
    $: { slots: Record<string, unknown> };
}

type Tasto = ((this: Menu, evento: KeyboardEvent) => unknown) & { escSiFermaAlMenu?: true };

interface Componente {
    methods?: Record<string, Tasto>;
    mixins?: unknown[];
    conLaFraseDelProgramma?: true;
}

function frase(): string {
    return NESSUN_RISULTATO[(getActiveLanguage() ?? 'it').slice(0, 2)] ?? NESSUN_RISULTATO.it;
}

/** Scrive la frase al posto di quella inglese, solo se la pagina non ne ha data una. */
function daiLaFrase(menu: Menu): void {
    if (!menu.$.slots['no-options']) {
        menu.$.slots['no-options'] = () => [createTextVNode(frase())];
    }
}

/** La frase si rimette a ogni ridisegno: la pagina che si aggiorna riscrive gli slot del menu. */
const laFrase = {
    created(this: Menu) {
        daiLaFrase(this);
    },
    beforeUpdate(this: Menu) {
        daiLaFrase(this);
    },
};

/** Mette le due correzioni nel componente dato (di serie quello di `vue-select`). Una volta sola. */
export function mettiNeiMenuDelProgramma(componente: unknown = vSelect): void {
    const c = componente as Componente;

    const originale = c.methods?.onSearchKeyDown;
    if (c.methods && originale && !originale.escSiFermaAlMenu) {
        const conEsc: Tasto = function (this: Menu, evento: KeyboardEvent) {
            if ((evento.key === 'Escape' || evento.keyCode === 27) && this.dropdownOpen) {
                evento.stopPropagation();
            }

            return originale.call(this, evento);
        };
        conEsc.escSiFermaAlMenu = true;
        c.methods.onSearchKeyDown = conEsc;
    }

    if (!c.conLaFraseDelProgramma) {
        c.mixins = [...(c.mixins ?? []), laFrase];
        c.conLaFraseDelProgramma = true;
    }
}

mettiNeiMenuDelProgramma();
