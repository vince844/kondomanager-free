[![Read in English](https://img.shields.io/badge/Read_in-English-red.svg)](README.en.md)
[![Leggi in Italiano](https://img.shields.io/badge/Leggi_in-Italiano-green.svg)](README.md)
[![Leia em Português](https://img.shields.io/badge/Leia_em-Português-yellow.svg)](README.pt-br.md)
[![Generic badge](https://img.shields.io/badge/Version-1.13.0-blue.svg)](https://github.com/vince844/kondomanager-free/releases)
[![License](https://img.shields.io/badge/License-AGPL_3.0-blue.svg)](https://opensource.org/licenses/AGPL-3.0)
[![Forum](https://img.shields.io/badge/Forum-Community-orange.svg)](https://kondomanager.short.gy/km-forum)
[![GitHub stars](https://img.shields.io/github/stars/vince844/kondomanager-free?style=social)](https://github.com/vince844/kondomanager-free/stargazers)
[![GitHub forks](https://img.shields.io/github/forks/vince844/kondomanager-free?style=social)](https://github.com/vince844/kondomanager-free/network/members)
[![GitHub issues](https://img.shields.io/github/issues/vince844/kondomanager-free)](https://github.com/vince844/kondomanager-free/issues)
[![GitHub last commit](https://img.shields.io/github/last-commit/vince844/kondomanager-free)](https://github.com/vince844/kondomanager-free/commits/main)

# KondoManager - Free and Open Source Condominium Management Software

**KondoManager** is the first open source, self-hosted condominium management software, built with **Laravel, Vue 3, Inertia.js and MySQL**. Designed for property managers who need a serious tool: double-entry bookkeeping, instalment plans, a digital resident portal and automatic updates — no subscriptions, no vendor lock-in.

---

## Screenshots

<table>
  <tr>
    <td valign="top"><img src="https://kondomanager.com/github/km-1130-1-da-fare.png" alt="&quot;To do&quot;: the office tasks, each with its due date and next action" width="100%"></td>
    <td valign="top"><img src="https://kondomanager.com/github/km-1130-2-chiusura.png" alt="Closing the financial year, at the confirmation step" width="100%"></td>
  </tr>
  <tr>
    <td valign="top"><img src="https://kondomanager.com/github/km-1130-3-portale-casa.png" alt="Owners' portal, the home page" width="100%"></td>
    <td valign="top"><img src="https://kondomanager.com/github/km-1130-4-portale-posizione.png" alt="Owners' portal, personal account and amounts due" width="100%"></td>
  </tr>
  <tr>
    <td valign="top"><img src="https://kondomanager.com/github/km-1130-5-segnalazioni.png" alt="Fault reports in the office" width="100%"></td>
    <td valign="top"><img src="https://kondomanager.com/github/km-1130-6-bacheca.png" alt="Noticeboard with the communications to the owners" width="100%"></td>
  </tr>
</table>

---

## Try the Demo

You can view a demo of the project at the following address:

👉 **[KondoManager demo](https://kondomanager.short.gy/kondo)**

**Warning:** For security reasons, some features such as email sending and notifications have been disabled.

**Login Credentials:**

| Role | Email | Password |
| :--- | :--- | :--- |
| **Administrator** | `admin@kondomanager.it` | `Pa$$w0rd!` |
| **User** | `user@kondomanager.it` | `Pa$$w0rd!` |

---

## Management Features

### Core Functions

- Automatic update system from administrator panel
- Management of condominium and supplier records
- Condominium fault reporting management with integrated chat/comments module
- Digital condominium bulletin board for communications
- Document archive and condominium categories
- Calendar with deadlines and recurrences, as a list or as a calendar by month, week or day; on the calendar an appointment or a reminder can be dragged to another day or another time
- Firm's dashboard in five tabs («Panoramica» (overview), «Finanze» (finances), «Scadenze» (deadlines), «Monitoraggio» (monitoring) and «Pianificatore» (scheduler)), with the figures taken from the condominiums' accounts
- Actions on several rows at once in the firm's lists, and «Esporta» (export) to Excel, to CSV and to print for condominiums, contacts and suppliers
- Advanced user, role and permission management
- Automatic email notifications
- Login with two-factor authentication
- User registration invitation system
- Installation language to choose among Italian, English, Portuguese and Spanish: the owners' portal follows it, except for a few messages, while the management pages are for the most part in Italian only
- Import an entire condominium from another management program (first source: Danea Domustudio) or from an Excel template filled in by hand
- Full backup and restore from the panel, resumable and encryptable in AES-256
- Archive documents in one or more categories, including those uploaded by owners in the portal
- Search for the ISTAT ATECO 2025 code in the supplier record, and supplier categories managed from the supplier list
- Production Docker image (`ghcr.io/vince844/kondomanager-core`) that, at every start, installs on an empty database and brings an existing one up to date

### Owners' Portal

- The menu has «Home», «My balance», «Meetings», «Noticeboard», «Reports», «Documents» and «Calendar»; on the phone there is a bar at the bottom, with the other items under «More»; those with units in several buildings choose the building from the name at the top of the page
- «My balance»: the instalments, the payments and the credit with the firm's figures, the amount to pay, with the payment reference to copy and the IBAN of the account chosen by the firm, the account statement in PDF and the copy of the receipts already issued; it is off by default, and the firm turns it on condominium by condominium
- With the balance turned on, «I made the bank transfer»: the owner reports one transfer for one or more instalments; the firm gets a single task, and the payment registration opens with those instalments already selected
- A management with an account of its own can be paid separately, with its own IBAN in the portal and in the reminder letter
- Assemblies: when the firm shows one, those called to it find the notice, the agenda and, once published, the minutes; they can give a proxy from the portal, if the firm leaves it active, with their own login or signed by hand, until the assembly room opens and no later than the day of the meeting
- Fault reports with «Where», photos and the days on which the firm takes them in charge and closes them
- Email notices to choose from («All», «Essentials only», «Custom» or «None»), and «Add to my calendar» to download the next dates

### Ownership Transfers, Leases and Successions

- «Registra passaggio» (record transfer) from the unit's holders page, with five types: sale or donation, start of a lease, end of a lease, usufruct (creation or extinction) and succession
- On ordinary expenses the unit's share is split by the days of ownership; on extraordinary ones the resolution decides
- The «Cosa cambierà» (what will change) panel shows what will happen before recording; the last transfer can be undone from the unit's history
- In a sale, draft instalments falling due from the transfer date move to the buyer; for instalments already issued the balancing adjustment is written, or left to the parties
- In a sale whose deed falls in a year already approved, the days after the deed stay with the seller or are balanced in the current financial year, with the figure worked out by the program
- Succession splits the deceased's share among the heirs by quota, legacy included; a sale can reserve the usufruct to the seller
- Ancillary charges statement in PDF for each tenant, with who reimburses whom

### Assemblies and Change Log

- Assemblies from the notice to the minutes: the archive by year and the preparation in six steps, from «Date e ordine del giorno» (dates and agenda) to «Delibere eseguite» (resolutions carried out), with the list of what is missing to move on
- A notice for each co-owner by a means listed in art. 66 of the implementing provisions (certified email, registered mail, delivery by hand, fax): letters to print or certified emails from the firm's mailbox, then «Registra la spedizione» (record the dispatch)
- The assembly room, which opens on the day of the first call: attendance and proxies, with a bar saying how many owners and how many thousandths are needed at the current call; you can work without a connection too, if the room was opened beforehand with a connection, at an https address and not in a private window (every action is saved in the browser and sent when the connection returns)
- Voting, outcome and resolution; minutes composed from the template with the room's data, to print, have signed and record; register of minutes and register of appointment and revocation
- The thirty days to challenge a resolution (art. 1137 c.c.) counted person by person
- Change log: who changed what and when, with the value before and after, in the records, the accounts, the documents and the users; nobody can edit it from the program, not even the administrator: the only exceptions are the blanking of a person's data on a deletion request and the removal of the oldest rows (10 years by default); «Verifica l'integrità» (check the integrity) says whether a row was changed outside it
- Two-step verification, which you can require of those entering the panel (not required by default), and the email «Nuovo accesso al tuo account» (new sign-in to your account) from a new device

### Annual Report, Balancing Adjustment and Meter Readings

- «Rendiconto» (annual report) in eight tabs, from «Sintesi» (summary) to «Nota sintetica» (summary note): every check says «torna» (it adds up), «non torna» (it does not), «da leggere» (to be read) or «non calcolato» (not calculated), with the figures
- «Ferma per l'assemblea» (freeze for the assembly) keeps the version with that day's figures; «Scarica il fascicolo» (download the file) joins in one PDF the parts you choose
- Summary note: the program proposes the facts it knows from the accounts; what it cannot know (contracts, insurance policies, pending lawsuits) is written by the administrator; the bank balance check proposes the causes of the difference it finds in the transactions
- Balancing adjustment («Conguaglio»): for each person, the year's expenses that fall to them, plus the personal expenses not yet requested, minus what the instalment plans ask; expenses are split by days when a unit changes owner or tenant; the sheet is printed or sent by email as a proposal, not as a request for payment
- Year-end readings: initial and final reading of the main meter and of every table read by a meter; the program does the subtraction and divides the expense by the consumption

### Opening and Closing the Year

- «Apri il …» (open the year, for example «Apri il 2027»): the new financial year in five steps, from the checks to the dates, the managements that continue and the starting budget, with the summary in PDF; with several condominiums, «Apri gli esercizi» (open the years) lines them up
- «Approva il …» (approve the year): once the assembly has approved the annual statement, it closes the ended year and carries each person's balancing adjustment into the new one; before the click it shows the choices that are up to the administrator and each person's figure, and on the click it keeps the PDFs of the closing; «Annulla l'approvazione» (undo the approval) reverses the closing and removes the balances carried over, if nothing in the new year has used them yet, the following year is not already approved and the financial year is not locked, and it says what cannot go back as it was
- Every entry goes into the financial year of its date; for an invoice you choose between the current year and the ended one; an approved or locked year takes no more entries, and a correction goes into the current year
- The thousandths apply by year: if you change them while an ended year is still to be approved, you choose from when they apply and see each person's figure before and after
- Heating that straddles two financial years is balanced only once, in the year in which the season ends; an extraordinary work can stay «In corso» (in progress) for several years, until «Chiudi i lavori» (close the works)
- «Riprendi dalle spese» (start from the expenses): the budget proposed from the previous year's expenses, with one increase for all the items and the figure of each item to change
- The advance of those who pay with no instalment due, or early for the following year: when instalments are issued the program proposes to deduct it, and it can be refunded

### Credit Recovery

- «Rate scadute» (overdue instalments): one row per person, with the overdue amount by band (1–30, 31–90, over 90 days), the oldest delay, the last letter and the repayment agreement
- Reminder, follow-up, formal demand and notice of default from a template that can be changed at each sending; by email, by certified email or printed, according to the type, and before sending you see who receives what
- The six months to act (art. 1129, paragraph 9, c.c.): for each overdue instalment the two dates, and the dashboard lists the nearest ones; the program never sends a letter by itself
- Repayment agreements with a calendar of instalments, which the payments fill starting from the oldest instalment
- Late-payment interest calculated for the people you choose, at the legal rate or at the rate of the condominium's rule, with no interest on interest and expenses (for the debt inherited by heirs an option includes them); it becomes a charge only when you record it
- After a succession the inherited debt passes to the heirs, in the reminders and letters

### Communications, Receipts and Mail

- Attachments (JPG, PNG, WebP and PDF) to fault reports and communications, with access and approval of new files
- Comments on communications, in the panel and in the portal, with moderation for each communication and fault report
- Communications scheduled for a day and an hour, which go out if the server's scheduled processes are running, and «Chiedi la presa visione» (ask for confirmation of reading) (neither has legal value)
- The firm's mail or the certified-email mailbox for the program's emails; emails for receipts, letters, portal notices and invitations left in the queue for more than 3 days no longer go out by themselves: you choose which to send from the task at the top of the «Da fare» (to do) page
- Payment receipt with the stamp status and a note, the original and then the copies, printed or sent, also in bulk from the «Ricevute» (receipts) page
- «Altro incasso» (other receipt) for money coming in from someone who is not an owner (the rent for an antenna, the account's interest)

### Accounting and Structure Module

- Management of buildings, stairways and properties
- Condominium bank accounts
- Unlimited millesimal tables with multi-table allocation and configurable coefficients
- Thousandths pasted from a spreadsheet, tables duplicated or created for some units only, and «Riporta a 1000» (bring back to 1000)
- Financial years with four states: current, ended, approved and locked
- Ordinary and extraordinary managements
- Chart of accounts creation, keeping the approved budget separate from unforeseen expenses
- Instalment plan generation, also with advanced recurrences, and a snapshot in time
- Extraordinary instalment plans authorised by an assembly resolution or by an urgent intervention (Art. 1135 c.c.)
- Multi-line purchase invoices with direct charge to a single unit (Art. 63 c.c.)
- Management of unforeseen liabilities and off-budget expenses (Art. 1130-bis c.c.)
- Management of prior-year debts and invoices from earlier financial years with a limitation-period alert (Art. 2948 c.c.)
- Expenses over budget: ordinary, approved with the annual report, or urgent, with ratification by the assembly and three ways to cover them (year-end adjustment, supplementary instalment or reserve fund)
- Credit note and reversal engine with a cent-level balance validator (Write-Then-Reverse)
- Restricted reserve funds with an audit trail and a documented release by exception
- Receipt registration with automatic or manual allocation, also across several managements with a single payment
- «Rimetti in ordine» (put back in order): if you record a payment dated before others by the same person, and those would then fall on different instalments, you can choose to have them cancelled and recorded again on the right ones, with the same date and the same amount
- «Saldi iniziali» (opening balances) with the debts and credits of earlier years, which go into the instalment plan
- Silent instalment issuance with deferred publication
- Double-entry bookkeeping with the Penny-Perfect engine in whole cents
- Account statement of each contact with cascading sort
- Financial X-Ray: financial breakdown per owner with detail per property
- Audit dashboard with an accounting traffic light and detection of orphan items
- «Da fare» (to do): the firm's tasks, such as instalments to issue and invoices to pay, each with the button that leads to where it is dealt with
- Supplier invoice payment module with bulk transfers, reversals and immutable Ledger
- Treasury Guardian widget for 30-day predictive liquidity analysis
- Dynamic cascading engine (Tenant → Usufructuary → Owner)
- Smart management of documented shortfalls for vacant units
- Browsable general journal with search, period and status filters, and balance verification
- «Rendiconto» (annual report) with the balance sheet (formerly «Stato patrimoniale») and, in the «Controlli» (checks) tab, the plain-language diagnosis of imbalances with how to put them right
- Transfers between bank accounts and funds, with protocol number, preview and reversal
- Withholding tax and F24 tax form: threshold-based schedule, payment slip and double-entry closure
- Contributions already paid in by owners netted off the breakdown, distributed by thousandths
- Quick recording of petty expenses without opening a supplier account
- Actual spend shown alongside the budget on every item, with the transactions that make it up
- Configurable first-instalment due date on the payment plan
- Instalments that are equal, by percentage or in euros, with one rule for the debts and one for the credits of earlier years: in a separate instalment, in one of the instalments, in equal parts over all of them or, for credits, until used up
- Purchase invoices recorded from the SdI XML file or the signed .p7m envelope, many at once, with the supplier created from the file if missing
- Credit notes linked to the invoice they correct: from then on the invoice counts net of the credit note
- Receipts with «Versato da» (paid by), when another person in the condominium made the transfer, and credit refunds from the account statement
- Income items, such as the rent for an antenna, that reduce the expense to be allocated
- Accounting register «Registro di contabilità» (formerly «Prima nota», the cash book) with a running balance, and the ledger of every account with the balance brought forward and the counter-entry of each line
- Allocation detail recorded when the payment plan is generated, item by item and person by person

### Document Suite and PDF Reports

- 100% native PDF rendering engine with no external dependencies
- Document customization with administrator signature upload and legal footnotes
- **Budget / Chart of Accounts Slip:** complete printout of chapters, sub-accounts, and budgeted amounts
- **Expense Allocation:** document illustrating the allocation of the chart of accounts across millesimal tables
- **Budget Allocation by Table (Installments):** detailed document (landscape A4) crossing properties, subjects (owners, tenants, etc.) and millesimal tables
- **Installment Schedules:** dynamic aggregation by Resident or Property, for the whole plan or «Solo quanto resta» (only what is left)
- **Supplier Payment Slips:** payment summaries with details for bank transfers
- **Allocation by Expense Chapter:** the reading by budget item, alongside the allocation by table
- **Owner's Account Statement:** balances and the full sequence of the year's transactions
- **F24 tax form and home-banking summary:** with the list of the payments each slip settles
- **Ancillary Charges Statement:** for each tenant, the items charged to them split by the days of the lease, and who reimburses whom
- **Accounting Register, General Journal and General Ledger:** the accounting registers, with the ledger of every account
- **Notice and Minutes of the Assembly:** the letters to print and the minutes composed from the template, to sign and record
- **Annual Report File:** in a single PDF the parts you choose
- **Balancing Adjustment Sheet:** the proposal for each person, to print or send by email
- **Year-Closing Reports:** the summary with the closing and opening statement, the carry-over report with one page per owner, and the unpaid instalments
- **Credit Recovery Letters:** reminder, follow-up, formal demand and notice of default
- **Payment Receipt:** the original and the copies, with the stamp status
- **Firm Header:** when you write the firm's name in «Impostazioni Stampe PDF» (PDF print settings), at the top of every report (except the F24 form) there are the firm with logo and details and, on the right, the condominium or the addressee; a «carta» (letterhead style) decides how the header looks, also with the firm's own letterhead

---

## Minimum Requirements

To install KondoManager, your server environment must meet the following requirements:

- **PHP** >= 8.4.1 — *from version 1.10.0; earlier versions ran on PHP 8.2*
- **Database:** MySQL 5.7+ or MariaDB 10.3+
- **PHP Extensions:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `iconv`, `intl`, `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `simplexml`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `zip` - `gd` is what generates the PDFs: without it the program installs but produces no reports
- **For manual installation:** Node.js & NPM, Composer

---

## Official Documentation

The complete KondoManager documentation is available at:

**[www.kondomanager.com/docs](https://kondomanager.com/docs)**

Some guides to get started (in Italian):

- **Installation:** [the four ways](https://kondomanager.com/docs/installation.html), [guided installation](https://kondomanager.com/docs/installation-wizard.html), [manual installation](https://kondomanager.com/docs/installation-manual.html), [Docker for development](https://kondomanager.com/docs/installation-docker.html), [proxy and HTTPS](https://kondomanager.com/docs/configurazione-proxy-https.html), [SMTP email](https://kondomanager.com/docs/configurazione-email-smtp.html), [backup and restore](https://kondomanager.com/docs/backup.html)
- **First steps:** [financial years and managements](https://kondomanager.com/docs/esercizi-e-gestioni-condominio.html), [closing the year after the assembly](https://kondomanager.com/docs/chiudere-esercizio-condominio.html), [importing data from another program](https://kondomanager.com/docs/importare-dati-altro-gestionale.html), [millesimal tables](https://kondomanager.com/docs/tabelle-millesimali-condominio.html), [chart of accounts](https://kondomanager.com/docs/piano-dei-conti-condominio.html), [roles and permissions](https://kondomanager.com/docs/roles.html)
- **Instalments and receipts:** [creating a payment plan](https://kondomanager.com/docs/creare-piano-rate-condominio.html), [instalment due dates](https://kondomanager.com/docs/quando-scadono-rate-condominio.html), [recording a receipt](https://kondomanager.com/docs/registrare-incasso-rate-condominio.html), [ownership transfer: sale and change of tenant](https://kondomanager.com/docs/subentro-condominio-vendita-cambio-inquilino.html)
- **Invoices and withholding tax:** [recording a purchase invoice](https://kondomanager.com/docs/registrare-fattura-passiva-condominio.html), [importing an invoice from the XML file](https://kondomanager.com/docs/importare-fattura-xml-condominio.html), [paying the supplier](https://kondomanager.com/docs/pagare-fornitore-condominio.html), [withholding tax](https://kondomanager.com/docs/ritenuta-acconto-condominio.html), [paying withholding tax with the F24](https://kondomanager.com/docs/versare-ritenute-f24-condominio.html)
- **Registers:** [accounting register (the cash book)](https://kondomanager.com/docs/prima-nota-condominio.html), [general journal](https://kondomanager.com/docs/libro-giornale-condominio.html), [ledger of an account](https://kondomanager.com/docs/mastrino-conto-condominio.html), [balance sheet](https://kondomanager.com/docs/stato-patrimoniale-non-quadra.html), [all the reports](https://kondomanager.com/docs/stampe-condominio.html)
- **Assemblies and annual report:** [preparing and calling the assembly](https://kondomanager.com/docs/preparare-convocare-assemblea-condominio.html), [the room: attendance, proxies and vote](https://kondomanager.com/docs/sala-voto-assemblea-condominio.html), [the minutes and the resolutions](https://kondomanager.com/docs/verbale-delibere-assemblea-condominio.html), [the annual report for the assembly](https://kondomanager.com/docs/rendiconto-condominiale-assemblea.html), [the change log](https://kondomanager.com/docs/registro-modifiche-condominio.html)
- **Portal and «Da fare»:** [the owners' portal](https://kondomanager.com/docs/portale-condomini.html), [«Da fare», the tasks one by one](https://kondomanager.com/docs/action-inbox-condominio.html)
- **Credit recovery and communications:** [credit recovery and late-payment interest](https://kondomanager.com/docs/recupero-crediti-interessi-mora-condominio.html), [late-payment interest with a repayment agreement](https://kondomanager.com/docs/interessi-di-mora-accordo-di-rientro-condominio.html), [deceased owner: interest and expenses to the heirs](https://kondomanager.com/docs/condomino-deceduto-interessi-spese-eredi-condominio.html), [communications to owners](https://kondomanager.com/docs/comunicazioni-condominio.html), [the payment receipt](https://kondomanager.com/docs/ricevuta-pagamento-rate-condominio.html)

---

## Guided Installation (Recommended for less experienced users)

For less experienced users or for quick installations on shared hosting (cPanel, Plesk, etc.), we have created an automated wizard.

### 1. New Guided Installation

1. Download the [installation file](https://kondomanager.com/docs/installation-wizard.html#download) from the official Kondomanager website
2. Extract and upload the `index.php` file to the **root** of your server (via FTP or File Manager on cPanel).
3. Open your browser at: `https://yoursite.com/index.php`.
4. Follow the on-screen guided procedure.

For more details, visit the [official installation guide](https://kondomanager.com/docs/installation.html) or our [YouTube channel](https://www.youtube.com/@Kondomanager)

### 2. Automatic Update from Administrator Panel

The automatic update system brings the installation to the new version from the administration panel, in two steps: «Scarica e installa» (download and install) puts the new files in place, then, on the confirmation page, «Aggiorna il database» (update the database) brings the database to the new version, with the safety copy of the database offered before the migrations, when starting from 1.10.0 or a later version.

**Warning:** If you don't configure `CronJob` processes, automatic updates will not work.

**If you start from 1.11.0:** the «Scarica e installa» (download and install) step is still driven by 1.11.0, and closing the page can stop it halfway: stay on the page until the end, and if it stops, update with the installer file. From 1.12.0 onwards «Scarica e installa» no longer stops if you close the page.

**If you start from 1.12.0 or an earlier version:** after the update the portal shows neither the amounts of the instalments nor the assemblies until you turn them on: «I condòmini vedono la loro posizione» (owners see their balance) in the «Impostazioni» (settings) of each condominium, and «Mostra l'assemblea ai convocati» (show the assembly to those called) in the «Convocazione» (notice) step of each assembly. With the portal turned on, those who have never chosen their notices start receiving four emails: the notice to confirm, the firm's reply to a report they follow, the proxy received and the bank transfer recorded or rejected.

### CronJob Configuration

**Option A — From the control panel (recommended for shared hosting)**

Starting from v1.9.0 you can configure the scheduled processes directly from the KondoManager administration panel, without accessing the server. The system works with external services such as [cron-job.org](https://cron-job.org), useful on shared hosting without a native cron. You will find the configuration in **«Impostazioni» (Settings) → «Automazione cloud» (cloud automation)**.

**Option B — From the hosting panel (cPanel / Plesk)**

Access your hosting panel in the "Cron Jobs" or "Task Scheduler" section and set execution every minute (`* * * * *`).

**Example for ServBay local environment** (from KondoManager 1.10.0 the baseline is PHP 8.4,
not supported by MAMP's free tier — if you're migrating from MAMP, follow the
[MAMP to ServBay migration guide](https://kondomanager.com/docs/migrazione-mamp-a-servbay.html)):

*macOS — crontab (`crontab -e`):*
```bash
/Applications/ServBay/script/alias/php yourfolder/artisan schedule:run >> /dev/null 2>&1
```

*Windows — Task Scheduler (Windows has no crontab):* open Command Prompt, check the actual
PHP path with `where php`, then register the task to run every minute:
```bash
schtasks /create /tn "KondoManager Scheduler" /tr "php C:\yourfolder\artisan schedule:run" /sc minute /mo 1
```

**Example for Shared Server (cPanel/Linux):**
```bash
/usr/local/bin/php /home/yoursite/public_html/artisan schedule:run >> /dev/null 2>&1
```

Make sure to use the absolute path to the PHP 8.4+ executable, for example `/usr/local/bin/ea-php84`. Check in MultiPHP Manager the PHP version actually assigned to the domain.

---

### Email Configuration (SMTP / Sendmail)

Starting from v1.9.0 the email credentials are configured directly from the administration panel, without editing the `.env` file.

You will find the configuration in **«Impostazioni» (Settings) → «Configurazione email» (email configuration)**.

| Field | Description |
| :--- | :--- |
| **Driver** | `SMTP` for external providers (Gmail, Mailgun, etc.) or `Sendmail` for the hosting's local PHP mailer |
| **Host** | Address of the SMTP server (e.g. `smtp.gmail.com`) |
| **Port** | Typically `587` (TLS) or `465` (SSL) |
| **User** | Email address or username of the provider |
| **Password** | Password or App Password of the provider |
| **Encryption** | `tls` or `ssl` |
| **Sender** | Name and address that will appear as the sender of the emails to the owners |

The configuration saved from the panel takes **precedence** over the `.env` file and can be changed at any time without restarting the server.

**Note on the sending method:** the application recommends `SMTP` with an external server (Gmail, Brevo, etc.); `Sendmail` is only for a VPS or dedicated server with Postfix and the SPF and DKIM records configured.

---

### 3. Manual update (with the installer file)

The steps below do not depend on the version you are coming from: they are the same for any manual update from 1.8.0 onwards.

1. Make sure you have a backup of the `database` and files in the `storage` folder
2. Download the [update file](https://kondomanager.com/docs/aggiornare-kondomanager.html#mano) from the official Kondomanager website
3. Extract and upload the `index.php` file to the root of your server
4. Open your browser at: `https://yoursite.com/index.php`.
5. The system will automatically detect the previously installed version.
6. Click on **"Update now"** and follow the guided steps.
7. At the end the confirmation page opens (sign in as administrator if asked): press **"Aggiorna il database"** (update the database).

**What the system does automatically:**

- Automatic backup of the `.env` file.
- Download and installation of new core files.
- Restoration of data and configurations.
- Cache cleanup and optimization.

**Important:** Do not close the browser page during the update process. When it finishes, the `index.php` file you uploaded deletes itself, for security; if it cannot, it is left as a file that answers “410 Gone” and you can delete it by hand. If the update stops with an error, the `index.php` file may stay on the server: delete it by hand.

**If you have ever run `php artisan optimize` on your server**, run this as well after the update:

```bash
php artisan optimize:clear
```

The updater clears the configuration cache but not the route cache: without this step the application keeps serving the previous version's route table, and new menu entries answer "page not found". If you have never run `optimize`, there is nothing to do.


---

## Manual Installation (For developers and advanced users)

If you want to contribute to the code or have full SSH access to the server.

### First installation on a server

`.env.example` already carries the values for a server: `APP_ENV=production` and `APP_DEBUG=false`. Do not turn debug on for an installation that others can reach: error pages would show the code, the queries and the request bodies.

1. **Clone the repository**
```bash
git clone https://github.com/vince844/kondomanager-free.git
cd kondomanager-free
```

2. **Install the dependencies and build the interface**
```bash
composer install --no-dev --optimize-autoloader
npm install
npm run build
```

3. **Configure the environment**
```bash
cp .env.example .env
php artisan key:generate --force
```

Edit the `.env` file with the address of the installation (`APP_URL`) and your database parameters (`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).

4. **Install, with your administrator**
```bash
php artisan kondomanager:installa --admin-nome="Mario Rossi" --admin-email=mario@example.com --admin-password="a-password-of-at-least-10-characters"
```

The command creates the tables, the roles, the administrator with the data you pass, the initial data and the settings; on an installation already done it does nothing. The administrator data can also be passed with the `INSTALL_ADMIN_NAME`, `INSTALL_ADMIN_EMAIL` and `INSTALL_ADMIN_PASSWORD` variables (see `.env.example`), so the password does not stay in the shell history.

5. **Publish and start the background processes**

The web server must serve the `public/` folder. Set up the CronJob (see [CronJob Configuration](#cronjob-configuration)) and the queue worker (see step 3 of the manual update below).

### First installation for local development

1. **Clone the repository and install the dependencies**
```bash
git clone https://github.com/vince844/kondomanager-free.git
cd kondomanager-free
composer install
npm install
```

2. **Configure the development environment**
```bash
cp .env.example .env
php artisan key:generate
```

In the `.env` file set `APP_ENV=local` and `APP_DEBUG=true`, and your database parameters (`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).

3. **Database Setup**
```bash
php artisan migrate
php artisan db:seed
```

4. **Start**
```bash
npm run dev
php artisan serve
```

Visit http://localhost:8000.

**Development credentials:** `admin@km.com` / `password`, only with `APP_ENV=local`. In any other environment `db:seed` creates the administrator with a random password and prints it only once. For development with Docker see [docs/docker_local_dev.en.md](docs/docker_local_dev.en.md): after a `git pull`, `docker compose up -d --build` rebuilds the image, and at every start the container runs the migrations and aligns roles and permissions, the list of municipalities, the ATECO classification and the recorded version.

---

### Manual Update (via SSH/Terminal)

If you prefer to update manually, strictly follow these steps to ensure compatibility with the versioning system:

> ⚠️ **If you are moving from 1.9.x to 1.10.0, `composer install` is not optional.** Version 1.10 moves Livewire from 3 to 4: while the dependencies are still the old ones, every `php artisan` command stops with `Attribute [livewire] does not exist`. The database is not touched — the error comes before the migrations — and the way out is to finish updating the dependencies. That is why the commands below are **a single chain**.

> ⚠️ **If you are moving from 1.10.0 to 1.11.0**, the chain uses `php artisan kondomanager:aggiorna` instead of `php artisan migrate --force`: with the migrations alone, the new «Importa dati» (import data) permission and the codes of the ATECO classification would be left behind. After the update check in the `.env` that `APP_URL` is the address you open the application with, with `https://` if the application runs on https: the links in the password reset and email verification e-mails use it. If the application sits behind a proxy, the recommended value for `TRUSTED_PROXIES` is `PRIVATE_SUBNETS`, which however does not cover a proxy with a public address: for that one you write the list of its addresses; `.env.example` advises against `*`.

> ⚠️ **If you are moving from 1.11.0 to 1.12.0**, the update touches the database: the chain below applies 117 new migrations on its own (95 for the database and 22 for the settings) and rewrites some data, but no recorded amount changes. Back up the database first (step 1 below), and after the update reload the pages you already had open. With Docker the new image uses PHP 8.4.28: it has to be updated.

> ⚠️ **If you are moving from 1.12.0 to 1.13.0**, the update touches the database: the chain below applies 28 new migrations on its own (26 for the database and 2 for the settings) and rewrites some data, including the state of the financial years, but no recorded amount changes. Back up the database first (step 1 below), and after the update reload the pages you already had open. With Docker the new image uses PHP 8.4.29: it has to be updated.


1. **Database Backup (Recommended)**
```bash
mysqldump -u username -p database_name > backup_$(date +%Y%m%d).sql
```

2. **The update, in a single command**

The steps are joined by `&&`: if composer or npm fail — it happens, through an interrupted download or not enough memory on the server — the chain stops there and **the migrations never run**. The `config:clear` before `kondomanager:aggiorna` is required because the settings migrations read the configuration. `kondomanager:aggiorna` runs the migrations and aligns roles and permissions, the list of municipalities, the ATECO classification and the recorded version, like the update from the panel.

```bash
git pull origin main \
 && composer install --no-dev --optimize-autoloader \
 && npm install \
 && npm run build \
 && php artisan config:clear \
 && php artisan kondomanager:aggiorna \
 && php artisan optimize:clear \
 && php artisan storage:link \
 && php artisan queue:restart \
 && echo "OK - update complete"
```

If `OK - update complete` does not appear, the update is not finished: read the last message, fix the problem and run the same chain again — it is safe to repeat. `queue:restart` makes the queue worker kept alive by Supervisor (step 3) start again with the new code; without a worker it does nothing. Roles and permissions, the list of municipalities and the ATECO classification, if they fail, write it to the log (`storage/logs`) without stopping the chain: if after the update a permission or an ATECO code is missing, look there and run `php artisan kondomanager:aggiorna` again.

3. **Configuration and Starting Queues** 

The system uses the database driver by default (you can also use Redis if you prefer) to manage background processes. It is necessary to start the worker to process queued tasks.
```bash
php artisan queue:work
```
**Note:** In production environment, it is recommended to configure Supervisor to keep the process running.

### Verify Installed Version

You can verify the current version and the functioning of configurations via Tinker:
```bash
php artisan tinker
>>> config('app.version')
```

---

## Useful Documents

- [Laravel Documentation](https://laravel.com/docs)
- [Vue.js Documentation](https://vuejs.org/guide/introduction.html)
- [Tailwind CSS Documentation](https://tailwindcss.com/docs)
- [Inertia.js Documentation](https://inertiajs.com/)
- [Spatie Laravel Settings](https://spatie.be/docs/laravel-settings)

---

## Community and Support

Do you have questions about the installation, want to share your experience or look for help from other users? Join the official KondoManager community:

**[Official KondoManager forum](https://kondomanager.short.gy/km-forum)**

The forum is the right place to:
- ask for technical support and configuration advice
- report problems and compare notes with other property managers
- propose new features and discuss the roadmap
- share configurations, integrations and best practices

---

## How to Contribute

Anyone who wants to contribute to growing the project is always welcome!

To contribute, it is recommended to follow the guidelines described in the [contributing guide](https://github.com/vince844/kondomanager-free/blob/main/CONTRIBUTING.md). On your first pull request you will be asked to sign the [Contributor License Agreement](https://cla-assistant.io/vince844/kondomanager-free): CLA assistant asks for it automatically, and you sign it only once. If you want to actively contribute with simple improvements or corrections, you can [search among the open issues](https://github.com/vince844/kondomanager-free/issues) or open a new topic on the [official KondoManager forum](https://kondomanager.short.gy/km-forum).

---

## Support the Project

Developing open source software requires a lot of commitment and dedication. I would be grateful if you decide to support the project.

[Support KondoManager on Patreon](https://www.patreon.com/KondoManager)

---

## Feedback & Support

- **Community:** Join the [official forum](https://kondomanager.short.gy/km-forum) to talk with other users and get support from the community.
- **Bugs and requests:** Use the ["Issues" or "Discussions"](https://github.com/vince844/kondomanager-free/issues) section of this repository.
- **Security vulnerabilities:** Do not open a public issue; report them privately as explained in [SECURITY.md](https://github.com/vince844/kondomanager-free/blob/main/SECURITY.md).
- **Dedicated support:** For customization requests or professional support, use the [contact form](https://kondomanager.com/gestionale-condominio-contatti.html) on the official website.

---

## License

This project is released under [AGPL-3.0](https://github.com/vince844/kondomanager-free?tab=AGPL-3.0-1-ov-file#readme) license.

---

## Credits

### Lead Developer:
- [Vincenzo Vecchio](https://github.com/vince844) - Project founder and main developer

### Contributors:

[![KondoManager contributors](https://contrib.rocks/image?repo=vince844/kondomanager-free)](https://github.com/vince844/kondomanager-free/graphs/contributors)

### Stargazers:
Thanks to everyone who starred the project!

[![KondoManager stargazers](https://kondomanager.com/assets/img/stargazers.svg)](https://github.com/vince844/kondomanager-free/stargazers)

### Patreon Supporters:
- **[Mittelcom](https://www.amministrazionitedaldimorea.it/)** — thank you for your support and for believing in the project!
