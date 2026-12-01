<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\CommercialDoc;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\HouseholdAccess;
use App\Models\Transaction;
use App\Models\Warehouse;
use App\Models\WorkReport;

/**
 * Tool OpenAI-compatible usati dall’assistente: crea eventi e cerca nei moduli BizPlan.
 */
final class AiAssistantTools
{
    /** @return list<array<string, mixed>> */
    public static function definitions(?array $user): array
    {
        $tools = [];
        if (module_enabled($user, 'events')) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'create_event',
                    'description' => 'Crea un appuntamento reale nel calendario BizPlan dell’utente. Usalo sempre quando l’utente chiede di aggiungere/fissare un appuntamento o evento.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => [
                                'type' => 'string',
                                'description' => 'Titolo breve dell’appuntamento (max 120 caratteri).',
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
                        ],
                        'required' => ['title', 'start_at'],
                    ],
                ],
            ];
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
        if (module_enabled($user, 'deadlines')) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => 'create_deadline',
                    'description' => 'Crea una scadenza reale in BizPlan. Usalo quando l’utente chiede di aggiungere una scadenza, un pagamento o un promemoria con data.',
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
                'name' => 'create_contact',
                'description' => 'Crea un contatto reale nella rubrica BizPlan. Usalo quando l’utente chiede di aggiungere una persona, un’azienda o un numero in rubrica.',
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

        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => 'search_app',
                'description' => 'Cerca nei dati reali di BizPlan: calendario, scadenze, rapportini, rubrica, prima nota, preventivi, ordini, fatture, DDT, magazzino. Usalo sempre per ricerche o domande del tipo «trova», «cerca», «dove trovo», «quanti», «elenco».',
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
                                'all', 'events', 'deadlines', 'work_reports', 'contacts',
                                'transactions', 'quotes', 'orders', 'invoices', 'ddt', 'warehouse',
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
            'list_deadlines' => self::listDeadlines($arguments, $userId, $user),
            'list_events' => self::listEvents($arguments, $userId, $user),
            'search_app' => self::searchApp($arguments, $userId, $user),
            default => ['ok' => false, 'message' => 'Strumento sconosciuto: ' . $name],
        };
    }

    /** Tool che modificano dati e richiedono refresh pagina. */
    public static function mutatesData(string $name): bool
    {
        return in_array($name, ['create_event', 'create_deadline', 'create_contact'], true);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{ok:bool,message:string,data?:mixed}
     */
    private static function createEvent(array $arguments, int $userId, ?array $user): array
    {
        if (!module_enabled($user, 'events')) {
            return ['ok' => false, 'message' => 'Il modulo Calendario non è attivo sul tuo profilo.'];
        }
        $title = trim(mb_substr((string) ($arguments['title'] ?? ''), 0, 120));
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
        if (!module_enabled($user, 'deadlines')) {
            return ['ok' => false, 'message' => 'Il modulo Scadenze non è attivo sul tuo profilo.'];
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
        if ($section === '') {
            $section = 'all';
        }
        $limit = max(1, min(20, (int) ($arguments['limit'] ?? 8)));
        $sections = $section === 'all'
            ? ['events', 'deadlines', 'work_reports', 'contacts', 'transactions', 'quotes', 'orders', 'invoices', 'ddt', 'warehouse']
            : [$section];

        $results = [];
        $total = 0;
        foreach ($sections as $key) {
            $chunk = self::searchSection($key, $query, $userId, $user, $limit);
            if ($chunk === null || $chunk['items'] === []) {
                continue;
            }
            $results[$key] = $chunk;
            $total += count($chunk['items']);
        }

        if ($total === 0) {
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
        ];
        if (!array_key_exists($section, $moduleMap)) {
            return null;
        }
        $module = $moduleMap[$section];
        if ($module !== null && !module_enabled($user, $module)) {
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
               AND e.start_at >= ? AND e.start_at <= ?';
        $params = [...$userIds, $viewerId, $from, $to];
        $needle = trim($query);
        if ($needle !== '') {
            $like = '%' . mb_strtolower($needle) . '%';
            $sql .= ' AND (
                LOWER(COALESCE(e.title, \'\')) LIKE ?
                OR LOWER(COALESCE(e.location, \'\')) LIKE ?
                OR LOWER(COALESCE(e.description, \'\')) LIKE ?
            )';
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
}
