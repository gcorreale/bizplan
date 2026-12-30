<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
use App\Models\AiUsage;
use App\Services\AiAssistantTools;

final class AssistantController
{
    private const MAX_TOOL_ROUNDS = 4;
    private const MAX_HISTORY = 12;

    public function ask(Request $request): void
    {
        $userId = Auth::userId();
        $user = Auth::user();
        if (is_array($user)) {
            $user['id'] = $userId;
        }

        $confirmRaw = trim($request->string('confirm_actions'));
        if ($confirmRaw !== '') {
            $this->confirmActions($request, $userId, $user, $confirmRaw);
            return;
        }

        $prompt = trim(mb_substr($request->string('message'), 0, 2000));
        if ($prompt === '') {
            Response::json(['ok' => false, 'error' => 'Scrivi una domanda.'], 422);
        }
        if (Settings::get('ai_enabled', '0') !== '1') {
            Response::json([
                'ok' => true,
                'reply' => 'L’assistente AI non è ancora configurato. L’amministratore può collegare un’API da Impostazioni.',
            ]);
        }
        if ($this->dailyLimitReached($userId)) {
            Response::json([
                'ok' => false,
                'error' => 'Hai raggiunto il limite giornaliero dell’assistente. Riprova più tardi.',
                'limit' => true,
            ], 429);
        }
        $apiKey = trim(Settings::get('ai_api_key', ''));
        $apiUrl = trim(Settings::get('ai_api_url', ''));
        $model = trim(Settings::get('ai_model', 'gpt-4o-mini')) ?: 'gpt-4o-mini';
        if ($apiKey === '' || $apiUrl === '') {
            Response::json([
                'ok' => true,
                'reply' => 'Manca la chiave o l’URL API. Configurali in Amministrazione → Impostazioni.',
            ]);
        }

        $tools = AiAssistantTools::definitions($user);
        $messages = [
            [
                'role' => 'system',
                'content' => self::systemPrompt($user),
            ],
        ];
        foreach (self::parseHistory($request->string('history')) as $turn) {
            $messages[] = $turn;
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];

        $reply = '';
        $toolNotes = [];
        $refresh = false;
        $pendingActions = [];
        $decoded = null;
        for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {
            $payload = [
                'model' => $model,
                'messages' => $messages,
                'temperature' => 0.3,
            ];
            if ($tools !== []) {
                $payload['tools'] = $tools;
                $payload['tool_choice'] = 'auto';
            }
            $decoded = self::chatCompletions($apiUrl, $apiKey, $payload);
            if ($decoded === null) {
                Response::json(['ok' => false, 'error' => 'Nessuna risposta dall’API.'], 502);
            }
            $code = (int) ($decoded['_http_code'] ?? 0);
            if ($code === 429) {
                Response::json([
                    'ok' => false,
                    'error' => 'Riprova più tardi.',
                    'limit' => true,
                ], 429);
            }
            $usage = is_array($decoded['usage'] ?? null) ? $decoded['usage'] : null;
            AiUsage::record($userId, 'chat', $model, $usage);
            $choice = is_array($decoded['choices'][0] ?? null) ? $decoded['choices'][0] : [];
            $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
            $toolCalls = $message['tool_calls'] ?? null;
            if (is_array($toolCalls) && $toolCalls !== []) {
                $messages[] = [
                    'role' => 'assistant',
                    'content' => $message['content'] ?? null,
                    'tool_calls' => $toolCalls,
                ];
                $mutatingCalls = [];
                foreach ($toolCalls as $call) {
                    if (!is_array($call)) {
                        continue;
                    }
                    $callId = (string) ($call['id'] ?? ('call_' . bin2hex(random_bytes(4))));
                    $fn = is_array($call['function'] ?? null) ? $call['function'] : [];
                    $name = (string) ($fn['name'] ?? '');
                    $rawArgs = (string) ($fn['arguments'] ?? '{}');
                    $args = json_decode($rawArgs, true);
                    if (!is_array($args)) {
                        $args = [];
                    }
                    if (AiAssistantTools::mutatesData($name)) {
                        $mutatingCalls[] = [
                            'call_id' => $callId,
                            'name' => $name,
                            'arguments' => $args,
                        ];
                        continue;
                    }
                    $result = AiAssistantTools::run($name, $args, $userId, $user);
                    if (!empty($result['ok'])) {
                        $toolNotes[] = (string) ($result['message'] ?? $name);
                    }
                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $callId,
                        'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                    ];
                }
                if ($mutatingCalls !== []) {
                    foreach ($mutatingCalls as $pending) {
                        $summary = AiAssistantTools::summarizeAction($pending['name'], $pending['arguments']);
                        $pendingActions[] = [
                            'name' => $pending['name'],
                            'arguments' => $pending['arguments'],
                            'summary' => $summary,
                        ];
                        $messages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $pending['call_id'],
                            'content' => json_encode([
                                'ok' => false,
                                'needs_confirmation' => true,
                                'message' => 'In attesa di conferma utente: ' . $summary,
                            ], JSON_UNESCAPED_UNICODE),
                        ];
                    }
                    $lines = array_map(
                        static fn (array $row): string => '• ' . (string) ($row['summary'] ?? ''),
                        $pendingActions
                    );
                    $reply = "Sto per salvare:\n" . implode("\n", $lines) . "\n\nConfermi?";
                    Response::json([
                        'ok' => true,
                        'reply' => $reply,
                        'needs_confirm' => true,
                        'pending_actions' => $pendingActions,
                        'refresh' => false,
                    ]);
                }
                continue;
            }
            $reply = trim((string) ($message['content']
                ?? $decoded['content'][0]['text']
                ?? $decoded['output_text']
                ?? ''));
            break;
        }

