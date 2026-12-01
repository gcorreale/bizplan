<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;

final class AssistantController
{
    public function ask(Request $request): void
    {
        Auth::userId();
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
        $apiKey = trim(Settings::get('ai_api_key', ''));
        $apiUrl = trim(Settings::get('ai_api_url', ''));
        $model = trim(Settings::get('ai_model', 'gpt-4o-mini')) ?: 'gpt-4o-mini';
        if ($apiKey === '' || $apiUrl === '') {
            Response::json([
                'ok' => true,
                'reply' => 'Manca la chiave o l’URL API. Configurali in Amministrazione → Impostazioni.',
            ]);
        }
        $payload = [
            'model' => $model,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Sei l’assistente di BizPlan, gestionale aziendale italiano. Rispondi in italiano, in modo breve e pratico su scadenze, fatture, turni, magazzino e organizzazione.',
                ],
                ['role' => 'user', 'content' => $prompt],
            ],
            'temperature' => 0.4,
        ];
        $ch = curl_init($apiUrl);
        if ($ch === false) {
            Response::json(['ok' => false, 'error' => 'Impossibile contattare l’API.'], 502);
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '') {
            Response::json(['ok' => false, 'error' => 'Nessuna risposta dall’API.'], 502);
        }
        $decoded = json_decode($raw, true);
        $reply = '';
        if (is_array($decoded)) {
            $reply = (string) ($decoded['choices'][0]['message']['content']
                ?? $decoded['content'][0]['text']
                ?? $decoded['output_text']
                ?? '');
        }
        if ($reply === '') {
            Response::json([
                'ok' => false,
                'error' => $code >= 400 ? 'API non disponibile (' . $code . ').' : 'Risposta API non riconosciuta.',
            ], 502);
        }
        Response::json(['ok' => true, 'reply' => trim($reply)]);
    }
}
