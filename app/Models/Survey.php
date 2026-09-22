<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;

final class Survey extends Model
{
    protected static string $table = 'surveys';

    /** @var list<string> */
    protected static array $fillable = ['title', 'intro', 'placement', 'is_active', 'is_required'];

    /** @return array<string, string> */
    public static function placements(): array
    {
        return [
            'register' => 'Durante la registrazione',
            'app' => 'Durante l\'utilizzo',
        ];
    }

    /** @return array<string, mixed>|null */
    public static function forPlacement(string $placement): ?array
    {
        if (!isset(self::placements()[$placement])) {
            return null;
        }
        $survey = Database::fetch(
            'SELECT * FROM surveys WHERE placement = ? AND is_active = 1 ORDER BY id DESC LIMIT 1',
            [$placement]
        );
        if ($survey === null) {
            return null;
        }
        $survey['questions'] = self::questions((int) $survey['id']);
        return $survey;
    }

    /** @return array<string, mixed>|null */
    public static function pendingFor(int $userId): ?array
    {
        $survey = self::forPlacement('app');
        if ($survey === null || $survey['questions'] === []) {
            return null;
        }
        if (self::hasResponse((int) $survey['id'], $userId)) {
            return null;
        }
        if ((int) Session::get('survey_skip_' . $survey['id'], 0) === 1) {
            return null;
        }
        return $survey;
    }

    /** @return list<array<string, mixed>> */
    public static function questions(int $surveyId): array
    {
        return Database::fetchAll(
            'SELECT * FROM survey_questions WHERE survey_id = ? ORDER BY sort_order, id',
            [$surveyId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function adminList(): array
    {
        return Database::fetchAll(
            'SELECT s.*,
                (SELECT COUNT(*) FROM survey_responses r WHERE r.survey_id = s.id) AS responses
             FROM surveys s ORDER BY s.id DESC'
        );
    }

    public static function hasResponse(int $surveyId, int $userId): bool
    {
        return Database::fetch(
            'SELECT id FROM survey_responses WHERE survey_id = ? AND user_id = ?',
            [$surveyId, $userId]
        ) !== null;
    }

    /**
     * @param list<array<string, mixed>> $questions
     * @return array<int, string>
     */
    public static function readAnswers(Request $request, array $questions): array
    {
        $posted = $request->input('survey', []);
        if (!is_array($posted)) {
            $posted = [];
        }
        $answers = [];
        foreach ($questions as $question) {
            $id = (int) $question['id'];
            $value = $posted[$id] ?? $posted[(string) $id] ?? '';
            $answers[$id] = is_string($value) ? trim($value) : '';
        }
        return $answers;
    }

    /**
     * @param array<string, mixed> $survey
     * @param array<int, string> $answers
     * @return array<string, string>
     */
    public static function validateAnswers(array $survey, array $answers): array
    {
        $errors = [];
        $required = (int) ($survey['is_required'] ?? 0) === 1;
        foreach ($survey['questions'] as $question) {
            $id = (int) $question['id'];
            $value = $answers[$id] ?? '';
            if ($value === '') {
                if ($required) {
                    $errors['survey_' . $id] = 'Risposta richiesta.';
                }
                continue;
            }
            if (strlen($value) > 500) {
                $errors['survey_' . $id] = 'Massimo 500 caratteri.';
                continue;
            }
            if ($question['kind'] === 'single') {
                $options = self::options((string) $question['options']);
                if (!in_array($value, $options, true)) {
                    $errors['survey_' . $id] = 'Scegli una delle opzioni.';
                }
            }
        }
        return $errors;
    }

    /** @param array<int, string> $answers */
    public static function storeResponse(int $surveyId, int $userId, array $answers): void
    {
        $filled = array_filter($answers, static fn ($value) => $value !== '');
        if ($filled === [] || self::hasResponse($surveyId, $userId)) {
            return;
        }
        $responseId = Database::insert(
            'INSERT INTO survey_responses (survey_id, user_id) VALUES (?, ?)',
            [$surveyId, $userId]
        );
        foreach ($filled as $questionId => $answer) {
            Database::insert(
                'INSERT INTO survey_answers (response_id, question_id, answer) VALUES (?, ?, ?)',
                [$responseId, (int) $questionId, $answer]
            );
        }
    }

    /** @return list<array{answer: string, total: int}> */
    public static function breakdown(int $questionId): array
    {
        return Database::fetchAll(
            'SELECT answer, COUNT(*) AS total FROM survey_answers WHERE question_id = ? GROUP BY answer ORDER BY total DESC',
            [$questionId]
        );
    }

    /**
     * @param list<array{id: int, prompt: string, kind: string, options: string}> $rows
     */
    public static function syncQuestions(int $surveyId, array $rows): ?string
    {
        $order = 0;
        foreach ($rows as $row) {
            if ($row['id'] > 0 && $row['prompt'] === '') {
                $used = Database::fetch('SELECT id FROM survey_answers WHERE question_id = ? LIMIT 1', [$row['id']]);
                if ($used !== null) {
                    return 'Non puoi togliere una domanda che ha già risposte.';
                }
                Database::execute('DELETE FROM survey_questions WHERE id = ? AND survey_id = ?', [$row['id'], $surveyId]);
                continue;
            }
            if ($row['prompt'] === '') {
                continue;
            }
            if ($row['id'] > 0) {
                Database::execute(
                    'UPDATE survey_questions SET prompt = ?, kind = ?, options = ?, sort_order = ? WHERE id = ? AND survey_id = ?',
                    [$row['prompt'], $row['kind'], $row['options'], $order, $row['id'], $surveyId]
                );
            } else {
                Database::insert(
                    'INSERT INTO survey_questions (survey_id, prompt, kind, options, sort_order) VALUES (?, ?, ?, ?, ?)',
                    [$surveyId, $row['prompt'], $row['kind'], $row['options'], $order]
                );
            }
            $order++;
        }
        return null;
    }

    public static function keepSingleActive(int $id): void
    {
        $survey = self::find($id);
        if ($survey === null || (int) $survey['is_active'] !== 1) {
            return;
        }
        Database::execute(
            'UPDATE surveys SET is_active = 0 WHERE placement = ? AND id != ?',
            [$survey['placement'], $id]
        );
    }

    public static function deleteById(int $id): void
    {
        $responses = Database::fetchAll('SELECT id FROM survey_responses WHERE survey_id = ?', [$id]);
        foreach ($responses as $response) {
            Database::execute('DELETE FROM survey_answers WHERE response_id = ?', [(int) $response['id']]);
        }
        Database::execute('DELETE FROM survey_responses WHERE survey_id = ?', [$id]);
        Database::execute('DELETE FROM survey_questions WHERE survey_id = ?', [$id]);
        parent::deleteById($id);
    }

    /** @return list<string> */
    public static function options(string $raw): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $out = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '') {
                $out[] = $line;
            }
        }
        return $out;
    }
}