        if ($reply === '') {
            if ($toolNotes !== []) {
                $reply = implode(' ', $toolNotes);
            } else {
                $code = (int) ($decoded['_http_code'] ?? 0);
                if ($code === 429) {
                    Response::json([
                        'ok' => false,
                        'error' => 'Riprova più tardi.',
                        'limit' => true,
                    ], 429);
                }
                Response::json([
                    'ok' => false,
                    'error' => $code >= 400 ? 'API non disponibile (' . $code . ').' : 'Risposta API non riconosciuta.',
                ], 502);
            }
        }

        Response::json(['ok' => true, 'reply' => $reply, 'refresh' => $refresh]);
    }

    /**
     * @param array<string, mixed>|null $user
     */
    private function confirmActions(Request $request, int $userId, ?array $user, string $confirmRaw): void
    {
        if (Settings::get('ai_enabled', '0') !== '1') {
            Response::json(['ok' => false, 'error' => 'Assistente AI non configurato.'], 503);
        }
        if ($this->dailyLimitReached($userId)) {
            Response::json([
                'ok' => false,
                'error' => 'Hai raggiunto il limite giornaliero dell’assistente. Riprova più tardi.',
                'limit' => true,
            ], 429);
        }
        $actions = json_decode($confirmRaw, true);
        if (!is_array($actions) || $actions === []) {
            Response::json(['ok' => false, 'error' => 'Nessuna azione da confermare.'], 422);
        }
        $notes = [];
        $refresh = false;
        $okCount = 0;
        foreach (array_slice($actions, 0, 5) as $action) {
            if (!is_array($action)) {
                continue;
            }
            $name = (string) ($action['name'] ?? '');
            if (!AiAssistantTools::mutatesData($name)) {
                continue;
            }
            $args = $action['arguments'] ?? [];
            if (!is_array($args)) {
                $args = [];
            }
            $result = AiAssistantTools::run($name, $args, $userId, $user);
            $notes[] = (string) ($result['message'] ?? $name);
            if (!empty($result['ok'])) {
                $okCount++;
                $refresh = true;
            }
        }
        if ($notes === []) {
            Response::json(['ok' => false, 'error' => 'Nessuna scrittura valida da confermare.'], 422);
        }
        Response::json([
            'ok' => $okCount > 0,
            'reply' => implode(' ', $notes),
            'refresh' => $refresh,
        ]);
    }

    private function dailyLimitReached(int $userId): bool
    {
        $dailyLimit = max(1, \App\Services\Subscription::aiDailyLimit($userId));
        $dayKey = 'ai:user:' . $userId . ':' . date('Y-m-d');

        return RateLimiter::tooMany($dayKey, $dailyLimit, 86400);
    }

    /**
     * @return list<array{role:string,content:string}>
     */
    private static function parseHistory(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $role = (string) ($row['role'] ?? '');
            if ($role !== 'user' && $role !== 'assistant') {
                continue;
            }
            $content = trim(mb_substr((string) ($row['content'] ?? ''), 0, 2000));
            if ($content === '') {
                continue;
            }
            $out[] = ['role' => $role, 'content' => $content];
        }
        if (count($out) > self::MAX_HISTORY) {
            $out = array_slice($out, -self::MAX_HISTORY);
        }

        return $out;
    }

    private static function systemPrompt(?array $user): string
    {
        $tz = Settings::get('timezone', 'Europe/Rome') ?: 'Europe/Rome';
        $now = (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d H:i');
        $name = trim((string) ($user['name'] ?? ''));
        $who = $name !== '' ? $name : 'utente';

        return <<<TXT
Sei l’assistente di BizPlan, gestionale aziendale italiano. Rispondi in italiano, in modo breve e pratico.
Utente: {$who}. Ora corrente ({$tz}): {$now}.

Regole importanti:
- Per creare appuntamenti usa create_event; scadenze create_deadline; contatti create_contact; movimenti create_transaction; rapportini create_work_report; schede contabili create_ledger.
- Le create_* non salvano subito: il sistema chiederà conferma all’utente. Usa comunque lo strumento quando l’intento è chiaro.
- Non dire di aver creato qualcosa se lo strumento non è stato eseguito con successo.
- Non modificare e non cancellare schede contabili esistenti: puoi solo cercarle o proporne una nuova.
- Per una scheda contabile servono soggetto, data fattura YYYY-MM-DD, imponibile, IVA %, dare, avere, descrizione pagamento e centro di costo. La descrizione è facoltativa. Cassa % e ritenuta % se mancano valgono 0.
- Per cercare preventivi/ordini/fatture/DDT usa search_documents; magazzino search_warehouse; prima nota list_transactions; schede contabili list_ledgers; rapportini list_work_reports; ricerche miste search_app (stesse entità di Everything).
- Per leggere dati usa: list_deadlines (anche filtro cost_center), list_events, list_contacts, list_transactions, list_ledgers, list_work_reports, list_shifts, list_board, list_documents, list_files, list_people, list_roles, list_shopping, list_categories.
- Per le previsioni usa solo forecast_summary e ripeti le cifre restituite. Non inventare saldi, ritardi, accantonamenti o margini. Se lo storico è scarso, dillo.
- Se uno strumento fallisce, spiega l’errore e cosa manca (es. data, importo o conto).
- Usa la cronologia dei messaggi per ricordare contesto recente (nomi, date, importi già detti).
- Puoi usare **grassetto** Markdown per evidenziare titoli o date.
- Non inventare dati: cita solo ciò che restituiscono gli strumenti e, se utile, i link url.
TXT;
    }

    public function transcribe(Request $request): void
    {
        $userId = Auth::userId();
        if (Settings::get('ai_enabled', '0') !== '1') {
            Response::json(['ok' => false, 'error' => 'Assistente AI non configurato.'], 503);
        }
        if ($this->dailyLimitReached($userId)) {
            Response::json([
                'ok' => false,
                'error' => 'Hai raggiunto il limite giornaliero dell’assistente. Riprova più tardi.',
                'limit' => true,
            ], 429);
        }
        $apiKey = trim(Settings::get('ai_api_key', ''));
        $apiUrl = trim(Settings::get('ai_api_url', ''));
        if ($apiKey === '' || $apiUrl === '') {
            Response::json(['ok' => false, 'error' => 'Manca la chiave o l’URL API.'], 503);
        }
        $file = $request->file('audio');
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::json(['ok' => false, 'error' => 'Audio non ricevuto.'], 422);
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            Response::json(['ok' => false, 'error' => 'File audio non valido.'], 422);
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size < 800 || $size > 8_000_000) {
            Response::json(['ok' => false, 'error' => 'Registrazione troppo corta o troppo grande.'], 422);
        }
        $mime = (string) ($file['type'] ?? 'audio/webm');
        $ext = match (true) {
            str_contains($mime, 'mp4'), str_contains($mime, 'm4a') => 'm4a',
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'mpeg'), str_contains($mime, 'mp3') => 'mp3',
            str_contains($mime, 'wav') => 'wav',
            default => 'webm',
        };
        $transcribeUrl = self::transcriptionEndpoint($apiUrl);
        $cfile = new \CURLFile($tmp, $mime !== '' ? $mime : 'application/octet-stream', 'voice.' . $ext);
        $ch = curl_init($transcribeUrl);
        if ($ch === false) {
            Response::json(['ok' => false, 'error' => 'Impossibile contattare l’API vocale.'], 502);
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
            CURLOPT_POSTFIELDS => [
                'file' => $cfile,
                'model' => trim(Settings::get('ai_transcribe_model', 'whisper-1')) ?: 'whisper-1',
                'language' => 'it',
                'response_format' => 'json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '') {
            Response::json(['ok' => false, 'error' => 'Nessuna risposta dall’API vocale.'], 502);
        }
        if ($code === 429) {
            Response::json([
                'ok' => false,
                'error' => 'Riprova più tardi.',
                'limit' => true,
            ], 429);
        }
        $decoded = json_decode($raw, true);
        $text = is_array($decoded) ? trim((string) ($decoded['text'] ?? '')) : '';
        if ($text === '') {
            Response::json([
                'ok' => false,
                'error' => $code >= 400
                    ? 'Trascrizione non disponibile (' . $code . '). Verifica che l’API supporti Whisper.'
                    : 'Non ho capito l’audio. Riprova parlando più vicino al microfono.',
            ], 502);
        }
        $whisperModel = trim(Settings::get('ai_transcribe_model', 'whisper-1')) ?: 'whisper-1';
        $usage = is_array($decoded) && is_array($decoded['usage'] ?? null) ? $decoded['usage'] : null;
        AiUsage::record($userId, 'transcribe', $whisperModel, $usage);
        Response::json(['ok' => true, 'text' => $text]);
    }

    private static function transcriptionEndpoint(string $chatUrl): string
    {
        $url = trim($chatUrl);
        if (preg_match('#/chat/completions/?$#i', $url) === 1) {
            return (string) preg_replace('#/chat/completions/?$#i', '/audio/transcriptions', $url);
        }
        if (preg_match('#/v1/?$#i', $url) === 1) {
            return rtrim($url, '/') . '/audio/transcriptions';
        }

        return rtrim($url, '/') . '/audio/transcriptions';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    private static function chatCompletions(string $apiUrl, string $apiKey, array $payload): ?array
    {
        $ch = curl_init($apiUrl);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 45,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '') {
            return ['_http_code' => $code];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['_http_code' => $code];
        }
        $decoded['_http_code'] = $code;

        return $decoded;
    }
}
