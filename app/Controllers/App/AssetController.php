<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\App;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\View;
use App\Models\CompanyAsset;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Services\FileLibrary;
use App\Services\StorageQuota;

final class AssetController
{
    public function documents(Request $request): void
    {
        HouseholdAccess::require(Auth::userId(), 'documents', HouseholdAccess::ACTION_VIEW, '/app/azienda');
        $this->index(
            $request,
            CompanyAsset::KIND_DOCUMENT,
            'documents',
            'Documenti aziendali',
            '/app/documenti',
            true
        );
    }

    public function createDocument(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'documents', HouseholdAccess::ACTION_EDIT, '/app/documenti');
        $canViewShared = HouseholdAccess::can($uid, 'documents', HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        View::render('app.assets-upload', [
            'title' => 'Aggiungi documento aziendale',
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'basePath' => '/app/documenti',
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, 'documents', HouseholdAccess::ACTION_EDIT),
            'fileTypes' => [],
            'defaultShareMode' => 'company',
        ], 'app');
    }

    public function files(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $canViewShared = HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        $ids = array_map(static fn (array $m): int => (int) $m['id'], $members);
        // FileLibrary elenca solo kind=file: i documenti aziendali non appaiono qui.
        $items = FileLibrary::listed($uid, $hid, $ids);
        if (!$canViewShared) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (int) ($row['user_id'] ?? 0) === $uid
            ));
        }
        $q = mb_substr($request->string('q'), 0, 120);
        $share = mb_substr($request->string('condivisione'), 0, 40);
        $fileType = mb_substr($request->string('tipo'), 0, 80);
        $source = mb_substr($request->string('origine'), 0, 40);
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $items = array_values(array_filter($items, static function (array $row) use ($needle): bool {
                $hay = mb_strtolower(
                    (string) ($row['title'] ?? '') . ' ' .
                    (string) ($row['original_name'] ?? '') . ' ' .
                    (string) ($row['detail'] ?? '') . ' ' .
                    (string) ($row['source_label'] ?? '') . ' ' .
                    (string) ($row['owner_name'] ?? '')
                );

                return str_contains($hay, $needle);
            }));
        }
        if (in_array($share, ['private', 'company', 'selected'], true)) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['share_mode'] ?? '') === $share
            ));
        }
        if ($fileType !== '') {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['file_type'] ?? '') === $fileType
            ));
        }
        if ($source !== '' && isset(FileLibrary::sourceLabels()[$source])) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['source'] ?? '') === $source
            ));
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        [$pageItems, $page, $totalPages, $totalRows] = paginate_slice($items, $page, $perPage);
        $notices = CompanyAsset::pendingReadNotices($uid, CompanyAsset::KIND_FILE);
        if ($notices !== []) {
            CompanyAsset::markNoticesSeen($uid, CompanyAsset::KIND_FILE);
        }
        CompanyAsset::markListedAsRead($pageItems, $uid);
        $readersByAsset = [];
        foreach ($pageItems as $row) {
            $aid = (int) ($row['asset_id'] ?? $row['id'] ?? 0);
            if ($aid < 1 || (int) ($row['user_id'] ?? 0) !== $uid) {
                continue;
            }
            $mode = (string) ($row['share_mode'] ?? 'private');
            if (!in_array($mode, ['company', 'selected'], true)) {
                continue;
            }
            $readersByAsset[$aid] = CompanyAsset::readers($aid);
        }
        View::render('app.assets', [
            'title' => 'Files',
            'kind' => CompanyAsset::KIND_FILE,
            'basePath' => '/app/file',
            'items' => $pageItems,
            'libraryMode' => true,
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_EDIT),
            'listOnly' => true,
            'q' => $q,
            'shareFilter' => $share,
            'typeFilter' => $fileType,
            'sourceFilter' => $source,
            'fileTypes' => file_types($hid),
            'sourceLabels' => FileLibrary::sourceLabels(),
            'perPage' => $perPage,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
            'readNotices' => $notices,
            'readersByAsset' => $readersByAsset,
        ], 'app');
    }

    public function createFile(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $canViewShared = HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        View::render('app.assets-upload', [
            'title' => 'Carica file',
            'kind' => CompanyAsset::KIND_FILE,
            'basePath' => '/app/file',
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_EDIT),
            'fileTypes' => file_types($hid),
            'defaultShareMode' => 'private',
        ], 'app');
    }

    public function storeDocument(Request $request): void
    {
        $this->store($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function storeFile(Request $request): void
    {
        $this->store($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function updateDocument(Request $request): void
    {
        $this->updateShare($request, 'documents', '/app/documenti');
    }

    public function updateFile(Request $request): void
    {
        $this->updateShare($request, 'files', '/app/file');
    }

    public function destroyDocument(Request $request): void
    {
        $this->destroy($request, 'documents', '/app/documenti');
    }

    public function destroyFile(Request $request): void
    {
        $this->destroy($request, 'files', '/app/file');
    }

    public function downloadFile(Request $request): void
    {
        $uid = Auth::userId();
        $asset = CompanyAsset::visibleTo((int) $request->param('id'), $uid);
        if ($asset === null || (string) ($asset['kind'] ?? '') !== CompanyAsset::KIND_FILE) {
            Response::abort(404, 'File non trovato.');
        }
        CompanyAsset::markRead((int) ($asset['id'] ?? 0), $uid, (int) ($asset['user_id'] ?? 0));
        $path = (string) ($asset['path'] ?? '');
        if ($path === '' || !str_starts_with($path, '/uploads/')) {
            Response::abort(404, 'File non trovato.');
        }
        $full = App::path('public' . $path);
        if (!is_file($full)) {
            Response::abort(404, 'File non trovato.');
        }
        $body = (string) file_get_contents($full);
        $name = (string) ($asset['original_name'] ?? basename($path));
        $mime = (string) ($asset['mime'] ?? 'application/octet-stream');
        Response::download($body, $name !== '' ? $name : 'file.bin', $mime !== '' ? $mime : 'application/octet-stream');
    }

    private function index(Request $request, string $kind, string $section, string $title, string $basePath, bool $listOnly = false): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $canViewShared = HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        $ids = array_map(static fn (array $m): int => (int) $m['id'], $members);
        $items = CompanyAsset::listed($kind, $uid, $hid, $ids);
        if (!$canViewShared) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (int) ($row['user_id'] ?? 0) === $uid
            ));
        }
        $q = mb_substr($request->string('q'), 0, 120);
        $share = mb_substr($request->string('condivisione'), 0, 40);
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $items = array_values(array_filter($items, static function (array $row) use ($needle): bool {
                $hay = mb_strtolower(
                    (string) ($row['title'] ?? '') . ' ' .
                    (string) ($row['original_name'] ?? '') . ' ' .
                    (string) ($row['description'] ?? '') . ' ' .
                    (string) ($row['supplier'] ?? '') . ' ' .
                    (string) ($row['owner_name'] ?? '')
                );

                return str_contains($hay, $needle);
            }));
        }
        if (in_array($share, ['private', 'company', 'selected'], true)) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['share_mode'] ?? '') === $share
            ));
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        [$pageItems, $page, $totalPages, $totalRows] = paginate_slice($items, $page, $perPage);
        $notices = [];
        $readersByAsset = [];
        if ($kind === CompanyAsset::KIND_DOCUMENT || $kind === CompanyAsset::KIND_FILE) {
            $notices = CompanyAsset::pendingReadNotices($uid, $kind);
            if ($notices !== []) {
                CompanyAsset::markNoticesSeen($uid, $kind);
            }
            CompanyAsset::markListedAsRead($pageItems, $uid);
            foreach ($pageItems as $row) {
                $aid = (int) ($row['id'] ?? 0);
                if ($aid < 1 || (int) ($row['user_id'] ?? 0) !== $uid) {
                    continue;
                }
                $mode = (string) ($row['share_mode'] ?? 'private');
                if (!in_array($mode, ['company', 'selected'], true)) {
                    continue;
                }
                $readersByAsset[$aid] = CompanyAsset::readers($aid);
            }
        }
        View::render('app.assets', [
            'title' => $title,
            'kind' => $kind,
            'basePath' => $basePath,
            'createPath' => $basePath . '/carica',
            'items' => $pageItems,
            'libraryMode' => false,
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_EDIT),
            'listOnly' => $listOnly,
            'q' => $q,
            'shareFilter' => $share,
            'typeFilter' => '',
            'sourceFilter' => '',
            'fileTypes' => [],
            'sourceLabels' => [],
            'defaultShareMode' => $kind === CompanyAsset::KIND_DOCUMENT ? 'company' : 'private',
            'perPage' => $perPage,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
            'readNotices' => $notices,
            'readersByAsset' => $readersByAsset,
        ], 'app');
    }

    private function store(Request $request, string $kind, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            HouseholdAccess::require($uid, 'documents', HouseholdAccess::ACTION_EDIT, $redirect);
        }
        $file = $request->file('asset');
        if ($file === null) {
            Session::flash('error', 'Seleziona un file da caricare.');
            Response::redirect($kind === CompanyAsset::KIND_DOCUMENT ? '/app/documenti/carica' : $redirect);
        }
        try {
            StorageQuota::assertCanStore($uid, (int) ($file['size'] ?? 0));
            $uploaded = Uploader::document($file, $kind === CompanyAsset::KIND_DOCUMENT ? 'documents' : 'files');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($kind === CompanyAsset::KIND_DOCUMENT ? '/app/documenti/carica' : $redirect);
        }
        $title = mb_substr(trim($request->string('title')), 0, 200);
        if ($title === '') {
            $title = pathinfo($uploaded['original'], PATHINFO_FILENAME) ?: $uploaded['original'];
        }
        $defaultShare = $kind === CompanyAsset::KIND_DOCUMENT ? 'company' : 'private';
        [$shareMode, $shareIds] = $this->sharePayload($request, $uid, $section, $defaultShare);
        $meta = $kind === CompanyAsset::KIND_DOCUMENT ? $this->documentMeta($request) : [
            'supplier' => '',
            'category' => '',
            'cost_center' => '',
            'description' => '',
            'invoice_number' => '',
            'document_date' => null,
            'currency' => 'EUR',
            'expires_on' => null,
            'remind_expiry' => 0,
        ];
        $fileType = '';
        if ($kind === CompanyAsset::KIND_FILE) {
            $fileType = $this->normalizeFileType($request->string('file_type'), $hid);
        }
        $id = CompanyAsset::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => $kind,
            'title' => $title,
            'original_name' => $uploaded['original'],
            'path' => $uploaded['path'],
            'mime' => $uploaded['mime'],
            'size_bytes' => $uploaded['size'],
            'share_mode' => $shareMode,
            'file_type' => $fileType,
            'deadline_id' => null,
            ...$meta,
        ]);
        if ($shareMode === 'selected') {
            CompanyAsset::replaceShares($id, $shareIds);
        }
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            $this->syncDocumentDeadline($id, $uid, $title, $shareMode, $meta);
        }
        Session::flash('success', 'Caricamento completato.');
        Response::redirect($redirect);
    }

    private function updateShare(Request $request, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        $owned = CompanyAsset::findOwned($id, $uid);
        $defaultShare = (string) ($owned['kind'] ?? '') === CompanyAsset::KIND_DOCUMENT ? 'company' : 'private';
        [$shareMode, $shareIds] = $this->sharePayload($request, $uid, $section, $defaultShare);
        $title = mb_substr(trim($request->string('title')), 0, 200);
        $data = ['share_mode' => $shareMode];
        if ($title !== '') {
            $data['title'] = $title;
        } else {
            $title = (string) ($owned['title'] ?? $owned['original_name'] ?? 'Documento');
        }
        $meta = [];
        if ((string) ($owned['kind'] ?? '') === CompanyAsset::KIND_DOCUMENT) {
            $meta = $this->documentMeta($request);
            $data = [...$data, ...$meta];
        }
        if ((string) ($owned['kind'] ?? '') === CompanyAsset::KIND_FILE) {
            $hid = Household::ensure($uid);
            $data['file_type'] = $this->normalizeFileType($request->string('file_type'), $hid);
        }
        CompanyAsset::updateById($id, $data);
        if ($shareMode === 'selected') {
            CompanyAsset::replaceShares($id, $shareIds);
        } else {
            CompanyAsset::replaceShares($id, []);
        }
        if ((string) ($owned['kind'] ?? '') === CompanyAsset::KIND_DOCUMENT) {
            $fresh = CompanyAsset::findOwned($id, $uid);
            $this->syncDocumentDeadline(
                $id,
                $uid,
                $title,
                $shareMode,
                [
                    'expires_on' => $fresh['expires_on'] ?? null,
                    'remind_expiry' => (int) ($fresh['remind_expiry'] ?? 0),
                    'description' => (string) ($fresh['description'] ?? ''),
                    'supplier' => (string) ($fresh['supplier'] ?? ''),
                    'cost_center' => (string) ($fresh['cost_center'] ?? ''),
                ],
                (int) ($owned['deadline_id'] ?? 0)
            );
        }
        Session::flash('success', 'Documento aggiornato.');
        Response::redirect($redirect);
    }

    private function destroy(Request $request, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        try {
            $id = (int) $request->param('id');
            $owned = CompanyAsset::findOwned($id, $uid);
            if ((string) ($owned['kind'] ?? '') === CompanyAsset::KIND_FILE) {
                \App\Services\Trash::discardCompanyAsset($owned, $uid);
                Session::flash('success', 'File spostato nel cestino.');
            } else {
                $deadlineId = (int) ($owned['deadline_id'] ?? 0);
                CompanyAsset::deleteWithShares($id, $uid);
                if ($deadlineId > 0) {
                    $this->deleteLinkedDeadline($deadlineId, $uid);
                }
                Session::flash('success', 'Documento eliminato.');
            }
        } catch (\Throwable) {
            Session::flash('error', 'File non trovato.');
            Response::redirect($redirect);
        }
        Response::redirect($redirect);
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function syncDocumentDeadline(
        int $assetId,
        int $userId,
        string $title,
        string $shareMode,
        array $meta,
        int $existingDeadlineId = 0
    ): void {
        $owned = CompanyAsset::owned($assetId, $userId);
        if ($owned === null) {
            return;
        }
        $deadlineId = $existingDeadlineId > 0
            ? $existingDeadlineId
            : (int) ($owned['deadline_id'] ?? 0);
        $remind = (int) ($meta['remind_expiry'] ?? $owned['remind_expiry'] ?? 0) === 1;
        $expiresOn = (string) ($meta['expires_on'] ?? $owned['expires_on'] ?? '');
        if ($expiresOn !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresOn) !== 1) {
            $expiresOn = '';
        }

        if (!$remind || $expiresOn === '') {
            if ($deadlineId > 0) {
                $this->deleteLinkedDeadline($deadlineId, $userId);
                CompanyAsset::updateById($assetId, ['deadline_id' => null]);
            }

            return;
        }

        $deadlineTitle = 'Documento: ' . ($title !== '' ? $title : 'aziendale');
        $bits = array_filter([
            trim((string) ($meta['supplier'] ?? $owned['supplier'] ?? '')),
            trim((string) ($meta['description'] ?? $owned['description'] ?? '')),
        ], static fn (string $v): bool => $v !== '');
        $description = $bits !== [] ? implode(' · ', $bits) : 'Scadenza da documento aziendale';
        $shared = $shareMode === 'company' || $shareMode === 'selected' ? 1 : 0;
        $payload = [
            'title' => mb_substr($deadlineTitle, 0, 200),
            'description' => mb_substr($description, 0, 2000),
            'due_on' => $expiresOn,
            'amount' => null,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => $shared,
            'remind_before_minutes' => 0,
            'payment_method' => '',
            'recipient' => mb_substr((string) ($meta['supplier'] ?? $owned['supplier'] ?? ''), 0, 200),
            'recipient_type' => 'altro',
            'cost_center' => mb_substr((string) ($meta['cost_center'] ?? $owned['cost_center'] ?? ''), 0, 120),
            'payer_mode' => 'self',
            'payer_user_id' => null,
            'payer_other' => '',
            'is_completed' => 0,
            'prevent_auto_complete' => 0,
        ];

        if ($deadlineId > 0) {
            $existing = Deadline::owned($deadlineId, $userId);
            if ($existing !== null) {
                Deadline::updateById($deadlineId, $payload);
                if ((int) ($owned['deadline_id'] ?? 0) !== $deadlineId) {
                    CompanyAsset::updateById($assetId, ['deadline_id' => $deadlineId]);
                }

                return;
            }
        }

        $newId = Deadline::create([
            'user_id' => $userId,
            ...$payload,
        ]);
        CompanyAsset::updateById($assetId, ['deadline_id' => $newId]);
    }

    private function deleteLinkedDeadline(int $deadlineId, int $userId): void
    {
        if ($deadlineId < 1) {
            return;
        }
        $row = Deadline::owned($deadlineId, $userId);
        if ($row === null) {
            return;
        }
        try {
            \App\Services\Trash::discardDeadline($row, $userId);
        } catch (\Throwable) {
            Deadline::deleteOwned($deadlineId, $userId);
        }
    }

    private function normalizeFileType(string $raw, int $householdId): string
    {
        $key = mb_substr(trim($raw), 0, 80);
        if ($key === '') {
            return '';
        }
        $options = file_types($householdId);

        return array_key_exists($key, $options) ? $key : '';
    }

    /**
     * @return array{
     *   supplier:string,
     *   category:string,
     *   cost_center:string,
     *   description:string,
     *   invoice_number:string,
     *   document_date:?string,
     *   currency:string,
     *   expires_on:?string,
     *   remind_expiry:int
     * }
     */
    private function documentMeta(Request $request): array
    {
        $date = trim($request->string('document_date'));
        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $date = '';
        }
        $expires = trim($request->string('expires_on'));
        if ($expires !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) !== 1) {
            $expires = '';
        }
        $currency = strtoupper(mb_substr(trim($request->string('currency', 'EUR')), 0, 8));
        if (!array_key_exists($currency, document_currencies())) {
            $currency = 'EUR';
        }
        // Checkbox: presente = 1, assente = 0. Default checked sul form nuovo.
        $remind = $request->input('remind_expiry') !== null && $request->input('remind_expiry') !== ''
            ? 1
            : 0;

        return [
            'supplier' => mb_substr(trim($request->string('supplier')), 0, 200),
            'category' => mb_substr(trim($request->string('category')), 0, 160),
            'cost_center' => mb_substr(trim($request->string('cost_center')), 0, 120),
            'description' => mb_substr(trim($request->string('description')), 0, 2000),
            'invoice_number' => mb_substr(trim($request->string('invoice_number')), 0, 80),
            'document_date' => $date !== '' ? $date : null,
            'currency' => $currency,
            'expires_on' => $expires !== '' ? $expires : null,
            'remind_expiry' => $remind,
        ];
    }

    /**
     * @return array{0:string,1:list<int>}
     */
    private function sharePayload(Request $request, int $uid, string $section, string $default = 'private'): array
    {
        $mode = $request->string('share_mode', $default);
        if ($mode === '') {
            $mode = $default;
        }
        if (!in_array($mode, ['private', 'company', 'selected'], true)) {
            $mode = $default;
        }
        if ($mode !== 'private' && !HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_EDIT)) {
            $mode = 'private';
        }
        $raw = $request->input('share_with');
        $ids = [];
        if (is_array($raw)) {
            foreach ($raw as $value) {
                $id = (int) $value;
                if ($id > 0 && $id !== $uid) {
                    $ids[] = $id;
                }
            }
        }
        $allowed = Household::memberIds($uid);
        $ids = array_values(array_filter($ids, static fn (int $id): bool => in_array($id, $allowed, true)));
        if ($mode === 'selected' && $ids === []) {
            $mode = 'private';
        }

        return [$mode, $ids];
    }
}
