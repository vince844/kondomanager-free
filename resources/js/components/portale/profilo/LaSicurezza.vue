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
import { classiDelBadge } from '@/lib/portale/casa';
import { testoDellUltimoAccesso } from '@/lib/portale/profilo';
import type { SicurezzaDelProfilo } from '@/types/portale';

defineOptions({
    name: 'LaSicurezza',
});

const props = defineProps<{
    sicurezza: SicurezzaDelProfilo;
    oggi: string;
    accessoHref: string;
}>();

const ultimoAccesso = computed(() => testoDellUltimoAccesso(props.sicurezza.ultimo_accesso, props.oggi));
</script>

<template>
    <section data-riquadro="sicurezza" class="min-w-0 rounded-xl border border-border bg-card">
        <div class="border-b border-slate-100 px-[18px] py-3.5 dark:border-neutral-800">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ trans('portale.persona.sicurezza.titolo') }}
            </h3>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('portale.persona.sicurezza.testo') }}
            </p>
        </div>

        <div class="px-[18px] py-3.5">
            <div data-kv class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-3.5 gap-y-2.5 text-[13px]">
                <span class="pt-0.5 text-muted-foreground">
                    {{ trans('portale.persona.sicurezza.due_passaggi') }}
                </span>
                <span class="flex flex-wrap items-center">
                    <Badge
                        variant="outline"
                        data-campo="due-passaggi"
                        :class="[
                            'rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                            classiDelBadge(sicurezza.due_passaggi ? 'positivo' : 'attenzione'),
                        ]"
                    >
                        {{
                            sicurezza.due_passaggi
                                ? trans('portale.persona.sicurezza.attiva')
                                : trans('portale.persona.sicurezza.non_attiva')
                        }}
                    </Badge>
                </span>

                <template v-if="ultimoAccesso">
                    <span class="text-muted-foreground">
                        {{ trans('portale.persona.sicurezza.ultimo_accesso') }}
                    </span>
                    <span data-campo="ultimo-accesso" class="font-medium text-foreground tabular-nums">
                        {{ ultimoAccesso }}
                    </span>
                </template>
            </div>
        </div>

        <div
            v-if="!sicurezza.due_passaggi"
            class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 px-[18px] py-2.5 dark:border-neutral-800"
        >
            <Link
                :href="sicurezza.due_passaggi_href"
                data-azione="attiva"
                class="inline-flex h-[30px] items-center justify-center rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium whitespace-nowrap text-slate-700 shadow-2xs transition-colors hover:bg-muted/60 dark:text-neutral-200 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
            >
                {{ trans('portale.persona.sicurezza.attiva_i_due_passaggi') }}
            </Link>
        </div>
    </section>
</template>
