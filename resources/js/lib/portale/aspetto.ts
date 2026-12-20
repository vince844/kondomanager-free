// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

export type PosizioneDelMenu = 'alto' | 'lato';
export type TemaDellAspetto = 'light' | 'dark' | 'system';

export const MENU_DI_SERIE: PosizioneDelMenu = 'alto';

export function menuValido(valore: unknown): PosizioneDelMenu {
    return valore === 'alto' || valore === 'lato' ? valore : MENU_DI_SERIE;
}

export function riepilogoDellAspetto(menu: PosizioneDelMenu, tema: TemaDellAspetto): [string, string] {
    return [`portale.aspetto.riepilogo_menu_${menuValido(menu)}`, `portale.aspetto.riepilogo_tema_${tema}`];
}
