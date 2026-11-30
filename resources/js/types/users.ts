// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

import { Anagrafica } from './anagrafiche';
import { Permission } from './permissions';
import { Role } from './roles';

export interface User {
    id: string
    name: string
    email: string
    suspended_at: string | null
    is_ultimo_amministratore?: boolean
    is_self?: boolean
    /** L'account è nella portata di chi guarda (Coda 258): se no, il menù non offre i comandi che il server rifiuterebbe. */
    gestibile?: boolean
    email_verified_at: string | null
    anagrafica: Anagrafica
    roles: Role[] 
    permissions: Permission[] 
  }

/** I tre numeri sopra l'elenco: contano l'archivio intero, non le righe filtrate (Coda 398). */
export interface StatisticheUtenti {
    totale: number
    da_verificare: number
    sospesi: number
}

/** I filtri dell'elenco come li manda la barra: `null` significa «togli questo filtro». */
export interface FiltriElencoUtenti {
    name: string | null
    roles: string[] | null
    stato: string[] | null
    verifica: string[] | null
}
