<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * Il cassetto «Referenti del fornitore», che si apre dalla card quando i referenti sono due o più (decisione 925).
 *
 * Il nome porta alla scheda della persona nella rubrica solo con «Visualizza anagrafiche» (decisione 138); senza,
 * resta un nome. I referenti si aggiungono e si tolgono dalla scheda del fornitore, non da qui.
 */
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Users } from 'lucide-vue-next';
import BadgeElenco from '@/components/BadgeElenco.vue';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { usePermission } from '@/composables/permissions';
import { Permission } from '@/enums/Permission';
import type { Fornitore } from '@/types/fornitori';

const props = defineProps<{
    open: boolean;
    fornitore: Fornitore | null;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
}>();

const { generateRoute, hasPermission } = usePermission();
const puoAprireLeSchede = computed(() => hasPermission([Permission.VIEW_ANAGRAFICHE]));

const referenti = computed(() =>
    (props.fornitore?.referenti ?? []).map((r) => ({
        id: r.id,
        nome: r.nome,
        ruolo: (props.fornitore?.referenti_ruoli ?? []).find((x) => String(x.id) === String(r.id))?.ruolo ?? null,
        url: puoAprireLeSchede.value ? route(generateRoute('anagrafiche.show'), { anagrafica: r.id }) : undefined,
    })),
);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent data-cassetto-referenti-fornitore class="flex w-full flex-col gap-0 overflow-hidden p-0 sm:max-w-[460px]">
            <div class="shrink-0 border-b border-border px-5 py-5 pr-12">
                <SheetHeader class="p-0 text-left">
                    <div class="flex items-center gap-2.5">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-950 text-white dark:bg-white dark:text-neutral-950">
                            <Users class="size-4" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                            <SheetTitle class="text-base font-bold tracking-tight text-foreground">Referenti del fornitore</SheetTitle>
                            <SheetDescription class="truncate text-xs text-muted-foreground tabular-nums">
                                {{ fornitore?.ragione_sociale }} · {{ referenti.length }} referenti
                            </SheetDescription>
                        </div>
                    </div>
                </SheetHeader>
            </div>

            <div class="min-h-0 flex-1 space-y-2 overflow-y-auto px-5 py-4 text-sm">
                <template v-for="referente in referenti" :key="referente.id">
                    <Link
                        v-if="referente.url"
                        :href="referente.url"
                        data-referente-cassetto
                        class="flex items-center justify-between gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-2xs transition-colors hover:bg-muted/35"
                    >
                        <span class="min-w-0 truncate text-sm font-semibold text-foreground">{{ referente.nome }}</span>
                        <BadgeElenco
                            v-if="referente.ruolo"
                            tono="neutro"
                        >
                            {{ referente.ruolo }}
                        </BadgeElenco>
                    </Link>
                    <div
                        v-else
                        data-referente-cassetto
                        class="flex items-center justify-between gap-3 rounded-xl border border-border bg-card px-4 py-3 shadow-2xs"
                    >
                        <span class="min-w-0 truncate text-sm font-semibold text-foreground">{{ referente.nome }}</span>
                        <BadgeElenco
                            v-if="referente.ruolo"
                            tono="neutro"
                        >
                            {{ referente.ruolo }}
                        </BadgeElenco>
                    </div>
                </template>
                <p class="pt-2 text-xs text-muted-foreground">Si aggiungono e si tolgono dalla scheda del fornitore, linguetta «Rappresentanti».</p>
            </div>
        </SheetContent>
    </Sheet>
</template>
