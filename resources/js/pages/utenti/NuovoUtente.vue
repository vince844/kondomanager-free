<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Nuovo utente» nella grafica nuova (decisione 950): il modulo comune `ModuloUtente`, vuoto.
 *
 * La tendina «Permessi in più» propone i permessi che il ruolo scelto non dà già; cambiando ruolo, un permesso scelto che
 * il ruolo nuovo dà già esce dai permessi in più. «Accesso pannello amministratore» la tendina lo propone solo
 * all'amministratore: il server lo rifiuta agli altri (`ValidaConcessioneRuoli::regolaPermessiConcedibili`).
 */
import { computed, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ModuloUtente, { type DatiModuloUtente } from '@/components/utenti/ModuloUtente.vue';
import { usePermission } from '@/composables/permissions';
import { Permission as PermissionEnum } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Permission } from '@/types/permissions';
import type { Role } from '@/types/roles';

const props = defineProps<{
    roles: Role[];
    permissions: Permission[];
    anagrafiche: Anagrafica[];
}>();

const form = useForm<DatiModuloUtente>({
    name: '',
    email: '',
    roles: null,
    permissions: [],
    anagrafica: null,
});

const { hasRole } = usePermission();

const concedibile = (permesso: Permission) =>
    permesso.name !== PermissionEnum.ACCESS_ADMIN_PANEL || hasRole(['amministratore']);

const idDelRuolo = computed(
    () => new Set((props.roles.find((r) => r.id === form.roles)?.permissions ?? []).map((p) => p.id)),
);

/** I permessi che il ruolo scelto non dà già, più quelli già scelti (le etichette della tendina). */
const permessiProposti = computed(() =>
    props.permissions.filter((p) => form.permissions.includes(p.id) || (!idDelRuolo.value.has(p.id) && concedibile(p))),
);

watch(
    () => form.roles,
    () => {
        form.permissions = form.permissions.filter((id) => !idDelRuolo.value.has(id));
    },
);

function salva(): void {
    form.post(route('utenti.store'), {
        preserveScroll: 'errors',
        onSuccess: () => form.reset(),
        onError: (errori) => scorriAlPrimoErrore(errori),
    });
}
</script>

<template>
    <Head :title="trans('users.header.new_user_head')" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <ModuloUtente
            :form="form"
            titolo="Nuovo utente"
            :ruoli="roles"
            :permessi-proposti="permessiProposti"
            :anagrafiche="anagrafiche"
            @salva="salva"
        />
    </AppLayout>
</template>
