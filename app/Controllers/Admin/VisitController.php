<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\View;
use App\Models\Visit;

final class VisitController
{
    public function index(Request $request): void
    {
        $latest = Database::fetchAll('SELECT * FROM visits ORDER BY visited_at DESC LIMIT 100');
        View::render('admin.visits', [
            'title' => 'Visite al sito',
            'byDay' => Visit::byDay(30),
            'topPages' => Visit::topPages(20),
            'latest' => $latest,
            'today' => Visit::countSince(date('Y-m-d 00:00:00')),
            'week' => Visit::countSince(date('Y-m-d 00:00:00', strtotime('-7 days') ?: time())),
            'unique' => Visit::uniqueIps(date('Y-m-d 00:00:00', strtotime('-30 days') ?: time())),
        ], 'admin');
    }
}
