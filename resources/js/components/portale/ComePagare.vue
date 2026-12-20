<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import { ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { Copy } from 'lucide-vue-next';
import { classiDelTono } from '@/lib/portale/posizione';
import type { ComePagare } from '@/types/portale';

defineOptions({
    name: 'ComePagare',
});

interface Props {
    comePagare: ComePagare | null;
}

const props = defineProps<Props>();

const esito = ref<'copiato' | 'non-copiato' | null>(null);

async function copiaIban() {
    if (!props.comePagare?.iban) {
        return;
    }

    try {
        if (!navigator?.clipboard?.writeText) {
            esito.value = 'non-copiato';
            return;
        }

        await navigator.clipboard.writeText(props.comePagare.iban);
        esito.value = 'copiato';
    } catch {
        esito.value = 'non-copiato';
    }
}
</script>

<template>
    <div
        data-riquadro="come-pagare"
        class="flex min-w-0 flex-col rounded-xl border border-border bg-card"
    >
        <div class="border-b border-border/60 px-[18px] py-3.5">
            <h3 class="text-[15px] font-semibold text-foreground">
                {{ trans('portale.come_pagare.titolo') }}
            </h3>
            <p v-if="comePagare" class="mt-0.5 text-[13px] text-muted-foreground">
                {{ trans('portale.come_pagare.spiegazione') }}
            </p>
        </div>

        <template v-if="comePagare">
            <div class="flex flex-1 flex-col justify-center gap-5 px-5 py-5">
                <section class="rounded-xl border border-border bg-muted/30 px-4 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                        <span class="text-xs font-medium text-muted-foreground">
                            {{ trans('portale.come_pagare.iban') }}
                        </span>
                        <button
                            type="button"
                            data-azione="copia-iban"
                            class="inline-flex h-[30px] cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-neutral-300 bg-card px-2.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-muted/60 dark:border-neutral-700 dark:bg-neutral-800 dark:hover:bg-neutral-700"
                            @click="copiaIban"
                        >
                            <Copy aria-hidden="true" class="size-3.5 shrink-0" />
                            <span>{{ trans('portale.come_pagare.copia') }}</span>
                        </button>
                    </div>
                    <p data-campo="iban" class="mt-3 text-[15px] font-semibold leading-relaxed tracking-wide wrap-anywhere text-foreground tabular-nums">{{ comePagare.iban }}</p>
                </section>

                <dl class="grid min-w-0 gap-2.5 text-[13px]">
                    <div data-campo="intestatario">
                        <dt class="text-xs text-muted-foreground">{{ trans('portale.come_pagare.intestatario') }}</dt>
                        <dd class="mt-0.5 font-medium wrap-anywhere text-foreground">{{ comePagare.intestatario }}</dd>
                    </div>
                    <div v-if="comePagare.banca" data-campo="banca">
                        <dt class="text-xs text-muted-foreground">{{ trans('portale.come_pagare.banca') }}</dt>
                        <dd class="mt-0.5 font-medium wrap-anywhere text-foreground">{{ comePagare.banca }}</dd>
                    </div>
                    <div v-if="comePagare.causale" data-campo="causale">
                        <dt class="text-xs text-muted-foreground">{{ trans('portale.come_pagare.causale') }}</dt>
                        <dd class="mt-0.5 font-medium wrap-anywhere text-foreground">{{ comePagare.causale }}</dd>
                        <dd class="mt-0.5 text-xs text-muted-foreground">{{ trans('portale.come_pagare.causale_aiuto') }}</dd>
                    </div>
                </dl>

                <p
                    v-if="esito === 'copiato'"
                    data-esito="copiato"
                    data-tono="positivo"
                    role="status"
                    :class="['mt-2 text-xs font-medium', classiDelTono('positivo')]"
                >
                    {{ trans('portale.come_pagare.copiato') }}
                </p>
                <p
                    v-else-if="esito === 'non-copiato'"
                    data-esito="non-copiato"
                    data-tono="critico"
                    role="status"
                    :class="['mt-2 text-xs font-medium', classiDelTono('critico')]"
                >
                    {{ trans('portale.come_pagare.non_copiato') }}
                </p>
            </div>

        </template>

        <div
            v-else
            data-campo="conto-mancante"
            class="px-[18px] py-4 text-sm text-muted-foreground"
        >
            {{ trans('portale.come_pagare.conto_mancante') }}
        </div>
    </div>
</template>
