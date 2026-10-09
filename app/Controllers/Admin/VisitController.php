<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\View;
use App\Models\Visit;

final class VisitController
{
    public function index(Request $request): void
    {
        $filters = Visit::filtersFrom($request);
        View::render('admin.visits', [
            'title' => 'Visite al sito',
            'filters' => $filters,
            'report' => Visit::report($filters),
        ], 'admin');
    }
}
