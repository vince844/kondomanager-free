<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Livewire\Installer;

use App\Services\Installer\CreaAmministratore;
use App\Support\Errori\MessaggioPerLaPagina;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\On;
use Livewire\Component;

class CreateAdmin extends Component
{
    public ?string $name = null;

    public ?string $email = null;

    public ?string $password = null;

    public ?string $password_confirmation = null;

    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:2',
            'email' => 'required|email|unique:users,email',
            // La regola di tutte le password nuove (Coda 262): almeno dieci caratteri.
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => __('installer.fields.admin_name.label'),
            'email' => __('installer.fields.admin_email.label'),
            'password' => __('installer.fields.admin_password.label'),
        ];
    }

    public function mount(): void
    {
        $this->dispatch('wizard.canProceed');
    }

    public function updated(string $property): void
    {
        // La regola 'confirmed' vive sul campo password, ma l'utente corregge il
        // mismatch tipicamente editando la CONFERMA — senza questo remap, il blur
        // sulla conferma validava un campo senza regole e l'errore "non coincide"
        // restava visualizzato anche a correzione avvenuta (fino al click su Avanti).
        // Il confronto scatta solo quando entrambi i campi sono compilati: la sola
        // password appena digitata (conferma ancora vuota) farebbe fallire
        // 'confirmed' mostrando un errore prematuro mentre l'utente sta ancora
        // per compilare la conferma.
        if (in_array($property, ['password', 'password_confirmation'], true)) {
            if (filled($this->password) && filled($this->password_confirmation)) {
                $property = 'password';
            } elseif ($property === 'password_confirmation') {
                return;
            } else {
                $this->resetErrorBag('password');
                $this->validate(['password' => ['required', Password::defaults()]]);
                $this->dispatch('wizard.canProceed');

                return;
            }
        }

        $this->validateOnly($property);

        if ($this->getErrorBag()->isEmpty($property)) {
            $this->dispatch('wizard.canProceed');
        }
    }

    #[On('completeStep')]
    public function completeStep(): void
    {
        $this->validate();

        try {
            // Utente, verifica dell'email e ruolo vivono in App\Services\Installer\CreaAmministratore,
            // condiviso con `km:install` (1.11.0-beta.32): stesse regole, stesso esito.
            $user = app(CreaAmministratore::class)->esegui($this->name, $this->email, $this->password);

            // Nota: la password non viene mai inclusa nel payload dispatchato — non deve
            // transitare, nemmeno temporaneamente, nel progress file su disco. Lo step
            // Finish non ne ha bisogno per il riepilogo.
            $data = [
                'name' => $user->name,
                'email' => $user->email,
            ];

            $this->dispatch('wizard.stepCompleted', ['data' => $data]);
        } catch (\Exception $e) {
            $this->dispatch('wizard.error', ['message' => MessaggioPerLaPagina::di($e, 'installazione: amministratore')]);
        }
    }

    public function render()
    {
        return view('installer.create-admin');
    }
}
