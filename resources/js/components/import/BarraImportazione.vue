<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<!-- La barra con il pulsante che porta avanti: una card a sé, ferma in fondo allo schermo mentre si scorre. -->
<script setup lang="ts">
import { RIQUADRO } from '@/components/impostazioni/caselle/classi';

// Il testo (il primo figlio) non scende sotto i 256 px: se accanto i pulsanti non ci stanno, vanno a capo sotto.
// Dipende da quanti sono e da quanto sono lunghi, non dallo schermo: una soglia fissa stringeva il testo in una colonna.
const AFFIANCATI = 'sm:flex-row sm:flex-wrap sm:items-center sm:[&>*]:max-w-full sm:[&>:first-child]:basis-64';
</script>

<template>
    <!--
        La striscia del colore della pagina copre ciò che scorre sotto la barra, anche dietro gli angoli tondi.
        I 12 px della striscia più gli 8 del margine fanno i 20 che separano le altre card.
    -->
    <div class="z-10 bg-slate-50 sm:sticky sm:bottom-0 sm:pb-3 sm:not-last:mb-2 dark:bg-zinc-950" data-testid="barra">
        <div :class="[RIQUADRO, 'flex flex-col gap-2.5 px-4 py-3 md:px-5', AFFIANCATI]">
            <slot />
        </div>
    </div>
</template>
