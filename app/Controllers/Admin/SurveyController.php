<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Survey;

final class SurveyController
{
    public function index(Request $request): void
    {
        View::render('admin.surveys', [
            'title' => 'Sondaggi',
            'surveys' => Survey::adminList(),
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.survey-form', [
            'title' => 'Nuovo sondaggio',
            'survey' => [
                'id' => 0,
                'title' => '',
                'intro' => '',
                'placement' => 'register',
                'is_active' => 1,
                'is_required' => 0,
            ],
            'questions' => [],
            'breakdowns' => [],
        ], 'admin');
    }

    public function store(Request $request): void
    {
        $data = $this->payload($request);
        $questions = $this->questionRows($request);
        if ($questions === []) {
            Session::flash('error', 'Aggiungi almeno una domanda.');
            Response::redirect('/admin/sondaggi/nuovo');
        }
        $error = $this->questionError($questions);
        if ($error !== null) {
            Session::flash('error', $error);
            Response::redirect('/admin/sondaggi/nuovo');
        }
        $id = Survey::create($data);
        Survey::syncQuestions($id, $questions);
        Survey::keepSingleActive($id);
        Session::flash('success', 'Sondaggio creato.');
        Response::redirect('/admin/sondaggi/' . $id);
    }

    public function edit(Request $request): void
    {
        $survey = $this->find($request);
        $questions = Survey::questions((int) $survey['id']);
        $breakdowns = [];
        foreach ($questions as $question) {
            $breakdowns[(int) $question['id']] = Survey::breakdown((int) $question['id']);
        }
        View::render('admin.survey-form', [
            'title' => 'Modifica sondaggio',
            'survey' => $survey,
            'questions' => $questions,
            'breakdowns' => $breakdowns,
        ], 'admin');
    }

    public function update(Request $request): void
    {
        $survey = $this->find($request);
        $id = (int) $survey['id'];
        $questions = $this->questionRows($request);
        if ($this->filled($questions) === []) {
            Session::flash('error', 'Aggiungi almeno una domanda.');
            Response::redirect('/admin/sondaggi/' . $id);
        }
        $error = $this->questionError($questions);
        if ($error !== null) {
            Session::flash('error', $error);
            Response::redirect('/admin/sondaggi/' . $id);
        }
        Survey::updateById($id, $this->payload($request));
        $syncError = Survey::syncQuestions($id, $questions);
        if ($syncError !== null) {
            Session::flash('error', $syncError);
            Response::redirect('/admin/sondaggi/' . $id);
        }
        Survey::keepSingleActive($id);
        Session::flash('success', 'Sondaggio aggiornato.');
        Response::redirect('/admin/sondaggi/' . $id);
    }

    public function destroy(Request $request): void
    {
        Survey::deleteById((int) $request->param('id'));
        Session::flash('success', 'Sondaggio eliminato.');
        Response::redirect('/admin/sondaggi');
    }

    /** @return array<string, mixed> */
    private function find(Request $request): array
    {
        $survey = Survey::find((int) $request->param('id'));
        if ($survey === null) {
            Response::abort(404);
        }
        return $survey;
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $errors = Validator::validate($request->all(), [
            'title' => 'required|max:140',
            'intro' => 'max:500',
        ]);
        $placement = $request->string('placement');
        if (!isset(Survey::placements()[$placement])) {
            $errors['placement'] = 'Scegli quando mostrarlo.';
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        return [
            'title' => $request->string('title'),
            'intro' => $request->string('intro'),
            'placement' => $placement,
            'is_active' => $request->bool('is_active') ? 1 : 0,
            'is_required' => $request->bool('is_required') ? 1 : 0,
        ];
    }

    /** @return list<array{id: int, prompt: string, kind: string, options: string}> */
    private function questionRows(Request $request): array
    {
        $ids = $request->input('q_id', []);
        $prompts = $request->input('q_prompt', []);
        $kinds = $request->input('q_kind', []);
        $options = $request->input('q_options', []);
        if (!is_array($ids) || !is_array($prompts)) {
            return [];
        }
        $rows = [];
        foreach ($prompts as $index => $prompt) {
            $rows[] = [
                'id' => (int) ($ids[$index] ?? 0),
                'prompt' => is_string($prompt) ? trim($prompt) : '',
                'kind' => (($kinds[$index] ?? '') === 'text') ? 'text' : 'single',
                'options' => is_string($options[$index] ?? null) ? trim($options[$index]) : '',
            ];
        }
        return $rows;
    }

    /** @param list<array{id: int, prompt: string, kind: string, options: string}> $rows */
    private function filled(array $rows): array
    {
        return array_values(array_filter($rows, static fn (array $row) => $row['prompt'] !== ''));
    }

    /** @param list<array{id: int, prompt: string, kind: string, options: string}> $rows */
    private function questionError(array $rows): ?string
    {
        foreach ($rows as $row) {
            if ($row['prompt'] === '') {
                continue;
            }
            if (strlen($row['prompt']) > 180) {
                return 'Ogni domanda può avere al massimo 180 caratteri.';
            }
            if ($row['kind'] === 'single' && count(Survey::options($row['options'])) < 2) {
                return 'Una domanda a scelta deve avere almeno due opzioni, una per riga.';
            }
        }
        return null;
    }
}
