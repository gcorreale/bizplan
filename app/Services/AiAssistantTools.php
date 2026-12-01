<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Deadline;
use App\Models\Event;
use App\Models\HouseholdAccess;

/**
 * Tool OpenAI-compatible usati dall’assistente: crea eventi e legge scadenze reali.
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
        }
        if (module_enabled($user, 'deadlines')) {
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
            'list_deadlines' => self::listDeadlines($arguments, $userId, $user),
            default => ['ok' => false, 'message' => 'Strumento sconosciuto: ' . $name],
        };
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
            ];
        }

        return [
            'ok' => true,
            'message' => $items === [] ? 'Nessuna scadenza trovata con questi filtri.' : ('Trovate ' . count($items) . ' scadenze.'),
            'data' => ['items' => $items, 'count' => count($items)],
        ];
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
