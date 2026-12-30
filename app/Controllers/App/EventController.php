<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Services\FilePreview;
use App\Services\RecordAttachments;
use App\Services\Trash;

final class EventController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'events');
        $shared = array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => in_array((int) $m['id'], $ids, true)
        ));
        [$scopeIds, $chi, $scopeLabel] = $this->scope($request->string('chi', 'famiglia'), $uid, $shared, $ids);
        $year = $request->int('year', (int) date('Y'));
        $month = $request->int('month', (int) date('n'));
        $selectedDay = $request->int('day', 0);
        // «Vai alla data»: salta a giorno/mese/settimana senza perdere filtri in query.
        $gotoDate = parse_date_ymd($request->string('data'));
        $periodo = $request->string('periodo') === 'tutti' ? 'tutti' : '';
        if ($gotoDate !== '') {
            $year = (int) substr($gotoDate, 0, 4);
            $month = (int) substr($gotoDate, 5, 2);
            $selectedDay = (int) substr($gotoDate, 8, 2);
            $periodo = '';
        }
        $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $end = date('Y-m-t 23:59:59', strtotime($start) ?: time());
        $days = (int) date('t', strtotime($start) ?: time());
        if ($selectedDay < 1 || $selectedDay > $days) {
            $selectedDay = 0;
        }
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $monthEnd = date('Y-m-t', strtotime($start) ?: time());
        $tipo = $request->string('tipo', 'tutti');
        if (!in_array($tipo, ['tutti', 'eventi', 'scadenze'], true)) {
            $tipo = 'tutti';
        }
        $stato = $request->string('stato', 'attivi');
        if (!in_array($stato, ['attivi', 'disattivati', 'tutti'], true)) {
            $stato = 'attivi';
        }
        $eventStatus = match ($stato) {
            'disattivati' => 'inactive',
            'tutti' => 'all',
            default => 'active',
        };
        $vista = $request->string('vista', 'griglia');
        if (!in_array($vista, ['griglia', 'elenco', 'settimanale'], true)) {
            $vista = 'griglia';
        }
        if ($periodo === 'tutti') {
            $selectedDay = 0;
        }
        $costCenter = mb_substr(trim($request->string('centro_costo')), 0, 120);
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        $q = mb_substr(trim($request->string('q')), 0, 120);
        $dateFrom = parse_date_ymd($request->string('dal'));
        $dateTo = parse_date_ymd($request->string('al'));
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $weekStart = '';
        $weekEnd = '';
        $weekDates = [];
        if ($vista === 'settimanale') {
            $anchor = $gotoDate !== '' ? $gotoDate : parse_date_ymd($request->string('settimana'));
            if ($anchor === '') {
                if ($selectedDay > 0) {
                    $anchor = sprintf('%04d-%02d-%02d', $year, $month, $selectedDay);
                } elseif ((int) $year === (int) date('Y') && (int) $month === (int) date('n')) {
                    $anchor = date('Y-m-d');
                } else {
                    $anchor = sprintf('%04d-%02d-01', $year, $month);
                }
            }
            [$weekStart, $weekEnd] = week_containing($anchor);
            $weekStart = week_monday($weekStart);
            $base = new \DateTimeImmutable($weekStart);
            for ($i = 0; $i < 7; $i++) {
                $weekDates[] = $base->modify('+' . $i . ' days')->format('Y-m-d');
            }
            $weekEnd = $weekDates[6] ?? $weekEnd;
            $year = (int) substr($weekStart, 0, 4);
            $month = (int) substr($weekStart, 5, 2);
            $monthStart = sprintf('%04d-%02d-01', $year, $month);
            $monthEnd = date('Y-m-t', strtotime($monthStart) ?: time());
            $days = (int) date('t', strtotime($monthStart) ?: time());
            $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
            if ($selectedDay < 1 || $selectedDay > $days) {
                $selectedDay = 0;
            }
        }
        $rangeStartDate = $monthStart;
        $rangeEndDate = $monthEnd;
        if ($vista === 'settimanale' && $weekStart !== '' && $weekEnd !== '') {
            $rangeStartDate = $weekStart;
            $rangeEndDate = $weekEnd;
        }
        if ($periodo === 'tutti') {
            // Tutti i periodi che il calendario può elencare, poi Dal/Al e la ricerca restringono.
            $rangeStartDate = '1970-01-01';
            $rangeEndDate = '2099-12-31';
        }
        if ($dateFrom !== '' && $dateFrom < $rangeStartDate) {
            $rangeStartDate = $dateFrom;
        }
        if ($dateTo !== '' && $dateTo > $rangeEndDate) {
            $rangeEndDate = $dateTo;
        }
        $events = $tipo === 'scadenze' ? [] : Event::inCalendarRange(
            $scopeIds,
            $rangeStartDate . ' 00:00:00',
            $rangeEndDate . ' 23:59:59',
            $uid,
            $eventStatus
        );
        // Le scadenze disattivate restano fuori dal calendario, come prima.
        // Con Stato eventi = Disattivati si elencano solo gli avvenimenti da riattivare.
        $deadlines = ($tipo === 'eventi' || $stato === 'disattivati')
            ? []
            : Deadline::inRange($scopeIds, $rangeStartDate, $rangeEndDate, $uid);
        if ($costCenter !== '') {
            $events = $this->filterByCostCenter($events, $costCenter);
            $deadlines = $this->filterByCostCenter($deadlines, $costCenter);
        }
        if ($q !== '') {
            $events = $this->filterEventsByQuery($events, $q);
            $deadlines = $this->filterDeadlinesByQuery($deadlines, $q);
        }
        $expandFrom = $dateFrom !== '' ? $dateFrom : $rangeStartDate;
        $expandTo = $dateTo !== '' ? $dateTo : $rangeEndDate;
        if ($dateFrom !== '' || $dateTo !== '') {
            $events = $this->filterEventsByDateRange($events, $dateFrom, $dateTo);
        }
        // Occorrenze giornaliere per Ricorda «Dal..al» (e giorno di inizio), senza duplicati sullo stesso giorno.
        $events = event_expand_calendar_occurrences($events, $expandFrom, $expandTo);
        // Occorrenze giornaliere per Ricorda «Dal..al» (e due_on), senza duplicati sullo stesso giorno.
        $deadlines = deadline_expand_calendar_occurrences($deadlines, $expandFrom, $expandTo);
        $costCenterOptions = $this->mergeCostCenters(
            Event::costCenters($scopeIds, $uid),
            Deadline::costCenters($scopeIds, $uid)
        );
        $printEvents = $events;
        $printDeadlines = $deadlines;
        if ($selectedDay > 0) {
            $day = sprintf('%04d-%02d-%02d', $year, $month, $selectedDay);
            $printEvents = array_values(array_filter(
                $printEvents,
                static fn (array $row): bool => event_occurrence_day($row) === $day
            ));
            $printDeadlines = array_values(array_filter(
                $printDeadlines,
                static fn (array $row): bool => deadline_occurrence_day($row) === $day
            ));
        }
        $printQuery = array_filter([
            'year' => (string) $year,
            'month' => (string) $month,
            'day' => $selectedDay > 0 ? (string) $selectedDay : null,
            'chi' => (string) $chi,
            'tipo' => $tipo,
            'stato' => $stato !== 'attivi' ? $stato : null,
            'centro_costo' => $costCenter !== '' ? $costCenter : null,
            'q' => $q !== '' ? $q : null,
            'dal' => $dateFrom !== '' ? $dateFrom : null,
            'al' => $dateTo !== '' ? $dateTo : null,
            'vista' => $vista !== 'griglia' ? $vista : null,
            'settimana' => $vista === 'settimanale' && $weekStart !== '' ? $weekStart : null,
            'periodo' => $periodo === 'tutti' ? 'tutti' : null,
            'stampa' => '1',
        ], static fn ($v) => $v !== null && $v !== '');
        if ($request->string('stampa') === '1') {
            View::render('app.events-print', [
                'title' => 'Stampa calendario',
                'items' => $this->printItems($printEvents, $printDeadlines),
                'year' => $year,
                'month' => $month,
                'day' => $selectedDay,
                'chi' => $chi,
                'tipo' => $tipo,
                'costCenterFilter' => $costCenter,
                'q' => $q,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'periodo' => $periodo,
                'scopeLabel' => $scopeLabel,
            ], '');
        }
        View::render('app.events', [
            'title' => 'Calendario',
            'events' => $events,
            'deadlines' => $deadlines,
            'people' => $shared,
            'shared' => $shared,
            'chi' => $chi,
            'tipo' => $tipo,
            'stato' => $stato,
            'vista' => $vista,
            'costCenterFilter' => $costCenter,
            'costCenterOptions' => $costCenterOptions,
            'q' => $q,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'periodo' => $periodo,
            'perPage' => $perPage,
            'page' => $page,
            'scopeLabel' => $scopeLabel,
            'currentUserId' => $uid,
            'year' => $year,
            'month' => $month,
            'daysInMonth' => $days,
            'startWeekday' => (int) date('N', strtotime($start) ?: time()),
            'selectedDay' => $selectedDay,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'weekDates' => $weekDates,
            'printUrl' => '/app/avvenimenti?' . http_build_query($printQuery),
        ], 'app');
    }

    /**
     * @param list<array<string, mixed>> $events
     * @param list<array<string, mixed>> $deadlines
     * @return list<array<string, mixed>>
     */
    private function printItems(array $events, array $deadlines): array
    {
        $items = [];
        foreach ($events as $event) {
            $event['_kind'] = 'event';
            $items[] = $event;
        }
        foreach ($deadlines as $deadline) {
            $deadline['_kind'] = 'deadline';
            $items[] = $deadline;
        }
        usort($items, static function (array $a, array $b): int {
            $aKey = ($a['_kind'] ?? '') === 'deadline'
                ? (deadline_occurrence_day($a) . ' 00:00:00')
                : (event_occurrence_day($a) . ' ' . substr((string) ($a['start_at'] ?? '00:00:00'), 11));
            $bKey = ($b['_kind'] ?? '') === 'deadline'
                ? (deadline_occurrence_day($b) . ' 00:00:00')
                : (event_occurrence_day($b) . ' ' . substr((string) ($b['start_at'] ?? '00:00:00'), 11));
            $cmp = strcmp($aKey, $bKey);
            if ($cmp !== 0) {
                return $cmp;
            }

            return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
        });

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function filterByCostCenter(array $rows, string $costCenter): array
    {
        $needle = mb_strtolower(trim($costCenter));
        if ($needle === '') {
            return $rows;
        }
        $out = [];
        foreach ($rows as $row) {
            if (mb_strtolower(trim((string) ($row['cost_center'] ?? ''))) === $needle) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     * @return list<string>
     */
    private function mergeCostCenters(array $a, array $b): array
    {
        $names = [];
        foreach ([...$a, ...$b] as $value) {
            $trim = trim((string) $value);
            if ($trim !== '') {
                $names[$trim] = $trim;
            }
        }
        $list = array_values($names);
        usort($list, static fn (string $x, string $y): int => strcasecmp($x, $y));

        return $list;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function filterEventsByQuery(array $rows, string $q): array
    {
        $needle = mb_strtolower($q);
        $out = [];
        foreach ($rows as $row) {
            $hay = mb_strtolower(
                trim((string) ($row['title'] ?? '')) . ' '
                . trim((string) ($row['location'] ?? '')) . ' '
                . trim((string) ($row['description'] ?? '')) . ' '
                . trim((string) ($row['cost_center'] ?? '')) . ' '
                . trim((string) ($row['url'] ?? '')) . ' '
                . trim((string) ($row['owner_name'] ?? ''))
            );
            if ($hay !== '' && mb_strpos($hay, $needle) !== false) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function filterDeadlinesByQuery(array $rows, string $q): array
    {
        $needle = mb_strtolower($q);
        $out = [];
        foreach ($rows as $row) {
            $hay = mb_strtolower(
                trim((string) ($row['title'] ?? '')) . ' '
                . trim((string) ($row['recipient'] ?? '')) . ' '
                . trim((string) ($row['description'] ?? '')) . ' '
                . trim((string) ($row['cost_center'] ?? '')) . ' '
                . trim((string) ($row['url'] ?? '')) . ' '
                . trim((string) ($row['owner_name'] ?? ''))
            );
            if ($hay !== '' && mb_strpos($hay, $needle) !== false) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function filterEventsByDateRange(array $rows, string $from, string $to): array
    {
        $out = [];
        foreach ($rows as $row) {
            $day = substr((string) ($row['start_at'] ?? ''), 0, 10);
            $inStart = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1
                && ($from === '' || $day >= $from)
                && ($to === '' || $day <= $to);
            $remindOverlap = false;
            if (remind_before_normalize($row['remind_before_minutes'] ?? 0) === remind_before_range_minutes()) {
                $remindFrom = substr(trim((string) ($row['remind_from'] ?? '')), 0, 10);
                $remindTo = substr(trim((string) ($row['remind_to'] ?? '')), 0, 10);
                if (
                    preg_match('/^\d{4}-\d{2}-\d{2}$/', $remindFrom) === 1
                    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $remindTo) === 1
                ) {
                    $remindOverlap = ($from === '' || $remindTo >= $from) && ($to === '' || $remindFrom <= $to);
                }
            }
            if (!$inStart && !$remindOverlap) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $payload = $this->payload($request, $uid);
        $eventId = Event::create(['user_id' => $uid, 'alert_muted' => 0, ...$payload]);
        $this->storeAttachments($request, $eventId, $uid);
        Session::flash('success', 'Avvenimento creato.');
        $this->redirectToEvent(
            $payload['start_at'],
            $request->string('chi', 'io'),
            $request->string('vista', 'griglia'),
            $request->string('settimana')
        );
    }

    /**
     * @param list<array<string, mixed>> $shared
     * @param list<int> $ids
     * @return array{0:list<int>,1:string,2:string}
     */
    private function scope(string $chi, int $uid, array $shared, array $ids): array
    {
        if ($chi === 'famiglia') {
            return [$ids, 'famiglia', 'Tutta l\'azienda'];
        }
        if ($chi === 'altri') {
            $others = array_values(array_filter($ids, static fn (int $id): bool => $id !== $uid));

            return [$others, 'altri', 'Tutti tranne te'];
        }
        $picked = (int) $chi;
        if ($picked > 0 && in_array($picked, $ids, true) && $picked !== $uid) {
            $name = 'Questo collega';
            foreach ($shared as $member) {
                if ((int) $member['id'] === $picked) {
                    $name = (string) $member['name'];
                    break;
                }
            }

            return [[$picked], (string) $picked, 'Calendario di ' . $name];
        }

        return [[$uid], 'io', 'Solo i tuoi appuntamenti'];
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, int $uid): array
    {
        $errors = Validator::validate($request->all(), [
            'title' => 'required|max:' . Event::TITLE_MAX,
            'start_at' => 'required',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $color = $request->string('color', '#1F5C45');
        $interested = $request->int('interested_user_id');
        if (!in_array($interested, Household::memberIds($uid), true)) {
            $interested = $uid;
        }

        [$remindMinutes, $remindFrom, $remindTo, $remindAllDay] = $this->remindPayload($request);

        return [
            'interested_user_id' => $interested,
            'shared_with_family' => HouseholdAccess::sharedFlag(Auth::userId(), 'events', $request->bool('shared_with_family')),
            'title' => $request->string('title'),
            'description' => $request->string('description'),
            'location' => $request->string('location'),
            'start_at' => str_replace('T', ' ', $request->string('start_at')),
            'end_at' => $request->string('end_at') !== '' ? str_replace('T', ' ', $request->string('end_at')) : null,
            'all_day' => $request->bool('all_day') ? 1 : 0,
            'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? $color : '#1F5C45',
            'remind_before_minutes' => $remindMinutes,
            'remind_from' => $remindFrom,
            'remind_to' => $remindTo,
            'remind_all_day' => $remindAllDay,
            'cost_center' => mb_substr(trim($request->string('cost_center')), 0, 120),
            'url' => $this->optionalUrl($request),
            'job_id' => \App\Models\Job::idForHousehold($request->int('job_id'), $uid),
        ];
    }

    /**
     * @return array{0:int,1:?string,2:?string,3:int}
     */
    private function remindPayload(Request $request): array
    {
        $minutes = remind_before_normalize($request->input('remind_before_minutes', 0));
        $allDay = $request->has('remind_all_day_present')
            ? ($request->bool('remind_all_day') ? 1 : 0)
            : 1;
        $from = null;
        $to = null;
        if ($minutes === remind_before_range_minutes()) {
            $fromDate = trim($request->string('remind_from_date'));
            $toDate = trim($request->string('remind_to_date'));
            $fromTime = trim($request->string('remind_from_time'));
            $toTime = trim($request->string('remind_to_time'));
            $fromRaw = $fromDate . ($allDay === 1 || $fromTime === '' ? '' : (' ' . $fromTime));
            $toRaw = $toDate . ($allDay === 1 || $toTime === '' ? '' : (' ' . $toTime));
            $from = remind_datetime_normalize($fromRaw, $allDay === 1, false);
            $to = remind_datetime_normalize($toRaw, $allDay === 1, true);
            if ($from === null) {
                Validator::fail($request, ['remind_from' => 'Indica la data di inizio del promemoria.']);
            }
            if ($to === null) {
                Validator::fail($request, ['remind_to' => 'Indica la data di fine del promemoria.']);
            }
            $fromTs = remind_datetime_to_ts($from, false);
            $toTs = remind_datetime_to_ts($to, true);
            if ($fromTs === null || $toTs === null || $toTs < $fromTs) {
                Validator::fail($request, ['remind_to' => 'L’intervallo «Dal .. al» non è valido.']);
            }
        }

        return [$minutes, $from, $to, $allDay];
    }

    public function toggle(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        $active = Event::isActive($event) ? 0 : 1;
        Event::updateById((int) $event['id'], [
            'is_active' => $active,
            'alert_muted' => $active === 1 ? 0 : 1,
        ]);
        Session::flash('success', $active === 1 ? 'Avvenimento riattivato.' : 'Avvenimento disattivato.');
        $to = $request->string('to');
        if ($to !== '') {
            Response::redirect(safe_app_path($to, '/app/avvenimenti'));
        }
        $when = strtotime((string) $event['start_at']) ?: time();
        Response::redirect('/app/avvenimenti?' . http_build_query([
            'year' => (int) date('Y', $when),
            'month' => (int) date('n', $when),
            'chi' => 'io',
        ]));
    }

    public function mute(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        if ($id > 0) {
            $event = Event::findAccessible($id, $uid, HouseholdAccess::ACTION_EDIT);
            Event::updateById((int) $event['id'], ['alert_muted' => 1]);
            Session::flash('success', 'Allarme disattivato per questo avvenimento.');
            $to = $request->string('to');
            Response::redirect($to !== '' ? safe_app_path($to, '/app/avvenimenti') : '/app/avvenimenti');
        }
        $ids = HouseholdAccess::visibleMemberIds($uid, 'events');
        foreach (Event::alerting($ids, $uid, date('Y-m-d')) as $row) {
            $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
            if (!HouseholdAccess::canEditRecord($uid, (int) ($row['user_id'] ?? 0), 'events', $shared)) {
                continue;
            }
            Event::updateById((int) $row['id'], ['alert_muted' => 1]);
        }
        Session::flash('success', 'Allarmi silenziati.');
        $to = $request->string('to');
        Response::redirect($to !== '' ? safe_app_path($to, '/app') : '/app');
    }

    private function optionalUrl(Request $request): string
    {
        $url = normalize_optional_http_url($request->string('url'));
        if ($url === null) {
            Validator::fail($request, ['url' => 'Inserisci un URL valido (es. https://esempio.it).']);
        }

        return $url;
    }

    private function redirectToEvent(string $startAt, string $chi = 'io', string $vista = 'griglia', string $settimana = ''): never
    {
        $when = strtotime($startAt) ?: time();
        $dayIso = date('Y-m-d', $when);
        if (!in_array($vista, ['griglia', 'elenco', 'settimanale'], true)) {
            $vista = 'griglia';
        }
        $query = [
            'year' => (int) date('Y', $when),
            'month' => (int) date('n', $when),
            'day' => (int) date('j', $when),
            'chi' => $chi !== '' ? $chi : 'io',
        ];
        if ($vista !== 'griglia') {
            $query['vista'] = $vista;
        }
        if ($vista === 'settimanale') {
            $week = parse_date_ymd($settimana);
            $query['settimana'] = week_monday($week !== '' ? $week : $dayIso);
        }
        Response::redirect('/app/avvenimenti?' . http_build_query($query));
    }

    public function detail(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $event['owner_name'] = record_user_name((int) ($event['user_id'] ?? 0));
        $event['interested_name'] = record_user_name((int) ($event['interested_user_id'] ?? 0));
        $attachments = [];
        foreach (Event::attachments((int) $event['id']) as $file) {
            $file['href'] = '/app/avvenimenti/' . (int) $event['id'] . '/allegati/' . (int) ($file['id'] ?? 0);
            $attachments[] = $file;
        }
        View::render('app.record-detail', [
            'kind' => 'event',
            'heading' => (string) ($event['title'] ?? 'Avvenimento'),
            'record' => $event,
            'attachments' => $attachments,
            'currentUserId' => $uid,
        ], '');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $canEdit = HouseholdAccess::canEditRecord(
            $uid,
            (int) ($event['user_id'] ?? 0),
            'events',
            (int) ($event['shared_with_family'] ?? 0) === 1
        );
        [$returnVista, $returnSettimana] = $this->returnVista($request, $event);
        View::render('app.event-form', [
            'title' => $canEdit ? 'Modifica avvenimento' : 'Dettaglio avvenimento',
            'event' => $event,
            'attachments' => Event::attachments((int) $event['id']),
            'canEditEvent' => $canEdit,
            'people' => Household::members($uid),
            'returnVista' => $returnVista,
            'returnSettimana' => $returnSettimana,
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        $payload = $this->payload($request, $uid);
        Event::updateById((int) $event['id'], $payload);
        $this->storeAttachments($request, (int) $event['id'], $uid);
        $this->removeAttachments($request, $uid);
        Session::flash('success', 'Avvenimento aggiornato.');
        $this->redirectToEvent(
            $payload['start_at'],
            $request->string('chi', 'io'),
            $request->string('vista', 'griglia'),
            $request->string('settimana')
        );
    }

    /**
     * Operazioni massive sull’elenco calendario: Elimina e Disattiva su eventi e scadenze.
     * Si agisce solo sulle voci inviate, con i permessi del singolo record.
     */
    public function bulk(Request $request): void
    {
        $uid = Auth::userId();
        $azione = $request->string('azione');
        $eventIds = $this->postedIds($request->input('event_ids', []));
        $deadlineIds = $this->postedIds($request->input('deadline_ids', []));
        $back = $this->calendarBack($request);
        if (($eventIds === [] && $deadlineIds === []) || !in_array($azione, ['elimina', 'disattiva'], true)) {
            Session::flash('error', 'Seleziona almeno una voce.');
            Response::redirect($back);
        }

        if ($azione === 'disattiva') {
            $eventsDone = 0;
            $deadlinesDone = 0;
            $noPermission = 0;
            foreach ($eventIds as $id) {
                $row = Database::fetch('SELECT * FROM events WHERE id = ? LIMIT 1', [$id]);
                if (!is_array($row)) {
                    $noPermission++;
                    continue;
                }
                $owner = (int) ($row['user_id'] ?? 0);
                $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
                if (!HouseholdAccess::canEditRecord($uid, $owner, 'events', $shared)) {
                    $noPermission++;
                    continue;
                }
                Event::updateById($id, [
                    'is_active' => 0,
                    'alert_muted' => 1,
                ]);
                $eventsDone++;
            }
            foreach ($deadlineIds as $id) {
                $row = Database::fetch('SELECT * FROM deadlines WHERE id = ? LIMIT 1', [$id]);
                if (!is_array($row)) {
                    $noPermission++;
                    continue;
                }
                $owner = (int) ($row['user_id'] ?? 0);
                $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
                if (!HouseholdAccess::canEditRecord($uid, $owner, 'deadlines', $shared)) {
                    $noPermission++;
                    continue;
                }
                Deadline::updateById($id, [
                    'is_active' => 0,
                    'alert_muted' => 1,
                ]);
                $deadlinesDone++;
            }
            $done = $eventsDone + $deadlinesDone;
            $parts = [];
            if ($eventsDone === 1) {
                $parts[] = '1 avvenimento disattivato';
            } elseif ($eventsDone > 1) {
                $parts[] = $eventsDone . ' avvenimenti disattivati';
            }
            if ($deadlinesDone === 1) {
                $parts[] = '1 scadenza disattivata';
            } elseif ($deadlinesDone > 1) {
                $parts[] = $deadlinesDone . ' scadenze disattivate';
            }
            $msg = $parts === [] ? 'Nessuna voce disattivata.' : implode('. ', $parts) . '.';
            if ($noPermission > 0) {
                $msg .= ' ' . ($noPermission === 1 ? '1 saltata (senza permesso).' : $noPermission . ' saltate (senza permesso).');
            }
            Session::flash($done > 0 ? 'success' : 'error', $msg);
            Response::redirect($back);
        }

        $eventsDone = 0;
        $deadlinesDone = 0;
        $noPermission = 0;
        foreach ($eventIds as $id) {
            $row = Database::fetch('SELECT * FROM events WHERE id = ? LIMIT 1', [$id]);
            if (!is_array($row)) {
                $noPermission++;
                continue;
            }
            $owner = (int) ($row['user_id'] ?? 0);
            $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
            if (!HouseholdAccess::canEditRecord($uid, $owner, 'events', $shared)) {
                $noPermission++;
                continue;
            }
            Trash::discardEvent($row, $uid);
            $eventsDone++;
        }
        foreach ($deadlineIds as $id) {
            $row = Database::fetch('SELECT * FROM deadlines WHERE id = ? LIMIT 1', [$id]);
            if (!is_array($row)) {
                $noPermission++;
                continue;
            }
            $owner = (int) ($row['user_id'] ?? 0);
            $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
            if (!HouseholdAccess::canEditRecord($uid, $owner, 'deadlines', $shared)) {
                $noPermission++;
                continue;
            }
            $isAuthor = $owner === $uid;
            $isPrincipal = HouseholdAccess::isPrincipalOf($uid, $owner);
            if (!$isAuthor && !$isPrincipal) {
                $noPermission++;
                continue;
            }
            Trash::discardDeadline($row, $uid);
            $deadlinesDone++;
        }
        $done = $eventsDone + $deadlinesDone;
        $parts = [];
        if ($eventsDone === 1) {
            $parts[] = '1 avvenimento spostato nel cestino';
        } elseif ($eventsDone > 1) {
            $parts[] = $eventsDone . ' avvenimenti spostati nel cestino';
        }
        if ($deadlinesDone === 1) {
            $parts[] = '1 scadenza spostata nel cestino';
        } elseif ($deadlinesDone > 1) {
            $parts[] = $deadlinesDone . ' scadenze spostate nel cestino';
        }
        $msg = $parts === [] ? 'Nessuna voce eliminata.' : implode('. ', $parts) . '.';
        if ($noPermission > 0) {
            $msg .= ' ' . ($noPermission === 1 ? '1 saltata (senza permesso).' : $noPermission . ' saltate (senza permesso).');
        }
        Session::flash($done > 0 ? 'success' : 'error', $msg);
        Response::redirect($back);
    }

    /** @return list<int> */
    private function postedIds(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function calendarBack(Request $request): string
    {
        $to = $request->string('to');

        return $to !== '' ? safe_app_path($to, '/app/avvenimenti') : '/app/avvenimenti';
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        \App\Services\Trash::discardEvent($event, $uid);
        Session::flash('success', 'Avvenimento spostato nel cestino.');
        $to = $request->string('to');
        if ($to !== '') {
            Response::redirect(safe_app_path($to, '/app/avvenimenti'));
        }
        $when = strtotime((string) $event['start_at']) ?: time();
        $vista = $request->string('vista', 'griglia');
        if (!in_array($vista, ['griglia', 'elenco', 'settimanale'], true)) {
            $vista = 'griglia';
        }
        $query = [
            'year' => (int) date('Y', $when),
            'month' => (int) date('n', $when),
            'day' => (int) date('j', $when),
            'chi' => 'io',
        ];
        if ($vista !== 'griglia') {
            $query['vista'] = $vista;
        }
        if ($vista === 'settimanale') {
            $query['settimana'] = week_monday(date('Y-m-d', $when));
        }
        Response::redirect('/app/avvenimenti?' . http_build_query($query));
    }

    public function duplicateForm(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        [$returnVista, $returnSettimana] = $this->returnVista($request, $event);
        View::render('app.event-form', [
            'title' => 'Duplica evento',
            'event' => $event,
            'duplicating' => true,
            'sourceAttachments' => count(Event::attachments((int) $event['id'])),
            'attachments' => [],
            'canEditEvent' => true,
            'people' => Household::members($uid),
            'returnVista' => $returnVista,
            'returnSettimana' => $returnSettimana,
        ], 'app');
    }

    public function duplicate(Request $request): void
    {
        $uid = Auth::userId();
        Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        $payload = $this->payload($request, $uid);
        $newId = Event::create(['user_id' => $uid, 'alert_muted' => 0, ...$payload]);
        $this->storeAttachments($request, $newId, $uid);
        Session::flash('success', 'Evento duplicato.');
        $this->redirectToEvent(
            $payload['start_at'],
            $request->string('chi', 'io'),
            $request->string('vista', 'griglia'),
            $request->string('settimana')
        );
    }

    /**
     * @param array<string, mixed> $event
     * @return array{0:string,1:string}
     */
    private function returnVista(Request $request, array $event): array
    {
        $returnVista = $request->string('vista', 'griglia');
        if (!in_array($returnVista, ['griglia', 'elenco', 'settimanale'], true)) {
            $returnVista = 'griglia';
        }
        $returnSettimana = parse_date_ymd($request->string('settimana'));
        if ($returnVista === 'settimanale' && $returnSettimana === '' && !empty($event['start_at'])) {
            $returnSettimana = week_monday(substr((string) $event['start_at'], 0, 10));
        }

        return [$returnVista, $returnSettimana];
    }

    public function downloadAttachment(Request $request): void
    {
        $uid = Auth::userId();
        $event = Event::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $att = Event::findAttachment((int) $request->param('attId'));
        if ($att === null || (int) ($att['event_id'] ?? 0) !== (int) $event['id']) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $full = FilePreview::safeResolveUpload((string) ($att['path'] ?? ''));
        if ($full === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $body = (string) file_get_contents($full);
        $name = (string) ($att['original_name'] ?? 'file');
        $mime = (string) ($att['mime'] ?? 'application/octet-stream');
        Response::download($body, $name !== '' ? $name : 'file.bin', $mime !== '' ? $mime : 'application/octet-stream');
    }

    private function storeAttachments(Request $request, int $eventId, int $userId): void
    {
        if ($eventId < 1) {
            return;
        }
        RecordAttachments::storeUploaded(
            $request,
            $eventId,
            $userId,
            'events',
            [Event::class, 'addAttachment'],
            $request->bool('shared_with_family'),
            'Calendario',
            'Caricato dall\'avvenimento #'
        );
    }

    private function removeAttachments(Request $request, int $userId): void
    {
        $remove = $request->input('remove_attachments');
        if (!is_array($remove)) {
            return;
        }
        foreach ($remove as $attachmentId) {
            $aid = (int) $attachmentId;
            if ($aid > 0) {
                Event::deleteAttachmentOwned($aid, $userId);
            }
        }
    }
}
