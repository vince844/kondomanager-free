<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * La colonna di destra dei moduli dell'utente (decisione 950): i permessi che il ruolo scelto dà, raggruppati per area
 * (`permessiPerArea`), con il loro numero. Un permesso che l'utente ha anche come aggiuntivo porta «anche aggiuntivo»:
 * se il ruolo cambia, quel permesso resta all'utente.
 */
import { computed } from 'vue';
import { Check } from 'lucide-vue-next';
import { permessiPerArea } from '@/lib/utenti/permessiPerArea';
import type { Permission } from '@/types/permissions';
import type { Role } from '@/types/roles';

const props = defineProps<{
    ruolo: Role | null;
    /** Gli id dei permessi aggiuntivi scelti nel modulo. */
    aggiuntivi?: number[];
}>();

const permessi = computed<Permission[]>(() => (Array.isArray(props.ruolo?.permissions) ? props.ruolo!.permissions : []));

const aree = computed(() => permessiPerArea(permessi.value));

const nomeDelRuolo = computed(() => {
    const nome = props.ruolo?.name ?? '';
    return nome.charAt(0).toUpperCase() + nome.slice(1);
});

const anche = computed(() => new Set(props.aggiuntivi ?? []));
</script>

<template>
    <section data-permessi-del-ruolo class="rounded-xl border border-border bg-card shadow-2xs">
        <div class="flex items-center justify-between gap-2 border-b border-border/70 px-4 py-3 md:px-5">
            <h2 class="text-sm font-semibold text-foreground">
                {{ ruolo ? `Permessi dal ruolo ${nomeDelRuolo}` : 'Permessi dal ruolo' }}
            </h2>
            <span v-if="ruolo" data-numero-permessi-ruolo class="text-xs text-muted-foreground">
                {{ permessi.length === 1 ? '1 permesso' : `${permessi.length} permessi` }}
            </span>
        </div>

        <div class="p-4 md:p-5">
            <p v-if="!ruolo" class="text-[13px] text-muted-foreground">Scegli il ruolo: qui compaiono i permessi che dà.</p>
            <p v-else-if="!permessi.length" class="text-[13px] text-muted-foreground italic">Il ruolo non dà nessun permesso.</p>
            <div v-else class="max-h-[560px] space-y-3 overflow-y-auto pr-1">
                <div v-for="area in aree" :key="area.chiave" :data-area-ruolo="area.chiave">
                    <div class="mb-1 text-xs font-semibold text-muted-foreground">{{ area.titolo }}</div>
                    <ul class="space-y-0.5">
                        <li
                            v-for="permesso in area.permessi"
                            :key="permesso.id"
                            class="flex items-center gap-1.5 text-[13px] text-foreground"
                            :title="permesso.description || undefined"
                        >
                            <Check class="size-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                            <span>{{ permesso.name }}</span>
                            <span
                                v-if="anche.has(permesso.id)"
                                data-anche-aggiuntivo
                                class="inline-flex items-center rounded-md bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-300"
                            >
                                anche aggiuntivo
                            </span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </section>
</template>
