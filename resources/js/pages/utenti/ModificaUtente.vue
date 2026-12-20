<!--
SPDX-License-Identifier: AGPL-3.0-or-later
Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.
-->
<script setup lang="ts">
/**
 * «Modifica utente» nella grafica nuova (decisione 950): il modulo comune `ModuloUtente`, con i dati dell'utente e la
 * «Storia».
 *
 * I permessi aggiuntivi sono quelli del database, come nella scheda del core dalla 1.12.0-beta.16:
 * - un permesso aggiuntivo che il ruolo dà già **resta** aggiuntivo e si rimanda com'è; la tendina lo segna «anche dal
 *   ruolo», la colonna di destra «anche aggiuntivo». Cambiare ruolo non lo toglie;
 * - il server manda in `permissions` solo i permessi che chi apre la scheda può concedere e togliere; gli altri
 *   aggiuntivi dell'utente si vedono in sola lettura, fuori dalla tendina, e il server li conserva al salvataggio;
 * - «Accesso pannello amministratore» la tendina lo propone solo all'amministratore (chi lo ha già lo conserva).
 *
 * Il server manda fra le opzioni del ruolo quelle che chi apre la scheda può assegnare **più il ruolo che l'utente ha
 * già**. La scheda di un account fuori portata la apre solo l'amministratore (decisione 136.1), quindi `gestibile`
 * arriva vero; il ramo falso resta come difesa (Coda 258, decisione 134.1).
 */
import { computed, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import StoriaDellaScheda from '@/components/registroModifiche/StoriaDellaScheda.vue';
import ModuloUtente, { type DatiModuloUtente } from '@/components/utenti/ModuloUtente.vue';
import { usePermission } from '@/composables/permissions';
import { Permission as PermissionEnum } from '@/enums/Permission';
import AppLayout from '@/layouts/AppLayout.vue';
import { scorriAlPrimoErrore } from '@/lib/scorrimentoAlPrimoErrore';
import type { Anagrafica } from '@/types/anagrafiche';
import type { Permission } from '@/types/permissions';
import type { Role } from '@/types/roles';
import type { User } from '@/types/users';

const props = defineProps<{
    user: User;
    permissions: Permission[];
    anagrafiche: Anagrafica[];
    roles: Role[];
    gestibile: boolean;
}>();

const fuoriPortata = computed(() => props.gestibile !== true);

/** I permessi che chi apre la scheda può concedere e togliere: il server manda solo quelli. */
const idGestibili = computed(() => new Set(props.permissions.map((p) => p.id)));

/** I permessi aggiuntivi dell'utente, come sono nel database (anche quelli che il ruolo dà già). */
const permessiDiretti = computed<Permission[]>(() => (props.user?.permissions ?? []) as Permission[]);

const permessiSoloInLettura = computed(() => permessiDiretti.value.filter((p) => !idGestibili.value.has(p.id)));

const idGestibiliDellUtente = () => permessiDiretti.value.filter((p) => idGestibili.value.has(p.id)).map((p) => p.id);

const form = useForm<DatiModuloUtente>({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    roles: (props.user?.roles?.[0] as Role | undefined)?.id ?? null,
    permissions: idGestibiliDellUtente(),
    anagrafica: (props.user?.anagrafica as Anagrafica | null | undefined)?.id ?? null,
});

// Dopo il salvataggio il server rimanda l'utente: i permessi della tendina si riallineano a quelli salvati.
watch(
    () => props.user,
    () => {
        form.permissions = idGestibiliDellUtente();
    },
);

const { hasRole } = usePermission();

const concedibile = (permesso: Permission) =>
    permesso.name !== PermissionEnum.ACCESS_ADMIN_PANEL || hasRole(['amministratore']);

const idDelRuolo = computed(
    () => new Set((props.roles.find((r) => r.id === form.roles)?.permissions ?? []).map((p) => p.id)),
);

/**
 * Le voci della tendina «Permessi in più»: quelle già scelte (anche se il ruolo le dà già) e quelle che il ruolo non dà e
 * che chi apre la scheda può concedere.
 */
const permessiProposti = computed(() =>
    props.permissions.filter((p) => form.permissions.includes(p.id) || (!idDelRuolo.value.has(p.id) && concedibile(p))),
);

function salva(): void {
    form.put(route('utenti.update', { id: props.user.id }), {
        preserveScroll: 'errors',
        onError: (errori) => scorriAlPrimoErrore(errori),
    });
}
</script>

<template>
    <Head :title="trans('users.header.edit_user_head')" />

    <AppLayout :breadcrumbs="[]" sfondo="grigio">
        <ModuloUtente
            :form="form"
            titolo="Modifica utente"
            :ruoli="roles"
            :permessi-proposti="permessiProposti"
            :anagrafiche="anagrafiche"
            :id-utente="user.id"
            :fuori-portata="fuoriPortata"
            :permessi-solo-in-lettura="permessiSoloInLettura"
            @salva="salva"
        >
            <!-- La «Storia» dell'utente (1.12.0-beta.13, §8): gli atti sulle utenze. Solo l'amministratore la apre (P18). -->
            <template #storia>
                <StoriaDellaScheda tipo="utente" :id="user.id" />
            </template>
        </ModuloUtente>
    </AppLayout>
</template>
