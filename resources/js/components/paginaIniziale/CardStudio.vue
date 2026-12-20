<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La card scura dello studio nella pagina iniziale: l'indirizzo con il comune, il telefono e l'email, solo quelli scritti in
 * Impostazioni › Stampe e solo se lo studio li mostra (decisione 966). Chi la usa decide dove sta e quanto è larga (decisione 970):
 * accanto ai passi dell'accesso, o in fondo per chi è già entrato.
 */
import { computed } from 'vue';
import { House, Mail, MapPin, Phone } from 'lucide-vue-next';
import { indirizzoCompleto, type StudioDellaPagina } from '@/lib/paginaIniziale/studio';

const props = defineProps<{
    studio: StudioDellaPagina;
    /** L'email in chiaro, ricomposta da `Welcome.vue`; `null` se non c'è. */
    email: string | null;
}>();

const indirizzo = computed(() => indirizzoCompleto(props.studio));
</script>

<template>
    <div id="studio" data-card-studio class="col-span-2 flex scroll-mt-6 flex-col rounded-[14px] bg-neutral-950 p-4 text-white dark:bg-white dark:text-neutral-950">
        <div class="mb-2.5 flex items-center gap-2 text-[13px] font-semibold">
            <span class="flex size-[26px] items-center justify-center rounded-[7px] bg-white/15 dark:bg-neutral-950/10"><House class="size-3.5" /></span>Lo studio
        </div>
        <ul class="m-0 list-none space-y-1.5 p-0 text-[12.5px]">
            <li v-if="indirizzo" class="flex items-start gap-2 opacity-90"><MapPin class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />{{ indirizzo }}</li>
            <li v-if="studio.telefono" class="flex items-center gap-2 opacity-90">
                <Phone class="size-3.5 shrink-0" aria-hidden="true" /><a :href="`tel:${studio.telefono.replace(/\s+/g, '')}`" class="hover:underline">{{ studio.telefono }}</a>
            </li>
            <li v-if="email" class="flex items-center gap-2 opacity-90">
                <Mail class="size-3.5 shrink-0" aria-hidden="true" /><a :href="`mailto:${email}`" class="truncate hover:underline">{{ email }}</a>
            </li>
        </ul>
    </div>
</template>
