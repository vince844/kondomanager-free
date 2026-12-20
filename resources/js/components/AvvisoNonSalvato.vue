<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La riga «Non salvato» nella barra in basso dei moduli, accanto a «Salva» (decisione 924).
 *
 * Con «Salva» e «Annulla» solo in basso, chi salva dal fondo di un modulo lungo non vede l'errore di un campo in
 * alto: il salvataggio si ferma e sembra che non sia successo niente (il caso vero: una comunicazione programmata
 * con la data passata, il cui errore resta sotto il bordo dello schermo). La pagina scorre già al primo campo con
 * l'errore (`lib/scorrimentoAlPrimoErrore.ts`); questa riga lo dice anche dove si sta guardando, accanto al pulsante.
 *
 * Compare finché il modulo ha errori (`form.hasErrors`): i moduli li spengono campo per campo quando si correggono,
 * e con l'ultimo corretto la riga se ne va.
 *
 * Lo studio è solo in italiano e non passa `testo`; il portale è in quattro lingue e passa la sua traduzione.
 */
defineProps<{
    /** `form.hasErrors` del modulo. */
    visibile: boolean;
    /** La frase tradotta, per il portale; senza, quella dello studio. */
    testo?: string;
}>();
</script>

<template>
    <p v-if="visibile" role="alert" data-avviso-non-salvato class="text-xs font-medium text-red-600 dark:text-red-500">
        {{ testo ?? 'Non salvato: correggi i campi segnati.' }}
    </p>
</template>
