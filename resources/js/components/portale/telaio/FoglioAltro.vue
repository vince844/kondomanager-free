<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
import type { Component } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import {
    CalendarDays,
    FileText,
    Gavel,
    Home,
    LogOut,
    Mail,
    Megaphone,
    Palette,
    Tags,
    User,
    Wallet,
} from 'lucide-vue-next';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { CLASSE_FORMA_DEL_NUMERO, classiDelNumero } from '@/lib/portale/casa';
import { esciDalPortale } from '@/lib/portale/esci';
import type { ChiaveVoceMenu, VoceDelMenu } from '@/lib/portale/menu';

defineProps<{
    open: boolean;
    voci: ReadonlyArray<VoceDelMenu>;
}>();

const emit = defineEmits<{
    (e: 'update:open', valore: boolean): void;
    (e: 'aspetto'): void;
}>();

const ICONE: Record<ChiaveVoceMenu, Component> = {
    casa: Home,
    posizione: Wallet,
    assemblee: Gavel,
    bacheca: Megaphone,
    segnalazioni: Tags,
    documenti: FileText,
    agenda: CalendarDays,
};

function iconaDellaVoce(chiave: ChiaveVoceMenu): Component {
    return ICONE[chiave];
}

function apriAspetto(): void {
    emit('update:open', false);
    emit('aspetto');
}

function esci(): void {
    emit('update:open', false);
    void esciDalPortale();
}
</script>

<template>
    <Sheet :open="open" @update:open="(v) => emit('update:open', v)">
        <SheetContent side="bottom" data-foglio="altro" class="rounded-t-2xl px-0 pt-2 pb-7">
            <SheetHeader class="sr-only">
                <SheetTitle>{{ trans('portale.menu.altro') }}</SheetTitle>
                <SheetDescription>{{ trans('portale.menu.altro') }}</SheetDescription>
            </SheetHeader>

            <div class="mx-auto mb-2 h-1.5 w-10 rounded-full bg-slate-200 dark:bg-neutral-700" />

            <div class="flex flex-col">
                <Link
                    v-for="voce in voci"
                    :key="voce.chiave"
                    :href="route(voce.rotta)"
                    class="flex items-center gap-3 border-t border-slate-100 px-5 py-3 text-[15px] text-foreground first:border-t-0 dark:border-neutral-800"
                    @click="emit('update:open', false)"
                >
                    <component :is="iconaDellaVoce(voce.chiave)" class="size-4 shrink-0 text-muted-foreground" />
                    <span>{{ trans(voce.etichetta) }}</span>
                    <span
                        v-if="voce.chiave === 'assemblee' && voce.conteggio > 0"
                        data-numero-della-voce
                        :class="['ml-auto', CLASSE_FORMA_DEL_NUMERO, classiDelNumero(voce.conteggio)]"
                    >
                        {{ transChoice('portale.menu.convocate', voce.conteggio) }}
                    </span>
                    <span
                        v-else-if="voce.chiave === 'documenti' && voce.conteggio > 0"
                        data-numero-della-voce
                        :class="['ml-auto', CLASSE_FORMA_DEL_NUMERO, classiDelNumero(voce.conteggio)]"
                    >
                        {{ transChoice('portale.menu.nuovi', voce.conteggio) }}
                    </span>
                </Link>

                <Link
                    :href="route('user.profilo')"
                    class="flex items-center gap-3 border-t border-slate-100 px-5 py-3 text-[15px] text-foreground dark:border-neutral-800"
                    @click="emit('update:open', false)"
                >
                    <User class="size-4 shrink-0 text-muted-foreground" />
                    <span>{{ trans('portale.profilo.il_mio_profilo') }}</span>
                </Link>

                <button
                    type="button"
                    data-azione="aspetto"
                    class="flex w-full cursor-pointer items-center gap-3 border-t border-slate-100 px-5 py-3 text-left text-[15px] text-foreground dark:border-neutral-800"
                    @click="apriAspetto"
                >
                    <Palette class="size-4 shrink-0 text-muted-foreground" />
                    <span>{{ trans('portale.profilo.aspetto') }}</span>
                </button>

                <Link
                    :href="route('user.profilo.avvisi')"
                    class="flex items-center gap-3 border-t border-slate-100 px-5 py-3 text-[15px] text-foreground dark:border-neutral-800"
                    @click="emit('update:open', false)"
                >
                    <Mail class="size-4 shrink-0 text-muted-foreground" />
                    <span>{{ trans('portale.profilo.avvisi') }}</span>
                </Link>

                <button
                    type="button"
                    data-azione="esci"
                    class="flex w-full cursor-pointer items-center gap-3 border-t border-slate-100 px-5 py-3 text-left text-[15px] text-muted-foreground dark:border-neutral-800"
                    @click="esci"
                >
                    <LogOut class="size-4 shrink-0" />
                    <span>{{ trans('portale.profilo.esci') }}</span>
                </button>
            </div>
        </SheetContent>
    </Sheet>
</template>
