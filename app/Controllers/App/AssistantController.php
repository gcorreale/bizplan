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

    public function ask(Request $request): void
    {
        $userId = Auth::userId();
        $user = Auth::user();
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
        $dailyLimit = max(1, (int) Settings::get('ai_daily_limit', '40'));
        $dayKey = 'ai:user:' . $userId . ':' . date('Y-m-d');
        if (RateLimiter::tooMany($dayKey, $dailyLimit, 86400)) {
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
            ['role' => 'user', 'content' => $prompt],
        ];

        $reply = '';
        $toolNotes = [];
        $refresh = false;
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
                    $result = AiAssistantTools::run($name, $args, $userId, $user);
                    if (!empty($result['ok'])) {
                        $toolNotes[] = (string) ($result['message'] ?? $name);
                        if (AiAssistantTools::mutatesData($name)) {
                            $refresh = true;
                        }
                    }
                    $messages[] = [
                        'role' => 'tool',
                        'tool_call_id' => $callId,
                        'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                    ];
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
                Response::json([
                    'ok' => false,
                    'error' => $code >= 400 ? 'API non disponibile (' . $code . ').' : 'Risposta API non riconosciuta.',
                ], 502);
            }
        }

        Response::json(['ok' => true, 'reply' => $reply, 'refresh' => $refresh]);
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
- Per creare appuntamenti usa create_event; scadenze create_deadline; contatti create_contact; movimenti create_transaction; rapportini create_work_report.
- Non dire di aver creato qualcosa se lo strumento non è stato eseguito con successo.
- Per cercare preventivi/ordini/fatture/DDT usa search_documents; magazzino search_warehouse; prima nota list_transactions; rapportini list_work_reports; ricerche miste search_app.
- Per leggere scadenze usa list_deadlines; per il calendario list_events; per i turni list_shifts; per la bacheca/post-it list_board.
- Se uno strumento fallisce, spiega l’errore e cosa manca (es. data, importo o conto).
- Puoi usare **grassetto** Markdown per evidenziare titoli o date.
- Non inventare dati: cita solo ciò che restituiscono gli strumenti e, se utile, i link url.
TXT;
    }

    public function transcribe(Request $request): void
    {
        Auth::userId();
        if (Settings::get('ai_enabled', '0') !== '1') {
            Response::json(['ok' => false, 'error' => 'Assistente AI non configurato.'], 503);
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
        AiUsage::record(Auth::userId(), 'transcribe', $whisperModel, $usage);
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
