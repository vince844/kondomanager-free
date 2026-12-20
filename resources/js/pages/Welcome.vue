<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La pagina iniziale (decisioni 963 e 964): la forma 7 di `docs/design/pagina_iniziale_bozza_3.html`, in Inchiostro. La testa scura del
 * palazzo, i riquadri del portale, la card dell'accesso e quella dello studio, il piè di pagina con la nota di licenza.
 *
 * - Lo studio viene da Impostazioni › Stampe; senza il nome, la pagina usa quello dell'installazione e il segno «Km».
 * - La striscia gialla in cima la vede solo chi può scrivere i dati dello studio, quando il nome manca (`avviso_studio` dal server).
 * - L'email dello studio arriva nascosta e si ricompone qui (decisione 966): nel sorgente della pagina non c'è.
 */
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { CircleAlert } from 'lucide-vue-next';
import NotaDiLicenza from '@/components/NotaDiLicenza.vue';
import RiquadriDelPortale from '@/components/paginaIniziale/RiquadriDelPortale.vue';
import TestaPalazzo from '@/components/paginaIniziale/TestaPalazzo.vue';
import { emailInChiaro, iniziali, sottotitolo, type StudioDellaPagina } from '@/lib/paginaIniziale/studio';

const props = defineProps<{
    can_register: boolean;
    nome_installazione: string;
    studio: StudioDellaPagina;
    area: { url: string; gestionale: boolean } | null;
    avviso_studio: boolean;
}>();

const nome = computed(() => props.studio.nome ?? props.nome_installazione);
const email = computed(() => emailInChiaro(props.studio.email_nascosta));
</script>

<template>
    <Head :title="studio.nome ?? 'Benvenuto'" />

    <div data-pagina-iniziale class="flex min-h-svh flex-col bg-slate-50 text-foreground dark:bg-zinc-950">
        <div
            v-if="avviso_studio"
            data-avviso-studio
            class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-amber-200 bg-amber-50 px-4 py-2.5 text-[12.5px] text-amber-800 sm:px-8 dark:border-amber-800/70 dark:bg-amber-950/40 dark:text-amber-300"
        >
            <span class="flex items-center gap-2">
                <CircleAlert class="size-3.5 shrink-0" aria-hidden="true" />
                Questa pagina mostra il nome e i recapiti dello studio, e non li hai ancora scritti. La vede così chi non è entrato.
            </span>
            <Link :href="route('impostazioni.stampe')" class="font-semibold underline-offset-[3px] hover:underline">Impostazioni › Stampe</Link>
        </div>

        <TestaPalazzo
            :nome="nome"
            :sottotitolo="sottotitolo(studio)"
            :iniziali="iniziali(studio.nome)"
            :logo-url="studio.nome ? studio.logo_url : null"
            :registrazioni-aperte="can_register"
            :area="area"
        />

        <main class="flex-1">
            <RiquadriDelPortale :studio="studio" :email="email" :registrazioni-aperte="can_register" :con-accesso="!area" />
        </main>

        <footer class="border-t border-border bg-card">
            <div class="mx-auto flex w-full max-w-6xl flex-col gap-2 px-4 py-3.5 text-xs text-muted-foreground sm:px-8 md:flex-row md:items-center md:justify-between">
                <span v-if="studio.nome" data-piede-studio>{{ studio.nome }}<template v-if="studio.partita_iva"> · P. IVA {{ studio.partita_iva }}</template></span>
                <NotaDiLicenza class="md:ml-auto" />
            </div>
        </footer>
    </div>
</template>
