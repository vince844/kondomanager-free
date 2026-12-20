<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { Badge } from '@/components/ui/badge';
import { millesimiInItaliano } from '@/lib/portale/assemblee';
import { classiDelBadge } from '@/lib/portale/casa';
import { classiDellaBarra, larghezzaDellaBarra, piedeDellaCasa } from '@/lib/portale/profilo';
import type { CasaNelProfilo } from '@/types/portale';

defineOptions({
    name: 'LaTuaCasa',
});

const props = defineProps<{
    casa: CasaNelProfilo[];
    oggi: string;
}>();

const piuPalazzi = computed(() => props.casa.length > 1);

const palazzi = computed(() =>
    props.casa.map((voce) => ({
        ...voce,
        piede: piedeDellaCasa(voce.palazzo, props.oggi),
    })),
);
</script>

<template>
    <section data-riquadro="casa" class="min-w-0 rounded-xl border border-border bg-card">
        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ trans('portale.persona.casa.titolo') }}
            </h3>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('portale.persona.casa.testo') }}
            </p>
        </div>

        <div
            v-for="(voce, indicePalazzo) in palazzi"
            :key="voce.palazzo.id"
            :class="indicePalazzo > 0 ? 'border-t border-slate-100 dark:border-neutral-800' : ''"
        >
            <div
                v-if="piuPalazzi"
                :data-palazzo="voce.palazzo.id"
                class="bg-slate-50 px-[18px] py-1.5 text-xs font-semibold text-muted-foreground dark:bg-neutral-900/60"
            >
                {{ voce.palazzo.nome }}
            </div>

            <div
                v-for="(unita, indiceUnita) in voce.unita"
                :key="unita.id"
                :data-unita="unita.id"
                :class="[
                    'grid grid-cols-1 items-center gap-2 px-[18px] py-3 text-[13px] sm:grid-cols-[minmax(0,1fr)_120px_110px] sm:gap-3',
                    indiceUnita > 0 || piuPalazzi ? 'border-t border-slate-100 dark:border-neutral-800' : '',
                ]"
            >
                <div class="min-w-0">
                    <div data-campo="nome" class="text-sm font-semibold text-foreground">
                        {{ unita.nome }}
                    </div>
                    <div
                        v-if="unita.descrizione"
                        data-campo="descrizione"
                        class="mt-0.5 text-[13px] text-muted-foreground"
                    >
                        {{ unita.descrizione }}
                    </div>
                </div>

                <div :class="unita.qualifica ? '' : 'hidden sm:block'">
                    <Badge
                        v-if="unita.qualifica"
                        variant="outline"
                        data-campo="qualifica"
                        :class="[
                            'rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                            classiDelBadge('neutro'),
                        ]"
                    >
                        {{ unita.qualifica }}
                    </Badge>
                </div>

                <div data-campo="millesimi" class="tabular-nums sm:text-right">
                    <template v-if="unita.millesimi !== null">
                        <div>
                            <b class="font-semibold text-foreground">{{ millesimiInItaliano(unita.millesimi) }}</b>
                            {{ ' ' }}
                            <span class="text-muted-foreground">{{ trans('portale.persona.casa.millesimi') }}</span>
                        </div>
                        <div
                            data-barra
                            class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-neutral-800"
                        >
                            <span
                                class="block h-full rounded-full"
                                :class="classiDellaBarra()"
                                :style="{ width: larghezzaDellaBarra(unita.quota) }"
                            />
                        </div>
                    </template>
                    <span v-else class="text-muted-foreground">
                        {{ trans('portale.persona.casa.fuori_tabella') }}
                    </span>
                </div>
            </div>

            <!-- Il piede c'è se ha qualcosa da dire: le cifre del palazzo o il collegamento alla posizione, che si disegna solo quando la pagina c'è. -->
            <div
                v-if="voce.piede.badge || voce.piede.riga || voce.posizione_href"
                :data-piede="voce.palazzo.id"
                class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-neutral-800"
            >
                <div class="flex flex-wrap items-center gap-1.5 text-[13px]">
                    <Badge
                        v-if="voce.piede.badge"
                        variant="outline"
                        data-campo="situazione"
                        :class="[
                            'rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap tabular-nums',
                            classiDelBadge(voce.piede.tono),
                        ]"
                    >
                        {{ voce.piede.badge }}
                    </Badge>
                    <template v-if="voce.piede.riga">
                        <span aria-hidden="true" class="text-muted-foreground">·</span>
                        <span data-campo="riga" class="text-muted-foreground tabular-nums">
                            {{ voce.piede.riga }}
                        </span>
                    </template>
                </div>

                <Link
                    v-if="voce.posizione_href"
                    :href="voce.posizione_href"
                    data-azione="posizione"
                    class="inline-flex h-[30px] shrink-0 items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                >
                    {{ trans('portale.menu.posizione') }}
                </Link>
            </div>
        </div>
    </section>
</template>
