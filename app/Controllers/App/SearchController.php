<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Services\EverythingSearch;

final class SearchController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $user = Auth::user();
        $q = trim($request->string('q'));
        $tipo = trim($request->string('tipo'));
        if ($tipo !== '' && !isset(EverythingSearch::typeLabels()[$tipo])) {
            $tipo = '';
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));

        $result = EverythingSearch::search($uid, $user, $q, $tipo !== '' ? $tipo : null);
        $allItems = $result['items'];
        // Con filtro tipo i counts restano sulla ricerca filtrata; per i chip
        // ricalcola i conteggi globali se c'è una query.
        $counts = $result['counts'];
        if ($q !== '' && $tipo !== '') {
            $global = EverythingSearch::search($uid, $user, $q, null);
            $counts = $global['counts'];
            $result['total'] = $global['total'];
        }

        [$items, $page, $totalPages, $totalRows] = paginate_slice($allItems, $page, $perPage);
        $grouped = [];
        foreach ($items as $item) {
            $key = (string) ($item['type'] ?? '');
            if ($key === '') {
                continue;
            }
            $grouped[$key][] = $item;
        }

        View::render('app.search', [
            'title' => $q !== '' ? ('Cerca: ' . $q) : 'Cerca',
            'q' => $q,
            'tipo' => $tipo,
            'tokens' => $result['tokens'],
            'counts' => $counts,
            'total' => (int) ($result['total'] ?? array_sum($counts)),
            'grouped' => $grouped,
            'typeLabels' => EverythingSearch::typeLabels(),
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
        ], 'app');
    }
}
