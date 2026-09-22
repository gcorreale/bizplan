<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Consent;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\Survey;

final class SurveyController
{
    public function store(Request $request): void
    {
        if (!Consent::allows('profiling')) {
            Session::flash('error', 'Per rispondere attiva i cookie di profilazione.');
            Response::redirect('/cookie');
        }
        $survey = Survey::pendingFor(Auth::userId());
        if ($survey === null) {
            Response::redirect('/app');
        }
        $answers = Survey::readAnswers($request, $survey['questions']);
        $errors = Survey::validateAnswers($survey, $answers);
        if ($errors !== []) {
            Session::flash('error', 'Completa le risposte richieste.');
            Response::redirect('/app');
        }
        Survey::storeResponse((int) $survey['id'], Auth::userId(), $answers);
        Session::forget('survey_skip_' . $survey['id']);
        Session::flash('success', 'Grazie, risposte registrate.');
        Response::redirect('/app');
    }

    public function later(Request $request): void
    {
        $survey = Survey::forPlacement('app');
        if ($survey !== null && (int) $survey['is_required'] !== 1) {
            Session::set('survey_skip_' . $survey['id'], 1);
        }
        Response::redirect('/app');
    }
}
