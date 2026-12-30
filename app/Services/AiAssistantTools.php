<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Account;
use App\Models\AccountingLedger;
use App\Models\Category;
use App\Models\CommercialDoc;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\HouseholdAccess;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\ShoppingList;
use App\Models\Transaction;
use App\Models\Warehouse;
use App\Models\BoardPost;
use App\Models\Household;
use App\Models\WorkReport;
use App\Models\WorkShift;

/**
 * Tool OpenAI-compatible usati dall’assistente: crea eventi e legge/cerca nei moduli BizPlan.
 */
final class AiAssistantTools
{
    /** @return list<array<string, mixed>> */
    public static function definitions(?array $user): array
    {
        $tools = [];
        $uid = (int) ($user['id'] ?? 0);
        if (module_enabled($user, 'events')) {
            if ($uid > 0 && HouseholdAccess::can($uid, 'events', HouseholdAccess::ACTION_EDIT)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'create_event',
                    'description' => 'Propone la creazione di un appuntamento nel calendario. Verrà chiesta conferma all’utente prima del salvataggio.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => [
                                'type' => 'string',
                                'description' => 'Titolo dell’appuntamento (max 500 caratteri).',
                            ],
                            'start_at' => [
                                'type' => 'string',
                                'description' => 'Data/ora inizio in formato YYYY-MM-DD HH:MM oppure YYYY-MM-DDTHH:MM. Se tutto il giorno, basta YYYY-MM-DD.',
                            ],
                            'end_at' => [
                                'type' => 'string',
                                'description' => 'Data/ora fine opzionale (stesso formato di start_at).',
                            ],
                            'all_day' => [
                                'type' => 'boolean',
                                'description' => 'True se è un impegno per tutto il giorno.',
                            ],
                            'location' => [
                                'type' => 'string',
                                'description' => 'Luogo opzionale.',
                            ],
                            'description' => [
                                'type' => 'string',
                                'description' => 'Note o descrizione opzionale.',
                            ],
                            'shared_with_family' => [
                                'type' => 'boolean',
                                'description' => 'True per condividere l’appuntamento con l’azienda.',
                            ],
                            'cost_center' => [
                                'type' => 'string',
                                'description' => 'Centro di costo opzionale (max 120 caratteri).',
                            ],
                        ],
                        'required' => ['title', 'start_at'],
                    ],
                ],
            ];
            }
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_events',
                    'description' => 'Cerca o elenca appuntamenti nel calendario. Usalo per trovare eventi per testo o periodo.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Testo da cercare in titolo, luogo o descrizione.',
                            ],
                            'date_from' => [
                                'type' => 'string',
                                'description' => 'Inizio periodo YYYY-MM-DD (default oggi −30 giorni).',
                            ],
                            'date_to' => [
                                'type' => 'string',
                                'description' => 'Fine periodo YYYY-MM-DD (default oggi +60 giorni).',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Max risultati (default 15, max 40).',
                            ],
                        ],
                    ],
                ],
            ];
        }
        if (module_enabled($user, 'work_reports')) {
            if ($uid > 0 && HouseholdAccess::can($uid, 'work_reports', HouseholdAccess::ACTION_EDIT)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'create_work_report',
                    'description' => 'Propone la creazione di un rapportino. Verrà chiesta conferma all’utente prima del salvataggio.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'report_date' => [
                                'type' => 'string',
                                'description' => 'Data lavoro YYYY-MM-DD (default oggi).',
                            ],
                            'work_description' => [
                                'type' => 'string',
                                'description' => 'Descrizione del lavoro svolto (obbligatoria).',
                            ],
                            'client_name' => [
                                'type' => 'string',
                                'description' => 'Cliente / committente.',
                            ],
                            'job_number' => [
                                'type' => 'string',
                                'description' => 'Numero cantiere / commessa.',
                            ],
                            'site_description' => [
                                'type' => 'string',
                                'description' => 'Luogo / cantiere.',
                            ],
                            'supervisor_name' => [
                                'type' => 'string',
                                'description' => 'Responsabile / capo cantiere.',
                            ],
                            'weather' => [
                                'type' => 'string',
                                'description' => 'Meteo (es. Buono, Pioggia).',
                            ],
                            'duration_hours' => [
                                'type' => 'number',
                                'description' => 'Ore lavorate (es. 8 o 7.5). Default 8.',
                            ],
                            'notes' => [
                                'type' => 'string',
                                'description' => 'Note aggiuntive.',
                            ],
                            'shared_with_family' => [
                                'type' => 'boolean',
                                'description' => 'True per condividere con l’azienda.',
                            ],
                        ],
                        'required' => ['work_description'],
                    ],
                ],
            ];
            }
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_work_reports',
                    'description' => 'Cerca o elenca rapportini per testo, cliente, cantiere o periodo.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Testo da cercare (lavoro, cliente, cantiere, numero).',
                            ],
                            'date_from' => [
                                'type' => 'string',
                                'description' => 'Dal YYYY-MM-DD.',
                            ],
                            'date_to' => [
                                'type' => 'string',
                                'description' => 'Al YYYY-MM-DD.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Max risultati (default 15, max 40).',
                            ],
                        ],
                    ],
                ],
            ];
        }
        if (module_enabled($user, 'deadlines')) {
            if ($uid > 0 && HouseholdAccess::can($uid, 'deadlines', HouseholdAccess::ACTION_EDIT)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'create_deadline',
                    'description' => 'Propone la creazione di una scadenza. Verrà chiesta conferma all’utente prima del salvataggio.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => [
                                'type' => 'string',
                                'description' => 'Titolo della scadenza (max 120).',
                            ],
                            'due_on' => [
                                'type' => 'string',
                                'description' => 'Data scadenza YYYY-MM-DD.',
                            ],
                            'amount' => [
                                'type' => 'string',
                                'description' => 'Importo opzionale, es. 120 oppure 1.234,56.',
                            ],
                            'recipient' => [
                                'type' => 'string',
                                'description' => 'Destinatario opzionale (es. Enel, condominio).',
                            ],
                            'description' => [
                                'type' => 'string',
                                'description' => 'Note opzionali.',
                            ],
                            'shared_with_family' => [
                                'type' => 'boolean',
                                'description' => 'True per condividere con l’azienda.',
                            ],
                        ],
                        'required' => ['title', 'due_on'],
                    ],
                ],
            ];
            }
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_deadlines',
                    'description' => 'Legge le scadenze reali dell’utente (e quelle aziendali visibili). Usalo quando chiede elenco, prossime scadenze, importi o promemoria.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'date_from' => [
                                'type' => 'string',
                                'description' => 'Filtro data inizio YYYY-MM-DD (opzionale).',
                            ],
                            'date_to' => [
                                'type' => 'string',
                                'description' => 'Filtro data fine YYYY-MM-DD (opzionale).',
                            ],
                            'status' => [
                                'type' => 'string',
                                'enum' => ['open', 'completed', 'inactive', ''],
                                'description' => 'Stato: open (attive non completate), completed, inactive, oppure vuoto per tutte.',
                            ],
                            'title' => [
                                'type' => 'string',
                                'description' => 'Filtro testo sul titolo (opzionale).',
                            ],
                            'cost_center' => [
                                'type' => 'string',
                                'description' => 'Filtro esatto sul centro di costo (opzionale).',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Numero massimo di scadenze da restituire (default 15, max 40).',
                            ],
                        ],
                    ],
                ],
            ];
        }

        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'list_contacts',
                'description' => 'Cerca o elenca contatti in rubrica (propri e condivisi visibili).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Testo su nome, azienda, telefono o email.',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati (default 15, max 40).',
                        ],
                    ],
                ],
            ],
        ];

        if ($uid > 0 && HouseholdAccess::can($uid, 'contacts', HouseholdAccess::ACTION_EDIT)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'create_contact',
                    'description' => 'Propone la creazione di un contatto in rubrica. Verrà chiesta conferma all’utente prima del salvataggio.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'display_as' => [
                                'type' => 'string',
                                'description' => 'Come memorizzare il contatto (se omesso usa nome/cognome/azienda).',
                            ],
                            'first_name' => ['type' => 'string', 'description' => 'Nome.'],
                            'last_name' => ['type' => 'string', 'description' => 'Cognome.'],
                            'company' => ['type' => 'string', 'description' => 'Ragione sociale / azienda.'],
                            'phone' => ['type' => 'string', 'description' => 'Telefono.'],
                            'email' => ['type' => 'string', 'description' => 'Email.'],
                            'address' => ['type' => 'string', 'description' => 'Indirizzo.'],
                            'notes' => ['type' => 'string', 'description' => 'Note.'],
                            'shared_with_family' => [
                                'type' => 'boolean',
                                'description' => 'True per condividere con l’azienda.',
                            ],
                        ],
                    ],
                ],
            ];
        }

        if (module_enabled($user, 'transactions')) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_transactions',
                    'description' => 'Cerca o elenca movimenti di prima nota (entrate/uscite). Usalo per trovare spese, incassi o movimenti per testo/periodo.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Testo nella descrizione (opzionale).',
                            ],
                            'type' => [
                                'type' => 'string',
                                'enum' => ['', 'income', 'expense', 'transfer', 'savings', 'withdrawal'],
                                'description' => 'Filtro tipo movimento.',
                            ],
                            'date_from' => ['type' => 'string', 'description' => 'Dal YYYY-MM-DD.'],
                            'date_to' => ['type' => 'string', 'description' => 'Al YYYY-MM-DD.'],
                            'limit' => ['type' => 'integer', 'description' => 'Max risultati (default 15, max 40).'],
                        ],
                    ],
                ],
            ];
            if ($uid > 0 && HouseholdAccess::can($uid, 'transactions', HouseholdAccess::ACTION_EDIT)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'create_transaction',
                    'description' => 'Propone un movimento in prima nota (entrata o uscita). Verrà chiesta conferma all’utente prima del salvataggio.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => [
                                'type' => 'string',
                                'enum' => ['income', 'expense'],
                                'description' => 'income = entrata, expense = uscita.',
                            ],
                            'amount' => [
                                'type' => 'string',
                                'description' => 'Importo, es. 50 oppure 1.234,56.',
                            ],
                            'description' => [
                                'type' => 'string',
                                'description' => 'Descrizione del movimento.',
                            ],
                            'occurred_on' => [
                                'type' => 'string',
                                'description' => 'Data YYYY-MM-DD (default oggi).',
                            ],
                            'account_name' => [
                                'type' => 'string',
                                'description' => 'Nome conto (se omesso usa il primo conto attivo).',
                            ],
                            'category_name' => [
                                'type' => 'string',
                                'description' => 'Nome categoria opzionale.',
                            ],
                            'payment_method' => [
                                'type' => 'string',
                                'description' => 'Metodo pagamento opzionale (es. Contanti, Bonifico).',
                            ],
                            'hide_from_family' => [
                                'type' => 'boolean',
                                'description' => 'True per nascondere agli altri componenti.',
                            ],
                        ],
                        'required' => ['type', 'amount', 'description'],
                    ],
                ],
            ];
            }
        }

        if (module_enabled($user, 'ledgers')) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_ledgers',
                    'description' => 'Cerca o elenca schede contabili (soggetto, descrizione, note, centro di costo, importi). Usalo per trovare una scheda o un importo.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Testo o importo da cercare (soggetto, descrizione, note, pagamento, centro di costo, importi).',
                            ],
                            'subject' => [
                                'type' => 'string',
                                'description' => 'Soggetto esatto, se noto.',
                            ],
                            'cost_center' => [
                                'type' => 'string',
                                'description' => 'Centro di costo esatto, se noto.',
                            ],
                            'date_from' => ['type' => 'string', 'description' => 'Dal YYYY-MM-DD (data fattura).'],
                            'date_to' => ['type' => 'string', 'description' => 'Al YYYY-MM-DD (data fattura).'],
                            'status' => [
                                'type' => 'string',
                                'enum' => ['', 'open', 'completed'],
                                'description' => 'Stato: open (da completare), completed, oppure vuoto per tutte.',
                            ],
                            'limit' => ['type' => 'integer', 'description' => 'Max risultati (default 15, max 40).'],
                        ],
                    ],
                ],
            ];
            if ($uid > 0 && HouseholdAccess::can($uid, 'ledgers', HouseholdAccess::ACTION_EDIT)) {
                $tools[] = [
                    'type' => 'function',
                    'function' => [
                        'name' => 'create_ledger',
                        'description' => 'Propone la creazione di una scheda contabile. Verrà chiesta conferma all’utente prima del salvataggio. Non modifica e non cancella schede esistenti. La descrizione è facoltativa. Cassa, IVA, totale, ritenuta e netto si calcolano come nel form, salvo importi manuali.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'subject' => ['type' => 'string', 'description' => 'Soggetto / cliente o fornitore (obbligatorio).'],
                                'invoice_on' => ['type' => 'string', 'description' => 'Data fattura YYYY-MM-DD (obbligatoria).'],
                                'description' => ['type' => 'string', 'description' => 'Descrizione facoltativa.'],
                                'taxable_amount' => ['type' => 'string', 'description' => 'Imponibile, es. 1000 oppure 1.000,00. Accetta il segno meno.'],
                                'pension_fund_percent' => ['type' => 'string', 'description' => 'Cassa in percentuale, 0-100. Se omessa vale 0.'],
                                'vat_percent' => ['type' => 'string', 'description' => 'IVA in percentuale, 0-100 (obbligatoria).'],
                                'withholding_percent' => ['type' => 'string', 'description' => 'Ritenuta d’acconto in percentuale, 0-100. Se omessa vale 0.'],
                                'debit_amount' => ['type' => 'string', 'description' => 'Dare (obbligatorio).'],
                                'credit_amount' => ['type' => 'string', 'description' => 'Avere (obbligatorio).'],
                                'payment_description' => ['type' => 'string', 'description' => 'Descrizione pagamento (obbligatoria).'],
                                'cost_center' => ['type' => 'string', 'description' => 'Centro di costo (obbligatorio).'],
                                'paid_on' => ['type' => 'string', 'description' => 'Data pagamento YYYY-MM-DD, facoltativa.'],
                                'collection_days' => ['type' => 'string', 'description' => 'Giorni di incasso, numero intero facoltativo.'],
                                'notes' => ['type' => 'string', 'description' => 'Note facoltative.'],
                                'hide_from_family' => ['type' => 'boolean', 'description' => 'True per nascondere la scheda agli altri componenti.'],
                                'pension_fund_amount' => ['type' => 'string', 'description' => 'Importo cassa manuale, solo se diverso dal calcolo.'],
                                'vat_amount' => ['type' => 'string', 'description' => 'Importo IVA manuale, solo se diverso dal calcolo.'],
                                'total_amount' => ['type' => 'string', 'description' => 'Totale fattura manuale, solo se diverso dal calcolo.'],
                                'withholding_amount' => ['type' => 'string', 'description' => 'Importo ritenuta manuale, solo se diverso dal calcolo.'],
                                'net_amount' => ['type' => 'string', 'description' => 'Netto manuale, solo se diverso dal calcolo.'],
                            ],
                            'required' => [
                                'subject', 'invoice_on', 'taxable_amount', 'vat_percent',
                                'debit_amount', 'credit_amount', 'payment_description', 'cost_center',
                            ],
                        ],
                    ],
                ];
            }
        }

        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'search_documents',
                'description' => 'Cerca in preventivi, ordini clienti, fatture o DDT. Usalo quando l’utente chiede documenti commerciali per cliente, numero o testo.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Testo da cercare (numero, cliente, note).',
                        ],
                        'kind' => [
                            'type' => 'string',
                            'enum' => ['quotes', 'orders', 'invoices', 'ddt', 'all'],
                            'description' => 'Tipo documento. Usa all se non è chiaro.',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati per tipo (default 8, max 20).',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
        ];

        if (module_enabled($user, 'warehouse')) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'search_warehouse',
                    'description' => 'Cerca prodotti nel magazzino per nome, SKU, marca o categoria.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Testo da cercare.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Max risultati (default 15, max 40).',
                            ],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ];
        }

        if (HouseholdAccess::can((int) ($user['id'] ?? 0), 'shifts', HouseholdAccess::ACTION_VIEW)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_shifts',
                    'description' => 'Legge i turni del personale (programmazione settimanale o mensile) in Azienda → Turni.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'week_start' => [
                                'type' => 'string',
                                'description' => 'Lunedì della settimana YYYY-MM-DD (opzionale; default settimana corrente).',
                            ],
                            'month' => [
                                'type' => 'string',
                                'description' => 'Mese YYYY-MM se vuoi l’elenco mensile invece della settimana.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Max risultati (default 40, max 80).',
                            ],
                        ],
                    ],
                ],
            ];
        }
        if (HouseholdAccess::can((int) ($user['id'] ?? 0), 'board', HouseholdAccess::ACTION_VIEW)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_board',
                    'description' => 'Legge i post-it della Bacheca (propri e condivisi con l’azienda).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Testo da cercare in titolo o corpo.',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Max risultati (default 20, max 40).',
                            ],
                        ],
                    ],
                ],
            ];
        }

        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'list_documents',
                'description' => 'Cerca o elenca documenti aziendali (titolo, fornitore, categoria, centro di costo, n° fattura).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Testo da cercare (opzionale; se vuoto elenca i più recenti).',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati (default 15, max 40).',
                        ],
                    ],
                ],
            ],
        ];
        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'list_files',
                'description' => 'Cerca o elenca file in Files (titolo, nome originale, descrizione).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Testo da cercare (opzionale; se vuoto elenca i più recenti).',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati (default 15, max 40).',
                        ],
                    ],
                ],
            ],
        ];
        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'list_people',
                'description' => 'Cerca o elenca componenti dell’azienda (anagrafica).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Testo su nome, email, telefono, città o ruolo.',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati (default 20, max 40).',
                        ],
                    ],
                ],
            ],
        ];
        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'list_roles',
                'description' => 'Cerca o elenca ruoli aziendali e relative descrizioni.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Testo su nome, codice o descrizione del ruolo.',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati (default 20, max 40).',
                        ],
                    ],
                ],
            ],
        ];
        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'list_shopping',
                'description' => 'Legge la lista della spesa aperta (propria e quelle condivise dai colleghi).',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Filtro testo sulla voce (opzionale).',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati (default 30, max 60).',
                        ],
                    ],
                ],
            ],
        ];
        if (module_enabled($user, 'transactions')) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'list_categories',
                    'description' => 'Elenca o cerca le categorie di prima nota dell’utente.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => [
                                'type' => 'string',
                                'description' => 'Filtro sul nome categoria.',
                            ],
                            'type' => [
                                'type' => 'string',
                                'enum' => ['', 'income', 'expense'],
                                'description' => 'Filtro tipo categoria (entrata/uscita).',
                            ],
                            'limit' => [
                                'type' => 'integer',
                                'description' => 'Max risultati (default 30, max 60).',
                            ],
                        ],
                    ],
                ],
            ];
        }

        if ($uid > 0 && \App\Services\CashForecast::canSeeFinances($uid, $user)) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'forecast_summary',
                    'description' => 'Legge la previsione di cassa già calcolata da BizPlan: saldo a 30/60/90 giorni, saldo minimo, incassi, accantonamento tasse e margini. Non inventare cifre: usa solo questi risultati. I calcoli sono deterministici e non modificano i dati.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'giorni' => [
                                'type' => 'integer',
                                'description' => 'Orizzonte 30, 60 o 90. Default 30.',
                            ],
                            'vista' => [
                                'type' => 'string',
                                'enum' => ['due', 'realistic'],
                                'description' => 'due = da scadenza, realistic = con ritardo medio di incasso.',
                            ],
                        ],
                    ],
                ],
            ];
        }

        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'search_app',
                'description' => 'Cerca trasversalmente nei moduli BizPlan (stesse entità di Everything: rubrica, preventivi, ordini, fatture, DDT, scadenze, calendario, documenti, files, prima nota, schede contabili, magazzino, rapportini, bacheca, componenti, ruoli, turni, lista spesa, categorie). Usalo se la sezione non è chiara.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => [
                            'type' => 'string',
                            'description' => 'Testo da cercare (obbligatorio).',
                        ],
                        'section' => [
                            'type' => 'string',
                            'enum' => [
                                'all', 'contacts', 'quotes', 'orders', 'invoices', 'ddt',
                                'deadlines', 'events', 'documents', 'files', 'transactions',
                                'ledgers', 'warehouse', 'work_reports', 'board', 'people', 'roles',
                                'shifts', 'shopping', 'categories',
                            ],
                            'description' => 'Sezione da cercare. Usa all se non è chiaro.',
                        ],
                        'limit' => [
                            'type' => 'integer',
                            'description' => 'Max risultati per sezione (default 8, max 20).',
                        ],
                    ],
                    'required' => ['query'],
                ],
            ],
        ];

        return $tools;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    public static function run(string $name, array $arguments, int $userId, ?array $user): array
    {
        return match ($name) {
            'create_event' => self::createEvent($arguments, $userId, $user),
            'create_deadline' => self::createDeadline($arguments, $userId, $user),
            'create_contact' => self::createContact($arguments, $userId, $user),
            'create_transaction' => self::createTransaction($arguments, $userId, $user),
            'create_work_report' => self::createWorkReport($arguments, $userId, $user),
            'create_ledger' => self::createLedger($arguments, $userId, $user),
            'list_deadlines' => self::listDeadlines($arguments, $userId, $user),
            'list_events' => self::listEvents($arguments, $userId, $user),
            'list_contacts' => self::listContacts($arguments, $userId, $user),
            'list_transactions' => self::listTransactions($arguments, $userId, $user),
            'list_ledgers' => self::listLedgers($arguments, $userId, $user),
            'list_work_reports' => self::listWorkReports($arguments, $userId, $user),
            'list_shifts' => self::listShifts($arguments, $userId, $user),
            'list_board' => self::listBoard($arguments, $userId, $user),
            'list_documents' => self::listAssets('document', $arguments, $userId, $user),
            'list_files' => self::listAssets('file', $arguments, $userId, $user),
            'list_people' => self::listPeople($arguments, $userId, $user),
            'list_roles' => self::listRoles($arguments, $userId, $user),
            'list_shopping' => self::listShopping($arguments, $userId, $user),
            'list_categories' => self::listCategories($arguments, $userId, $user),
            'search_documents' => self::searchDocuments($arguments, $userId, $user),
            'search_warehouse' => self::searchWarehouseTool($arguments, $userId, $user),
            'search_app' => self::searchApp($arguments, $userId, $user),
            'forecast_summary' => self::forecastSummary($arguments, $userId, $user),
            default => ['ok' => false, 'message' => 'Strumento sconosciuto: ' . $name],
        };
    }

    /** Tool che modificano dati e richiedono refresh pagina. */
    public static function mutatesData(string $name): bool
    {
        return in_array($name, [
            'create_event', 'create_deadline', 'create_contact',
            'create_transaction', 'create_work_report', 'create_ledger',
        ], true);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public static function summarizeAction(string $name, array $arguments): string
    {
        return match ($name) {
            'create_event' => 'Appuntamento «' . trim(mb_substr((string) ($arguments['title'] ?? ''), 0, 80)) . '»'
                . (trim((string) ($arguments['start_at'] ?? '')) !== '' ? ' il ' . trim((string) $arguments['start_at']) : ''),
            'create_deadline' => 'Scadenza «' . trim(mb_substr((string) ($arguments['title'] ?? ''), 0, 80)) . '»'
                . (trim((string) ($arguments['due_on'] ?? '')) !== '' ? ' entro il ' . trim((string) $arguments['due_on']) : ''),
            'create_contact' => 'Contatto «' . trim(mb_substr((string) (
                ($arguments['display_as'] ?? '') !== ''
                    ? $arguments['display_as']
                    : trim(((string) ($arguments['first_name'] ?? '')) . ' ' . ((string) ($arguments['last_name'] ?? '')) . ' ' . ((string) ($arguments['company'] ?? '')))
            ), 0, 80)) . '»',
            'create_transaction' => (((string) ($arguments['type'] ?? '') === 'income') ? 'Entrata' : 'Uscita')
                . ' di ' . trim((string) ($arguments['amount'] ?? ''))
                . (trim((string) ($arguments['description'] ?? '')) !== '' ? ' («' . trim(mb_substr((string) $arguments['description'], 0, 60)) . '»)' : ''),
            'create_work_report' => 'Rapportino'
                . (trim((string) ($arguments['client_name'] ?? '')) !== '' ? ' per «' . trim(mb_substr((string) $arguments['client_name'], 0, 60)) . '»' : '')
                . (trim((string) ($arguments['work_description'] ?? '')) !== '' ? ': ' . trim(mb_substr((string) $arguments['work_description'], 0, 80)) : ''),
            'create_ledger' => 'Scheda contabile «' . trim(mb_substr((string) ($arguments['subject'] ?? ''), 0, 80)) . '»'
                . (trim((string) ($arguments['invoice_on'] ?? '')) !== '' ? ' del ' . trim((string) $arguments['invoice_on']) : '')
                . (trim((string) ($arguments['taxable_amount'] ?? '')) !== '' ? ', imponibile ' . trim((string) $arguments['taxable_amount']) : ''),
            default => $name,
        };
    }

    /**
     * @return array{ok:bool,message:string}|null null se il permesso c’è
     */
    private static function denyUnlessCanEdit(int $userId, ?array $user, string $section, ?string $module = null): ?array
    {
        if ($module !== null && !module_enabled($user, $module)) {
            $labels = app_modules();
            $label = $labels[$module] ?? $module;

            return ['ok' => false, 'message' => 'Il modulo ' . $label . ' non è attivo sul tuo profilo.'];
        }
        if (!HouseholdAccess::can($userId, $section, HouseholdAccess::ACTION_EDIT)) {
            $label = HouseholdAccess::sections()[$section] ?? $section;

            return ['ok' => false, 'message' => 'Non hai il permesso di modificare ' . $label . '.'];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function createEvent(array $arguments, int $userId, ?array $user): array
    {
        if ($deny = self::denyUnlessCanEdit($userId, $user, 'events', 'events')) {
            return $deny;
        }
        $title = trim(mb_substr((string) ($arguments['title'] ?? ''), 0, \App\Models\Event::TITLE_MAX));
        if ($title === '') {
            return ['ok' => false, 'message' => 'Serve un titolo per creare l’appuntamento.'];
        }
        $allDay = !empty($arguments['all_day']);
        $startRaw = trim((string) ($arguments['start_at'] ?? ''));
        $startAt = self::normalizeDateTime($startRaw, $allDay, true);
        if ($startAt === null) {
            return ['ok' => false, 'message' => 'Data/ora di inizio non valida. Usa YYYY-MM-DD HH:MM.'];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startRaw) === 1) {
            $allDay = true;
            $startAt = $startRaw . ' 00:00:00';
        }
        $endAt = null;
        $endRaw = trim((string) ($arguments['end_at'] ?? ''));
        if ($endRaw !== '') {
            $endAt = self::normalizeDateTime($endRaw, $allDay, false);
            if ($endAt === null) {
                return ['ok' => false, 'message' => 'Data/ora di fine non valida.'];
            }
        }
        $shared = !empty($arguments['shared_with_family']);
        $sharedFlag = HouseholdAccess::sharedFlag($userId, 'events', $shared);
        $id = Event::create([
            'user_id' => $userId,
            'interested_user_id' => $userId,
            'shared_with_family' => $sharedFlag,
            'title' => $title,
            'description' => trim(mb_substr((string) ($arguments['description'] ?? ''), 0, 2000)),
            'location' => trim(mb_substr((string) ($arguments['location'] ?? ''), 0, 200)),
            'start_at' => $startAt,
            'end_at' => $endAt,
            'all_day' => $allDay ? 1 : 0,
            'color' => '#1F5C45',
            'remind_before_minutes' => remind_before_normalize(0),
            'cost_center' => trim(mb_substr((string) ($arguments['cost_center'] ?? ''), 0, 120)),
        ]);

        return [
            'ok' => true,
            'message' => 'Appuntamento creato nel calendario.',
            'data' => [
                'id' => $id,
                'title' => $title,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'all_day' => $allDay,
                'url' => '/app/avvenimenti',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function createDeadline(array $arguments, int $userId, ?array $user): array
    {
        if ($deny = self::denyUnlessCanEdit($userId, $user, 'deadlines', 'deadlines')) {
            return $deny;
        }
        $title = trim(mb_substr((string) ($arguments['title'] ?? ''), 0, 120));
        $dueOn = trim((string) ($arguments['due_on'] ?? ''));
        if ($title === '') {
            return ['ok' => false, 'message' => 'Serve un titolo per la scadenza.'];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueOn) !== 1) {
            $ts = strtotime($dueOn);
            if ($ts === false) {
                return ['ok' => false, 'message' => 'Data scadenza non valida. Usa YYYY-MM-DD.'];
            }
            $dueOn = date('Y-m-d', $ts);
        }
        $amountRaw = trim((string) ($arguments['amount'] ?? ''));
        $amount = $amountRaw !== '' ? parse_amount_it($amountRaw) : null;
        if ($amountRaw !== '' && $amount === null) {
            return ['ok' => false, 'message' => 'Importo non valido.'];
        }
        $shared = !empty($arguments['shared_with_family']);
        $id = Deadline::create([
            'user_id' => $userId,
            'title' => $title,
            'description' => trim(mb_substr((string) ($arguments['description'] ?? ''), 0, 2000)),
            'due_on' => $dueOn,
            'amount' => $amount,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => HouseholdAccess::sharedFlag($userId, 'deadlines', $shared),
            'remind_before_minutes' => remind_before_normalize(24 * 60),
            'remind_all_day' => 1,
            'payment_method' => '',
            'installment_number' => 1,
            'installment_total' => 1,
            'recipient' => trim(mb_substr((string) ($arguments['recipient'] ?? ''), 0, 160)),
            'recipient_type' => '',
            'cost_center' => '',
            'payer_mode' => 'self',
            'payer_user_id' => $userId,
            'payer_other' => '',
            'is_completed' => 0,
            'prevent_auto_complete' => 0,
            'is_archived' => 0,
        ]);

        return [
            'ok' => true,
            'message' => 'Scadenza creata.',
            'data' => [
                'id' => $id,
                'title' => $title,
                'due_on' => $dueOn,
                'amount' => $amount !== null ? money($amount) : null,
                'url' => '/app/scadenze/' . $id,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function createContact(array $arguments, int $userId, ?array $user): array
    {
        if ($deny = self::denyUnlessCanEdit($userId, $user, 'contacts')) {
            return $deny;
        }
        $first = trim(mb_substr((string) ($arguments['first_name'] ?? ''), 0, 120));
        $last = trim(mb_substr((string) ($arguments['last_name'] ?? ''), 0, 120));
        $company = trim(mb_substr((string) ($arguments['company'] ?? ''), 0, 160));
        $display = trim(mb_substr((string) ($arguments['display_as'] ?? ''), 0, 200));
        if ($display === '') {
            $display = Contact::defaultDisplayAs($first, $last, $company);
        }
        if ($display === '' && $first === '' && $last === '' && $company === '') {
            return ['ok' => false, 'message' => 'Indica almeno nome, cognome, azienda o come memorizzarlo.'];
        }
        $email = trim(mb_substr((string) ($arguments['email'] ?? ''), 0, 190));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Email non valida.'];
        }
        $shared = !empty($arguments['shared_with_family']);
        $id = Contact::create([
            'user_id' => $userId,
            'first_name' => $first,
            'last_name' => $last,
            'company' => $company,
            'display_as' => $display,
            'job_title' => '',
            'address' => trim(mb_substr((string) ($arguments['address'] ?? ''), 0, 500)),
            'phone' => trim(mb_substr((string) ($arguments['phone'] ?? ''), 0, 60)),
            'phone_other' => '',
            'email' => $email,
            'pec' => '',
            'notes' => trim(mb_substr((string) ($arguments['notes'] ?? ''), 0, 2000)),
            'latitude' => null,
            'longitude' => null,
            'shared_with_family' => HouseholdAccess::sharedFlag($userId, 'contacts', $shared),
        ]);

        return [
            'ok' => true,
            'message' => 'Contatto creato in rubrica.',
            'data' => [
                'id' => $id,
                'display_as' => $display,
                'phone' => trim(mb_substr((string) ($arguments['phone'] ?? ''), 0, 60)),
                'email' => $email,
                'url' => '/app/rubrica/' . $id,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function createWorkReport(array $arguments, int $userId, ?array $user): array
    {
        if ($deny = self::denyUnlessCanEdit($userId, $user, 'work_reports', 'work_reports')) {
            return $deny;
        }
        $work = trim(mb_substr((string) ($arguments['work_description'] ?? ''), 0, 8000));
        if ($work === '') {
            return ['ok' => false, 'message' => 'Serve la descrizione del lavoro svolto.'];
        }
        $date = trim((string) ($arguments['report_date'] ?? ''));
        if ($date === '') {
            $date = date('Y-m-d');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $ts = strtotime($date);
            if ($ts === false) {
                return ['ok' => false, 'message' => 'Data non valida. Usa YYYY-MM-DD.'];
            }
            $date = date('Y-m-d', $ts);
        }
        $hoursRaw = $arguments['duration_hours'] ?? 8;
        if (is_string($hoursRaw)) {
            $hours = (float) str_replace(',', '.', $hoursRaw);
        } else {
            $hours = (float) $hoursRaw;
        }
        if ($hours < 0) {
            $hours = 0;
        }
        $duration = (int) round($hours * 60);
        $shared = !empty($arguments['shared_with_family']);
        $id = WorkReport::create([
            'user_id' => $userId,
            'report_date' => $date,
            'weather' => trim(mb_substr((string) ($arguments['weather'] ?? ''), 0, 80)),
            'job_number' => trim(mb_substr((string) ($arguments['job_number'] ?? ''), 0, 80)),
            'site_description' => trim(mb_substr((string) ($arguments['site_description'] ?? ''), 0, 2000)),
            'client_name' => trim(mb_substr((string) ($arguments['client_name'] ?? ''), 0, 160)),
            'supervisor_name' => trim(mb_substr((string) ($arguments['supervisor_name'] ?? ''), 0, 160)),
            'work_description' => $work,
            'notes' => trim(mb_substr((string) ($arguments['notes'] ?? ''), 0, 4000)),
            'duration_minutes' => $duration,
            'personnel_json' => WorkReport::encodeJsonList([]),
            'equipment_json' => WorkReport::encodeJsonList([]),
            'materials_json' => WorkReport::encodeJsonList([]),
            'subcontractors_json' => WorkReport::encodeJsonList([]),
            'shared_with_family' => HouseholdAccess::sharedFlag($userId, 'work_reports', $shared),
        ]);

        return [
            'ok' => true,
            'message' => 'Rapportino creato.',
            'data' => [
                'id' => $id,
                'report_date' => $date,
                'client_name' => trim(mb_substr((string) ($arguments['client_name'] ?? ''), 0, 160)),
                'job_number' => trim(mb_substr((string) ($arguments['job_number'] ?? ''), 0, 80)),
                'duration' => WorkReport::formatDuration($duration),
                'url' => '/app/rapportini/' . $id,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listWorkReports(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'work_reports')) {
            return ['ok' => false, 'message' => 'Il modulo Rapportini non è attivo sul tuo profilo.'];
        }
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 15)));
        $filters = [
            'q' => trim((string) ($arguments['query'] ?? '')),
            'from' => trim((string) ($arguments['date_from'] ?? '')),
            'to' => trim((string) ($arguments['date_to'] ?? '')),
        ];
        $ids = HouseholdAccess::visibleMemberIds($userId, 'work_reports');
        $rows = array_slice(WorkReport::listed($ids, $userId, $filters), 0, $limit);
        $items = self::mapWorkReports($rows);

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun rapportino trovato.' : ('Trovati ' . count($items) . ' rapportini.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/rapportini'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listShifts(array $arguments, int $userId, ?array $user): array
    {
        if (!HouseholdAccess::can($userId, 'shifts', HouseholdAccess::ACTION_VIEW)) {
            return ['ok' => false, 'message' => 'Non hai il permesso di vedere i turni.'];
        }
        $hid = Household::ensure($userId);
        $limit = max(1, min(80, (int) ($arguments['limit'] ?? 40)));
        $month = trim((string) ($arguments['month'] ?? ''));
        $weekStart = trim((string) ($arguments['week_start'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            $rows = array_slice(WorkShift::forMonth($hid, $month), 0, $limit);
            $scope = $month;
            $url = '/app/azienda?tab=turni&settimana=' . rawurlencode(WorkShift::mondayOf($month . '-01'));
        } else {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) !== 1) {
                $weekStart = WorkShift::mondayOf(date('Y-m-d'));
            } else {
                $weekStart = WorkShift::mondayOf($weekStart);
            }
            $rows = array_slice(WorkShift::forWeek($hid, $weekStart), 0, $limit);
            $scope = $weekStart;
            $url = '/app/azienda?tab=turni&settimana=' . rawurlencode($weekStart);
        }
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'person' => (string) ($row['person_name'] ?? 'Turno'),
                'date' => (string) ($row['shift_date'] ?? ''),
                'start' => substr((string) ($row['start_time'] ?? ''), 0, 5),
                'end' => substr((string) ($row['end_time'] ?? ''), 0, 5),
                'label' => (string) ($row['label'] ?? ''),
                'hours' => WorkShift::hoursBetween((string) ($row['start_time'] ?? ''), (string) ($row['end_time'] ?? '')),
            ];
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun turno nel periodo richiesto.' : ('Trovati ' . count($items) . ' turni.'),
            'data' => ['items' => $items, 'count' => count($items), 'scope' => $scope, 'url' => $url],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listBoard(array $arguments, int $userId, ?array $user): array
    {
        if (!HouseholdAccess::can($userId, 'board', HouseholdAccess::ACTION_VIEW)) {
            return ['ok' => false, 'message' => 'Non hai il permesso di vedere la bacheca.'];
        }
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 20)));
        $query = trim((string) ($arguments['query'] ?? ''));
        $ids = HouseholdAccess::visibleMemberIds($userId, 'board');
        $rows = array_slice(BoardPost::listed($ids, $userId, $query), 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'body' => mb_substr(trim((string) ($row['body'] ?? '')), 0, 280),
                'owner' => (string) ($row['owner_name'] ?? ''),
                'shared' => (int) ($row['shared_with_family'] ?? 0) === 1,
                'updated_at' => (string) ($row['updated_at'] ?? ''),
                'url' => '/app/bacheca/' . (int) ($row['id'] ?? 0),
            ];
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun post-it in bacheca.' : ('Trovati ' . count($items) . ' post-it.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/bacheca'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listContacts(array $arguments, int $userId, ?array $user): array
    {
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 15)));
        $query = trim((string) ($arguments['query'] ?? ''));
        $ids = HouseholdAccess::visibleMemberIds($userId, 'contacts');
        $items = self::mapContacts(array_slice(Contact::listed($ids, $userId, $query), 0, $limit));

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun contatto trovato.' : ('Trovati ' . count($items) . ' contatti.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/rubrica'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listAssets(string $kind, array $arguments, int $userId, ?array $user): array
    {
        $section = $kind === CompanyAsset::KIND_DOCUMENT ? 'documents' : 'files';
        $label = $section === 'documents' ? 'documenti' : 'file';
        $listUrl = $section === 'documents' ? '/app/documenti' : '/app/file';
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 15)));
        $query = trim(mb_substr((string) ($arguments['query'] ?? ''), 0, 120));
        $hid = Household::ensure($userId);
        $memberIds = Household::memberIds($userId);
        if ($memberIds === []) {
            $memberIds = [$userId];
        }
        $rows = CompanyAsset::listed($kind, $userId, $hid, $memberIds);
        if (!HouseholdAccess::can($userId, $section, HouseholdAccess::ACTION_VIEW)) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $row): bool => (int) ($row['user_id'] ?? 0) === $userId
            ));
        }
        if ($query !== '') {
            $needle = mb_strtolower($query);
            $rows = array_values(array_filter($rows, static function (array $row) use ($needle): bool {
                $hay = mb_strtolower(trim(
                    (string) ($row['title'] ?? '') . ' '
                    . (string) ($row['original_name'] ?? '') . ' '
                    . (string) ($row['supplier'] ?? '') . ' '
                    . (string) ($row['category'] ?? '') . ' '
                    . (string) ($row['cost_center'] ?? '') . ' '
                    . (string) ($row['description'] ?? '') . ' '
                    . (string) ($row['invoice_number'] ?? '')
                ));

                return str_contains($hay, $needle);
            }));
        }
        $rows = array_slice($rows, 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['original_name'] ?? ''));
            }
            if ($title === '') {
                $title = $section === 'documents' ? 'Documento' : 'File';
            }
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => $title,
                'supplier' => trim((string) ($row['supplier'] ?? '')),
                'category' => trim((string) ($row['category'] ?? '')),
                'cost_center' => trim((string) ($row['cost_center'] ?? '')),
                'document_date' => (string) ($row['document_date'] ?? ''),
                'owner' => (string) ($row['owner_name'] ?? ''),
                'url' => $listUrl . '?q=' . rawurlencode($title),
            ];
        }

        return [
            'ok' => true,
            'message' => $items === []
                ? ('Nessun ' . ($section === 'documents' ? 'documento' : 'file') . ' trovato.')
                : ('Trovati ' . count($items) . ' ' . $label . '.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => $listUrl],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listPeople(array $arguments, int $userId, ?array $user): array
    {
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 20)));
        $query = trim((string) ($arguments['query'] ?? ''));
        $hid = Household::ensure($userId);
        $rows = array_slice(HouseholdPerson::listed($hid, $query), 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $name = HouseholdPerson::displayName($row);
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => $name !== '' ? $name : ('Componente #' . (int) ($row['id'] ?? 0)),
                'email' => trim((string) ($row['email'] ?? '')),
                'phone' => trim((string) ($row['phone'] ?? '')),
                'role' => trim((string) ($row['role_name'] ?? '')),
                'city' => trim((string) ($row['city'] ?? '')),
                'active' => (int) ($row['is_active'] ?? 1) === 1,
                'url' => '/app/azienda/componenti/' . (int) ($row['id'] ?? 0) . '/modifica',
            ];
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun componente trovato.' : ('Trovati ' . count($items) . ' componenti.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/azienda'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listRoles(array $arguments, int $userId, ?array $user): array
    {
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 20)));
        $query = trim((string) ($arguments['query'] ?? ''));
        $hid = Household::ensure($userId);
        HouseholdRole::ensureDefaults($hid);
        $rows = array_slice(HouseholdRole::listed($hid, $query), 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'code' => (string) ($row['code'] ?? ''),
                'description' => trim(mb_substr((string) ($row['description'] ?? ''), 0, 200)),
                'active' => (int) ($row['is_active'] ?? 1) === 1,
                'url' => '/app/azienda/ruoli/' . (int) ($row['id'] ?? 0) . '/modifica',
            ];
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun ruolo trovato.' : ('Trovati ' . count($items) . ' ruoli.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/azienda?tab=ruoli'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listShopping(array $arguments, int $userId, ?array $user): array
    {
        $limit = max(1, min(60, (int) ($arguments['limit'] ?? 30)));
        $query = trim(mb_strtolower((string) ($arguments['query'] ?? '')));
        $items = [];
        $open = ShoppingList::openFor($userId);
        if ($open !== null) {
            foreach (ShoppingList::items((int) $open['id']) as $row) {
                $label = trim((string) ($row['label'] ?? ''));
                if ($query !== '' && !str_contains(mb_strtolower($label), $query)) {
                    continue;
                }
                $items[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'label' => $label,
                    'done' => (int) ($row['is_done'] ?? 0) === 1,
                    'owner' => 'tu',
                    'url' => '/app/lista',
                ];
                if (count($items) >= $limit) {
                    break;
                }
            }
        }
        if (count($items) < $limit) {
            foreach (ShoppingList::sharedOpenFor($userId) as $list) {
                $owner = (string) ($list['owner_name'] ?? 'collega');
                foreach (($list['items'] ?? []) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $label = trim((string) ($row['label'] ?? ''));
                    if ($query !== '' && !str_contains(mb_strtolower($label), $query)) {
                        continue;
                    }
                    $items[] = [
                        'id' => (int) ($row['id'] ?? 0),
                        'label' => $label,
                        'done' => (int) ($row['is_done'] ?? 0) === 1,
                        'owner' => $owner,
                        'url' => '/app/lista',
                    ];
                    if (count($items) >= $limit) {
                        break 2;
                    }
                }
            }
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessuna voce in lista spesa.' : ('Trovate ' . count($items) . ' voci in lista spesa.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/lista'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listCategories(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'transactions')) {
            return ['ok' => false, 'message' => 'Il modulo Prima nota non è attivo sul tuo profilo.'];
        }
        $limit = max(1, min(60, (int) ($arguments['limit'] ?? 30)));
        $query = trim(mb_strtolower((string) ($arguments['query'] ?? '')));
        $type = trim((string) ($arguments['type'] ?? ''));
        $items = [];
        foreach (Category::forUser($userId) as $row) {
            $rowType = (string) ($row['type'] ?? '');
            if ($type !== '' && $rowType !== $type) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($query !== '' && !str_contains(mb_strtolower($name), $query)) {
                continue;
            }
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => $name,
                'type' => $rowType,
                'url' => '/app/categorie/' . (int) ($row['id'] ?? 0),
            ];
            if (count($items) >= $limit) {
                break;
            }
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessuna categoria trovata.' : ('Trovate ' . count($items) . ' categorie.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/categorie'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function createTransaction(array $arguments, int $userId, ?array $user): array
    {
        if ($deny = self::denyUnlessCanEdit($userId, $user, 'transactions', 'transactions')) {
            return $deny;
        }
        $type = trim((string) ($arguments['type'] ?? ''));
        if (!in_array($type, ['income', 'expense'], true)) {
            return ['ok' => false, 'message' => 'Tipo non valido: usa income (entrata) o expense (uscita).'];
        }
        $amountRaw = trim((string) ($arguments['amount'] ?? ''));
        $amount = parse_amount_it($amountRaw);
        if ($amount === null || $amount <= 0) {
            return ['ok' => false, 'message' => 'Indica un importo valido maggiore di zero.'];
        }
        $description = trim(mb_substr((string) ($arguments['description'] ?? ''), 0, 500));
        if ($description === '') {
            return ['ok' => false, 'message' => 'Serve una descrizione del movimento.'];
        }
        $occurredOn = trim((string) ($arguments['occurred_on'] ?? ''));
        if ($occurredOn === '') {
            $occurredOn = date('Y-m-d');
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $occurredOn) !== 1) {
            $ts = strtotime($occurredOn);
            if ($ts === false) {
                return ['ok' => false, 'message' => 'Data non valida. Usa YYYY-MM-DD.'];
            }
            $occurredOn = date('Y-m-d', $ts);
        }
        $account = self::resolveAccount($userId, trim((string) ($arguments['account_name'] ?? '')));
        if ($account === null) {
            return ['ok' => false, 'message' => 'Nessun conto disponibile. Creane uno in Conti, poi riprova.'];
        }
        $categoryId = self::resolveCategoryId($userId, $type, trim((string) ($arguments['category_name'] ?? '')));
        $paymentMethod = trim((string) ($arguments['payment_method'] ?? ''));
        if ($paymentMethod !== '' && !array_key_exists($paymentMethod, payment_methods())) {
            foreach (payment_methods() as $key => $label) {
                if (mb_strtolower($label) === mb_strtolower($paymentMethod) || mb_strtolower($key) === mb_strtolower($paymentMethod)) {
                    $paymentMethod = $key;
                    break;
                }
            }
            if (!array_key_exists($paymentMethod, payment_methods())) {
                $paymentMethod = '';
            }
        }
        $id = Transaction::create([
            'user_id' => $userId,
            'account_id' => (int) $account['id'],
            'category_id' => $categoryId,
            'member_id' => null,
            'type' => $type,
            'amount' => abs($amount),
            'description' => $description,
            'payment_method' => $paymentMethod,
            'occurred_on' => $occurredOn,
            'transfer_to_user_id' => null,
            'transfer_to_account_id' => null,
            'hide_from_family' => !empty($arguments['hide_from_family']) ? 1 : 0,
            'to_cash' => 0,
        ]);

        return [
            'ok' => true,
            'message' => ($type === 'income' ? 'Entrata' : 'Uscita') . ' registrata in prima nota.',
            'data' => [
                'id' => $id,
                'type' => $type,
                'amount' => money(abs($amount)),
                'description' => $description,
                'occurred_on' => $occurredOn,
                'account' => (string) ($account['name'] ?? ''),
                'url' => '/app/movimenti/' . $id,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listTransactions(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'transactions')) {
            return ['ok' => false, 'message' => 'Il modulo Prima nota non è attivo sul tuo profilo.'];
        }
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 15)));
        $filters = [
            'q' => trim((string) ($arguments['query'] ?? '')),
            'type' => trim((string) ($arguments['type'] ?? '')),
            'from' => trim((string) ($arguments['date_from'] ?? '')),
            'to' => trim((string) ($arguments['date_to'] ?? '')),
            'sort' => 'occurred_on',
            'dir' => 'desc',
        ];
        $ids = HouseholdAccess::visibleMemberIds($userId, 'transactions');
        $items = self::mapTransactions(Transaction::filtered($ids, $filters, $limit, $userId));

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun movimento trovato.' : ('Trovati ' . count($items) . ' movimenti.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/movimenti'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listLedgers(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'ledgers')) {
            return ['ok' => false, 'message' => 'Il modulo Schede contabili non è attivo sul tuo profilo.'];
        }
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 15)));
        $status = trim((string) ($arguments['status'] ?? ''));
        if (!in_array($status, ['', 'open', 'completed'], true)) {
            $status = '';
        }
        $filters = [
            'q' => trim((string) ($arguments['query'] ?? '')),
            'subject' => trim((string) ($arguments['subject'] ?? '')),
            'cost_center' => trim((string) ($arguments['cost_center'] ?? '')),
            'from' => trim((string) ($arguments['date_from'] ?? '')),
            'to' => trim((string) ($arguments['date_to'] ?? '')),
            'status' => $status,
        ];
        $ids = HouseholdAccess::visibleMemberIds($userId, 'ledgers');
        $rows = array_slice(AccountingLedger::filtered($ids, $filters, 5000, $userId), 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $items[] = [
                'id' => $id,
                'subject' => (string) ($row['subject'] ?? ''),
                'invoice_on' => (string) ($row['invoice_on'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'taxable_amount' => money((float) ($row['taxable_amount'] ?? 0)),
                'vat_percent' => (string) ($row['vat_percent'] ?? ''),
                'total_amount' => money((float) ($row['total_amount'] ?? 0)),
                'debit_amount' => money((float) ($row['debit_amount'] ?? 0)),
                'credit_amount' => money((float) ($row['credit_amount'] ?? 0)),
                'cost_center' => (string) ($row['cost_center'] ?? ''),
                'payment_description' => (string) ($row['payment_description'] ?? ''),
                'is_completed' => (int) ($row['is_completed'] ?? 0) === 1,
                'owner' => (string) ($row['owner_name'] ?? ''),
                'url' => '/app/schede-contabili/' . $id,
            ];
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessuna scheda contabile trovata.' : ('Trovate ' . count($items) . ' schede contabili.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/schede-contabili'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function createLedger(array $arguments, int $userId, ?array $user): array
    {
        if ($deny = self::denyUnlessCanEdit($userId, $user, 'ledgers', 'ledgers')) {
            return $deny;
        }
        $input = $arguments;
        foreach (array_keys(AccountingLedger::DERIVED_AMOUNTS) as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $raw = $input[$field];
            if ($raw === null || $raw === '') {
                continue;
            }
            $input[$field . '_manual'] = '1';
        }
        $parsed = AccountingLedger::validatedPayload($input);
        if (empty($parsed['ok']) || !is_array($parsed['data'] ?? null)) {
            return [
                'ok' => false,
                'message' => (string) ($parsed['message'] ?? 'Dati della scheda contabile non validi.'),
            ];
        }
        $id = AccountingLedger::create(['user_id' => $userId, ...$parsed['data']]);

        return [
            'ok' => true,
            'message' => 'Scheda contabile creata.',
            'data' => [
                'id' => $id,
                'subject' => (string) $parsed['data']['subject'],
                'invoice_on' => (string) $parsed['data']['invoice_on'],
                'taxable_amount' => money((float) $parsed['data']['taxable_amount']),
                'total_amount' => money((float) $parsed['data']['total_amount']),
                'url' => '/app/schede-contabili/' . $id,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function searchDocuments(array $arguments, int $userId, ?array $user): array
    {
        $query = trim(mb_substr((string) ($arguments['query'] ?? ''), 0, 120));
        if ($query === '') {
            return ['ok' => false, 'message' => 'Indica cosa cercare nei documenti.'];
        }
        $kind = trim((string) ($arguments['kind'] ?? 'all'));
        if ($kind === '') {
            $kind = 'all';
        }
        $limit = max(1, min(20, (int) ($arguments['limit'] ?? 8)));
        $kinds = $kind === 'all' ? ['quotes', 'orders', 'invoices', 'ddt'] : [$kind];
        $sections = [];
        $total = 0;
        foreach ($kinds as $section) {
            $module = $section;
            if (!module_enabled($user, $module)) {
                continue;
            }
            $chunk = self::searchCommercial($section, $query, $userId, $limit);
            if ($chunk['items'] === []) {
                continue;
            }
            $sections[$section] = $chunk;
            $total += count($chunk['items']);
        }
        if ($total === 0) {
            return [
                'ok' => true,
                'message' => 'Nessun documento trovato per «' . $query . '».',
                'data' => ['query' => $query, 'sections' => new \stdClass(), 'count' => 0],
            ];
        }

        return [
            'ok' => true,
            'message' => 'Trovati ' . $total . ' documenti per «' . $query . '».',
            'data' => ['query' => $query, 'sections' => $sections, 'count' => $total],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function searchWarehouseTool(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'warehouse')) {
            return ['ok' => false, 'message' => 'Il modulo Magazzino non è attivo sul tuo profilo.'];
        }
        $query = trim(mb_substr((string) ($arguments['query'] ?? ''), 0, 120));
        if ($query === '') {
            return ['ok' => false, 'message' => 'Indica cosa cercare in magazzino.'];
        }
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 15)));
        $chunk = self::searchWarehouse($query, $userId, $limit);

        return [
            'ok' => true,
            'message' => $chunk['items'] === []
                ? 'Nessun prodotto trovato per «' . $query . '».'
                : ('Trovati ' . count($chunk['items']) . ' prodotti.'),
            'data' => [
                'items' => $chunk['items'],
                'count' => count($chunk['items']),
                'url' => '/app/magazzino',
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    private static function resolveAccount(int $userId, string $name): ?array
    {
        $accounts = Account::forUser($userId, 'name ASC');
        $active = array_values(array_filter(
            $accounts,
            static fn (array $row): bool => (int) ($row['is_archived'] ?? 0) !== 1
        ));
        if ($active === []) {
            return null;
        }
        if ($name === '') {
            return $active[0];
        }
        $needle = mb_strtolower($name);
        foreach ($active as $row) {
            if (mb_strtolower((string) ($row['name'] ?? '')) === $needle) {
                return $row;
            }
        }
        foreach ($active as $row) {
            if (str_contains(mb_strtolower((string) ($row['name'] ?? '')), $needle)) {
                return $row;
            }
        }

        return null;
    }

    private static function resolveCategoryId(int $userId, string $type, string $name): ?int
    {
        if ($name === '') {
            return null;
        }
        $needle = mb_strtolower($name);
        foreach (Category::forUser($userId) as $row) {
            $rowType = (string) ($row['type'] ?? '');
            if ($rowType !== '' && $rowType !== $type) {
                continue;
            }
            if (mb_strtolower((string) ($row['name'] ?? '')) === $needle) {
                return (int) $row['id'];
            }
        }
        foreach (Category::forUser($userId) as $row) {
            $rowType = (string) ($row['type'] ?? '');
            if ($rowType !== '' && $rowType !== $type) {
                continue;
            }
            if (str_contains(mb_strtolower((string) ($row['name'] ?? '')), $needle)) {
                return (int) $row['id'];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listDeadlines(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'deadlines')) {
            return ['ok' => false, 'message' => 'Il modulo Scadenze non è attivo sul tuo profilo.'];
        }
        $ids = HouseholdAccess::visibleMemberIds($userId, 'deadlines');
        $filters = [
            'include_inactive' => false,
            'status' => trim((string) ($arguments['status'] ?? 'open')),
            'title' => trim((string) ($arguments['title'] ?? '')),
            'date_from' => trim((string) ($arguments['date_from'] ?? '')),
            'date_to' => trim((string) ($arguments['date_to'] ?? '')),
            'cost_center' => trim((string) ($arguments['cost_center'] ?? '')),
        ];
        if ($filters['status'] === '') {
            $filters['status'] = 'open';
        }
        $limit = (int) ($arguments['limit'] ?? 15);
        $limit = max(1, min(40, $limit));
        $rows = Deadline::listed($ids, $userId, false, $filters);
        $rows = array_slice($rows, 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $amount = ($row['amount'] !== null && $row['amount'] !== '') ? money((float) $row['amount']) : null;
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'due_on' => (string) ($row['due_on'] ?? ''),
                'amount' => $amount,
                'recipient' => trim((string) ($row['recipient'] ?? '')),
                'cost_center' => trim((string) ($row['cost_center'] ?? '')),
                'is_completed' => (int) ($row['is_completed'] ?? 0) === 1,
                'is_active' => (int) ($row['is_active'] ?? 0) === 1,
                'url' => '/app/scadenze/' . (int) ($row['id'] ?? 0),
            ];
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessuna scadenza trovata con questi filtri.' : ('Trovate ' . count($items) . ' scadenze.'),
            'data' => ['items' => $items, 'count' => count($items)],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function listEvents(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'events')) {
            return ['ok' => false, 'message' => 'Il modulo Calendario non è attivo sul tuo profilo.'];
        }
        $limit = max(1, min(40, (int) ($arguments['limit'] ?? 15)));
        $query = trim((string) ($arguments['query'] ?? ''));
        $from = trim((string) ($arguments['date_from'] ?? ''));
        $to = trim((string) ($arguments['date_to'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = date('Y-m-d', strtotime('-30 days') ?: time());
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = date('Y-m-d', strtotime('+60 days') ?: time());
        }
        $ids = HouseholdAccess::visibleMemberIds($userId, 'events');
        $items = self::searchEvents($ids, $userId, $query, $from . ' 00:00:00', $to . ' 23:59:59', $limit);

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessun appuntamento trovato.' : ('Trovati ' . count($items) . ' appuntamenti.'),
            'data' => ['items' => $items, 'count' => count($items), 'url' => '/app/avvenimenti'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function searchApp(array $arguments, int $userId, ?array $user): array
    {
        $query = trim(mb_substr((string) ($arguments['query'] ?? ''), 0, 120));
        if ($query === '') {
            return ['ok' => false, 'message' => 'Indica cosa cercare.'];
        }
        $section = trim((string) ($arguments['section'] ?? 'all'));
        if ($section === '' || $section === 'all') {
            $section = 'all';
        }
        $labels = EverythingSearch::typeLabels();
        if ($section !== 'all' && !isset($labels[$section])) {
            return ['ok' => false, 'message' => 'Sezione non valida per la ricerca.'];
        }
        $limit = max(1, min(20, (int) ($arguments['limit'] ?? 8)));
        $found = EverythingSearch::search(
            $userId,
            $user,
            $query,
            $section === 'all' ? null : $section,
            $limit
        );
        $results = [];
        foreach ($found['items'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = (string) ($item['type'] ?? '');
            if ($type === '' || !isset($labels[$type])) {
                continue;
            }
            if (!isset($results[$type])) {
                $results[$type] = [
                    'label' => (string) ($item['label'] ?? $labels[$type]),
                    'url' => self::sectionListUrl($type),
                    'items' => [],
                ];
            }
            $results[$type]['items'][] = [
                'title' => (string) ($item['title'] ?? ''),
                'excerpt' => (string) ($item['excerpt'] ?? ''),
                'meta' => (string) ($item['meta'] ?? ''),
                'url' => (string) ($item['url'] ?? self::sectionListUrl($type)),
            ];
        }
        $total = (int) ($found['total'] ?? 0);
        if ($total === 0 || $results === []) {
            return [
                'ok' => true,
                'message' => 'Nessun risultato per «' . $query . '».',
                'data' => ['query' => $query, 'sections' => new \stdClass(), 'count' => 0],
            ];
        }

        return [
            'ok' => true,
            'message' => 'Trovati ' . $total . ' risultati per «' . $query . '».',
            'data' => ['query' => $query, 'sections' => $results, 'count' => $total],
        ];
    }

    private static function sectionListUrl(string $type): string
    {
        return match ($type) {
            'contacts' => '/app/rubrica',
            'quotes' => '/app/preventivi',
            'orders' => '/app/ordini',
            'invoices' => '/app/fatture',
            'ddt' => '/app/ddt',
            'deadlines' => '/app/scadenze',
            'events' => '/app/avvenimenti',
            'documents' => '/app/documenti',
            'files' => '/app/file',
            'transactions' => '/app/movimenti',
            'ledgers' => '/app/schede-contabili',
            'warehouse' => '/app/magazzino',
            'work_reports' => '/app/rapportini',
            'board' => '/app/bacheca',
            'people' => '/app/azienda',
            'roles' => '/app/azienda?tab=ruoli',
            'shifts' => '/app/azienda?tab=turni',
            'shopping' => '/app/lista',
            'categories' => '/app/categorie',
            default => '/app/cerca',
        };
    }

    /**
     * @return array{label:string,url:string,items:list<array<string,mixed>>}|null
     */
    private static function searchSection(string $section, string $query, int $userId, ?array $user, int $limit): ?array
    {
        $moduleMap = [
            'events' => 'events',
            'deadlines' => 'deadlines',
            'work_reports' => 'work_reports',
            'contacts' => null,
            'transactions' => 'transactions',
            'quotes' => 'quotes',
            'orders' => 'orders',
            'invoices' => 'invoices',
            'ddt' => 'ddt',
            'warehouse' => 'warehouse',
            'board' => null,
        ];
        if (!array_key_exists($section, $moduleMap)) {
            return null;
        }
        $module = $moduleMap[$section];
        if ($module !== null && !module_enabled($user, $module)) {
            return null;
        }
        if ($section === 'board' && !HouseholdAccess::can($userId, 'board', HouseholdAccess::ACTION_VIEW)) {
            return null;
        }

        return match ($section) {
            'events' => [
                'label' => 'Calendario',
                'url' => '/app/avvenimenti',
                'items' => self::searchEvents(
                    HouseholdAccess::visibleMemberIds($userId, 'events'),
                    $userId,
                    $query,
                    date('Y-m-d', strtotime('-180 days') ?: time()) . ' 00:00:00',
                    date('Y-m-d', strtotime('+180 days') ?: time()) . ' 23:59:59',
                    $limit
                ),
            ],
            'deadlines' => [
                'label' => 'Scadenze',
                'url' => '/app/scadenze',
                'items' => self::mapDeadlines(array_slice(
                    Deadline::listed(
                        HouseholdAccess::visibleMemberIds($userId, 'deadlines'),
                        $userId,
                        true,
                        ['title' => $query, 'status' => '']
                    ),
                    0,
                    $limit
                )),
            ],
            'work_reports' => [
                'label' => 'Rapportini',
                'url' => '/app/rapportini',
                'items' => self::mapWorkReports(array_slice(
                    WorkReport::listed(
                        HouseholdAccess::visibleMemberIds($userId, 'work_reports'),
                        $userId,
                        ['q' => $query]
                    ),
                    0,
                    $limit
                )),
            ],
            'contacts' => [
                'label' => 'Rubrica',
                'url' => '/app/rubrica',
                'items' => self::mapContacts(array_slice(
                    Contact::listed(
                        HouseholdAccess::visibleMemberIds($userId, 'contacts'),
                        $userId,
                        $query
                    ),
                    0,
                    $limit
                )),
            ],
            'transactions' => [
                'label' => 'Prima nota',
                'url' => '/app/movimenti',
                'items' => self::mapTransactions(
                    Transaction::filtered(
                        HouseholdAccess::visibleMemberIds($userId, 'transactions'),
                        ['q' => $query],
                        $limit,
                        $userId
                    )
                ),
            ],
            'quotes', 'orders', 'invoices', 'ddt' => self::searchCommercial($section, $query, $userId, $limit),
            'warehouse' => self::searchWarehouse($query, $userId, $limit),
            'board' => [
                'label' => 'Bacheca',
                'url' => '/app/bacheca',
                'items' => array_map(static function (array $row): array {
                    return [
                        'id' => (int) ($row['id'] ?? 0),
                        'title' => trim((string) ($row['title'] ?? '')) !== ''
                            ? (string) $row['title']
                            : mb_substr(trim((string) ($row['body'] ?? '')), 0, 80),
                        'owner' => (string) ($row['owner_name'] ?? ''),
                        'shared' => (int) ($row['shared_with_family'] ?? 0) === 1,
                        'url' => '/app/bacheca/' . (int) ($row['id'] ?? 0),
                    ];
                }, array_slice(
                    BoardPost::listed(
                        HouseholdAccess::visibleMemberIds($userId, 'board'),
                        $userId,
                        $query
                    ),
                    0,
                    $limit
                )),
            ],
            default => null,
        };
    }

    /**
     * @param list<int> $userIds
     * @return list<array<string, mixed>>
     */
    private static function searchEvents(array $userIds, int $viewerId, string $query, string $from, string $to, int $limit): array
    {
        if ($userIds === []) {
            return [];
        }
        $sql = 'SELECT e.*, u.name AS owner_name
             FROM events e
             LEFT JOIN users u ON u.id = e.user_id
             WHERE e.user_id IN (' . implode(',', array_fill(0, count($userIds), '?')) . ')
               AND (e.user_id = ? OR e.shared_with_family = 1)
               AND e.start_at >= ? AND e.start_at <= ?'
            . \App\Models\Event::activeSql('active');
        $params = [...$userIds, $viewerId, $from, $to];
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $sql .= ' AND (
                LOWER(COALESCE(e.title, \'\')) LIKE ?
                OR LOWER(COALESCE(e.location, \'\')) LIKE ?
                OR LOWER(COALESCE(e.description, \'\')) LIKE ?
                OR LOWER(COALESCE(e.cost_center, \'\')) LIKE ?
            )';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $sql .= ' ORDER BY e.start_at ASC LIMIT ' . (int) $limit;
        $rows = Database::fetchAll($sql, $params);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'start_at' => (string) ($row['start_at'] ?? ''),
                'location' => trim((string) ($row['location'] ?? '')),
                'cost_center' => trim((string) ($row['cost_center'] ?? '')),
                'url' => '/app/avvenimenti/' . (int) ($row['id'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function mapDeadlines(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'title' => (string) ($row['title'] ?? ''),
                'due_on' => (string) ($row['due_on'] ?? ''),
                'amount' => ($row['amount'] !== null && $row['amount'] !== '') ? money((float) $row['amount']) : null,
                'cost_center' => trim((string) ($row['cost_center'] ?? '')),
                'url' => '/app/scadenze/' . (int) ($row['id'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function mapWorkReports(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'date' => (string) ($row['report_date'] ?? ''),
                'client' => trim((string) ($row['client_name'] ?? '')),
                'job' => trim((string) ($row['job_number'] ?? '')),
                'work' => trim(mb_substr((string) ($row['work_description'] ?? ''), 0, 120)),
                'url' => '/app/rapportini/' . (int) ($row['id'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function mapContacts(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['display_as'] ?? ''));
            if ($label === '') {
                $label = trim((string) ($row['company'] ?? ''));
            }
            if ($label === '') {
                $label = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
            }
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => $label,
                'phone' => trim((string) ($row['phone'] ?? '')),
                'email' => trim((string) ($row['email'] ?? '')),
                'url' => '/app/rubrica/' . (int) ($row['id'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function mapTransactions(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'date' => (string) ($row['occurred_on'] ?? ''),
                'description' => trim((string) ($row['description'] ?? '')),
                'type' => (string) ($row['type'] ?? ''),
                'amount' => money((float) ($row['amount'] ?? 0)),
                'url' => '/app/movimenti/' . (int) ($row['id'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * @return array{label:string,url:string,items:list<array<string,mixed>>}
     */
    private static function searchCommercial(string $section, string $query, int $userId, int $limit): array
    {
        $kind = match ($section) {
            'quotes' => 'quote',
            'orders' => 'order',
            'invoices' => 'invoice',
            'ddt' => 'ddt',
            default => 'quote',
        };
        $labels = [
            'quotes' => ['Preventivi', '/app/preventivi'],
            'orders' => ['Ordini clienti', '/app/ordini'],
            'invoices' => ['Fatture', '/app/fatture'],
            'ddt' => ['DDT', '/app/ddt'],
        ];
        [$label, $url] = $labels[$section] ?? ['Documenti', '/app'];
        $ids = HouseholdAccess::visibleMemberIds($userId, $section);
        $rows = array_slice(CommercialDoc::listed($kind, $ids, $userId, ['q' => $query]), 0, $limit);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'number' => (string) ($row['number'] ?? ''),
                'customer' => trim((string) ($row['customer_name'] ?? '')),
                'date' => (string) ($row['doc_date'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'url' => $url . '/' . (int) ($row['id'] ?? 0),
            ];
        }

        return ['label' => $label, 'url' => $url, 'items' => $items];
    }

    /**
     * @return array{label:string,url:string,items:list<array<string,mixed>>}
     */
    private static function searchWarehouse(string $query, int $userId, int $limit): array
    {
        $hid = Warehouse::householdId($userId);
        $needle = mb_strtolower($query);
        $items = [];
        foreach (Warehouse::products($hid) as $row) {
            $hay = mb_strtolower(
                trim((string) ($row['name'] ?? '')) . ' '
                . trim((string) ($row['sku'] ?? '')) . ' '
                . trim((string) ($row['brand_name'] ?? '')) . ' '
                . trim((string) ($row['category_name'] ?? ''))
            );
            if ($needle !== '' && !str_contains($hay, $needle)) {
                continue;
            }
            $items[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'sku' => trim((string) ($row['sku'] ?? '')),
                'stock' => Warehouse::formatQty((float) ($row['stock'] ?? Warehouse::stockOf((int) ($row['id'] ?? 0)))),
                'url' => '/app/magazzino',
            ];
            if (count($items) >= $limit) {
                break;
            }
        }

        return ['label' => 'Magazzino', 'url' => '/app/magazzino', 'items' => $items];
    }

    private static function normalizeDateTime(string $raw, bool $allDay, bool $required): ?string
    {
        $raw = trim(str_replace('T', ' ', $raw));
        if ($raw === '') {
            return $required ? null : null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            return $raw . ($allDay ? ' 00:00:00' : ' 09:00:00');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw) === 1) {
            return $raw . ':00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw) === 1) {
            return $raw;
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $ts);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function forecastSummary(array $arguments, int $userId, ?array $user): array
    {
        if (!\App\Services\CashForecast::canSeeFinances($userId, $user)) {
            return ['ok' => false, 'message' => 'Le previsioni sono visibili solo a chi vede le finanze.'];
        }
        $horizon = (int) ($arguments['giorni'] ?? 30);
        if (!in_array($horizon, [30, 60, 90], true)) {
            $horizon = 30;
        }
        $view = ((string) ($arguments['vista'] ?? '')) === 'realistic' ? 'realistic' : 'due';
        $snap = \App\Services\CashForecast::snapshot($userId, [
            'horizon' => $horizon,
            'collection_view' => $view,
        ]);
        $jobs = [];
        foreach ($snap['jobs'] as $job) {
            $jobs[] = [
                'label' => $job['label'],
                'expected_margin' => $job['expected_margin'],
                'actual_margin' => $job['actual_margin'],
                'warn' => $job['warn'],
            ];
        }

        return [
            'ok' => true,
            'message' => 'Previsione calcolata. Usa solo queste cifre.',
            'data' => [
                'opening' => $snap['opening'],
                'balance_30' => $snap['horizon_balances'][30],
                'balance_60' => $snap['horizon_balances'][60],
                'balance_90' => $snap['horizon_balances'][90],
                'min_balance' => $snap['min_balance'],
                'min_date' => $snap['min_date'],
                'alert' => $snap['alert'],
                'tax_accrual' => $snap['tax']['accrual'] ?? '0.00',
                'free_liquidity' => $snap['free_liquidity'],
                'quote_rate' => $snap['quotes']['rate'] ?? 0,
                'history' => $snap['history'],
                'jobs_source' => $snap['jobs_source'],
                'jobs' => $jobs,
                'url' => '/app/previsioni',
            ],
        ];
    }
}
