<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Salva» e «Annulla» in fondo ai moduli del condòmino nel portale, come nei moduli dello studio (decisioni 924 e 1547 (3)):
 * «Salva» poi «Annulla», con la riga «Non salvato» accanto finché il modulo ha errori. Sta dentro il `<form>`: «Salva» lo manda.
 *
 * - Al computer una barra che resta in fondo mentre si scorre (alta 30 px), sullo sfondo della pagina e con il bordo sopra.
 * - Al telefono una barra fissa (34 px) appoggiata sopra la barra del portale: nel portale il telefono arriva fino a `lg`,
 *   perché sotto `lg` c'è la barra fissa delle voci (`PortaleLayout.vue`, alta almeno 72 px, 58 più la zona sicura dello schermo).
 *   Il modulo lascia sotto di sé lo spazio per questa barra (`pb-24 lg:pb-0`).
 */
import { Link } from '@inertiajs/vue3';
import { Check, LoaderCircle, X } from 'lucide-vue-next';
import { trans } from 'laravel-vue-i18n';
import AvvisoNonSalvato from '@/components/AvvisoNonSalvato.vue';

defineProps<{
    /** `form.processing`: «Salva» aspetta. */
    inCorso: boolean;
    /** `form.hasErrors`. */
    errori: boolean;
    /** Dove porta «Annulla»: l'elenco del portale da cui si è arrivati. */
    annullaHref: string;
    salva: string;
    annulla: string;
}>();
</script>

<template>
    <div
        data-barra-modulo="computer"
        class="sticky bottom-0 z-20 hidden items-center justify-end gap-2 border-t border-border bg-neutral-50 py-3 lg:flex dark:bg-background"
    >
        <AvvisoNonSalvato :visibile="errori" :testo="trans('portale.moduli.non_salvato')" class="mr-1" />
        <button
            type="submit"
            :disabled="inCorso"
            data-azione="salva-basso"
            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white shadow-2xs transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
        >
            <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ salva }}</span>
        </button>

        <Link
            :href="annullaHref"
            prefetch
            data-azione="annulla-basso"
            class="inline-flex h-[30px] items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted/70 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
        >
            <X class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ annulla }}</span>
        </Link>
    </div>

    <div
        data-barra-modulo="telefono"
        class="fixed inset-x-0 bottom-[max(72px,calc(58px+env(safe-area-inset-bottom)))] z-30 flex flex-wrap items-center gap-2 border-t border-border bg-card/95 px-4 py-2.5 backdrop-blur lg:hidden"
    >
        <AvvisoNonSalvato :visibile="errori" :testo="trans('portale.moduli.non_salvato')" class="w-full" />
        <button
            type="submit"
            :disabled="inCorso"
            data-azione="salva-mobile"
            class="inline-flex h-[34px] flex-[1.6] cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-neutral-950 px-3 text-xs font-semibold text-white transition-colors hover:bg-neutral-800 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-white dark:text-neutral-950 dark:hover:bg-neutral-200"
        >
            <LoaderCircle v-if="inCorso" class="size-3.5 shrink-0 animate-spin" aria-hidden="true" />
            <Check v-else class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ salva }}</span>
        </button>

        <Link
            :href="annullaHref"
            prefetch
            data-azione="annulla-mobile"
            class="inline-flex h-[34px] flex-1 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted/70"
        >
            <X class="size-3.5 shrink-0" aria-hidden="true" />
            <span>{{ annulla }}</span>
        </Link>
    </div>
</template>
